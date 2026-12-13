<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum CiNetworkExposure: string
{
    case ISOLATED         = 'isolated';
    case INTERNAL         = 'internal';
    case DMZ              = 'dmz';
    case INTERNET_EXPOSED = 'internet_exposed';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.ci_network_exposure.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::INTERNET_EXPOSED => 'badge-danger',
            self::DMZ              => 'badge-warning',
            self::INTERNAL         => 'badge-info',
            self::ISOLATED         => 'badge-neutral',
        };
    }

    public function scoreModifier(): float
    {
        return match ($this) {
            self::INTERNET_EXPOSED => 15.0,
            self::DMZ              => 8.0,
            self::INTERNAL         => 0.0,
            self::ISOLATED         => -10.0,
        };
    }
}
