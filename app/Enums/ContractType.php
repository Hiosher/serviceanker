<?php
declare(strict_types=1);

namespace App\Enums;

enum ContractType: string
{
    case MAINTENANCE = 'maintenance';
    case LEASING     = 'leasing';
    case SAAS        = 'saas';
    case FRAMEWORK   = 'framework';
    case SUPPORT     = 'support';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.contract_type.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::MAINTENANCE => 'badge-info',
            self::LEASING     => 'badge-primary',
            self::SAAS        => 'badge-warning',
            self::FRAMEWORK   => 'badge-neutral',
            self::SUPPORT     => 'badge-secondary',
        };
    }
}

