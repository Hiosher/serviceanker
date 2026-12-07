<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Env;
use App\Core\LocaleContext;
use App\Core\LocaleFormatter;
use App\Core\LocaleRegistry;
use App\Core\Translator;
use App\DTOs\EnqueueMailDto;
use App\DTOs\Procurement\ProcurementSlaMetricsDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementSlaStatus;
use App\Enums\ProcurementStatus;
use App\Models\AppProcurementBlueprint;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Models\AppProcurementSlaPause;
use App\Models\SlaProfile;
use App\Repositories\AppProcurementBlueprintRepository;
use App\Repositories\AppProcurementGateRepository;
use App\Enums\SystemEmailTemplate;
use App\Repositories\AppProcurementRepository;
use App\Repositories\AppProcurementSlaRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\SlaRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Dedizierte Netto-SLA- und Eskalations-Engine für die Anwendungsbeschaffung (F-051).
 *
 * Trennt strikt zwischen:
 * - Netto-Bearbeitungszeit der Fachprüfer (ISB, DSB, Architektur, Einkauf)
 * - Antragsteller-Liegezeit (`total_applicant_wait_minutes` bei offenen Rückfragen oder Antragsteller-Gates),
 *   die die Gate-Frist nach dem Stop-Watch-Prinzip automatisch nach hinten verschiebt
 * - Aggregierter Fremdüberziehung anderer Gates desselben Antrags (`aggregatedOtherOverdueMinutes`),
 *   damit nachgelagerte Prüfer nicht für Verzögerungen vorangehender Stellen verantwortlich gemacht werden.
 *
 * Unterstützt dreistufige Eskalationen (Stufe 1: 80 % Vorwarnung, Stufe 2: 100 % Fristbruch,
 * Stufe 3: +2 Arbeitstage Nachlauf) über die asynchrone Mail-Queue (Architekturregel 7).
 */
final readonly class AppProcurementSlaService
{
    private DateTimeZone $utc;

    public function __construct(
        private ClockInterface $clock,
        private PDO $pdo,
        private SlaCalculatorService $slaCalculator,
        private AppProcurementRepository $procurementRepository,
        private AppProcurementGateRepository $gateRepository,
        private AppProcurementBlueprintRepository $blueprintRepository,
        private AppProcurementSlaRepository $slaRepository,
        private ?SlaRepository $coreSlaRepository = null,
        private ?UserRepository $userRepository = null,
        private ?AuditLogRepository $auditLogRepository = null,
        private ?EmailTemplateService $emailTemplateService = null,
        private ?LocaleService $localeService = null,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    // =========================================================================
    // 1. SLA-Initialisierung (Gesamtantrag & Einzel-Gates)
    // =========================================================================

    /**
     * Berechnet und setzt die initiale Gesamtlaufzeit-Frist (sla_due_at) für einen Beschaffungsantrag.
     */
    public function initializeRequestSla(int $requestId, ?int $actorUserId = null): void
    {
        $request = $this->procurementRepository->findById($requestId);
        if ($request === null) {
            return;
        }

        $blueprint = $this->blueprintRepository->findById($request->blueprintId);
        if ($blueprint === null) {
            return;
        }

        $targetDays = $blueprint->targetCompletionDays ?? $request->slaTargetDays;
        if ($targetDays === null || $targetDays <= 0) {
            return;
        }

        $profile = $this->resolveProfileForBlueprint($blueprint, $request);
        $holidays = $this->coreSlaRepository?->findHolidaysByCalendar($profile->calendarCode) ?? [];

        $startUtc = $request->submittedAt ?? $this->clock->now();
        $targetSeconds = $targetDays * 8 * 3600; // 8 Stunden pro Werktag
        $dueAt = $this->slaCalculator->addNetBusinessSeconds($startUtc, $targetSeconds, $profile, $holidays);

        $stmt = $this->pdo->prepare(
            'UPDATE app_procurement_requests
             SET sla_target_days = :target_days,
                 sla_profile_id = :profile_id,
                 sla_due_at = :due_at,
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':id'         => $requestId,
            ':target_days'=> $targetDays,
            ':profile_id' => $profile->id,
            ':due_at'     => $dueAt->format('Y-m-d H:i:s'),
            ':updated_at' => $this->clock->now()->format('Y-m-d H:i:s'),
        ]);

        if ($this->auditLogRepository !== null && $actorUserId !== null) {
            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                action: 'procurement.sla.initialized',
                entityType: 'app_procurement_request',
                entityId: $requestId,
                oldValues: [],
                newValues: ['sla_target_days' => $targetDays, 'sla_due_at' => $dueAt->format('Y-m-d H:i:s')],
            ));
        }
    }

    /**
     * Initialisiert oder aktualisiert das SLA eines Prüf-Gates (z. B. bei Aktivierung).
     */
    public function initializeGateSla(int $gateInstanceId): void
    {
        $gate = $this->gateRepository->findById($gateInstanceId);
        if ($gate === null) {
            return;
        }

        $request = $this->procurementRepository->findById($gate->procurementId);
        if ($request === null) {
            return;
        }

        $blueprint = $this->blueprintRepository->findById($request->blueprintId);
        $targetDays = $gate->targetDurationDays;

        if ($targetDays === null && $blueprint !== null) {
            foreach ($blueprint->stagesDefinition as $stage) {
                foreach ($stage['gates'] ?? [] as $gDef) {
                    if (($gDef['gate_key'] ?? '') === $gate->gateKey) {
                        if (isset($gDef['target_duration_days']) && (int) $gDef['target_duration_days'] > 0) {
                            $targetDays = (int) $gDef['target_duration_days'];
                        } elseif (isset($gDef['sla_target_minutes']) && (int) $gDef['sla_target_minutes'] > 0) {
                            $targetDays = (int) ceil((int) $gDef['sla_target_minutes'] / (8 * 60));
                        }
                        break 2;
                    }
                }
            }
        }

        if ($targetDays === null || $targetDays <= 0) {
            return;
        }

        $targetMinutes = $targetDays * 8 * 60;
        $profile = $this->resolveProfileForBlueprint($blueprint, $request);
        $holidays = $this->coreSlaRepository?->findHolidaysByCalendar($profile->calendarCode) ?? [];

        $startUtc = $gate->activatedAt ?? $this->clock->now();
        $targetSeconds = $targetDays * 8 * 3600;
        $dueAt = $this->slaCalculator->addNetBusinessSeconds($startUtc, $targetSeconds, $profile, $holidays);

        $stmt = $this->pdo->prepare(
            'UPDATE app_procurement_gate_instances
             SET target_duration_days = :target_days,
                 sla_target_minutes = :target_min,
                 sla_due_at = :due_at,
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':id'         => $gateInstanceId,
            ':target_days'=> $targetDays,
            ':target_min' => $targetMinutes,
            ':due_at'     => $dueAt->format('Y-m-d H:i:s'),
            ':updated_at' => $this->clock->now()->format('Y-m-d H:i:s'),
        ]);
    }

    // =========================================================================
    // 2. Stop-Watch-Pausierung (Rückfragen & Antragsteller-Aufgaben)
    // =========================================================================

    /**
     * Stoppt die SLA-Uhr für ein bestimmtes Gate, wenn eine Rückfrage gestellt wird.
     */
    public function onClarificationRequested(int $procurementId, int $gateInstanceId, int $clarificationId): void
    {
        $this->slaRepository->insertPause(
            procurementId: $procurementId,
            gateInstanceId: $gateInstanceId,
            pauseReason: 'clarification',
            clarificationId: $clarificationId,
            startedAt: $this->clock->now(),
        );
    }

    /**
     * Setzt die SLA-Uhr nach Beantwortung einer Rückfrage fort und bucht die Wartezeit auf den Antragsteller.
     */
    public function onClarificationAnswered(int $clarificationId): void
    {
        $pause = $this->slaRepository->findOpenClarificationPause($clarificationId);
        if ($pause === null) {
            return;
        }

        $gate = $pause->gateInstanceId !== null ? $this->gateRepository->findById($pause->gateInstanceId) : null;
        $request = $this->procurementRepository->findById($pause->procurementId);
        if ($request === null) {
            return;
        }

        $blueprint = $this->blueprintRepository->findById($request->blueprintId);
        $profile = $this->resolveProfileForBlueprint($blueprint, $request);
        $holidays = $this->coreSlaRepository?->findHolidaysByCalendar($profile->calendarCode) ?? [];

        $nowUtc = $this->clock->now();
        $netSeconds = $this->slaCalculator->calculateNetBusinessSecondsBetween(
            fromUtc: $pause->startedAt,
            toUtc: $nowUtc,
            profile: $profile,
            holidays: $holidays,
        );
        $netMinutes = (int) max(0, round($netSeconds / 60));

        // Pause schließen
        $this->slaRepository->closePause($pause->id, $nowUtc, $netMinutes);

        // Antragsteller-Wartezeit kumulieren
        $newApplicantWait = $request->totalApplicantWaitMinutes + $netMinutes;
        $this->slaRepository->updateRequestSlaData($request->id, null, $newApplicantWait);

        // Falls das Gate noch aktiv ist, Frist nach hinten schieben
        if ($gate !== null && $gate->slaDueAt !== null && in_array($gate->status, [ProcurementGateStatus::PENDING, ProcurementGateStatus::IN_PROGRESS, ProcurementGateStatus::CLARIFICATION_REQUESTED], true)) {
            $newDueAt = $this->slaCalculator->addNetBusinessSeconds($gate->slaDueAt, $netSeconds, $profile, $holidays);
            $newPauseMin = $gate->slaPauseMinutes + $netMinutes;
            $this->slaRepository->updateGateSlaData($gate->id, $gate->netProcessingMinutes, $newPauseMin, $newDueAt);
        }
    }

    /**
     * Berechnet und persistiert die Netto-Durchlaufzeit (net_processing_minutes) eines Prüf-Gates bei dessen Entscheidung.
     */
    public function recordGateDecisionSla(int $gateInstanceId): void
    {
        $gate = $this->gateRepository->findById($gateInstanceId);
        if ($gate === null) {
            return;
        }

        $request = $this->procurementRepository->findById($gate->procurementId);
        $blueprint = $request !== null ? $this->blueprintRepository->findById($request->blueprintId) : null;
        $metrics = $this->getMetricsForGate($gate, $request, $blueprint);

        $this->slaRepository->updateGateSlaData(
            gateId: $gate->id,
            netMinutes: $metrics->netElapsedMinutes,
            pauseMinutes: $gate->slaPauseMinutes,
        );
    }

    /**
     * Startet eine SLA-Pause für ein Gate, das dem Antragsteller zugewiesen ist.
     */
    public function onApplicantGateActivated(int $procurementId, int $gateInstanceId): void
    {
        $this->slaRepository->insertPause(
            procurementId: $procurementId,
            gateInstanceId: $gateInstanceId,
            pauseReason: 'applicant_task',
            clarificationId: null,
            startedAt: $this->clock->now(),
        );
    }

    /**
     * Beendet eine SLA-Pause für ein Gate des Antragstellers.
     */
    public function onApplicantGateCompleted(int $procurementId, int $gateInstanceId): void
    {
        $pause = $this->slaRepository->findOpenPauseByGateId($gateInstanceId);
        if ($pause === null) {
            return;
        }

        $request = $this->procurementRepository->findById($procurementId);
        if ($request === null) {
            return;
        }

        $blueprint = $this->blueprintRepository->findById($request->blueprintId);
        $profile = $this->resolveProfileForBlueprint($blueprint, $request);
        $holidays = $this->coreSlaRepository?->findHolidaysByCalendar($profile->calendarCode) ?? [];

        $nowUtc = $this->clock->now();
        $netSeconds = $this->slaCalculator->calculateNetBusinessSecondsBetween(
            fromUtc: $pause->startedAt,
            toUtc: $nowUtc,
            profile: $profile,
            holidays: $holidays,
        );
        $netMinutes = (int) max(0, round($netSeconds / 60));

        $this->slaRepository->closePause($pause->id, $nowUtc, $netMinutes);
        $newApplicantWait = $request->totalApplicantWaitMinutes + $netMinutes;
        $this->slaRepository->updateRequestSlaData($request->id, null, $newApplicantWait);
    }

    /**
     * Startet eine Netto-SLA-Pause wegen Warten auf eine Hersteller-/Drittanbieter-Antwort (F-072).
     * Idempotent pro (procurement_id, gate_instance_id).
     */
    public function startVendorWaitPause(
        int $procurementId,
        ?int $gateInstanceId = null,
        ?int $actorUserId = null,
        ?string $ip = null,
        ?string $ua = null
    ): bool {
        $request = $this->procurementRepository->findById($procurementId);
        if ($request === null || $request->status === ProcurementStatus::DRAFT || $request->status->isTerminal()) {
            return false;
        }

        if ($this->slaRepository->hasOpenVendorPause($procurementId, $gateInstanceId)) {
            return false;
        }

        $nowUtc = $this->clock->now()->setTimezone($this->utc);
        $inTx   = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $pauseId = $this->slaRepository->insertPause(
                procurementId:   $procurementId,
                gateInstanceId:  $gateInstanceId,
                pauseReason:     'waiting_for_vendor',
                clarificationId: null,
                startedAt:       $nowUtc,
            );

            $effectivePausedAt = $request->slaPausedAt ?? $nowUtc;
            $this->slaRepository->updateRequestVendorPauseState(
                requestId:            $request->id,
                slaPausedAt:          $effectivePausedAt,
                totalSlaPauseMinutes: $request->totalSlaPauseMinutes,
            );

            if ($this->auditLogRepository !== null) {
                $this->auditLogRepository->insert(
                    new RecordAuditLogDto(
                        actorUserId: $actorUserId,
                        entityType:  'app_procurement_request',
                        entityId:    $request->id,
                        action:      'procurement.sla.vendor_pause_started',
                        oldValues:   null,
                        newValues:   [
                            'pause_id'         => $pauseId,
                            'gate_instance_id' => $gateInstanceId,
                            'pause_reason'     => 'waiting_for_vendor',
                        ],
                        ipAddress:   $ip,
                        userAgent:   $ua,
                    ),
                    $nowUtc
                );
            }

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return true;
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Beendet offene „Warten auf Hersteller“-SLA-Pausen (automatisch bei E-Mail-Eingang oder manuell)
     * und verschiebt aktive Gate- und Antragsfristen um die angefallene Netto-Wartezeit (F-072).
     */
    public function resumeVendorWaitPauses(
        int $procurementId,
        ?int $gateInstanceId = null,
        ?int $actorUserId = null,
        string $reason = 'inbound_email',
        ?string $ip = null,
        ?string $ua = null
    ): int {
        $openPauses = $this->slaRepository->findOpenVendorPausesByProcurementId($procurementId, $gateInstanceId);
        if ($openPauses === []) {
            return 0;
        }

        $request = $this->procurementRepository->findById($procurementId);
        if ($request === null) {
            return 0;
        }

        $blueprint = $this->blueprintRepository->findById($request->blueprintId);
        $profile   = $this->resolveProfileForBlueprint($blueprint, $request);
        $holidays  = $this->coreSlaRepository?->findHolidaysByCalendar($profile->calendarCode) ?? [];

        $nowUtc = $this->clock->now()->setTimezone($this->utc);
        $inTx   = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $maxNetSeconds = 0;
            $closedIds     = [];

            foreach ($openPauses as $pause) {
                $netSeconds = $this->slaCalculator->calculateNetBusinessSecondsBetween(
                    fromUtc:  $pause->startedAt,
                    toUtc:    $nowUtc,
                    profile:  $profile,
                    holidays: $holidays,
                );
                $netMinutes = (int) max(0, round($netSeconds / 60));
                if ($netSeconds > $maxNetSeconds) {
                    $maxNetSeconds = $netSeconds;
                }

                $this->slaRepository->closePause($pause->id, $nowUtc, $netMinutes);
                $closedIds[] = $pause->id;

                if ($pause->gateInstanceId !== null) {
                    $gate = $this->gateRepository->findById($pause->gateInstanceId);
                    if ($gate !== null && in_array($gate->status, [ProcurementGateStatus::PENDING, ProcurementGateStatus::IN_PROGRESS, ProcurementGateStatus::CLARIFICATION_REQUESTED], true)) {
                        $newGateDue = $gate->slaDueAt !== null
                            ? $this->slaCalculator->addNetBusinessSeconds($gate->slaDueAt, $netSeconds, $profile, $holidays)
                            : null;
                        $this->slaRepository->updateGateSlaData(
                            gateId:       $gate->id,
                            netMinutes:   $gate->netProcessingMinutes,
                            pauseMinutes: $gate->slaPauseMinutes + $netMinutes,
                            slaDueAt:     $newGateDue,
                        );
                    }
                }
            }

            // Prüfen, ob noch weitere offene Pausen (z. B. offene Rückfragen oder andere Gates) existieren
            $remainingOpenPauses = array_values(array_filter(
                $this->slaRepository->findPausesByProcurementId($request->id),
                static fn(AppProcurementSlaPause $p): bool => $p->isActive()
            ));

            $nextPausedAt = $remainingOpenPauses !== [] ? $remainingOpenPauses[0]->startedAt : null;
            $addedMinutes = (int) max(0, round($maxNetSeconds / 60));
            $newTotalPause = $request->totalSlaPauseMinutes + $addedMinutes;
            $newReqDueAt = ($request->slaDueAt !== null && $maxNetSeconds > 0)
                ? $this->slaCalculator->addNetBusinessSeconds($request->slaDueAt, $maxNetSeconds, $profile, $holidays)
                : null;

            $this->slaRepository->updateRequestVendorPauseState(
                requestId:            $request->id,
                slaPausedAt:          $nextPausedAt,
                totalSlaPauseMinutes: $newTotalPause,
                slaDueAt:             $newReqDueAt,
            );

            if ($this->auditLogRepository !== null) {
                $this->auditLogRepository->insert(
                    new RecordAuditLogDto(
                        actorUserId: $actorUserId,
                        entityType:  'app_procurement_request',
                        entityId:    $request->id,
                        action:      'procurement.sla.vendor_pause_resumed',
                        oldValues:   null,
                        newValues:   [
                            'closed_pause_ids' => $closedIds,
                            'added_minutes'    => $addedMinutes,
                            'reason'           => $reason,
                            'gate_instance_id' => $gateInstanceId,
                        ],
                        ipAddress:   $ip,
                        userAgent:   $ua,
                    ),
                    $nowUtc
                );
            }

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return count($closedIds);
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return list<AppProcurementSlaPause>
     */
    public function getOpenVendorPauses(int $procurementId): array
    {
        return $this->slaRepository->findOpenVendorPausesByProcurementId($procurementId);
    }

    // =========================================================================
    // 3. Netto-Metrik-Berechnung & 3-stufige Eskalations-Engine
    // =========================================================================

    /**
     * Berechnet die detaillierten SLA-Metriken für ein Gate inkl. aggregierter Fremdüberziehung.
     */
    public function getMetricsForGate(
        AppProcurementGateInstance $gate,
        ?AppProcurementRequest $req = null,
        ?AppProcurementBlueprint $bp = null
    ): ProcurementSlaMetricsDto {
        $req ??= $this->procurementRepository->findById($gate->procurementId);
        $bp ??= $req !== null ? $this->blueprintRepository->findById($req->blueprintId) : null;
        $profile = $this->resolveProfileForBlueprint($bp, $req);
        $holidays = $this->coreSlaRepository?->findHolidaysByCalendar($profile->calendarCode) ?? [];

        $nowUtc = $this->clock->now();
        $targetDays = $gate->targetDurationDays;
        $targetMinutes = $targetDays !== null ? $targetDays * 8 * 60 : $gate->slaTargetMinutes;

        // Prüfen, ob eine offene Pause für dieses Gate vorliegt
        $openPause = $this->slaRepository->findOpenPauseByGateId($gate->id);
        $isPaused = $openPause !== null;
        $pauseReason = $openPause?->pauseReason;

        // Netto-Bearbeitungszeit ermitteln
        $startUtc = $gate->activatedAt ?? $gate->createdAt;
        $endUtc = $gate->decidedAt ?? $nowUtc;

        $grossNetSeconds = 0;
        if ($gate->activatedAt !== null || $gate->isDecided()) {
            $grossNetSeconds = $this->slaCalculator->calculateNetBusinessSecondsBetween(
                fromUtc: $startUtc,
                toUtc: $endUtc,
                profile: $profile,
                holidays: $holidays,
            );
        }

        $pausedSeconds = $gate->slaPauseMinutes * 60;
        if ($openPause !== null) {
            $currentPauseSec = $this->slaCalculator->calculateNetBusinessSecondsBetween(
                fromUtc: $openPause->startedAt,
                toUtc: $nowUtc,
                profile: $profile,
                holidays: $holidays,
            );
            $pausedSeconds += $currentPauseSec;
        }

        $netElapsedMinutes = (int) max(0, round(($grossNetSeconds - $pausedSeconds) / 60));
        $remainingMinutes = null;
        $ownOverdueMinutes = 0;
        $consumedPercentage = 0.0;

        if ($targetMinutes !== null && $targetMinutes > 0) {
            $remainingMinutes = $targetMinutes - $netElapsedMinutes;
            $ownOverdueMinutes = max(0, $netElapsedMinutes - $targetMinutes);
            $consumedPercentage = round(($netElapsedMinutes / $targetMinutes) * 100.0, 1);
        }

        // Status bestimmen
        if ($gate->isDecided()) {
            $status = ProcurementSlaStatus::COMPLETED;
        } elseif ($isPaused) {
            $status = ProcurementSlaStatus::PAUSED;
        } elseif ($ownOverdueMinutes > 0) {
            $status = ProcurementSlaStatus::BREACHED;
        } elseif ($consumedPercentage >= 80.0) {
            $status = ProcurementSlaStatus::WARNING;
        } else {
            $status = ProcurementSlaStatus::ON_TRACK;
        }

        // Aggregierte Fremdüberziehung anderer Gates desselben Antrags berechnen
        $aggregatedOtherOverdueMinutes = 0;
        if ($req !== null) {
            $allGates = $this->gateRepository->findByProcurementId($req->id);
            foreach ($allGates as $otherGate) {
                if ($otherGate->id === $gate->id) {
                    continue;
                }
                $otherTargetDays = $otherGate->targetDurationDays;
                $otherTargetMin = $otherTargetDays !== null ? $otherTargetDays * 8 * 60 : $otherGate->slaTargetMinutes;
                if ($otherTargetMin === null || $otherTargetMin <= 0) {
                    continue;
                }

                $otherStart = $otherGate->activatedAt ?? $otherGate->createdAt;
                $otherEnd = $otherGate->decidedAt ?? $nowUtc;
                if ($otherGate->activatedAt === null && !$otherGate->isDecided()) {
                    continue;
                }

                $otherSec = $this->slaCalculator->calculateNetBusinessSecondsBetween(
                    fromUtc: $otherStart,
                    toUtc: $otherEnd,
                    profile: $profile,
                    holidays: $holidays,
                );
                $otherNetMin = (int) max(0, round(($otherSec - ($otherGate->slaPauseMinutes * 60)) / 60));
                if ($otherNetMin > $otherTargetMin) {
                    $aggregatedOtherOverdueMinutes += ($otherNetMin - $otherTargetMin);
                }
            }
        }

        return new ProcurementSlaMetricsDto(
            status: $status,
            targetMinutes: $targetMinutes,
            targetDays: $targetDays,
            netElapsedMinutes: $netElapsedMinutes,
            remainingMinutes: $remainingMinutes,
            consumedPercentage: $consumedPercentage,
            ownOverdueMinutes: $ownOverdueMinutes,
            aggregatedOtherOverdueMinutes: $aggregatedOtherOverdueMinutes,
            totalApplicantWaitMinutes: $req?->totalApplicantWaitMinutes ?? 0,
            isPaused: $isPaused,
            pauseReason: $pauseReason,
            dueAt: $gate->slaDueAt,
            escalationLevel: $gate->escalationLevel,
        );
    }

    /**
     * Zyklische Überprüfung aller offenen Beschaffungsanträge und Gates auf Eskalationsstufen.
     *
     * @return array{checked: int, warningsSent: int, breachesRecorded: int}
     */
    public function checkAndEscalateProcurementSlas(): array
    {
        $checked = 0;
        $warningsSent = 0;
        $breachesRecorded = 0;
        $nowUtc = $this->clock->now();

        // Alle aktiven Beschaffungen ermitteln
        $stmt = $this->pdo->query(
            "SELECT id FROM app_procurement_requests
             WHERE status IN ('in_review', 'submitted', 'in_triage')
             ORDER BY id ASC"
        );
        $requestIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        foreach ($requestIds as $reqId) {
            $request = $this->procurementRepository->findById((int) $reqId);
            if ($request === null) {
                continue;
            }

            $blueprint = $this->blueprintRepository->findById($request->blueprintId);
            $gates = $this->gateRepository->findByProcurementId($request->id);

            foreach ($gates as $gate) {
                if (!$gate->isActionable()) {
                    continue;
                }

                $checked++;
                $metrics = $this->getMetricsForGate($gate, $request, $blueprint);

                // Ermittlung der fälligen Eskalationsstufe
                $targetEscLevel = 0;
                if ($metrics->ownOverdueMinutes >= (2 * 8 * 60)) {
                    $targetEscLevel = 3; // Stufe 3: Nachlauf (+2 Tage überzogen)
                } elseif ($metrics->ownOverdueMinutes > 0) {
                    $targetEscLevel = 2; // Stufe 2: Fristbruch (100% überschritten)
                } elseif ($metrics->consumedPercentage >= 80.0) {
                    $targetEscLevel = 1; // Stufe 1: Vorwarnstufe (80%)
                }

                if ($targetEscLevel > $gate->escalationLevel) {
                    $this->triggerGateEscalation($request, $gate, $blueprint, $metrics, $targetEscLevel, $nowUtc);
                    if ($targetEscLevel === 1) {
                        $warningsSent++;
                    } else {
                        $breachesRecorded++;
                    }
                }
            }
        }

        return [
            'checked'          => $checked,
            'warningsSent'     => $warningsSent,
            'breachesRecorded' => $breachesRecorded,
        ];
    }

    private function triggerGateEscalation(
        AppProcurementRequest $request,
        AppProcurementGateInstance $gate,
        ?AppProcurementBlueprint $blueprint,
        ProcurementSlaMetricsDto $metrics,
        int $newLevel,
        DateTimeImmutable $nowUtc
    ): void {
        $this->slaRepository->updateGateSlaData(
            gateId: $gate->id,
            netMinutes: $metrics->netElapsedMinutes,
            pauseMinutes: $gate->slaPauseMinutes,
            slaDueAt: null,
            escalationLevel: $newLevel,
            lastEscalatedAt: $nowUtc,
        );

        $recipientEntries = $this->resolveGateEscalationRecipientEntries($request, $gate, $blueprint, $newLevel);
        if ($recipientEntries === [] || $this->coreSlaRepository === null) {
            return;
        }

        $baseUrl          = rtrim((string) ($_ENV['APP_URL'] ?? 'http://localhost:8080'), '/');
        $procUrl          = "{$baseUrl}/procurement/{$request->id}";
        $defaultLocale    = $this->resolveInstanceDefaultLocale();
        $renderedByLocale = [];
        $recipientEmails  = [];

        foreach ($recipientEntries as $entry) {
            $recipientEmail    = $entry['email'];
            $recipientEmails[] = $recipientEmail;
            $targetLocale      = $this->resolveRecipientLocale($entry['locale'], $defaultLocale);

            if (!isset($renderedByLocale[$targetLocale])) {
                $renderedByLocale[$targetLocale] = LocaleContext::runWithLocale($targetLocale, function () use ($request, $gate, $metrics, $newLevel, $procUrl, $targetLocale): array {
                    $levelKey   = in_array($newLevel, [1, 2, 3], true) ? 'procurement_sla_level_' . $newLevel : 'procurement_sla_level_default';
                    $levelTitle = Translator::trans('emails.runtime.' . $levelKey);
                    $dueAtStr   = $metrics->dueAt !== null
                        ? LocaleFormatter::formatDateTime($metrics->dueAt, false, '–', $targetLocale)
                        : '–';

                    $vars = [
                        'request_number'      => $request->requestNumber,
                        'request_title'       => $request->title,
                        'level_title'         => $levelTitle,
                        'stage_title'         => $gate->stageTitle,
                        'gate_title'          => $gate->gateTitle,
                        'application_name'    => $request->applicationName,
                        'vendor_name'         => $request->vendorName,
                        'elapsed_time'        => $metrics->formattedElapsed(),
                        'consumed_percentage' => (string) $metrics->consumedPercentage,
                        'remaining_time'      => $this->formatRemainingForLocale($metrics, $targetLocale),
                        'due_at'              => $dueAtStr,
                        'procurement_url'     => $procUrl,
                    ];

                    if ($this->emailTemplateService !== null) {
                        $dto = $this->emailTemplateService->renderTemplate(SystemEmailTemplate::PROCUREMENT_SLA_ESCALATION, $vars, $request->serviceCenterId, $targetLocale);
                        return [
                            'shouldSend' => $dto->shouldSend,
                            'subject'    => $dto->subject,
                            'body'       => $dto->bodyText,
                        ];
                    }

                    $vars['signature'] = SystemEmailTemplate::PROCUREMENT_SLA_ESCALATION->defaultSignatureFallback($targetLocale);
                    return [
                        'shouldSend' => true,
                        'subject'    => trim(EmailTemplateService::interpolate(SystemEmailTemplate::PROCUREMENT_SLA_ESCALATION->defaultSubject($targetLocale), $vars)),
                        'body'       => trim(EmailTemplateService::interpolate(SystemEmailTemplate::PROCUREMENT_SLA_ESCALATION->defaultBody($targetLocale), $vars)),
                    ];
                });
            }

            $rendered = $renderedByLocale[$targetLocale];
            if ($rendered['shouldSend']) {
                $this->coreSlaRepository->enqueueMail(new EnqueueMailDto(
                    ticketId:        null,
                    recipientEmail:  $recipientEmail,
                    recipientName:   $entry['name'],
                    subject:         $rendered['subject'],
                    bodyText:        $rendered['body'],
                    eventName:       'procurement.sla.escalation',
                    messageIdHeader: sprintf('<proc-sla-%d-%d-%d@serviceanker.local>', $request->id, $gate->id, $newLevel),
                    serviceCenterId: $request->serviceCenterId,
                ), $nowUtc);
            }
        }

        if ($this->auditLogRepository !== null) {
            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: null,
                action: 'procurement.sla.escalated',
                entityType: 'app_procurement_gate_instance',
                entityId: $gate->id,
                oldValues: ['escalation_level' => $gate->escalationLevel],
                newValues: [
                    'escalation_level' => $newLevel,
                    'consumed_percentage' => $metrics->consumedPercentage,
                    'recipients' => $recipientEmails,
                ],
            ));
        }
    }

    /**
     * @return list<array{email: string, name: string, locale: ?string}>
     */
    private function resolveGateEscalationRecipientEntries(
        AppProcurementRequest $request,
        AppProcurementGateInstance $gate,
        ?AppProcurementBlueprint $blueprint,
        int $level
    ): array {
        /** @var array<string, array{email: string, name: string, locale: ?string}> $byEmail */
        $byEmail = [];

        // 1. Zugewiesene Gate-Prüfer (mit persönlicher Benutzersprache)
        if ($gate->assigneeType === 'user' && is_numeric($gate->assigneeValue)) {
            $u = $this->userRepository?->findById((int) $gate->assigneeValue);
            if ($u !== null && $u->isActive && filter_var($u->email, FILTER_VALIDATE_EMAIL)) {
                $key = strtolower(trim($u->email));
                $byEmail[$key] = [
                    'email'  => $u->email,
                    'name'   => $u->fullName() !== '' ? $u->fullName() : $u->email,
                    'locale' => $u->locale,
                ];
            }
        } elseif ($gate->assigneeType === 'role' && $this->userRepository !== null) {
            $users = $this->userRepository->findAllActive();
            foreach ($users as $u) {
                if ($u->role->value === $gate->assigneeValue && filter_var($u->email, FILTER_VALIDATE_EMAIL)) {
                    $key = strtolower(trim($u->email));
                    $byEmail[$key] = [
                        'email'  => $u->email,
                        'name'   => $u->fullName() !== '' ? $u->fullName() : $u->email,
                        'locale' => $u->locale,
                    ];
                }
            }
        }

        // 2. Ab Stufe 2: Service-Center & Blueprint-Empfänger (Verteiler → Instanz-Standardsprache)
        if ($level >= 2 && $blueprint !== null) {
            foreach ($blueprint->notificationRecipients as $notif) {
                if (filter_var($notif, FILTER_VALIDATE_EMAIL)) {
                    $key = strtolower(trim($notif));
                    if (!isset($byEmail[$key])) {
                        $byEmail[$key] = [
                            'email'  => $notif,
                            'name'   => $notif,
                            'locale' => null,
                        ];
                    }
                }
            }
        }

        if ($byEmail === []) {
            $byEmail['it-procurement@serviceanker.local'] = [
                'email'  => 'it-procurement@serviceanker.local',
                'name'   => 'it-procurement@serviceanker.local',
                'locale' => null,
            ];
        }

        return array_values($byEmail);
    }

    private function formatRemainingForLocale(ProcurementSlaMetricsDto $metrics, string $locale): string
    {
        if ($metrics->remainingMinutes === null) {
            return '–';
        }
        if ($metrics->remainingMinutes <= 0) {
            $overdue = abs($metrics->remainingMinutes);
            $days    = (int) floor($overdue / (8 * 60));
            $hours   = (int) floor(($overdue % (8 * 60)) / 60);
            return Translator::trans('emails.runtime.procurement_sla_overdue', [
                'days'  => $days,
                'hours' => $hours,
            ], $locale);
        }

        $days  = (int) floor($metrics->remainingMinutes / (8 * 60));
        $hours = (int) floor(($metrics->remainingMinutes % (8 * 60)) / 60);
        if ($days > 0) {
            return Translator::trans('emails.runtime.procurement_sla_remaining_dh', [
                'days'  => $days,
                'hours' => $hours,
            ], $locale);
        }

        return Translator::trans('emails.runtime.procurement_sla_remaining_h', [
            'hours' => $hours,
        ], $locale);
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

    private function resolveProfileForBlueprint(
        ?AppProcurementBlueprint $blueprint,
        ?AppProcurementRequest $request
    ): SlaProfile {
        $profileId = $request?->slaProfileId ?? $blueprint?->slaProfileId;
        if ($profileId !== null && $this->coreSlaRepository !== null) {
            $profile = $this->coreSlaRepository->findProfileById($profileId);
            if ($profile !== null) {
                return $profile;
            }
        }

        // Standard-Fallback-Profil falls keine DB-Zuordnung existiert
        return new SlaProfile(
            id: 1,
            slug: 'standard_business',
            name: 'Standard-Bürozeiten (Mo–Fr 08:00–17:00)',
            priority: \App\Enums\Priority::P3_MEDIUM,
            responseTimeMinutes: 240,
            resolutionTimeMinutes: 2400,
            warningThresholdPercent: 80,
            timezone: 'Europe/Berlin',
            calendarCode: 'DE-BUND',
            is24x7: false,
            businessDays: [1, 2, 3, 4, 5],
            workStartTime: '08:00:00',
            workEndTime: '17:00:00',
            isActive: true,
            createdAt: new DateTimeImmutable('2026-01-01 00:00:00', $this->utc),
            updatedAt: new DateTimeImmutable('2026-01-01 00:00:00', $this->utc),
        );
    }
}
