<?php

declare(strict_types=1);

namespace App\Enums;

enum AuthMethod: string
{
    case LOCAL = 'local';
    case LDAP  = 'ldap';
    case OIDC  = 'oidc';

    public function label(): string
    {
        return match ($this) {
            self::LOCAL => 'Lokale Authentifizierung',
            self::LDAP  => 'LDAP / Active Directory',
            self::OIDC  => 'OpenID Connect (SSO)',
        };
    }
}

