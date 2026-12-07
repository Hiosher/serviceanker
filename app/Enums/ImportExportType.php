<?php
declare(strict_types=1);

namespace App\Enums;

enum ImportExportType: string
{
    case IMPORT = 'import';
    case EXPORT = 'export';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.import_export_type.label.' . $this->value, [], $locale);
    }
}
