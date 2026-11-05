<?php
declare(strict_types=1);

namespace App\Enums;

enum PermissionGrantType: string
{
    case PERMISSION      = 'permission';
    case ROLE_ASSIGNMENT = 'role_assignment';

    public function label(): string
    {
        return match ($this) {
            self::PERMISSION      => 'Berechtigungsvergabe',
            self::ROLE_ASSIGNMENT => 'Privilegierte Rollenzuweisung',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PERMISSION      => 'badge-permission',
            self::ROLE_ASSIGNMENT => 'badge-revisor',
        };
    }
}

