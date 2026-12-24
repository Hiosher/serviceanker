<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;
use DateTimeImmutable;

enum CmdbNumberResetPeriod: string
{
    case NEVER   = 'never';
    case YEARLY  = 'yearly';
    case MONTHLY = 'monthly';

    public function periodKey(DateTimeImmutable $date): string
    {
        return match ($this) {
            self::NEVER   => 'all',
            self::YEARLY  => $date->format('Y'),
            self::MONTHLY => $date->format('Y-m'),
        };
    }

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.cmdb_number_reset_period.label.' . $this->value, [], $locale);
    }
}
