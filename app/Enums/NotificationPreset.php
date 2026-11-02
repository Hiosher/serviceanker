<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Backed Enum für 1-Klick-Voreinstellungen der Benachrichtigungen (F-038).
 */
enum NotificationPreset: string
{
    case URGENT_ONLY = 'urgent_only';
    case MY_WORK     = 'my_work';
    case ALL         = 'all';
    case NONE        = 'none';
    case CUSTOM      = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::URGENT_ONLY => 'Nur Notfälle & Zuweisungen',
            self::MY_WORK     => 'Standard (Meine Vorgänge)',
            self::ALL         => 'Vollständiger Feed (Alles)',
            self::NONE        => 'Keine E-Mails (Stumm)',
            self::CUSTOM      => 'Individuell angepasst',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::URGENT_ONLY => 'Empfohlen für 2nd/3rd-Level: Nur Zuweisungen an mich, SLA-Eskalationen, Genehmigungsanträge und Major Incidents.',
            self::MY_WORK     => 'Empfohlen für aktive Bearbeiter: Alle Vorgänge, bei denen ich Bearbeiter, Melder oder Genehmiger bin.',
            self::ALL         => 'Alle Benachrichtigungen inklusive Center-Transfers und Statusänderungen aktivieren.',
            self::NONE        => 'E-Mail-Benachrichtigungen vollständig deaktivieren (außer sicherheitsrelevante System-Mails).',
            self::CUSTOM      => 'Benutzerdefinierte Auswahl einzelner Benachrichtigungs-Ereignisse.',
        };
    }
}

