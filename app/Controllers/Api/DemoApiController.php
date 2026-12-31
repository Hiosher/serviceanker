<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Database;
use App\Core\DemoMode;
use App\Core\Env;
use App\Core\Request;
use App\Core\Response;
use App\Core\SystemClock;
use App\Core\Translator;
use App\Exceptions\ValidationException;
use App\Repositories\AuditLogRepository;
use App\Repositories\UserRepository;
use App\Services\DemoModeService;
use Throwable;

/**
 * Token-geschützter API-Endpunkt für den automatisierten Reset einer öffentlichen Demo-Instanz (F-073).
 *
 * Sicherheits-Invarianten:
 * - Fail-Closed: Lehnt Anfragen mit HTTP 404 ab, solange `APP_DEMO_MODE` nicht `true` ist
 *   oder kein starkes `DEMO_RESET_TOKEN` (>= 32 Zeichen) konfiguriert wurde (ohne DB-Verbindung).
 * - Authentifizierung ausschließlich über zeitkonstanten Vergleich (`hash_equals`) via
 *   `Authorization: Bearer <token>` oder `X-Demo-Reset-Token` (Shared-Hosting-Kompatibilität).
 * - Nutzt nach erfolgreicher Authentifizierung `Database::getMigrationConnection()` (DDL-User
 *   bei aktivierter Least-Privilege-Trennung gemäß F-030) sowie `ignore_user_abort(true)`,
 *   damit Gateway-/Proxy-Timeouts den Reset nicht mitten in einer Migration abbrechen.
 */
final readonly class DemoApiController
{
    public function __construct(
        private ?DemoModeService $demoModeService = null,
    ) {}

    public function reset(Request $request): void
    {
        if (!DemoMode::isEnabled() || !DemoMode::isResetTokenConfigured()) {
            Response::json([
                'success' => false,
                'status'  => 'error',
                'data'    => null,
                'error'   => Translator::trans('auth.controller.demo_reset_disabled'),
            ], 404);
        }

        // SA-AUD-L10: Fail-Closed-Rate-Limiting auf dem öffentlichen Demo-Reset-Endpunkt
        $rl = \App\Core\RateLimiter::attempt('api_demo_reset', $request->ip(), 5, 300, failClosed: true);
        if (!$rl['allowed']) {
            Response::json([
                'success' => false,
                'status'  => 'error',
                'data'    => null,
                'error'   => 'Zu viele Reset-Anfragen. Bitte warte einen Moment.',
            ], 429);
        }

        $token = $this->extractToken($request);
        if (!DemoMode::verifyResetToken($token)) {
            Response::json([
                'success' => false,
                'status'  => 'error',
                'data'    => null,
                'error'   => Translator::trans('auth.controller.demo_reset_invalid_token'),
            ], 403);
        }

        if (function_exists('ignore_user_abort')) {
            @ignore_user_abort(true);
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }

        try {
            $service = $this->demoModeService ?? $this->createMigrationDemoModeService();
            $result = $service->resetDemoInstance(
                triggerSource: 'api_webhook',
                ipAddress:     $request->ip(),
                userAgent:     $request->userAgent(),
            );
        } catch (ValidationException $e) {
            $statusCode = str_contains($e->getMessage(), 'läuft bereits') ? 409 : 400;
            Response::json([
                'success' => false,
                'status'  => 'error',
                'data'    => null,
                'error'   => $e->getMessage(),
            ], $statusCode);
        } catch (Throwable $e) {
            error_log(
                '[Demo-Reset API Error] ' . $e->getMessage()
                . ' in ' . $e->getFile() . ':' . $e->getLine()
            );
            Response::json([
                'success' => false,
                'status'  => 'error',
                'data'    => null,
                'error'   => Translator::trans('auth.controller.demo_reset_failed', ['message' => $e->getMessage()]),
            ], 500);
        }

        Response::json([
            'success' => true,
            'status'  => 'ok',
            'data'    => $result->toArray(),
            'error'   => null,
        ], 200);
    }

    private function createMigrationDemoModeService(): DemoModeService
    {
        $driver = strtolower((string) Env::get('DB_DRIVER', 'mysql'));
        if ($driver === 'mariadb') {
            $driver = 'mysql';
        }

        $dbConfig = Database::getMigrationConfig($driver);
        $pdo = Database::getMigrationConnection($dbConfig);

        return new DemoModeService(
            pdo:                $pdo,
            userRepository:     new UserRepository($pdo),
            auditLogRepository: new AuditLogRepository($pdo),
            clock:              new SystemClock(),
            baseDir:            dirname(__DIR__, 3),
        );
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
