<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum SoftwareComponentSource: string
{
    case MANUAL         = 'manual';
    case DISCOVERY      = 'discovery';
    case SBOM_CYCLONEDX = 'sbom_cyclonedx';
    case SBOM_SPDX      = 'sbom_spdx';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.software_component_source.label.' . $this->value, [], $locale);
    }
}
