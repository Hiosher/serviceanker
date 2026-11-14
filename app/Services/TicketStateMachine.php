<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\TicketStateMachineConfigDto;
use App\Enums\StateMachineMode;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Exceptions\InvalidStateTransitionException;
use App\Repositories\AuditLogRepository;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Rollenbasierte ITIL v4 & individuell konfigurierbare State Machine für Ticket-Statusübergänge (Meilenstein 2 & F-036).
 * Prüft erlaubte Statuswechsel pro Benutzerrolle sowie zwingende Pflichtfelder
 * (z.B. Lösungstext bei Lösung/Schließung, Rückfragegrund bei Pending-Status).
 *
 * Unterstützt zwei Betriebsmodi (steuerbar über die Systemeinstellungen):
 * - StateMachineMode::ITIL   (Standard: Striktes ITIL-v4-Regelwerk)
 * - StateMachineMode::CUSTOM (Individuell steuerbare Übergangs-Matrix & Pflichtfeld-Regeln)
 */
final readonly class TicketStateMachine
{
    private const MIN_RESOLUTION_SUMMARY_LENGTH = 10;

    public const SETTING_MODE                       = 'ticket.state_machine.mode';
    public const SETTING_STAFF_TRANSITIONS          = 'ticket.state_machine.staff_transitions';
    public const SETTING_REQUESTER_TRANSITIONS      = 'ticket.state_machine.requester_transitions';
    public const SETTING_REQUIRE_RESOLUTION_SUMMARY = 'ticket.state_machine.require_resolution_summary';
    public const SETTING_REQUIRE_PENDING_COMMENT    = 'ticket.state_machine.require_pending_comment';
    public const SETTING_REQUIRE_REOPEN_COMMENT     = 'ticket.state_machine.require_reopen_comment';

    public function __construct(
        private ?PDO $pdo = null,
        private ?AuditLoggerService $auditLogger = null,
        private ?ClockInterface $clock = null,
        private ?TicketStateMachineConfigDto $explicitConfig = null,
    ) {}

    // =========================================================================
    // 1. ÜBERGANGS-PRESETS (ITIL V4 & KMU-FLEXIBEL) & KONFIGURATIONSPFLEGE
    // =========================================================================

    /**
     * Liefert die Standard-Übergangsmatrix für IT-Personal (Agent, Teamlead, Asset Manager, Admin) nach ITIL v4.
     *
     * @return array<string, list<string>>
     */
    public static function getItilDefaultStaffTransitions(): array
    {
        return [
            TicketStatus::NEW->value => [
                TicketStatus::ASSIGNED->value,
                TicketStatus::IN_PROGRESS->value,
                TicketStatus::RESOLVED->value,
            ],
            TicketStatus::ASSIGNED->value => [
                TicketStatus::IN_PROGRESS->value,
                TicketStatus::PENDING_CUSTOMER->value,
                TicketStatus::PENDING_VENDOR->value,
                TicketStatus::RESOLVED->value,
            ],
            TicketStatus::IN_PROGRESS->value => [
                TicketStatus::ASSIGNED->value,
                TicketStatus::PENDING_CUSTOMER->value,
                TicketStatus::PENDING_VENDOR->value,
                TicketStatus::RESOLVED->value,
            ],
            TicketStatus::PENDING_CUSTOMER->value => [
                TicketStatus::IN_PROGRESS->value,
                TicketStatus::RESOLVED->value,
                TicketStatus::CLOSED->value,
            ],
            TicketStatus::PENDING_VENDOR->value => [
                TicketStatus::IN_PROGRESS->value,
                TicketStatus::RESOLVED->value,
            ],
            TicketStatus::RESOLVED->value => [
                TicketStatus::CLOSED->value,
                TicketStatus::IN_PROGRESS->value,
            ],
            TicketStatus::CLOSED->value => [],
        ];
    }

    /**
     * Liefert die Standard-Übergangsmatrix für Melder (Requester) nach ITIL v4.
     *
     * @return array<string, list<string>>
     */
    public static function getItilDefaultRequesterTransitions(): array
    {
        return [
            TicketStatus::NEW->value              => [],
            TicketStatus::ASSIGNED->value         => [],
            TicketStatus::IN_PROGRESS->value      => [],
            TicketStatus::PENDING_CUSTOMER->value => [
                TicketStatus::IN_PROGRESS->value,
            ],
            TicketStatus::PENDING_VENDOR->value   => [],
            TicketStatus::RESOLVED->value         => [
                TicketStatus::CLOSED->value,
                TicketStatus::IN_PROGRESS->value,
            ],
            TicketStatus::CLOSED->value           => [],
        ];
    }

    /**
     * Liefert die praxisorientierte / flexible Übergangsmatrix für IT-Personal (KMU-Preset):
     * Erlaubt u. a. direkte Rückfragen (Warten auf Kunde / Drittanbieter) bereits aus dem Status "Neu"
     * sowie direktes Schließen und Wiedereröffnen.
     *
     * @return array<string, list<string>>
     */
    public static function getFlexibleDefaultStaffTransitions(): array
    {
        return [
            TicketStatus::NEW->value => [
                TicketStatus::ASSIGNED->value,
                TicketStatus::IN_PROGRESS->value,
                TicketStatus::PENDING_CUSTOMER->value,
                TicketStatus::PENDING_VENDOR->value,
                TicketStatus::RESOLVED->value,
                TicketStatus::CLOSED->value,
            ],
            TicketStatus::ASSIGNED->value => [
                TicketStatus::IN_PROGRESS->value,
                TicketStatus::PENDING_CUSTOMER->value,
                TicketStatus::PENDING_VENDOR->value,
                TicketStatus::RESOLVED->value,
                TicketStatus::CLOSED->value,
            ],
            TicketStatus::IN_PROGRESS->value => [
                TicketStatus::ASSIGNED->value,
                TicketStatus::PENDING_CUSTOMER->value,
                TicketStatus::PENDING_VENDOR->value,
                TicketStatus::RESOLVED->value,
                TicketStatus::CLOSED->value,
            ],
            TicketStatus::PENDING_CUSTOMER->value => [
                TicketStatus::ASSIGNED->value,
                TicketStatus::IN_PROGRESS->value,
                TicketStatus::PENDING_VENDOR->value,
                TicketStatus::RESOLVED->value,
                TicketStatus::CLOSED->value,
            ],
            TicketStatus::PENDING_VENDOR->value => [
                TicketStatus::ASSIGNED->value,
                TicketStatus::IN_PROGRESS->value,
                TicketStatus::PENDING_CUSTOMER->value,
                TicketStatus::RESOLVED->value,
                TicketStatus::CLOSED->value,
            ],
            TicketStatus::RESOLVED->value => [
                TicketStatus::IN_PROGRESS->value,
                TicketStatus::PENDING_CUSTOMER->value,
                TicketStatus::CLOSED->value,
            ],
            TicketStatus::CLOSED->value => [
                TicketStatus::IN_PROGRESS->value,
            ],
        ];
    }

    /**
     * Liefert die praxisorientierte / flexible Übergangsmatrix für Melder (KMU-Preset).
     *
     * @return array<string, list<string>>
     */
    public static function getFlexibleDefaultRequesterTransitions(): array
    {
        return [
            TicketStatus::NEW->value              => [
                TicketStatus::CLOSED->value,
            ],
            TicketStatus::ASSIGNED->value         => [
                TicketStatus::CLOSED->value,
            ],
            TicketStatus::IN_PROGRESS->value      => [],
            TicketStatus::PENDING_CUSTOMER->value => [
                TicketStatus::IN_PROGRESS->value,
                TicketStatus::CLOSED->value,
            ],
            TicketStatus::PENDING_VENDOR->value   => [],
            TicketStatus::RESOLVED->value         => [
                TicketStatus::CLOSED->value,
                TicketStatus::IN_PROGRESS->value,
            ],
            TicketStatus::CLOSED->value           => [],
        ];
    }

    public static function createItilDefaultConfig(): TicketStateMachineConfigDto
    {
        return new TicketStateMachineConfigDto(
            mode:                     StateMachineMode::ITIL,
            staffTransitions:         self::getItilDefaultStaffTransitions(),
            requesterTransitions:     self::getItilDefaultRequesterTransitions(),
            requireResolutionSummary: true,
            requirePendingComment:    true,
            requireReopenComment:     true,
        );
    }

    /**
     * Lädt die aktive Konfiguration der TicketStateMachine.
     * Falls keine Datenbankverbindung injiziert wurde (z.B. in isolierten Unit-Tests),
     * wird deterministisch das ITIL-Standardregelwerk verwendet.
     */
    public function getConfiguration(): TicketStateMachineConfigDto
    {
        if ($this->explicitConfig !== null) {
            return $this->explicitConfig;
        }

        if ($this->pdo === null) {
            return self::createItilDefaultConfig();
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT `setting_key`, `setting_value`
                FROM `system_settings`
                WHERE `setting_key` IN (:k1, :k2, :k3, :k4, :k5, :k6)
            ");
            $stmt->execute([
                ':k1' => self::SETTING_MODE,
                ':k2' => self::SETTING_STAFF_TRANSITIONS,
                ':k3' => self::SETTING_REQUESTER_TRANSITIONS,
                ':k4' => self::SETTING_REQUIRE_RESOLUTION_SUMMARY,
                ':k5' => self::SETTING_REQUIRE_PENDING_COMMENT,
                ':k6' => self::SETTING_REQUIRE_REOPEN_COMMENT,
            ]);

            $settings = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $settings[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
            }

            if ($settings === []) {
                return self::createItilDefaultConfig();
            }

            $mode = StateMachineMode::tryFrom($settings[self::SETTING_MODE] ?? '') ?? StateMachineMode::ITIL;

            $staffTransitions = self::getItilDefaultStaffTransitions();
            if (!empty($settings[self::SETTING_STAFF_TRANSITIONS])) {
                $decoded = json_decode($settings[self::SETTING_STAFF_TRANSITIONS], true);
                if (is_array($decoded)) {
                    $staffTransitions = self::normalizeTransitionMap($decoded, $staffTransitions);
                }
            }

            $requesterTransitions = self::getItilDefaultRequesterTransitions();
            if (!empty($settings[self::SETTING_REQUESTER_TRANSITIONS])) {
                $decodedReq = json_decode($settings[self::SETTING_REQUESTER_TRANSITIONS], true);
                if (is_array($decodedReq)) {
                    $requesterTransitions = self::normalizeTransitionMap($decodedReq, $requesterTransitions);
                }
            }

            $requireResolution = !isset($settings[self::SETTING_REQUIRE_RESOLUTION_SUMMARY])
                || in_array(strtolower(trim($settings[self::SETTING_REQUIRE_RESOLUTION_SUMMARY])), ['1', 'true', 'yes', 'on'], true);
            $requirePending = !isset($settings[self::SETTING_REQUIRE_PENDING_COMMENT])
                || in_array(strtolower(trim($settings[self::SETTING_REQUIRE_PENDING_COMMENT])), ['1', 'true', 'yes', 'on'], true);
            $requireReopen = !isset($settings[self::SETTING_REQUIRE_REOPEN_COMMENT])
                || in_array(strtolower(trim($settings[self::SETTING_REQUIRE_REOPEN_COMMENT])), ['1', 'true', 'yes', 'on'], true);

            return new TicketStateMachineConfigDto(
                mode:                     $mode,
                staffTransitions:         $staffTransitions,
                requesterTransitions:     $requesterTransitions,
                requireResolutionSummary: $requireResolution,
                requirePendingComment:    $requirePending,
                requireReopenComment:     $requireReopen,
            );
        } catch (Throwable) {
            return self::createItilDefaultConfig();
        }
    }

    /**
     * Speichert die Statusübergangs-Konfiguration revisionssicher in `system_settings` und `audit_logs`.
     */
    public function saveConfiguration(
        TicketStateMachineConfigDto $dto,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        if ($this->pdo === null) {
            throw new RuntimeException('Datenbankverbindung für das Speichern der Statusübergänge nicht verfügbar.');
        }

        $oldConfig = $this->getConfiguration();
        $normalizedStaff = self::normalizeTransitionMap($dto->staffTransitions, self::getItilDefaultStaffTransitions());
        $normalizedRequester = self::normalizeTransitionMap($dto->requesterTransitions, self::getItilDefaultRequesterTransitions());

        $pairs = [
            self::SETTING_MODE                       => $dto->mode->value,
            self::SETTING_STAFF_TRANSITIONS          => (string) json_encode($normalizedStaff, JSON_UNESCAPED_UNICODE),
            self::SETTING_REQUESTER_TRANSITIONS      => (string) json_encode($normalizedRequester, JSON_UNESCAPED_UNICODE),
            self::SETTING_REQUIRE_RESOLUTION_SUMMARY => $dto->requireResolutionSummary ? '1' : '0',
            self::SETTING_REQUIRE_PENDING_COMMENT    => $dto->requirePendingComment ? '1' : '0',
            self::SETTING_REQUIRE_REOPEN_COMMENT     => $dto->requireReopenComment ? '1' : '0',
        ];

        $clock = $this->clock ?? new SystemClock();
        $nowStr = $clock->now()->format('Y-m-d H:i:s');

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
                action:      'ticket_state_machine_updated',
                oldValues:   [
                    'mode'                       => $oldConfig->mode->value,
                    'staff_transitions'          => $oldConfig->staffTransitions,
                    'requester_transitions'      => $oldConfig->requesterTransitions,
                    'require_resolution_summary' => $oldConfig->requireResolutionSummary,
                    'require_pending_comment'    => $oldConfig->requirePendingComment,
                    'require_reopen_comment'     => $oldConfig->requireReopenComment,
                ],
                newValues:   [
                    'mode'                       => $dto->mode->value,
                    'staff_transitions'          => $normalizedStaff,
                    'requester_transitions'      => $normalizedRequester,
                    'require_resolution_summary' => $dto->requireResolutionSummary,
                    'require_pending_comment'    => $dto->requirePendingComment,
                    'require_reopen_comment'     => $dto->requireReopenComment,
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
    }

    /**
     * Setzt die Statusübergangs-Konfiguration atomar auf das ITIL-Standardregelwerk zurück.
     */
    public function resetToItilDefaults(
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        $this->saveConfiguration(
            dto:         self::createItilDefaultConfig(),
            actorUserId: $actorUserId,
            ipAddress:   $ipAddress,
            userAgent:   $userAgent,
        );
    }

    // =========================================================================
    // 2. STATUSÜBERGANGS- & PFLICHTFELD-VALIDIERUNG
    // =========================================================================

    /**
     * Gibt alle aus dem aktuellen Status für die übergebene Rolle erlaubten Ziel-Status zurück.
     *
     * @return list<TicketStatus>
     */
    public function allowedNextStatuses(TicketStatus $current, UserRole $role): array
    {
        if ($role->isReadOnly() || $role === UserRole::APPROVER) {
            return [];
        }

        $config = $this->getConfiguration();

        if ($config->mode === StateMachineMode::ITIL) {
            if ($role === UserRole::REQUESTER) {
                return match ($current) {
                    TicketStatus::PENDING_CUSTOMER => [TicketStatus::IN_PROGRESS],
                    TicketStatus::RESOLVED         => [TicketStatus::CLOSED, TicketStatus::IN_PROGRESS],
                    default                        => [],
                };
            }

            // IT-Staff (Agent, Teamlead, Asset Manager, Admin)
            return match ($current) {
                TicketStatus::NEW => [
                    TicketStatus::ASSIGNED,
                    TicketStatus::IN_PROGRESS,
                    TicketStatus::RESOLVED,
                ],
                TicketStatus::ASSIGNED => [
                    TicketStatus::IN_PROGRESS,
                    TicketStatus::PENDING_CUSTOMER,
                    TicketStatus::PENDING_VENDOR,
                    TicketStatus::RESOLVED,
                ],
                TicketStatus::IN_PROGRESS => [
                    TicketStatus::ASSIGNED,
                    TicketStatus::PENDING_CUSTOMER,
                    TicketStatus::PENDING_VENDOR,
                    TicketStatus::RESOLVED,
                ],
                TicketStatus::PENDING_CUSTOMER => [
                    TicketStatus::IN_PROGRESS,
                    TicketStatus::RESOLVED,
                    TicketStatus::CLOSED,
                ],
                TicketStatus::PENDING_VENDOR => [
                    TicketStatus::IN_PROGRESS,
                    TicketStatus::RESOLVED,
                ],
                TicketStatus::RESOLVED => [
                    TicketStatus::CLOSED,
                    TicketStatus::IN_PROGRESS,
                ],
                TicketStatus::CLOSED => [],
            };
        }

        // Individueller Modus (StateMachineMode::CUSTOM)
        $transitionMap = $role === UserRole::REQUESTER
            ? $config->requesterTransitions
            : $config->staffTransitions;

        $allowedStrings = $transitionMap[$current->value] ?? [];
        $result = [];
        foreach ($allowedStrings as $targetVal) {
            $statusEnum = TicketStatus::tryFrom((string) $targetVal);
            if ($statusEnum !== null && $statusEnum !== $current && !in_array($statusEnum, $result, true)) {
                $result[] = $statusEnum;
            }
        }

        return $result;
    }

    public function canTransition(TicketStatus $from, TicketStatus $to, UserRole $role): bool
    {
        if ($from === $to) {
            return false;
        }

        return in_array($to, $this->allowedNextStatuses($from, $role), true);
    }

    /**
     * Validiert sowohl den Statusübergang für die Rolle als auch alle Pflichtfelder.
     *
     * @throws InvalidStateTransitionException
     */
    public function assertTransitionAllowed(
        TicketStatus $from,
        TicketStatus $to,
        UserRole $role,
        ?string $resolutionSummary = null,
        ?string $comment = null,
        ?string $existingResolutionSummary = null,
    ): void {
        if ($from === $to) {
            throw new InvalidStateTransitionException(
                "Das Ticket befindet sich bereits im Status '{$from->label()}'."
            );
        }

        if ($role->isReadOnly()) {
            throw new InvalidStateTransitionException(
                'Die Rolle Revisor ist schreibgeschützt und darf keine Statusübergänge durchführen.'
            );
        }

        $config = $this->getConfiguration();

        if (!$this->canTransition($from, $to, $role)) {
            $ruleLabel = $config->mode === StateMachineMode::CUSTOM
                ? 'nach konfiguriertem Übergangsregelwerk'
                : 'nach ITIL-Regelwerk';

            throw new InvalidStateTransitionException(
                sprintf(
                    "Statusübergang von '%s' nach '%s' ist für die Rolle '%s' %s nicht erlaubt.",
                    $from->label(),
                    $to->label(),
                    $role->label(),
                    $ruleLabel
                )
            );
        }

        $enforceResolution = $config->mode === StateMachineMode::ITIL || $config->requireResolutionSummary;
        $enforcePending    = $config->mode === StateMachineMode::ITIL || $config->requirePendingComment;
        $enforceReopen     = $config->mode === StateMachineMode::ITIL || $config->requireReopenComment;

        if ($enforceResolution) {
            $effectiveResolution = trim((string) ($resolutionSummary !== null && trim($resolutionSummary) !== ''
                ? $resolutionSummary
                : $existingResolutionSummary));

            $length = function_exists('mb_strlen') ? mb_strlen($effectiveResolution) : strlen($effectiveResolution);
            if ($to->requiresResolutionSummary() && $length < self::MIN_RESOLUTION_SUMMARY_LENGTH) {
                throw new InvalidStateTransitionException(
                    sprintf(
                        "Pflichtfeld fehlt: Für den Status '%s' muss ein aussagekräftiger Lösungstext (mindestens %d Zeichen) angegeben werden.",
                        $to->label(),
                        self::MIN_RESOLUTION_SUMMARY_LENGTH
                    )
                );
            }
        }

        $cleanComment = trim((string) $comment);

        if ($enforcePending && $to->pausesSla() && $cleanComment === '') {
            throw new InvalidStateTransitionException(
                sprintf(
                    "Pflichtfeld fehlt: Beim Wechsel in den SLA-Pausenstatus '%s' muss eine Rückfrage bzw. Begründung als Kommentar hinterlegt werden.",
                    $to->label()
                )
            );
        }

        $isReopenTransition = in_array($from, [TicketStatus::RESOLVED, TicketStatus::CLOSED], true)
            && $to === TicketStatus::IN_PROGRESS;

        if ($enforceReopen && $isReopenTransition && $cleanComment === '') {
            throw new InvalidStateTransitionException(
                'Pflichtfeld fehlt: Beim Wiedereröffnen eines gelösten Tickets muss eine Begründung als Kommentar angegeben werden.'
            );
        }
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, list<string>> $defaults
     * @return array<string, list<string>>
     */
    public static function normalizeTransitionMap(array $input, array $defaults): array
    {
        $validStatuses = array_map(static fn(TicketStatus $s): string => $s->value, TicketStatus::cases());
        $normalized = [];

        foreach (TicketStatus::cases() as $fromStatus) {
            $fromKey = $fromStatus->value;
            $rawTargets = array_key_exists($fromKey, $input)
                ? $input[$fromKey]
                : ($defaults[$fromKey] ?? []);
            if (!is_array($rawTargets)) {
                $rawTargets = [];
            }

            $cleanTargets = [];
            foreach ($rawTargets as $targetVal) {
                $targetStr = trim((string) $targetVal);
                if (
                    $targetStr !== ''
                    && $targetStr !== $fromKey
                    && in_array($targetStr, $validStatuses, true)
                    && !in_array($targetStr, $cleanTargets, true)
                ) {
                    $cleanTargets[] = $targetStr;
                }
            }

            $normalized[$fromKey] = $cleanTargets;
        }

        return $normalized;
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
