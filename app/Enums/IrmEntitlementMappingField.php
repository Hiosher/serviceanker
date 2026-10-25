<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmEntitlementMappingField: string
{
    case IDENTIFIER = 'identifier';
    case NAME       = 'name';

    public function label(): string
    {
        return match ($this) {
            self::IDENTIFIER => 'Technischer Bezeichner (identifier / Gruppe / Rollen-Key)',
            self::NAME       => 'Berechtigungsname (name / Klartext)',
        };
    }
}
