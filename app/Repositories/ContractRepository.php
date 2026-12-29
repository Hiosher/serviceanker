<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\DTOs\Contract\CreateContractDto;
use App\DTOs\Contract\UpdateContractDto;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Models\Contract;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

class ContractRepository
{
    private DateTimeZone $utc;

    public function __construct(
        protected PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function nextContractNumber(?DateTimeImmutable $date = null): string
    {
        $d = ($date ?? new DateTimeImmutable('now'))->setTimezone($this->utc);
        $year = $d->format('Y');
        $pattern = 'CTR-' . $year . '-%';

        $maxSeq = 0;
        if (isset($this->pdo)) {
            try {
                $stmt = $this->pdo->prepare("
                    SELECT `contract_number`
                    FROM `contracts`
                    WHERE `contract_number` LIKE :pattern ESCAPE '!'
                    ORDER BY `id` DESC
                ");
                if ($stmt !== false && $stmt->execute([':pattern' => $pattern])) {
                    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
                    if (is_array($rows)) {
                        foreach ($rows as $num) {
                            if (preg_match('/-(\d+)$/', (string) $num, $matches)) {
                                $val = (int) $matches[1];
                                if ($val > $maxSeq) {
                                    $maxSeq = $val;
                                }
                            }
                        }
                    }
                }
            } catch (Throwable) {
                // Fallback
            }
        }

        $nextSeq = $maxSeq + 1;
        return sprintf('CTR-%s-%04d', $year, $nextSeq);
    }

    public function insert(CreateContractDto $dto): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `contracts` (
                `contract_number`,
                `title`,
                `contract_type`,
                `vendor_name`,
                `cost_center`,
                `has_costs`,
                `cost_amount`,
                `cost_interval`,
                `start_date`,
                `end_date`,
                `cancellation_period_days`,
                `auto_renewal_months`,
                `status`,
                `responsible_user_id`,
                `notes`,
                `created_at`,
                `updated_at`
            ) VALUES (
                :contract_number,
                :title,
                :contract_type,
                :vendor_name,
                :cost_center,
                :has_costs,
                :cost_amount,
                :cost_interval,
                :start_date,
                :end_date,
                :cancellation_period_days,
                :auto_renewal_months,
                :status,
                :responsible_user_id,
                :notes,
                :created_at,
                :updated_at
            )
        ");

        $nowStr = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
        $stmt->execute([
            ':contract_number'         => $dto->contractNumber,
            ':title'                   => $dto->title,
            ':contract_type'           => $dto->contractType->value,
            ':vendor_name'             => $dto->vendorName,
            ':cost_center'             => $dto->costCenter,
            ':has_costs'               => $dto->hasCosts ? 1 : 0,
            ':cost_amount'             => $dto->hasCosts ? $dto->costAmount : null,
            ':cost_interval'           => $dto->costInterval,
            ':start_date'              => $dto->startDate->format('Y-m-d'),
            ':end_date'                => $dto->endDate?->format('Y-m-d'),
            ':cancellation_period_days'=> $dto->cancellationPeriodDays,
            ':auto_renewal_months'     => $dto->autoRenewalMonths,
            ':status'                  => $dto->status->value,
            ':responsible_user_id'     => $dto->responsibleUserId,
            ':notes'                   => $dto->notes,
            ':created_at'              => $nowStr,
            ':updated_at'              => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(UpdateContractDto $dto): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE `contracts`
            SET
                `contract_number`          = :contract_number,
                `title`                    = :title,
                `contract_type`            = :contract_type,
                `vendor_name`              = :vendor_name,
                `cost_center`              = :cost_center,
                `has_costs`                = :has_costs,
                `cost_amount`              = :cost_amount,
                `cost_interval`            = :cost_interval,
                `start_date`               = :start_date,
                `end_date`                 = :end_date,
                `cancellation_period_days` = :cancellation_period_days,
                `auto_renewal_months`      = :auto_renewal_months,
                `status`                   = :status,
                `responsible_user_id`      = :responsible_user_id,
                `notes`                    = :notes,
                `updated_at`               = :updated_at
            WHERE `id` = :id
        ");

        $nowStr = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
        return $stmt->execute([
            ':id'                      => $dto->id,
            ':contract_number'         => $dto->contractNumber,
            ':title'                   => $dto->title,
            ':contract_type'           => $dto->contractType->value,
            ':vendor_name'             => $dto->vendorName,
            ':cost_center'             => $dto->costCenter,
            ':has_costs'               => $dto->hasCosts ? 1 : 0,
            ':cost_amount'             => $dto->hasCosts ? $dto->costAmount : null,
            ':cost_interval'           => $dto->costInterval,
            ':start_date'              => $dto->startDate->format('Y-m-d'),
            ':end_date'                => $dto->endDate?->format('Y-m-d'),
            ':cancellation_period_days'=> $dto->cancellationPeriodDays,
            ':auto_renewal_months'     => $dto->autoRenewalMonths,
            ':status'                  => $dto->status->value,
            ':responsible_user_id'     => $dto->responsibleUserId,
            ':notes'                   => $dto->notes,
            ':updated_at'              => $nowStr,
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM `contracts` WHERE `id` = :id");
        return $stmt->execute([':id' => $id]);
    }

    public function findById(int $id): ?Contract
    {
        $stmt = $this->pdo->prepare("
            SELECT
                c.*,
                CONCAT(u.`first_name`, ' ', u.`last_name`) AS `responsible_user_name`,
                (SELECT COUNT(*) FROM `contract_asset_links` cal WHERE cal.`contract_id` = c.`id`) AS `linked_asset_count`,
                (SELECT COUNT(*) FROM `software_licenses` sl WHERE sl.`contract_id` = c.`id`) AS `linked_license_count`,
                (SELECT COUNT(*) FROM `contract_attachments` ca WHERE ca.`contract_id` = c.`id`) AS `attachment_count`
            FROM `contracts` c
            LEFT JOIN `users` u ON c.`responsible_user_id` = u.`id`
            WHERE c.`id` = :id
            LIMIT 1
        ");

        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? Contract::fromDatabaseRow($row) : null;
    }

    public function findByContractNumber(string $contractNumber): ?Contract
    {
        $stmt = $this->pdo->prepare("
            SELECT
                c.*,
                CONCAT(u.`first_name`, ' ', u.`last_name`) AS `responsible_user_name`,
                (SELECT COUNT(*) FROM `contract_asset_links` cal WHERE cal.`contract_id` = c.`id`) AS `linked_asset_count`,
                (SELECT COUNT(*) FROM `software_licenses` sl WHERE sl.`contract_id` = c.`id`) AS `linked_license_count`,
                (SELECT COUNT(*) FROM `contract_attachments` ca WHERE ca.`contract_id` = c.`id`) AS `attachment_count`
            FROM `contracts` c
            LEFT JOIN `users` u ON c.`responsible_user_id` = u.`id`
            WHERE c.`contract_number` = :num
            LIMIT 1
        ");

        $stmt->execute([':num' => $contractNumber]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? Contract::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<Contract>
     */
    public function findAll(
        ?ContractStatus $status = null,
        ?ContractType $type = null,
        ?string $search = null,
        ?int $limit = null,
        int $offset = 0,
        ?bool $hasCosts = null,
    ): array {
        $sql = "
            SELECT
                c.*,
                CONCAT(u.`first_name`, ' ', u.`last_name`) AS `responsible_user_name`,
                (SELECT COUNT(*) FROM `contract_asset_links` cal WHERE cal.`contract_id` = c.`id`) AS `linked_asset_count`,
                (SELECT COUNT(*) FROM `software_licenses` sl WHERE sl.`contract_id` = c.`id`) AS `linked_license_count`,
                (SELECT COUNT(*) FROM `contract_attachments` ca WHERE ca.`contract_id` = c.`id`) AS `attachment_count`
            FROM `contracts` c
            LEFT JOIN `users` u ON c.`responsible_user_id` = u.`id`
            WHERE 1=1
        ";
        $params = [];
        $this->appendListFilters($sql, $params, $status, $type, $search, $hasCosts);

        $sql .= " ORDER BY c.`end_date` ASC, c.`id` DESC";
        if ($limit !== null) {
            $safeLimit = max(1, min(500, $limit));
            $safeOffset = max(0, $offset);
            $sql .= " LIMIT {$safeLimit} OFFSET {$safeOffset}";
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = Contract::fromDatabaseRow($row);
        }

        return $results;
    }

    public function countAll(
        ?ContractStatus $status = null,
        ?ContractType $type = null,
        ?string $search = null,
        ?bool $hasCosts = null,
    ): int {
        $sql = "SELECT COUNT(*) FROM `contracts` c WHERE 1=1";
        $params = [];
        $this->appendListFilters($sql, $params, $status, $type, $search, $hasCosts);

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $params
     */
    private function appendListFilters(
        string &$sql,
        array &$params,
        ?ContractStatus $status,
        ?ContractType $type,
        ?string $search,
        ?bool $hasCosts = null,
    ): void {
        if ($status !== null) {
            $sql .= " AND c.`status` = :status";
            $params[':status'] = $status->value;
        }

        if ($type !== null) {
            $sql .= " AND c.`contract_type` = :type";
            $params[':type'] = $type->value;
        }

        if ($hasCosts !== null) {
            $sql .= " AND c.`has_costs` = :has_costs";
            $params[':has_costs'] = $hasCosts ? 1 : 0;
        }

        if ($search !== null && trim($search) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search));
            $like = '%' . $escaped . '%';
            $sql .= " AND (c.`contract_number` LIKE :q1 ESCAPE '!' OR c.`title` LIKE :q2 ESCAPE '!' OR c.`vendor_name` LIKE :q3 ESCAPE '!')";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }
    }

    /**
     * Findet alle Verträge ohne Status-Filter für das Contract-Policy-Audit.
     *
     * @return list<Contract>
     */
    public function findAllForPolicyAudit(): array
    {
        return $this->findAll();
    }

    /**
     * Zählt aktive Verträge im Ampelstatus Gelb/Rot (Kündigungsstichtag <= heute + 90 Tage),
     * ohne vollständige Vertrags-Objekte, Benutzer-Joins oder Anhangs-/Asset-Subqueries zu laden (F-123).
     */
    public function countExpiringActiveContracts(?DateTimeImmutable $ref = null): int
    {
        $now = ($ref ?? new DateTimeImmutable('now', $this->utc))->setTime(0, 0, 0);

        $stmt = $this->pdo->query("
            SELECT `end_date`, `cancellation_period_days`
            FROM `contracts`
            WHERE `status` = 'active'
              AND `end_date` IS NOT NULL
        ");
        if ($stmt === false) {
            return 0;
        }

        $expiring = 0;
        while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
            $rawEnd = (string) ($row[0] ?? '');
            if ($rawEnd === '') {
                continue;
            }
            $cancelDays = (int) ($row[1] ?? 90);
            $deadline = (new DateTimeImmutable($rawEnd))
                ->modify(sprintf('-%d days', $cancelDays))
                ->setTime(0, 0, 0);
            $diff = $now->diff($deadline);
            $days = $diff->invert === 1 ? -$diff->days : $diff->days;
            if ($days <= 90) {
                $expiring++;
            }
        }

        return $expiring;
    }

    /**
     * Findet alle aktiven Verträge mit gesetztem Enddatum.
     * @return list<Contract>
     */
    public function findActiveContractsWithEndDate(): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                c.*,
                CONCAT(u.`first_name`, ' ', u.`last_name`) AS `responsible_user_name`,
                (SELECT COUNT(*) FROM `contract_asset_links` cal WHERE cal.`contract_id` = c.`id`) AS `linked_asset_count`,
                (SELECT COUNT(*) FROM `software_licenses` sl WHERE sl.`contract_id` = c.`id`) AS `linked_license_count`,
                (SELECT COUNT(*) FROM `contract_attachments` ca WHERE ca.`contract_id` = c.`id`) AS `attachment_count`
            FROM `contracts` c
            LEFT JOIN `users` u ON c.`responsible_user_id` = u.`id`
            WHERE c.`status` = 'active'
              AND c.`end_date` IS NOT NULL
            ORDER BY c.`end_date` ASC
        ");
        $stmt->execute();

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = Contract::fromDatabaseRow($row);
        }

        return $results;
    }

    public function linkAsset(int $contractId, int $ciItemId): bool
    {
        $checkStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM `contract_asset_links`
            WHERE `contract_id` = :contract_id AND `ci_item_id` = :ci_item_id
        ");
        $checkStmt->execute([
            ':contract_id' => $contractId,
            ':ci_item_id'  => $ciItemId,
        ]);
        if ((int) $checkStmt->fetchColumn() > 0) {
            return true;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `contract_asset_links` (`contract_id`, `ci_item_id`, `created_at`)
            VALUES (:contract_id, :ci_item_id, UTC_TIMESTAMP())
        ");
        return $stmt->execute([
            ':contract_id' => $contractId,
            ':ci_item_id'  => $ciItemId,
        ]);
    }

    public function unlinkAsset(int $contractId, int $ciItemId): bool
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM `contract_asset_links`
            WHERE `contract_id` = :contract_id AND `ci_item_id` = :ci_item_id
        ");
        return $stmt->execute([
            ':contract_id' => $contractId,
            ':ci_item_id'  => $ciItemId,
        ]);
    }

    public function isAssetLinked(int $contractId, int $ciItemId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT 1 FROM `contract_asset_links`
            WHERE `contract_id` = :contract_id AND `ci_item_id` = :ci_item_id
            LIMIT 1
        ");
        $stmt->execute([
            ':contract_id' => $contractId,
            ':ci_item_id'  => $ciItemId,
        ]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getLinkedAssets(int $contractId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                ci.`id`,
                ci.`ci_number`,
                ci.`name`,
                ci.`type`,
                ci.`status`,
                ci.`asset_tag`,
                ci.`location`,
                cal.`created_at` AS `linked_at`
            FROM `contract_asset_links` cal
            JOIN `configuration_items` ci ON cal.`ci_item_id` = ci.`id`
            WHERE cal.`contract_id` = :contract_id
            ORDER BY ci.`name` ASC
        ");
        $stmt->execute([':contract_id' => $contractId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @return list<Contract>
     */
    public function getContractsForCi(int $ciItemId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                c.*,
                CONCAT(u.`first_name`, ' ', u.`last_name`) AS `responsible_user_name`,
                (SELECT COUNT(*) FROM `contract_asset_links` cal2 WHERE cal2.`contract_id` = c.`id`) AS `linked_asset_count`,
                (SELECT COUNT(*) FROM `software_licenses` sl WHERE sl.`contract_id` = c.`id`) AS `linked_license_count`,
                (SELECT COUNT(*) FROM `contract_attachments` ca WHERE ca.`contract_id` = c.`id`) AS `attachment_count`
            FROM `contract_asset_links` cal
            JOIN `contracts` c ON cal.`contract_id` = c.`id`
            LEFT JOIN `users` u ON c.`responsible_user_id` = u.`id`
            WHERE cal.`ci_item_id` = :ci_item_id
            ORDER BY c.`end_date` ASC
        ");
        $stmt->execute([':ci_item_id' => $ciItemId]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = Contract::fromDatabaseRow($row);
        }

        return $results;
    }
}

