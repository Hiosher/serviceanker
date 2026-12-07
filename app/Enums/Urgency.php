<?php
declare(strict_types=1);

namespace App\Enums;

enum Urgency: string
{
    case LOW      = 'low';
    case MEDIUM   = 'medium';
    case HIGH     = 'high';
    case CRITICAL = 'critical';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.urgency.label.' . $this->value, [], $locale);
    }

    public function weight(): int
    {
        return match ($this) {
            self::LOW      => 1,
            self::MEDIUM   => 2,
            self::HIGH     => 3,
            self::CRITICAL => 4,
        };
    }
}
