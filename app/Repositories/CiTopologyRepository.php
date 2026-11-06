<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\CiTopologyEdge;
use App\Models\CiTopologyNode;
use PDO;

class CiTopologyRepository
{
    public function __construct(
        private PDO $pdo,
    ) {}

    /**
     * @return array{nodes: list<CiTopologyNode>, edges: list<CiTopologyEdge>}
     */
    public function getGraphForCi(int $rootCiId, int $maxDepth = 2): array
    {
        $visitedNodes = [];
        $nodes = [];
        $edges = [];

        $queue = [[$rootCiId, 0]];
        $visitedNodes[$rootCiId] = true;

        while (!empty($queue)) {
            [$currentId, $depth] = array_shift($queue);

            // Fetch CI node details
            $node = $this->fetchNode($currentId, $currentId === $rootCiId);
            if ($node !== null) {
                $nodes[] = $node;
            }

            if ($depth >= $maxDepth) {
                continue;
            }

            // Find all relationships (both parent and child)
            $stmt = $this->pdo->prepare("
                SELECT parent_ci_id, child_ci_id, relation_type
                FROM `ci_relationships`
                WHERE parent_ci_id = :ci_id1 OR child_ci_id = :ci_id2
            ");
            $stmt->execute(['ci_id1' => $currentId, 'ci_id2' => $currentId]);
            $relations = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($relations as $rel) {
                $pId = (int) $rel['parent_ci_id'];
                $cId = (int) $rel['child_ci_id'];
                $relType = (string) $rel['relation_type'];

                $direction = ($currentId === $pId) ? 'downstream' : 'upstream';
                $neighborId = ($currentId === $pId) ? $cId : $pId;

                $edgeKey = "{$pId}->{$cId}:{$relType}";
                if (!isset($edges[$edgeKey])) {
                    $edges[$edgeKey] = new CiTopologyEdge(
                        sourceId: $pId,
                        targetId: $cId,
                        relationshipType: $relType,
                        direction: $direction,
                    );
                }

                if (!isset($visitedNodes[$neighborId])) {
                    $visitedNodes[$neighborId] = true;
                    $queue[] = [$neighborId, $depth + 1];
                }
            }
        }

        return [
            'nodes' => array_values($nodes),
            'edges' => array_values($edges),
        ];
    }

    /**
     * Ermittelt alle CIs, die direkt oder indirekt von einem Ausfall dieses CI betroffen sind (Blast Radius).
     * @return list<array{id: int, ci_number: string, name: string, type: string, status: string, distance: int}>
     */
    public function getImpactedCis(int $sourceCiId, int $maxDistance = 5): array
    {
        $impacted = [];
        $visited = [$sourceCiId => true];
        $queue = [[$sourceCiId, 0]];

        while (!empty($queue)) {
            [$currId, $dist] = array_shift($queue);

            if ($dist >= $maxDistance) {
                continue;
            }

            // Betroffen sind sowohl Kinder (die auf dem Server laufen) als auch Eltern (Dienste, die darauf aufbauen)
            $stmt = $this->pdo->prepare("
                SELECT DISTINCT
                    CASE WHEN parent_ci_id = :id1 THEN child_ci_id ELSE parent_ci_id END AS affected_id
                FROM `ci_relationships`
                WHERE parent_ci_id = :id2 OR child_ci_id = :id3
            ");
            $stmt->execute(['id1' => $currId, 'id2' => $currId, 'id3' => $currId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as $row) {
                $affId = (int) $row['affected_id'];
                if (!isset($visited[$affId])) {
                    $visited[$affId] = true;
                    $ciDetails = $this->fetchCiSimple($affId);
                    if ($ciDetails) {
                        $ciDetails['distance'] = $dist + 1;
                        $impacted[] = $ciDetails;
                        $queue[] = [$affId, $dist + 1];
                    }
                }
            }
        }

        return $impacted;
    }

    private function fetchNode(int $id, bool $isRoot): ?CiTopologyNode
    {
        $stmt = $this->pdo->prepare("
            SELECT ci.id, ci.ci_number, ci.name, ci.type, ci.status, ci.ip_address, ci.location,
                   (SELECT COUNT(*) FROM `ci_drifts` d WHERE d.ci_id = ci.id AND d.status IN ('detected', 'acknowledged')) AS open_drifts
            FROM `configuration_items` ci
            WHERE ci.id = :id
            LIMIT 1
        ");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        return new CiTopologyNode(
            id: (int) $row['id'],
            ciNumber: (string) $row['ci_number'],
            name: (string) $row['name'],
            type: (string) $row['type'],
            status: (string) $row['status'],
            ipAddress: isset($row['ip_address']) ? (string) $row['ip_address'] : null,
            location: isset($row['location']) ? (string) $row['location'] : null,
            isRoot: $isRoot,
            hasDrift: ((int) ($row['open_drifts'] ?? 0)) > 0,
        );
    }

    /**
     * @return array{id: int, ci_number: string, name: string, type: string, status: string}|null
     */
    private function fetchCiSimple(int $id): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, ci_number, name, type, status
            FROM `configuration_items`
            WHERE id = :id
            LIMIT 1
        ");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        return [
            'id'        => (int) $row['id'],
            'ci_number' => (string) $row['ci_number'],
            'name'      => (string) $row['name'],
            'type'      => (string) $row['type'],
            'status'    => (string) $row['status'],
        ];
    }
}

