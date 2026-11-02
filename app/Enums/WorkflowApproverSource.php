<?php
declare(strict_types=1);

namespace App\Enums;

enum WorkflowApproverSource: string
{
    case ROLE = 'role';
    case CI_OWNER = 'ci_owner';
    case USER = 'user';
    case IRM_POSITION = 'irm_position';
    case CUSTOM_GROUP = 'custom_group';
    case LDAP_GROUP = 'ldap_group';

    public function label(): string
    {
        return match ($this) {
            self::ROLE => 'Rolle (RBAC)',
            self::CI_OWNER => 'CI-Dataowner aus CMDB',
            self::USER => 'Fester Benutzer',
            self::IRM_POSITION => 'IRM-Stelle (Organisatorische Stelle)',
            self::CUSTOM_GROUP => 'Berechtigungsgruppe (ServiceAnker)',
            self::LDAP_GROUP => 'LDAP-Gruppe',
        };
    }
}
