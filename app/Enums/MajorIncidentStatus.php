<?php
declare(strict_types=1);

namespace App\Enums;

enum MajorIncidentStatus: string
{
    case ACTIVE     = 'active';
    case MONITORING = 'monitoring';
    case MITIGATED  = 'mitigated';
    case RESOLVED   = 'resolved';
    case CLOSED     = 'closed';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.major_incident_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::ACTIVE     => 'badge-danger',
            self::MONITORING => 'badge-warning',
            self::MITIGATED  => 'badge-info',
            self::RESOLVED   => 'badge-success',
            self::CLOSED     => 'badge-secondary',
        };
    }

    public function isActive(): bool
    {
        return in_array($this, [self::ACTIVE, self::MONITORING], true);
    }

    public function isTerminal(): bool
    {
        return $this === self::CLOSED;
    }

    public function isMitigatedOrResolved(): bool
    {
        return in_array($this, [self::MITIGATED, self::RESOLVED, self::CLOSED], true);
    }
}
