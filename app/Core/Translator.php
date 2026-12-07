<?php
declare(strict_types=1);

namespace App\Core;

use MessageFormatter;

/**
 * Zero-Dependency-Übersetzungs-Engine für ServiceAnker (F-074).
 *
 * - Löst Punkt-Schlüssel (`domain.section.key`) entlang der konfigurierten `fallback_chain`
 *   aus modularen PHP-Sprachdateien unter `lang/{locale}/{domain}.php` auf.
 * - Unterstützt benannte Platzhalter (`{name}`) sowie ICU-Plural-/Select-Muster nativ über
 *   `MessageFormatter` (`ext-intl`).
 * - Wirft bei fehlenden Schlüsseln keine Exception, sondern gibt deterministisch den Schlüssel zurück.
 */
final class Translator
{
    private const ICU_COMPLEX_PATTERN = '/\{[a-zA-Z0-9_]+\s*,\s*(?:plural|select|selectordinal)\b/';

    /**
     * Übersetzt einen Schlüssel in die aktuelle oder angegebene Sprache.
     *
     * @param array<string, string|int|float|bool|null> $params
     */
    public static function trans(string $key, array $params = [], ?string $locale = null): string
    {
        $targetLocale = ($locale !== null && LocaleRegistry::isValidCode($locale))
            ? $locale
            : LocaleContext::current();

        [$domain, $subKey] = self::splitKey($key);
        if ($domain === '' || $subKey === '') {
            return $key;
        }

        $rawValue = null;
        $resolvedLocale = $targetLocale;

        foreach (LocaleRegistry::resolveFallbackChain($targetLocale) as $candidateLocale) {
            $catalog = LocaleRegistry::loadDomain($candidateLocale, $domain);
            $found   = self::lookupValue($catalog, $subKey);
            if ($found !== null) {
                $rawValue       = $found;
                $resolvedLocale = $candidateLocale;
                break;
            }
        }

        if ($rawValue === null) {
            return $key;
        }

        if ($params === []) {
            return $rawValue;
        }

        return self::formatMessage($rawValue, $params, $resolvedLocale);
    }

    public static function has(string $key, ?string $locale = null): bool
    {
        $targetLocale = ($locale !== null && LocaleRegistry::isValidCode($locale))
            ? $locale
            : LocaleContext::current();

        [$domain, $subKey] = self::splitKey($key);
        if ($domain === '' || $subKey === '') {
            return false;
        }

        foreach (LocaleRegistry::resolveFallbackChain($targetLocale) as $candidateLocale) {
            $catalog = LocaleRegistry::loadDomain($candidateLocale, $domain);
            if (self::lookupValue($catalog, $subKey) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Baut eine vollständige, entlang der Fallback-Kette gemergte Domain-Nutzlast zusammen
     * (z. B. für die CSP-konforme Auslieferung von `lang/{locale}/js.php` an das Frontend).
     *
     * @return array<string, mixed>
     */
    public static function resolveDomainPayload(string $domain, ?string $locale = null): array
    {
        if (!LocaleRegistry::isValidDomain($domain)) {
            return [];
        }

        $targetLocale = ($locale !== null && LocaleRegistry::isValidCode($locale))
            ? $locale
            : LocaleContext::current();

        // Fallback-Kette rückwärts anwenden, sodass die Zielsprache die höchste Priorität hat
        $chain = array_reverse(LocaleRegistry::resolveFallbackChain($targetLocale));
        $merged = [];

        foreach ($chain as $candidateLocale) {
            $catalog = LocaleRegistry::loadDomain($candidateLocale, $domain);
            if ($catalog !== []) {
                $merged = self::mergeRecursiveDistinct($merged, $catalog);
            }
        }

        return $merged;
    }

    /**
     * Flacht ein verschachteltes Übersetzungs-Array in Punkt-Schlüssel ab (für CI-Prüfungen & Abdeckungsstatistik).
     *
     * @param array<string, mixed> $catalog
     * @return array<string, string>
     */
    public static function flattenCatalog(array $catalog, string $prefix = ''): array
    {
        $result = [];
        foreach ($catalog as $k => $v) {
            $fullKey = $prefix === '' ? (string) $k : ($prefix . '.' . (string) $k);
            if (is_array($v)) {
                $result += self::flattenCatalog($v, $fullKey);
            } elseif (is_string($v)) {
                $result[$fullKey] = $v;
            }
        }

        return $result;
    }

    public static function resetCache(): void
    {
        LocaleRegistry::resetCache();
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function splitKey(string $key): array
    {
        $dotPos = strpos($key, '.');
        if ($dotPos === false || $dotPos === 0 || $dotPos === strlen($key) - 1) {
            return ['', ''];
        }

        return [substr($key, 0, $dotPos), substr($key, $dotPos + 1)];
    }

    /**
     * @param array<string, mixed> $catalog
     */
    private static function lookupValue(array $catalog, string $subKey): ?string
    {
        if (array_key_exists($subKey, $catalog) && is_string($catalog[$subKey])) {
            return $catalog[$subKey];
        }

        $segments = explode('.', $subKey);
        $current  = $catalog;
        foreach ($segments as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return null;
            }
            $current = $current[$segment];
        }

        return is_string($current) ? $current : null;
    }

    /**
     * @param array<string, string|int|float|bool|null> $params
     */
    private static function formatMessage(string $message, array $params, string $locale): string
    {
        if (preg_match(self::ICU_COMPLEX_PATTERN, $message) === 1) {
            if (class_exists(MessageFormatter::class)) {
                $intlLocale = LocaleContext::manifest($locale)->intlLocale;
                $icuParams  = [];
                foreach ($params as $name => $value) {
                    if (is_bool($value)) {
                        $icuParams[$name] = $value ? 1 : 0;
                    } elseif ($value === null) {
                        $icuParams[$name] = '';
                    } else {
                        $icuParams[$name] = $value;
                    }
                }

                $formatted = MessageFormatter::formatMessage($intlLocale, $message, $icuParams);
                if (is_string($formatted)) {
                    return $formatted;
                }
            }

            // Reiner PHP-Fallback für ICU plural/select, falls ext-intl lokal nicht geladen ist
            $message = self::evaluateIcuFallback($message, $params);
        }

        $replacements = [];
        foreach ($params as $name => $value) {
            $strVal = is_bool($value) ? ($value ? '1' : '0') : (string) ($value ?? '');
            $replacements['{' . $name . '}'] = $strVal;
        }

        return strtr($message, $replacements);
    }

    /**
     * Deterministischer Pure-PHP-Fallback für `{var, plural, ...}` und `{var, select, ...}`.
     *
     * @param array<string, string|int|float|bool|null> $params
     */
    private static function evaluateIcuFallback(string $message, array $params): string
    {
        $offset = 0;
        $length = strlen($message);
        $output = '';

        while ($offset < $length) {
            if (!preg_match('/\{([a-zA-Z0-9_]+)\s*,\s*(plural|select)\s*,/', $message, $m, PREG_OFFSET_CAPTURE, $offset)) {
                $output .= substr($message, $offset);
                break;
            }

            $matchPos = (int) $m[0][1];
            $output  .= substr($message, $offset, $matchPos - $offset);
            $varName  = (string) $m[1][0];
            $mode     = (string) $m[2][0];
            $bodyStart = $matchPos + strlen((string) $m[0][0]);

            // Balancierte äußere Klammer finden
            $depth = 1;
            $pos   = $bodyStart;
            while ($pos < $length && $depth > 0) {
                if ($message[$pos] === '{') {
                    $depth++;
                } elseif ($message[$pos] === '}') {
                    $depth--;
                }
                $pos++;
            }

            if ($depth !== 0) {
                $output .= substr($message, $matchPos);
                break;
            }

            $innerBody = substr($message, $bodyStart, $pos - $bodyStart - 1);
            $cases     = self::parseIcuCases($innerBody);
            $rawVal    = $params[$varName] ?? null;
            $chosen    = '';

            if ($mode === 'plural') {
                $num    = is_numeric($rawVal) ? (float) $rawVal : 0.0;
                $intKey = '=' . (int) $num;
                if (array_key_exists($intKey, $cases)) {
                    $chosen = $cases[$intKey];
                } elseif ($num === 0.0 && array_key_exists('zero', $cases)) {
                    $chosen = $cases['zero'];
                } elseif (abs($num) === 1.0 && array_key_exists('one', $cases)) {
                    $chosen = $cases['one'];
                } elseif (array_key_exists('other', $cases)) {
                    $chosen = $cases['other'];
                }
                $numStr = (floor($num) === $num) ? (string) (int) $num : (string) $num;
                $chosen = str_replace('#', $numStr, $chosen);
            } else {
                $strKey = (string) ($rawVal ?? '');
                $chosen = $cases[$strKey] ?? ($cases['other'] ?? '');
            }

            $output .= $chosen;
            $offset  = $pos;
        }

        return $output;
    }

    /**
     * @return array<string, string>
     */
    private static function parseIcuCases(string $body): array
    {
        $cases  = [];
        $len    = strlen($body);
        $i      = 0;

        while ($i < $len) {
            while ($i < $len && ctype_space($body[$i])) {
                $i++;
            }
            if ($i >= $len) {
                break;
            }

            $keyStart = $i;
            while ($i < $len && !ctype_space($body[$i]) && $body[$i] !== '{') {
                $i++;
            }
            $caseKey = substr($body, $keyStart, $i - $keyStart);

            while ($i < $len && ctype_space($body[$i])) {
                $i++;
            }
            if ($i >= $len || $body[$i] !== '{') {
                break;
            }

            $i++; // skip '{'
            $valStart = $i;
            $depth    = 1;
            while ($i < $len && $depth > 0) {
                if ($body[$i] === '{') {
                    $depth++;
                } elseif ($body[$i] === '}') {
                    $depth--;
                }
                $i++;
            }

            if ($caseKey !== '') {
                $cases[$caseKey] = substr($body, $valStart, $i - $valStart - 1);
            }
        }

        return $cases;
    }

    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    private static function mergeRecursiveDistinct(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            if (is_array($value) && isset($base[$key]) && is_array($base[$key])) {
                $base[$key] = self::mergeRecursiveDistinct($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }
}
