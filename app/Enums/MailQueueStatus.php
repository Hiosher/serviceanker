<?php
declare(strict_types=1);

namespace App\Enums;

enum MailQueueStatus: string
{
    case QUEUED  = 'queued';
    case SENDING = 'sending';
    case SENT    = 'sent';
    case FAILED  = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::QUEUED  => 'In Warteschlange',
            self::SENDING => 'Wird gesendet',
            self::SENT    => 'Versendet',
            self::FAILED  => 'Fehlgeschlagen',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::QUEUED  => 'badge-permission',
            self::SENDING => 'badge-warning',
            self::SENT    => 'badge-success',
            self::FAILED  => 'badge-danger',
        };
    }
}
