<?php
declare(strict_types=1);

namespace App\Enums;

enum ImportMode: string
{
    case UPSERT = 'upsert';
    case INSERT_ONLY = 'insert_only';
    case UPDATE_ONLY = 'update_only';

    public function label(): string
    {
        return match ($this) {
            self::UPSERT => 'Abgleich & Aktualisierung (Upsert)',
            self::INSERT_ONLY => 'Nur neue Datensätze anlegen (Insert Only)',
            self::UPDATE_ONLY => 'Nur bestehende Datensätze aktualisieren (Update Only)',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::UPSERT => 'Legt neue Einträge an und aktualisiert bestehende anhand des Identifikators.',
            self::INSERT_ONLY => 'Erstellt ausschließlich neue Datensätze. Bereits vorhandene Identifikatoren werden abgewiesen.',
            self::UPDATE_ONLY => 'Aktualisiert ausschließlich existierende Datensätze. Unbekannte Datensätze werden ignoriert oder als Fehler markiert.',
        };
    }
}
