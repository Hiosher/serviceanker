<?php

declare(strict_types=1);

namespace App\Enums;

enum AuthSource: string
{
    case LOCAL = 'local';
    case LDAP  = 'ldap';
    case OIDC  = 'oidc';

    public function label(): string
    {
        return match ($this) {
            self::LOCAL => 'Lokal',
            self::LDAP  => 'LDAP / Active Directory',
            self::OIDC  => 'OIDC / Single Sign-On',
        };
    }

    public function isExternal(): bool
    {
        return $this === self::LDAP || $this === self::OIDC;
    }
}
