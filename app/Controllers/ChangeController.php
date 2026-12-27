<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\AddChangeCommentDto;
use App\DTOs\AdvanceChangePhaseDto;
use App\DTOs\AuditLogFilterDto;
use App\DTOs\CreateChangeRequestDto;
use App\DTOs\CreateChangeSubtaskDto;
use App\DTOs\DecideChangeApprovalDto;
use App\DTOs\PaginationDto;
use App\DTOs\SendChangeEmailDto;
use App\DTOs\UpdateChangeRequestDto;
use App\Enums\ApprovalStatus;
use App\Enums\ChangeCategory;
use App\Enums\ChangeOutcome;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\EmailRecipientType;
use App\Enums\Impact;
use App\Enums\SystemModule;
use App\Enums\Urgency;
use App\Enums\VulnerabilityItsmTargetType;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\AuditLogRepository;
use App\Repositories\ChangeWorkflowRepository;
use App\Repositories\CiChangeAttributeRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\ProblemLinkRepository;
use App\Repositories\ProblemRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\StatusPageRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Repositories\VulnerabilityCampaignRepository;
use App\Repositories\VulnerabilityFindingRepository;
use App\Services\ChangeEmailService;
use App\Services\ChangeManagementService;
use App\Services\ChangeTemplateService;
use App\Services\ChangeWorkflowService;
use App\Services\ModuleManagementService;
use App\Services\VulnerabilityAccessService;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Eigenständiger Web-Controller für Enterprise Change Management (F-018 / F-071):
 * - Change-Übersicht & KPIs (/changes)
 * - Change-Kalender (/changes/calendar)
 * - Change-Erstellung (/changes/create, POST /changes)
 * - Change-Detailseite (/changes/{id}) inkl. Phasen, CAB/DAG-Workflows, Kommentaren,
 *   Anhängen, Teilaufgaben, bidirektionaler E-Mail-Kommunikation, CMDB/SACM & optionalen Ticket-Links.
 */
final readonly class ChangeController
{
    public function __construct(
        private ChangeManagementService $changeService,
        private ChangeTemplateService $templateService,
        private ChangeWorkflowService $workflowService,
        private ChangeWorkflowRepository $workflowRepository,
        private ChangeEmailService $emailService,
        private CmdbRepository $cmdbRepository,
        private UserRepository $userRepository,
        private AuditLogRepository $auditLogRepository,
        private ModuleManagementService $moduleService,
        private ?StatusPageRepository $statusPageRepository = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?ProblemRepository $problemRepository = null,
        private ?ProblemLinkRepository $problemLinkRepository = null,
        private ?CiChangeAttributeRepository $ciChangeAttributeRepository = null,
        private ?TicketRepository $ticketRepository = null,
    ) {}

    public function index(Request $request): void
    {
        $userId   = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $isRequesterOnly = $this->isRequesterOnly($roleSlug);

        $catRaw    = trim((string) $request->input('category', ''));
        $phaseRaw  = trim((string) $request->input('phase', ''));
        $riskRaw   = trim((string) $request->input('risk', ''));
        $targetRaw = trim((string) $request->input('target', ''));
        $search    = trim((string) $request->input('q', ''));
        $filter    = trim((string) $request->input('filter', ''));

        $selectedCategory   = $catRaw !== '' ? ChangeCategory::tryFrom($catRaw) : null;
        $selectedPhase      = $phaseRaw !== '' ? ChangePhase::tryFrom($phaseRaw) : null;
        $selectedRisk       = $riskRaw !== '' ? ChangeRiskLevel::tryFrom($riskRaw) : null;
        $selectedTargetType = $targetRaw !== '' ? ChangeTargetType::tryFrom($targetRaw) : null;

        $requesterScope = $isRequesterOnly ? $userId : null;
        $allowedScIds   = $this->resolveAllowedServiceCenterIds($userId);

        $pendingApprovals = $this->workflowRepository->findPendingApprovalsForUser(
            $userId,
            $roleSlug,
            false,
            $allowedScIds
        );

        $totalChanges = $this->changeService->countChanges(
            category:                $selectedCategory,
            phase:                   $selectedPhase,
            riskLevel:               $selectedRisk,
            targetType:              $selectedTargetType,
            searchQuery:             $search !== '' ? $search : null,
            requesterId:             $requesterScope,
            allowedServiceCenterIds: $allowedScIds,
            viewerUserId:            $userId,
        );

        $pagination = PaginationDto::fromRequest(
            request:         $request,
            totalItems:      $totalChanges,
            basePath:        '/changes',
            queryParams:     [
                'category' => $catRaw,
                'phase'    => $phaseRaw,
                'risk'     => $riskRaw,
                'target'   => $targetRaw,
                'q'        => $search,
                'filter'   => $filter,
            ],
            autoModeEnabled: $pendingApprovals === [],
            viewportKey:     'changes',
        );

        $changes = $this->changeService->listChanges(
            category:                $selectedCategory,
            phase:                   $selectedPhase,
            riskLevel:               $selectedRisk,
            targetType:              $selectedTargetType,
            searchQuery:             $search !== '' ? $search : null,
            requesterId:             $requesterScope,
            limit:                   $pagination->limit(),
            allowedServiceCenterIds: $allowedScIds,
            viewerUserId:            $userId,
            offset:                  $pagination->offset(),
        );

        View::render('changes/index', [
            'pageTitle'          => Translator::trans('changes.page_titles.index'),
            'changes'            => $changes,
            'totalChanges'       => $totalChanges,
            'pagination'         => $pagination,
            'kpis'               => $this->changeService->getKpis($requesterScope, $allowedScIds, $userId),
            'pendingApprovals'   => $pendingApprovals,
            'isRequesterOnly'    => $isRequesterOnly,
            'activeFilter'       => $filter,
            'selectedCategory'   => $selectedCategory,
            'selectedPhase'      => $selectedPhase,
            'selectedRisk'       => $selectedRisk,
            'selectedTargetType' => $selectedTargetType,
            'searchQuery'        => $search,
        ]);
    }

    public function calendar(Request $request): void
    {
        $userId   = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $requesterScope = $this->isRequesterOnly($roleSlug) ? $userId : null;

        $utc = new DateTimeZone('UTC');
        $monthParam = trim((string) $request->input('month', ''));
        if (!preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
            $monthParam = (new DateTimeImmutable('now', $utc))->format('Y-m');
        }

        $firstOfMonth = new DateTimeImmutable($monthParam . '-01 00:00:00', $utc);
        $lastOfMonth  = $firstOfMonth->modify('last day of this month')->setTime(23, 59, 59);
        $prevMonth    = $firstOfMonth->modify('-1 month')->format('Y-m');
        $nextMonth    = $firstOfMonth->modify('+1 month')->format('Y-m');

        $catRaw   = trim((string) $request->input('category', ''));
        $phaseRaw = trim((string) $request->input('phase', ''));

        $selectedCategory = $catRaw !== '' ? ChangeCategory::tryFrom($catRaw) : null;
        $selectedPhase    = $phaseRaw !== '' ? ChangePhase::tryFrom($phaseRaw) : null;

        $entries = $this->changeService->getCalendarEntries(
            fromUtc:                 $firstOfMonth->modify('-7 days'),
            toUtc:                   $lastOfMonth->modify('+7 days'),
            category:                $selectedCategory,
            phase:                   $selectedPhase,
            requesterId:             $requesterScope,
            allowedServiceCenterIds: $this->resolveAllowedServiceCenterIds($userId),
            viewerUserId:            $userId,
        );

        View::render('changes/calendar', [
            'pageTitle'        => Translator::trans('changes.page_titles.calendar'),
            'entries'          => $entries,
            'currentMonth'     => $monthParam,
            'firstOfMonth'     => $firstOfMonth,
            'lastOfMonth'      => $lastOfMonth,
            'prevMonth'        => $prevMonth,
            'nextMonth'        => $nextMonth,
            'selectedCategory' => $selectedCategory,
            'selectedPhase'    => $selectedPhase,
        ]);
    }

    public function create(Request $request): void
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $isRequesterOnly = $this->isRequesterOnly($roleSlug);

        $selectedTemplateId = (int) $request->input('template_id', 0);
        $changeTemplates    = $this->templateService->listTemplates(onlyActive: true, onlyPublic: $isRequesterOnly);
        $selectedTemplate   = null;

        foreach ($changeTemplates as $tpl) {
            if ($tpl->id === $selectedTemplateId) {
                $selectedTemplate = $tpl;
                break;
            }
        }
        if ($isRequesterOnly && $selectedTemplate === null && $changeTemplates !== []) {
            $selectedTemplate = $changeTemplates[0];
        }

        $userId = (int) Session::get('user_id', 0);
        $allowedScIds = $this->resolveAllowedServiceCenterIds($userId);
        $canViewProblems = !$isRequesterOnly
            && $this->moduleService->isEnabled(SystemModule::PROBLEM_MANAGEMENT)
            && ($roleSlug === 'admin' || Session::isReadOnlyRevisor() || Session::hasPermission('problem.view'));

        $problems = [];
        if ($canViewProblems && $this->problemRepository !== null) {
            foreach ($this->problemRepository->findAll([], 100) as $prob) {
                if ($this->canAccessChangeServiceCenter($prob->serviceCenterId, $userId)) {
                    $problems[] = $prob;
                }
            }
        }
        $prefilledProblemId = (int) $request->input('problem_id', 0);
        $prefilledProblem = null;
        if ($prefilledProblemId > 0 && $canViewProblems && $this->problemRepository !== null) {
            $candidateProblem = $this->problemRepository->findById($prefilledProblemId);
            if ($candidateProblem !== null && $this->canAccessChangeServiceCenter($candidateProblem->serviceCenterId, $userId)) {
                $prefilledProblem = $candidateProblem;
            }
        }

        $prefilledAssetIds = [];
        if ($prefilledProblem !== null && $this->problemLinkRepository !== null) {
            foreach ($this->problemLinkRepository->getLinkedAssets($prefilledProblem->id) as $asset) {
                $prefilledAssetIds[] = $asset->ciItemId;
            }
        }

        $prefilledTicketId = (int) $request->input('ticket_id', 0);
        if ($prefilledTicketId > 0) {
            try {
                $this->assertCanReadTicket($prefilledTicketId, $userId);
            } catch (Throwable) {
                $prefilledTicketId = 0;
            }
        }

        $visibleServiceCenters = $this->serviceCenterRepository?->findAllActive() ?? [];
        if ($allowedScIds !== null) {
            $visibleServiceCenters = array_values(array_filter(
                $visibleServiceCenters,
                static fn($sc): bool => in_array((int) $sc->id, $allowedScIds, true)
            ));
        }

        // SA-M12: CMDB-Assets in /changes/create nur bei cmdb.view (oder eigene Assets) ausgeben
        $canViewCmdbAssets = $this->moduleService->isEnabled(SystemModule::CMDB)
            && ($roleSlug === 'admin' || Session::isReadOnlyRevisor() || Session::hasPermission('cmdb.view') || !$isRequesterOnly);
        $visibleAssets = [];
        if ($canViewCmdbAssets) {
            $visibleAssets = $this->cmdbRepository->findAll();
        } elseif ($this->moduleService->isEnabled(SystemModule::CMDB) && $userId > 0) {
            $visibleAssets = array_values(array_filter(
                $this->cmdbRepository->findAll(),
                static fn($a): bool => $a->ownerId === $userId
            ));
        }

        View::render('changes/create', [
            'pageTitle'          => Translator::trans('changes.page_titles.create'),
            'isRequesterOnly'    => $isRequesterOnly,
            'changeTemplates'    => $changeTemplates,
            'selectedTemplate'   => $selectedTemplate,
            'deploymentTypes'    => $this->changeService->listDeploymentTypes(onlyActive: true),
            'assets'             => $visibleAssets,
            'services'           => $this->moduleService->isEnabled(SystemModule::STATUS_PAGE) ? ($this->statusPageRepository?->findAllServices(publicOnly: $isRequesterOnly) ?? []) : [],
            'problems'           => $problems,
            'prefilledProblemId' => $prefilledProblem !== null ? $prefilledProblem->id : 0,
            'prefilledProblem'   => $prefilledProblem,
            'prefilledAssetIds'  => $prefilledAssetIds,
            'prefilledTicketId'  => $prefilledTicketId > 0 ? $prefilledTicketId : null,
            'knownErrors'        => !$isRequesterOnly ? $this->cmdbRepository->findAllKnownErrors() : [],
            'serviceCenters'     => $visibleServiceCenters,
            'impacts'            => Impact::cases(),
            'urgencies'          => Urgency::cases(),
        ]);
    }

    public function store(Request $request): void
    {
        $userId   = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');

        try {
            $utc = new DateTimeZone('UTC');
            $startRaw = trim((string) $request->input('planned_start_at', ''));
            $endRaw   = trim((string) $request->input('planned_end_at', ''));

            $plannedStart = $startRaw !== ''
                ? (new DateTimeImmutable($startRaw))->setTimezone($utc)
                : (new DateTimeImmutable('+1 hour', $utc));
            $plannedEnd = $endRaw !== ''
                ? (new DateTimeImmutable($endRaw))->setTimezone($utc)
                : $plannedStart->modify('+2 hours');

            $rawCiIds = $request->input('affected_ci_ids', []);
            $ciIds = [];
            if (is_array($rawCiIds)) {
                $ciIds = array_values(array_filter(array_map('intval', $rawCiIds), static fn(int $id): bool => $id > 0));
            } elseif (is_numeric($rawCiIds) && (int) $rawCiIds > 0) {
                $ciIds = [(int) $rawCiIds];
            }

            $templateId = (int) $request->input('template_id', 0);
            $depTypeId  = (int) $request->input('deployment_type_id', 0);
            $serviceId  = (int) $request->input('monitored_service_id', 0);
            $problemId  = (int) $request->input('related_problem_id', 0);
            $keId       = (int) $request->input('related_known_error_id', 0);
            $scId       = (int) $request->input('service_center_id', 0);
            $linkedTid  = (int) $request->input('initial_linked_ticket_id', 0);

            $customFieldsRaw = $request->input('custom_fields', null);
            $customFields = is_array($customFieldsRaw) && $customFieldsRaw !== [] ? $customFieldsRaw : null;

            $uploadedFile = null;
            $rawFile = $request->file('attachment');
            if ($rawFile instanceof \App\DTOs\UploadedFileDto && !$rawFile->isEmptyUpload()) {
                $uploadedFile = $rawFile;
            } elseif (is_array($rawFile) && ($rawFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $uploadedFile = $rawFile;
            }

            $isSystemAdmin = ($roleSlug === 'admin');
            $canPublishMaintenance = $isSystemAdmin
                || Session::hasPermission('change.manage')
                || Session::hasPermission('service_status.manage');
            // SA-H18: Emergency Fast-Track (CAB-Umgehung) erfordert explizit change.approve_emergency, change.manage oder Admin (niemals nur change.edit)
            $canEmergencyFastTrack = $isSystemAdmin
                || Session::hasPermission('change.approve_emergency')
                || Session::hasPermission('change.manage');

            if ($scId > 0 && !$this->canAccessChangeServiceCenter($scId, $userId)) {
                throw new AuthorizationException(Translator::trans('changes.messages.confidential_center_denied'));
            }
            if ($linkedTid > 0) {
                $this->assertCanReadTicket($linkedTid, $userId);
            }
            if ($problemId > 0) {
                if (!$isSystemAdmin && !Session::isReadOnlyRevisor() && !Session::hasPermission('problem.view') && !Session::hasPermission('problem.edit') && !Session::hasPermission('problem.create')) {
                    throw new AuthorizationException(Translator::trans('changes.messages.no_permission'));
                }
                if ($this->problemRepository !== null) {
                    $relatedProblem = $this->problemRepository->findById($problemId);
                    if ($relatedProblem !== null && !$this->canAccessChangeServiceCenter($relatedProblem->serviceCenterId, $userId)) {
                        throw new AuthorizationException(Translator::trans('changes.messages.confidential_center_denied'));
                    }
                }
            }

            $dto = new CreateChangeRequestDto(
                requesterId:              $userId,
                requesterRoleSlug:        $roleSlug,
                title:                    (string) $request->input('title', ''),
                description:              (string) $request->input('description', ''),
                changeCategory:           ChangeCategory::tryFrom((string) $request->input('change_category', 'update')) ?? ChangeCategory::UPDATE,
                targetType:               ChangeTargetType::tryFrom((string) $request->input('target_type', 'cmdb_assets')) ?? ChangeTargetType::CMDB_ASSETS,
                affectedCiIds:            $ciIds,
                deploymentTypeId:         $depTypeId > 0 ? $depTypeId : null,
                riskLevel:                ChangeRiskLevel::tryFrom((string) $request->input('risk_level', 'medium')) ?? ChangeRiskLevel::MEDIUM,
                impact:                   Impact::tryFrom((string) $request->input('impact', 'medium')) ?? Impact::MEDIUM,
                urgency:                  Urgency::tryFrom((string) $request->input('urgency', 'medium')) ?? Urgency::MEDIUM,
                plannedStartAt:           $plannedStart,
                plannedEndAt:             $plannedEnd,
                requiresDowntime:         !empty($request->input('requires_downtime')),
                estimatedDowntimeMinutes: (int) $request->input('estimated_downtime_minutes', 0),
                implementationPlan:       (string) $request->input('implementation_plan', ''),
                rollbackPlan:             (string) $request->input('rollback_plan', ''),
                testPlan:                 (string) $request->input('test_plan', ''),
                communicationPlan:        (string) $request->input('communication_plan', ''),
                isEmergencyFastTrack:     $canEmergencyFastTrack && !empty($request->input('is_emergency_fast_track')),
                emergencyJustification:   (string) $request->input('emergency_justification', ''),
                publishMaintenanceWindow: $canPublishMaintenance && !empty($request->input('publish_maintenance_window')),
                monitoredServiceId:       $serviceId > 0 ? $serviceId : null,
                relatedProblemId:         $problemId > 0 ? $problemId : null,
                relatedKnownErrorId:      $keId > 0 ? $keId : null,
                templateId:               $templateId > 0 ? $templateId : null,
                customFields:             $customFields,
                uploadedFile:             $uploadedFile,
                ipAddress:                $request->ip(),
                userAgent:                $request->userAgent(),
                serviceCenterId:          $scId > 0 ? $scId : null,
                saveAsDraft:              (string) $request->input('submit_action', 'submit') === 'draft',
                initialLinkedTicketId:    $linkedTid > 0 ? $linkedTid : null,
            );

            $change = $this->changeService->createChange($dto);

            // Falls Change aus einem Problem heraus erstellt wurde, Problem verknüpfen
            // (SEC-04 + ARCH-06: vertrauliche SC-Prüfung auf dem Ziel-Problem + atomare Transaktion & Audit-Trail)
            $canLinkProblem = $isSystemAdmin
                || Session::hasPermission('problem.edit')
                || Session::hasPermission('problem.create');
            if ($problemId > 0 && $canLinkProblem && $this->problemRepository !== null) {
                try {
                    $problem = $this->problemRepository->findById($problemId);
                    if ($problem !== null && $this->canAccessChangeServiceCenter($problem->serviceCenterId, $userId)) {
                        $nowUtc = new DateTimeImmutable('now', $utc);
                        $pdo = Database::getConnection();
                        $startedTx = !$pdo->inTransaction();
                        if ($startedTx) {
                            $pdo->beginTransaction();
                        }
                        try {
                            $this->problemRepository->update($problemId, ['change_id' => $change->id], $nowUtc);
                            $this->auditLogRepository->insert(new \App\DTOs\RecordAuditLogDto(
                                actorUserId: $userId > 0 ? $userId : null,
                                entityType:  'problem',
                                entityId:    $problemId,
                                action:      'problem_linked_to_change',
                                oldValues:   ['change_id' => $problem->changeId],
                                newValues:   ['change_id' => $change->id, 'change_number' => $change->changeNumber],
                                ipAddress:   $request->ip(),
                                userAgent:   $request->userAgent(),
                            ), $nowUtc);
                            if ($startedTx && $pdo->inTransaction()) {
                                $pdo->commit();
                            }
                        } catch (Throwable $linkErr) {
                            if ($startedTx && $pdo->inTransaction()) {
                                $pdo->rollBack();
                            }
                            throw $linkErr;
                        }
                    }
                } catch (Throwable) {
                    // Kein Blocker für bereits angelegten Change
                }
            }

            Session::flash('success', Translator::trans('changes.messages.created', ['number' => $change->changeNumber]));
            Response::redirect('/changes/' . $change->id);
        } catch (ValidationException|AuthorizationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/changes/create');
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('changes.messages.create_error', ['message' => $e->getMessage()]));
            Response::redirect('/changes/create');
        }
    }

    public function show(Request $request, string|int $id): void
    {
        $changeId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $isRequesterOnly = $this->isRequesterOnly($roleSlug);

        try {
            $change = $this->changeService->getById($changeId);
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/changes');
            return;
        }

        $approvals = $this->workflowRepository->findApprovalsByChangeId($change->id);
        $isAssignedApproverForChange = false;
        foreach ($approvals as $appr) {
            if ($this->workflowService->isUserAssignedToApproval($appr, $userId, $roleSlug)) {
                $isAssignedApproverForChange = true;
                break;
            }
        }

        $hasGeneralChangeView = !$isRequesterOnly || Session::hasPermission('change.create');
        if (
            !$hasGeneralChangeView
            && $change->requesterId !== $userId
            && !$isAssignedApproverForChange
        ) {
            Response::abort($request, 403, Translator::trans('changes.messages.no_permission_view'));
            return;
        }
        if ($isRequesterOnly && $change->requesterId !== $userId && !$isAssignedApproverForChange) {
            Session::flash('error', Translator::trans('changes.messages.no_permission_view'));
            Response::redirect('/changes');
            return;
        }
        if ($change->requesterId !== $userId && !$isAssignedApproverForChange && !$this->canAccessChangeServiceCenter($change->serviceCenterId, $userId)) {
            Response::abort($request, 403, Translator::trans('changes.messages.confidential_center_denied'));
            return;
        }

        $workflowSteps = $this->workflowRepository->findWorkflowStepsByChangeId($change->id, onlyVisibleToRequester: $isRequesterOnly && !$isAssignedApproverForChange);
        $comments      = $this->changeService->listComments($change->id, includeInternal: !$isRequesterOnly);
        $attachments   = $this->changeService->listAttachments($change->id);
        $subtasks      = $this->changeService->listSubtasks($change->id);
        $linkedAssets  = $this->changeService->listLinkedAssets($change->id);
        $emails        = !$isRequesterOnly ? $this->emailService->listEmailsForChange($change->id) : [];

        $ticketingEnabled = $this->moduleService->isEnabled(SystemModule::TICKETING);
        $linkedTickets = $ticketingEnabled ? $this->changeService->listLinkedTickets($change->id) : [];

        $isCmdbEnabled = $this->moduleService->isEnabled(SystemModule::CMDB);
        $plannedCiAttributes = (!$isRequesterOnly && $isCmdbEnabled && $this->ciChangeAttributeRepository !== null)
            ? $this->ciChangeAttributeRepository->findByChangeId($change->id)
            : [];

        // F-090: Rückverlinkung auf verknüpfte Schwachstellen-Findings & Patch-Kampagnen (fail-closed pro Entity)
        $isVulnEnabled = $this->moduleService->isEnabled(SystemModule::VULNERABILITY_MANAGEMENT);
        $canViewVulnerabilities = !$isRequesterOnly && $isVulnEnabled && (
            $roleSlug === 'admin'
            || Session::isReadOnlyRevisor()
            || Session::hasPermission('vulnerability.view')
            || Session::hasPermission('vulnerability.view_own_assets')
            || Session::hasPermission('vulnerability.view_all')
        );
        $linkedVulnerabilities = [];
        $linkedVulnerabilityCampaigns = [];
        if ($canViewVulnerabilities) {
            try {
                $pdo = Database::getConnection();
                $rawPerms = Session::get('permissions', []);
                $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
                $vulnAccess = new VulnerabilityAccessService(
                    $this->serviceCenterRepository ?? new ServiceCenterRepository($pdo),
                    $this->cmdbRepository
                );
                $allowedVulnSc = $vulnAccess->resolveAllowedServiceCenterIds($userId, $roleSlug, $perms);
                $campRepo = new VulnerabilityCampaignRepository($pdo);
                $findingRepo = new VulnerabilityFindingRepository($pdo);

                $findingIds = $campRepo->findFindingIdsByItsmTarget(VulnerabilityItsmTargetType::CHANGE, $change->id);
                $campIds = $campRepo->findCampaignIdsByLinkedChangeId($change->id);
                foreach ($campIds as $campId) {
                    $camp = $campRepo->findCampaignById($campId);
                    if ($camp === null) {
                        continue;
                    }
                    if ($allowedVulnSc === null || in_array($camp->serviceCenterId, $allowedVulnSc, true)) {
                        $linkedVulnerabilityCampaigns[] = $camp;
                    }
                    foreach ($campRepo->findFindingsByCampaignId($campId) as $cf) {
                        $findingIds[] = $cf->id;
                    }
                }

                foreach (array_values(array_unique($findingIds)) as $fid) {
                    $vf = $findingRepo->findById((int) $fid);
                    if ($vf !== null && $vulnAccess->canViewFinding($vf, $userId, $roleSlug, $perms)) {
                        $linkedVulnerabilities[] = $vf;
                    }
                }
            } catch (Throwable) {
                $linkedVulnerabilities = [];
                $linkedVulnerabilityCampaigns = [];
            }
        }

        $auditLogs = !$isRequesterOnly
            ? $this->auditLogRepository->findByFilter(new AuditLogFilterDto(
                entityType: 'change',
                entityId:   $change->id,
                limit:      50,
            ))
            : [];

        $agents = !$isRequesterOnly ? $this->userRepository->findAssignableStaff() : [];

        $decidableApprovalIds = [];
        $overrideApprovalIds = [];
        foreach ($approvals as $appr) {
            if ($appr->status !== ApprovalStatus::PENDING) {
                continue;
            }
            if ($this->workflowService->canUserDecideApprovalRegular($appr, $userId, $roleSlug, $change->requesterId)) {
                $decidableApprovalIds[] = $appr->id;
            } elseif ($this->workflowService->canUserOverrideApproval($appr, $userId, $change)) {
                $decidableApprovalIds[] = $appr->id;
                $overrideApprovalIds[$appr->id] = true;
            }
        }

        $canEdit = !$isRequesterOnly && !Session::isReadOnlyRevisor() && (Session::hasPermission('change.edit') || Session::hasPermission('change.manage') || $roleSlug === 'admin');
        $canImplement = !$isRequesterOnly && !Session::isReadOnlyRevisor() && (Session::hasPermission('change.implement') || Session::hasPermission('change.manage') || $roleSlug === 'admin');
        $canEditChange = !Session::isReadOnlyRevisor()
            && !$change->isTerminal()
            && ($canEdit || ($change->changePhase === ChangePhase::DRAFT && $change->requesterId === $userId));

        $conflicts = [];
        if (!$change->isTerminal()) {
            try {
                $linkedAssetIds = array_values(array_filter(
                    array_map(static fn(array $a): int => (int) ($a['id'] ?? 0), $linkedAssets),
                    static fn(int $cid): bool => $cid > 0
                ));
                $conflicts = $this->changeService->detectConflicts(
                    plannedStartUtc:         $change->plannedStartAt,
                    plannedEndUtc:           $change->plannedEndAt,
                    affectedCiIds:           $linkedAssetIds,
                    deploymentTypeId:        $change->deploymentTypeId,
                    excludeChangeId:         $change->id,
                    allowedServiceCenterIds: $this->resolveAllowedServiceCenterIds($userId),
                    viewerUserId:            $userId,
                );
            } catch (Throwable) {
                $conflicts = [];
            }
        }

        View::render('changes/show', [
            'pageTitle'            => Translator::trans('changes.page_titles.show', [
                'number' => $change->changeNumber,
                'title'  => $change->title,
            ]),
            'change'               => $change,
            'isRequesterOnly'      => $isRequesterOnly,
            'canEdit'              => $canEdit,
            'canEditChange'        => $canEditChange,
            'canImplement'         => $canImplement,
            'conflicts'            => $conflicts,
            'approvals'            => $approvals,
            'decidableApprovalIds' => $decidableApprovalIds,
            'overrideApprovalIds'  => $overrideApprovalIds,
            'workflowSteps'        => $workflowSteps,
            'comments'             => $comments,
            'attachments'          => $attachments,
            'subtasks'             => $subtasks,
            'linkedAssets'         => $linkedAssets,
            'emails'                       => $emails,
            'ticketingEnabled'             => $ticketingEnabled,
            'linkedTickets'                => $linkedTickets,
            'isCmdbEnabled'                => $isCmdbEnabled,
            'isVulnEnabled'                => $isVulnEnabled,
            'canViewVulnerabilities'       => $canViewVulnerabilities,
            'linkedVulnerabilities'        => $linkedVulnerabilities,
            'linkedVulnerabilityCampaigns' => $linkedVulnerabilityCampaigns,
            'plannedCiAttributes'          => $plannedCiAttributes,
            'auditLogs'            => $auditLogs,
            'agents'               => $agents,
            'outcomes'             => ChangeOutcome::cases(),
        ]);
    }

    public function edit(Request $request, string|int $id): void
    {
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('changes.messages.no_permission'));
            return;
        }

        $changeId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $isRequesterOnly = $this->isRequesterOnly($roleSlug);

        try {
            $change = $this->changeService->getById($changeId);
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/changes');
            return;
        }

        if ($change->isTerminal()) {
            Session::flash('error', Translator::trans('changes.messages.edit_terminal_denied'));
            Response::redirect('/changes/' . $change->id);
            return;
        }

        if (!$this->canEditChangeRecord($change, $userId, $roleSlug)) {
            Response::abort($request, 403, Translator::trans('changes.messages.no_permission'));
            return;
        }

        $allowedScIds = $this->resolveAllowedServiceCenterIds($userId);
        $visibleServiceCenters = $this->serviceCenterRepository?->findAllActive() ?? [];
        if ($allowedScIds !== null) {
            $visibleServiceCenters = array_values(array_filter(
                $visibleServiceCenters,
                static fn($sc): bool => in_array((int) $sc->id, $allowedScIds, true)
            ));
        }

        $linkedAssets = $this->changeService->listLinkedAssets($change->id);
        $linkedAssetIds = array_values(array_filter(
            array_map(static fn(array $a): int => (int) ($a['id'] ?? 0), $linkedAssets),
            static fn(int $cid): bool => $cid > 0
        ));

        View::render('changes/edit', [
            'pageTitle'       => Translator::trans('changes.page_titles.edit', ['number' => $change->changeNumber]),
            'change'          => $change,
            'isRequesterOnly' => $isRequesterOnly,
            'deploymentTypes' => $this->changeService->listDeploymentTypes(onlyActive: true),
            'assets'          => $this->moduleService->isEnabled(SystemModule::CMDB) ? $this->cmdbRepository->findAll() : [],
            'linkedAssetIds'  => $linkedAssetIds,
            'serviceCenters'  => $visibleServiceCenters,
            'impacts'         => Impact::cases(),
            'urgencies'       => Urgency::cases(),
        ]);
    }

    public function update(Request $request, string|int $id): void
    {
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('changes.messages.no_permission'));
            return;
        }

        $changeId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');

        try {
            $change = $this->changeService->getById($changeId);
            if ($change->isTerminal()) {
                throw new ValidationException(Translator::trans('changes.messages.edit_terminal_denied'));
            }
            if (!$this->canEditChangeRecord($change, $userId, $roleSlug)) {
                throw new AuthorizationException(Translator::trans('changes.messages.no_permission'));
            }

            $utc = new DateTimeZone('UTC');
            $startRaw = trim((string) $request->input('planned_start_at', ''));
            $endRaw   = trim((string) $request->input('planned_end_at', ''));

            $plannedStart = $startRaw !== ''
                ? (new DateTimeImmutable($startRaw))->setTimezone($utc)
                : $change->plannedStartAt;
            $plannedEnd = $endRaw !== ''
                ? (new DateTimeImmutable($endRaw))->setTimezone($utc)
                : $change->plannedEndAt;

            $rawCiIds = $request->input('affected_ci_ids', []);
            $ciIds = [];
            if (is_array($rawCiIds)) {
                $ciIds = array_values(array_filter(array_map('intval', $rawCiIds), static fn(int $cid): bool => $cid > 0));
            } elseif (is_numeric($rawCiIds) && (int) $rawCiIds > 0) {
                $ciIds = [(int) $rawCiIds];
            }

            $depTypeId = (int) $request->input('deployment_type_id', 0);
            $scId      = (int) $request->input('service_center_id', 0);
            if ($scId > 0 && !$this->canAccessChangeServiceCenter($scId, $userId)) {
                throw new AuthorizationException(Translator::trans('changes.messages.confidential_center_denied'));
            }

            $targetType = ChangeTargetType::tryFrom((string) $request->input('target_type', $change->targetType->value))
                ?? $change->targetType;

            $dto = new UpdateChangeRequestDto(
                changeId:                 $change->id,
                actorUserId:              $userId,
                title:                    (string) $request->input('title', $change->title),
                description:              (string) $request->input('description', $change->description),
                changeCategory:           ChangeCategory::tryFrom((string) $request->input('change_category', $change->changeCategory->value)) ?? $change->changeCategory,
                targetType:               $targetType,
                affectedCiIds:            $ciIds,
                deploymentTypeId:         $targetType === ChangeTargetType::DEPLOYMENT_TYPE ? ($depTypeId > 0 ? $depTypeId : $change->deploymentTypeId) : null,
                riskLevel:                ChangeRiskLevel::tryFrom((string) $request->input('risk_level', $change->riskLevel->value)) ?? $change->riskLevel,
                impact:                   Impact::tryFrom((string) $request->input('impact', $change->impact->value)) ?? $change->impact,
                urgency:                  Urgency::tryFrom((string) $request->input('urgency', $change->urgency->value)) ?? $change->urgency,
                plannedStartAt:           $plannedStart,
                plannedEndAt:             $plannedEnd,
                requiresDowntime:         !empty($request->input('requires_downtime')),
                estimatedDowntimeMinutes: (int) $request->input('estimated_downtime_minutes', 0),
                implementationPlan:       (string) $request->input('implementation_plan', $change->implementationPlan),
                rollbackPlan:             (string) $request->input('rollback_plan', $change->rollbackPlan),
                testPlan:                 (string) $request->input('test_plan', $change->testPlan ?? ''),
                communicationPlan:        (string) $request->input('communication_plan', $change->communicationPlan ?? ''),
                serviceCenterId:          $scId > 0 ? $scId : $change->serviceCenterId,
                assignedUserId:           $change->assignedUserId,
                ipAddress:                $request->ip(),
                userAgent:                $request->userAgent(),
            );

            $this->changeService->updateChange($dto);

            $submitDraft = $change->changePhase === ChangePhase::DRAFT
                && (string) $request->input('submit_action', 'save') === 'submit';

            if ($submitDraft) {
                $this->changeService->advancePhase(new AdvanceChangePhaseDto(
                    changeId:               $change->id,
                    actorUserId:            $userId,
                    actorRoleSlug:          $roleSlug,
                    targetPhase:            ChangePhase::SUBMITTED,
                    outcome:                null,
                    pirSummary:             null,
                    setCiMaintenanceStatus: false,
                    ipAddress:              $request->ip(),
                    userAgent:              $request->userAgent(),
                ));
                Session::flash('success', Translator::trans('changes.messages.draft_submitted', ['number' => $change->changeNumber]));
            } else {
                Session::flash('success', Translator::trans('changes.messages.updated', ['number' => $change->changeNumber]));
            }

            Response::redirect('/changes/' . $change->id);
        } catch (ValidationException|AuthorizationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/changes/' . $changeId . '/edit');
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/changes/' . $changeId . '/edit');
        }
    }

    public function advancePhase(Request $request, string|int $id): void
    {
        $changeId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'agent');

        $targetPhaseRaw = trim((string) $request->input('target_phase', ''));
        $targetPhase = ChangePhase::tryFrom($targetPhaseRaw);
        if ($targetPhase === null) {
            Session::flash('error', Translator::trans('changes.messages.invalid_target_phase'));
            Response::redirect('/changes/' . $changeId);
            return;
        }

        $outcomeRaw = trim((string) $request->input('outcome', ''));
        $outcome = $outcomeRaw !== '' ? ChangeOutcome::tryFrom($outcomeRaw) : null;

        try {
            $this->assertCanAccessChange($changeId, $userId);
            $this->changeService->advancePhase(new AdvanceChangePhaseDto(
                changeId:               $changeId,
                actorUserId:            $userId,
                actorRoleSlug:          $roleSlug,
                targetPhase:            $targetPhase,
                outcome:                $outcome,
                pirSummary:             (string) $request->input('pir_summary', ''),
                setCiMaintenanceStatus: !empty($request->input('set_ci_maintenance_status', '1')),
                ipAddress:              $request->ip(),
                userAgent:              $request->userAgent(),
            ));
            Session::flash('success', Translator::trans('changes.messages.phase_updated', ['phase' => $targetPhase->label()]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/changes/' . $changeId);
    }

    public function assign(Request $request, string|int $id): void
    {
        $changeId = (int) $id;
        $actorId  = (int) Session::get('user_id', 0);
        $assignee = (int) $request->input('assigned_user_id', 0);

        try {
            $this->assertCanAccessChange($changeId, $actorId);
            $this->changeService->assignChange($changeId, $assignee > 0 ? $assignee : null, $actorId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('changes.messages.assignment_updated'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/changes/' . $changeId);
    }

    public function decideApproval(Request $request, string|int $id): void
    {
        $changeId   = (int) $id;
        $approvalId = (int) $request->input('approval_id', 0);
        $decisionRaw = trim((string) $request->input('decision', ''));
        $decision = ApprovalStatus::tryFrom($decisionRaw);

        if ($decision === null) {
            Session::flash('error', Translator::trans('changes.messages.invalid_approval_decision'));
            Response::redirect('/changes/' . $changeId);
            return;
        }

        try {
            $actorUserId = (int) Session::get('user_id', 0);
            $actorRoleSlug = (string) Session::get('role_slug', 'requester');
            $approval = $this->workflowRepository->findApprovalById($approvalId);
            if ($approval === null || $approval->changeId !== $changeId) {
                throw new NotFoundException(Translator::trans('changes.messages.approval_not_found_for_change'));
            }
            // Direkte Genehmiger / Schritt- oder persönliche Stellvertreter oder berechtigte Mitglieder des Service-Centers
            $isRegularApprover = $this->workflowService->canUserDecideApprovalRegular($approval, $actorUserId, $actorRoleSlug);
            if (!$isRegularApprover) {
                $this->assertCanAccessChange($changeId, $actorUserId);
            }
            $this->workflowService->decideApproval(new DecideChangeApprovalDto(
                approvalId:    $approvalId,
                actorUserId:   $actorUserId,
                actorRoleSlug: $actorRoleSlug,
                decision:      $decision,
                comment:       (string) $request->input('comment', ''),
                ipAddress:     $request->ip(),
                userAgent:     $request->userAgent(),
            ));
            Session::flash(
                'success',
                $decision === ApprovalStatus::APPROVED
                    ? Translator::trans('changes.messages.approval_approved')
                    : Translator::trans('changes.messages.approval_rejected')
            );
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/changes/' . $changeId);
    }

    public function addComment(Request $request, string|int $id): void
    {
        $changeId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $isRequesterOnly = $this->isRequesterOnly($roleSlug);

        try {
            $change = $this->assertCanAccessChange($changeId, $userId, allowRequester: true);
            if ($isRequesterOnly && $change->requesterId !== $userId) {
                throw new AuthorizationException(Translator::trans('changes.messages.no_permission_change'));
            }

            $isInternal = !$isRequesterOnly && !empty($request->input('is_internal'));
            $this->changeService->addComment(new AddChangeCommentDto(
                changeId:   $changeId,
                authorId:   $userId,
                body:       (string) $request->input('body', ''),
                isInternal: $isInternal,
                ipAddress:  $request->ip(),
                userAgent:  $request->userAgent(),
            ));
            Session::flash('success', Translator::trans('changes.messages.comment_saved'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/changes/' . $changeId);
    }

    public function uploadAttachment(Request $request, string|int $id): void
    {
        $changeId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $file     = $request->file('attachment');

        try {
            $change = $this->changeService->getById($changeId);
            if ($this->isRequesterOnly($roleSlug) && $change->requesterId !== $userId) {
                throw new AuthorizationException(Translator::trans('changes.messages.no_permission'));
            }
            if (!$this->canAccessChangeServiceCenter($change->serviceCenterId, $userId)) {
                throw new AuthorizationException(Translator::trans('changes.messages.confidential_center_denied'));
            }
            $isValidDto = $file instanceof \App\DTOs\UploadedFileDto && $file->isValidUpload();
            if (!$isValidDto && !is_array($file)) {
                throw new ValidationException(Translator::trans('changes.messages.attachment_select_required'));
            }
            $this->changeService->uploadAttachment($changeId, $userId, $file, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('changes.messages.attachment_uploaded'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/changes/' . $changeId);
    }

    public function downloadAttachment(Request $request, string|int $id, string|int $attachmentId): void
    {
        $changeId     = (int) $id;
        $attachmentId = (int) $attachmentId;
        $userId       = (int) Session::get('user_id', 0);
        $roleSlug     = (string) Session::get('role_slug', 'requester');

        try {
            $change = $this->changeService->getById($changeId);
            if ($this->isRequesterOnly($roleSlug) && $change->requesterId !== $userId) {
                throw new AuthorizationException(Translator::trans('changes.messages.no_permission'));
            }
            if (!$this->canAccessChangeServiceCenter($change->serviceCenterId, $userId)) {
                throw new AuthorizationException(Translator::trans('changes.messages.confidential_center_denied'));
            }

            $fileData = $this->changeService->getAttachmentForDownload($changeId, $attachmentId);
            $att = $fileData['attachment'];
            $path = $fileData['path'];

            $baseReal = realpath($this->changeService->getAttachmentStorageDir());
            $fileReal = realpath($path);
            if ($baseReal === false || $fileReal === false || !str_starts_with($fileReal, $baseReal . DIRECTORY_SEPARATOR)) {
                throw new AuthorizationException(Translator::trans('changes.messages.invalid_attachment_path'));
            }

            $safeFilename = str_replace(["\r", "\n", '"', '/', '\\'], '', basename($att->originalFilename)) ?: 'download';
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
            header('Content-Length: ' . (string) filesize($fileReal));
            header('X-Content-Type-Options: nosniff');
            header('Content-Security-Policy: sandbox');
            header('Cache-Control: no-store, no-cache, must-revalidate, private');
            readfile($fileReal);
            exit;
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/changes/' . $changeId);
        }
    }

    public function addSubtask(Request $request, string|int $id): void
    {
        $changeId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        $assignee = (int) $request->input('assigned_user_id', 0);

        try {
            $this->assertCanAccessChange($changeId, $userId);
            $this->changeService->addSubtask(
                new CreateChangeSubtaskDto(
                    changeId:       $changeId,
                    title:          (string) $request->input('title', ''),
                    assignedUserId: $assignee > 0 ? $assignee : null,
                ),
                $userId,
                $request->ip(),
                $request->userAgent()
            );
            Session::flash('success', Translator::trans('changes.messages.subtask_added'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/changes/' . $changeId);
    }

    public function toggleSubtask(Request $request, string|int $id, string|int $subtaskId): void
    {
        $changeId  = (int) $id;
        $subtaskId = (int) $subtaskId;
        $userId    = (int) Session::get('user_id', 0);

        try {
            $this->assertCanAccessChange($changeId, $userId);
            $this->changeService->toggleSubtask($changeId, $subtaskId, $userId);
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/changes/' . $changeId);
    }

    public function deleteSubtask(Request $request, string|int $id, string|int $subtaskId): void
    {
        $changeId  = (int) $id;
        $subtaskId = (int) $subtaskId;
        $userId    = (int) Session::get('user_id', 0);

        try {
            $this->assertCanAccessChange($changeId, $userId);
            $this->changeService->deleteSubtask($changeId, $subtaskId, $userId);
            Session::flash('success', Translator::trans('changes.messages.subtask_removed'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/changes/' . $changeId);
    }

    public function sendEmail(Request $request, string|int $id): void
    {
        $changeId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);

        try {
            $this->assertCanAccessChange($changeId, $userId);
            $this->emailService->sendEmail(new SendChangeEmailDto(
                changeId:         $changeId,
                actorUserId:      $userId,
                toEmail:          (string) $request->input('to_email', ''),
                subject:          (string) $request->input('subject', ''),
                bodyText:         (string) $request->input('body_text', ''),
                recipientType:    EmailRecipientType::tryFrom((string) $request->input('recipient_type', 'third_party')) ?? EmailRecipientType::THIRD_PARTY,
                ccEmails:         (string) $request->input('cc_emails', ''),
                inReplyTo:        trim((string) $request->input('in_reply_to', '')) ?: null,
                referencesHeader: trim((string) $request->input('references_header', '')) ?: null,
                addPublicComment: !empty($request->input('add_public_comment', '1')),
                ipAddress:        $request->ip(),
                userAgent:        $request->userAgent(),
            ));
            Session::flash('success', Translator::trans('changes.messages.email_queued'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/changes/' . $changeId);
    }

    public function linkTicket(Request $request, string|int $id): void
    {
        $changeId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);

        if (!$this->moduleService->isEnabled(SystemModule::TICKETING)) {
            Session::flash('error', Translator::trans('changes.messages.ticketing_module_required'));
            Response::redirect('/changes/' . $changeId);
            return;
        }

        $ticketRef = trim((string) $request->input('ticket_ref', ''));
        try {
            $this->assertCanAccessChange($changeId, $userId);
            $ticketId = 0;
            if (ctype_digit($ticketRef)) {
                $ticketId = (int) $ticketRef;
            } elseif ($ticketRef !== '' && $this->ticketRepository !== null) {
                $t = $this->ticketRepository->findByTicketNumber($ticketRef);
                if ($t !== null) {
                    $ticketId = $t->id;
                }
            }
            if ($ticketId <= 0) {
                throw new ValidationException(Translator::trans('changes.messages.invalid_ticket_ref'));
            }
            $this->assertCanReadTicket($ticketId, $userId);
            $this->changeService->linkTicket($changeId, $ticketId, $userId);
            Session::flash('success', Translator::trans('changes.messages.ticket_linked'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/changes/' . $changeId);
    }

    public function unlinkTicket(Request $request, string|int $id): void
    {
        $changeId = (int) $id;
        $ticketId = (int) $request->input('ticket_id', 0);
        $userId   = (int) Session::get('user_id', 0);

        try {
            $this->assertCanAccessChange($changeId, $userId);
            if ($ticketId > 0) {
                // SA-M14: Vertraulichkeit der verknüpften Ticket-Seite auch beim Entknüpfen prüfen
                $this->assertCanReadTicket($ticketId, $userId);
                $this->changeService->unlinkTicket($changeId, $ticketId, $userId);
                Session::flash('success', Translator::trans('changes.messages.ticket_unlinked'));
            }
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/changes/' . $changeId);
    }

    public function redirectLegacyCreate(): void
    {
        Response::redirect('/changes/create');
    }

    private function assertCanAccessChange(int $changeId, int $userId, bool $allowRequester = false): \App\Models\ChangeRequest
    {
        $change = $this->changeService->getById($changeId);
        if ($allowRequester && $change->requesterId === $userId && $userId > 0) {
            return $change;
        }
        if (!$this->canAccessChangeServiceCenter($change->serviceCenterId, $userId)) {
            throw new AuthorizationException(Translator::trans('changes.messages.confidential_center_denied'));
        }
        return $change;
    }

    private function assertCanReadTicket(int $ticketId, int $userId): void
    {
        if ($userId <= 0) {
            throw new AuthorizationException(Translator::trans('changes.messages.no_permission'));
        }
        if ($this->ticketRepository === null) {
            throw new AuthorizationException(Translator::trans('changes.messages.no_permission'));
        }
        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            throw new NotFoundException(Translator::trans('changes.messages.invalid_ticket_ref'));
        }
        if ($ticket->requesterId === $userId) {
            return;
        }
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $hasTicketStaffRead = $roleSlug === 'admin'
            || Session::isReadOnlyRevisor()
            || Session::hasPermission('ticket.view.all')
            || Session::hasPermission('ticket.work');
        if (!$hasTicketStaffRead || !$this->canAccessChangeServiceCenter($ticket->serviceCenterId, $userId)) {
            throw new AuthorizationException(Translator::trans('changes.messages.confidential_center_denied'));
        }
    }

    /**
     * @return list<int>|null
     */
    private function resolveAllowedServiceCenterIds(int $userId): ?array
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if ($roleSlug === 'admin' || Session::isReadOnlyRevisor() || Session::hasPermission('service_center.view_all')) {
            return null;
        }
        if ($this->serviceCenterRepository === null) {
            return [];
        }
        $visible = [];
        foreach ($this->serviceCenterRepository->findAllActive() as $sc) {
            if (!$sc->isConfidential) {
                $visible[(int) $sc->id] = true;
            }
        }
        if ($userId > 0) {
            foreach ($this->serviceCenterRepository->findCentersForUser($userId) as $sc) {
                $visible[(int) $sc->id] = true;
            }
        }
        return array_values(array_map('intval', array_keys($visible)));
    }

    private function canAccessChangeServiceCenter(?int $serviceCenterId, int $userId): bool
    {
        if ($serviceCenterId === null || $serviceCenterId <= 0) {
            return true;
        }
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if ($roleSlug === 'admin' || Session::isReadOnlyRevisor() || Session::hasPermission('service_center.view_all')) {
            return true;
        }
        if ($this->serviceCenterRepository === null) {
            return false;
        }
        $sc = $this->serviceCenterRepository->findById($serviceCenterId);
        if ($sc === null || !$sc->isConfidential) {
            return true;
        }
        return $userId > 0 && $this->serviceCenterRepository->isUserAssignedToCenter($sc->id, $userId);
    }

    private function canEditChangeRecord(\App\Models\ChangeRequest $change, int $userId, string $roleSlug): bool
    {
        if (Session::isReadOnlyRevisor() || $change->isTerminal()) {
            return false;
        }
        $isStaffEditor = !$this->isRequesterOnly($roleSlug)
            && (Session::hasPermission('change.edit') || Session::hasPermission('change.manage') || $roleSlug === 'admin');
        if ($isStaffEditor && $this->canAccessChangeServiceCenter($change->serviceCenterId, $userId)) {
            return true;
        }
        return $change->changePhase === ChangePhase::DRAFT
            && $change->requesterId === $userId
            && $userId > 0
            && Session::hasPermission('change.create');
    }

    private function isRequesterOnly(string $roleSlug): bool
    {
        return $roleSlug !== 'admin'
            && !Session::isReadOnlyRevisor()
            && !Session::hasPermission('change.view')
            && !Session::hasPermission('change.edit')
            && !Session::hasPermission('change.manage');
    }
}
