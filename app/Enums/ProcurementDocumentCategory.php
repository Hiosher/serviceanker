<?php
declare(strict_types=1);

namespace App\Enums;

enum ProcurementDocumentCategory: string
{
    case PRODUCT_SHEET        = 'product_sheet';
    case OFFER                = 'offer';
    case TOMS_SECURITY        = 'toms_security';
    case AVV_GDPR             = 'avv_gdpr';
    case SECURITY_CERTIFICATE = 'security_certificate';
    case ARCHITECTURE_DIAGRAM = 'architecture_diagram';
    case WORKS_COUNCIL        = 'works_council';
    case DOSSIER_PDF          = 'dossier_pdf';
    case GENERAL              = 'general';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.procurement_document_category.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::TOMS_SECURITY, self::SECURITY_CERTIFICATE => 'badge-warning',
            self::AVV_GDPR                                  => 'badge-info',
            self::OFFER                                     => 'badge-success',
            default                                         => 'badge-secondary',
        };
    }

    public function targetAudienceHint(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.procurement_document_category.target_audience_hint.' . $this->value, [], $locale);
    }
}
