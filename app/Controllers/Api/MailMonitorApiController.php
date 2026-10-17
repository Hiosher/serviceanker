<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Exceptions\ValidationException;
use App\Services\MailMonitorService;
use Throwable;

final readonly class MailMonitorApiController
{
    public function __construct(
        private MailMonitorService $mailMonitorService,
    ) {}

    public function retryQueue(Request $request): void
    {
        $id        = (int) $request->param('id');
        $userId    = (int) (Session::get('user_id') ?? 1);
        $userRole  = (string) (Session::get('role_slug') ?? 'agent');
        $ipAddress = (string) ($request->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = (string) ($request->server['HTTP_USER_AGENT'] ?? 'WebGUI');

        if ($id <= 0) {
            Response::jsonError('Ungültige Queue-ID.', 400);
        }

        try {
            $success = $this->mailMonitorService->retryQueueItem(
                id:           $id,
                actingUserId: $userId,
                userRole:     $userRole,
                ipAddress:    $ipAddress,
                userAgent:    $userAgent,
            );

            Response::jsonSuccess([
                'queue_id' => $id,
                'retried'  => $success,
                'message'  => "Queue-Eintrag #{$id} wurde erfolgreich zur erneuten Zustellung eingereiht.",
            ]);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            Response::jsonError('Fehler beim Retry: ' . $e->getMessage(), 500);
        }
    }

    public function retryFailedBatch(Request $request): void
    {
        $userId    = (int) (Session::get('user_id') ?? 1);
        $userRole  = (string) (Session::get('role_slug') ?? 'agent');
        $ipAddress = (string) ($request->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = (string) ($request->server['HTTP_USER_AGENT'] ?? 'WebGUI');

        $scRaw           = $request->input('service_center_id');
        $serviceCenterId = ($scRaw !== null && $scRaw !== '') ? (int) $scRaw : null;

        try {
            $count = $this->mailMonitorService->retryFailedBatch(
                serviceCenterId: $serviceCenterId,
                actingUserId:    $userId,
                userRole:        $userRole,
                ipAddress:       $ipAddress,
                userAgent:       $userAgent,
            );

            Response::jsonSuccess([
                'retried_count' => $count,
                'message'       => "{$count} fehlgeschlagene E-Mail(s) wurden erneut zur Zustellung eingereiht.",
            ]);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            Response::jsonError('Fehler beim Sammel-Retry: ' . $e->getMessage(), 500);
        }
    }

    public function cancelQueue(Request $request): void
    {
        $id        = (int) $request->param('id');
        $userId    = (int) (Session::get('user_id') ?? 1);
        $userRole  = (string) (Session::get('role_slug') ?? 'agent');
        $reason    = trim((string) $request->input('reason', '')) ?: null;
        $ipAddress = (string) ($request->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = (string) ($request->server['HTTP_USER_AGENT'] ?? 'WebGUI');

        if ($id <= 0) {
            Response::jsonError('Ungültige Queue-ID.', 400);
        }

        try {
            $success = $this->mailMonitorService->cancelQueueItem(
                id:           $id,
                actingUserId: $userId,
                reason:       $reason,
                userRole:     $userRole,
                ipAddress:    $ipAddress,
                userAgent:    $userAgent,
            );

            Response::jsonSuccess([
                'queue_id'  => $id,
                'cancelled' => $success,
                'message'   => "Queue-Eintrag #{$id} wurde erfolgreich storniert.",
            ]);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            Response::jsonError('Fehler beim Abbrechen der Nachricht: ' . $e->getMessage(), 500);
        }
    }

    public function reprocessIngest(Request $request): void
    {
        $id        = (int) $request->param('id');
        $userId    = (int) (Session::get('user_id') ?? 1);
        $userRole  = (string) (Session::get('role_slug') ?? 'agent');
        $ipAddress = (string) ($request->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = (string) ($request->server['HTTP_USER_AGENT'] ?? 'WebGUI');

        $scRaw                 = $request->input('target_service_center_id');
        $targetServiceCenterId = ($scRaw !== null && $scRaw !== '') ? (int) $scRaw : null;
        $customComment         = trim((string) $request->input('custom_comment', '')) ?: null;

        if ($id <= 0) {
            Response::jsonError('Ungültige Ingest-Log-ID.', 400);
        }

        try {
            $ticketId = $this->mailMonitorService->reprocessSuppressedMail(
                logId:                 $id,
                actingUserId:          $userId,
                targetServiceCenterId: $targetServiceCenterId,
                customComment:         $customComment,
                userRole:              $userRole,
                ipAddress:             $ipAddress,
                userAgent:             $userAgent,
            );

            Response::jsonSuccess([
                'ingest_log_id' => $id,
                'ticket_id'     => $ticketId,
                'message'       => "E-Mail wurde erfolgreich reprozessiert. Ticket #{$ticketId} wurde aktualisiert bzw. angelegt.",
            ]);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            Response::jsonError('Fehler beim Reprozessieren der E-Mail: ' . $e->getMessage(), 500);
        }
    }
}
