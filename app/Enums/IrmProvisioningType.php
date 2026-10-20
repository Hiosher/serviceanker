<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmProvisioningType: string
{
    case LDAP_GROUP    = 'ldap_group';
    case MANUAL_TICKET = 'manual_ticket';
    case WEBHOOK       = 'webhook';

    public function label(): string
    {
        return match ($this) {
            self::LDAP_GROUP    => 'LDAP / Active Directory Gruppe',
            self::MANUAL_TICKET => 'Manueller Auftrag an Berechtigungsmanager',
            self::WEBHOOK       => 'REST Webhook / Externe Schnittstelle',
        };
    }
}
