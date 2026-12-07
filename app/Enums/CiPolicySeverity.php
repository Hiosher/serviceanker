<?php
declare(strict_types=1);

namespace App\Enums;

enum CiPolicySeverity: string
{
    case INFO     = 'info';
    case WARNING  = 'warning';
    case CRITICAL = 'critical';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.ci_policy_severity.label.' . $this->value, [], $locale);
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

