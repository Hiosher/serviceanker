<?php
declare(strict_types=1);

namespace App\Core;

use App\DTOs\LocaleManifestDto;

/**
 * Zentrale, manifest-basierte Sprachpaket-Registry für ServiceAnker (F-074).
 *
 * Sicherheits- & Architektur-Invarianten:
 * - Zero-Dependency Core: Entdeckt Sprachpakete rein über `lang/{locale}/manifest.php`.
 * - Striktes Regex-Whitelisting (`/^[a-z]{2}(?:-[A-Z]{2})?$/`) und `realpath()`-Containment
 *   verhindern Path-Traversal beim Laden von Sprachdateien und Frontend-Katalogen.
 */
final class LocaleRegistry
{
    public const DEFAULT_FALLBACK_LOCALE = 'de';
    public const LOCALE_CODE_PATTERN     = '/^[a-z]{2}(?:-[A-Z]{2})?$/';
    private const DOMAIN_NAME_PATTERN    = '/^[a-z0-9_]+$/';

    private static ?string $baseDir = null;

    /** @var array<string, LocaleManifestDto>|null */
    private static ?array $manifestCache = null;

    /** @var array<string, array<string, mixed>> */
    private static array $domainCache = [];

    public static function baseDir(): string
    {
        return self::$baseDir ?? (dirname(__DIR__, 2) . '/lang');
    }

    /**
     * Erlaubt das Setzen eines abweichenden Sprachverzeichnisses in Unit-Tests.
     */
    public static function setBaseDir(?string $dir): void
    {
        self::$baseDir = $dir !== null ? rtrim($dir, '/\\') : null;
        self::resetCache();
    }

    public static function resetCache(): void
    {
        self::$manifestCache = null;
        self::$domainCache   = [];
    }

    public static function isValidCode(string $code): bool
    {
        return preg_match(self::LOCALE_CODE_PATTERN, $code) === 1;
    }

    public static function isValidDomain(string $domain): bool
    {
        return preg_match(self::DOMAIN_NAME_PATTERN, $domain) === 1;
    }

    /**
     * Liefert alle gültig installierten Sprachpakete (sortiert: de, en, dann alphabetisch).
     *
     * @return array<string, LocaleManifestDto>
     */
    public static function all(): array
    {
        if (self::$manifestCache !== null) {
            return self::$manifestCache;
        }

        $root = realpath(self::baseDir());
        if ($root === false || !is_dir($root)) {
            self::$manifestCache = [];
            return [];
        }

        $entries = @scandir($root);
        if (!is_array($entries)) {
            self::$manifestCache = [];
            return [];
        }

        $manifests = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || !self::isValidCode($entry)) {
                continue;
            }

            $manifestPath = realpath($root . DIRECTORY_SEPARATOR . $entry . DIRECTORY_SEPARATOR . 'manifest.php');
            if ($manifestPath === false || !str_starts_with($manifestPath, $root . DIRECTORY_SEPARATOR) || !is_file($manifestPath)) {
                continue;
            }

            $raw = require $manifestPath;
            if (!is_array($raw)) {
                continue;
            }

            $code = (string) ($raw['code'] ?? $entry);
            if ($code !== $entry || !self::isValidCode($code)) {
                continue;
            }

            $direction = strtolower((string) ($raw['direction'] ?? 'ltr'));
            if (!in_array($direction, ['ltr', 'rtl'], true)) {
                $direction = 'ltr';
            }

            $fallbackChain = [];
            if (isset($raw['fallback_chain']) && is_array($raw['fallback_chain'])) {
                foreach ($raw['fallback_chain'] as $fb) {
                    $fbCode = (string) $fb;
                    if (self::isValidCode($fbCode) && $fbCode !== $code && !in_array($fbCode, $fallbackChain, true)) {
                        $fallbackChain[] = $fbCode;
                    }
                }
            }

            $manifests[$code] = new LocaleManifestDto(
                code:                  $code,
                nativeName:            trim((string) ($raw['native_name'] ?? $code)),
                englishName:           trim((string) ($raw['english_name'] ?? $code)),
                direction:             $direction,
                intlLocale:            trim((string) ($raw['intl_locale'] ?? ($code === 'de' ? 'de_DE' : 'en_US'))),
                dateFormat:            trim((string) ($raw['date_format'] ?? ($code === 'de' ? 'd.m.Y' : 'Y-m-d'))),
                datetimeFormat:        trim((string) ($raw['datetime_format'] ?? ($code === 'de' ? 'd.m.Y H:i' : 'Y-m-d H:i'))),
                datetimeSecondsFormat: trim((string) ($raw['datetime_seconds_format'] ?? ($code === 'de' ? 'd.m.Y H:i:s' : 'Y-m-d H:i:s'))),
                timeFormat:            trim((string) ($raw['time_format'] ?? 'H:i')),
                fallbackChain:         $fallbackChain,
                strict:                (bool) ($raw['strict'] ?? false),
            );
        }

        // Stabile Priorisierung: de zuerst, en als zweite First-Party-Sprache, danach alphabetisch
        uksort($manifests, static function (string $a, string $b): int {
            $order = ['de' => 0, 'en' => 1];
            $rankA = $order[$a] ?? 100;
            $rankB = $order[$b] ?? 100;
            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }
            return strcmp($a, $b);
        });

        self::$manifestCache = $manifests;
        return $manifests;
    }

    public static function get(string $code): ?LocaleManifestDto
    {
        if (!self::isValidCode($code)) {
            return null;
        }

        return self::all()[$code] ?? null;
    }

    public static function has(string $code): bool
    {
        return self::get($code) !== null;
    }

    /**
     * Erzeugt die deterministische Fallback-Kette für eine Zielsprache (dedupliziert, nur installierte Sprachen).
     *
     * @return list<string>
     */
    public static function resolveFallbackChain(string $code): array
    {
        $installed = self::all();
        $chain     = [];

        if (isset($installed[$code])) {
            $chain[] = $code;
            foreach ($installed[$code]->fallbackChain as $fb) {
                if (isset($installed[$fb]) && !in_array($fb, $chain, true)) {
                    $chain[] = $fb;
                }
            }
        }

        $envFallback = trim((string) Env::get('APP_FALLBACK_LOCALE', self::DEFAULT_FALLBACK_LOCALE));
        if (self::isValidCode($envFallback) && isset($installed[$envFallback]) && !in_array($envFallback, $chain, true)) {
            $chain[] = $envFallback;
        }

        if (isset($installed[self::DEFAULT_FALLBACK_LOCALE]) && !in_array(self::DEFAULT_FALLBACK_LOCALE, $chain, true)) {
            $chain[] = self::DEFAULT_FALLBACK_LOCALE;
        }

        return $chain;
    }

    /**
     * Listet alle Domain-Dateien (ohne `manifest.php`) eines Sprachpakets auf.
     *
     * @return list<string>
     */
    public static function listDomains(string $code): array
    {
        if (!self::isValidCode($code)) {
            return [];
        }

        $root = realpath(self::baseDir());
        if ($root === false) {
            return [];
        }

        $localeDir = realpath($root . DIRECTORY_SEPARATOR . $code);
        if ($localeDir === false || !str_starts_with($localeDir, $root . DIRECTORY_SEPARATOR) || !is_dir($localeDir)) {
            return [];
        }

        $files = @scandir($localeDir);
        if (!is_array($files)) {
            return [];
        }

        $domains = [];
        foreach ($files as $file) {
            if (!str_ends_with($file, '.php') || $file === 'manifest.php') {
                continue;
            }
            $domain = substr($file, 0, -4);
            if (self::isValidDomain($domain)) {
                $domains[] = $domain;
            }
        }

        sort($domains);
        return $domains;
    }

    /**
     * Lädt eine einzelne Domain-Datei eines Sprachpakets (lazy + In-Memory-Cache).
     *
     * @return array<string, mixed>
     */
    public static function loadDomain(string $code, string $domain): array
    {
        if (!self::isValidCode($code) || !self::isValidDomain($domain)) {
            return [];
        }

        $cacheKey = $code . ':' . $domain;
        if (array_key_exists($cacheKey, self::$domainCache)) {
            return self::$domainCache[$cacheKey];
        }

        $root = realpath(self::baseDir());
        if ($root === false) {
            self::$domainCache[$cacheKey] = [];
            return [];
        }

        $filePath = realpath($root . DIRECTORY_SEPARATOR . $code . DIRECTORY_SEPARATOR . $domain . '.php');
        if ($filePath === false || !str_starts_with($filePath, $root . DIRECTORY_SEPARATOR) || !is_file($filePath)) {
            self::$domainCache[$cacheKey] = [];
            return [];
        }

        $data = require $filePath;
        self::$domainCache[$cacheKey] = is_array($data) ? $data : [];
        return self::$domainCache[$cacheKey];
    }

    /**
     * Berechnet einen deterministischen Cache-Busting-Versionswert für `/i18n/{locale}.js?v=...`.
     */
    public static function jsCatalogVersion(string $code): string
    {
        $root = realpath(self::baseDir());
        if ($root === false) {
            return '1';
        }

        $maxMtime = 1;
        $sigParts = [];
        foreach (self::resolveFallbackChain($code) as $loc) {
            $path = realpath($root . DIRECTORY_SEPARATOR . $loc . DIRECTORY_SEPARATOR . 'js.php');
            if ($path !== false && str_starts_with($path, $root . DIRECTORY_SEPARATOR) && is_file($path)) {
                $mtime = (int) (@filemtime($path) ?: 0);
                $size  = (int) (@filesize($path) ?: 0);
                if ($mtime > $maxMtime) {
                    $maxMtime = $mtime;
                }
                $sigParts[] = $loc . ':' . $mtime . ':' . $size;
            }
        }

        if ($sigParts === []) {
            return (string) $maxMtime;
        }

        return substr(hash('sha256', implode('|', $sigParts)), 0, 12);
    }

    /**
     * Liefert ein Fallback-Manifest, falls im Test- oder Notfallkontext noch keine Manifeste vorliegen.
     */
    public static function defaultFallbackManifest(string $code = self::DEFAULT_FALLBACK_LOCALE): LocaleManifestDto
    {
        if ($code === 'en') {
            return new LocaleManifestDto(
                code:                  'en',
                nativeName:            'English',
                englishName:           'English',
                direction:             'ltr',
                intlLocale:            'en_US',
                dateFormat:            'Y-m-d',
                datetimeFormat:        'Y-m-d H:i',
                datetimeSecondsFormat: 'Y-m-d H:i:s',
                timeFormat:            'H:i',
                fallbackChain:         ['de'],
                strict:                true,
            );
        }

        return new LocaleManifestDto(
            code:                  'de',
            nativeName:            'Deutsch',
            englishName:           'German',
            direction:             'ltr',
            intlLocale:            'de_DE',
            dateFormat:            'd.m.Y',
            datetimeFormat:        'd.m.Y H:i',
            datetimeSecondsFormat: 'd.m.Y H:i:s',
            timeFormat:            'H:i',
            fallbackChain:         [],
            strict:                true,
        );
    }
}
