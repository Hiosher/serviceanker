<?php
declare(strict_types=1);

namespace App\Enums;

enum ImportTransactionMode: string
{
    case ROLLBACK_ON_ERROR = 'rollback_on_error';
    case SKIP_ERRORS = 'skip_errors';

    public function label(): string
    {
        return match ($this) {
            self::ROLLBACK_ON_ERROR => 'Strikte Transaktion (All-or-Nothing / Rollback bei Fehlern)',
            self::SKIP_ERRORS => 'Fehlerhafte Zeilen überspringen (Best-Effort mit Fehlerprotokoll)',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ROLLBACK_ON_ERROR => 'Bricht den gesamten Import ab und stellt den Ursprungszustand wieder her, sobald mindestens ein Datensatz fehlerhaft ist (Standard).',
            self::SKIP_ERRORS => 'Importiert alle validen Datensätze und erzeugt eine herunterladbare Fehler-Datei mit den abgewiesenen Zeilen.',
        };
    }
}
