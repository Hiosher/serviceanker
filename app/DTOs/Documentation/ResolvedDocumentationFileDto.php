<?php
declare(strict_types=1);

namespace App\DTOs\Documentation;

/**
 * Ergebnis der mehrsprachigen Dokumentationsauflösung unter `docs/` bzw. `docs/{locale}/` (F-075).
 *
 * Enthält sowohl den sprachunabhängigen kanonischen Dokumentpfad (für Whitelist- und Link-Erhalt)
 * als auch den verifizierten absoluten Dateipfad innerhalb von `BASE_PATH . '/docs'`.
 */
final readonly class ResolvedDocumentationFileDto
{
    public function __construct(
        public string $canonicalPath,
        public string $absoluteFilePath,
        public string $requestedLocale,
        public string $resolvedLocale,
        public bool $isFallback,
        public bool $isRootDocument = false,
    ) {}

    /**
     * Liefert den Anzeige-Pfad relativ zum Projekt-Root (z. B. `CHANGELOG.md`, `docs/en/USER_MANUAL.md` oder `docs/USER_MANUAL.md`).
     */
    public function displayRelativePath(): string
    {
        if ($this->isRootDocument) {
            return ltrim($this->canonicalPath, '/');
        }

        if ($this->resolvedLocale === 'de') {
            return 'docs/' . ltrim($this->canonicalPath, '/');
        }

        return 'docs/' . $this->resolvedLocale . '/' . ltrim($this->canonicalPath, '/');
    }
}
