<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\CreateTargetImportTemplateDto;
use App\DTOs\CreateTargetSystemSnapshotDto;
use App\DTOs\UpdateTargetImportTemplateDto;
use App\Models\IrmTargetImportTemplate;
use App\Models\IrmTargetSystemSnapshot;
use App\Models\IrmTargetSystemSnapshotItem;
use PDO;

class IrmTargetSystemRepository
{
    public function __construct(
        protected PDO $pdo,
    ) {}

    /**
     * @return list<IrmTargetImportTemplate>
     */
    public function findTemplates(?int $ciId = null): array
    {
        $sql = "
            SELECT t.*, ci.name AS ci_name
            FROM irm_target_import_templates t
            LEFT JOIN configuration_items ci ON t.ci_id = ci.id
        ";
        $params = [];
        if ($ciId !== null) {
            $sql .= " WHERE t.ci_id = :ci_id OR t.ci_id IS NULL ";
            $params[':ci_id'] = $ciId;
        }
        $sql .= " ORDER BY t.name ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmTargetImportTemplate::fromDatabaseRow($r), $rows);
    }

    public function findTemplateById(int $id): ?IrmTargetImportTemplate
    {
        $stmt = $this->pdo->prepare("
            SELECT t.*, ci.name AS ci_name
            FROM irm_target_import_templates t
            LEFT JOIN configuration_items ci ON t.ci_id = ci.id
            WHERE t.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? IrmTargetImportTemplate::fromDatabaseRow($row) : null;
    }

    public function insertTemplate(CreateTargetImportTemplateDto $dto): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO irm_target_import_templates (
                ci_id, name, description, delimiter,
                user_mapping_field, user_column_name,
                entitlement_mapping_field, entitlement_column_name,
                account_name_column, account_status_column, valid_until_column,
                created_at, updated_at
            ) VALUES (
                :ci_id, :name, :description, :delimiter,
                :user_mapping_field, :user_column_name,
                :entitlement_mapping_field, :entitlement_column_name,
                :account_name_column, :account_status_column, :valid_until_column,
                CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            )
        ");
        $stmt->execute([
            ':ci_id'                    => $dto->ciId,
            ':name'                     => $dto->name,
            ':description'              => $dto->description,
            ':delimiter'                => $dto->delimiter,
            ':user_mapping_field'       => $dto->userMappingField->value,
            ':user_column_name'         => $dto->userColumnName,
            ':entitlement_mapping_field'=> $dto->entitlementMappingField->value,
            ':entitlement_column_name'  => $dto->entitlementColumnName,
            ':account_name_column'      => $dto->accountNameColumn,
            ':account_status_column'    => $dto->accountStatusColumn,
            ':valid_until_column'       => $dto->validUntilColumn,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateTemplate(int $id, UpdateTargetImportTemplateDto $dto): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE irm_target_import_templates SET
                ci_id = :ci_id,
                name = :name,
                description = :description,
                delimiter = :delimiter,
                user_mapping_field = :user_mapping_field,
                user_column_name = :user_column_name,
                entitlement_mapping_field = :entitlement_mapping_field,
                entitlement_column_name = :entitlement_column_name,
                account_name_column = :account_name_column,
                account_status_column = :account_status_column,
                valid_until_column = :valid_until_column,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'                       => $id,
            ':ci_id'                    => $dto->ciId,
            ':name'                     => $dto->name,
            ':description'              => $dto->description,
            ':delimiter'                => $dto->delimiter,
            ':user_mapping_field'       => $dto->userMappingField->value,
            ':user_column_name'         => $dto->userColumnName,
            ':entitlement_mapping_field'=> $dto->entitlementMappingField->value,
            ':entitlement_column_name'  => $dto->entitlementColumnName,
            ':account_name_column'      => $dto->accountNameColumn,
            ':account_status_column'    => $dto->accountStatusColumn,
            ':valid_until_column'       => $dto->validUntilColumn,
        ]);
    }

    public function deleteTemplate(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM irm_target_import_templates WHERE id = :id");
        $stmt->execute([':id' => $id]);
    }

    /**
     * @return list<IrmTargetSystemSnapshot>
     */
    public function findSnapshots(?int $ciId = null): array
    {
        $sql = "
            SELECT s.*, ci.name AS ci_name, t.name AS template_name,
                   u.first_name AS imported_by_first_name, u.last_name AS imported_by_last_name
            FROM irm_target_system_snapshots s
            JOIN configuration_items ci ON s.ci_id = ci.id
            JOIN users u ON s.imported_by = u.id
            LEFT JOIN irm_target_import_templates t ON s.import_template_id = t.id
        ";
        $params = [];
        if ($ciId !== null) {
            $sql .= " WHERE s.ci_id = :ci_id ";
            $params[':ci_id'] = $ciId;
        }
        $sql .= " ORDER BY s.snapshot_date DESC, s.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmTargetSystemSnapshot::fromDatabaseRow($r), $rows);
    }

    public function findSnapshotById(int $id): ?IrmTargetSystemSnapshot
    {
        $stmt = $this->pdo->prepare("
            SELECT s.*, ci.name AS ci_name, t.name AS template_name,
                   u.first_name AS imported_by_first_name, u.last_name AS imported_by_last_name
            FROM irm_target_system_snapshots s
            JOIN configuration_items ci ON s.ci_id = ci.id
            JOIN users u ON s.imported_by = u.id
            LEFT JOIN irm_target_import_templates t ON s.import_template_id = t.id
            WHERE s.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? IrmTargetSystemSnapshot::fromDatabaseRow($row) : null;
    }

    public function insertSnapshot(CreateTargetSystemSnapshotDto $dto, int $importedByUserId): int
    {
        $total = count($dto->records);
        $matched = 0;
        $unmatched = 0;
        foreach ($dto->records as $r) {
            if (!empty($r['matched_user_id'])) {
                $matched++;
            } else {
                $unmatched++;
            }
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO irm_target_system_snapshots (
                ci_id, import_template_id, name, imported_by,
                snapshot_date, filename, total_records,
                matched_users_count, unmatched_users_count, notes,
                created_at
            ) VALUES (
                :ci_id, :import_template_id, :name, :imported_by,
                :snapshot_date, :filename, :total_records,
                :matched_users_count, :unmatched_users_count, :notes,
                CURRENT_TIMESTAMP
            )
        ");
        $stmt->execute([
            ':ci_id'                => $dto->ciId,
            ':import_template_id'   => $dto->importTemplateId,
            ':name'                 => $dto->name,
            ':imported_by'          => $importedByUserId,
            ':snapshot_date'        => $dto->snapshotDate,
            ':filename'             => $dto->filename,
            ':total_records'        => $total,
            ':matched_users_count'  => $matched,
            ':unmatched_users_count'=> $unmatched,
            ':notes'                => $dto->notes,
        ]);

        $snapshotId = (int) $this->pdo->lastInsertId();

        if (!empty($dto->records)) {
            $this->insertSnapshotItems($snapshotId, $dto->records);
        }

        return $snapshotId;
    }

    /**
     * @param list<array{
     *     raw_user_identifier: string,
     *     raw_entitlement_identifier: string,
     *     raw_account_name: ?string,
     *     raw_account_status: ?string,
     *     raw_valid_until: ?string,
     *     matched_user_id: ?int,
     *     matched_entitlement_id: ?int
     * }> $records
     */
    public function insertSnapshotItems(int $snapshotId, array $records): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO irm_target_system_snapshot_items (
                snapshot_id, raw_user_identifier, raw_entitlement_identifier,
                raw_account_name, raw_account_status, raw_valid_until,
                matched_user_id, matched_entitlement_id, created_at
            ) VALUES (
                :snapshot_id, :raw_user_identifier, :raw_entitlement_identifier,
                :raw_account_name, :raw_account_status, :raw_valid_until,
                :matched_user_id, :matched_entitlement_id, CURRENT_TIMESTAMP
            )
        ");

        foreach ($records as $r) {
            $stmt->execute([
                ':snapshot_id'               => $snapshotId,
                ':raw_user_identifier'        => $r['raw_user_identifier'],
                ':raw_entitlement_identifier' => $r['raw_entitlement_identifier'],
                ':raw_account_name'          => $r['raw_account_name'] ?? null,
                ':raw_account_status'        => $r['raw_account_status'] ?? null,
                ':raw_valid_until'           => $r['raw_valid_until'] ?? null,
                ':matched_user_id'           => $r['matched_user_id'] ?? null,
                ':matched_entitlement_id'     => $r['matched_entitlement_id'] ?? null,
            ]);
        }
    }

    /**
     * @return list<IrmTargetSystemSnapshotItem>
     */
    public function findSnapshotItems(int $snapshotId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT si.*, u.first_name, u.last_name, u.email AS user_email, e.name AS entitlement_name
            FROM irm_target_system_snapshot_items si
            LEFT JOIN users u ON si.matched_user_id = u.id
            LEFT JOIN irm_entitlements e ON si.matched_entitlement_id = e.id
            WHERE si.snapshot_id = :snapshot_id
            ORDER BY si.id ASC
        ");
        $stmt->execute([':snapshot_id' => $snapshotId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmTargetSystemSnapshotItem::fromDatabaseRow($r), $rows);
    }

    public function countCampaignsReferencingSnapshot(int $snapshotId): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM irm_certification_campaigns
            WHERE target_snapshot_id = :snapshot_id
        ");
        $stmt->execute([':snapshot_id' => $snapshotId]);
        return (int) $stmt->fetchColumn();
    }

    public function deleteSnapshot(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM irm_target_system_snapshots WHERE id = :id");
        $stmt->execute([':id' => $id]);
    }
}
