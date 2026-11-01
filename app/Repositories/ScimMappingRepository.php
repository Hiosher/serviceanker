<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\Scim\CreateScimGroupMappingDto;
use App\Models\ScimGroupMapping;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class ScimMappingRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function create(CreateScimGroupMappingDto $dto): ScimGroupMapping
    {
        $now = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `scim_group_mappings` (
                `scim_group_name`, `target_role_id`, `target_service_center_id`,
                `created_at`, `updated_at`
            ) VALUES (
                :scim_group_name, :target_role_id, :target_service_center_id,
                :created_at, :updated_at
            )
        ");

        $stmt->execute([
            ':scim_group_name'          => $dto->scimGroupName,
            ':target_role_id'           => $dto->targetRoleId,
            ':target_service_center_id' => $dto->targetServiceCenterId,
            ':created_at'               => $now,
            ':updated_at'               => $now,
        ]);

        $id = (int) $this->pdo->lastInsertId();
        return $this->findById($id) ?? new ScimGroupMapping(
            id:                    $id,
            scimGroupName:         $dto->scimGroupName,
            targetRoleId:          $dto->targetRoleId,
            targetServiceCenterId: $dto->targetServiceCenterId,
            createdAt:             new DateTimeImmutable($now, $this->utc),
            updatedAt:             new DateTimeImmutable($now, $this->utc),
        );
    }

    public function update(int $id, CreateScimGroupMappingDto $dto): void
    {
        $now = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `scim_group_mappings`
            SET `scim_group_name` = :scim_group_name,
                `target_role_id` = :target_role_id,
                `target_service_center_id` = :target_service_center_id,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':id'                       => $id,
            ':scim_group_name'          => $dto->scimGroupName,
            ':target_role_id'           => $dto->targetRoleId,
            ':target_service_center_id' => $dto->targetServiceCenterId,
            ':updated_at'               => $now,
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM `scim_group_mappings` WHERE `id` = :id");
        $stmt->execute([':id' => $id]);
    }

    public function findById(int $id): ?ScimGroupMapping
    {
        $stmt = $this->pdo->prepare("
            SELECT m.*, r.`name` AS `role_name`, r.`slug` AS `role_slug`, sc.`name` AS `service_center_name`
            FROM `scim_group_mappings` m
            INNER JOIN `roles` r ON r.`id` = m.`target_role_id`
            LEFT JOIN `service_centers` sc ON sc.`id` = m.`target_service_center_id`
            WHERE m.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? ScimGroupMapping::fromDatabaseRow($row) : null;
    }

    public function findByGroupName(string $groupName): ?ScimGroupMapping
    {
        $stmt = $this->pdo->prepare("
            SELECT m.*, r.`name` AS `role_name`, r.`slug` AS `role_slug`, sc.`name` AS `service_center_name`
            FROM `scim_group_mappings` m
            INNER JOIN `roles` r ON r.`id` = m.`target_role_id`
            LEFT JOIN `service_centers` sc ON sc.`id` = m.`target_service_center_id`
            WHERE LOWER(m.`scim_group_name`) = LOWER(:name)
            LIMIT 1
        ");
        $stmt->execute([':name' => trim($groupName)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? ScimGroupMapping::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<ScimGroupMapping>
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->query("
            SELECT m.*, r.`name` AS `role_name`, r.`slug` AS `role_slug`, sc.`name` AS `service_center_name`
            FROM `scim_group_mappings` m
            INNER JOIN `roles` r ON r.`id` = m.`target_role_id`
            LEFT JOIN `service_centers` sc ON sc.`id` = m.`target_service_center_id`
            ORDER BY m.`scim_group_name` ASC
        ");

        $mappings = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $mappings[] = ScimGroupMapping::fromDatabaseRow($row);
        }

        return $mappings;
    }
}

