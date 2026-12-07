<?php
declare(strict_types=1);

namespace App\Enums;

enum ImportJobStatus: string
{
    case PREVIEWED = 'previewed';
    case RUNNING = 'running';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
    case ROLLED_BACK = 'rolled_back';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.import_job_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PREVIEWED => 'badge-info',
            self::RUNNING => 'badge-warning',
            self::COMPLETED => 'badge-success',
            self::FAILED => 'badge-danger',
            self::ROLLED_BACK => 'badge-danger',
        };
    }
}
