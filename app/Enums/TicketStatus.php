<?php
declare(strict_types=1);

namespace App\Enums;

enum TicketStatus: string
{
    case NEW              = 'new';
    case ASSIGNED         = 'assigned';
    case IN_PROGRESS      = 'in_progress';
    case PENDING_CUSTOMER = 'pending_customer';
    case PENDING_VENDOR   = 'pending_vendor';
    case RESOLVED         = 'resolved';
    case CLOSED           = 'closed';

    public function pausesSla(): bool
    {
        return match ($this) {
            self::PENDING_CUSTOMER, self::PENDING_VENDOR => true,
            default => false,
        };
    }

    public function requiresResolutionSummary(): bool
    {
        return match ($this) {
            self::RESOLVED, self::CLOSED => true,
            default => false,
        };
    }

    public function isTerminal(): bool
    {
        return $this === self::CLOSED;
    }

    public function isOpen(): bool
    {
        return match ($this) {
            self::RESOLVED, self::CLOSED => false,
            default => true,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::NEW              => 'Neu',
            self::ASSIGNED         => 'Zugewiesen',
            self::IN_PROGRESS      => 'In Bearbeitung',
            self::PENDING_CUSTOMER => 'Warten auf Kunde',
            self::PENDING_VENDOR   => 'Warten auf Drittanbieter',
            self::RESOLVED         => 'Gelöst',
            self::CLOSED           => 'Geschlossen',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::NEW              => 'badge-status-new',
            self::ASSIGNED         => 'badge-status-assigned',
            self::IN_PROGRESS      => 'badge-status-progress',
            self::PENDING_CUSTOMER => 'badge-warning',
            self::PENDING_VENDOR   => 'badge-warning',
            self::RESOLVED         => 'badge-success',
            self::CLOSED           => 'badge-status-closed',
        };
    }
}
