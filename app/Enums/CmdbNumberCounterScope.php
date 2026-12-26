<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;
use App\Models\CustomCiType;

enum CmdbNumberCounterScope: string
{
    public const SHARED_SCOPE_KEY = '_shared';

    case PER_TYPE = 'per_type';
    case SHARED   = 'shared';

    public function scopeKey(CiType|CustomCiType|string $ciType): string
    {
        $key = is_string($ciType) ? strtolower(trim($ciType)) : $ciType->value;
        return match ($this) {
            self::PER_TYPE => $key,
            self::SHARED   => self::SHARED_SCOPE_KEY,
        };
    }

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.cmdb_number_counter_scope.label.' . $this->value, [], $locale);
    }
}
