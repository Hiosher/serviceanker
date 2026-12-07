<?php
declare(strict_types=1);

namespace App\Enums;

enum DeflectionAction: string
{
    case RESOLVED_BY_KB   = 'resolved_by_kb';
    case SERVICE_SELECTED = 'service_selected';
    case INCIDENT_CREATED = 'incident_created';
    case ABANDONED        = 'abandoned';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.deflection_action.label.' . $this->value, [], $locale);
    }
}
