<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

/**
 * Darstellungsmodus für hochgeladene Markenlogos in Sidebar und Login-Ansicht (F-116).
 */
enum BrandLogoDisplayMode: string
{
    case LOGO_AND_TITLE = 'logo_and_title';
    case LOGO_ONLY      = 'logo_only';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.brand_logo_display.label.' . $this->value, [], $locale);
    }

    public function description(?string $locale = null): string
    {
        return Translator::trans('enums.brand_logo_display.description.' . $this->value, [], $locale);
    }
}
