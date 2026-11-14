<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ColorScheme;

/**
 * Typisiertes Write-DTO zum Speichern des globalen Farbschemas inkl. Schriftfarben in den Systemeinstellungen (F-062).
 */
readonly class SaveAppearanceSettingsDto
{
    public function __construct(
        public ColorScheme $colorScheme,
        public string $customPrimaryColor,
        public string $customSidebarColor,
        public string $customTextMainColor = '#0f172a',
        public string $customTextSidebarColor = '#f8fafc',
        public string $customTextOnPrimaryColor = '#ffffff',
    ) {
    }
}
