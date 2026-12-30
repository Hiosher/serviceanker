<?php
declare(strict_types=1);

namespace App\DTOs\Documentation;

use App\Enums\SystemModule;
use App\Services\DocumentationLocaleService;

readonly class DocumentationVisibilityItemDto
{
    public function __construct(
        public string $path,
        public string $title,
        public string $category,
        public string $categoryLabel,
        public ?SystemModule $requiredModule,
        public bool $adminEnabled,
        public bool $isModuleActive,
        public bool $effectiveVisible,
    ) {}

    /**
     * Liefert den relativen Dateipfad für die Anzeige in den Einstellungen (`CHANGELOG.md` bzw. `docs/...`).
     */
    public function displayPath(): string
    {
        if (DocumentationLocaleService::isRootDocument($this->path)) {
            return ltrim($this->path, '/');
        }

        return 'docs/' . ltrim($this->path, '/');
    }
}
