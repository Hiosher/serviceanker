<?php
declare(strict_types=1);

namespace App\Enums;

enum ExportFormat: string
{
    case CSV = 'csv';
    case PDF = 'pdf';

    public function mimeType(): string
    {
        return match ($this) {
            self::CSV => 'text/csv; charset=UTF-8',
            self::PDF => 'text/html; charset=UTF-8', // Revisionssicheres Druck-/PDF-Format
        };
    }

    public function fileExtension(): string
    {
        return match ($this) {
            self::CSV => 'csv',
            self::PDF => 'html',
        };
    }
}
