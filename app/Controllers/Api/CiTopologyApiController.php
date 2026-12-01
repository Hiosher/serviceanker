<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\CiTopologyRepository;
use App\Repositories\CmdbRepository;
use App\Services\CiTopologyService;
use PDO;
use Throwable;

final readonly class CiTopologyApiController
{
    private CiTopologyService $topologyService;

    public function __construct(
        ?CiTopologyService $topologyService = null,
    ) {
        if ($topologyService !== null) {
            $this->topologyService = $topologyService;
        } else {
            $pdo = null;
            try {
                $pdo = Database::getConnection();
            } catch (Throwable) {
                $pdo = new PDO('sqlite::memory:');
            }
            $topoRepo = new CiTopologyRepository($pdo);
            $cmdbRepo = new CmdbRepository($pdo);
            $this->topologyService = new CiTopologyService($topoRepo, $cmdbRepo);
        }
    }

    /**
     * GET /api/v1/cmdb/{id}/topology
     */
    public function graph(Request $request, string|int|array $params): void
    {
        $id = is_array($params) ? (int) ($params['id'] ?? 0) : (int) $params;
        $depth = (int) ($request->input('depth', 2));
        if ($depth < 1) {
            $depth = 1;
        } elseif ($depth > 5) {
            $depth = 5;
        }

        try {
            $graph = $this->topologyService->getTopologyGraph($id, $depth);
            Response::jsonSuccess($graph);
        } catch (Throwable $e) {
            Response::jsonError('Fehler beim Laden des Topologie-Graphen: ' . $e->getMessage(), 500);
        }
    }

    /**
     * GET /api/v1/cmdb/{id}/blast-radius
     */
    public function blastRadius(Request $request, string|int|array $params): void
    {
        $id = is_array($params) ? (int) ($params['id'] ?? 0) : (int) $params;
        $distance = max(1, min(10, (int) ($request->input('distance', 4))));

        try {
            $result = $this->topologyService->calculateBlastRadius($id, $distance);
            Response::jsonSuccess($result);
        } catch (Throwable $e) {
            Response::jsonError('Fehler bei der Berechnung des Blast-Radius: ' . $e->getMessage(), 500);
        }
    }
}

