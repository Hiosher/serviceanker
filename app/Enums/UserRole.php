<?php
declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    case REQUESTER = 'requester';
    case AGENT     = 'agent';
    case TEAMLEAD  = 'teamlead';
    case APPROVER  = 'approver';
    case REVISOR       = 'revisor';
    case ASSET_MANAGER = 'asset_manager';
    case ADMIN         = 'admin';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.user_role.label.' . $this->value, [], $locale);
    }

    public function isReadOnly(): bool
    {
        return $this === self::REVISOR;
    }

    public function isAdmin(): bool
    {
        return $this === self::ADMIN;
    }

    public function isStaff(): bool
    {
        return match ($this) {
            self::AGENT, self::TEAMLEAD, self::ASSET_MANAGER, self::ADMIN => true,
            default => false,
        };
    }
}
