<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum CmdbNumberField: string
{
    case CI_NUMBER = 'ci_number';
    case ASSET_TAG = 'asset_tag';

    public function maxLength(): int
    {
        return match ($this) {
            self::CI_NUMBER => 32,
            self::ASSET_TAG => 60,
        };
    }

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.cmdb_number_field.label.' . $this->value, [], $locale);
    }
}
