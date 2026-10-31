<?php
declare(strict_types=1);

namespace App\Enums;

/**
 * Unterstützte Einzelschritte einer 1-Klick-Aktions-Makrokette (F-032).
 */
enum MacroActionType: string
{
    case SET_STATUS              = 'set_status';
    case ASSIGN_USER             = 'assign_user';
    case SET_PRIORITY            = 'set_priority';
    case ADD_COMMENT             = 'add_comment';
    case SEND_EMAIL              = 'send_email';
    case TRANSFER_SERVICE_CENTER = 'transfer_service_center';

    public function label(): string
    {
        return match ($this) {
            self::SET_STATUS              => 'Ticket-Status ändern',
            self::ASSIGN_USER             => 'Bearbeiter zuweisen',
            self::SET_PRIORITY            => 'Priorität & SLA ändern',
            self::ADD_COMMENT             => 'Kommentar / Notiz einfügen',
            self::SEND_EMAIL              => 'E-Mail an Melder / Empfänger senden',
            self::TRANSFER_SERVICE_CENTER => 'An Service-Center übergeben',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SET_STATUS              => 'Setzt den Ticket-Status unter Einhaltung der ITIL-State-Machine (inkl. optionaler Lösungszusammenfassung).',
            self::ASSIGN_USER             => 'Weist das Ticket dem ausführenden Bearbeiter ("Mir selbst"), einem bestimmten Agenten oder niemandem zu.',
            self::SET_PRIORITY            => 'Übersteuert Auswirkung (Impact) und Dringlichkeit (Urgency) samt Neuberechnung der Priorität.',
            self::ADD_COMMENT             => 'Fügt einen öffentlichen Kommentar oder eine interne Agenten-Notiz mit aufgelösten Platzhaltern hinzu.',
            self::SEND_EMAIL              => 'Versendet eine ausgehende E-Mail mit aufgelösten Platzhaltern über das Service-Center-Postfach.',
            self::TRANSFER_SERVICE_CENTER => 'Übergibt das Ticket revisionssicher an ein anderes Service-Center.',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::SET_STATUS              => 'rotate-ccw',
            self::ASSIGN_USER             => 'user',
            self::SET_PRIORITY            => 'sliders',
            self::ADD_COMMENT             => 'file-text',
            self::SEND_EMAIL              => 'mail',
            self::TRANSFER_SERVICE_CENTER => 'corner-up-right',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::SET_STATUS              => 'badge-primary',
            self::ASSIGN_USER             => 'badge-info',
            self::SET_PRIORITY            => 'badge-warning',
            self::ADD_COMMENT             => 'badge-neutral',
            self::SEND_EMAIL              => 'badge-success',
            self::TRANSFER_SERVICE_CENTER => 'badge-warning',
        };
    }
}

