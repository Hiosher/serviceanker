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
            self::ON_TRACK => 'Im SLA-Zielkorridor',
            self::PAUSED   => 'SLA-Uhr pausiert (Stop-Watch)',
            self::WARNING  => 'SLA-Vorwarnstufe erreicht',
            self::BREACHED => 'SLA-Bruch (Eskalation)',
            self::MET      => 'SLA erfolgreich eingehalten',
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
