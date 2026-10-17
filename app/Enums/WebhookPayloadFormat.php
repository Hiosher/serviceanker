<?php
declare(strict_types=1);

namespace App\Enums;

enum WebhookPayloadFormat: string
{
    case GENERIC_JSON = 'generic_json';
    case MS_TEAMS    = 'ms_teams';
    case SLACK       = 'slack';

    public function label(): string
    {
        return match ($this) {
            self::GENERIC_JSON => 'Generic JSON (REST/Custom API)',
            self::MS_TEAMS    => 'Microsoft Teams (Connector / Adaptive Card)',
            self::SLACK       => 'Slack / Mattermost (Incoming Webhook)',
        };
    }
}
