<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\DemoMode;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Services\SystemHealthService;
use App\Services\SystemUpdateCheckService;
use Throwable;

/**
 * JSON-API-Controller für die explizite Online-Versions- & Docker-Image-Update-Prüfung (F-137).
 *
 * Sicherheits-Invarianten:
 * - Fail-Closed Auth (`user_id > 0` & `system.settings`), Revisor-Read-Only-Sperre sowie
 *   Demo-Modus-Sperre (`HTTP 403`), um unautorisierte ausgehende Abfragen und Infrastruktur-
 *   Fingerprinting auszuschließen.
 * - Rate-Limiting (max. 10 Abrufe je 10 Minuten und Benutzer) und `Session::releaseLock()`
 *   vor den ausgehenden HTTPS-Aufrufen gegen GitHub Releases, `php.net` und Docker Hub.
 */
final class SystemUpdateApiController
{
    private SystemUpdateCheckService $updateCheckService;
    private SystemHealthService $healthService;

    public function __construct(
        ?SystemUpdateCheckService $updateCheckService = null,
        ?SystemHealthService $healthService = null,
    ) {
        $this->updateCheckService = $updateCheckService ?? new SystemUpdateCheckService();
        $this->healthService      = $healthService ?? new SystemHealthService();
    }

    /**
     * Führt eine explizite, per Klick ausgelöste Online-Update-Prüfung durch.
     *
     * POST /api/admin/system/update-check
     */
    public function check(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0 || !Session::hasPermission('system.settings')) {
            Response::json([
                'success' => false,
                'data'    => null,
                'error'   => [
                    'code'    => 403,
                    'message' => Translator::trans('admin_settings.system.update_api_forbidden'),
                ],
            ], 403);
            return;
        }

        if (Session::isReadOnlyRevisor()) {
            Response::json([
                'success' => false,
                'data'    => null,
                'error'   => [
                    'code'    => 403,
                    'message' => Translator::trans('admin_settings.system.update_api_revisor_blocked'),
                ],
            ], 403);
            return;
        }

        if (DemoMode::isEnabled()) {
            Response::json([
                'success' => false,
                'data'    => null,
                'error'   => [
                    'code'    => 403,
                    'message' => Translator::trans('admin_settings.system.update_api_demo_blocked'),
                ],
            ], 403);
            return;
        }

        $rateResult = RateLimiter::attempt('admin_system_update_check', (string) $userId, 10, 600);
        if (!$rateResult['allowed']) {
            Response::json([
                'success' => false,
                'data'    => null,
                'error'   => [
                    'code'    => 429,
                    'message' => Translator::trans('admin_settings.system.update_api_rate_limited', [
                        'seconds' => (int) ($rateResult['retry_after'] ?? 60),
                    ]),
                ],
            ], 429);
            return;
        }

        // Session-Lock vor ausgehenden HTTPS-Aufrufen freigeben, damit parallele Browser-Tabs nicht blockieren
        Session::releaseLock();

        try {
            $databaseInfo = $this->healthService->getDatabaseInfo();
            $report = $this->updateCheckService->checkForUpdates($databaseInfo);

            Response::json([
                'success' => true,
                'data'    => $report->toArray(),
                'error'   => null,
            ]);
        } catch (Throwable $e) {
            error_log('[SystemUpdateApiController] Fehler bei der Online-Update-Prüfung: ' . $e->getMessage());
            Response::json([
                'success' => false,
                'data'    => null,
                'error'   => [
                    'code'    => 500,
                    'message' => Translator::trans('admin_settings.system.update_api_error'),
                ],
            ], 500);
        }
    }
}
