<?php
declare(strict_types=1);

namespace App\Enums;

enum CiBaselineStatus: string
{
    case DRAFT      = 'draft';
    case APPROVED   = 'approved';
    case ACTIVE     = 'active';
    case SUPERSEDED = 'superseded';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.ci_baseline_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::DRAFT      => 'badge-neutral',
            self::APPROVED   => 'badge-info',
            self::ACTIVE     => 'badge-success',
            self::SUPERSEDED => 'badge-neutral',
        };
    }
}

