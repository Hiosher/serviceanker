<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum ContractPolicySeverity: string
{
    case INFO     = 'info';
    case WARNING  = 'warning';
    case CRITICAL = 'critical';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.contract_policy_severity.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::CRITICAL => 'badge-danger',
            self::WARNING  => 'badge-warning',
            self::INFO     => 'badge-info',
        };
    }

    public function sortWeight(): int
    {
        return match ($this) {
            self::CRITICAL => 3,
            self::WARNING  => 2,
            self::INFO     => 1,
        };
    }
}
