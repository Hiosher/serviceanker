<?php
declare(strict_types=1);

namespace App\Enums;

enum Urgency: string
{
    case LOW      = 'low';
    case MEDIUM   = 'medium';
    case HIGH     = 'high';
    case CRITICAL = 'critical';

    public function label(): string
    {
        return match ($this) {
            self::LOW      => 'Niedrig',
            self::MEDIUM   => 'Mittel',
            self::HIGH     => 'Hoch',
            self::CRITICAL => 'Kritisch',
        };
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
