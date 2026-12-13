<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\CiTopologyRepository;
use App\Repositories\CmdbRepository;

/**
 * Domänen-Service für die CMDB-Topologie-Visualisierung und Kaskaden-Auswirkungsanalyse (Blast Radius, F-044).
 *
 * Bereitet gerichtete Nachbarschaftsgraphen (Knoten, Kanten, Drift-Indikatoren) bis zu einer
 * konfigurierbaren Tiefe auf und gruppiert bei der Blast-Radius-Berechnung betroffene abhängige
 * Komponenten nach Services, Applikationen/Datenbanken und Infrastruktur.
 */
class CiTopologyService
{
    public function __construct(
        private CiTopologyRepository $topologyRepository,
        private CmdbRepository $cmdbRepository,
    ) {}

    /**
     * @return array{
     *     root_ci: array<string, mixed>|null,
     *     nodes: list<array<string, mixed>>,
     *     edges: list<array<string, mixed>>,
     *     summary: array{node_count: int, edge_count: int, has_drifts: bool}
     * }
     */
    public function getTopologyGraph(int $rootCiId, int $depth = 2): array
    {
        $rootCi = $this->cmdbRepository->findById($rootCiId);
        $graph = $this->topologyRepository->getGraphForCi($rootCiId, $depth);

        $nodeArrays = array_map(fn($n) => $n->toArray(), $graph['nodes']);
        $edgeArrays = array_map(fn($e) => $e->toArray(), $graph['edges']);

        $hasDrifts = false;
        foreach ($graph['nodes'] as $n) {
            if ($n->hasDrift) {
                $hasDrifts = true;
                break;
            }
        }

        return [
            'root_ci' => $rootCi ? [
                'id'        => $rootCi->id,
                'ci_number' => $rootCi->ciNumber,
                'name'      => $rootCi->name,
                'type'      => $rootCi->type->value,
                'status'    => $rootCi->status->value,
            ] : null,
            'nodes'   => $nodeArrays,
            'edges'   => $edgeArrays,
            'summary' => [
                'node_count' => count($nodeArrays),
                'edge_count' => count($edgeArrays),
                'has_drifts' => $hasDrifts,
            ],
        ];
    }

    /**
     * Erweitert einen Topologie-Graphen oder Blast-Radius um offene Schwachstellen-Indikatoren je CI (F-084).
     *
     * @param list<int> $ciIds
     * @param list<int>|null $allowedServiceCenterIds
     * @param list<int> $ownedCiIds
     * @return array<int, array{open_count: int, critical_count: int, kev_count: int, max_risk_score: float}>
     */
    public function getVulnerabilityRiskByCiIds(array $ciIds, ?array $allowedServiceCenterIds = null, array $ownedCiIds = []): array
    {
        if ($ciIds === []) {
            return [];
        }
        try {
            $repo = new \App\Repositories\VulnerabilityFindingRepository(\App\Core\Database::getConnection());
            return $repo->summarizeOpenByCiIds($ciIds, $allowedServiceCenterIds, $ownedCiIds);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Berechnet den Kaskaden-Auswirkungsbereich (Blast Radius) bei Ausfall oder Wartung eines CIs.
     * @return array{
     *     source_ci: array<string, mixed>|null,
     *     total_impacted_count: int,
     *     impacted_services: list<array<string, mixed>>,
     *     impacted_applications: list<array<string, mixed>>,
     *     impacted_infrastructure: list<array<string, mixed>>,
     *     all_impacted: list<array<string, mixed>>
     * }
     */
    public function calculateBlastRadius(int $sourceCiId, int $maxDistance = 4): array
    {
        $sourceCi = $this->cmdbRepository->findById($sourceCiId);
        $impacted = $this->topologyRepository->getImpactedCis($sourceCiId, $maxDistance);

        $services = [];
        $apps = [];
        $infra = [];

        foreach ($impacted as $item) {
            $type = $item['type'];
            if ($type === 'service') {
                $services[] = $item;
            } elseif (in_array($type, ['software', 'database'], true)) {
                $apps[] = $item;
            } else {
                $infra[] = $item;
            }
        }

        return [
            'source_ci'               => $sourceCi ? [
                'id'        => $sourceCi->id,
                'ci_number' => $sourceCi->ciNumber,
                'name'      => $sourceCi->name,
                'type'      => $sourceCi->type->value,
                'status'    => $sourceCi->status->value,
            ] : null,
            'total_impacted_count'    => count($impacted),
            'impacted_services'       => $services,
            'impacted_applications'   => $apps,
            'impacted_infrastructure' => $infra,
            'all_impacted'            => $impacted,
        ];
    }
}

