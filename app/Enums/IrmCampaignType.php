<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmCampaignType: string
{
    case SOLL_SOLL = 'soll_soll';
    case SOLL_IST  = 'soll_ist';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.irm_campaign_type.label.' . $this->value, [], $locale);
    }

    public function shortLabel(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.irm_campaign_type.short_label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::SOLL_SOLL => 'badge-neutral',
            self::SOLL_IST  => 'badge-primary',
        };
    }
}
