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

    public function __construct(
        private ExternalCmdbSyncService $syncService,
        private CmdbExternalConnectorRepository $connectorRepository,
    ) {}

    /**
     * Webhook-Endpunkt für Quellsystem-Events (z. B. i-doit Webhook oder externer Push-Trigger).
     */
    public function webhook(Request $request): void
    {
        // SA-M11: IP-basiertes Rate-Limiting gegen Secret-Brute-Force und Worker-Erschöpfung
        $ipLimit = RateLimiter::attempt('cmdb_external_webhook_ip', $request->ip(), 30, 60);
        if (!$ipLimit['allowed']) {
            header('Retry-After: ' . (string) max(1, $ipLimit['retry_after']));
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

        // Einheitliches HTTP 401 vor Existenz-/Status-/Secret-Prüfung verhindert Connector-Enumeration (LOW-07)
        if ($connector === null || !$connector->isActive || $secret === '' || !$this->verifyWebhookAuth($request, $secret)) {
            Response::jsonError(Translator::trans('cmdb.messages.api_webhook_invalid_auth'), 401);
            return;
        }

        // SA-M11: Pro-Connector-Cooldown gegen synchrone Sync-Amplification
        $connLimit = RateLimiter::attempt('cmdb_external_webhook_conn', 'conn:' . $connectorId, 6, 60);
        if (!$connLimit['allowed']) {
            header('Retry-After: ' . (string) max(1, $connLimit['retry_after']));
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

    private function verifyWebhookAuth(Request $request, string $secret): bool
    {
        // SA-M11: Optionaler Replay-Schutz über X-Webhook-Timestamp (±300 s Fenster)
        $tsHeader = trim((string) ($request->header('X-Webhook-Timestamp') ?? ''));
        if ($tsHeader !== '') {
            $ts = ctype_digit($tsHeader) ? (int) $tsHeader : strtotime($tsHeader);
            if ($ts === false || $ts <= 0 || abs(time() - $ts) > self::MAX_TIMESTAMP_DRIFT_SECONDS) {
                return false;
            }
        }

        // 1. HMAC-SHA256 Signatur prüfen (X-Webhook-Signature oder X-Hub-Signature-256)
        $sigHeader = trim((string) (
            $request->header('X-Webhook-Signature')
            ?? $request->header('X-Hub-Signature-256')
            ?? ''
        ));
        if ($sigHeader !== '') {
            if (str_starts_with(strtolower($sigHeader), 'sha256=')) {
                $sigHeader = substr($sigHeader, 7);
            }
            $rawBody = $request->rawBody();
            $expectedPlain = hash_hmac('sha256', $rawBody, $secret);
            if ($tsHeader !== '') {
                $expectedStamped = hash_hmac('sha256', $tsHeader . '.' . $rawBody, $secret);
                return hash_equals($expectedStamped, strtolower($sigHeader))
                    || hash_equals($expectedPlain, strtolower($sigHeader));
            }
            return hash_equals($expectedPlain, strtolower($sigHeader));
        }

        // 2. Bearer-Token oder explizites Secret-Header-Token prüfen
        $authHeader = trim((string) ($request->header('Authorization') ?? ''));
        if (preg_match('/^Bearer\s+(.+)$/i', $authHeader, $matches)) {
            return hash_equals($secret, trim($matches[1]));
        }

        $secretHeader = trim((string) ($request->header('X-Webhook-Secret') ?? ''));
        if ($secretHeader !== '') {
            return hash_equals($secret, $secretHeader);
        }

        return false;
    }
}

