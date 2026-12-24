<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum CmdbNumberCounterScope: string
{
    public const SHARED_SCOPE_KEY = '_shared';

    case PER_TYPE = 'per_type';
    case SHARED   = 'shared';

    public function scopeKey(CiType $ciType): string
    {
        return match ($this) {
            self::PER_TYPE => $ciType->value,
            self::SHARED   => self::SHARED_SCOPE_KEY,
        };
    }

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.cmdb_number_counter_scope.label.' . $this->value, [], $locale);
    }
}
