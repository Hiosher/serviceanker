<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\DemoMode;
use App\Core\Request;
use App\Core\Response;
use App\Services\DemoModeService;
use Throwable;

/**
 * Token-geschützter API-Endpunkt für den automatisierten Reset einer öffentlichen Demo-Instanz (F-073).
 *
 * Sicherheits-Invarianten:
 * - Fail-Closed: Lehnt Anfragen mit HTTP 404 ab, solange `APP_DEMO_MODE` nicht `true` ist
 *   oder kein starkes `DEMO_RESET_TOKEN` (>= 32 Zeichen) konfiguriert wurde.
 * - Authentifizierung ausschließlich über zeitkonstanten Vergleich (`hash_equals`) via
 *   `Authorization: Bearer <token>` oder `X-Demo-Reset-Token` (Shared-Hosting-Kompatibilität).
 */
final readonly class DemoApiController
{
    public function __construct(
        private DemoModeService $demoModeService,
    ) {}

    public function reset(Request $request): void
    {
        if (!DemoMode::isEnabled() || !DemoMode::isResetTokenConfigured()) {
            Response::json([
                'status' => 'error',
                'error'  => 'Der Demo-Reset-Endpunkt ist für diese Instanz deaktiviert.',
            ], 404);
            return;
        }

        $token = $this->extractToken($request);
        if (!DemoMode::verifyResetToken($token)) {
            Response::json([
                'status' => 'error',
                'error'  => 'Ungültiges oder fehlendes Demo-Reset-Token.',
            ], 403);
            return;
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }

        try {
            $result = $this->demoModeService->resetDemoInstance(
                triggerSource: 'api_webhook',
                ipAddress:     $request->ip(),
                userAgent:     $request->userAgent(),
            );

            Response::json([
                'status' => 'ok',
                'data'   => $result->toArray(),
            ], 200);
        } catch (Throwable $e) {
            Response::json([
                'status' => 'error',
                'error'  => 'Demo-Reset fehlgeschlagen: ' . $e->getMessage(),
            ], 500);
        }
    }

    private function extractToken(Request $request): string
    {
        $authHeader = trim((string) ($request->header('Authorization') ?? ''));
        if (stripos($authHeader, 'Bearer ') === 0) {
            return trim(substr($authHeader, 7));
        }

        $customHeader = trim((string) ($request->header('X-Demo-Reset-Token') ?? ''));
        if ($customHeader !== '') {
            return $customHeader;
        }

        return '';
    }
}
