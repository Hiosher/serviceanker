<?php
declare(strict_types=1);

namespace App\DTOs\Navigation;

/**
 * Einzelner Navigationspunkt (Link) innerhalb einer Sidebar-Gruppe (F-054).
 */
final readonly class NavigationItemDto
{
    public function __construct(
        public string $label,
        public string $href,
        public bool $isActive = false,
        public ?int $badgeCount = null,
        public ?string $badgeTitle = null,
    ) {}
}
