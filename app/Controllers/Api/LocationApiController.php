<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\LocationService;

/**
 * Datensparsame Read-Only-API für aktive Standorte (z. B. Profil-Auswahl & Self-Service-Formulare, F-126).
 */
final readonly class LocationApiController
{
    public function __construct(
        private LocationService $locationService,
    ) {}

    public function active(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::json(['success' => false, 'error' => 'Unauthorized'], 401);
            return;
        }
        Session::releaseLock();

        $locations = $this->locationService->listTree(onlyActive: true, includeUsageCounts: false);
        Response::json([
            'success' => true,
            'data'    => array_map(static fn($l): array => $l->toApiArray(), $locations),
        ]);
    }
}
