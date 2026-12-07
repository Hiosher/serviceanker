<?php
declare(strict_types=1);

namespace App\Enums;

enum MailQueueStatus: string
{
    case QUEUED    = 'queued';
    case SENDING   = 'sending';
    case SENT      = 'sent';
    case FAILED    = 'failed';
    case CANCELLED = 'cancelled';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.mail_queue_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::QUEUED    => 'badge-permission',
            self::SENDING   => 'badge-warning',
            self::SENT      => 'badge-success',
            self::FAILED    => 'badge-danger',
            self::CANCELLED => 'badge-secondary',
        };
    }
}
