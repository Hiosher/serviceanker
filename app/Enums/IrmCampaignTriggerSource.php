<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum IrmCampaignTriggerSource: string
{
    case MANUAL    = 'manual';
    case SCHEDULED = 'scheduled';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.irm_campaign_trigger_source.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::MANUAL    => 'badge-neutral',
            self::SCHEDULED => 'badge-info',
        };
    }
}
