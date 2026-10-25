<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\IrmEntitlementMappingField;
use App\Enums\IrmUserMappingField;

final readonly class CreateTargetImportTemplateDto
{
    public function __construct(
        public ?int $ciId,
        public string $name,
        public ?string $description = null,
        public string $delimiter = ';',
        public IrmUserMappingField $userMappingField = IrmUserMappingField::EMAIL,
        public string $userColumnName = 'email',
        public IrmEntitlementMappingField $entitlementMappingField = IrmEntitlementMappingField::IDENTIFIER,
        public string $entitlementColumnName = 'entitlement',
        public ?string $accountNameColumn = null,
        public ?string $accountStatusColumn = null,
        public ?string $validUntilColumn = null,
    ) {}
}
