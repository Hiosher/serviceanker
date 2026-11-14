<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ColorScheme;

/**
 * Typisiertes Read-DTO für die aktuellen Erscheinungsbild- und Farbschema-Einstellungen (F-062).
 */
readonly class AppearanceSettingsDto
{
    public function __construct(
        public ColorScheme $colorScheme,
        public string $customPrimaryColor,
        public string $customSidebarColor,
        public float $primaryContrastRatio,
        public float $sidebarContrastRatio,
        public bool $wcagPrimaryPassed,
        public bool $wcagSidebarPassed,
        public string $computedTextOnPrimary = '#ffffff',
        public string $computedTextOnSidebar = '#f8fafc',
    ) {
    }
}
