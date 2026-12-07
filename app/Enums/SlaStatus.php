<?php
declare(strict_types=1);

namespace App\Enums;

enum SlaStatus: string
{
    case ON_TRACK = 'on_track';
    case PAUSED   = 'paused';
    case WARNING  = 'warning';
    case BREACHED = 'breached';
    case MET      = 'met';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.sla_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::ON_TRACK => 'badge-success',
            self::PAUSED   => 'badge-warning',
            self::WARNING  => 'badge-warning',
            self::BREACHED => 'badge-danger',
            self::MET      => 'badge-success',
        };
    }
}
