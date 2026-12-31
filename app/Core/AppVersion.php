<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Zentrale Versionsquelle (Single Source of Truth) für ServiceAnker.
 *
 * Liest die kanonische SemVer-Projektversion aus der Datei `VERSION` im Repository-Root,
 * validiert das Format und stellt sie für Anwendung, Systemdiagnose, CLI-Werkzeuge
 * sowie die Dokumentations-Verifikation bereit.
 */
final class AppVersion
{
    /**
     * Offizielle SemVer-2.0.0-Grammatik (ohne führende Nullen bei numerischen Komponenten,
     * strikte Pre-Release-Bezeichner gemäß §9 und optionale Build-Metadaten `+build` gemäß §10).
     */
    public const SEMVER_PATTERN = '(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)(?:-(?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*)(?:\.(?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*))*)?(?:\+[0-9a-zA-Z-]+(?:\.[0-9a-zA-Z-]+)*)?';
    public const SEMVER_REGEX = '/^' . self::SEMVER_PATTERN . '$/';
    public const FALLBACK_VERSION = '0.0.0-dev';

    private static ?string $cachedVersion = null;

    /**
     * Liefert den absoluten Pfad zur zentralen `VERSION`-Datei.
     */
    public static function versionFilePath(?string $rootDir = null): string
    {
        $base = $rootDir !== null ? rtrim($rootDir, "/\\") : dirname(__DIR__, 2);
        return $base . '/VERSION';
    }

    /**
     * Prüft, ob eine Versionszeichenfolge striktem Semantic Versioning 2.0.0
     * (`MAJOR.MINOR.PATCH`, optional `-prerelease` und `+build`) entspricht.
     */
    public static function isValidSemVer(string $version): bool
    {
        return preg_match(self::SEMVER_REGEX, trim($version)) === 1;
    }

    /**
     * Liest und validiert die Versionsnummer aus einer Datei ohne Fallback.
     * Gibt `null` zurück, wenn die Datei fehlt, unlesbar ist oder kein gültiges SemVer enthält.
     */
    public static function readFromFile(?string $filePath = null): ?string
    {
        $path = $filePath ?? self::versionFilePath();
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }

        $raw = file_get_contents($path);
        if (!is_string($raw)) {
            return null;
        }

        // Nur erste nicht-leere Zeile auswerten, um versehentliche Mehrfachzeilen auszuschließen
        $trimmed = trim($raw);
        if ($trimmed === '' || str_contains($trimmed, "\n") || str_contains($trimmed, "\r")) {
            return null;
        }

        return self::isValidSemVer($trimmed) ? $trimmed : null;
    }

    /**
     * Liefert die aktuelle SemVer-Projektversion (z. B. `1.1.0`).
     * Bei fehlender oder beschädigter `VERSION`-Datei wird ein sicherer Fallback geliefert.
     */
    public static function current(?string $rootDir = null): string
    {
        if ($rootDir === null && self::$cachedVersion !== null) {
            return self::$cachedVersion;
        }

        $version = self::readFromFile(self::versionFilePath($rootDir)) ?? self::FALLBACK_VERSION;

        if ($rootDir === null) {
            self::$cachedVersion = $version;
        }

        return $version;
    }

    /**
     * Liefert die aktuelle Projektversion mit führendem `v` (z. B. `v1.1.0`) für UI-Anzeigen.
     */
    public static function prefixed(?string $rootDir = null): string
    {
        return 'v' . self::current($rootDir);
    }

    /**
     * Setzt den statischen In-Memory-Cache zurück (für isolierte Unit-Tests).
     */
    public static function resetCache(): void
    {
        self::$cachedVersion = null;
    }
}
