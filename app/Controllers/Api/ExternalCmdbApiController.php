<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Crypto;
use App\Core\Request;
use App\Core\Response;
use App\Core\Translator;
use App\Repositories\CmdbExternalConnectorRepository;
use App\Services\ExternalCmdbSyncService;
use Throwable;

final readonly class ExternalCmdbApiController
{
    public function __construct(
        private ExternalCmdbSyncService $syncService,
        private CmdbExternalConnectorRepository $connectorRepository,
    ) {}

    /**
     * Webhook-Endpunkt für Quellsystem-Events (z. B. i-doit Webhook oder externer Push-Trigger).
     */
    public function webhook(Request $request): void
    {
        $connectorId = (int) $request->input('connector_id', 0);
        if ($connectorId <= 0) {
            Response::jsonError(Translator::trans('cmdb.messages.api_webhook_invalid_connector_id'), 400);
        }

        $connector = $this->connectorRepository->findById($connectorId);
        if ($connector === null) {
            Response::jsonError(Translator::trans('cmdb.messages.external_not_found', ['id' => $connectorId]), 404);
        }
        if (!$connector->isActive) {
            Response::jsonError(Translator::trans('cmdb.messages.api_webhook_connector_disabled', ['id' => $connectorId]), 403);
        }

        $rawSecret = $connector->webhookSecretEncrypted ?? '';
        $secret = $rawSecret !== '' ? (Crypto::decrypt($rawSecret) ?? '') : '';
        if ($secret === '') {
            Response::jsonError(Translator::trans('cmdb.messages.api_webhook_no_secret'), 403);
        }

        if (!$this->verifyWebhookAuth($request, $secret)) {
            Response::jsonError(Translator::trans('cmdb.messages.api_webhook_invalid_auth'), 401);
        }

        try {
            $stats = $this->syncService->syncConnector($connectorId);
        } catch (Throwable $e) {
            error_log('[ExternalCmdbApiController] Webhook-Sync fehlgeschlagen: ' . $e->getMessage());
            Response::jsonError(Translator::trans('cmdb.messages.api_webhook_sync_error'), 500);
        }

        Response::jsonSuccess([
            'message' => Translator::trans('cmdb.messages.api_webhook_sync_success'),
            'stats'   => $stats,
        ]);
    }

    private function verifyWebhookAuth(Request $request, string $secret): bool
    {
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
            $rawBody = (string) file_get_contents('php://input');
            $expected = hash_hmac('sha256', $rawBody, $secret);
            return hash_equals($expected, strtolower($sigHeader));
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

