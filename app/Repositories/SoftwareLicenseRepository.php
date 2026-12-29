<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\Contract\AssignLicenseDto;
use App\DTOs\Contract\CreateSoftwareLicenseDto;
use App\DTOs\Contract\UpdateSoftwareLicenseDto;
use App\Models\LicenseAssignment;
use App\Models\SoftwareLicense;
use PDO;

class SoftwareLicenseRepository
{
    public function __construct(
        protected PDO $pdo
    ) {}

    public function insert(CreateSoftwareLicenseDto $dto): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `software_licenses` (
                `name`,
                `publisher`,
                `license_model`,
                `total_quantity`,
                `contract_id`,
                `expiry_date`,
                `created_at`,
                `updated_at`
            ) VALUES (
                :name,
                :publisher,
                :license_model,
                :total_quantity,
                :contract_id,
                :expiry_date,
                UTC_TIMESTAMP(),
                UTC_TIMESTAMP()
            )
        ");

        $stmt->execute([
            ':name'           => $dto->name,
            ':publisher'      => $dto->publisher,
            ':license_model'  => $dto->licenseModel->value,
            ':total_quantity' => $dto->totalQuantity,
            ':contract_id'    => $dto->contractId,
            ':expiry_date'    => $dto->expiryDate?->format('Y-m-d'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(UpdateSoftwareLicenseDto $dto): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE `software_licenses`
            SET
                `name`           = :name,
                `publisher`      = :publisher,
                `license_model`  = :license_model,
                `total_quantity` = :total_quantity,
                `contract_id`    = :contract_id,
                `expiry_date`    = :expiry_date,
                `updated_at`     = UTC_TIMESTAMP()
            WHERE `id` = :id
        ");

        return $stmt->execute([
            ':id'             => $dto->id,
            ':name'           => $dto->name,
            ':publisher'      => $dto->publisher,
            ':license_model'  => $dto->licenseModel->value,
            ':total_quantity' => $dto->totalQuantity,
            ':contract_id'    => $dto->contractId,
            ':expiry_date'    => $dto->expiryDate?->format('Y-m-d'),
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM `software_licenses` WHERE `id` = :id");
        return $stmt->execute([':id' => $id]);
    }

    public function findById(int $id): ?SoftwareLicense
    {
        $stmt = $this->pdo->prepare("
            SELECT
                sl.*,
                c.`title` AS `contract_title`,
                c.`contract_number` AS `contract_number`,
                (SELECT COUNT(*) FROM `license_assignments` la WHERE la.`license_id` = sl.`id`) AS `assigned_count`
            FROM `software_licenses` sl
            LEFT JOIN `contracts` c ON sl.`contract_id` = c.`id`
            WHERE sl.`id` = :id
            LIMIT 1
        ");

        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? SoftwareLicense::fromDatabaseRow($row) : null;
    }

    /**
     * Zählt Software-Lizenzen mit Überbuchung, Ablauf oder baldigem Ablauf (<= $expiringWithinDays Tage)
     * in einer einzelnen Multi-DBMS-portablen Aggregatabfrage ohne Objekt-Hydration (F-123).
     */
    public function countAlertLicenses(int $expiringWithinDays = 30, ?\DateTimeImmutable $now = null): int
    {
        $ref = ($now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone('UTC'));
        $limitDate = $ref->modify('+' . max(0, $expiringWithinDays) . ' days')->format('Y-m-d');

        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `software_licenses` sl
            LEFT JOIN (
                SELECT `license_id`, COUNT(*) AS `assigned_count`
                FROM `license_assignments`
                GROUP BY `license_id`
            ) la_cnt ON la_cnt.`license_id` = sl.`id`
            WHERE COALESCE(la_cnt.`assigned_count`, 0) > sl.`total_quantity`
               OR (sl.`expiry_date` IS NOT NULL AND sl.`expiry_date` <= :expiring_limit)
        ");
        $stmt->execute([':expiring_limit' => $limitDate]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @return list<SoftwareLicense>
     */
    public function findAll(?string $search = null, ?int $limit = null, int $offset = 0): array
    {
        $sql = "
            SELECT
                sl.*,
                c.`title` AS `contract_title`,
                c.`contract_number` AS `contract_number`,
                (SELECT COUNT(*) FROM `license_assignments` la WHERE la.`license_id` = sl.`id`) AS `assigned_count`
            FROM `software_licenses` sl
            LEFT JOIN `contracts` c ON sl.`contract_id` = c.`id`
            WHERE 1=1
        ";
        $params = [];
        $this->appendSearchFilter($sql, $params, $search);

        $sql .= " ORDER BY sl.`name` ASC, sl.`id` ASC";
        if ($limit !== null) {
            $safeLimit = max(1, min(500, $limit));
            $safeOffset = max(0, $offset);
            $sql .= " LIMIT {$safeLimit} OFFSET {$safeOffset}";
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = SoftwareLicense::fromDatabaseRow($row);
        }

        return $results;
    }

    public function countAll(?string $search = null): int
    {
        $sql = "SELECT COUNT(*) FROM `software_licenses` sl WHERE 1=1";
        $params = [];
        $this->appendSearchFilter($sql, $params, $search);

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $params
     */
    private function appendSearchFilter(string &$sql, array &$params, ?string $search): void
    {
        if ($search !== null && trim($search) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search));
            $like = '%' . $escaped . '%';
            $sql .= " AND (sl.`name` LIKE :q1 ESCAPE '!' OR sl.`publisher` LIKE :q2 ESCAPE '!')";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }
    }

    /**
     * @return list<SoftwareLicense>
     */
    public function findLicensesForContract(int $contractId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                sl.*,
                c.`title` AS `contract_title`,
                c.`contract_number` AS `contract_number`,
                (SELECT COUNT(*) FROM `license_assignments` la WHERE la.`license_id` = sl.`id`) AS `assigned_count`
            FROM `software_licenses` sl
            LEFT JOIN `contracts` c ON sl.`contract_id` = c.`id`
            WHERE sl.`contract_id` = :contract_id
            ORDER BY sl.`name` ASC
        ");
        $stmt->execute([':contract_id' => $contractId]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = SoftwareLicense::fromDatabaseRow($row);
        }

        return $results;
    }

    public function assign(AssignLicenseDto $dto): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `license_assignments` (`license_id`, `user_id`, `ci_item_id`, `assigned_at`)
            VALUES (:license_id, :user_id, :ci_item_id, UTC_TIMESTAMP())
        ");
        $stmt->execute([
            ':license_id'  => $dto->licenseId,
            ':user_id'     => $dto->userId,
            ':ci_item_id'  => $dto->ciItemId,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function unassign(int $assignmentId): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM `license_assignments` WHERE `id` = :id");
        return $stmt->execute([':id' => $assignmentId]);
    }

    public function getAssignmentById(int $assignmentId): ?LicenseAssignment
    {
        $stmt = $this->pdo->prepare("
            SELECT
                la.*,
                CONCAT(u.`first_name`, ' ', u.`last_name`) AS `user_name`,
                u.`email` AS `user_email`,
                ci.`name` AS `ci_name`,
                ci.`ci_number` AS `ci_number`,
                sl.`name` AS `license_name`
            FROM `license_assignments` la
            LEFT JOIN `users` u ON la.`user_id` = u.`id`
            LEFT JOIN `configuration_items` ci ON la.`ci_item_id` = ci.`id`
            JOIN `software_licenses` sl ON la.`license_id` = sl.`id`
            WHERE la.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $assignmentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? LicenseAssignment::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<LicenseAssignment>
     */
    public function getAssignments(int $licenseId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                la.*,
                CONCAT(u.`first_name`, ' ', u.`last_name`) AS `user_name`,
                u.`email` AS `user_email`,
                ci.`name` AS `ci_name`,
                ci.`ci_number` AS `ci_number`,
                sl.`name` AS `license_name`
            FROM `license_assignments` la
            LEFT JOIN `users` u ON la.`user_id` = u.`id`
            LEFT JOIN `configuration_items` ci ON la.`ci_item_id` = ci.`id`
            JOIN `software_licenses` sl ON la.`license_id` = sl.`id`
            WHERE la.`license_id` = :license_id
            ORDER BY la.`assigned_at` DESC
        ");
        $stmt->execute([':license_id' => $licenseId]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = LicenseAssignment::fromDatabaseRow($row);
        }

        return $results;
    }

    /**
     * @return list<LicenseAssignment>
     */
    public function getAssignmentsForCi(int $ciItemId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                la.*,
                CONCAT(u.`first_name`, ' ', u.`last_name`) AS `user_name`,
                u.`email` AS `user_email`,
                ci.`name` AS `ci_name`,
                ci.`ci_number` AS `ci_number`,
                sl.`name` AS `license_name`
            FROM `license_assignments` la
            LEFT JOIN `users` u ON la.`user_id` = u.`id`
            LEFT JOIN `configuration_items` ci ON la.`ci_item_id` = ci.`id`
            JOIN `software_licenses` sl ON la.`license_id` = sl.`id`
            WHERE la.`ci_item_id` = :ci_item_id
            ORDER BY la.`assigned_at` DESC
        ");
        $stmt->execute([':ci_item_id' => $ciItemId]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = LicenseAssignment::fromDatabaseRow($row);
        }

        return $results;
    }

    /**
     * @return list<LicenseAssignment>
     */
    public function getAssignmentsForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                la.*,
                CONCAT(u.`first_name`, ' ', u.`last_name`) AS `user_name`,
                u.`email` AS `user_email`,
                ci.`name` AS `ci_name`,
                ci.`ci_number` AS `ci_number`,
                sl.`name` AS `license_name`
            FROM `license_assignments` la
            LEFT JOIN `users` u ON la.`user_id` = u.`id`
            LEFT JOIN `configuration_items` ci ON la.`ci_item_id` = ci.`id`
            JOIN `software_licenses` sl ON la.`license_id` = sl.`id`
            WHERE la.`user_id` = :user_id
            ORDER BY la.`assigned_at` DESC
        ");
        $stmt->execute([':user_id' => $userId]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = LicenseAssignment::fromDatabaseRow($row);
        }

        return $results;
    }

    public function countAssignments(int $licenseId): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM `license_assignments` WHERE `license_id` = :license_id
        ");
        $stmt->execute([':license_id' => $licenseId]);
        return (int) $stmt->fetchColumn();
    }

    public function isAssignedToUser(int $licenseId, int $userId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT 1 FROM `license_assignments`
            WHERE `license_id` = :license_id AND `user_id` = :user_id
            LIMIT 1
        ");
        $stmt->execute([
            ':license_id' => $licenseId,
            ':user_id'    => $userId,
        ]);
        return (bool) $stmt->fetchColumn();
    }

    public function isAssignedToCi(int $licenseId, int $ciItemId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT 1 FROM `license_assignments`
            WHERE `license_id` = :license_id AND `ci_item_id` = :ci_item_id
            LIMIT 1
        ");
        $stmt->execute([
            ':license_id' => $licenseId,
            ':ci_item_id' => $ciItemId,
        ]);
        return (bool) $stmt->fetchColumn();
    }
}

