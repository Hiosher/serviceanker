<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\DTOs\Procurement\SaveProcurementPdfSettingsDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\ProcurementDocumentCategory;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Models\AppProcurementAttachment;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementGateVote;
use App\Models\AppProcurementRequest;
use App\Models\AppProcurementTestCase;
use App\Models\AuditLog;
use App\Repositories\AuditLogRepository;
use App\Services\AppProcurementPdfService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Test für F-052: Standardisierung des Beschaffungs- & Compliance-PDF-Dossiers.
 */
class ProcurementStandardizedDossierPdfTest
{
    private MockPdfPdo $pdo;
    private MockPdfAuditRepo $auditRepo;
    private AppProcurementPdfService $pdfService;
    private ClockInterface $clock;
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->setUp();
        $this->testDefaultPdfSettings();

        $this->setUp();
        $this->testSavePdfSettingsPersistsAndAudits();

        $this->setUp();
        $this->testGenerateDossierPdfContainsAllStandardChaptersAndNoSignatures();

        $this->setUp();
        $this->testGenerateDossierPdfIncludesAuditLogChronology();

        echo "[OK] ProcurementStandardizedDossierPdfTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function setUp(): void
    {
        $this->pdo        = new MockPdfPdo();
        $this->auditRepo  = new MockPdfAuditRepo($this->pdo);
        $this->clock      = new SystemClock();
        $this->pdfService = new AppProcurementPdfService($this->clock, $this->pdo, $this->auditRepo);
    }

    private function testDefaultPdfSettings(): void
    {
        $settings = $this->pdfService->getPdfSettings();
        $this->assertSame(AppProcurementPdfService::DEFAULT_TITLE, $settings['document_title']);
        $this->assertSame(AppProcurementPdfService::DEFAULT_SUBTITLE, $settings['document_subtitle']);
        $this->assertSame(AppProcurementPdfService::DEFAULT_FOOTER, $settings['footer_text']);
    }

    private function testSavePdfSettingsPersistsAndAudits(): void
    {
        $dto = new SaveProcurementPdfSettingsDto(
            documentTitle:    'Unternehmensweites Freigabedossier Enterprise',
            documentSubtitle: 'Audit-geprüfter Nachweis nach ISO 27001',
            footerText:       'Firma GmbH | Vorgang: {request_number}',
        );

        $this->pdfService->savePdfSettings($dto, 42, '192.168.1.100', 'PHPUnit');

        $updated = $this->pdfService->getPdfSettings();
        $this->assertSame('Unternehmensweites Freigabedossier Enterprise', $updated['document_title']);
        $this->assertSame('Audit-geprüfter Nachweis nach ISO 27001', $updated['document_subtitle']);
        $this->assertSame('Firma GmbH | Vorgang: {request_number}', $updated['footer_text']);

        $this->assertCount(1, $this->auditRepo->records);
        $rec = $this->auditRepo->records[0];
        $this->assertSame(42, $rec->actorUserId);
        $this->assertSame('system_settings', $rec->entityType);
        $this->assertSame('procurement.pdf_settings.updated', $rec->action);
    }

    private function testGenerateDossierPdfContainsAllStandardChaptersAndNoSignatures(): void
    {
        $request = new AppProcurementRequest(
            id:                     10,
            requestNumber:          'APP-2026-00010',
            blueprintId:            1,
            title:                  'Test Procurement Application',
            applicationName:        'CloudApp Pro',
            vendorName:             'CloudVendor AG',
            targetVersion:          '3.0',
            deploymentModel:        ApplicationDeploymentModel::SAAS,
            status:                 ProcurementStatus::IN_REVIEW,
            currentStageKey:        'review',
            requesterUserId:        1,
            businessOwnerUserId:    null,
            technicalOwnerUserId:   null,
            serviceCenterId:        1,
            costCenter:             'IT-42',
            estimatedUsersCount:    50,
            estimatedOneTimeCost:   1200.0,
            estimatedAnnualCost:    6000.0,
            currency:               'EUR',
            intakeData:             ['business_need' => 'Erfassung von Kundenanfragen'],
            blueprintSnapshot:      [],
            finalDecisionSummary:   null,
            compiledConditionsText: 'Nur mit aktivierter MFA betreiben.',
            linkedCmdbCiId:         101,
            linkedContractId:       201,
            linkedLicenseId:        301,
            linkedChangeTicketId:   401,
            finalPdfStoragePath:    null,
            finalPdfSha256:         null,
            submittedAt:            new DateTimeImmutable('2026-11-01 10:00:00', new DateTimeZone('UTC')),
            completedAt:            null,
            createdAt:              new DateTimeImmutable('2026-11-01 09:30:00', new DateTimeZone('UTC')),
            updatedAt:              new DateTimeImmutable('2026-11-01 10:00:00', new DateTimeZone('UTC')),
            completionRecipients:   ['isb@firma.de'],
            slaProfileId:           null,
            slaPausedAt:            null,
            totalSlaPauseMinutes:   0,
            businessOwnerType:      'user',
            businessOwnerValue:     '1',
            functionalAdminUserId:  null,
            functionalAdminType:    'user',
            functionalAdminValue:   '3',
            technicalOwnerType:     'user',
            technicalOwnerValue:    '2',
            targetCiType:           'software',
            replacesProcurementId:  null,
            blueprintName:          'SaaS Cloud Onboarding',
            requesterName:          'Max Requester',
            businessOwnerName:      'Max Mustermann',
            functionalAdminName:    'Erika Muster',
            technicalOwnerName:     'Admin User',
            serviceCenterName:      'Zentrale IT',
        );

        $gate1 = new AppProcurementGateInstance(
            id:                    1,
            procurementId:         10,
            stageKey:              'stage_arch',
            stageTitle:            'Architektur & IT-Sicherheit',
            stageOrder:            1,
            gateKey:               'gate_sec',
            gateTitle:             'ISB & Datenschutz',
            gateOrder:             1,
            dependsOnGateKeys:     [],
            assigneeType:          'role',
            assigneeValue:         'revisor',
            status:                ProcurementGateStatus::APPROVED,
            formSchema:            [['key' => 'toms_checked', 'label' => 'TOMs geprüft']],
            formData:              ['toms_checked' => 'yes'],
            conditionsText:        'Regelmäßiges Audit durchführen',
            decisionComment:       'Freigabe unter Vorbehalt',
            aiAssisted:            false,
            aiSourceAttachmentIds: [],
            decidedByUserId:       2,
            onBehalfOfUserId:      null,
            activatedAt:           new DateTimeImmutable('2026-11-01 10:05:00', new DateTimeZone('UTC')),
            decidedAt:             new DateTimeImmutable('2026-11-01 11:00:00', new DateTimeZone('UTC')),
            createdAt:             new DateTimeImmutable('2026-11-01 10:00:00', new DateTimeZone('UTC')),
            updatedAt:             new DateTimeImmutable('2026-11-01 11:00:00', new DateTimeZone('UTC')),
            requiredApprovalsCount: 1,
            approvalsReceivedCount: 1,
            slaTargetMinutes:      null,
            slaDueAt:              null,
            isAdhoc:               false,
            reopenedCount:         0,
            reopenedAt:            null,
            reopenedByUserId:      null,
            decidedByName:         'Prüfer ISB',
        );

        $gateSkipped = new AppProcurementGateInstance(
            id:                    2,
            procurementId:         10,
            stageKey:              'stage_arch',
            stageTitle:            'Architektur & IT-Sicherheit',
            stageOrder:            1,
            gateKey:               'gate_br',
            gateTitle:             'Betriebsrat Mitbestimmung',
            gateOrder:             2,
            dependsOnGateKeys:     [],
            assigneeType:          'role',
            assigneeValue:         'teamlead',
            status:                ProcurementGateStatus::SKIPPED_BY_CONDITION,
            formSchema:            [],
            formData:              [],
            conditionsText:        null,
            decisionComment:       null,
            aiAssisted:            false,
            aiSourceAttachmentIds: [],
            decidedByUserId:       null,
            onBehalfOfUserId:      null,
            activatedAt:           null,
            decidedAt:             null,
            createdAt:             new DateTimeImmutable('2026-11-01 10:00:00', new DateTimeZone('UTC')),
            updatedAt:             new DateTimeImmutable('2026-11-01 10:00:00', new DateTimeZone('UTC')),
            requiredApprovalsCount: 1,
            approvalsReceivedCount: 0,
        );

        $attachment = new AppProcurementAttachment(
            id:                   1,
            procurementId:        10,
            gateInstanceId:       1,
            uploadedByUserId:     1,
            documentCategory:     ProcurementDocumentCategory::TOMS_SECURITY,
            originalFilename:     'TOMs_CloudVendor.pdf',
            storagePath:          '/storage/attachments/test.pdf',
            mimeType:             'application/pdf',
            fileSizeBytes:        102400,
            sha256Hash:           'abc123def4567890123456789012345678901234567890123456789012345678',
            extractedText:        null,
            extractionStatus:     'none',
            createdAt:            new DateTimeImmutable('2026-11-01 10:10:00', new DateTimeZone('UTC')),
        );

        $pdfBytes = $this->pdfService->generateDossierPdf(
            request:         $request,
            gates:           [$gate1, $gateSkipped],
            attachments:     [$attachment],
            votes:           [],
            clarifications:  [],
            assigneeLookups: [],
            testCases:       [],
            auditLogs:       []
        );

        $this->assertStringStartsWith('%PDF-1.4', $pdfBytes);
        $this->assertStringEndsWith('%%EOF', trim($pdfBytes));

        // Alle 9 Standard-Kapitel müssen enthalten sein
        $this->assertStringContains('1. Steckbrief', $pdfBytes);
        $this->assertStringContains('2. Fachliche', $pdfBytes);
        $this->assertStringContains('3. Ergebnisse', $pdfBytes);
        $this->assertStringContains('4. Zusammenfassung verbindlicher Betriebsauflagen', $pdfBytes);
        $this->assertStringContains('5. Revisionssichere Freigabe', $pdfBytes);
        $this->assertStringContains('6. Test- &', $pdfBytes);
        $this->assertStringContains('7. Dokumentierte', $pdfBytes);
        $this->assertStringContains('8. Verkn', $pdfBytes);
        $this->assertStringContains('9. Chronologie', $pdfBytes);

        // Übersprungenes Gate muss aufgeführt sein
        $this->assertStringContains('Automatisch', $pdfBytes);

        // Standard-Vermerke bei leeren Abschnitten müssen vorhanden sein
        $this->assertStringContains('Keine gesonderten', $pdfBytes);
        $this->assertStringContains('Keine', $pdfBytes);

        // Kein Signaturblock
        $this->assertStringNotContains('Datum / Unterschrift / Freigabe', $pdfBytes);

        // Kryptografisches Siegel vorhanden
        $this->assertStringContains('Kryptografischer Dossier-Pr', $pdfBytes);
    }

    private function testGenerateDossierPdfIncludesAuditLogChronology(): void
    {
        $request = new AppProcurementRequest(
            id:                     10,
            requestNumber:          'APP-2026-00010',
            blueprintId:            1,
            title:                  'Audit Chronology Test',
            applicationName:        'AuditApp',
            vendorName:             'AuditVendor',
            targetVersion:          '1.0',
            deploymentModel:        ApplicationDeploymentModel::SAAS,
            status:                 ProcurementStatus::COMPLETED,
            currentStageKey:        'done',
            requesterUserId:        1,
            businessOwnerUserId:    null,
            technicalOwnerUserId:   null,
            serviceCenterId:        1,
            costCenter:             null,
            estimatedUsersCount:    null,
            estimatedOneTimeCost:   null,
            estimatedAnnualCost:    null,
            currency:               'EUR',
            intakeData:             [],
            blueprintSnapshot:      [],
            finalDecisionSummary:   null,
            compiledConditionsText: null,
            linkedCmdbCiId:         null,
            linkedContractId:       null,
            linkedLicenseId:        null,
            linkedChangeTicketId:   null,
            finalPdfStoragePath:    null,
            finalPdfSha256:         null,
            submittedAt:            null,
            completedAt:            null,
            createdAt:              new DateTimeImmutable('2026-11-01 09:00:00', new DateTimeZone('UTC')),
            updatedAt:              new DateTimeImmutable('2026-11-01 10:00:00', new DateTimeZone('UTC')),
            completionRecipients:   [],
            slaProfileId:           null,
            slaPausedAt:            null,
            totalSlaPauseMinutes:   0,
            businessOwnerType:      'user',
            businessOwnerValue:     '',
            functionalAdminUserId:  null,
            functionalAdminType:    'user',
            functionalAdminValue:   '',
            technicalOwnerType:     'user',
            technicalOwnerValue:    '',
            targetCiType:           'software',
            replacesProcurementId:  null,
            blueprintName:          'SaaS Blueprint',
            requesterName:          'Max Requester',
        );

        $auditLog1 = new AuditLog(
            id:            1,
            actorUserId:   1,
            actorUsername: 'mrequester',
            actorFullName: 'Max Requester',
            entityType:    'app_procurement_request',
            entityId:      10,
            action:        'procurement.submitted',
            oldValues:     ['status' => 'draft'],
            newValues:     ['status' => 'in_review'],
            ipAddress:     '127.0.0.1',
            userAgent:     'CLI',
            createdAt:     new DateTimeImmutable('2026-11-01 09:30:00', new DateTimeZone('UTC')),
        );

        $auditLog2 = new AuditLog(
            id:            2,
            actorUserId:   2,
            actorUsername: 'admin',
            actorFullName: 'System Admin',
            entityType:    'app_procurement_request',
            entityId:      10,
            action:        'procurement.transition.executed',
            oldValues:     ['status' => 'in_review'],
            newValues:     ['status' => 'completed'],
            ipAddress:     '127.0.0.1',
            userAgent:     'CLI',
            createdAt:     new DateTimeImmutable('2026-11-01 10:00:00', new DateTimeZone('UTC')),
        );

        $pdfBytes = $this->pdfService->generateDossierPdf(
            request:         $request,
            gates:           [],
            attachments:     [],
            votes:           [],
            clarifications:  [],
            assigneeLookups: [],
            testCases:       [],
            auditLogs:       [$auditLog1, $auditLog2]
        );

        $this->assertStringContains('9. Chronologie', $pdfBytes);
        $this->assertStringContains('Statuswechsel: draft -> in_review', $pdfBytes);
        $this->assertStringContains('Statuswechsel: in_review -> completed', $pdfBytes);
        $this->assertStringContains('Max Requester', $pdfBytes);
        $this->assertStringContains('System Admin', $pdfBytes);
    }

    private function assertSame(mixed $expected, mixed $actual): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf('Failed asserting that %s matches expected %s', var_export($actual, true), var_export($expected, true)));
        }
    }

    private function assertCount(int $expectedCount, array $array): void
    {
        $this->assertions++;
        $actualCount = count($array);
        if ($actualCount !== $expectedCount) {
            throw new RuntimeException(sprintf('Failed asserting that array count %d matches expected %d', $actualCount, $expectedCount));
        }
    }

    private function assertStringStartsWith(string $prefix, string $str): void
    {
        $this->assertions++;
        if (!str_starts_with($str, $prefix)) {
            throw new RuntimeException(sprintf('Failed asserting that string starts with %s', $prefix));
        }
    }

    private function assertStringEndsWith(string $suffix, string $str): void
    {
        $this->assertions++;
        if (!str_ends_with($str, $suffix)) {
            throw new RuntimeException(sprintf('Failed asserting that string ends with %s', $suffix));
        }
    }

    private function assertStringContains(string $needle, string $haystack): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException(sprintf('Failed asserting that string contains %s', $needle));
        }
    }

    private function assertStringNotContains(string $needle, string $haystack): void
    {
        $this->assertions++;
        if (str_contains($haystack, $needle)) {
            throw new RuntimeException(sprintf('Failed asserting that string DOES NOT contain %s', $needle));
        }
    }
}

class MockPdfPdo extends PDO
{
    /** @var array<string, string> */
    public array $settings = [];

    public function __construct() {}

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): false|MockPdfPdoStmt
    {
        return new MockPdfPdoStmt($this->settings);
    }

    public function prepare(string $query, array $options = []): false|MockPdfPdoPreparedStmt
    {
        return new MockPdfPdoPreparedStmt($this);
    }
}

class MockPdfPdoStmt
{
    private array $rows = [];
    private int $idx = 0;

    public function __construct(array $settings)
    {
        foreach ($settings as $k => $v) {
            $this->rows[] = ['setting_key' => $k, 'setting_value' => $v];
        }
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT): false|array
    {
        if ($this->idx >= count($this->rows)) {
            return false;
        }
        return $this->rows[$this->idx++];
    }
}

class MockPdfPdoPreparedStmt
{
    public function __construct(private MockPdfPdo $pdo) {}

    public function execute(?array $params = null): bool
    {
        if ($params !== null && isset($params[':key'], $params[':val'])) {
            $this->pdo->settings[$params[':key']] = (string) $params[':val'];
        }
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return 0; // Simulate initial insert
    }
}

class MockPdfAuditRepo extends AuditLogRepository
{
    /** @var list<RecordAuditLogDto> */
    public array $records = [];

    public function __construct(PDO $pdo)
    {
        parent::__construct($pdo);
    }

    public function record(RecordAuditLogDto $dto): int
    {
        $this->records[] = $dto;
        return count($this->records);
    }
}
