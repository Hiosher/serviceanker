<?php
declare(strict_types=1);

namespace App\Enums;

enum CmdbConflictStatus: string
{
    case OPEN = 'open';
    case RESOLVED_LOCAL = 'resolved_local';
    case RESOLVED_REMOTE = 'resolved_remote';
    case IGNORED = 'ignored';

    public function label(): string
    {
        return match ($this) {
            self::OPEN => 'Offen',
            self::RESOLVED_LOCAL => 'ServiceAnker gewinnt (Lokal)',
            self::RESOLVED_REMOTE => 'Quellsystem gewinnt (Remote)',
            self::IGNORED => 'Ignoriert',
        };
    }
}

