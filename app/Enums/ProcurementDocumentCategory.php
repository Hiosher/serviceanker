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

    public function label(): string
    {
        return match ($this) {
            self::PRODUCT_SHEET        => 'Produktdatenblatt / Leistungsbeschreibung',
            self::OFFER                => 'Angebot / Preis- & Lizenzblatt',
            self::TOMS_SECURITY        => 'TOMs (Technische & Organisatorische Maßnahmen)',
            self::AVV_GDPR             => 'AVV / Datenschutz- & Subunternehmerverzeichnis',
            self::SECURITY_CERTIFICATE => 'Sicherheitszertifikat (ISO 27001, BSI C5, SOC 2, Pentest)',
            self::ARCHITECTURE_DIAGRAM => 'Architektur-, Schnittstellen- & SSO-Spezifikation',
            self::WORKS_COUNCIL        => 'Betriebs- / Personalratsunterlagen',
            self::DOSSIER_PDF          => 'Archiviertes Freigabe- & Compliance-Dossier (PDF)',
            self::GENERAL              => 'Sonstige Herstellerunterlage',
        };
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

    public function targetAudienceHint(): string
    {
        return match ($this) {
            self::PRODUCT_SHEET        => 'Für Antragsteller & Architektur',
            self::OFFER                => 'Für Einkauf & Budgetprüfung',
            self::TOMS_SECURITY        => 'Für Informationssicherheit (ISB)',
            self::AVV_GDPR             => 'Für Datenschutzbeauftragten (DSB)',
            self::SECURITY_CERTIFICATE => 'Für ISB & Revision',
            self::ARCHITECTURE_DIAGRAM => 'Für Enterprise Architecture',
            self::WORKS_COUNCIL        => 'Für Betriebs- / Personalrat',
            self::DOSSIER_PDF          => 'Gesamtdossier',
            self::GENERAL              => 'Alle Fachbereiche',
        };
    }
}
