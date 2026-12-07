<?php
declare(strict_types=1);

namespace App\Enums;

enum ApplicationDeploymentModel: string
{
    case SAAS           = 'saas';
    case ON_PREMISE     = 'on_premise';
    case HYBRID         = 'hybrid';
    case DESKTOP_CLIENT = 'desktop_client';
    case MOBILE_APP     = 'mobile_app';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.application_deployment_model.label.' . $this->value, [], $locale);
    }
}

