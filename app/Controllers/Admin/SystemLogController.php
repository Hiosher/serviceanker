<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\DemoMode;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\SystemClock;
use App\Core\Translator;
use App\DTOs\LogReadRequestDto;
use App\Enums\LogSeverity;
use App\Exceptions\ValidationException;
use App\Repositories\AuditLogRepository;
use App\Services\AuditLoggerService;
use App\Services\SystemLogService;
use Throwable;

/**
 * Admin-Controller für Streaming-Downloads und manuelle Rotation von System-Logdateien (F-128).
 */
final class SystemLogController
{
    private SystemLogService $logService;

    public function __construct(?SystemLogService $logService = null)
    {
        if ($logService !== null) {
            $this->logService = $logService;
            return;
        }

        $auditLogger = null;
        try {
            $pdo = Database::getConnection();
            $auditLogger = new AuditLoggerService(new AuditLogRepository($pdo), new SystemClock());
        } catch (Throwable) {
            $auditLogger = null;
        }

        $this->logService = new SystemLogService(auditLogger: $auditLogger);
    }

    /**
     * Liefert eine vollständige oder gefilterte Logdatei redaktiert als sicheren Text-Download aus.
     *
     * GET /admin/settings/system/logs/download
     */
    public function download(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0 || DemoMode::isEnabled() || !Session::hasPermission('system.logs.view')) {
            Response::abort($request, 403, Translator::trans('admin_settings.logs.error_forbidden'));
        }

        // SA-AUD-M13: Rate-Limiting & Session-Lock-Freigabe vor potenziell großen Log-Downloads
        $rl = RateLimiter::attempt('admin_system_logs_download', (string) $userId, 20, 60);
        if (!$rl['allowed']) {
            Response::abort($request, 429, 'Zu viele Log-Downloads. Bitte warte einen Moment.');
        }

        $fileName = trim((string) $request->query('file', ''));
        $resolved = $this->logService->resolveSafeFile($fileName);
        if ($resolved === null) {
            Response::abort($request, 404, Translator::trans('admin_settings.logs.error_file_not_found'));
        }

        $mode = strtolower(trim((string) $request->query('mode', 'full')));
        $isFiltered = $mode === 'filtered';

        $limit = (int) $request->query('limit', (string) LogReadRequestDto::DEFAULT_LIMIT_LINES);
        $severity = LogSeverity::tryFromInput(is_scalar($request->query('severity')) ? (string) $request->query('severity') : null);
        $searchQuery = trim((string) $request->query('q', ''));
        $sortOrder = strtolower(trim((string) $request->query('sort', 'desc'))) === 'asc' ? 'asc' : 'desc';
        $beforeOffsetRaw = $request->query('before_offset');
        $beforeLineRaw = $request->query('before_line');

        $filterRequest = new LogReadRequestDto(
            fileName:          $resolved['info']->name,
            limitLines:        $limit > 0 ? $limit : LogReadRequestDto::DEFAULT_LIMIT_LINES,
            severity:          $severity,
            searchQuery:       $searchQuery,
            beforeOffsetBytes: is_numeric($beforeOffsetRaw) ? (int) $beforeOffsetRaw : null,
            beforeLine:        is_numeric($beforeLineRaw) ? (int) $beforeLineRaw : null,
            sortOrder:         $sortOrder,
        );

        $downloadFilename = $this->logService->buildDownloadFilename($resolved['info'], $isFiltered);

        Session::releaseLock();

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        http_response_code(200);
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $downloadFilename . '"');
        header("Content-Security-Policy: sandbox; default-src 'none'; frame-ancestors 'none'");
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');

        $stream = fopen('php://output', 'wb');
        if ($stream === false) {
            Response::abort($request, 500, Translator::trans('admin_settings.logs.error_download_failed'));
        }

        try {
            $this->logService->streamDownload(
                fileName:      $resolved['info']->name,
                filtered:      $isFiltered,
                filterRequest: $filterRequest,
                outputStream:  $stream,
                actorUserId:   $userId,
                ipAddress:     $request->ip(),
                userAgent:     $request->userAgent(),
            );
        } catch (ValidationException $e) {
            fwrite($stream, "\n[Error] " . $e->getMessage() . "\n");
        } finally {
            fclose($stream);
        }

        exit;
    }

    /**
     * Stößt die atomare `copytruncate`-Log-Rotation an (`system.logs.view` + `system.settings`).
     *
     * POST /admin/settings/system/logs/rotate
     */
    public function rotate(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        if (
            $userId <= 0
            || Session::isReadOnlyRevisor()
            || DemoMode::isEnabled()
            || !Session::hasPermission('system.logs.view')
            || !Session::hasPermission('system.settings')
        ) {
            Response::abort($request, 403, Translator::trans('admin_settings.logs.error_rotate_forbidden'));
        }

        // SA-AUD-M13: Rate-Limiting auf manueller Log-Rotation (+ Session-Lock-Freigabe bei JSON-Aufruf)
        $rl = RateLimiter::attempt('admin_system_logs_rotate', (string) $userId, 10, 60);
        if (!$rl['allowed']) {
            if ($request->wantsJson()) {
                Response::json([
                    'success' => false,
                    'data'    => null,
                    'error'   => ['code' => 429, 'message' => 'Zu viele Rotationsanfragen. Bitte warte einen Moment.'],
                ], 429);
            }
            Response::abort($request, 429, 'Zu viele Rotationsanfragen. Bitte warte einen Moment.');
        }
        if ($request->wantsJson()) {
            Session::releaseLock();
        }

        try {
            $result = $this->logService->rotateLogsNow(
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            $hasErrors = $result->errors !== [];
            $message = $result->rotatedFiles > 0
                ? Translator::trans('admin_settings.logs.flash_rotated', [
                    'count' => (string) $result->rotatedFiles,
                    'freed' => SystemLogService::formatBytes($result->bytesFreed),
                ])
                : Translator::trans('admin_settings.logs.flash_nothing_to_rotate');

            if ($hasErrors) {
                $message .= ' ' . implode(' ', $result->errors);
            }

            if ($request->wantsJson()) {
                Response::json([
                    'success' => true,
                    'data'    => [
                        'message'         => $message,
                        'rotated_files'   => $result->rotatedFiles,
                        'rotated_names'   => $result->rotatedNames,
                        'deleted_archives'=> $result->deletedArchives,
                        'bytes_freed'     => $result->bytesFreed,
                        'bytes_freed_human' => SystemLogService::formatBytes($result->bytesFreed),
                        'errors'          => $result->errors,
                    ],
                    'error'   => null,
                ]);
            }

            Session::flash($hasErrors ? 'warning' : 'success', $message);
        } catch (Throwable $e) {
            error_log('[SystemLogController] Manuelle Log-Rotation fehlgeschlagen: ' . $e->getMessage());
            $errMsg = Translator::trans('admin_settings.logs.flash_rotate_failed');
            if ($request->wantsJson()) {
                Response::json([
                    'success' => false,
                    'data'    => null,
                    'error'   => [
                        'code'    => 500,
                        'message' => $errMsg,
                    ],
                ], 500);
            }
            Session::flash('error', $errMsg);
        }

        Response::redirect('/admin/settings/system?tab=logs');
    }
}
