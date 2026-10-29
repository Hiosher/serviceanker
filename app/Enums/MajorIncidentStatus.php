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

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE     => 'Aktiv (Krise)',
            self::MONITORING => 'Überwachung / Monitoring',
            self::MITIGATED  => 'Eingedämmt (Mitigated)',
            self::RESOLVED   => 'Behoben (Resolved)',
            self::CLOSED     => 'Abgeschlossen (PIR freigegeben)',
        };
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

    public function isTerminal(): bool
    {
        return $this === self::CLOSED;
    }

    public function isMitigatedOrResolved(): bool
    {
        return in_array($this, [self::MITIGATED, self::RESOLVED, self::CLOSED], true);
    }
}
