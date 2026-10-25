<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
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
        $actorName   = (string) ($currentUser['full_name'] ?? $currentUser['username'] ?? 'Administrator');

        try {
            $this->maintenanceService->enable(
                actorUserId: $userId,
                actorName:   $actorName,
                reason:      'Planmäßige Systemwartung',
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            $status = $this->maintenanceService->getReadinessStatus($userId);
            Response::jsonSuccess($status);
        } catch (Throwable $e) {
            Response::jsonError('Fehler beim Aktivieren des Wartungsmodus: ' . $e->getMessage(), 500);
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
            Response::jsonError('Fehler beim Deaktivieren des Wartungsmodus: ' . $e->getMessage(), 500);
        }
    }
}

