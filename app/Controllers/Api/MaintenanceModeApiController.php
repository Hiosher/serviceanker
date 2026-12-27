<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Services\AuditLoggerService;
use App\Services\MaintenanceModeService;
use Throwable;

/**
 * API-Controller für die asynchrone Steuerung des Wartungsmodus
 * sowie das Echtzeit-Polling der Ruhe-/Drain-Prüfung (Worker, Queues, Prozesse, DB, Locks).
 */
final class MaintenanceModeApiController
{
    private MaintenanceModeService $maintenanceService;

    public function __construct(
        ?MaintenanceModeService $maintenanceService = null,
        ?AuditLoggerService $auditLogger = null
    ) {
        $this->maintenanceService = $maintenanceService ?? new MaintenanceModeService(null, $auditLogger);
    }

    /**
     * Gibt den aktuellen Wartungsstatus sowie das Ergebnis aller Ruhe-Prüfungen zurück.
     */
    public function status(Request $request): never
    {
        $userId = (int) Session::get('user_id', 0);
        $status = $this->maintenanceService->getReadinessStatus($userId);

        Response::jsonSuccess($status);
    }

    /**
     * Aktiviert den Wartungsmodus (/storage/maintenance.flag) und startet die Drain-Überwachung.
     */
    public function enable(Request $request): never
    {
        $userId      = (int) Session::get('user_id', 0);
        $currentUser = (array) Session::get('user', []);
        $actorName   = (string) ($currentUser['full_name'] ?? $currentUser['username'] ?? Translator::trans('admin_settings.common.administrator'));

        try {
            $this->maintenanceService->enable(
                actorUserId: $userId,
                actorName:   $actorName,
                reason:      Translator::trans('admin_settings.maintenance.default_reason'),
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            $status = $this->maintenanceService->getReadinessStatus($userId);
            Response::jsonSuccess($status);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('admin_settings.maintenance.api_enable_error', ['message' => $e->getMessage()]), 500);
        }
    }

    /**
     * Deaktiviert den Wartungsmodus (/storage/maintenance.flag entfernen).
     */
    public function disable(Request $request): never
    {
        $userId = (int) Session::get('user_id', 0);

        try {
            $this->maintenanceService->disable(
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            $status = $this->maintenanceService->getReadinessStatus($userId);
            Response::jsonSuccess($status);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('admin_settings.maintenance.api_disable_error', ['message' => $e->getMessage()]), 500);
        }
    }

    /**
     * Setzt verwaiste In-Progress-Einträge (`sending`/`processing` > 15 Min. bei ruhendem Worker)
     * in den Warteschlangen revisionssicher zurück und liefert den aktualisierten Wartungsstatus.
     */
    public function recoverStaleQueues(Request $request): never
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0 || Session::isReadOnlyRevisor()) {
            Response::jsonError(Translator::trans('admin_settings.maintenance.api_unauthorized'), 403);
        }

        try {
            $recovery = $this->maintenanceService->recoverStaleInProgressQueues(
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            $status = $this->maintenanceService->getReadinessStatus($userId);

            Response::jsonSuccess([
                'recovery' => $recovery,
                'status'   => $status,
            ]);
        } catch (\App\Exceptions\DemoModeException $e) {
            Response::jsonError($e->getMessage(), 403);
        } catch (Throwable $e) {
            Response::jsonError(
                Translator::trans('admin_settings.maintenance.api_recover_stale_error', ['message' => $e->getMessage()]),
                500
            );
        }
    }
}

