<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum ScannerIntegrationMode: string
{
    case PULL        = 'pull';
    case PUSH        = 'push';
    case UPLOAD_ONLY = 'upload_only';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.scanner_integration_mode.label.' . $this->value, [], $locale);
    }
}
