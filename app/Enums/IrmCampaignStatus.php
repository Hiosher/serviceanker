<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmCampaignStatus: string
{
    case ACTIVE    = 'active';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE    => 'Aktiv',
            self::COMPLETED => 'Abgeschlossen',
            self::CANCELLED => 'Abgebrochen',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::ACTIVE    => 'badge-info',
            self::COMPLETED => 'badge-success',
            self::CANCELLED => 'badge-neutral',
        };
    }
}
