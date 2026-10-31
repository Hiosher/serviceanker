<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\Contract\RecordAssetDisposalDto;
use App\Models\AssetDisposal;
use PDO;

class AssetDisposalRepository
{
    public function __construct(
        protected PDO $pdo
    ) {}

    public function insert(RecordAssetDisposalDto $dto): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `asset_disposals` (
                `ci_item_id`,
                `disposal_date`,
                `disposal_company`,
                `security_level`,
                `certificate_number`,
                `disposed_by_user_id`,
                `created_at`
            ) VALUES (
                :ci_item_id,
                :disposal_date,
                :disposal_company,
                :security_level,
                :certificate_number,
                :disposed_by_user_id,
                UTC_TIMESTAMP()
            )
        ");

        $stmt->execute([
            ':ci_item_id'          => $dto->ciItemId,
            ':disposal_date'       => $dto->disposalDate->format('Y-m-d'),
            ':disposal_company'    => $dto->disposalCompany,
            ':security_level'      => $dto->securityLevel,
            ':certificate_number'  => $dto->certificateNumber,
            ':disposed_by_user_id' => $dto->disposedByUserId,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findByCiId(int $ciItemId): ?AssetDisposal
    {
        $stmt = $this->pdo->prepare("
            SELECT
                ad.*,
                ci.`name` AS `ci_name`,
                ci.`ci_number` AS `ci_number`,
                CONCAT(u.`first_name`, ' ', u.`last_name`) AS `disposed_by_name`
            FROM `asset_disposals` ad
            JOIN `configuration_items` ci ON ad.`ci_item_id` = ci.`id`
            LEFT JOIN `users` u ON ad.`disposed_by_user_id` = u.`id`
            WHERE ad.`ci_item_id` = :ci_item_id
            LIMIT 1
        ");
        $stmt->execute([':ci_item_id' => $ciItemId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? AssetDisposal::fromDatabaseRow($row) : null;
    }

    public function findById(int $id): ?AssetDisposal
    {
        $stmt = $this->pdo->prepare("
            SELECT
                ad.*,
                ci.`name` AS `ci_name`,
                ci.`ci_number` AS `ci_number`,
                CONCAT(u.`first_name`, ' ', u.`last_name`) AS `disposed_by_name`
            FROM `asset_disposals` ad
            JOIN `configuration_items` ci ON ad.`ci_item_id` = ci.`id`
            LEFT JOIN `users` u ON ad.`disposed_by_user_id` = u.`id`
            WHERE ad.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? AssetDisposal::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<AssetDisposal>
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                ad.*,
                ci.`name` AS `ci_name`,
                ci.`ci_number` AS `ci_number`,
                CONCAT(u.`first_name`, ' ', u.`last_name`) AS `disposed_by_name`
            FROM `asset_disposals` ad
            JOIN `configuration_items` ci ON ad.`ci_item_id` = ci.`id`
            LEFT JOIN `users` u ON ad.`disposed_by_user_id` = u.`id`
            ORDER BY ad.`disposal_date` DESC, ad.`id` DESC
        ");
        $stmt->execute();

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = AssetDisposal::fromDatabaseRow($row);
        }

        return $results;
    }
}

