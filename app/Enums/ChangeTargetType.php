<?php
declare(strict_types=1);

namespace App\Enums;

/**
 * Entweder-Oder-Zielzuordnung eines Changes:
 * Entweder auf 1..n CMDB-Assets ODER auf einen verwaltbaren Ausbringungstyp.
 */
enum ChangeTargetType: string
{
    case CMDB_ASSETS     = 'cmdb_assets';
    case DEPLOYMENT_TYPE = 'deployment_type';

    public function label(): string
    {
        return match ($this) {
            self::CMDB_ASSETS     => 'CMDB-Assets (1..n)',
            self::DEPLOYMENT_TYPE => 'Ausbringungstyp',
        };
    }
}
