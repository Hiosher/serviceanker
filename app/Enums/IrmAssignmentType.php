<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmAssignmentType: string
{
    case POSITION_BASED   = 'position_based';
    case DIRECT_EXCEPTION = 'direct_exception';

    public function label(): string
    {
        return match ($this) {
            self::POSITION_BASED   => 'Stellenbasiert (Sollkonzept)',
            self::DIRECT_EXCEPTION => 'Direkte Sonderberechtigung (Ausnahme)',
        };
    }

    public function isException(): bool
    {
        return $this === self::DIRECT_EXCEPTION;
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::POSITION_BASED   => 'badge-info',
            self::DIRECT_EXCEPTION => 'badge-warning',
        };
    }
}
