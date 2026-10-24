<?php
declare(strict_types=1);

namespace App\Enums;

enum ImportExportDomain: string
{
    case CMDB = 'cmdb';
    case IRM = 'irm';
    case KNOWLEDGE = 'knowledge';
    case USERS = 'users';

    public function label(): string
    {
        return match ($this) {
            self::CMDB => 'Inventar (CMDB)',
            self::IRM => 'Identitäten & Berechtigungen (IRM)',
            self::KNOWLEDGE => 'Wissensdatenbank (Knowledge)',
            self::USERS => 'Benutzer & Konten',
        };
    }
}
