<?php
declare(strict_types=1);

namespace App\Enums;

enum CiDriftType: string
{
    case UNAUTHORIZED_CHANGE  = 'unauthorized_change';
    case BASELINE_DIVERGENCE  = 'baseline_divergence';
    case MISSING_CI           = 'missing_ci';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.ci_drift_type.label.' . $this->value, [], $locale);
    }
}

