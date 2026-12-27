<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ColorScheme;
use App\Enums\DarkModeMood;

/**
 * Typisiertes Read-DTO für die aktuellen Erscheinungsbild-, Farbschema- und Corporate-Design-Studio-Einstellungen (F-062 / F-116).
 */
readonly class AppearanceSettingsDto
{
    /**
     * @param array<string, string> $resolvedLightTokens
     * @param array<string, string> $resolvedDarkTokens
     * @param array<string, array{ratio: float, min: float, passed: bool, fg: string, bg: string}> $lightContrast
     * @param array<string, array{ratio: float, min: float, passed: bool, fg: string, bg: string}> $darkContrast
     */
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
        public string $customTextMainColor = '#0f172a',
        public string $customTextSidebarColor = '#f8fafc',
        public string $customTextOnPrimaryColor = '#ffffff',
        public float $textMainContrastRatio = 17.85,
        public bool $wcagTextMainPassed = true,
        public bool $darkSyncEnabled = true,
        public DarkModeMood $darkMood = DarkModeMood::SLATE,
        public ?CustomModePaletteDto $lightPalette = null,
        public ?CustomModePaletteDto $darkPalette = null,
        public array $resolvedLightTokens = [],
        public array $resolvedDarkTokens = [],
        public array $lightContrast = [],
        public array $darkContrast = [],
    ) {
    }

    public function resolvedLightPalette(): CustomModePaletteDto
    {
        return $this->lightPalette ?? new CustomModePaletteDto(
            primary:         $this->customPrimaryColor,
            textOnPrimary:   $this->customTextOnPrimaryColor,
            bgBody:          '#f1f5f9',
            bgSurface:       '#ffffff',
            textMain:        $this->customTextMainColor,
            bgSidebar:       $this->customSidebarColor,
            textSidebarMain: $this->customTextSidebarColor,
            overrides:       CustomModePaletteDto::emptyOverrides(),
        );
    }

    public function resolvedDarkPalette(): CustomModePaletteDto
    {
        return $this->darkPalette ?? CustomModePaletteDto::defaultDark();
    }
}
