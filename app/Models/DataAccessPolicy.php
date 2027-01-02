<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ImportExportDomain;
use DateTimeImmutable;

final readonly class DataAccessPolicy
{
    public function __construct(
        public int $id,
        public int $roleId,
        public ImportExportDomain $domain,
        public string $entityType,
        public bool $canImport,
        public bool $canExport,
        public bool $canManageTemplates,
        public ?int $updatedBy,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromDatabaseRow(array $row): self
    {
        $toBool = static function (mixed $v): bool {
            if (is_bool($v)) {
                return $v;
            }
            if (is_int($v) || is_float($v)) {
                return ((int) $v) !== 0;
            }
            return in_array(strtolower(trim((string) $v)), ['1', 't', 'true', 'yes'], true);
        };

        return new self(
            id:                 (int) ($row['id'] ?? 0),
            roleId:             (int) ($row['role_id'] ?? 0),
            domain:             ImportExportDomain::from((string) ($row['domain'] ?? 'cmdb')),
            entityType:         (string) ($row['entity_type'] ?? ''),
            canImport:          $toBool($row['can_import'] ?? false),
            canExport:          $toBool($row['can_export'] ?? false),
            canManageTemplates: $toBool($row['can_manage_templates'] ?? false),
            updatedBy:          isset($row['updated_by']) && $row['updated_by'] !== null ? (int) $row['updated_by'] : null,
            createdAt:          new DateTimeImmutable((string) ($row['created_at'] ?? 'now')),
            updatedAt:          new DateTimeImmutable((string) ($row['updated_at'] ?? 'now')),
        );
    }
}
