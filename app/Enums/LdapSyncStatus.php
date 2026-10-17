<?php

declare(strict_types=1);

namespace App\Enums;

enum LdapSyncStatus: string
{
    case SUCCESS = 'success';
    case WARNING = 'warning';
    case FAILED = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::SUCCESS => 'Erfolgreich',
            self::WARNING => 'Mit Warnungen abgeschlossen',
            self::FAILED => 'Fehlgeschlagen',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::SUCCESS => 'badge-success',
            self::WARNING => 'badge-warning',
            self::FAILED => 'badge-danger',
        };
    }
}
