<?php
declare(strict_types=1);

namespace App\Enums;

enum LicenseModel: string
{
    case NAMED_USER       = 'named_user';
    case DEVICE           = 'device';
    case PER_CORE         = 'per_core';
    case SITE_ENTERPRISE  = 'site_enterprise';

    public function label(): string
    {
        return match ($this) {
            self::NAMED_USER      => 'Named User (Benutzer)',
            self::DEVICE          => 'Device (Endgerät)',
            self::PER_CORE        => 'Per Core (Prozessor-Kerne)',
            self::SITE_ENTERPRISE => 'Site / Enterprise (Standortlizenz)',
        };
    }
}

