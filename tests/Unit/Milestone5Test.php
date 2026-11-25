<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\ExportDocumentDto;
use App\DTOs\GdprAnonymizationRequestDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\ReportExportRequestDto;
use App\Enums\ExportFormat;
use App\Enums\ReportType;
use App\Models\GdprCleanupLog;
use App\Repositories\AuditLogRepository;
use App\Repositories\ReportingRepository;
use App\Services\AttachmentService;
use App\Services\AuditLoggerService;
use App\Services\GdprAnonymizerService;
use App\Services\ReportingService;
use DateTimeImmutable;
use PDO;
use ReflectionClass;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists(MockPdo::class)) {
    class MockPdo extends PDO
    {
        public function __construct() {}
        public function beginTransaction(): bool { return true; }
        public function commit(): bool { return true; }
        public function rollBack(): bool { return true; }
        public function inTransaction(): bool { return false; }
    }
}

/**
 * Unit-Test-Suite für Meilenstein 5:
 * - Enterprise Reporting & Echtzeit-KPIs (MTTR, FCR, Netto-SLA, Backlog)
 * - Berichts- und Nachweis-Exporte (CSV mit UTF-8 BOM, revisionssicheres HTML/Druck-PDF)
 * - Automatisierte DSGVO-Pseudonymisierung bei vollem Erhalt der Prozessstatistik
 */
final class Milestone5Test
{
    private int $assertions = 0;
    private MockPdo $pdo;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-17 12:00:00');
            }
        };
        $this->pdo = new MockPdo();
    }

    public function runAll(): void
    {
        $this->testReportEnums();
        $this->testKpiDashboardMetricsCalculation();
        $this->testCsvExportWithUtf8Bom();
        $this->testPrintHtmlExportStructure();
        $this->testFindAuditLogsForExportQuery();
        $this->testGdprDryRunSimulation();
        $this->testGdprPseudonymizationScrubbingAndIntegrity();

        echo "[OK] Milestone5Test: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testReportEnums(): void
    {
        $this->assertSame('kpi_summary', ReportType::KPI_SUMMARY->value, 'ReportType KPI_SUMMARY');
        $this->assertSame('audit_compliance', ReportType::AUDIT_COMPLIANCE->value, 'ReportType AUDIT_COMPLIANCE');
        $this->assertSame('csv', ExportFormat::CSV->value, 'ExportFormat CSV');
        $this->assertSame('text/csv; charset=UTF-8', ExportFormat::CSV->mimeType(), 'ExportFormat CSV MIME');
        $this->assertSame('pdf', ExportFormat::PDF->value, 'ExportFormat PDF');
    }

    private function testKpiDashboardMetricsCalculation(): void
    {
        $auditLogger = $this->createMockAuditLogger();

        $repoMock = new class($this->pdo) extends ReportingRepository {
            public function calculateMttrMinutes(): int {
                return 150; // 2.5 Stunden
            }
            public function calculateFcrRate(): float {
                return 78.5; // 78.5%
            }
            public function calculateSlaComplianceRate(): float {
                return 94.2; // 94.2%
            }
            public function getTicketStatusTotals(): array {
                return ['totalResolved' => 120, 'totalBreached' => 7, 'totalOpen' => 18];
            }
            public function getBacklogByPriority(): array {
                return ['p1_critical' => 1, 'p2_high' => 4, 'p3_medium' => 10, 'p4_low' => 3];
            }
            public function getBacklogByStatus(): array {
                return ['new' => 3, 'in_progress' => 11, 'pending_customer' => 4];
            }
            public function getVolumeByType(): array {
                return ['incident' => 90, 'service_request' => 45, 'change' => 3];
            }
        };

        $reportingService = new ReportingService($repoMock, $auditLogger, $this->clock);
        $kpi = $reportingService->getKpiDashboard();

        $this->assertSame(150, $kpi->mttrMinutes, 'MTTR in Minuten');
        $this->assertSame(2.5, $kpi->mttrHours, 'MTTR in Stunden umgerechnet');
        $this->assertSame(78.5, $kpi->firstContactResolutionRatePercent, 'FCR Rate');
        $this->assertSame(94.2, $kpi->slaComplianceRatePercent, 'SLA Erfüllungsgrad');
        $this->assertSame(18, $kpi->totalOpenBacklog, 'Gesamter offener Backlog');
        $this->assertSame(1, $kpi->backlogByPriority['p1_critical'], 'P1 Tickets im Backlog');
    }

    private function testCsvExportWithUtf8Bom(): void
    {
        $auditLogger = $this->createMockAuditLogger();

        $repoMock = new class($this->pdo) extends ReportingRepository {
            public function findTicketsForExport(?string $startDate = null, ?string $endDate = null, ?array $allowedCenterIds = null): array {
                return [
                    [
                        'ticket_number' => 'INC-2026-00001',
                        'type'          => 'incident',
                        'title'         => 'VPN Störung Homeoffice',
                        'status'        => 'resolved',
                        'priority'      => 'p2_high',
                    ],
                    [
                        'ticket_number' => 'SRQ-2026-00002',
                        'type'          => 'service_request',
                        'title'         => 'Neuer Laptop für Onboarding',
                        'status'        => 'closed',
                        'priority'      => 'p3_medium',
                    ],
                ];
            }
        };

        $reportingService = new ReportingService($repoMock, $auditLogger, $this->clock);

        $export = $reportingService->generateExport(new ReportExportRequestDto(
            reportType: ReportType::KPI_SUMMARY,
            format:     ExportFormat::CSV,
            userId:     1,
        ));

        $this->assertStringContains('.csv', $export->filename, 'Dateiendung ist .csv');
        $this->assertSame('text/csv; charset=UTF-8', $export->mimeType, 'MIME-Typ korrekt');

        // Prüfen, ob der UTF-8 BOM (\xEF\xBB\xBF) am Anfang steht (Excel-Kompatibilität)
        $bom = substr($export->content, 0, 3);
        $this->assertSame("\xEF\xBB\xBF", $bom, 'CSV beginnt mit UTF-8 Byte Order Mark (BOM)');

        // Prüfen, ob Spaltenheader und Datensätze im CSV vorkommen
        $this->assertStringContains('ticket_number;type;title;status;priority', $export->content, 'CSV Header enthalten');
        $this->assertStringContains('INC-2026-00001;incident;"VPN Störung Homeoffice"', $export->content, 'Datensatz 1 enthalten');
    }

    private function testPrintHtmlExportStructure(): void
    {
        $auditLogger = $this->createMockAuditLogger();

        $repoMock = new class($this->pdo) extends ReportingRepository {
            public function findAuditLogsForExport(?string $startDate = null, ?string $endDate = null): array {
                return [
                    [
                        'id'         => 1,
                        'created_at' => '2026-10-17 10:00:00',
                        'action'     => 'ticket_created',
                        'entity_type'=> 'ticket',
                        'entity_id'  => 101,
                    ],
                ];
            }
        };

        $reportingService = new ReportingService($repoMock, $auditLogger, $this->clock);

        $export = $reportingService->generateExport(new ReportExportRequestDto(
            reportType: ReportType::AUDIT_COMPLIANCE,
            format:     ExportFormat::PDF,
            userId:     1,
        ));

        $this->assertStringContains('.html', $export->filename, 'Dateiname für Druckbericht ist HTML');
        $this->assertStringContains('<!DOCTYPE html>', $export->content, 'HTML Doctype enthalten');
        $this->assertStringContains('Revisions- &amp; Compliance-Audit-Trail', $export->content, 'Titel im Druckbericht');
        $this->assertStringContains('ticket_created', $export->content, 'Audit-Aktion in Tabelle');
    }

    private function testFindAuditLogsForExportQuery(): void
    {
        $capturedSql = '';

        $pdoMock = new class($capturedSql) extends PDO {
            public function __construct(private string &$sqlRef) {}
            public function prepare(string $query, array $options = []): \PDOStatement|false {
                $this->sqlRef = $query;
                throw new \RuntimeException('SQL_CAPTURED');
            }
        };

        $repo = new ReportingRepository($pdoMock);
        try {
            $repo->findAuditLogsForExport('2026-10-01', '2026-10-17');
        } catch (\RuntimeException $e) {
            $this->assertSame('SQL_CAPTURED', $e->getMessage(), 'Abfrage wurde an PDO::prepare übergeben');
        }

        $this->assertStringContains('al.actor_user_id', $capturedSql, 'Query nutzt actor_user_id statt user_id');
        $this->assertTrue(!str_contains($capturedSql, 'al.user_id'), 'Query enthält kein fehlerhaftes al.user_id');
        $this->assertStringContains('al.old_values', $capturedSql, 'Query nutzt al.old_values');
        $this->assertStringContains('al.new_values', $capturedSql, 'Query nutzt al.new_values');
        $this->assertStringContains('LEFT JOIN `users` u ON al.actor_user_id = u.id', $capturedSql, 'Query verknüpft actor_user_id mit users.id');
        $this->assertStringContains(':start_date', $capturedSql, 'Query bindet start_date');
        $this->assertStringContains(':end_date', $capturedSql, 'Query bindet end_date');
    }

    private function testGdprDryRunSimulation(): void
    {
        $auditLogger = $this->createMockAuditLogger();
        $attService = (new ReflectionClass(AttachmentService::class))->newInstanceWithoutConstructor();

        $repoMock = new class($this->pdo) extends ReportingRepository {
            public function findUsersForAnonymization(DateTimeImmutable $cutoffDate): array {
                return [
                    ['id' => 10, 'username' => 'max.mustermann', 'email' => 'max@example.com'],
                    ['id' => 11, 'username' => 'erika.muster', 'email' => 'erika@example.com'],
                ];
            }
            public function findClosedTicketIdsOlderThan(DateTimeImmutable $cutoffDate): array {
                return [101, 102, 103];
            }
            public function findAttachmentsForDeletion(DateTimeImmutable $cutoffDate): array {
                return [
                    ['id' => 1, 'stored_uuid_filename' => 'uuid-1.pdf'],
                ];
            }
        };

        $gdpr = new GdprAnonymizerService($this->pdo, $repoMock, $attService, $auditLogger, $this->clock);

        $result = $gdpr->runCleanup(new GdprAnonymizationRequestDto(
            retentionDays:     365,
            dryRun:            true,
            triggeredByUserId: 1,
        ));

        $this->assertTrue($result->success, 'Dry-Run erfolgreich');
        $this->assertSame(2, $result->usersAnonymized, '2 Benutzer simuliert');
        $this->assertSame(3, $result->ticketsScrubbed, '3 Tickets simuliert');
        $this->assertSame(1, $result->attachmentsDeleted, '1 Dateianhang simuliert');
        $this->assertStringContains('[DRY-RUN]', $result->logMessages[1], 'Log-Meldung enthält [DRY-RUN]');
    }

    private function testGdprPseudonymizationScrubbingAndIntegrity(): void
    {
        $auditLogger = $this->createMockAuditLogger();

        $deletedPhysicalFiles = [];
        $attService = new class extends AttachmentService {
            public array $deletedFiles = [];
            public function __construct() {}
            public function deletePhysicalFile(string $storedUuidFilename): void {
                $this->deletedFiles[] = $storedUuidFilename;
            }
        };

        $anonymizedUsers = [];
        $scrubbedTickets = [];
        $deletedAttIds   = [];
        $cleanupLogs     = [];

        $repoMock = new class($this->pdo) extends ReportingRepository {
            public array $anonymizedUsers = [];
            public array $scrubbedTickets = [];
            public array $deletedAttIds = [];

            public function findUsersForAnonymization(DateTimeImmutable $cutoffDate): array {
                return [['id' => 25, 'username' => 'inactive.user', 'email' => 'old@example.com']];
            }
            public function anonymizeUser(int $userId): void {
                $this->anonymizedUsers[] = $userId;
            }
            public function findClosedTicketIdsOlderThan(DateTimeImmutable $cutoffDate): array {
                return [501];
            }
            public function scrubTicketDetails(int $ticketId): void {
                $this->scrubbedTickets[] = $ticketId;
            }
            public function findAttachmentsForDeletion(DateTimeImmutable $cutoffDate): array {
                return [['id' => 88, 'stored_uuid_filename' => 'secret-data.pdf']];
            }
            public function deleteAttachmentRecord(int $attachmentId): void {
                $this->deletedAttIds[] = $attachmentId;
            }
            public function insertGdprCleanupLog(int $retentionDays, int $usersAnonymized, int $ticketsScrubbed, int $commentsScrubbed, int $attachmentsDeleted, string $status, string $details): int {
                return 1;
            }
        };

        $gdpr = new GdprAnonymizerService($this->pdo, $repoMock, $attService, $auditLogger, $this->clock);

        $result = $gdpr->runCleanup(new GdprAnonymizationRequestDto(
            retentionDays:     365,
            dryRun:            false,
            triggeredByUserId: 1,
        ));

        $this->assertTrue($result->success, 'Echter Bereinigungslauf erfolgreich');
        $this->assertSame(1, $result->usersAnonymized, '1 Benutzer pseudonymisiert');
        $this->assertSame(1, $result->ticketsScrubbed, '1 Ticket bereinigt');
        $this->assertSame(1, $result->attachmentsDeleted, '1 Anhang gelöscht');
        $this->assertSame([25], $repoMock->anonymizedUsers, 'User #25 wurde pseudonymisiert');
        $this->assertSame([501], $repoMock->scrubbedTickets, 'Ticket #501 wurde gescrubbt');
        $this->assertSame([88], $repoMock->deletedAttIds, 'Anhang #88 gelöscht');
        $this->assertSame(['secret-data.pdf'], $attService->deletedFiles, 'Physische Datei gelöscht');
    }

    private function createMockAuditLogger(): AuditLoggerService
    {
        $repo = new class($this->pdo) extends AuditLogRepository {
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                return 1;
            }
        };

        return new AuditLoggerService($repo, $this->clock);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: " . var_export($expected, true) . ", Erhalten: " . var_export($actual, true) . ")");
        }
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertStringContains(string $needle, string $haystack, string $message): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} ('{$needle}' nicht in '{$haystack}')");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new Milestone5Test())->runAll();
}
