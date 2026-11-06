<?php
declare(strict_types=1);

namespace App\Enums;

enum CiDriftStatus: string
{
    case DETECTED             = 'detected';
    case ACKNOWLEDGED         = 'acknowledged';
    case ACCEPTED_AS_BASELINE = 'accepted_as_baseline';
    case REVERTED             = 'reverted';

    public function label(): string
    {
        return match ($this) {
            self::DETECTED             => 'Erkannt (Offen)',
            self::ACKNOWLEDGED         => 'In Prüfung',
            self::ACCEPTED_AS_BASELINE => 'Als Baseline übernommen',
            self::REVERTED             => 'Zurückgesetzt',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::DETECTED             => 'badge-danger',
            self::ACKNOWLEDGED         => 'badge-warning',
            self::ACCEPTED_AS_BASELINE => 'badge-success',
            self::REVERTED             => 'badge-info',
        };
    }
}

