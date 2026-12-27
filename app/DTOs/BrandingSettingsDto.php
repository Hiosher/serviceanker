<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\BrandLogoDisplayMode;

/**
 * Typisiertes Read-DTO für die globalen Markenidentitäts- & White-Labeling-Einstellungen (F-116).
 */
readonly class BrandingSettingsDto
{
    public function __construct(
        public string $appName = 'ServiceAnker',
        public string $loginTagline = '',
        public BrandLogoDisplayMode $logoDisplayMode = BrandLogoDisplayMode::LOGO_AND_TITLE,
        public bool $showPoweredBy = true,
        public string $logoLightFile = '',
        public string $logoDarkFile = '',
        public string $faviconFile = '',
        public string $logoLightUrl = '',
        public string $logoDarkUrl = '',
        public string $faviconUrl = '/assets/favicon.svg',
        public bool $hasCustomAppName = false,
        public bool $hasCustomLogoLight = false,
        public bool $hasCustomLogoDark = false,
        public bool $hasCustomFavicon = false,
    ) {
    }
}
