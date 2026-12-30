<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\View;
use App\DTOs\CmdbNumberingRuleDto;
use App\DTOs\CustomFieldDefinitionDto;
use App\Enums\CiType;
use App\Enums\CmdbNumberCounterScope;
use App\Enums\CmdbNumberResetPeriod;
use DateTimeImmutable;

final readonly class CmdbTypeTemplate
{
    /**
     * @param list<CustomFieldDefinitionDto> $fields
     */
    public function __construct(
        public int $id,
        public CiType|CustomCiType $ciType,
        public array $fields,
        public ?DateTimeImmutable $createdAt = null,
        public ?DateTimeImmutable $updatedAt = null,
        public ?string $ciNumberPattern = null,
        public CmdbNumberResetPeriod $ciNumberResetPeriod = CmdbNumberResetPeriod::YEARLY,
        public bool $ciNumberAllowManual = true,
        public ?string $assetTagPattern = null,
        public CmdbNumberResetPeriod $assetTagResetPeriod = CmdbNumberResetPeriod::NEVER,
        public CmdbNumberCounterScope $assetTagCounterScope = CmdbNumberCounterScope::PER_TYPE,
        public bool $assetTagAllowManual = true,
        public bool $assetTagAutoChannels = false,
        public ?string $label = null,
        public ?string $icon = null,
        public bool $isSystem = false,
        public bool $supportsPersonalAssignment = false,
        public ?int $defaultFirstLevelServiceCenterId = null,
        public ?int $defaultSecondLevelServiceCenterId = null,
        public bool $incidentIntakeVisible = false,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $schemaRaw = $data['schema_definition'] ?? '[]';
        $schemaArray = is_string($schemaRaw)
            ? (json_decode($schemaRaw, true) ?: [])
            : (is_array($schemaRaw) ? $schemaRaw : []);

        $fields = [];
        if (is_array($schemaArray)) {
            foreach ($schemaArray as $item) {
                if (is_array($item)) {
                    $fields[] = CustomFieldDefinitionDto::fromArray($item);
                }
            }
        }

        $ciTypeStr = (string) ($data['ci_type'] ?? '');
        $labelRaw = isset($data['label']) ? trim((string) $data['label']) : '';
        $label = $labelRaw !== '' ? $labelRaw : null;
        $iconRaw = isset($data['icon']) ? trim((string) $data['icon']) : '';
        $icon = $iconRaw !== '' && CustomCiType::isAllowedIcon($iconRaw) ? $iconRaw : null;

        $ciType = CustomCiType::resolve($ciTypeStr, $label, $icon);
        $isSystem = $ciType instanceof CiType || (array_key_exists('is_system', $data) && (bool) ((int) $data['is_system']));

        $ciPatternRaw = isset($data['ci_number_pattern']) ? trim((string) $data['ci_number_pattern']) : '';
        $ciReset = isset($data['ci_number_reset_period'])
            ? (CmdbNumberResetPeriod::tryFrom((string) $data['ci_number_reset_period']) ?? CmdbNumberResetPeriod::YEARLY)
            : CmdbNumberResetPeriod::YEARLY;
        $ciAllowManual = array_key_exists('ci_number_allow_manual', $data)
            ? (bool) ((int) $data['ci_number_allow_manual'])
            : true;

        $assetPatternRaw = isset($data['asset_tag_pattern']) ? trim((string) $data['asset_tag_pattern']) : '';
        $assetReset = isset($data['asset_tag_reset_period'])
            ? (CmdbNumberResetPeriod::tryFrom((string) $data['asset_tag_reset_period']) ?? CmdbNumberResetPeriod::NEVER)
            : CmdbNumberResetPeriod::NEVER;
        $assetScope = isset($data['asset_tag_counter_scope'])
            ? (CmdbNumberCounterScope::tryFrom((string) $data['asset_tag_counter_scope']) ?? CmdbNumberCounterScope::PER_TYPE)
            : CmdbNumberCounterScope::PER_TYPE;
        $assetAllowManual = array_key_exists('asset_tag_allow_manual', $data)
            ? (bool) ((int) $data['asset_tag_allow_manual'])
            : true;
        $assetAutoChannels = array_key_exists('asset_tag_auto_channels', $data)
            ? (bool) ((int) $data['asset_tag_auto_channels'])
            : false;

        $supportsPersonalAssignment = array_key_exists('supports_personal_assignment', $data)
            ? (bool) ((int) $data['supports_personal_assignment'])
            : ($ciType === CiType::WORKSTATION);

        $defaultFirstLevelScId = isset($data['default_first_level_service_center_id']) && $data['default_first_level_service_center_id'] !== null && (int) $data['default_first_level_service_center_id'] > 0
            ? (int) $data['default_first_level_service_center_id']
            : null;
        $defaultSecondLevelScId = isset($data['default_second_level_service_center_id']) && $data['default_second_level_service_center_id'] !== null && (int) $data['default_second_level_service_center_id'] > 0
            ? (int) $data['default_second_level_service_center_id']
            : null;
        $incidentIntakeVisible = array_key_exists('incident_intake_visible', $data)
            ? (bool) ((int) $data['incident_intake_visible'])
            : in_array($ciType->value, [CiType::SOFTWARE->value, CiType::CLOUD_SERVICE->value], true);

        return new self(
            id:                                (int) ($data['id'] ?? 0),
            ciType:                            $ciType,
            fields:                            $fields,
            createdAt:                         !empty($data['created_at']) ? new DateTimeImmutable((string) $data['created_at']) : null,
            updatedAt:                         !empty($data['updated_at']) ? new DateTimeImmutable((string) $data['updated_at']) : null,
            ciNumberPattern:                   $ciPatternRaw !== '' ? $ciPatternRaw : null,
            ciNumberResetPeriod:               $ciReset,
            ciNumberAllowManual:               $ciAllowManual,
            assetTagPattern:                   $assetPatternRaw !== '' ? $assetPatternRaw : null,
            assetTagResetPeriod:               $assetReset,
            assetTagCounterScope:              $assetScope,
            assetTagAllowManual:               $assetAllowManual,
            assetTagAutoChannels:              $assetAutoChannels,
            label:                             $label,
            icon:                              $icon,
            isSystem:                          $isSystem,
            supportsPersonalAssignment:        $supportsPersonalAssignment,
            defaultFirstLevelServiceCenterId:  $defaultFirstLevelScId,
            defaultSecondLevelServiceCenterId: $defaultSecondLevelScId,
            incidentIntakeVisible:             $incidentIntakeVisible,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function toSchemaArray(): array
    {
        return array_map(fn(CustomFieldDefinitionDto $f) => $f->toArray(), $this->fields);
    }

    /**
     * @return array<string, CustomFieldDefinitionDto>
     */
    public function getFieldsMappedByKey(): array
    {
        $map = [];
        foreach ($this->fields as $field) {
            $map[$field->key] = $field;
        }
        return $map;
    }

    public function ciNumberRule(): CmdbNumberingRuleDto
    {
        return new CmdbNumberingRuleDto(
            pattern:                 $this->ciNumberPattern,
            resetPeriod:             $this->ciNumberResetPeriod,
            allowManual:             $this->ciNumberAllowManual,
            counterScope:            CmdbNumberCounterScope::PER_TYPE,
            autoOnAutomatedChannels: true,
        );
    }

    public function assetTagRule(): CmdbNumberingRuleDto
    {
        return new CmdbNumberingRuleDto(
            pattern:                 $this->assetTagPattern,
            resetPeriod:             $this->assetTagResetPeriod,
            allowManual:             $this->assetTagAllowManual,
            counterScope:            $this->assetTagCounterScope,
            autoOnAutomatedChannels: $this->assetTagAutoChannels,
        );
    }

    public function hasAnyNumberingPattern(): bool
    {
        return $this->ciNumberPattern !== null || $this->assetTagPattern !== null;
    }

    public function isSystemType(): bool
    {
        return $this->isSystem || $this->ciType instanceof CiType;
    }

    public function displayLabel(?string $locale = null): string
    {
        if (!$this->isSystemType() && $this->label !== null && trim($this->label) !== '') {
            return trim($this->label);
        }
        return $this->ciType->label($locale);
    }

    public function iconKey(): string
    {
        if (!$this->isSystemType() && $this->icon !== null && CustomCiType::isAllowedIcon($this->icon)) {
            return $this->icon;
        }
        return $this->ciType->iconKey();
    }

    public function renderIcon(): string
    {
        return View::svgIcon($this->iconKey());
    }
}
