<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\ReportExportRequestDto;
use App\Enums\ExportFormat;
use App\Enums\ReportType;
use App\Services\ReportingService;

final readonly class ReportController
{
    public function __construct(
        private ReportingService $reportingService,
    ) {}

    public function index(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $kpis = $this->reportingService->getKpiDashboard($userId > 0 ? $userId : null);

        $allowedReportTypes = array_values(array_filter(
            ReportType::cases(),
            static fn (ReportType $rt): bool => self::canExportReportType($rt)
        ));

        View::render('reports/index', [
            'pageTitle'   => Translator::trans('reports.page_title'),
            'kpis'        => $kpis,
            'reportTypes' => $allowedReportTypes,
            'formats'     => ExportFormat::cases(),
            'canExport'   => Session::hasPermission('report.export') || Session::hasPermission('audit.view'),
        ]);
    }

    public function export(Request $request): void
    {
        $userId   = (int) Session::get('user_id', 0);
        $typeStr  = (string) $request->input('type', ReportType::KPI_SUMMARY->value);
        $fmtStr   = (string) $request->input('format', ExportFormat::CSV->value);
        $start    = trim((string) $request->input('start_date', '')) ?: null;
        $end      = trim((string) $request->input('end_date', '')) ?: null;

        $type   = ReportType::tryFrom($typeStr) ?? ReportType::KPI_SUMMARY;
        $format = ExportFormat::tryFrom($fmtStr) ?? ExportFormat::CSV;

        if (!self::canExportReportType($type)) {
            Response::abort($request, 403, Translator::trans('common.errors.forbidden_default'));
            return;
        }

        $dto = new ReportExportRequestDto(
            reportType: $type,
            format:     $format,
            startDate:  $start,
            endDate:    $end,
            userId:     $userId,
            ipAddress:  $request->ip(),
            userAgent:  $request->userAgent(),
        );

        $document = $this->reportingService->generateExport($dto);

        Response::sendSecurityHeaders();
        header('Content-Security-Policy: sandbox');
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . $document->mimeType);
        header('Content-Disposition: attachment; filename="' . $document->filename . '"');
        header('Content-Length: ' . $document->sizeBytes);
        header('Cache-Control: private, no-transform, no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');

        echo $document->content;
        exit;
    }

    private static function canExportReportType(ReportType $type): bool
    {
        return match ($type) {
            ReportType::AUDIT_COMPLIANCE => Session::hasPermission('audit.view'),
            ReportType::CSAT_FEEDBACK    => Session::hasPermission('csat.view') || Session::hasPermission('audit.view'),
            default                      => Session::hasPermission('report.export')
                || Session::hasPermission('report.view')
                || Session::hasPermission('audit.view'),
        };
    }
}
