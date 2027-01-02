<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\DataAccessPolicyEntryDto;
use App\Enums\ImportExportDomain;
use App\Models\DataAccessPolicy;
use DateTimeImmutable;
use PDO;

class DataAccessPolicyRepository
{
    public function __construct(
        private PDO $pdo
    ) {}

    /**
     * @return list<DataAccessPolicy>
     */
    public function findByRoleId(int $roleId): array
    {
        if ($roleId <= 0) {
            return [];
        }

        $stmt = $this->pdo->prepare("
            SELECT `id`, `role_id`, `domain`, `entity_type`,
                   `can_import`, `can_export`, `can_manage_templates`,
                   `updated_by`, `created_at`, `updated_at`
            FROM `data_access_policies`
            WHERE `role_id` = :role_id
            ORDER BY `domain` ASC, `entity_type` ASC
        ");
        $stmt->execute([':role_id' => $roleId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (is_array($row) && ImportExportDomain::tryFrom((string) ($row['domain'] ?? '')) !== null) {
                $items[] = DataAccessPolicy::fromDatabaseRow($row);
            }
        }
        return $items;
    }

    /**
     * @return list<DataAccessPolicy>
     */
    public function findByRoleAndDomain(int $roleId, ImportExportDomain $domain): array
    {
        if ($roleId <= 0) {
            return [];
        }

        $stmt = $this->pdo->prepare("
            SELECT `id`, `role_id`, `domain`, `entity_type`,
                   `can_import`, `can_export`, `can_manage_templates`,
                   `updated_by`, `created_at`, `updated_at`
            FROM `data_access_policies`
            WHERE `role_id` = :role_id
              AND `domain` = :domain
            ORDER BY `entity_type` ASC
        ");
        $stmt->execute([
            ':role_id' => $roleId,
            ':domain'  => $domain->value,
        ]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (is_array($row)) {
                $items[] = DataAccessPolicy::fromDatabaseRow($row);
            }
        }
        return $items;
    }

    /**
     * @param list<DataAccessPolicyEntryDto> $entries
     */
    public function replaceForRoleAndDomain(
        int $roleId,
        ImportExportDomain $domain,
        array $entries,
        ?int $updatedBy,
        DateTimeImmutable $nowUtc,
    ): void {
        $this->deleteByRoleAndDomain($roleId, $domain);

        if ($entries === []) {
            return;
        }

        $nowStr = $nowUtc->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            INSERT INTO `data_access_policies` (
                `role_id`, `domain`, `entity_type`,
                `can_import`, `can_export`, `can_manage_templates`,
                `updated_by`, `created_at`, `updated_at`
            ) VALUES (
                :role_id, :domain, :entity_type,
                :can_import, :can_export, :can_manage_templates,
                :updated_by, :created_at, :updated_at
            )
        ");

        foreach ($entries as $entry) {
            $stmt->execute([
                ':role_id'              => $roleId,
                ':domain'               => $domain->value,
                ':entity_type'          => $entry->entityType,
                ':can_import'           => $entry->canImport ? 1 : 0,
                ':can_export'           => $entry->canExport ? 1 : 0,
                ':can_manage_templates' => $entry->canManageTemplates ? 1 : 0,
                ':updated_by'           => $updatedBy,
                ':created_at'           => $nowStr,
                ':updated_at'           => $nowStr,
            ]);
        }
    }

    public function deleteByRoleAndDomain(int $roleId, ImportExportDomain $domain): int
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM `data_access_policies`
            WHERE `role_id` = :role_id
              AND `domain` = :domain
        ");
        $stmt->execute([
            ':role_id' => $roleId,
            ':domain'  => $domain->value,
        ]);
        return $stmt->rowCount();
    }

    /**
     * @return array<int, list<DataAccessPolicy>>
     */
    public function findAllGroupedByRole(): array
    {
        $stmt = $this->pdo->prepare("
            SELECT `id`, `role_id`, `domain`, `entity_type`,
                   `can_import`, `can_export`, `can_manage_templates`,
                   `updated_by`, `created_at`, `updated_at`
            FROM `data_access_policies`
            ORDER BY `role_id` ASC, `domain` ASC, `entity_type` ASC
        ");
        $stmt->execute();

        $grouped = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (is_array($row) && ImportExportDomain::tryFrom((string) ($row['domain'] ?? '')) !== null) {
                $policy = DataAccessPolicy::fromDatabaseRow($row);
                $grouped[$policy->roleId][] = $policy;
            }
        }
        return $grouped;
    }
}
