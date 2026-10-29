<?php
declare(strict_types=1);

namespace App\Enums;

enum ProblemStatus: string
{
    case DRAFT                = 'draft';
    case UNDER_INVESTIGATION  = 'under_investigation';
    case WORKAROUND_FOUND     = 'workaround_found';
    case KNOWN_ERROR          = 'known_error';
    case RESOLVED             = 'resolved';
    case CLOSED               = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT               => 'Entwurf',
            self::UNDER_INVESTIGATION => 'In Untersuchung',
            self::WORKAROUND_FOUND    => 'Workaround gefunden',
            self::KNOWN_ERROR         => 'Bekannter Fehler (KEDB)',
            self::RESOLVED            => 'Gelöst',
            self::CLOSED              => 'Geschlossen',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::DRAFT               => 'badge-status-new',
            self::UNDER_INVESTIGATION => 'badge-status-in_progress',
            self::WORKAROUND_FOUND    => 'badge-warning',
            self::KNOWN_ERROR         => 'badge-info',
            self::RESOLVED            => 'badge-status-resolved',
            self::CLOSED              => 'badge-status-closed',
        };
    }

    public function isClosed(): bool
    {
        return $this === self::RESOLVED || $this === self::CLOSED;
    }

    public function isOpen(): bool
    {
        return !$this->isClosed();
    }
}
