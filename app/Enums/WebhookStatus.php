<?php
declare(strict_types=1);

namespace App\Enums;

enum WebhookStatus: string
{
    case QUEUED  = 'queued';
    case SENDING = 'sending';
    case SUCCESS = 'success';
    case FAILED  = 'failed';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.webhook_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::QUEUED  => 'badge-permission',
            self::SENDING => 'badge-warning',
            self::SUCCESS => 'badge-success',
            self::FAILED  => 'badge-danger',
        };
    }
}
