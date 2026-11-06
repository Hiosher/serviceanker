<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Typisiertes DTO für das Anlegen und Bearbeiten einer Kategorie (F-044).
 */
final readonly class SaveCategoryDto
{
    /**
     * @param int[] $serviceCenterIds
     */
    public function __construct(
        public string $name,
        public string $slug,
        public ?string $description = null,
        public string $icon = 'folder',
        public string $color = 'slate',
        public bool $isGlobal = false,
        public bool $appliesToTickets = true,
        public bool $appliesToKb = true,
        public bool $isActive = true,
        public int $sortOrder = 0,
        public array $serviceCenterIds = [],
    ) {}
}

