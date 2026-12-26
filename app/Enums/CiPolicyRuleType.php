<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum CiPolicyRuleType: string
{
    case MISSING_OWNER          = 'missing_owner';
    case MISSING_RELATIONSHIP   = 'missing_relationship';
    case UNLINKED_CONTRACT      = 'unlinked_contract';
    case LIFECYCLE_STALE        = 'lifecycle_stale';
    case INACTIVE_OWNER         = 'inactive_owner';
    case MISSING_FIELD          = 'missing_field';
    case MISSING_BASELINE       = 'missing_baseline';
    case OPEN_DRIFT             = 'open_drift';
    case UNKNOWN_ACCESS_CONTROL = 'unknown_access_control';
    case EXPOSED_CRITICAL_CI    = 'exposed_critical_ci';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.ci_policy_rule_type.label.' . $this->value, [], $locale);
    }

    public function description(?string $locale = null): string
    {
        return Translator::trans('enums.ci_policy_rule_type.description.' . $this->value, [], $locale);
    }

    /**
     * Gibt den Parametermodus für den Regel-Baukasten zurück:
     * 'days', 'field', 'exposure_safeguards' oder 'none'.
     */
    public function parameterMode(): string
    {
        return match ($this) {
            self::LIFECYCLE_STALE,
            self::OPEN_DRIFT          => 'days',
            self::MISSING_FIELD       => 'field',
            self::EXPOSED_CRITICAL_CI => 'exposure_safeguards',
            default                   => 'none',
        };
    }

    public function defaultDays(): ?int
    {
        return match ($this) {
            self::LIFECYCLE_STALE => 180,
            self::OPEN_DRIFT      => 0,
            default               => null,
        };
    }

    public function minDays(): int
    {
        return match ($this) {
            self::LIFECYCLE_STALE => 1,
            default               => 0,
        };
    }
}
