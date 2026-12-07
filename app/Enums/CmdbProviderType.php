<?php
declare(strict_types=1);

namespace App\Enums;

enum CmdbProviderType: string
{
    case IDOIT = 'idoit';
    case SNIPEIT = 'snipeit';
    case GENERIC_REST = 'generic_rest';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.cmdb_provider_type.label.' . $this->value, [], $locale);
    }
}

