<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum ContractDocumentCategory: string
{
    case MAIN_CONTRACT            = 'main_contract';
    case ADDENDUM                 = 'addendum';
    case SLA                      = 'sla';
    case AVV_GDPR                 = 'avv_gdpr';
    case TOMS_SECURITY            = 'toms_security';
    case TERMINATION_CONFIRMATION = 'termination_confirmation';
    case OFFER_PRICING            = 'offer_pricing';
    case OTHER                    = 'other';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.contract_document_category.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::MAIN_CONTRACT            => 'badge-primary',
            self::ADDENDUM                 => 'badge-info',
            self::SLA                      => 'badge-info',
            self::AVV_GDPR                 => 'badge-warning',
            self::TOMS_SECURITY            => 'badge-warning',
            self::TERMINATION_CONFIRMATION => 'badge-danger',
            self::OFFER_PRICING            => 'badge-success',
            self::OTHER                    => 'badge-neutral',
        };
    }
}
