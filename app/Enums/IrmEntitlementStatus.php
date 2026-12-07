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

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.irm_entitlement_status.label.' . $this->value, [], $locale);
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
