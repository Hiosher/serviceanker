<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\CiType;

final readonly class SaveCmdbTypeTemplateDto
{
    /**
     * @param list<CustomFieldDefinitionDto|array<string, mixed>> $fields
     */
    public function __construct(
        public CiType $ciType,
        public array $fields,
        public CmdbNumberingRuleDto $ciNumberRule,
        public CmdbNumberingRuleDto $assetTagRule,
    ) {}
}
