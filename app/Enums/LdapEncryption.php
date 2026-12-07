<?php

declare(strict_types=1);

namespace App\Enums;

enum LdapEncryption: string
{
    case NONE = 'none';
    case STARTTLS = 'starttls';
    case LDAPS = 'ldaps';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.ldap_encryption.label.' . $this->value, [], $locale);
    }

    public function defaultPort(): int
    {
        return match ($this) {
            self::NONE, self::STARTTLS => 389,
            self::LDAPS => 636,
        };
    }

    public function isSecure(): bool
    {
        return $this !== self::NONE;
    }
}
