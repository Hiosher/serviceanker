<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\DTOs\Documentation\ResolvedDocumentationFileDto;
use App\Enums\SystemModule;

/**
 * Domänen-Service für die mehrsprachige Auflösung von In-App-Dokumentationsdateien (`docs/{locale}/`, F-075).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Deterministische Auflösungskette entlang `LocaleRegistry::resolveFallbackChain($locale)`:
 *   1. `docs/{requestedLocale}/{canonicalPath}` (für alle Sprachen ungleich `de`)
 *   2. Weitere Einträge der `fallback_chain` (z. B. `fr` -> `docs/en/{canonicalPath}`)
 *   3. Deutsche Referenzfassung `docs/{canonicalPath}` (`de`)
 * - Strikte Path-Traversal-Abwehr: Null-Bytes, `..`-Segmente, ungültige Sprachcodes und
 *   Dateien außerhalb von `realpath(BASE_PATH . '/docs')` oder ohne `.md`-Endung werden fail-closed abgewiesen.
 * - Weitet niemals die rollenbasierte Dokumentations-Whitelist aus (`DocumentationVisibilityService` prüft stets
 *   gegen den sprachunabhängigen kanonischen Pfad).
 */
final readonly class DocumentationLocaleService
{
    /**
     * Explizite Allowlist zulässiger Projekt-Root-Dokumente außerhalb von `docs/`.
     * Alle anderen Dateien im Projekt-Root (z. B. `README.md`, `.env`) bleiben fail-closed gesperrt.
     *
     * @var list<string>
     */
    public const ROOT_ALLOWED_DOCS = [
        'CHANGELOG.md',
    ];

    private string $docsBaseDir;

    public function __construct(?string $docsBaseDir = null)
    {
        $this->docsBaseDir = $docsBaseDir ?? dirname(__DIR__, 2) . '/docs';
    }

    /**
     * Prüft, ob ein kanonischer Dokumentpfad zu den explizit freigegebenen Projekt-Root-Dokumenten gehört.
     */
    public static function isRootDocument(string $canonicalPath): bool
    {
        return in_array(ltrim($canonicalPath, '/'), self::ROOT_ALLOWED_DOCS, true);
    }

    /**
     * Bereinigt einen angeforderten Dokumentpfad zu einem kanonischen, sprachunabhängigen Pfad.
     * Entfernt optionale `docs/`- oder bekannte Sprachpräfixe (z. B. `en/`), ohne Path-Traversal zuzulassen.
     */
    public function normalizeCanonicalPath(string $rawPath): ?string
    {
        if (str_contains($rawPath, "\0")) {
            return null;
        }

        $normalized = str_replace('\\', '/', trim($rawPath));
        $normalized = ltrim($normalized, '/');
        if ($normalized === '') {
            return null;
        }

        if (str_starts_with($normalized, 'docs/')) {
            $normalized = substr($normalized, 5);
        }

        // Eventuelles Sprachverzeichnis am Anfang entfernen (z. B. "en/USER_MANUAL.md" -> "USER_MANUAL.md"),
        // damit Whitelist-Prüfungen und ?doc=-Links stets kanonisch bleiben.
        if (preg_match('#^([a-z]{2}(?:-[A-Z]{2})?)/(.+)$#', $normalized, $m) === 1) {
            if (LocaleRegistry::isValidCode($m[1]) && $m[1] !== LocaleRegistry::DEFAULT_FALLBACK_LOCALE) {
                $normalized = $m[2];
            }
        }

        $segments = explode('/', $normalized);
        $cleanSegments = [];
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                return null;
            }
            $cleanSegments[] = $segment;
        }

        if ($cleanSegments === []) {
            return null;
        }

        $canonical = implode('/', $cleanSegments);
        if (!str_ends_with(strtolower($canonical), '.md')) {
            return null;
        }

        return $canonical;
    }

    /**
     * Löst einen kanonischen Dokumentpfad entlang der konfigurierten Fallback-Kette der Zielsprache auf.
     */
    public function resolveFile(string $canonicalPath, ?string $requestedLocale = null): ?ResolvedDocumentationFileDto
    {
        $cleanCanonical = $this->normalizeCanonicalPath($canonicalPath);
        if ($cleanCanonical === null) {
            return null;
        }

        $realDocsDir = realpath($this->docsBaseDir);
        if ($realDocsDir === false || !is_dir($realDocsDir)) {
            return null;
        }

        $targetLocale = $requestedLocale !== null ? trim($requestedLocale) : LocaleContext::current();
        if (!LocaleRegistry::isValidCode($targetLocale)) {
            $targetLocale = LocaleRegistry::DEFAULT_FALLBACK_LOCALE;
        }

        // Explizit freigegebene Projekt-Root-Dokumente (z. B. CHANGELOG.md) strikt ohne Symlink-Ausbruch auflösen
        if (self::isRootDocument($cleanCanonical)) {
            $realProjectRoot = realpath(dirname($realDocsDir));
            if ($realProjectRoot === false || !is_dir($realProjectRoot)) {
                return null;
            }

            $candidatePath = $realProjectRoot . DIRECTORY_SEPARATOR . $cleanCanonical;
            $realCandidate = realpath($candidatePath);
            if (
                $realCandidate !== false
                && is_file($realCandidate)
                && dirname($realCandidate) === $realProjectRoot
                && basename($realCandidate) === $cleanCanonical
            ) {
                $defaultLocale = LocaleRegistry::DEFAULT_FALLBACK_LOCALE;
                return new ResolvedDocumentationFileDto(
                    canonicalPath:    $cleanCanonical,
                    absoluteFilePath: $realCandidate,
                    requestedLocale:  $targetLocale,
                    resolvedLocale:   $defaultLocale,
                    isFallback:       $targetLocale !== $defaultLocale,
                    isRootDocument:   true,
                );
            }

            return null;
        }

        $chain = LocaleRegistry::resolveFallbackChain($targetLocale);
        if ($chain === []) {
            $chain = [LocaleRegistry::DEFAULT_FALLBACK_LOCALE];
        }

        $docsPrefix = $realDocsDir . DIRECTORY_SEPARATOR;

        foreach ($chain as $candidateLocale) {
            if (!LocaleRegistry::isValidCode($candidateLocale)) {
                continue;
            }

            $candidatePath = $candidateLocale === LocaleRegistry::DEFAULT_FALLBACK_LOCALE
                ? $realDocsDir . DIRECTORY_SEPARATOR . $cleanCanonical
                : $realDocsDir . DIRECTORY_SEPARATOR . $candidateLocale . DIRECTORY_SEPARATOR . $cleanCanonical;

            $realCandidate = realpath($candidatePath);
            if (
                $realCandidate !== false
                && is_file($realCandidate)
                && str_starts_with($realCandidate, $docsPrefix)
                && str_ends_with(strtolower($realCandidate), '.md')
            ) {
                return new ResolvedDocumentationFileDto(
                    canonicalPath:    $cleanCanonical,
                    absoluteFilePath: $realCandidate,
                    requestedLocale:  $targetLocale,
                    resolvedLocale:   $candidateLocale,
                    isFallback:       $candidateLocale !== $targetLocale,
                );
            }
        }

        return null;
    }

    /**
     * Löst ein Dokument auf oder fällt auf das gegebene Standarddokument zurück.
     */
    public function resolveFileOrDefault(
        string $requestedDoc,
        string $defaultDoc,
        ?string $requestedLocale = null,
    ): ?ResolvedDocumentationFileDto {
        $resolved = $this->resolveFile($requestedDoc, $requestedLocale);
        if ($resolved !== null) {
            return $resolved;
        }

        return $this->resolveFile($defaultDoc, $requestedLocale);
    }

    /**
     * Extrahiert den H1-Titel aus einer aufgelösten Markdown-Datei (ohne `ServiceAnker – `-Präfix
     * und ohne rohe Markdown-Inline-Code-Backticks).
     */
    public function extractTitle(string $absoluteFilePath, string $fallbackName = ''): string
    {
        $content = (string) @file_get_contents($absoluteFilePath);
        if (preg_match('/^#\s+(.+)$/m', $content, $m) === 1) {
            $title = trim(str_replace('`', '', strip_tags($m[1])));
            $stripped = preg_replace('/^ServiceAnker\s*[–-]\s*/u', '', $title);
            return ($stripped !== null && $stripped !== '') ? $stripped : $title;
        }

        return $fallbackName !== '' ? $fallbackName : basename($absoluteFilePath, '.md');
    }

    /**
     * Bereitet einen Dokumenttitel für die übersichtliche Anzeige in der Dokumenten-Sidebar auf:
     * - Entfernt redundante Kategorie-Präfixe (DE & EN) sowie führende Modulnummern (`00.`–`99.`)
     *   bei Modul-Handbüchern, da die Kategorie darüber steht und Nummernlücken bei Meldern/deaktivierten
     *   Modulen sonst verwirren.
     * - Extrahiert bei Feature-Spezifikationen die Feature-ID (`F-001`) als separates kompaktes Kennzeichen.
     *
     * @return array{title: string, badge: ?string}
     */
    public function formatSidebarEntryTitle(string $fullTitle, string $category): array
    {
        $clean = trim(str_replace('`', '', $fullTitle));
        $badge = null;

        if ($category === 'module_user_manuals' || $category === 'module_admin_manuals') {
            $stripped = preg_replace(
                '/^(?:Modul-Handbuch\s*\([^)]+\)|(?:User|Admin(?:istration)?)\s+Module\s+Manual|Module\s+Manual\s*\([^)]+\))\s*:\s*/iu',
                '',
                $clean
            );
            if ($stripped !== null && $stripped !== '') {
                $clean = trim($stripped);
            }

            $withoutNum = preg_replace('/^\d{1,2}\.\s+/u', '', $clean);
            if ($withoutNum !== null && $withoutNum !== '') {
                $clean = trim($withoutNum);
            }
        } elseif ($category === 'features') {
            if (preg_match('/^(?:(?:Feature-Spezifikation|Feature Specification)\s*:\s*)?\[?(F-\d+)\]?\s*(?:[–:\-]\s*)?(.+)$/iu', $clean, $m) === 1) {
                $badge = strtoupper($m[1]);
                $clean = trim($m[2]);
            }
        }

        return [
            'title' => $clean !== '' ? $clean : $fullTitle,
            'badge' => $badge,
        ];
    }

    /**
     * Erzeugt einen einheitlichen Katalog-Eintrag für die Dokumentations-Sidebar inkl. aufbereitetem Kurztitel.
     *
     * @return array{path: string, filename: string, title: string, display_title: string, badge: ?string, size: int}|null
     */
    public function buildCatalogEntry(
        string $canonicalFile,
        string $category,
        bool $useBasename,
        ?string $locale = null,
    ): ?array {
        $resolved = $this->resolveFile($canonicalFile, $locale);
        if ($resolved === null) {
            return null;
        }

        return $this->buildCatalogEntryFromAbsolutePath(
            canonicalFile:    $canonicalFile,
            absoluteFilePath: $resolved->absoluteFilePath,
            category:         $category,
            useBasename:      $useBasename,
        );
    }

    /**
     * Erzeugt einen Katalog-Eintrag direkt aus einem bereits aufgelösten Dateipfad (z. B. historische Feature-Specs).
     *
     * @return array{path: string, filename: string, title: string, display_title: string, badge: ?string, size: int}
     */
    public function buildCatalogEntryFromAbsolutePath(
        string $canonicalFile,
        string $absoluteFilePath,
        string $category,
        bool $useBasename,
    ): array {
        $fullTitle = $this->extractTitle($absoluteFilePath, basename($canonicalFile, '.md'));
        $formatted = $this->formatSidebarEntryTitle($fullTitle, $category);

        return [
            'path'          => $canonicalFile,
            'filename'      => $useBasename ? basename($canonicalFile) : $canonicalFile,
            'title'         => $fullTitle,
            'display_title' => $formatted['title'],
            'badge'         => $formatted['badge'],
            'size'          => filesize($absoluteFilePath) ?: 0,
        ];
    }

    /**
     * Liefert die erwarteten kanonischen Dokumentpfade, die in First-Party-Sprachen (`docs/en/`) gespiegelt vorliegen.
     *
     * @return array{
     *     user_manuals: list<string>,
     *     admin_manuals: list<string>,
     *     technical: list<string>,
     *     all: list<string>
     * }
     */
    public static function getExpectedTranslatedPaths(): array
    {
        $moduleBasenames = ['00_base.md'];
        foreach (SystemModule::cases() as $module) {
            $moduleBasenames[] = $module->manualBasename();
        }

        $userManuals = [
            'USER_MANUAL.md',
            'user_manual/01_requester_guide.md',
            'user_manual/02_agent_guide.md',
            'user_manual/03_approver_guide.md',
            'user_manual/04_itil_specialist_guide.md',
        ];
        foreach ($moduleBasenames as $base) {
            $userManuals[] = 'modules/user/' . $base;
        }

        $adminManuals = [
            'ADMIN_MANUAL.md',
        ];
        foreach ($moduleBasenames as $base) {
            $adminManuals[] = 'modules/admin/' . $base;
        }

        $technical = [
            'TECHNICAL_DOCUMENTATION.md',
            'hardening.md',
            'PERMISSIONS.md',
        ];

        return [
            'user_manuals'  => $userManuals,
            'admin_manuals' => $adminManuals,
            'technical'     => $technical,
            'all'           => array_merge($userManuals, $adminManuals, $technical),
        ];
    }
}
