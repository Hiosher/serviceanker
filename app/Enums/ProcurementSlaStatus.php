<?php
declare(strict_types=1);

namespace App\Enums;

enum ProcurementSlaStatus: string
{
    case ON_TRACK  = 'on_track';
    case WARNING   = 'warning';
    case BREACHED  = 'breached';
    case PAUSED    = 'paused';
    case COMPLETED = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::ON_TRACK  => 'Im Zeitplan',
            self::WARNING   => 'Vorwarnstufe erreicht',
            self::BREACHED  => 'Frist überschritten',
            self::PAUSED    => 'Frist pausiert (Warten auf Zuarbeit)',
            self::COMPLETED => 'Abgeschlossen',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::ON_TRACK  => 'badge-success',
            self::WARNING   => 'badge-warning',
            self::BREACHED  => 'badge-danger',
            self::PAUSED    => 'badge-info',
            self::COMPLETED => 'badge-neutral',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::ON_TRACK  => 'emerald',
            self::WARNING   => 'amber',
            self::BREACHED  => 'rose',
            self::PAUSED    => 'sky',
            self::COMPLETED => 'slate',
        };
    }
}
