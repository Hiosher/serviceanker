<?php
declare(strict_types=1);

namespace App\Enums;

enum TicketType: string
{
    case INCIDENT        = 'incident';
    case SERVICE_REQUEST = 'service_request';
    case PROBLEM         = 'problem';

    public function prefix(): string
    {
        return match ($this) {
            self::INCIDENT        => 'INC',
            self::SERVICE_REQUEST => 'SRQ',
            self::PROBLEM         => 'PRB',
        };
    }

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.ticket_type.label.' . $this->value, [], $locale);
    }

    public function shortLabel(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.ticket_type.short_label.' . $this->value, [], $locale);
    }

    public function requiresCatalogItem(): bool
    {
        return $this === self::SERVICE_REQUEST;
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::INCIDENT        => 'badge-type-incident',
            self::SERVICE_REQUEST => 'badge-type-request',
            self::PROBLEM         => 'badge-type-problem',
        };
    }
}
