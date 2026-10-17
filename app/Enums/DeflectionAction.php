<?php
declare(strict_types=1);

namespace App\Enums;

enum DeflectionAction: string
{
    case RESOLVED_BY_KB   = 'resolved_by_kb';
    case SERVICE_SELECTED = 'service_selected';
    case INCIDENT_CREATED = 'incident_created';
    case ABANDONED        = 'abandoned';

    public function label(): string
    {
        return match ($this) {
            self::RESOLVED_BY_KB   => 'Gelöst durch Wissensdatenbank (Deflected)',
            self::SERVICE_SELECTED => 'Katalog-Service ausgewählt',
            self::INCIDENT_CREATED => 'Störungsmeldung eröffnet (Incident)',
            self::ABANDONED        => 'Suche ohne Aktion abgebrochen',
        };
    }
}
