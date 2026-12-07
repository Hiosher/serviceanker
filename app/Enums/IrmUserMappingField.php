<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmUserMappingField: string
{
    case EMAIL       = 'email';
    case USERNAME    = 'username';
    case EMPLOYEE_ID = 'employee_id';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.irm_user_mapping_field.label.' . $this->value, [], $locale);
    }
}
