<?php
declare(strict_types=1);

namespace App\Enums;

enum CmdbConflictStatus: string
{
    case OPEN = 'open';
    case RESOLVED_LOCAL = 'resolved_local';
    case RESOLVED_REMOTE = 'resolved_remote';
    case IGNORED = 'ignored';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.cmdb_conflict_status.label.' . $this->value, [], $locale);
    }
}

