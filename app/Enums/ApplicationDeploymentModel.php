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

    public function label(): string
    {
        return match ($this) {
            self::SAAS           => 'Cloud / SaaS (Software-as-a-Service)',
            self::ON_PREMISE     => 'On-Premise (Eigenes Rechenzentrum)',
            self::HYBRID         => 'Hybrid (Lokaler Server + Cloud-Dienste)',
            self::DESKTOP_CLIENT => 'Lokale Arbeitsplatz-Software (Fat Client)',
            self::MOBILE_APP     => 'Mobile Applikation (iOS / Android)',
        };
    }
}

