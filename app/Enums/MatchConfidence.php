<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum MatchConfidence: string
{
    case HIGH   = 'high';
    case MEDIUM = 'medium';
    case LOW    = 'low';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.match_confidence.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::HIGH   => 'badge-success',
            self::MEDIUM => 'badge-warning',
            self::LOW    => 'badge-neutral',
        };
    }
}
