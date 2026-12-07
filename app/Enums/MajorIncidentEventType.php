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

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.major_incident_event_type.label.' . $this->value, [], $locale);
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
