<?php
declare(strict_types=1);

namespace App\Enums;

enum TicketType: string
{
    case INCIDENT        = 'incident';
    case SERVICE_REQUEST = 'service_request';
    case CHANGE          = 'change';
    case PROBLEM         = 'problem';

    public function prefix(): string
    {
        return match ($this) {
            self::INCIDENT        => 'INC',
            self::SERVICE_REQUEST => 'SRQ',
            self::CHANGE          => 'CHG',
            self::PROBLEM         => 'PRB',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::INCIDENT        => 'Incident (Störung)',
            self::SERVICE_REQUEST => 'Service Request (Anfrage)',
            self::CHANGE          => 'Change (Infrastruktur-Änderung)',
            self::PROBLEM         => 'Problem (Ursachenanalyse)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::INCIDENT        => 'Incident',
            self::SERVICE_REQUEST => 'Service Request',
            self::CHANGE          => 'Change',
            self::PROBLEM         => 'Problem',
        };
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
            self::CHANGE          => 'badge-type-change',
            self::PROBLEM         => 'badge-type-problem',
        };
    }
}
