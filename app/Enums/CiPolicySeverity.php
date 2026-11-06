<?php
declare(strict_types=1);

namespace App\Enums;

enum CiPolicySeverity: string
{
    case INFO     = 'info';
    case WARNING  = 'warning';
    case CRITICAL = 'critical';

    public function label(): string
    {
        return match ($this) {
            self::INFO     => 'Information',
            self::WARNING  => 'Warnung',
            self::CRITICAL => 'Kritisch',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::INFO     => 'badge-info',
            self::WARNING  => 'badge-warning',
            self::CRITICAL => 'badge-danger',
        };
    }
}

