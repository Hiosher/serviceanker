<?php
declare(strict_types=1);

namespace App\Enums;

enum ServiceHealthStatus: string
{
    case OPERATIONAL    = 'operational';
    case DEGRADED       = 'degraded';
    case PARTIAL_OUTAGE = 'partial_outage';
    case MAJOR_OUTAGE   = 'major_outage';
    case MAINTENANCE    = 'maintenance';

    public function label(): string
    {
        return match ($this) {
            self::OPERATIONAL    => 'Betriebsbereit',
            self::DEGRADED       => 'Leistungsbeeinträchtigung',
            self::PARTIAL_OUTAGE => 'Teilausfall',
            self::MAJOR_OUTAGE   => 'Großstörung',
            self::MAINTENANCE    => 'Wartungsarbeiten',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::OPERATIONAL    => 'badge-success',
            self::DEGRADED       => 'badge-warning',
            self::PARTIAL_OUTAGE => 'badge-warning',
            self::MAJOR_OUTAGE   => 'badge-danger',
            self::MAINTENANCE    => 'badge-info',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::OPERATIONAL    => '🟢',
            self::DEGRADED       => '🟡',
            self::PARTIAL_OUTAGE => '🟠',
            self::MAJOR_OUTAGE   => '🔴',
            self::MAINTENANCE    => '🔵',
        };
    }

    public function isOperational(): bool
    {
        return $this === self::OPERATIONAL;
    }

    public function isOutage(): bool
    {
        return match ($this) {
            self::PARTIAL_OUTAGE, self::MAJOR_OUTAGE => true,
            default => false,
        };
    }

    public function isMaintenance(): bool
    {
        return $this === self::MAINTENANCE;
    }
}
