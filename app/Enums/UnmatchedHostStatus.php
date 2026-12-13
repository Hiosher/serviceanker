<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum UnmatchedHostStatus: string
{
    case PENDING    = 'pending';
    case LINKED     = 'linked';
    case CI_CREATED = 'ci_created';
    case IGNORED    = 'ignored';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.unmatched_host_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PENDING    => 'badge-warning',
            self::LINKED, self::CI_CREATED => 'badge-success',
            self::IGNORED    => 'badge-neutral',
        };
    }
}
