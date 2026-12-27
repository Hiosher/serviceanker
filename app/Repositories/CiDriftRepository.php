<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\CiDrift;
use PDO;

class CiDriftRepository
{
    public function __construct(
        private PDO $pdo,
    ) {}

    public function create(
        int $ciId,
        ?int $baselineId,
        ?int $changeId,
        string $driftType,
        string $fieldName,
        ?string $expectedValue,
        ?string $actualValue,
        string $status = 'detected'
    ): int {
        $nowUtc = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            INSERT INTO `ci_drifts` (
                ci_id, baseline_id, change_id, drift_type, field_name, expected_value, actual_value, status, detected_at
            ) VALUES (
                :ci_id, :baseline_id, :change_id, :drift_type, :field_name, :expected_value, :actual_value, :status, :detected_at
            )
        ");
        $stmt->execute([
            'ci_id'          => $ciId,
            'baseline_id'    => $baselineId,
            'change_id'      => $changeId,
            'drift_type'     => $driftType,
            'field_name'     => $fieldName,
            'expected_value' => $expectedValue,
            'actual_value'   => $actualValue,
            'status'         => $status,
            'detected_at'    => $nowUtc,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findById(int $id): ?CiDrift
    {
        $stmt = $this->pdo->prepare("
            SELECT d.*,
                   ci.ci_number, ci.name AS ci_name,
                   b.baseline_number,
                   c.change_number AS change_ticket_number,
                   ru.first_name AS resolver_first_name, ru.last_name AS resolver_last_name
            FROM `ci_drifts` d
            LEFT JOIN `configuration_items` ci ON d.ci_id = ci.id
            LEFT JOIN `ci_baselines` b ON d.baseline_id = b.id
            LEFT JOIN `changes` c ON d.change_id = c.id
            LEFT JOIN `users` ru ON d.resolved_by = ru.id
            WHERE d.id = :id
            LIMIT 1
        ");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? CiDrift::fromDatabaseRow($row) : null;
    }

    public function findExistingOpen(int $ciId, string $fieldName): ?CiDrift
    {
        $stmt = $this->pdo->prepare("
            SELECT d.*,
                   ci.ci_number, ci.name AS ci_name,
                   b.baseline_number,
                   c.change_number AS change_ticket_number,
                   ru.first_name AS resolver_first_name, ru.last_name AS resolver_last_name
            FROM `ci_drifts` d
            LEFT JOIN `configuration_items` ci ON d.ci_id = ci.id
            LEFT JOIN `ci_baselines` b ON d.baseline_id = b.id
            LEFT JOIN `changes` c ON d.change_id = c.id
            LEFT JOIN `users` ru ON d.resolved_by = ru.id
            WHERE d.ci_id = :ci_id AND d.field_name = :field_name AND d.status IN ('detected', 'acknowledged')
            ORDER BY d.id DESC
            LIMIT 1
        ");
        $stmt->execute(['ci_id' => $ciId, 'field_name' => $fieldName]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? CiDrift::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<CiDrift>
     */
    public function findAll(?string $status = null, ?int $ciId = null): array
    {
        $sql = "
            SELECT d.*,
                   ci.ci_number, ci.name AS ci_name,
                   b.baseline_number,
                   c.change_number AS change_ticket_number,
                   ru.first_name AS resolver_first_name, ru.last_name AS resolver_last_name
            FROM `ci_drifts` d
            LEFT JOIN `configuration_items` ci ON d.ci_id = ci.id
            LEFT JOIN `ci_baselines` b ON d.baseline_id = b.id
            LEFT JOIN `changes` c ON d.change_id = c.id
            LEFT JOIN `users` ru ON d.resolved_by = ru.id
            WHERE 1=1
        ";
        $params = [];
        if ($status !== null) {
            $sql .= " AND d.status = :status ";
            $params['status'] = $status;
        }
        if ($ciId !== null) {
            $sql .= " AND d.ci_id = :ci_id ";
            $params['ci_id'] = $ciId;
        }
        $sql .= " ORDER BY d.detected_at DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = CiDrift::fromDatabaseRow($row);
        }
        return $results;
    }

    /**
     * Filtert Drifts nach Status-Gruppe (`open` | `resolved` | `all`) sowie optionalem CI (F-094).
     *
     * @return list<CiDrift>
     */
    public function findByStatusGroup(string $statusGroup = 'open', ?int $ciId = null): array
    {
        $sql = "
            SELECT d.*,
                   ci.ci_number, ci.name AS ci_name,
                   b.baseline_number,
                   c.change_number AS change_ticket_number,
                   ru.first_name AS resolver_first_name, ru.last_name AS resolver_last_name
            FROM `ci_drifts` d
            LEFT JOIN `configuration_items` ci ON d.ci_id = ci.id
            LEFT JOIN `ci_baselines` b ON d.baseline_id = b.id
            LEFT JOIN `changes` c ON d.change_id = c.id
            LEFT JOIN `users` ru ON d.resolved_by = ru.id
            WHERE 1=1
        ";
        $params = [];

        if ($statusGroup === 'open') {
            $sql .= " AND d.status IN ('detected', 'acknowledged')";
        } elseif ($statusGroup === 'resolved') {
            $sql .= " AND d.status IN ('accepted_as_baseline', 'reverted')";
        }

        if ($ciId !== null) {
            $sql .= " AND d.ci_id = :ci_id";
            $params['ci_id'] = $ciId;
        }

        $sql .= " ORDER BY d.detected_at DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = CiDrift::fromDatabaseRow($row);
        }
        return $results;
    }

    /**
     * @return list<CiDrift>
     */
    public function findOpenByCiId(int $ciId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT d.*,
                   ci.ci_number, ci.name AS ci_name,
                   b.baseline_number,
                   c.change_number AS change_ticket_number,
                   ru.first_name AS resolver_first_name, ru.last_name AS resolver_last_name
            FROM `ci_drifts` d
            LEFT JOIN `configuration_items` ci ON d.ci_id = ci.id
            LEFT JOIN `ci_baselines` b ON d.baseline_id = b.id
            LEFT JOIN `changes` c ON d.change_id = c.id
            LEFT JOIN `users` ru ON d.resolved_by = ru.id
            WHERE d.ci_id = :ci_id AND d.status IN ('detected', 'acknowledged')
            ORDER BY d.detected_at DESC
        ");
        $stmt->execute(['ci_id' => $ciId]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = CiDrift::fromDatabaseRow($row);
        }
        return $results;
    }

    public function countOpen(): int
    {
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM `ci_drifts` WHERE status IN ('detected', 'acknowledged')");
        return (int) $stmt->fetchColumn();
    }

    public function countOpenByCiId(int $ciId): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `ci_drifts` WHERE ci_id = :ci_id AND status IN ('detected', 'acknowledged')");
        $stmt->execute(['ci_id' => $ciId]);
        return (int) $stmt->fetchColumn();
    }

    public function resolve(int $id, string $status, int $resolvedBy, ?string $resolutionNotes): void
    {
        $nowUtc = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `ci_drifts`
            SET status = :status,
                resolved_by = :resolved_by,
                resolution_notes = :resolution_notes,
                resolved_at = :resolved_at
            WHERE id = :id
        ");
        $stmt->execute([
            'id'               => $id,
            'status'           => $status,
            'resolved_by'      => $resolvedBy,
            'resolution_notes' => $resolutionNotes,
            'resolved_at'      => $nowUtc,
        ]);
    }
}

