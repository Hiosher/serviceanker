<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmConnectorType: string
{
    case WEBHOOK               = 'webhook';
    case INTERNAL_SERVICEANKER = 'internal_serviceanker';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.irm_connector_type.label.' . $this->value, [], $locale);
    }

    public function isInternal(): bool
    {
        return $this === self::INTERNAL_SERVICEANKER;
    }
}
