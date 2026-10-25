<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\IrmEntitlementMappingField;
use App\Enums\IrmUserMappingField;
use DateTimeImmutable;

final readonly class IrmTargetImportTemplate
{
    public function __construct(
        public int $id,
        public ?int $ciId,
        public string $name,
        public ?string $description,
        public string $delimiter,
        public IrmUserMappingField $userMappingField,
        public string $userColumnName,
        public IrmEntitlementMappingField $entitlementMappingField,
        public string $entitlementColumnName,
        public ?string $accountNameColumn,
        public ?string $accountStatusColumn,
        public ?string $validUntilColumn,
        public DateTimeImmutable $createdAt,
        public ?string $ciName = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            ciId: isset($data['ci_id']) && $data['ci_id'] !== null ? (int) $data['ci_id'] : null,
            name: (string) $data['name'],
            description: isset($data['description']) && $data['description'] !== null ? (string) $data['description'] : null,
            delimiter: (string) ($data['delimiter'] ?? ';'),
            userMappingField: IrmUserMappingField::from((string) ($data['user_mapping_field'] ?? 'email')),
            userColumnName: (string) ($data['user_column_name'] ?? 'email'),
            entitlementMappingField: IrmEntitlementMappingField::from((string) ($data['entitlement_mapping_field'] ?? 'identifier')),
            entitlementColumnName: (string) ($data['entitlement_column_name'] ?? 'entitlement'),
            accountNameColumn: isset($data['account_name_column']) && $data['account_name_column'] !== null ? (string) $data['account_name_column'] : null,
            accountStatusColumn: isset($data['account_status_column']) && $data['account_status_column'] !== null ? (string) $data['account_status_column'] : null,
            validUntilColumn: isset($data['valid_until_column']) && $data['valid_until_column'] !== null ? (string) $data['valid_until_column'] : null,
            createdAt: new DateTimeImmutable((string) $data['created_at']),
            ciName: isset($data['ci_name']) && $data['ci_name'] !== null ? (string) $data['ci_name'] : null,
        );
    }
}
