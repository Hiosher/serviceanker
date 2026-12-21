<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\IconHelper;
use App\Core\LocaleContext;
use App\Core\LocaleFormatter;
use App\Core\Translator;
use App\DTOs\ExportDocumentDto;
use App\DTOs\KpiDashboardDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\ReportExportRequestDto;
use App\Enums\ExportFormat;
use App\Enums\ReportType;
use App\Repositories\ReportingRepository;
use DateTimeZone;

/**
 * Domänen-Service für das ITSM-KPI-Dashboard (MTTR, FCR, SLA-Compliance) und den Compliance-Berichtsexport (F-010).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Maskiert IP-Adressen in Audit-Compliance-Exporten automatisch (`[Verborgen]`), sofern dem Akteur die
 *   4-Augen-Berechtigung `audit.view_ip` fehlt.
 * - Schützt CSV-Exporte vor CSV Formula Injection (OWASP / CWE-1236) durch Voranstellen eines Hochkommas
 *   bei Zellen mit führenden Steuerzeichen (`=`, `+`, `-`, `@`, `\t`, `\r`) und protokolliert jeden Export im Audit-Log.
 */
final readonly class ReportingService
{
    public function __construct(
        private ReportingRepository $reportingRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private ?ServiceCenterScopeService $scopeService = null,
    ) {}

    public function getKpiDashboard(?int $userId = null): KpiDashboardDto
    {
        $allowedCenterIds = $this->resolveReportingAllowedCenterIds($userId);

        if ($allowedCenterIds !== null) {
            $scoped = $this->reportingRepository->getScopedKpiMetrics($allowedCenterIds);
            $mttrMinutes = $scoped['mttrMinutes'];
            $mttrHours   = round($mttrMinutes / 60, 1);
            $fcrPercent  = $scoped['fcrPercent'];
            $slaPercent  = $scoped['slaPercent'];
            $totals      = $scoped['totals'];
            $byPriority  = $scoped['byPriority'];
            $byStatus    = $scoped['byStatus'];
            $byType      = $scoped['byType'];
            $exemptStats = $scoped['exemptStats'];
        } else {
            $mttrMinutes = $this->reportingRepository->calculateMttrMinutes();
            $mttrHours   = round($mttrMinutes / 60, 1);
            $fcrPercent  = $this->reportingRepository->calculateFcrRate();
            $slaPercent  = $this->reportingRepository->calculateSlaComplianceRate();

            $totals      = $this->reportingRepository->getTicketStatusTotals();
            $byPriority  = $this->reportingRepository->getBacklogByPriority();
            $byStatus    = $this->reportingRepository->getBacklogByStatus();
            $byType      = $this->reportingRepository->getVolumeByType();
            $exemptStats = $this->reportingRepository->getSlaExemptStats();
        }

        return new KpiDashboardDto(
            mttrHours:                        $mttrHours,
            mttrMinutes:                      $mttrMinutes,
            firstContactResolutionRatePercent: $fcrPercent,
            slaComplianceRatePercent:         $slaPercent,
            totalResolvedTickets:             $totals['totalResolved'],
            totalBreachedTickets:             $totals['totalBreached'],
            totalOpenBacklog:                 $totals['totalOpen'],
            backlogByPriority:                $byPriority,
            backlogByStatus:                  $byStatus,
            volumeByType:                     $byType,
            slaExemptTickets:                 $exemptStats['exemptTickets'],
            slaExemptPercentage:              $exemptStats['exemptPercentage'],
        );
    }

    public function generateExport(ReportExportRequestDto $dto, ?string $locale = null): ExportDocumentDto
    {
        if ($locale !== null) {
            return LocaleContext::runWithLocale($locale, fn(): ExportDocumentDto => $this->generateExport($dto));
        }

        $timestamp = $this->clock->now()->format('Ymd_His');

        $allowedCenterIds = $this->resolveReportingAllowedCenterIds($dto->userId);

        if ($dto->reportType === ReportType::AUDIT_COMPLIANCE) {
            $rows = $this->reportingRepository->findAuditLogsForExport($dto->startDate, $dto->endDate);
            if (!\App\Core\Session::hasPermission('audit.view_ip')) {
                $hiddenLabel = Translator::trans('pdf.reporting.ip_hidden');
                foreach ($rows as &$row) {
                    if (isset($row['ip_address'])) {
                        $row['ip_address'] = $hiddenLabel;
                    }
                }
                unset($row);
            }
            $filename = "audit_compliance_export_{$timestamp}";
        } elseif ($dto->reportType === ReportType::CSAT_FEEDBACK) {
            $rows = $this->reportingRepository->findCsatFeedbackForExport($dto->startDate, $dto->endDate, $allowedCenterIds);
            $filename = "csat_feedback_export_{$timestamp}";
        } else {
            $rows = $this->reportingRepository->findTicketsForExport($dto->startDate, $dto->endDate, $allowedCenterIds);
            $filename = "itsm_report_{$dto->reportType->value}_{$timestamp}";
        }

        if ($dto->format === ExportFormat::CSV) {
            $content = $this->buildCsv($rows);
            $filename .= '.csv';
            $mime = 'text/csv; charset=UTF-8';
        } else {
            $content = $this->buildPrintHtml($dto->reportType, $rows);
            $filename .= '.html';
            $mime = 'text/html; charset=UTF-8';
        }

        // Revisionssicheres Audit-Log für den Datenexport
        $this->auditLogger->record(new RecordAuditLogDto(
            actorUserId: $dto->userId,
            entityType:  'report',
            entityId:    0,
            action:      'report_exported',
            oldValues:   null,
            newValues:   [
                'type'       => $dto->reportType->value,
                'format'     => $dto->format->value,
                'rows_count' => count($rows),
                'filename'   => $filename,
            ],
            ipAddress:   ($dto->ipAddress !== null && trim($dto->ipAddress) !== '') ? $dto->ipAddress : '127.0.0.1',
            userAgent:   ($dto->userAgent !== null && trim($dto->userAgent) !== '') ? $dto->userAgent : 'CLI/App',
        ));

        return new ExportDocumentDto(
            filename:  $filename,
            mimeType:  $mime,
            content:   $content,
            sizeBytes: strlen($content),
        );
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function buildCsv(array $rows): string
    {
        $fp = fopen('php://temp', 'r+');
        if ($fp === false) {
            return '';
        }

        // UTF-8 Byte Order Mark (BOM) für korrekte Darstellung in Microsoft Excel
        fwrite($fp, "\xEF\xBB\xBF");

        if (!empty($rows)) {
            // Header-Zeile aus den Schlüsseln der ersten Zeile
            fputcsv($fp, \App\Core\CsvSafetyHelper::sanitizeRow(array_keys($rows[0])), ';', '"', '');

            foreach ($rows as $row) {
                fputcsv($fp, \App\Core\CsvSafetyHelper::sanitizeRow($row), ';', '"', '');
            }
        }

        rewind($fp);
        $csv = stream_get_contents($fp);
        fclose($fp);

        return $csv !== false ? $csv : '';
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function buildPrintHtml(ReportType $type, array $rows): string
    {
        $activeLocale = LocaleContext::current();
        $manifest     = LocaleContext::manifest($activeLocale);
        $nowStr       = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format($manifest->datetimeSecondsFormat) . ' UTC';
        $title        = htmlspecialchars($type->label($activeLocale), ENT_QUOTES, 'UTF-8');

        $headers = !empty($rows) ? array_keys($rows[0]) : [];

        $tableHeaders = '';
        foreach ($headers as $h) {
            $colKey   = 'pdf.reporting.columns.' . $h;
            $colLabel = Translator::has($colKey, $activeLocale)
                ? Translator::trans($colKey, [], $activeLocale)
                : (string) $h;
            $tableHeaders .= '<th>' . htmlspecialchars($colLabel, ENT_QUOTES, 'UTF-8') . '</th>';
        }

        $tableRows = '';
        foreach ($rows as $row) {
            $tableRows .= '<tr>';
            foreach ($headers as $h) {
                $val = (string) ($row[$h] ?? '');
                $tableRows .= '<td>' . htmlspecialchars($val, ENT_QUOTES, 'UTF-8') . '</td>';
            }
            $tableRows .= '</tr>';
        }

        $rowsCountFormatted = LocaleFormatter::formatNumber(count($rows), 0, $activeLocale);
        $metaLine = htmlspecialchars(
            Translator::trans('pdf.reporting.print_meta', [
                'created_at' => $nowStr,
                'count'      => $rowsCountFormatted,
            ], $activeLocale),
            ENT_QUOTES,
            'UTF-8'
        );
        $printButtonLabel = htmlspecialchars(Translator::trans('pdf.reporting.print_button', [], $activeLocale), ENT_QUOTES, 'UTF-8');
        $htmlLang  = htmlspecialchars($activeLocale, ENT_QUOTES, 'UTF-8');
        $htmlDir   = htmlspecialchars($manifest->direction, ENT_QUOTES, 'UTF-8');
        $printIcon = IconHelper::render('printer', ['style' => 'width:16px;height:16px;vertical-align:-2px;margin-right:6px;']);

        return <<<HTML
<!DOCTYPE html>
<html lang="{$htmlLang}" dir="{$htmlDir}">
<head>
    <meta charset="UTF-8">
    <title>{$title} – ServiceAnker</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; margin: 30px; color: #1f2937; }
        .header { border-bottom: 2px solid #2563eb; padding-bottom: 12px; margin-bottom: 20px; }
        .meta { color: #6b7280; font-size: 0.9em; margin-bottom: 20px; }
        table { width: 100%; border-collapse: collapse; font-size: 0.85em; }
        th, td { border: 1px solid #e5e7eb; padding: 6px 10px; text-align: left; }
        th { background: #f3f4f6; }
        tr:nth-child(even) { background: #fafafa; }
        @media print {
            body { margin: 10mm; }
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>ServiceAnker – {$title}</h1>
        <div class="meta">{$metaLine}</div>
    </div>
    <div class="no-print" style="margin-bottom: 15px; padding: 8px 12px; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 4px; font-size: 0.85em; color: #1e40af; display: inline-flex; align-items: center;">
        {$printIcon} {$printButtonLabel} (Strg+P / Cmd+P)
    </div>
    <table>
        <thead><tr>{$tableHeaders}</tr></thead>
        <tbody>{$tableRows}</tbody>
    </table>
</body>
</html>
HTML;
    }

    /**
     * Ermittelt die erlaubten Service-Center-IDs für KPI-Dashboards und Exporte (F-095).
     * System-Admin, Revisor und Benutzer mit `service_center.view_all` erhalten Gesamtsicht (`null`).
     * Nicht-Admins ohne `service_center.view_all` werden fail-closed auf ihre SC-Lead-Mandate begrenzt.
     *
     * @return list<int>|null
     */
    private function resolveReportingAllowedCenterIds(?int $userId): ?array
    {
        if (!\App\Core\Session::has('user_id')) {
            return null;
        }

        $roleSlug = (string) \App\Core\Session::get('role_slug', '');
        if (
            $roleSlug === 'admin'
            || \App\Core\Session::isReadOnlyRevisor()
            || \App\Core\Session::hasPermission('service_center.view_all')
        ) {
            return null;
        }

        $effectiveUserId = ($userId !== null && $userId > 0)
            ? $userId
            : (int) \App\Core\Session::get('user_id', 0);
        if ($effectiveUserId <= 0) {
            return [];
        }

        if ($this->scopeService !== null) {
            return $this->scopeService->resolveLeadCenterIds($effectiveUserId, $roleSlug, false) ?? [];
        }

        return $this->reportingRepository->findVisibleServiceCenterIdsForUser($effectiveUserId);
    }
}
