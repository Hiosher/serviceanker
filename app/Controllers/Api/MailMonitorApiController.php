<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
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
        $userId    = (int) (Session::get('user_id') ?? 0);
        if ($userId <= 0) {
            Response::jsonError(Translator::trans('errors.http.401_message'), 401);
        }
        $userRole  = (string) (Session::get('role_slug') ?? 'requester');
        $ipAddress = (string) ($request->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = (string) ($request->server['HTTP_USER_AGENT'] ?? 'WebGUI');

        if ($id <= 0) {
            Response::jsonError(Translator::trans('emails.admin.messages.api_invalid_queue_id'), 400);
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
                'message'  => Translator::trans('emails.admin.messages.api_queue_retried', ['id' => $id]),
            ]);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('emails.admin.messages.api_retry_error', ['message' => $e->getMessage()]), 500);
        }
    }

    public function retryFailedBatch(Request $request): void
    {
        $userId    = (int) (Session::get('user_id') ?? 0);
        if ($userId <= 0) {
            Response::jsonError(Translator::trans('errors.http.401_message'), 401);
        }
        $userRole  = (string) (Session::get('role_slug') ?? 'requester');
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
                'message'       => Translator::trans('emails.admin.messages.api_batch_retried', ['count' => $count]),
            ]);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('emails.admin.messages.api_batch_retry_error', ['message' => $e->getMessage()]), 500);
        }
    }

    public function cancelQueue(Request $request): void
    {
        $id        = (int) $request->param('id');
        $userId    = (int) (Session::get('user_id') ?? 0);
        if ($userId <= 0) {
            Response::jsonError(Translator::trans('errors.http.401_message'), 401);
        }
        $userRole  = (string) (Session::get('role_slug') ?? 'requester');
        $reason    = trim((string) $request->input('reason', '')) ?: null;
        $ipAddress = (string) ($request->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = (string) ($request->server['HTTP_USER_AGENT'] ?? 'WebGUI');

        if ($id <= 0) {
            Response::jsonError(Translator::trans('emails.admin.messages.api_invalid_queue_id'), 400);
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
                'message'   => Translator::trans('emails.admin.messages.api_queue_cancelled', ['id' => $id]),
            ]);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('emails.admin.messages.api_cancel_error', ['message' => $e->getMessage()]), 500);
        }
    }

    public function reprocessIngest(Request $request): void
    {
        $id        = (int) $request->param('id');
        $userId    = (int) (Session::get('user_id') ?? 0);
        if ($userId <= 0) {
            Response::jsonError(Translator::trans('errors.http.401_message'), 401);
        }
        $userRole  = (string) (Session::get('role_slug') ?? 'requester');
        $ipAddress = (string) ($request->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = (string) ($request->server['HTTP_USER_AGENT'] ?? 'WebGUI');

        $scRaw                 = $request->input('target_service_center_id');
        $targetServiceCenterId = ($scRaw !== null && $scRaw !== '') ? (int) $scRaw : null;
        $customComment         = trim((string) $request->input('custom_comment', '')) ?: null;
        $releaseMode           = (string) $request->input('release_mode', 'auto_target');
        if (!in_array($releaseMode, ['auto_target', 'new_ticket'], true)) {
            $releaseMode = 'auto_target';
        }

        if ($id <= 0) {
            Response::jsonError(Translator::trans('emails.admin.messages.api_invalid_ingest_id'), 400);
        }

        try {
            $result = $this->mailMonitorService->releaseOrReprocessMail(
                logId:                 $id,
                actingUserId:          $userId,
                targetServiceCenterId: $targetServiceCenterId,
                customComment:         $customComment,
                userRole:              $userRole,
                ipAddress:             $ipAddress,
                userAgent:             $userAgent,
                releaseMode:           $releaseMode,
            );

            $entityId = $result['entity_id'];
            $msgKey   = match ($result['entity_type']) {
                'change'          => 'emails.admin.messages.api_ingest_released_change',
                'app_procurement' => 'emails.admin.messages.api_ingest_released_procurement',
                default           => 'emails.admin.messages.api_ingest_reprocessed',
            };

            Response::jsonSuccess([
                'ingest_log_id' => $id,
                'entity_type'   => $result['entity_type'],
                'entity_id'     => $entityId,
                'ticket_id'     => $result['ticket_id'] ?? $entityId,
                'message'       => Translator::trans($msgKey, [
                    'ticketId' => $entityId,
                    'entityId' => $entityId,
                ]),
            ]);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('emails.admin.messages.api_reprocess_error', ['message' => $e->getMessage()]), 500);
        }
    }

    public function discardIngest(Request $request): void
    {
        $id     = (int) $request->param('id');
        $userId = (int) (Session::get('user_id') ?? 0);
        if ($userId <= 0) {
            Response::jsonError(Translator::trans('errors.http.401_message'), 401);
        }
        $userRole  = (string) (Session::get('role_slug') ?? 'requester');
        $ipAddress = (string) ($request->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = (string) ($request->server['HTTP_USER_AGENT'] ?? 'WebGUI');
        $reason    = trim((string) $request->input('reason', '')) ?: null;

        if ($id <= 0) {
            Response::jsonError(Translator::trans('emails.admin.messages.api_invalid_ingest_id'), 400);
        }

        try {
            $this->mailMonitorService->discardQuarantineMail(
                logId:        $id,
                actingUserId: $userId,
                reason:       $reason,
                userRole:     $userRole,
                ipAddress:    $ipAddress,
                userAgent:    $userAgent,
            );

            Response::jsonSuccess([
                'ingest_log_id' => $id,
                'discarded'     => true,
                'message'       => Translator::trans('emails.admin.messages.api_ingest_discarded', ['id' => $id]),
            ]);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('emails.admin.messages.api_discard_error', ['message' => $e->getMessage()]), 500);
        }
    }
}
