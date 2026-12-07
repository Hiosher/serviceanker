<?php
declare(strict_types=1);

namespace App\Enums;

enum ContractStatus: string
{
    case ACTIVE      = 'active';
    case TERMINATING = 'terminating';
    case EXPIRED     = 'expired';
    case CANCELLED   = 'cancelled';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.contract_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::ACTIVE      => 'badge-success',
            self::TERMINATING => 'badge-warning',
            self::EXPIRED     => 'badge-danger',
            self::CANCELLED   => 'badge-neutral',
        };
    }
}

