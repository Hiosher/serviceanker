<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmQueueStatus: string
{
    case PENDING    = 'pending';
    case PROCESSING = 'processing';
    case COMPLETED  = 'completed';
    case FAILED     = 'failed';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.irm_queue_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PENDING    => 'badge-warning',
            self::PROCESSING => 'badge-info',
            self::COMPLETED  => 'badge-success',
            self::FAILED     => 'badge-danger',
        };
    }
}
