<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\TransferTicketServiceCenterDto;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Services\TicketTransferService;
use Throwable;

/**
 * Asynchrone API-Endpunkte für Tickets (F-002 ESM).
 * Liefert einheitliche JSON-Envelopes gemäß Architekturregel 4.
 */
final readonly class TicketApiController
{
    public function __construct(
        private TicketTransferService $ticketTransferService,
    ) {}

    public function transferCenter(Request $request, string|int $id): void
    {
        $ticketId = (int) $id;
        if ($ticketId <= 0) {
            Response::jsonError(Translator::trans('common.ticket_api.invalid_ticket_id'), 400);
        }

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::jsonError(Translator::trans('common.ticket_api.unauthenticated'), 401);
        }

        $targetCenterId = (int) $request->input('target_service_center_id', 0);
        $targetAgentId  = $request->input('target_agent_id') !== null && is_numeric($request->input('target_agent_id'))
            ? (int) $request->input('target_agent_id')
            : null;
        $reason         = (string) $request->input('transfer_reason', '');
        $version        = (int) $request->input('version', 0);

        if ($targetCenterId <= 0) {
            Response::jsonError(Translator::trans('common.ticket_api.select_target_center'), 422, [
                'target_service_center_id' => Translator::trans('common.ticket_api.required_field'),
            ]);
        }

        if (trim($reason) === '') {
            Response::jsonError(Translator::trans('common.ticket_api.transfer_reason_needed'), 422, [
                'transfer_reason' => Translator::trans('common.ticket_api.required_field'),
            ]);
        }

        $dto = new TransferTicketServiceCenterDto(
            ticketId:              $ticketId,
            targetServiceCenterId: $targetCenterId,
            targetAgentId:         $targetAgentId,
            transferReason:        $reason,
            actorUserId:           $actorUserId,
            expectedVersion:       $version,
            ipAddress:             $request->ip(),
            userAgent:             $request->userAgent(),
        );

        try {
            $updatedTicket = $this->ticketTransferService->transferToServiceCenter($dto);

            Response::jsonSuccess([
                'ticket_id'           => $updatedTicket->id,
                'ticket_number'       => $updatedTicket->ticketNumber,
                'service_center_id'   => $updatedTicket->serviceCenterId,
                'service_center_name' => $updatedTicket->serviceCenterName,
                'assigned_agent_id'   => $updatedTicket->assignedAgentId,
                'assigned_agent_name' => $updatedTicket->assignedAgentName,
                'status'              => $updatedTicket->status->value,
                'status_label'        => $updatedTicket->status->label(),
                'version'             => $updatedTicket->version,
            ]);
        } catch (NotFoundException $e) {
            Response::jsonError($e->getMessage(), 404);
        } catch (AuthorizationException $e) {
            Response::jsonError($e->getMessage(), 403);
        } catch (ConflictException $e) {
            Response::jsonError($e->getMessage(), 409);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422, $e->getErrors());
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('common.ticket_api.transfer_internal_err', ['message' => $e->getMessage()]), 500);
        }
    }
}
