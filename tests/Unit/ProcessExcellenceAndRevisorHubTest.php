<?php
declare(strict_types=1);

namespace Tests\Unit;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

use App\Controllers\Admin\CsatController;
use App\Controllers\AuditLogController;
use App\Core\CsvSafetyHelper;
use App\Core\QueryNormalizer;
use App\DTOs\AuditLogFilterDto;
use App\DTOs\Csat\CsatConfigurationDto;
use App\DTOs\Csat\CsatMetricsDto;
use App\DTOs\Csat\CsatReportFilterDto;
use App\DTOs\Navigation\NavigationContextDto;
use App\DTOs\TicketFilterDto;
use App\DTOs\Vulnerability\VulnerabilityFindingFilterDto;
use App\Enums\SystemModule;
use App\Models\AuditLog;
use App\Models\TicketFeedback;
use App\Repositories\AuditLogRepository;
use App\Repositories\CiDriftRepository;
use App\Repositories\TicketRepository;
use App\Repositories\VulnerabilityFindingRepository;
use App\Services\ModuleManagementService;
use App\Services\NavigationService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;
use RuntimeException;

/**
 * Regressionstest-Suite für Feature F-094 (Phase 3):
 * - Revisor Evidence-Hub (/revisor, /audit, Filter, KPIs, Drilldowns, modulunabhängiger CSV-Export)
 * - Objektbezogener Ticket-Audit-Trail & IRM-Kampagnen-CSV-Export + Bulk-Review
 * - Ticket-Queue-Paginierung (TicketRepository::countByFilter) & Bulk-Aktionen (/tickets/bulk)
 * - RBAC-Matrix (Sticky-Save-Bar, Statusfilter, ausstehende 4AP-Checkbox-Korrektur) & Sidebar-4AP-Zähler
 * - CMDB-Topologie (BFS-Ringe, Root-Statusfarbe, vollständiger Blast-Radius), Drift- & Baseline-Diff-Fixes
 * - Major Incident War-Room (vertrauliche Status-Page-Sperre, PIR-Abschlusspflicht) & PIR (Highlights + RCA-CTA)
 * - Schwachstellen-UX (Meine Findings, Advisory-Kontext & Produkte, format_number, action-group-Zellen, i18n)
 * - Webhook-Bearbeitungsmodal & GlobalSearchService-i18n
 */
final class ProcessExcellenceAndRevisorHubTest
{
    private int $assertions = 0;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testAuditLogFilterRepositoryStatsAndDrilldowns();
        $this->testRoutesAndExportsRegistration();
        $this->testRevisorAndCsatViewRenderingInRevisorAndAdminRoles();
        $this->testTicketPaginationCountAndBulkGuards();
        $this->testIrmExportAndBulkReviewStructure();
        $this->testSidebarDualControlCounterAndRbacMatrix();
        $this->testCmdbTopologyDriftsAndBaselineDiff();
        $this->testMajorIncidentWarRoomAndPirPolish();
        $this->testVulnerabilitiesWebhooksAndGlobalSearchPolish();

        echo "[OK] ProcessExcellenceAndRevisorHubTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException('Assertion fehlgeschlagen: ' . $message);
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                'Assertion fehlgeschlagen: ' . $message
                . ' | Erwartet: ' . var_export($expected, true)
                . ' | Tatsächlich: ' . var_export($actual, true)
            );
        }
    }

    private function createRecordingPdo(mixed $fetchColumnValue = 0, array $fetchAllRows = []): RecordingMockPdo
    {
        return new RecordingMockPdo($fetchColumnValue, $fetchAllRows);
    }

    private function testAuditLogFilterRepositoryStatsAndDrilldowns(): void
    {
        $dto = new AuditLogFilterDto(
            entityType:  'ticket',
            entityId:    42,
            action:      'status_changed',
            actorUserId: 7,
            limit:       50,
            offset:      100,
            dateFrom:    '2026-01-01',
            dateTo:      '2026-12-31',
            searchQuery: 'admin_100%!test',
        );

        $this->assertSame('2026-01-01', $dto->dateFrom, 'AuditLogFilterDto dateFrom');
        $this->assertSame('2026-12-31', $dto->dateTo, 'AuditLogFilterDto dateTo');
        $this->assertSame('admin_100%!test', $dto->searchQuery, 'AuditLogFilterDto searchQuery');

        $pdo = $this->createRecordingPdo(fetchColumnValue: 17, fetchAllRows: []);
        $repo = new AuditLogRepository($pdo);

        $count = $repo->countByFilter($dto);
        $this->assertSame(17, $count, 'AuditLogRepository::countByFilter liefert Gesamtzahl');

        $lastSql = $pdo->queries[count($pdo->queries) - 1]['sql'] ?? '';
        $lastParams = $pdo->queries[count($pdo->queries) - 1]['params'] ?? [];
        $this->assertTrue(str_contains($lastSql, "ESCAPE '!'"), 'Audit-Volltextsuche nutzt portables ESCAPE !');
        $this->assertTrue(str_contains($lastSql, 'CAST(al.`old_values` AS CHAR)'), 'Audit-Volltextsuche castet JSON-Spalten portabel vor LOWER/COALESCE');
        $this->assertTrue(str_contains($lastSql, ':sq1') && str_contains($lastSql, ':sq7'), 'Audit-Volltextsuche nutzt eindeutige PDO-Parameter (:sq1..:sq7)');

        // Multi-DBMS QueryNormalizer CAST(... AS CHAR) für PostgreSQL / SQL Server / SQLite
        $pgNorm = QueryNormalizer::normalize($lastSql, 'pgsql');
        $sqlsrvNorm = QueryNormalizer::normalize($lastSql, 'sqlsrv');
        $sqliteNorm = QueryNormalizer::normalize($lastSql, 'sqlite');
        $this->assertTrue(str_contains($pgNorm, 'CAST(al."old_values" AS TEXT)'), 'QueryNormalizer übersetzt CAST AS CHAR für PostgreSQL nach TEXT');
        $this->assertTrue(str_contains($sqlsrvNorm, 'CAST(al."old_values" AS NVARCHAR(MAX))'), 'QueryNormalizer übersetzt CAST AS CHAR für SQL Server nach NVARCHAR(MAX)');
        $this->assertTrue(str_contains($sqliteNorm, 'CAST(al.`old_values` AS TEXT)'), 'QueryNormalizer übersetzt CAST AS CHAR für SQLite nach TEXT');

        // Whitespace-only CONCAT(NULL, ' ', NULL) auf PostgreSQL / SQL Server ergibt actorFullName = null
        $hydratePdo = $this->createRecordingPdo(fetchColumnValue: 1, fetchAllRows: [[
            'id'              => 99,
            'actor_user_id'   => null,
            'actor_username'  => null,
            'actor_full_name' => ' ',
            'entity_type'     => 'system_settings',
            'entity_id'       => 0,
            'action'          => 'cron_executed',
            'old_values'      => null,
            'new_values'      => '{"ok":true}',
            'ip_address'      => null,
            'user_agent'      => null,
            'created_at'      => '2026-12-21 15:00:00.000',
        ]]);
        $hydratedLogs = (new AuditLogRepository($hydratePdo))->findByFilter(new AuditLogFilterDto());
        $this->assertSame(1, count($hydratedLogs), 'Hydriertes System-Audit-Log vorhanden');
        $this->assertSame(null, $hydratedLogs[0]->actorFullName, 'Whitespace-only actor_full_name (PostgreSQL/SQLSrv CONCAT) wird als null hydriert');
        $this->assertTrue(str_contains($lastSql, ':date_from') && str_contains($lastSql, ':date_to'), 'Audit-Datumsfilter aktiv');
        $this->assertSame('%admin!_100!%!!test%', $lastParams[':sq1'] ?? null, 'LIKE-Sonderzeichen (!, %, _) werden korrekt maskiert');
        $this->assertSame('2026-01-01 00:00:00', $lastParams[':date_from'] ?? null, 'dateFrom wird auf Tagesbeginn UTC gesetzt');
        $this->assertSame('2026-12-31 23:59:59.999', $lastParams[':date_to'] ?? null, 'dateTo wird auf Tagesende UTC (TIMESTAMP(3)) gesetzt');

        $statsPdo = $this->createRecordingPdo(fetchColumnValue: 5, fetchAllRows: []);
        $statsRepo = new AuditLogRepository($statsPdo);
        $stats = $statsRepo->getSummaryStats();
        $this->assertTrue(array_key_exists('total', $stats), 'Summary-Stats enthält total');
        $this->assertTrue(array_key_exists('last_24h', $stats), 'Summary-Stats enthält last_24h');
        $this->assertTrue(array_key_exists('unique_actors_30d', $stats), 'Summary-Stats enthält unique_actors_30d');
        $this->assertTrue(array_key_exists('oldest_at', $stats), 'Summary-Stats enthält oldest_at');
        foreach ($statsPdo->queries as $q) {
            $this->assertTrue(!str_contains(strtoupper($q['sql']), 'DATE_SUB'), 'Summary-Stats vermeidet MySQL-Dialekt DATE_SUB');
        }

        // Entitäts-Drilldowns
        $this->assertSame('/tickets/42', AuditLogController::resolveEntityUrl('ticket', 42), 'Drilldown ticket');
        $this->assertSame('/changes/12', AuditLogController::resolveEntityUrl('change_request', 12), 'Drilldown change_request');
        $this->assertSame('/problems/5', AuditLogController::resolveEntityUrl('problem', 5), 'Drilldown problem');
        $this->assertSame('/cmdb/9', AuditLogController::resolveEntityUrl('configuration_item', 9), 'Drilldown configuration_item');
        $this->assertSame('/irm/certification/3', AuditLogController::resolveEntityUrl('irm_certification_campaign', 3), 'Drilldown IRM campaign');
        $this->assertSame('/vulnerabilities/findings/8', AuditLogController::resolveEntityUrl('vulnerability_finding', 8), 'Drilldown vulnerability finding');
        $this->assertSame(null, AuditLogController::resolveEntityUrl('unknown_entity', 1), 'Unbekannte Entität liefert null');
        $this->assertSame(null, AuditLogController::resolveEntityUrl('ticket', 0), 'Ungültige ID liefert null');

        // Revisor-/Audit-/Ticket-Views prüfen
        $revisorView = (string) file_get_contents($this->rootDir . '/views/revisor/index.php');
        $auditView = (string) file_get_contents($this->rootDir . '/views/audit/index.php');
        $ticketShowView = (string) file_get_contents($this->rootDir . '/views/tickets/show.php');
        $this->assertTrue(str_contains($revisorView, '/revisor/export'), 'Revisor-View enthält gefilterten CSV-Exportlink');
        $this->assertTrue(str_contains($revisorView, 'json-preview') && str_contains($revisorView, 'JSON_PRETTY_PRINT'), 'Revisor-View rendert lesbare JSON-Diffs');
        $this->assertTrue(str_contains($auditView, '/audit/export'), 'Audit-View enthält gefilterten CSV-Exportlink');
        $this->assertTrue(str_contains($auditView, 'date_from') && str_contains($auditView, 'actor_user_id'), 'Audit-View enthält Datums- & Akteursfilter');
        $this->assertTrue(str_contains($ticketShowView, 'id="ticket-audit-trail-card"'), 'Ticket-Detailansicht enthält Audit-Trail-Karte für Revisoren');
    }

    private function testRoutesAndExportsRegistration(): void
    {
        $routes = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        $this->assertTrue(str_contains($routes, "'/revisor/export'"), 'Route /revisor/export registriert');
        $this->assertTrue(str_contains($routes, "'/audit/export'"), 'Route /audit/export registriert');
        $this->assertTrue(str_contains($routes, "'/irm/certification/{id}/export'"), 'Route /irm/certification/{id}/export registriert');
        $this->assertTrue(str_contains($routes, "'/irm/certification/{id}/bulk-decide'"), 'Route /irm/certification/{id}/bulk-decide registriert');
        $this->assertTrue(str_contains($routes, "'/tickets/bulk'"), 'Route /tickets/bulk registriert');
        $this->assertTrue(
            str_contains($routes, "'/admin/csat', [CsatController::class, 'index'], [AuthMiddleware::class, 'can:csat.view', 'module:reporting_csat']"),
            'Route /admin/csat prüft can:csat.view und module:reporting_csat'
        );

        // Alle module:<slug> Angaben in routes.php müssen gültige SystemModule-Cases sein (verhindert Tippfehler wie module:reporting)
        preg_match_all('/module:([a-z0-9_]+)/', $routes, $modMatches);
        $this->assertTrue(!empty($modMatches[1]), 'Mindestens eine module:-Middleware in routes.php vorhanden');
        foreach (array_unique($modMatches[1]) as $modSlug) {
            $this->assertTrue(
                SystemModule::tryFrom($modSlug) !== null,
                "Route-Middleware module:{$modSlug} entspricht einem gültigen SystemModule-Case"
            );
        }

        // Alle SystemModule::<CONST> Referenzen in app/ und views/ müssen existieren (verhindert 500 Undefined constant)
        foreach (['app', 'views'] as $scanDir) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->rootDir . '/' . $scanDir));
            foreach ($it as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $src = (string) file_get_contents($file->getPathname());
                if (preg_match_all('/(?:\\\\?App\\\\Enums\\\\)?SystemModule::([A-Z][A-Z0-9_]*)\b/', $src, $constMatches)) {
                    foreach (array_unique($constMatches[1]) as $constName) {
                        $this->assertTrue(
                            defined(SystemModule::class . '::' . $constName),
                            "SystemModule::{$constName} in {$file->getPathname()} ist definiert"
                        );
                    }
                }
            }
        }

        // CsvSafetyHelper::sanitizeRow existiert und wird in AuditLogController & CertificationController statt escapeRow() genutzt
        $this->assertTrue(method_exists(CsvSafetyHelper::class, 'sanitizeRow'), 'CsvSafetyHelper::sanitizeRow() existiert');
        $auditCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/AuditLogController.php');
        $this->assertTrue(str_contains($auditCtrl, 'CsvSafetyHelper::sanitizeRow('), 'AuditLogController nutzt CsvSafetyHelper::sanitizeRow()');
        $this->assertTrue(!str_contains($auditCtrl, 'CsvSafetyHelper::escapeRow('), 'AuditLogController nutzt kein undefiniertes CsvSafetyHelper::escapeRow()');
    }

    private function testRevisorAndCsatViewRenderingInRevisorAndAdminRoles(): void
    {
        $prevSession = $_SESSION ?? [];
        $prevReportingEnv = $_ENV['MODULE_REPORTING_CSAT_ENABLED'] ?? null;
        $utc = new DateTimeZone('UTC');
        $now = new DateTimeImmutable('2026-12-21 15:00:00', $utc);

        $renderTemplate = function (string $relPath, array $vars): string {
            extract($vars, EXTR_SKIP);
            ob_start();
            require $this->rootDir . '/' . $relPath;
            return (string) ob_get_clean();
        };

        $sampleLogs = [
            new AuditLog(
                id: 101,
                actorUserId: 1,
                actorUsername: 'admin',
                actorFullName: 'System Admin',
                entityType: 'ticket',
                entityId: 42,
                action: 'status_changed',
                oldValues: ['status' => 'open'],
                newValues: ['status' => 'resolved'],
                ipAddress: '192.0.2.10',
                userAgent: 'PHPUnit',
                createdAt: $now,
            ),
            new AuditLog(
                id: 102,
                actorUserId: null,
                actorUsername: null,
                actorFullName: null,
                entityType: 'system_settings',
                entityId: 0,
                action: 'cron_executed',
                oldValues: null,
                newValues: ['ok' => true],
                ipAddress: null,
                userAgent: null,
                createdAt: $now,
            ),
        ];

        $revisorVars = [
            'logs'          => $sampleLogs,
            'entityTypes'   => ['ticket', 'system_settings'],
            'actions'       => ['status_changed', 'cron_executed'],
            'actors'        => [],
            'totalCount'    => 2,
            'filteredCount' => 2,
            'summaryStats'  => ['total' => 2, 'last_24h' => 2, 'unique_actors_30d' => 1, 'oldest_at' => '2026-12-01 10:00:00'],
            'filter'        => new AuditLogFilterDto(),
            'currentPage'   => 1,
            'totalPages'    => 2,
            'entityLinks'   => [101 => '/tickets/42'],
        ];

        $csatVars = [
            'metrics' => new CsatMetricsDto(
                totalInvitations: 10,
                totalResponses: 5,
                responseRatePercent: 50.0,
                averageRating: 4.4,
                positiveRatePercent: 80.0,
                netCsatScore: 60.0,
                ratingBreakdown: [1 => 0, 2 => 1, 3 => 0, 4 => 1, 5 => 3],
            ),
            'feedbacks' => [
                new TicketFeedback(
                    id: 1,
                    ticketId: 42,
                    serviceCenterId: 1,
                    catalogItemId: null,
                    agentId: 2,
                    rating: 5,
                    comment: 'Schnelle Hilfe',
                    tokenHash: str_repeat('a', 64),
                    tokenExpiresAt: $now->modify('+7 days'),
                    submittedAt: $now,
                    ipAddressPseudonymized: '192.0.2.0',
                    createdAt: $now->modify('-1 day'),
                    ticketNumber: 'INC-2026-00042',
                    ticketTitle: 'VPN-Zugang',
                    serviceCenterName: 'IT-Service-Center',
                    catalogItemName: null,
                    agentName: 'Max Muster',
                ),
            ],
            'totalFeedbacks' => 1,
            'currentPage'    => 1,
            'totalPages'     => 1,
            'filter'         => new CsatReportFilterDto(),
            'dateFromStr'    => '',
            'dateToStr'      => '',
            'serviceCenters' => [],
            'catalogItems'   => [],
            'agents'         => [],
            'globalConfig'   => new CsatConfigurationDto(enabled: false, tokenValidityDays: 7, cooldownDays: 14, defaultSampleRate: 100),
            'canManage'      => false,
        ];

        try {
            // 1. Rolle REVISOR bei aktivem Modul reporting_csat
            $_ENV['MODULE_REPORTING_CSAT_ENABLED'] = 'true';
            ModuleManagementService::clearCache();
            $_SESSION = [
                'user_id'     => 9,
                'role_slug'   => 'revisor',
                'base_role'   => 'revisor',
                'permissions' => ['audit.view', 'csat.view', 'service_center.view_all'],
            ];

            $revisorHtml = $renderTemplate('views/revisor/index.php', $revisorVars);
            $this->assertTrue(str_contains($revisorHtml, '/reports/export?type=audit_compliance&format=pdf'), 'Revisor sieht PDF-Drucklink bei aktivem reporting_csat');
            $this->assertTrue(str_contains($revisorHtml, '/revisor/export'), 'Revisor sieht CSV-Exportlink');
            $this->assertTrue(!str_contains($revisorHtml, '192.0.2.10'), 'Revisor ohne audit.view_ip sieht keine Klartext-IP');

            $csatRevisorHtml = $renderTemplate('views/admin/csat/index.php', $csatVars);
            $this->assertTrue(str_contains($csatRevisorHtml, 'href="/reports"'), 'Revisor sieht Berichtexport-Link in /admin/csat bei aktivem reporting_csat');
            $this->assertTrue(!str_contains($csatRevisorHtml, '/admin/csat?tab=settings'), 'Revisor sieht keine Admin-CSAT-Einstellungsbuttons in /admin/csat');
            $this->assertTrue(str_contains($csatRevisorHtml, 'INC-2026-00042'), 'Revisor sieht CSAT-Feedbackzeilen in /admin/csat');

            // 2. Rolle ADMIN bei aktivem Modul reporting_csat
            $_SESSION = [
                'user_id'     => 1,
                'role_slug'   => 'admin',
                'base_role'   => 'admin',
                'permissions' => ['audit.view', 'audit.view_ip', 'csat.view', 'csat.manage', 'system.settings', 'report.view'],
            ];

            $adminRevisorHtml = $renderTemplate('views/revisor/index.php', $revisorVars);
            $this->assertTrue(str_contains($adminRevisorHtml, '/reports/export?type=audit_compliance&format=pdf'), 'Admin sieht PDF-Drucklink in /revisor');
            $this->assertTrue(str_contains($adminRevisorHtml, '192.0.2.10'), 'Admin mit audit.view_ip sieht Klartext-IP in /revisor');

            $csatAdminHtml = $renderTemplate('views/admin/csat/index.php', array_merge($csatVars, ['canManage' => true]));
            $this->assertTrue(str_contains($csatAdminHtml, '/admin/csat?tab=settings'), 'Admin sieht Einstellungs-Tab und Aktivieren-Link in /admin/csat');
            $this->assertTrue(str_contains($csatAdminHtml, 'href="/reports"'), 'Admin sieht Berichtexport-Link in /admin/csat');

            // 3. Deaktiviertes Modul reporting_csat: /revisor bleibt nutzbar mit CSV-Export, aber ohne PDF-Link
            $_ENV['MODULE_REPORTING_CSAT_ENABLED'] = 'false';
            ModuleManagementService::clearCache();
            $revisorNoReportingHtml = $renderTemplate('views/revisor/index.php', $revisorVars);
            $this->assertTrue(!str_contains($revisorNoReportingHtml, '/reports/export?type=audit_compliance&format=pdf'), 'PDF-Link wird bei deaktiviertem reporting_csat ausgeblendet');
            $this->assertTrue(str_contains($revisorNoReportingHtml, '/revisor/export'), 'CSV-Nachweis-Export bleibt in /revisor modulunabhängig aktiv');

            // 4. CsatController::parseFilterDate() lehnt ungültige Daten ohne Exception ab
            $parseDate = new ReflectionMethod(CsatController::class, 'parseFilterDate');
            $this->assertSame(null, $parseDate->invoke(null, 'invalid-date', '00:00:00', $utc), 'Ungültiges Datum in /admin/csat wirft keine Exception');
            $this->assertSame(null, $parseDate->invoke(null, '2026-02-31', '00:00:00', $utc), 'Nicht existierendes Kalenderdatum in /admin/csat wird abgewiesen');
            $validDt = $parseDate->invoke(null, '2026-12-21', '00:00:00', $utc);
            $this->assertTrue($validDt instanceof DateTimeImmutable && $validDt->format('Y-m-d H:i:s') === '2026-12-21 00:00:00', 'Gültiges ISO-Datum wird in UTC geparst');
        } finally {
            $_SESSION = $prevSession;
            if ($prevReportingEnv === null) {
                unset($_ENV['MODULE_REPORTING_CSAT_ENABLED']);
            } else {
                $_ENV['MODULE_REPORTING_CSAT_ENABLED'] = $prevReportingEnv;
            }
            ModuleManagementService::clearCache();
        }
    }

    private function testTicketPaginationCountAndBulkGuards(): void
    {
        $pdo = $this->createRecordingPdo(fetchColumnValue: 83, fetchAllRows: []);
        $repo = new TicketRepository($pdo);

        // Leere onlyTicketIds -> Kurzschluss ohne DB-Query
        $zeroCount = $repo->countByFilter(new TicketFilterDto(onlyTicketIds: []));
        $this->assertSame(0, $zeroCount, 'countByFilter liefert 0 bei explizit leerer onlyTicketIds-Liste');
        $this->assertSame(0, count($pdo->queries), 'Kein unnötiger SQL-Aufruf bei leerer onlyTicketIds-Liste');

        // Volltext + Ungelesen-Filter
        $filter = new TicketFilterDto(
            searchQuery:    '50%_vpn!test',
            activityFilter: 'unread',
            viewerUserId:   11,
            limit:          25,
            offset:         50,
        );
        $cnt = $repo->countByFilter($filter);
        $this->assertSame(83, $cnt, 'countByFilter liefert Zeilenzahl');

        $sql = $pdo->queries[0]['sql'] ?? '';
        $params = $pdo->queries[0]['params'] ?? [];
        $this->assertTrue(str_contains($sql, 'SELECT COUNT(*)'), 'countByFilter führt COUNT(*) aus');
        $this->assertTrue(str_contains($sql, 'ticket_user_reads'), 'countByFilter joint ticket_user_reads für unread-Filter');
        $this->assertTrue(str_contains($sql, "ESCAPE '!'"), 'TicketRepository nutzt portables ESCAPE !');
        $this->assertSame('%50!%!_vpn!!test%', $params[':q1'] ?? null, 'TicketRepository maskiert !, % und _ korrekt');

        // Controller- & View-Struktur für Paginierung + Bulk
        $ticketCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/TicketController.php');
        $ticketIndex = (string) file_get_contents($this->rootDir . '/views/tickets/index.php');
        $ticketJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/tickets.js');

        $this->assertTrue(str_contains($ticketCtrl, 'public function bulkAction('), 'TicketController::bulkAction vorhanden');
        $this->assertTrue(str_contains($ticketCtrl, 'TicketStatus::RESOLVED, TicketStatus::CLOSED'), 'Bulk-Status schließt resolved/closed aus');
        $this->assertTrue(str_contains($ticketCtrl, 'hasStaffCenterAccess'), 'Bulk-Aktion prüft Center-Zugriff je Ticket');
        $this->assertTrue(str_contains($ticketIndex, 'id="ticket-bulk-form"'), 'Ticket-Übersicht enthält Bulk-Aktionsleiste');
        $this->assertTrue(str_contains($ticketIndex, 'form="ticket-bulk-form"'), 'Ticket-Checkboxen nutzen HTML5 form-Attribut ohne verschachtelte Forms');
        $this->assertTrue(str_contains($ticketIndex, "data-confirm-title=\"<?= _e('tickets.index.bulk_confirm_title') ?>\""), 'Bulk-Bestätigungsdialog setzt expliziten Aktionstitel statt Lösch-Fallback');
        $this->assertTrue(str_contains($ticketIndex, 'data-confirm-type="warning"'), 'Bulk-Bestätigungsdialog nutzt Typ warning statt danger');
        $this->assertTrue(str_contains($ticketIndex, "data-confirm-btn=\"<?= _e('tickets.index.bulk_btn_apply') ?>\""), 'Bulk-Bestätigungsdialog nutzt Aktionsbutton statt Löschen');
        $this->assertTrue(str_contains($ticketIndex, 'table-pagination-bar'), 'Ticket-Übersicht enthält Paginierungsleiste');
        $this->assertTrue(str_contains($ticketJs, 'ticket-bulk-select-all'), 'tickets.js verdrahtet Bulk-Auswahl');
    }

    private function testIrmExportAndBulkReviewStructure(): void
    {
        $certCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/Irm/CertificationController.php');
        $certView = (string) file_get_contents($this->rootDir . '/views/irm/certification_show.php');
        $irmJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/irm.js');

        $this->assertTrue(str_contains($certCtrl, 'public function exportCsv('), 'CertificationController::exportCsv vorhanden');
        $this->assertTrue(str_contains($certCtrl, 'public function bulkDecide('), 'CertificationController::bulkDecide vorhanden');
        $this->assertTrue(str_contains($certCtrl, 'CsvSafetyHelper::sanitizeRow'), 'IRM-CSV-Export nutzt CsvSafetyHelper::sanitizeRow()');
        $this->assertTrue(!str_contains($certCtrl, 'CsvSafetyHelper::escapeRow'), 'IRM-CSV-Export nutzt kein undefiniertes CsvSafetyHelper::escapeRow()');
        $this->assertTrue(str_contains($certCtrl, 'Content-Security-Policy: sandbox'), 'IRM-CSV-Export setzt Sandbox-CSP');
        $this->assertTrue(str_contains($certView, '/export'), 'IRM-Kampagnenansicht verlinkt CSV-Export');
        $this->assertTrue(str_contains($certView, 'id="irm-bulk-decide-form"'), 'IRM-Kampagnenansicht enthält Bulk-Review-Leiste');
        $this->assertTrue(str_contains($certView, 'form="irm-bulk-decide-form"'), 'IRM-Checkboxen nutzen HTML5 form-Attribut');
        $this->assertTrue(str_contains($irmJs, 'initIrmBulkReview'), 'irm.js initialisiert Bulk-Review');
    }

    private function testSidebarDualControlCounterAndRbacMatrix(): void
    {
        $enabledModules = new class extends ModuleManagementService {
            public function isEnabled(SystemModule|string $module): bool
            {
                return true;
            }
        };

        $adminNav = new NavigationService(
            moduleService: $enabledModules,
            permissionChecker: static fn(string $p): bool => true,
            mimResponderChecker: static fn(int $id): bool => false,
            pendingDualControlCounter: static fn(): int => 4,
        );

        $adminGroups = $adminNav->buildForContext(new NavigationContextDto(
            currentPath:             '/',
            currentTab:              '',
            roleSlug:                'admin',
            userId:                  1,
            isReadOnlyRevisor:       false,
            pendingDualControlCount: 4,
        ));

        $rolesBadgeAdmin = null;
        foreach ($adminGroups as $g) {
            foreach ($g->items as $it) {
                if ($it->href === '/admin/roles') {
                    $rolesBadgeAdmin = $it->badgeCount;
                }
            }
        }
        $this->assertSame(4, $rolesBadgeAdmin, 'System-Admin sieht 4AP-Zähler (4) am Menüpunkt Rollen & Berechtigungen');

        // Revisor darf KEINEN aktiven 4AP-Handlungszähler erhalten
        $revisorGroups = $adminNav->buildForContext(new NavigationContextDto(
            currentPath:             '/revisor',
            currentTab:              '',
            roleSlug:                'revisor',
            userId:                  9,
            isReadOnlyRevisor:       true,
            pendingDualControlCount: 4,
        ));
        $rolesBadgeRevisor = null;
        foreach ($revisorGroups as $g) {
            foreach ($g->items as $it) {
                if ($it->href === '/admin/roles') {
                    $rolesBadgeRevisor = $it->badgeCount;
                }
            }
        }
        $this->assertSame(null, $rolesBadgeRevisor, 'Revisor sieht keinen 4AP-Handlungszähler in der Sidebar');

        $sidebarView = (string) file_get_contents($this->rootDir . '/views/partials/sidebar.php');
        $rbacView = (string) file_get_contents($this->rootDir . '/views/admin/role_permissions.php');
        $rbacJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/admin_users_rbac.js');

        $this->assertTrue(str_contains($sidebarView, 'nav-link-badge'), 'Sidebar rendert Badge für NavigationItemDto::$badgeCount');
        $this->assertTrue(!str_contains($rbacView, '($isChecked || $pendingGrant !== null)'), 'Ausstehende 4AP-Anträge setzen Checkbox nicht mehr fälschlich auf checked');
        $this->assertTrue(str_contains($rbacView, 'id="perm-status-filter"'), 'RBAC-Matrix enthält Statusfilter');
        $this->assertTrue(str_contains($rbacView, 'adm-rbac-sticky-bar'), 'RBAC-Matrix enthält Sticky-Save-Bar');
        $this->assertTrue(str_contains($rbacView, 'id="role-perm-total-active"'), 'RBAC-Matrix zeigt Live-Gesamtzähler aktiver Rechte');
        $this->assertTrue(str_contains($rbacJs, 'statusFilterId'), 'admin_users_rbac.js unterstützt Statusfilter in setupCollapsibleMatrix');
    }

    private function testCmdbTopologyDriftsAndBaselineDiff(): void
    {
        $topoView = (string) file_get_contents($this->rootDir . '/views/cmdb/topology.php');
        $cmdbJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/cmdb_assets.js');
        $driftsView = (string) file_get_contents($this->rootDir . '/views/cmdb/drifts.php');
        $diffView = (string) file_get_contents($this->rootDir . '/views/cmdb/baseline_diff.php');

        $this->assertTrue(str_contains($topoView, 'data-type-labels') && str_contains($topoView, 'data-status-labels'), 'Topologie-View übergibt lokalisierte Typ-/Status-Labels');
        $this->assertTrue(str_contains($topoView, 'impacted_applications') && str_contains($topoView, 'impacted_infrastructure'), 'Topologie-View zeigt alle 3 Blast-Radius-Listen');
        $this->assertTrue(str_contains($cmdbJs, 'distMap') && str_contains($cmdbJs, 'stroke-dasharray'), 'cmdb_assets.js nutzt BFS-Ring-Layout und äußeren Root-Fokusring');

        // DriftRepository Statusgruppen-Filter
        $driftPdo = $this->createRecordingPdo(fetchColumnValue: 0, fetchAllRows: []);
        $driftRepo = new CiDriftRepository($driftPdo);
        $driftRepo->findByStatusGroup('open', 15);
        $driftRepo->findByStatusGroup('resolved', null);
        $this->assertTrue(str_contains($driftPdo->queries[0]['sql'], "IN ('detected', 'acknowledged')"), 'Drift-Filter open filtert auf detected/acknowledged');
        $this->assertTrue(str_contains($driftPdo->queries[1]['sql'], "IN ('accepted_as_baseline', 'reverted')"), 'Drift-Filter resolved filtert auf accepted_as_baseline/reverted');

        $this->assertTrue(str_contains($driftsView, 'name="status"') && str_contains($driftsView, 'name="notes"') && str_contains($driftsView, 'value="acknowledged"'), 'Drift-View enthält Statusfilter, Notizfeld und Zur-Kenntnis-Button');
        $this->assertTrue(!str_contains($driftsView, '<td class="text-danger"><del>'), 'Invertierte Soll-/Ist-Farben in drifts.php behoben');
        $this->assertTrue(str_contains($diffView, 'status_missing_in_target') && str_contains($diffView, 'status_added'), 'Baseline-Diff übersetzt missing_in_target & added');
        $this->assertTrue(!str_contains($diffView, '<td class="text-danger"><del>'), 'Invertierte Soll-/Ist-Farben in baseline_diff.php behoben');
    }

    private function testMajorIncidentWarRoomAndPirPolish(): void
    {
        $mimCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/MajorIncidentController.php');
        $warRoom = (string) file_get_contents($this->rootDir . '/views/major_incidents/war_room.php');
        $pir = (string) file_get_contents($this->rootDir . '/views/major_incidents/pir.php');

        $this->assertTrue(str_contains($mimCtrl, 'isConfidentialCenter'), 'MajorIncidentController prüft Vertraulichkeit des Service-Centers');
        $this->assertTrue(str_contains($mimCtrl, 'close_via_pir_required'), 'Direktes Schließen im War-Room wird serverseitig an PIR verwiesen');
        $this->assertTrue(!str_contains($warRoom, '&larr;') && !str_contains($warRoom, '&rarr;'), 'War-Room enthält keine HTML-Pfeil-Entitäten mehr');
        $this->assertTrue(str_contains($warRoom, 'confidential_status_page_blocked'), 'War-Room blendet Status-Page-Sync bei vertraulichen Centern aus');
        $this->assertTrue(str_contains($warRoom, 'directStatuses'), 'War-Room filtert CLOSED aus direkten Status-Dropdowns');
        $this->assertTrue(str_contains($pir, 'section_highlights') && str_contains($pir, 'pir-highlight-item'), 'PIR rendert angepinnte Executive Highlights');
        $this->assertTrue(str_contains($pir, '/problems/create?incident_id='), 'PIR bietet 1-Klick-CTA zum Folge-Problem (RCA)');
    }

    private function testVulnerabilitiesWebhooksAndGlobalSearchPolish(): void
    {
        $filter = new VulnerabilityFindingFilterDto(status: 'active', assignedUserId: 23);
        $this->assertSame(23, $filter->assignedUserId, 'VulnerabilityFindingFilterDto unterstützt assignedUserId');

        $vPdo = $this->createRecordingPdo(fetchColumnValue: 0, fetchAllRows: []);
        $vRepo = new VulnerabilityFindingRepository($vPdo);
        $vRepo->search($filter, null, []);
        $this->assertTrue(str_contains($vPdo->queries[0]['sql'], 'f.`assigned_user_id` = :assigned_uid'), 'VulnerabilityFindingRepository filtert nach assigned_user_id');

        $vulnViews = [
            'views/vulnerabilities/index.php',
            'views/vulnerabilities/show.php',
            'views/vulnerabilities/advisory_show.php',
            'views/vulnerabilities/triage.php',
            'views/vulnerabilities/exceptions.php',
            'views/vulnerabilities/reports.php',
            'views/vulnerabilities/campaigns.php',
            'views/vulnerabilities/campaign_show.php',
            'views/admin/vulnerabilities/index.php',
        ];
        foreach ($vulnViews as $rel) {
            $src = (string) file_get_contents($this->rootDir . '/' . $rel);
            $this->assertTrue(!str_contains($src, 'number_format('), "{$rel} nutzt format_number() statt number_format()");
            $this->assertTrue(!str_contains($src, '<td class="action-group">'), "{$rel} nutzt kein <td class=\"action-group\">");
        }

        $vIndex = (string) file_get_contents($this->rootDir . '/views/vulnerabilities/index.php');
        $vShow = (string) file_get_contents($this->rootDir . '/views/vulnerabilities/show.php');
        $vAdv = (string) file_get_contents($this->rootDir . '/views/vulnerabilities/advisory_show.php');
        $vTriage = (string) file_get_contents($this->rootDir . '/views/vulnerabilities/triage.php');

        $this->assertTrue(str_contains($vIndex, 'name="assigned_to" value="me"'), 'Schwachstellen-Cockpit enthält Meine-Findings-Filter');
        $this->assertTrue(str_contains($vShow, 'advisory_context_title'), 'Finding-Detailansicht zeigt Advisory-Beschreibung');
        $this->assertTrue(str_contains($vAdv, 'vulnerabilities.advisory.products_title'), 'Advisory-Detailansicht rendert Produkt-/Versionstabelle');
        $this->assertTrue(!str_contains($vTriage, '>CPE-2.3-Präfix<') && !str_contains($vTriage, '>PURL-Präfix<'), 'Triage-View enthält keine hartcodierten Präfix-Labels');

        // Webhooks Edit & GlobalSearch i18n
        $webhooksView = (string) file_get_contents($this->rootDir . '/views/admin/webhooks.php');
        $adminIntJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/admin_integrations.js');
        $globalSearch = (string) file_get_contents($this->rootDir . '/app/Services/GlobalSearchService.php');

        $this->assertTrue(str_contains($webhooksView, 'data-webhook-edit="true"'), 'Webhook-Tabelle bietet Bearbeiten-Schaltfläche');
        $this->assertTrue(str_contains($adminIntJs, 'data-webhook-edit'), 'admin_integrations.js verdrahtet Webhook-Bearbeiten-Modal');
        $this->assertTrue(!str_contains($globalSearch, "'Advisory | '"), 'GlobalSearchService nutzt i18n statt hartcodiertem Advisory-Präfix');
    }
}

/**
 * Leichtgewichtiger Mock-PDO ohne ext-pdo_sqlite-Abhängigkeit zur SQL-/Parameter-Prüfung.
 */
final class RecordingMockPdo extends PDO
{
    /** @var list<array{sql: string, params: array<int|string, mixed>}> */
    public array $queries = [];

    /**
     * @param list<array<string, mixed>> $fetchAllRows
     */
    public function __construct(
        private mixed $fetchColumnValue = 0,
        private array $fetchAllRows = [],
    ) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new RecordingMockStatement($this, $query, $this->fetchColumnValue, $this->fetchAllRows);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $this->queries[] = ['sql' => $query, 'params' => []];
        return new RecordingMockStatement($this, $query, $this->fetchColumnValue, $this->fetchAllRows);
    }
}

final class RecordingMockStatement extends PDOStatement
{
    private int $cursor = 0;

    /**
     * @param list<array<string, mixed>> $rows
     */
    public function __construct(
        private RecordingMockPdo $pdo,
        private string $sql,
        private mixed $fetchColumnValue,
        private array $rows,
    ) {}

    public function execute(?array $params = null): bool
    {
        $this->pdo->queries[] = ['sql' => $this->sql, 'params' => $params ?? []];
        $this->cursor = 0;
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->fetchColumnValue;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (!isset($this->rows[$this->cursor])) {
            return false;
        }
        return $this->rows[$this->cursor++];
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new ProcessExcellenceAndRevisorHubTest())->runAll();
}
