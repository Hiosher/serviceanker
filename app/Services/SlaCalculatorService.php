<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Env;
use App\Core\EventDispatcher;
use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\Core\Translator;
use App\DTOs\CreateHolidayDto;
use App\DTOs\CreateRoutingRuleDto;
use App\DTOs\EnqueueMailDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SlaMetricsDto;
use App\DTOs\UpdateHolidayDto;
use App\DTOs\UpdateRoutingRuleDto;
use App\DTOs\UpdateSlaProfileDto;
use App\Enums\SlaStatus;
use App\Enums\SystemEmailTemplate;
use App\Events\SlaBreachedEvent;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Holiday;
use App\Models\MailQueueItem;
use App\Models\RoutingRule;
use App\Models\ServiceIncidentBroadcast;
use App\Models\SlaPause;
use App\Models\SlaProfile;
use App\Models\Ticket;
use App\Repositories\MailCenterProfileRepository;
use App\Repositories\SlaRepository;
use App\Repositories\StatusPageRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\NotificationPreferenceService;
use App\Services\ServiceCenterScopeService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Präzise Netto-SLA-Kalkulations-Engine (Meilenstein 3 / Architekturregel 6).
 *
 * Berechnet Reaktions- und Lösungszeiten (Response & Resolution Time) unter Berücksichtigung:
 * - Definierter Geschäftszeiten (Service Hours, z.B. Mo–Fr 08:00–17:00 Uhr)
 * - Service-Zeitzonen (z.B. Europe/Berlin vs. UTC-Persistenz)
 * - Regionaler Feiertagskalender (inkl. halber Arbeitstage wie Heiligabend/Silvester)
 * - SLA-Pause-Logik nach dem Stop-Watch-Prinzip bei Pending-Status (Warten auf Kunde / Drittanbieter)
 * - Determinierte SLA-Pausierung durch Wartungsfenster (F-009)
 */
final readonly class SlaCalculatorService
{
    private DateTimeZone $utc;

    public function __construct(
        private ClockInterface $clock,
        private ?SlaRepository $slaRepository = null,
        private ?TicketRepository $ticketRepository = null,
        private ?UserRepository $userRepository = null,
        private ?AuditLoggerService $auditLogger = null,
        private ?PDO $pdo = null,
        private ?StatusPageRepository $statusPageRepository = null,
        private ?EventDispatcher $eventDispatcher = null,
        private ?NotificationPreferenceService $notificationPreferenceService = null,
        private ?EmailTemplateService $emailTemplateService = null,
        private ?LocaleService $localeService = null,
        private ?ServiceCenterScopeService $scopeService = null,
        private ?MailCenterProfileRepository $mailCenterProfileRepository = null,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    // =========================================================================
    // 1. SLA-PROFILE, FEIERTAGSKALENDER & ROUTING-REGELN (CRUD)
    // =========================================================================

    /**
     * @return list<SlaProfile>
     */
    public function listAllProfiles(): array
    {
        return $this->slaRepository !== null ? $this->slaRepository->findAllProfiles() : [];
    }

    /**
     * @return list<Holiday>
     */
    public function listHolidays(string $calendarCode = 'DE-BUND'): array
    {
        return $this->slaRepository !== null ? $this->slaRepository->findHolidaysByCalendar($calendarCode) : [];
    }

    /**
     * @return list<RoutingRule>
     */
    public function listActiveRoutingRules(): array
    {
        return $this->slaRepository !== null ? $this->slaRepository->findActiveRoutingRules() : [];
    }

    /**
     * @return list<RoutingRule>
     */
    public function listAllRoutingRules(): array
    {
        return $this->slaRepository !== null ? $this->slaRepository->findAllRoutingRules() : [];
    }

    /**
     * @return list<MailQueueItem>
     */
    public function listRecentMailQueue(int $limit = 15): array
    {
        return $this->slaRepository !== null ? $this->slaRepository->findRecentMailQueue($limit) : [];
    }

    /**
     * Aktualisiert ein SLA-Profil atomar inklusive Audit-Log-Eintrag (Architekturregel 5).
     */
    public function updateSlaProfile(UpdateSlaProfileDto $dto): SlaProfile
    {
        if ($this->slaRepository === null || $this->auditLogger === null || $this->pdo === null) {
            throw new RuntimeException('Datenbank-Repositories für SLA-Verwaltung nicht initialisiert.');
        }

        $profile = $this->slaRepository->findProfileById($dto->profileId);
        if ($profile === null) {
            throw new NotFoundException('Das angeforderte SLA-Profil existiert nicht.');
        }

        if ($dto->responseTimeMinutes < 1 || $dto->resolutionTimeMinutes < $dto->responseTimeMinutes) {
            throw new ValidationException('Die Netto-Lösungszeit muss größer oder gleich der Netto-Reaktionszeit (min. 1 Minute) sein.');
        }

        if ($dto->warningThresholdPercent < 10 || $dto->warningThresholdPercent > 99) {
            throw new ValidationException('Die SLA-Vorwarnstufe muss zwischen 10 % und 99 % liegen.');
        }

        $startTime = trim($dto->workStartTime);
        $endTime = trim($dto->workEndTime);
        if (!$dto->is24x7 && $startTime >= $endTime) {
            throw new ValidationException('Das Arbeitszeitende muss nach dem Arbeitszeitbeginn liegen.');
        }

        $businessDays = $dto->businessDays;
        if ($businessDays !== null) {
            foreach ($businessDays as $day) {
                if ($day < 1 || $day > 7) {
                    throw new ValidationException('Wochentage müssen zwischen 1 (Montag) und 7 (Sonntag) liegen.');
                }
            }
        }

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->slaRepository->updateProfile(
                id:                      $profile->id,
                responseTimeMinutes:     $dto->responseTimeMinutes,
                resolutionTimeMinutes:   $dto->resolutionTimeMinutes,
                warningThresholdPercent: $dto->warningThresholdPercent,
                workStartTime:           $startTime,
                workEndTime:             $endTime,
                is24x7:                  $dto->is24x7,
                nowUtc:                  $now,
                name:                    $dto->name,
                businessDays:            $businessDays,
                timezone:                $dto->timezone,
                calendarCode:            $dto->calendarCode,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'sla_profile',
                entityId:    $profile->id,
                action:      'sla_profile_updated',
                oldValues:   [
                    'name'                      => $profile->name,
                    'response_time_minutes'     => $profile->responseTimeMinutes,
                    'resolution_time_minutes'   => $profile->resolutionTimeMinutes,
                    'warning_threshold_percent' => $profile->warningThresholdPercent,
                    'work_start_time'           => $profile->workStartTime,
                    'work_end_time'             => $profile->workEndTime,
                    'is_24x7'                   => $profile->is24x7,
                    'business_days'             => $profile->businessDays,
                    'timezone'                  => $profile->timezone,
                    'calendar_code'             => $profile->calendarCode,
                ],
                newValues:   [
                    'name'                      => $dto->name ?? $profile->name,
                    'response_time_minutes'     => $dto->responseTimeMinutes,
                    'resolution_time_minutes'   => $dto->resolutionTimeMinutes,
                    'warning_threshold_percent' => $dto->warningThresholdPercent,
                    'work_start_time'           => $startTime,
                    'work_end_time'             => $endTime,
                    'is_24x7'                   => $dto->is24x7,
                    'business_days'             => $businessDays ?? $profile->businessDays,
                    'timezone'                  => $dto->timezone ?? $profile->timezone,
                    'calendar_code'             => $dto->calendarCode ?? $profile->calendarCode,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->slaRepository->findProfileById($profile->id) ?? $profile;
    }

    /**
     * Fügt einen neuen Feiertag in den regionalen Feiertagskalender atomar mit Audit-Log ein.
     */
    public function createHoliday(CreateHolidayDto $dto): int
    {
        if ($this->slaRepository === null || $this->auditLogger === null || $this->pdo === null) {
            throw new RuntimeException('Datenbank-Repositories für Feiertagskalender nicht initialisiert.');
        }

        $name         = trim($dto->name);
        $calendarCode = strtoupper(trim($dto->calendarCode));
        $holidayDate  = trim($dto->holidayDate);

        if ($name === '' || strlen($name) > 120) {
            throw new ValidationException('Bitte eine gültige Bezeichnung für den Feiertag angeben.');
        }

        $parsedDate = DateTimeImmutable::createFromFormat('Y-m-d', $holidayDate, $this->utc);
        if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $holidayDate) {
            throw new ValidationException('Bitte ein gültiges Datum im Format YYYY-MM-DD angeben.');
        }

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $holidayId = $this->slaRepository->insertHoliday(
                calendarCode: $calendarCode !== '' ? $calendarCode : 'DE-BUND',
                holidayDate:  $holidayDate,
                name:         $name,
                isHalfDay:    $dto->isHalfDay,
                nowUtc:       $now,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'holiday',
                entityId:    max(1, $holidayId),
                action:      'holiday_upserted',
                oldValues:   null,
                newValues:   [
                    'calendar_code' => $calendarCode,
                    'holiday_date'  => $holidayDate,
                    'name'          => $name,
                    'is_half_day'   => $dto->isHalfDay,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();
            return $holidayId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function findHolidayById(int $id): ?Holiday
    {
        return $this->slaRepository !== null ? $this->slaRepository->findHolidayById($id) : null;
    }

    public function updateHoliday(UpdateHolidayDto $dto): Holiday
    {
        if ($this->slaRepository === null || $this->auditLogger === null || $this->pdo === null) {
            throw new RuntimeException('Datenbank-Repositories für Feiertagskalender nicht initialisiert.');
        }

        $existing = $this->slaRepository->findHolidayById($dto->holidayId);
        if ($existing === null) {
            throw new NotFoundException('Der Feiertag wurde nicht gefunden.');
        }

        $name = trim($dto->name);
        $calendarCode = strtoupper(trim($dto->calendarCode));
        $holidayDate = trim($dto->holidayDate);

        if ($name === '' || strlen($name) > 120) {
            throw new ValidationException('Bitte eine gültige Bezeichnung für den Feiertag angeben.');
        }

        $parsedDate = DateTimeImmutable::createFromFormat('Y-m-d', $holidayDate, $this->utc);
        if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $holidayDate) {
            throw new ValidationException('Bitte ein gültiges Datum im Format YYYY-MM-DD angeben.');
        }

        $this->pdo->beginTransaction();
        try {
            $this->slaRepository->updateHoliday(
                id: $dto->holidayId,
                calendarCode: $calendarCode !== '' ? $calendarCode : 'DE-BUND',
                holidayDate: $holidayDate,
                name: $name,
                isHalfDay: $dto->isHalfDay,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType: 'holiday',
                entityId: $dto->holidayId,
                action: 'holiday_updated',
                oldValues: [
                    'calendar_code' => $existing->calendarCode,
                    'holiday_date' => $existing->holidayDate,
                    'name' => $existing->name,
                    'is_half_day' => $existing->isHalfDay,
                ],
                newValues: [
                    'calendar_code' => $calendarCode,
                    'holiday_date' => $holidayDate,
                    'name' => $name,
                    'is_half_day' => $dto->isHalfDay,
                ],
                ipAddress: $dto->ipAddress,
                userAgent: $dto->userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->slaRepository->findHolidayById($dto->holidayId) ?? $existing;
    }

    public function deleteHoliday(int $id, ?int $actorUserId = null, ?string $ipAddress = null, ?string $userAgent = null): bool
    {
        if ($this->slaRepository === null || $this->auditLogger === null || $this->pdo === null) {
            throw new RuntimeException('Datenbank-Repositories für Feiertagskalender nicht initialisiert.');
        }

        $existing = $this->slaRepository->findHolidayById($id);
        if ($existing === null) {
            throw new NotFoundException('Der Feiertag wurde nicht gefunden.');
        }

        $this->pdo->beginTransaction();
        try {
            $deleted = $this->slaRepository->deleteHoliday($id);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType: 'holiday',
                entityId: $id,
                action: 'holiday_deleted',
                oldValues: [
                    'calendar_code' => $existing->calendarCode,
                    'holiday_date' => $existing->holidayDate,
                    'name' => $existing->name,
                    'is_half_day' => $existing->isHalfDay,
                ],
                newValues: null,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
            ));

            $this->pdo->commit();
            return $deleted;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function findRoutingRuleById(int $id): ?RoutingRule
    {
        return $this->slaRepository !== null ? $this->slaRepository->findRoutingRuleById($id) : null;
    }

    public function createRoutingRule(CreateRoutingRuleDto $dto): RoutingRule
    {
        if ($this->slaRepository === null || $this->auditLogger === null || $this->pdo === null) {
            throw new RuntimeException('Datenbank-Repositories für Weiterleitungsregeln nicht initialisiert.');
        }

        $name = trim($dto->name);
        if ($name === '') {
            throw new ValidationException('Bitte einen Namen für die Weiterleitungsregel angeben.');
        }

        $cleanTemplates = [];
        foreach ($dto->subtaskTemplates as $tmpl) {
            $title = trim($tmpl['title'] ?? '');
            $group = trim($tmpl['assigned_group'] ?? '');
            if ($title !== '') {
                $cleanTemplates[] = [
                    'title' => $title,
                    'assigned_group' => $group !== '' ? $group : '1st-Level Support',
                ];
            }
        }

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $id = $this->slaRepository->insertRoutingRule(
                name: $name,
                matchCategory: $dto->matchCategory !== null && trim($dto->matchCategory) !== '' ? trim($dto->matchCategory) : null,
                matchCatalogSlug: $dto->matchCatalogSlug !== null && trim($dto->matchCatalogSlug) !== '' ? trim($dto->matchCatalogSlug) : null,
                targetServiceCenterId: $dto->targetServiceCenterId,
                targetAgentId: $dto->targetAgentId,
                subtaskTemplates: $cleanTemplates,
                priorityOrder: $dto->priorityOrder,
                isActive: $dto->isActive,
                nowUtc: $now,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType: 'routing_rule',
                entityId: $id,
                action: 'routing_rule_created',
                oldValues: null,
                newValues: [
                    'name' => $name,
                    'match_category' => $dto->matchCategory,
                    'match_catalog_slug' => $dto->matchCatalogSlug,
                    'target_service_center_id' => $dto->targetServiceCenterId,
                    'target_agent_id' => $dto->targetAgentId,
                    'subtask_templates' => $cleanTemplates,
                    'priority_order' => $dto->priorityOrder,
                    'is_active' => $dto->isActive,
                ],
                ipAddress: $dto->ipAddress,
                userAgent: $dto->userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $rule = $this->slaRepository->findRoutingRuleById($id);
        if ($rule === null) {
            throw new RuntimeException('Regel konnte nach dem Anlegen nicht geladen werden.');
        }

        return $rule;
    }

    public function updateRoutingRule(UpdateRoutingRuleDto $dto): RoutingRule
    {
        if ($this->slaRepository === null || $this->auditLogger === null || $this->pdo === null) {
            throw new RuntimeException('Datenbank-Repositories für Weiterleitungsregeln nicht initialisiert.');
        }

        $existing = $this->slaRepository->findRoutingRuleById($dto->ruleId);
        if ($existing === null) {
            throw new NotFoundException('Die Weiterleitungsregel wurde nicht gefunden.');
        }

        $name = trim($dto->name);
        if ($name === '') {
            throw new ValidationException('Bitte einen Namen für die Weiterleitungsregel angeben.');
        }

        $cleanTemplates = [];
        foreach ($dto->subtaskTemplates as $tmpl) {
            $title = trim($tmpl['title'] ?? '');
            $group = trim($tmpl['assigned_group'] ?? '');
            if ($title !== '') {
                $cleanTemplates[] = [
                    'title' => $title,
                    'assigned_group' => $group !== '' ? $group : '1st-Level Support',
                ];
            }
        }

        $this->pdo->beginTransaction();
        try {
            $this->slaRepository->updateRoutingRule(
                id: $dto->ruleId,
                name: $name,
                matchCategory: $dto->matchCategory !== null && trim($dto->matchCategory) !== '' ? trim($dto->matchCategory) : null,
                matchCatalogSlug: $dto->matchCatalogSlug !== null && trim($dto->matchCatalogSlug) !== '' ? trim($dto->matchCatalogSlug) : null,
                targetServiceCenterId: $dto->targetServiceCenterId,
                targetAgentId: $dto->targetAgentId,
                subtaskTemplates: $cleanTemplates,
                priorityOrder: $dto->priorityOrder,
                isActive: $dto->isActive,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType: 'routing_rule',
                entityId: $dto->ruleId,
                action: 'routing_rule_updated',
                oldValues: [
                    'name' => $existing->name,
                    'match_category' => $existing->matchCategory,
                    'match_catalog_slug' => $existing->matchCatalogSlug,
                    'target_service_center_id' => $existing->targetServiceCenterId,
                    'target_agent_id' => $existing->targetAgentId,
                    'subtask_templates' => $existing->subtaskTemplates,
                    'priority_order' => $existing->priorityOrder,
                    'is_active' => $existing->isActive,
                ],
                newValues: [
                    'name' => $name,
                    'match_category' => $dto->matchCategory,
                    'match_catalog_slug' => $dto->matchCatalogSlug,
                    'target_service_center_id' => $dto->targetServiceCenterId,
                    'target_agent_id' => $dto->targetAgentId,
                    'subtask_templates' => $cleanTemplates,
                    'priority_order' => $dto->priorityOrder,
                    'is_active' => $dto->isActive,
                ],
                ipAddress: $dto->ipAddress,
                userAgent: $dto->userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->slaRepository->findRoutingRuleById($dto->ruleId) ?? $existing;
    }

    public function deleteRoutingRule(int $id, ?int $actorUserId = null, ?string $ipAddress = null, ?string $userAgent = null): bool
    {
        if ($this->slaRepository === null || $this->auditLogger === null || $this->pdo === null) {
            throw new RuntimeException('Datenbank-Repositories für Weiterleitungsregeln nicht initialisiert.');
        }

        $existing = $this->slaRepository->findRoutingRuleById($id);
        if ($existing === null) {
            throw new NotFoundException('Die Weiterleitungsregel wurde nicht gefunden.');
        }

        $this->pdo->beginTransaction();
        try {
            $deleted = $this->slaRepository->deleteRoutingRule($id);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType: 'routing_rule',
                entityId: $id,
                action: 'routing_rule_deleted',
                oldValues: [
                    'name' => $existing->name,
                    'match_category' => $existing->matchCategory,
                    'match_catalog_slug' => $existing->matchCatalogSlug,
                    'is_active' => $existing->isActive,
                ],
                newValues: null,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
            ));

            $this->pdo->commit();
            return $deleted;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function toggleRoutingRule(int $id, bool $isActive, ?int $actorUserId = null, ?string $ipAddress = null, ?string $userAgent = null): RoutingRule
    {
        if ($this->slaRepository === null || $this->auditLogger === null || $this->pdo === null) {
            throw new RuntimeException('Datenbank-Repositories für Weiterleitungsregeln nicht initialisiert.');
        }

        $existing = $this->slaRepository->findRoutingRuleById($id);
        if ($existing === null) {
            throw new NotFoundException('Die Weiterleitungsregel wurde nicht gefunden.');
        }

        $this->pdo->beginTransaction();
        try {
            $this->slaRepository->toggleRoutingRuleActive($id, $isActive);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType: 'routing_rule',
                entityId: $id,
                action: 'routing_rule_toggled',
                oldValues: ['is_active' => $existing->isActive],
                newValues: ['is_active' => $isActive],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->slaRepository->findRoutingRuleById($id) ?? $existing;
    }

    // =========================================================================
    // 2. NETTO-GESCHÄFTSZEIT-MATHEMATIK & TICKET-SLA-AUSWERTUNG
    // =========================================================================

    /**
     * Berechnet den UTC-Zielzeitpunkt für eine gegebene Anzahl an Netto-Geschäftsminuten.
     *
     * @param list<Holiday> $holidays
     */
    public function calculateDueAt(
        DateTimeImmutable $startUtc,
        int $netMinutes,
        SlaProfile $profile,
        array $holidays = [],
    ): DateTimeImmutable {
        return $this->addNetBusinessSeconds(
            startUtc:        $startUtc,
            netSecondsToAdd: max(0, $netMinutes) * 60,
            profile:         $profile,
            holidays:        $holidays,
        );
    }

    /**
     * Addiert eine definierte Anzahl an Netto-Geschäftssekunden auf einen UTC-Startzeitpunkt
     * und überspringt dabei Zeiten außerhalb der Service Hours, Wochenenden und Feiertage.
     *
     * @param list<Holiday> $holidays
     */
    public function addNetBusinessSeconds(
        DateTimeImmutable $startUtc,
        int $netSecondsToAdd,
        SlaProfile $profile,
        array $holidays = [],
    ): DateTimeImmutable {
        $normalizedStartUtc = $startUtc->setTimezone($this->utc);
        if ($netSecondsToAdd <= 0) {
            return $normalizedStartUtc;
        }

        if ($profile->is24x7) {
            return $normalizedStartUtc->modify("+{$netSecondsToAdd} seconds");
        }

        $serviceTz  = new DateTimeZone($profile->timezone);
        $holidayMap = $this->indexHolidaysByDate($holidays, $profile->calendarCode);
        $cursor     = $normalizedStartUtc->setTimezone($serviceTz);
        $remaining  = $netSecondsToAdd;

        // Sicherheitsgrenze: Maximal 3650 Kalendertage vorausschauen
        for ($dayGuard = 0; $dayGuard < 3650 && $remaining > 0; $dayGuard++) {
            $window = $this->resolveBusinessWindowForDay($cursor, $profile, $holidayMap);

            if ($window === null) {
                $cursor = $this->advanceToNextLocalMidnight($cursor);
                continue;
            }

            [$windowStart, $windowEnd] = $window;

            if ($cursor < $windowStart) {
                $cursor = $windowStart;
            }

            if ($cursor >= $windowEnd) {
                $cursor = $this->advanceToNextLocalMidnight($cursor);
                continue;
            }

            $availableSeconds = $windowEnd->getTimestamp() - $cursor->getTimestamp();
            if ($remaining <= $availableSeconds) {
                return $cursor
                    ->modify("+{$remaining} seconds")
                    ->setTimezone($this->utc);
            }

            $remaining -= $availableSeconds;
            $cursor = $this->advanceToNextLocalMidnight($cursor);
        }

        return $cursor->setTimezone($this->utc);
    }

    /**
     * Berechnet die tatsächlich verstrichenen Netto-Geschäftssekunden zwischen zwei UTC-Zeitstempeln
     * unter Berücksichtigung von Geschäftszeiten, Wochenenden und Feiertagen.
     *
     * @param list<Holiday> $holidays
     */
    public function calculateNetBusinessSecondsBetween(
        DateTimeImmutable $fromUtc,
        DateTimeImmutable $toUtc,
        SlaProfile $profile,
        array $holidays = [],
    ): int {
        if ($toUtc <= $fromUtc) {
            return 0;
        }

        if ($profile->is24x7) {
            return $toUtc->getTimestamp() - $fromUtc->getTimestamp();
        }

        $serviceTz  = new DateTimeZone($profile->timezone);
        $holidayMap = $this->indexHolidaysByDate($holidays, $profile->calendarCode);

        $fromLocal = $fromUtc->setTimezone($serviceTz);
        $toLocal   = $toUtc->setTimezone($serviceTz);

        $dayCursor        = $fromLocal->setTime(0, 0, 0);
        $endDay           = $toLocal->setTime(0, 0, 0);
        $totalNetSeconds  = 0;

        for ($dayGuard = 0; $dayGuard < 3650 && $dayCursor <= $endDay; $dayGuard++) {
            $window = $this->resolveBusinessWindowForDay($dayCursor, $profile, $holidayMap);

            if ($window !== null) {
                [$windowStart, $windowEnd] = $window;
                $effectiveStart = max($fromLocal->getTimestamp(), $windowStart->getTimestamp());
                $effectiveEnd   = min($toLocal->getTimestamp(), $windowEnd->getTimestamp());

                if ($effectiveEnd > $effectiveStart) {
                    $totalNetSeconds += ($effectiveEnd - $effectiveStart);
                }
            }

            $dayCursor = $dayCursor->modify('+1 day')->setTime(0, 0, 0);
        }

        return $totalNetSeconds;
    }

    /**
     * Wertet den aktuellen Netto-SLA-Status, den prozentualen Verbrauch sowie alle SLA-Pausen
     * eines Tickets zum aktuellen Zeitpunkt ($this->clock->now()) aus.
     * Berücksichtigt auch deterministisch pausierende Wartungsfenster (F-009).
     *
     * @param list<SlaPause>|null $pauses
     * @param list<Holiday>|null $holidays
     * @param list<ServiceIncidentBroadcast>|null $maintenanceWindows
     */
    public function evaluateTicketSla(
        Ticket $ticket,
        ?SlaProfile $profile = null,
        ?array $pauses = null,
        ?array $holidays = null,
        ?array $maintenanceWindows = null,
    ): SlaMetricsDto {
        if ($ticket->isSlaExempt) {
            return new SlaMetricsDto(
                status:                     SlaStatus::ON_TRACK,
                profile:                    null,
                elapsedBusinessSeconds:     0,
                remainingBusinessSeconds:   0,
                targetResolutionSeconds:    0,
                consumedPercentage:         0.0,
                isPaused:                   false,
                isBreached:                 false,
                isWarning:                  false,
                firstResponseDueAt:         null,
                firstRespondedAt:           $ticket->firstRespondedAt,
                resolutionDueAt:            null,
                totalPausedBusinessSeconds: 0,
            );
        }

        if ($profile === null && $this->slaRepository !== null) {
            $profile = $ticket->slaProfileId !== null
                ? $this->slaRepository->findProfileById($ticket->slaProfileId)
                : $this->slaRepository->findActiveProfileByPriority($ticket->priority);
        }

        if ($profile === null) {
            return new SlaMetricsDto(
                status:                     $ticket->isSlaPaused() ? SlaStatus::PAUSED : SlaStatus::ON_TRACK,
                profile:                    null,
                elapsedBusinessSeconds:     0,
                remainingBusinessSeconds:   0,
                targetResolutionSeconds:    0,
                consumedPercentage:         0.0,
                isPaused:                   $ticket->isSlaPaused(),
                isBreached:                 false,
                isWarning:                  false,
                firstResponseDueAt:         $ticket->firstResponseDueAt,
                firstRespondedAt:           $ticket->firstRespondedAt,
                resolutionDueAt:            $ticket->resolutionDueAt,
                totalPausedBusinessSeconds: $ticket->slaPausedSeconds,
            );
        }

        if ($holidays === null && $this->slaRepository !== null) {
            $holidays = $this->slaRepository->findHolidaysByCalendar($profile->calendarCode);
        }
        $holidays ??= [];

        if ($pauses === null && $this->slaRepository !== null) {
            $pauses = $this->slaRepository->findPausesByTicketId($ticket->id);
        }
        $pauses ??= [];

        $nowUtc          = $this->clock->now()->setTimezone($this->utc);
        $evaluationEndUtc = $ticket->resolvedAt ?? $ticket->closedAt ?? $nowUtc;

        $grossBusinessSeconds = $this->calculateNetBusinessSecondsBetween(
            fromUtc:  $ticket->createdAt,
            toUtc:    $evaluationEndUtc,
            profile:  $profile,
            holidays: $holidays,
        );

        $totalPausedSeconds = 0;
        foreach ($pauses as $pause) {
            if ($pause->endedAt !== null) {
                $totalPausedSeconds += $pause->netPausedSeconds > 0
                    ? $pause->netPausedSeconds
                    : $this->calculateNetBusinessSecondsBetween($pause->startedAt, $pause->endedAt, $profile, $holidays);
            } else {
                $pauseEnd = $evaluationEndUtc > $pause->startedAt ? $evaluationEndUtc : $pause->startedAt;
                $totalPausedSeconds += $this->calculateNetBusinessSecondsBetween(
                    fromUtc:  $pause->startedAt,
                    toUtc:    $pauseEnd,
                    profile:  $profile,
                    holidays: $holidays,
                );
            }
        }

        if ($pauses === [] && $ticket->slaPausedSeconds > 0) {
            $totalPausedSeconds = $ticket->slaPausedSeconds;
        }

        // F-009: Wartungsfenster mit pause_sla = 1 deterministisch berücksichtigen
        $isMaintenanceActive = false;
        if ($maintenanceWindows === null && $this->statusPageRepository !== null) {
            try {
                $maintenanceWindows = $this->statusPageRepository->findSlaPausingBroadcastsForTicket($ticket->id, $ticket->serviceCenterId);
            } catch (Throwable) {
                $maintenanceWindows = [];
            }
        }
        $maintenanceWindows ??= [];

        foreach ($maintenanceWindows as $window) {
            if (!$window->pauseSla) {
                continue;
            }

            $wStartUtc = $window->startTime->setTimezone($this->utc);
            $wEndUtc   = $window->endTime?->setTimezone($this->utc);

            $effectiveWindowStart = $wStartUtc > $ticket->createdAt ? $wStartUtc : $ticket->createdAt;
            $cutoffEnd            = $wEndUtc ?? ($window->status->isActive() ? $evaluationEndUtc : null);

            if ($cutoffEnd !== null && $cutoffEnd > $effectiveWindowStart) {
                $effectiveWindowEnd = $cutoffEnd < $evaluationEndUtc ? $cutoffEnd : $evaluationEndUtc;
                if ($effectiveWindowEnd > $effectiveWindowStart) {
                    $totalPausedSeconds += $this->calculateNetBusinessSecondsBetween(
                        fromUtc:  $effectiveWindowStart,
                        toUtc:    $effectiveWindowEnd,
                        profile:  $profile,
                        holidays: $holidays,
                    );
                }
            }

            if ($window->status->isActive()
                && $nowUtc >= $wStartUtc
                && ($wEndUtc === null || $nowUtc < $wEndUtc)
            ) {
                $isMaintenanceActive = true;
            }
        }

        $netElapsedSeconds       = max(0, $grossBusinessSeconds - $totalPausedSeconds);
        $targetResolutionSeconds = $profile->resolutionTimeMinutes * 60;
        $remainingSeconds        = max(0, $targetResolutionSeconds - $netElapsedSeconds);

        $consumedPercent = $targetResolutionSeconds > 0
            ? round(($netElapsedSeconds / $targetResolutionSeconds) * 100, 1)
            : 0.0;

        $firstResponseDueAt = $ticket->firstResponseDueAt
            ?? $this->calculateDueAt($ticket->createdAt, $profile->responseTimeMinutes, $profile, $holidays);

        $dynamicResolutionDueAt = $this->addNetBusinessSeconds(
            startUtc:        $ticket->createdAt,
            netSecondsToAdd: $targetResolutionSeconds + $totalPausedSeconds,
            profile:         $profile,
            holidays:        $holidays,
        );

        $isBreached = $netElapsedSeconds > $targetResolutionSeconds || $ticket->slaBreachedAt !== null;
        $isWarning  = !$isBreached && $consumedPercent >= $profile->warningThresholdPercent;
        $isPaused   = $ticket->status->pausesSla() || $isMaintenanceActive;

        if (!$ticket->status->isOpen()) {
            $status = $isBreached ? SlaStatus::BREACHED : SlaStatus::MET;
        } elseif ($isPaused) {
            $status = SlaStatus::PAUSED;
        } elseif ($isBreached) {
            $status = SlaStatus::BREACHED;
        } elseif ($isWarning) {
            $status = SlaStatus::WARNING;
        } else {
            $status = SlaStatus::ON_TRACK;
        }

        return new SlaMetricsDto(
            status:                     $status,
            profile:                    $profile,
            elapsedBusinessSeconds:     $netElapsedSeconds,
            remainingBusinessSeconds:   $remainingSeconds,
            targetResolutionSeconds:    $targetResolutionSeconds,
            consumedPercentage:         $consumedPercent,
            isPaused:                   $isPaused,
            isBreached:                 $isBreached,
            isWarning:                  $isWarning,
            firstResponseDueAt:         $firstResponseDueAt,
            firstRespondedAt:           $ticket->firstRespondedAt,
            resolutionDueAt:            $dynamicResolutionDueAt,
            totalPausedBusinessSeconds: $totalPausedSeconds,
        );
    }

    // =========================================================================
    // 3. ZYKLISCHE SLA-ESKALATION (CLI-WORKER) & INTERNE ZEITFENSTER-HELFER
    // =========================================================================

    /**
     * Zyklischer SLA-Überwachungslauf für den CLI-Worker (cli/cron_sla_check.php).
     * Prüft alle offenen Tickets idempotent auf Vorwarnstufen und SLA-Brüche (Breaches),
     * dokumentiert Eskalationen im Audit-Log und reiht Benachrichtigungen in die Mail-Queue ein.
     *
     * @return array{checked: int, warningsSent: int, breachesRecorded: int}
     */
    public function checkAndEscalateActiveTickets(): array
    {
        if (
            $this->ticketRepository === null
            || $this->slaRepository === null
            || $this->auditLogger === null
            || $this->pdo === null
        ) {
            return ['checked' => 0, 'warningsSent' => 0, 'breachesRecorded' => 0];
        }

        $openTickets      = $this->ticketRepository->findOpenTicketsForSlaCheck();
        $nowUtc           = $this->clock->now()->setTimezone($this->utc);
        $checked          = 0;
        $warningsSent     = 0;
        $breachesRecorded = 0;

        foreach ($openTickets as $ticket) {
            $checked++;

            // Fristfreie Tickets ignorieren (F-029)
            if ($ticket->isSlaExempt) {
                continue;
            }

            // Pausierte Tickets lösen während der aktiven Pause keine neuen Eskalationen aus
            if ($ticket->isSlaPaused()) {
                continue;
            }

            $metrics = $this->evaluateTicketSla($ticket);
            if ($metrics->profile === null) {
                continue;
            }

            // 1. Prüfung auf Netto-SLA-Bruch (Breach)
            if ($metrics->isBreached && $ticket->slaBreachedAt === null) {
                $this->pdo->beginTransaction();
                try {
                    $this->ticketRepository->markSlaBreached($ticket->id, $nowUtc);

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: null,
                        entityType:  'ticket',
                        entityId:    $ticket->id,
                        action:      'sla_breached',
                        oldValues:   ['sla_status' => SlaStatus::WARNING->value],
                        newValues:   [
                            'sla_status'               => SlaStatus::BREACHED->value,
                            'sla_profile'              => $metrics->profile->name,
                            'elapsed_business_seconds' => $metrics->elapsedBusinessSeconds,
                            'target_seconds'           => $metrics->targetResolutionSeconds,
                            'consumed_percentage'      => $metrics->consumedPercentage,
                        ],
                        ipAddress:   '127.0.0.1',
                        userAgent:   'CLI/cron_sla_check',
                    ));

                    $this->enqueueSlaEscalationMail($ticket, $metrics, true, $nowUtc);
                    $this->pdo->commit();
                    $breachesRecorded++;
                } catch (Throwable $e) {
                    if ($this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    throw $e;
                }
                continue;
            }

            // 2. Prüfung auf SLA-Vorwarnstufe (Warning Threshold, z.B. >= 80%)
            if ($metrics->isWarning && $ticket->slaWarningSentAt === null) {
                $this->pdo->beginTransaction();
                try {
                    $this->ticketRepository->markSlaWarningSent($ticket->id, $nowUtc);

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: null,
                        entityType:  'ticket',
                        entityId:    $ticket->id,
                        action:      'sla_warning_triggered',
                        oldValues:   ['sla_status' => SlaStatus::ON_TRACK->value],
                        newValues:   [
                            'sla_status'          => SlaStatus::WARNING->value,
                            'sla_profile'         => $metrics->profile->name,
                            'consumed_percentage' => $metrics->consumedPercentage,
                            'remaining_time'      => $metrics->formattedRemainingBusinessTime(),
                        ],
                        ipAddress:   '127.0.0.1',
                        userAgent:   'CLI/cron_sla_check',
                    ));

                    $this->enqueueSlaEscalationMail($ticket, $metrics, false, $nowUtc);
                    $this->pdo->commit();
                    $warningsSent++;
                } catch (Throwable $e) {
                    if ($this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    throw $e;
                }
            }
        }

        return [
            'checked'          => $checked,
            'warningsSent'     => $warningsSent,
            'breachesRecorded' => $breachesRecorded,
        ];
    }

    private function enqueueSlaEscalationMail(
        Ticket $ticket,
        SlaMetricsDto $metrics,
        bool $isBreach,
        DateTimeImmutable $nowUtc,
    ): void {
        if ($this->slaRepository === null) {
            return;
        }

        $eventName     = $isBreach ? 'sla.breached' : 'sla.warning';
        $defaultLocale = $this->resolveInstanceDefaultLocale();

        /** @var array<string, array{email: string, name: string, locale: string, userId: ?int, isLead: bool}> $recipients */
        $recipients = [];

        // 1. Zugewiesener Bearbeiter (falls vorhanden & aktiv)
        if ($ticket->assignedAgentId !== null && $this->userRepository !== null) {
            $agent = $this->userRepository->findById($ticket->assignedAgentId);
            if ($agent !== null && $agent->isActive && !$agent->isAnonymized) {
                $allowed = $this->notificationPreferenceService === null
                    || $this->notificationPreferenceService->shouldSendEmail($agent->id, $eventName);
                if ($allowed && filter_var($agent->email, FILTER_VALIDATE_EMAIL)) {
                    $key = strtolower(trim($agent->email));
                    $recipients[$key] = [
                        'email'  => $agent->email,
                        'name'   => $agent->fullName(),
                        'locale' => $this->resolveRecipientLocale($agent->locale, $defaultLocale),
                        'userId' => $agent->id,
                        'isLead' => false,
                    ];
                }
            }
        }

        // 2. Aktive SC-Teamleads des Ticket-Service-Centers (F-095):
        //    - bei unzugewiesenem Ticket für Vorwarnung & Bruch
        //    - bei eingetretenem SLA-Bruch zusätzlich als Eskalationskopie (dedupliziert)
        $notifiedLeadUserIds = [];
        if ($this->scopeService !== null && ($ticket->assignedAgentId === null || $isBreach)) {
            $leadUsers = $this->scopeService->resolveActiveCenterLeadUsers($ticket->serviceCenterId);
            foreach ($leadUsers as $lead) {
                if (!filter_var($lead->email, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $key = strtolower(trim($lead->email));
                if (isset($recipients[$key])) {
                    $notifiedLeadUserIds[] = $lead->id;
                    continue;
                }
                $allowed = $this->notificationPreferenceService === null
                    || $this->notificationPreferenceService->shouldSendEmail($lead->id, $eventName);
                if (!$allowed) {
                    continue;
                }
                $recipients[$key] = [
                    'email'  => $lead->email,
                    'name'   => $lead->fullName(),
                    'locale' => $this->resolveRecipientLocale($lead->locale, $defaultLocale),
                    'userId' => $lead->id,
                    'isLead' => true,
                ];
                $notifiedLeadUserIds[] = $lead->id;
            }
        }

        // 3. Fallback ohne Dummy-Adresse: Verteiler-E-Mail aus MailCenterProfile, falls unzugewiesen & keine aktiven SC-Leads
        if ($recipients === [] && $ticket->assignedAgentId === null) {
            $fallbackEmail = null;
            if ($this->mailCenterProfileRepository !== null && $ticket->serviceCenterId > 0) {
                try {
                    $profile = $this->mailCenterProfileRepository->findByServiceCenterId($ticket->serviceCenterId);
                    if ($profile !== null && $profile->transferNotificationEmail !== null && filter_var($profile->transferNotificationEmail, FILTER_VALIDATE_EMAIL)) {
                        $fallbackEmail = $profile->transferNotificationEmail;
                    }
                } catch (Throwable) {
                    $fallbackEmail = null;
                }
            }

            if ($fallbackEmail !== null) {
                $recipients[strtolower($fallbackEmail)] = [
                    'email'  => $fallbackEmail,
                    'name'   => Translator::trans('emails.runtime.sla_teamlead_fallback_name', [], $defaultLocale),
                    'locale' => $defaultLocale,
                    'userId' => null,
                    'isLead' => false,
                ];
            } else {
                error_log(sprintf(
                    '[SLA] Kein aktiver Service-Center-Teamlead oder Eskalations-Verteiler für Service-Center #%d (Ticket %s, %s).',
                    $ticket->serviceCenterId,
                    $ticket->ticketNumber,
                    $eventName
                ));
            }
        }

        $templateEnum = $isBreach ? SystemEmailTemplate::SLA_BREACHED : SystemEmailTemplate::SLA_WARNING;
        $recipientIdx = 0;

        foreach ($recipients as $rcp) {
            $recipientIdx++;
            $recipientLocale = $rcp['locale'];
            $recipientName   = $rcp['name'];
            $recipientEmail  = $rcp['email'];

            $rendered = LocaleContext::runWithLocale($recipientLocale, function () use ($ticket, $metrics, $recipientName, $templateEnum, $recipientLocale): array {
                $vars = [
                    'recipient_name'      => $recipientName,
                    'ticket_number'       => $ticket->ticketNumber,
                    'ticket_title'        => $ticket->title,
                    'ticket_priority'     => $ticket->priority->label(),
                    'sla_profile_name'    => $metrics->profile?->name ?? Translator::trans('emails.runtime.sla_profile_fallback_name'),
                    'consumed_percentage' => (string) $metrics->consumedPercentage,
                    'elapsed_time'        => $metrics->formattedElapsedBusinessTime(),
                    'remaining_time'      => $metrics->formattedRemainingBusinessTime(),
                ];

                if ($this->emailTemplateService !== null) {
                    $dto = $this->emailTemplateService->renderTemplate($templateEnum, $vars, $ticket->serviceCenterId, $recipientLocale);
                    return [
                        'shouldSend' => $dto->shouldSend,
                        'subject'    => $dto->subject,
                        'body'       => $dto->bodyText,
                    ];
                }

                $vars['signature'] = $templateEnum->defaultSignatureFallback($recipientLocale);
                return [
                    'shouldSend' => true,
                    'subject'    => trim(EmailTemplateService::interpolate($templateEnum->defaultSubject($recipientLocale), $vars)),
                    'body'       => trim(EmailTemplateService::interpolate($templateEnum->defaultBody($recipientLocale), $vars)),
                ];
            });

            if ($rendered['shouldSend']) {
                $seed = count($recipients) === 1
                    ? sprintf('sla-%s-ticket-%d', $isBreach ? 'breach' : 'warn', $ticket->id)
                    : sprintf('sla-%s-ticket-%d-r%d', $isBreach ? 'breach' : 'warn', $ticket->id, $recipientIdx);
                try {
                    $tag = substr(\App\Core\Crypto::signHmac($seed, 'mail-message-id'), 0, 16);
                } catch (Throwable) {
                    $tag = bin2hex(random_bytes(8));
                }
                $messageId = sprintf('<%s-%s@serviceanker.local>', $seed, $tag);

                $this->slaRepository->enqueueMail(new EnqueueMailDto(
                    ticketId:        $ticket->id,
                    recipientEmail:  $recipientEmail,
                    recipientName:   $recipientName,
                    subject:         $rendered['subject'],
                    bodyText:        $rendered['body'],
                    eventName:       $eventName,
                    messageIdHeader: $messageId,
                    serviceCenterId: $ticket->serviceCenterId,
                ), $nowUtc);
            }
        }

        if ($notifiedLeadUserIds !== [] && $this->auditLogger !== null) {
            try {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: null,
                    entityType:  'sla_escalation',
                    entityId:    $ticket->id,
                    action:      $isBreach ? 'sla_breach_leads_notified' : 'sla_warning_leads_notified',
                    oldValues:   null,
                    newValues:   [
                        'service_center_id'      => $ticket->serviceCenterId,
                        'notified_lead_user_ids' => array_values(array_unique($notifiedLeadUserIds)),
                    ],
                    ipAddress:   '127.0.0.1',
                    userAgent:   'CLI/cron_sla_check',
                ));
            } catch (Throwable) {
                // Nicht-blockierend bei isolierten Unit-Tests ohne Audit-Tabelle
            }
        }

        if ($this->eventDispatcher !== null) {
            $this->eventDispatcher->dispatch(new SlaBreachedEvent(
                ticket:             $ticket,
                isBreach:           $isBreach,
                occurredAt:         $nowUtc,
                slaProfileName:     $metrics->profile?->name ?? 'Standard',
                consumedPercentage: $metrics->consumedPercentage . '%',
            ));
        }
    }

    /**
     * Ermittelt das gültige Arbeitszeitfenster [Start, Ende] für einen lokalen Kalendertag
     * oder gibt null zurück, falls Wochenende oder ganztägiger Feiertag vorliegt.
     *
     * @param array<string, Holiday> $holidayMap
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}|null
     */
    private function resolveBusinessWindowForDay(
        DateTimeImmutable $localDay,
        SlaProfile $profile,
        array $holidayMap,
    ): ?array {
        $isoDayOfWeek = (int) $localDay->format('N'); // 1 (Mo) bis 7 (So)
        if (!in_array($isoDayOfWeek, $profile->businessDays, true)) {
            return null;
        }

        $dateKey = $localDay->format('Y-m-d');
        $holiday = $holidayMap[$dateKey] ?? null;

        if ($holiday !== null && !$holiday->isHalfDay) {
            return null;
        }

        [$startH, $startM, $startS] = $this->parseTimeParts($profile->workStartTime);
        [$endH, $endM, $endS]       = $this->parseTimeParts($profile->workEndTime);

        $windowStart = $localDay->setTime($startH, $startM, $startS);
        $windowEnd   = $localDay->setTime($endH, $endM, $endS);

        if ($holiday !== null && $holiday->isHalfDay) {
            // Bei halben Feiertagen (z.B. Heiligabend / Silvester) halbiert sich das Tages-Servicefenster
            $halfDurationSeconds = intdiv(max(0, $windowEnd->getTimestamp() - $windowStart->getTimestamp()), 2);
            $windowEnd = $windowStart->modify("+{$halfDurationSeconds} seconds");
        }

        if ($windowEnd <= $windowStart) {
            return null;
        }

        return [$windowStart, $windowEnd];
    }

    private function advanceToNextLocalMidnight(DateTimeImmutable $localTime): DateTimeImmutable
    {
        return $localTime->modify('+1 day')->setTime(0, 0, 0);
    }

    /**
     * @param list<Holiday> $holidays
     * @return array<string, Holiday>
     */
    private function indexHolidaysByDate(array $holidays, string $calendarCode): array
    {
        $map = [];
        foreach ($holidays as $holiday) {
            if ($holiday->calendarCode === $calendarCode || $calendarCode === '') {
                $map[$holiday->holidayDate] = $holiday;
            }
        }
        return $map;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function parseTimeParts(string $timeString): array
    {
        $parts = explode(':', trim($timeString));
        return [
            (int) ($parts[0] ?? 8),
            (int) ($parts[1] ?? 0),
            (int) ($parts[2] ?? 0),
        ];
    }

    private function resolveRecipientLocale(?string $userLocale, string $defaultLocale): string
    {
        if ($userLocale !== null) {
            $clean = trim($userLocale);
            if (LocaleRegistry::isValidCode($clean) && LocaleRegistry::has($clean)) {
                return $clean;
            }
        }

        return $defaultLocale;
    }

    private function resolveInstanceDefaultLocale(): string
    {
        if ($this->localeService !== null) {
            try {
                return $this->localeService->getSettings()->defaultLocale;
            } catch (Throwable) {
                // Fallback auf APP_LOCALE / de
            }
        }

        $envLocale = trim((string) Env::get('APP_LOCALE', LocaleRegistry::DEFAULT_FALLBACK_LOCALE));
        if (LocaleRegistry::isValidCode($envLocale) && LocaleRegistry::has($envLocale)) {
            return $envLocale;
        }

        return LocaleRegistry::DEFAULT_FALLBACK_LOCALE;
    }
}
