<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmEntitlementMappingField: string
{
    case IDENTIFIER = 'identifier';
    case NAME       = 'name';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.irm_entitlement_mapping_field.label.' . $this->value, [], $locale);
    }
}
