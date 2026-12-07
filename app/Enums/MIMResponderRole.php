<?php
declare(strict_types=1);

namespace App\Enums;

enum MIMResponderRole: string
{
    case COMMANDER      = 'commander';
    case TECH_LEAD      = 'tech_lead';
    case COMMUNICATIONS = 'communications';
    case SCRIBE         = 'scribe';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.mim_responder_role.label.' . $this->value, [], $locale);
    }

    public function description(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.mim_responder_role.description.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::COMMANDER      => 'badge-danger',
            self::TECH_LEAD      => 'badge-primary',
            self::COMMUNICATIONS => 'badge-info',
            self::SCRIBE         => 'badge-warning',
        };
    }
}
