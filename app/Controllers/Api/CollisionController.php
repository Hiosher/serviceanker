<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\DTOs\TicketHeartbeatDto;
use App\Enums\CollisionMode;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Services\TicketService;

/**
 * API-Controller für Agent Collision Detection & Optimistic-Locking-Prüfung (Architekturregel 4).
 * Gibt ausschließlich JSON im standardisierten Envelope-Format zurück.
 */
final readonly class CollisionController
{
    public function __construct(
        private TicketService $ticketService,
    ) {}

    public function heartbeat(Request $request, string $id): void
    {
        $ticketId      = (int) $id;
        $userId        = (int) Session::get('user_id', 0);
        $roleSlug      = (string) Session::get('role_slug', UserRole::REQUESTER->value);
        $role          = UserRole::tryFrom($roleSlug) ?? UserRole::REQUESTER;
        $canViewAll    = Session::hasPermission('ticket.view.all');
        // Exklusives Session-Dateilock sofort freigeben (kein Session-Schreibzugriff mehr nötig, F-123)
        Session::releaseLock();

        $modeRaw       = (string) $request->input('mode', CollisionMode::VIEWING->value);
        $mode          = CollisionMode::tryFrom($modeRaw) ?? CollisionMode::VIEWING;
        $clientVersion = (int) $request->input('version', 0);

        $dto = new TicketHeartbeatDto(
            ticketId:      $ticketId,
            userId:        $userId,
            mode:          $mode,
            clientVersion: $clientVersion,
        );

        try {
            $result = $this->ticketService->recordHeartbeatAndDetectCollisions($dto, $role, $canViewAll);

            $collaborators = [];
            foreach ($result['activeLocks'] as $lock) {
                $collaborators[] = [
                    'user_id'            => $lock->userId,
                    'username'           => $lock->username,
                    'full_name'          => $lock->fullName,
                    'role_label'         => $lock->role->label(),
                    'mode'               => $lock->mode->value,
                    'mode_label'         => $lock->mode->label(),
                    'last_heartbeat_utc' => $lock->lastHeartbeatAt->format('Y-m-d\TH:i:s\Z'),
                ];
            }

            Response::jsonSuccess([
                'ticket_id'            => $ticketId,
                'current_version'      => $result['currentVersion'],
                'current_status'       => $result['currentStatus'],
                'is_outdated'          => $result['isOutdated'],
                'has_collision'        => $collaborators !== [],
                'active_collaborators' => $collaborators,
            ]);
        } catch (NotFoundException $e) {
            Response::jsonError($e->getMessage(), 404);
        } catch (AuthorizationException $e) {
            Response::jsonError($e->getMessage(), 403);
        }
    }
}
