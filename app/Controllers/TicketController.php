<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\AddTicketCoRequesterDto;
use App\DTOs\AddTicketCollaborationDto;
use App\DTOs\AddTicketCommentDto;
use App\DTOs\ApplyWorkaroundDto;
use App\DTOs\AssignTicketDto;
use App\DTOs\CancelAdhocApprovalDto;
use App\DTOs\ChangePrimaryRequesterDto;
use App\DTOs\ChangeTicketStatusDto;
use App\DTOs\CompleteTicketCollaborationDto;
use App\DTOs\CreateIncidentDto;
use App\DTOs\CreateProblemOrChangeDto;
use App\DTOs\CreateServiceRequestDto;
use App\DTOs\DecideApprovalDto;
use App\DTOs\LinkMasterTicketDto;
use App\DTOs\LinkTicketAssetDto;
use App\DTOs\PaginationDto;
use App\DTOs\ReclassifyAndDeclareMajorDto;
use App\DTOs\ReclassifyAndLinkProblemDto;
use App\DTOs\ReclassifyTicketDto;
use App\DTOs\RemoveTicketCoRequesterDto;
use App\DTOs\RemoveTicketCollaborationDto;
use App\DTOs\RequestAdhocApprovalDto;
use App\DTOs\SendTicketEmailDto;
use App\DTOs\TicketFilterDto;
use App\DTOs\TransferTicketServiceCenterDto;
use App\Enums\ApprovalStatus;
use App\Enums\EmailRecipientType;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketCollaborationTargetType;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Enums\WorkflowApproverSource;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\InvalidStateTransitionException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Services\ApprovalWorkflowService;
use App\Services\CategoryService;
use App\Services\ChangeManagementService;
use App\Services\CmdbService;
use App\Services\IncidentIntakeAreaService;
use App\Services\IncidentIntakeService;
use App\Services\ServiceCenterService;
use App\Services\StatusPageService;
use App\Services\TemplateManagementService;
use App\DTOs\ResolveTicketFollowUpDto;
use App\DTOs\SetTicketFollowUpDto;
use App\Services\TicketAutoCloseService;
use App\Services\TicketFollowUpService;
use App\Services\TicketCollaborationService;
use App\Services\TicketCoRequesterService;
use App\Services\TicketCustomFieldFormatterService;
use App\Services\TicketEmailService;
use App\Services\TicketReclassificationService;
use App\Services\TicketService;
use App\Services\TicketTransferService;
use App\Services\UserUiPreferenceService;
use Throwable;
use ValueError;

/**
 * Web-Controller für das ITIL-Ticketing (Incident Management, Service Request Fulfillment,
 * Change Enablement, Approvals, CMDB-Links, Statusübergänge und Kommentare).
 */
final readonly class TicketController
{
    public function __construct(
        private TicketService $ticketService,
        private ApprovalWorkflowService $approvalService,
        private CmdbService $cmdbService,
        private ?TemplateManagementService $templateService = null,
        private ?ServiceCenterService $serviceCenterService = null,
        private ?TicketTransferService $ticketTransferService = null,
        private ?StatusPageService $statusPageService = null,
        private ?TicketEmailService $ticketEmailService = null,
        private ?\App\Repositories\TicketRepository $ticketRepository = null,
        private ?ChangeManagementService $changeManagementService = null,
        private ?\App\Services\ProblemService $problemService = null,
        private ?\App\Services\MajorIncidentService $majorIncidentService = null,
        private ?\App\Services\CannedResponseService $cannedResponseService = null,
        private ?\App\Services\MacroExecutionService $macroExecutionService = null,
        private ?\App\Repositories\UserRepository $userRepository = null,
        private ?\App\Services\TicketAiAssistantService $ticketAiAssistantService = null,
        private ?UserUiPreferenceService $uiPreferenceService = null,
        private ?TicketCollaborationService $collaborationService = null,
        private ?\App\Repositories\CustomGroupRepository $customGroupRepository = null,
        private ?\App\Repositories\IrmRepository $irmRepository = null,
        private ?\App\Repositories\LdapGroupMappingRepository $ldapGroupMappingRepository = null,
        private ?\App\Repositories\AuditLogRepository $auditLogRepository = null,
        private ?\App\Services\ServiceCenterScopeService $scopeService = null,
        private ?TicketCustomFieldFormatterService $customFieldFormatter = null,
        private ?TicketAutoCloseService $ticketAutoCloseService = null,
        private ?TicketCoRequesterService $coRequesterService = null,
        private ?TicketReclassificationService $reclassificationService = null,
        private ?CategoryService $categoryService = null,
        private ?TicketFollowUpService $ticketFollowUpService = null,
        private ?IncidentIntakeService $incidentIntakeService = null,
        private ?IncidentIntakeAreaService $incidentIntakeAreaService = null,
    ) {}

    public function index(Request $request): void
    {
        $userId     = (int) Session::get('user_id', 0);
        $canViewAll = Session::hasPermission('ticket.view.all');

        $typeRaw     = trim((string) $request->input('type', ''));
        $statusRaw   = trim((string) $request->input('status', ''));
        $priorityRaw = trim((string) $request->input('priority', ''));
        $assigneeRaw = trim((string) $request->input('assignee', ''));

        $statusGroup = null;
        $statusEnum  = null;
        if ($statusRaw === 'open' || $statusRaw === 'pending') {
            $statusGroup = $statusRaw;
        } elseif ($statusRaw !== '') {
            $statusEnum = TicketStatus::tryFrom($statusRaw);
        }

        $onlyUnassigned  = false;
        $assignedAgentId = null;
        $selectedAssigneeFilter = '';
        if ($canViewAll && $assigneeRaw !== '') {
            if ($assigneeRaw === 'unassigned') {
                $onlyUnassigned = true;
                $selectedAssigneeFilter = 'unassigned';
            } elseif ($assigneeRaw === 'me' && $userId > 0) {
                $assignedAgentId = $userId;
                $selectedAssigneeFilter = 'me';
            } elseif (ctype_digit($assigneeRaw) && (int) $assigneeRaw > 0) {
                $assignedAgentId = (int) $assigneeRaw;
                $selectedAssigneeFilter = (string) $assignedAgentId;
            }
        }

        // Zuletzt gewählte Suche merken (Session-Persistence)
        $isReset = $request->input('reset') !== null;
        if ($isReset) {
            Session::remove('ticket_last_quick_search');
        }

        if ($request->has('q')) {
            $searchQuery = trim((string) $request->input('q', ''));
            if ($searchQuery !== '') {
                Session::set('ticket_last_quick_search', $searchQuery);
            } else {
                Session::remove('ticket_last_quick_search');
            }
        } elseif (!$isReset && Session::has('ticket_last_quick_search')) {
            $searchQuery = trim((string) Session::get('ticket_last_quick_search', ''));
        } else {
            $searchQuery = '';
        }

        $selectedCenterId = $request->input('center_id') !== null && is_numeric($request->input('center_id')) && (int) $request->input('center_id') > 0
            ? (int) $request->input('center_id')
            : null;

        $roleSlug = (string) Session::get('role_slug', '');
        $hasGlobalCenterView = Session::hasPermission('service_center.view_all')
            || $roleSlug === 'admin'
            || Session::isReadOnlyRevisor();

        $userCenters = [];
        if ($this->serviceCenterService !== null) {
            $userCenters = $hasGlobalCenterView
                ? $this->serviceCenterService->listActiveCenters()
                : $this->serviceCenterService->getCentersForUser($userId);
        }

        // Zuletzt gewählte Ansicht merken (Activity-Filter Persistence)
        if ($isReset) {
            Session::remove('ticket_last_activity_filter');
        }

        $allowedActivityValues = $canViewAll
            ? ['needs_attention', 'waiting_on_others', 'unread', 'follow_ups']
            : ['needs_attention', 'waiting_on_others', 'unread'];

        if ($request->has('activity')) {
            $activityFilterRaw = trim((string) $request->input('activity', ''));
            if ($activityFilterRaw === 'all') {
                $activityFilterRaw = '';
            }
            if ($activityFilterRaw !== '' && in_array($activityFilterRaw, $allowedActivityValues, true)) {
                Session::set('ticket_last_activity_filter', $activityFilterRaw);
            } else {
                $activityFilterRaw = '';
                Session::remove('ticket_last_activity_filter');
            }
        } elseif (!$isReset && Session::has('ticket_last_activity_filter')) {
            $activityFilterRaw = trim((string) Session::get('ticket_last_activity_filter', ''));
            if ($activityFilterRaw !== '' && !in_array($activityFilterRaw, $allowedActivityValues, true)) {
                $activityFilterRaw = '';
            }
        } else {
            $activityFilterRaw = '';
        }

        $followUpConfig = $this->resolveFollowUpService()->getConfiguration();
        $isFollowUpEnabled = $followUpConfig->enabled;
        if (!$isFollowUpEnabled && $activityFilterRaw === 'follow_ups') {
            $activityFilterRaw = '';
        }

        $followUpScopeRaw = trim((string) $request->input('follow_up_scope', 'mine'));
        $followUpScope = ($canViewAll && $followUpScopeRaw === 'center') ? 'center' : 'mine';
        $hideScheduledFollowUps = $canViewAll && $isFollowUpEnabled && (string) $request->input('hide_scheduled', '0') === '1';

        $involvementRaw = trim((string) $request->input('involvement', ''));
        $involvementFilter = in_array($involvementRaw, ['collaborations', 'pending_approvals', 'co_requested'], true)
            ? $involvementRaw
            : null;
        if ($involvementFilter !== null) {
            $activityFilterRaw = '';
        }

        $sortByRaw    = trim((string) $request->input('sort_by', 'updated_at'));
        $sortOrderRaw = trim((string) $request->input('sort_order', 'desc'));

        // Skalierbare Queue-Paginierung mit adaptivem Auto-Modus als Standard (F-094, F-102)
        $perPageSelection = PaginationDto::resolvePerPageSelection(
            request:         $request,
            defaultPerPage:  50,
            allowedPerPages: PaginationDto::DEFAULT_PER_PAGE_OPTIONS,
            autoModeEnabled: true,
            viewportKey:     'tickets',
        );
        $perPage = $perPageSelection['perPage'];
        $pageRaw = PaginationDto::resolvePage($request);

        $baseFilter = new TicketFilterDto(
            type:                   $typeRaw !== '' ? TicketType::tryFrom($typeRaw) : null,
            status:                 $statusEnum,
            priority:               $priorityRaw !== '' ? Priority::tryFrom($priorityRaw) : null,
            assignedAgentId:        $assignedAgentId,
            searchQuery:            $searchQuery !== '' ? $searchQuery : null,
            limit:                  $perPage,
            serviceCenterId:        $selectedCenterId,
            offset:                 0,
            sortBy:                 $sortByRaw !== '' ? $sortByRaw : 'updated_at',
            sortOrder:              $sortOrderRaw === 'asc' ? 'asc' : 'desc',
            activityFilter:         $activityFilterRaw !== '' ? $activityFilterRaw : null,
            viewerUserId:           $userId > 0 ? $userId : null,
            statusGroup:            $statusGroup,
            onlyUnassigned:         $onlyUnassigned,
            involvementFilter:      $involvementFilter,
            isRequesterPerspective: !$canViewAll,
            hideScheduledFollowUps: $hideScheduledFollowUps,
            followUpScope:          $activityFilterRaw === 'follow_ups' ? $followUpScope : null,
        );

        $totalFilteredCount = $this->ticketService->countTicketsForUser($baseFilter, $userId, $canViewAll, $roleSlug);
        $ticketQueryParams = [];
        if ($selectedCenterId !== null) {
            $ticketQueryParams['center_id'] = (string) $selectedCenterId;
        }
        if ($baseFilter->type !== null) {
            $ticketQueryParams['type'] = $baseFilter->type->value;
        }
        if ($baseFilter->status !== null) {
            $ticketQueryParams['status'] = $baseFilter->status->value;
        } elseif ($baseFilter->statusGroup !== null) {
            $ticketQueryParams['status'] = $baseFilter->statusGroup;
        }
        if ($baseFilter->priority !== null) {
            $ticketQueryParams['priority'] = $baseFilter->priority->value;
        }
        if ($selectedAssigneeFilter !== '') {
            $ticketQueryParams['assignee'] = $selectedAssigneeFilter;
        }
        if ($baseFilter->searchQuery !== null && $baseFilter->searchQuery !== '') {
            $ticketQueryParams['q'] = $baseFilter->searchQuery;
        }
        if ($baseFilter->sortBy !== 'updated_at') {
            $ticketQueryParams['sort_by'] = $baseFilter->sortBy;
            $ticketQueryParams['sort_order'] = $baseFilter->sortOrder;
        } elseif ($baseFilter->sortOrder !== 'desc') {
            $ticketQueryParams['sort_order'] = $baseFilter->sortOrder;
        }
        if ($baseFilter->activityFilter !== null && $baseFilter->activityFilter !== '') {
            $ticketQueryParams['activity'] = $baseFilter->activityFilter;
        }
        if ($baseFilter->involvementFilter !== null && $baseFilter->involvementFilter !== '') {
            $ticketQueryParams['involvement'] = $baseFilter->involvementFilter;
        }
        if ($activityFilterRaw === 'follow_ups' && $followUpScope === 'center') {
            $ticketQueryParams['follow_up_scope'] = 'center';
        }
        if ($hideScheduledFollowUps) {
            $ticketQueryParams['hide_scheduled'] = '1';
        }

        $pagination = PaginationDto::create(
            requestedPage:   $pageRaw,
            perPage:         $perPage,
            totalItems:      $totalFilteredCount,
            basePath:        '/tickets',
            queryParams:     $ticketQueryParams,
            defaultPerPage:  50,
            autoModeEnabled: true,
            isAutoActive:    $perPageSelection['isAutoActive'],
            viewportKey:     'tickets',
        );
        $totalPages  = $pagination->totalPages();
        $currentPage = $pagination->page;
        $offset      = $pagination->offset();

        $filter = new TicketFilterDto(
            type:                   $baseFilter->type,
            status:                 $baseFilter->status,
            priority:               $baseFilter->priority,
            assignedAgentId:        $baseFilter->assignedAgentId,
            searchQuery:            $baseFilter->searchQuery,
            limit:                  $perPage,
            serviceCenterId:        $baseFilter->serviceCenterId,
            offset:                 $offset,
            sortBy:                 $baseFilter->sortBy,
            sortOrder:              $baseFilter->sortOrder,
            activityFilter:         $baseFilter->activityFilter,
            viewerUserId:           $baseFilter->viewerUserId,
            statusGroup:            $baseFilter->statusGroup,
            onlyUnassigned:         $baseFilter->onlyUnassigned,
            involvementFilter:      $baseFilter->involvementFilter,
            isRequesterPerspective: $baseFilter->isRequesterPerspective,
            hideScheduledFollowUps: $baseFilter->hideScheduledFollowUps,
            followUpScope:          $baseFilter->followUpScope,
        );

        $tickets = $this->ticketService->listTicketsForUser($filter, $userId, $canViewAll, $roleSlug);
        $stats   = $this->ticketService->getSummaryStatsForUser($userId, $canViewAll, $selectedCenterId, $roleSlug);
        $involvementIds    = $this->ticketService->getUserInvolvementTicketIds($userId, $roleSlug);
        $involvementCounts = [
            'collaborations'      => count($involvementIds['collaborations']),
            'open_collaborations' => count($involvementIds['open_collaborations']),
            'pending_approvals'   => count($involvementIds['pending_approvals']),
        ];
        $assignableStaff = $canViewAll ? $this->ticketService->listAssignableStaff() : [];
        $canBulkEdit     = $canViewAll && !Session::isReadOnlyRevisor() && Session::hasPermission('ticket.work');

        $followUpCountsMine   = ['due' => 0, 'scheduled' => 0, 'total' => 0];
        $followUpCountsCenter = ['due' => 0, 'scheduled' => 0, 'total' => 0];
        $activeFollowUpsByTicketId = [];
        $followUpPresets = [];
        if ($canViewAll && $isFollowUpEnabled && $userId > 0) {
            try {
                $fuSvc = $this->resolveFollowUpService();
                $allowedScIds = $this->ticketService->getAllowedServiceCenterIdsForUser($userId, true);
                if ($selectedCenterId !== null) {
                    $allowedScIds = $allowedScIds === null
                        ? [$selectedCenterId]
                        : (in_array($selectedCenterId, $allowedScIds, true) ? [$selectedCenterId] : []);
                }
                $followUpCountsMine   = $fuSvc->countActiveByStatusForStaffUser($userId, $allowedScIds, includeAllInCenter: false);
                $followUpCountsCenter = $fuSvc->countActiveByStatusForStaffUser($userId, $allowedScIds, includeAllInCenter: true);
                $ticketIdsOnPage = array_map(static fn($t): int => $t->id, $tickets);
                $activeFollowUpsByTicketId = $fuSvc->getActiveFollowUpsForTickets($ticketIdsOnPage);
                if ($canBulkEdit) {
                    $followUpPresets = $fuSvc->buildPresetsForTicket(null);
                }
            } catch (Throwable) {
            }
        }

        $prefService = $this->uiPreferenceService;
        if ($prefService === null && $this->userRepository !== null) {
            $prefService = new UserUiPreferenceService($this->userRepository);
        }
        $tableContext = [
            'has_multiple_centers' => count($userCenters) > 1,
            'is_requester_view'    => !$canViewAll,
        ];
        $columnDefinitions = $prefService !== null
            ? $prefService->getColumnDefinitions(UserUiPreferenceService::TABLE_TICKETS, $tableContext)
            : [];
        $tablePreferences = $prefService !== null
            ? $prefService->getTablePreferences($userId, UserUiPreferenceService::TABLE_TICKETS, $tableContext)
            : null;

        View::render('tickets/index', [
            'pageTitle'              => $canViewAll
                ? Translator::trans('tickets.page_titles.index_all')
                : Translator::trans('tickets.page_titles.index_own'),
            'tickets'                => $tickets,
            'stats'                  => $stats,
            'filter'                 => $filter,
            'canViewAll'             => $canViewAll,
            'currentUserId'          => $userId,
            'userCenters'            => $userCenters,
            'selectedCenterId'       => $selectedCenterId,
            'assignableStaff'        => $assignableStaff,
            'selectedAssigneeFilter' => $selectedAssigneeFilter,
            'columnDefinitions'      => $columnDefinitions,
            'tablePreferences'       => $tablePreferences,
            'involvementCounts'      => $involvementCounts,
            'involvementTicketIds'   => $involvementIds,
            'totalFilteredCount'     => $totalFilteredCount,
            'currentPage'            => $currentPage,
            'perPage'                => $perPage,
            'totalPages'             => $totalPages,
            'pagination'             => $pagination,
            'canBulkEdit'            => $canBulkEdit,
            'followUpConfig'         => $followUpConfig,
            'isFollowUpEnabled'      => $isFollowUpEnabled,
            'followUpScope'          => $followUpScope,
            'hideScheduledFollowUps' => $hideScheduledFollowUps,
            'followUpCountsMine'     => $followUpCountsMine,
            'followUpCountsCenter'   => $followUpCountsCenter,
            'activeFollowUpsByTicketId' => $activeFollowUpsByTicketId,
            'followUpPresets'        => $followUpPresets,
        ]);
    }

    /**
     * Gebündelte Zuweisungs- oder Statusaktion für mehrere ausgewählte Tickets (F-094).
     * Prüft pro Ticket Service-Center-Zugriff, State-Machine und schreibt jeweils eigene Audit-Log-Einträge.
     */
    public function bulkAction(Request $request): void
    {
        if (Session::isReadOnlyRevisor() || !Session::hasPermission('ticket.work')) {
            Response::abort($request, 403, Translator::trans('tickets.messages.bulk_forbidden'));
            return;
        }

        $userId     = (int) Session::get('user_id', 0);
        $role       = $this->currentUserRole();
        $roleSlug   = (string) Session::get('role_slug', $role->value);
        $canViewAll = Session::hasPermission('ticket.view.all');

        $returnQuery = trim((string) $request->input('return_query', ''));
        $redirectUrl = '/tickets';
        if ($returnQuery !== '') {
            $parsed = [];
            parse_str(ltrim($returnQuery, '?'), $parsed);
            $allowedKeys = ['center_id', 'type', 'status', 'priority', 'assignee', 'q', 'sort_by', 'sort_order', 'activity', 'involvement', 'follow_up_scope', 'hide_scheduled', 'per_page', 'page'];
            $safeParams = [];
            foreach ($allowedKeys as $k) {
                if (isset($parsed[$k]) && is_scalar($parsed[$k]) && (string) $parsed[$k] !== '') {
                    $safeParams[$k] = (string) $parsed[$k];
                }
            }
            if ($safeParams !== []) {
                $redirectUrl = '/tickets?' . http_build_query($safeParams);
            }
        }

        $rawIds = $request->input('ticket_ids', []);
        $ticketIds = [];
        if (is_array($rawIds)) {
            $ticketIds = array_slice(
                array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn(int $v): bool => $v > 0))),
                0,
                100
            );
        }

        if ($ticketIds === []) {
            Session::flash('error', Translator::trans('tickets.messages.bulk_select_required'));
            Response::redirect($redirectUrl);
            return;
        }

        $action = trim((string) $request->input('bulk_action', ''));
        if (!in_array($action, ['assign', 'status', 'follow_up_set', 'follow_up_clear'], true)) {
            Session::flash('error', Translator::trans('tickets.messages.bulk_invalid_action'));
            Response::redirect($redirectUrl);
            return;
        }

        $followUpSvc = $this->resolveFollowUpService();
        $followUpCfg = $followUpSvc->getConfiguration();

        $assignedAgentId = null;
        $targetStatus = null;
        $bulkFollowUpDueAtUtc = null;
        $bulkFollowUpNote = trim((string) $request->input('bulk_follow_up_note', ''));
        $bulkFollowUpAutoResume = $request->has('bulk_follow_up_auto_resume')
            ? !empty($request->input('bulk_follow_up_auto_resume'))
            : $followUpCfg->defaultAutoResume;
        $bulkFollowUpCancelOnReply = $request->has('bulk_follow_up_cancel_on_reply')
            ? !empty($request->input('bulk_follow_up_cancel_on_reply'))
            : $followUpCfg->defaultCancelOnReply;

        if ($action === 'assign') {
            // SA-H19: Massen-Zuweisung erfordert explizit die Berechtigung ticket.assign (analog zur Einzelzuweisung)
            if ((string) Session::get('role_slug', 'requester') !== 'admin' && !Session::hasPermission('ticket.assign')) {
                Response::abort($request, 403, Translator::trans('tickets.messages.bulk_forbidden'));
                return;
            }
            $rawAgentId = trim((string) $request->input('assigned_agent_id', ''));
            $assignedAgentId = ($rawAgentId !== '' && ctype_digit($rawAgentId) && (int) $rawAgentId > 0)
                ? (int) $rawAgentId
                : null;
        } elseif ($action === 'status') {
            $targetStatus = TicketStatus::tryFrom(trim((string) $request->input('target_status', '')));
            // Auflösen/Schließen erzwingt individuelle Lösungsbeschreibung -> im Bulk-Modus strikt gesperrt
            if (
                $targetStatus === null
                || in_array($targetStatus, [TicketStatus::NEW, TicketStatus::RESOLVED, TicketStatus::CLOSED], true)
            ) {
                Session::flash('error', Translator::trans('tickets.messages.bulk_status_not_allowed'));
                Response::redirect($redirectUrl);
                return;
            }
            $rawBulkFuDate = trim((string) $request->input('bulk_follow_up_due_at', ''));
            if ($rawBulkFuDate !== '' && $targetStatus->pausesSla() && $followUpCfg->enabled) {
                try {
                    $bulkFollowUpDueAtUtc = $followUpSvc->parseDueAtInput($rawBulkFuDate);
                } catch (ValidationException $e) {
                    Session::flash('error', $e->getMessage());
                    Response::redirect($redirectUrl);
                    return;
                }
            }
        } elseif ($action === 'follow_up_set') {
            if (!$followUpCfg->enabled) {
                Session::flash('error', Translator::trans('tickets.follow_up.errors.feature_disabled'));
                Response::redirect($redirectUrl);
                return;
            }
            $rawBulkFuDate = trim((string) $request->input('bulk_follow_up_due_at', ''));
            try {
                $bulkFollowUpDueAtUtc = $followUpSvc->parseDueAtInput($rawBulkFuDate);
            } catch (ValidationException $e) {
                Session::flash('error', $e->getMessage());
                Response::redirect($redirectUrl);
                return;
            }
        }

        $processed = 0;
        $skipped   = 0;

        foreach ($ticketIds as $ticketId) {
            try {
                $details = $this->ticketService->getTicketDetailsForUser(
                    ticketId:       $ticketId,
                    viewerUserId:   $userId,
                    viewerRole:     $role,
                    canViewAll:     $canViewAll,
                    viewerRoleSlug: $roleSlug,
                );
                if (empty($details['hasStaffCenterAccess'])) {
                    $skipped++;
                    continue;
                }
                $ticket = $details['ticket'];

                if ($action === 'assign') {
                    $this->ticketService->assignAgent(new AssignTicketDto(
                        ticketId:        $ticket->id,
                        assignedAgentId: $assignedAgentId,
                        expectedVersion: $ticket->version,
                        actorUserId:     $userId,
                        actorRole:       $role,
                        ipAddress:       $request->ip(),
                        userAgent:       $request->userAgent(),
                    ));
                } elseif ($action === 'status') {
                    $this->ticketService->changeStatus(new ChangeTicketStatusDto(
                        ticketId:              $ticket->id,
                        targetStatus:          $targetStatus,
                        expectedVersion:       $ticket->version,
                        actorUserId:           $userId,
                        actorRole:             $role,
                        resolutionSummary:     null,
                        comment:               null,
                        isInternalComment:     true,
                        ipAddress:             $request->ip(),
                        userAgent:             $request->userAgent(),
                        followUpDueAtUtc:      $bulkFollowUpDueAtUtc,
                        followUpNote:          $bulkFollowUpNote !== '' ? $bulkFollowUpNote : null,
                        followUpAutoResume:    $bulkFollowUpAutoResume,
                        followUpCancelOnReply: $bulkFollowUpCancelOnReply,
                    ));
                } elseif ($action === 'follow_up_set' && $bulkFollowUpDueAtUtc !== null) {
                    $followUpSvc->setOrUpdateFollowUp(new SetTicketFollowUpDto(
                        ticketId:        $ticket->id,
                        dueAtUtc:        $bulkFollowUpDueAtUtc,
                        note:            $bulkFollowUpNote !== '' ? $bulkFollowUpNote : null,
                        autoResumeOnDue: $bulkFollowUpAutoResume,
                        cancelOnReply:   $bulkFollowUpCancelOnReply,
                        actorUserId:     $userId,
                        actorRole:       $role,
                        ipAddress:       $request->ip(),
                        userAgent:       $request->userAgent(),
                    ));
                } elseif ($action === 'follow_up_clear') {
                    $followUpSvc->resolveFollowUp(new ResolveTicketFollowUpDto(
                        ticketId:    $ticket->id,
                        asCancelled: true,
                        actorUserId: $userId,
                        actorRole:   $role,
                        ipAddress:   $request->ip(),
                        userAgent:   $request->userAgent(),
                    ));
                }
                $processed++;
            } catch (Throwable) {
                $skipped++;
            }
        }

        if ($processed > 0) {
            Session::flash('success', Translator::trans('tickets.messages.bulk_result', [
                'processed' => $processed,
                'skipped'   => $skipped,
            ]));
        } else {
            Session::flash('error', Translator::trans('tickets.messages.bulk_none_processed'));
        }

        Response::redirect($redirectUrl);
    }

    public function createIncident(Request $request): void
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $isStaff = !Session::isReadOnlyRevisor() && (Session::hasPermission('ticket.work') || in_array($roleSlug, ['agent', 'teamlead', 'admin'], true));

        $templates = $this->templateService !== null
            ? $this->templateService->listActiveTemplates(TicketType::INCIDENT, onlyPublic: !$isStaff)
            : [];

        $allActiveServiceCenters = $this->serviceCenterService !== null
            ? $this->serviceCenterService->listActiveCenters()
            : [];

        $serviceCentersById = [];
        $firstLevelServiceCenters = [];
        foreach ($allActiveServiceCenters as $sc) {
            $serviceCentersById[$sc->id] = $sc;
            if ($sc->isFirstLevel()) {
                $firstLevelServiceCenters[] = $sc;
            }
        }
        // F-127: Endanwender dürfen manuell nur aktive 1st-Level-Service-Center auswählen
        $selectableServiceCenters = $isStaff
            ? $allActiveServiceCenters
            : ($firstLevelServiceCenters !== [] ? $firstLevelServiceCenters : $allActiveServiceCenters);

        $intakeAreas = [];
        try {
            $intakeAreas = $this->resolveIncidentIntakeAreaService()->listActive();
        } catch (Throwable) {
            $intakeAreas = [];
        }

        $currentUserId = (int) Session::get('user_id', 0);
        $rawPerms = Session::get('permissions', []);
        $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
        $activeBanners = $this->statusPageService !== null
            ? $this->statusPageService->getActivePortalBanners(
                false,
                $this->statusPageService->resolveAllowedServiceCenterIdsForUser(
                    $currentUserId,
                    $roleSlug,
                    $perms,
                    Session::isReadOnlyRevisor()
                )
            )
            : [];

        $activeUsers = [];
        if (!Session::isReadOnlyRevisor() && $this->userRepository !== null) {
            try {
                $activeUsers = $this->userRepository->findAllActive();
            } catch (Throwable) {}
        }
        $currentUser = $this->resolveCurrentUserForView($currentUserId, $activeUsers);

        $modService = new \App\Services\ModuleManagementService();
        $isCmdbModuleEnabled = $modService->isEnabled(\App\Enums\SystemModule::CMDB);
        $canViewCmdb = $isCmdbModuleEnabled && ($isStaff || Session::hasPermission('cmdb.view') || $roleSlug === 'admin' || Session::isReadOnlyRevisor());

        // SA-M12 & F-127: CI-Vorbelegung nur über datensparsame Zulässigkeitsprüfung (Anti-IDOR)
        $selectedCi = null;
        $selectableCis = [];
        if ($isCmdbModuleEnabled) {
            try {
                $intakeSvc = $this->resolveIncidentIntakeService();
                $ciIdParam = $request->input('ci_id');
                $assetTagParam = $request->input('asset_tag');
                $candidateCiId = null;
                if ($ciIdParam !== null && is_numeric($ciIdParam) && (int) $ciIdParam > 0) {
                    $candidateCiId = (int) $ciIdParam;
                } elseif ($assetTagParam !== null && trim((string) $assetTagParam) !== '') {
                    $tagCi = $this->cmdbService->getCiByAssetTag(trim((string) $assetTagParam));
                    $candidateCiId = $tagCi?->id;
                }
                if ($candidateCiId !== null) {
                    $selectedCi = $intakeSvc->canUserSelectCi($candidateCiId, $currentUser, $canViewCmdb);
                }
                $selectableCis = $intakeSvc->getSelectableCisForUser($currentUser, $canViewCmdb, $selectedCi);
            } catch (Throwable) {
                $selectableCis = [];
            }
        }

        // Initialen Einstiegsbereich aus Query-Parameter (?area=slug|id) oder vorausgewähltem CI ableiten
        $initialAreaId = null;
        $areaParam = trim((string) ($request->query('area') ?? $request->input('area', '')));
        if ($areaParam !== '' && $intakeAreas !== []) {
            foreach ($intakeAreas as $areaOpt) {
                if ((ctype_digit($areaParam) && (int) $areaParam === $areaOpt->id) || strcasecmp($areaOpt->slug, $areaParam) === 0) {
                    $initialAreaId = $areaOpt->id;
                    break;
                }
            }
        }
        if ($initialAreaId === null && $selectedCi !== null && $intakeAreas !== []) {
            foreach ($intakeAreas as $areaOpt) {
                if (in_array($selectedCi->type->value, $areaOpt->ciTypes, true)) {
                    $initialAreaId = $areaOpt->id;
                    break;
                }
            }
        }

        View::render('tickets/create_incident', [
            'pageTitle'            => Translator::trans('tickets.page_titles.create_incident'),
            'impacts'              => Impact::cases(),
            'urgencies'            => Urgency::cases(),
            'templates'            => $templates,
            'intakeAreas'          => $intakeAreas,
            'initialAreaId'        => $initialAreaId,
            'serviceCenters'       => $selectableServiceCenters,
            'allServiceCentersMap' => $serviceCentersById,
            'activeBanners'        => $activeBanners,
            'selectedCi'           => $selectedCi,
            'selectableCis'        => $selectableCis,
            'activeUsers'          => $activeUsers,
            'isCmdbModuleEnabled'  => $isCmdbModuleEnabled,
            'isStaff'              => $isStaff,
            'currentUserId'        => $currentUserId,
            'currentUser'          => $currentUser,
            'initialTitle'         => (string) ($request->query('title') ?? $request->input('title', '')),
            'initialDescription'   => (string) ($request->query('description') ?? $request->input('description', '')),
        ]);
    }

    public function storeIncident(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }
        $effectiveRequesterId = $this->resolveOnBehalfOfRequesterId($request, $userId);
        $coRequesterUserIds   = $this->parseCoRequesterUserIds($request);

        $userPriority = (string) $request->input('user_priority', '');
        if ($userPriority !== '' && (!$request->has('impact') || $request->input('impact') === '')) {
            $mapped = match ($userPriority) {
                'critical' => [Impact::HIGH, Urgency::CRITICAL],
                'high'     => [Impact::MEDIUM, Urgency::HIGH],
                'medium'   => [Impact::MEDIUM, Urgency::MEDIUM],
                'low'      => [Impact::LOW, Urgency::LOW],
                default    => [Impact::LOW, Urgency::LOW],
            };
            $impact  = $mapped[0];
            $urgency = $mapped[1];
        } else {
            try {
                $impact  = Impact::from((string) $request->input('impact', Impact::LOW->value));
                $urgency = Urgency::from((string) $request->input('urgency', Urgency::LOW->value));
            } catch (ValueError) {
                Session::flash('error', Translator::trans('tickets.messages.invalid_impact_urgency'));
                Response::redirect('/tickets/create-incident');
                return;
            }
        }

        $serviceCenterId = $request->input('service_center_id') !== null && is_numeric($request->input('service_center_id')) && (int) $request->input('service_center_id') > 0
            ? (int) $request->input('service_center_id')
            : null;

        $ciId = $request->input('ci_id') !== null && is_numeric($request->input('ci_id')) && (int) $request->input('ci_id') > 0
            ? (int) $request->input('ci_id')
            : null;

        $templateIdRaw = $request->input('template_id') ?? $request->input('catalog_item_id');
        $catalogItemId = ($templateIdRaw !== null && is_numeric($templateIdRaw) && (int) $templateIdRaw > 0)
            ? (int) $templateIdRaw
            : null;

        $intakeAreaRaw = $request->input('intake_area_id');
        $intakeAreaId = ($intakeAreaRaw !== null && is_numeric($intakeAreaRaw) && (int) $intakeAreaRaw > 0)
            ? (int) $intakeAreaRaw
            : null;

        $dto = new CreateIncidentDto(
            title:              (string) $request->input('title', ''),
            description:        (string) $request->input('description', ''),
            category:           trim((string) $request->input('category', '')),
            impact:             $impact,
            urgency:            $urgency,
            requesterId:        $effectiveRequesterId,
            attachment:         $request->file('attachment'),
            ipAddress:          $request->ip(),
            userAgent:          $request->userAgent(),
            serviceCenterId:    $serviceCenterId,
            createdByUserId:    $userId,
            coRequesterUserIds: $coRequesterUserIds,
            ciId:                         $ciId,
            catalogItemId:                $catalogItemId,
            intakeAreaId:                 $intakeAreaId,
            captureIntakeSnapshot:        true,
            requireExplicitServiceCenter: true,
        );

        try {
            // F-127: TicketService::createIncident() prüft Routing (CI > Vorlage > Manuell),
            // validiert ciId fail-closed gegen IDOR und verknüpft das CI atomar in derselben Transaktion.
            $ticket = $this->ticketService->createIncident($dto);

            Session::flash(
                'success',
                Translator::trans('tickets.messages.incident_created', [
                    'number'   => $ticket->ticketNumber,
                    'priority' => $ticket->priority->label(),
                ])
            );
            Response::redirect('/tickets/' . $ticket->id);
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/tickets/create-incident');
        }
    }

    public function createRequest(Request $request): void
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $isStaff = !Session::isReadOnlyRevisor() && (Session::hasPermission('ticket.work') || in_array($roleSlug, ['agent', 'teamlead', 'admin'], true));

        $catalogItems = $this->templateService !== null
            ? $this->templateService->listActiveTemplates(TicketType::SERVICE_REQUEST, onlyPublic: !$isStaff)
            : $this->ticketService->listActiveCatalogItems();

        $catalogItemIdParam = $request->input('catalog_item_id') ?? $request->input('template_id');
        $selectedCatalogId = ($catalogItemIdParam !== null && is_numeric($catalogItemIdParam) && (int) $catalogItemIdParam > 0)
            ? (int) $catalogItemIdParam
            : null;

        $activeItem = null;
        if ($selectedCatalogId !== null) {
            foreach ($catalogItems as $item) {
                if ($item->id === $selectedCatalogId) {
                    $activeItem = $item;
                    break;
                }
            }
            if ($activeItem === null) {
                $selectedCatalogId = null;
            }
        }

        $activeServiceCenters = $this->serviceCenterService !== null
            ? $this->serviceCenterService->listActiveCenters()
            : [];

        // Eindeutige Kategorien für Filterung im Katalog
        $categories = [];
        foreach ($catalogItems as $item) {
            if ($item->category !== '' && !in_array($item->category, $categories, true)) {
                $categories[] = $item->category;
            }
        }
        sort($categories);

        $searchQuery = trim((string) $request->input('q', ''));
        $selectedCategory = trim((string) $request->input('category', ''));

        $currentUserId = (int) Session::get('user_id', 0);
        $activeUsers = [];
        if (!Session::isReadOnlyRevisor() && $this->userRepository !== null) {
            try {
                $activeUsers = $this->userRepository->findAllActive();
            } catch (Throwable) {}
        }
        $currentUser = $this->resolveCurrentUserForView($currentUserId, $activeUsers);

        $allowOnBehalfForEndUser = $isStaff;
        $allowCoRequestersForEndUser = $isStaff;
        if (!$isStaff && $activeItem !== null) {
            $targetCenterId = $activeItem->defaultServiceCenterId;
            $centerAllows = true;
            foreach ($activeServiceCenters as $sc) {
                if ($targetCenterId !== null && $sc->id === $targetCenterId) {
                    $centerAllows = $sc->allowRequesterCoRequesters;
                    break;
                }
            }
            $allowOnBehalfForEndUser = $centerAllows && $activeItem->allowOnBehalfOf;
            $allowCoRequestersForEndUser = $centerAllows && $activeItem->allowCoRequesters;
        }

        View::render('tickets/create_request', [
            'pageTitle'                   => $activeItem !== null
                ? Translator::trans('tickets.page_titles.create_request_item', ['name' => $activeItem->name])
                : Translator::trans('tickets.page_titles.create_request_catalog'),
            'catalogItems'                => $catalogItems,
            'selectedCatalogId'           => $selectedCatalogId,
            'activeItem'                  => $activeItem,
            'urgencies'                   => Urgency::cases(),
            'serviceCenters'              => $activeServiceCenters,
            'categories'                  => $categories,
            'searchQuery'                 => $searchQuery,
            'selectedCategory'            => $selectedCategory,
            'activeUsers'                 => $activeUsers,
            'isStaff'                     => $isStaff,
            'allowOnBehalfForEndUser'     => $allowOnBehalfForEndUser,
            'allowCoRequestersForEndUser' => $allowCoRequestersForEndUser,
            'currentUserId'               => $currentUserId,
            'currentUser'                 => $currentUser,
        ]);
    }

    public function storeRequest(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }
        $effectiveRequesterId = $this->resolveOnBehalfOfRequesterId($request, $userId);
        $coRequesterUserIds   = $this->parseCoRequesterUserIds($request);
        $catalogItemId        = (int) $request->input('catalog_item_id', 0);

        try {
            $urgency = Urgency::from((string) $request->input('urgency', Urgency::MEDIUM->value));
        } catch (ValueError) {
            Session::flash('error', Translator::trans('tickets.messages.invalid_urgency'));
            Response::redirect('/tickets/create-request?catalog_item_id=' . $catalogItemId);
        }

        $rawCustomFields = $request->input('custom_fields', []);
        $customFields = is_array($rawCustomFields) ? $rawCustomFields : [];

        $serviceCenterId = $request->input('service_center_id') !== null && is_numeric($request->input('service_center_id')) && (int) $request->input('service_center_id') > 0
            ? (int) $request->input('service_center_id')
            : null;

        $dto = new CreateServiceRequestDto(
            catalogItemId:      $catalogItemId,
            title:              (string) $request->input('title', ''),
            description:        (string) $request->input('description', ''),
            urgency:            $urgency,
            customFields:       $customFields,
            requesterId:        $effectiveRequesterId,
            attachment:         $request->file('attachment'),
            ipAddress:          $request->ip(),
            userAgent:          $request->userAgent(),
            serviceCenterId:    $serviceCenterId,
            createdByUserId:    $userId,
            coRequesterUserIds: $coRequesterUserIds,
        );

        try {
            $ticket = $this->ticketService->createServiceRequest($dto);
            Session::flash(
                'success',
                Translator::trans('tickets.messages.request_created', ['number' => $ticket->ticketNumber])
            );
            Response::redirect('/tickets/' . $ticket->id);
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/tickets/create-request?catalog_item_id=' . $catalogItemId);
        }
    }

    public function show(Request $request, string $id): void
    {
        $ticketId   = (int) $id;
        $userId     = (int) Session::get('user_id', 0);
        $role       = $this->currentUserRole();
        $roleSlug   = (string) Session::get('role_slug', $role->value);
        $canViewAll = Session::hasPermission('ticket.view.all');

        try {
            $details = $this->ticketService->getTicketDetailsForUser($ticketId, $userId, $role, $canViewAll, $roleSlug);
            if ($userId > 0) {
                try {
                    $this->ticketService->markTicketRead($ticketId, $userId);
                } catch (Throwable) {
                    // Lesebestätigung darf Ticket-Anzeige nicht blockieren
                }
            }
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        }

        $ticket               = $details['ticket'];
        $hasStaffCenterAccess = (bool) ($details['hasStaffCenterAccess'] ?? $role->isStaff());
        $isActiveCollaborator = (bool) ($details['isActiveCollaborator'] ?? false);
        $isActiveApprover     = (bool) ($details['isActiveApprover'] ?? false);
        $ticketIsOpen         = $ticket->status !== TicketStatus::CLOSED;

        $assignableStaff = [];
        if ($role->isStaff()) {
            try {
                $assignableStaff = $this->ticketService->listAssignableStaff();
            } catch (Throwable) {}
        }

        $approvals = [];
        try {
            $approvals = $this->approvalService->getApprovalsForTicket($ticketId);
        } catch (Throwable) {}

        $linkedAssets = [];
        $availableCis = [];
        try {
            $linkedAssets = $this->cmdbService->getAssetsForTicket($ticketId);
            if ($hasStaffCenterAccess && !Session::isReadOnlyRevisor() && (new \App\Services\ModuleManagementService())->isEnabled(\App\Enums\SystemModule::CMDB)) {
                $availableCis = $this->cmdbService->getAllCis();
            }
        } catch (Throwable) {}

        $activeServiceCenters = [];
        if ($this->serviceCenterService !== null) {
            try {
                $activeServiceCenters = $this->serviceCenterService->listActiveCenters();
            } catch (Throwable) {}
        }

        $linkedBroadcasts = [];
        $activeBroadcasts = [];
        if ($this->statusPageService !== null) {
            try {
                $showRoleSlug = (string) Session::get('role_slug', 'requester');
                $showRawPerms = Session::get('permissions', []);
                $showPerms = is_array($showRawPerms) ? array_values(array_map('strval', $showRawPerms)) : [];
                $allowedBroadcastScIds = $this->statusPageService->resolveAllowedServiceCenterIdsForUser(
                    $userId,
                    $showRoleSlug,
                    $showPerms,
                    Session::isReadOnlyRevisor()
                );
                $linkedBroadcasts = $this->statusPageService->getBroadcastsForTicket($ticketId);
                $activeBroadcasts = $this->statusPageService->getAllBroadcasts(
                    activeOnly: true,
                    allowedServiceCenterIds: $allowedBroadcastScIds
                );
            } catch (Throwable) {}
        }

        $senderContext = null;
        $threadEmails = [];
        if ($this->ticketEmailService !== null) {
            try {
                $senderContext = $this->ticketEmailService->resolveSenderContext($details['ticket']);
                $threadEmails  = $this->ticketEmailService->getThreadForTicket($ticketId);
            } catch (Throwable) {}
        }
        $initialInboundEmail = null;
        $emailsByCommentId = [];
        foreach ($threadEmails as $te) {
            if ($te->commentId !== null) {
                $emailsByCommentId[$te->commentId] = $te;
            } elseif ($te->direction->isInbound() && $initialInboundEmail === null) {
                $initialInboundEmail = $te;
            }
        }

        $workflowSteps = [];
        $isWorkflowBlocked = false;
        $childTickets = [];
        try {
            $workflowSteps = $this->approvalService->getWorkflowStepsForTicket($ticketId);
            $isWorkflowBlocked = $this->approvalService->isWorkflowBlockedOrAborted($ticketId);
            if ($this->ticketRepository !== null) {
                foreach ($workflowSteps as $ws) {
                    if ($ws->stepType === \App\Enums\WorkflowStepType::SUB_REQUEST && $ws->linkedEntityId !== null) {
                        $cTick = $this->ticketRepository->findById($ws->linkedEntityId);
                        if ($cTick !== null) {
                            $childTickets[$ws->linkedEntityId] = $cTick;
                        }
                    }
                }
            }
        } catch (Throwable) {}

        $changeDetail = null;

        $linkedProblem = null;
        if ($this->problemService !== null) {
            try {
                $linkedProblem = $this->problemService->getLinkedProblemForIncident($ticketId);
            } catch (Throwable) {}
        }

        $majorIncident = null;
        if ($this->majorIncidentService !== null) {
            try {
                $majorIncident = $this->majorIncidentService->findByTicketId($ticketId);
            } catch (Throwable) {}
        }

        $cannedResponsesPayload = [];
        $availableMacros = [];
        $isCannedMacrosEnabled = $this->cannedResponseService !== null
            ? $this->cannedResponseService->isModuleEnabled()
            : ($this->macroExecutionService !== null
                ? $this->macroExecutionService->isModuleEnabled()
                : (new \App\Services\ModuleManagementService())->isEnabled(\App\Enums\SystemModule::CANNED_RESPONSES_MACROS));

        if ($role->isStaff() && $isCannedMacrosEnabled) {
            try {
                $viewerUser = ($userId > 0 && $this->userRepository !== null) ? $this->userRepository->findById($userId) : null;
                if ($this->cannedResponseService !== null) {
                    $rawCanned = $this->cannedResponseService->listActiveForServiceCenter($details['ticket']->serviceCenterId);
                    foreach ($rawCanned as $cr) {
                        $interpolated = $this->cannedResponseService->interpolate($cr->content, $details['ticket'], $viewerUser);
                        $cannedResponsesPayload[] = $cr->toArray($interpolated);
                    }
                }
                if ($this->macroExecutionService !== null) {
                    $availableMacros = $this->macroExecutionService->listActiveForServiceCenter($details['ticket']->serviceCenterId);
                }
            } catch (Throwable) {
                $cannedResponsesPayload = [];
                $availableMacros = [];
            }
        }

        $decidableApprovalIds = [];
        $regularDecidableApprovalIds = [];
        $overrideApprovalIds = [];
        $currentUserRoleSlug = (string) Session::get('role_slug', 'requester');
        foreach ($approvals as $appr) {
            if ($appr->status !== ApprovalStatus::PENDING) {
                continue;
            }
            if ($this->approvalService->canUserDecideApprovalRegular($appr, $userId, $currentUserRoleSlug)) {
                $decidableApprovalIds[$appr->id] = true;
                $regularDecidableApprovalIds[$appr->id] = true;
            } elseif ($this->approvalService->canUserOverrideApproval($appr, $userId)) {
                $decidableApprovalIds[$appr->id] = true;
                $overrideApprovalIds[$appr->id] = true;
            }
        }

        // F-077: Ticket-Beteiligungen, Ad-hoc-Genehmigungs-Kontext & Vertraulichkeits-Flag
        $collaborations = [];
        $myOpenCollaborations = [];
        if ($this->collaborationService !== null) {
            try {
                $collaborations = $this->collaborationService->listForTicket($ticketId, includeRemoved: true);
                $myOpenCollaborations = $this->collaborationService->findOpenCollaborationsForUserOnTicket(
                    $ticketId,
                    $userId,
                    $details['ticket']->requesterId
                );
            } catch (Throwable) {
            }
        }

        $isSystemAdmin = ((string) Session::get('role_slug', 'requester') === 'admin');
        $canCollaborate = $hasStaffCenterAccess
            && !$role->isReadOnly()
            && $ticketIsOpen
            && ($isSystemAdmin || Session::hasPermission('ticket.collaborate'));
        $canRequestApproval = $hasStaffCenterAccess
            && !$role->isReadOnly()
            && $ticketIsOpen
            && ($isSystemAdmin || Session::hasPermission('ticket.approval.request'));

        $isConfidentialCenter = false;
        if ($this->serviceCenterService !== null) {
            try {
                $ticketSc = $this->serviceCenterService->getCenterById($details['ticket']->serviceCenterId);
                $isConfidentialCenter = $ticketSc->isConfidential;
            } catch (Throwable) {
            }
        }

        $followUpConfig   = $this->resolveFollowUpService()->getConfiguration();
        $canViewFollowUp  = $followUpConfig->enabled && ($hasStaffCenterAccess || $role->isReadOnly());
        $canManageFollowUp = $followUpConfig->enabled
            && $hasStaffCenterAccess
            && !$role->isReadOnly()
            && $ticket->status->isOpen()
            && ($isSystemAdmin || Session::hasPermission('ticket.work'));
        $activeFollowUp  = null;
        $followUpHistory = [];
        $followUpPresets = [];
        if ($canViewFollowUp) {
            try {
                $fuSvc           = $this->resolveFollowUpService();
                $activeFollowUp  = $fuSvc->getActiveFollowUpForTicket($ticketId);
                $followUpHistory = $fuSvc->getHistoryForTicket($ticketId, 15);
                if ($canManageFollowUp) {
                    $followUpPresets = $fuSvc->buildPresetsForTicket($ticket);
                }
            } catch (Throwable) {
            }
        }

        $allActiveUsers = [];
        $activeCustomGroups = [];
        $activeOrgPositions = [];
        $ldapGroupNames = [];
        $requesterSupervisorPreview = null;

        $coRequesters = $details['coRequesters'] ?? [];
        $canManageCoRequesters = !empty($details['canManageCoRequesters']);
        $canChangePrimaryRequester = !empty($details['canChangePrimaryRequester']);

        if ($canCollaborate || $canRequestApproval || $canManageCoRequesters || $canChangePrimaryRequester) {
            if ($this->userRepository !== null) {
                try {
                    $allActiveUsers = $this->userRepository->findAllActive();
                } catch (Throwable) {
                }
            }
        }

        if ($canCollaborate || $canRequestApproval) {
            if ($this->customGroupRepository !== null) {
                try {
                    $activeCustomGroups = $this->customGroupRepository->findAll(onlyActive: true);
                } catch (Throwable) {
                }
            }
            if ($this->irmRepository !== null) {
                try {
                    $activeOrgPositions = $this->irmRepository->findAllPositions(onlyActive: true);
                } catch (Throwable) {
                }
            }
            if ($this->ldapGroupMappingRepository !== null) {
                try {
                    $names = [];
                    foreach ($this->ldapGroupMappingRepository->findAll() as $m) {
                        if (trim($m->groupName) !== '') {
                            $names[trim($m->groupName)] = true;
                        }
                    }
                    $ldapGroupNames = array_keys($names);
                    sort($ldapGroupNames);
                } catch (Throwable) {
                }
            }
            if ($canRequestApproval) {
                $requesterSupervisorPreview = $this->approvalService->resolveRequesterSupervisorPreview($details['ticket']->requesterId);
            }
        }

        $hasPendingApprovals = false;
        foreach ($approvals as $appr) {
            if ($appr->status === ApprovalStatus::PENDING) {
                $hasPendingApprovals = true;
                break;
            }
        }

        $aiAvailability = [
            'allowed'  => false,
            'summary'  => false,
            'reply'    => false,
            'triage'   => false,
            'kb_draft' => false,
        ];
        if ($role->isStaff() && $this->ticketAiAssistantService !== null) {
            try {
                $aiAvailability = $this->ticketAiAssistantService->getUiAvailabilityForTicket($ticketId);
            } catch (Throwable) {
                // Graceful Degradation: Bei Fehler bleiben KI-Buttons ausgeblendet
            }
        }

        $canViewAuditTrail = Session::isReadOnlyRevisor()
            || $isSystemAdmin
            || Session::hasPermission('audit.view');
        $ticketAuditLogs = [];
        if ($canViewAuditTrail) {
            try {
                $auditRepo = $this->auditLogRepository ?? new \App\Repositories\AuditLogRepository(\App\Core\Database::getConnection());
                $ticketAuditLogs = $auditRepo->findByFilter(new \App\DTOs\AuditLogFilterDto(
                    entityType: 'ticket',
                    entityId:   $ticket->id,
                    limit:      50,
                ));
            } catch (Throwable) {
                $ticketAuditLogs = [];
            }
        }

        $currentRoleSlug = (string) Session::get('role_slug', $role->value);
        $canLeadTicketCenter = ($currentRoleSlug === 'admin')
            || (
                !Session::isReadOnlyRevisor()
                && $this->scopeService !== null
                && $this->scopeService->canLeadCenter($userId, $currentRoleSlug, $ticket->serviceCenterId, false)
            );

        $formattedCustomFields = null;
        if ($ticket->customFields !== null && $ticket->customFields !== []) {
            try {
                $formatter = $this->customFieldFormatter ?? new TicketCustomFieldFormatterService(
                    cmdbRepository: null,
                    irmRepository:  $this->irmRepository,
                    userRepository: $this->userRepository,
                );
                $formattedCustomFields = $formatter->formatForTicket(
                    ticket:       $ticket,
                    catalogItem:  $details['catalogItem'],
                    linkedAssets: $linkedAssets,
                );
            } catch (Throwable) {
                $formattedCustomFields = null;
            }
        }

        // F-117: Historische Ticketnummern-Aliase, Umklassifizierungs-Eignung & verknüpfte Changes
        $ticketAliases = [];
        $reclassificationEligibility = null;
        if ($this->reclassificationService !== null) {
            try {
                $ticketAliases = $this->reclassificationService->listAliasesForTicket($ticketId);
                $reclassificationEligibility = $this->reclassificationService->evaluateEligibility($ticket);
            } catch (Throwable) {
                $ticketAliases = [];
                $reclassificationEligibility = null;
            }
        }

        $canReclassifyPermission = $hasStaffCenterAccess
            && !$role->isReadOnly()
            && ($isSystemAdmin || Session::hasPermission('ticket.reclassify'));
        $canReclassify = $canReclassifyPermission
            && $reclassificationEligibility !== null
            && $reclassificationEligibility->canReclassify;

        $reclassificationCategories = [];
        $reclassificationCatalogItems = [];
        if ($canReclassify) {
            if ($this->categoryService !== null) {
                try {
                    $reclassificationCategories = $this->categoryService->getCategoriesForServiceCenter(
                        serviceCenterId: $ticket->serviceCenterId,
                        scope:           'tickets',
                        onlyActive:      true,
                    );
                } catch (Throwable) {
                    $reclassificationCategories = [];
                }
            }
            if ($ticket->isIncident()) {
                try {
                    $allActiveSrqTemplates = $this->ticketService->listActiveCatalogItems();
                    foreach ($allActiveSrqTemplates as $tpl) {
                        if ($tpl->templateType !== TicketType::SERVICE_REQUEST) {
                            continue;
                        }
                        // Nur Vorlagen anbieten, die keine unausgefüllten Pflichtfelder verlangen (oder bereits zugeordnet sind)
                        $hasUnmetRequired = false;
                        if ($tpl->id !== $ticket->catalogItemId && $tpl->formSchema !== []) {
                            $existingCf = $ticket->customFields ?? [];
                            foreach ($tpl->formSchema as $fDef) {
                                $fName = (string) ($fDef['name'] ?? $fDef['key'] ?? '');
                                $fReq = (bool) ($fDef['required'] ?? false);
                                if ($fReq && $fName !== '' && (!isset($existingCf[$fName]) || (is_string($existingCf[$fName]) && trim($existingCf[$fName]) === ''))) {
                                    $hasUnmetRequired = true;
                                    break;
                                }
                            }
                        }
                        if (!$hasUnmetRequired) {
                            $reclassificationCatalogItems[] = $tpl;
                        }
                    }
                } catch (Throwable) {
                    $reclassificationCatalogItems = [];
                }
            }
        }

        $moduleService = new \App\Services\ModuleManagementService();
        $isChangeModuleEnabled = $moduleService->isEnabled(\App\Enums\SystemModule::CHANGE_MANAGEMENT);
        $canViewChanges = $isChangeModuleEnabled
            && $hasStaffCenterAccess
            && ($isSystemAdmin || Session::hasPermission('change.view') || Session::isReadOnlyRevisor());
        $canCreateChange = $isChangeModuleEnabled
            && $hasStaffCenterAccess
            && !$role->isReadOnly()
            && ($isSystemAdmin || Session::hasPermission('change.create'));

        $linkedChanges = [];
        if ($canViewChanges && $this->changeManagementService !== null) {
            try {
                $allowedChangeScIds = $this->resolveAllowedServiceCenterIdsForUser($userId);
                $linkedChanges = $this->changeManagementService->listChangesForTicket(
                    ticketId:                $ticketId,
                    allowedServiceCenterIds: $allowedChangeScIds,
                    viewerUserId:            $userId,
                );
            } catch (Throwable) {
                // Fail-Closed bei Fehler im Vertraulichkeits-Scope
                $linkedChanges = [];
            }
        }

        // Offene (nicht gelöste) Probleme für Verknüpfungs-Dropdowns (Incident-Seitenleiste & SRQ-Umklassifizierung)
        $availableOpenProblems = [];
        $isProblemModuleEnabled = $moduleService->isEnabled(\App\Enums\SystemModule::PROBLEM_MANAGEMENT);
        $canWorkTicketForProblemLink = !$role->isReadOnly()
            && !Session::isReadOnlyRevisor()
            && $hasStaffCenterAccess
            && ($isSystemAdmin || Session::hasPermission('ticket.work'));
        $canLoadOpenProblemsForLinking = $isProblemModuleEnabled
            && $this->problemService !== null
            && $canWorkTicketForProblemLink
            && ($isSystemAdmin || (Session::hasPermission('problem.view') && Session::hasPermission('problem.link_incident')))
            && (
                ($ticket->isIncident() && $linkedProblem === null)
                || ($ticket->isServiceRequest() && $canReclassify)
            );
        if ($canLoadOpenProblemsForLinking) {
            try {
                $allowedProblemScIds = $this->resolveAllowedServiceCenterIdsForUser($userId);
                $availableOpenProblems = $this->problemService->listOpenProblemsForLinking(
                    preferredServiceCenterId: $ticket->serviceCenterId,
                    allowedServiceCenterIds:  $allowedProblemScIds,
                    limit:                    200,
                );
            } catch (Throwable) {
                // Fail-Closed bei Fehler im Vertraulichkeits-Scope
                $availableOpenProblems = [];
            }
        }

        $autoCloseStatus = null;
        if ($this->ticketAutoCloseService !== null) {
            try {
                $autoCloseStatus = $this->ticketAutoCloseService->getTicketStatusSummary($ticket);
            } catch (Throwable) {
                $autoCloseStatus = null;
            }
        }
        $canToggleAutoCloseExempt = $hasStaffCenterAccess
            && !$role->isReadOnly()
            && $role !== UserRole::APPROVER
            && $role->isStaff()
            && $ticket->status !== TicketStatus::CLOSED;

        $coRequesterCcList = [];
        $primaryEmailLower = strtolower(trim((string) ($details['ticket']->requesterEmail ?? '')));
        foreach ($coRequesters as $coReq) {
            $coEmail = trim($coReq->userEmail);
            if ($coEmail !== '' && strtolower($coEmail) !== $primaryEmailLower) {
                $coRequesterCcList[] = $coEmail;
            }
        }
        $coRequesterCcEmails = implode(', ', array_values(array_unique($coRequesterCcList)));

        $requesterLocationPath = null;
        if ($this->userRepository !== null && $details['ticket']->requesterId > 0) {
            try {
                $requesterLocationPath = $this->userRepository->findById($details['ticket']->requesterId)?->locationPath;
            } catch (Throwable) {
                $requesterLocationPath = null;
            }
        }

        // F-127: 2nd-Level-Eskalationshinweis aus verknüpften CIs für Bearbeiter ermitteln
        $secondLevelEscalationHint = null;
        if ($hasStaffCenterAccess && !empty($linkedAssets)) {
            try {
                $linkedCiModels = [];
                foreach ($linkedAssets as $assetLink) {
                    $ciModel = $this->cmdbService->getCiById($assetLink->ciId);
                    if ($ciModel !== null) {
                        $linkedCiModels[] = $ciModel;
                    }
                }
                if ($linkedCiModels !== []) {
                    $secondLevelEscalationHint = $this->resolveIncidentIntakeService()->getSecondLevelEscalationHint(
                        $linkedCiModels,
                        $details['ticket']->serviceCenterId
                    );
                }
            } catch (Throwable) {
                $secondLevelEscalationHint = null;
            }
        }

        View::render('tickets/show', [
            'pageTitle'                          => $details['ticket']->ticketNumber . ' – ' . $details['ticket']->title,
            'ticket'                             => $details['ticket'],
            'requesterLocationPath'              => $requesterLocationPath,
            'secondLevelEscalationHint'          => $secondLevelEscalationHint,
            'catalogItem'                        => $details['catalogItem'],
            'formattedCustomFields'              => $formattedCustomFields,
            'changeDetail'                       => $changeDetail,
            'autoCloseStatus'                    => $autoCloseStatus,
            'canToggleAutoCloseExempt'           => $canToggleAutoCloseExempt,
            'coRequesters'                       => $coRequesters,
            'isPrimaryRequester'                 => !empty($details['isPrimaryRequester']),
            'isCoRequester'                      => !empty($details['isCoRequester']),
            'canManageCoRequesters'              => $canManageCoRequesters,
            'canChangePrimaryRequester'          => $canChangePrimaryRequester,
            'requiresCoRequesterConfidentialAck' => !empty($details['requiresCoRequesterConfidentialAck']),
            'coRequesterCcEmails'                => $coRequesterCcEmails,
            'currentUserId'                      => $userId,
            'linkedProblem'              => $linkedProblem,
            'availableOpenProblems'      => $availableOpenProblems,
            'majorIncident'              => $majorIncident,
            'cannedResponses'            => $cannedResponsesPayload,
            'availableMacros'            => $availableMacros,
            'comments'                   => $details['comments'],
            'attachments'                => $details['attachments'],
            'allowedNextStatuses'        => $details['allowedNextStatuses'],
            'slaMetrics'                 => $details['slaMetrics'],
            'slaPauses'                  => $details['slaPauses'],
            'subtasks'                   => $details['subtasks'],
            'assignableStaff'            => $assignableStaff,
            'approvals'                   => $approvals,
            'decidableApprovalIds'        => $decidableApprovalIds,
            'regularDecidableApprovalIds' => $regularDecidableApprovalIds,
            'overrideApprovalIds'         => $overrideApprovalIds,
            'workflowSteps'              => $workflowSteps,
            'isWorkflowBlocked'          => $isWorkflowBlocked,
            'childTickets'               => $childTickets,
            'linkedAssets'               => $linkedAssets,
            'availableCis'               => $availableCis,
            'currentRole'                => $role,
            'impacts'                    => Impact::cases(),
            'urgencies'                  => Urgency::cases(),
            'serviceCenters'             => $activeServiceCenters,
            'linkedBroadcasts'           => $linkedBroadcasts,
            'activeBroadcasts'           => $activeBroadcasts,
            'senderContext'              => $senderContext,
            'emailsByCommentId'          => $emailsByCommentId,
            'threadEmails'               => $threadEmails,
            'initialInboundEmail'        => $initialInboundEmail,
            'aiAvailability'             => $aiAvailability,
            'collaborations'             => $collaborations,
            'myOpenCollaborations'       => $myOpenCollaborations,
            'hasStaffCenterAccess'       => $hasStaffCenterAccess,
            'isActiveCollaborator'       => $isActiveCollaborator,
            'isActiveApprover'           => $isActiveApprover,
            'canCollaborate'             => $canCollaborate,
            'canRequestApproval'         => $canRequestApproval,
            'isConfidentialCenter'       => $isConfidentialCenter,
            'canLeadTicketCenter'        => $canLeadTicketCenter,
            'allActiveUsers'             => $allActiveUsers,
            'activeCustomGroups'         => $activeCustomGroups,
            'activeOrgPositions'         => $activeOrgPositions,
            'ldapGroupNames'             => $ldapGroupNames,
            'requesterSupervisorPreview' => $requesterSupervisorPreview,
            'hasPendingApprovals'        => $hasPendingApprovals,
            'canViewAuditTrail'          => $canViewAuditTrail,
            'ticketAuditLogs'            => $ticketAuditLogs,
            'ticketAliases'              => $ticketAliases,
            'reclassificationEligibility'=> $reclassificationEligibility,
            'canReclassifyPermission'    => $canReclassifyPermission,
            'canReclassify'              => $canReclassify,
            'reclassificationCategories' => $reclassificationCategories,
            'reclassificationCatalogItems' => $reclassificationCatalogItems,
            'linkedChanges'              => $linkedChanges,
            'canViewChanges'             => $canViewChanges,
            'canCreateChange'            => $canCreateChange,
            'followUpConfig'             => $followUpConfig,
            'activeFollowUp'             => $activeFollowUp,
            'followUpHistory'            => $followUpHistory,
            'followUpPresets'            => $followUpPresets,
            'canViewFollowUp'            => $canViewFollowUp,
            'canManageFollowUp'          => $canManageFollowUp,
        ]);
    }

    /**
     * Löst aktuelle Ticketnummern und historische Nummern-Aliase fail-closed auf `/tickets/{id}` auf (F-117).
     */
    public function resolveByNumber(Request $request, string $number): void
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }

        if ($this->reclassificationService === null) {
            Response::abort($request, 404, Translator::trans('errors.http.404_message'));
            return;
        }

        $resolved = $this->reclassificationService->resolveTicketByNumberOrAlias($number);
        if ($resolved === null) {
            Response::abort($request, 404, Translator::trans('errors.http.404_message'));
            return;
        }

        $ticket = $resolved['ticket'];
        $role = $this->currentUserRole();
        $roleSlug = (string) Session::get('role_slug', $role->value);
        $canViewAll = Session::hasPermission('ticket.view.all');

        // Vollständige Zugriffs-, Melder-, Mitmelder- und Vertraulichkeitsprüfung über den Service-Layer
        try {
            $this->ticketService->getTicketDetailsForUser($ticket->id, $userId, $role, $canViewAll, $roleSlug);
        } catch (NotFoundException|AuthorizationException) {
            // Einheitliches 404 verhindert Existenz-Enumeration vertraulicher/fremder Aliase
            Response::abort($request, 404, Translator::trans('errors.http.404_message'));
            return;
        }

        if ($resolved['matchedByAlias'] && $resolved['matchedAlias'] !== null) {
            Session::flash('info', Translator::trans('tickets.reclassify.alias_redirect_notice', [
                'old_number' => $resolved['matchedAlias']->aliasNumber,
                'new_type'   => $ticket->type->label(),
                'new_number' => $ticket->ticketNumber,
            ]));
        }

        Response::redirect('/tickets/' . $ticket->id);
    }

    /**
     * Führt eine manuelle Ticket-Umklassifizierung (Anfrage <-> Störung) durch (F-117).
     */
    public function reclassify(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }
        if ($this->reclassificationService === null) {
            Response::abort($request, 500, 'TicketReclassificationService ist nicht verfügbar.');
            return;
        }

        $targetType = TicketType::tryFrom(trim((string) $request->input('target_type', '')));
        if ($targetType === null || !in_array($targetType, [TicketType::INCIDENT, TicketType::SERVICE_REQUEST], true)) {
            Session::flash('error', Translator::trans('tickets.reclassify.errors.invalid_target_type'));
            Response::redirect('/tickets/' . $ticketId);
            return;
        }

        $expectedVersion = max(1, (int) $request->input('version', 1));
        $reason          = (string) $request->input('reason', '');
        $categoryRaw     = trim((string) $request->input('category', ''));
        $catalogRaw      = $request->input('catalog_item_id');
        $catalogItemId   = (is_numeric($catalogRaw) && (int) $catalogRaw > 0) ? (int) $catalogRaw : null;

        $impactRaw  = trim((string) $request->input('impact', ''));
        $urgencyRaw = trim((string) $request->input('urgency', ''));
        $impact     = $impactRaw !== '' ? Impact::tryFrom($impactRaw) : null;
        $urgency    = $urgencyRaw !== '' ? Urgency::tryFrom($urgencyRaw) : null;

        $notifyRequester  = (string) $request->input('notify_requester', '0') === '1';
        $addPublicComment = (string) $request->input('add_public_comment', '0') === '1';

        try {
            $result = $this->reclassificationService->reclassify(new ReclassifyTicketDto(
                ticketId:         $ticketId,
                targetType:       $targetType,
                reason:           $reason,
                actorUserId:      $userId,
                actorRole:        $this->currentUserRole(),
                expectedVersion:  $expectedVersion,
                category:         $categoryRaw !== '' ? $categoryRaw : null,
                catalogItemId:    $catalogItemId,
                impact:           $impact,
                urgency:          $urgency,
                notifyRequester:  $notifyRequester,
                addPublicComment: $addPublicComment,
                aiAssisted:       false,
                ipAddress:        $request->ip(),
                userAgent:        $request->userAgent(),
            ));

            $msgKey = $result->slaActivated
                ? 'tickets.reclassify.flash.success_sla_activated'
                : 'tickets.reclassify.flash.success';
            Session::flash('success', Translator::trans($msgKey, [
                'old_number' => $result->oldTicketNumber,
                'new_number' => $result->newTicketNumber,
                'new_type'   => $result->newType->label(),
            ]));
        } catch (ValidationException|ConflictException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
            return;
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
            return;
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    /**
     * 1-Klick-Eskalation: Service-Anfrage atomar in Störung umwandeln & Major Incident ausrufen (F-117).
     */
    public function reclassifyAndDeclareMajor(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }
        if ($this->reclassificationService === null) {
            Response::abort($request, 500, 'TicketReclassificationService ist nicht verfügbar.');
            return;
        }

        $expectedVersion = max(1, (int) $request->input('version', 1));
        $reason          = (string) $request->input('reason', '');
        $businessImpact  = (string) $request->input('business_impact', '');
        $bridgeUrlRaw    = trim((string) $request->input('bridge_url', ''));
        $intervalRaw     = (int) $request->input('broadcast_interval_minutes', 30);
        $nextMinutes     = in_array($intervalRaw, [15, 30, 60], true) ? $intervalRaw : 30;
        $syncStatusPage  = (string) $request->input('sync_status_page', '0') === '1';
        $broadcastHook   = (string) $request->input('broadcast_webhook', '0') === '1';
        $notifyRequester = (string) $request->input('notify_requester', '1') === '1';

        try {
            $outcome = $this->reclassificationService->reclassifyAndDeclareMajor(new ReclassifyAndDeclareMajorDto(
                reclassify: new ReclassifyTicketDto(
                    ticketId:         $ticketId,
                    targetType:       TicketType::INCIDENT,
                    reason:           $reason,
                    actorUserId:      $userId,
                    actorRole:        $this->currentUserRole(),
                    expectedVersion:  $expectedVersion,
                    notifyRequester:  $notifyRequester,
                    addPublicComment: true,
                    aiAssisted:       false,
                    ipAddress:        $request->ip(),
                    userAgent:        $request->userAgent(),
                ),
                businessImpact:       $businessImpact,
                bridgeUrl:            $bridgeUrlRaw !== '' ? $bridgeUrlRaw : null,
                commanderUserId:      $userId,
                nextBroadcastMinutes: $nextMinutes,
                syncStatusPage:       $syncStatusPage,
                broadcastWebhook:     $broadcastHook,
            ));

            $reclass = $outcome['reclassification'];
            $mi      = $outcome['majorIncident'];

            Session::flash('success', Translator::trans('tickets.reclassify.flash.reclassified_and_major', [
                'old_number' => $reclass->oldTicketNumber,
                'new_number' => $reclass->newTicketNumber,
            ]));

            if (Session::hasPermission('major_incident.view')) {
                Response::redirect('/major-incidents/' . $mi->id . '/war-room');
                return;
            }
        } catch (ValidationException|ConflictException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
            return;
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
            return;
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    /**
     * 1-Klick-Eskalation: Service-Anfrage in Störung umwandeln & Problem anlegen oder verknüpfen (F-117).
     */
    public function reclassifyAndProblem(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }
        if ($this->reclassificationService === null) {
            Response::abort($request, 500, 'TicketReclassificationService ist nicht verfügbar.');
            return;
        }

        $mode = trim((string) $request->input('mode', 'create'));
        if (!in_array($mode, ['create', 'link'], true)) {
            Session::flash('error', Translator::trans('tickets.reclassify.errors.invalid_problem_mode'));
            Response::redirect('/tickets/' . $ticketId);
            return;
        }

        $requiredPerm = $mode === 'create' ? 'problem.create' : 'problem.link_incident';
        if ((string) Session::get('role_slug', 'requester') !== 'admin' && !Session::hasPermission($requiredPerm)) {
            Response::abort($request, 403, Translator::trans('tickets.reclassify.errors.problem_permission_denied'));
            return;
        }

        $expectedVersion = max(1, (int) $request->input('version', 1));
        $reason          = (string) $request->input('reason', '');
        $problemIdInput  = trim((string) $request->input('problem_id', ''));
        $problemRef      = $problemIdInput !== '' ? $problemIdInput : trim((string) $request->input('problem_number', ''));
        $notifyRequester = (string) $request->input('notify_requester', '1') === '1';

        try {
            $outcome = $this->reclassificationService->reclassifyAndLinkProblem(new ReclassifyAndLinkProblemDto(
                reclassify: new ReclassifyTicketDto(
                    ticketId:         $ticketId,
                    targetType:       TicketType::INCIDENT,
                    reason:           $reason,
                    actorUserId:      $userId,
                    actorRole:        $this->currentUserRole(),
                    expectedVersion:  $expectedVersion,
                    notifyRequester:  $notifyRequester,
                    addPublicComment: true,
                    aiAssisted:       false,
                    ipAddress:        $request->ip(),
                    userAgent:        $request->userAgent(),
                ),
                mode:             $mode,
                problemReference: $problemRef !== '' ? $problemRef : null,
            ));

            $reclass = $outcome['reclassification'];
            $problem = $outcome['problem'];

            if ($mode === 'create') {
                Session::flash('info', Translator::trans('tickets.reclassify.flash.reclassified_for_problem_create', [
                    'old_number' => $reclass->oldTicketNumber,
                    'new_number' => $reclass->newTicketNumber,
                ]));
                Response::redirect('/problems/create?incident_id=' . $ticketId);
                return;
            }

            Session::flash('success', Translator::trans('tickets.reclassify.flash.reclassified_and_problem_linked', [
                'old_number'     => $reclass->oldTicketNumber,
                'new_number'     => $reclass->newTicketNumber,
                'problem_number' => $problem?->problemNumber ?? $problemRef,
            ]));
        } catch (ValidationException|ConflictException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
            return;
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    public function sendEmail(Request $request, string $id): void
    {
        $ticketId    = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $role        = $this->currentUserRole();

        if ($this->ticketEmailService === null) {
            Session::flash('error', Translator::trans('tickets.messages.email_service_unavailable'));
            Response::redirect('/tickets/' . $ticketId);
            return;
        }

        $recipientTypeRaw = (string) $request->input('recipient_type', 'requester');
        $recipientType    = EmailRecipientType::tryFrom($recipientTypeRaw) ?? EmailRecipientType::REQUESTER;
        $recipientEmail   = (string) $request->input('recipient_email', '');
        $recipientName    = $request->input('recipient_name') !== null && trim((string) $request->input('recipient_name')) !== ''
            ? trim((string) $request->input('recipient_name'))
            : null;
        $ccEmails         = $request->input('cc_emails') !== null && trim((string) $request->input('cc_emails')) !== ''
            ? trim((string) $request->input('cc_emails'))
            : null;
        $subject          = (string) $request->input('subject', '');
        $body             = (string) $request->input('body', '');
        $transitionRaw    = $request->input('transition_status');
        $transitionStatus = !empty($transitionRaw) ? TicketStatus::tryFrom((string) $transitionRaw) : null;
        $attachment       = $request->file('attachment');
        $replyToEmailId   = $request->input('reply_to_email_id') !== null && is_numeric($request->input('reply_to_email_id')) && (int) $request->input('reply_to_email_id') > 0
            ? (int) $request->input('reply_to_email_id')
            : null;
        $actionType       = $request->input('action_type') !== null && in_array((string) $request->input('action_type'), ['reply', 'forward'], true)
            ? (string) $request->input('action_type')
            : null;

        $followUpDueAtUtc      = null;
        $followUpNote          = null;
        $followUpAutoResume    = null;
        $followUpCancelOnReply = null;
        $rawEmailFollowUpDate  = trim((string) $request->input('follow_up_due_at', ''));
        if ($rawEmailFollowUpDate !== '') {
            try {
                $followUpDueAtUtc = $this->resolveFollowUpService()->parseDueAtInput($rawEmailFollowUpDate);
            } catch (ValidationException $e) {
                Session::flash('error', $e->getMessage());
                Response::redirect('/tickets/' . $ticketId);
                return;
            }
            $rawFuNote = trim((string) $request->input('follow_up_note', ''));
            $followUpNote = $rawFuNote !== '' ? $rawFuNote : null;
            if ($request->has('follow_up_auto_resume')) {
                $followUpAutoResume = !empty($request->input('follow_up_auto_resume'));
            }
            if ($request->has('follow_up_cancel_on_reply')) {
                $followUpCancelOnReply = !empty($request->input('follow_up_cancel_on_reply'));
            }
        }

        $dto = new SendTicketEmailDto(
            ticketId:              $ticketId,
            authorId:              $actorUserId,
            authorRole:            $role,
            recipientType:         $recipientType,
            recipientEmail:        $recipientEmail,
            recipientName:         $recipientName,
            ccEmails:              $ccEmails,
            subject:               $subject,
            body:                  $body,
            transitionStatus:      $transitionStatus,
            attachment:            $attachment,
            ipAddress:             $request->ip(),
            userAgent:             $request->userAgent(),
            replyToEmailId:        $replyToEmailId,
            actionType:            $actionType,
            aiAssisted:            !empty($request->input('ai_assisted')),
            followUpDueAtUtc:      $followUpDueAtUtc,
            followUpNote:          $followUpNote,
            followUpAutoResume:    $followUpAutoResume,
            followUpCancelOnReply: $followUpCancelOnReply,
        );

        try {
            $this->ticketEmailService->sendEmail($dto);
            $msg = match ($actionType) {
                'reply'   => Translator::trans('tickets.messages.email_reply_sent'),
                'forward' => Translator::trans('tickets.messages.email_forwarded'),
                default   => Translator::trans('tickets.messages.email_sent'),
            };
            Session::flash('success', $msg);
        } catch (ValidationException|ConflictException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('tickets.messages.email_send_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    public function transferCenter(Request $request, string $id): void
    {
        $ticketId       = (int) $id;
        $actorUserId    = (int) Session::get('user_id', 0);
        $targetCenterId = (int) $request->input('target_service_center_id', 0);
        $targetAgentId  = $request->input('target_agent_id') !== null && is_numeric($request->input('target_agent_id')) && (int) $request->input('target_agent_id') > 0
            ? (int) $request->input('target_agent_id')
            : null;
        $reason         = (string) $request->input('transfer_reason', '');
        $version        = (int) $request->input('version', 1);

        $coReqTransferAction = trim((string) $request->input('co_requester_transfer_action', ''));
        $removeCoRequesters = ($coReqTransferAction === 'remove');
        $keepCoRequestersAck = ($coReqTransferAction === 'keep');

        $dto = new TransferTicketServiceCenterDto(
            ticketId:                      $ticketId,
            targetServiceCenterId:         $targetCenterId,
            targetAgentId:                 $targetAgentId,
            transferReason:                $reason,
            actorUserId:                   $actorUserId,
            expectedVersion:               $version,
            ipAddress:                     $request->ip(),
            userAgent:                     $request->userAgent(),
            removeCoRequesters:            $removeCoRequesters,
            keepCoRequestersAcknowledged:  $keepCoRequestersAck,
            removeFollowUp:                (string) $request->input('remove_follow_up', '0') === '1',
        );

        try {
            $updated = $this->ticketTransferService !== null
                ? $this->ticketTransferService->transferToServiceCenter($dto)
                : $this->ticketService->transferServiceCenter($dto);

            Session::flash('success', Translator::trans('tickets.messages.center_transferred', ['name' => $updated->serviceCenterName]));
        } catch (ConflictException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('tickets.messages.center_transfer_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    public function overridePriority(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        $role     = $this->currentUserRole();

        try {
            $impact  = Impact::from((string) $request->input('impact', Impact::MEDIUM->value));
            $urgency = Urgency::from((string) $request->input('urgency', Urgency::MEDIUM->value));
        } catch (ValueError) {
            Session::flash('error', Translator::trans('tickets.messages.invalid_impact_urgency'));
            Response::redirect('/tickets/' . $ticketId);
        }

        $dto = new \App\DTOs\OverrideTicketPriorityDto(
            ticketId:        $ticketId,
            impact:          $impact,
            urgency:         $urgency,
            reason:          (string) $request->input('reason', ''),
            expectedVersion: (int) $request->input('version', 1),
            actorUserId:     $userId,
            actorRole:       $role,
            ipAddress:       $request->ip(),
            userAgent:       $request->userAgent(),
            enableSla:       $request->input('enable_sla') !== null ? !empty($request->input('enable_sla')) : null,
        );

        try {
            $updated = $this->ticketService->overridePriorityAndSla($dto);
            $slaLabel = $updated->isSlaExempt
                ? Translator::trans('tickets.messages.sla_exempt_label')
                : ($updated->slaProfileName ?? Translator::trans('tickets.messages.sla_default_label'));
            Session::flash(
                'success',
                Translator::trans('tickets.messages.priority_overridden', [
                    'priority' => $updated->priority->label(),
                    'sla'      => $slaLabel,
                    'version'  => $updated->version,
                ])
            );
        } catch (ValidationException|ConflictException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    public function toggleSubtask(Request $request, string $id, string $subtaskId): void
    {
        $ticketId = (int) $id;
        $subId    = (int) $subtaskId;
        $userId   = (int) Session::get('user_id', 0);
        $role     = $this->currentUserRole();

        try {
            $subtask = $this->ticketService->toggleSubtask(
                ticketId:    $ticketId,
                subtaskId:   $subId,
                actorUserId: $userId,
                actorRole:   $role,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash(
                'success',
                Translator::trans(
                    $subtask->isCompleted ? 'tickets.messages.subtask_completed' : 'tickets.messages.subtask_reopened',
                    ['title' => $subtask->title]
                )
            );
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    public function changeStatus(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        $role     = $this->currentUserRole();

        try {
            $targetStatus = TicketStatus::from((string) $request->input('status', ''));
        } catch (ValueError) {
            Session::flash('error', Translator::trans('tickets.messages.invalid_target_status'));
            Response::redirect('/tickets/' . $ticketId);
        }

        $followUpDueAtUtc      = null;
        $followUpNote          = null;
        $followUpAutoResume    = null;
        $followUpCancelOnReply = null;
        $rawStatusFuDate       = trim((string) $request->input('follow_up_due_at', ''));
        if ($rawStatusFuDate !== '' && $targetStatus->isOpen()) {
            try {
                $followUpDueAtUtc = $this->resolveFollowUpService()->parseDueAtInput($rawStatusFuDate);
            } catch (ValidationException $e) {
                Session::flash('error', $e->getMessage());
                Response::redirect('/tickets/' . $ticketId);
                return;
            }
            $rawFuNote = trim((string) $request->input('follow_up_note', ''));
            $followUpNote = $rawFuNote !== '' ? $rawFuNote : null;
            if ($request->has('follow_up_auto_resume')) {
                $followUpAutoResume = !empty($request->input('follow_up_auto_resume'));
            }
            if ($request->has('follow_up_cancel_on_reply')) {
                $followUpCancelOnReply = !empty($request->input('follow_up_cancel_on_reply'));
            }
        }

        $dto = new ChangeTicketStatusDto(
            ticketId:              $ticketId,
            targetStatus:          $targetStatus,
            expectedVersion:       (int) $request->input('version', 1),
            actorUserId:           $userId,
            actorRole:             $role,
            resolutionSummary:     (string) $request->input('resolution_summary', ''),
            comment:               (string) $request->input('comment', ''),
            isInternalComment:     (bool) $request->input('is_internal_comment', false),
            ipAddress:             $request->ip(),
            userAgent:             $request->userAgent(),
            followUpDueAtUtc:      $followUpDueAtUtc,
            followUpNote:          $followUpNote,
            followUpAutoResume:    $followUpAutoResume,
            followUpCancelOnReply: $followUpCancelOnReply,
        );

        try {
            $updated = $this->ticketService->changeStatus($dto);
            Session::flash(
                'success',
                Translator::trans('tickets.messages.status_changed', [
                    'status'  => $updated->status->label(),
                    'version' => $updated->version,
                ])
            );
        } catch (InvalidStateTransitionException|ValidationException|ConflictException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    /**
     * Legt eine Ticket-Wiedervorlage an, bearbeitet oder verschiebt sie (auch per 1-Klick-Schnellwahl, F-122).
     */
    public function saveFollowUp(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }
        $role = $this->currentUserRole();
        $fuSvc = $this->resolveFollowUpService();
        $fuCfg = $fuSvc->getConfiguration();

        try {
            $quickPreset = trim((string) $request->input('quick_preset', ''));
            $ticket = $this->ticketRepository?->findById($ticketId);

            if ($quickPreset !== '') {
                $dueAtUtc = match ($quickPreset) {
                    'plus_2h'              => $fuSvc->calculateRelativeDueAt(2, 'hours', $ticket),
                    'tomorrow', 'plus_1d'  => $fuSvc->calculateRelativeDueAt(1, 'business_days', $ticket),
                    'plus_3_business_days' => $fuSvc->calculateRelativeDueAt(3, 'business_days', $ticket),
                    'plus_1_week'          => $fuSvc->calculateRelativeDueAt(1, 'weeks_business', $ticket),
                    'plus_2_weeks'         => $fuSvc->calculateRelativeDueAt(2, 'weeks_business', $ticket),
                    default                => throw new ValidationException(Translator::trans('tickets.follow_up.errors.due_at_invalid')),
                };
                $existing = $fuSvc->getActiveFollowUpForTicket($ticketId);
                $note = $request->has('note')
                    ? trim((string) $request->input('note', ''))
                    : ($existing?->note ?? '');
                $autoResume = $request->has('auto_resume_on_due')
                    ? !empty($request->input('auto_resume_on_due'))
                    : ($existing?->autoResumeOnDue ?? $fuCfg->defaultAutoResume);
                $cancelOnReply = $request->has('cancel_on_reply')
                    ? !empty($request->input('cancel_on_reply'))
                    : ($existing?->cancelOnReply ?? $fuCfg->defaultCancelOnReply);
            } else {
                $rawDueAt      = trim((string) $request->input('due_at', ''));
                $dueAtUtc      = $fuSvc->parseDueAtInput($rawDueAt);
                $note          = trim((string) $request->input('note', ''));
                $autoResume    = !empty($request->input('auto_resume_on_due'));
                $cancelOnReply = !empty($request->input('cancel_on_reply'));
            }

            $hadActive = $fuSvc->getActiveFollowUpForTicket($ticketId) !== null;
            $saved = $fuSvc->setOrUpdateFollowUp(new SetTicketFollowUpDto(
                ticketId:        $ticketId,
                dueAtUtc:        $dueAtUtc,
                note:            $note !== '' ? $note : null,
                autoResumeOnDue: $autoResume,
                cancelOnReply:   $cancelOnReply,
                actorUserId:     $userId,
                actorRole:       $role,
                ipAddress:       $request->ip(),
                userAgent:       $request->userAgent(),
            ));

            $flashKey = $hadActive
                ? 'tickets.follow_up.flash_rescheduled'
                : 'tickets.follow_up.flash_set';
            Session::flash('success', Translator::trans($flashKey, [
                'due_at' => \App\Core\LocaleFormatter::formatDateTime($saved->dueAt),
            ]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
            return;
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
            return;
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('tickets.follow_up.flash_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    /**
     * Markiert eine aktive Wiedervorlage als erledigt oder hebt sie auf (F-122).
     */
    public function resolveFollowUp(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }
        $role        = $this->currentUserRole();
        $mode        = trim((string) $request->input('mode', 'complete'));
        $asCancelled = ($mode === 'cancel');

        try {
            $this->resolveFollowUpService()->resolveFollowUp(new ResolveTicketFollowUpDto(
                ticketId:    $ticketId,
                asCancelled: $asCancelled,
                actorUserId: $userId,
                actorRole:   $role,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            ));

            Session::flash('success', Translator::trans(
                $asCancelled ? 'tickets.follow_up.flash_cancelled' : 'tickets.follow_up.flash_completed'
            ));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
            return;
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
            return;
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('tickets.follow_up.flash_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    private function resolveFollowUpService(): TicketFollowUpService
    {
        if ($this->ticketFollowUpService !== null) {
            return $this->ticketFollowUpService;
        }

        try {
            return \App\Core\Container::getInstance()->get(TicketFollowUpService::class);
        } catch (Throwable) {
            return new TicketFollowUpService();
        }
    }

    /**
     * Schaltet die dauerhafte Per-Ticket-Ausnahme gegen automatisches Schließen um (F-112).
     */
    public function toggleAutoCloseExempt(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        $role     = $this->currentUserRole();
        $exempt   = in_array(strtolower(trim((string) $request->input('exempt', '0'))), ['1', 'true', 'on', 'yes'], true);

        if ($this->ticketAutoCloseService === null) {
            Response::abort($request, 503, Translator::trans('tickets.auto_close.errors.service_unavailable'));
            return;
        }

        try {
            $updated = $this->ticketAutoCloseService->setTicketExempt(
                ticketId:    $ticketId,
                exempt:      $exempt,
                actorUserId: $userId,
                actorRole:   $role,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            $flashKey = $updated->autoCloseExempt
                ? 'tickets.auto_close.flash_exempt_enabled'
                : 'tickets.auto_close.flash_exempt_disabled';
            Session::flash('success', Translator::trans($flashKey));
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
            return;
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
            return;
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('tickets.auto_close.flash_exempt_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    public function assign(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        $role     = $this->currentUserRole();

        $rawAgentId = trim((string) $request->input('assigned_agent_id', ''));
        $assignedAgentId = $rawAgentId !== '' ? (int) $rawAgentId : null;

        $dto = new AssignTicketDto(
            ticketId:        $ticketId,
            assignedAgentId: $assignedAgentId,
            expectedVersion: (int) $request->input('version', 1),
            actorUserId:     $userId,
            actorRole:       $role,
            ipAddress:       $request->ip(),
            userAgent:       $request->userAgent(),
        );

        try {
            $updated = $this->ticketService->assignAgent($dto);
            $agentLabel = $updated->assignedAgentName ?? Translator::trans('tickets.messages.unassigned_label');
            Session::flash('success', Translator::trans('tickets.messages.assignment_updated', [
                'agent'   => $agentLabel,
                'version' => $updated->version,
            ]));
        } catch (ValidationException|ConflictException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    public function addComment(Request $request, string $id): void
    {
        $ticketId   = (int) $id;
        $userId     = (int) Session::get('user_id', 0);
        $role       = $this->currentUserRole();
        $isInternal = ((string) $request->input('visibility', 'public') === 'internal');

        $dto = new AddTicketCommentDto(
            ticketId:       $ticketId,
            authorId:       $userId,
            authorRole:     $role,
            body:           (string) $request->input('body', ''),
            isInternal:     $isInternal,
            attachment:     $request->file('attachment'),
            ipAddress:      $request->ip(),
            userAgent:      $request->userAgent(),
            authorRoleSlug: (string) Session::get('role_slug', $role->value),
        );

        try {
            $this->ticketService->addComment($dto);
            Session::flash(
                'success',
                $isInternal
                    ? Translator::trans('tickets.messages.comment_internal_saved')
                    : Translator::trans('tickets.messages.comment_public_saved')
            );
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    public function downloadAttachment(Request $request, string $id, string $attachmentId): void
    {
        $ticketId     = (int) $id;
        $attId        = (int) $attachmentId;
        $userId       = (int) Session::get('user_id', 0);
        $role         = $this->currentUserRole();
        $roleSlug     = (string) Session::get('role_slug', $role->value);
        $canViewAll   = Session::hasPermission('ticket.view.all');

        try {
            $result = $this->ticketService->getAuthorizedAttachmentForDownload(
                ticketId:       $ticketId,
                attachmentId:   $attId,
                viewerUserId:   $userId,
                viewerRole:     $role,
                canViewAll:     $canViewAll,
                viewerRoleSlug: $roleSlug,
            );
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        }

        $attachment = $result['attachment'];
        Response::download(
            filePath:         $result['absolutePath'],
            originalFilename: $attachment->originalFilename,
            mimeType:         $attachment->mimeType,
            sizeBytes:        $attachment->sizeBytes,
        );
    }

    public function createChange(Request $request): void
    {
        $cis = $this->cmdbService->getAllCis();

        View::render('tickets/create_change', [
            'pageTitle' => Translator::trans('tickets.page_titles.create_change'),
            'impacts'   => Impact::cases(),
            'urgencies' => Urgency::cases(),
            'cis'       => $cis,
        ]);
    }

    public function storeChange(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        try {
            $impact  = Impact::from((string) $request->input('impact', Impact::MEDIUM->value));
            $urgency = Urgency::from((string) $request->input('urgency', Urgency::MEDIUM->value));

            Response::redirect('/changes/create');
            return;
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/tickets/create-change');
        }
    }

    public function decideApproval(Request $request, string $id): void
    {
        $ticketId   = (int) $id;
        $userId     = (int) Session::get('user_id', 0);
        $roleSlug   = (string) Session::get('role_slug', 'requester');
        $approvalId = (int) $request->input('approval_id', 0);
        $decision   = ApprovalStatus::tryFrom((string) $request->input('decision', ''));
        $comment    = trim((string) $request->input('comment', ''));

        if ($decision === null || $approvalId <= 0) {
            Session::flash('error', Translator::trans('tickets.messages.approval_invalid'));
            Response::redirect('/tickets/' . $ticketId);
            return;
        }

        try {
            $this->approvalService->decide(new DecideApprovalDto(
                approvalId:       $approvalId,
                decision:         $decision,
                comment:          $comment !== '' ? $comment : null,
                userId:           $userId,
                userRoleSlug:     $roleSlug,
                expectedTicketId: $ticketId,
            ));
            Session::flash('success', Translator::trans('tickets.messages.approval_recorded', ['decision' => $decision->label()]));
        } catch (ValidationException|AuthorizationException|NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    public function addCollaboration(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        if ($this->collaborationService === null) {
            Response::abort($request, 500, 'TicketCollaborationService ist nicht verfügbar.');
            return;
        }

        $targetType = TicketCollaborationTargetType::tryFrom((string) $request->input('target_type', ''));
        if ($targetType === null) {
            Session::flash('error', Translator::trans('tickets.collaboration.errors.target_required'));
            Response::redirect('/tickets/' . $ticketId);
            return;
        }

        $intOrNull = static fn(mixed $val): ?int => (is_numeric($val) && (int) $val > 0) ? (int) $val : null;

        try {
            $this->collaborationService->addCollaboration(new AddTicketCollaborationDto(
                ticketId:                 $ticketId,
                targetType:               $targetType,
                targetUserId:             $intOrNull($request->input('target_user_id')),
                targetCustomGroupId:      $intOrNull($request->input('target_custom_group_id')),
                targetLdapGroupName:      trim((string) $request->input('target_ldap_group_name', '')) ?: null,
                targetPositionId:         $intOrNull($request->input('target_position_id')),
                targetServiceCenterId:    $intOrNull($request->input('target_service_center_id')),
                requestNote:              (string) $request->input('request_note', ''),
                actorUserId:              $userId,
                confidentialAcknowledged: (string) $request->input('confidential_acknowledged', '0') === '1',
                ipAddress:                $request->ip(),
                userAgent:                $request->userAgent(),
            ));
            Session::flash('success', Translator::trans('tickets.collaboration.messages.added'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    public function completeCollaboration(Request $request, string $id, string $collaborationId): void
    {
        $ticketId = (int) $id;
        $collabId = (int) $collaborationId;
        $userId   = (int) Session::get('user_id', 0);
        if ($this->collaborationService === null) {
            Response::abort($request, 500, 'TicketCollaborationService ist nicht verfügbar.');
            return;
        }

        try {
            $this->collaborationService->completeCollaboration(new CompleteTicketCollaborationDto(
                ticketId:        $ticketId,
                collaborationId: $collabId,
                completionNote:  (string) $request->input('completion_note', ''),
                actorUserId:     $userId,
                ipAddress:       $request->ip(),
                userAgent:       $request->userAgent(),
            ));
            Session::flash('success', Translator::trans('tickets.collaboration.messages.completed'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    public function removeCollaboration(Request $request, string $id, string $collaborationId): void
    {
        $ticketId = (int) $id;
        $collabId = (int) $collaborationId;
        $userId   = (int) Session::get('user_id', 0);
        if ($this->collaborationService === null) {
            Response::abort($request, 500, 'TicketCollaborationService ist nicht verfügbar.');
            return;
        }

        try {
            $this->collaborationService->removeCollaboration(new RemoveTicketCollaborationDto(
                ticketId:        $ticketId,
                collaborationId: $collabId,
                removalReason:   (string) $request->input('removal_reason', ''),
                actorUserId:     $userId,
                ipAddress:       $request->ip(),
                userAgent:       $request->userAgent(),
            ));
            Session::flash('success', Translator::trans('tickets.collaboration.messages.removed'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    public function requestApproval(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);

        $source = WorkflowApproverSource::tryFrom((string) $request->input('approver_source', ''));
        if ($source === null) {
            Session::flash('error', Translator::trans('tickets.adhoc_approval.errors.unsupported_source'));
            Response::redirect('/tickets/' . $ticketId);
            return;
        }

        $intOrNull = static fn(mixed $val): ?int => (is_numeric($val) && (int) $val > 0) ? (int) $val : null;
        $quorumRaw = $request->input('required_approvals_count', 1);
        $quorum = is_numeric($quorumRaw) ? max(1, (int) $quorumRaw) : 1;

        try {
            $this->approvalService->requestAdhocApproval(new RequestAdhocApprovalDto(
                ticketId:                 $ticketId,
                title:                    (string) $request->input('title', ''),
                requestReason:            (string) $request->input('request_reason', ''),
                approverSource:           $source,
                approverUserId:           $intOrNull($request->input('approver_user_id')),
                deputyUserId:             $intOrNull($request->input('deputy_user_id')),
                positionId:               $intOrNull($request->input('position_id')),
                customGroupId:            $intOrNull($request->input('custom_group_id')),
                ldapGroupName:            trim((string) $request->input('ldap_group_name', '')) ?: null,
                requiredApprovalsCount:   $quorum,
                actorUserId:              $userId,
                confidentialAcknowledged: (string) $request->input('confidential_acknowledged', '0') === '1',
                ipAddress:                $request->ip(),
                userAgent:                $request->userAgent(),
            ));
            Session::flash('success', Translator::trans('tickets.adhoc_approval.messages.requested'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    public function cancelApproval(Request $request, string $id, string $approvalId): void
    {
        $ticketId = (int) $id;
        $apprId   = (int) $approvalId;
        $userId   = (int) Session::get('user_id', 0);

        try {
            $this->approvalService->cancelAdhocApproval(new CancelAdhocApprovalDto(
                ticketId:           $ticketId,
                approvalId:         $apprId,
                cancellationReason: (string) $request->input('cancellation_reason', ''),
                actorUserId:        $userId,
                ipAddress:          $request->ip(),
                userAgent:          $request->userAgent(),
            ));
            Session::flash('success', Translator::trans('tickets.adhoc_approval.messages.cancelled'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    public function linkMaster(Request $request, string $id): void
    {
        $childTicketId  = (int) $id;
        $masterTicketId = (int) $request->input('master_ticket_id', 0);
        $userId         = (int) Session::get('user_id', 0);

        try {
            $this->ticketService->linkMasterTicket(new LinkMasterTicketDto(
                childTicketId:  $childTicketId,
                masterTicketId: $masterTicketId,
                userId:         $userId,
            ), $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('tickets.messages.master_linked'));
        } catch (AuthorizationException|ValidationException|NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/tickets/' . $childTicketId);
    }

    public function applyWorkaround(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $kedbId   = (int) $request->input('kedb_id', 0);
        $userId   = (int) Session::get('user_id', 0);

        $kedb = $this->cmdbService->getKnownErrorById($kedbId);
        if ($kedb === null) {
            Session::flash('error', Translator::trans('tickets.messages.kedb_not_found'));
            Response::redirect('/tickets/' . $ticketId);
            return;
        }

        try {
            $this->ticketService->applyWorkaround(
                dto: new ApplyWorkaroundDto(
                    ticketId:        $ticketId,
                    knownErrorId:    $kedbId,
                    agentId:         $userId,
                    addPublicComment: (bool) $request->input('public', 0),
                ),
                workaroundText: $kedb->workaround,
                kedbNumber:     $kedb->kedbNumber,
                ipAddress:      $request->ip(),
                userAgent:      $request->userAgent(),
            );
            Session::flash('success', Translator::trans('tickets.messages.workaround_applied', ['number' => $kedb->kedbNumber]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    public function linkProblem(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        $token    = (string) $request->input('_csrf_token', '');
        if (!Session::verifyCsrfToken($token)) {
            Session::flash('error', Translator::trans('tickets.messages.csrf_invalid'));
            Response::redirect('/tickets/' . $ticketId);
        }

        $problemIdInput = trim((string) $request->input('problem_id', ''));
        $numOrId = $problemIdInput !== '' ? $problemIdInput : trim((string) $request->input('problem_number', ''));
        if ($numOrId === '') {
            Session::flash('error', Translator::trans('tickets.messages.problem_number_required'));
            Response::redirect('/tickets/' . $ticketId);
        }

        $problem = null;
        if (is_numeric($numOrId)) {
            $problem = $this->problemService?->getProblemById((int) $numOrId);
        }
        if ($problem === null) {
            $problem = $this->problemService?->getProblemByNumber($numOrId);
        }

        if ($problem === null) {
            Session::flash('error', Translator::trans('tickets.messages.problem_not_found', ['query' => $numOrId]));
            Response::redirect('/tickets/' . $ticketId);
        }

        // Vertrauliche Service-Center-Isolation für Ticket UND Problem prüfen
        $ticket = $this->ticketRepository?->findById($ticketId);
        if (
            ($ticket !== null && !$this->canAccessConfidentialServiceCenter($ticket->serviceCenterId, $userId))
            || !$this->canAccessConfidentialServiceCenter($problem->serviceCenterId, $userId)
        ) {
            Response::abort($request, 403, Translator::trans('tickets.messages.confidential_center_denied'));
        }

        try {
            $this->problemService?->linkIncident(new \App\DTOs\Problem\LinkIncidentDto(
                problemId:   $problem->id,
                incidentId:  $ticketId,
                actorUserId: $userId,
            ), $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('tickets.messages.problem_linked', ['number' => $problem->problemNumber]));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('tickets.messages.problem_link_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    public function unlinkProblem(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        $token    = (string) $request->input('_csrf_token', '');
        if (!Session::verifyCsrfToken($token)) {
            Session::flash('error', Translator::trans('tickets.messages.csrf_invalid'));
            Response::redirect('/tickets/' . $ticketId);
        }

        $problemId = (int) $request->input('problem_id', 0);
        if ($problemId <= 0) {
            $p = $this->problemService?->getLinkedProblemForIncident($ticketId);
            $problemId = $p?->id ?? 0;
        }

        if ($problemId > 0) {
            $ticket = $this->ticketRepository?->findById($ticketId);
            $problem = $this->problemService?->getProblemById($problemId);
            if (
                ($ticket !== null && !$this->canAccessConfidentialServiceCenter($ticket->serviceCenterId, $userId))
                || ($problem !== null && !$this->canAccessConfidentialServiceCenter($problem->serviceCenterId, $userId))
            ) {
                Response::abort($request, 403, Translator::trans('tickets.messages.confidential_center_denied'));
            }

            try {
                $this->problemService?->unlinkIncident(new \App\DTOs\Problem\UnlinkIncidentDto(
                    problemId:   $problemId,
                    incidentId:  $ticketId,
                    actorUserId: $userId,
                ), $request->ip(), $request->userAgent());
                Session::flash('success', Translator::trans('tickets.messages.problem_unlinked'));
            } catch (Throwable $e) {
                Session::flash('error', Translator::trans('tickets.messages.problem_unlink_error', ['message' => $e->getMessage()]));
            }
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    /**
     * Verknüpft ein CMDB Configuration Item direkt aus der Ticket-Detailansicht (F-093).
     */
    public function linkAsset(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        $role     = $this->currentUserRole();
        $roleSlug = (string) Session::get('role_slug', $role->value);
        $canViewAll = Session::hasPermission('ticket.view.all');

        try {
            $details = $this->ticketService->getTicketDetailsForUser($ticketId, $userId, $role, $canViewAll, $roleSlug);
            if (empty($details['hasStaffCenterAccess']) || Session::isReadOnlyRevisor()) {
                Response::abort($request, 403, Translator::trans('tickets.messages.asset_link_forbidden'));
                return;
            }
            $ciId = (int) $request->input('ci_id', 0);
            if ($ciId <= 0) {
                throw new ValidationException(Translator::trans('tickets.messages.asset_select_required'));
            }
            $impactType = (string) $request->input('impact_type', 'affected');
            if (!in_array($impactType, ['affected', 'root_cause', 'changed'], true)) {
                $impactType = 'affected';
            }

            $this->cmdbService->linkTicketToAsset(new LinkTicketAssetDto(
                ticketId:   $ticketId,
                ciId:       $ciId,
                impactType: $impactType,
                userId:     $userId,
            ));
            Session::flash('success', Translator::trans('tickets.messages.asset_linked'));
        } catch (ValidationException|NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
            return;
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    /**
     * Entfernt eine CI-Verknüpfung direkt aus der Ticket-Detailansicht (F-093).
     */
    public function unlinkAsset(Request $request, string $id, string $ciId): void
    {
        $ticketId     = (int) $id;
        $targetCiId   = (int) $ciId;
        $userId       = (int) Session::get('user_id', 0);
        $role         = $this->currentUserRole();
        $roleSlug     = (string) Session::get('role_slug', $role->value);
        $canViewAll   = Session::hasPermission('ticket.view.all');

        try {
            $details = $this->ticketService->getTicketDetailsForUser($ticketId, $userId, $role, $canViewAll, $roleSlug);
            if (empty($details['hasStaffCenterAccess']) || Session::isReadOnlyRevisor()) {
                Response::abort($request, 403, Translator::trans('tickets.messages.asset_link_forbidden'));
                return;
            }
            if ($targetCiId > 0) {
                $this->cmdbService->unlinkTicketAsset($ticketId, $targetCiId, $userId);
                Session::flash('success', Translator::trans('tickets.messages.asset_unlinked'));
            }
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
            return;
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId);
    }

    /**
     * Löst bei Staff-Benutzern (ticket.work) eine optionale „Im Namen von“-Melder-ID fail-safe auf (F-093).
     */
    public function addCoRequester(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }
        if ($this->coRequesterService === null) {
            Response::abort($request, 500, 'TicketCoRequesterService ist nicht verfügbar.');
        }

        $targetUserId = (int) $request->input('target_user_id', 0);
        $confidentialAck = (string) $request->input('confidential_acknowledged', '') === '1';

        try {
            $added = $this->coRequesterService->addCoRequester(new AddTicketCoRequesterDto(
                ticketId:                 $ticketId,
                targetUserId:             $targetUserId,
                actorUserId:              $actorUserId,
                actorRole:                $this->currentUserRole(),
                confidentialAcknowledged: $confidentialAck,
                ipAddress:                $request->ip(),
                userAgent:                $request->userAgent(),
            ));
            Session::flash('success', Translator::trans('tickets.co_requesters.flash.added', [
                'name' => $added->userName,
            ]));
        } catch (ValidationException|AuthorizationException|NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId . '#ticket-co-requesters-card');
    }

    public function removeCoRequester(Request $request, string $id, string $targetUserId): void
    {
        $ticketId = (int) $id;
        $targetUid = (int) $targetUserId;
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }
        if ($this->coRequesterService === null) {
            Response::abort($request, 500, 'TicketCoRequesterService ist nicht verfügbar.');
        }

        $isSelfLeave = ($actorUserId === $targetUid);
        $canViewAll = Session::hasPermission('ticket.view.all');

        try {
            $this->coRequesterService->removeCoRequester(new RemoveTicketCoRequesterDto(
                ticketId:     $ticketId,
                targetUserId: $targetUid,
                actorUserId:  $actorUserId,
                actorRole:    $this->currentUserRole(),
                ipAddress:    $request->ip(),
                userAgent:    $request->userAgent(),
            ));
            Session::flash('success', Translator::trans(
                $isSelfLeave ? 'tickets.co_requesters.flash.self_left' : 'tickets.co_requesters.flash.removed'
            ));
            if ($isSelfLeave && !$canViewAll) {
                Response::redirect('/tickets');
                return;
            }
        } catch (ValidationException|AuthorizationException|NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId . '#ticket-co-requesters-card');
    }

    public function changePrimaryRequester(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }
        if ($this->coRequesterService === null) {
            Response::abort($request, 500, 'TicketCoRequesterService ist nicht verfügbar.');
        }

        $newRequesterId = (int) $request->input('new_requester_user_id', 0);
        $keepPreviousPresent = $request->input('keep_previous_present') !== null;
        $keepPrevious = $keepPreviousPresent
            ? (string) $request->input('keep_previous_as_co_requester', '') === '1'
            : ((string) $request->input('keep_previous_as_co_requester', '1') === '1');
        $confidentialAck = (string) $request->input('confidential_acknowledged', '') === '1';

        try {
            $updated = $this->coRequesterService->changePrimaryRequester(new ChangePrimaryRequesterDto(
                ticketId:                  $ticketId,
                newRequesterUserId:        $newRequesterId,
                actorUserId:               $actorUserId,
                actorRole:                 $this->currentUserRole(),
                keepPreviousAsCoRequester: $keepPrevious,
                confidentialAcknowledged:  $confidentialAck,
                ipAddress:                 $request->ip(),
                userAgent:                 $request->userAgent(),
            ));
            Session::flash('success', Translator::trans('tickets.co_requesters.flash.primary_changed', [
                'name' => $updated->requesterName,
            ]));
        } catch (ValidationException|AuthorizationException|NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId . '#ticket-co-requesters-card');
    }

    private function resolveOnBehalfOfRequesterId(Request $request, int $actorUserId): int
    {
        if (Session::isReadOnlyRevisor() || $this->userRepository === null) {
            return $actorUserId;
        }

        $requestedId = (int) $request->input('on_behalf_of_user_id', 0);
        if ($requestedId <= 0 || $requestedId === $actorUserId) {
            return $actorUserId;
        }

        try {
            $targetUser = $this->userRepository->findById($requestedId);
            if ($targetUser !== null && $targetUser->isActive && !$targetUser->isAnonymized) {
                return $targetUser->id;
            }
        } catch (Throwable) {
        }

        return $actorUserId;
    }

    /**
     * @return list<int>
     */
    private function parseCoRequesterUserIds(Request $request): array
    {
        $raw = $request->input('co_requester_user_ids', []);
        if (is_string($raw) && trim($raw) !== '') {
            $raw = explode(',', $raw);
        }
        if (!is_array($raw)) {
            return [];
        }

        $ids = [];
        foreach ($raw as $val) {
            $uid = (int) $val;
            if ($uid > 0 && !in_array($uid, $ids, true)) {
                $ids[] = $uid;
            }
        }

        return $ids;
    }

    /**
     * Ermittelt die zulässigen Service-Center-IDs für vertraulichkeitsgefilterte Abfragen (Fail-Closed).
     *
     * @return list<int>|null null = globaler Lesezugriff (System-Admin, Revisor, service_center.view_all)
     */
    private function resolveAllowedServiceCenterIdsForUser(int $userId): ?array
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if ($roleSlug === 'admin' || Session::isReadOnlyRevisor() || Session::hasPermission('service_center.view_all')) {
            return null;
        }
        if ($this->serviceCenterService === null) {
            return [];
        }
        try {
            $ids = [];
            foreach ($this->serviceCenterService->listActiveCenters() as $sc) {
                if (!$sc->isConfidential) {
                    $ids[$sc->id] = $sc->id;
                }
            }
            if ($userId > 0) {
                foreach ($this->serviceCenterService->getCentersForUser($userId) as $assigned) {
                    $ids[$assigned->id] = $assigned->id;
                }
            }
            return array_values($ids);
        } catch (Throwable) {
            return [];
        }
    }

    private function canAccessConfidentialServiceCenter(?int $serviceCenterId, int $userId): bool
    {
        if ($serviceCenterId === null || $serviceCenterId <= 0) {
            return true;
        }
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if ($roleSlug === 'admin' || Session::isReadOnlyRevisor() || Session::hasPermission('service_center.view_all')) {
            return true;
        }
        if ($this->serviceCenterService === null) {
            return false;
        }
        try {
            $center = $this->serviceCenterService->getCenterById($serviceCenterId);
            if (!$center->isConfidential) {
                return true;
            }
            if ($userId <= 0) {
                return false;
            }
            foreach ($this->serviceCenterService->getCentersForUser($userId) as $assigned) {
                if ((int) $assigned->id === $serviceCenterId) {
                    return true;
                }
            }
            return false;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Löst das aktuelle Benutzer-Model für die Hauptmelder-Anzeige in den Ticket-Erfassungsmasken auf (F-115).
     *
     * @param list<\App\Models\User> $activeUsers
     */
    private function resolveCurrentUserForView(int $currentUserId, array $activeUsers): ?\App\Models\User
    {
        if ($currentUserId <= 0) {
            return null;
        }
        foreach ($activeUsers as $candidate) {
            if ($candidate->id === $currentUserId) {
                return $candidate;
            }
        }
        if ($this->userRepository !== null) {
            try {
                return $this->userRepository->findById($currentUserId);
            } catch (Throwable) {
                return null;
            }
        }
        return null;
    }

    private function resolveIncidentIntakeService(): IncidentIntakeService
    {
        if ($this->incidentIntakeService !== null) {
            return $this->incidentIntakeService;
        }
        return new IncidentIntakeService(
            pdo:              \App\Core\Database::getConnection(),
            ticketRepository: $this->ticketRepository,
        );
    }

    private function resolveIncidentIntakeAreaService(): IncidentIntakeAreaService
    {
        if ($this->incidentIntakeAreaService !== null) {
            return $this->incidentIntakeAreaService;
        }
        return new IncidentIntakeAreaService(\App\Core\Database::getConnection());
    }

    private function currentUserRole(): UserRole
    {
        $roleSlug = (string) Session::get('role_slug', UserRole::REQUESTER->value);
        if ($roleSlug === 'admin') {
            return UserRole::ADMIN;
        }
        $baseSlug = (string) Session::get('base_role', $roleSlug);
        if ($baseSlug === 'admin') {
            // Custom-Rollen mit base_role='admin' erhalten niemals Admin-Wildcard-Rechte
            return UserRole::TEAMLEAD;
        }
        return UserRole::tryFrom($baseSlug) ?? UserRole::REQUESTER;
    }
}
