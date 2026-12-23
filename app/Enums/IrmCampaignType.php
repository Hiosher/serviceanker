<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmCampaignType: string
{
    case SOLL_SOLL = 'soll_soll';
    case SOLL_IST  = 'soll_ist';
    case COMBINED  = 'combined';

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
            self::COMBINED  => 'badge-info',
        };
    }

    public function requiresSnapshot(): bool
    {
        return $this === self::SOLL_IST || $this === self::COMBINED;
    }

    public function isCombined(): bool
    {
        return $this === self::COMBINED;
    }

    public function initialPhase(): IrmCampaignPhase
    {
        return $this === self::SOLL_IST ? IrmCampaignPhase::SOLL_IST : IrmCampaignPhase::SOLL_SOLL;
    }
}
