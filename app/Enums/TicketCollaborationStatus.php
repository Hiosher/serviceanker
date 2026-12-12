<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

/**
 * Lebenszyklus-Status einer Ticket-Beteiligung / Zuarbeit (F-077).
 */
enum TicketCollaborationStatus: string
{
    case OPEN      = 'open';
    case COMPLETED = 'completed';
    case REMOVED   = 'removed';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.ticket_collaboration_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::OPEN      => 'badge-warning',
            self::COMPLETED => 'badge-success',
            self::REMOVED   => 'badge-neutral',
        };
    }

    /**
     * Gibt an, ob die Beteiligung aktuell Sonderzugriff auf das Ticket gewährt.
     * Beim Entfernen erlischt der Zugriff sofort (Fail-Closed).
     */
    public function grantsTicketAccess(): bool
    {
        return $this === self::OPEN || $this === self::COMPLETED;
    }
}
