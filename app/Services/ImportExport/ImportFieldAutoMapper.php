<?php
declare(strict_types=1);

namespace App\Services\ImportExport;

use App\DTOs\AutoMappingSuggestionDto;

/**
 * Deterministischer Spalten-Auto-Mapper für den vorlagenfreien Schnell-Import (F-134).
 *
 * Ordnet Dateikopfzeilen ohne externe Abhängigkeiten in 3 Stufen den System-Attributen zu:
 * 1. `exact`: Normalisierte Übereinstimmung mit dem technischen Feld-Key oder Label.
 * 2. `alias`: Normalisierte Übereinstimmung mit domänenspezifischen DE/EN-Synonymen.
 * 3. `fuzzy`: Eindeutige Teilwort- oder Token-Übereinstimmung (>= 4 Zeichen).
 *
 * Jedes Zielfeld wird automatisch höchstens einmal vergeben (keine stillen Doppel-Mappings).
 */
final class ImportFieldAutoMapper
{
    /**
     * @param list<string> $headers
     * @param list<array<string, mixed>> $sampleRows
     * @param array<string, array{label: string, type: string, required: bool, is_identifier?: bool, options?: array}> $availableFields
     * @param array<string, list<string>> $fieldAliases
     * @return list<AutoMappingSuggestionDto>
     */
    public function suggestMappings(
        array $headers,
        array $sampleRows,
        array $availableFields,
        array $fieldAliases = [],
    ): array {
        $exactMap = [];
        $aliasMap = [];
        $fieldTokens = [];

        foreach ($availableFields as $fieldKey => $meta) {
            $normKey = $this->normalize((string) $fieldKey);
            if ($normKey !== '') {
                $exactMap[$normKey] = (string) $fieldKey;
            }

            $rawLabel = (string) ($meta['label'] ?? '');
            $normLabel = $this->normalize($rawLabel);
            if ($normLabel !== '' && !isset($exactMap[$normLabel])) {
                $exactMap[$normLabel] = (string) $fieldKey;
            }

            // Label-Präfix vor Klammern (z. B. "Inventarnummer (Asset Tag)" -> "inventarnummer")
            $labelBase = trim((string) preg_replace('/\s*\(.*$/', '', $rawLabel));
            $normBase = $this->normalize($labelBase);
            if ($normBase !== '' && !isset($exactMap[$normBase])) {
                $exactMap[$normBase] = (string) $fieldKey;
            }

            // Schrägstrich-Varianten (z. B. "CI-Name / Bezeichnung")
            foreach (explode('/', $labelBase) as $part) {
                $normPart = $this->normalize($part);
                if ($normPart !== '' && strlen($normPart) >= 3 && !isset($aliasMap[$normPart])) {
                    $aliasMap[$normPart] = (string) $fieldKey;
                }
            }

            foreach ($fieldAliases[$fieldKey] ?? [] as $alias) {
                $normAlias = $this->normalize((string) $alias);
                if ($normAlias !== '' && !isset($aliasMap[$normAlias])) {
                    $aliasMap[$normAlias] = (string) $fieldKey;
                }
            }

            $tokens = array_values(array_filter(
                explode('_', $normKey),
                static fn(string $tok): bool => strlen($tok) >= 3
            ));
            $fieldTokens[(string) $fieldKey] = $tokens;
        }

        // 2-Pass-Verfahren: erst sichere Exact-/Alias-Treffer vergeben, danach Fuzzy-Treffer
        $assignedByHeader = [];
        $usedTargets = [];

        foreach ($headers as $idx => $header) {
            $normH = $this->normalize($header);
            if ($normH === '') {
                continue;
            }
            if (isset($exactMap[$normH]) && !isset($usedTargets[$exactMap[$normH]])) {
                $target = $exactMap[$normH];
                $assignedByHeader[$idx] = ['target' => $target, 'confidence' => 'exact'];
                $usedTargets[$target] = true;
            } elseif (isset($aliasMap[$normH]) && !isset($usedTargets[$aliasMap[$normH]])) {
                $target = $aliasMap[$normH];
                $assignedByHeader[$idx] = ['target' => $target, 'confidence' => 'alias'];
                $usedTargets[$target] = true;
            }
        }

        foreach ($headers as $idx => $header) {
            if (isset($assignedByHeader[$idx])) {
                continue;
            }
            $normH = $this->normalize($header);
            if (strlen($normH) < 4) {
                continue;
            }

            $bestTarget = null;
            $bestScore = 0;

            foreach ($availableFields as $fieldKey => $_meta) {
                $keyStr = (string) $fieldKey;
                if (isset($usedTargets[$keyStr])) {
                    continue;
                }
                $normKey = $this->normalize($keyStr);
                if ($normKey === '') {
                    continue;
                }

                $score = 0;
                if (str_contains($normH, $normKey) || str_contains($normKey, $normH)) {
                    $score = 80;
                } else {
                    $matchedTokens = 0;
                    foreach ($fieldTokens[$keyStr] ?? [] as $tok) {
                        if (str_contains($normH, $tok)) {
                            $matchedTokens++;
                        }
                    }
                    if ($matchedTokens > 0 && count($fieldTokens[$keyStr] ?? []) > 0) {
                        $score = (int) round(($matchedTokens / count($fieldTokens[$keyStr])) * 65);
                    }
                }

                if ($score >= 60 && $score > $bestScore) {
                    $bestScore = $score;
                    $bestTarget = $keyStr;
                }
            }

            if ($bestTarget !== null) {
                $assignedByHeader[$idx] = ['target' => $bestTarget, 'confidence' => 'fuzzy'];
                $usedTargets[$bestTarget] = true;
            }
        }

        $suggestions = [];
        foreach ($headers as $idx => $header) {
            $samples = [];
            foreach (array_slice($sampleRows, 0, 3) as $row) {
                if (array_key_exists($header, $row)) {
                    $val = trim((string) (is_scalar($row[$header]) ? $row[$header] : json_encode($row[$header])));
                    if ($val !== '') {
                        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
                            $samples[] = mb_strlen($val, 'UTF-8') > 60 ? (mb_substr($val, 0, 57, 'UTF-8') . '…') : $val;
                        } else {
                            $samples[] = strlen($val) > 60 ? (substr($val, 0, 57) . '...') : $val;
                        }
                    }
                }
            }

            $match = $assignedByHeader[$idx] ?? null;
            $suggestions[] = new AutoMappingSuggestionDto(
                sourceColumn: $header,
                targetField:  $match !== null ? $match['target'] : null,
                confidence:   $match !== null ? $match['confidence'] : 'none',
                sampleValues: $samples,
            );
        }

        return $suggestions;
    }

    private function normalize(string $value): string
    {
        $s = strtr(trim($value), [
            'Ä' => 'ae',
            'Ö' => 'oe',
            'Ü' => 'ue',
            'ä' => 'ae',
            'ö' => 'oe',
            'ü' => 'ue',
            'ß' => 'ss',
        ]);
        $s = function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
        $s = (string) preg_replace('/[^a-z0-9]+/', '_', $s);
        return trim($s, '_');
    }
}
