<?php
declare(strict_types=1);

namespace App\Enums;

enum CmdbQueueStatus: string
{
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
    case CONFLICT = 'conflict';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Ausstehend',
            self::PROCESSING => 'In Verarbeitung',
            self::COMPLETED => 'Erfolgreich übertragen',
            self::FAILED => 'Fehlgeschlagen',
            self::CONFLICT => 'Konflikt',
        };
    }
}

