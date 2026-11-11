<?php
declare(strict_types=1);

namespace App\Enums;

enum ProcurementPauseReason: string
{
    case CLARIFICATION   = 'clarification';
    case APPLICANT_TASK  = 'applicant_task';
    case MAINTENANCE     = 'maintenance';

    public function label(): string
    {
        return match ($this) {
            self::CLARIFICATION  => 'Offene Rückfrage an Antragsteller',
            self::APPLICANT_TASK => 'Aktive Aufgabe / Gate beim Antragsteller',
            self::MAINTENANCE    => 'Wartungsfenster / Systemruhe',
        };
    }
}
