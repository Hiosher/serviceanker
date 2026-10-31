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

    public function label(): string
    {
        return match ($this) {
            self::MAINTENANCE => 'Wartungsvertrag',
            self::LEASING     => 'Leasingvertrag',
            self::SAAS        => 'SaaS-Abonnement',
            self::FRAMEWORK   => 'Rahmenvertrag',
            self::SUPPORT     => 'Supportvereinbarung',
        };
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

