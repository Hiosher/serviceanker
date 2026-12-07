<?php
declare(strict_types=1);

namespace App\Enums;

enum CiPolicyRuleType: string
{
    case MISSING_OWNER        = 'missing_owner';
    case MISSING_RELATIONSHIP = 'missing_relationship';
    case UNLINKED_CONTRACT    = 'unlinked_contract';
    case LIFECYCLE_STALE      = 'lifecycle_stale';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.ci_policy_rule_type.label.' . $this->value, [], $locale);
    }
}

