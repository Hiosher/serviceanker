<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Crypto;
use App\Core\Request;
use App\Core\Response;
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
            Response::jsonError('Parameter connector_id fehlt oder ist ungültig.', 400);
        }

        $connector = $this->connectorRepository->findById($connectorId);
        if ($connector === null) {
            Response::jsonError("Connector #{$connectorId} wurde nicht gefunden.", 404);
        }
        if (!$connector->isActive) {
            Response::jsonError("Connector #{$connectorId} ist deaktiviert.", 403);
        }

        $rawSecret = $connector->webhookSecretEncrypted ?? '';
        $secret = $rawSecret !== '' ? (Crypto::decrypt($rawSecret) ?? '') : '';
        if ($secret === '') {
            Response::jsonError('Für diesen Connector ist kein Webhook-Secret konfiguriert.', 403);
        }

        if (!$this->verifyWebhookAuth($request, $secret)) {
            Response::jsonError('Ungültige oder fehlende Webhook-Signatur bzw. Authentifizierung.', 401);
        }

        try {
            $stats = $this->syncService->syncConnector($connectorId);
        } catch (Throwable $e) {
            error_log('[ExternalCmdbApiController] Webhook-Sync fehlgeschlagen: ' . $e->getMessage());
            Response::jsonError('Interner Fehler bei der Webhook-Synchronisation.', 500);
        }

        Response::jsonSuccess([
            'message' => 'Inbound-Synchronisation via Webhook erfolgreich ausgeführt.',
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

