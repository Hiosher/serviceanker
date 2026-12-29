<?php
declare(strict_types=1);

namespace App\Enums;

/**
 * Unterstützte Einzelschritte einer 1-Klick-Aktions-Makrokette (F-032).
 */
enum MacroActionType: string
{
    case SET_STATUS              = 'set_status';
    case ASSIGN_USER             = 'assign_user';
    case SET_PRIORITY            = 'set_priority';
    case ADD_COMMENT             = 'add_comment';
    case SEND_EMAIL              = 'send_email';
    case TRANSFER_SERVICE_CENTER = 'transfer_service_center';
    case SET_FOLLOW_UP           = 'set_follow_up';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.macro_action_type.label.' . $this->value, [], $locale);
    }

    public function description(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.macro_action_type.description.' . $this->value, [], $locale);
    }

    public function icon(): string
    {
        return match ($this) {
            self::SET_STATUS              => 'rotate-ccw',
            self::ASSIGN_USER             => 'user',
            self::SET_PRIORITY            => 'sliders',
            self::ADD_COMMENT             => 'file-text',
            self::SEND_EMAIL              => 'mail',
            self::TRANSFER_SERVICE_CENTER => 'corner-up-right',
            self::SET_FOLLOW_UP           => 'clock',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::SET_STATUS              => 'badge-primary',
            self::ASSIGN_USER             => 'badge-info',
            self::SET_PRIORITY            => 'badge-warning',
            self::ADD_COMMENT             => 'badge-neutral',
            self::SEND_EMAIL              => 'badge-success',
            self::TRANSFER_SERVICE_CENTER => 'badge-warning',
            self::SET_FOLLOW_UP           => 'badge-info',
        };
    }
}

