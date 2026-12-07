<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmCampaignStatus: string
{
    case ACTIVE    = 'active';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.irm_campaign_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::ACTIVE    => 'badge-info',
            self::COMPLETED => 'badge-success',
            self::CANCELLED => 'badge-neutral',
        };
    }
}
