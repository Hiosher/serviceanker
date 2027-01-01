<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

/**
 * Schweregrad automatischer Governance- und Plausibilitäts-Befunde (F-132).
 */
enum AccessGovernanceFindingSeverity: string
{
    case CRITICAL = 'critical';
    case WARNING  = 'warning';
    case INFO     = 'info';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.access_governance_finding_severity.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::CRITICAL => 'badge-danger',
            self::WARNING  => 'badge-warning',
            self::INFO     => 'badge-info',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::CRITICAL => 1,
            self::WARNING  => 2,
            self::INFO     => 3,
        };
    }
}
