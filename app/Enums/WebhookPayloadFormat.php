<?php
declare(strict_types=1);

namespace App\Enums;

enum WebhookPayloadFormat: string
{
    case GENERIC_JSON = 'generic_json';
    case MS_TEAMS    = 'ms_teams';
    case SLACK       = 'slack';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.webhook_payload_format.label.' . $this->value, [], $locale);
    }
}
