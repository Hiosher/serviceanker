<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Backed Enum für 1-Klick-Voreinstellungen der Benachrichtigungen (F-038).
 */
enum NotificationPreset: string
{
    case URGENT_ONLY = 'urgent_only';
    case MY_WORK     = 'my_work';
    case ALL         = 'all';
    case NONE        = 'none';
    case CUSTOM      = 'custom';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.notification_preset.label.' . $this->value, [], $locale);
    }

    public function description(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.notification_preset.description.' . $this->value, [], $locale);
    }
}

