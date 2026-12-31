<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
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
        // SA-M17: Rate-Limiting gegen E-Mail-Subscription-Spam & Broadcast-ID-Enumeration
        $rl = \App\Core\RateLimiter::attempt('status_subscribe', $request->ip(), 10, 300);
        if (!$rl['allowed']) {
            header('Retry-After: ' . (string) max(1, $rl['retry_after']));
            Response::jsonError('Zu viele Abo-Anfragen. Bitte warte einen Moment und versuche es erneut.', 429);
            return;
        }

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
                'message'    => Translator::trans('admin.services.api.subscribe_success'),
            ]);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            error_log('[StatusApiController::subscribe] ' . $e->getMessage());
            Response::jsonError(Translator::trans('errors.http.500_message'), 500);
        }
    }

    public function activeBanners(Request $request): void
    {
        try {
            $publicOnly = !Session::has('user_id');
            $allowedScIds = [];
            if (!$publicOnly) {
                $userId = (int) Session::get('user_id', 0);
                $roleSlug = (string) Session::get('role_slug', 'requester');
                $rawPerms = Session::get('permissions', []);
                $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
                $allowedScIds = $this->statusPageService->resolveAllowedServiceCenterIdsForUser(
                    $userId,
                    $roleSlug,
                    $perms,
                    Session::isReadOnlyRevisor()
                );
            }
            $banners = $this->statusPageService->getActivePortalBanners($publicOnly, $allowedScIds);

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
            error_log('[StatusApiController::activeBanners] ' . $e->getMessage());
            Response::jsonError(Translator::trans('errors.http.500_message'), 500);
        }
    }

    public function linkTicket(Request $request): void
    {
        if (!Session::has('user_id') || (!Session::hasPermission('ticket.work') && !Session::hasPermission('status.manage'))) {
            Response::jsonError(Translator::trans('admin.services.api.link_forbidden'), 403);
            return;
        }

        $ticketId = (int) $request->param('id');
        $broadcastId = (int) $request->input('broadcast_id', 0);
        $actorUserId = (int) Session::get('user_id', 0);

        if ($ticketId <= 0 || $broadcastId <= 0) {
            Response::jsonError(Translator::trans('admin.services.api.link_invalid_ids'), 422);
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
                'message' => Translator::trans('admin.services.api.link_success', ['ticketId' => $ticketId]),
            ]);
        } catch (\App\Exceptions\AuthorizationException $e) {
            Response::jsonError($e->getMessage(), 403);
        } catch (Throwable $e) {
            error_log('[StatusApiController::linkTicket] ' . $e->getMessage());
            Response::jsonError(Translator::trans('errors.http.500_message'), 500);
        }
    }
}
