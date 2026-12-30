<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\CiType;
use App\Models\CustomCiType;

final readonly class SaveCmdbTypeTemplateDto
{
    /**
     * @param list<CustomFieldDefinitionDto|array<string, mixed>> $fields
     */
    public function __construct(
        public CiType|CustomCiType $ciType,
        public array $fields,
        public CmdbNumberingRuleDto $ciNumberRule,
        public CmdbNumberingRuleDto $assetTagRule,
        public ?string $label = null,
        public ?string $icon = null,
        public bool $isNewType = false,
        public bool $supportsPersonalAssignment = false,
        public ?int $defaultFirstLevelServiceCenterId = null,
        public ?int $defaultSecondLevelServiceCenterId = null,
        public bool $incidentIntakeVisible = false,
    ) {}
}
