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

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.email_direction.label.' . $this->value, [], $locale);
    }
}
