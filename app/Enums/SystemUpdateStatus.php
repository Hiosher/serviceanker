<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

/**
 * Zustände einer Systemkomponente bei der lokalen Docker-Drift- und Online-Update-Prüfung (F-137).
 */
enum SystemUpdateStatus: string
{
    case UP_TO_DATE              = 'up_to_date';
    case REBUILD_REQUIRED        = 'rebuild_required';
    case UPDATE_AVAILABLE        = 'update_available';
    case IMAGE_REBUILD_AVAILABLE = 'image_rebuild_available';
    case UNCHECKED               = 'unchecked';
    case UNREACHABLE             = 'unreachable';
    case MANUAL                  = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::UP_TO_DATE              => Translator::trans('admin_settings.system.update_status_up_to_date'),
            self::REBUILD_REQUIRED        => Translator::trans('admin_settings.system.update_status_rebuild_required'),
            self::UPDATE_AVAILABLE        => Translator::trans('admin_settings.system.update_status_update_available'),
            self::IMAGE_REBUILD_AVAILABLE => Translator::trans('admin_settings.system.update_status_image_rebuild_available'),
            self::UNCHECKED               => Translator::trans('admin_settings.system.update_status_unchecked'),
            self::UNREACHABLE             => Translator::trans('admin_settings.system.update_status_unreachable'),
            self::MANUAL                  => Translator::trans('admin_settings.system.update_status_manual'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::UP_TO_DATE              => 'badge-success',
            self::REBUILD_REQUIRED        => 'badge-warning',
            self::UPDATE_AVAILABLE        => 'badge-warning',
            self::IMAGE_REBUILD_AVAILABLE => 'badge-info',
            self::UNCHECKED,
            self::UNREACHABLE,
            self::MANUAL                  => 'badge-neutral',
        };
    }

    public function isActionable(): bool
    {
        return match ($this) {
            self::REBUILD_REQUIRED,
            self::UPDATE_AVAILABLE,
            self::IMAGE_REBUILD_AVAILABLE => true,
            default                       => false,
        };
    }
}
