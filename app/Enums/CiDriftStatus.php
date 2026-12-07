<?php
declare(strict_types=1);

namespace App\Enums;

enum CiDriftStatus: string
{
    case DETECTED             = 'detected';
    case ACKNOWLEDGED         = 'acknowledged';
    case ACCEPTED_AS_BASELINE = 'accepted_as_baseline';
    case REVERTED             = 'reverted';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.ci_drift_status.label.' . $this->value, [], $locale);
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

