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

    public function label(): string
    {
        return match ($this) {
            self::REQUESTER   => 'Melder (Requester)',
            self::THIRD_PARTY => 'Externer Dritter / Lieferant',
        };
    }
}
