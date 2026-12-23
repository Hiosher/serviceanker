<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum CiAccessControlStatus: string
{
    case UNKNOWN = 'unknown';
    case YES     = 'yes';
    case NO      = 'no';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.ci_access_control_status.label.' . $this->value, [], $locale);
    }

    public function shortLabel(?string $locale = null): string
    {
        return Translator::trans('enums.ci_access_control_status.short_label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::YES     => 'badge-success',
            self::UNKNOWN => 'badge-warning',
            self::NO      => 'badge-neutral',
        };
    }

    public function allowsRecertification(): bool
    {
        return $this !== self::NO;
    }
}
