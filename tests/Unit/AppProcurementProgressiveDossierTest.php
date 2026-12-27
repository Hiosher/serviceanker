<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\DTOs\Procurement\CreateProcurementRequestDto;
use App\DTOs\Procurement\ReopenGateDto;
use App\DTOs\Procurement\SubmitGateDecisionDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Exceptions\ValidationException;
use App\Models\AppProcurementBlueprint;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Repositories\AppProcurementBlueprintRepository;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\AppProcurementRepository;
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
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Test für F-055: Anwendungsbeschaffung Progressives Dossier-Layout,
 * Intake-Konsolidierung & LIFO-Phasen-Verlagerung.
 */
class AppProcurementProgressiveDossierTest
{
    private MockPdoF055 $pdo;
    private InMemoryProcurementRepoF055 $procurementRepo;
    private InMemoryGateRepoF055 $gateRepo;
    private InMemoryBlueprintRepoF055 $blueprintRepo;
    private InMemoryAuditRepoF055 $auditRepo;
    private AppProcurementService $service;
    private ClockInterface $clock;
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->setUp();
        $this->testLifoReopeningValidationMultiStage();

        $this->setUp();
        $this->testLifoReopeningRejectedPhase();

        $this->setUp();
        $this->testProgressiveDossierViewLayoutAndConsolidation();

        echo "[OK] AppProcurementProgressiveDossierTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function setUp(): void
    {
        $this->pdo             = new MockPdoF055();
        $this->procurementRepo = new InMemoryProcurementRepoF055();
        $this->gateRepo        = new InMemoryGateRepoF055();
        $this->blueprintRepo   = new InMemoryBlueprintRepoF055();
        $this->auditRepo       = new InMemoryAuditRepoF055();
        $this->clock           = new SystemClock();

        $pdfService = new AppProcurementPdfService($this->clock);
        $docExtractor = new ProcurementDocumentExtractorService();

        $this->service = new AppProcurementService(
            pdo:                    $this->pdo,
            procurementRepository:  $this->procurementRepo,
            gateRepository:         $this->gateRepo,
            blueprintRepository:    $this->blueprintRepo,
            auditLogRepository:     $this->auditRepo,
            extractorService:       $docExtractor,
            pdfService:             $pdfService,
            clock:                  $this->clock,
            testService:            null,
            eventDispatcher:        null,
            slaService:             null
        );
    }

    /**
     * Testet die LIFO-Regel: Es kann immer nur die zuletzt geschlossene Phase wiedereröffnet werden.
     * Ältere Phasen können erst geöffnet werden, wenn nachgelagerte Phasen zurückgesetzt sind.
     */
    private function testLifoReopeningValidationMultiStage(): void
    {
        $bp = $this->blueprintRepo->createTestBlueprint();

        $dto = new CreateProcurementRequestDto(
            blueprintId:          $bp->id,
            title:                'F-055 LIFO Testantrag',
            applicationName:      'LIFO Suite',
            vendorName:           'Vendor AG',
            targetVersion:        '1.0',
            deploymentModel:      ApplicationDeploymentModel::SAAS,
            serviceCenterId:      1,
            requesterUserId:      10,
            intakeData:           ['field_1' => 'Antragswert 123'],
            submitImmediately:    true
        );

        $req = $this->service->createRequest($dto);
        $gates = $this->service->getGatesForRequest($req->id);

        $this->assertSame(6, count($gates), 'Muss 6 Prüf-Gates enthalten (4 in Phase 0, 1 in Phase 1, 1 in Phase 2)');
        $this->assertions++;

        // 1. Stage 0 schrittweise freigeben:
        // Erst Triage-Gate
        $triageGate = null;
        foreach ($gates as $g) {
            if ($g->gateKey === 'gate_triage_sc') {
                $triageGate = $g;
                break;
            }
        }
        $this->assertTrue($triageGate !== null, 'gate_triage_sc muss existieren');
        $this->assertSame(ProcurementGateStatus::PENDING, $triageGate->status);
        $this->assertions += 2;

        $this->service->submitGateDecision(new SubmitGateDecisionDto(
            procurementId:  $req->id,
            gateInstanceId: $triageGate->id,
            actorUserId:    11,
            decisionStatus: ProcurementGateStatus::APPROVED,
            decisionComment:'SC Triage freigegeben',
            formData:       ['triage_assessment' => 'Vollständig und plausibel']
        ));

        // Verbleibende Stage 0 Gates freigeben
        $freshGates = $this->service->getGatesForRequest($req->id);
        foreach ($freshGates as $fg) {
            if ($fg->stageOrder === 0 && $fg->status === ProcurementGateStatus::PENDING) {
                $this->service->submitGateDecision(new SubmitGateDecisionDto(
                    procurementId:  $req->id,
                    gateInstanceId: $fg->id,
                    actorUserId:    11,
                    decisionStatus: ProcurementGateStatus::APPROVED,
                    decisionComment:'Rollen-Zustimmung erteilt'
                ));
            }
        }

        // Jetzt muss Stage 1 (gate_arch) PENDING sein
        $freshGates = $this->service->getGatesForRequest($req->id);
        $archGate = null;
        $secGate = null;
        foreach ($freshGates as $fg) {
            if ($fg->gateKey === 'gate_arch') {
                $archGate = $fg;
            } elseif ($fg->gateKey === 'gate_sec') {
                $secGate = $fg;
            }
        }

        $this->assertSame(ProcurementGateStatus::PENDING, $archGate->status, 'gate_arch muss jetzt PENDING sein');
        $this->assertSame(ProcurementGateStatus::LOCKED, $secGate->status, 'gate_sec muss noch LOCKED sein');
        $this->assertions += 2;

        // 2. Stage 1 entscheiden (Freigabe)
        $this->service->submitGateDecision(new SubmitGateDecisionDto(
            procurementId:  $req->id,
            gateInstanceId: $archGate->id,
            actorUserId:    11,
            decisionStatus: ProcurementGateStatus::APPROVED,
            decisionComment:'IT-Architektur genehmigt'
        ));

        $freshArch = $this->service->getGateById($archGate->id);
        $freshSec  = $this->service->getGateById($secGate->id);
        $this->assertSame(ProcurementGateStatus::APPROVED, $freshArch->status);
        $this->assertSame(ProcurementGateStatus::PENDING, $freshSec->status);
        $this->assertions += 2;

        // Jetzt sind Stage 0 und Stage 1 geschlossen.
        // Zuletzt geschlossene Phase ist Stage 1 (Order 1).
        // Versuch, ein Gate in Stage 0 (Order 0) wiederzueröffnen: MUSS fehlschlagen!
        $lifoBlocked = false;
        try {
            $this->service->reopenGate(new ReopenGateDto(
                procurementId:  $req->id,
                gateInstanceId: $triageGate->id,
                actorUserId:    1,
                reason:         'Möchte alte Stage 0 vorzeitig öffnen'
            ));
        } catch (ValidationException $e) {
            $lifoBlocked = true;
            $this->assertTrue(str_contains($e->getMessage(), 'zuletzt geschlossene Phase'), 'Meldung muss auf LIFO hinweisen');
            $this->assertions++;
        }
        $this->assertTrue($lifoBlocked, 'Wiedereröffnung von Stage 0 muss abgewiesen werden, solange Stage 1 entschieden ist');
        $this->assertions++;

        // Wiedereröffnung der tatsächlich zuletzt geschlossenen Phase (Stage 1) MUSS gelingen!
        $afterReopenS1 = $this->service->reopenGate(new ReopenGateDto(
            procurementId:  $req->id,
            gateInstanceId: $archGate->id,
            actorUserId:    1,
            reason:         'Sicherheitsaudit in Stage 1 muss wiederholt werden'
        ));

        $freshArchAfter = $this->service->getGateById($archGate->id);
        $freshSecAfter  = $this->service->getGateById($secGate->id);
        $this->assertSame(ProcurementGateStatus::PENDING, $freshArchAfter->status, 'Stage 1 Gate muss wieder PENDING sein');
        $this->assertSame(ProcurementGateStatus::LOCKED, $freshSecAfter->status, 'Nachgelagerte Stage 2 muss automatisch wieder LOCKED sein');
        $this->assertSame(1, $freshArchAfter->reopenedCount);
        $this->assertSame(ProcurementStatus::IN_REVIEW, $afterReopenS1->status);
        $this->assertions += 4;

        // Jetzt, da Stage 1 wieder offen (PENDING) ist, ist Stage 0 die höchste geschlossene Phase!
        // Wiedereröffnung von Stage 0 MUSS nun erlaubt sein!
        $afterReopenS0 = $this->service->reopenGate(new ReopenGateDto(
            procurementId:  $req->id,
            gateInstanceId: $triageGate->id,
            actorUserId:    1,
            reason:         'Jetzt kann auch Stage 0 wiedereröffnet werden'
        ));

        $freshTriageAfter = $this->service->getGateById($triageGate->id);
        $this->assertSame(ProcurementGateStatus::PENDING, $freshTriageAfter->status, 'Stage 0 Gate muss nun PENDING sein');
        $this->assertSame(1, $freshTriageAfter->reopenedCount);
        $this->assertions += 2;
    }

    /**
     * Testet LIFO-Wiedereröffnung bei einer abgelehnten Phase.
     */
    private function testLifoReopeningRejectedPhase(): void
    {
        $bp = $this->blueprintRepo->createTestBlueprint();

        $req = $this->service->createRequest(new CreateProcurementRequestDto(
            blueprintId:          $bp->id,
            title:                'F-055 Rejection Test',
            applicationName:      'Reject App',
            vendorName:           'Vendor AG',
            targetVersion:        '1.0',
            deploymentModel:      ApplicationDeploymentModel::SAAS,
            serviceCenterId:      1,
            requesterUserId:      10,
            intakeData:           [],
            submitImmediately:    true
        ));

        $gates = $this->service->getGatesForRequest($req->id);
        $triageGate = null;
        $archGate = null;
        foreach ($gates as $g) {
            if ($g->gateKey === 'gate_triage_sc') {
                $triageGate = $g;
            } elseif ($g->gateKey === 'gate_arch') {
                $archGate = $g;
            }
        }

        // Stage 0 vollständig freigeben
        $this->service->submitGateDecision(new SubmitGateDecisionDto(
            procurementId:  $req->id,
            gateInstanceId: $triageGate->id,
            actorUserId:    11,
            decisionStatus: ProcurementGateStatus::APPROVED,
            decisionComment:'SC Triage freigegeben',
            formData:       ['triage_assessment' => 'Vollständig und plausibel']
        ));

        $freshGates = $this->service->getGatesForRequest($req->id);
        foreach ($freshGates as $fg) {
            if ($fg->stageOrder === 0 && $fg->status === ProcurementGateStatus::PENDING) {
                $this->service->submitGateDecision(new SubmitGateDecisionDto(
                    procurementId:  $req->id,
                    gateInstanceId: $fg->id,
                    actorUserId:    11,
                    decisionStatus: ProcurementGateStatus::APPROVED
                ));
            }
        }

        // Stage 1 ablehnen
        $freshArch = $this->service->getGateById($archGate->id);
        $this->service->submitGateDecision(new SubmitGateDecisionDto(
            procurementId:  $req->id,
            gateInstanceId: $freshArch->id,
            actorUserId:    11,
            decisionStatus: ProcurementGateStatus::REJECTED,
            decisionComment:'Sicherheitsbedenken ungelöst'
        ));

        $freshReq = $this->service->getRequestById($req->id);
        $this->assertSame(ProcurementStatus::REJECTED, $freshReq->status);
        $this->assertions++;

        // Stage 1 ist die zuletzt geschlossene (abgelehnte) Phase.
        // Reopen von Stage 0 muss geblockt werden.
        $blocked = false;
        try {
            $this->service->reopenGate(new ReopenGateDto(
                procurementId:  $req->id,
                gateInstanceId: $triageGate->id,
                actorUserId:    1,
                reason:         'Versuch Stage 0 zu öffnen'
            ));
        } catch (ValidationException $e) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Stage 0 darf bei abgelehnter Stage 1 nicht geöffnet werden');
        $this->assertions++;

        // Reopen von Stage 1 hebt den REJECTED-Status wieder auf
        $reopened = $this->service->reopenGate(new ReopenGateDto(
            procurementId:  $req->id,
            gateInstanceId: $freshArch->id,
            actorUserId:    1,
            reason:         'Nachverhandlung mit Hersteller erfolgreich'
        ));

        $this->assertSame(ProcurementStatus::IN_REVIEW, $reopened->status, 'Status muss nach Wiedereröffnung wieder IN_REVIEW sein');
        $this->assertions++;
    }

    /**
     * Prüft die Struktur des Views views/procurement/show.php auf die Vorgaben von F-055.
     */
    private function testProgressiveDossierViewLayoutAndConsolidation(): void
    {
        $viewFile = dirname(__DIR__, 2) . '/views/procurement/show.php';
        $this->assertTrue(file_exists($viewFile), 'views/procurement/show.php muss existieren');
        $content = (string) file_get_contents($viewFile);
        $this->assertions++;

        // 1. Phasen-Aufteilung ($completedStages vs $activeOrPendingStages)
        $this->assertTrue(str_contains($content, '$completedStages = [];'), 'completedStages muss initialisiert werden');
        $this->assertTrue(str_contains($content, '$activeOrPendingStages = [];'), 'activeOrPendingStages muss initialisiert werden');
        $this->assertTrue(str_contains($content, '$maxClosedStageOrder = $closedStageOrders !== [] ? max($closedStageOrders) : null;'), 'maxClosedStageOrder muss berechnet werden');
        $this->assertions += 3;

        // 2. Intake-Angaben im Kopfbereich
        $this->assertTrue(
            str_contains($content, "procurement.show.sidebar_intake_heading")
            && \App\Core\Translator::trans('procurement.show.sidebar_intake_heading', [], 'de') === 'Antragsangaben & Fachfragen des Antragstellers',
            'Intake muss im Kopfbereich aufgeführt sein'
        );
        $this->assertTrue(str_contains($content, 'count($procurement->intakeData)'), 'Intake-Felderzahl muss im Kopfbereich stehen');
        $this->assertions += 2;

        // 3. Abgeschlossene Phasen & Prüfberichte im Kopfbereich
        $this->assertTrue(
            str_contains($content, "procurement.show.sidebar_stages_heading")
            && \App\Core\Translator::trans('procurement.show.sidebar_stages_heading', [], 'de') === 'Abgeschlossene Phasen & Freigabeprotokoll',
            'Abgeschlossene Phasen müssen im Kopfbereich dargestellt werden'
        );
        $this->assertTrue(str_contains($content, 'isLatestClosed'), 'isLatestClosed muss geprüft werden');
        $this->assertTrue(str_contains($content, '$isLatestClosed'), 'Reopen-Button darf nur an der zuletzt geschlossenen Phase erscheinen');
        $this->assertions += 3;

        // 4. Prüfer-Cockpit ganz oben vor Kopfkarte
        $cockpitPos = strpos($content, 'procurement.show.cockpit_title');
        $dossierHeadPos = strpos($content, '<!-- Dossier-Kopfbereich -->');
        $this->assertTrue(
            $cockpitPos !== false && $dossierHeadPos !== false
            && \App\Core\Translator::trans('procurement.show.cockpit_title', [], 'de') === 'Fachprüfer-Cockpit (Mein Prüf-Fokus)',
            'Beide Marker müssen vorhanden sein'
        );
        $this->assertTrue($cockpitPos < $dossierHeadPos, 'Fachprüfer-Cockpit muss vor dem Dossier-Kopfbereich stehen');
        $this->assertions += 2;

        // 5. Unterer Arbeitsbereich iteriert nur noch über aktive/offene Phasen
        $this->assertTrue(str_contains($content, 'foreach ($activeOrPendingStages as $stageKey => $stageGates):'), 'Arbeitsbereich muss über activeOrPendingStages iterieren');
        $this->assertions++;

        // 6. Konsolidierter Kommunikationsbereich
        $this->assertTrue(
            str_contains($content, "procurement.show.comm_section_title")
            && \App\Core\Translator::trans('procurement.show.comm_section_title', [], 'de') === 'Verfahrenskommunikation & Rückfragen',
            'Konsolidierter Kommunikationsbereich muss existieren'
        );
        $this->assertFalse(str_contains($content, '<div class="grid-two-col mb-5" style="align-items:start;margin-bottom:2rem;">'), 'Alte zweispaltige Box mit redundanter Intake-Box muss entfernt sein');
        $this->assertions += 2;

        // 7. F-057: Ausklappbare rechte Beschaffungsakte (Split-Screen-Seitenleiste & 3 Tabs)
        $this->assertTrue(str_contains($content, 'id="procurement-dossier-root"'), 'Split-Screen-Root muss existieren');
        $this->assertTrue(str_contains($content, 'id="proc-dossier-sidebar"'), 'Rechte Beschaffungsakte-Seitenleiste muss existieren');
        $this->assertTrue(str_contains($content, 'data-dossier-tab-btn="intake"'), 'Tab Antrag & Intake muss existieren');
        $this->assertTrue(str_contains($content, 'data-dossier-tab-btn="stages"'), 'Tab Abgeschlossene Phasen muss existieren');
        $this->assertTrue(str_contains($content, 'data-dossier-tab-btn="docs"'), 'Tab Unterlagen & Auflagen muss existieren');
        $this->assertTrue(str_contains($content, 'proc-dossier-floating-toggle'), 'Mitscrollender Laschen-Button muss existieren');
        $this->assertions += 6;
    }

    private function assertTrue(bool $condition, string $msg = 'Assertion failed'): void
    {
        if (!$condition) {
            throw new RuntimeException($msg);
        }
        $this->assertions++;
    }

    private function assertFalse(bool $condition, string $msg = 'Assertion failed'): void
    {
        if ($condition) {
            throw new RuntimeException($msg);
        }
        $this->assertions++;
    }

    private function assertSame(mixed $expected, mixed $actual, string $msg = 'Assertion failed'): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException($msg . ' - Erwartet: ' . var_export($expected, true) . ', Erhalten: ' . var_export($actual, true));
        }
        $this->assertions++;
    }
}

/**
 * Mock PDO für F-055 Tests.
 */
class MockPdoF055 extends PDO
{
    private bool $inTx = false;

    public function __construct()
    {
    }

    public function beginTransaction(): bool
    {
        $this->inTx = true;
        return true;
    }

    public function commit(): bool
    {
        $this->inTx = false;
        return true;
    }

    public function rollBack(): bool
    {
        $this->inTx = false;
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->inTx;
    }
}

/**
 * InMemory-Repository für Beschaffungsanträge in F-055 Tests.
 */
class InMemoryProcurementRepoF055 extends AppProcurementRepository
{
    /** @var array<int, AppProcurementRequest> */
    public array $requests = [];
    private int $seq = 100;

    public function __construct(?PDO $pdo = null)
    {
        parent::__construct($pdo ?? new MockPdoF055());
    }

    public function countForDatePrefix(string $prefix): int
    {
        return count($this->requests);
    }

    public function findByRequestNumber(string $requestNumber): ?AppProcurementRequest
    {
        foreach ($this->requests as $r) {
            if ($r->requestNumber === $requestNumber) {
                return $r;
            }
        }
        return null;
    }

    public function findById(int $id): ?AppProcurementRequest
    {
        return $this->requests[$id] ?? null;
    }

    public function insert(array $data): int
    {
        $this->seq++;
        $utc = new DateTimeZone('UTC');
        $intake = isset($data[':intake_data_json']) ? json_decode((string) $data[':intake_data_json'], true) : [];
        $snapshot = isset($data[':blueprint_snapshot_json']) ? json_decode((string) $data[':blueprint_snapshot_json'], true) : [];

        $req = new AppProcurementRequest(
            id:                    $this->seq,
            requestNumber:         (string) $data[':request_number'],
            blueprintId:           (int) $data[':blueprint_id'],
            title:                 (string) $data[':title'],
            applicationName:       (string) $data[':application_name'],
            vendorName:            (string) $data[':vendor_name'],
            targetVersion:         isset($data[':target_version']) ? (string) $data[':target_version'] : null,
            deploymentModel:       ApplicationDeploymentModel::tryFrom((string) $data[':deployment_model']) ?? ApplicationDeploymentModel::SAAS,
            status:                ProcurementStatus::tryFrom((string) $data[':status']) ?? ProcurementStatus::DRAFT,
            currentStageKey:       (string) ($data[':current_stage_key'] ?? 'stage_0_triage'),
            requesterUserId:       (int) $data[':requester_user_id'],
            businessOwnerUserId:   isset($data[':business_owner_user_id']) ? (int) $data[':business_owner_user_id'] : null,
            technicalOwnerUserId:  isset($data[':technical_owner_user_id']) ? (int) $data[':technical_owner_user_id'] : null,
            serviceCenterId:       isset($data[':service_center_id']) ? (int) $data[':service_center_id'] : null,
            costCenter:            null,
            estimatedUsersCount:   null,
            estimatedOneTimeCost:  null,
            estimatedAnnualCost:   null,
            currency:              'EUR',
            intakeData:            is_array($intake) ? $intake : [],
            blueprintSnapshot:     is_array($snapshot) ? $snapshot : [],
            finalDecisionSummary:  null,
            compiledConditionsText:null,
            linkedCmdbCiId:        null,
            linkedContractId:      null,
            linkedLicenseId:       null,
            linkedChangeTicketId:  null,
            finalPdfStoragePath:   null,
            finalPdfSha256:        null,
            submittedAt:           null,
            completedAt:           null,
            createdAt:             new DateTimeImmutable('now', $utc),
            updatedAt:             new DateTimeImmutable('now', $utc),
            targetCiType:          'software'
        );

        $this->requests[$this->seq] = $req;
        return $this->seq;
    }

    public function updateStatusAndStage(
        int $id,
        ProcurementStatus $status,
        ?string $currentStageKey,
        ?string $compiledConditionsText,
        ?string $completedAt,
        string $updatedAt
    ): void {
        $existing = $this->findById($id);
        if ($existing === null) {
            return;
        }
        $utc = new DateTimeZone('UTC');
        $this->requests[$id] = new AppProcurementRequest(
            id:                    $existing->id,
            requestNumber:         $existing->requestNumber,
            blueprintId:           $existing->blueprintId,
            title:                 $existing->title,
            applicationName:       $existing->applicationName,
            vendorName:            $existing->vendorName,
            targetVersion:         $existing->targetVersion,
            deploymentModel:       $existing->deploymentModel,
            status:                $status,
            currentStageKey:       $currentStageKey,
            requesterUserId:       $existing->requesterUserId,
            businessOwnerUserId:   $existing->businessOwnerUserId,
            technicalOwnerUserId:  $existing->technicalOwnerUserId,
            serviceCenterId:       $existing->serviceCenterId,
            costCenter:            $existing->costCenter,
            estimatedUsersCount:   $existing->estimatedUsersCount,
            estimatedOneTimeCost:  $existing->estimatedOneTimeCost,
            estimatedAnnualCost:   $existing->estimatedAnnualCost,
            currency:              $existing->currency,
            intakeData:            $existing->intakeData,
            blueprintSnapshot:     $existing->blueprintSnapshot,
            finalDecisionSummary:  $existing->finalDecisionSummary,
            compiledConditionsText:$compiledConditionsText,
            linkedCmdbCiId:        $existing->linkedCmdbCiId,
            linkedContractId:      $existing->linkedContractId,
            linkedLicenseId:       $existing->linkedLicenseId,
            linkedChangeTicketId:  $existing->linkedChangeTicketId,
            finalPdfStoragePath:   $existing->finalPdfStoragePath,
            finalPdfSha256:        $existing->finalPdfSha256,
            submittedAt:           $existing->submittedAt,
            completedAt:           $completedAt !== null ? new DateTimeImmutable($completedAt, $utc) : null,
            createdAt:             $existing->createdAt,
            updatedAt:             new DateTimeImmutable($updatedAt, $utc),
            targetCiType:          $existing->targetCiType,
            replacesProcurementId: $existing->replacesProcurementId
        );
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
        return 1;
    }
}

/**
 * InMemory-Repository für Prüf-Gates in F-055 Tests.
 */
class InMemoryGateRepoF055 extends AppProcurementGateRepository
{
    /** @var array<int, AppProcurementGateInstance> */
    public array $gates = [];
    private int $seq = 500;

    public function __construct(?PDO $pdo = null)
    {
        parent::__construct($pdo ?? new MockPdoF055());
    }

    public function findById(int $id): ?AppProcurementGateInstance
    {
        return $this->gates[$id] ?? null;
    }

    public function findByProcurementId(int $procurementId): array
    {
        $res = [];
        foreach ($this->gates as $g) {
            if ($g->procurementId === $procurementId) {
                $res[] = $g;
            }
        }
        usort($res, static fn($a, $b) => $a->stageOrder <=> $b->stageOrder ?: $a->gateOrder <=> $b->gateOrder);
        return $res;
    }

    public function insert(array $data): int
    {
        $this->seq++;
        $utc = new DateTimeZone('UTC');
        $deps = isset($data[':depends_on_gate_keys_json']) ? json_decode((string) $data[':depends_on_gate_keys_json'], true) : [];
        $formSchema = isset($data[':form_schema_json']) ? json_decode((string) $data[':form_schema_json'], true) : [];

        $gate = new AppProcurementGateInstance(
            id:                     $this->seq,
            procurementId:          (int) $data[':procurement_id'],
            stageKey:               (string) $data[':stage_key'],
            stageTitle:             (string) $data[':stage_title'],
            stageOrder:             (int) $data[':stage_order'],
            gateKey:                (string) $data[':gate_key'],
            gateTitle:              (string) $data[':gate_title'],
            gateOrder:              (int) $data[':gate_order'],
            assigneeType:           (string) $data[':assignee_type'],
            assigneeValue:          (string) $data[':assignee_value'],
            status:                 ProcurementGateStatus::tryFrom((string) $data[':status']) ?? ProcurementGateStatus::LOCKED,
            dependsOnGateKeys:      is_array($deps) ? $deps : [],
            requiredApprovalsCount: 1,
            approvalsReceivedCount: 0,
            slaTargetMinutes:       null,
            formSchema:             is_array($formSchema) ? $formSchema : [],
            formData:               [],
            conditionsText:         null,
            decisionComment:        null,
            aiAssisted:             false,
            aiSourceAttachmentIds:  [],
            decidedByUserId:        null,
            onBehalfOfUserId:       null,
            activatedAt:            null,
            decidedAt:              null,
            createdAt:              new DateTimeImmutable('now', $utc),
            updatedAt:              new DateTimeImmutable('now', $utc)
        );

        $this->gates[$this->seq] = $gate;
        return $this->seq;
    }

    public function updateStatus(int $id, ProcurementGateStatus $status, ?string $activatedAt, string $updatedAt): void
    {
        $g = $this->findById($id);
        if ($g === null) {
            return;
        }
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
            approvalsReceivedCount: $g->approvalsReceivedCount,
            slaTargetMinutes:       $g->slaTargetMinutes,
            formSchema:             $g->formSchema,
            formData:               $g->formData,
            conditionsText:         $g->conditionsText,
            decisionComment:        $g->decisionComment,
            aiAssisted:             $g->aiAssisted,
            aiSourceAttachmentIds:  $g->aiSourceAttachmentIds,
            decidedByUserId:        $g->decidedByUserId,
            onBehalfOfUserId:       $g->onBehalfOfUserId,
            activatedAt:            $activatedAt !== null ? new DateTimeImmutable($activatedAt, $utc) : $g->activatedAt,
            decidedAt:              $g->decidedAt,
            createdAt:              $g->createdAt,
            updatedAt:              new DateTimeImmutable($updatedAt, $utc)
        );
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
        $g = $this->findById($id);
        if ($g === null) {
            return;
        }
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
            formSchema:             $g->formSchema,
            formData:               $formData,
            conditionsText:         $conditionsText,
            decisionComment:        $decisionComment,
            aiAssisted:             $aiAssisted,
            aiSourceAttachmentIds:  $aiSourceAttachmentIds,
            decidedByUserId:        $decidedByUserId,
            onBehalfOfUserId:       $onBehalfOfUserId,
            activatedAt:            $g->activatedAt,
            decidedAt:              $decidedAt !== null ? new DateTimeImmutable($decidedAt, $utc) : new DateTimeImmutable('now', $utc),
            createdAt:              $g->createdAt,
            updatedAt:              new DateTimeImmutable($updatedAt, $utc),
            isOverride:             $isOverride,
        );
    }

    public function reopenGate(int $id, int $reopenedByUserId, string $nowStr): void
    {
        $g = $this->findById($id);
        if ($g === null) {
            return;
        }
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
            status:                 ProcurementGateStatus::PENDING,
            requiredApprovalsCount: $g->requiredApprovalsCount,
            approvalsReceivedCount: 0,
            slaTargetMinutes:       $g->slaTargetMinutes,
            formSchema:             $g->formSchema,
            formData:               $g->formData,
            conditionsText:         null,
            decisionComment:        null,
            aiAssisted:             $g->aiAssisted,
            aiSourceAttachmentIds:  $g->aiSourceAttachmentIds,
            decidedByUserId:        null,
            onBehalfOfUserId:       null,
            activatedAt:            new DateTimeImmutable($nowStr, $utc),
            decidedAt:              null,
            createdAt:              $g->createdAt,
            updatedAt:              new DateTimeImmutable($nowStr, $utc),
            reopenedCount:          $g->reopenedCount + 1,
            reopenedByUserId:       $reopenedByUserId,
            reopenedAt:             new DateTimeImmutable($nowStr, $utc)
        );
    }
}

/**
 * InMemory Blueprint-Repo für Tests.
 */
class InMemoryBlueprintRepoF055 extends AppProcurementBlueprintRepository
{
    /** @var array<int, AppProcurementBlueprint> */
    public array $blueprints = [];

    public function __construct(?PDO $pdo = null)
    {
        parent::__construct($pdo ?? new MockPdoF055());
    }

    public function findById(int $id): ?AppProcurementBlueprint
    {
        return $this->blueprints[$id] ?? null;
    }

    public function createTestBlueprint(): AppProcurementBlueprint
    {
        $utc = new DateTimeZone('UTC');
        $bp = new AppProcurementBlueprint(
            id:                     1,
            name:                   'F-055 Multi-Stage Blueprint',
            slug:                   'f055-blueprint',
            description:            'Blueprint mit 3 Phasen',
            icon:                   'layers',
            intakeFormSchema:       [['key' => 'field_1', 'label' => 'Antragsfeld 1', 'type' => 'text']],
            stagesDefinition:       [
                [
                    'stage_key'   => 'stage_1_arch',
                    'stage_title' => 'Phase 1: Architektur',
                    'stage_order' => 1,
                    'gates'       => [
                        [
                            'gate_key'              => 'gate_arch',
                            'gate_title'            => 'IT-Architektur',
                            'gate_order'            => 1,
                            'assignee_type'         => 'user',
                            'assignee_value'        => '11',
                            'depends_on_gate_keys'  => ['gate_triage_sc'],
                        ],
                    ],
                ],
                [
                    'stage_key'   => 'stage_2_sec',
                    'stage_title' => 'Phase 2: Sicherheit',
                    'stage_order' => 2,
                    'gates'       => [
                        [
                            'gate_key'              => 'gate_sec',
                            'gate_title'            => 'ISB Prüfung',
                            'gate_order'            => 1,
                            'assignee_type'         => 'user',
                            'assignee_value'        => '12',
                            'depends_on_gate_keys'  => ['gate_arch'],
                        ],
                    ],
                ],
            ],
            pdfConfig:              [],
            defaultServiceCenterId: 1,
            isActive:               true,
            createdByUserId:        1,
            createdAt:              new DateTimeImmutable('now', $utc),
            updatedAt:              new DateTimeImmutable('now', $utc),
            defaultCiType:          'software'
        );

        $this->blueprints[1] = $bp;
        return $bp;
    }
}

/**
 * InMemory Audit-Repo für Tests.
 */
class InMemoryAuditRepoF055 extends AuditLogRepository
{
    public array $logs = [];

    public function __construct(?PDO $pdo = null)
    {
        parent::__construct($pdo ?? new MockPdoF055());
    }

    public function record(RecordAuditLogDto $dto): int
    {
        $this->logs[] = $dto;
        return count($this->logs);
    }
}
