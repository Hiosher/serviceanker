<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\MajorIncident\AddTimelineEntryDto;
use App\DTOs\MajorIncident\AssignResponderDto;
use App\DTOs\MajorIncident\BroadcastStatusUpdateDto;
use App\DTOs\MajorIncident\CloseMajorIncidentDto;
use App\DTOs\MajorIncident\DeclareMajorIncidentDto;
use App\DTOs\MajorIncident\UpdateMajorIncidentStatusDto;
use App\DTOs\PaginationDto;
use App\Enums\MajorIncidentEventType;
use App\Enums\MajorIncidentStatus;
use App\Enums\MIMResponderRole;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\MajorIncident;
use App\Repositories\MajorIncidentRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\MajorIncidentService;
use App\Services\ServiceCenterScopeService;
use Throwable;

final readonly class MajorIncidentController
{
    public function __construct(
        private MajorIncidentService $majorIncidentService,
        private MajorIncidentRepository $majorIncidentRepository,
        private ?TicketRepository $ticketRepository = null,
        private ?UserRepository $userRepository = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?ServiceCenterScopeService $scopeService = null,
    ) {}

    public function index(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $isSystemAdmin = ((string) Session::get('role_slug', 'requester') === 'admin');
        $hasGlobalView = Session::hasPermission('major_incident.view') || $isSystemAdmin;
        $isResponder = $this->majorIncidentRepository->isUserResponderInAnyMajorIncident($userId);

        if (!$hasGlobalView && !$isResponder) {
            Session::flash('error', Translator::trans('problems.major_incidents.messages.cockpit_denied'));
            Response::redirect('/tickets');
            return;
        }

        $statusFilter = trim((string) $request->input('status', 'active_only'));

        // ACL- und Vertraulichkeitsfilterung erfolgt vor dem Seiten-Slicing für konsistente Seitenzahlen (F-101)
        $allIncidents = $this->majorIncidentService->listMajorIncidents(
            status: $statusFilter !== '' ? $statusFilter : null,
            limit:  500,
            offset: 0,
        );
        $visibleIncidents = array_values(array_filter(
            $allIncidents,
            function (MajorIncident $mi) use ($hasGlobalView, $userId): bool {
                if (!$hasGlobalView && $this->majorIncidentRepository->findResponder($mi->id, $userId) === null) {
                    return false;
                }
                return $this->canAccessTicketCenter($mi->ticketId, $userId);
            }
        ));

        $paged = PaginationDto::paginateArray(
            allItems:        $visibleIncidents,
            request:         $request,
            basePath:        '/major-incidents',
            queryParams:     ['status' => $statusFilter !== 'active_only' ? $statusFilter : ''],
            autoModeEnabled: true,
            viewportKey:     'major_incidents',
        );
        $incidents = $paged['items'];
        $pagination = $paged['pagination'];
        $totalCount = $pagination->totalItems;

        // SA-M14: Status-Zähler & MTTR strikt aus den für diesen Benutzer sichtbaren Major Incidents berechnen (kein Leak vertraulicher Center)
        $statusCounts = [
            'total'       => 0,
            'all'         => 0,
            'active'      => 0,
            'mitigated'   => 0,
            'monitoring'  => 0,
            'resolved'    => 0,
            'closed'      => 0,
            'active_open' => 0,
        ];
        $mttrValues = [];
        $allVisibleForCounts = array_values(array_filter(
            $this->majorIncidentService->listMajorIncidents('all', 500, 0),
            function (MajorIncident $mi) use ($hasGlobalView, $userId): bool {
                if (!$hasGlobalView && $this->majorIncidentRepository->findResponder($mi->id, $userId) === null) {
                    return false;
                }
                return $this->canAccessTicketCenter($mi->ticketId, $userId);
            }
        ));
        foreach ($allVisibleForCounts as $vmi) {
            $st = $vmi->currentStatus->value;
            if (isset($statusCounts[$st])) {
                $statusCounts[$st]++;
            }
            $statusCounts['total']++;
            $statusCounts['all']++;
            if ($vmi->currentStatus->isActive()) {
                $statusCounts['active_open']++;
            }
            $mttr = $vmi->getMttrMinutes();
            if ($mttr !== null && $mttr >= 0) {
                $mttrValues[] = $mttr;
            }
        }
        $avgMttr = $mttrValues !== [] ? round(array_sum($mttrValues) / count($mttrValues), 1) : null;

        View::render('major_incidents/index', [
            'pageTitle'    => Translator::trans('problems.major_incidents.page_titles.index'),
            'incidents'    => $incidents,
            'totalCount'   => $totalCount,
            'statusCounts' => $statusCounts,
            'statusFilter' => $statusFilter,
            'avgMttr'      => $avgMttr,
            'currentPage'  => $pagination->page,
            'totalPages'   => $pagination->totalPages(),
            'pagination'   => $pagination,
        ]);
    }

    public function declareMajor(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if (!$this->canAccessTicketCenter($ticketId, $actorUserId)) {
            Response::abort($request, 403, Translator::trans('problems.major_incidents.messages.confidential_center_denied'));
            return;
        }

        $businessImpact = trim((string) $request->input('business_impact', ''));
        $bridgeUrl = trim((string) $request->input('bridge_url', ''));
        $commanderUserId = (int) $request->input('commander_user_id', $actorUserId);
        if ($commanderUserId <= 0) {
            $commanderUserId = $actorUserId;
        }

        $broadcastInterval = (int) $request->input('broadcast_interval_minutes', 30);
        $initialMessage = trim((string) $request->input('initial_message', ''));
        $isConfidential = $this->isTicketConfidential($ticketId);
        $syncStatusPage = !$isConfidential && $request->input('sync_status_page') !== null;
        $broadcastWebhook = $request->input('broadcast_webhook') !== null;

        try {
            $dto = new DeclareMajorIncidentDto(
                ticketId: $ticketId,
                commanderUserId: $commanderUserId,
                businessImpact: $businessImpact,
                bridgeUrl: $bridgeUrl !== '' ? $bridgeUrl : null,
                nextBroadcastMinutes: $broadcastInterval > 0 ? $broadcastInterval : 30,
                initialMessage: $initialMessage !== '' ? $initialMessage : null,
                autoSetP1: true,
                syncStatusPage: $syncStatusPage,
                broadcastWebhook: $broadcastWebhook
            );

            $mi = $this->majorIncidentService->declareMajorIncident(
                dto: $dto,
                actorUserId: $actorUserId,
                ip: $request->ip(),
                ua: $request->userAgent()
            );

            Session::flash('success', Translator::trans('problems.major_incidents.messages.declared', ['id' => $mi->id]));
            Response::redirect("/major-incidents/{$mi->id}/war-room");
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect("/tickets/{$ticketId}");
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.major_incidents.messages.declare_error', ['message' => $e->getMessage()]));
            Response::redirect("/tickets/{$ticketId}");
        }
    }

    public function warRoom(Request $request, string $id): void
    {
        $miId = (int) $id;
        $userId = (int) Session::get('user_id', 0);
        $isSystemAdmin = ((string) Session::get('role_slug', 'requester') === 'admin');
        $hasGlobalView = Session::hasPermission('major_incident.view') || $isSystemAdmin;
        $isResponder = $this->majorIncidentRepository->findResponder($miId, $userId) !== null;

        if (!$hasGlobalView && !$isResponder) {
            Session::flash('error', Translator::trans('problems.major_incidents.messages.war_room_denied'));
            Response::redirect('/tickets');
            return;
        }

        $incident = $this->majorIncidentService->getMajorIncident($miId);
        if ($incident === null) {
            Session::flash('error', Translator::trans('problems.major_incidents.messages.not_found', ['id' => $miId]));
            Response::redirect('/major-incidents');
            return;
        }
        if (!$this->canAccessTicketCenter($incident->ticketId, $userId)) {
            Response::abort($request, 403, Translator::trans('problems.major_incidents.messages.confidential_center_denied'));
            return;
        }

        $sort = (string) $request->input('sort', 'pinned_first');
        if (!in_array($sort, ['pinned_first', 'desc', 'asc'], true)) {
            $sort = 'pinned_first';
        }

        $timeline = $this->majorIncidentService->getTimeline($miId, false, $sort);
        $responders = $this->majorIncidentService->getResponders($miId);
        $ticket = $this->ticketRepository?->findById($incident->ticketId);

        $availableStaff = $this->userRepository?->findAssignableStaff() ?? [];
        $isConfidentialCenter = $this->isTicketConfidential($incident->ticketId);
        $currentRoleSlug = (string) Session::get('role_slug', 'requester');
        $canLeadIncidentCenter = ($currentRoleSlug === 'admin')
            || (
                $ticket !== null
                && !Session::isReadOnlyRevisor()
                && ($this->scopeService === null || $this->scopeService->canLeadCenter($userId, $currentRoleSlug, $ticket->serviceCenterId, false))
            );

        View::render('major_incidents/war_room', [
            'pageTitle'             => Translator::trans('problems.major_incidents.page_titles.war_room', [
                'number' => $incident->ticketNumber ?? '',
                'title'  => $incident->ticketTitle ?? Translator::trans('problems.major_incidents.common.major_incident_fallback'),
            ]),
            'incident'              => $incident,
            'timeline'              => $timeline,
            'currentSort'           => $sort,
            'responders'            => $responders,
            'ticket'                => $ticket,
            'availableStaff'        => $availableStaff,
            'eventTypes'            => MajorIncidentEventType::cases(),
            'responderRoles'        => MIMResponderRole::cases(),
            'statuses'              => MajorIncidentStatus::cases(),
            'isConfidentialCenter'  => $isConfidentialCenter,
            'canLeadIncidentCenter' => $canLeadIncidentCenter,
        ]);
    }

    public function addTimeline(Request $request, string $id): void
    {
        $miId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $isSystemAdmin = ((string) Session::get('role_slug', 'requester') === 'admin');
        $hasContribute = Session::hasPermission('major_incident.contribute') || $isSystemAdmin;
        $isResponder = $this->majorIncidentRepository->findResponder($miId, $actorUserId) !== null;

        if (!$hasContribute && !$isResponder) {
            Session::flash('error', Translator::trans('problems.major_incidents.messages.contribute_denied'));
            Response::redirect("/major-incidents/{$miId}/war-room");
            return;
        }
        if (!$this->canAccessMajorIncident($miId, $actorUserId)) {
            Response::abort($request, 403, Translator::trans('problems.major_incidents.messages.confidential_center_denied'));
            return;
        }

        $message = trim((string) $request->input('message', ''));
        $eventTypeStr = (string) $request->input('event_type', MajorIncidentEventType::STATUS_UPDATE->value);
        $eventType = MajorIncidentEventType::tryFrom($eventTypeStr) ?? MajorIncidentEventType::STATUS_UPDATE;
        $canPin = Session::hasPermission('major_incident.manage') || $isSystemAdmin;
        $isPinned = $canPin && $request->input('is_pinned') !== null;

        try {
            $dto = new AddTimelineEntryDto(
                majorIncidentId: $miId,
                userId: $actorUserId,
                eventType: $eventType,
                message: $message,
                isPinned: $isPinned
            );

            $this->majorIncidentService->addTimelineEntry(
                dto: $dto,
                ip: $request->ip(),
                ua: $request->userAgent()
            );

            Session::flash('success', Translator::trans('problems.major_incidents.messages.timeline_added'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.major_incidents.messages.timeline_add_error', ['message' => $e->getMessage()]));
        }

        Response::redirect("/major-incidents/{$miId}/war-room");
    }

    public function togglePin(Request $request, string $id, string $entryId): void
    {
        $miId = (int) $id;
        $entryIdx = (int) $entryId;
        $actorUserId = (int) Session::get('user_id', 0);
        if (!$this->canAccessMajorIncident($miId, $actorUserId)) {
            Response::abort($request, 403, Translator::trans('problems.major_incidents.messages.confidential_center_denied'));
            return;
        }
        $isPinned = (bool) $request->input('is_pinned', false);

        try {
            $this->majorIncidentService->togglePinEntry(
                majorIncidentId: $miId,
                entryId: $entryIdx,
                isPinned: $isPinned,
                actorUserId: $actorUserId,
                ip: $request->ip(),
                ua: $request->userAgent()
            );
            Session::flash('success', Translator::trans(
                $isPinned ? 'problems.major_incidents.messages.entry_pinned' : 'problems.major_incidents.messages.entry_unpinned'
            ));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.messages.generic_error', ['message' => $e->getMessage()]));
        }

        Response::redirect("/major-incidents/{$miId}/war-room");
    }

    public function broadcast(Request $request, string $id): void
    {
        $miId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if (!$this->canAccessMajorIncident($miId, $actorUserId)) {
            Response::abort($request, 403, Translator::trans('problems.major_incidents.messages.confidential_center_denied'));
            return;
        }
        $message = trim((string) $request->input('message', ''));
        $interval = (int) $request->input('next_broadcast_minutes', 30);
        $statusStr = (string) $request->input('status_update', '');
        $statusUpdate = $statusStr !== '' ? MajorIncidentStatus::tryFrom($statusStr) : null;
        if ($statusUpdate === MajorIncidentStatus::CLOSED) {
            $statusUpdate = null;
        }
        $miObj = $this->majorIncidentService->getMajorIncident($miId);
        $isConfidential = $miObj !== null && $this->isTicketConfidential($miObj->ticketId);
        $syncStatusPage = !$isConfidential && $request->input('sync_status_page') !== null;
        $broadcastWebhook = $request->input('broadcast_webhook') !== null;

        try {
            $dto = new BroadcastStatusUpdateDto(
                majorIncidentId: $miId,
                userId: $actorUserId,
                message: $message,
                nextBroadcastMinutes: $interval > 0 ? $interval : 30,
                statusUpdate: $statusUpdate,
                syncStatusPage: $syncStatusPage,
                broadcastWebhook: $broadcastWebhook
            );

            $this->majorIncidentService->broadcastStatus(
                dto: $dto,
                ip: $request->ip(),
                ua: $request->userAgent()
            );

            Session::flash('success', Translator::trans('problems.major_incidents.messages.broadcast_sent'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.major_incidents.messages.broadcast_error', ['message' => $e->getMessage()]));
        }

        Response::redirect("/major-incidents/{$miId}/war-room");
    }

    public function updateStatus(Request $request, string $id): void
    {
        $miId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if (!$this->canAccessMajorIncident($miId, $actorUserId)) {
            Response::abort($request, 403, Translator::trans('problems.major_incidents.messages.confidential_center_denied'));
            return;
        }
        $newStatusStr = (string) $request->input('status', '');
        $newStatus = MajorIncidentStatus::tryFrom($newStatusStr);
        $note = trim((string) $request->input('note', ''));

        if ($newStatus === null) {
            Session::flash('error', Translator::trans('problems.major_incidents.messages.invalid_status'));
            Response::redirect("/major-incidents/{$miId}/war-room");
            return;
        }
        if ($newStatus === MajorIncidentStatus::CLOSED) {
            Session::flash('error', Translator::trans('problems.major_incidents.messages.close_via_pir_required'));
            Response::redirect("/major-incidents/{$miId}/pir");
            return;
        }

        try {
            $dto = new UpdateMajorIncidentStatusDto(
                majorIncidentId: $miId,
                newStatus: $newStatus,
                userId: $actorUserId,
                note: $note !== '' ? $note : null
            );

            $this->majorIncidentService->updateStatus(
                dto: $dto,
                ip: $request->ip(),
                ua: $request->userAgent()
            );

            Session::flash('success', Translator::trans('problems.major_incidents.messages.status_updated', ['status' => $newStatus->label()]));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.major_incidents.messages.status_change_error', ['message' => $e->getMessage()]));
        }

        Response::redirect("/major-incidents/{$miId}/war-room");
    }

    public function addResponder(Request $request, string $id): void
    {
        $miId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if (!$this->canAccessMajorIncident($miId, $actorUserId)) {
            Response::abort($request, 403, Translator::trans('problems.major_incidents.messages.confidential_center_denied'));
            return;
        }
        $userId = (int) $request->input('user_id', 0);
        $roleStr = (string) $request->input('role', MIMResponderRole::TECH_LEAD->value);
        $role = MIMResponderRole::tryFrom($roleStr) ?? MIMResponderRole::TECH_LEAD;

        if ($userId <= 0) {
            Session::flash('error', Translator::trans('problems.major_incidents.messages.select_valid_user'));
            Response::redirect("/major-incidents/{$miId}/war-room");
        }

        try {
            $dto = new AssignResponderDto(
                majorIncidentId: $miId,
                userId: $userId,
                role: $role,
                assignedByUserId: $actorUserId
            );

            $this->majorIncidentService->addResponder(
                dto: $dto,
                ip: $request->ip(),
                ua: $request->userAgent()
            );

            Session::flash('success', Translator::trans('problems.major_incidents.messages.responder_added'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.major_incidents.messages.responder_add_error', ['message' => $e->getMessage()]));
        }

        Response::redirect("/major-incidents/{$miId}/war-room");
    }

    public function removeResponder(Request $request, string $id, string $userId): void
    {
        $miId = (int) $id;
        $uId = (int) $userId;
        $actorUserId = (int) Session::get('user_id', 0);
        if (!$this->canAccessMajorIncident($miId, $actorUserId)) {
            Response::abort($request, 403, Translator::trans('problems.major_incidents.messages.confidential_center_denied'));
            return;
        }

        try {
            $this->majorIncidentService->removeResponder(
                majorIncidentId: $miId,
                userId: $uId,
                actorUserId: $actorUserId,
                ip: $request->ip(),
                ua: $request->userAgent()
            );

            Session::flash('success', Translator::trans('problems.major_incidents.messages.responder_removed'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.major_incidents.messages.responder_remove_error', ['message' => $e->getMessage()]));
        }

        Response::redirect("/major-incidents/{$miId}/war-room");
    }

    public function pir(Request $request, string $id): void
    {
        $miId = (int) $id;
        $userId = (int) Session::get('user_id', 0);
        if (!$this->canAccessMajorIncident($miId, $userId)) {
            Response::abort($request, 403, Translator::trans('problems.major_incidents.messages.confidential_center_denied'));
            return;
        }

        try {
            $report = $this->majorIncidentService->generatePirReport($miId);
        } catch (NotFoundException) {
            Session::flash('error', Translator::trans('problems.major_incidents.messages.not_found', ['id' => $miId]));
            Response::redirect('/major-incidents');
        }

        View::render('major_incidents/pir', [
            'pageTitle' => Translator::trans('problems.major_incidents.page_titles.pir', [
                'number' => $report['majorIncident']->ticketNumber ?? '',
            ]),
            'report'    => $report,
        ]);
    }

    public function savePir(Request $request, string $id): void
    {
        $miId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if (!$this->canAccessMajorIncident($miId, $actorUserId)) {
            Response::abort($request, 403, Translator::trans('problems.major_incidents.messages.confidential_center_denied'));
            return;
        }
        $pirSummary = trim((string) $request->input('pir_summary', ''));
        $closeBasisTicket = $request->input('close_basis_ticket') !== null;

        try {
            $dto = new CloseMajorIncidentDto(
                majorIncidentId: $miId,
                userId: $actorUserId,
                pirSummary: $pirSummary,
                closeBasisTicket: $closeBasisTicket
            );

            $this->majorIncidentService->closeMajorIncident(
                dto: $dto,
                ip: $request->ip(),
                ua: $request->userAgent()
            );

            Session::flash('success', Translator::trans('problems.major_incidents.messages.pir_closed'));
            Response::redirect("/major-incidents/{$miId}/pir");
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.major_incidents.messages.close_error', ['message' => $e->getMessage()]));
            Response::redirect("/major-incidents/{$miId}/pir");
        }
    }

    private function canAccessMajorIncident(int $miId, int $userId): bool
    {
        $mi = $this->majorIncidentService->getMajorIncident($miId);
        if ($mi === null) {
            return false;
        }
        return $this->canAccessTicketCenter($mi->ticketId, $userId);
    }

    private function canAccessTicketCenter(int $ticketId, int $userId): bool
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if ($roleSlug === 'admin' || Session::isReadOnlyRevisor() || Session::hasPermission('service_center.view_all')) {
            return true;
        }
        if ($this->ticketRepository === null || $this->serviceCenterRepository === null) {
            return false;
        }
        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null || $ticket->serviceCenterId <= 0) {
            return false;
        }
        $sc = $this->serviceCenterRepository->findById($ticket->serviceCenterId);
        if ($sc === null) {
            return false;
        }
        if (!$sc->isConfidential) {
            return true;
        }
        return $userId > 0 && $this->serviceCenterRepository->isUserAssignedToCenter($sc->id, $userId);
    }

    private function isTicketConfidential(int $ticketId): bool
    {
        if ($this->ticketRepository === null || $this->serviceCenterRepository === null) {
            return false;
        }
        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null || $ticket->serviceCenterId <= 0) {
            return false;
        }
        $sc = $this->serviceCenterRepository->findById($ticket->serviceCenterId);
        return $sc !== null && $sc->isConfidential;
    }
}
