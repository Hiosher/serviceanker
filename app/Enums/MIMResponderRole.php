<?php
declare(strict_types=1);

namespace App\Enums;

enum MIMResponderRole: string
{
    case COMMANDER      = 'commander';
    case TECH_LEAD      = 'tech_lead';
    case COMMUNICATIONS = 'communications';
    case SCRIBE         = 'scribe';

    public function label(): string
    {
        return match ($this) {
            self::COMMANDER      => 'Incident Commander (Leitung)',
            self::TECH_LEAD      => 'Technical Lead (Technik)',
            self::COMMUNICATIONS => 'Communications Lead (Stakeholder)',
            self::SCRIBE         => 'Scribe (Protokollant)',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::COMMANDER      => 'Trägt die operative Gesamtverantwortung, leitet den War-Room und trifft finale Entscheidungen.',
            self::TECH_LEAD      => 'Koordiniert die technische Fehleranalyse, Workarounds und Systemwiederherstellung.',
            self::COMMUNICATIONS => 'Erstellt und versendet Stakeholder-Broadcasts und pflegt die Statusseite.',
            self::SCRIBE         => 'Dokumentiert Befunde, Timeline-Ereignisse und bereitet den Post-Incident Review vor.',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::COMMANDER      => 'badge-danger',
            self::TECH_LEAD      => 'badge-primary',
            self::COMMUNICATIONS => 'badge-info',
            self::SCRIBE         => 'badge-warning',
        };
    }
}
