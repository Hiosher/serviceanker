<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\BrandLogoDisplayMode;

/**
 * Typisiertes Write-DTO zum Speichern von Markenidentität & White-Labeling (F-116).
 */
readonly class SaveBrandingSettingsDto
{
    public function __construct(
        public string $appName,
        public string $loginTagline = '',
        public BrandLogoDisplayMode $logoDisplayMode = BrandLogoDisplayMode::LOGO_AND_TITLE,
        public bool $showPoweredBy = true,
        public ?UploadedFileDto $logoLightUpload = null,
        public ?UploadedFileDto $logoDarkUpload = null,
        public ?UploadedFileDto $faviconUpload = null,
        public bool $removeLogoLight = false,
        public bool $removeLogoDark = false,
        public bool $removeFavicon = false,
    ) {
    }
}
