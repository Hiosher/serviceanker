<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmEntitlementStatus: string
{
    case ACTIVE               = 'active';
    case PENDING_PROVISIONING = 'pending_provisioning';
    case PENDING_REVOCATION   = 'pending_revocation';
    case REVOKED              = 'revoked';
    case EXPIRED              = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE               => 'Aktiv',
            self::PENDING_PROVISIONING => 'Wartet auf Provisionierung',
            self::PENDING_REVOCATION   => 'Wartet auf Entzug',
            self::REVOKED              => 'Entzogen',
            self::EXPIRED              => 'Abgelaufen',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::ACTIVE               => 'badge-success',
            self::PENDING_PROVISIONING => 'badge-warning',
            self::PENDING_REVOCATION   => 'badge-warning',
            self::REVOKED              => 'badge-danger',
            self::EXPIRED              => 'badge-neutral',
        };
    }

    public function isRevokedOrExpired(): bool
    {
        return $this === self::REVOKED || $this === self::EXPIRED;
    }
}
