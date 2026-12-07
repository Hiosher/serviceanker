<?php
declare(strict_types=1);

namespace App\Enums;

enum CiStatus: string
{
    case OPERATIONAL    = 'operational';
    case DEGRADED       = 'degraded';
    case MAINTENANCE    = 'maintenance';
    case DECOMMISSIONED = 'decommissioned';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.ci_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::OPERATIONAL    => 'badge-success',
            self::DEGRADED       => 'badge-warning',
            self::MAINTENANCE    => 'badge-info',
            self::DECOMMISSIONED => 'badge-neutral',
        };
    }
}
