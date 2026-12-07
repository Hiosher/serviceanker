<?php
declare(strict_types=1);

namespace App\Enums;

/**
 * Fachliche Change-Kategorie zur Unterteilung in Release, Update, Wartung und Notfallpatch.
 */
enum ChangeCategory: string
{
    case RELEASE         = 'release';
    case UPDATE          = 'update';
    case MAINTENANCE     = 'maintenance';
    case EMERGENCY_PATCH = 'emergency_patch';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.change_category.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::RELEASE         => 'badge-primary',
            self::UPDATE          => 'badge-info',
            self::MAINTENANCE     => 'badge-neutral',
            self::EMERGENCY_PATCH => 'badge-danger',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::RELEASE         => 'rocket',
            self::UPDATE          => 'refresh',
            self::MAINTENANCE     => 'tool',
            self::EMERGENCY_PATCH => 'zap',
        };
    }

    public function allowsFastTrack(): bool
    {
        return $this === self::EMERGENCY_PATCH;
    }
}
