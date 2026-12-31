<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Crypto;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Translator;
use App\Repositories\CmdbExternalConnectorRepository;
use App\Services\ExternalCmdbSyncService;
use Throwable;

final readonly class ExternalCmdbApiController
{
    private const MAX_TIMESTAMP_DRIFT_SECONDS = 300;
    // SA-AUD-M06: Mindestens 2 * MAX_TIMESTAMP_DRIFT_SECONDS + 60 s, um Replays bei positiver Uhrzeitabweichung auszuschließen
    private const REPLAY_TTL_SECONDS = 660;
    private const MAX_REPLAY_ENTRIES_PER_CONNECTOR = 2000;
    private const DEFAULT_REPLAY_CACHE_SUBDIR = 'storage/cache/webhook_replays';

    public function __construct(
        private ExternalCmdbSyncService $syncService,
        private CmdbExternalConnectorRepository $connectorRepository,
        private ?string $replayCacheDir = null,
        private ?string $rateLimitStorageDir = null,
    ) {}

    /**
     * Webhook-Endpunkt für Quellsystem-Events (z. B. i-doit Webhook oder externer Push-Trigger).
     */
    public function webhook(Request $request): void
    {
        // SA-M11 / M-01: IP-basiertes Fail-Closed-Rate-Limiting gegen Secret-Brute-Force und Worker-Erschöpfung
        $ipLimit = RateLimiter::attempt('cmdb_external_webhook_ip', $request->ip(), 30, 60, storageDir: $this->rateLimitStorageDir, failClosed: true);
        if (!$ipLimit['allowed']) {
            if (!headers_sent()) {
                header('Retry-After: ' . (string) max(1, $ipLimit['retry_after']));
            }
            Response::jsonError('Zu viele Webhook-Anfragen. Bitte warte einen Moment.', 429);
            return;
        }

        $connectorId = (int) $request->input('connector_id', 0);
        if ($connectorId <= 0) {
            Response::jsonError(Translator::trans('cmdb.messages.api_webhook_invalid_connector_id'), 400);
            return;
        }

        $connector = $this->connectorRepository->findById($connectorId);
        $rawSecret = ($connector !== null && $connector->isActive)
            ? ($connector->webhookSecretEncrypted ?? '')
            : '';
        $secret = $rawSecret !== '' ? (Crypto::decrypt($rawSecret) ?? '') : '';

        // Einheitliches HTTP 401 vor Existenz-/Status-/Secret-/Replay-Prüfung verhindert Connector-Enumeration (LOW-07, M-03)
        if ($connector === null || !$connector->isActive || $secret === '' || !$this->verifyWebhookAuth($request, $secret, $connectorId)) {
            Response::jsonError(Translator::trans('cmdb.messages.api_webhook_invalid_auth'), 401);
            return;
        }

        // SA-M11: Pro-Connector-Cooldown gegen synchrone Sync-Amplification
        $connLimit = RateLimiter::attempt('cmdb_external_webhook_conn', 'conn:' . $connectorId, 6, 60, storageDir: $this->rateLimitStorageDir, failClosed: true);
        if (!$connLimit['allowed']) {
            if (!headers_sent()) {
                header('Retry-After: ' . (string) max(1, $connLimit['retry_after']));
            }
            Response::jsonError('Synchronisations-Cooldown für diesen Connector aktiv. Bitte später erneut senden.', 429);
            return;
        }

        try {
            $stats = $this->syncService->syncConnector($connectorId);
        } catch (Throwable $e) {
            error_log('[ExternalCmdbApiController] Webhook-Sync fehlgeschlagen: ' . $e->getMessage());
            Response::jsonError(Translator::trans('cmdb.messages.api_webhook_sync_error'), 500);
            return;
        }

        Response::jsonSuccess([
            'message' => Translator::trans('cmdb.messages.api_webhook_sync_success'),
            'stats'   => $stats,
        ]);
    }

    /**
     * Erzwingt strikten Replay-Schutz (M-03 / F-119):
     * 1. Pflicht-Header X-Webhook-Timestamp im ±300-s-Fenster.
     * 2. Pflicht-HMAC-SHA256 über "<timestamp>.<rawBody>" (kein unsignierter Bearer/Secret-Fallback).
     * 3. Atomarer 360-s-Replay-Cache (flock-synchronisiert, Fail-Closed).
     */
    private function verifyWebhookAuth(Request $request, string $secret, int $connectorId): bool
    {
        $tsHeader = trim((string) ($request->header('X-Webhook-Timestamp') ?? ''));
        if ($tsHeader === '') {
            return false;
        }

        $ts = ctype_digit($tsHeader) ? (int) $tsHeader : strtotime($tsHeader);
        if ($ts === false || $ts <= 0 || abs(time() - $ts) > self::MAX_TIMESTAMP_DRIFT_SECONDS) {
            return false;
        }

        $sigHeader = trim((string) (
            $request->header('X-Webhook-Signature')
            ?? $request->header('X-Hub-Signature-256')
            ?? ''
        ));
        if ($sigHeader === '') {
            return false;
        }

        if (str_starts_with(strtolower($sigHeader), 'sha256=')) {
            $sigHeader = substr($sigHeader, 7);
        }

        $sigLower = strtolower(trim($sigHeader));
        if (preg_match('/^[a-f0-9]{64}$/', $sigLower) !== 1) {
            return false;
        }

        $rawBody = $request->rawBody();
        $expectedStamped = hash_hmac('sha256', $tsHeader . '.' . $rawBody, $secret);
        if (!hash_equals($expectedStamped, $sigLower)) {
            return false;
        }

        return $this->registerWebhookSignatureOnce($connectorId, $tsHeader, $sigLower, $ts);
    }

    /**
     * Registriert eine verifizierte Webhook-Signatur atomar im Replay-Cache (TTL >= max(now, ts) + 360 s / mind. 660 s).
     * Gibt false zurück bei Replay oder nicht schreibbarem Cache (Fail-Closed).
     */
    private function registerWebhookSignatureOnce(int $connectorId, string $tsHeader, string $sigLower, int $requestTimestamp = 0): bool
    {
        $dir = $this->resolveReplayCacheDir();
        if ($dir === null) {
            error_log('[Security/ExternalCmdbApiController] Replay-Cache-Verzeichnis nicht verfügbar (fail-closed).');
            return false;
        }

        $filePath = $dir . DIRECTORY_SEPARATOR . 'connector_' . max(0, $connectorId) . '.json';
        if (is_link($filePath)) {
            error_log('[Security/ExternalCmdbApiController] Symlink im Replay-Cache abgewiesen (fail-closed).');
            return false;
        }

        $fp = @fopen($filePath, 'c+');
        if ($fp === false) {
            error_log('[Security/ExternalCmdbApiController] Replay-Cache-Datei nicht öffenbar (fail-closed).');
            return false;
        }

        try {
            if (!@flock($fp, LOCK_EX)) {
                return false;
            }
            @chmod($filePath, 0640);

            $now = time();
            $raw = stream_get_contents($fp);
            $entries = [];
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $key => $expTs) {
                        if (is_string($key) && (is_int($expTs) || is_float($expTs)) && (int) $expTs > $now) {
                            $entries[$key] = (int) $expTs;
                        }
                    }
                }
            }

            $replayKey = hash('sha256', $connectorId . '|' . $tsHeader . '|' . $sigLower);
            if (isset($entries[$replayKey])) {
                return false;
            }

            $effectiveBaseTs = max($now, $requestTimestamp);
            $entries[$replayKey] = max(
                $now + self::REPLAY_TTL_SECONDS,
                $effectiveBaseTs + self::MAX_TIMESTAMP_DRIFT_SECONDS + 60
            );
            if (count($entries) > self::MAX_REPLAY_ENTRIES_PER_CONNECTOR) {
                arsort($entries, SORT_NUMERIC);
                $entries = array_slice($entries, 0, self::MAX_REPLAY_ENTRIES_PER_CONNECTOR, true);
            }

            rewind($fp);
            ftruncate($fp, 0);
            fwrite($fp, (string) json_encode($entries));
            fflush($fp);

            return true;
        } finally {
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }
    }

    private function resolveReplayCacheDir(): ?string
    {
        if ($this->replayCacheDir !== null && trim($this->replayCacheDir) !== '') {
            $dir = rtrim($this->replayCacheDir, '/\\');
            if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
                return null;
            }
            return $dir;
        }

        $base = defined('BASE_PATH') ? (string) BASE_PATH : dirname(__DIR__, 3);
        $dir = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . self::DEFAULT_REPLAY_CACHE_SUBDIR;
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            return null;
        }

        return $dir;
    }
}

