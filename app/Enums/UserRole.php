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

    public function label(): string
    {
        return match ($this) {
            self::REQUESTER     => 'Melder',
            self::AGENT         => 'Bearbeiter',
            self::TEAMLEAD      => 'Teamleitung',
            self::APPROVER      => 'Genehmiger',
            self::REVISOR       => 'Prüfer',
            self::ASSET_MANAGER => 'Inventarverwaltung',
            self::ADMIN         => 'Administrator',
        };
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
