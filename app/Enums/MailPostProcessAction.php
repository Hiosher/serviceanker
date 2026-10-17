<?php

declare(strict_types=1);

namespace App\Enums;

enum MailPostProcessAction: string
{
    case MARK_READ       = 'mark_read';
    case MOVE_TO_ARCHIVE = 'move_to_archive';
    case DELETE          = 'delete';

    public function label(): string
    {
        return match ($this) {
            self::MARK_READ       => 'Als gelesen markieren',
            self::MOVE_TO_ARCHIVE => 'In Archivordner verschieben',
            self::DELETE          => 'Nach Import löschen',
        };
    }
}
