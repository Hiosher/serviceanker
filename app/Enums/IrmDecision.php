<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmDecision: string
{
    case PENDING     = 'pending';
    case CONFIRMED   = 'confirmed';
    case REVOKED     = 'revoked';
    case REGULARIZED = 'regularized';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.irm_decision.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PENDING     => 'badge-warning',
            self::CONFIRMED   => 'badge-success',
            self::REVOKED     => 'badge-danger',
            self::REGULARIZED => 'badge-info',
        };
    }
}
