<?php
declare(strict_types=1);

namespace App\Enums;

enum PermissionGrantType: string
{
    case PERMISSION           = 'permission';
    case ROLE_ASSIGNMENT      = 'role_assignment';
    case DUAL_CONTROL_REMOVAL = 'dual_control_removal';

    public function label(): string
    {
        return match ($this) {
            self::PERMISSION           => 'Berechtigungsvergabe',
            self::ROLE_ASSIGNMENT      => 'Privilegierte Rollenzuweisung',
            self::DUAL_CONTROL_REMOVAL => 'Aufhebung 4-Augen-Prinzip',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PERMISSION           => 'badge-permission',
            self::ROLE_ASSIGNMENT      => 'badge-revisor',
            self::DUAL_CONTROL_REMOVAL => 'badge-warning',
        };
    }
}

