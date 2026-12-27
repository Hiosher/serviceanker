<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Env;
use App\Core\EventDispatcher;
use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\Core\SystemClock;
use App\Core\Translator;
use App\DTOs\EnqueueMailDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\TicketAutoCloseConfigDto;
use App\DTOs\TicketAutoClosePreviewDto;
use App\DTOs\TicketAutoCloseRunResultDto;
use App\DTOs\TicketAutoCloseStatusDto;
use App\Enums\NotificationEvent;
use App\Enums\SystemEmailTemplate;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\UserRole;
use App\Events\TicketStatusChangedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Ticket;
use App\Repositories\AuditLogRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketCoRequesterRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use DateInterval;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Automatisches Schließen gelöster Tickets (Gelöst -> Geschlossen) inkl. Vorwarnung,
 * Abschlusssperren und dauerhafter Per-Ticket-Ausnahme (F-112 / Architekturregel 3, 5 & 7).
 *
 * Zentrale Invarianten:
 * - Unabhängig vom TicketStateMachine-Modus (ITIL vs. CUSTOM) und vom Matrix-Reset.
 * - Bei aktiver Vorwarnung wird jedes noch nicht vorgewarnte Ticket (inkl. Alttickets)
 *   zuerst genau einmal vorgewarnt und frühestens nach Ablauf der Vorwarnfrist geschlossen.
 * - Blockierte Tickets (Per-Ticket-Ausnahme, offene Genehmigungen, Kollaborationen, Subtasks
 *   oder Master-Tickets mit offenen Child-Tickets) werden weder vorgewarnt noch geschlossen.
 * - Systemkommentare nutzen author_id = NULL und Audit-Einträge actor_user_id = NULL (kein user_id = 1 Fallback).
 */
final readonly class TicketAutoCloseService
{
    public const SETTING_ENABLED             = 'ticket.auto_close.enabled';
    public const SETTING_CLOSE_AFTER_DAYS    = 'ticket.auto_close.close_after_days';
    public const SETTING_ENABLED_TYPES       = 'ticket.auto_close.enabled_types';
    public const SETTING_WARNING_ENABLED     = 'ticket.auto_close.warning_enabled';
    public const SETTING_WARNING_DAYS_BEFORE = 'ticket.auto_close.warning_days_before';
    public const SETTING_SEND_CLOSURE_EMAIL  = 'ticket.auto_close.send_closure_email';
    public const SETTING_CLOSURE_COMMENT     = 'ticket.auto_close.closure_comment';

    public const MIN_CLOSE_DAYS         = 1;
    public const MAX_CLOSE_DAYS         = 365;
    public const DEFAULT_CLOSE_DAYS     = 7;
    public const DEFAULT_WARNING_DAYS   = 2;
    public const MAX_COMMENT_LENGTH     = 2000;

    public const BLOCK_PENDING_APPROVALS   = 'pending_approvals';
    public const BLOCK_OPEN_COLLABORATIONS = 'open_collaborations';
    public const BLOCK_OPEN_SUBTASKS       = 'open_subtasks';
    public const BLOCK_OPEN_CHILD_TICKETS  = 'open_child_tickets';

    public function __construct(
        private ?PDO $pdo = null,
        private ?TicketRepository $ticketRepository = null,
        private ?SlaRepository $slaRepository = null,
        private ?UserRepository $userRepository = null,
        private ?AuditLoggerService $auditLogger = null,
        private ?EventDispatcher $eventDispatcher = null,
        private ?ClockInterface $clock = null,
        private ?ApprovalWorkflowService $approvalWorkflowService = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?EmailTemplateService $emailTemplateService = null,
        private ?NotificationPreferenceService $notificationPreferenceService = null,
        private ?LocaleService $localeService = null,
        private ?TicketCoRequesterRepository $coRequesterRepository = null,
    ) {}

    // =========================================================================
    // 1. KONFIGURATIONSPFLEGE (SYSTEM_SETTINGS & AUDIT-LOG)
    // =========================================================================

    public static function createDefaultConfig(): TicketAutoCloseConfigDto
    {
        return new TicketAutoCloseConfigDto(
            enabled:           true,
            closeAfterDays:    self::DEFAULT_CLOSE_DAYS,
            enabledTypes:      [TicketType::INCIDENT->value, TicketType::SERVICE_REQUEST->value],
            warningEnabled:    true,
            warningDaysBefore: self::DEFAULT_WARNING_DAYS,
            sendClosureEmail:  true,
            closureComment:    '',
        );
    }

    public function getConfiguration(): TicketAutoCloseConfigDto
    {
        if ($this->pdo === null) {
            return self::createDefaultConfig();
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT `setting_key`, `setting_value`
                FROM `system_settings`
                WHERE `setting_key` IN (:k1, :k2, :k3, :k4, :k5, :k6, :k7)
            ");
            $stmt->execute([
                ':k1' => self::SETTING_ENABLED,
                ':k2' => self::SETTING_CLOSE_AFTER_DAYS,
                ':k3' => self::SETTING_ENABLED_TYPES,
                ':k4' => self::SETTING_WARNING_ENABLED,
                ':k5' => self::SETTING_WARNING_DAYS_BEFORE,
                ':k6' => self::SETTING_SEND_CLOSURE_EMAIL,
                ':k7' => self::SETTING_CLOSURE_COMMENT,
            ]);

            $settings = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $settings[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
            }

            if ($settings === []) {
                return self::createDefaultConfig();
            }

            $defaults = self::createDefaultConfig();
            $enabled = isset($settings[self::SETTING_ENABLED])
                ? self::parseBool($settings[self::SETTING_ENABLED])
                : $defaults->enabled;

            $closeDays = isset($settings[self::SETTING_CLOSE_AFTER_DAYS])
                ? (int) $settings[self::SETTING_CLOSE_AFTER_DAYS]
                : $defaults->closeAfterDays;
            $closeDays = max(self::MIN_CLOSE_DAYS, min(self::MAX_CLOSE_DAYS, $closeDays));

            $enabledTypes = $defaults->enabledTypes;
            if (array_key_exists(self::SETTING_ENABLED_TYPES, $settings)) {
                $decoded = json_decode($settings[self::SETTING_ENABLED_TYPES], true);
                if (is_array($decoded)) {
                    $enabledTypes = self::normalizeEnabledTypes($decoded);
                }
            }

            $warningEnabled = isset($settings[self::SETTING_WARNING_ENABLED])
                ? self::parseBool($settings[self::SETTING_WARNING_ENABLED])
                : $defaults->warningEnabled;

            $warningDays = isset($settings[self::SETTING_WARNING_DAYS_BEFORE])
                ? (int) $settings[self::SETTING_WARNING_DAYS_BEFORE]
                : $defaults->warningDaysBefore;
            if ($warningDays < 1) {
                $warningDays = 1;
            }
            if ($warningDays >= $closeDays) {
                $warningEnabled = false;
                $warningDays = max(1, $closeDays - 1);
            }

            $sendClosureEmail = isset($settings[self::SETTING_SEND_CLOSURE_EMAIL])
                ? self::parseBool($settings[self::SETTING_SEND_CLOSURE_EMAIL])
                : $defaults->sendClosureEmail;

            $closureComment = isset($settings[self::SETTING_CLOSURE_COMMENT])
                ? trim($settings[self::SETTING_CLOSURE_COMMENT])
                : '';

            return new TicketAutoCloseConfigDto(
                enabled:           $enabled,
                closeAfterDays:    $closeDays,
                enabledTypes:      $enabledTypes,
                warningEnabled:    $warningEnabled,
                warningDaysBefore: $warningDays,
                sendClosureEmail:  $sendClosureEmail,
                closureComment:    $closureComment,
            );
        } catch (Throwable) {
            return self::createDefaultConfig();
        }
    }

    /**
     * Validiert und speichert die Auto-Close-Konfiguration atomar in `system_settings` und `audit_logs`.
     */
    public function saveConfiguration(
        TicketAutoCloseConfigDto $dto,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): TicketAutoCloseConfigDto {
        if ($this->pdo === null) {
            throw new RuntimeException('Datenbankverbindung für das Speichern der Auto-Close-Konfiguration nicht verfügbar.');
        }

        if ($dto->closeAfterDays < self::MIN_CLOSE_DAYS || $dto->closeAfterDays > self::MAX_CLOSE_DAYS) {
            throw new ValidationException(Translator::trans('admin_settings.transitions.auto_close.error_days_range', [
                'min' => self::MIN_CLOSE_DAYS,
                'max' => self::MAX_CLOSE_DAYS,
            ]));
        }

        $normalizedTypes = self::normalizeEnabledTypes($dto->enabledTypes);
        if ($dto->enabled && $normalizedTypes === []) {
            throw new ValidationException(Translator::trans('admin_settings.transitions.auto_close.error_no_types'));
        }

        $warningDays = $dto->warningDaysBefore;
        if ($dto->warningEnabled) {
            if ($dto->closeAfterDays <= 1) {
                throw new ValidationException(Translator::trans('admin_settings.transitions.auto_close.error_warning_min_close_days'));
            }
            if ($warningDays < 1 || $warningDays >= $dto->closeAfterDays) {
                throw new ValidationException(Translator::trans('admin_settings.transitions.auto_close.error_warning_range', [
                    'max' => $dto->closeAfterDays - 1,
                ]));
            }
        } else {
            $warningDays = max(1, min($warningDays, max(1, $dto->closeAfterDays - 1)));
        }

        $cleanComment = trim($dto->closureComment);
        $commentLen = function_exists('mb_strlen') ? mb_strlen($cleanComment) : strlen($cleanComment);
        if ($commentLen > self::MAX_COMMENT_LENGTH) {
            throw new ValidationException(Translator::trans('admin_settings.transitions.auto_close.error_comment_length', [
                'max' => self::MAX_COMMENT_LENGTH,
            ]));
        }

        $normalizedDto = new TicketAutoCloseConfigDto(
            enabled:           $dto->enabled,
            closeAfterDays:    $dto->closeAfterDays,
            enabledTypes:      $normalizedTypes,
            warningEnabled:    $dto->warningEnabled,
            warningDaysBefore: $warningDays,
            sendClosureEmail:  $dto->sendClosureEmail,
            closureComment:    $cleanComment,
        );

        $oldConfig = $this->getConfiguration();
        $clock     = $this->clock ?? new SystemClock();
        $nowStr    = $clock->now()->format('Y-m-d H:i:s');

        $pairs = [
            self::SETTING_ENABLED             => $normalizedDto->enabled ? '1' : '0',
            self::SETTING_CLOSE_AFTER_DAYS    => (string) $normalizedDto->closeAfterDays,
            self::SETTING_ENABLED_TYPES       => (string) json_encode($normalizedDto->enabledTypes, JSON_UNESCAPED_UNICODE),
            self::SETTING_WARNING_ENABLED     => $normalizedDto->warningEnabled ? '1' : '0',
            self::SETTING_WARNING_DAYS_BEFORE => (string) $normalizedDto->warningDaysBefore,
            self::SETTING_SEND_CLOSURE_EMAIL  => $normalizedDto->sendClosureEmail ? '1' : '0',
            self::SETTING_CLOSURE_COMMENT     => $normalizedDto->closureComment,
        ];

        $this->pdo->beginTransaction();
        try {
            foreach ($pairs as $key => $val) {
                $this->upsertSetting($key, $val, $nowStr);
            }

            $audit = $this->auditLogger ?? new AuditLoggerService(new AuditLogRepository($this->pdo), $clock);
            $audit->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'system_settings',
                entityId:    0,
                action:      'ticket_auto_close_updated',
                oldValues:   [
                    'enabled'             => $oldConfig->enabled,
                    'close_after_days'    => $oldConfig->closeAfterDays,
                    'enabled_types'       => $oldConfig->enabledTypes,
                    'warning_enabled'     => $oldConfig->warningEnabled,
                    'warning_days_before' => $oldConfig->warningDaysBefore,
                    'send_closure_email'  => $oldConfig->sendClosureEmail,
                    'closure_comment'     => $oldConfig->closureComment,
                ],
                newValues:   [
                    'enabled'             => $normalizedDto->enabled,
                    'close_after_days'    => $normalizedDto->closeAfterDays,
                    'enabled_types'       => $normalizedDto->enabledTypes,
                    'warning_enabled'     => $normalizedDto->warningEnabled,
                    'warning_days_before' => $normalizedDto->warningDaysBefore,
                    'send_closure_email'  => $normalizedDto->sendClosureEmail,
                    'closure_comment'     => $normalizedDto->closureComment,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $normalizedDto;
    }

    // =========================================================================
    // 2. LIVE-VORSCHAU, EINZELTICKET-STATUS & PER-TICKET-AUSNAHME (OPT-OUT)
    // =========================================================================

    /**
     * Berechnet aggregierte Kennzahlen für die Live-Vorschau auf /admin/transitions.
     * Gibt bewusst keine Ticketnummern oder vertraulichen Details preis.
     */
    public function getPreviewStats(?TicketAutoCloseConfigDto $configOverride = null): TicketAutoClosePreviewDto
    {
        $config = $configOverride ?? $this->getConfiguration();
        if (!$config->enabled || $config->enabledTypes === [] || $this->ticketRepository === null) {
            return new TicketAutoClosePreviewDto(0, 0, 0, 0, 0);
        }

        $now        = ($this->clock ?? new SystemClock())->now();
        $candidates = $this->ticketRepository->findResolvedTicketsForAutoClose($config->enabledTypes);

        $total      = count($candidates);
        $dueWarn    = 0;
        $dueClose   = 0;
        $blocked    = 0;
        $exempt     = 0;

        foreach ($candidates as $ticket) {
            if ($ticket->autoCloseExempt) {
                $exempt++;
                continue;
            }
            if ($this->evaluateBlockingReasons($ticket) !== []) {
                $blocked++;
                continue;
            }

            $eval = $this->evaluateSchedule($ticket, $config, $now);
            if ($eval['dueForWarning']) {
                $dueWarn++;
            } elseif ($eval['dueForClose']) {
                $dueClose++;
            }
        }

        return new TicketAutoClosePreviewDto(
            totalResolvedCount: $total,
            dueForWarningCount: $dueWarn,
            dueForCloseCount:   $dueClose,
            blockedCount:       $blocked,
            exemptCount:        $exempt,
        );
    }

    /**
     * Ermittelt den aufbereiteten Auto-Close-Status eines einzelnen Tickets für views/tickets/show.php.
     */
    public function getTicketStatusSummary(Ticket $ticket): TicketAutoCloseStatusDto
    {
        $config      = $this->getConfiguration();
        $typeEnabled = $config->appliesToType($ticket->type);
        $applicable  = $config->enabled
            && $typeEnabled
            && $ticket->status === TicketStatus::RESOLVED
            && $ticket->resolvedAt !== null;

        $blockingReasons  = $applicable && !$ticket->autoCloseExempt ? $this->evaluateBlockingReasons($ticket) : [];
        $scheduledCloseAt = null;

        if ($applicable && !$ticket->autoCloseExempt && $blockingReasons === []) {
            $now = ($this->clock ?? new SystemClock())->now();
            $scheduledCloseAt = $this->evaluateSchedule($ticket, $config, $now)['scheduledCloseAt'];
        }

        return new TicketAutoCloseStatusDto(
            globallyEnabled:   $config->enabled,
            typeEnabled:       $typeEnabled,
            isApplicable:      $applicable,
            isExempt:          $ticket->autoCloseExempt,
            blockingReasons:   $blockingReasons,
            scheduledCloseAt:  $scheduledCloseAt,
            warningSentAt:     $ticket->autoCloseWarningSentAt,
            warningEnabled:    $config->hasActiveWarning(),
            closeAfterDays:    $config->closeAfterDays,
            warningDaysBefore: $config->warningDaysBefore,
        );
    }

    /**
     * Schaltet die dauerhafte Per-Ticket-Ausnahme gegen automatisches Schließen um (F-112).
     * Fail-closed Berechtigungsprüfung: nur reguläre Bearbeiter mit Center-Zugehörigkeit (kein Revisor/Approver).
     */
    public function setTicketExempt(
        int $ticketId,
        bool $exempt,
        int $actorUserId,
        UserRole $actorRole,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): Ticket {
        if ($this->pdo === null || $this->ticketRepository === null || $this->userRepository === null) {
            throw new RuntimeException('Erforderliche Abhängigkeiten für Auto-Close-Ausnahme nicht verfügbar.');
        }

        if ($actorUserId <= 0 || $actorRole->isReadOnly() || $actorRole === UserRole::APPROVER || !$actorRole->isStaff()) {
            throw new AuthorizationException(Translator::trans('tickets.auto_close.errors.exempt_forbidden'));
        }

        $actor = $this->userRepository->findById($actorUserId);
        if ($actor === null || !$actor->isActive || $actor->role->isReadOnly() || $actor->role === UserRole::APPROVER || !$actor->role->isStaff()) {
            throw new AuthorizationException(Translator::trans('tickets.auto_close.errors.exempt_forbidden'));
        }

        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            throw new NotFoundException(Translator::trans('tickets.auto_close.errors.not_found', ['id' => $ticketId]));
        }

        $this->assertStaffCenterAccessForExempt($ticket, $actor->id, $actor->roleId, $actor->isSystemAdmin());

        $clock = $this->clock ?? new SystemClock();
        $now   = $clock->now();

        if ($ticket->autoCloseExempt === $exempt) {
            return $ticket;
        }

        $this->pdo->beginTransaction();
        try {
            $this->ticketRepository->updateAutoCloseExempt($ticket->id, $exempt, $now);

            $audit = $this->auditLogger ?? new AuditLoggerService(new AuditLogRepository($this->pdo), $clock);
            $audit->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'ticket',
                entityId:    $ticket->id,
                action:      'auto_close_exempt_updated',
                oldValues:   ['auto_close_exempt' => $ticket->autoCloseExempt],
                newValues:   ['auto_close_exempt' => $exempt],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->ticketRepository->findById($ticket->id) ?? $ticket;
    }

    // =========================================================================
    // 3. ZYKLISCHE VERARBEITUNG (CLI-WORKER cli/cron_ticket_auto_close.php)
    // =========================================================================

    public function processDueTickets(): TicketAutoCloseRunResultDto
    {
        $config = $this->getConfiguration();
        if (!$config->enabled || $config->enabledTypes === [] || $this->pdo === null || $this->ticketRepository === null) {
            return new TicketAutoCloseRunResultDto(0, 0, 0, 0, 0, 0);
        }

        $clock      = $this->clock ?? new SystemClock();
        $now        = $clock->now();
        $candidates = $this->ticketRepository->findResolvedTicketsForAutoClose($config->enabledTypes);

        $checked        = count($candidates);
        $warningsSent   = 0;
        $closed         = 0;
        $skippedExempt  = 0;
        $skippedBlocked = 0;
        $conflicts      = 0;

        foreach ($candidates as $ticket) {
            if ($ticket->autoCloseExempt) {
                $skippedExempt++;
                continue;
            }

            if ($this->evaluateBlockingReasons($ticket) !== []) {
                $skippedBlocked++;
                continue;
            }

            $schedule = $this->evaluateSchedule($ticket, $config, $now);

            if ($schedule['dueForWarning']) {
                if ($this->sendPreCloseWarning($ticket, $config, $schedule['scheduledCloseAt'] ?? $now, $now)) {
                    $warningsSent++;
                }
                continue;
            }

            if ($schedule['dueForClose']) {
                $outcome = $this->closeTicketAutomatically($ticket, $config, $now);
                if ($outcome === 'closed') {
                    $closed++;
                } elseif ($outcome === 'conflict') {
                    $conflicts++;
                }
            }
        }

        return new TicketAutoCloseRunResultDto(
            checked:        $checked,
            warningsSent:   $warningsSent,
            closed:         $closed,
            skippedExempt:  $skippedExempt,
            skippedBlocked: $skippedBlocked,
            conflicts:      $conflicts,
        );
    }

    /**
     * Ermittelt alle aktiven fachlichen Sperrgründe für ein gelöstes Ticket.
     *
     * @return list<string>
     */
    public function evaluateBlockingReasons(Ticket $ticket): array
    {
        $reasons = [];

        if ($this->approvalWorkflowService !== null && $this->approvalWorkflowService->hasPendingApprovalsForTicket($ticket->id)) {
            $reasons[] = self::BLOCK_PENDING_APPROVALS;
        } elseif ($this->approvalWorkflowService === null && $this->pdo !== null && $this->hasPendingApprovalsFallback($ticket->id)) {
            $reasons[] = self::BLOCK_PENDING_APPROVALS;
        }

        if ($this->ticketRepository !== null) {
            if ($this->ticketRepository->countOpenCollaborations($ticket->id) > 0) {
                $reasons[] = self::BLOCK_OPEN_COLLABORATIONS;
            }
            if ($this->ticketRepository->countOpenSubtasks($ticket->id) > 0) {
                $reasons[] = self::BLOCK_OPEN_SUBTASKS;
            }
            if ($this->ticketRepository->countOpenChildTickets($ticket->id) > 0) {
                $reasons[] = self::BLOCK_OPEN_CHILD_TICKETS;
            }
        }

        return $reasons;
    }

    /**
     * Berechnet Fälligkeit für Vorwarnung und Schließung unter Wahrung der Altticket-Schonfrist.
     *
     * @return array{dueForWarning: bool, dueForClose: bool, scheduledCloseAt: ?DateTimeImmutable}
     */
    private function evaluateSchedule(Ticket $ticket, TicketAutoCloseConfigDto $config, DateTimeImmutable $now): array
    {
        if ($ticket->resolvedAt === null) {
            return ['dueForWarning' => false, 'dueForClose' => false, 'scheduledCloseAt' => null];
        }

        $baseCloseAt = $ticket->resolvedAt->add(new DateInterval('P' . $config->closeAfterDays . 'D'));

        if ($config->hasActiveWarning()) {
            $warnOffsetDays   = max(1, $config->closeAfterDays - $config->warningDaysBefore);
            $warningTriggerAt = $ticket->resolvedAt->add(new DateInterval('P' . $warnOffsetDays . 'D'));

            if ($ticket->autoCloseWarningSentAt !== null) {
                $warnGraceCloseAt = $ticket->autoCloseWarningSentAt->add(new DateInterval('P' . $config->warningDaysBefore . 'D'));
                $effectiveCloseAt = $warnGraceCloseAt > $baseCloseAt ? $warnGraceCloseAt : $baseCloseAt;

                return [
                    'dueForWarning'    => false,
                    'dueForClose'      => $now >= $effectiveCloseAt,
                    'scheduledCloseAt' => $effectiveCloseAt,
                ];
            }

            // Noch nicht vorgewarnt: bei Erreichen der Vorwarnstufe immer erst 1x warnen (schützt auch Alttickets)
            $dueForWarning = $now >= $warningTriggerAt;
            $projectedClose = $baseCloseAt;
            if ($dueForWarning) {
                $graceFromNow = $now->add(new DateInterval('P' . $config->warningDaysBefore . 'D'));
                if ($graceFromNow > $projectedClose) {
                    $projectedClose = $graceFromNow;
                }
            }

            return [
                'dueForWarning'    => $dueForWarning,
                'dueForClose'      => false,
                'scheduledCloseAt' => $projectedClose,
            ];
        }

        return [
            'dueForWarning'    => false,
            'dueForClose'      => $now >= $baseCloseAt,
            'scheduledCloseAt' => $baseCloseAt,
        ];
    }

    private function sendPreCloseWarning(
        Ticket $ticket,
        TicketAutoCloseConfigDto $config,
        DateTimeImmutable $scheduledCloseAt,
        DateTimeImmutable $now,
    ): bool {
        if ($this->pdo === null || $this->ticketRepository === null) {
            return false;
        }

        $clock = $this->clock ?? new SystemClock();

        $this->pdo->beginTransaction();
        try {
            // Atomarer Idempotenz-Guard gegen Doppelversand bei konkurrierenden Läufen
            if (!$this->ticketRepository->markAutoCloseWarningSent($ticket->id, $now)) {
                $this->pdo->rollBack();
                return false;
            }

            $mailEnqueued = $this->enqueueWarningMail($ticket, $config, $scheduledCloseAt, $now);

            $audit = $this->auditLogger ?? new AuditLoggerService(new AuditLogRepository($this->pdo), $clock);
            $audit->record(new RecordAuditLogDto(
                actorUserId: null,
                entityType:  'ticket',
                entityId:    $ticket->id,
                action:      'auto_close_warning_sent',
                oldValues:   ['auto_close_warning_sent_at' => null],
                newValues:   [
                    'auto_close_warning_sent_at' => $now->format('Y-m-d H:i:s'),
                    'scheduled_close_at'         => $scheduledCloseAt->format('Y-m-d H:i:s'),
                    'warning_days_before'        => $config->warningDaysBefore,
                    'mail_enqueued'              => $mailEnqueued,
                ],
                ipAddress:   null,
                userAgent:   'CLI/cron_ticket_auto_close',
            ));

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return 'closed'|'conflict'
     */
    private function closeTicketAutomatically(
        Ticket $ticket,
        TicketAutoCloseConfigDto $config,
        DateTimeImmutable $now,
    ): string {
        if ($this->pdo === null || $this->ticketRepository === null) {
            return 'conflict';
        }

        $clock          = $this->clock ?? new SystemClock();
        $instanceLocale = $this->resolveInstanceDefaultLocale();
        $commentBody    = $this->buildClosureComment($config, $instanceLocale);
        $systemAuthor   = Translator::trans('tickets.auto_close.system_author_name', [], $instanceLocale);

        $this->pdo->beginTransaction();
        try {
            $updated = $this->ticketRepository->updateStatusWithOptimisticLock(
                ticketId:          $ticket->id,
                newStatus:         TicketStatus::CLOSED,
                resolutionSummary: $ticket->resolutionSummary,
                resolvedAtUtc:     $ticket->resolvedAt ?? $now,
                closedAtUtc:       $now,
                expectedVersion:   $ticket->version,
                nowUtc:            $now,
            );

            if (!$updated) {
                $this->pdo->rollBack();
                return 'conflict';
            }

            $this->ticketRepository->insertSystemComment(
                ticketId:   $ticket->id,
                body:       $commentBody,
                nowUtc:     $now,
                isInternal: false,
            );

            try {
                $this->ticketRepository->recordTicketActivity(
                    ticketId:    $ticket->id,
                    nowUtc:      $now,
                    authorName:  $systemAuthor,
                    isRequester: false,
                );
            } catch (Throwable) {
                // Aktivitätsspalten sind optional in Minimal-Test-Schemas
            }

            $audit = $this->auditLogger ?? new AuditLoggerService(new AuditLogRepository($this->pdo), $clock);
            $audit->record(new RecordAuditLogDto(
                actorUserId: null,
                entityType:  'ticket',
                entityId:    $ticket->id,
                action:      'auto_closed',
                oldValues:   [
                    'status'  => $ticket->status->value,
                    'version' => $ticket->version,
                ],
                newValues:   [
                    'status'              => TicketStatus::CLOSED->value,
                    'close_after_days'    => $config->closeAfterDays,
                    'warning_sent_at'     => $ticket->autoCloseWarningSentAt?->format('Y-m-d H:i:s'),
                    'send_closure_email'  => $config->sendClosureEmail,
                    'version'             => $ticket->version + 1,
                ],
                ipAddress:   null,
                userAgent:   'CLI/cron_ticket_auto_close',
            ));

            $updatedTicket = $this->ticketRepository->findById($ticket->id) ?? $ticket;

            if ($config->sendClosureEmail) {
                $this->enqueueClosureMail($updatedTicket, $config, $now);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        // Events erst nach erfolgreichem Commit dispatchen (ARCH-05)
        if ($this->eventDispatcher !== null) {
            $this->eventDispatcher->dispatch(new TicketStatusChangedEvent(
                ticket:         $updatedTicket,
                previousStatus: $ticket->status,
                newStatus:      TicketStatus::CLOSED,
                actorUserId:    null,
                comment:        $commentBody,
                occurredAt:     $now,
                ipAddress:      null,
                userAgent:      'CLI/cron_ticket_auto_close',
                isAutoClose:    true,
            ));
        }

        return 'closed';
    }

    // =========================================================================
    // 4. E-MAIL-VERSAND & HILFSMETHODEN
    // =========================================================================

    private function enqueueWarningMail(
        Ticket $ticket,
        TicketAutoCloseConfigDto $config,
        DateTimeImmutable $scheduledCloseAt,
        DateTimeImmutable $now,
    ): bool {
        if ($this->slaRepository === null || $this->userRepository === null) {
            return false;
        }

        $recipients = $this->resolveActiveRequesterUsers($ticket);
        if ($recipients === []) {
            return false;
        }

        $ticketUrl     = $this->buildTicketDeepLink($ticket->id);
        $remainingDays = max(1, (int) ceil(max(1, $scheduledCloseAt->getTimestamp() - $now->getTimestamp()) / 86400));
        $inReplyTo     = $ticket->externalMessageId ?? $this->buildOpaqueMessageId(sprintf('ticket-%d-created', $ticket->id));
        $enqueuedAny   = false;

        foreach ($recipients as $requester) {
            if (
                $this->notificationPreferenceService !== null
                && !$this->notificationPreferenceService->shouldSendEmail($requester->id, NotificationEvent::TICKET_AUTO_CLOSE_WARNING)
            ) {
                continue;
            }

            $targetLocale = $this->resolveRecipientLocale($requester->locale);
            $rendered = LocaleContext::runWithLocale($targetLocale, function () use ($ticket, $requester, $config, $scheduledCloseAt, $remainingDays, $ticketUrl, $targetLocale): array {
                $vars = [
                    'recipient_name'   => $requester->fullName(),
                    'ticket_number'    => $ticket->ticketNumber,
                    'ticket_title'     => $ticket->title,
                    'auto_close_date'  => \App\Core\LocaleFormatter::formatDate($scheduledCloseAt, '', $targetLocale),
                    'remaining_days'   => $remainingDays,
                    'close_after_days' => $config->closeAfterDays,
                    'ticket_url'       => $ticketUrl,
                ];

                return $this->renderTemplate(SystemEmailTemplate::TICKET_AUTO_CLOSE_WARNING, $vars, $ticket->serviceCenterId, $targetLocale);
            });

            if (!$rendered['shouldSend']) {
                continue;
            }

            $seed = $requester->id === $ticket->requesterId
                ? sprintf('ticket-%d-auto-close-warning-%s', $ticket->id, $now->format('U'))
                : sprintf('ticket-%d-auto-close-warning-u%d-%s', $ticket->id, $requester->id, $now->format('U'));
            $messageId = $this->buildOpaqueMessageId($seed);

            $this->slaRepository->enqueueMail(new EnqueueMailDto(
                ticketId:        $ticket->id,
                recipientEmail:  $requester->email,
                recipientName:   $requester->fullName(),
                subject:         $rendered['subject'],
                bodyText:        $rendered['body'],
                eventName:       NotificationEvent::TICKET_AUTO_CLOSE_WARNING->value,
                messageIdHeader: $messageId,
                inReplyToHeader: $inReplyTo,
                serviceCenterId: $ticket->serviceCenterId,
            ), $now);

            $enqueuedAny = true;
        }

        return $enqueuedAny;
    }

    private function enqueueClosureMail(
        Ticket $ticket,
        TicketAutoCloseConfigDto $config,
        DateTimeImmutable $now,
    ): bool {
        if ($this->slaRepository === null || $this->userRepository === null) {
            return false;
        }

        $recipients = $this->resolveActiveRequesterUsers($ticket);
        if ($recipients === []) {
            return false;
        }

        $ticketUrl      = $this->buildTicketDeepLink($ticket->id);
        $resolutionText = ($ticket->resolutionSummary !== null && trim($ticket->resolutionSummary) !== '')
            ? trim($ticket->resolutionSummary)
            : '';
        $inReplyTo      = $ticket->externalMessageId ?? $this->buildOpaqueMessageId(sprintf('ticket-%d-created', $ticket->id));
        $enqueuedAny    = false;

        foreach ($recipients as $requester) {
            if (
                $this->notificationPreferenceService !== null
                && !$this->notificationPreferenceService->shouldSendEmail($requester->id, NotificationEvent::TICKET_AUTO_CLOSED)
            ) {
                continue;
            }

            $targetLocale = $this->resolveRecipientLocale($requester->locale);
            $rendered = LocaleContext::runWithLocale($targetLocale, function () use ($ticket, $requester, $config, $resolutionText, $ticketUrl, $targetLocale): array {
                $vars = [
                    'recipient_name'     => $requester->fullName(),
                    'ticket_number'      => $ticket->ticketNumber,
                    'ticket_title'       => $ticket->title,
                    'close_after_days'   => $config->closeAfterDays,
                    'resolution_summary' => $resolutionText,
                    'ticket_url'         => $ticketUrl,
                ];

                return $this->renderTemplate(SystemEmailTemplate::TICKET_AUTO_CLOSED, $vars, $ticket->serviceCenterId, $targetLocale);
            });

            if (!$rendered['shouldSend']) {
                continue;
            }

            $seed = $requester->id === $ticket->requesterId
                ? sprintf('ticket-%d-auto-closed-%d', $ticket->id, $ticket->version)
                : sprintf('ticket-%d-auto-closed-%d-u%d', $ticket->id, $ticket->version, $requester->id);
            $messageId = $this->buildOpaqueMessageId($seed);

            $this->slaRepository->enqueueMail(new EnqueueMailDto(
                ticketId:        $ticket->id,
                recipientEmail:  $requester->email,
                recipientName:   $requester->fullName(),
                subject:         $rendered['subject'],
                bodyText:        $rendered['body'],
                eventName:       NotificationEvent::TICKET_AUTO_CLOSED->value,
                messageIdHeader: $messageId,
                inReplyToHeader: $inReplyTo,
                serviceCenterId: $ticket->serviceCenterId,
            ), $now);

            $enqueuedAny = true;
        }

        return $enqueuedAny;
    }

    /**
     * Erzeugt deterministische, ohne APP_KEY nicht erratbare Message-IDs (SA-H11).
     */
    private function buildOpaqueMessageId(string $semanticKey): string
    {
        try {
            $tag = substr(\App\Core\Crypto::signHmac($semanticKey, 'mail-message-id'), 0, 16);
        } catch (Throwable) {
            $tag = bin2hex(random_bytes(8));
        }

        return sprintf('<%s-%s@serviceanker.local>', $semanticKey, $tag);
    }

    /**
     * Liefert Hauptmelder und alle aktiven Mitmelder dedupliziert für Auto-Close-Mails (F-112 / F-114).
     *
     * @return list<\App\Models\User>
     */
    private function resolveActiveRequesterUsers(Ticket $ticket): array
    {
        if ($this->userRepository === null) {
            return [];
        }

        $users = [];
        $seen = [];

        $primary = $this->userRepository->findById($ticket->requesterId);
        if ($primary !== null && $primary->isActive && !$primary->isAnonymized && trim($primary->email) !== '') {
            $users[] = $primary;
            $seen[$primary->id] = true;
        }

        $coReqRepo = $this->coRequesterRepository ?? ($this->pdo !== null ? new TicketCoRequesterRepository($this->pdo) : null);
        if ($coReqRepo !== null) {
            try {
                foreach ($coReqRepo->findUserIdsByTicketId($ticket->id) as $uid) {
                    if ($uid <= 0 || isset($seen[$uid])) {
                        continue;
                    }
                    $u = $this->userRepository->findById($uid);
                    if ($u !== null && $u->isActive && !$u->isAnonymized && trim($u->email) !== '') {
                        $users[] = $u;
                        $seen[$u->id] = true;
                    }
                }
            } catch (Throwable) {
            }
        }

        return $users;
    }

    private function buildClosureComment(TicketAutoCloseConfigDto $config, string $locale): string
    {
        if (trim($config->closureComment) !== '') {
            return str_replace('{days}', (string) $config->closeAfterDays, trim($config->closureComment));
        }

        return Translator::trans('tickets.auto_close.default_comment', [
            'days' => $config->closeAfterDays,
        ], $locale);
    }

    private function assertStaffCenterAccessForExempt(Ticket $ticket, int $actorUserId, int $actorRoleId, bool $isSystemAdmin): void
    {
        if ($isSystemAdmin || $this->serviceCenterRepository === null || $ticket->serviceCenterId <= 0) {
            return;
        }

        $perms = $this->userRepository !== null
            ? $this->userRepository->findPermissionSlugsByRoleId($actorRoleId)
            : [];
        if (in_array('service_center.view_all', $perms, true)) {
            return;
        }

        if (!$this->serviceCenterRepository->isUserAssignedToCenter($ticket->serviceCenterId, $actorUserId)) {
            throw new AuthorizationException(Translator::trans('tickets.auto_close.errors.exempt_forbidden'));
        }
    }

    private function hasPendingApprovalsFallback(int $ticketId): bool
    {
        if ($this->pdo === null) {
            return false;
        }

        try {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) FROM `ticket_approvals` WHERE `ticket_id` = :ticket_id AND `status` = 'pending'"
            );
            $stmt->execute([':ticket_id' => $ticketId]);
            return ((int) $stmt->fetchColumn()) > 0;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param array<string, string|int|float|bool|null> $variables
     * @return array{shouldSend: bool, subject: string, body: string}
     */
    private function renderTemplate(
        SystemEmailTemplate $template,
        array $variables,
        ?int $serviceCenterId,
        ?string $locale = null,
    ): array {
        if ($this->emailTemplateService !== null) {
            $rendered = $this->emailTemplateService->renderTemplate($template, $variables, $serviceCenterId, $locale);
            return [
                'shouldSend' => $rendered->shouldSend,
                'subject'    => $rendered->subject,
                'body'       => $rendered->bodyText,
            ];
        }

        $variables['signature'] = $template->defaultSignatureFallback($locale);
        return [
            'shouldSend' => true,
            'subject'    => trim(EmailTemplateService::interpolate($template->defaultSubject($locale), $variables)),
            'body'       => trim(EmailTemplateService::interpolate($template->defaultBody($locale), $variables)),
        ];
    }

    private function buildTicketDeepLink(int $ticketId): string
    {
        $baseUrl = rtrim((string) Env::get('APP_URL', 'http://localhost:8080'), '/');
        return $baseUrl . '/tickets/' . $ticketId;
    }

    private function resolveRecipientLocale(?string $userLocale): string
    {
        if ($userLocale !== null) {
            $clean = trim($userLocale);
            if (LocaleRegistry::isValidCode($clean) && LocaleRegistry::has($clean)) {
                return $clean;
            }
        }

        return $this->resolveInstanceDefaultLocale();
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

    /**
     * @param array<int|string, mixed> $rawTypes
     * @return list<string>
     */
    public static function normalizeEnabledTypes(array $rawTypes): array
    {
        $validTypes = array_map(static fn(TicketType $t): string => $t->value, TicketType::cases());
        $clean = [];
        foreach ($rawTypes as $item) {
            $str = trim((string) $item);
            if ($str !== '' && in_array($str, $validTypes, true) && !in_array($str, $clean, true)) {
                $clean[] = $str;
            }
        }
        return $clean;
    }

    private static function parseBool(string $raw): bool
    {
        return in_array(strtolower(trim($raw)), ['1', 'true', 'yes', 'on'], true);
    }

    private function upsertSetting(string $key, string $value, string $nowStr): void
    {
        if ($this->pdo === null) {
            return;
        }

        $checkStmt = $this->pdo->prepare("SELECT COUNT(*) FROM `system_settings` WHERE `setting_key` = :key");
        $checkStmt->execute([':key' => $key]);
        $exists = ((int) $checkStmt->fetchColumn()) > 0;

        if ($exists) {
            $updStmt = $this->pdo->prepare("
                UPDATE `system_settings`
                SET `setting_value` = :val, `updated_at` = :updated_at
                WHERE `setting_key` = :key
            ");
            $updStmt->execute([
                ':val'        => $value,
                ':updated_at' => $nowStr,
                ':key'        => $key,
            ]);
        } else {
            $insStmt = $this->pdo->prepare("
                INSERT INTO `system_settings` (`setting_key`, `setting_value`, `created_at`, `updated_at`)
                VALUES (:key, :val, :created_at, :updated_at)
            ");
            $insStmt->execute([
                ':key'        => $key,
                ':val'        => $value,
                ':created_at' => $nowStr,
                ':updated_at' => $nowStr,
            ]);
        }
    }
}
