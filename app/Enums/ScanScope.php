<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum ScanScope: string
{
    case FULL        = 'full';
    case DELTA       = 'delta';
    case SINGLE_HOST = 'single_host';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.scan_scope.label.' . $this->value, [], $locale);
    }
}
