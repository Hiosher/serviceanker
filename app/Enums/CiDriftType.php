<?php
declare(strict_types=1);

namespace App\Enums;

enum CiDriftType: string
{
    case UNAUTHORIZED_CHANGE  = 'unauthorized_change';
    case BASELINE_DIVERGENCE  = 'baseline_divergence';
    case MISSING_CI           = 'missing_ci';

    public function label(): string
    {
        return match ($this) {
            self::UNAUTHORIZED_CHANGE  => 'Unautorisierte Änderung',
            self::BASELINE_DIVERGENCE  => 'Baseline-Abweichung',
            self::MISSING_CI           => 'Fehlendes Asset',
        };
    }
}

