<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

/**
 * Grundstimmung für die automatische Dunkel-Modus-Ableitung im Corporate-Design-Studio (F-116).
 */
enum DarkModeMood: string
{
    case NEUTRAL = 'neutral';
    case SLATE   = 'slate';
    case TINTED  = 'tinted';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.dark_mode_mood.label.' . $this->value, [], $locale);
    }

    public function description(?string $locale = null): string
    {
        return Translator::trans('enums.dark_mode_mood.description.' . $this->value, [], $locale);
    }
}
