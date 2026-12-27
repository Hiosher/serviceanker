<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\CiBaseline;
use App\Models\CiBaselineItem;
use PDO;

class CiBaselineRepository
{
    public function __construct(
        private PDO $pdo,
    ) {}

    public function generateBaselineNumber(): string
    {
        $date = date('Ymd');
        $prefix = 'BASE#' . $date . '-';
        $stmt = $this->pdo->prepare("
            SELECT baseline_number FROM `ci_baselines` 
            WHERE baseline_number LIKE :prefix 
            ORDER BY id DESC LIMIT 1
        ");
        $stmt->execute(['prefix' => $prefix . '%']);
        $last = $stmt->fetchColumn();

        if ($last) {
            $seq = (int) substr((string) $last, strlen($prefix)) + 1;
        } else {
            $seq = 1;
        }

        return sprintf('%s%04d', $prefix, $seq);
    }

    public function create(
        string $baselineNumber,
        string $name,
        ?string $description,
        ?int $serviceCiId,
        string $status,
        int $createdBy
    ): int {
        $nowUtc = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            INSERT INTO `ci_baselines` (
                baseline_number, name, description, service_ci_id, status, created_by, created_at, updated_at
            ) VALUES (
                :baseline_number, :name, :description, :service_ci_id, :status, :created_by, :created_at, :updated_at
            )
        ");
        $stmt->execute([
            'baseline_number' => $baselineNumber,
            'name'            => $name,
            'description'     => $description,
            'service_ci_id'   => $serviceCiId,
            'status'          => $status,
            'created_by'      => $createdBy,
            'created_at'      => $nowUtc,
            'updated_at'      => $nowUtc,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function createItem(int $baselineId, int $ciId, string $snapshotData): void
    {
        $nowStr = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $checkStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM `ci_baseline_items`
            WHERE baseline_id = :baseline_id AND ci_id = :ci_id
        ");
        $checkStmt->execute([
            'baseline_id' => $baselineId,
            'ci_id'       => $ciId,
        ]);

        if ((int) $checkStmt->fetchColumn() > 0) {
            $stmt = $this->pdo->prepare("
                UPDATE `ci_baseline_items`
                SET snapshot_data = :snapshot_data
                WHERE baseline_id = :baseline_id AND ci_id = :ci_id
            ");
            $stmt->execute([
                'snapshot_data' => $snapshotData,
                'baseline_id'   => $baselineId,
                'ci_id'         => $ciId,
            ]);
            return;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `ci_baseline_items` (baseline_id, ci_id, snapshot_data, created_at)
            VALUES (:baseline_id, :ci_id, :snapshot_data, :created_at)
        ");
        $stmt->execute([
            'baseline_id'   => $baselineId,
            'ci_id'         => $ciId,
            'snapshot_data' => $snapshotData,
            'created_at'    => $nowStr,
        ]);
    }

    public function findById(int $id): ?CiBaseline
    {
        $stmt = $this->pdo->prepare("
            SELECT b.*,
                   cu.first_name AS creator_first_name, cu.last_name AS creator_last_name,
                   au.first_name AS approver_first_name, au.last_name AS approver_last_name,
                   ci.name AS service_ci_name,
                   (SELECT COUNT(*) FROM `ci_baseline_items` bi WHERE bi.baseline_id = b.id) AS item_count
            FROM `ci_baselines` b
            LEFT JOIN `users` cu ON b.created_by = cu.id
            LEFT JOIN `users` au ON b.approved_by = au.id
            LEFT JOIN `configuration_items` ci ON b.service_ci_id = ci.id
            WHERE b.id = :id
            LIMIT 1
        ");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? CiBaseline::fromDatabaseRow($row) : null;
    }

    public function findByNumber(string $number): ?CiBaseline
    {
        $stmt = $this->pdo->prepare("
            SELECT b.*,
                   cu.first_name AS creator_first_name, cu.last_name AS creator_last_name,
                   au.first_name AS approver_first_name, au.last_name AS approver_last_name,
                   ci.name AS service_ci_name,
                   (SELECT COUNT(*) FROM `ci_baseline_items` bi WHERE bi.baseline_id = b.id) AS item_count
            FROM `ci_baselines` b
            LEFT JOIN `users` cu ON b.created_by = cu.id
            LEFT JOIN `users` au ON b.approved_by = au.id
            LEFT JOIN `configuration_items` ci ON b.service_ci_id = ci.id
            WHERE b.baseline_number = :number
            LIMIT 1
        ");
        $stmt->execute(['number' => $number]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? CiBaseline::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<CiBaseline>
     */
    public function findAll(?string $status = null): array
    {
        $sql = "
            SELECT b.*,
                   cu.first_name AS creator_first_name, cu.last_name AS creator_last_name,
                   au.first_name AS approver_first_name, au.last_name AS approver_last_name,
                   ci.name AS service_ci_name,
                   (SELECT COUNT(*) FROM `ci_baseline_items` bi WHERE bi.baseline_id = b.id) AS item_count
            FROM `ci_baselines` b
            LEFT JOIN `users` cu ON b.created_by = cu.id
            LEFT JOIN `users` au ON b.approved_by = au.id
            LEFT JOIN `configuration_items` ci ON b.service_ci_id = ci.id
        ";
        $params = [];
        if ($status !== null) {
            $sql .= " WHERE b.status = :status ";
            $params['status'] = $status;
        }
        $sql .= " ORDER BY b.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = CiBaseline::fromDatabaseRow($row);
        }
        return $results;
    }

    /**
     * @return list<CiBaselineItem>
     */
    public function findItems(int $baselineId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT bi.*, ci.ci_number, ci.name AS ci_name, ci.type AS ci_type
            FROM `ci_baseline_items` bi
            LEFT JOIN `configuration_items` ci ON bi.ci_id = ci.id
            WHERE bi.baseline_id = :baseline_id
            ORDER BY ci.name ASC
        ");
        $stmt->execute(['baseline_id' => $baselineId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = CiBaselineItem::fromDatabaseRow($row);
        }
        return $items;
    }

    public function findItemByCi(int $baselineId, int $ciId): ?CiBaselineItem
    {
        $stmt = $this->pdo->prepare("
            SELECT bi.*, ci.ci_number, ci.name AS ci_name, ci.type AS ci_type
            FROM `ci_baseline_items` bi
            LEFT JOIN `configuration_items` ci ON bi.ci_id = ci.id
            WHERE bi.baseline_id = :baseline_id AND bi.ci_id = :ci_id
            LIMIT 1
        ");
        $stmt->execute(['baseline_id' => $baselineId, 'ci_id' => $ciId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? CiBaselineItem::fromDatabaseRow($row) : null;
    }

    public function updateStatus(int $id, string $status, ?int $approvedBy = null, ?string $approvedAt = null): void
    {
        $nowUtc = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `ci_baselines`
            SET status = :status,
                approved_by = COALESCE(:approved_by, approved_by),
                approved_at = COALESCE(:approved_at, approved_at),
                updated_at = :updated_at
            WHERE id = :id
        ");
        $stmt->execute([
            'id'          => $id,
            'status'      => $status,
            'approved_by' => $approvedBy,
            'approved_at' => $approvedAt,
            'updated_at'  => $nowUtc,
        ]);
    }

    public function findActiveByServiceCi(int $serviceCiId): ?CiBaseline
    {
        $stmt = $this->pdo->prepare("
            SELECT b.*,
                   cu.first_name AS creator_first_name, cu.last_name AS creator_last_name,
                   au.first_name AS approver_first_name, au.last_name AS approver_last_name,
                   ci.name AS service_ci_name,
                   (SELECT COUNT(*) FROM `ci_baseline_items` bi WHERE bi.baseline_id = b.id) AS item_count
            FROM `ci_baselines` b
            LEFT JOIN `users` cu ON b.created_by = cu.id
            LEFT JOIN `users` au ON b.approved_by = au.id
            LEFT JOIN `configuration_items` ci ON b.service_ci_id = ci.id
            WHERE b.service_ci_id = :service_ci_id AND b.status = 'active'
            ORDER BY b.id DESC
            LIMIT 1
        ");
        $stmt->execute(['service_ci_id' => $serviceCiId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? CiBaseline::fromDatabaseRow($row) : null;
    }

    /**
     * Findet alle Baselines, in denen ein bestimmtes CI enthalten ist.
     * @return list<CiBaseline>
     */
    public function findBaselinesContainingCi(int $ciId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT b.*,
                   cu.first_name AS creator_first_name, cu.last_name AS creator_last_name,
                   au.first_name AS approver_first_name, au.last_name AS approver_last_name,
                   ci.name AS service_ci_name,
                   (SELECT COUNT(*) FROM `ci_baseline_items` bi2 WHERE bi2.baseline_id = b.id) AS item_count
            FROM `ci_baselines` b
            INNER JOIN `ci_baseline_items` bi ON b.id = bi.baseline_id
            LEFT JOIN `users` cu ON b.created_by = cu.id
            LEFT JOIN `users` au ON b.approved_by = au.id
            LEFT JOIN `configuration_items` ci ON b.service_ci_id = ci.id
            WHERE bi.ci_id = :ci_id
            ORDER BY b.id DESC
        ");
        $stmt->execute(['ci_id' => $ciId]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = CiBaseline::fromDatabaseRow($row);
        }
        return $results;
    }
}

