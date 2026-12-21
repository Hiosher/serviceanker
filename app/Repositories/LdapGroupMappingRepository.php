<?php

declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\SaveLdapGroupMappingDto;
use App\Enums\ServiceCenterMemberRole;
use App\Models\LdapGroupMapping;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class LdapGroupMappingRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @return LdapGroupMapping[]
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->query("
            SELECT 
                lgm.*,
                r.`name` AS `role_name`,
                r.`slug` AS `role_slug`
            FROM `ldap_group_mappings` lgm
            INNER JOIN `roles` r ON r.`id` = lgm.`target_role_id`
            ORDER BY lgm.`priority` DESC, lgm.`group_name` ASC
        ");

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = $this->hydrate($row);
        }

        return $results;
    }

    /**
     * @return LdapGroupMapping[]
     */
    public function findAllByConfigId(int $configId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT 
                lgm.*,
                r.`name` AS `role_name`,
                r.`slug` AS `role_slug`
            FROM `ldap_group_mappings` lgm
            INNER JOIN `roles` r ON r.`id` = lgm.`target_role_id`
            WHERE lgm.`ldap_config_id` = :config_id
            ORDER BY lgm.`priority` DESC, lgm.`group_name` ASC
        ");
        $stmt->execute([':config_id' => $configId]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = $this->hydrate($row);
        }

        return $results;
    }

    public function findById(int $id): ?LdapGroupMapping
    {
        $stmt = $this->pdo->prepare("
            SELECT 
                lgm.*,
                r.`name` AS `role_name`,
                r.`slug` AS `role_slug`
            FROM `ldap_group_mappings` lgm
            INNER JOIN `roles` r ON r.`id` = lgm.`target_role_id`
            WHERE lgm.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function save(SaveLdapGroupMappingDto $dto, ?int $existingId = null): LdapGroupMapping
    {
        $now = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');

        if ($existingId !== null) {
            $stmt = $this->pdo->prepare("
                UPDATE `ldap_group_mappings`
                SET `ldap_config_id` = :ldap_config_id,
                    `group_dn` = :group_dn,
                    `group_name` = :group_name,
                    `target_role_id` = :target_role_id,
                    `target_service_center_id` = :target_service_center_id,
                    `target_member_role` = :target_member_role,
                    `priority` = :priority,
                    `updated_at` = :updated_at
                WHERE `id` = :id
            ");

            $stmt->execute([
                ':ldap_config_id'          => $dto->ldapConfigId,
                ':group_dn'                => $dto->groupDn,
                ':group_name'              => $dto->groupName,
                ':target_role_id'          => $dto->targetRoleId,
                ':target_service_center_id'=> $dto->targetServiceCenterId,
                ':target_member_role'      => $dto->targetMemberRole->value,
                ':priority'                => $dto->priority,
                ':updated_at'              => $now,
                ':id'                      => $existingId,
            ]);

            return $this->findById($existingId) ?? throw new \RuntimeException('Failed to fetch updated group mapping.');
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `ldap_group_mappings` (
                `ldap_config_id`, `group_dn`, `group_name`, `target_role_id`,
                `target_service_center_id`, `target_member_role`, `priority`, `created_at`, `updated_at`
            ) VALUES (
                :ldap_config_id, :group_dn, :group_name, :target_role_id,
                :target_service_center_id, :target_member_role, :priority, :created_at, :updated_at
            )
        ");

        $stmt->execute([
            ':ldap_config_id'          => $dto->ldapConfigId,
            ':group_dn'                => $dto->groupDn,
            ':group_name'              => $dto->groupName,
            ':target_role_id'          => $dto->targetRoleId,
            ':target_service_center_id'=> $dto->targetServiceCenterId,
            ':target_member_role'      => $dto->targetMemberRole->value,
            ':priority'                => $dto->priority,
            ':created_at'              => $now,
            ':updated_at'              => $now,
        ]);

        $newId = (int) $this->pdo->lastInsertId();
        return $this->findById($newId) ?? throw new \RuntimeException('Failed to fetch newly created group mapping.');
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM `ldap_group_mappings` WHERE `id` = :id");
        return $stmt->execute([':id' => $id]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): LdapGroupMapping
    {
        return new LdapGroupMapping(
            id:                     (int) $row['id'],
            ldapConfigId:           (int) $row['ldap_config_id'],
            groupDn:                (string) $row['group_dn'],
            groupName:              (string) $row['group_name'],
            targetRoleId:           (int) $row['target_role_id'],
            targetServiceCenterId:  !empty($row['target_service_center_id']) ? (int) $row['target_service_center_id'] : null,
            priority:               (int) $row['priority'],
            createdAt:              new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:              new DateTimeImmutable((string) $row['updated_at'], $this->utc),
            roleName:               isset($row['role_name']) ? (string) $row['role_name'] : null,
            roleSlug:               isset($row['role_slug']) ? (string) $row['role_slug'] : null,
            targetMemberRole:       ServiceCenterMemberRole::tryFrom((string) ($row['target_member_role'] ?? 'agent')) ?? ServiceCenterMemberRole::AGENT,
        );
    }
}
