<?php
declare(strict_types=1);

namespace App\Enums;

enum CmdbSyncMode: string
{
    case READ_ONLY = 'read_only';
    case BIDIRECTIONAL = 'bidirectional';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.cmdb_sync_mode.label.' . $this->value, [], $locale);
    }
}

