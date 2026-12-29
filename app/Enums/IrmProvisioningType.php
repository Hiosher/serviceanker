<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmProvisioningType: string
{
    case LDAP_GROUP            = 'ldap_group';
    case MANUAL_TICKET         = 'manual_ticket';
    case WEBHOOK               = 'webhook';
    case INTERNAL_SERVICEANKER = 'internal_serviceanker';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.irm_provisioning_type.label.' . $this->value, [], $locale);
    }

    public function isInternalServiceAnker(): bool
    {
        return $this === self::INTERNAL_SERVICEANKER;
    }
}
