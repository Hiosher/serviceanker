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

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.report_type.label.' . $this->value, [], $locale);
    }
}
