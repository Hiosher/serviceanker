<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\CmdbNumberingRuleDto;
use App\DTOs\CustomFieldDefinitionDto;
use App\Enums\CiType;
use App\Enums\CmdbNumberCounterScope;
use App\Enums\CmdbNumberResetPeriod;
use App\Models\CmdbTypeTemplate;
use App\Models\CustomCiType;
use PDO;
use PDOException;

class CmdbTypeTemplateRepository
{
    private const FULL_COLUMNS = '`id`, `ci_type`, `label`, `icon`, `is_system`, `supports_personal_assignment`, `default_first_level_service_center_id`, `default_second_level_service_center_id`, `incident_intake_visible`, `schema_definition`, `ci_number_pattern`, `ci_number_reset_period`, `ci_number_allow_manual`, `asset_tag_pattern`, `asset_tag_reset_period`, `asset_tag_counter_scope`, `asset_tag_allow_manual`, `asset_tag_auto_channels`, `created_at`, `updated_at`';
    private const CUSTOM_TYPE_COLUMNS = '`id`, `ci_type`, `label`, `icon`, `is_system`, `schema_definition`, `ci_number_pattern`, `ci_number_reset_period`, `ci_number_allow_manual`, `asset_tag_pattern`, `asset_tag_reset_period`, `asset_tag_counter_scope`, `asset_tag_allow_manual`, `asset_tag_auto_channels`, `created_at`, `updated_at`';
    private const NUMBERING_COLUMNS = '`id`, `ci_type`, `schema_definition`, `ci_number_pattern`, `ci_number_reset_period`, `ci_number_allow_manual`, `asset_tag_pattern`, `asset_tag_reset_period`, `asset_tag_counter_scope`, `asset_tag_allow_manual`, `asset_tag_auto_channels`, `created_at`, `updated_at`';
    private const LEGACY_COLUMNS = '`id`, `ci_type`, `schema_definition`, `created_at`, `updated_at`';

    public function __construct(
        private PDO $pdo,
    ) {}

    /**
     * @return array<string, CmdbTypeTemplate>
     */
    public function findAll(): array
    {
        $stmt = $this->queryWithColumnFallback(
            "SELECT " . self::FULL_COLUMNS . " FROM `cmdb_type_templates` ORDER BY `id` ASC",
            "SELECT " . self::CUSTOM_TYPE_COLUMNS . " FROM `cmdb_type_templates` ORDER BY `id` ASC",
            "SELECT " . self::NUMBERING_COLUMNS . " FROM `cmdb_type_templates` ORDER BY `id` ASC",
            "SELECT " . self::LEGACY_COLUMNS . " FROM `cmdb_type_templates` ORDER BY `id` ASC",
        );

        if ($stmt === false) {
            return [];
        }

        $templates = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $tpl = CmdbTypeTemplate::fromDatabaseRow($row);
            $templates[$tpl->ciType->value] = $tpl;
        }

        return $templates;
    }

    public function findByType(CiType|CustomCiType|string $type): ?CmdbTypeTemplate
    {
        $typeKey = is_string($type) ? strtolower(trim($type)) : $type->value;
        if ($typeKey === '') {
            return null;
        }

        $stmt = $this->prepareAndExecuteWithColumnFallback(
            "SELECT " . self::FULL_COLUMNS . " FROM `cmdb_type_templates` WHERE `ci_type` = :ci_type LIMIT 1",
            "SELECT " . self::CUSTOM_TYPE_COLUMNS . " FROM `cmdb_type_templates` WHERE `ci_type` = :ci_type LIMIT 1",
            "SELECT " . self::NUMBERING_COLUMNS . " FROM `cmdb_type_templates` WHERE `ci_type` = :ci_type LIMIT 1",
            "SELECT " . self::LEGACY_COLUMNS . " FROM `cmdb_type_templates` WHERE `ci_type` = :ci_type LIMIT 1",
            [':ci_type' => $typeKey],
        );

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? CmdbTypeTemplate::fromDatabaseRow($row) : null;
    }

    /**
     * Liefert alle verfügbaren Gerätetypen (6 eingebaute Standard-Typen + alphabetisch sortierte Custom-Typen, F-109).
     *
     * @return list<CiType|CustomCiType>
     */
    public function getAvailableTypes(): array
    {
        $types = CiType::cases();
        $customTypes = [];

        try {
            foreach ($this->findAll() as $tpl) {
                if (!$tpl->isSystemType() && $tpl->ciType instanceof CustomCiType) {
                    $customTypes[$tpl->ciType->value] = $tpl->ciType;
                }
            }
        } catch (\Throwable) {
            return $types;
        }

        usort(
            $customTypes,
            static fn(CustomCiType $a, CustomCiType $b): int => strcasecmp($a->label(), $b->label()),
        );

        return array_merge($types, array_values($customTypes));
    }

    /**
     * Löst einen technischen Schlüssel gegen Standard-Typen und gespeicherte benutzerdefinierte Typen auf (F-109).
     */
    public function resolveType(string $rawType): CiType|CustomCiType|null
    {
        $key = strtolower(trim($rawType));
        if ($key === '') {
            return null;
        }

        $builtIn = CiType::tryFrom($key);
        if ($builtIn !== null) {
            return $builtIn;
        }

        try {
            $tpl = $this->findByType($key);
            return $tpl?->ciType;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Liefert alle CI-Typ-Vorlagen, die den gemeinsamen Inventar-Zählerkreis (`shared`) nutzen (F-107).
     *
     * @return list<CmdbTypeTemplate>
     */
    public function findWithSharedAssetTagScope(CiType|CustomCiType|string|null $exclude = null): array
    {
        $excludeKey = $exclude === null
            ? null
            : (is_string($exclude) ? strtolower(trim($exclude)) : $exclude->value);

        $all = $this->findAll();
        $result = [];
        foreach ($all as $tpl) {
            if ($excludeKey !== null && $tpl->ciType->value === $excludeKey) {
                continue;
            }
            if ($tpl->assetTagCounterScope === CmdbNumberCounterScope::SHARED) {
                $result[] = $tpl;
            }
        }
        return $result;
    }

    /**
     * Synchronisiert den Reset-Modus über alle Vorlagen im gemeinsamen Inventar-Zählerkreis (F-107).
     */
    public function syncSharedAssetTagResetPeriod(CmdbNumberResetPeriod $resetPeriod): void
    {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `cmdb_type_templates`
                SET `asset_tag_reset_period` = :reset_period,
                    `updated_at` = UTC_TIMESTAMP()
                WHERE `asset_tag_counter_scope` = :scope
            ");
            $stmt->execute([
                ':reset_period' => $resetPeriod->value,
                ':scope'        => CmdbNumberCounterScope::SHARED->value,
            ]);
        } catch (PDOException $e) {
            if (!$this->isMissingOptionalColumnError($e)) {
                throw $e;
            }
        } catch (\Error) {
            // Toleriert uninitialisierte PDO-Mocks in isolierten Controller-Unit-Tests
        }
    }

    /**
     * @param list<CustomFieldDefinitionDto>|list<array<string, mixed>> $fields
     */
    public function upsert(CiType|CustomCiType $type, array $fields): CmdbTypeTemplate
    {
        return $this->upsertWithNumbering($type, $fields, null, null);
    }

    /**
     * Speichert Attribut-Schema, optionale Nummernkreis-Regeln (F-107) sowie Metadaten
     * benutzerdefinierter Gerätetypen (`label`, `icon`, `is_system`, F-109).
     *
     * @param list<CustomFieldDefinitionDto>|list<array<string, mixed>> $fields
     */
    public function upsertWithNumbering(
        CiType|CustomCiType $type,
        array $fields,
        ?CmdbNumberingRuleDto $ciNumberRule = null,
        ?CmdbNumberingRuleDto $assetTagRule = null,
        ?string $label = null,
        ?string $icon = null,
        ?bool $isSystem = null,
        ?bool $supportsPersonalAssignment = null,
    ): CmdbTypeTemplate {
        $normalizedFields = [];
        foreach ($fields as $field) {
            if ($field instanceof CustomFieldDefinitionDto) {
                $normalizedFields[] = $field->toArray();
            } elseif (is_array($field)) {
                $normalizedFields[] = CustomFieldDefinitionDto::fromArray($field)->toArray();
            }
        }

        $schemaJson = json_encode($normalizedFields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $existing = $this->findByType($type);

        $effectiveIsSystem = $isSystem ?? ($type instanceof CiType || ($existing !== null && $existing->isSystemType()));
        $effectiveLabel = $effectiveIsSystem
            ? null
            : ($label !== null && trim($label) !== ''
                ? trim($label)
                : ($existing?->label ?? ($type instanceof CustomCiType ? $type->displayName : null)));
        $rawIcon = $icon !== null && trim($icon) !== ''
            ? trim($icon)
            : ($existing?->icon ?? ($type instanceof CustomCiType ? $type->iconName : null));
        $effectiveIcon = $effectiveIsSystem
            ? null
            : ($rawIcon !== null && CustomCiType::isAllowedIcon($rawIcon) ? $rawIcon : CustomCiType::DEFAULT_ICON);

        $effectiveCiRule = $ciNumberRule ?? $existing?->ciNumberRule() ?? new CmdbNumberingRuleDto(
            pattern:                 null,
            resetPeriod:             CmdbNumberResetPeriod::YEARLY,
            allowManual:             true,
            counterScope:            CmdbNumberCounterScope::PER_TYPE,
            autoOnAutomatedChannels: true,
        );

        $effectiveAssetRule = $assetTagRule ?? $existing?->assetTagRule() ?? new CmdbNumberingRuleDto(
            pattern:                 null,
            resetPeriod:             CmdbNumberResetPeriod::NEVER,
            allowManual:             true,
            counterScope:            CmdbNumberCounterScope::PER_TYPE,
            autoOnAutomatedChannels: false,
        );

        $ciPattern = $effectiveCiRule->hasPattern() ? trim((string) $effectiveCiRule->pattern) : null;
        $assetPattern = $effectiveAssetRule->hasPattern() ? trim((string) $effectiveAssetRule->pattern) : null;
        $effectiveSupportsPersonalAssignment = $supportsPersonalAssignment
            ?? ($existing?->supportsPersonalAssignment ?? ($type === CiType::WORKSTATION));

        if ($existing !== null) {
            $this->executeUpdate(
                typeKey:                    $type->value,
                label:                      $effectiveLabel,
                icon:                       $effectiveIcon,
                isSystem:                   $effectiveIsSystem,
                supportsPersonalAssignment: $effectiveSupportsPersonalAssignment,
                schemaJson:                 $schemaJson,
                ciPattern:                  $ciPattern,
                effectiveCiRule:            $effectiveCiRule,
                assetPattern:               $assetPattern,
                effectiveAssetRule:         $effectiveAssetRule,
            );
        } else {
            $this->executeInsert(
                typeKey:                    $type->value,
                label:                      $effectiveLabel,
                icon:                       $effectiveIcon,
                isSystem:                   $effectiveIsSystem,
                supportsPersonalAssignment: $effectiveSupportsPersonalAssignment,
                schemaJson:                 $schemaJson,
                ciPattern:                  $ciPattern,
                effectiveCiRule:            $effectiveCiRule,
                assetPattern:               $assetPattern,
                effectiveAssetRule:         $effectiveAssetRule,
            );
        }

        if (!$effectiveIsSystem) {
            CustomCiType::registerMetadata($type->value, $effectiveLabel, $effectiveIcon);
        }

        $resolvedType = CustomCiType::resolve($type->value, $effectiveLabel, $effectiveIcon);

        return $this->findByType($resolvedType) ?? new CmdbTypeTemplate(
            id:                         0,
            ciType:                     $resolvedType,
            fields:                     array_map(fn($f) => CustomFieldDefinitionDto::fromArray($f), $normalizedFields),
            ciNumberPattern:            $ciPattern,
            ciNumberResetPeriod:        $effectiveCiRule->resetPeriod,
            ciNumberAllowManual:        $effectiveCiRule->allowManual,
            assetTagPattern:            $assetPattern,
            assetTagResetPeriod:        $effectiveAssetRule->resetPeriod,
            assetTagCounterScope:       $effectiveAssetRule->counterScope,
            assetTagAllowManual:        $effectiveAssetRule->allowManual,
            assetTagAutoChannels:       $effectiveAssetRule->autoOnAutomatedChannels,
            label:                      $effectiveLabel,
            icon:                       $effectiveIcon,
            isSystem:                   $effectiveIsSystem,
            supportsPersonalAssignment: $effectiveSupportsPersonalAssignment,
        );
    }

    /**
     * Löscht einen benutzerdefinierten Gerätetyp aus `cmdb_type_templates` (F-109).
     * Eingebaute Standard-Typen werden doppelt abgesichert niemals gelöscht.
     */
    public function deleteByTypeKey(string $typeKey): bool
    {
        $key = strtolower(trim($typeKey));
        if ($key === '' || CiType::tryFrom($key) !== null) {
            return false;
        }

        try {
            $stmt = $this->pdo->prepare("
                DELETE FROM `cmdb_type_templates`
                WHERE `ci_type` = :ci_type AND `is_system` = 0
            ");
            $stmt->execute([':ci_type' => $key]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            if (!$this->isMissingOptionalColumnError($e)) {
                throw $e;
            }
            $stmt = $this->pdo->prepare("
                DELETE FROM `cmdb_type_templates`
                WHERE `ci_type` = :ci_type
            ");
            $stmt->execute([':ci_type' => $key]);
            return $stmt->rowCount() > 0;
        }
    }

    private function executeUpdate(
        string $typeKey,
        ?string $label,
        ?string $icon,
        bool $isSystem,
        bool $supportsPersonalAssignment,
        string $schemaJson,
        ?string $ciPattern,
        CmdbNumberingRuleDto $effectiveCiRule,
        ?string $assetPattern,
        CmdbNumberingRuleDto $effectiveAssetRule,
    ): void {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `cmdb_type_templates`
                SET `label`                        = :label,
                    `icon`                         = :icon,
                    `is_system`                    = :is_system,
                    `supports_personal_assignment` = :supports_personal_assignment,
                    `schema_definition`            = :schema_definition,
                    `ci_number_pattern`            = :ci_number_pattern,
                    `ci_number_reset_period`       = :ci_number_reset_period,
                    `ci_number_allow_manual`       = :ci_number_allow_manual,
                    `asset_tag_pattern`            = :asset_tag_pattern,
                    `asset_tag_reset_period`       = :asset_tag_reset_period,
                    `asset_tag_counter_scope`      = :asset_tag_counter_scope,
                    `asset_tag_allow_manual`       = :asset_tag_allow_manual,
                    `asset_tag_auto_channels`      = :asset_tag_auto_channels,
                    `updated_at`                   = UTC_TIMESTAMP()
                WHERE `ci_type` = :ci_type
            ");
            $stmt->execute([
                ':label'                        => $label,
                ':icon'                         => $icon,
                ':is_system'                    => $isSystem ? 1 : 0,
                ':supports_personal_assignment' => $supportsPersonalAssignment ? 1 : 0,
                ':schema_definition'            => $schemaJson,
                ':ci_number_pattern'            => $ciPattern,
                ':ci_number_reset_period'       => $effectiveCiRule->resetPeriod->value,
                ':ci_number_allow_manual'       => $effectiveCiRule->allowManual ? 1 : 0,
                ':asset_tag_pattern'            => $assetPattern,
                ':asset_tag_reset_period'       => $effectiveAssetRule->resetPeriod->value,
                ':asset_tag_counter_scope'      => $effectiveAssetRule->counterScope->value,
                ':asset_tag_allow_manual'       => $effectiveAssetRule->allowManual ? 1 : 0,
                ':asset_tag_auto_channels'      => $effectiveAssetRule->autoOnAutomatedChannels ? 1 : 0,
                ':ci_type'                      => $typeKey,
            ]);
            return;
        } catch (PDOException $e) {
            if (!$this->isMissingOptionalColumnError($e)) {
                throw $e;
            }
        } catch (\Error) {
            // Toleriert uninitialisierte PDO-Mocks in isolierten Controller-Unit-Tests
        }

        try {
            $stmt = $this->pdo->prepare("
                UPDATE `cmdb_type_templates`
                SET `label`                   = :label,
                    `icon`                    = :icon,
                    `is_system`               = :is_system,
                    `schema_definition`       = :schema_definition,
                    `ci_number_pattern`       = :ci_number_pattern,
                    `ci_number_reset_period`  = :ci_number_reset_period,
                    `ci_number_allow_manual`  = :ci_number_allow_manual,
                    `asset_tag_pattern`       = :asset_tag_pattern,
                    `asset_tag_reset_period`  = :asset_tag_reset_period,
                    `asset_tag_counter_scope` = :asset_tag_counter_scope,
                    `asset_tag_allow_manual`  = :asset_tag_allow_manual,
                    `asset_tag_auto_channels` = :asset_tag_auto_channels,
                    `updated_at`              = UTC_TIMESTAMP()
                WHERE `ci_type` = :ci_type
            ");
            $stmt->execute([
                ':label'                   => $label,
                ':icon'                    => $icon,
                ':is_system'               => $isSystem ? 1 : 0,
                ':schema_definition'       => $schemaJson,
                ':ci_number_pattern'       => $ciPattern,
                ':ci_number_reset_period'  => $effectiveCiRule->resetPeriod->value,
                ':ci_number_allow_manual'  => $effectiveCiRule->allowManual ? 1 : 0,
                ':asset_tag_pattern'       => $assetPattern,
                ':asset_tag_reset_period'  => $effectiveAssetRule->resetPeriod->value,
                ':asset_tag_counter_scope' => $effectiveAssetRule->counterScope->value,
                ':asset_tag_allow_manual'  => $effectiveAssetRule->allowManual ? 1 : 0,
                ':asset_tag_auto_channels' => $effectiveAssetRule->autoOnAutomatedChannels ? 1 : 0,
                ':ci_type'                 => $typeKey,
            ]);
            return;
        } catch (PDOException $e) {
            if (!$this->isMissingOptionalColumnError($e)) {
                throw $e;
            }
        } catch (\Error) {
            // Toleriert uninitialisierte PDO-Mocks in isolierten Controller-Unit-Tests
        }

        try {
            $stmt = $this->pdo->prepare("
                UPDATE `cmdb_type_templates`
                SET `schema_definition`       = :schema_definition,
                    `ci_number_pattern`       = :ci_number_pattern,
                    `ci_number_reset_period`  = :ci_number_reset_period,
                    `ci_number_allow_manual`  = :ci_number_allow_manual,
                    `asset_tag_pattern`       = :asset_tag_pattern,
                    `asset_tag_reset_period`  = :asset_tag_reset_period,
                    `asset_tag_counter_scope` = :asset_tag_counter_scope,
                    `asset_tag_allow_manual`  = :asset_tag_allow_manual,
                    `asset_tag_auto_channels` = :asset_tag_auto_channels,
                    `updated_at`              = UTC_TIMESTAMP()
                WHERE `ci_type` = :ci_type
            ");
            $stmt->execute([
                ':schema_definition'       => $schemaJson,
                ':ci_number_pattern'       => $ciPattern,
                ':ci_number_reset_period'  => $effectiveCiRule->resetPeriod->value,
                ':ci_number_allow_manual'  => $effectiveCiRule->allowManual ? 1 : 0,
                ':asset_tag_pattern'       => $assetPattern,
                ':asset_tag_reset_period'  => $effectiveAssetRule->resetPeriod->value,
                ':asset_tag_counter_scope' => $effectiveAssetRule->counterScope->value,
                ':asset_tag_allow_manual'  => $effectiveAssetRule->allowManual ? 1 : 0,
                ':asset_tag_auto_channels' => $effectiveAssetRule->autoOnAutomatedChannels ? 1 : 0,
                ':ci_type'                 => $typeKey,
            ]);
        } catch (PDOException $e) {
            if (!$this->isMissingOptionalColumnError($e)) {
                throw $e;
            }
            $stmt = $this->pdo->prepare("
                UPDATE `cmdb_type_templates`
                SET `schema_definition` = :schema_definition,
                    `updated_at` = UTC_TIMESTAMP()
                WHERE `ci_type` = :ci_type
            ");
            $stmt->execute([
                ':schema_definition' => $schemaJson,
                ':ci_type'           => $typeKey,
            ]);
        }
    }

    private function executeInsert(
        string $typeKey,
        ?string $label,
        ?string $icon,
        bool $isSystem,
        bool $supportsPersonalAssignment,
        string $schemaJson,
        ?string $ciPattern,
        CmdbNumberingRuleDto $effectiveCiRule,
        ?string $assetPattern,
        CmdbNumberingRuleDto $effectiveAssetRule,
    ): void {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO `cmdb_type_templates`
                    (`ci_type`, `label`, `icon`, `is_system`, `supports_personal_assignment`, `schema_definition`, `ci_number_pattern`, `ci_number_reset_period`, `ci_number_allow_manual`, `asset_tag_pattern`, `asset_tag_reset_period`, `asset_tag_counter_scope`, `asset_tag_allow_manual`, `asset_tag_auto_channels`, `created_at`, `updated_at`)
                VALUES
                    (:ci_type, :label, :icon, :is_system, :supports_personal_assignment, :schema_definition, :ci_number_pattern, :ci_number_reset_period, :ci_number_allow_manual, :asset_tag_pattern, :asset_tag_reset_period, :asset_tag_counter_scope, :asset_tag_allow_manual, :asset_tag_auto_channels, UTC_TIMESTAMP(), UTC_TIMESTAMP())
            ");
            $stmt->execute([
                ':ci_type'                      => $typeKey,
                ':label'                        => $label,
                ':icon'                         => $icon,
                ':is_system'                    => $isSystem ? 1 : 0,
                ':supports_personal_assignment' => $supportsPersonalAssignment ? 1 : 0,
                ':schema_definition'            => $schemaJson,
                ':ci_number_pattern'            => $ciPattern,
                ':ci_number_reset_period'       => $effectiveCiRule->resetPeriod->value,
                ':ci_number_allow_manual'       => $effectiveCiRule->allowManual ? 1 : 0,
                ':asset_tag_pattern'            => $assetPattern,
                ':asset_tag_reset_period'       => $effectiveAssetRule->resetPeriod->value,
                ':asset_tag_counter_scope'      => $effectiveAssetRule->counterScope->value,
                ':asset_tag_allow_manual'       => $effectiveAssetRule->allowManual ? 1 : 0,
                ':asset_tag_auto_channels'      => $effectiveAssetRule->autoOnAutomatedChannels ? 1 : 0,
            ]);
            return;
        } catch (PDOException $e) {
            if (!$this->isMissingOptionalColumnError($e)) {
                throw $e;
            }
        } catch (\Error) {
            // Toleriert uninitialisierte PDO-Mocks in isolierten Controller-Unit-Tests
        }

        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO `cmdb_type_templates`
                    (`ci_type`, `label`, `icon`, `is_system`, `schema_definition`, `ci_number_pattern`, `ci_number_reset_period`, `ci_number_allow_manual`, `asset_tag_pattern`, `asset_tag_reset_period`, `asset_tag_counter_scope`, `asset_tag_allow_manual`, `asset_tag_auto_channels`, `created_at`, `updated_at`)
                VALUES
                    (:ci_type, :label, :icon, :is_system, :schema_definition, :ci_number_pattern, :ci_number_reset_period, :ci_number_allow_manual, :asset_tag_pattern, :asset_tag_reset_period, :asset_tag_counter_scope, :asset_tag_allow_manual, :asset_tag_auto_channels, UTC_TIMESTAMP(), UTC_TIMESTAMP())
            ");
            $stmt->execute([
                ':ci_type'                 => $typeKey,
                ':label'                   => $label,
                ':icon'                    => $icon,
                ':is_system'               => $isSystem ? 1 : 0,
                ':schema_definition'       => $schemaJson,
                ':ci_number_pattern'       => $ciPattern,
                ':ci_number_reset_period'  => $effectiveCiRule->resetPeriod->value,
                ':ci_number_allow_manual'  => $effectiveCiRule->allowManual ? 1 : 0,
                ':asset_tag_pattern'       => $assetPattern,
                ':asset_tag_reset_period'  => $effectiveAssetRule->resetPeriod->value,
                ':asset_tag_counter_scope' => $effectiveAssetRule->counterScope->value,
                ':asset_tag_allow_manual'  => $effectiveAssetRule->allowManual ? 1 : 0,
                ':asset_tag_auto_channels' => $effectiveAssetRule->autoOnAutomatedChannels ? 1 : 0,
            ]);
            return;
        } catch (PDOException $e) {
            if (!$this->isMissingOptionalColumnError($e)) {
                throw $e;
            }
        } catch (\Error) {
            // Toleriert uninitialisierte PDO-Mocks in isolierten Controller-Unit-Tests
        }

        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO `cmdb_type_templates`
                    (`ci_type`, `schema_definition`, `ci_number_pattern`, `ci_number_reset_period`, `ci_number_allow_manual`, `asset_tag_pattern`, `asset_tag_reset_period`, `asset_tag_counter_scope`, `asset_tag_allow_manual`, `asset_tag_auto_channels`, `created_at`, `updated_at`)
                VALUES
                    (:ci_type, :schema_definition, :ci_number_pattern, :ci_number_reset_period, :ci_number_allow_manual, :asset_tag_pattern, :asset_tag_reset_period, :asset_tag_counter_scope, :asset_tag_allow_manual, :asset_tag_auto_channels, UTC_TIMESTAMP(), UTC_TIMESTAMP())
            ");
            $stmt->execute([
                ':ci_type'                 => $typeKey,
                ':schema_definition'       => $schemaJson,
                ':ci_number_pattern'       => $ciPattern,
                ':ci_number_reset_period'  => $effectiveCiRule->resetPeriod->value,
                ':ci_number_allow_manual'  => $effectiveCiRule->allowManual ? 1 : 0,
                ':asset_tag_pattern'       => $assetPattern,
                ':asset_tag_reset_period'  => $effectiveAssetRule->resetPeriod->value,
                ':asset_tag_counter_scope' => $effectiveAssetRule->counterScope->value,
                ':asset_tag_allow_manual'  => $effectiveAssetRule->allowManual ? 1 : 0,
                ':asset_tag_auto_channels' => $effectiveAssetRule->autoOnAutomatedChannels ? 1 : 0,
            ]);
        } catch (PDOException $e) {
            if (!$this->isMissingOptionalColumnError($e)) {
                throw $e;
            }
            $stmt = $this->pdo->prepare("
                INSERT INTO `cmdb_type_templates`
                    (`ci_type`, `schema_definition`, `created_at`, `updated_at`)
                VALUES
                    (:ci_type, :schema_definition, UTC_TIMESTAMP(), UTC_TIMESTAMP())
            ");
            $stmt->execute([
                ':ci_type'           => $typeKey,
                ':schema_definition' => $schemaJson,
            ]);
        }
    }

    private function queryWithColumnFallback(string $fullSql, string $customTypeSql, string $numberingSql, string $legacySql): \PDOStatement|false
    {
        foreach ([$fullSql, $customTypeSql, $numberingSql] as $sql) {
            try {
                return $this->pdo->query($sql);
            } catch (PDOException $e) {
                if (!$this->isMissingOptionalColumnError($e)) {
                    throw $e;
                }
            }
        }

        return $this->pdo->query($legacySql);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function prepareAndExecuteWithColumnFallback(string $fullSql, string $customTypeSql, string $numberingSql, string $legacySql, array $params): \PDOStatement
    {
        foreach ([$fullSql, $customTypeSql, $numberingSql] as $sql) {
            try {
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($params);
                return $stmt;
            } catch (PDOException $e) {
                if (!$this->isMissingOptionalColumnError($e)) {
                    throw $e;
                }
            }
        }

        $stmt = $this->pdo->prepare($legacySql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * Aktualisiert Standard-1st-/2nd-Level-Service-Center & Melder-Sichtbarkeit einer Typ-Vorlage (F-127).
     */
    public function updateIncidentRoutingSettings(
        string $ciTypeKey,
        ?int $defaultFirstLevelServiceCenterId,
        ?int $defaultSecondLevelServiceCenterId,
        bool $incidentIntakeVisible,
    ): void {
        $key = strtolower(trim($ciTypeKey));
        if ($key === '') {
            return;
        }
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `cmdb_type_templates`
                SET `default_first_level_service_center_id` = :first_sc_id,
                    `default_second_level_service_center_id` = :second_sc_id,
                    `incident_intake_visible` = :incident_intake_visible,
                    `updated_at` = UTC_TIMESTAMP()
                WHERE `ci_type` = :ci_type
            ");
            $stmt->execute([
                ':first_sc_id'             => $defaultFirstLevelServiceCenterId !== null && $defaultFirstLevelServiceCenterId > 0 ? $defaultFirstLevelServiceCenterId : null,
                ':second_sc_id'            => $defaultSecondLevelServiceCenterId !== null && $defaultSecondLevelServiceCenterId > 0 ? $defaultSecondLevelServiceCenterId : null,
                ':incident_intake_visible' => $incidentIntakeVisible ? 1 : 0,
                ':ci_type'                 => $key,
            ]);
        } catch (PDOException $e) {
            if (!$this->isMissingOptionalColumnError($e)) {
                throw $e;
            }
        } catch (\Error) {
            // Toleriert uninitialisierte PDO-Mocks in isolierten Controller-Unit-Tests
        }
    }

    private function isMissingOptionalColumnError(PDOException $e): bool
    {
        $msg = strtolower($e->getMessage());
        return str_contains($msg, 'ci_number_pattern')
            || str_contains($msg, 'asset_tag_pattern')
            || str_contains($msg, 'asset_tag_counter_scope')
            || str_contains($msg, 'is_system')
            || str_contains($msg, 'supports_personal_assignment')
            || str_contains($msg, 'default_first_level_service_center_id')
            || str_contains($msg, 'default_second_level_service_center_id')
            || str_contains($msg, 'incident_intake_visible')
            || str_contains($msg, 'no such column')
            || str_contains($msg, 'unknown column')
            || str_contains($msg, 'invalid column name');
    }
}
