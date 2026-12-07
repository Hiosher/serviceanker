<?php

declare(strict_types=1);

namespace App\Enums;

enum EmailRecipientType: string
{
    case REQUESTER   = 'requester';
    case THIRD_PARTY = 'third_party';

    public function isRequester(): bool
    {
        return $this === self::REQUESTER;
    }

    public function isThirdParty(): bool
    {
        return $this === self::THIRD_PARTY;
    }

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.email_recipient_type.label.' . $this->value, [], $locale);
    }
}
