<?php
declare(strict_types=1);

namespace App\Enums;

enum ImportJobStatus: string
{
    case PREVIEWED = 'previewed';
    case RUNNING = 'running';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
    case ROLLED_BACK = 'rolled_back';

    public function label(): string
    {
        return match ($this) {
            self::PREVIEWED => 'Geprüft (Vorschau)',
            self::RUNNING => 'In Ausführung',
            self::COMPLETED => 'Erfolgreich abgeschlossen',
            self::FAILED => 'Fehlgeschlagen',
            self::ROLLED_BACK => 'Zurückgerollt (Fehler)',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PREVIEWED => 'badge-info',
            self::RUNNING => 'badge-warning',
            self::COMPLETED => 'badge-success',
            self::FAILED => 'badge-danger',
            self::ROLLED_BACK => 'badge-danger',
        };
    }
}
