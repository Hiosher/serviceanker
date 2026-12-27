<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ColorScheme;
use App\Enums\DarkModeMood;

/**
 * Typisiertes Write-DTO zum Speichern des globalen Farbschemas inkl. Hell-/Dunkel-Paletten & Feintuning (F-062 / F-116).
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
        public ?bool $darkSyncEnabled = null,
        public ?DarkModeMood $darkMood = null,
        public ?CustomModePaletteDto $lightPalette = null,
        public ?CustomModePaletteDto $darkPalette = null,
    ) {
    }
}
