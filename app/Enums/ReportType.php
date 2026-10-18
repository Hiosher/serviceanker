<?php
declare(strict_types=1);

namespace App\Enums;

enum ReportType: string
{
    case KPI_SUMMARY      = 'kpi_summary';
    case SLA_PERFORMANCE  = 'sla_performance';
    case TICKET_VOLUME    = 'ticket_volume';
    case AUDIT_COMPLIANCE = 'audit_compliance';
    case CSAT_FEEDBACK    = 'csat_feedback';

    public function label(): string
    {
        return match ($this) {
            self::KPI_SUMMARY      => 'ITIL KPI-Zusammenfassung (MTTR, FCR, Netto-SLA)',
            self::SLA_PERFORMANCE  => 'SLA-Erfüllungsgrad & Reaktionszeiten',
            self::TICKET_VOLUME    => 'Ticketaufkommen & Backlog-Entwicklung',
            self::AUDIT_COMPLIANCE => 'Revisions- & Compliance-Audit-Trail',
            self::CSAT_FEEDBACK    => 'Zufriedenheit & Service-Feedback (CSAT)',
        };
    }
}
