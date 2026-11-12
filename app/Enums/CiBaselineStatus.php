<?php
declare(strict_types=1);

namespace App\Enums;

enum CiBaselineStatus: string
{
    case DRAFT      = 'draft';
    case APPROVED   = 'approved';
    case ACTIVE     = 'active';
    case SUPERSEDED = 'superseded';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT      => 'Entwurf',
            self::APPROVED   => 'Freigegeben',
            self::ACTIVE     => 'Aktiv',
            self::SUPERSEDED => 'Abgelöst',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::DRAFT      => 'badge-neutral',
            self::APPROVED   => 'badge-info',
            self::ACTIVE     => 'badge-success',
            self::SUPERSEDED => 'badge-neutral',
        };
    }
}

