<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Services\ExternalCmdbSyncService;
use Throwable;

final readonly class ExternalCmdbApiController
{
    public function __construct(
        private ExternalCmdbSyncService $syncService,
    ) {}

    /**
     * Webhook-Endpunkt für Quellsystem-Events (z. B. i-doit Webhook oder externer Push-Trigger).
     */
    public function webhook(Request $request): void
    {
        try {
            $connectorId = (int) $request->input('connector_id', 0);
            if ($connectorId <= 0) {
                Response::jsonError('Parameter connector_id fehlt oder ist ungültig.', 400);
                return;
            }

            $stats = $this->syncService->syncConnector($connectorId);

            Response::jsonSuccess([
                'message' => 'Inbound-Synchronisation via Webhook erfolgreich ausgeführt.',
                'stats'   => $stats,
            ]);
        } catch (Throwable $e) {
            Response::jsonError('Webhook-Fehler: ' . $e->getMessage(), 500);
        }
    }
}

