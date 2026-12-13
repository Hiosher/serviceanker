<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum CiSecurityCriticality: string
{
    case NORMAL    = 'normal';
    case HIGH      = 'high';
    case VERY_HIGH = 'very_high';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.ci_security_criticality.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::VERY_HIGH => 'badge-danger',
            self::HIGH      => 'badge-warning',
            self::NORMAL    => 'badge-neutral',
        };
    }

    public function scoreBonus(): float
    {
        return match ($this) {
            self::VERY_HIGH => 14.0,
            self::HIGH      => 7.0,
            self::NORMAL    => 0.0,
        };
    }
}
