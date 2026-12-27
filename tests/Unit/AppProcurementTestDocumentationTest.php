<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\DTOs\Procurement\CreateProcurementRequestDto;
use App\DTOs\Procurement\DelegateProcurementTestGateDto;
use App\DTOs\Procurement\SaveProcurementTestCaseDto;
use App\DTOs\Procurement\SubmitGateDecisionDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ProcurementDocumentCategory;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Enums\ProcurementTestStatus;
use App\Exceptions\ValidationException;
use App\Models\AppProcurementAttachment;
use App\Models\AppProcurementBlueprint;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Models\AppProcurementTestCase;
use App\Repositories\AppProcurementBlueprintRepository;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\AppProcurementRepository;
use App\Repositories\AppProcurementTestCaseRepository;
use App\Repositories\AuditLogRepository;
use App\Services\AppProcurementPdfService;
use App\Services\AppProcurementService;
use App\Services\AppProcurementTestService;
use App\Services\ProcurementDocumentExtractorService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__, 2));

class AppProcurementTestDocumentationTest
{
    private MockTestPdo $pdo;
    private InMemoryTestCaseRepo $testCaseRepo;
    private InMemoryTestGateRepo $gateRepo;
    private InMemoryTestProcurementRepo $procurementRepo;
    private InMemoryTestAuditRepo $auditRepo;
    private AppProcurementTestService $testService;
    private AppProcurementService $procurementService;
    private AppProcurementPdfService $pdfService;
    private ClockInterface $clock;
    private string $storageDir;
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->setUp();
        $this->testSaveAndRetrieveTestCase();

        $this->setUp();
        $this->testFreigabesperreValidationOnFailedAndEmptyTests();

        $this->setUp();
        $this->testGateDecisionBlockedByFailedTest();

        $this->setUp();
        $this->testAttachScreenshotCalculatesSha256();

        $this->setUp();
        $this->testDelegateTestGateCreatesAuditAndComment();

        $this->setUp();
        $this->testDefaultTestCasesInitializationFromBlueprint();

        $this->setUp();
        $this->testPdfDossierIncludesTestProtocolChapter();

        $this->tearDown();
        echo "✅ [OK] AppProcurementTestDocumentationTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function setUp(): void
    {
        $this->clock           = new SystemClock();
        $this->pdo             = new MockTestPdo();
        $this->testCaseRepo    = new InMemoryTestCaseRepo();
        $this->gateRepo        = new InMemoryTestGateRepo();
        $this->procurementRepo = new InMemoryTestProcurementRepo();
        $this->testCaseRepo->procurementRepo = $this->procurementRepo;
        $this->auditRepo       = new InMemoryTestAuditRepo();
        $this->pdfService      = new AppProcurementPdfService($this->clock);
        $this->storageDir      = sys_get_temp_dir() . '/proc_tests_' . bin2hex(random_bytes(4));
        @mkdir($this->storageDir, 0777, true);

        $this->testService = new AppProcurementTestService(
            pdo:                 $this->pdo,
            testCaseRepository:  $this->testCaseRepo,
            gateRepository:      $this->gateRepo,
            procurementRepository: $this->procurementRepo,
            auditLogRepository:  $this->auditRepo,
            clock:               $this->clock,
            storageBaseDir:      $this->storageDir
        );

        $this->procurementService = new AppProcurementService(
            pdo:                   $this->pdo,
            procurementRepository: $this->procurementRepo,
            gateRepository:        $this->gateRepo,
            blueprintRepository:   new InMemoryTestBlueprintRepo(),
            auditLogRepository:    $this->auditRepo,
            extractorService:      new ProcurementDocumentExtractorService(),
            pdfService:            $this->pdfService,
            clock:                 $this->clock,
            storageBaseDir:        $this->storageDir,
            testService:           $this->testService
        );
    }

    private function tearDown(): void
    {
        if (is_dir($this->storageDir)) {
            $files = glob($this->storageDir . '/*');
            if ($files) {
                foreach ($files as $f) {
                    @unlink($f);
                }
            }
            @rmdir($this->storageDir);
        }
    }

    private function assert(bool $condition, string $message = 'Assertion failed'): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function assertThrows(callable $fn, string $expectedClass, ?string $messageContains = null): void
    {
        $this->assertions++;
        try {
            $fn();
            throw new RuntimeException("Expected exception {$expectedClass} was not thrown.");
        } catch (\Throwable $e) {
            if (!($e instanceof $expectedClass)) {
                throw new RuntimeException("Expected {$expectedClass}, got " . get_class($e) . ": " . $e->getMessage());
            }
            if ($messageContains !== null && !str_contains($e->getMessage(), $messageContains)) {
                throw new RuntimeException("Exception message '{$e->getMessage()}' does not contain '{$messageContains}'");
            }
        }
    }

    public function testSaveAndRetrieveTestCase(): void
    {
        $req = $this->procurementRepo->seedRequest(10, 'APP#2026-11-09-0001');
        $gate = $this->gateRepo->seedGate(20, 10, 'test_technical', 'Technischer Test');

        // 1. Neuen Testfall anlegen
        $dto = new SaveProcurementTestCaseDto(
            id:               null,
            procurementId:    10,
            gateInstanceId:   20,
            sortOrder:        1,
            testCaseTitle:    'SSO-Login mit Entra ID',
            expectedBehavior: 'Benutzer wird nach Login mit MFA erfolgreich authentifiziert',
            testStatus:       ProcurementTestStatus::PENDING,
            actualResult:     null,
            actorUserId:      5
        );

        $saved = $this->testService->saveTestCase($dto);
        $this->assert($saved->id > 0, 'Testfall-ID muss vergeben sein');
        $this->assert($saved->testCaseTitle === 'SSO-Login mit Entra ID', 'Titel muss übereinstimmen');
        $this->assert($saved->testStatus === ProcurementTestStatus::PENDING, 'Status muss pending sein');

        // 2. Testfall aktualisieren (Ergebnis erfassen)
        $updateDto = new SaveProcurementTestCaseDto(
            id:               $saved->id,
            procurementId:    10,
            gateInstanceId:   20,
            sortOrder:        1,
            testCaseTitle:    'SSO-Login mit Entra ID',
            expectedBehavior: 'Benutzer wird nach Login mit MFA erfolgreich authentifiziert',
            testStatus:       ProcurementTestStatus::PASSED,
            actualResult:     'OIDC Flow erfolgreich durchlaufen, Claim-Mapping korrekt',
            actorUserId:      5
        );

        $updated = $this->testService->saveTestCase($updateDto);
        $this->assert($updated->testStatus === ProcurementTestStatus::PASSED, 'Status muss passed sein');
        $this->assert($updated->executedByUserId === 5, 'ExecutedBy muss gesetzt sein');
        $this->assert($updated->executedAt !== null, 'ExecutedAt muss gesetzt sein');

        // 3. Über Gate-ID abrufen
        $list = $this->testService->getTestCasesForGate(20);
        $this->assert(count($list) === 1, 'Muss genau 1 Testfall zurückgeben');
        $this->assert($list[0]->id === $saved->id, 'ID muss übereinstimmen');
    }

    public function testFreigabesperreValidationOnFailedAndEmptyTests(): void
    {
        $req = $this->procurementRepo->seedRequest(11, 'APP#2026-11-09-0002');
        $gate = $this->gateRepo->seedGate(21, 11, 'test_functional_integration', 'Fachliche Integration');

        // 1. Keine Tests vorhanden -> Freigabesperre muss auslösen
        $summary = $this->testService->getTestSummary(21);
        $this->assert(!$summary->isReadyForApproval, 'Gate ohne Tests darf nicht ready sein');
        $this->assert(count($summary->blockingReasons) > 0, 'Sperrgründe müssen vorhanden sein');

        $this->assertThrows(function () {
            $this->testService->validateGateForApproval(21, 'Fachliche Integration');
        }, ValidationException::class, 'Mindestens ein Testfall muss dokumentiert sein');

        // 2. Testfall mit Status FAILED anlegen
        $dto = new SaveProcurementTestCaseDto(
            id:               null,
            procurementId:    11,
            gateInstanceId:   21,
            sortOrder:        1,
            testCaseTitle:    'REST-API Datensynchronisation',
            expectedBehavior: 'Daten werden synchronisiert',
            testStatus:       ProcurementTestStatus::FAILED,
            actualResult:     'Fehler 500: Timeout beim Partnersystem',
            actorUserId:      3
        );
        $this->testService->saveTestCase($dto);

        $summaryFailed = $this->testService->getTestSummary(21);
        $this->assert($summaryFailed->failedCount === 1, 'Muss 1 fehlgeschlagenen Test zählen');
        $this->assert(!$summaryFailed->isReadyForApproval, 'Gate mit Fehlern darf nicht ready sein');

        $this->assertThrows(function () {
            $this->testService->validateGateForApproval(21, 'Fachliche Integration');
        }, ValidationException::class, 'fehlgeschlagen');

        // 3. Fehler beheben -> Status PASSED_WITH_CONDITIONS
        $tc = $this->testCaseRepo->findByGateInstanceId(21)[0];
        $fixDto = new SaveProcurementTestCaseDto(
            id:               $tc->id,
            procurementId:    11,
            gateInstanceId:   21,
            sortOrder:        1,
            testCaseTitle:    'REST-API Datensynchronisation',
            expectedBehavior: 'Daten werden synchronisiert',
            testStatus:       ProcurementTestStatus::PASSED_WITH_CONDITIONS,
            actualResult:     'Funktioniert mit Retry-Auflage',
            actorUserId:      3
        );
        $this->testService->saveTestCase($fixDto);

        $summaryFixed = $this->testService->getTestSummary(21);
        $this->assert($summaryFixed->isReadyForApproval, 'Gate muss jetzt freigabefähig sein');
        $this->assert($summaryFixed->failedCount === 0, 'Keine offenen Fehler mehr');

        // Darf keine Exception werfen
        $this->testService->validateGateForApproval(21, 'Fachliche Integration');
    }

    public function testGateDecisionBlockedByFailedTest(): void
    {
        $req = $this->procurementRepo->seedRequest(12, 'APP#2026-11-09-0003');
        $gate = $this->gateRepo->seedGate(22, 12, 'test_functional_features', 'Fachliche Funktion');

        // Testfall im Status FAILED anlegen
        $this->testService->saveTestCase(new SaveProcurementTestCaseDto(
            id:               null,
            procurementId:    12,
            gateInstanceId:   22,
            sortOrder:        1,
            testCaseTitle:    'Druckfunktion',
            expectedBehavior: 'PDF wird gedruckt',
            testStatus:       ProcurementTestStatus::FAILED,
            actualResult:     'Drucker reagiert nicht',
            actorUserId:      1
        ));

        // Versuch, das Gate im Service freizugeben -> Freigabesperre muss greifen
        $decideDto = new SubmitGateDecisionDto(
            procurementId:   12,
            gateInstanceId:  22,
            actorUserId:     1,
            decisionStatus:  ProcurementGateStatus::APPROVED,
            conditionsText:  null,
            decisionComment: 'Alles getestet',
            formData:        []
        );

        $this->assertThrows(function () use ($decideDto) {
            $this->procurementService->submitGateDecision($decideDto);
        }, ValidationException::class, 'Freigabesperre');

        // Ablehnung ist jedoch stets erlaubt!
        $rejectDto = new SubmitGateDecisionDto(
            procurementId:   12,
            gateInstanceId:  22,
            actorUserId:     1,
            decisionStatus:  ProcurementGateStatus::REJECTED,
            conditionsText:  null,
            decisionComment: 'Wegen fehlgeschlagenem Test abgelehnt',
            formData:        []
        );
        $res = $this->procurementService->submitGateDecision($rejectDto);
        $this->assert($res !== null, 'Ablehnung muss trotz Fehlern erfolgreich durchgeführt werden');
    }

    public function testAttachScreenshotCalculatesSha256(): void
    {
        $req = $this->procurementRepo->seedRequest(13, 'APP#2026-11-09-0004');
        $gate = $this->gateRepo->seedGate(23, 13, 'test_technical', 'Technischer Test');

        $tc = $this->testService->saveTestCase(new SaveProcurementTestCaseDto(
            id:               null,
            procurementId:    13,
            gateInstanceId:   23,
            sortOrder:        1,
            testCaseTitle:    'GUI-Darstellung',
            expectedBehavior: 'Responsive Ansicht korrekt',
            testStatus:       ProcurementTestStatus::PASSED,
            actualResult:     'Screenshot beigefügt',
            actorUserId:      1
        ));

        // Gültige minimale 1x1 PNG-Datei für echte finfo-Magic-Byte-Prüfung (MED-09)
        $tmpImg = tempnam(sys_get_temp_dir(), 'test_img_');
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
        file_put_contents($tmpImg, (string) $pngBytes);
        $expectedHash = hash('sha256', (string) $pngBytes);

        $att = $this->testService->attachScreenshot(
            testCaseId:       $tc->id,
            actorUserId:      1,
            originalFilename: 'test_evidence.png',
            tmpFilePath:      $tmpImg,
            mimeType:         'image/png'
        );
        @unlink($tmpImg);

        $this->assert($att->sha256Hash === $expectedHash, 'SHA-256 Hash muss exakt berechnet sein');
        $this->assert($att->testCaseId === $tc->id, 'Attachment muss mit Testfall verknüpft sein');

        // Testfall erneut laden -> Screenshot muss enthalten sein
        $loadedTc = $this->testCaseRepo->findById($tc->id);
        $this->assert($loadedTc !== null && count($loadedTc->screenshots) === 1, 'Testfall muss 1 Screenshot enthalten');
        $this->assert($loadedTc->screenshots[0]->originalFilename === 'test_evidence.png', 'Dateiname muss übereinstimmen');
    }

    public function testDelegateTestGateCreatesAuditAndComment(): void
    {
        $req = $this->procurementRepo->seedRequest(14, 'APP#2026-11-09-0005');
        $gate = $this->gateRepo->seedGate(24, 14, 'test_technical', 'Technischer Test');

        $delegateDto = new DelegateProcurementTestGateDto(
            procurementId:  14,
            gateInstanceId: 24,
            assigneeType:   'user',
            assigneeValue:  '42',
            reason:         'Fachkollege übernimmt Spezialtests',
            actorUserId:    99
        );

        $this->testService->delegateTestGate($delegateDto);

        $updatedGate = $this->gateRepo->findById(24);
        $this->assert($updatedGate !== null && $updatedGate->assigneeType === 'user', 'AssigneeType muss user sein');
        $this->assert($updatedGate->assigneeValue === '42', 'AssigneeValue muss 42 sein');

        // Audit-Log muss Eintrag enthalten
        $logs = array_filter($this->auditRepo->logs, fn($l) => $l->action === 'procurement.gate.delegated');
        $this->assert(count($logs) === 1, 'Audit-Log procurement.gate.delegated muss geschrieben werden');

        // Kommentar in Akte
        $this->assert(count($this->procurementRepo->comments) === 1, 'System-Kommentar zur Delegation muss angelegt sein');
        $this->assert(str_contains($this->procurementRepo->comments[0]['body'], 'delegiert'), 'Kommentartext muss Delegation erwähnen');
    }

    public function testDefaultTestCasesInitializationFromBlueprint(): void
    {
        $req = $this->procurementRepo->seedRequest(15, 'APP#2026-11-09-0006');
        $gate = $this->gateRepo->seedGate(25, 15, 'test_technical', 'Technischer Test');

        $defaultCases = [
            ['title' => 'SSO- & MFA-Authentifizierung', 'expected' => 'Login via OIDC'],
            ['title' => 'Netzwerk-Konnektivität', 'expected' => 'Ports erreichbar'],
        ];

        $this->testService->initializeDefaultTestCasesFromBlueprint(15, 25, $defaultCases, 1);

        $cases = $this->testCaseRepo->findByGateInstanceId(25);
        $this->assert(count($cases) === 2, 'Muss 2 Standard-Testfälle angelegt haben');
        $this->assert($cases[0]->testCaseTitle === 'SSO- & MFA-Authentifizierung', 'Erster Testfall korrekt');
        $this->assert($cases[1]->testCaseTitle === 'Netzwerk-Konnektivität', 'Zweiter Testfall korrekt');
    }

    public function testPdfDossierIncludesTestProtocolChapter(): void
    {
        $req = $this->procurementRepo->seedRequest(16, 'APP#2026-11-09-0007');
        $gate = $this->gateRepo->seedGate(26, 16, 'test_technical', 'Technischer Test');

        $tc = new AppProcurementTestCase(
            id:               1,
            procurementId:    16,
            gateInstanceId:   26,
            sortOrder:        1,
            testCaseTitle:    'Prüfung Mandanten-Isolation',
            expectedBehavior: 'Kein Datenübergriff',
            testStatus:       ProcurementTestStatus::PASSED,
            actualResult:     'Vollständig isoliert',
            executedByUserId: 1,
            executedAt:       new DateTimeImmutable('now', new DateTimeZone('UTC')),
            createdByUserId:  1,
            createdAt:        new DateTimeImmutable('now', new DateTimeZone('UTC')),
            updatedAt:        new DateTimeImmutable('now', new DateTimeZone('UTC')),
            executedByName:   'Max Tester',
            screenshots:      [
                new AppProcurementAttachment(
                    id:               100,
                    procurementId:    16,
                    gateInstanceId:   26,
                    uploadedByUserId: 1,
                    documentCategory: ProcurementDocumentCategory::GENERAL,
                    originalFilename: 'mandanten_proof.png',
                    storagePath:      '/tmp/proof.png',
                    mimeType:         'image/png',
                    fileSizeBytes:    1024,
                    sha256Hash:       'abcdef1234567890abcdef1234567890abcdef1234567890abcdef1234567890',
                    extractedText:    null,
                    extractionStatus: 'none',
                    createdAt:        new DateTimeImmutable('now', new DateTimeZone('UTC')),
                    uploadedByName:   'Max Tester',
                    gateTitle:        'Technischer Test',
                    testCaseId:       1
                ),
            ]
        );

        $pdfBytes = $this->pdfService->generateDossierPdf(
            request:         $req,
            gates:           [$gate],
            attachments:     [],
            votes:           [],
            clarifications:  [],
            assigneeLookups: [],
            testCases:       [$tc]
        );

        $this->assert(str_starts_with($pdfBytes, '%PDF-1.4'), 'Muss valider PDF-Stream sein');
        $this->assert(str_contains($pdfBytes, 'Test- & Qualit'), 'Kapitelüberschrift muss enthalten sein');
        $this->assert(str_contains($pdfBytes, 'Pr') || str_contains($pdfBytes, 'Mandanten'), 'Testfall muss im PDF erwähnt werden');
    }
}

// ----------------------------------------------------------------------------
// Test Doubles / In-Memory Mock Repositories
// ----------------------------------------------------------------------------

class MockTestPdo extends PDO
{
    public bool $inTx = false;
    public function __construct() {}
    public function beginTransaction(): bool { $this->inTx = true; return true; }
    public function commit(): bool { $this->inTx = false; return true; }
    public function rollBack(): bool { $this->inTx = false; return true; }
    public function inTransaction(): bool { return $this->inTx; }
}

class InMemoryTestCaseRepo extends AppProcurementTestCaseRepository
{
    /** @var array<int, AppProcurementTestCase> */
    public array $cases = [];
    /** @var array<int, list<AppProcurementAttachment>> */
    public array $screenshots = [];
    public ?InMemoryTestProcurementRepo $procurementRepo = null;
    private int $seq = 1;

    public function __construct(?PDO $pdo = null)
    {
        parent::__construct($pdo ?? new MockTestPdo());
    }

    public function findScreenshotsForTestCase(int $testCaseId): array
    {
        if ($this->procurementRepo !== null) {
            $list = [];
            foreach ($this->procurementRepo->attachments as $att) {
                if ($att->testCaseId === $testCaseId) {
                    $list[] = $att;
                }
            }
            return $list;
        }
        return $this->screenshots[$testCaseId] ?? [];
    }

    public function findById(int $id): ?AppProcurementTestCase
    {
        $tc = $this->cases[$id] ?? null;
        if ($tc === null) return null;
        return $this->cloneWithScreenshots($tc);
    }

    public function findByGateInstanceId(int $gateInstanceId): array
    {
        $list = [];
        foreach ($this->cases as $tc) {
            if ($tc->gateInstanceId === $gateInstanceId) {
                $list[] = $this->cloneWithScreenshots($tc);
            }
        }
        return $list;
    }

    public function findByProcurementId(int $procurementId): array
    {
        $list = [];
        foreach ($this->cases as $tc) {
            if ($tc->procurementId === $procurementId) {
                $list[] = $this->cloneWithScreenshots($tc);
            }
        }
        return $list;
    }

    public function insert(
        int $procurementId,
        int $gateInstanceId,
        int $sortOrder,
        string $testCaseTitle,
        ?string $expectedBehavior,
        ProcurementTestStatus $testStatus,
        ?string $actualResult,
        ?int $executedByUserId,
        ?string $executedAt,
        int $createdByUserId,
        string $createdAt
    ): int {
        $id = $this->seq++;
        $utc = new DateTimeZone('UTC');
        $this->cases[$id] = new AppProcurementTestCase(
            id:               $id,
            procurementId:    $procurementId,
            gateInstanceId:   $gateInstanceId,
            sortOrder:        $sortOrder,
            testCaseTitle:    $testCaseTitle,
            expectedBehavior: $expectedBehavior,
            testStatus:       $testStatus,
            actualResult:     $actualResult,
            executedByUserId: $executedByUserId,
            executedAt:       $executedAt !== null ? new DateTimeImmutable($executedAt, $utc) : null,
            createdByUserId:  $createdByUserId,
            createdAt:        new DateTimeImmutable($createdAt, $utc),
            updatedAt:        new DateTimeImmutable($createdAt, $utc),
            executedByName:   $executedByUserId !== null ? 'User #' . $executedByUserId : null,
            createdByName:    'User #' . $createdByUserId,
            screenshots:      []
        );
        return $id;
    }

    public function update(
        int $id,
        string $testCaseTitle,
        ?string $expectedBehavior,
        ProcurementTestStatus $testStatus,
        ?string $actualResult,
        ?int $executedByUserId,
        ?string $executedAt,
        string $updatedAt
    ): bool {
        $existing = $this->cases[$id] ?? null;
        if ($existing === null) return false;
        $utc = new DateTimeZone('UTC');
        $this->cases[$id] = new AppProcurementTestCase(
            id:               $id,
            procurementId:    $existing->procurementId,
            gateInstanceId:   $existing->gateInstanceId,
            sortOrder:        $existing->sortOrder,
            testCaseTitle:    $testCaseTitle,
            expectedBehavior: $expectedBehavior,
            testStatus:       $testStatus,
            actualResult:     $actualResult,
            executedByUserId: $executedByUserId,
            executedAt:       $executedAt !== null ? new DateTimeImmutable($executedAt, $utc) : null,
            createdByUserId:  $existing->createdByUserId,
            createdAt:        $existing->createdAt,
            updatedAt:        new DateTimeImmutable($updatedAt, $utc),
            executedByName:   $executedByUserId !== null ? 'User #' . $executedByUserId : null,
            createdByName:    $existing->createdByName,
            screenshots:      $this->screenshots[$id] ?? []
        );
        return true;
    }

    public function delete(int $id): bool
    {
        unset($this->cases[$id], $this->screenshots[$id]);
        return true;
    }

    public function getNextSortOrder(int $gateInstanceId): int
    {
        $max = 0;
        foreach ($this->cases as $tc) {
            if ($tc->gateInstanceId === $gateInstanceId && $tc->sortOrder > $max) {
                $max = $tc->sortOrder;
            }
        }
        return $max + 1;
    }

    public function countByGate(int $gateInstanceId): array
    {
        $res = [
            'total'                  => 0,
            'pending'                => 0,
            'passed'                 => 0,
            'passed_with_conditions' => 0,
            'failed'                 => 0,
        ];
        foreach ($this->cases as $tc) {
            if ($tc->gateInstanceId === $gateInstanceId) {
                $res['total']++;
                $st = $tc->testStatus->value;
                if (isset($res[$st])) {
                    $res[$st]++;
                }
            }
        }
        return $res;
    }

    private function cloneWithScreenshots(AppProcurementTestCase $tc): AppProcurementTestCase
    {
        return new AppProcurementTestCase(
            id:               $tc->id,
            procurementId:    $tc->procurementId,
            gateInstanceId:   $tc->gateInstanceId,
            sortOrder:        $tc->sortOrder,
            testCaseTitle:    $tc->testCaseTitle,
            expectedBehavior: $tc->expectedBehavior,
            testStatus:       $tc->testStatus,
            actualResult:     $tc->actualResult,
            executedByUserId: $tc->executedByUserId,
            executedAt:       $tc->executedAt,
            createdByUserId:  $tc->createdByUserId,
            createdAt:        $tc->createdAt,
            updatedAt:        $tc->updatedAt,
            executedByName:   $tc->executedByName,
            createdByName:    $tc->createdByName,
            screenshots:      $this->findScreenshotsForTestCase($tc->id)
        );
    }
}

class InMemoryTestGateRepo extends AppProcurementGateRepository
{
    /** @var array<int, AppProcurementGateInstance> */
    public array $gates = [];
    private int $seq = 100;

    public function __construct(?PDO $pdo = null)
    {
        parent::__construct($pdo ?? new MockTestPdo());
    }

    public function seedGate(int $id, int $procId, string $gateKey, string $title): AppProcurementGateInstance
    {
        $utc = new DateTimeZone('UTC');
        $g = new AppProcurementGateInstance(
            id:                     $id,
            procurementId:          $procId,
            stageKey:               'stage_test',
            stageTitle:             'Phase Test',
            stageOrder:             3,
            gateKey:                $gateKey,
            gateTitle:              $title,
            gateOrder:              1,
            dependsOnGateKeys:      [],
            assigneeType:           'role',
            assigneeValue:          'agent',
            status:                 ProcurementGateStatus::PENDING,
            requiredApprovalsCount: 1,
            approvalsReceivedCount: 0,
            slaTargetMinutes:       null,
            slaDueAt:               null,
            isAdhoc:                false,
            reopenedCount:          0,
            reopenedAt:             null,
            reopenedByUserId:       null,
            formSchema:             [],
            formData:               [],
            conditionsText:         null,
            decisionComment:        null,
            aiAssisted:             false,
            aiSourceAttachmentIds:  [],
            decidedByUserId:        null,
            onBehalfOfUserId:       null,
            activatedAt:            new DateTimeImmutable('now', $utc),
            decidedAt:              null,
            createdAt:              new DateTimeImmutable('now', $utc),
            updatedAt:              new DateTimeImmutable('now', $utc)
        );
        $this->gates[$id] = $g;
        return $g;
    }

    public function findById(int $gateInstanceId): ?AppProcurementGateInstance
    {
        return $this->gates[$gateInstanceId] ?? null;
    }

    public function updateDecision(
        int $id,
        ProcurementGateStatus $status,
        array $formData,
        ?string $conditionsText,
        ?string $decisionComment,
        bool $aiAssisted,
        array $aiSourceAttachmentIds,
        ?int $decidedByUserId,
        ?int $onBehalfOfUserId,
        ?string $decidedAt,
        string $updatedAt,
        int $approvalsReceivedCount = 1,
        bool $isOverride = false
    ): void {
        $g = $this->gates[$id] ?? null;
        if ($g === null) return;
        $utc = new DateTimeZone('UTC');
        $this->gates[$id] = new AppProcurementGateInstance(
            id:                     $g->id,
            procurementId:          $g->procurementId,
            stageKey:               $g->stageKey,
            stageTitle:             $g->stageTitle,
            stageOrder:             $g->stageOrder,
            gateKey:                $g->gateKey,
            gateTitle:              $g->gateTitle,
            gateOrder:              $g->gateOrder,
            dependsOnGateKeys:      $g->dependsOnGateKeys,
            assigneeType:           $g->assigneeType,
            assigneeValue:          $g->assigneeValue,
            status:                 $status,
            requiredApprovalsCount: $g->requiredApprovalsCount,
            approvalsReceivedCount: $approvalsReceivedCount,
            slaTargetMinutes:       $g->slaTargetMinutes,
            slaDueAt:               $g->slaDueAt,
            isAdhoc:                $g->isAdhoc,
            reopenedCount:          $g->reopenedCount,
            reopenedAt:             $g->reopenedAt,
            reopenedByUserId:       $g->reopenedByUserId,
            formSchema:             $g->formSchema,
            formData:               $formData,
            conditionsText:         $conditionsText,
            decisionComment:        $decisionComment,
            aiAssisted:             $aiAssisted,
            aiSourceAttachmentIds:  $aiSourceAttachmentIds,
            decidedByUserId:        $decidedByUserId,
            onBehalfOfUserId:       $onBehalfOfUserId,
            activatedAt:            $g->activatedAt,
            decidedAt:              $decidedAt !== null ? new DateTimeImmutable($decidedAt, $utc) : null,
            createdAt:              $g->createdAt,
            updatedAt:              new DateTimeImmutable($updatedAt, $utc),
            isOverride:             $isOverride,
        );
    }

    public function updateAssignee(int $id, string $assigneeType, string $assigneeValue, string $updatedAt): void
    {
        $g = $this->gates[$id] ?? null;
        if ($g === null) return;
        $utc = new DateTimeZone('UTC');
        $this->gates[$id] = new AppProcurementGateInstance(
            id:                     $g->id,
            procurementId:          $g->procurementId,
            stageKey:               $g->stageKey,
            stageTitle:             $g->stageTitle,
            stageOrder:             $g->stageOrder,
            gateKey:                $g->gateKey,
            gateTitle:              $g->gateTitle,
            gateOrder:              $g->gateOrder,
            dependsOnGateKeys:      $g->dependsOnGateKeys,
            assigneeType:           $assigneeType,
            assigneeValue:          $assigneeValue,
            status:                 $g->status,
            requiredApprovalsCount: $g->requiredApprovalsCount,
            approvalsReceivedCount: $g->approvalsReceivedCount,
            slaTargetMinutes:       $g->slaTargetMinutes,
            slaDueAt:               $g->slaDueAt,
            isAdhoc:                $g->isAdhoc,
            reopenedCount:          $g->reopenedCount,
            reopenedAt:             $g->reopenedAt,
            reopenedByUserId:       $g->reopenedByUserId,
            formSchema:             $g->formSchema,
            formData:               $g->formData,
            conditionsText:         $g->conditionsText,
            decisionComment:        $g->decisionComment,
            aiAssisted:             $g->aiAssisted,
            aiSourceAttachmentIds:  $g->aiSourceAttachmentIds,
            decidedByUserId:        $g->decidedByUserId,
            onBehalfOfUserId:       $g->onBehalfOfUserId,
            activatedAt:            $g->activatedAt,
            decidedAt:              $g->decidedAt,
            createdAt:              $g->createdAt,
            updatedAt:              new DateTimeImmutable($updatedAt, $utc)
        );
    }

    public function findByProcurementId(int $procurementId): array
    {
        $res = [];
        foreach ($this->gates as $g) {
            if ($g->procurementId === $procurementId) $res[] = $g;
        }
        return $res;
    }
}

class InMemoryTestProcurementRepo extends AppProcurementRepository
{
    /** @var array<int, AppProcurementRequest> */
    public array $requests = [];
    /** @var array<int, AppProcurementAttachment> */
    public array $attachments = [];
    /** @var list<array<string, mixed>> */
    public array $comments = [];
    private int $attSeq = 500;

    public function __construct(?PDO $pdo = null)
    {
        parent::__construct($pdo ?? new MockTestPdo());
    }

    public function updateStatusAndStage(
        int $id,
        ProcurementStatus $status,
        ?string $currentStageKey,
        ?string $compiledConditionsText,
        ?string $completedAt,
        string $updatedAt
    ): void {
        $r = $this->requests[$id] ?? null;
        if ($r === null) return;
        $utc = new DateTimeZone('UTC');
        $this->requests[$id] = new AppProcurementRequest(
            id:                    $r->id,
            requestNumber:         $r->requestNumber,
            blueprintId:           $r->blueprintId,
            title:                 $r->title,
            applicationName:       $r->applicationName,
            vendorName:            $r->vendorName,
            targetVersion:         $r->targetVersion,
            deploymentModel:       $r->deploymentModel,
            status:                $status,
            currentStageKey:       $currentStageKey,
            requesterUserId:       $r->requesterUserId,
            businessOwnerUserId:   $r->businessOwnerUserId,
            technicalOwnerUserId:  $r->technicalOwnerUserId,
            serviceCenterId:       $r->serviceCenterId,
            costCenter:            $r->costCenter,
            estimatedUsersCount:   $r->estimatedUsersCount,
            estimatedOneTimeCost:  $r->estimatedOneTimeCost,
            estimatedAnnualCost:   $r->estimatedAnnualCost,
            currency:              $r->currency,
            intakeData:            $r->intakeData,
            blueprintSnapshot:     $r->blueprintSnapshot,
            finalDecisionSummary:  $r->finalDecisionSummary,
            compiledConditionsText:$compiledConditionsText ?? $r->compiledConditionsText,
            linkedCmdbCiId:        $r->linkedCmdbCiId,
            linkedContractId:      $r->linkedContractId,
            linkedLicenseId:       $r->linkedLicenseId,
            linkedChangeTicketId:  $r->linkedChangeTicketId,
            finalPdfStoragePath:   $r->finalPdfStoragePath,
            finalPdfSha256:        $r->finalPdfSha256,
            submittedAt:           $r->submittedAt,
            completedAt:           $completedAt !== null ? new DateTimeImmutable($completedAt, $utc) : $r->completedAt,
            createdAt:             $r->createdAt,
            updatedAt:             new DateTimeImmutable($updatedAt, $utc)
        );
    }

    public function seedRequest(int $id, string $reqNumber): AppProcurementRequest
    {
        $utc = new DateTimeZone('UTC');
        $r = new AppProcurementRequest(
            id:                    $id,
            requestNumber:         $reqNumber,
            blueprintId:           1,
            title:                 'Test Vorhaben',
            applicationName:       'TestApp Suite',
            vendorName:            'TestVendor Inc.',
            targetVersion:         '1.0',
            deploymentModel:       \App\Enums\ApplicationDeploymentModel::SAAS,
            status:                ProcurementStatus::IN_REVIEW,
            currentStageKey:       'stage_test',
            requesterUserId:       1,
            businessOwnerUserId:   null,
            technicalOwnerUserId:  null,
            serviceCenterId:       1,
            costCenter:            'CC-100',
            estimatedUsersCount:   50,
            estimatedOneTimeCost:  0.0,
            estimatedAnnualCost:   5000.0,
            currency:              'EUR',
            intakeData:            [],
            blueprintSnapshot:     ['pdf_config' => ['document_title' => 'Test Dossier']],
            finalDecisionSummary:  null,
            compiledConditionsText:null,
            linkedCmdbCiId:        null,
            linkedContractId:      null,
            linkedLicenseId:       null,
            linkedChangeTicketId:  null,
            finalPdfStoragePath:   null,
            finalPdfSha256:        null,
            submittedAt:           new DateTimeImmutable('now', $utc),
            completedAt:           null,
            createdAt:             new DateTimeImmutable('now', $utc),
            updatedAt:             new DateTimeImmutable('now', $utc)
        );
        $this->requests[$id] = $r;
        return $r;
    }

    public function findById(int $id): ?AppProcurementRequest
    {
        return $this->requests[$id] ?? null;
    }

    public function insertAttachment(
        int $procurementId,
        ?int $gateInstanceId,
        int $uploadedByUserId,
        ProcurementDocumentCategory $category,
        string $originalFilename,
        string $storagePath,
        string $mimeType,
        int $fileSizeBytes,
        string $sha256Hash,
        ?string $extractedText,
        string $extractionStatus,
        string $createdAt,
        ?int $testCaseId = null,
        ?int $procurementEmailId = null
    ): int {
        $id = $this->attSeq++;
        $utc = new DateTimeZone('UTC');
        $att = new AppProcurementAttachment(
            id:               $id,
            procurementId:    $procurementId,
            gateInstanceId:   $gateInstanceId,
            uploadedByUserId: $uploadedByUserId,
            documentCategory: $category,
            originalFilename: $originalFilename,
            storagePath:      $storagePath,
            mimeType:         $mimeType,
            fileSizeBytes:    $fileSizeBytes,
            sha256Hash:       $sha256Hash,
            extractedText:    $extractedText,
            extractionStatus: $extractionStatus,
            createdAt:        new DateTimeImmutable($createdAt, $utc),
            uploadedByName:   'User #' . $uploadedByUserId,
            gateTitle:        'Test Gate',
            testCaseId:       $testCaseId
        );
        $this->attachments[$id] = $att;
        return $id;
    }

    public function findAttachmentById(int $attachmentId): ?AppProcurementAttachment
    {
        return $this->attachments[$attachmentId] ?? null;
    }

    public function insertComment(
        int $procurementId,
        ?int $gateInstanceId,
        int $userId,
        string $commentType,
        bool $isInternal,
        string $body,
        string $createdAt
    ): int {
        $this->comments[] = [
            'procurement_id'   => $procurementId,
            'gate_instance_id' => $gateInstanceId,
            'user_id'          => $userId,
            'comment_type'     => $commentType,
            'is_internal'      => $isInternal,
            'body'             => $body,
            'created_at'       => $createdAt,
        ];
        return count($this->comments);
    }
}

class InMemoryTestBlueprintRepo extends AppProcurementBlueprintRepository
{
    public function __construct(?PDO $pdo = null)
    {
        parent::__construct($pdo ?? new MockTestPdo());
    }
}

class InMemoryTestAuditRepo extends AuditLogRepository
{
    /** @var list<RecordAuditLogDto> */
    public array $logs = [];
    public function __construct() {}
    public function record(RecordAuditLogDto $dto): int
    {
        $this->logs[] = $dto;
        return count($this->logs);
    }
}
