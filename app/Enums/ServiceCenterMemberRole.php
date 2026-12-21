<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

/**
 * Funktion eines Mitglieds oder einer Gruppe innerhalb eines konkreten Service-Centers (F-095).
 */
enum ServiceCenterMemberRole: string
{
    case AGENT = 'agent';
    case LEAD  = 'lead';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.service_center_member_role.label.' . $this->value, [], $locale);
    }

    public function description(?string $locale = null): string
    {
        return Translator::trans('enums.service_center_member_role.description.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::LEAD  => 'badge-primary',
            self::AGENT => 'badge-neutral',
        };
    }

    public function isLead(): bool
    {
        return $this === self::LEAD;
    }
}
