<?php
declare(strict_types=1);

namespace App\Enums;

enum ImportExportType: string
{
    case IMPORT = 'import';
    case EXPORT = 'export';

    public function label(): string
    {
        return match ($this) {
            self::IMPORT => 'Import',
            self::EXPORT => 'Export',
        };
    }
}
