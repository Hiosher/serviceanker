<?php
declare(strict_types=1);

namespace App\Enums;

enum MajorIncidentEventType: string
{
    case STATUS_UPDATE  = 'status_update';
    case ACTION_TAKEN   = 'action_taken';
    case FINDING        = 'finding';
    case DECISION       = 'decision';
    case BROADCAST_SENT = 'broadcast_sent';

    public function label(): string
    {
        return match ($this) {
            self::STATUS_UPDATE  => 'Status-Update',
            self::ACTION_TAKEN   => 'Aktion durchgeführt',
            self::FINDING        => 'Erkenntnis / Diagnose',
            self::DECISION       => 'Entscheidung getroffen',
            self::BROADCAST_SENT => 'Stakeholder-Broadcast',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::STATUS_UPDATE  => 'refresh-cw',
            self::ACTION_TAKEN   => 'tool',
            self::FINDING        => 'search',
            self::DECISION       => 'check-circle',
            self::BROADCAST_SENT => 'megaphone',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::STATUS_UPDATE  => 'badge-secondary',
            self::ACTION_TAKEN   => 'badge-primary',
            self::FINDING        => 'badge-warning',
            self::DECISION       => 'badge-success',
            self::BROADCAST_SENT => 'badge-danger',
        };
    }
}
