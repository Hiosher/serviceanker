<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\DatabaseConnection;
use App\Core\Translator;
use App\DTOs\DecideChangeApprovalDto;
use App\DTOs\EnqueueMailDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ApprovalStatus;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\NotificationEvent;
use App\Enums\UserRole;
use App\Enums\WorkflowApproverSource;
use App\Enums\WorkflowStepStatus;
use App\Enums\WorkflowStepType;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ChangeApproval;
use App\Models\ChangeRequest;
use App\Models\ChangeTemplate;
use App\Models\ChangeWorkflowStep;
use App\Repositories\AuditLogRepository;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\ChangeWorkflowRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserDeputyRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Eigenständige CAB-Genehmigungs- und DAG-Workflow-Engine für Changes (F-018 / F-039 / F-071).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Vollständig entkoppelt von `tickets`, `ticket_approvals` und `ticket_workflow_steps`.
 * - Unterstützt parallele und mehrstufige DAG-Schritte (`approval`, `subtask`, `webhook`) inkl.
 *   dynamischer Genehmiger-Auflösung (Rolle, Benutzer, CI-Owner, Stellvertreter).
 * - Führt den Change-Lebenszyklus (`ChangePhase`) bei vollständiger Freigabe automatisch in `SCHEDULED`
 *   bzw. bei Ablehnung in `REJECTED` über und bricht wartende Folgeschritte ab.
 */
final readonly class ChangeWorkflowService
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo,
        private ChangeWorkflowRepository $workflowRepository,
        private ChangeManagementRepository $changeRepository,
        private AuditLogRepository $auditLogRepository,
        private ClockInterface $clock,
        private ?UserRepository $userRepository = null,
        private ?UserDeputyRepository $deputyRepository = null,
        private ?WebhookQueueService $webhookQueueService = null,
        private ?SmtpQueueService $smtpQueueService = null,
        private ?NotificationPreferenceService $notificationPreferenceService = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?ServiceCenterScopeService $scopeService = null,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * Initialisiert CAB-Genehmigungen und DAG-Workflow-Schritte für einen eingereichten Change.
     * Muss innerhalb der Transaktion von ChangeManagementService::createChange/submitDraft aufgerufen werden.
     *
     * @return bool true wenn mindestens eine offene Genehmigung erzeugt wurde (-> CAB_REVIEW), false bei sofortiger Freigabe (-> SCHEDULED)
     */
    public function initializeForChange(
        ChangeRequest $change,
        ?ChangeTemplate $template,
        bool $requiresCabByDeploymentType = false,
    ): bool {
        $now = $this->clock->now()->setTimezone($this->utc);

        // 1. Vorlagen-Workflow (DAG) auswerten, falls definiert
        if ($template !== null && $template->workflowDefinition !== []) {
            $stepOrder = 1;
            foreach ($template->workflowDefinition as $def) {
                if (!is_array($def)) {
                    continue;
                }
                $stepKey = trim((string) ($def['step_key'] ?? ('step_' . $stepOrder)));
                $name = trim((string) ($def['name'] ?? ('Schritt ' . $stepOrder)));
                $stepType = WorkflowStepType::tryFrom((string) ($def['step_type'] ?? 'approval')) ?? WorkflowStepType::APPROVAL;
                $dependsOn = is_array($def['depends_on'] ?? null) ? array_values(array_map('strval', $def['depends_on'])) : [];
                $visible = array_key_exists('is_visible_to_requester', $def) ? !empty($def['is_visible_to_requester']) : true;
                $config = is_array($def['config'] ?? null) ? $def['config'] : [];

                $this->workflowRepository->insertWorkflowStep(
                    changeId:             $change->id,
                    stepKey:              $stepKey,
                    name:                 $name,
                    stepType:             $stepType,
                    dependsOn:            $dependsOn,
                    status:               WorkflowStepStatus::WAITING,
                    isVisibleToRequester: $visible,
                    config:               $config,
                    now:                  $now
                );
                $stepOrder++;
            }

            $this->advanceReadySteps($change, $now);
            $approvals = $this->workflowRepository->findApprovalsByChangeId($change->id);
            foreach ($approvals as $a) {
                if ($a->status === ApprovalStatus::PENDING) {
                    return true;
                }
            }
            return false;
        }

        // 2. Vorlagen-Vorgabe hat Vorrang vor Ausbringungstyp (F-071):
        //    Vorautorisierte Standard-Change-Vorlagen (requiresApproval = false) überspringen CAB auch dann,
        //    wenn der zugeordnete Ausbringungstyp standardmäßig CAB-Pflicht hätte.
        if ($template !== null) {
            if (!$template->requiresApproval && !$change->isEmergencyFastTrack) {
                return false;
            }
            if ($change->isEmergencyFastTrack) {
                $this->workflowRepository->insertApproval(
                    changeId:          $change->id,
                    stepOrder:         1,
                    stepName:          'Eil- / Nachtragsfreigabe Notfallpatch (ECAB)',
                    approverRole:      'approver',
                    approverId:        null,
                    approverSource:    'role',
                    approverSourceRef: 'approver',
                    deputyUserId:      null,
                    status:            ApprovalStatus::PENDING,
                    now:               $now
                );
                return false;
            }
            $this->insertDefaultCabStages($change, $now);
            return true;
        }

        // 3. Freier Change ohne Vorlage – Notfallpatch (Fast-Track)
        if ($change->isEmergencyFastTrack) {
            $this->workflowRepository->insertApproval(
                changeId:          $change->id,
                stepOrder:         1,
                stepName:          'Eil- / Nachtragsfreigabe Notfallpatch (ECAB)',
                approverRole:      'approver',
                approverId:        null,
                approverSource:    'role',
                approverSourceRef: 'approver',
                deputyUserId:      null,
                status:            ApprovalStatus::PENDING,
                now:               $now
            );
            return false; // Fast-Track startet direkt in SCHEDULED/IMPLEMENTING, Genehmigung läuft parallel
        }

        // 4. Freier Change ohne Vorlage – Fallback auf Ausbringungstyp & Risikostufe
        $needsCab = $requiresCabByDeploymentType
            || in_array($change->riskLevel, [ChangeRiskLevel::MEDIUM, ChangeRiskLevel::HIGH, ChangeRiskLevel::CRITICAL], true);

        if (!$needsCab) {
            return false;
        }

        $this->insertDefaultCabStages($change, $now);

        return true;
    }

    private function insertDefaultCabStages(ChangeRequest $change, DateTimeImmutable $now): void
    {
        $useCenterLead = $change->serviceCenterId !== null && $change->serviceCenterId > 0;
        $this->workflowRepository->insertApproval(
            changeId:          $change->id,
            stepOrder:         1,
            stepName:          'Teamleiter-Prüfung',
            approverRole:      'teamlead',
            approverId:        null,
            approverSource:    $useCenterLead ? WorkflowApproverSource::SERVICE_CENTER_LEAD->value : WorkflowApproverSource::ROLE->value,
            approverSourceRef: $useCenterLead ? WorkflowApproverSource::SERVICE_CENTER_LEAD->value : 'teamlead',
            deputyUserId:      null,
            status:            ApprovalStatus::PENDING,
            now:               $now
        );

        if (in_array($change->riskLevel, [ChangeRiskLevel::HIGH, ChangeRiskLevel::CRITICAL], true)) {
            $this->workflowRepository->insertApproval(
                changeId:          $change->id,
                stepOrder:         2,
                stepName:          'Change Advisory Board (CAB) Freigabe',
                approverRole:      'approver',
                approverId:        null,
                approverSource:    'role',
                approverSourceRef: 'approver',
                deputyUserId:      null,
                status:            ApprovalStatus::PENDING,
                now:               $now
            );
        }
    }

    /**
     * Entscheidet eine CAB-/Workflow-Genehmigung und steuert den nachgelagerten DAG & die ChangePhase.
     */
    public function decideApproval(DecideChangeApprovalDto $dto): ChangeRequest
    {
        if (!in_array($dto->decision, [ApprovalStatus::APPROVED, ApprovalStatus::REJECTED], true)) {
            throw new ValidationException('Ungültige Genehmigungsentscheidung.');
        }

        $approval = $this->workflowRepository->findApprovalById($dto->approvalId);
        if ($approval === null) {
            throw new NotFoundException("Change-Genehmigung #{$dto->approvalId} wurde nicht gefunden.");
        }
        if ($approval->status !== ApprovalStatus::PENDING) {
            throw new ValidationException('Diese Genehmigung wurde bereits entschieden.');
        }

        $change = $this->changeRepository->findById($approval->changeId);
        if ($change === null) {
            throw new NotFoundException("Change #{$approval->changeId} wurde nicht gefunden.");
        }

        if ($change->requesterId === $dto->actorUserId) {
            throw new AuthorizationException('Selbstfreigabe nicht zulässig: Als Change-Antragsteller kannst du deinen eigenen Change nicht freigeben (4-Augen-Prinzip).');
        }

        $isRegularAuthorized = $this->canUserDecideApprovalRegular($approval, $dto->actorUserId, $dto->actorRoleSlug, $change->requesterId);
        $isOverrideAuthorized = !$isRegularAuthorized && $this->canUserOverrideApproval($approval, $dto->actorUserId, $change);

        if (!$isRegularAuthorized && !$isOverrideAuthorized) {
            throw new AuthorizationException('Du bist für diese Change-Freigabe nicht berechtigt.');
        }

        $isOverride = !$isRegularAuthorized;
        $now = $this->clock->now()->setTimezone($this->utc);
        $comment = $dto->comment !== null && trim($dto->comment) !== '' ? trim($dto->comment) : null;

        if ($isOverride && $comment === null) {
            throw new ValidationException(
                Translator::trans('changes.messages.override_comment_required'),
                ['comment' => Translator::trans('changes.messages.override_comment_required')]
            );
        }

        if ($dto->decision === ApprovalStatus::REJECTED && $comment === null) {
            throw new ValidationException('Bitte gib bei einer Ablehnung eine Begründung an.', ['comment' => 'Begründung erforderlich']);
        }

        $isDeputyDecision = !$isOverride && $approval->approverId !== null && $approval->approverId !== $dto->actorUserId;

        $this->pdo->beginTransaction();
        try {
            $this->workflowRepository->decideApproval(
                approvalId:      $approval->id,
                decision:        $dto->decision,
                comment:         $comment,
                decidedByUserId: $dto->actorUserId,
                now:             $now,
                isOverride:      $isOverride,
            );

            $linkedStep = $this->workflowRepository->findWorkflowStepByLinkedApproval($approval->id);
            if ($linkedStep !== null) {
                $this->workflowRepository->updateWorkflowStepState(
                    stepId:      $linkedStep->id,
                    status:      $dto->decision === ApprovalStatus::APPROVED ? WorkflowStepStatus::COMPLETED : WorkflowStepStatus::FAILED,
                    completedAt: $now
                );
            }

            if ($dto->decision === ApprovalStatus::REJECTED) {
                $this->workflowRepository->abortPendingApprovals($change->id, 'Abgebrochen nach Ablehnung einer Genehmigungsstufe.', $dto->actorUserId, $now);
                $this->workflowRepository->abortWaitingWorkflowSteps($change->id, $now);

                if (!$change->changePhase->isTerminal()) {
                    $this->changeRepository->updatePhaseAndExecution(
                        changeId:             $change->id,
                        phase:                ChangePhase::REJECTED,
                        actualStartAt:        $change->actualStartAt,
                        actualEndAt:          $change->actualEndAt,
                        outcome:              $change->outcome,
                        pirSummary:           $change->pirSummary,
                        pirCompletedByUserId: $change->pirCompletedByUserId,
                        pirCompletedAt:       $change->pirCompletedAt,
                        now:                  $now
                    );
                }
            } else {
                // DAG-Folgeschritte aktivieren
                $this->advanceReadySteps($change, $now);

                // Prüfen, ob noch offene Genehmigungen oder laufende Schritte existieren
                $allApprovals = $this->workflowRepository->findApprovalsByChangeId($change->id);
                $hasPending = false;
                foreach ($allApprovals as $a) {
                    if ($a->status === ApprovalStatus::PENDING) {
                        $hasPending = true;
                        break;
                    }
                }

                if (!$hasPending && in_array($change->changePhase, [ChangePhase::SUBMITTED, ChangePhase::CAB_REVIEW], true)) {
                    $this->changeRepository->updatePhaseAndExecution(
                        changeId:             $change->id,
                        phase:                ChangePhase::SCHEDULED,
                        actualStartAt:        $change->actualStartAt,
                        actualEndAt:          $change->actualEndAt,
                        outcome:              $change->outcome,
                        pirSummary:           $change->pirSummary,
                        pirCompletedByUserId: $change->pirCompletedByUserId,
                        pirCompletedAt:       $change->pirCompletedAt,
                        now:                  $now
                    );
                }
            }

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change_approval',
                    entityId:    $approval->id,
                    action:      $dto->decision === ApprovalStatus::APPROVED ? 'approved' : 'rejected',
                    actorUserId: $dto->actorUserId,
                    oldValues:   ['status' => $approval->status->value],
                    newValues:   [
                        'change_id'     => $change->id,
                        'status'        => $dto->decision->value,
                        'comment'       => $comment,
                        'is_override'   => $isOverride,
                        'decision_mode' => $isOverride ? 'override' : ($isDeputyDecision ? 'deputy' : 'regular'),
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ),
                $now
            );

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $updated = $this->changeRepository->findById($change->id) ?? $change;
        $this->notifyRequesterAboutDecision($updated, $approval, $dto->decision, $comment);

        return $updated;
    }

    public function canUserDecideApproval(
        ChangeApproval $approval,
        int $userId,
        string $roleSlug,
        bool $includeOverride = true,
        ?ChangeRequest $change = null,
    ): bool {
        $requesterId = $change?->requesterId;
        if ($requesterId === null) {
            try {
                $loaded = $this->changeRepository->findById($approval->changeId);
                $requesterId = $loaded?->requesterId;
                $change ??= $loaded;
            } catch (Throwable) {
                $requesterId = null;
            }
        }

        if ($this->canUserDecideApprovalRegular($approval, $userId, $roleSlug, $requesterId)) {
            return true;
        }

        return $includeOverride && $this->canUserOverrideApproval($approval, $userId, $change);
    }

    /**
     * Prüft, ob ein Benutzer regulär (über direkte Zuweisung, Schritt-/persönlichen Stellvertreter
     * oder exakte zugewiesene Rolle – OHNE pauschalen Admin-/Teamlead-/Approver-Override)
     * eine offene Change-Freigabe entscheiden darf (F-079).
     */
    public function canUserDecideApprovalRegular(
        ChangeApproval $approval,
        int $userId,
        string $roleSlug,
        ?int $changeRequesterId = null,
    ): bool {
        if ($userId <= 0 || $approval->status !== ApprovalStatus::PENDING) {
            return false;
        }

        if ($changeRequesterId !== null && $changeRequesterId === $userId) {
            return false;
        }

        return $this->matchesApprovalAudience($approval, $userId, $roleSlug);
    }

    /**
     * Prüft, ob ein Benutzer zum zugewiesenen Genehmiger-Kreis einer Change-Genehmigung gehört
     * (inkl. bereits entschiedener Stufen, für Lesezugriff auf den Change durch direkte Genehmiger/Stellvertreter).
     */
    public function isUserAssignedToApproval(ChangeApproval $approval, int $userId, string $roleSlug): bool
    {
        if ($userId <= 0) {
            return false;
        }
        if ($approval->decidedByUserId !== null && $approval->decidedByUserId === $userId) {
            return true;
        }

        return $this->matchesApprovalAudience($approval, $userId, $roleSlug);
    }

    /**
     * Prüft, ob ein Benutzer eine fremde Change-Genehmigung über das dauerhaft 4AP-geschützte
     * Sonderrecht `approval.override` entscheiden darf (F-079).
     */
    public function canUserOverrideApproval(ChangeApproval $approval, int $userId, ?ChangeRequest $change = null): bool
    {
        if ($userId <= 0 || $approval->status !== ApprovalStatus::PENDING) {
            return false;
        }

        try {
            $change ??= $this->changeRepository->findById($approval->changeId);
        } catch (Throwable) {
            $change = null;
        }

        if ($change !== null && $change->requesterId === $userId) {
            return false;
        }

        try {
            $userRepo = $this->userRepository ?? new UserRepository($this->pdo);
            $actor = $userRepo->findById($userId);
            if ($actor === null || !$actor->isActive || $actor->isAnonymized || $actor->role === UserRole::REVISOR) {
                return false;
            }
            $perms = $userRepo->findPermissionSlugsByRoleId($actor->roleId);
            if (!in_array('approval.override', $perms, true)) {
                return false;
            }
        } catch (Throwable) {
            return false;
        }

        if ($change !== null && $change->serviceCenterId !== null && $change->serviceCenterId > 0) {
            try {
                $scRepo = $this->serviceCenterRepository ?? new ServiceCenterRepository($this->pdo);
                $center = $scRepo->findById($change->serviceCenterId);
                if ($center !== null && $center->isConfidential) {
                    $hasGlobalCenterView = $actor->isSystemAdmin() || in_array('service_center.view_all', $perms, true);
                    if (!$hasGlobalCenterView && !$scRepo->isUserAssignedToCenter($center->id, $userId)) {
                        return false;
                    }
                }
            } catch (Throwable) {
                return false;
            }
        }

        return true;
    }

    private function matchesApprovalAudience(ChangeApproval $approval, int $userId, string $roleSlug): bool
    {
        if ($approval->approverId !== null) {
            if ($approval->approverId === $userId) {
                return true;
            }
            if ($approval->deputyUserId !== null && $approval->deputyUserId === $userId) {
                return true;
            }
            // Persönliche Stellvertretung prüfen (F-039 / F-079)
            $deputyRepo = $this->deputyRepository ?? new UserDeputyRepository($this->pdo);
            try {
                if ($deputyRepo->isDeputyFor($approval->approverId, $userId, $this->clock->now())) {
                    return true;
                }
            } catch (Throwable) {
                // Fallback auf direkte Zuweisung
            }
            return false;
        }

        // Teamleitung des zuständigen Service-Centers (F-095, inkl. aktiver Stellvertreter)
        if ($approval->approverSource === WorkflowApproverSource::SERVICE_CENTER_LEAD->value) {
            return $this->matchesServiceCenterLeadAudience($approval->changeId, $userId, $roleSlug, fallbackToTeamleadRole: true);
        }

        if ($approval->approverRole !== null && $approval->approverRole !== '') {
            if ($approval->approverRole === 'teamlead' && ($approval->approverSource === null || $approval->approverSource === '' || $approval->approverSource === WorkflowApproverSource::ROLE->value)) {
                return $this->matchesServiceCenterLeadAudience($approval->changeId, $userId, $roleSlug, fallbackToTeamleadRole: true);
            }
            if ($approval->approverRole === $roleSlug) {
                // SA-AUD-H01: Rollenbasierte CAB-/ECAB-Genehmigungspools respektieren vertrauliche Service-Center
                return $this->canUserAccessConfidentialChangeForRolePool($approval->changeId, $userId, $roleSlug);
            }
        }

        return false;
    }

    /**
     * Erzwingt die Isolation vertraulicher Service-Center für rollenbasierte Change-Genehmigungspools (SA-AUD-H01).
     */
    private function canUserAccessConfidentialChangeForRolePool(int $changeId, int $userId, string $roleSlug): bool
    {
        try {
            $change = $this->changeRepository->findById($changeId);
            if ($change === null || $change->serviceCenterId === null || $change->serviceCenterId <= 0) {
                return true;
            }
            $scRepo = $this->serviceCenterRepository ?? new ServiceCenterRepository($this->pdo);
            $sc = $scRepo->findById($change->serviceCenterId);
            if ($sc === null || !$sc->isConfidential) {
                return true;
            }
            if (strtolower(trim($roleSlug)) === 'admin') {
                return true;
            }
            $uRepo = $this->userRepository ?? new UserRepository($this->pdo);
            $actor = $uRepo->findById($userId);
            if ($actor !== null && $actor->isActive && !$actor->isAnonymized) {
                if ($actor->isSystemAdmin()) {
                    return true;
                }
                $perms = $uRepo->findPermissionSlugsByRoleId($actor->roleId);
                if (in_array('service_center.view_all', $perms, true)) {
                    return true;
                }
            }
            try {
                if ($scRepo->isUserAssignedToCenter($change->serviceCenterId, $userId)) {
                    return true;
                }
            } catch (Throwable) {
            }
            try {
                foreach ($scRepo->findCentersForUser($userId) as $mc) {
                    if ((int) $mc->id === $change->serviceCenterId) {
                        return true;
                    }
                }
            } catch (Throwable) {
            }
            return false;
        } catch (Throwable) {
            return !(DatabaseConnection::isRealConnection($this->pdo) || $this->serviceCenterRepository !== null);
        }
    }

    /**
     * Prüft, ob ein Benutzer aktiver SC-Lead (oder Stellvertreter) des Change-Service-Centers ist (F-095).
     * Fallback auf globale Rolle `teamlead` greift nur, wenn am Change-Center noch keine SC-Leads gepflegt sind.
     */
    private function matchesServiceCenterLeadAudience(
        int $changeId,
        int $userId,
        string $roleSlug,
        bool $fallbackToTeamleadRole,
    ): bool {
        $isConfidentialCenter = false;
        try {
            $change = $this->changeRepository->findById($changeId);
            if ($change !== null && $change->serviceCenterId !== null && $change->serviceCenterId > 0) {
                $scRepo = $this->serviceCenterRepository ?? new ServiceCenterRepository($this->pdo);
                $sc = $scRepo->findById($change->serviceCenterId);
                if ($sc !== null && $sc->isConfidential) {
                    $isConfidentialCenter = true;
                }
                $uRepo  = $this->userRepository ?? new UserRepository($this->pdo);
                $scope  = $this->scopeService ?? new ServiceCenterScopeService($scRepo, $uRepo);
                $leads  = $scope->resolveActiveCenterLeadUsers($change->serviceCenterId);

                if ($leads !== []) {
                    $deputyRepo = $this->deputyRepository ?? new UserDeputyRepository($this->pdo);
                    $now = $this->clock->now();
                    foreach ($leads as $lead) {
                        if ($lead->id === $userId) {
                            return true;
                        }
                        try {
                            if ($deputyRepo->isDeputyFor($lead->id, $userId, $now)) {
                                return true;
                            }
                        } catch (Throwable) {
                        }
                    }
                    return false;
                }

                // SA-M03: Bei vertraulichen Service-Centern niemals globaler teamlead-Fallback!
                if ($isConfidentialCenter) {
                    return false;
                }
            }
        } catch (Throwable) {
            // SA-M03 / SA-AUD-H05: Fail-Closed bei realem Datenbankfehler in Produktion (inkl. DatabaseConnection-Subklasse)
            if (DatabaseConnection::isRealConnection($this->pdo) || $this->serviceCenterRepository !== null) {
                return false;
            }
        }

        return !$isConfidentialCenter && $fallbackToTeamleadRole && $roleSlug === 'teamlead';
    }

    public function hasUnresolvedApprovals(int $changeId): bool
    {
        $approvals = $this->workflowRepository->findApprovalsByChangeId($changeId);
        foreach ($approvals as $approval) {
            if ($approval->status !== ApprovalStatus::APPROVED) {
                return true;
            }
        }
        return false;
    }

    /**
     * Aktiviert alle wartenden DAG-Schritte, deren Abhängigkeiten (`depends_on`) abgeschlossen sind.
     */
    private function advanceReadySteps(ChangeRequest $change, DateTimeImmutable $now): void
    {
        $steps = $this->workflowRepository->findWorkflowStepsByChangeId($change->id);
        $statusByKey = [];
        foreach ($steps as $s) {
            $statusByKey[$s->stepKey] = $s->status;
        }

        $stepOrder = count($this->workflowRepository->findApprovalsByChangeId($change->id)) + 1;
        $progressed = true;

        while ($progressed) {
            $progressed = false;
            foreach ($steps as $step) {
                if ($step->status !== WorkflowStepStatus::WAITING) {
                    continue;
                }

                $depsSatisfied = true;
                foreach ($step->dependsOn as $depKey) {
                    if (($statusByKey[$depKey] ?? null) !== WorkflowStepStatus::COMPLETED) {
                        $depsSatisfied = false;
                        break;
                    }
                }
                if (!$depsSatisfied) {
                    continue;
                }

                if ($step->stepType === WorkflowStepType::APPROVAL) {
                    $resolved = $this->resolveApproverFromConfig($change, $step->config);
                    $approvalId = $this->workflowRepository->insertApproval(
                        changeId:          $change->id,
                        stepOrder:         $stepOrder++,
                        stepName:          $step->name,
                        approverRole:      $resolved['role'],
                        approverId:        $resolved['user_id'],
                        approverSource:    $resolved['source'],
                        approverSourceRef: $resolved['source_ref'],
                        deputyUserId:      $resolved['deputy_user_id'],
                        status:            ApprovalStatus::PENDING,
                        now:               $now
                    );
                    $this->workflowRepository->updateWorkflowStepState(
                        stepId:           $step->id,
                        status:           WorkflowStepStatus::IN_PROGRESS,
                        linkedEntityType: 'change_approval',
                        linkedEntityId:   $approvalId,
                        startedAt:        $now
                    );
                    $statusByKey[$step->stepKey] = WorkflowStepStatus::IN_PROGRESS;
                } elseif ($step->stepType === WorkflowStepType::SUBTASK) {
                    $subtaskTitle = trim((string) ($step->config['title'] ?? $step->name));
                    $assigneeId = isset($step->config['assigned_user_id']) && (int) $step->config['assigned_user_id'] > 0
                        ? (int) $step->config['assigned_user_id']
                        : $change->assignedUserId;
                    $subtaskId = $this->changeRepository->insertSubtask(
                        changeId:       $change->id,
                        title:          $subtaskTitle,
                        assignedUserId: $assigneeId,
                        sortOrder:      $stepOrder * 10,
                        now:            $now
                    );
                    $this->workflowRepository->updateWorkflowStepState(
                        stepId:           $step->id,
                        status:           WorkflowStepStatus::COMPLETED,
                        linkedEntityType: 'change_subtask',
                        linkedEntityId:   $subtaskId,
                        startedAt:        $now,
                        completedAt:      $now
                    );
                    $statusByKey[$step->stepKey] = WorkflowStepStatus::COMPLETED;
                    $progressed = true;
                } elseif ($step->stepType === WorkflowStepType::WEBHOOK) {
                    if ($this->webhookQueueService !== null) {
                        $eventName = trim((string) ($step->config['event_name'] ?? 'change.workflow_step'));
                        try {
                            $this->webhookQueueService->enqueueEvent($eventName, [
                                'change_id'     => $change->id,
                                'change_number' => $change->changeNumber,
                                'title'         => $change->title,
                                'step_key'      => $step->stepKey,
                                'step_name'     => $step->name,
                            ], $change->serviceCenterId);
                        } catch (Throwable) {
                            // Webhook-Fehler blockieren den Change nicht
                        }
                    }
                    $this->workflowRepository->updateWorkflowStepState(
                        stepId:      $step->id,
                        status:      WorkflowStepStatus::COMPLETED,
                        startedAt:   $now,
                        completedAt: $now
                    );
                    $statusByKey[$step->stepKey] = WorkflowStepStatus::COMPLETED;
                    $progressed = true;
                } else {
                    // Nicht unterstützte / tickethaltige Schritte sauber überspringen, damit der DAG nicht stecken bleibt
                    $this->workflowRepository->updateWorkflowStepState(
                        stepId:      $step->id,
                        status:      WorkflowStepStatus::COMPLETED,
                        startedAt:   $now,
                        completedAt: $now
                    );
                    $statusByKey[$step->stepKey] = WorkflowStepStatus::COMPLETED;
                    $progressed = true;
                }
            }
            $steps = $this->workflowRepository->findWorkflowStepsByChangeId($change->id);
        }
    }

    /**
     * @param array<string, mixed> $config
     * @return array{role: ?string, user_id: ?int, source: string, source_ref: ?string, deputy_user_id: ?int}
     */
    private function resolveApproverFromConfig(ChangeRequest $change, array $config): array
    {
        $source = (string) ($config['approver_source'] ?? 'role');
        $deputyId = isset($config['deputy_user_id']) && (int) $config['deputy_user_id'] > 0
            ? (int) $config['deputy_user_id']
            : null;

        if ($source === 'user' && isset($config['user_id']) && (int) $config['user_id'] > 0) {
            return [
                'role'           => null,
                'user_id'        => (int) $config['user_id'],
                'source'         => 'user',
                'source_ref'     => (string) $config['user_id'],
                'deputy_user_id' => $deputyId,
            ];
        }

        if ($source === 'ci_owner') {
            $assets = $this->changeRepository->findLinkedAssets($change->id);
            foreach ($assets as $asset) {
                if ($asset['owner_user_id'] !== null && $asset['owner_user_id'] > 0) {
                    return [
                        'role'           => null,
                        'user_id'        => $asset['owner_user_id'],
                        'source'         => 'ci_owner',
                        'source_ref'     => (string) $asset['id'],
                        'deputy_user_id' => $deputyId,
                    ];
                }
            }
        }

        if ($source === WorkflowApproverSource::SERVICE_CENTER_LEAD->value) {
            return [
                'role'           => 'teamlead',
                'user_id'        => null,
                'source'         => WorkflowApproverSource::SERVICE_CENTER_LEAD->value,
                'source_ref'     => WorkflowApproverSource::SERVICE_CENTER_LEAD->value,
                'deputy_user_id' => $deputyId,
            ];
        }

        $roleSlug = trim((string) ($config['role_slug'] ?? 'approver'));
        return [
            'role'           => $roleSlug !== '' ? $roleSlug : 'approver',
            'user_id'        => null,
            'source'         => $source,
            'source_ref'     => $roleSlug !== '' ? $roleSlug : 'approver',
            'deputy_user_id' => $deputyId,
        ];
    }

    private function notifyRequesterAboutDecision(
        ChangeRequest $change,
        ChangeApproval $approval,
        ApprovalStatus $decision,
        ?string $comment
    ): void {
        if ($this->smtpQueueService === null || $change->requesterEmail === null) {
            return;
        }
        if ($this->notificationPreferenceService !== null
            && !$this->notificationPreferenceService->shouldSendEmail($change->requesterId, NotificationEvent::CHANGE_DECIDED)
        ) {
            return;
        }

        $decisionLabel = $decision === ApprovalStatus::APPROVED ? 'genehmigt' : 'abgelehnt';
        $subject = "[{$change->changeNumber}] Change-Freigabe {$decisionLabel}: {$change->title}";
        $body = "Hallo " . ($change->requesterName ?? '') . ",\n\n"
            . "die Freigabestufe \"{$approval->stepName}\" für den Change {$change->changeNumber} ({$change->title}) wurde {$decisionLabel}.\n"
            . "Aktuelle Phase: {$change->changePhase->label()}\n";
        if ($comment !== null) {
            $body .= "\nBegründung / Protokollnotiz:\n{$comment}\n";
        }

        try {
            $this->smtpQueueService->enqueue(new EnqueueMailDto(
                ticketId:        null,
                recipientEmail:  $change->requesterEmail,
                recipientName:   $change->requesterName,
                subject:         $subject,
                bodyText:        $body,
                eventName:       NotificationEvent::CHANGE_DECIDED->value,
                messageIdHeader: '<change-' . $change->id . '-dec-' . bin2hex(random_bytes(6)) . '@serviceanker.local>',
                serviceCenterId: $change->serviceCenterId,
            ));
        } catch (Throwable) {
            // Mailfehler dürfen die Transaktion nicht rückwirkend beeinträchtigen
        }
    }
}
