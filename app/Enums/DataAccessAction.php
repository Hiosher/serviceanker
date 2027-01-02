<?php
declare(strict_types=1);

namespace App\Enums;

enum DataAccessAction: string
{
    case IMPORT = 'import';
    case EXPORT = 'export';
    case MANAGE_TEMPLATES = 'manage_templates';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.data_access_action.label.' . $this->value, [], $locale);
    }
}
