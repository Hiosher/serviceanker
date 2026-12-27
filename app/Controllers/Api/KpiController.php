<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Translator;
use App\Services\ReportingService;
use Throwable;

/**
 * API-Controller für ITSM-Echtzeit-Kennzahlen (Architekturregel 4).
 * Liefert aggregierte KPIs (MTTR, FCR, Netto-SLA-Erfüllung, Backlog) als JSON.
 */
final readonly class KpiController
{
    public function __construct(
        private ReportingService $reportingService,
    ) {}

    public function getMetrics(Request $request): void
    {
        try {
            $kpis = $this->reportingService->getKpiDashboard();

            Response::jsonSuccess([
                'sla_compliance_rate_percent'           => $kpis->slaComplianceRatePercent,
                'mttr_hours'                            => $kpis->mttrHours,
                'mttr_minutes'                          => $kpis->mttrMinutes,
                'first_contact_resolution_rate_percent' => $kpis->firstContactResolutionRatePercent,
                'total_open_backlog'                    => $kpis->totalOpenBacklog,
                'total_resolved'                        => $kpis->totalResolvedTickets,
                'backlog_by_priority'                   => $kpis->backlogByPriority,
                'volume_by_type'                        => $kpis->volumeByType,
            ]);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('reports.api.kpi_calculation_error', ['message' => $e->getMessage()]), 500);
        }
    }
}
