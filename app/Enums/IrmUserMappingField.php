<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmUserMappingField: string
{
    case EMAIL       = 'email';
    case USERNAME    = 'username';
    case EMPLOYEE_ID = 'employee_id';

    public function label(): string
    {
        return match ($this) {
            self::EMAIL       => 'E-Mail-Adresse',
            self::USERNAME    => 'Benutzername (Username)',
            self::EMPLOYEE_ID => 'Mitarbeiternummer / ID',
        };
    }
}
