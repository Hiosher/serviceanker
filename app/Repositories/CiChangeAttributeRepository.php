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
        $nowUtc = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            INSERT INTO `ci_change_attributes` (
                change_id, ci_id, attribute_key, planned_value, previous_value, created_at
            ) VALUES (
                :change_id, :ci_id, :attribute_key, :planned_value, :previous_value, :created_at
            )
        ");
        $stmt->execute([
            'change_id'      => $changeId,
            'ci_id'          => $ciId,
            'attribute_key'  => $attributeKey,
            'planned_value'  => $plannedValue,
            'previous_value' => $previousValue,
            'created_at'     => $nowUtc,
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
                   c.change_number AS change_number,
                   ci.ci_number, ci.name AS ci_name
            FROM `ci_change_attributes` cca
            LEFT JOIN `changes` c ON cca.change_id = c.id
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
                   c.change_number AS change_number,
                   ci.ci_number, ci.name AS ci_name
            FROM `ci_change_attributes` cca
            LEFT JOIN `changes` c ON cca.change_id = c.id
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
        $nowUtc = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `ci_change_attributes`
            SET previous_value = :previous_value,
                applied_at = :applied_at
            WHERE id = :id
        ");
        $stmt->execute([
            'id'             => $id,
            'previous_value' => $previousValue,
            'applied_at'     => $nowUtc,
        ]);
    }
}

