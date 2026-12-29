<?php
declare(strict_types=1);

namespace App\Enums;

/**
 * Lebenszyklus-Zustände einer Ticket-Wiedervorlage (F-122).
 */
enum TicketFollowUpStatus: string
{
    case SCHEDULED = 'scheduled';
    case DUE       = 'due';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';

    public function isActive(): bool
    {
        return match ($this) {
            self::SCHEDULED, self::DUE => true,
            default                    => false,
        };
    }

    public function isDue(): bool
    {
        return $this === self::DUE;
    }

    public function isScheduled(): bool
    {
        return $this === self::SCHEDULED;
    }

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.ticket_follow_up_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::SCHEDULED => 'badge-info',
            self::DUE       => 'badge-danger',
            self::COMPLETED => 'badge-success',
            self::CANCELLED => 'badge-neutral',
        };
    }
}
