<?php
declare(strict_types=1);

namespace App\Enums;

enum CollisionMode: string
{
    case VIEWING = 'viewing';
    case TYPING  = 'typing';

    public function label(): string
    {
        return match ($this) {
            self::VIEWING => 'betrachtet dieses Ticket',
            self::TYPING  => 'verfasst gerade eine Antwort oder Statusänderung',
        };
    }
}
