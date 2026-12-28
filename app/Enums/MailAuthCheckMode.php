<?php

declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum MailAuthCheckMode: string
{
    case OFF    = 'off';
    case SOFT   = 'soft';
    case STRICT = 'strict';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.mail_auth_check_mode.label.' . $this->value, [], $locale);
    }
}
