<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\DTOs\LinkBroadcastTicketDto;
use App\DTOs\SubscribeBroadcastDto;
use App\Exceptions\ValidationException;
use App\Services\StatusPageService;
use Throwable;

/**
 * Asynchroner API-Controller für Status, Broadcast-Banner, Deflection & Ticket-Verknüpfung (Architekturregel 4).
 */
final readonly class StatusApiController
{
    public function __construct(
        private StatusPageService $statusPageService,
    ) {}

    public function subscribe(Request $request): void
    {
        $broadcastId = (int) $request->param('id');
        $email = trim((string) $request->input('email', ''));
        $userId = Session::has('user_id') ? (int) Session::get('user_id') : null;

        if ($email === '' && $userId !== null) {
            $user = (array) Session::get('user', []);
            $email = (string) ($user['email'] ?? '');
        }

        try {
            $this->statusPageService->subscribe(new SubscribeBroadcastDto(
                broadcastId: $broadcastId,
                userId:      $userId,
                email:       $email,
            ));

            Response::jsonSuccess([
                'subscribed' => true,
                'message'    => 'Du wurdest erfolgreich registriert. Wir informieren dich automatisch, sobald die Störung behoben ist.',
            ]);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            Response::jsonError('Fehler beim Abonnieren: ' . $e->getMessage(), 500);
        }
    }

    public function activeBanners(Request $request): void
    {
        try {
            $banners = $this->statusPageService->getActivePortalBanners();

            $data = array_map(function ($b) {
                return [
                    'id'          => $b->id,
                    'serviceId'   => $b->serviceId,
                    'serviceName' => $b->serviceName,
                    'title'       => $b->title,
                    'message'     => $b->message,
                    'severity'    => $b->severity->value,
                    'status'      => $b->status->value,
                    'startTime'   => $b->startTime->format('Y-m-d H:i:s'),
                    'endTime'     => $b->endTime?->format('Y-m-d H:i:s'),
                    'pauseSla'    => $b->pauseSla,
                ];
            }, $banners);

            Response::jsonSuccess([
                'banners' => $data,
                'count'   => count($data),
            ]);
        } catch (Throwable $e) {
            Response::jsonError('Fehler beim Abrufen der Broadcasts: ' . $e->getMessage(), 500);
        }
    }

    public function linkTicket(Request $request): void
    {
        if (!Session::has('user_id') || (!Session::hasPermission('ticket.work') && !Session::hasPermission('status.manage'))) {
            Response::jsonError('Keine Berechtigung zur Ticket-Verknüpfung.', 403);
            return;
        }

        $ticketId = (int) $request->param('id');
        $broadcastId = (int) $request->input('broadcast_id', 0);
        $actorUserId = (int) Session::get('user_id', 0);

        if ($ticketId <= 0 || $broadcastId <= 0) {
            Response::jsonError('Ungültige Ticket- oder Störungsmeldungs-ID.', 422);
            return;
        }

        try {
            $this->statusPageService->linkTicket(new LinkBroadcastTicketDto(
                broadcastId: $broadcastId,
                ticketId:    $ticketId,
                userId:      $actorUserId,
            ));

            Response::jsonSuccess([
                'linked'  => true,
                'message' => "Ticket #{$ticketId} wurde erfolgreich mit der Großstörung verknüpft.",
            ]);
        } catch (Throwable $e) {
            Response::jsonError('Fehler beim Verknüpfen: ' . $e->getMessage(), 500);
        }
    }
}
