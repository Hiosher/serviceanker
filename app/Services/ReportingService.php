<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\IconHelper;
use App\DTOs\ExportDocumentDto;
use App\DTOs\KpiDashboardDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\ReportExportRequestDto;
use App\Enums\ExportFormat;
use App\Enums\ReportType;
use App\Repositories\ReportingRepository;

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
    ) {}

    public function getKpiDashboard(): KpiDashboardDto
    {
        $mttrMinutes = $this->reportingRepository->calculateMttrMinutes();
        $mttrHours   = round($mttrMinutes / 60, 1);
        $fcrPercent  = $this->reportingRepository->calculateFcrRate();
        $slaPercent  = $this->reportingRepository->calculateSlaComplianceRate();

        $totals      = $this->reportingRepository->getTicketStatusTotals();
        $byPriority  = $this->reportingRepository->getBacklogByPriority();
        $byStatus    = $this->reportingRepository->getBacklogByStatus();
        $byType      = $this->reportingRepository->getVolumeByType();
        $exemptStats = $this->reportingRepository->getSlaExemptStats();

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

    public function generateExport(ReportExportRequestDto $dto): ExportDocumentDto
    {
        $timestamp = $this->clock->now()->format('Ymd_His');

        if ($dto->reportType === ReportType::AUDIT_COMPLIANCE) {
            $rows = $this->reportingRepository->findAuditLogsForExport($dto->startDate, $dto->endDate);
            if (!\App\Core\Session::hasPermission('audit.view_ip')) {
                foreach ($rows as &$row) {
                    if (isset($row['ip_address'])) {
                        $row['ip_address'] = '[Verborgen]';
                    }
                }
                unset($row);
            }
            $filename = "audit_compliance_export_{$timestamp}";
        } elseif ($dto->reportType === ReportType::CSAT_FEEDBACK) {
            $rows = $this->reportingRepository->findCsatFeedbackForExport($dto->startDate, $dto->endDate);
            $filename = "csat_feedback_export_{$timestamp}";
        } else {
            $rows = $this->reportingRepository->findTicketsForExport($dto->startDate, $dto->endDate);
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
            ipAddress:   '127.0.0.1',
            userAgent:   'CLI/App',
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
            fputcsv($fp, array_keys($rows[0]), ';');

            foreach ($rows as $row) {
                $cleanedRow = array_map(function ($val) {
                    if ($val === null) {
                        return '';
                    }
                    if (is_array($val) || is_object($val)) {
                        $str = json_encode($val, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    } else {
                        $str = (string) $val;
                    }

                    // CSV Formula Injection Schutz (OWASP): Verhindert Ausführung von Formeln/DDE in Tabellenkalkulationen
                    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                        $str = "'" . $str;
                    }

                    return $str;
                }, $row);

                fputcsv($fp, $cleanedRow, ';');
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
        $nowStr = $this->clock->now()->format('d.m.Y H:i:s') . ' UTC';
        $title = htmlspecialchars($type->label(), ENT_QUOTES, 'UTF-8');

        $headers = !empty($rows) ? array_keys($rows[0]) : [];

        $tableHeaders = '';
        foreach ($headers as $h) {
            $tableHeaders .= '<th>' . htmlspecialchars($h, ENT_QUOTES, 'UTF-8') . '</th>';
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

        $rowsCount = count($rows);
        $printIcon = IconHelper::render('printer', ['style' => 'width:16px;height:16px;vertical-align:-2px;margin-right:6px;']);

        return <<<HTML
<!DOCTYPE html>
<html lang="de">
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
        <div class="meta">Erstellt am: {$nowStr} &bull; Datensätze: {$rowsCount}</div>
    </div>
    <div class="no-print" style="margin-bottom: 15px;">
        <button onclick="window.print()" style="display:inline-flex;align-items:center;padding: 8px 16px; background:#2563eb; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            {$printIcon} Drucken / Als PDF speichern
        </button>
    </div>
    <table>
        <thead><tr>{$tableHeaders}</tr></thead>
        <tbody>{$tableRows}</tbody>
    </table>
</body>
</html>
HTML;
    }
}
