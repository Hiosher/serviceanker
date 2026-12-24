<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\CmdbNumberingRuleDto;
use App\DTOs\CustomFieldDefinitionDto;
use App\Enums\CiType;
use App\Enums\CmdbNumberCounterScope;
use App\Enums\CmdbNumberResetPeriod;
use App\Models\CmdbTypeTemplate;
use PDO;
use PDOException;

class CmdbTypeTemplateRepository
{
    private const FULL_COLUMNS = '`id`, `ci_type`, `schema_definition`, `ci_number_pattern`, `ci_number_reset_period`, `ci_number_allow_manual`, `asset_tag_pattern`, `asset_tag_reset_period`, `asset_tag_counter_scope`, `asset_tag_allow_manual`, `asset_tag_auto_channels`, `created_at`, `updated_at`';
    private const LEGACY_COLUMNS = '`id`, `ci_type`, `schema_definition`, `created_at`, `updated_at`';

    public function __construct(
        private PDO $pdo,
    ) {}

    /**
     * @return array<string, CmdbTypeTemplate>
     */
    public function findAll(): array
    {
        try {
            $stmt = $this->pdo->query("
                SELECT " . self::FULL_COLUMNS . "
                FROM `cmdb_type_templates`
                ORDER BY `id` ASC
            ");
        } catch (PDOException $e) {
            if (!$this->isMissingNumberingColumnError($e)) {
                throw $e;
            }
            $stmt = $this->pdo->query("
                SELECT " . self::LEGACY_COLUMNS . "
                FROM `cmdb_type_templates`
                ORDER BY `id` ASC
            ");
        }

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

    public function findByType(CiType $type): ?CmdbTypeTemplate
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT " . self::FULL_COLUMNS . "
                FROM `cmdb_type_templates`
                WHERE `ci_type` = :ci_type
                LIMIT 1
            ");
            $stmt->execute([':ci_type' => $type->value]);
        } catch (PDOException $e) {
            if (!$this->isMissingNumberingColumnError($e)) {
                throw $e;
            }
            $stmt = $this->pdo->prepare("
                SELECT " . self::LEGACY_COLUMNS . "
                FROM `cmdb_type_templates`
                WHERE `ci_type` = :ci_type
                LIMIT 1
            ");
            $stmt->execute([':ci_type' => $type->value]);
        }

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? CmdbTypeTemplate::fromDatabaseRow($row) : null;
    }

    /**
     * Liefert alle CI-Typ-Vorlagen, die den gemeinsamen Inventar-Zählerkreis (`shared`) nutzen (F-107).
     *
     * @return list<CmdbTypeTemplate>
     */
    public function findWithSharedAssetTagScope(?CiType $exclude = null): array
    {
        $all = $this->findAll();
        $result = [];
        foreach ($all as $tpl) {
            if ($exclude !== null && $tpl->ciType === $exclude) {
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
            if (!$this->isMissingNumberingColumnError($e)) {
                throw $e;
            }
        }
    }

    /**
     * @param list<CustomFieldDefinitionDto>|list<array<string, mixed>> $fields
     */
    public function upsert(CiType $type, array $fields): CmdbTypeTemplate
    {
        return $this->upsertWithNumbering($type, $fields, null, null);
    }

    /**
     * Speichert Attribut-Schema und optionale Nummernkreis-Regeln für einen CI-Typ (F-107).
     *
     * @param list<CustomFieldDefinitionDto>|list<array<string, mixed>> $fields
     */
    public function upsertWithNumbering(
        CiType $type,
        array $fields,
        ?CmdbNumberingRuleDto $ciNumberRule = null,
        ?CmdbNumberingRuleDto $assetTagRule = null,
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

        if ($existing !== null) {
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
                    ':ci_type'                 => $type->value,
                ]);
            } catch (PDOException $e) {
                if (!$this->isMissingNumberingColumnError($e)) {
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
                    ':ci_type'           => $type->value,
                ]);
            }
        } else {
            try {
                $stmt = $this->pdo->prepare("
                    INSERT INTO `cmdb_type_templates`
                        (`ci_type`, `schema_definition`, `ci_number_pattern`, `ci_number_reset_period`, `ci_number_allow_manual`, `asset_tag_pattern`, `asset_tag_reset_period`, `asset_tag_counter_scope`, `asset_tag_allow_manual`, `asset_tag_auto_channels`, `created_at`, `updated_at`)
                    VALUES
                        (:ci_type, :schema_definition, :ci_number_pattern, :ci_number_reset_period, :ci_number_allow_manual, :asset_tag_pattern, :asset_tag_reset_period, :asset_tag_counter_scope, :asset_tag_allow_manual, :asset_tag_auto_channels, UTC_TIMESTAMP(), UTC_TIMESTAMP())
                ");
                $stmt->execute([
                    ':ci_type'                 => $type->value,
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
                if (!$this->isMissingNumberingColumnError($e)) {
                    throw $e;
                }
                $stmt = $this->pdo->prepare("
                    INSERT INTO `cmdb_type_templates`
                        (`ci_type`, `schema_definition`, `created_at`, `updated_at`)
                    VALUES
                        (:ci_type, :schema_definition, UTC_TIMESTAMP(), UTC_TIMESTAMP())
                ");
                $stmt->execute([
                    ':ci_type'           => $type->value,
                    ':schema_definition' => $schemaJson,
                ]);
            }
        }

        return $this->findByType($type) ?? new CmdbTypeTemplate(
            id:                   0,
            ciType:               $type,
            fields:               array_map(fn($f) => CustomFieldDefinitionDto::fromArray($f), $normalizedFields),
            ciNumberPattern:      $ciPattern,
            ciNumberResetPeriod:  $effectiveCiRule->resetPeriod,
            ciNumberAllowManual:  $effectiveCiRule->allowManual,
            assetTagPattern:      $assetPattern,
            assetTagResetPeriod:  $effectiveAssetRule->resetPeriod,
            assetTagCounterScope: $effectiveAssetRule->counterScope,
            assetTagAllowManual:  $effectiveAssetRule->allowManual,
            assetTagAutoChannels: $effectiveAssetRule->autoOnAutomatedChannels,
        );
    }

    private function isMissingNumberingColumnError(PDOException $e): bool
    {
        $msg = strtolower($e->getMessage());
        return str_contains($msg, 'ci_number_pattern')
            || str_contains($msg, 'asset_tag_pattern')
            || str_contains($msg, 'asset_tag_counter_scope')
            || str_contains($msg, 'no such column')
            || str_contains($msg, 'unknown column')
            || str_contains($msg, 'invalid column name');
    }
}
