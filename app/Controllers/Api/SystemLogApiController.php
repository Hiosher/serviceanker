<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\DemoMode;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\LogReadRequestDto;
use App\Enums\LogSeverity;
use App\Exceptions\ValidationException;
use App\Services\SystemLogService;
use Throwable;

/**
 * JSON-API-Controller für den Web-GUI-Log-Viewer (Datei-Inventar, Suche/Blättern & Live-Tail, F-128).
 */
final class SystemLogApiController
{
    private SystemLogService $logService;

    public function __construct(?SystemLogService $logService = null)
    {
        $this->logService = $logService ?? new SystemLogService();
    }

    /**
     * Listet alle zulässigen Logdateien, Verzeichnis-Metriken und den `php.ini`-Diagnosehinweis.
     *
     * GET /api/admin/logs/files
     */
    public function files(Request $request): void
    {
        $userId = $this->assertAuthorized($request);
        $this->enforceRateLimit($userId);

        $canRotate = !DemoMode::isEnabled()
            && !Session::isReadOnlyRevisor()
            && Session::hasPermission('system.logs.view')
            && Session::hasPermission('system.settings');

        // SA-AUD-M13: Session-Dateilock vor Dateisystem-Scan freigeben
        Session::releaseLock();

        $files = $this->logService->listFiles();
        $summary = $this->logService->getDirectorySummary();
        $diagnostic = $this->logService->getPhpErrorLogDiagnostic();

        Response::json([
            'success' => true,
            'data'    => [
                'files'      => array_map(static fn($f): array => $f->toArray(), $files),
                'summary'    => $summary,
                'diagnostic' => $diagnostic->toArray(),
                'can_rotate' => $canRotate,
            ],
            'error'   => null,
        ]);
    }

    /**
     * Benutzerinitiierter Abruf von Log-Einträgen (Tail, Suche, Schweregrad-Filter, Ältere laden).
     *
     * GET /api/admin/logs/entries
     */
    public function entries(Request $request): void
    {
        $this->handleRead($request);
    }

    /**
     * Hintergrund-Polling-Endpunkt für optionales Live-Tail (verlängert Session-Idle-Timeout nicht).
     *
     * GET /api/admin/logs/tail
     */
    public function tail(Request $request): void
    {
        $this->handleRead($request);
    }

    private function handleRead(Request $request): void
    {
        $userId = $this->assertAuthorized($request);
        $this->enforceRateLimit($userId);

        // SA-AUD-M13: Session-Dateilock vor potenziell großem Log-/Gzip-Scan freigeben
        Session::releaseLock();

        $fileName = trim((string) $request->query('file', ''));
        if ($fileName === '') {
            $files = $this->logService->listFiles();
            if ($files === []) {
                Response::json([
                    'success' => true,
                    'data'    => [
                        'empty_directory' => true,
                        'file'            => null,
                        'entries'         => [],
                        'raw_lines'       => [],
                        'total_returned_lines' => 0,
                        'has_older'       => false,
                        'next_before_offset' => null,
                        'next_before_line'   => null,
                        'scan_limit_reached' => false,
                        'redacted_matches'   => 0,
                        'decompression_truncated' => false,
                    ],
                    'error'   => null,
                ]);
            }
            $fileName = $files[0]->name;
        }

        $limitRaw = $request->query('limit', (string) LogReadRequestDto::DEFAULT_LIMIT_LINES);
        $limit = is_numeric($limitRaw) ? (int) $limitRaw : LogReadRequestDto::DEFAULT_LIMIT_LINES;
        $severity = LogSeverity::tryFromInput(is_scalar($request->query('severity')) ? (string) $request->query('severity') : null);
        $searchQuery = trim((string) $request->query('q', ''));
        $sortOrder = strtolower(trim((string) $request->query('sort', 'desc'))) === 'asc' ? 'asc' : 'desc';
        $beforeOffsetRaw = $request->query('before_offset');
        $beforeLineRaw = $request->query('before_line');

        $dto = new LogReadRequestDto(
            fileName:          $fileName,
            limitLines:        $limit,
            severity:          $severity,
            searchQuery:       $searchQuery,
            beforeOffsetBytes: is_numeric($beforeOffsetRaw) ? (int) $beforeOffsetRaw : null,
            beforeLine:        is_numeric($beforeLineRaw) ? (int) $beforeLineRaw : null,
            sortOrder:         $sortOrder,
        );

        try {
            $result = $this->logService->readLog($dto);
            $payload = $result->toArray();
            $payload['empty_directory'] = false;

            Response::json([
                'success' => true,
                'data'    => $payload,
                'error'   => null,
            ]);
        } catch (ValidationException $e) {
            Response::json([
                'success' => false,
                'data'    => null,
                'error'   => [
                    'code'    => 404,
                    'message' => $e->getMessage(),
                ],
            ], 404);
        } catch (Throwable $e) {
            error_log('[SystemLogApiController] Fehler beim Lesen der Logdatei: ' . $e->getMessage());
            Response::json([
                'success' => false,
                'data'    => null,
                'error'   => [
                    'code'    => 500,
                    'message' => Translator::trans('admin_settings.logs.error_read_failed'),
                ],
            ], 500);
        }
    }

    private function enforceRateLimit(int $userId): void
    {
        $rl = RateLimiter::attempt('admin_system_logs_api', (string) $userId, 120, 60);
        if (!$rl['allowed']) {
            Response::json([
                'success' => false,
                'data'    => null,
                'error'   => [
                    'code'    => 429,
                    'message' => 'Zu viele Log-Abfragen. Bitte warte einen Moment.',
                ],
            ], 429);
        }
    }

    private function assertAuthorized(Request $request): int
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::json([
                'success' => false,
                'data'    => null,
                'error'   => [
                    'code'    => 401,
                    'message' => Translator::trans('admin_settings.logs.error_unauthorized'),
                ],
            ], 401);
        }

        if (DemoMode::isEnabled() || !Session::hasPermission('system.logs.view')) {
            Response::json([
                'success' => false,
                'data'    => null,
                'error'   => [
                    'code'    => 403,
                    'message' => Translator::trans('admin_settings.logs.error_forbidden'),
                ],
            ], 403);
        }

        return $userId;
    }
}
