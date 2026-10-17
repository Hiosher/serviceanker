<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\AddTicketCommentDto;
use App\DTOs\AssignTicketDto;
use App\DTOs\ChangeTicketStatusDto;
use App\DTOs\CreateIncidentDto;
use App\DTOs\CreateServiceRequestDto;
use App\DTOs\TicketFilterDto;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\InvalidStateTransitionException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Services\TicketService;
use ValueError;

/**
 * Web-Controller für das ITIL-Ticketing (Incident Management, Service Request Fulfillment,
 * Statusübergänge, Kommentare und sichere Dateianhänge) gemäß Architekturregel 4.
 */
final readonly class TicketController
{
    public function __construct(
        private TicketService $ticketService,
    ) {}

    public function index(Request $request): void
    {
        $userId     = (int) Session::get('user_id', 0);
        $canViewAll = Session::hasPermission('ticket.view.all');

        $typeRaw     = trim((string) $request->input('type', ''));
        $statusRaw   = trim((string) $request->input('status', ''));
        $priorityRaw = trim((string) $request->input('priority', ''));
        $searchQuery = trim((string) $request->input('q', ''));

        $filter = new TicketFilterDto(
            type:        $typeRaw !== '' ? TicketType::tryFrom($typeRaw) : null,
            status:      $statusRaw !== '' ? TicketStatus::tryFrom($statusRaw) : null,
            priority:    $priorityRaw !== '' ? Priority::tryFrom($priorityRaw) : null,
            searchQuery: $searchQuery !== '' ? $searchQuery : null,
            limit:       100,
        );

        $tickets = $this->ticketService->listTicketsForUser($filter, $userId, $canViewAll);
        $stats   = $this->ticketService->getSummaryStatsForUser($userId, $canViewAll);

        View::render('tickets/index', [
            'pageTitle'  => $canViewAll
                ? 'Ticket-Queue (Incidents & Service Requests) – ServiceAnker'
                : 'Meine Tickets (Self-Service) – ServiceAnker',
            'tickets'    => $tickets,
            'stats'      => $stats,
            'filter'     => $filter,
            'canViewAll' => $canViewAll,
        ]);
    }

    public function createIncident(Request $request): void
    {
        View::render('tickets/create_incident', [
            'pageTitle'  => 'Neue Störung melden (Incident Management) – ServiceAnker',
            'impacts'    => Impact::cases(),
            'urgencies'  => Urgency::cases(),
            'categories' => [
                'Netzwerk & VPN',
                'Arbeitsplatz & Hardware',
                'Server & Cloud-Infrastruktur',
                'E-Mail & Kommunikation',
                'ERP & Fachanwendungen',
                'IT-Sicherheit & Zugriff',
            ],
        ]);
    }

    public function storeIncident(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        try {
            $impact  = Impact::from((string) $request->input('impact', Impact::MEDIUM->value));
            $urgency = Urgency::from((string) $request->input('urgency', Urgency::MEDIUM->value));
        } catch (ValueError) {
            Session::flash('error', 'Ungültige Auswahl für Auswirkung (Impact) oder Dringlichkeit (Urgency).');
            Response::redirect('/tickets/create-incident');
        }

        $dto = new CreateIncidentDto(
            title:       (string) $request->input('title', ''),
            description: (string) $request->input('description', ''),
            category:    (string) $request->input('category', ''),
            impact:      $impact,
            urgency:     $urgency,
            requesterId: $userId,
            attachment:  $request->file('attachment'),
            ipAddress:   $request->ip(),
            userAgent:   $request->userAgent(),
        );

        try {
            $ticket = $this->ticketService->createIncident($dto);
            Session::flash(
                'success',
                "Incident {$ticket->ticketNumber} ({$ticket->priority->label()}) wurde erfolgreich erfasst."
            );
            Response::redirect('/tickets/' . $ticket->id);
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/tickets/create-incident');
        }
    }

    public function createRequest(Request $request): void
    {
        $catalogItems = $this->ticketService->listActiveCatalogItems();
        $selectedCatalogId = (int) $request->input('catalog_item_id', $catalogItems[0]->id ?? 0);

        View::render('tickets/create_request', [
            'pageTitle'         => 'Neue Service-Anfrage (Service Request) – ServiceAnker',
            'catalogItems'      => $catalogItems,
            'selectedCatalogId' => $selectedCatalogId,
            'urgencies'         => Urgency::cases(),
        ]);
    }

    public function storeRequest(Request $request): void
    {
        $userId        = (int) Session::get('user_id', 0);
        $catalogItemId = (int) $request->input('catalog_item_id', 0);

        try {
            $urgency = Urgency::from((string) $request->input('urgency', Urgency::MEDIUM->value));
        } catch (ValueError) {
            Session::flash('error', 'Ungültige Auswahl für die Dringlichkeit.');
            Response::redirect('/tickets/create-request?catalog_item_id=' . $catalogItemId);
        }

        $rawCustomFields = $request->input('custom_fields', []);
        $customFields = is_array($rawCustomFields) ? $rawCustomFields : [];

        $dto = new CreateServiceRequestDto(
            catalogItemId: $catalogItemId,
            title:         (string) $request->input('title', ''),
            description:   (string) $request->input('description', ''),
            urgency:       $urgency,
            customFields:  $customFields,
            requesterId:   $userId,
            attachment:    $request->file('attachment'),
            ipAddress:     $request->ip(),
            userAgent:     $request->userAgent(),
        );

        try {
            $ticket = $this->ticketService->createServiceRequest($dto);
            Session::flash(
                'success',
                "Service Request {$ticket->ticketNumber} wurde erfolgreich über den Service-Katalog eingereicht."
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
        $canViewAll = Session::hasPermission('ticket.view.all');

        try {
            $details = $this->ticketService->getTicketDetailsForUser($ticketId, $userId, $role, $canViewAll);
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        }

        $assignableStaff = $role->isStaff() ? $this->ticketService->listAssignableStaff() : [];

        View::render('tickets/show', [
            'pageTitle'           => $details['ticket']->ticketNumber . ' – ' . $details['ticket']->title,
            'ticket'              => $details['ticket'],
            'catalogItem'         => $details['catalogItem'],
            'comments'            => $details['comments'],
            'attachments'         => $details['attachments'],
            'allowedNextStatuses' => $details['allowedNextStatuses'],
            'slaMetrics'          => $details['slaMetrics'],
            'slaPauses'           => $details['slaPauses'],
            'subtasks'            => $details['subtasks'],
            'assignableStaff'     => $assignableStaff,
            'currentRole'         => $role,
            'impacts'             => Impact::cases(),
            'urgencies'           => Urgency::cases(),
        ]);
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
            Session::flash('error', 'Ungültige Auswahl für Auswirkung (Impact) oder Dringlichkeit (Urgency).');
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
        );

        try {
            $updated = $this->ticketService->overridePriorityAndSla($dto);
            Session::flash(
                'success',
                "Priorität auf '{$updated->priority->label()}' ({$updated->slaProfileName}) übersteuert (Version {$updated->version})."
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
            $stateText = $subtask->isCompleted ? 'als erledigt markiert' : 'wieder geöffnet';
            Session::flash('success', "Teilaufgabe '{$subtask->title}' wurde {$stateText}.");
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
            Session::flash('error', 'Ungültiger Ziel-Status ausgewählt.');
            Response::redirect('/tickets/' . $ticketId);
        }

        $dto = new ChangeTicketStatusDto(
            ticketId:          $ticketId,
            targetStatus:      $targetStatus,
            expectedVersion:   (int) $request->input('version', 1),
            actorUserId:       $userId,
            actorRole:         $role,
            resolutionSummary: (string) $request->input('resolution_summary', ''),
            comment:           (string) $request->input('comment', ''),
            isInternalComment: (bool) $request->input('is_internal_comment', false),
            ipAddress:         $request->ip(),
            userAgent:         $request->userAgent(),
        );

        try {
            $updated = $this->ticketService->changeStatus($dto);
            Session::flash(
                'success',
                "Ticket-Status wurde auf '{$updated->status->label()}' geändert (Version {$updated->version})."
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
            $agentLabel = $updated->assignedAgentName ?? 'Nicht zugewiesen';
            Session::flash('success', "Zuweisung aktualisiert: {$agentLabel} (Version {$updated->version}).");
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
        $isInternal = $role->isStaff() && ((string) $request->input('visibility', 'public') === 'internal');

        $dto = new AddTicketCommentDto(
            ticketId:   $ticketId,
            authorId:   $userId,
            authorRole: $role,
            body:       (string) $request->input('body', ''),
            isInternal: $isInternal,
            attachment: $request->file('attachment'),
            ipAddress:  $request->ip(),
            userAgent:  $request->userAgent(),
        );

        try {
            $this->ticketService->addComment($dto);
            Session::flash(
                'success',
                $isInternal
                    ? 'Interne Agenten-Notiz wurde gespeichert (für den Melder unsichtbar).'
                    : 'Öffentliche Nachricht wurde zum Ticket hinzugefügt.'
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
        $canViewAll   = Session::hasPermission('ticket.view.all');

        try {
            $result = $this->ticketService->getAuthorizedAttachmentForDownload(
                ticketId:     $ticketId,
                attachmentId: $attId,
                viewerUserId: $userId,
                viewerRole:   $role,
                canViewAll:   $canViewAll,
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

    private function currentUserRole(): UserRole
    {
        $slug = (string) Session::get('role_slug', UserRole::REQUESTER->value);
        return UserRole::tryFrom($slug) ?? UserRole::REQUESTER;
    }
}
