<?php
declare(strict_types=1);

namespace App\Enums;

enum ProcurementTestStatus: string
{
    case PENDING                = 'pending';
    case PASSED                 = 'passed';
    case PASSED_WITH_CONDITIONS = 'passed_with_conditions';
    case FAILED                 = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::PENDING                => 'Offen',
            self::PASSED                 => 'Bestanden',
            self::PASSED_WITH_CONDITIONS => 'Bestanden mit Mängeln',
            self::FAILED                 => 'Fehlgeschlagen',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PENDING                => 'badge-neutral',
            self::PASSED                 => 'badge-success',
            self::PASSED_WITH_CONDITIONS => 'badge-warning',
            self::FAILED                 => 'badge-danger',
        };
    }

    public function isPassing(): bool
    {
        return match ($this) {
            self::PASSED, self::PASSED_WITH_CONDITIONS => true,
            default => false,
        };
    }

    public function isBlocking(): bool
    {
        return $this === self::FAILED;
    }
}
