<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\MajorIncident\AddTimelineEntryDto;
use App\Enums\MajorIncidentEventType;
use App\Models\MajorIncidentTimelineEntry;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\TicketRepository;
use App\Services\MajorIncidentService;
use Throwable;

final readonly class MajorIncidentApiController
{
    public function __construct(
        private MajorIncidentService $majorIncidentService,
        private ?TicketRepository $ticketRepository = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
    ) {}

    public function timeline(Request $request, string $id): void
    {
        $miId = (int) $id;
        $userId = (int) Session::get('user_id', 0);
        $isSystemAdmin = ((string) Session::get('role_slug', 'requester') === 'admin');
        $hasGlobalView = Session::hasPermission('major_incident.view') || $isSystemAdmin;
        $isResponder = $this->majorIncidentService->isUserResponderInIncident($miId, $userId);

        if ((!$hasGlobalView && !$isResponder) || !$this->canAccessMajorIncidentCenter($miId, $userId)) {
            Response::json(['success' => false, 'error' => Translator::trans('problems.major_incidents.api.access_denied')], 403);
            return;
        }

        $pinnedOnly = (bool) $request->input('pinned_only', false);
        $sort = (string) $request->input('sort', 'pinned_first');

        $entries = $this->majorIncidentService->getTimeline($miId, $pinnedOnly, $sort);

        $data = array_map(static fn(MajorIncidentTimelineEntry $entry) => [
            'id'         => $entry->id,
            'event_type' => $entry->eventType->value,
            'type_label' => $entry->eventType->label(),
            'icon'       => $entry->eventType->icon(),
            'badge_class'=> $entry->eventType->badgeClass(),
            'message'    => $entry->message,
            'is_pinned'  => $entry->isPinned,
            'user_name'  => $entry->userName ?? Translator::trans('problems.common.system'),
            'created_at' => \App\Core\LocaleFormatter::formatDateTime($entry->createdAt, true),
            'time_human' => \App\Core\LocaleFormatter::formatTime($entry->createdAt, true),
        ], $entries);

        Response::json([
            'success' => true,
            'count'   => count($data),
            'data'    => $data,
        ]);
    }

    public function addTimelineEntry(Request $request, string $id): void
    {
        $miId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $isSystemAdmin = ((string) Session::get('role_slug', 'requester') === 'admin');
        $hasContribute = Session::hasPermission('major_incident.contribute') || $isSystemAdmin;
        $isResponder = $this->majorIncidentService->isUserResponderInIncident($miId, $actorUserId);

        if ((!$hasContribute && !$isResponder) || !$this->canAccessMajorIncidentCenter($miId, $actorUserId)) {
            Response::json(['success' => false, 'error' => Translator::trans('problems.major_incidents.messages.contribute_denied')], 403);
            return;
        }

        $message = trim((string) $request->input('message', ''));
        $eventTypeStr = (string) $request->input('event_type', MajorIncidentEventType::STATUS_UPDATE->value);
        $eventType = MajorIncidentEventType::tryFrom($eventTypeStr) ?? MajorIncidentEventType::STATUS_UPDATE;
        $canPin = Session::hasPermission('major_incident.manage') || $isSystemAdmin;
        $isPinned = $canPin && (bool) $request->input('is_pinned', false);

        if ($message === '') {
            Response::json([
                'success' => false,
                'error'   => Translator::trans('problems.major_incidents.api.message_required'),
            ], 422);
            return;
        }

        try {
            $dto = new AddTimelineEntryDto(
                majorIncidentId: $miId,
                userId: $actorUserId,
                eventType: $eventType,
                message: $message,
                isPinned: $isPinned
            );

            $entry = $this->majorIncidentService->addTimelineEntry(
                dto: $dto,
                ip: $request->ip(),
                ua: $request->userAgent()
            );

            Response::json([
                'success' => true,
                'data'    => [
                    'id'         => $entry->id,
                    'event_type' => $entry->eventType->value,
                    'type_label' => $entry->eventType->label(),
                    'icon'       => $entry->eventType->icon(),
                    'badge_class'=> $entry->eventType->badgeClass(),
                    'message'    => $entry->message,
                    'is_pinned'  => $entry->isPinned,
                    'user_name'  => $entry->userName ?? Translator::trans('problems.common.system'),
                    'created_at' => \App\Core\LocaleFormatter::formatDateTime($entry->createdAt, true),
                    'time_human' => \App\Core\LocaleFormatter::formatTime($entry->createdAt, true),
                ],
            ]);
        } catch (Throwable $e) {
            Response::json([
                'success' => false,
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    private function canAccessMajorIncidentCenter(int $miId, int $userId): bool
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if ($roleSlug === 'admin' || Session::isReadOnlyRevisor() || Session::hasPermission('service_center.view_all')) {
            return true;
        }
        if ($this->ticketRepository === null || $this->serviceCenterRepository === null) {
            return false;
        }
        $mi = $this->majorIncidentService->getMajorIncident($miId);
        if ($mi === null) {
            return false;
        }
        $ticket = $this->ticketRepository->findById($mi->ticketId);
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
}
