<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ValidationException;
use App\Models\ServiceCatalogItem;
use DateTimeImmutable;

/**
 * Validiert dynamische Service-Request-Zusatzfelder anhand des im Service-Katalog
 * hinterlegten JSON-Schemas (Meilenstein 2).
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
            $name     = (string) ($fieldDef['name'] ?? '');
            $label    = (string) ($fieldDef['label'] ?? $name);
            $type     = (string) ($fieldDef['type'] ?? 'text');
            $required = (bool) ($fieldDef['required'] ?? false);

            if ($name === '') {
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
                    $maxLen = isset($fieldDef['maxLength']) ? (int) $fieldDef['maxLength'] : 2000;
                    $valLen = function_exists('mb_strlen') ? mb_strlen($strValue) : strlen($strValue);
                    if ($valLen > $maxLen) {
                        $errors[$name] = "Das Feld '{$label}' darf maximal {$maxLen} Zeichen lang sein.";
                        break;
                    }
                    if (isset($fieldDef['pattern']) && is_string($fieldDef['pattern']) && $fieldDef['pattern'] !== '') {
                        if (!preg_match($fieldDef['pattern'], $strValue)) {
                            $errors[$name] = "Das Format von '{$label}' ist ungültig.";
                            break;
                        }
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
}
