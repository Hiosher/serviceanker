<?php
declare(strict_types=1);

namespace App\Services;

use App\DTOs\Procurement\ProcurementKpiSummaryDto;
use App\DTOs\Procurement\ProcurementReportingFilterDto;
use App\Repositories\AppProcurementBlueprintRepository;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\AppProcurementRepository;
use App\Repositories\ServiceCenterRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Auswertungs- und KPI-Reporting-Service für die Anwendungsbeschaffung (F-046 / F-051).
 *
 * Aggregiert:
 * - Gesamtdurchlaufzeiten, SLA-Einhaltungsquoten und Antragsteller-Wartezeiten (Netto-Arbeitstage à 8h)
 * - Blueprint-spezifische Compliance-Raten
 * - Gate-Bottleneck-Analysen (identifiziert Prüf-Gates mit den höchsten Überziehungsquoten)
 * - 3-Jahres-TCO-Volumen (Einmalkosten + 3 × Jahreskosten) nach Betriebsmodell und Service-Center
 * - Semikolon-separierten UTF-8-BOM CSV-Export für Controlling & Revision
 */
final readonly class AppProcurementReportingService
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo,
        private AppProcurementRepository $procurementRepository,
        private AppProcurementGateRepository $gateRepository,
        private AppProcurementBlueprintRepository $blueprintRepository,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function getSummary(ProcurementReportingFilterDto $filter): ProcurementKpiSummaryDto
    {
        $params = [];
        $where = ["r.status != 'draft'"];

        if ($filter->dateFrom !== null) {
            $where[] = 'r.created_at >= :date_from';
            $params[':date_from'] = $filter->dateFrom->format('Y-m-d 00:00:00');
        }
        if ($filter->dateTo !== null) {
            $where[] = 'r.created_at <= :date_to';
            $params[':date_to'] = $filter->dateTo->format('Y-m-d 23:59:59');
        }
        if ($filter->serviceCenterId !== null && $filter->serviceCenterId > 0) {
            $where[] = 'r.service_center_id = :sc_id';
            $params[':sc_id'] = $filter->serviceCenterId;
        }
        if ($filter->blueprintId !== null && $filter->blueprintId > 0) {
            $where[] = 'r.blueprint_id = :bp_id';
            $params[':bp_id'] = $filter->blueprintId;
        }

        $whereClause = implode(' AND ', $where);

        // 1. Gesamtzahlen
        $stmt = $this->pdo->prepare(
            "SELECT 
                COUNT(*) AS total_count,
                SUM(CASE WHEN r.status IN ('submitted', 'in_review', 'in_triage') THEN 1 ELSE 0 END) AS active_count,
                SUM(CASE WHEN r.status IN ('approved', 'completed', 'transitioned') THEN 1 ELSE 0 END) AS completed_count,
                SUM(CASE 
                    WHEN (r.status IN ('approved', 'completed', 'transitioned') AND r.sla_due_at IS NOT NULL AND r.completed_at IS NOT NULL AND r.completed_at > r.sla_due_at) THEN 1
                    WHEN (r.status NOT IN ('approved', 'completed', 'rejected', 'transitioned', 'cancelled') AND r.sla_due_at IS NOT NULL AND r.sla_due_at < UTC_TIMESTAMP()) THEN 1
                    ELSE 0 
                END) AS breached_count,
                AVG(CASE WHEN r.total_applicant_wait_minutes > 0 THEN r.total_applicant_wait_minutes ELSE NULL END) AS avg_wait_min
             FROM app_procurement_requests r
             WHERE {$whereClause}"
        );
        $stmt->execute($params);
        $summaryRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $totalRequests = (int) ($summaryRow['total_count'] ?? 0);
        $activeRequests = (int) ($summaryRow['active_count'] ?? 0);
        $completedRequests = (int) ($summaryRow['completed_count'] ?? 0);
        $breachedRequests = (int) ($summaryRow['breached_count'] ?? 0);
        $avgWaitMinutes = (float) ($summaryRow['avg_wait_min'] ?? 0.0);
        $avgApplicantWaitWorkdays = round($avgWaitMinutes / (8 * 60), 1);

        $compliantCount = max(0, $totalRequests - $breachedRequests);
        $overallComplianceRate = $totalRequests > 0 ? round(($compliantCount / $totalRequests) * 100.0, 1) : 100.0;

        // 2. Blueprint-spezifische Metriken
        $stmtBp = $this->pdo->prepare(
            "SELECT 
                b.id AS blueprint_id,
                b.name AS blueprint_name,
                COUNT(r.id) AS total,
                SUM(CASE 
                    WHEN (r.status IN ('approved', 'completed', 'transitioned') AND r.sla_due_at IS NOT NULL AND r.completed_at IS NOT NULL AND r.completed_at > r.sla_due_at) THEN 1
                    WHEN (r.status NOT IN ('approved', 'completed', 'rejected', 'transitioned', 'cancelled') AND r.sla_due_at IS NOT NULL AND r.sla_due_at < UTC_TIMESTAMP()) THEN 1
                    ELSE 0 
                END) AS breached,
                AVG(r.sla_target_days) AS avg_target_days
             FROM app_procurement_blueprints b
             INNER JOIN app_procurement_requests r ON r.blueprint_id = b.id
             WHERE {$whereClause}
             GROUP BY b.id, b.name
             ORDER BY total DESC"
        );
        $stmtBp->execute($params);
        $blueprintMetrics = [];
        while ($row = $stmtBp->fetch(PDO::FETCH_ASSOC)) {
            $bpTotal = (int) $row['total'];
            $bpBreached = (int) $row['breached'];
            $bpCompliant = max(0, $bpTotal - $bpBreached);
            $bpRate = $bpTotal > 0 ? round(($bpCompliant / $bpTotal) * 100.0, 1) : 100.0;
            $blueprintMetrics[] = [
                'blueprint_id'      => (int) $row['blueprint_id'],
                'blueprint_name'    => (string) $row['blueprint_name'],
                'total'             => $bpTotal,
                'compliant'         => $bpCompliant,
                'breached'          => $bpBreached,
                'compliance_rate'   => $bpRate,
                'avg_duration_days' => round((float) ($row['avg_target_days'] ?? 0), 1),
            ];
        }

        $nowUtc = new DateTimeImmutable('now', $this->utc);
        $slaCalculator = new SlaCalculatorService(clock: new \App\Core\SystemClock());
        $defaultProfile = new \App\Models\SlaProfile(
            id: 1,
            slug: 'standard_business',
            name: 'Standard-Bürozeiten (Mo–Fr 08:00–17:00)',
            priority: \App\Enums\Priority::P3_MEDIUM,
            responseTimeMinutes: 240,
            resolutionTimeMinutes: 2400,
            warningThresholdPercent: 80,
            timezone: 'Europe/Berlin',
            calendarCode: 'DE-BUND',
            is24x7: false,
            businessDays: [1, 2, 3, 4, 5],
            workStartTime: '08:00:00',
            workEndTime: '17:00:00',
            isActive: true,
            createdAt: new DateTimeImmutable('2026-01-01 00:00:00', $this->utc),
            updatedAt: new DateTimeImmutable('2026-01-01 00:00:00', $this->utc),
        );

        // 3. Bottleneck-Analyse je Gate (nur Prüfschritte mit mindestens einer Fristüberschreitung)
        $stmtGates = $this->pdo->prepare(
            "SELECT 
                g.gate_key,
                g.gate_title,
                g.assignee_value,
                COUNT(g.id) AS total_evaluations,
                SUM(CASE 
                    WHEN (g.sla_due_at IS NOT NULL AND g.sla_due_at < UTC_TIMESTAMP() AND g.status IN ('pending', 'in_progress', 'clarification_requested')) THEN 1
                    WHEN (g.sla_due_at IS NOT NULL AND g.decided_at IS NOT NULL AND g.decided_at > g.sla_due_at) THEN 1
                    WHEN (g.target_duration_days IS NOT NULL AND g.net_processing_minutes > (g.target_duration_days * 8 * 60)) THEN 1
                    WHEN (g.sla_target_minutes IS NOT NULL AND g.sla_target_minutes > 0 AND g.net_processing_minutes > g.sla_target_minutes) THEN 1
                    ELSE 0 
                END) AS overdue_count,
                AVG(NULLIF(g.net_processing_minutes, 0)) AS avg_net_min
             FROM app_procurement_gate_instances g
             INNER JOIN app_procurement_requests r ON r.id = g.procurement_id
             WHERE {$whereClause}
             GROUP BY g.gate_key, g.gate_title, g.assignee_value
             ORDER BY overdue_count DESC, total_evaluations DESC"
        );
        $stmtGates->execute($params);
        $gateBottlenecks = [];
        while ($row = $stmtGates->fetch(PDO::FETCH_ASSOC)) {
            $gTotal = (int) $row['total_evaluations'];
            $gOverdue = (int) $row['overdue_count'];
            if ($gOverdue <= 0) {
                continue;
            }
            $gRate = $gTotal > 0 ? round(($gOverdue / $gTotal) * 100.0, 1) : 0.0;
            $avgNetMin = (float) ($row['avg_net_min'] ?? 0.0);

            if ($avgNetMin <= 0.0) {
                $stmtGateInst = $this->pdo->prepare(
                    "SELECT g.net_processing_minutes, g.sla_pause_minutes, g.activated_at, g.decided_at, g.created_at
                     FROM app_procurement_gate_instances g
                     INNER JOIN app_procurement_requests r ON r.id = g.procurement_id
                     WHERE {$whereClause}
                       AND g.gate_key = :_b_gate_key
                       AND g.status NOT IN ('locked', 'skipped_by_condition')"
                );
                $stmtGateInst->execute(array_merge($params, [':_b_gate_key' => (string) $row['gate_key']]));
                $instMinutesSum = 0.0;
                $instCount = 0;
                while ($gInst = $stmtGateInst->fetch(PDO::FETCH_ASSOC)) {
                    $persistedMin = (int) ($gInst['net_processing_minutes'] ?? 0);
                    if ($persistedMin > 0) {
                        $instMinutesSum += $persistedMin;
                        $instCount++;
                        continue;
                    }
                    $gStartStr = (string) ($gInst['activated_at'] ?: ($gInst['created_at'] ?? ''));
                    if ($gStartStr === '') {
                        continue;
                    }
                    $gStart = new DateTimeImmutable($gStartStr, $this->utc);
                    $gEnd = !empty($gInst['decided_at'])
                        ? new DateTimeImmutable((string) $gInst['decided_at'], $this->utc)
                        : $nowUtc;
                    $gPauseMin = (int) ($gInst['sla_pause_minutes'] ?? 0);
                    $netSec = $slaCalculator->calculateNetBusinessSecondsBetween($gStart, $gEnd, $defaultProfile, []);
                    $calcMin = max(0.0, ($netSec / 60.0) - $gPauseMin);
                    if ($calcMin <= 0.0 && $gEnd > $gStart) {
                        $grossMin = max(0.0, ($gEnd->getTimestamp() - $gStart->getTimestamp()) / 60.0);
                        $calcMin = max(0.0, ($grossMin * (8.0 / 24.0)) - $gPauseMin);
                    }
                    $instMinutesSum += $calcMin;
                    $instCount++;
                }
                if ($instCount > 0) {
                    $avgNetMin = $instMinutesSum / $instCount;
                }
            }

            $avgDays = round($avgNetMin / (8 * 60), 1);
            $gateBottlenecks[] = [
                'gate_key'           => (string) $row['gate_key'],
                'gate_title'         => (string) $row['gate_title'],
                'assignee_value'     => (string) $row['assignee_value'],
                'total_evaluations'  => $gTotal,
                'overdue_count'      => $gOverdue,
                'overdue_rate'       => $gRate,
                'avg_net_days'       => $avgDays,
            ];
        }

        // 4. Aktuell überfällige Vorgänge
        $stmtOverdue = $this->pdo->prepare(
            "SELECT 
                r.id,
                r.request_number,
                r.title,
                r.application_name,
                r.status,
                r.sla_due_at,
                r.total_applicant_wait_minutes,
                b.name AS blueprint_name,
                sc.name AS service_center_name
             FROM app_procurement_requests r
             LEFT JOIN app_procurement_blueprints b ON b.id = r.blueprint_id
             LEFT JOIN service_centers sc ON sc.id = r.service_center_id
             WHERE {$whereClause} 
               AND r.status IN ('submitted', 'in_review', 'in_triage')
               AND r.sla_due_at IS NOT NULL 
               AND r.sla_due_at < UTC_TIMESTAMP()
             ORDER BY r.sla_due_at ASC
             LIMIT 15"
        );
        $stmtOverdue->execute($params);
        $recentOverdueRequests = $stmtOverdue->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // 4. Finanz- & Budget-Übersicht (3J-TCO und Jahresvolumen)
        $stmtTco = $this->pdo->prepare(
            "SELECT 
                r.id,
                r.blueprint_id,
                r.status,
                r.sla_target_days,
                r.sla_due_at,
                r.total_sla_pause_minutes,
                r.total_applicant_wait_minutes,
                r.submitted_at,
                r.completed_at,
                r.created_at,
                r.deployment_model,
                sc.name AS service_center_name,
                r.estimated_one_time_cost,
                r.estimated_annual_cost
             FROM app_procurement_requests r
             LEFT JOIN service_centers sc ON sc.id = r.service_center_id
             WHERE {$whereClause}"
        );
        $stmtTco->execute($params);

        $totalThreeYearTco = 0.0;
        $totalAnnualCost = 0.0;
        $tcoByDeploymentModel = [];
        $tcoByServiceCenter = [];
        $calculatedBreachedCount = 0;
        $calculatedBpBreached = [];
        $totalNetDurationWorkdays = 0.0;
        $durationSampleCount = 0;

        while ($tRow = $stmtTco->fetch(PDO::FETCH_ASSOC)) {
            $oneTime = (float) ($tRow['estimated_one_time_cost'] ?? 0.0);
            $annual  = (float) ($tRow['estimated_annual_cost'] ?? 0.0);
            $tco     = $oneTime + ($annual * 3.0);

            $totalThreeYearTco += $tco;
            $totalAnnualCost += $annual;

            $depModelRaw = (string) ($tRow['deployment_model'] ?? 'on_premise');
            $depModelEnum = \App\Enums\ApplicationDeploymentModel::tryFrom($depModelRaw);
            $depModelLabel = $depModelEnum !== null ? $depModelEnum->label() : $depModelRaw;

            $tcoByDeploymentModel[$depModelLabel] = ($tcoByDeploymentModel[$depModelLabel] ?? 0.0) + $tco;

            $scName = (string) ($tRow['service_center_name'] ?: 'Zentral');
            $tcoByServiceCenter[$scName] = ($tcoByServiceCenter[$scName] ?? 0.0) + $tco;

            // Fristüberschreitung harmonisiert prüfen (sowohl bei fixem sla_due_at als auch bei Netto-Laufzeit)
            $stVal = (string) ($tRow['status'] ?? 'draft');
            $stEnum = \App\Enums\ProcurementStatus::tryFrom($stVal);
            $slaDueAt = !empty($tRow['sla_due_at']) ? new DateTimeImmutable((string) $tRow['sla_due_at'], $this->utc) : null;
            $completedAt = !empty($tRow['completed_at']) ? new DateTimeImmutable((string) $tRow['completed_at'], $this->utc) : null;
            $submittedAt = !empty($tRow['submitted_at']) ? new DateTimeImmutable((string) $tRow['submitted_at'], $this->utc) : null;
            $createdAt = !empty($tRow['created_at']) ? new DateTimeImmutable((string) $tRow['created_at'], $this->utc) : $nowUtc;

            // Reale Netto-Durchlaufzeit (Werktage à 8h, abzüglich Pausen/Antragsteller-Wartezeit) für die Gesamt-KPI berechnen
            $reqStart = $submittedAt ?? $createdAt;
            $reqEnd = $completedAt ?? $nowUtc;
            $reqPauseMin = (int) ($tRow['total_sla_pause_minutes'] ?? 0) + (int) ($tRow['total_applicant_wait_minutes'] ?? 0);
            $reqNetSec = $slaCalculator->calculateNetBusinessSecondsBetween($reqStart, $reqEnd, $defaultProfile, []);
            $reqNetMin = max(0.0, ($reqNetSec / 60.0) - $reqPauseMin);
            if ($reqNetMin <= 0.0 && $reqEnd > $reqStart) {
                $reqGrossMin = max(0.0, ($reqEnd->getTimestamp() - $reqStart->getTimestamp()) / 60.0);
                $reqNetMin = max(0.0, ($reqGrossMin * (8.0 / 24.0)) - $reqPauseMin);
            }
            $totalNetDurationWorkdays += ($reqNetMin / (8 * 60));
            $durationSampleCount++;

            $isBreached = false;
            if ($stEnum === \App\Enums\ProcurementStatus::COMPLETED || $stEnum === \App\Enums\ProcurementStatus::APPROVED || $stEnum === \App\Enums\ProcurementStatus::APPROVED_WITH_CONDITIONS) {
                if ($slaDueAt !== null && $completedAt !== null) {
                    $isBreached = $completedAt > $slaDueAt;
                } else {
                    $start = $submittedAt ?? $createdAt;
                    $end = $completedAt ?? $nowUtc;
                    $grossMinutes = max(0, (int) round(($end->getTimestamp() - $start->getTimestamp()) / 60));
                    $pauseMinutes = (int) ($tRow['total_sla_pause_minutes'] ?? 0) + (int) ($tRow['total_applicant_wait_minutes'] ?? 0);
                    $netMinutes = max(0, $grossMinutes - $pauseMinutes);
                    $targetMinutes = !empty($tRow['sla_target_days']) ? (int) $tRow['sla_target_days'] * 1440 : 14 * 1440;
                    $isBreached = $netMinutes > $targetMinutes;
                }
            } elseif ($stEnum !== \App\Enums\ProcurementStatus::DRAFT && $stEnum !== \App\Enums\ProcurementStatus::CANCELLED && $stEnum !== \App\Enums\ProcurementStatus::REJECTED) {
                if ($slaDueAt !== null) {
                    $isBreached = $nowUtc > $slaDueAt;
                } else {
                    $start = $submittedAt ?? $createdAt;
                    $grossMinutes = max(0, (int) round(($nowUtc->getTimestamp() - $start->getTimestamp()) / 60));
                    $pauseMinutes = (int) ($tRow['total_sla_pause_minutes'] ?? 0) + (int) ($tRow['total_applicant_wait_minutes'] ?? 0);
                    $netMinutes = max(0, $grossMinutes - $pauseMinutes);
                    $targetMinutes = !empty($tRow['sla_target_days']) ? (int) $tRow['sla_target_days'] * 1440 : 14 * 1440;
                    $isBreached = $netMinutes > $targetMinutes;
                }
            }

            if ($isBreached) {
                $calculatedBreachedCount++;
                $bpId = (int) ($tRow['blueprint_id'] ?? 0);
                $calculatedBpBreached[$bpId] = ($calculatedBpBreached[$bpId] ?? 0) + 1;
            }
        }

        if ($calculatedBreachedCount > $breachedRequests) {
            $breachedRequests = $calculatedBreachedCount;
            $compliantCount = max(0, $totalRequests - $breachedRequests);
            $overallComplianceRate = $totalRequests > 0 ? round(($compliantCount / $totalRequests) * 100.0, 1) : 100.0;
        }

        foreach ($blueprintMetrics as &$bm) {
            $bpId = $bm['blueprint_id'];
            if (isset($calculatedBpBreached[$bpId]) && $calculatedBpBreached[$bpId] > $bm['breached']) {
                $bm['breached'] = $calculatedBpBreached[$bpId];
                $bm['compliant'] = max(0, $bm['total'] - $bm['breached']);
                $bm['compliance_rate'] = $bm['total'] > 0 ? round(($bm['compliant'] / $bm['total']) * 100.0, 1) : 100.0;
            }
        }
        unset($bm);

        $avgCompletionWorkdays = $durationSampleCount > 0
            ? round($totalNetDurationWorkdays / $durationSampleCount, 1)
            : 0.0;

        return new ProcurementKpiSummaryDto(
            totalRequests: $totalRequests,
            activeRequests: $activeRequests,
            completedRequests: $completedRequests,
            breachedRequests: $breachedRequests,
            overallComplianceRate: $overallComplianceRate,
            avgCompletionWorkdays: $avgCompletionWorkdays,
            avgApplicantWaitWorkdays: $avgApplicantWaitWorkdays,
            blueprintMetrics: $blueprintMetrics,
            gateBottlenecks: $gateBottlenecks,
            recentOverdueRequests: $recentOverdueRequests,
            totalThreeYearTco: $totalThreeYearTco,
            totalAnnualCost: $totalAnnualCost,
            tcoByDeploymentModel: $tcoByDeploymentModel,
            tcoByServiceCenter: $tcoByServiceCenter,
        );
    }

    public function generateCsvExport(ProcurementReportingFilterDto $filter): string
    {
        $summary = $this->getSummary($filter);

        $output = fopen('php://temp', 'r+');
        if ($output === false) {
            return '';
        }

        // UTF-8 BOM für Excel
        fputs($output, "\xEF\xBB\xBF");

        // Header
        fputcsv($output, [
            'Antragsnummer',
            'Titel',
            'Anwendung',
            'Hersteller',
            'Bereitstellungsmodell',
            'Blueprint',
            'Service-Center',
            'Status',
            'SLA-Status',
            'SLA-Ziel (Werktage)',
            'Fristdatum (SLA Due)',
            'Liegezeit Antragsteller (Tage)',
            'Einmalkosten (EUR)',
            'Laufende Kosten p.a. (EUR)',
            '3-Jahres-TCO (EUR)',
            'Eingereicht am',
            'Abgeschlossen am',
        ], ';');

        $params = [];
        $where = ["r.status != 'draft'"];
        if ($filter->dateFrom !== null) {
            $where[] = 'r.created_at >= :date_from';
            $params[':date_from'] = $filter->dateFrom->format('Y-m-d 00:00:00');
        }
        if ($filter->dateTo !== null) {
            $where[] = 'r.created_at <= :date_to';
            $params[':date_to'] = $filter->dateTo->format('Y-m-d 23:59:59');
        }
        if ($filter->serviceCenterId !== null && $filter->serviceCenterId > 0) {
            $where[] = 'r.service_center_id = :sc_id';
            $params[':sc_id'] = $filter->serviceCenterId;
        }
        if ($filter->blueprintId !== null && $filter->blueprintId > 0) {
            $where[] = 'r.blueprint_id = :bp_id';
            $params[':bp_id'] = $filter->blueprintId;
        }

        $whereClause = implode(' AND ', $where);

        $stmt = $this->pdo->prepare(
            "SELECT 
                r.request_number,
                r.title,
                r.application_name,
                r.vendor_name,
                r.deployment_model,
                r.estimated_one_time_cost,
                r.estimated_annual_cost,
                b.name AS blueprint_name,
                sc.name AS service_center_name,
                r.status,
                r.sla_target_days,
                r.sla_due_at,
                r.total_applicant_wait_minutes,
                r.submitted_at,
                r.completed_at
             FROM app_procurement_requests r
             LEFT JOIN app_procurement_blueprints b ON b.id = r.blueprint_id
             LEFT JOIN service_centers sc ON sc.id = r.service_center_id
             WHERE {$whereClause}
             ORDER BY r.id DESC"
        );
        $stmt->execute($params);

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $waitDays = round(((int) ($row['total_applicant_wait_minutes'] ?? 0)) / (8 * 60), 1);
            $oneTime = (float) ($row['estimated_one_time_cost'] ?? 0.0);
            $annual  = (float) ($row['estimated_annual_cost'] ?? 0.0);
            $tco     = $oneTime + ($annual * 3.0);
            $depModelRaw = (string) ($row['deployment_model'] ?? 'on_premise');
            $depModelEnum = \App\Enums\ApplicationDeploymentModel::tryFrom($depModelRaw);
            $depModelLabel = $depModelEnum !== null ? $depModelEnum->label() : $depModelRaw;

            $stVal = (string) ($row['status'] ?? 'draft');
            $stEnum = \App\Enums\ProcurementStatus::tryFrom($stVal);
            $slaDueAt = !empty($row['sla_due_at']) ? new DateTimeImmutable((string) $row['sla_due_at'], $this->utc) : null;
            $completedAt = !empty($row['completed_at']) ? new DateTimeImmutable((string) $row['completed_at'], $this->utc) : null;
            $nowUtc = new DateTimeImmutable('now', $this->utc);
            $isBreached = false;
            if ($stEnum === \App\Enums\ProcurementStatus::COMPLETED || $stEnum === \App\Enums\ProcurementStatus::APPROVED) {
                $isBreached = ($slaDueAt !== null && $completedAt !== null && $completedAt > $slaDueAt);
            } elseif ($stEnum !== \App\Enums\ProcurementStatus::DRAFT && $stEnum !== \App\Enums\ProcurementStatus::CANCELLED && $stEnum !== \App\Enums\ProcurementStatus::REJECTED) {
                $isBreached = ($slaDueAt !== null && $nowUtc > $slaDueAt);
            }
            $slaStatusText = $isBreached ? 'Frist überschritten' : ($stEnum === \App\Enums\ProcurementStatus::COMPLETED ? 'Eingehalten' : ($stEnum === \App\Enums\ProcurementStatus::DRAFT ? 'Entwurf' : 'Im Zeitplan'));

            fputcsv($output, [
                $row['request_number'],
                $row['title'],
                $row['application_name'],
                $row['vendor_name'],
                $depModelLabel,
                $row['blueprint_name'] ?? '–',
                $row['service_center_name'] ?? '–',
                $stEnum !== null ? $stEnum->label() : $stVal,
                $slaStatusText,
                $row['sla_target_days'] ?? '–',
                $row['sla_due_at'] ?? '–',
                (string) $waitDays,
                number_format($oneTime, 2, ',', '.'),
                number_format($annual, 2, ',', '.'),
                number_format($tco, 2, ',', '.'),
                $row['submitted_at'] ?? '–',
                $row['completed_at'] ?? '–',
            ], ';');
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        return $csv !== false ? $csv : '';
    }
}
