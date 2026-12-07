<?php
declare(strict_types=1);

namespace App\Enums;

enum PermissionGrantType: string
{
    case PERMISSION           = 'permission';
    case ROLE_ASSIGNMENT      = 'role_assignment';
    case DUAL_CONTROL_REMOVAL = 'dual_control_removal';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.permission_grant_type.label.' . $this->value, [], $locale);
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

