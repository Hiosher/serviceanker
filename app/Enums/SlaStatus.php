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

    public function label(): string
    {
        return match ($this) {
            self::ON_TRACK => 'Im Zeitplan',
            self::PAUSED   => 'Pausiert',
            self::WARNING  => 'Warnstufe',
            self::BREACHED => 'Frist überschritten',
            self::MET      => 'Eingehalten',
        };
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
