<?php
declare(strict_types=1);

namespace App\Enums;

enum ContractStatus: string
{
    case ACTIVE      = 'active';
    case TERMINATING = 'terminating';
    case EXPIRED     = 'expired';
    case CANCELLED   = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE      => 'Aktiv',
            self::TERMINATING => 'In Kündigung',
            self::EXPIRED     => 'Abgelaufen',
            self::CANCELLED   => 'Gekündigt',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::ACTIVE      => 'badge-success',
            self::TERMINATING => 'badge-warning',
            self::EXPIRED     => 'badge-danger',
            self::CANCELLED   => 'badge-neutral',
        };
    }
}

