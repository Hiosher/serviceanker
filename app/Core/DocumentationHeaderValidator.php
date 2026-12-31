<?php
declare(strict_types=1);

namespace App\Core;

use App\Services\DocumentationLocaleService;

/**
 * Einheitlicher Standard & Validator für Dokumentations-Kopfbereiche und Projektversionierung.
 *
 * Definiert die verwaltete Dokumentenliste (DE & EN Handbücher, technische Referenzen sowie
 * lebende DE-Richtlinien/Roadmap – ausgenommen FolderTree.md, specifications_v3.md und features/*.md),
 * prüft das strikte 4-Zeilen-Metadaten-Schema, validiert Querverweise in `Verwandte Dokumente` /
 * `Related Documents` und synchronisiert Versionszeilen mit der zentralen `VERSION`-Datei.
 */
final class DocumentationHeaderValidator
{
    /** @var list<string> */
    public const DE_LABELS = [
        'Version',
        'Zielgruppe',
        'Gültigkeitsbereich',
        'Verwandte Dokumente',
    ];

    /** @var list<string> */
    public const EN_LABELS = [
        'Version',
        'Target Audience',
        'Scope',
        'Related Documents',
    ];

    /**
     * Kanonische Keep-a-Changelog-Kategorien (H3-Überschriften) für `CHANGELOG.md`.
     *
     * @var list<string>
     */
    public const ALLOWED_CHANGELOG_CATEGORIES = [
        'Hinzugefügt',
        'Geändert',
        'Veraltet',
        'Entfernt',
        'Behoben',
        'Gehärtet',
        'Sicherheit',
    ];

    /**
     * Lebende DE-Richtlinien- und Projekt-Dokumente, die zusätzlich zu den DE/EN-Handbüchern
     * den einheitlichen 4-Zeilen-Kopfbereich samt Projektversion tragen.
     *
     * @var list<string>
     */
    public const EXTRA_DE_MANAGED_DOCS = [
        'ai_guidelines.md',
        'architecture_decisions.md',
        'gui_guidelines.md',
        'roadmap.md',
    ];

    /**
     * Liefert die vollständige, deterministische Liste aller verwalteten Dokumente (relativ zum Repo-Root).
     *
     * @return list<array{relativePath: string, locale: 'de'|'en'}>
     */
    public static function managedDocuments(): array
    {
        $canonicalPaths = DocumentationLocaleService::getExpectedTranslatedPaths()['all'];

        $docs = [];
        foreach ($canonicalPaths as $canonical) {
            $docs[] = [
                'relativePath' => 'docs/' . $canonical,
                'locale'       => 'de',
            ];
        }
        foreach (self::EXTRA_DE_MANAGED_DOCS as $extra) {
            $docs[] = [
                'relativePath' => 'docs/' . $extra,
                'locale'       => 'de',
            ];
        }
        foreach ($canonicalPaths as $canonical) {
            $docs[] = [
                'relativePath' => 'docs/en/' . $canonical,
                'locale'       => 'en',
            ];
        }

        return $docs;
    }

    /**
     * Extrahiert die oberste veröffentlichte SemVer-2.0.0-Release-Überschrift (`## [X.Y.Z]`)
     * aus `CHANGELOG.md` und ignoriert `## [Unreleased]` sowie Codeblöcke.
     */
    public static function extractLatestChangelogVersion(string $changelogContent): ?string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $changelogContent);
        $inCodeFence = false;
        $pattern = '/^##\s+\[(' . AppVersion::SEMVER_PATTERN . ')\](?:\s|$)/';

        foreach (explode("\n", $normalized) as $line) {
            if (preg_match('/^[ ]{0,3}```/', $line) === 1) {
                $inCodeFence = !$inCodeFence;
                continue;
            }
            if ($inCodeFence) {
                continue;
            }
            if (preg_match($pattern, $line, $matches) === 1) {
                return $matches[1];
            }
        }

        return null;
    }

    /**
     * Prüft, ob `CHANGELOG.md` den dauerhaften Abschnitt `## [Unreleased]` für laufende Änderungen enthält.
     */
    public static function hasUnreleasedChangelogSection(string $changelogContent): bool
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $changelogContent);
        return preg_match('/^##\s+\[Unreleased\]\s*$/m', $normalized) === 1;
    }

    /**
     * Validiert `CHANGELOG.md` strikt nach Semantic Versioning 2.0.0 und Keep a Changelog:
     * - dauerhaftes `## [Unreleased]` vor allen veröffentlichten Releases
     * - gültige SemVer-2.0.0-Release-Überschriften mit ISO-Datum in absteigender Reihenfolge
     * - Übereinstimmung des obersten Releases mit `VERSION`
     * - ausschließlich kanonische Keep-a-Changelog-Kategorien (`### ...`)
     * - vollständige und konsistente HTTPS-Vergleichslinks (`[Unreleased]`, `[X.Y.Z]`)
     *
     * @return list<string> Liste gefundener Verstöße (leer = konform)
     */
    public static function validateChangelog(string $changelogContent, string $expectedVersion): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $changelogContent);
        $lines = explode("\n", $normalized);
        $violations = [];

        $inCodeFence = false;
        $inVersionSection = false;
        $currentSectionLabel = '';
        $unreleasedCount = 0;
        /** @var list<string> */
        $releasedVersions = [];
        /** @var array<string, bool> */
        $seenVersions = [];
        /** @var array<string, array{url: string, line: int}> */
        $refLinks = [];

        foreach ($lines as $idx => $line) {
            $lineNo = $idx + 1;

            if (preg_match('/^[ ]{0,3}```/', $line) === 1) {
                $inCodeFence = !$inCodeFence;
                continue;
            }
            if ($inCodeFence) {
                continue;
            }

            if (preg_match('/^##\s+(.+)$/', $line, $m) === 1) {
                $heading = trim($m[1]);

                if ($heading === '[Unreleased]') {
                    $unreleasedCount++;
                    $inVersionSection = true;
                    $currentSectionLabel = 'Unreleased';
                    if ($unreleasedCount > 1) {
                        $violations[] = "CHANGELOG.md: Zeile {$lineNo}: Doppelter Abschnitt `## [Unreleased]`";
                    }
                    if ($releasedVersions !== []) {
                        $violations[] = "CHANGELOG.md: Zeile {$lineNo}: `## [Unreleased]` muss vor allen veröffentlichten Releases stehen";
                    }
                    continue;
                }

                if (preg_match('/^\[([^\]]+)\](.*)$/', $heading, $vm) === 1) {
                    $verCandidate = trim($vm[1]);
                    $rest = trim($vm[2]);
                    $inVersionSection = true;
                    $currentSectionLabel = $verCandidate;

                    if (!AppVersion::isValidSemVer($verCandidate)) {
                        $violations[] = "CHANGELOG.md: Zeile {$lineNo}: Ungültige SemVer-2.0.0-Version `[{$verCandidate}]` in Release-Überschrift";
                        continue;
                    }

                    if (isset($seenVersions[$verCandidate])) {
                        $violations[] = "CHANGELOG.md: Zeile {$lineNo}: Doppelte Release-Überschrift `## [{$verCandidate}]`";
                    } else {
                        $seenVersions[$verCandidate] = true;
                        $releasedVersions[] = $verCandidate;
                    }

                    if (preg_match('/^[–-]\s*(\d{4})-(\d{2})-(\d{2})$/u', $rest, $dm) !== 1
                        || !checkdate((int) $dm[2], (int) $dm[3], (int) $dm[1])
                    ) {
                        $violations[] = "CHANGELOG.md: Zeile {$lineNo}: Release `## [{$verCandidate}]` benötigt ein gültiges ISO-Datum (`– YYYY-MM-DD`)";
                    }
                    continue;
                }

                $violations[] = "CHANGELOG.md: Zeile {$lineNo}: Ungültige H2-Überschrift `## {$heading}` (erwartet `## [Unreleased]` oder `## [X.Y.Z] – YYYY-MM-DD`)";
                $inVersionSection = false;
                continue;
            }

            if ($inVersionSection && preg_match('/^###\s+(.+)$/', $line, $cm) === 1) {
                $category = trim($cm[1]);
                if (!in_array($category, self::ALLOWED_CHANGELOG_CATEGORIES, true)) {
                    $violations[] = "CHANGELOG.md: Zeile {$lineNo} (in `[{$currentSectionLabel}]`): Unzulässige Kategorie `### {$category}` (erlaubt: "
                        . implode(', ', self::ALLOWED_CHANGELOG_CATEGORIES) . ')';
                }
                continue;
            }

            if (preg_match('/^[ ]{0,3}\[([^\[\]\n]+)\]:[ \t]+(\S.*)$/', $line, $lm) === 1) {
                $label = trim($lm[1]);
                $url = trim($lm[2]);
                if (isset($refLinks[$label])) {
                    $violations[] = "CHANGELOG.md: Zeile {$lineNo}: Doppelte Vergleichslink-Definition `[{$label}]:`";
                } else {
                    $refLinks[$label] = ['url' => $url, 'line' => $lineNo];
                }
            }
        }

        if ($unreleasedCount === 0) {
            $violations[] = 'CHANGELOG.md: Fehlender dauerhafter Abschnitt `## [Unreleased]` (Keep a Changelog)';
        }

        if ($releasedVersions === []) {
            $violations[] = 'CHANGELOG.md: Keine gültige SemVer-2.0.0-Release-Überschrift `## [X.Y.Z] – YYYY-MM-DD` gefunden';
            return $violations;
        }

        $latestVersion = $releasedVersions[0];
        if ($latestVersion !== $expectedVersion) {
            $violations[] = "CHANGELOG.md: Oberstes Release (`{$latestVersion}`) stimmt nicht mit `VERSION` (`{$expectedVersion}`) überein";
        }

        // Strikte absteigende Versionsreihenfolge prüfen (Build-Metadaten gemäß SemVer §10 ignorieren)
        $releaseCount = count($releasedVersions);
        for ($i = 0; $i < $releaseCount - 1; $i++) {
            $newer = preg_replace('/\+.*$/', '', $releasedVersions[$i]) ?? $releasedVersions[$i];
            $older = preg_replace('/\+.*$/', '', $releasedVersions[$i + 1]) ?? $releasedVersions[$i + 1];
            if (version_compare($newer, $older, '<=')) {
                $violations[] = "CHANGELOG.md: Release-Reihenfolge nicht streng absteigend (`{$releasedVersions[$i]}` vor `{$releasedVersions[$i + 1]}`)";
            }
        }

        // Keep-a-Changelog-Vergleichslinks am Dateiende validieren
        $expectedLinkLabels = ['Unreleased' => true];
        if (!isset($refLinks['Unreleased'])) {
            $violations[] = "CHANGELOG.md: Fehlender Vergleichslink `[Unreleased]: https://.../compare/v{$latestVersion}...HEAD`";
        } else {
            $unreleasedUrl = $refLinks['Unreleased']['url'];
            $expectedPattern = '#^https://[^\s]+/compare/v' . preg_quote($latestVersion, '#') . '\.\.\.HEAD$#';
            if (preg_match($expectedPattern, $unreleasedUrl) !== 1) {
                $violations[] = "CHANGELOG.md: Ungültiger Vergleichslink `[Unreleased]` (erwartet `https://.../compare/v{$latestVersion}...HEAD`, gefunden `{$unreleasedUrl}`)";
            }
        }

        for ($i = 0; $i < $releaseCount; $i++) {
            $ver = $releasedVersions[$i];
            $expectedLinkLabels[$ver] = true;

            if (!isset($refLinks[$ver])) {
                if (isset($releasedVersions[$i + 1])) {
                    $prev = $releasedVersions[$i + 1];
                    $violations[] = "CHANGELOG.md: Fehlender Vergleichslink `[{$ver}]: https://.../compare/v{$prev}...v{$ver}`";
                } else {
                    $violations[] = "CHANGELOG.md: Fehlender Release-Link `[{$ver}]: https://.../releases/tag/v{$ver}`";
                }
                continue;
            }

            $url = $refLinks[$ver]['url'];
            if (isset($releasedVersions[$i + 1])) {
                $prev = $releasedVersions[$i + 1];
                $pattern = '#^https://[^\s]+/compare/v' . preg_quote($prev, '#') . '\.\.\.v' . preg_quote($ver, '#') . '$#';
                if (preg_match($pattern, $url) !== 1) {
                    $violations[] = "CHANGELOG.md: Ungültiger Vergleichslink `[{$ver}]` (erwartet `https://.../compare/v{$prev}...v{$ver}`, gefunden `{$url}`)";
                }
            } else {
                $pattern = '#^https://[^\s]+/(?:releases/tag|tree)/v' . preg_quote($ver, '#') . '$#';
                if (preg_match($pattern, $url) !== 1) {
                    $violations[] = "CHANGELOG.md: Ungültiger Release-Link `[{$ver}]` (erwartet `https://.../releases/tag/v{$ver}`, gefunden `{$url}`)";
                }
            }
        }

        foreach ($refLinks as $label => $info) {
            if (!isset($expectedLinkLabels[$label])) {
                $violations[] = "CHANGELOG.md: Zeile {$info['line']}: Verwaister Vergleichslink `[{$label}]:` ohne zugehörige Release-Überschrift";
            }
        }

        return $violations;
    }

    /**
     * Validiert das vollständige 4-Zeilen-Kopfbereich-Schema, die Versionsübereinstimmung
     * und sämtliche relativen Markdown-Querverweise eines verwalteten Dokuments.
     *
     * @return list<string> Liste gefundener Verstöße (leer = konform)
     */
    public static function validateDocument(
        string $rootDir,
        string $relativePath,
        string $locale,
        string $expectedVersion
    ): array {
        $absPath = rtrim($rootDir, "/\\") . '/' . ltrim($relativePath, "/\\");
        if (!is_file($absPath) || !is_readable($absPath)) {
            return ["{$relativePath}: Datei fehlt oder ist nicht lesbar"];
        }

        $raw = file_get_contents($absPath);
        if (!is_string($raw) || trim($raw) === '') {
            return ["{$relativePath}: Datei ist leer"];
        }

        $normalized = str_replace(["\r\n", "\r"], "\n", $raw);
        $lines = explode("\n", $normalized);
        $expectedLabels = $locale === 'en' ? self::EN_LABELS : self::DE_LABELS;
        $violations = [];

        if (count($lines) < 8) {
            return ["{$relativePath}: Zu kurz für einheitlichen Kopfbereich (mind. H1, Leerzeile, 4 Metadaten-Zeilen, Leerzeile, ---)"];
        }

        // Zeile 1: H1-Überschrift
        if (!str_starts_with($lines[0], '# ') || trim(substr($lines[0], 2)) === '') {
            $violations[] = "{$relativePath}: Zeile 1 muss eine H1-Überschrift (`# ...`) sein";
        }

        // Zeile 2: Leerzeile
        if (trim($lines[1]) !== '') {
            $violations[] = "{$relativePath}: Zeile 2 muss eine Leerzeile zwischen H1 und Kopfbereich sein";
        }

        // Zeilen 3-6: Strikt 4 einheitliche Metadaten-Zeilen im Blockquote
        $parsedFields = [];
        for ($i = 0; $i < 4; $i++) {
            $lineNo = $i + 3;
            $line = $lines[$i + 2];
            $expectedLabel = $expectedLabels[$i];

            if (preg_match('/^> \*\*([^:*]+):\*\*\s*(.+)$/', $line, $m) !== 1) {
                $violations[] = "{$relativePath}: Zeile {$lineNo} entspricht nicht dem Schema `> **{$expectedLabel}:** ...`";
                continue;
            }

            $actualLabel = trim($m[1]);
            $value = trim($m[2]);

            if ($actualLabel !== $expectedLabel) {
                $violations[] = "{$relativePath}: Zeile {$lineNo} erwartet Feld `{$expectedLabel}:`, gefunden `{$actualLabel}:`";
            }

            if ($value === '') {
                $violations[] = "{$relativePath}: Zeile {$lineNo} (`{$expectedLabel}:`) darf nicht leer sein";
            }

            $parsedFields[$expectedLabel] = $value;
        }

        // Zeile 7 & 8: Abschluss des 4-Zeilen-Blocks durch Leerzeile + Trennlinie (keine 5. Header-Zeile!)
        if (str_starts_with(ltrim($lines[6]), '>')) {
            $violations[] = "{$relativePath}: Zeile 7 enthält eine zusätzliche Blockquote-Zeile (strikt 4 Metadaten-Zeilen erlaubt)";
        } elseif (trim($lines[6]) !== '') {
            $violations[] = "{$relativePath}: Zeile 7 muss eine Leerzeile nach dem 4-Zeilen-Kopfbereich sein";
        }

        if (trim($lines[7]) !== '---') {
            $violations[] = "{$relativePath}: Zeile 8 muss die Trennlinie `---` nach dem Kopfbereich sein";
        }

        // Versionsabgleich mit zentraler VERSION-Datei
        if (isset($parsedFields['Version']) && $parsedFields['Version'] !== $expectedVersion) {
            $violations[] = "{$relativePath}: Version `{$parsedFields['Version']}` weicht von VERSION (`{$expectedVersion}`) ab";
        }

        // Querverweise in `Verwandte Dokumente` / `Related Documents` prüfen
        $relatedLabel = $expectedLabels[3];
        if (isset($parsedFields[$relatedLabel]) && $parsedFields[$relatedLabel] !== '') {
            $relatedViolations = self::validateRelatedDocumentsField(
                $rootDir,
                $relativePath,
                $locale,
                $parsedFields[$relatedLabel]
            );
            foreach ($relatedViolations as $rv) {
                $violations[] = $rv;
            }
        }

        return $violations;
    }

    /**
     * Synchronisiert die Versionszeile (Zeile 3: `> **Version:** ...`) eines konformen Dokuments.
     * Gibt den aktualisierten Dateiinhalt zurück oder `null`, falls die Versionszeile nicht erkannt wird.
     */
    public static function syncDocumentVersion(string $content, string $newVersion): ?string
    {
        $eol = str_contains($content, "\r\n") ? "\r\n" : "\n";
        $normalized = str_replace(["\r\n", "\r"], "\n", $content);
        $lines = explode("\n", $normalized);

        if (count($lines) < 6) {
            return null;
        }

        if (preg_match('/^> \*\*Version:\*\*\s*.+$/', $lines[2]) !== 1) {
            return null;
        }

        $lines[2] = '> **Version:** ' . $newVersion . '  ';
        return implode($eol, $lines);
    }

    /**
     * Validiert alle Markdown-Links im Feld `Verwandte Dokumente` / `Related Documents`.
     *
     * @return list<string>
     */
    private static function validateRelatedDocumentsField(
        string $rootDir,
        string $relativePath,
        string $locale,
        string $fieldValue
    ): array {
        $violations = [];

        // Einträge müssen mit ` · ` getrennt sein (kein `|` als Trennzeichen)
        if (str_contains($fieldValue, ' | ')) {
            $violations[] = "{$relativePath}: Trennzeichen in `Verwandte Dokumente` muss ` · ` statt ` | ` sein";
        }

        $parts = explode(' · ', $fieldValue);
        $linkCount = 0;

        foreach ($parts as $part) {
            $part = trim($part);
            if (preg_match('/^\[([^\]]+)\]\(([^)\s]+)\)$/', $part, $m) !== 1) {
                $violations[] = "{$relativePath}: Ungültiger Eintrag in `Verwandte Dokumente`: `{$part}` (erwartet `[Titel](relativer/pfad.md)`)";
                continue;
            }

            $linkCount++;
            $label = trim($m[1]);
            $target = trim($m[2]);

            if (str_starts_with($label, '`') && str_ends_with($label, '`')) {
                $violations[] = "{$relativePath}: Link-Titel `{$label}` darf nicht in Code-Backticks eingeschlossen sein";
            }

            if (preg_match('#^(?:https?://|mailto:|/)#i', $target) === 1) {
                $violations[] = "{$relativePath}: Link-Ziel `{$target}` muss ein relativer Dokumentpfad sein";
                continue;
            }

            $pathPart = explode('#', $target, 2)[0];
            if (!str_ends_with(strtolower($pathPart), '.md')) {
                $violations[] = "{$relativePath}: Link-Ziel `{$target}` muss auf eine Markdown-Datei (`.md`) verweisen";
                continue;
            }

            $resolvedRel = self::resolveRelativePosixPath(dirname($relativePath), $pathPart);
            if ($resolvedRel === null) {
                $violations[] = "{$relativePath}: Relatives Link-Ziel `{$target}` verlässt das Repository";
                continue;
            }

            if ($locale === 'en' && !str_starts_with($resolvedRel, 'docs/en/')) {
                $violations[] = "{$relativePath}: Englisches Dokument verweist auf nicht-englisches Ziel `{$resolvedRel}`";
                continue;
            }

            $absTarget = rtrim($rootDir, "/\\") . '/' . $resolvedRel;
            if (!is_file($absTarget)) {
                $violations[] = "{$relativePath}: Verlinktes Zieldokument existiert nicht: `{$resolvedRel}` (aus `{$target}`)";
            }
        }

        if ($linkCount === 0) {
            $violations[] = "{$relativePath}: `Verwandte Dokumente` muss mindestens einen Markdown-Querverweis enthalten";
        }

        return $violations;
    }

    /**
     * Löst einen relativen POSIX-Pfad ohne Dateisystem-Tricks (kein Path-Traversal außerhalb Repo-Root) auf.
     */
    private static function resolveRelativePosixPath(string $baseDir, string $relativeTarget): ?string
    {
        $combined = str_replace('\\', '/', $baseDir . '/' . $relativeTarget);
        $segments = explode('/', $combined);
        $stack = [];

        foreach ($segments as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                if ($stack === []) {
                    return null;
                }
                array_pop($stack);
                continue;
            }
            $stack[] = $seg;
        }

        return $stack === [] ? null : implode('/', $stack);
    }
}
