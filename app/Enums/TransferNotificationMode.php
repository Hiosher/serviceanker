<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Steuert, wie ein Service-Center bei Ticket-Weiterleitungen (`ticket.transferred`) benachrichtigt wird (F-080).
 */
enum TransferNotificationMode: string
{
    case AGENTS             = 'agents';
    case DISTRIBUTION_EMAIL = 'distribution_email';
    case DISABLED           = 'disabled';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.transfer_notification_mode.label.' . $this->value, [], $locale);
    }

    public function description(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.transfer_notification_mode.description.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::AGENTS             => 'badge-info',
            self::DISTRIBUTION_EMAIL => 'badge-success',
            self::DISABLED           => 'badge-neutral',
        };
    }
}
