<?php
declare(strict_types=1);

namespace App\Enums;

enum BroadcastStatus: string
{
    case SCHEDULED     = 'scheduled';
    case INVESTIGATING = 'investigating';
    case IDENTIFIED    = 'identified';
    case MONITORING    = 'monitoring';
    case RESOLVED      = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::SCHEDULED     => 'Geplant (Wartung)',
            self::INVESTIGATING => 'Wird untersucht',
            self::IDENTIFIED    => 'Ursache identifiziert',
            self::MONITORING    => 'Beobachtung / Verifizierung',
            self::RESOLVED      => 'Behoben / Abgeschlossen',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::SCHEDULED     => 'badge-info',
            self::INVESTIGATING => 'badge-danger',
            self::IDENTIFIED    => 'badge-warning',
            self::MONITORING    => 'badge-info',
            self::RESOLVED      => 'badge-success',
        };
    }

    public function isActive(): bool
    {
        return $this !== self::RESOLVED;
    }

    public function isScheduled(): bool
    {
        return $this === self::SCHEDULED;
    }
}
