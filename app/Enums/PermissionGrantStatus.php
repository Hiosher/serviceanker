<?php
declare(strict_types=1);

namespace App\Enums;

enum PermissionGrantStatus: string
{
    case PENDING  = 'pending';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
    case REVOKED  = 'revoked';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.permission_grant_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PENDING  => 'badge-warning',
            self::APPROVED => 'badge-success',
            self::REJECTED => 'badge-danger',
            self::REVOKED  => 'badge-neutral',
        };
    }
}
