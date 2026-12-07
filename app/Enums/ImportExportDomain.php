<?php
declare(strict_types=1);

namespace App\Enums;

enum ImportExportDomain: string
{
    case CMDB = 'cmdb';
    case IRM = 'irm';
    case KNOWLEDGE = 'knowledge';
    case USERS = 'users';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.import_export_domain.label.' . $this->value, [], $locale);
    }
}
