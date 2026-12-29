<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Env;
use App\Core\EventDispatcher;
use App\Core\LocaleContext;
use App\Core\LocaleFormatter;
use App\Core\LocaleRegistry;
use App\Core\SystemClock;
use App\Core\Translator;
use App\DTOs\EnqueueMailDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\ResolveTicketFollowUpDto;
use App\DTOs\SetTicketFollowUpDto;
use App\DTOs\TicketFollowUpConfigDto;
use App\DTOs\TicketFollowUpRunResultDto;
use App\Enums\NotificationEvent;
use App\Enums\SystemEmailTemplate;
use App\Enums\TicketFollowUpStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\TicketStatusChangedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Holiday;
use App\Models\SlaProfile;
use App\Models\Ticket;
use App\Models\TicketFollowUp;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketFollowUpRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Zentraler Domänen-Service für Ticket-Wiedervorlagen (Follow-ups, Snooze & Fristerinnerungen, F-122).
 *
 * Architektur- & Sicherheits-Invarianten (Architekturregel 3, 5 & 7, security_guidelines.md):
 * - Maximal eine aktive Wiedervorlage (`scheduled` oder `due`) pro Ticket; frühere Termine und
 *   Verschiebungen werden sowohl in `ticket_follow_ups` (`history_json`) als auch revisionssicher
 *   im `audit_logs` dokumentiert.
 * - Strikt rein intern (Staff-only): Melder und Mitmelder erhalten keinerlei Einsicht oder Mails;
 *   Revisoren bleiben strikt schreibgeschützt.
 * - Fail-Closed Empfängerermittlung im Worker (`processDueFollowUps()`): prüft Aktivstatus und
 *   aktuelle Service-Center-Zugehörigkeit (inkl. Vertraulichkeit) live vor E-Mail-Versand; Fallback
 *   auf Service-Center-Teamleads und danach alle aktiven Center-Mitglieder.
 * - Stiller interner Status-Rückwechsel (`Warten -> In Bearbeitung`) via `suppressRequesterNotification`
 *   vermeidet ungewollte Status-E-Mails an Melder, startet aber über `PauseSlaOnPendingListener` die SLA-Uhr.
 */
final readonly class TicketFollowUpService
{
    public const SETTING_ENABLED                 = 'ticket.follow_up.enabled';
    public const SETTING_DEFAULT_TIME            = 'ticket.follow_up.default_time';
    public const SETTING_DEFAULT_AUTO_RESUME     = 'ticket.follow_up.default_auto_resume';
    public const SETTING_DEFAULT_CANCEL_ON_REPLY = 'ticket.follow_up.default_cancel_on_reply';
    public const SETTING_MANDATORY_ON_PENDING    = 'ticket.follow_up.mandatory_on_pending';

    public const DEFAULT_TIME    = '09:00';
    public const MAX_NOTE_LENGTH = 500;
    public const MAX_FUTURE_DAYS = 365;

    private const MAX_HISTORY_ENTRIES = 40;

    public function __construct(
        private ?PDO $pdo = null,
        private ?TicketRepository $ticketRepository = null,
        private ?TicketFollowUpRepository $followUpRepository = null,
        private ?SlaRepository $slaRepository = null,
        private ?UserRepository $userRepository = null,
        private ?AuditLoggerService $auditLogger = null,
        private ?EventDispatcher $eventDispatcher = null,
        private ?ClockInterface $clock = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?EmailTemplateService $emailTemplateService = null,
        private ?NotificationPreferenceService $notificationPreferenceService = null,
        private ?LocaleService $localeService = null,
    ) {}

    // =========================================================================
    // 1. KONFIGURATIONSPFLEGE (SYSTEM_SETTINGS & AUDIT-LOG)
    // =========================================================================

    public static function createDefaultConfig(): TicketFollowUpConfigDto
    {
        return new TicketFollowUpConfigDto(
            enabled:              true,
            defaultTime:          self::DEFAULT_TIME,
            defaultAutoResume:    true,
            defaultCancelOnReply: true,
            mandatoryOnPending:   false,
        );
    }

    public function getConfiguration(): TicketFollowUpConfigDto
    {
        if ($this->pdo === null) {
            return self::createDefaultConfig();
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT `setting_key`, `setting_value`
                FROM `system_settings`
                WHERE `setting_key` IN (:k1, :k2, :k3, :k4, :k5)
            ");
            $stmt->execute([
                ':k1' => self::SETTING_ENABLED,
                ':k2' => self::SETTING_DEFAULT_TIME,
                ':k3' => self::SETTING_DEFAULT_AUTO_RESUME,
                ':k4' => self::SETTING_DEFAULT_CANCEL_ON_REPLY,
                ':k5' => self::SETTING_MANDATORY_ON_PENDING,
            ]);

            $settings = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $settings[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
            }

            if ($settings === []) {
                return self::createDefaultConfig();
            }

            $defaults = self::createDefaultConfig();

            $defaultTime = trim((string) ($settings[self::SETTING_DEFAULT_TIME] ?? $defaults->defaultTime));
            if (!self::isValidTimeString($defaultTime)) {
                $defaultTime = self::DEFAULT_TIME;
            }

            return new TicketFollowUpConfigDto(
                enabled:              isset($settings[self::SETTING_ENABLED]) ? self::parseBool($settings[self::SETTING_ENABLED]) : $defaults->enabled,
                defaultTime:          $defaultTime,
                defaultAutoResume:    isset($settings[self::SETTING_DEFAULT_AUTO_RESUME]) ? self::parseBool($settings[self::SETTING_DEFAULT_AUTO_RESUME]) : $defaults->defaultAutoResume,
                defaultCancelOnReply: isset($settings[self::SETTING_DEFAULT_CANCEL_ON_REPLY]) ? self::parseBool($settings[self::SETTING_DEFAULT_CANCEL_ON_REPLY]) : $defaults->defaultCancelOnReply,
                mandatoryOnPending:   isset($settings[self::SETTING_MANDATORY_ON_PENDING]) ? self::parseBool($settings[self::SETTING_MANDATORY_ON_PENDING]) : $defaults->mandatoryOnPending,
            );
        } catch (Throwable) {
            return self::createDefaultConfig();
        }
    }

    public function saveConfiguration(
        TicketFollowUpConfigDto $dto,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): TicketFollowUpConfigDto {
        if ($this->pdo === null) {
            throw new RuntimeException('Datenbankverbindung für Wiedervorlage-Konfiguration nicht verfügbar.');
        }
        if ($actorUserId <= 0) {
            throw new AuthorizationException('Ungültiger Benutzer für Konfigurationsänderung.');
        }

        $defaultTime = trim($dto->defaultTime);
        if (!self::isValidTimeString($defaultTime)) {
            throw new ValidationException(Translator::trans('tickets.follow_up.errors.invalid_default_time'));
        }

        $normalized = new TicketFollowUpConfigDto(
            enabled:              $dto->enabled,
            defaultTime:          $defaultTime,
            defaultAutoResume:    $dto->defaultAutoResume,
            defaultCancelOnReply: $dto->defaultCancelOnReply,
            mandatoryOnPending:   $dto->enabled && $dto->mandatoryOnPending,
        );

        $previous = $this->getConfiguration();
        $clock    = $this->clock ?? new SystemClock();

        $pairs = [
            self::SETTING_ENABLED => [
                'value' => $normalized->enabled ? '1' : '0',
                'desc'  => 'Wiedervorlagen für Tickets aktiviert (0/1, F-122)',
            ],
            self::SETTING_DEFAULT_TIME => [
                'value' => $normalized->defaultTime,
                'desc'  => 'Standard-Uhrzeit (HH:MM) für neue Ticket-Wiedervorlagen (F-122)',
            ],
            self::SETTING_DEFAULT_AUTO_RESUME => [
                'value' => $normalized->defaultAutoResume ? '1' : '0',
                'desc'  => 'Standard: Bei Fälligkeit Warten-Status still auf In Bearbeitung setzen (0/1, F-122)',
            ],
            self::SETTING_DEFAULT_CANCEL_ON_REPLY => [
                'value' => $normalized->defaultCancelOnReply ? '1' : '0',
                'desc'  => 'Standard: Bei eingehender Kunden-/Drittantwort Wiedervorlage automatisch aufheben (0/1, F-122)',
            ],
            self::SETTING_MANDATORY_ON_PENDING => [
                'value' => $normalized->mandatoryOnPending ? '1' : '0',
                'desc'  => 'Optional: Wiedervorlage beim Wechsel auf Warten verpflichtend erzwingen (0/1, F-122)',
            ],
        ];

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }
        try {
            foreach ($pairs as $key => $meta) {
                $this->upsertSetting($key, $meta['value'], $meta['desc']);
            }

            $audit = $this->auditLogger ?? new AuditLoggerService(new AuditLogRepository($this->pdo), $clock);
            $audit->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'system_settings',
                entityId:    0,
                action:      'ticket_follow_up_config_updated',
                oldValues:   [
                    'enabled'                 => $previous->enabled,
                    'default_time'            => $previous->defaultTime,
                    'default_auto_resume'     => $previous->defaultAutoResume,
                    'default_cancel_on_reply' => $previous->defaultCancelOnReply,
                    'mandatory_on_pending'    => $previous->mandatoryOnPending,
                ],
                newValues:   [
                    'enabled'                 => $normalized->enabled,
                    'default_time'            => $normalized->defaultTime,
                    'default_auto_resume'     => $normalized->defaultAutoResume,
                    'default_cancel_on_reply' => $normalized->defaultCancelOnReply,
                    'mandatory_on_pending'    => $normalized->mandatoryOnPending,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            if ($ownTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $normalized;
    }

    /**
     * @return array{scheduled: int, due: int}
     */
    public function getGlobalPreviewCounts(): array
    {
        $repo = $this->resolveFollowUpRepository();
        if ($repo === null) {
            return ['scheduled' => 0, 'due' => 0];
        }

        try {
            return $repo->getGlobalPreviewCounts();
        } catch (Throwable) {
            return ['scheduled' => 0, 'due' => 0];
        }
    }

    // =========================================================================
    // 2. ZEITMODELL, EINGABE-PARSING & GESCHÄFTSZEITEN-PRESETS
    // =========================================================================

    /**
     * Parst einen Datums-/Uhrzeitwert aus Formularen (`YYYY-MM-DDTHH:MM`, `YYYY-MM-DD HH:MM`,
     * `YYYY-MM-DD` oder ISO-8601 mit Offset/Z) in der Instanz-Anzeigezeitzone nach UTC.
     */
    public function parseDueAtInput(string $rawInput, ?string $fallbackTime = null): DateTimeImmutable
    {
        $trimmed = trim($rawInput);
        if ($trimmed === '') {
            throw new ValidationException(Translator::trans('tickets.follow_up.errors.due_at_required'));
        }

        $displayTz = MaintenanceModeService::resolveDisplayTimezone();
        $utc       = new DateTimeZone('UTC');
        $timePart  = ($fallbackTime !== null && self::isValidTimeString($fallbackTime))
            ? $fallbackTime
            : $this->getConfiguration()->defaultTime;

        // 1. Reines Datum (YYYY-MM-DD) mit Standard-Uhrzeit kombinieren
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1) {
            $candidate = $trimmed . ' ' . $timePart . ':00';
            $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $candidate, $displayTz);
            if ($dt === false || $dt->format('Y-m-d H:i:s') !== $candidate) {
                throw new ValidationException(Translator::trans('tickets.follow_up.errors.due_at_invalid'));
            }
            return $dt->setTimezone($utc);
        }

        // 2. Lokale HTML datetime-local Eingabe ohne Offset (YYYY-MM-DDTHH:MM oder mit Sekunden)
        if (preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})(?::(\d{2}))?$/', $trimmed, $m) === 1) {
            $seconds   = $m[3] ?? '00';
            $candidate = $m[1] . ' ' . $m[2] . ':' . $seconds;
            $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $candidate, $displayTz);
            if ($dt === false || $dt->format('Y-m-d H:i:s') !== $candidate) {
                throw new ValidationException(Translator::trans('tickets.follow_up.errors.due_at_invalid'));
            }
            return $dt->setTimezone($utc);
        }

        // 3. ISO-8601 mit explizitem Offset / Z
        if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2})?(?:Z|[+-]\d{2}:?\d{2})$/', $trimmed) === 1) {
            try {
                $dt = new DateTimeImmutable($trimmed);
                return $dt->setTimezone($utc);
            } catch (Throwable) {
                throw new ValidationException(Translator::trans('tickets.follow_up.errors.due_at_invalid'));
            }
        }

        throw new ValidationException(Translator::trans('tickets.follow_up.errors.due_at_invalid'));
    }

    /**
     * Erzeugt die 1-Klick-Schnellwahl-Presets (+2 Std., Morgen, +3 Werktage, +1 Woche, +2 Wochen)
     * unter Berücksichtigung von Geschäftszeiten & Feiertagen bei Werktags-Presets.
     *
     * @return list<array{
     *     key: string,
     *     label: string,
     *     due_at_utc: DateTimeImmutable,
     *     due_at_local_input: string,
     *     formatted: string
     * }>
     */
    public function buildPresetsForTicket(?Ticket $ticket = null, ?DateTimeImmutable $nowUtc = null): array
    {
        $now       = ($nowUtc ?? ($this->clock ?? new SystemClock())->now())->setTimezone(new DateTimeZone('UTC'));
        $config    = $this->getConfiguration();
        $displayTz = MaintenanceModeService::resolveDisplayTimezone();

        $defs = [
            'plus_2h'              => ['label_key' => 'tickets.follow_up.presets.plus_2h',              'unit' => 'hours',         'amount' => 2],
            'tomorrow'             => ['label_key' => 'tickets.follow_up.presets.tomorrow',             'unit' => 'business_days', 'amount' => 1],
            'plus_3_business_days' => ['label_key' => 'tickets.follow_up.presets.plus_3_business_days', 'unit' => 'business_days', 'amount' => 3],
            'plus_1_week'          => ['label_key' => 'tickets.follow_up.presets.plus_1_week',          'unit' => 'weeks_business','amount' => 1],
            'plus_2_weeks'         => ['label_key' => 'tickets.follow_up.presets.plus_2_weeks',         'unit' => 'weeks_business','amount' => 2],
        ];

        $result = [];
        foreach ($defs as $key => $def) {
            $dueUtc   = $this->calculateRelativeDueAt($def['amount'], $def['unit'], $ticket, $config->defaultTime, $now);
            $dueLocal = $dueUtc->setTimezone($displayTz);
            $result[] = [
                'key'                => $key,
                'label'              => Translator::trans($def['label_key']),
                'due_at_utc'         => $dueUtc,
                'due_at_local_input' => $dueLocal->format('Y-m-d\TH:i'),
                'formatted'          => LocaleFormatter::formatDateTime($dueUtc),
            ];
        }

        return $result;
    }

    /**
     * Berechnet einen relativen Wiedervorlage-Zeitpunkt (für Schnellwahl-Presets, 1-Klick-Verschieben & Makros).
     *
     * Unterstützte Einheiten: `hours`, `business_days`, `calendar_days`, `weeks_business`.
     */
    public function calculateRelativeDueAt(
        int $amount,
        string $unit,
        ?Ticket $ticket = null,
        ?string $timeOfDay = null,
        ?DateTimeImmutable $nowUtc = null,
    ): DateTimeImmutable {
        $clampedAmount = max(1, min(365, $amount));
        $now           = ($nowUtc ?? ($this->clock ?? new SystemClock())->now())->setTimezone(new DateTimeZone('UTC'));
        $utc           = new DateTimeZone('UTC');
        $displayTz     = MaintenanceModeService::resolveDisplayTimezone();

        $effectiveTime = ($timeOfDay !== null && self::isValidTimeString($timeOfDay))
            ? $timeOfDay
            : $this->getConfiguration()->defaultTime;
        [$hour, $minute] = array_map('intval', explode(':', $effectiveTime));

        if ($unit === 'hours') {
            $targetLocal = $now->setTimezone($displayTz)->add(new DateInterval('PT' . $clampedAmount . 'H'));
            // Auf volle Minute abrunden für saubere datetime-local-Darstellung
            $targetLocal = $targetLocal->setTime((int) $targetLocal->format('H'), (int) $targetLocal->format('i'), 0);
            if ($targetLocal->setTimezone($utc) <= $now) {
                $targetLocal = $targetLocal->add(new DateInterval('PT1M'));
            }
            return $targetLocal->setTimezone($utc);
        }

        $calendarContext = $this->resolveCalendarContext($ticket, $displayTz);
        $tz              = $calendarContext['timezone'];
        $businessDays    = $calendarContext['business_days'];
        $fullHolidays    = $calendarContext['full_holidays'];
        $is24x7          = $calendarContext['is_24x7'];

        $localNow = $now->setTimezone($tz);

        if ($unit === 'calendar_days') {
            $target = $localNow->add(new DateInterval('P' . $clampedAmount . 'D'))->setTime($hour, $minute, 0);
            if ($target->setTimezone($utc) <= $now) {
                $target = $target->add(new DateInterval('P1D'));
            }
            return $target->setTimezone($utc);
        }

        if ($unit === 'weeks_business') {
            $target = $localNow->add(new DateInterval('P' . ($clampedAmount * 7) . 'D'))->setTime($hour, $minute, 0);
            if (!$is24x7) {
                $target = $this->snapToNextBusinessDay($target, $businessDays, $fullHolidays);
            }
            return $target->setTimezone($utc);
        }

        // Standard: business_days (überspringt Wochenenden und Ganztags-Feiertage)
        $cursor = $localNow;
        $added  = 0;
        $guard  = 0;
        while ($added < $clampedAmount && $guard < 500) {
            $guard++;
            $cursor = $cursor->add(new DateInterval('P1D'));
            if ($is24x7 || $this->isBusinessDay($cursor, $businessDays, $fullHolidays)) {
                $added++;
            }
        }

        $target = $cursor->setTime($hour, $minute, 0);
        if ($target->setTimezone($utc) <= $now) {
            $target = $this->snapToNextBusinessDay($target->add(new DateInterval('P1D')), $businessDays, $fullHolidays);
        }

        return $target->setTimezone($utc);
    }

    // =========================================================================
    // 3. LESEABFRAGEN & ZÄHLER (SIDEBAR, DASHBOARD, TICKET-DETAIL)
    // =========================================================================

    public function getActiveFollowUpForTicket(int $ticketId): ?TicketFollowUp
    {
        $repo = $this->resolveFollowUpRepository();
        return $repo?->findActiveByTicketId($ticketId);
    }

    /**
     * @param list<int> $ticketIds
     * @return array<int, TicketFollowUp>
     */
    public function getActiveFollowUpsForTickets(array $ticketIds): array
    {
        $repo = $this->resolveFollowUpRepository();
        return $repo !== null ? $repo->findActiveByTicketIds($ticketIds) : [];
    }

    /**
     * @return list<TicketFollowUp>
     */
    public function getHistoryForTicket(int $ticketId, int $limit = 15): array
    {
        $repo = $this->resolveFollowUpRepository();
        return $repo !== null ? $repo->findHistoryByTicketId($ticketId, $limit) : [];
    }

    /**
     * Zählt fällige Wiedervorlagen für einen Bearbeiter (Standard: eigene + unzugewiesene im eigenen Center).
     *
     * @param list<int>|null $allowedServiceCenterIds
     */
    public function countDueForStaffUser(int $userId, ?array $allowedServiceCenterIds, bool $includeAllInCenter = false): int
    {
        if (!$this->getConfiguration()->enabled) {
            return 0;
        }
        $repo = $this->resolveFollowUpRepository();
        return $repo !== null ? $repo->countDueForStaffUser($userId, $allowedServiceCenterIds, $includeAllInCenter) : 0;
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return array{due: int, scheduled: int, total: int}
     */
    public function countActiveByStatusForStaffUser(
        int $userId,
        ?array $allowedServiceCenterIds,
        bool $includeAllInCenter = false,
    ): array {
        if (!$this->getConfiguration()->enabled) {
            return ['due' => 0, 'scheduled' => 0, 'total' => 0];
        }
        $repo = $this->resolveFollowUpRepository();
        return $repo !== null
            ? $repo->countActiveByStatusForStaffUser($userId, $allowedServiceCenterIds, $includeAllInCenter)
            : ['due' => 0, 'scheduled' => 0, 'total' => 0];
    }

    // =========================================================================
    // 4. MUTATIONEN (ANLEGEN, VERSCHIEBEN, ERLEDIGEN, LIFECYCLE-HOOKS)
    // =========================================================================

    /**
     * Prüft bei aktiviertem Admin-Schalter `mandatory_on_pending`, ob beim Wechsel auf einen
     * Warten-Status eine gültige Wiedervorlage mitgegeben wird oder bereits aktiv geplant ist.
     */
    public function assertPendingFollowUpRequirement(
        Ticket $ticket,
        TicketStatus $targetStatus,
        ?DateTimeImmutable $inlineDueAtUtc = null,
    ): void {
        if (!$targetStatus->pausesSla()) {
            return;
        }

        $config = $this->getConfiguration();
        if (!$config->enabled || !$config->mandatoryOnPending) {
            return;
        }

        if ($inlineDueAtUtc !== null) {
            return;
        }

        $existing = $this->getActiveFollowUpForTicket($ticket->id);
        $now = ($this->clock ?? new SystemClock())->now();
        if ($existing !== null && $existing->isScheduled() && $existing->dueAt > $now) {
            return;
        }

        throw new ValidationException(
            Translator::trans('tickets.follow_up.errors.mandatory_on_pending'),
            ['follow_up_due_at' => 'required']
        );
    }

    /**
     * Legt eine neue Wiedervorlage an oder aktualisiert/verschiebt die bestehende aktive Wiedervorlage.
     * Unterstützt das Beitreten einer bereits geöffneten PDO-Transaktion (Statuswechsel, E-Mail, Makro).
     */
    public function setOrUpdateFollowUp(SetTicketFollowUpDto $dto, bool $skipAccessCheck = false): TicketFollowUp
    {
        if ($this->pdo === null) {
            throw new RuntimeException('Datenbankverbindung für Ticket-Wiedervorlagen nicht verfügbar.');
        }

        $config = $this->getConfiguration();
        if (!$config->enabled) {
            throw new ValidationException(Translator::trans('tickets.follow_up.errors.feature_disabled'));
        }

        $ticketRepo   = $this->resolveTicketRepository();
        $followUpRepo = $this->resolveFollowUpRepository();
        if ($ticketRepo === null || $followUpRepo === null || !$followUpRepo->hasTable()) {
            throw new RuntimeException('Wiedervorlage-Repository oder Tabelle `ticket_follow_ups` nicht verfügbar.');
        }

        $ticket = $ticketRepo->findById($dto->ticketId);
        if ($ticket === null) {
            throw new NotFoundException("Ticket #{$dto->ticketId} wurde nicht gefunden.");
        }

        if (!$skipAccessCheck) {
            $this->assertStaffCanModifyTicket($ticket, $dto->actorUserId, $dto->actorRole);
        }

        if (!$ticket->status->isOpen()) {
            throw new ValidationException(Translator::trans('tickets.follow_up.errors.ticket_not_open'));
        }

        $clock  = $this->clock ?? new SystemClock();
        $now    = $clock->now()->setTimezone(new DateTimeZone('UTC'));
        $dueUtc = $dto->dueAtUtc->setTimezone(new DateTimeZone('UTC'));

        if ($dueUtc <= $now) {
            throw new ValidationException(Translator::trans('tickets.follow_up.errors.due_at_must_be_future'));
        }

        $maxAllowed = $now->add(new DateInterval('P' . self::MAX_FUTURE_DAYS . 'D'));
        if ($dueUtc > $maxAllowed) {
            throw new ValidationException(
                Translator::trans('tickets.follow_up.errors.due_at_too_far', ['days' => self::MAX_FUTURE_DAYS])
            );
        }

        $note = $dto->note !== null ? trim($dto->note) : '';
        if ($note === '') {
            $note = null;
        } else {
            $len = function_exists('mb_strlen') ? mb_strlen($note, 'UTF-8') : strlen($note);
            if ($len > self::MAX_NOTE_LENGTH) {
                throw new ValidationException(
                    Translator::trans('tickets.follow_up.errors.note_too_long', ['max' => self::MAX_NOTE_LENGTH])
                );
            }
        }

        $actorName = $this->resolveActorName($dto->actorUserId);
        $ownTx     = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $existing = $followUpRepo->findActiveByTicketId($ticket->id);
            $audit    = $this->auditLogger ?? new AuditLoggerService(new AuditLogRepository($this->pdo), $clock);

            if ($existing !== null) {
                $newRescheduleCount = $existing->rescheduleCount;
                if ($existing->dueAt->format('Y-m-d H:i:s') !== $dueUtc->format('Y-m-d H:i:s') || $existing->isDue()) {
                    $newRescheduleCount++;
                }

                $history = $this->appendHistoryEntry($existing->history, [
                    'event'      => 'rescheduled',
                    'at'         => $now->format('Y-m-d H:i:s'),
                    'actor_id'   => $dto->actorUserId,
                    'actor_name' => $actorName,
                    'old_due_at' => $existing->dueAt->format('Y-m-d H:i:s'),
                    'new_due_at' => $dueUtc->format('Y-m-d H:i:s'),
                    'note'       => $note,
                ]);

                $followUpRepo->updateActive(
                    id:              $existing->id,
                    dueAtUtc:        $dueUtc,
                    note:            $note,
                    autoResumeOnDue: $dto->autoResumeOnDue,
                    cancelOnReply:   $dto->cancelOnReply,
                    updatedByUserId: $dto->actorUserId,
                    rescheduleCount: $newRescheduleCount,
                    historyJson:     $this->encodeHistory($history),
                    nowUtc:          $now,
                );
                $followUpId = $existing->id;

                $audit->record(new RecordAuditLogDto(
                    actorUserId: $dto->actorUserId,
                    entityType:  'ticket',
                    entityId:    $ticket->id,
                    action:      'ticket_follow_up_rescheduled',
                    oldValues:   [
                        'follow_up_id'       => $existing->id,
                        'status'             => $existing->status->value,
                        'due_at'             => $existing->dueAt->format('Y-m-d H:i:s'),
                        'note'               => $existing->note,
                        'auto_resume_on_due' => $existing->autoResumeOnDue,
                        'cancel_on_reply'    => $existing->cancelOnReply,
                    ],
                    newValues:   [
                        'follow_up_id'       => $existing->id,
                        'status'             => TicketFollowUpStatus::SCHEDULED->value,
                        'due_at'             => $dueUtc->format('Y-m-d H:i:s'),
                        'note'               => $note,
                        'auto_resume_on_due' => $dto->autoResumeOnDue,
                        'cancel_on_reply'    => $dto->cancelOnReply,
                        'reschedule_count'   => $newRescheduleCount,
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ));
            } else {
                $history = $this->appendHistoryEntry([], [
                    'event'      => 'created',
                    'at'         => $now->format('Y-m-d H:i:s'),
                    'actor_id'   => $dto->actorUserId,
                    'actor_name' => $actorName,
                    'new_due_at' => $dueUtc->format('Y-m-d H:i:s'),
                    'note'       => $note,
                ]);

                $followUpId = $followUpRepo->insert(
                    ticketId:        $ticket->id,
                    dueAtUtc:        $dueUtc,
                    note:            $note,
                    autoResumeOnDue: $dto->autoResumeOnDue,
                    cancelOnReply:   $dto->cancelOnReply,
                    createdByUserId: $dto->actorUserId,
                    historyJson:     $this->encodeHistory($history),
                    nowUtc:          $now,
                );

                $audit->record(new RecordAuditLogDto(
                    actorUserId: $dto->actorUserId,
                    entityType:  'ticket',
                    entityId:    $ticket->id,
                    action:      'ticket_follow_up_set',
                    oldValues:   null,
                    newValues:   [
                        'follow_up_id'       => $followUpId,
                        'status'             => TicketFollowUpStatus::SCHEDULED->value,
                        'due_at'             => $dueUtc->format('Y-m-d H:i:s'),
                        'note'               => $note,
                        'auto_resume_on_due' => $dto->autoResumeOnDue,
                        'cancel_on_reply'    => $dto->cancelOnReply,
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ));
            }

            $followUpRepo->syncTicketColumns(
                ticketId:         $ticket->id,
                followUpAtUtc:    $dueUtc,
                followUpStatus:   TicketFollowUpStatus::SCHEDULED,
                followUpSetAtUtc: $now,
            );

            try {
                if ($dto->actorUserId > 0) {
                    $ticketRepo->markTicketReadByUser($ticket->id, $dto->actorUserId, $now);
                }
            } catch (Throwable) {
            }

            if ($ownTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $fresh = $followUpRepo->findById($followUpId);
        if ($fresh === null) {
            throw new RuntimeException('Gespeicherte Wiedervorlage konnte nicht geladen werden.');
        }

        return $fresh;
    }

    /**
     * Markiert eine aktive Wiedervorlage manuell als erledigt oder hebt sie auf.
     */
    public function resolveFollowUp(ResolveTicketFollowUpDto $dto): TicketFollowUp
    {
        if ($this->pdo === null) {
            throw new RuntimeException('Datenbankverbindung für Ticket-Wiedervorlagen nicht verfügbar.');
        }

        $ticketRepo   = $this->resolveTicketRepository();
        $followUpRepo = $this->resolveFollowUpRepository();
        if ($ticketRepo === null || $followUpRepo === null || !$followUpRepo->hasTable()) {
            throw new RuntimeException('Wiedervorlage-Repository nicht verfügbar.');
        }

        $ticket = $ticketRepo->findById($dto->ticketId);
        if ($ticket === null) {
            throw new NotFoundException("Ticket #{$dto->ticketId} wurde nicht gefunden.");
        }

        $this->assertStaffCanModifyTicket($ticket, $dto->actorUserId, $dto->actorRole);

        $active = $followUpRepo->findActiveByTicketId($ticket->id);
        if ($active === null) {
            throw new ValidationException(Translator::trans('tickets.follow_up.errors.no_active_follow_up'));
        }

        $clock        = $this->clock ?? new SystemClock();
        $now          = $clock->now()->setTimezone(new DateTimeZone('UTC'));
        $targetStatus = $dto->asCancelled ? TicketFollowUpStatus::CANCELLED : TicketFollowUpStatus::COMPLETED;
        $reason       = $dto->asCancelled ? 'manual_cancelled' : 'manual_completed';
        $auditAction  = $dto->asCancelled ? 'ticket_follow_up_cancelled' : 'ticket_follow_up_completed';
        $actorName    = $this->resolveActorName($dto->actorUserId);

        $history = $this->appendHistoryEntry($active->history, [
            'event'      => $dto->asCancelled ? 'cancelled' : 'completed',
            'at'         => $now->format('Y-m-d H:i:s'),
            'actor_id'   => $dto->actorUserId,
            'actor_name' => $actorName,
            'reason'     => $reason,
        ]);

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $followUpRepo->markResolved(
                id:               $active->id,
                targetStatus:     $targetStatus,
                resolvedByUserId: $dto->actorUserId,
                resolutionReason: $reason,
                historyJson:      $this->encodeHistory($history),
                nowUtc:           $now,
            );

            $followUpRepo->syncTicketColumns($ticket->id, null, null, null);

            $audit = $this->auditLogger ?? new AuditLoggerService(new AuditLogRepository($this->pdo), $clock);
            $audit->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'ticket',
                entityId:    $ticket->id,
                action:      $auditAction,
                oldValues:   [
                    'follow_up_id' => $active->id,
                    'status'       => $active->status->value,
                    'due_at'       => $active->dueAt->format('Y-m-d H:i:s'),
                ],
                newValues:   [
                    'follow_up_id'      => $active->id,
                    'status'            => $targetStatus->value,
                    'resolution_reason' => $reason,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            try {
                if ($dto->actorUserId > 0) {
                    $ticketRepo->markTicketReadByUser($ticket->id, $dto->actorUserId, $now);
                }
            } catch (Throwable) {
            }

            if ($ownTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $followUpRepo->findById($active->id) ?? $active;
    }

    /**
     * Hebt eine aktive Wiedervorlage automatisch auf, wenn das Ticket gelöst oder geschlossen wird.
     * Tritt einer laufenden Transaktion bei.
     */
    public function autoResolveOnTicketClosure(
        int $ticketId,
        TicketStatus $targetStatus,
        ?int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?DateTimeImmutable $nowUtc = null,
    ): bool {
        if ($targetStatus->isOpen() || $this->pdo === null) {
            return false;
        }

        $followUpRepo = $this->resolveFollowUpRepository();
        if ($followUpRepo === null || !$followUpRepo->hasTable()) {
            return false;
        }

        $active = $followUpRepo->findActiveByTicketId($ticketId);
        if ($active === null) {
            return false;
        }

        $clock  = $this->clock ?? new SystemClock();
        $now    = ($nowUtc ?? $clock->now())->setTimezone(new DateTimeZone('UTC'));
        $reason = $targetStatus === TicketStatus::CLOSED ? 'ticket_closed' : 'ticket_resolved';

        $history = $this->appendHistoryEntry($active->history, [
            'event'      => 'auto_resolved',
            'at'         => $now->format('Y-m-d H:i:s'),
            'actor_id'   => $actorUserId,
            'actor_name' => $actorUserId !== null ? $this->resolveActorName($actorUserId) : null,
            'reason'     => $reason,
        ]);

        $followUpRepo->markResolved(
            id:               $active->id,
            targetStatus:     TicketFollowUpStatus::COMPLETED,
            resolvedByUserId: $actorUserId,
            resolutionReason: $reason,
            historyJson:      $this->encodeHistory($history),
            nowUtc:           $now,
        );
        $followUpRepo->syncTicketColumns($ticketId, null, null, null);

        $audit = $this->auditLogger ?? new AuditLoggerService(new AuditLogRepository($this->pdo), $clock);
        $audit->record(new RecordAuditLogDto(
            actorUserId: $actorUserId,
            entityType:  'ticket',
            entityId:    $ticketId,
            action:      'ticket_follow_up_auto_resolved',
            oldValues:   [
                'follow_up_id' => $active->id,
                'status'       => $active->status->value,
                'due_at'       => $active->dueAt->format('Y-m-d H:i:s'),
            ],
            newValues:   [
                'follow_up_id'      => $active->id,
                'status'            => TicketFollowUpStatus::COMPLETED->value,
                'resolution_reason' => $reason,
            ],
            ipAddress:   $ipAddress,
            userAgent:   $userAgent,
        ));

        return true;
    }

    /**
     * Hebt eine aktive Wiedervorlage bei eingehender verifizierter Antwort (`requester`, `co_requester`,
     * `known_contact`) automatisch auf, sofern `cancel_on_reply = true` gesetzt ist.
     * Interne Staff-Notizen und untrusted `third_party`-Quarantäne-Mails lösen kein Aufheben aus.
     */
    public function handleIncomingExternalReply(
        int $ticketId,
        ?int $actorUserId,
        string $participantRole,
        ?string $actorName = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?DateTimeImmutable $nowUtc = null,
    ): bool {
        if (!in_array($participantRole, ['requester', 'co_requester', 'known_contact'], true)) {
            return false;
        }
        if ($this->pdo === null) {
            return false;
        }

        $followUpRepo = $this->resolveFollowUpRepository();
        if ($followUpRepo === null || !$followUpRepo->hasTable()) {
            return false;
        }

        $active = $followUpRepo->findActiveByTicketId($ticketId);
        if ($active === null || !$active->cancelOnReply) {
            return false;
        }

        $clock = $this->clock ?? new SystemClock();
        $now   = ($nowUtc ?? $clock->now())->setTimezone(new DateTimeZone('UTC'));

        $history = $this->appendHistoryEntry($active->history, [
            'event'            => 'auto_resolved',
            'at'               => $now->format('Y-m-d H:i:s'),
            'actor_id'         => $actorUserId,
            'actor_name'       => $actorName,
            'reason'           => 'incoming_reply',
            'participant_role' => $participantRole,
        ]);

        $followUpRepo->markResolved(
            id:               $active->id,
            targetStatus:     TicketFollowUpStatus::COMPLETED,
            resolvedByUserId: $actorUserId,
            resolutionReason: 'incoming_reply',
            historyJson:      $this->encodeHistory($history),
            nowUtc:           $now,
        );
        $followUpRepo->syncTicketColumns($ticketId, null, null, null);

        $audit = $this->auditLogger ?? new AuditLoggerService(new AuditLogRepository($this->pdo), $clock);
        $audit->record(new RecordAuditLogDto(
            actorUserId: $actorUserId,
            entityType:  'ticket',
            entityId:    $ticketId,
            action:      'ticket_follow_up_auto_resolved',
            oldValues:   [
                'follow_up_id' => $active->id,
                'status'       => $active->status->value,
                'due_at'       => $active->dueAt->format('Y-m-d H:i:s'),
            ],
            newValues:   [
                'follow_up_id'      => $active->id,
                'status'            => TicketFollowUpStatus::COMPLETED->value,
                'resolution_reason' => 'incoming_reply',
                'participant_role'  => $participantRole,
            ],
            ipAddress:   $ipAddress,
            userAgent:   $userAgent,
        ));

        return true;
    }

    /**
     * Entfernt eine aktive Wiedervorlage optional während eines Service-Center-Transfers (z. B. in vertrauliches Center).
     * Tritt einer laufenden Transaktion bei.
     */
    public function removeForServiceCenterTransfer(
        int $ticketId,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?DateTimeImmutable $nowUtc = null,
    ): bool {
        if ($this->pdo === null) {
            return false;
        }

        $followUpRepo = $this->resolveFollowUpRepository();
        if ($followUpRepo === null || !$followUpRepo->hasTable()) {
            return false;
        }

        $active = $followUpRepo->findActiveByTicketId($ticketId);
        if ($active === null) {
            return false;
        }

        $clock = $this->clock ?? new SystemClock();
        $now   = ($nowUtc ?? $clock->now())->setTimezone(new DateTimeZone('UTC'));

        $history = $this->appendHistoryEntry($active->history, [
            'event'      => 'cancelled',
            'at'         => $now->format('Y-m-d H:i:s'),
            'actor_id'   => $actorUserId,
            'actor_name' => $this->resolveActorName($actorUserId),
            'reason'     => 'service_center_transfer',
        ]);

        $followUpRepo->markResolved(
            id:               $active->id,
            targetStatus:     TicketFollowUpStatus::CANCELLED,
            resolvedByUserId: $actorUserId,
            resolutionReason: 'service_center_transfer',
            historyJson:      $this->encodeHistory($history),
            nowUtc:           $now,
        );
        $followUpRepo->syncTicketColumns($ticketId, null, null, null);

        $audit = $this->auditLogger ?? new AuditLoggerService(new AuditLogRepository($this->pdo), $clock);
        $audit->record(new RecordAuditLogDto(
            actorUserId: $actorUserId,
            entityType:  'ticket',
            entityId:    $ticketId,
            action:      'ticket_follow_up_cancelled',
            oldValues:   [
                'follow_up_id' => $active->id,
                'status'       => $active->status->value,
                'due_at'       => $active->dueAt->format('Y-m-d H:i:s'),
            ],
            newValues:   [
                'follow_up_id'      => $active->id,
                'status'            => TicketFollowUpStatus::CANCELLED->value,
                'resolution_reason' => 'service_center_transfer',
            ],
            ipAddress:   $ipAddress,
            userAgent:   $userAgent,
        ));

        return true;
    }

    // =========================================================================
    // 5. ZYKLISCHE VERARBEITUNG (CLI-WORKER cli/cron_ticket_follow_up.php)
    // =========================================================================

    public function processDueFollowUps(?DateTimeImmutable $nowUtc = null): TicketFollowUpRunResultDto
    {
        if ($this->pdo === null) {
            return new TicketFollowUpRunResultDto();
        }

        $config = $this->getConfiguration();
        if (!$config->enabled) {
            return new TicketFollowUpRunResultDto(skippedDisabled: 1);
        }

        $followUpRepo = $this->resolveFollowUpRepository();
        $ticketRepo   = $this->resolveTicketRepository();
        if ($followUpRepo === null || $ticketRepo === null || !$followUpRepo->hasTable()) {
            return new TicketFollowUpRunResultDto();
        }

        $clock      = $this->clock ?? new SystemClock();
        $now        = ($nowUtc ?? $clock->now())->setTimezone(new DateTimeZone('UTC'));
        $candidates = $followUpRepo->findScheduledDueBefore($now, 200);

        $checked       = 0;
        $triggered     = 0;
        $autoResumed   = 0;
        $emailsQueued  = 0;
        $cleanedClosed = 0;
        $conflicts     = 0;

        foreach ($candidates as $followUp) {
            $checked++;
            $outcome = $this->triggerSingleFollowUp($followUp, $now);
            match ($outcome['status']) {
                'triggered'      => $triggered++,
                'cleaned_closed' => $cleanedClosed++,
                default          => $conflicts++,
            };
            if ($outcome['auto_resumed']) {
                $autoResumed++;
            }
            $emailsQueued += $outcome['emails_queued'];
        }

        return new TicketFollowUpRunResultDto(
            checked:       $checked,
            triggered:     $triggered,
            autoResumed:   $autoResumed,
            emailsQueued:  $emailsQueued,
            cleanedClosed: $cleanedClosed,
            conflicts:     $conflicts,
        );
    }

    /**
     * @return array{status: 'triggered'|'cleaned_closed'|'conflict', auto_resumed: bool, emails_queued: int}
     */
    private function triggerSingleFollowUp(TicketFollowUp $followUp, DateTimeImmutable $now): array
    {
        if ($this->pdo === null) {
            return ['status' => 'conflict', 'auto_resumed' => false, 'emails_queued' => 0];
        }

        $followUpRepo = $this->resolveFollowUpRepository();
        $ticketRepo   = $this->resolveTicketRepository();
        if ($followUpRepo === null || $ticketRepo === null) {
            return ['status' => 'conflict', 'auto_resumed' => false, 'emails_queued' => 0];
        }

        $clock          = $this->clock ?? new SystemClock();
        $instanceLocale = $this->resolveInstanceDefaultLocale();
        $didAutoResume  = false;
        $previousStatus = null;
        $updatedTicket  = null;
        $emailsQueued   = 0;
        $commentBody    = '';

        $this->pdo->beginTransaction();
        try {
            $ticket = $ticketRepo->findById($followUp->ticketId);
            if ($ticket === null || !$ticket->status->isOpen()) {
                $reason = $ticket !== null && $ticket->status === TicketStatus::RESOLVED ? 'ticket_resolved' : 'ticket_closed';
                $history = $this->appendHistoryEntry($followUp->history, [
                    'event'  => 'auto_resolved',
                    'at'     => $now->format('Y-m-d H:i:s'),
                    'reason' => $reason,
                ]);
                $followUpRepo->markResolved(
                    id:               $followUp->id,
                    targetStatus:     TicketFollowUpStatus::COMPLETED,
                    resolvedByUserId: null,
                    resolutionReason: $reason,
                    historyJson:      $this->encodeHistory($history),
                    nowUtc:           $now,
                );
                if ($ticket !== null) {
                    $followUpRepo->syncTicketColumns($ticket->id, null, null, null);
                }
                $this->pdo->commit();
                return ['status' => 'cleaned_closed', 'auto_resumed' => false, 'emails_queued' => 0];
            }

            $shouldAutoResume = $followUp->autoResumeOnDue && $ticket->status->pausesSla();
            $history = $this->appendHistoryEntry($followUp->history, [
                'event'        => 'due',
                'at'           => $now->format('Y-m-d H:i:s'),
                'auto_resumed' => $shouldAutoResume,
            ]);

            // Atomarer Idempotenz-Claim verhindert Doppelauslösung bei parallelen Worker-Läufen
            $claimed = $followUpRepo->claimScheduledAsDue($followUp->id, $this->encodeHistory($history), $now);
            if (!$claimed) {
                $this->pdo->rollBack();
                return ['status' => 'conflict', 'auto_resumed' => false, 'emails_queued' => 0];
            }

            $followUpRepo->syncTicketColumns(
                ticketId:         $ticket->id,
                followUpAtUtc:    $followUp->dueAt,
                followUpStatus:   TicketFollowUpStatus::DUE,
                followUpSetAtUtc: $ticket->followUpSetAt ?? $followUp->updatedAt,
            );

            if ($shouldAutoResume) {
                $previousStatus = $ticket->status;
                $resumed = $ticketRepo->updateStatusWithOptimisticLock(
                    ticketId:          $ticket->id,
                    newStatus:         TicketStatus::IN_PROGRESS,
                    resolutionSummary: $ticket->resolutionSummary,
                    resolvedAtUtc:     $ticket->resolvedAt,
                    closedAtUtc:       $ticket->closedAt,
                    expectedVersion:   $ticket->version,
                    nowUtc:            $now,
                );
                if (!$resumed) {
                    $this->pdo->rollBack();
                    return ['status' => 'conflict', 'auto_resumed' => false, 'emails_queued' => 0];
                }
                $didAutoResume = true;
            }

            $commentBody  = $this->buildDueSystemComment($followUp, $didAutoResume, $previousStatus, $instanceLocale);
            $systemAuthor = Translator::trans('tickets.auto_close.system_author_name', [], $instanceLocale);

            // Interner Systemkommentar (author_id = NULL, is_internal = true -> für Melder unsichtbar)
            $ticketRepo->insertSystemComment(
                ticketId:   $ticket->id,
                body:       $commentBody,
                nowUtc:     $now,
                isInternal: true,
            );

            // Ticket-Aktivität aktualisieren -> Ticket rutscht in „Aktion erforderlich“ / „Ungelesen“ nach oben
            try {
                $ticketRepo->recordTicketActivity(
                    ticketId:    $ticket->id,
                    nowUtc:      $now,
                    authorName:  $systemAuthor,
                    isRequester: false,
                );
            } catch (Throwable) {
            }

            $updatedTicket = $ticketRepo->findById($ticket->id) ?? $ticket;
            $emailsQueued  = $this->enqueueDueNotificationMails($updatedTicket, $followUp, $didAutoResume, $now);
            $followUpRepo->markNotified($followUp->id, $now);

            $audit = $this->auditLogger ?? new AuditLoggerService(new AuditLogRepository($this->pdo), $clock);
            $audit->record(new RecordAuditLogDto(
                actorUserId: null,
                entityType:  'ticket',
                entityId:    $ticket->id,
                action:      'ticket_follow_up_due',
                oldValues:   [
                    'follow_up_id' => $followUp->id,
                    'status'       => $ticket->status->value,
                    'due_at'       => $followUp->dueAt->format('Y-m-d H:i:s'),
                ],
                newValues:   [
                    'follow_up_id'  => $followUp->id,
                    'status'        => $updatedTicket->status->value,
                    'auto_resumed'  => $didAutoResume,
                    'emails_queued' => $emailsQueued,
                ],
                ipAddress:   null,
                userAgent:   'CLI/cron_ticket_follow_up',
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        // Domain-Event erst nach Commit feuern (ARCH-05): SLA-Uhr läuft wieder an, Melder-Mail bleibt unterdrückt!
        if ($didAutoResume && $previousStatus !== null && $updatedTicket !== null && $this->eventDispatcher !== null) {
            $this->eventDispatcher->dispatch(new TicketStatusChangedEvent(
                ticket:                        $updatedTicket,
                previousStatus:                $previousStatus,
                newStatus:                     TicketStatus::IN_PROGRESS,
                actorUserId:                   null,
                comment:                       $commentBody,
                occurredAt:                    $now,
                ipAddress:                     null,
                userAgent:                     'CLI/cron_ticket_follow_up',
                isAutoClose:                   false,
                suppressRequesterNotification: true,
            ));
        }

        return [
            'status'        => 'triggered',
            'auto_resumed'  => $didAutoResume,
            'emails_queued' => $emailsQueued,
        ];
    }

    // =========================================================================
    // 6. EMPFÄNGER-AUFLÖSUNG (FAIL-CLOSED), E-MAILS & HILFSMETHODEN
    // =========================================================================

    /**
     * Ermittelt berechtigte E-Mail-Empfänger strikt fail-closed gegen aktuelle Aktivität und
     * Service-Center-Mitgliedschaft (inkl. Vertraulichkeitssperre nach Transfers):
     * 1. Aktuell zugewiesener Bearbeiter (sofern aktiv, Staff, kein Revisor & im Ziel-Center berechtigt)
     * 2. Fallback: aktive Service-Center-Teamleads
     * 3. Fallback: alle aktiven Staff-Mitglieder des Service-Centers
     *
     * @return list<User>
     */
    public function resolveDueNotificationRecipients(Ticket $ticket): array
    {
        $userRepo = $this->resolveUserRepository();
        if ($userRepo === null) {
            return [];
        }

        $centerRepo = $this->resolveServiceCenterRepository();
        $center     = ($centerRepo !== null && $ticket->serviceCenterId > 0)
            ? $centerRepo->findById($ticket->serviceCenterId)
            : null;
        $isConfidential = $center !== null && $center->isConfidential;

        // 1. Zugewiesener Bearbeiter prüfen
        if ($ticket->assignedAgentId !== null && $ticket->assignedAgentId > 0) {
            $agent = $userRepo->findById($ticket->assignedAgentId);
            if ($agent !== null && $this->isUserEligibleDueRecipient($agent, $ticket->serviceCenterId, $isConfidential, $centerRepo, $userRepo)) {
                return [$agent];
            }
        }

        if ($centerRepo === null || $ticket->serviceCenterId <= 0) {
            return [];
        }

        // 2. Fallback: Service-Center-Teamleads
        $leadIds = [];
        try {
            $leadIds = $centerRepo->findLeadUserIds($ticket->serviceCenterId);
        } catch (Throwable) {
        }

        $leads = $this->loadEligibleUsersByIds($leadIds, $ticket->serviceCenterId, $isConfidential, $centerRepo, $userRepo);
        if ($leads !== []) {
            return $leads;
        }

        // 3. Fallback: alle aktiven Staff-Mitglieder des Service-Centers
        $memberIds = [];
        try {
            $memberIds = $centerRepo->findAssignedUserIds($ticket->serviceCenterId);
        } catch (Throwable) {
        }

        return $this->loadEligibleUsersByIds($memberIds, $ticket->serviceCenterId, $isConfidential, $centerRepo, $userRepo);
    }

    private function isUserEligibleDueRecipient(
        User $user,
        int $serviceCenterId,
        bool $isConfidential,
        ?ServiceCenterRepository $centerRepo,
        UserRepository $userRepo,
    ): bool {
        if (!$user->isActive || !$user->role->isStaff() || $user->role->isReadOnly() || trim($user->email) === '') {
            return false;
        }

        if ($centerRepo === null || $serviceCenterId <= 0) {
            return true;
        }

        if ($user->isSystemAdmin()) {
            return true;
        }

        if ($centerRepo->isUserAssignedToCenter($serviceCenterId, $user->id)) {
            return true;
        }

        if ($isConfidential) {
            // Vertrauliche Service-Center: niemals über service_center.view_all ohne direkte Mitgliedschaft
            return false;
        }

        $perms = $userRepo->findPermissionSlugsByRoleId($user->roleId);
        return in_array('service_center.view_all', $perms, true);
    }

    /**
     * @param list<int> $userIds
     * @return list<User>
     */
    private function loadEligibleUsersByIds(
        array $userIds,
        int $serviceCenterId,
        bool $isConfidential,
        ServiceCenterRepository $centerRepo,
        UserRepository $userRepo,
    ): array {
        $result = [];
        $seen   = [];
        foreach ($userIds as $uid) {
            $uid = (int) $uid;
            if ($uid <= 0 || isset($seen[$uid])) {
                continue;
            }
            $seen[$uid] = true;
            $user = $userRepo->findById($uid);
            if ($user !== null && $this->isUserEligibleDueRecipient($user, $serviceCenterId, $isConfidential, $centerRepo, $userRepo)) {
                $result[] = $user;
            }
        }
        return $result;
    }

    private function enqueueDueNotificationMails(
        Ticket $ticket,
        TicketFollowUp $followUp,
        bool $didAutoResume,
        DateTimeImmutable $now,
    ): int {
        $slaRepo = $this->resolveSlaRepository();
        if ($slaRepo === null) {
            return 0;
        }

        $recipients = $this->resolveDueNotificationRecipients($ticket);
        if ($recipients === []) {
            return 0;
        }

        $ticketUrl = $this->buildTicketDeepLink($ticket->id);
        $queued    = 0;

        foreach ($recipients as $recipient) {
            if (
                $this->notificationPreferenceService !== null
                && !$this->notificationPreferenceService->shouldSendEmail($recipient->id, NotificationEvent::TICKET_FOLLOW_UP_DUE)
            ) {
                continue;
            }

            $targetLocale = $this->resolveRecipientLocale($recipient->locale);
            $rendered = LocaleContext::runWithLocale($targetLocale, function () use ($ticket, $followUp, $recipient, $didAutoResume, $ticketUrl, $targetLocale): array {
                $vars = [
                    'recipient_name'     => $recipient->fullName(),
                    'ticket_number'      => $ticket->ticketNumber,
                    'ticket_title'       => $ticket->title,
                    'ticket_status'      => $ticket->status->label($targetLocale),
                    'ticket_priority'    => $ticket->priority->label($targetLocale),
                    'follow_up_due_at'   => LocaleFormatter::formatDateTime($followUp->dueAt, false, '', $targetLocale),
                    'follow_up_note'     => $followUp->note ?? '',
                    'note_block'         => $followUp->note !== null && trim($followUp->note) !== '',
                    'auto_resumed_block' => $didAutoResume,
                    'ticket_url'         => $ticketUrl,
                ];

                return $this->renderTemplate(SystemEmailTemplate::TICKET_FOLLOW_UP_DUE, $vars, $ticket->serviceCenterId, $targetLocale);
            });

            if (!$rendered['shouldSend']) {
                continue;
            }

            $messageId = $this->buildOpaqueMessageId(sprintf('ticket-%d-followup-%d-u%d-%s', $ticket->id, $followUp->id, $recipient->id, $now->format('U')));
            $slaRepo->enqueueMail(new EnqueueMailDto(
                ticketId:        $ticket->id,
                recipientEmail:  $recipient->email,
                recipientName:   $recipient->fullName(),
                subject:         $rendered['subject'],
                bodyText:        $rendered['body'],
                eventName:       NotificationEvent::TICKET_FOLLOW_UP_DUE->value,
                messageIdHeader: $messageId,
                inReplyToHeader: null,
                serviceCenterId: $ticket->serviceCenterId,
            ), $now);

            $queued++;
        }

        return $queued;
    }

    /**
     * @param array<string, mixed> $vars
     * @return array{subject: string, body: string, shouldSend: bool}
     */
    private function renderTemplate(
        SystemEmailTemplate $template,
        array $vars,
        ?int $serviceCenterId,
        string $locale,
    ): array {
        if ($this->emailTemplateService !== null) {
            return $this->emailTemplateService->render($template, $vars, $serviceCenterId, $locale);
        }

        $subject = EmailTemplateService::interpolate($template->defaultSubject($locale), $vars);
        $body    = EmailTemplateService::interpolate($template->defaultBody($locale), $vars);

        return [
            'subject'    => $subject,
            'body'       => $body,
            'shouldSend' => true,
        ];
    }

    private function buildDueSystemComment(
        TicketFollowUp $followUp,
        bool $didAutoResume,
        ?TicketStatus $previousStatus,
        string $locale,
    ): string {
        $dueFormatted = LocaleFormatter::formatDateTime($followUp->dueAt, false, '', $locale);
        $lines = [
            Translator::trans('tickets.follow_up.system_comment_due', ['due_at' => $dueFormatted], $locale),
        ];

        if ($didAutoResume && $previousStatus !== null) {
            $lines[] = Translator::trans('tickets.follow_up.system_comment_auto_resumed', [
                'from' => $previousStatus->label($locale),
                'to'   => TicketStatus::IN_PROGRESS->label($locale),
            ], $locale);
        }

        if ($followUp->note !== null && trim($followUp->note) !== '') {
            $lines[] = Translator::trans('tickets.follow_up.system_comment_note', ['note' => trim($followUp->note)], $locale);
        }

        return implode("\n", $lines);
    }

    public function assertStaffCanModifyTicket(Ticket $ticket, int $actorUserId, UserRole $actorRole): void
    {
        if ($actorUserId <= 0 || !$actorRole->isStaff() || $actorRole->isReadOnly()) {
            throw new AuthorizationException(Translator::trans('tickets.follow_up.errors.unauthorized'));
        }

        $userRepo = $this->resolveUserRepository();
        $user     = $userRepo?->findById($actorUserId);
        if ($user === null || !$user->isActive || !$user->role->isStaff() || $user->role->isReadOnly()) {
            throw new AuthorizationException(Translator::trans('tickets.follow_up.errors.unauthorized'));
        }

        if (!$user->isSystemAdmin()) {
            $perms = $userRepo->findPermissionSlugsByRoleId($user->roleId);
            if (!in_array('ticket.work', $perms, true)) {
                throw new AuthorizationException(Translator::trans('tickets.follow_up.errors.unauthorized'));
            }

            $centerRepo = $this->resolveServiceCenterRepository();
            if ($centerRepo !== null && $ticket->serviceCenterId > 0) {
                $center = $centerRepo->findById($ticket->serviceCenterId);
                $isMember = $centerRepo->isUserAssignedToCenter($ticket->serviceCenterId, $user->id);
                if ($center !== null && $center->isConfidential) {
                    if (!$isMember) {
                        throw new AuthorizationException(Translator::trans('tickets.follow_up.errors.unauthorized'));
                    }
                } elseif (!$isMember && !in_array('service_center.view_all', $perms, true)) {
                    throw new AuthorizationException(Translator::trans('tickets.follow_up.errors.unauthorized'));
                }
            }
        }
    }

    /**
     * @return array{timezone: DateTimeZone, business_days: list<int>, full_holidays: array<string, bool>, is_24x7: bool}
     */
    private function resolveCalendarContext(?Ticket $ticket, DateTimeZone $defaultTz): array
    {
        $profile = null;
        $slaRepo = $this->resolveSlaRepository();

        if ($slaRepo !== null) {
            try {
                if ($ticket !== null && $ticket->slaProfileId !== null && !$ticket->isSlaExempt) {
                    $profile = $slaRepo->findProfileById($ticket->slaProfileId);
                } elseif ($ticket !== null && $ticket->serviceCenterId > 0) {
                    $centerRepo = $this->resolveServiceCenterRepository();
                    $center = $centerRepo?->findById($ticket->serviceCenterId);
                    if ($center !== null && $center->defaultSlaProfileId !== null) {
                        $profile = $slaRepo->findProfileById($center->defaultSlaProfileId);
                    }
                }
            } catch (Throwable) {
                $profile = null;
            }
        }

        $tz           = $defaultTz;
        $businessDays = [1, 2, 3, 4, 5];
        $calendarCode = 'DE-BUND';
        $is24x7       = false;

        if ($profile instanceof SlaProfile) {
            try {
                $tz = new DateTimeZone($profile->timezone);
            } catch (Throwable) {
                $tz = $defaultTz;
            }
            if ($profile->businessDays !== []) {
                $businessDays = $profile->businessDays;
            }
            if (trim($profile->calendarCode) !== '') {
                $calendarCode = $profile->calendarCode;
            }
            $is24x7 = $profile->is24x7;
        }

        $fullHolidays = [];
        if (!$is24x7 && $slaRepo !== null) {
            try {
                $holidays = $slaRepo->findHolidaysByCalendar($calendarCode);
                foreach ($holidays as $holiday) {
                    if ($holiday instanceof Holiday && !$holiday->isHalfDay) {
                        $fullHolidays[$holiday->holidayDate] = true;
                    }
                }
            } catch (Throwable) {
            }
        }

        return [
            'timezone'      => $tz,
            'business_days' => $businessDays,
            'full_holidays' => $fullHolidays,
            'is_24x7'       => $is24x7,
        ];
    }

    /**
     * @param list<int>          $businessDays
     * @param array<string,bool> $fullHolidays
     */
    private function isBusinessDay(DateTimeImmutable $localDate, array $businessDays, array $fullHolidays): bool
    {
        $isoDay = (int) $localDate->format('N');
        if (!in_array($isoDay, $businessDays, true)) {
            return false;
        }
        return !isset($fullHolidays[$localDate->format('Y-m-d')]);
    }

    /**
     * @param list<int>          $businessDays
     * @param array<string,bool> $fullHolidays
     */
    private function snapToNextBusinessDay(DateTimeImmutable $localDate, array $businessDays, array $fullHolidays): DateTimeImmutable
    {
        $cursor = $localDate;
        $guard  = 0;
        while (!$this->isBusinessDay($cursor, $businessDays, $fullHolidays) && $guard < 60) {
            $guard++;
            $cursor = $cursor->add(new DateInterval('P1D'));
        }
        return $cursor;
    }

    /**
     * @param list<array<string, mixed>> $history
     * @param array<string, mixed>       $entry
     * @return list<array<string, mixed>>
     */
    private function appendHistoryEntry(array $history, array $entry): array
    {
        $history[] = $entry;
        if (count($history) > self::MAX_HISTORY_ENTRIES) {
            $history = array_slice($history, -self::MAX_HISTORY_ENTRIES);
        }
        return array_values($history);
    }

    /**
     * @param list<array<string, mixed>> $history
     */
    private function encodeHistory(array $history): string
    {
        return json_encode($history, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    private function resolveActorName(int $userId): ?string
    {
        if ($userId <= 0) {
            return null;
        }
        try {
            $user = $this->resolveUserRepository()?->findById($userId);
            return $user?->fullName();
        } catch (Throwable) {
            return null;
        }
    }

    private function upsertSetting(string $key, string $value, string $description): void
    {
        if ($this->pdo === null) {
            return;
        }

        $check = $this->pdo->prepare("SELECT COUNT(*) FROM `system_settings` WHERE `setting_key` = :key");
        $check->execute([':key' => $key]);
        $exists = (int) $check->fetchColumn() > 0;

        if ($exists) {
            $upd = $this->pdo->prepare("UPDATE `system_settings` SET `setting_value` = :val WHERE `setting_key` = :key");
            $upd->execute([':val' => $value, ':key' => $key]);
            return;
        }

        $ins = $this->pdo->prepare("
            INSERT INTO `system_settings` (`setting_key`, `setting_value`, `description`)
            VALUES (:key, :val, :desc)
        ");
        $ins->execute([
            ':key'  => $key,
            ':val'  => $value,
            ':desc' => $description,
        ]);
    }

    private function resolveTicketRepository(): ?TicketRepository
    {
        if ($this->ticketRepository !== null) {
            return $this->ticketRepository;
        }
        return $this->pdo !== null ? new TicketRepository($this->pdo) : null;
    }

    private function resolveFollowUpRepository(): ?TicketFollowUpRepository
    {
        if ($this->followUpRepository !== null) {
            return $this->followUpRepository;
        }
        return $this->pdo !== null ? new TicketFollowUpRepository($this->pdo) : null;
    }

    private function resolveSlaRepository(): ?SlaRepository
    {
        if ($this->slaRepository !== null) {
            return $this->slaRepository;
        }
        return $this->pdo !== null ? new SlaRepository($this->pdo) : null;
    }

    private function resolveUserRepository(): ?UserRepository
    {
        if ($this->userRepository !== null) {
            return $this->userRepository;
        }
        return $this->pdo !== null ? new UserRepository($this->pdo) : null;
    }

    private function resolveServiceCenterRepository(): ?ServiceCenterRepository
    {
        if ($this->serviceCenterRepository !== null) {
            return $this->serviceCenterRepository;
        }
        return $this->pdo !== null ? new ServiceCenterRepository($this->pdo) : null;
    }

    private function buildTicketDeepLink(int $ticketId): string
    {
        $baseUrl = rtrim((string) Env::get('APP_URL', 'http://localhost'), '/');
        return $baseUrl . '/tickets/' . $ticketId;
    }

    private function buildOpaqueMessageId(string $seed): string
    {
        $host = parse_url((string) Env::get('APP_URL', 'http://serviceanker.local'), PHP_URL_HOST);
        $domain = is_string($host) && $host !== '' ? $host : 'serviceanker.local';
        return sprintf('<%s@%s>', hash('sha256', $seed), $domain);
    }

    private function resolveRecipientLocale(?string $userLocale): string
    {
        if ($userLocale !== null && LocaleRegistry::has($userLocale)) {
            return $userLocale;
        }
        return $this->resolveInstanceDefaultLocale();
    }

    private function resolveInstanceDefaultLocale(): string
    {
        if ($this->localeService !== null) {
            return $this->localeService->getInstanceDefaultLocale();
        }
        return LocaleRegistry::DEFAULT_FALLBACK_LOCALE;
    }

    public static function isValidTimeString(string $value): bool
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
    }

    private static function parseBool(string $raw): bool
    {
        return in_array(strtolower(trim($raw)), ['1', 'true', 'yes', 'on'], true);
    }
}
