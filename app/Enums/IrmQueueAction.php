<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmQueueAction: string
{
    case GRANT  = 'grant';
    case REVOKE = 'revoke';

    public function label(): string
    {
        return match ($this) {
            self::GRANT  => 'Berechtigung vergeben',
            self::REVOKE => 'Berechtigung entziehen',
        };
    }
}
