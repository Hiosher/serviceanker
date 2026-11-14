<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ColorScheme;

/**
 * Typisiertes Write-DTO zum Speichern des globalen Farbschemas in den Systemeinstellungen (F-062).
 */
readonly class SaveAppearanceSettingsDto
{
    public function __construct(
        public ColorScheme $colorScheme,
        public string $customPrimaryColor,
        public string $customSidebarColor,
    ) {
    }
}
