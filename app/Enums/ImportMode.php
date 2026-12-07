<?php
declare(strict_types=1);

namespace App\Enums;

enum ImportMode: string
{
    case UPSERT = 'upsert';
    case INSERT_ONLY = 'insert_only';
    case UPDATE_ONLY = 'update_only';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.import_mode.label.' . $this->value, [], $locale);
    }

    public function description(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.import_mode.description.' . $this->value, [], $locale);
    }
}
