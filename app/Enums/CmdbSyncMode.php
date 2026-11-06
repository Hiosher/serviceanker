<?php
declare(strict_types=1);

namespace App\Enums;

enum CmdbSyncMode: string
{
    case READ_ONLY = 'read_only';
    case BIDIRECTIONAL = 'bidirectional';

    public function label(): string
    {
        return match ($this) {
            self::READ_ONLY => 'Nur Lesen (Inbound-Sync)',
            self::BIDIRECTIONAL => 'Bidirektional (Inbound & Outbound Write-Back)',
        };
    }
}

