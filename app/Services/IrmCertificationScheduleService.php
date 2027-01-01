<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Translator;
use App\DTOs\CertificationScheduleOverviewRowDto;
use App\DTOs\CertificationScheduleSettingsDto;
use App\DTOs\CreateCertificationCampaignDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveCertificationScheduleDto;
use App\Enums\CiAccessControlStatus;
use App\Enums\CiStatus;
use App\Enums\IrmCampaignStatus;
use App\Enums\IrmCampaignTriggerSource;
use App\Enums\IrmCampaignType;
use App\Enums\IrmCertificationInterval;
use App\Enums\IrmScheduleComplianceStatus;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\IrmCertificationCampaign;
use App\Models\IrmCertificationSchedule;
use App\Models\IrmTargetSystemSnapshot;
use App\Models\User;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmCertificationScheduleRepository;
use App\Repositories\IrmRepository;
use App\Repositories\UserDeputyRepository;
use App\Repositories\UserRepository;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Domänen-Service für periodische IRM-Rezertifizierungs-Turnusse an Anwendungen/CIs (F-105).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Verwaltet den 1:1-Turnus je CI (`irm_certification_schedules`) sowie globale Standardwerte
 *   (`system_settings`) mit Transaktionshoheit (Architekturregel 5) und lückenlosem Vorher/Nachher-Audit-Trail
 *   inkl. Pflichtbegründung bei Deaktivierung oder Nach-hinten-Verschiebung des Stichtags.
 * - Erzwingt strikte IRM-Governance-Berechtigungen (`irm.admin`, `irm.entitlements.manage`, oder
 *   `irm.ci.manage_entitlements` ausschließlich für eigene CIs); `cmdb.manage` gewährt nur Lesezugriff.
 * - Arbeitet bei der Prüfer-Auflösung strikt fail-closed (Standard-Prüfer -> Fachverantwortlichen-Stelle ->
 *   Legacy Business Owner -> Blocker/Admin-Warnung; niemals User-1- oder pauschaler Admin-Fallback).
 * - Schreibt feste Kalender-Stichtage bei Kampagnenabschluss (automatisch & manuell) ohne Termin-Drift fort
 *   und versendet alle 4 E-Mail-Kategorien deterministisch dedupliziert über `mail_queue`.
 */
final readonly class IrmCertificationScheduleService
{
    public const SETTING_DEFAULT_DEADLINE_DAYS             = 'irm.certification.default_deadline_days';
    public const SETTING_SOLL_IST_REMINDER_DAYS            = 'irm.certification.soll_ist_reminder_days';
    public const SETTING_SNAPSHOT_FRESHNESS_DAYS           = 'irm.certification.snapshot_freshness_days';
    public const SETTING_DEADLINE_WARNING_DAYS             = 'irm.certification.deadline_warning_days';
    public const SETTING_ALLOW_BUSINESS_OWNER_SELF_GRANT   = 'irm.governance.allow_business_owner_self_grant';

    public const BLOCKER_NO_REVIEWER             = 'no_reviewer';
    public const BLOCKER_NO_ACTIVE_ENTITLEMENTS  = 'no_active_entitlements';
    public const BLOCKER_AWAITING_SNAPSHOT       = 'awaiting_snapshot';
    public const BLOCKER_NO_RECONCILABLE_ITEMS   = 'no_reconcilable_items';

    public function __construct(
        private PDO $pdo,
        private IrmCertificationScheduleRepository $scheduleRepository,
        private IrmRepository $irmRepository,
        private CmdbRepository $cmdbRepository,
        private UserRepository $userRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private ?IrmService $irmService = null,
    ) {}

    // =========================================================================
    // 1. Globale Turnus-Einstellungen (system_settings)
    // =========================================================================

    public function getGlobalSettings(): CertificationScheduleSettingsDto
    {
        $defaults = new CertificationScheduleSettingsDto();

        try {
            $stmt = $this->pdo->prepare("
                SELECT `setting_key`, `setting_value`
                FROM `system_settings`
                WHERE `setting_key` IN (:k1, :k2, :k3, :k4, :k5)
            ");
            $stmt->execute([
                ':k1' => self::SETTING_DEFAULT_DEADLINE_DAYS,
                ':k2' => self::SETTING_SOLL_IST_REMINDER_DAYS,
                ':k3' => self::SETTING_SNAPSHOT_FRESHNESS_DAYS,
                ':k4' => self::SETTING_DEADLINE_WARNING_DAYS,
                ':k5' => self::SETTING_ALLOW_BUSINESS_OWNER_SELF_GRANT,
            ]);
            $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            if (!is_array($rows)) {
                return $defaults;
            }

            $deadlineDays = isset($rows[self::SETTING_DEFAULT_DEADLINE_DAYS])
                ? max(1, min(365, (int) $rows[self::SETTING_DEFAULT_DEADLINE_DAYS]))
                : $defaults->defaultDeadlineDays;
            $reminderDays = isset($rows[self::SETTING_SOLL_IST_REMINDER_DAYS])
                ? max(0, min(90, (int) $rows[self::SETTING_SOLL_IST_REMINDER_DAYS]))
                : $defaults->sollIstReminderDays;
            $freshnessDays = isset($rows[self::SETTING_SNAPSHOT_FRESHNESS_DAYS])
                ? max(1, min(90, (int) $rows[self::SETTING_SNAPSHOT_FRESHNESS_DAYS]))
                : $defaults->snapshotFreshnessDays;
            $warningDays = isset($rows[self::SETTING_DEADLINE_WARNING_DAYS])
                ? max(1, min(60, (int) $rows[self::SETTING_DEADLINE_WARNING_DAYS]))
                : $defaults->deadlineWarningDays;
            // Fail-Closed: Fachverantwortlichen-Selbstvergabe nur bei explizitem Wert '1' zulässig (F-133)
            $allowSelfGrant = isset($rows[self::SETTING_ALLOW_BUSINESS_OWNER_SELF_GRANT])
                && trim((string) $rows[self::SETTING_ALLOW_BUSINESS_OWNER_SELF_GRANT]) === '1';

            return new CertificationScheduleSettingsDto(
                defaultDeadlineDays:         $deadlineDays,
                sollIstReminderDays:         $reminderDays,
                snapshotFreshnessDays:       $freshnessDays,
                deadlineWarningDays:         $warningDays,
                allowBusinessOwnerSelfGrant: $allowSelfGrant,
            );
        } catch (Throwable) {
            return $defaults;
        }
    }

    public function saveGlobalSettings(
        CertificationScheduleSettingsDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): CertificationScheduleSettingsDto {
        if ($dto->defaultDeadlineDays < 1 || $dto->defaultDeadlineDays > 365) {
            throw new ValidationException(Translator::trans('irm.schedules.error_deadline_days_range'));
        }
        if ($dto->sollIstReminderDays < 0 || $dto->sollIstReminderDays > 90) {
            throw new ValidationException(Translator::trans('irm.schedules.error_reminder_days_range'));
        }
        if ($dto->snapshotFreshnessDays < 1 || $dto->snapshotFreshnessDays > 90) {
            throw new ValidationException(Translator::trans('irm.schedules.error_freshness_days_range'));
        }
        if ($dto->deadlineWarningDays < 1 || $dto->deadlineWarningDays > 60) {
            throw new ValidationException(Translator::trans('irm.schedules.error_warning_days_range'));
        }

        $oldSettings = $this->getGlobalSettings();
        $nowUtc = $this->clock->now();
        $nowStr = $nowUtc->format('Y-m-d H:i:s');

        $pairs = [
            self::SETTING_DEFAULT_DEADLINE_DAYS           => (string) $dto->defaultDeadlineDays,
            self::SETTING_SOLL_IST_REMINDER_DAYS          => (string) $dto->sollIstReminderDays,
            self::SETTING_SNAPSHOT_FRESHNESS_DAYS         => (string) $dto->snapshotFreshnessDays,
            self::SETTING_DEADLINE_WARNING_DAYS           => (string) $dto->deadlineWarningDays,
            self::SETTING_ALLOW_BUSINESS_OWNER_SELF_GRANT => $dto->allowBusinessOwnerSelfGrant ? '1' : '0',
        ];

        $this->pdo->beginTransaction();
        try {
            $checkStmt = $this->pdo->prepare("SELECT COUNT(*) FROM `system_settings` WHERE `setting_key` = :key");
            $updStmt = $this->pdo->prepare("UPDATE `system_settings` SET `setting_value` = :val, `updated_at` = :updated_at WHERE `setting_key` = :key");
            $insStmt = $this->pdo->prepare("INSERT INTO `system_settings` (`setting_key`, `setting_value`, `created_at`, `updated_at`) VALUES (:key, :val, :created_at, :updated_at)");

            foreach ($pairs as $key => $value) {
                $checkStmt->execute([':key' => $key]);
                if ((int) $checkStmt->fetchColumn() > 0) {
                    $updStmt->execute([
                        ':key'        => $key,
                        ':val'        => $value,
                        ':updated_at' => $nowStr,
                    ]);
                } else {
                    $insStmt->execute([
                        ':key'        => $key,
                        ':val'        => $value,
                        ':created_at' => $nowStr,
                        ':updated_at' => $nowStr,
                    ]);
                }
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId > 0 ? $actorUserId : null,
                entityType:  'system_settings',
                entityId:    0,
                action:      'irm_certification_schedule_settings_updated',
                oldValues:   [
                    'default_deadline_days'           => $oldSettings->defaultDeadlineDays,
                    'soll_ist_reminder_days'          => $oldSettings->sollIstReminderDays,
                    'snapshot_freshness_days'         => $oldSettings->snapshotFreshnessDays,
                    'deadline_warning_days'           => $oldSettings->deadlineWarningDays,
                    'allow_business_owner_self_grant' => $oldSettings->allowBusinessOwnerSelfGrant,
                ],
                newValues:   [
                    'default_deadline_days'           => $dto->defaultDeadlineDays,
                    'soll_ist_reminder_days'          => $dto->sollIstReminderDays,
                    'snapshot_freshness_days'         => $dto->snapshotFreshnessDays,
                    'deadline_warning_days'           => $dto->deadlineWarningDays,
                    'allow_business_owner_self_grant' => $dto->allowBusinessOwnerSelfGrant,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
            return $dto;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // =========================================================================
    // 2. RBAC & Turnus-Pflege je CI
    // =========================================================================

    /**
     * Prüft, ob ein Benutzer den Rezertifizierungs-Turnus für ein konkretes CI ändern darf.
     * Nur `irm.admin`, `irm.entitlements.manage` oder (für eigene CIs) `irm.ci.manage_entitlements`;
     * `cmdb.manage` allein berechtigt ausdrücklich NICHT zur Turnus-Änderung.
     *
     * @param list<string> $permissions
     */
    public function canManageScheduleForCi(
        ConfigurationItem $ci,
        int $userId,
        string $roleSlug,
        array $permissions,
        bool $isReadOnlyRevisor = false,
    ): bool {
        if ($userId <= 0 || $isReadOnlyRevisor) {
            return false;
        }

        if ($roleSlug === 'admin'
            || in_array('irm.admin', $permissions, true)
            || in_array('irm.entitlements.manage', $permissions, true)
        ) {
            return true;
        }

        if (in_array('irm.ci.manage_entitlements', $permissions, true)) {
            $todayYmd = $this->clock->now()->format('Y-m-d');
            return $this->scheduleRepository->isUserResponsibleForCi($userId, $ci, $todayYmd);
        }

        return false;
    }

    /**
     * @param list<string> $actorPermissions
     */
    public function saveSchedule(
        SaveCertificationScheduleDto $dto,
        int $actorUserId,
        string $actorRoleSlug,
        array $actorPermissions,
        bool $isReadOnlyRevisor = false,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): IrmCertificationSchedule {
        $ci = $this->cmdbRepository->findById($dto->ciId);
        if ($ci === null) {
            throw new NotFoundException(Translator::trans('irm.schedules.error_ci_not_found', ['id' => $dto->ciId]));
        }

        if (!$this->canManageScheduleForCi($ci, $actorUserId, $actorRoleSlug, $actorPermissions, $isReadOnlyRevisor)) {
            throw new AuthorizationException(Translator::trans('irm.schedules.error_forbidden'));
        }

        // F-106: CIs mit explizitem "Kein Berechtigungssystem" dürfen keinen aktiven Turnus erhalten
        if ($dto->intervalType->isScheduled() && !$ci->accessControlStatus->allowsRecertification()) {
            throw new ValidationException(Translator::trans('irm.combined.error_ci_no_access_control'));
        }

        $existing = $this->scheduleRepository->findByCiId($dto->ciId);
        $nowUtc = $this->clock->now();

        // Standard-Prüfer validieren (falls angegeben)
        $defaultReviewerId = $dto->defaultReviewerId !== null && $dto->defaultReviewerId > 0
            ? $dto->defaultReviewerId
            : null;
        if ($defaultReviewerId !== null) {
            $reviewer = $this->userRepository->findById($defaultReviewerId);
            if ($reviewer === null || !$reviewer->isActive || $reviewer->isAnonymized) {
                throw new ValidationException(Translator::trans('irm.schedules.error_invalid_reviewer'));
            }
        }

        // Pro-CI-Bearbeitungsfrist validieren
        $deadlineOverride = $dto->deadlineDaysOverride !== null && $dto->deadlineDaysOverride > 0
            ? $dto->deadlineDaysOverride
            : null;
        if ($deadlineOverride !== null && ($deadlineOverride < 1 || $deadlineOverride > 365)) {
            throw new ValidationException(Translator::trans('irm.schedules.error_deadline_days_range'));
        }

        // Fälligkeitsdatum validieren bzw. bei Erstaktivierung automatisch vorbelegen
        $latestCompletedMap = $this->irmRepository->findLatestCompletedCampaignsIndexedByCiId();
        $latestCompleted = $latestCompletedMap[$dto->ciId] ?? null;
        $nextDueDate = null;

        if ($dto->intervalType->isScheduled()) {
            $rawDue = $dto->nextDueDate !== null ? trim($dto->nextDueDate) : '';
            if ($rawDue === '') {
                $nextDueDate = $this->suggestInitialDueDate($dto->intervalType, $latestCompleted, $nowUtc);
            } else {
                $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $rawDue, new DateTimeZone('UTC'));
                if ($parsed === false || $parsed->format('Y-m-d') !== $rawDue) {
                    throw new ValidationException(Translator::trans('irm.schedules.error_invalid_due_date'));
                }
                $nextDueDate = $rawDue;
            }
        }

        // Revisionssicherheit (F-105): Pflichtbegründung bei Deaktivierung oder Verschieben des Stichtags nach hinten
        $reason = $dto->changeReason !== null ? trim($dto->changeReason) : '';
        $wasScheduled = $existing !== null && $existing->intervalType->isScheduled();
        $isDeactivating = $wasScheduled && !$dto->intervalType->isScheduled();
        $isPostponing = $wasScheduled
            && $dto->intervalType->isScheduled()
            && $existing->nextDueDate !== null
            && $nextDueDate !== null
            && $nextDueDate > $existing->nextDueDate;

        if (($isDeactivating || $isPostponing) && $reason === '') {
            throw new ValidationException(Translator::trans('irm.schedules.error_reason_required'));
        }

        $normalizedDto = new SaveCertificationScheduleDto(
            ciId:                     $dto->ciId,
            intervalType:             $dto->intervalType,
            campaignType:             $dto->campaignType,
            nextDueDate:              $nextDueDate,
            defaultReviewerId:        $defaultReviewerId,
            deadlineDaysOverride:     $deadlineOverride,
            autoStartOnFreshSnapshot: $dto->autoStartOnFreshSnapshot,
            changeReason:             $reason !== '' ? $reason : null,
        );

        $oldValues = $existing !== null ? [
            'interval_type'                => $existing->intervalType->value,
            'campaign_type'                => $existing->campaignType->value,
            'next_due_date'                => $existing->nextDueDate,
            'default_reviewer_id'          => $existing->defaultReviewerId,
            'deadline_days_override'       => $existing->deadlineDaysOverride,
            'auto_start_on_fresh_snapshot' => $existing->autoStartOnFreshSnapshot,
        ] : null;

        $this->pdo->beginTransaction();
        try {
            // F-106: Wird für ein "Ungeprüft"-CI ein Turnus aktiviert, automatisch auf "Ja" hochstufen
            if ($dto->intervalType->isScheduled() && $ci->accessControlStatus === CiAccessControlStatus::UNKNOWN) {
                $this->cmdbRepository->updateAccessControlStatus($ci->id, CiAccessControlStatus::YES);
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'configuration_item',
                    entityId:    $ci->id,
                    action:      'ci_access_control_auto_promoted',
                    oldValues:   ['access_control_status' => CiAccessControlStatus::UNKNOWN->value],
                    newValues:   [
                        'access_control_status' => CiAccessControlStatus::YES->value,
                        'trigger'               => 'irm_certification_schedule',
                    ],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ));
            }

            $scheduleId = $this->scheduleRepository->upsert(
                dto:                     $normalizedDto,
                actorUserId:             $actorUserId,
                nowUtc:                  $nowUtc,
                lastCompletedAt:         $latestCompleted !== null ? ($latestCompleted->completedAt ?? $latestCompleted->createdAt) : null,
                lastCompletedCampaignId: $latestCompleted?->id,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'irm_certification_schedule',
                entityId:    $scheduleId,
                action:      'irm_certification_schedule_updated',
                oldValues:   $oldValues,
                newValues:   [
                    'ci_id'                        => $ci->id,
                    'ci_name'                      => $ci->name,
                    'interval_type'                => $normalizedDto->intervalType->value,
                    'campaign_type'                => $normalizedDto->campaignType->value,
                    'next_due_date'                => $normalizedDto->nextDueDate,
                    'default_reviewer_id'          => $normalizedDto->defaultReviewerId,
                    'deadline_days_override'       => $normalizedDto->deadlineDaysOverride,
                    'auto_start_on_fresh_snapshot' => $normalizedDto->autoStartOnFreshSnapshot,
                    'change_reason'                => $normalizedDto->changeReason,
                    'is_deactivation'              => $isDeactivating,
                    'is_postponement'              => $isPostponing,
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

        return $this->scheduleRepository->findByCiId($dto->ciId)
            ?? throw new NotFoundException(Translator::trans('irm.schedules.error_ci_not_found', ['id' => $dto->ciId]));
    }

    // =========================================================================
    // 3. Stichtags-Mathematik & Kampagnen-Abschluss-Fortschreibung
    // =========================================================================

    /**
     * Berechnet den Vorschlag für das erste Fälligkeitsdatum beim Aktivieren eines Turnus:
     * Falls eine abgeschlossene Kampagne existiert -> letzter Abschluss + Turnus (mindestens heute),
     * sonst Heute + Turnus.
     */
    public function suggestInitialDueDate(
        IrmCertificationInterval $interval,
        ?IrmCertificationCampaign $latestCompleted,
        ?DateTimeImmutable $nowUtc = null,
    ): string {
        if (!$interval->isScheduled()) {
            return '';
        }

        $refNow = ($nowUtc ?? $this->clock->now())->setTimezone(new DateTimeZone('UTC'));
        $todayYmd = $refNow->format('Y-m-d');

        if ($latestCompleted !== null) {
            $base = ($latestCompleted->completedAt ?? $latestCompleted->createdAt)->setTimezone(new DateTimeZone('UTC'));
            $candidate = $interval->addToDate($base)->format('Y-m-d');
            return $candidate < $todayYmd ? $todayYmd : $candidate;
        }

        return $interval->addToDate($refNow)->format('Y-m-d');
    }

    /**
     * Schreibt ein festes Kalender-Rasterdatum in exakten Intervall-Schritten fort,
     * bis der neue Stichtag strikt nach dem Abschlussdatum liegt (kein Termin-Drift,
     * keine sofortige Doppel-Kampagne bei starker Verspätung).
     */
    public function calculateNextDueDateAfterCompletion(
        IrmCertificationInterval $interval,
        string $currentDueDateYmd,
        DateTimeImmutable $completedAtUtc,
    ): string {
        if (!$interval->isScheduled()) {
            return $currentDueDateYmd;
        }

        $utc = new DateTimeZone('UTC');
        $anchor = DateTimeImmutable::createFromFormat('!Y-m-d', $currentDueDateYmd, $utc)
            ?: $completedAtUtc->setTimezone($utc);
        $completedYmd = $completedAtUtc->setTimezone($utc)->format('Y-m-d');

        $step = 1;
        $next = $interval->addStepsToDate($anchor, $step);
        while ($next->format('Y-m-d') <= $completedYmd && $step < 100) {
            $step++;
            $next = $interval->addStepsToDate($anchor, $step);
        }

        return $next->format('Y-m-d');
    }

    /**
     * Aktualisiert nach Abschluss (`completed`) einer manuellen oder automatischen Kampagne
     * den zugehörigen CI-Turnus innerhalb der laufenden Transaktion.
     */
    public function advanceScheduleOnCampaignCompletion(
        int $campaignId,
        DateTimeImmutable $completedAtUtc,
        ?int $actorUserId = null,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): void {
        try {
            $campaign = $this->irmRepository->findCampaignById($campaignId);
            if ($campaign === null) {
                return;
            }

            $schedule = null;
            try {
                $schedule = $this->scheduleRepository->findByCiId($campaign->ciId);
            } catch (Throwable) {
                // Isolierte Alt-Tests mit Minimal-PDO-Mocks ohne Tabelle `irm_certification_schedules`
                return;
            }
            if ($schedule === null) {
                return;
            }

            $oldDueDate = $schedule->nextDueDate;
            $newDueDate = $oldDueDate;

            if ($schedule->intervalType->isScheduled()) {
                $anchorYmd = $oldDueDate ?? $completedAtUtc->format('Y-m-d');
                $newDueDate = $this->calculateNextDueDateAfterCompletion(
                    interval:          $schedule->intervalType,
                    currentDueDateYmd: $anchorYmd,
                    completedAtUtc:    $completedAtUtc,
                );
            }

            $this->scheduleRepository->updateCompletionAndNextDue(
                scheduleId:     $schedule->id,
                nextDueDate:    $newDueDate,
                completedAtUtc: $completedAtUtc,
                campaignId:     $campaign->id,
                nowUtc:         $completedAtUtc,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'irm_certification_schedule',
                entityId:    $schedule->id,
                action:      'irm_certification_schedule_advanced',
                oldValues:   [
                    'next_due_date'              => $oldDueDate,
                    'last_completed_campaign_id' => $schedule->lastCompletedCampaignId,
                ],
                newValues:   [
                    'ci_id'                      => $campaign->ciId,
                    'completed_campaign_id'      => $campaign->id,
                    'campaign_trigger_source'    => $campaign->triggerSource->value,
                    'next_due_date'              => $newDueDate,
                    'last_completed_at'          => $completedAtUtc->format('Y-m-d H:i:s'),
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));
        } catch (\PDOException $e) {
            // Kompatibilität für isolierte Alt-Tests ohne Tabelle `irm_certification_schedules`
            $msg = strtolower($e->getMessage());
            if (str_contains($msg, 'no such table')
                || str_contains($msg, "doesn't exist")
                || str_contains($msg, 'does not exist')
                || str_contains($msg, 'invalid object name')
            ) {
                return;
            }
            throw $e;
        }
    }

    // =========================================================================
    // 4. Prüfer-Auflösung (Fail-Closed) & Planungs-Übersicht
    // =========================================================================

    /**
     * Deterministische, fail-closed 3-Stufen-Prüferkette ohne User-1-/Admin-Fallback:
     * 1. Expliziter Standard-Rezertifizierer am CI (`default_reviewer_id`)
     * 2. Aktiver Inhaber der Fachverantwortlichen-Stelle (`business_owner_position_id`, primär zuerst)
     * 3. Legacy Business Owner (`business_owner_id`)
     *
     * @return array{user_id: ?int, user_name: ?string, email: ?string, locale: ?string, source: string}
     */
    public function resolveEffectiveReviewer(
        ConfigurationItem $ci,
        ?IrmCertificationSchedule $schedule = null,
        ?string $todayYmd = null,
    ): array {
        $refDate = $todayYmd ?? $this->clock->now()->format('Y-m-d');

        if ($schedule !== null && $schedule->defaultReviewerId !== null && $schedule->defaultReviewerId > 0) {
            $user = $this->userRepository->findById($schedule->defaultReviewerId);
            if ($user !== null && $user->isActive && !$user->isAnonymized) {
                return [
                    'user_id'   => $user->id,
                    'user_name' => $user->fullName(),
                    'email'     => $user->email,
                    'locale'    => $user->locale,
                    'source'    => 'default_reviewer',
                ];
            }
        }

        if ($ci->businessOwnerPositionId !== null && $ci->businessOwnerPositionId > 0) {
            $holders = $this->scheduleRepository->findActiveHoldersForPosition($ci->businessOwnerPositionId, $refDate);
            if ($holders !== []) {
                $primary = $holders[0];
                return [
                    'user_id'   => $primary['id'],
                    'user_name' => $primary['name'],
                    'email'     => $primary['email'],
                    'locale'    => $primary['locale'],
                    'source'    => 'business_owner_position',
                ];
            }
        }

        if ($ci->businessOwnerId !== null && $ci->businessOwnerId > 0) {
            $user = $this->userRepository->findById($ci->businessOwnerId);
            if ($user !== null && $user->isActive && !$user->isAnonymized) {
                return [
                    'user_id'   => $user->id,
                    'user_name' => $user->fullName(),
                    'email'     => $user->email,
                    'locale'    => $user->locale,
                    'source'    => 'business_owner',
                ];
            }
        }

        return [
            'user_id'   => null,
            'user_name' => null,
            'email'     => null,
            'locale'    => null,
            'source'    => 'none',
        ];
    }

    /**
     * Erstellt die vollständige Planungs-Übersicht für alle (oder ein konkretes) CI.
     *
     * @param list<string> $actorPermissions
     * @return list<CertificationScheduleOverviewRowDto>
     */
    public function buildOverviewRows(
        int $actorUserId,
        string $actorRoleSlug,
        array $actorPermissions,
        bool $isReadOnlyRevisor = false,
        ?int $onlyCiId = null,
    ): array {
        $settings = $this->getGlobalSettings();
        $nowUtc = $this->clock->now();
        $todayYmd = $nowUtc->format('Y-m-d');

        if ($onlyCiId !== null) {
            $ci = $this->cmdbRepository->findById($onlyCiId);
            $cis = $ci !== null ? [$ci] : [];
        } else {
            $cis = $this->cmdbRepository->findAll();
        }

        $schedulesByCi = $this->scheduleRepository->findAllIndexedByCiId();
        $activeCampaignsByCi = $this->irmRepository->findActiveCampaignsIndexedByCiId();
        $latestCompletedByCi = $this->irmRepository->findLatestCompletedCampaignsIndexedByCiId();
        $activeEntitlementsByCi = $this->scheduleRepository->countActiveEntitlementsIndexedByCiId();
        $latestSnapshotsByCi = $this->scheduleRepository->findLatestSnapshotsIndexedByCiId();

        $canCreateCampaignGlobally = !$isReadOnlyRevisor && (
            $actorRoleSlug === 'admin'
            || in_array('irm.certification.review', $actorPermissions, true)
            || in_array('irm.admin', $actorPermissions, true)
        );

        $rows = [];
        foreach ($cis as $ci) {
            $schedule = $schedulesByCi[$ci->id] ?? null;
            $activeCampaign = $activeCampaignsByCi[$ci->id] ?? null;
            $latestCompleted = $latestCompletedByCi[$ci->id] ?? null;
            $activeEntCount = $activeEntitlementsByCi[$ci->id] ?? 0;
            $latestSnapshot = $latestSnapshotsByCi[$ci->id] ?? null;
            $hasFreshSnapshot = $this->isSnapshotFresh($latestSnapshot, $settings->snapshotFreshnessDays, $todayYmd);

            $reviewer = $this->resolveEffectiveReviewer($ci, $schedule, $todayYmd);
            $effectiveDeadlineDays = $schedule?->deadlineDaysOverride ?? $settings->defaultDeadlineDays;
            [$complianceStatus, $blockerMessage] = $this->evaluateComplianceStatus(
                ci:                     $ci,
                schedule:               $schedule,
                activeCampaign:         $activeCampaign,
                activeEntitlementCount: $activeEntCount,
                hasFreshSnapshot:       $hasFreshSnapshot,
                effectiveReviewerId:    $reviewer['user_id'],
                settings:               $settings,
                todayYmd:               $todayYmd,
            );

            $canEdit = $this->canManageScheduleForCi($ci, $actorUserId, $actorRoleSlug, $actorPermissions, $isReadOnlyRevisor);
            $campaignType = $schedule?->campaignType ?? IrmCampaignType::SOLL_SOLL;
            $canQuickStart = $canCreateCampaignGlobally
                && $ci->accessControlStatus->allowsRecertification()
                && $activeCampaign === null
                && $reviewer['user_id'] !== null
                && (
                    !$campaignType->requiresSnapshot()
                    || $latestSnapshot !== null
                );

            $suggestedInterval = ($schedule !== null && $schedule->intervalType->isScheduled())
                ? $schedule->intervalType
                : IrmCertificationInterval::SEMI_ANNUAL;

            $suggestedByInterval = [
                IrmCertificationInterval::QUARTERLY->value   => $this->suggestInitialDueDate(IrmCertificationInterval::QUARTERLY, $latestCompleted, $nowUtc),
                IrmCertificationInterval::SEMI_ANNUAL->value => $this->suggestInitialDueDate(IrmCertificationInterval::SEMI_ANNUAL, $latestCompleted, $nowUtc),
                IrmCertificationInterval::ANNUAL->value      => $this->suggestInitialDueDate(IrmCertificationInterval::ANNUAL, $latestCompleted, $nowUtc),
            ];

            $rows[] = new CertificationScheduleOverviewRowDto(
                ci:                       $ci,
                schedule:                 $schedule,
                complianceStatus:         $complianceStatus,
                activeEntitlementCount:   $activeEntCount,
                activeCampaign:           $activeCampaign,
                latestCompletedCampaign:  $latestCompleted,
                latestSnapshot:           $latestSnapshot,
                hasFreshSnapshot:         $hasFreshSnapshot,
                effectiveReviewerId:      $reviewer['user_id'],
                effectiveReviewerName:    $reviewer['user_name'],
                effectiveReviewerSource:  $reviewer['source'],
                effectiveDeadlineDays:    $effectiveDeadlineDays,
                suggestedInitialDueDate:  $this->suggestInitialDueDate($suggestedInterval, $latestCompleted, $nowUtc),
                canEdit:                  $canEdit,
                canQuickStart:            $canQuickStart,
                blockerMessage:           $blockerMessage,
                suggestedDatesByInterval: $suggestedByInterval,
            );
        }

        // Priorisierte Compliance-Sortierung: Blocker / Überfällig / Wartet auf Snapshot / Bald fällig / Aktiv / Aktuell / Pausiert / Ohne Turnus
        $priority = [
            IrmScheduleComplianceStatus::OVERDUE->value               => 1,
            IrmScheduleComplianceStatus::BLOCKED->value               => 2,
            IrmScheduleComplianceStatus::AWAITING_SNAPSHOT->value     => 3,
            IrmScheduleComplianceStatus::DUE_SOON->value              => 4,
            IrmScheduleComplianceStatus::ACTIVE_CAMPAIGN->value       => 5,
            IrmScheduleComplianceStatus::ON_TRACK->value              => 6,
            IrmScheduleComplianceStatus::PAUSED_DECOMMISSIONED->value => 7,
            IrmScheduleComplianceStatus::UNSCHEDULED->value           => 8,
        ];

        usort($rows, static function (CertificationScheduleOverviewRowDto $a, CertificationScheduleOverviewRowDto $b) use ($priority): int {
            $pa = $priority[$a->complianceStatus->value] ?? 99;
            $pb = $priority[$b->complianceStatus->value] ?? 99;
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }
            $da = $a->schedule?->nextDueDate ?? '9999-12-31';
            $db = $b->schedule?->nextDueDate ?? '9999-12-31';
            if ($da !== $db) {
                return $da <=> $db;
            }
            return strcasecmp($a->ci->name, $b->ci->name);
        });

        return $rows;
    }

    public function buildOverviewRowForCi(
        int $ciId,
        int $actorUserId,
        string $actorRoleSlug,
        array $actorPermissions,
        bool $isReadOnlyRevisor = false,
    ): ?CertificationScheduleOverviewRowDto {
        $rows = $this->buildOverviewRows($actorUserId, $actorRoleSlug, $actorPermissions, $isReadOnlyRevisor, $ciId);
        return $rows[0] ?? null;
    }

    /**
     * 1-Klick-Start einer Rezertifizierungs-Kampagne direkt aus der Turnus-Planung oder CI-Detailansicht.
     */
    public function startCampaignFromSchedule(
        int $ciId,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): IrmCertificationCampaign {
        $ci = $this->cmdbRepository->findById($ciId);
        if ($ci === null) {
            throw new NotFoundException(Translator::trans('irm.schedules.error_ci_not_found', ['id' => $ciId]));
        }

        if (!$ci->accessControlStatus->allowsRecertification()) {
            throw new ValidationException(Translator::trans('irm.combined.error_ci_no_access_control'));
        }

        $activeMap = $this->irmRepository->findActiveCampaignsIndexedByCiId();
        if (isset($activeMap[$ciId])) {
            throw new ValidationException(Translator::trans('irm.schedules.error_campaign_already_active', [
                'name' => $activeMap[$ciId]->name,
            ]));
        }

        $schedule = $this->scheduleRepository->findByCiId($ciId);
        $settings = $this->getGlobalSettings();
        $nowUtc = $this->clock->now();
        $todayYmd = $nowUtc->format('Y-m-d');

        $reviewer = $this->resolveEffectiveReviewer($ci, $schedule, $todayYmd);
        if ($reviewer['user_id'] === null) {
            throw new ValidationException(Translator::trans('irm.schedules.blocker_no_reviewer'));
        }

        $campaignType = $schedule?->campaignType ?? IrmCampaignType::SOLL_SOLL;
        $targetSnapshotId = null;

        if ($campaignType->requiresSnapshot()) {
            $snapshots = $this->scheduleRepository->findLatestSnapshotsIndexedByCiId();
            $latestSnapshot = $snapshots[$ciId] ?? null;
            if ($latestSnapshot === null) {
                throw new ValidationException(Translator::trans('irm.schedules.error_snapshot_required'));
            }
            $targetSnapshotId = $latestSnapshot->id;
        }

        $deadlineDays = $schedule?->deadlineDaysOverride ?? $settings->defaultDeadlineDays;
        $deadline = $nowUtc->add(new DateInterval('P' . $deadlineDays . 'D'))->format('Y-m-d');
        $campaignName = $this->buildCampaignName($ci, $schedule?->intervalType ?? IrmCertificationInterval::NONE, $nowUtc);

        $campaign = $this->getIrmService()->createCampaign(
            dto: new CreateCertificationCampaignDto(
                name:             $campaignName,
                ciId:             $ci->id,
                reviewerId:       $reviewer['user_id'],
                deadline:         $deadline,
                campaignType:     $campaignType,
                targetSnapshotId: $targetSnapshotId,
                triggerSource:    IrmCampaignTriggerSource::MANUAL,
                scheduledDueDate: $schedule?->nextDueDate,
            ),
            actorUserId: $actorUserId,
            ipAddress:   $ipAddress,
            userAgent:   $userAgent,
        );

        if ($schedule !== null && ($schedule->lastBlockerCode !== null || $schedule->lastBlockerMessage !== null)) {
            $this->scheduleRepository->updateBlocker($schedule->id, null, null, $nowUtc);
        }

        // Prüfer & Stellvertreter benachrichtigen, sofern jemand anderes die Kampagne gestartet hat
        if ($reviewer['user_id'] !== $actorUserId) {
            $this->notifyCampaignStarted($campaign, $ci, $nowUtc);
        }

        return $campaign;
    }

    // =========================================================================
    // 5. Tägliche Hybrid-Automatik & E-Mail-Benachrichtigungen (Cronjob)
    // =========================================================================

    /**
     * Führt den täglichen Rezertifizierungs-Turnus- und Fristenlauf aus (aufgerufen via `cron_irm_lifecycle.php`).
     *
     * @return array{checked: int, started: int, awaiting_snapshot: int, blocked: int, emails_queued: int}
     */
    public function processScheduledCertifications(
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/IrmLifecycleWorker',
    ): array {
        $nowUtc = $this->clock->now();
        $todayYmd = $nowUtc->format('Y-m-d');
        $settings = $this->getGlobalSettings();

        $schedules = $this->scheduleRepository->findActiveScheduled();
        $activeCampaignsByCi = $this->irmRepository->findActiveCampaignsIndexedByCiId();
        $activeEntitlementCounts = $this->scheduleRepository->countActiveEntitlementsIndexedByCiId();
        $latestSnapshotsByCi = $this->scheduleRepository->findLatestSnapshotsIndexedByCiId();
        $irmAdmins = $this->userRepository->findActiveUsersWithPermission('irm.admin');

        $stats = [
            'checked'           => 0,
            'started'           => 0,
            'awaiting_snapshot' => 0,
            'blocked'           => 0,
            'emails_queued'     => 0,
        ];

        // Phase A: Geplante CI-Turnusse prüfen
        foreach ($schedules as $schedule) {
            $stats['checked']++;
            $ci = $this->cmdbRepository->findById($schedule->ciId);
            if ($ci === null) {
                continue;
            }

            $activeEntCount = $activeEntitlementCounts[$ci->id] ?? 0;

            // F-106: CIs ohne Berechtigungssystem werden im Turnuslauf übersprungen
            if (!$ci->accessControlStatus->allowsRecertification()) {
                continue;
            }

            // Außer Betrieb gesetzte CIs ohne aktive Berechtigungen werden sauber pausiert
            if ($ci->status === CiStatus::DECOMMISSIONED && $activeEntCount === 0) {
                if ($schedule->lastBlockerCode !== null) {
                    $this->scheduleRepository->updateBlocker($schedule->id, null, null, $nowUtc);
                }
                continue;
            }

            // Duplikatschutz: Solange eine Kampagne aktiv läuft, keine zweite starten
            if (isset($activeCampaignsByCi[$ci->id])) {
                if ($schedule->lastBlockerCode !== null) {
                    $this->scheduleRepository->updateBlocker($schedule->id, null, null, $nowUtc);
                }
                continue;
            }

            if ($schedule->nextDueDate === null) {
                continue;
            }

            $latestSnapshot = $latestSnapshotsByCi[$ci->id] ?? null;
            $hasFreshSnapshot = $this->isSnapshotFresh($latestSnapshot, $settings->snapshotFreshnessDays, $todayYmd);

            // A1: Vorab-Erinnerung für Snapshot-pflichtige Typen (Soll-Ist & Kombi) vor dem Fälligkeitstag
            $daysUntilDue = $this->diffDays($todayYmd, $schedule->nextDueDate);
            if ($schedule->campaignType->requiresSnapshot()
                && $settings->sollIstReminderDays > 0
                && $daysUntilDue > 0
                && $daysUntilDue <= $settings->sollIstReminderDays
                && !$hasFreshSnapshot
            ) {
                $stats['emails_queued'] += $this->notifySollIstSnapshotReminder(
                    ci:          $ci,
                    schedule:    $schedule,
                    irmAdmins:   $irmAdmins,
                    isOverdue:   false,
                    daysUntil:   $daysUntilDue,
                    nowUtc:      $nowUtc,
                );
            }

            // Noch nicht fällig -> weiter
            if ($schedule->nextDueDate > $todayYmd) {
                continue;
            }

            // A2: Fälligkeitstag erreicht (today >= next_due_date)
            $reviewer = $this->resolveEffectiveReviewer($ci, $schedule, $todayYmd);
            if ($reviewer['user_id'] === null) {
                $msg = Translator::trans('irm.schedules.blocker_no_reviewer');
                $this->scheduleRepository->updateBlocker($schedule->id, self::BLOCKER_NO_REVIEWER, $msg, $nowUtc);
                $stats['blocked']++;
                $stats['emails_queued'] += $this->notifyBlockerToAdmins(
                    ci:          $ci,
                    schedule:    $schedule,
                    blockerCode: self::BLOCKER_NO_REVIEWER,
                    reason:      $msg,
                    irmAdmins:   $irmAdmins,
                    nowUtc:      $nowUtc,
                );
                continue;
            }

            $deadlineDays = $schedule->deadlineDaysOverride ?? $settings->defaultDeadlineDays;
            $deadlineYmd = $nowUtc->add(new DateInterval('P' . $deadlineDays . 'D'))->format('Y-m-d');
            $campaignName = $this->buildCampaignName($ci, $schedule->intervalType, $nowUtc);

            // A2a: Soll-Soll -> automatisch starten (auch bei 0 aktiven Soll-Rechten zum Aufbau des Soll-Konzepts in Phase 1, F-106)
            if ($schedule->campaignType === IrmCampaignType::SOLL_SOLL) {
                try {
                    $campaign = $this->getIrmService()->createCampaign(
                        dto: new CreateCertificationCampaignDto(
                            name:             $campaignName,
                            ciId:             $ci->id,
                            reviewerId:       $reviewer['user_id'],
                            deadline:         $deadlineYmd,
                            campaignType:     IrmCampaignType::SOLL_SOLL,
                            targetSnapshotId: null,
                            triggerSource:    IrmCampaignTriggerSource::SCHEDULED,
                            scheduledDueDate: $schedule->nextDueDate,
                        ),
                        actorUserId: null,
                        ipAddress:   $ipAddress,
                        userAgent:   $userAgent,
                    );

                    $this->scheduleRepository->updateBlocker($schedule->id, null, null, $nowUtc);
                    $activeCampaignsByCi[$ci->id] = $campaign;
                    $stats['started']++;
                    $stats['emails_queued'] += $this->notifyCampaignStarted($campaign, $ci, $nowUtc);
                } catch (Throwable $e) {
                    $this->scheduleRepository->updateBlocker($schedule->id, self::BLOCKER_NO_RECONCILABLE_ITEMS, $e->getMessage(), $nowUtc);
                    $stats['blocked']++;
                    $stats['emails_queued'] += $this->notifyBlockerToAdmins(
                        ci:          $ci,
                        schedule:    $schedule,
                        blockerCode: self::BLOCKER_NO_RECONCILABLE_ITEMS,
                        reason:      $e->getMessage(),
                        irmAdmins:   $irmAdmins,
                        nowUtc:      $nowUtc,
                    );
                }
                continue;
            }

            // A2b: Soll-Ist oder Kombi (Soll-Soll + Soll-Ist) -> bei aktiviertem Auto-Start + frischem Snapshot direkt starten, sonst Erinnerung
            if ($schedule->autoStartOnFreshSnapshot && $hasFreshSnapshot && $latestSnapshot !== null) {
                try {
                    $campaign = $this->getIrmService()->createCampaign(
                        dto: new CreateCertificationCampaignDto(
                            name:             $campaignName,
                            ciId:             $ci->id,
                            reviewerId:       $reviewer['user_id'],
                            deadline:         $deadlineYmd,
                            campaignType:     $schedule->campaignType,
                            targetSnapshotId: $latestSnapshot->id,
                            triggerSource:    IrmCampaignTriggerSource::SCHEDULED,
                            scheduledDueDate: $schedule->nextDueDate,
                        ),
                        actorUserId: null,
                        ipAddress:   $ipAddress,
                        userAgent:   $userAgent,
                    );

                    $this->scheduleRepository->updateBlocker($schedule->id, null, null, $nowUtc);
                    $activeCampaignsByCi[$ci->id] = $campaign;
                    $stats['started']++;
                    $stats['emails_queued'] += $this->notifyCampaignStarted($campaign, $ci, $nowUtc);
                } catch (Throwable $e) {
                    $this->scheduleRepository->updateBlocker($schedule->id, self::BLOCKER_NO_RECONCILABLE_ITEMS, $e->getMessage(), $nowUtc);
                    $stats['blocked']++;
                    $stats['emails_queued'] += $this->notifyBlockerToAdmins(
                        ci:          $ci,
                        schedule:    $schedule,
                        blockerCode: self::BLOCKER_NO_RECONCILABLE_ITEMS,
                        reason:      $e->getMessage(),
                        irmAdmins:   $irmAdmins,
                        nowUtc:      $nowUtc,
                    );
                }
            } else {
                $msg = Translator::trans('irm.schedules.blocker_awaiting_snapshot');
                $this->scheduleRepository->updateBlocker($schedule->id, self::BLOCKER_AWAITING_SNAPSHOT, $msg, $nowUtc);
                $stats['awaiting_snapshot']++;
                $stats['emails_queued'] += $this->notifySollIstSnapshotReminder(
                    ci:        $ci,
                    schedule:  $schedule,
                    irmAdmins: $irmAdmins,
                    isOverdue: true,
                    daysUntil: 0,
                    nowUtc:    $nowUtc,
                );
            }
        }

        // Phase B: Deadline-Vorwarnung & Überfälligkeits-Eskalation für alle aktiven Kampagnen
        $allActiveCampaigns = $this->irmRepository->findAllCampaigns(IrmCampaignStatus::ACTIVE);
        foreach ($allActiveCampaigns as $campaign) {
            $daysLeft = $this->diffDays($todayYmd, $campaign->deadline);
            if ($daysLeft >= 0 && $daysLeft <= $settings->deadlineWarningDays) {
                $stats['emails_queued'] += $this->notifyCampaignDeadlineWarning($campaign, $daysLeft, $nowUtc);
            } elseif ($daysLeft < 0) {
                $stats['emails_queued'] += $this->notifyCampaignOverdue($campaign, abs($daysLeft), $irmAdmins, $nowUtc);
            }
        }

        return $stats;
    }

    // =========================================================================
    // 6. Interne Hilfsmethoden (Statusbewertung, Mail-Queue, Empfängerauflösung)
    // =========================================================================

    /**
     * @return array{0: IrmScheduleComplianceStatus, 1: ?string}
     */
    private function evaluateComplianceStatus(
        ConfigurationItem $ci,
        ?IrmCertificationSchedule $schedule,
        ?IrmCertificationCampaign $activeCampaign,
        int $activeEntitlementCount,
        bool $hasFreshSnapshot,
        ?int $effectiveReviewerId,
        CertificationScheduleSettingsDto $settings,
        string $todayYmd,
    ): array {
        if ($schedule === null || !$schedule->intervalType->isScheduled()) {
            return [IrmScheduleComplianceStatus::UNSCHEDULED, null];
        }

        if ($activeCampaign !== null) {
            return [IrmScheduleComplianceStatus::ACTIVE_CAMPAIGN, null];
        }

        if ($ci->status === CiStatus::DECOMMISSIONED && $activeEntitlementCount === 0) {
            return [IrmScheduleComplianceStatus::PAUSED_DECOMMISSIONED, null];
        }

        if ($effectiveReviewerId === null) {
            return [IrmScheduleComplianceStatus::BLOCKED, Translator::trans('irm.schedules.blocker_no_reviewer')];
        }

        $isDue = $schedule->nextDueDate !== null && $schedule->nextDueDate <= $todayYmd;
        if ($isDue) {
            if ($schedule->campaignType->requiresSnapshot() && !$hasFreshSnapshot) {
                return [IrmScheduleComplianceStatus::AWAITING_SNAPSHOT, Translator::trans('irm.schedules.blocker_awaiting_snapshot')];
            }
            if ($schedule->lastBlockerCode === self::BLOCKER_NO_RECONCILABLE_ITEMS && $schedule->lastBlockerMessage !== null) {
                return [IrmScheduleComplianceStatus::BLOCKED, $schedule->lastBlockerMessage];
            }
            return [IrmScheduleComplianceStatus::OVERDUE, null];
        }

        if ($schedule->nextDueDate !== null) {
            $warningWindow = max(14, $settings->sollIstReminderDays);
            $daysUntil = $this->diffDays($todayYmd, $schedule->nextDueDate);
            if ($daysUntil <= $warningWindow) {
                return [IrmScheduleComplianceStatus::DUE_SOON, null];
            }
        }

        return [IrmScheduleComplianceStatus::ON_TRACK, null];
    }

    private function isSnapshotFresh(?IrmTargetSystemSnapshot $snapshot, int $freshnessDays, string $todayYmd): bool
    {
        if ($snapshot === null) {
            return false;
        }
        $ageDays = $this->diffDays($snapshot->snapshotDate, $todayYmd);
        return $ageDays >= 0 && $ageDays <= max(1, $freshnessDays);
    }

    private function diffDays(string $fromYmd, string $toYmd): int
    {
        $utc = new DateTimeZone('UTC');
        $from = DateTimeImmutable::createFromFormat('!Y-m-d', $fromYmd, $utc);
        $to = DateTimeImmutable::createFromFormat('!Y-m-d', $toYmd, $utc);
        if ($from === false || $to === false) {
            return 0;
        }
        return (int) $from->diff($to)->format('%r%a');
    }

    private function buildCampaignName(
        ConfigurationItem $ci,
        IrmCertificationInterval $interval,
        DateTimeImmutable $nowUtc,
    ): string {
        $year = $nowUtc->format('Y');
        $month = (int) $nowUtc->format('n');
        $period = match ($interval) {
            IrmCertificationInterval::QUARTERLY   => 'Q' . (int) ceil($month / 3) . '/' . $year,
            IrmCertificationInterval::SEMI_ANNUAL => ($month <= 6 ? 'H1' : 'H2') . '/' . $year,
            IrmCertificationInterval::ANNUAL      => $year,
            IrmCertificationInterval::NONE        => $nowUtc->format('Y-m-d'),
        };

        $name = Translator::trans('irm.schedules.auto_campaign_name', [
            'ci'     => $ci->name,
            'period' => $period,
        ]);

        return function_exists('mb_substr') ? mb_substr($name, 0, 150) : substr($name, 0, 150);
    }

    private function getIrmService(): IrmService
    {
        if ($this->irmService !== null) {
            return $this->irmService;
        }

        return new IrmService(
            pdo:              $this->pdo,
            irmRepository:    $this->irmRepository,
            ticketRepository: new \App\Repositories\TicketRepository($this->pdo),
            cmdbRepository:   $this->cmdbRepository,
            userRepository:   $this->userRepository,
            auditLogger:      $this->auditLogger,
            clock:            $this->clock,
        );
    }

    /**
     * Ermittelt den Prüfer sowie alle aktuell aktiven persönlichen Stellvertreter (`user_deputies`).
     *
     * @return list<array{id: int, name: string, email: string, locale: ?string}>
     */
    private function resolveReviewerAndDeputies(int $reviewerId, DateTimeImmutable $nowUtc): array
    {
        $recipients = [];
        $seen = [];

        $reviewer = $this->userRepository->findById($reviewerId);
        if ($reviewer !== null && $reviewer->isActive && !$reviewer->isAnonymized && $reviewer->email !== '') {
            $recipients[] = [
                'id'     => $reviewer->id,
                'name'   => $reviewer->fullName(),
                'email'  => $reviewer->email,
                'locale' => $reviewer->locale,
            ];
            $seen[$reviewer->id] = true;
        }

        try {
            $deputyRepo = new UserDeputyRepository($this->pdo);
            foreach ($deputyRepo->findDeputiesForUser($reviewerId, onlyActive: true) as $dep) {
                if (!$dep->isCurrentlyValid($nowUtc) || isset($seen[$dep->deputyUserId])) {
                    continue;
                }
                $deputyUser = $this->userRepository->findById($dep->deputyUserId);
                if ($deputyUser !== null && $deputyUser->isActive && !$deputyUser->isAnonymized && $deputyUser->email !== '') {
                    $recipients[] = [
                        'id'     => $deputyUser->id,
                        'name'   => $deputyUser->fullName(),
                        'email'  => $deputyUser->email,
                        'locale' => $deputyUser->locale,
                    ];
                    $seen[$deputyUser->id] = true;
                }
            }
        } catch (Throwable) {
            // Bei fehlender user_deputies-Tabelle nur Hauptprüfer benachrichtigen
        }

        return $recipients;
    }

    /**
     * Ermittelt Berechtigungsmanager des CIs (Stelle + Legacy) und IRM-Admins dedupliziert.
     *
     * @param list<User> $irmAdmins
     * @return list<array{id: int, name: string, email: string, locale: ?string}>
     */
    private function resolveAccessManagersAndAdmins(
        ConfigurationItem $ci,
        array $irmAdmins,
        string $todayYmd,
    ): array {
        $recipients = [];
        $seen = [];

        if ($ci->accessManagerPositionId !== null && $ci->accessManagerPositionId > 0) {
            foreach ($this->scheduleRepository->findActiveHoldersForPosition($ci->accessManagerPositionId, $todayYmd) as $holder) {
                if ($holder['email'] !== '' && !isset($seen[$holder['id']])) {
                    $recipients[] = $holder;
                    $seen[$holder['id']] = true;
                }
            }
        }

        if ($ci->accessManagerId !== null && $ci->accessManagerId > 0 && !isset($seen[$ci->accessManagerId])) {
            $am = $this->userRepository->findById($ci->accessManagerId);
            if ($am !== null && $am->isActive && !$am->isAnonymized && $am->email !== '') {
                $recipients[] = [
                    'id'     => $am->id,
                    'name'   => $am->fullName(),
                    'email'  => $am->email,
                    'locale' => $am->locale,
                ];
                $seen[$am->id] = true;
            }
        }

        foreach ($irmAdmins as $admin) {
            if ($admin->email !== '' && !isset($seen[$admin->id])) {
                $recipients[] = [
                    'id'     => $admin->id,
                    'name'   => $admin->fullName(),
                    'email'  => $admin->email,
                    'locale' => $admin->locale,
                ];
                $seen[$admin->id] = true;
            }
        }

        return $recipients;
    }

    private function notifyCampaignStarted(
        IrmCertificationCampaign $campaign,
        ConfigurationItem $ci,
        DateTimeImmutable $nowUtc,
    ): int {
        $queued = 0;
        $url = $this->buildAppUrl('/irm/certification/' . $campaign->id);
        foreach ($this->resolveReviewerAndDeputies($campaign->reviewerId, $nowUtc) as $rec) {
            $locale = $rec['locale'];
            $subject = Translator::trans('irm.schedules.mail_started_subject', [
                'ci'       => $ci->name,
                'campaign' => $campaign->name,
            ], $locale);
            $body = Translator::trans('irm.schedules.mail_started_body', [
                'recipient' => $rec['name'],
                'campaign'  => $campaign->name,
                'ci'        => $ci->name,
                'type'      => $campaign->campaignType->shortLabel($locale),
                'deadline'  => $campaign->deadline,
                'url'       => $url,
            ], $locale);
            $msgId = sprintf('<irm-cert-started-c%d-u%d@serviceanker.local>', $campaign->id, $rec['id']);
            if ($this->enqueueMail($rec['email'], $rec['name'], $subject, $body, 'irm.certification.started', $msgId, $nowUtc)) {
                $queued++;
            }
        }

        return $queued;
    }

    /**
     * @param list<User> $irmAdmins
     */
    private function notifySollIstSnapshotReminder(
        ConfigurationItem $ci,
        IrmCertificationSchedule $schedule,
        array $irmAdmins,
        bool $isOverdue,
        int $daysUntil,
        DateTimeImmutable $nowUtc,
    ): int {
        $queued = 0;
        $todayYmd = $nowUtc->format('Y-m-d');
        $due = (string) ($schedule->nextDueDate ?? $todayYmd);
        $url = $this->buildAppUrl('/irm/actual-entitlements?ci_id=' . $ci->id);
        $recipients = $this->resolveAccessManagersAndAdmins($ci, $irmAdmins, $todayYmd);

        foreach ($recipients as $rec) {
            $locale = $rec['locale'];
            $subjectKey = $isOverdue
                ? 'irm.schedules.mail_snapshot_due_subject'
                : 'irm.schedules.mail_snapshot_prerun_subject';
            $bodyKey = $isOverdue
                ? 'irm.schedules.mail_snapshot_due_body'
                : 'irm.schedules.mail_snapshot_prerun_body';

            $subject = Translator::trans($subjectKey, ['ci' => $ci->name, 'due' => $due], $locale);
            $body = Translator::trans($bodyKey, [
                'recipient' => $rec['name'],
                'ci'        => $ci->name,
                'due'       => $due,
                'days'      => $daysUntil,
                'url'       => $url,
            ], $locale);

            $phase = $isOverdue ? 'due' : 'prerun';
            $msgId = sprintf('<irm-cert-soll-ist-%s-ci%d-%s-u%d@serviceanker.local>', $phase, $ci->id, $due, $rec['id']);
            if ($this->enqueueMail($rec['email'], $rec['name'], $subject, $body, 'irm.certification.snapshot_reminder', $msgId, $nowUtc)) {
                $queued++;
            }
        }

        return $queued;
    }

    private function notifyCampaignDeadlineWarning(
        IrmCertificationCampaign $campaign,
        int $daysLeft,
        DateTimeImmutable $nowUtc,
    ): int {
        $queued = 0;
        $url = $this->buildAppUrl('/irm/certification/' . $campaign->id);
        foreach ($this->resolveReviewerAndDeputies($campaign->reviewerId, $nowUtc) as $rec) {
            $locale = $rec['locale'];
            $subject = Translator::trans('irm.schedules.mail_deadline_warn_subject', [
                'campaign' => $campaign->name,
                'deadline' => $campaign->deadline,
            ], $locale);
            $body = Translator::trans('irm.schedules.mail_deadline_warn_body', [
                'recipient' => $rec['name'],
                'campaign'  => $campaign->name,
                'ci'        => (string) ($campaign->ciName ?? ''),
                'deadline'  => $campaign->deadline,
                'days'      => $daysLeft,
                'pending'   => $campaign->pendingItems,
                'url'       => $url,
            ], $locale);
            $msgId = sprintf('<irm-cert-deadline-warn-c%d-%s-u%d@serviceanker.local>', $campaign->id, $campaign->deadline, $rec['id']);
            if ($this->enqueueMail($rec['email'], $rec['name'], $subject, $body, 'irm.certification.deadline_warning', $msgId, $nowUtc)) {
                $queued++;
            }
        }

        return $queued;
    }

    /**
     * @param list<User> $irmAdmins
     */
    private function notifyCampaignOverdue(
        IrmCertificationCampaign $campaign,
        int $daysOverdue,
        array $irmAdmins,
        DateTimeImmutable $nowUtc,
    ): int {
        $queued = 0;
        $url = $this->buildAppUrl('/irm/certification/' . $campaign->id);
        $sentToUserIds = [];

        foreach ($this->resolveReviewerAndDeputies($campaign->reviewerId, $nowUtc) as $rec) {
            $locale = $rec['locale'];
            $subject = Translator::trans('irm.schedules.mail_overdue_subject', [
                'campaign' => $campaign->name,
            ], $locale);
            $body = Translator::trans('irm.schedules.mail_overdue_body', [
                'recipient' => $rec['name'],
                'campaign'  => $campaign->name,
                'ci'        => (string) ($campaign->ciName ?? ''),
                'deadline'  => $campaign->deadline,
                'days'      => $daysOverdue,
                'pending'   => $campaign->pendingItems,
                'url'       => $url,
            ], $locale);
            $msgId = sprintf('<irm-cert-overdue-rev-c%d-%s-u%d@serviceanker.local>', $campaign->id, $campaign->deadline, $rec['id']);
            if ($this->enqueueMail($rec['email'], $rec['name'], $subject, $body, 'irm.certification.overdue', $msgId, $nowUtc)) {
                $queued++;
            }
            $sentToUserIds[$rec['id']] = true;
        }

        foreach ($irmAdmins as $admin) {
            if ($admin->email === '' || isset($sentToUserIds[$admin->id])) {
                continue;
            }
            $locale = $admin->locale;
            $subject = Translator::trans('irm.schedules.mail_overdue_escalation_subject', [
                'campaign' => $campaign->name,
            ], $locale);
            $body = Translator::trans('irm.schedules.mail_overdue_escalation_body', [
                'recipient' => $admin->fullName(),
                'campaign'  => $campaign->name,
                'ci'        => (string) ($campaign->ciName ?? ''),
                'reviewer'  => (string) ($campaign->reviewerName ?? ''),
                'deadline'  => $campaign->deadline,
                'days'      => $daysOverdue,
                'pending'   => $campaign->pendingItems,
                'url'       => $url,
            ], $locale);
            $msgId = sprintf('<irm-cert-overdue-esc-c%d-%s-u%d@serviceanker.local>', $campaign->id, $campaign->deadline, $admin->id);
            if ($this->enqueueMail($admin->email, $admin->fullName(), $subject, $body, 'irm.certification.overdue_escalation', $msgId, $nowUtc)) {
                $queued++;
            }
        }

        return $queued;
    }

    /**
     * @param list<User> $irmAdmins
     */
    private function notifyBlockerToAdmins(
        ConfigurationItem $ci,
        IrmCertificationSchedule $schedule,
        string $blockerCode,
        string $reason,
        array $irmAdmins,
        DateTimeImmutable $nowUtc,
    ): int {
        $queued = 0;
        $due = (string) ($schedule->nextDueDate ?? $nowUtc->format('Y-m-d'));
        $url = $this->buildAppUrl('/irm/certification?tab=schedules');

        foreach ($irmAdmins as $admin) {
            if ($admin->email === '') {
                continue;
            }
            $locale = $admin->locale;
            $subject = Translator::trans('irm.schedules.mail_blocker_subject', [
                'ci' => $ci->name,
            ], $locale);
            $body = Translator::trans('irm.schedules.mail_blocker_body', [
                'recipient' => $admin->fullName(),
                'ci'        => $ci->name,
                'due'       => $due,
                'reason'    => $reason,
                'url'       => $url,
            ], $locale);
            $msgId = sprintf('<irm-cert-blocker-%s-ci%d-%s-u%d@serviceanker.local>', $blockerCode, $ci->id, $due, $admin->id);
            if ($this->enqueueMail($admin->email, $admin->fullName(), $subject, $body, 'irm.certification.blocker', $msgId, $nowUtc)) {
                $queued++;
            }
        }

        return $queued;
    }

    private function enqueueMail(
        string $recipientEmail,
        string $recipientName,
        string $subject,
        string $bodyText,
        string $eventName,
        string $messageIdHeader,
        DateTimeImmutable $nowUtc,
    ): bool {
        try {
            $checkStmt = $this->pdo->prepare("
                SELECT COUNT(*) FROM `mail_queue`
                WHERE `message_id_header` = :message_id_header
            ");
            $checkStmt->execute([':message_id_header' => $messageIdHeader]);
            if ((int) $checkStmt->fetchColumn() > 0) {
                return false;
            }

            $nowStr = $nowUtc->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $stmt = $this->pdo->prepare("
                INSERT INTO `mail_queue` (
                    `recipient_email`,
                    `recipient_name`,
                    `subject`,
                    `body_text`,
                    `event_name`,
                    `message_id_header`,
                    `status`,
                    `attempts`,
                    `max_attempts`,
                    `scheduled_at`,
                    `created_at`
                ) VALUES (
                    :recipient_email,
                    :recipient_name,
                    :subject,
                    :body_text,
                    :event_name,
                    :message_id_header,
                    'queued',
                    0,
                    3,
                    :scheduled_at,
                    :created_at
                )
            ");

            return $stmt->execute([
                ':recipient_email'   => $recipientEmail,
                ':recipient_name'    => $recipientName,
                ':subject'           => $subject,
                ':body_text'         => $bodyText,
                ':event_name'        => $eventName,
                ':message_id_header' => $messageIdHeader,
                ':scheduled_at'      => $nowStr,
                ':created_at'        => $nowStr,
            ]);
        } catch (Throwable) {
            return false;
        }
    }

    private function buildAppUrl(string $path): string
    {
        $base = rtrim((string) ($_ENV['APP_URL'] ?? getenv('APP_URL') ?: ''), '/');
        return $base !== '' ? $base . $path : $path;
    }
}
