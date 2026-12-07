<?php
declare(strict_types=1);

namespace App\Enums;

/**
 * Risikostufe eines Changes (ITIL Change Enablement).
 */
enum ChangeRiskLevel: string
{
    case LOW      = 'low';
    case MEDIUM   = 'medium';
    case HIGH     = 'high';
    case CRITICAL = 'critical';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.change_risk_level.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::LOW      => 'badge-success',
            self::MEDIUM   => 'badge-info',
            self::HIGH     => 'badge-warning',
            self::CRITICAL => 'badge-danger',
        };
    }
}
