<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\CiChangeAttribute;
use PDO;

class CiChangeAttributeRepository
{
    public function __construct(
        private PDO $pdo,
    ) {}

    public function create(
        int $changeId,
        int $ciId,
        string $attributeKey,
        string $plannedValue,
        ?string $previousValue = null
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `ci_change_attributes` (
                change_id, ci_id, attribute_key, planned_value, previous_value, created_at
            ) VALUES (
                :change_id, :ci_id, :attribute_key, :planned_value, :previous_value, NOW()
            )
        ");
        $stmt->execute([
            'change_id'      => $changeId,
            'ci_id'          => $ciId,
            'attribute_key'  => $attributeKey,
            'planned_value'  => $plannedValue,
            'previous_value' => $previousValue,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<CiChangeAttribute>
     */
    public function findByChangeId(int $changeId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT cca.*,
                   t.ticket_number AS change_number,
                   ci.ci_number, ci.name AS ci_name
            FROM `ci_change_attributes` cca
            LEFT JOIN `tickets` t ON cca.change_id = t.id
            LEFT JOIN `configuration_items` ci ON cca.ci_id = ci.id
            WHERE cca.change_id = :change_id
            ORDER BY cca.id ASC
        ");
        $stmt->execute(['change_id' => $changeId]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = CiChangeAttribute::fromDatabaseRow($row);
        }
        return $results;
    }

    /**
     * @return list<CiChangeAttribute>
     */
    public function findPendingByChangeId(int $changeId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT cca.*,
                   t.ticket_number AS change_number,
                   ci.ci_number, ci.name AS ci_name
            FROM `ci_change_attributes` cca
            LEFT JOIN `tickets` t ON cca.change_id = t.id
            LEFT JOIN `configuration_items` ci ON cca.ci_id = ci.id
            WHERE cca.change_id = :change_id AND cca.applied_at IS NULL
            ORDER BY cca.id ASC
        ");
        $stmt->execute(['change_id' => $changeId]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = CiChangeAttribute::fromDatabaseRow($row);
        }
        return $results;
    }

    public function markApplied(int $id, string $previousValue): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `ci_change_attributes`
            SET previous_value = :previous_value,
                applied_at = NOW()
            WHERE id = :id
        ");
        $stmt->execute([
            'id'             => $id,
            'previous_value' => $previousValue,
        ]);
    }
}

