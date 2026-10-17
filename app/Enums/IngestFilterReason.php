<?php

declare(strict_types=1);

namespace App\Enums;

enum IngestFilterReason: string
{
    case TICKET_CREATED         = 'ticket_created';
    case COMMENT_ADDED          = 'comment_added';
    case SUPPRESSED_LOOP_HEADER = 'suppressed_loop_header';
    case SUPPRESSED_RATE_LIMIT  = 'suppressed_rate_limit';
    case IGNORED_DUPLICATE      = 'ignored_duplicate';
    case REPROCESSED            = 'reprocessed';

    public function label(): string
    {
        return match ($this) {
            self::TICKET_CREATED         => 'Neues Ticket erstellt',
            self::COMMENT_ADDED          => 'Kommentar angehängt',
            self::SUPPRESSED_LOOP_HEADER => 'Unterdrückt: Loop-Header',
            self::SUPPRESSED_RATE_LIMIT  => 'Unterdrückt: Rate-Limit',
            self::IGNORED_DUPLICATE      => 'Ignoriert: Duplikat',
            self::REPROCESSED            => 'Manuell reprozessiert',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::TICKET_CREATED         => 'badge-success',
            self::COMMENT_ADDED          => 'badge-permission',
            self::SUPPRESSED_LOOP_HEADER => 'badge-danger',
            self::SUPPRESSED_RATE_LIMIT  => 'badge-warning',
            self::IGNORED_DUPLICATE      => 'badge-secondary',
            self::REPROCESSED            => 'badge-primary',
        };
    }

    public function isSuppressed(): bool
    {
        return in_array($this, [self::SUPPRESSED_LOOP_HEADER, self::SUPPRESSED_RATE_LIMIT], true);
    }
}
