<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum ContractPolicyRuleType: string
{
    case EXPIRED_WHILE_ACTIVE              = 'expired_while_active';
    case CANCELLATION_DEADLINE_APPROACHING = 'cancellation_deadline_approaching';
    case INACTIVE_RESPONSIBLE_USER         = 'inactive_responsible_user';
    case MISSING_DOCUMENT                  = 'missing_document';
    case DECOMMISSIONED_ASSET_LINKED       = 'decommissioned_asset_linked';
    case MISSING_COST_AMOUNT               = 'missing_cost_amount';
    case STALE_CONTRACT_REVIEW             = 'stale_contract_review';
    case LICENSE_NON_COMPLIANT             = 'license_non_compliant';
    case UNLINKED_CONTRACT                 = 'unlinked_contract';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.contract_policy_rule_type.label.' . $this->value, [], $locale);
    }

    public function description(?string $locale = null): string
    {
        return Translator::trans('enums.contract_policy_rule_type.description.' . $this->value, [], $locale);
    }

    /**
     * Gibt den Parametermodus für den Regel-Baukasten zurück ('days', 'document_category' oder 'none').
     */
    public function parameterMode(): string
    {
        return match ($this) {
            self::CANCELLATION_DEADLINE_APPROACHING,
            self::STALE_CONTRACT_REVIEW => 'days',
            self::MISSING_DOCUMENT      => 'document_category',
            default                     => 'none',
        };
    }

    public function defaultDays(): ?int
    {
        return match ($this) {
            self::CANCELLATION_DEADLINE_APPROACHING => 30,
            self::STALE_CONTRACT_REVIEW             => 365,
            default                                 => null,
        };
    }
}
