<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmQueueStatus: string
{
    case PENDING    = 'pending';
    case PROCESSING = 'processing';
    case COMPLETED  = 'completed';
    case FAILED     = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::PENDING    => 'Ausstehend',
            self::PROCESSING => 'In Bearbeitung',
            self::COMPLETED  => 'Abgeschlossen',
            self::FAILED     => 'Fehlgeschlagen',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PENDING    => 'badge-warning',
            self::PROCESSING => 'badge-info',
            self::COMPLETED  => 'badge-success',
            self::FAILED     => 'badge-danger',
        };
    }
}
