<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmDeltaStatus: string
{
    case CONFORM      = 'conform';
    case UNAUTHORIZED = 'unauthorized';
    case MISSING      = 'missing';
    case ORPHAN       = 'orphan';

    public function label(): string
    {
        return match ($this) {
            self::CONFORM      => 'Konform (Soll = Ist)',
            self::UNAUTHORIZED => 'Unberechtigt / Wildwuchs (Ist ohne Soll)',
            self::MISSING      => 'Fehlend (Soll ohne Ist)',
            self::ORPHAN       => 'Verwaistes Konto (Orphan Account)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::CONFORM      => 'Konform',
            self::UNAUTHORIZED => 'Unberechtigt',
            self::MISSING      => 'Fehlend',
            self::ORPHAN       => 'Verwaist',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::CONFORM      => 'badge-success',
            self::UNAUTHORIZED => 'badge-danger',
            self::MISSING      => 'badge-warning',
            self::ORPHAN       => 'badge-danger',
        };
    }

    public function isHighPriority(): bool
    {
        return $this === self::UNAUTHORIZED || $this === self::ORPHAN;
    }
}
