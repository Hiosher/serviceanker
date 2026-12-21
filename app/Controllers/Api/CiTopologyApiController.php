<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Enums\SystemModule;
use App\Repositories\CiTopologyRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\ServiceCenterRepository;
use App\Services\CiTopologyService;
use App\Services\ModuleManagementService;
use App\Services\VulnerabilityAccessService;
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
            $nodeIds = array_values(array_filter(array_map(static fn(array $n): int => (int) ($n['id'] ?? 0), $graph['nodes'])));
            $vulnRisk = $this->resolveVulnerabilityRisk($nodeIds);
            if ($vulnRisk !== []) {
                foreach ($graph['nodes'] as &$node) {
                    $nid = (int) ($node['id'] ?? 0);
                    $node['vulnerability_risk'] = $vulnRisk[$nid] ?? ['open_count' => 0, 'critical_count' => 0, 'kev_count' => 0, 'max_risk_score' => 0.0];
                }
                unset($node);
            }
            Response::jsonSuccess($graph);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('cmdb.messages.api_topology_error', ['message' => $e->getMessage()]), 500);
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
            $impactedIds = array_values(array_filter(array_map(static fn(array $item): int => (int) ($item['id'] ?? 0), $result['all_impacted'])));
            $vulnRisk = $this->resolveVulnerabilityRisk($impactedIds);
            if ($vulnRisk !== []) {
                $result['vulnerability_risk_by_ci'] = $vulnRisk;
            }
            Response::jsonSuccess($result);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('cmdb.messages.api_blast_radius_error', ['message' => $e->getMessage()]), 500);
        }
    }

    /**
     * @param list<int> $ciIds
     * @return array<int, array{open_count: int, critical_count: int, kev_count: int, max_risk_score: float}>
     */
    private function resolveVulnerabilityRisk(array $ciIds): array
    {
        if ($ciIds === []) {
            return [];
        }
        try {
            $mod = new ModuleManagementService();
            if (!$mod->isEnabled(SystemModule::VULNERABILITY_MANAGEMENT)) {
                return [];
            }
            $userId = (int) Session::get('user_id', 0);
            $roleSlug = (string) Session::get('role_slug', 'requester');
            $rawPerms = Session::get('permissions', []);
            $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
            if (
                $roleSlug !== 'admin'
                && !Session::isReadOnlyRevisor()
                && !in_array('vulnerability.view', $perms, true)
                && !in_array('vulnerability.view_own_assets', $perms, true)
                && !in_array('vulnerability.view_all', $perms, true)
            ) {
                return [];
            }
            $pdo = Database::getConnection();
            $access = new VulnerabilityAccessService(new ServiceCenterRepository($pdo), new CmdbRepository($pdo));
            return $this->topologyService->getVulnerabilityRiskByCiIds(
                $ciIds,
                $access->resolveAllowedServiceCenterIds($userId, $roleSlug, $perms),
                $access->resolveOwnedCiIdsForScope($userId, $roleSlug, $perms),
            );
        } catch (Throwable) {
            return [];
        }
    }
}

