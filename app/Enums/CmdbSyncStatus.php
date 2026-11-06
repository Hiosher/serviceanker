<?php
declare(strict_types=1);

namespace App\Enums;

enum CmdbSyncStatus: string
{
    case SYNCED = 'synced';
    case PENDING_WRITEBACK = 'pending_writeback';
    case CONFLICT = 'conflict';
    case ERROR = 'error';

    public function label(): string
    {
        return match ($this) {
            self::SYNCED => 'Synchronisiert',
            self::PENDING_WRITEBACK => 'Ausstehender Write-Back',
            self::CONFLICT => 'Synchronisationskonflikt',
            self::ERROR => 'Fehlerhaft',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::SYNCED => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-400',
            self::PENDING_WRITEBACK => 'bg-amber-100 text-amber-800 dark:bg-amber-950/40 dark:text-amber-400',
            self::CONFLICT => 'bg-rose-100 text-rose-800 dark:bg-rose-950/40 dark:text-rose-400',
            self::ERROR => 'bg-red-100 text-red-800 dark:bg-red-950/40 dark:text-red-400',
        };
    }
}

