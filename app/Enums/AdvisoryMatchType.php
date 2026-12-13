<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum AdvisoryMatchType: string
{
    case CPE_EXACT         = 'cpe_exact';
    case PURL_EXACT        = 'purl_exact';
    case SBOM_VERSION      = 'sbom_version';
    case SAM_LICENSE       = 'sam_license';
    case CI_ATTRIBUTE      = 'ci_attribute';
    case WATCHLIST_KEYWORD = 'watchlist_keyword';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.advisory_match_type.label.' . $this->value, [], $locale);
    }
}
