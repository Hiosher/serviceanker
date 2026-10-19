<?php
declare(strict_types=1);

namespace App\Enums;

enum WorkflowApproverSource: string
{
    case ROLE = 'role';
    case CI_OWNER = 'ci_owner';
    case USER = 'user';

    public function label(): string
    {
        return match ($this) {
            self::ROLE => 'Rolle (RBAC)',
            self::CI_OWNER => 'CI-Dataowner aus CMDB',
            self::USER => 'Fester Benutzer',
        };
    }
}
