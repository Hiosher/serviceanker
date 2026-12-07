<?php
declare(strict_types=1);

namespace App\Enums;

enum KedbStatus: string
{
    case OPEN                 = 'open';
    case WORKAROUND_AVAILABLE = 'workaround_available';
    case PERMANENTLY_FIXED    = 'permanently_fixed';
    case CLOSED               = 'closed';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.kedb_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::OPEN                 => 'badge-warning',
            self::WORKAROUND_AVAILABLE => 'badge-info',
            self::PERMANENTLY_FIXED    => 'badge-success',
            self::CLOSED               => 'badge-neutral',
        };
    }
}
