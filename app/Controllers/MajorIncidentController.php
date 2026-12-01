<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\MajorIncident\AddTimelineEntryDto;
use App\DTOs\MajorIncident\AssignResponderDto;
use App\DTOs\MajorIncident\BroadcastStatusUpdateDto;
use App\DTOs\MajorIncident\CloseMajorIncidentDto;
use App\DTOs\MajorIncident\DeclareMajorIncidentDto;
use App\DTOs\MajorIncident\UpdateMajorIncidentStatusDto;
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
use Throwable;

final readonly class MajorIncidentController
{
    public function __construct(
        private MajorIncidentService $majorIncidentService,
        private MajorIncidentRepository $majorIncidentRepository,
        private ?TicketRepository $ticketRepository = null,
        private ?UserRepository $userRepository = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
    ) {}

    public function index(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('base_role', Session::get('role_slug', 'requester'));
        $hasGlobalView = Session::hasPermission('major_incident.view') || $roleSlug === 'admin';
        $isResponder = $this->majorIncidentRepository->isUserResponderInAnyMajorIncident($userId);

        if (!$hasGlobalView && !$isResponder) {
            Session::flash('error', 'Zugriff verweigert: Du hast keine Berechtigung für das Krisen-Cockpit.');
            Response::redirect('/tickets');
            return;
        }

        $statusFilter = trim((string) $request->input('status', 'active_only'));
        $page = max(1, (int) $request->input('page', 1));
        $limit = 25;
        $offset = ($page - 1) * $limit;

        $incidents = $this->majorIncidentService->listMajorIncidents(
            status: $statusFilter !== '' ? $statusFilter : null,
            limit: $limit,
            offset: $offset
        );
        $totalCount = $this->majorIncidentService->countMajorIncidents(
            status: $statusFilter !== '' ? $statusFilter : null
        );

        $incidents = array_values(array_filter(
            $incidents,
            function (MajorIncident $mi) use ($hasGlobalView, $userId): bool {
                if (!$hasGlobalView && $this->majorIncidentRepository->findResponder($mi->id, $userId) === null) {
                    return false;
                }
                return $this->canAccessTicketCenter($mi->ticketId, $userId);
            }
        ));
        if (!$hasGlobalView || count($incidents) < $totalCount) {
            $totalCount = count($incidents);
        }

        $statusCounts = $this->majorIncidentService->getStatusCounts();
        $avgMttr = $this->majorIncidentService->getAverageMttrMinutes();

        View::render('major_incidents/index', [
            'pageTitle'    => 'Major Incident Management (MIM) – Krisen-Cockpit',
            'incidents'    => $incidents,
            'totalCount'   => $totalCount,
            'statusCounts' => $statusCounts,
            'statusFilter' => $statusFilter,
            'avgMttr'      => $avgMttr,
            'currentPage'  => $page,
            'totalPages'   => max(1, (int) ceil($totalCount / $limit)),
        ]);
    }

    public function declareMajor(Request $request, string $id): void
    {
        $ticketId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if (!$this->canAccessTicketCenter($ticketId, $actorUserId)) {
            Response::abort($request, 403, 'Zugriff verweigert: Vertrauliches Service-Center.');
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
        $syncStatusPage = $request->input('sync_status_page') !== null;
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

            Session::flash('success', "🚨 Major Incident #{$mi->id} erfolgreich ausgerufen! Der War-Room ist aktiv.");
            Response::redirect("/major-incidents/{$mi->id}/war-room");
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect("/tickets/{$ticketId}");
        } catch (Throwable $e) {
            Session::flash('error', "Fehler beim Ausrufen des Major Incidents: " . $e->getMessage());
            Response::redirect("/tickets/{$ticketId}");
        }
    }

    public function warRoom(Request $request, string $id): void
    {
        $miId = (int) $id;
        $userId = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('base_role', Session::get('role_slug', 'requester'));
        $hasGlobalView = Session::hasPermission('major_incident.view') || $roleSlug === 'admin';
        $isResponder = $this->majorIncidentRepository->findResponder($miId, $userId) !== null;

        if (!$hasGlobalView && !$isResponder) {
            Session::flash('error', 'Zugriff verweigert: Du bist kein zugewiesener Responder für diesen War-Room.');
            Response::redirect('/tickets');
            return;
        }

        $incident = $this->majorIncidentService->getMajorIncident($miId);
        if ($incident === null) {
            Session::flash('error', "Major Incident #{$miId} nicht gefunden.");
            Response::redirect('/major-incidents');
            return;
        }
        if (!$this->canAccessTicketCenter($incident->ticketId, $userId)) {
            Response::abort($request, 403, 'Zugriff verweigert: Vertrauliches Service-Center.');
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

        View::render('major_incidents/war_room', [
            'pageTitle'      => "War-Room: {$incident->ticketNumber} – " . ($incident->ticketTitle ?? 'Großstörung'),
            'incident'       => $incident,
            'timeline'       => $timeline,
            'currentSort'    => $sort,
            'responders'     => $responders,
            'ticket'         => $ticket,
            'availableStaff' => $availableStaff,
            'eventTypes'     => MajorIncidentEventType::cases(),
            'responderRoles' => MIMResponderRole::cases(),
            'statuses'       => MajorIncidentStatus::cases(),
        ]);
    }

    public function addTimeline(Request $request, string $id): void
    {
        $miId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('base_role', Session::get('role_slug', 'requester'));
        $hasContribute = Session::hasPermission('major_incident.contribute') || $roleSlug === 'admin';
        $isResponder = $this->majorIncidentRepository->findResponder($miId, $actorUserId) !== null;

        if (!$hasContribute && !$isResponder) {
            Session::flash('error', 'Zugriff verweigert: Du bist nicht berechtigt, im War-Room-Protokoll zu schreiben.');
            Response::redirect("/major-incidents/{$miId}/war-room");
            return;
        }
        if (!$this->canAccessMajorIncident($miId, $actorUserId)) {
            Response::abort($request, 403, 'Zugriff verweigert: Vertrauliches Service-Center.');
            return;
        }

        $message = trim((string) $request->input('message', ''));
        $eventTypeStr = (string) $request->input('event_type', MajorIncidentEventType::STATUS_UPDATE->value);
        $eventType = MajorIncidentEventType::tryFrom($eventTypeStr) ?? MajorIncidentEventType::STATUS_UPDATE;
        $canPin = Session::hasPermission('major_incident.manage') || $roleSlug === 'admin';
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

            Session::flash('success', 'Eintrag im War-Room-Protokoll erfasst.');
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Erfassen: ' . $e->getMessage());
        }

        Response::redirect("/major-incidents/{$miId}/war-room");
    }

    public function togglePin(Request $request, string $id, string $entryId): void
    {
        $miId = (int) $id;
        $entryIdx = (int) $entryId;
        $actorUserId = (int) Session::get('user_id', 0);
        if (!$this->canAccessMajorIncident($miId, $actorUserId)) {
            Response::abort($request, 403, 'Zugriff verweigert: Vertrauliches Service-Center.');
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
            Session::flash('success', $isPinned ? 'Eintrag angepinnt.' : 'Eintrag gelöst.');
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler: ' . $e->getMessage());
        }

        Response::redirect("/major-incidents/{$miId}/war-room");
    }

    public function broadcast(Request $request, string $id): void
    {
        $miId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if (!$this->canAccessMajorIncident($miId, $actorUserId)) {
            Response::abort($request, 403, 'Zugriff verweigert: Vertrauliches Service-Center.');
            return;
        }
        $message = trim((string) $request->input('message', ''));
        $interval = (int) $request->input('next_broadcast_minutes', 30);
        $statusStr = (string) $request->input('status_update', '');
        $statusUpdate = $statusStr !== '' ? MajorIncidentStatus::tryFrom($statusStr) : null;
        $syncStatusPage = $request->input('sync_status_page') !== null;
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

            Session::flash('success', '📢 Stakeholder-Broadcast erfolgreich übermittelt.');
        } catch (Throwable $e) {
            Session::flash('error', 'Broadcast-Fehler: ' . $e->getMessage());
        }

        Response::redirect("/major-incidents/{$miId}/war-room");
    }

    public function updateStatus(Request $request, string $id): void
    {
        $miId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if (!$this->canAccessMajorIncident($miId, $actorUserId)) {
            Response::abort($request, 403, 'Zugriff verweigert: Vertrauliches Service-Center.');
            return;
        }
        $newStatusStr = (string) $request->input('status', '');
        $newStatus = MajorIncidentStatus::tryFrom($newStatusStr);
        $note = trim((string) $request->input('note', ''));

        if ($newStatus === null) {
            Session::flash('error', 'Ungültiger Status.');
            Response::redirect("/major-incidents/{$miId}/war-room");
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

            Session::flash('success', "Status auf '{$newStatus->label()}' aktualisiert.");
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Statuswechsel: ' . $e->getMessage());
        }

        Response::redirect("/major-incidents/{$miId}/war-room");
    }

    public function addResponder(Request $request, string $id): void
    {
        $miId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if (!$this->canAccessMajorIncident($miId, $actorUserId)) {
            Response::abort($request, 403, 'Zugriff verweigert: Vertrauliches Service-Center.');
            return;
        }
        $userId = (int) $request->input('user_id', 0);
        $roleStr = (string) $request->input('role', MIMResponderRole::TECH_LEAD->value);
        $role = MIMResponderRole::tryFrom($roleStr) ?? MIMResponderRole::TECH_LEAD;

        if ($userId <= 0) {
            Session::flash('error', 'Bitte einen gültigen Benutzer auswählen.');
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

            Session::flash('success', 'Swarm-Mitglied erfolgreich hinzugefügt.');
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Hinzufügen: ' . $e->getMessage());
        }

        Response::redirect("/major-incidents/{$miId}/war-room");
    }

    public function removeResponder(Request $request, string $id, string $userId): void
    {
        $miId = (int) $id;
        $uId = (int) $userId;
        $actorUserId = (int) Session::get('user_id', 0);
        if (!$this->canAccessMajorIncident($miId, $actorUserId)) {
            Response::abort($request, 403, 'Zugriff verweigert: Vertrauliches Service-Center.');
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

            Session::flash('success', 'Mitglied aus dem Swarm-Team entfernt.');
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Entfernen: ' . $e->getMessage());
        }

        Response::redirect("/major-incidents/{$miId}/war-room");
    }

    public function pir(Request $request, string $id): void
    {
        $miId = (int) $id;
        $userId = (int) Session::get('user_id', 0);
        if (!$this->canAccessMajorIncident($miId, $userId)) {
            Response::abort($request, 403, 'Zugriff verweigert: Vertrauliches Service-Center.');
            return;
        }

        try {
            $report = $this->majorIncidentService->generatePirReport($miId);
        } catch (NotFoundException) {
            Session::flash('error', "Major Incident #{$miId} nicht gefunden.");
            Response::redirect('/major-incidents');
        }

        View::render('major_incidents/pir', [
            'pageTitle' => "Post-Incident Review (PIR) – {$report['majorIncident']->ticketNumber}",
            'report'    => $report,
        ]);
    }

    public function savePir(Request $request, string $id): void
    {
        $miId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if (!$this->canAccessMajorIncident($miId, $actorUserId)) {
            Response::abort($request, 403, 'Zugriff verweigert: Vertrauliches Service-Center.');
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

            Session::flash('success', '🏁 Post-Incident Review freigegeben und Major Incident abgeschlossen.');
            Response::redirect("/major-incidents/{$miId}/pir");
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Abschließen: ' . $e->getMessage());
            Response::redirect("/major-incidents/{$miId}/pir");
        }
    }

    private function canAccessMajorIncident(int $miId, int $userId): bool
    {
        $mi = $this->majorIncidentService->getMajorIncident($miId);
        if ($mi === null) {
            return true;
        }
        return $this->canAccessTicketCenter($mi->ticketId, $userId);
    }

    private function canAccessTicketCenter(int $ticketId, int $userId): bool
    {
        $baseRole = (string) Session::get('base_role', Session::get('role_slug', 'requester'));
        if (in_array($baseRole, ['admin', 'revisor'], true) || Session::hasPermission('service_center.view_all')) {
            return true;
        }
        if ($this->ticketRepository === null || $this->serviceCenterRepository === null) {
            return true;
        }
        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null || $ticket->serviceCenterId <= 0) {
            return true;
        }
        $sc = $this->serviceCenterRepository->findById($ticket->serviceCenterId);
        if ($sc === null || !$sc->isConfidential) {
            return true;
        }
        return $userId > 0 && $this->serviceCenterRepository->isUserAssignedToCenter($sc->id, $userId);
    }
}
