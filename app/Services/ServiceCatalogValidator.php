<?php
declare(strict_types=1);

namespace App\Services;

use App\Enums\CustomFieldType;
use App\Enums\WorkflowConditionOperator;
use App\Exceptions\ValidationException;
use App\Models\ServiceCatalogItem;
use DateTimeImmutable;

/**
 * Validiert dynamische Service-Request-Zusatzfelder anhand des im Service-Katalog
 * hinterlegten JSON-Schemas inklusive bedingter Abhängigkeiten (depends_on)
 * und CMDB-Feldtypen (F-015).
 */
final readonly class ServiceCatalogValidator
{
    /**
     * @param array<string, mixed> $submittedFields
     * @return array<string, string|int|float|bool>
     * @throws ValidationException
     */
    public function validateAndNormalize(ServiceCatalogItem $catalogItem, array $submittedFields): array
    {
        $errors     = [];
        $normalized = [];

        foreach ($catalogItem->formSchema as $fieldDef) {
            $name     = (string) ($fieldDef['name'] ?? $fieldDef['key'] ?? '');
            $label    = (string) ($fieldDef['label'] ?? $name);
            $type     = (string) ($fieldDef['type'] ?? 'text');
            $required = (bool) ($fieldDef['required'] ?? false);

            if ($name === '') {
                continue;
            }

            // F-015: Prüfung auf bedingte Sichtbarkeit / Aktivierung (depends_on)
            if (!$this->isFieldActive($fieldDef, $submittedFields, $catalogItem->formSchema)) {
                // Inaktive Felder werden von der Validierung entbunden und Phantomwerte gestrippt
                continue;
            }

            $rawValue = $submittedFields[$name] ?? null;
            $strValue = is_scalar($rawValue) ? trim((string) $rawValue) : '';

            if ($strValue === '') {
                if ($type === 'checkbox' || $type === 'boolean') {
                    if ($required) {
                        $errors[$name] = "Das Katalog-Pflichtfeld '{$label}' muss bestätigt werden.";
                    } else {
                        $normalized[$name] = false;
                    }
                    continue;
                }
                if ($required) {
                    $errors[$name] = "Das Katalog-Pflichtfeld '{$label}' muss ausgefüllt werden.";
                }
                continue;
            }

            switch ($type) {
                case CustomFieldType::CMDB_CI->value:
                case 'cmdb_ci':
                    if (!is_numeric($strValue) || (int) $strValue <= 0) {
                        $errors[$name] = "Für das CMDB-Feld '{$label}' muss ein gültiges Element ausgewählt werden.";
                        break;
                    }
                    $normalized[$name] = (int) $strValue;
                    break;

                case CustomFieldType::CMDB_ATTRIBUTE->value:
                case 'cmdb_attribute':
                    $normalized[$name] = $strValue;
                    break;

                case 'number':
                case 'integer':
                    if (!is_numeric($strValue)) {
                        $errors[$name] = "Das Feld '{$label}' erfordert einen numerischen Wert.";
                        break;
                    }
                    $numVal = $type === 'integer' ? (int) $strValue : (float) $strValue;
                    if (isset($fieldDef['min']) && $numVal < (float) $fieldDef['min']) {
                        $errors[$name] = "Der Wert für '{$label}' darf nicht kleiner als {$fieldDef['min']} sein.";
                        break;
                    }
                    if (isset($fieldDef['max']) && $numVal > (float) $fieldDef['max']) {
                        $errors[$name] = "Der Wert für '{$label}' darf nicht größer als {$fieldDef['max']} sein.";
                        break;
                    }
                    $normalized[$name] = $numVal;
                    break;

                case 'date':
                    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $strValue);
                    if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $strValue) {
                        $errors[$name] = "Das Feld '{$label}' erfordert ein gültiges Datum im Format JJJJ-MM-TT.";
                        break;
                    }
                    $normalized[$name] = $strValue;
                    break;

                case 'select':
                    $options = isset($fieldDef['options']) && is_array($fieldDef['options'])
                        ? array_map('strval', $fieldDef['options'])
                        : [];
                    if ($options !== [] && !in_array($strValue, $options, true)) {
                        $errors[$name] = "Ungültige Auswahl für '{$label}'.";
                        break;
                    }
                    $normalized[$name] = $strValue;
                    break;

                case 'boolean':
                case 'checkbox':
                    $normalized[$name] = in_array(strtolower($strValue), ['1', 'true', 'yes', 'ja', 'on'], true);
                    break;

                case 'text':
                case 'textarea':
                default:
                    $maxLen = (int) ($fieldDef['max_length'] ?? $fieldDef['maxLength'] ?? 1000);
                    if ($maxLen > 0 && strlen($strValue) > $maxLen) {
                        $errors[$name] = "Das Feld '{$label}' darf maximal {$maxLen} Zeichen lang sein.";
                        break;
                    }
                    $normalized[$name] = $strValue;
                    break;
            }
        }

        if ($errors !== []) {
            throw new ValidationException(reset($errors), $errors);
        }

        return $normalized;
    }

    /**
     * Prüft, ob ein Feld basierend auf depends_on aktiv und sichtbar ist (F-015).
     *
     * @param array<string, mixed> $fieldDef
     * @param array<string, mixed> $submittedFields
     * @param list<array<string, mixed>> $allFields
     */
    public function isFieldActive(array $fieldDef, array $submittedFields, array $allFields): bool
    {
        $dependsOn = $fieldDef['depends_on'] ?? $fieldDef['dependsOn'] ?? null;
        if (!is_array($dependsOn)) {
            return true;
        }

        $parentField = (string) ($dependsOn['field'] ?? '');
        if ($parentField === '') {
            return true;
        }

        $operatorRaw = (string) ($dependsOn['operator'] ?? 'equals');
        $operator    = WorkflowConditionOperator::tryFrom($operatorRaw) ?? WorkflowConditionOperator::EQUALS;
        $expectedVal = $dependsOn['value'] ?? null;

        $actualVal = $submittedFields[$parentField] ?? null;

        return $operator->evaluate($actualVal, $expectedVal);
    }
}
