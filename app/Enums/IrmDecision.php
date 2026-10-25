<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmDecision: string
{
    case PENDING     = 'pending';
    case CONFIRMED   = 'confirmed';
    case REVOKED     = 'revoked';
    case REGULARIZED = 'regularized';

    public function label(): string
    {
        return match ($this) {
            self::PENDING     => 'Ausstehend',
            self::CONFIRMED   => 'Bestätigt',
            self::REVOKED     => 'Entzogen',
            self::REGULARIZED => 'Legitimiert (Ausnahme)',
        };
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
