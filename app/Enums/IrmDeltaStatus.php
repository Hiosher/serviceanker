<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmDeltaStatus: string
{
    case CONFORM      = 'conform';
    case UNAUTHORIZED = 'unauthorized';
    case MISSING      = 'missing';
    case ORPHAN       = 'orphan';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.irm_delta_status.label.' . $this->value, [], $locale);
    }

    public function shortLabel(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.irm_delta_status.short_label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::CONFORM      => 'badge-success',
            self::UNAUTHORIZED => 'badge-danger',
            self::MISSING      => 'badge-warning',
            self::ORPHAN       => 'badge-danger',
        };
    }

    public function isHighPriority(): bool
    {
        return $this === self::UNAUTHORIZED || $this === self::ORPHAN;
    }
}
