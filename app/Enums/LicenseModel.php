<?php
declare(strict_types=1);

namespace App\Enums;

enum LicenseModel: string
{
    case NAMED_USER       = 'named_user';
    case DEVICE           = 'device';
    case PER_CORE         = 'per_core';
    case SITE_ENTERPRISE  = 'site_enterprise';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.license_model.label.' . $this->value, [], $locale);
    }
}

