<?php
declare(strict_types=1);

namespace App\Enums;

enum IrmConnectorAuthType: string
{
    case NONE           = 'none';
    case BEARER         = 'bearer';
    case API_KEY_HEADER = 'api_key_header';
    case HMAC_SHA256    = 'hmac_sha256';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.irm_connector_auth_type.label.' . $this->value, [], $locale);
    }

    public function requiresSecret(): bool
    {
        return $this !== self::NONE;
    }
}
