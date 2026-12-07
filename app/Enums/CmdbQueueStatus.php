<?php
declare(strict_types=1);

namespace App\Enums;

enum CmdbQueueStatus: string
{
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
    case CONFLICT = 'conflict';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.cmdb_queue_status.label.' . $this->value, [], $locale);
    }
}

