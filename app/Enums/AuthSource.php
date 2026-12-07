<?php

declare(strict_types=1);

namespace App\Enums;

enum AuthSource: string
{
    case LOCAL = 'local';
    case LDAP  = 'ldap';
    case OIDC  = 'oidc';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.auth_source.label.' . $this->value, [], $locale);
    }

    public function isExternal(): bool
    {
        return $this === self::LDAP || $this === self::OIDC;
    }
}
