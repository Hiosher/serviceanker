<?php
declare(strict_types=1);

namespace App\Enums;

enum ExportFormat: string
{
    case CSV = 'csv';
    case PDF = 'pdf';
    case JSON = 'json';

    public function mimeType(): string
    {
        return match ($this) {
            self::CSV => 'text/csv; charset=UTF-8',
            self::PDF => 'text/html; charset=UTF-8', // Revisionssicheres Druck-/PDF-Format
            self::JSON => 'application/json; charset=UTF-8',
        };
    }

    public function fileExtension(): string
    {
        return match ($this) {
            self::CSV => 'csv',
            self::PDF => 'html',
            self::JSON => 'json',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::CSV => 'CSV (Trennzeichen-getrennt)',
            self::PDF => 'PDF / Druckversion',
            self::JSON => 'JSON (Strukturiertes Datenformat)',
        };
    }
}
