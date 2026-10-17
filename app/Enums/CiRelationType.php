<?php
declare(strict_types=1);

namespace App\Enums;

enum CiRelationType: string
{
    case DEPENDS_ON   = 'depends_on';
    case CONNECTS_TO  = 'connects_to';
    case RUNS_ON      = 'runs_on';
    case INSTALLED_ON = 'installed_on';
    case BACKUP_OF    = 'backup_of';

    public function label(): string
    {
        return match ($this) {
            self::DEPENDS_ON   => 'ist abhängig von (depends on)',
            self::CONNECTS_TO  => 'verbunden mit (connects to)',
            self::RUNS_ON      => 'läuft auf (runs on)',
            self::INSTALLED_ON => 'installiert auf (installed on)',
            self::BACKUP_OF    => 'Backup für (backup of)',
        };
    }
}
