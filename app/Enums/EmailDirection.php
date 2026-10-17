<?php

declare(strict_types=1);

namespace App\Enums;

enum EmailDirection: string
{
    case OUTBOUND = 'outbound';
    case INBOUND  = 'inbound';

    public function isOutbound(): bool
    {
        return $this === self::OUTBOUND;
    }

    public function isInbound(): bool
    {
        return $this === self::INBOUND;
    }

    public function label(): string
    {
        return match ($this) {
            self::OUTBOUND => 'Ausgehend',
            self::INBOUND  => 'Eingehend',
        };
    }
}
