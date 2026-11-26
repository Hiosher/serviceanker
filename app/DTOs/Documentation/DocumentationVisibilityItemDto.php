<?php
declare(strict_types=1);

namespace App\DTOs\Documentation;

use App\Enums\SystemModule;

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
}
