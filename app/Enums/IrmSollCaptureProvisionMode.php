<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum IrmSollCaptureProvisionMode: string
{
    case DOCUMENT_ONLY = 'document_only';
    case PROVISION     = 'provision';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.irm_soll_capture_provision_mode.label.' . $this->value, [], $locale);
    }
}
