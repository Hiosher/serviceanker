<?php
declare(strict_types=1);

namespace App\Core;

use App\DTOs\LocaleManifestDto;

/**
 * Hält den aktiven Sprachkontext des aktuellen Requests bzw. CLI-Kontexts (F-074).
 *
 * Architektur-Invariante:
 * - `runWithLocale()` erlaubt isoliertes Rendern in einer Zielsprache (z. B. E-Mail-Versand
 *   in Empfängersprache oder automatische PDF-Dossiers in Instanzsprache), ohne die aktive
 *   Benutzersprache im laufenden HTTP-Request zu verändern.
 */
final class LocaleContext
{
    private static ?string $currentLocale = null;

    public static function current(): string
    {
        if (self::$currentLocale !== null) {
            return self::$currentLocale;
        }

        $envLocale = trim((string) Env::get('APP_LOCALE', LocaleRegistry::DEFAULT_FALLBACK_LOCALE));
        if (LocaleRegistry::isValidCode($envLocale) && LocaleRegistry::has($envLocale)) {
            return $envLocale;
        }

        return LocaleRegistry::DEFAULT_FALLBACK_LOCALE;
    }

    public static function set(string $locale): void
    {
        if (LocaleRegistry::isValidCode($locale) && LocaleRegistry::has($locale)) {
            self::$currentLocale = $locale;
            return;
        }

        self::$currentLocale = LocaleRegistry::DEFAULT_FALLBACK_LOCALE;
    }

    public static function reset(): void
    {
        self::$currentLocale = null;
    }

    public static function manifest(?string $locale = null): LocaleManifestDto
    {
        $code = ($locale !== null && LocaleRegistry::isValidCode($locale))
            ? $locale
            : self::current();

        return LocaleRegistry::get($code) ?? LocaleRegistry::defaultFallbackManifest($code);
    }

    public static function direction(?string $locale = null): string
    {
        return self::manifest($locale)->direction;
    }

    /**
     * Führt einen Callback temporär in einer definierten Sprache aus und stellt den
     * vorherigen Kontext garantiert wieder her (try/finally).
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function runWithLocale(string $locale, callable $callback): mixed
    {
        $previous = self::$currentLocale;
        self::set($locale);

        try {
            return $callback();
        } finally {
            self::$currentLocale = $previous;
        }
    }
}
