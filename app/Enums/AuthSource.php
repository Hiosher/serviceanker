<?php

declare(strict_types=1);

namespace App\Enums;

enum AuthSource: string
{
    case LOCAL = 'local';
    case LDAP = 'ldap';

    public function label(): string
    {
        return match ($this) {
            self::LOCAL => 'Lokal',
            self::LDAP => 'LDAP / Active Directory',
        };
    }

    public function isExternal(): bool
    {
        return $this === self::LDAP;
    }
}
