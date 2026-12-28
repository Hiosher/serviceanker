<?php

declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum MailQuarantineStatus: string
{
    case PENDING   = 'pending';
    case RELEASED  = 'released';
    case DISCARDED = 'discarded';
    case EXPIRED   = 'expired';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.mail_quarantine_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PENDING   => 'badge-warning',
            self::RELEASED  => 'badge-success',
            self::DISCARDED => 'badge-neutral',
            self::EXPIRED   => 'badge-danger',
        };
    }
}
