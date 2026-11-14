<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\EnqueueMailDto;
use App\DTOs\Procurement\CreateProcurementRequestDto;
use App\DTOs\Procurement\ProcurementReportingFilterDto;
use App\DTOs\Procurement\ProcurementSlaMetricsDto;
use App\DTOs\Procurement\SaveProcurementBlueprintDto;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementSlaStatus;
use App\Enums\ProcurementStatus;
use App\Models\AppProcurementBlueprint;
use App\Models\AppProcurementClarification;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Models\AppProcurementSlaPause;
use App\Models\SlaProfile;
use App\Repositories\AppProcurementBlueprintRepository;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\AppProcurementRepository;
use App\Repositories\AppProcurementSlaRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\SlaRepository;
use App\Repositories\UserRepository;
use App\Services\AppProcurementReportingService;
use App\Services\AppProcurementService;
use App\Services\AppProcurementSlaService;
use App\Services\SlaCalculatorService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class TestClock implements ClockInterface
{
    private DateTimeImmutable $now;

    public function __construct(DateTimeZone $utc)
    {
        // Mo, 02.03.2026 09:00:00 UTC (Werktag innerhalb Arbeitszeit)
        $this->now = new DateTimeImmutable('2026-03-02 09:00:00', $utc);
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function advance(string $modifier): void
    {
        $this->now = $this->now->modify($modifier);
    }
}

final class ProcurementSlaAndReportingTest
{
    private MockProcurementSlaPdo $pdo;
    private InMemoryTestSlaRepo $slaRepo;
    private InMemoryTestGateRepo $gateRepo;
    private InMemoryTestProcurementRepo $procRepo;
    private InMemoryTestBlueprintRepo $bpRepo;
    private InMemoryCoreSlaRepo $coreSlaRepo;
    private TestClock $clock;
    private DateTimeZone $utc;
    private int $assertions = 0;

    public function __construct()
    {
        $this->utc = new DateTimeZone('UTC');
    }

    public function runAll(): void
    {
        $this->setUp();
        $this->testBlueprintSaveAndSlaHydration();

        $this->setUp();
        $this->testRequestAndGateSlaInitialization();

        $this->setUp();
        $this->testClarificationStopwatchPauseAndResume();

        $this->setUp();
        $this->testAggregatedOtherOverdueCalculation();

        $this->setUp();
        $this->testCyclicalSlaCheckAndMultiTierEscalation();

        $this->setUp();
        $this->testReportingSummaryAndCsvExport();

        echo "[OK] ProcurementSlaAndReportingTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function setUp(): void
    {
        $this->clock = new TestClock($this->utc);

        $this->pdo = new MockProcurementSlaPdo();
        $this->bpRepo = new InMemoryTestBlueprintRepo($this->pdo);
        $this->gateRepo = new InMemoryTestGateRepo($this->pdo);
        $this->pdo->gateRepo = $this->gateRepo;
        $this->procRepo = new InMemoryTestProcurementRepo($this->pdo);
        $this->slaRepo = new InMemoryTestSlaRepo($this->pdo);
        $this->coreSlaRepo = new InMemoryCoreSlaRepo($this->pdo);

        // Standard-Blueprint einrichten
        $this->bpRepo->blueprints[1] = new AppProcurementBlueprint(
            id: 1,
            name: 'Cloud SaaS Blueprint',
            slug: 'cloud-saas',
            description: 'Standard SaaS',
            icon: 'cloud',
            intakeFormSchema: [],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1',
                    'title' => 'Phase 1: Prüfung',
                    'gates' => [
                        [
                            'gate_key' => 'gate_dsb',
                            'title' => 'Datenschutzprüfung (DSB)',
                            'assignee_type' => 'role',
                            'assignee_value' => 'revisor',
                            'target_duration_days' => 5,
                            'sla_target_minutes' => 2400,
                        ],
                    ],
                ],
            ],
            pdfConfig: [],
            defaultServiceCenterId: 1,
            isActive: true,
            createdByUserId: 1,
            createdAt: new DateTimeImmutable('2026-01-01 00:00:00', $this->utc),
            updatedAt: new DateTimeImmutable('2026-01-01 00:00:00', $this->utc),
            targetCompletionDays: 20,
            slaProfileId: 1,
            escalationConfig: [['level' => 1, 'threshold' => 80]],
        );
    }

    private function testBlueprintSaveAndSlaHydration(): void
    {
        $dto = new SaveProcurementBlueprintDto(
            id: null,
            name: 'Enterprise ERP',
            slug: 'enterprise-erp',
            description: 'Große ERP Einführung',
            icon: 'database',
            intakeFormSchema: [],
            stagesDefinition: [],
            pdfConfig: [],
            defaultServiceCenterId: 1,
            isActive: true,
            targetCompletionDays: 30,
            slaProfileId: 1,
            escalationConfig: [['level' => 1, 'threshold' => 80]],
        );

        $id = $this->bpRepo->insert($dto, 1, '2026-03-02 09:00:00');
        $loaded = $this->bpRepo->findById($id);

        $this->assert($loaded !== null, 'Blueprint wurde nicht gespeichert');
        $this->assert($loaded->targetCompletionDays === 30, 'targetCompletionDays falsch');
        $this->assert($loaded->slaProfileId === 1, 'slaProfileId falsch');
        $this->assert(count($loaded->escalationConfig) === 1, 'escalationConfig nicht erhalten');
    }

    private function testRequestAndGateSlaInitialization(): void
    {
        $slaCalc = new SlaCalculatorService(clock: $this->clock, pdo: null);
        $slaService = new AppProcurementSlaService(
            clock: $this->clock,
            pdo: $this->pdo,
            slaCalculator: $slaCalc,
            procurementRepository: $this->procRepo,
            gateRepository: $this->gateRepo,
            blueprintRepository: $this->bpRepo,
            slaRepository: $this->slaRepo,
            coreSlaRepository: $this->coreSlaRepo,
        );

        $procService = new AppProcurementService(
            pdo: $this->pdo,
            procurementRepository: $this->procRepo,
            gateRepository: $this->gateRepo,
            blueprintRepository: $this->bpRepo,
            clock: $this->clock,
            slaService: $slaService,
        );

        $created = $procService->createRequest(
            new CreateProcurementRequestDto(
                blueprintId: 1,
                title: 'Neues CRM Tool',
                applicationName: 'SaaS-CRM',
                vendorName: 'Acme Corp',
                deploymentModel: ApplicationDeploymentModel::SAAS,
                requesterUserId: 2,
                serviceCenterId: 1,
                submitImmediately: true,
            )
        );

        $this->assert($created->id > 0, 'Antrag nicht erzeugt');
        $req = $this->procRepo->findById($created->id);
        $this->assert($req !== null, 'Antrag nicht auffindbar');
        $this->assert($req->slaTargetDays === 20, 'slaTargetDays nicht übernommen');
        $this->assert($req->slaDueAt !== null, 'slaDueAt nicht berechnet');

        $gates = $this->gateRepo->findByProcurementId($req->id);
        $this->assert(!empty($gates), 'Gates nicht erzeugt');
        $gateDsb = $this->gateRepo->findByKey($req->id, 'gate_dsb');
        $this->assert($gateDsb !== null, 'gate_dsb nicht gefunden');
        $this->assert($gateDsb->targetDurationDays > 0, 'Gate-SLA nicht initialisiert');

        // Test der Model-Hilfsmethoden für SLA & Durchlaufzeit
        $this->assert($req->getSlaTargetMinutes() === 20 * 1440, 'getSlaTargetMinutes fehlerhaft');
        $this->assert($req->calculateNetBusinessMinutes() >= 0, 'calculateNetBusinessMinutes fehlerhaft');
        $this->assert($req->getSlaConsumedPercentage() >= 0, 'getSlaConsumedPercentage fehlerhaft');
        $this->assert($req->getSlaStatus() === ProcurementSlaStatus::ON_TRACK, 'getSlaStatus fehlerhaft');
    }

    private function testClarificationStopwatchPauseAndResume(): void
    {
        $slaCalc = new SlaCalculatorService(clock: $this->clock, pdo: null);
        $slaService = new AppProcurementSlaService(
            clock: $this->clock,
            pdo: $this->pdo,
            slaCalculator: $slaCalc,
            procurementRepository: $this->procRepo,
            gateRepository: $this->gateRepo,
            blueprintRepository: $this->bpRepo,
            slaRepository: $this->slaRepo,
            coreSlaRepository: $this->coreSlaRepo,
        );

        $procService = new AppProcurementService(
            pdo: $this->pdo,
            procurementRepository: $this->procRepo,
            gateRepository: $this->gateRepo,
            blueprintRepository: $this->bpRepo,
            clock: $this->clock,
            slaService: $slaService,
        );

        $created = $procService->createRequest(
            new CreateProcurementRequestDto(
                blueprintId: 1,
                title: 'Datenschutz Prüfung Test',
                applicationName: 'SafeApp',
                vendorName: 'SecCorp',
                deploymentModel: ApplicationDeploymentModel::SAAS,
                requesterUserId: 2,
                serviceCenterId: 1,
                submitImmediately: true,
            )
        );

        $gates = $this->gateRepo->findByProcurementId($created->id);
        $gate = $gates[0];

        // 1. Rückfrage an den Antragsteller
        $procService->requestClarification(new \App\DTOs\Procurement\RequestClarificationDto(
            procurementId: $created->id,
            gateInstanceId: $gate->id,
            actorUserId: 3,
            question: 'Bitte AVV unterschreiben.',
        ));

        $freshGate = $this->gateRepo->findById($gate->id);
        $this->assert($freshGate->status === ProcurementGateStatus::CLARIFICATION_REQUESTED, 'Gate nicht clarification_requested');

        // Prüfen, ob Pause aktiv ist
        $openPause = $this->slaRepo->findOpenPauseByGateId($gate->id);
        $this->assert($openPause !== null, 'SLA-Pause nicht angelegt');
        $this->assert($openPause->pauseReason === 'clarification', 'Pausengrund ist nicht clarification');

        // 2. Zeit um 4 Arbeitsstunden vorstellen
        $this->clock->advance('+4 hours');

        $metricsDuringPause = $slaService->getMetricsForGate($freshGate, $created);
        $this->assert($metricsDuringPause->isPaused === true, 'Metrics zeigen nicht isPaused');
        $this->assert($metricsDuringPause->status === ProcurementSlaStatus::PAUSED, 'Status nicht PAUSED');

        // 3. Antragsteller antwortet
        $clar = $this->gateRepo->findClarificationsByProcurementId($created->id)[0];
        $procService->answerClarification(new \App\DTOs\Procurement\AnswerClarificationDto(
            clarificationId: $clar->id,
            actorUserId: 2,
            answer: 'Hier ist der signierte AVV.',
        ));

        // Pause muss geschlossen sein
        $closedPause = $this->slaRepo->findOpenPauseByGateId($gate->id);
        $this->assert($closedPause === null, 'Pause nach Beantwortung noch offen');

        // Wartezeit muss dem Antragsteller zugeschrieben sein
        $reqAfter = $this->procRepo->findById($created->id);
        $this->assert($reqAfter->totalApplicantWaitMinutes >= 200, 'totalApplicantWaitMinutes nicht verbucht');
    }

    private function testAggregatedOtherOverdueCalculation(): void
    {
        $slaCalc = new SlaCalculatorService(clock: $this->clock, pdo: null);
        $slaService = new AppProcurementSlaService(
            clock: $this->clock,
            pdo: $this->pdo,
            slaCalculator: $slaCalc,
            procurementRepository: $this->procRepo,
            gateRepository: $this->gateRepo,
            blueprintRepository: $this->bpRepo,
            slaRepository: $this->slaRepo,
            coreSlaRepository: $this->coreSlaRepo,
        );

        $req = new AppProcurementRequest(
            id: 10,
            requestNumber: 'APP-2026-TEST',
            blueprintId: 1,
            title: 'Multi-Gate SLA Test',
            applicationName: 'TestTool',
            vendorName: 'ToolVendor',
            targetVersion: '1.0',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            status: ProcurementStatus::IN_REVIEW,
            currentStageKey: 'stage_1',
            requesterUserId: 2,
            businessOwnerUserId: null,
            technicalOwnerUserId: null,
            serviceCenterId: 1,
            costCenter: null,
            estimatedUsersCount: null,
            estimatedOneTimeCost: null,
            estimatedAnnualCost: null,
            currency: 'EUR',
            intakeData: [],
            blueprintSnapshot: [],
            finalDecisionSummary: null,
            compiledConditionsText: null,
            linkedCmdbCiId: null,
            linkedContractId: null,
            linkedLicenseId: null,
            linkedChangeTicketId: null,
            finalPdfStoragePath: null,
            finalPdfSha256: null,
            submittedAt: new DateTimeImmutable('2026-03-02 08:00:00', $this->utc),
            completedAt: null,
            createdAt: new DateTimeImmutable('2026-03-02 08:00:00', $this->utc),
            updatedAt: new DateTimeImmutable('2026-03-02 08:00:00', $this->utc),
            slaTargetDays: 20,
        );
        $this->procRepo->requests[10] = $req;

        // Gate 1: ISB hat überzogen (Soll: 3 Tage = 1440 Min, Ist: 5 Tage = 2400 Min -> +960 Min = 2 Tage Verzug)
        $gate1 = new AppProcurementGateInstance(
            id: 101,
            procurementId: 10,
            stageKey: 'stage_1',
            stageTitle: 'Phase 1',
            stageOrder: 1,
            gateKey: 'gate_isb',
            gateTitle: 'ISB Security',
            gateOrder: 1,
            dependsOnGateKeys: [],
            assigneeType: 'role',
            assigneeValue: 'agent',
            status: ProcurementGateStatus::APPROVED,
            formSchema: [],
            formData: [],
            conditionsText: null,
            decisionComment: null,
            aiAssisted: false,
            aiSourceAttachmentIds: [],
            decidedByUserId: 4,
            onBehalfOfUserId: null,
            activatedAt: new DateTimeImmutable('2026-03-02 08:00:00', $this->utc),
            decidedAt: new DateTimeImmutable('2026-03-09 17:00:00', $this->utc),
            createdAt: new DateTimeImmutable('2026-03-02 08:00:00', $this->utc),
            updatedAt: new DateTimeImmutable('2026-03-09 17:00:00', $this->utc),
            targetDurationDays: 3,
            slaTargetMinutes: 1440,
        );
        $this->gateRepo->gates[101] = $gate1;

        // Gate 2: DSB ist gerade in Bearbeitung
        $gate2 = new AppProcurementGateInstance(
            id: 102,
            procurementId: 10,
            stageKey: 'stage_1',
            stageTitle: 'Phase 1',
            stageOrder: 1,
            gateKey: 'gate_dsb',
            gateTitle: 'Datenschutz',
            gateOrder: 2,
            dependsOnGateKeys: [],
            assigneeType: 'role',
            assigneeValue: 'revisor',
            status: ProcurementGateStatus::IN_PROGRESS,
            formSchema: [],
            formData: [],
            conditionsText: null,
            decisionComment: null,
            aiAssisted: false,
            aiSourceAttachmentIds: [],
            decidedByUserId: null,
            onBehalfOfUserId: null,
            activatedAt: new DateTimeImmutable('2026-03-02 08:00:00', $this->utc),
            decidedAt: null,
            createdAt: new DateTimeImmutable('2026-03-02 08:00:00', $this->utc),
            updatedAt: new DateTimeImmutable('2026-03-02 08:00:00', $this->utc),
            targetDurationDays: 5,
            slaTargetMinutes: 2400,
        );
        $this->gateRepo->gates[102] = $gate2;

        $metrics = $slaService->getMetricsForGate($gate2, $req);
        $this->assert($metrics->aggregatedOtherOverdueMinutes > 0, 'Fremdüberziehung wurde nicht aggregiert');
        $this->assert($metrics->aggregatedOtherOverdueDays() >= 1.0, 'Tage der Fremdüberziehung nicht korrekt');
    }

    private function testCyclicalSlaCheckAndMultiTierEscalation(): void
    {
        $slaCalc = new SlaCalculatorService(clock: $this->clock, pdo: null);
        $slaService = new AppProcurementSlaService(
            clock: $this->clock,
            pdo: $this->pdo,
            slaCalculator: $slaCalc,
            procurementRepository: $this->procRepo,
            gateRepository: $this->gateRepo,
            blueprintRepository: $this->bpRepo,
            slaRepository: $this->slaRepo,
            coreSlaRepository: $this->coreSlaRepo,
        );

        $req = new AppProcurementRequest(
            id: 10,
            requestNumber: 'APP-2026-TEST',
            blueprintId: 1,
            title: 'SLA Escalation Test',
            applicationName: 'TestTool',
            vendorName: 'ToolVendor',
            targetVersion: '1.0',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            status: ProcurementStatus::IN_REVIEW,
            currentStageKey: 'stage_1',
            requesterUserId: 2,
            businessOwnerUserId: null,
            technicalOwnerUserId: null,
            serviceCenterId: 1,
            costCenter: null,
            estimatedUsersCount: null,
            estimatedOneTimeCost: null,
            estimatedAnnualCost: null,
            currency: 'EUR',
            intakeData: [],
            blueprintSnapshot: [],
            finalDecisionSummary: null,
            compiledConditionsText: null,
            linkedCmdbCiId: null,
            linkedContractId: null,
            linkedLicenseId: null,
            linkedChangeTicketId: null,
            finalPdfStoragePath: null,
            finalPdfSha256: null,
            submittedAt: new DateTimeImmutable('2026-03-02 08:00:00', $this->utc),
            completedAt: null,
            createdAt: new DateTimeImmutable('2026-03-02 08:00:00', $this->utc),
            updatedAt: new DateTimeImmutable('2026-03-02 08:00:00', $this->utc),
            slaTargetDays: 20,
        );
        $this->procRepo->requests[10] = $req;

        $gate = new AppProcurementGateInstance(
            id: 102,
            procurementId: 10,
            stageKey: 'stage_1',
            stageTitle: 'Phase 1',
            stageOrder: 1,
            gateKey: 'gate_dsb',
            gateTitle: 'Datenschutz',
            gateOrder: 1,
            dependsOnGateKeys: [],
            assigneeType: 'role',
            assigneeValue: 'revisor',
            status: ProcurementGateStatus::IN_PROGRESS,
            formSchema: [],
            formData: [],
            conditionsText: null,
            decisionComment: null,
            aiAssisted: false,
            aiSourceAttachmentIds: [],
            decidedByUserId: null,
            onBehalfOfUserId: null,
            activatedAt: new DateTimeImmutable('2026-03-02 08:00:00', $this->utc),
            decidedAt: null,
            createdAt: new DateTimeImmutable('2026-03-02 08:00:00', $this->utc),
            updatedAt: new DateTimeImmutable('2026-03-02 08:00:00', $this->utc),
            targetDurationDays: 3,
            slaTargetMinutes: 1440,
        );
        $this->gateRepo->gates[102] = $gate;

        // 10 Tage in die Zukunft springen, damit Gate 102 massiv überzieht
        $this->clock->advance('+10 days');

        $result = $slaService->checkAndEscalateProcurementSlas();
        $this->assert($result['checked'] > 0, 'Keine aktiven Gates geprüft');
        $this->assert($result['breachesRecorded'] > 0, 'Kein SLA-Bruch eskaliert');
        $this->assert(count($this->coreSlaRepo->enqueuedMails) > 0, 'Keine Eskalationsmail generiert');
    }

    private function testReportingSummaryAndCsvExport(): void
    {
        $this->testCyclicalSlaCheckAndMultiTierEscalation();

        $reportingService = new AppProcurementReportingService(
            pdo: $this->pdo,
            procurementRepository: $this->procRepo,
            gateRepository: $this->gateRepo,
            blueprintRepository: $this->bpRepo,
        );

        $filter = new ProcurementReportingFilterDto();
        $summary = $reportingService->getSummary($filter);

        $this->assert($summary->totalRequests > 0, 'Reporting: totalRequests muss > 0 sein');
        $this->assert($summary->breachedRequests === 1, 'Reporting: Abgeschlossener fristbrüchiger Vorgang muss in breachedRequests gezählt werden');
        $this->assert($summary->overallComplianceRate === 0.0, 'Reporting: overallComplianceRate muss bei Fristbruch 0% betragen');
        $this->assert($summary->avgCompletionWorkdays > 20.0, 'Reporting: avgCompletionWorkdays muss real aus submitted_at bis completed_at berechnet werden');
        $this->assert($summary->totalThreeYearTco >= 0.0, 'Reporting: totalThreeYearTco muss >= 0 sein');
        $this->assert(count($summary->gateBottlenecks) === 1, 'Reporting: gateBottlenecks darf nur Prüfschritte mit Engpass (overdue_count > 0) enthalten');
        $this->assert($summary->gateBottlenecks[0]['gate_key'] === 'gate_isb', 'Reporting: Überfälliger Prüfschritt muss in gateBottlenecks enthalten sein');
        $this->assert($summary->gateBottlenecks[0]['avg_net_days'] === 4.0, 'Reporting: avg_net_days muss korrekt berechnet werden');

        $detail = $reportingService->getBlueprintDetailReport(1, $filter);
        $this->assert($detail->blueprintId === 1, 'Detail-Report: blueprintId muss 1 sein');
        $this->assert($detail->blueprintName === 'Cloud SaaS Blueprint', 'Detail-Report: blueprintName falsch');
        $this->assert(!empty($detail->gateAnalysis), 'Detail-Report: gateAnalysis darf nicht leer sein');
        $foundDsb = false;
        foreach ($detail->gateAnalysis as $ga) {
            if ($ga['gate_key'] === 'gate_dsb') {
                $foundDsb = true;
                $this->assert($ga['total_evaluations'] === 1, 'Detail-Report: gate_dsb muss 1 Prüfung aufweisen');
                $this->assert($ga['avg_net_days'] === 3.0, 'Detail-Report: gate_dsb avg_net_days muss 3.0 Tage betragen');
            }
        }
        $this->assert($foundDsb, 'Detail-Report: gate_dsb aus Blueprint-Definition muss chronologisch enthalten sein');

        $csv = $reportingService->generateCsvExport($filter);
        $this->assert(str_contains($csv, 'Antragsnummer;Titel;Anwendung'), 'CSV Header fehlerhaft');
        $this->assert(str_contains($csv, '3-Jahres-TCO'), 'CSV Header muss 3-Jahres-TCO enthalten');
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }
}

// In-Memory Test Repositories und Mock PDO:

class MockProcurementSlaPdo extends PDO
{
    private bool $inTx = false;
    public ?InMemoryTestGateRepo $gateRepo = null;

    public function __construct() {}
    public function beginTransaction(): bool { $this->inTx = true; return true; }
    public function commit(): bool { $this->inTx = false; return true; }
    public function rollBack(): bool { $this->inTx = false; return true; }
    public function inTransaction(): bool { return $this->inTx; }
    public function lastInsertId(?string $name = null): string {
        return (string) ($this->gateRepo?->getLastSeq() ?? 99);
    }
    public function prepare(string $query, array $options = []): PDOStatement {
        $repo = $this->gateRepo;
        return new class($query, $repo) extends PDOStatement {
            private bool $fetchedTco = false;
            private int $gateRowIdx = 0;

            public function __construct(private string $q, private ?InMemoryTestGateRepo $gateRepo) {}
            public function execute(?array $params = null): bool {
                $this->fetchedTco = false;
                $this->gateRowIdx = 0;
                if ($this->gateRepo !== null && $params !== null && str_contains($this->q, 'INSERT INTO app_procurement_gate_instances')) {
                    $this->gateRepo->addFromParams($params);
                }
                return true;
            }
            public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
                if (str_contains($this->q, 'COUNT(*) AS total_count')) {
                    return [
                        'total_count' => 1,
                        'active_count' => 1,
                        'completed_count' => 0,
                        'breached_count' => 0,
                        'avg_wait_min' => 120.0,
                        'avg_target_days' => 15.0,
                    ];
                }
                if (str_contains($this->q, 'FROM app_procurement_gate_instances g') && str_contains($this->q, 'COUNT(g.id) AS total_evaluations')) {
                    $rows = [
                        [
                            'gate_key' => 'gate_isb',
                            'gate_title' => 'Informationssicherheit (ISB)',
                            'assignee_value' => 'agent',
                            'total_evaluations' => 3,
                            'overdue_count' => 2,
                            'avg_net_min' => 1920.0,
                        ],
                        [
                            'gate_key' => 'gate_dsb',
                            'gate_title' => 'Datenschutz',
                            'assignee_value' => 'revisor',
                            'total_evaluations' => 4,
                            'overdue_count' => 0,
                            'avg_net_min' => 480.0,
                        ],
                    ];
                    if (isset($rows[$this->gateRowIdx])) {
                        return $rows[$this->gateRowIdx++];
                    }
                    return false;
                }
                if (str_contains($this->q, 'FROM app_procurement_gate_instances g') && str_contains($this->q, 'g.stage_key')) {
                    $rows = [
                        [
                            'stage_key' => 'stage_1',
                            'stage_title' => 'Phase 1: Prüfung',
                            'stage_order' => 1,
                            'gate_key' => 'gate_dsb',
                            'gate_title' => 'Datenschutzprüfung (DSB)',
                            'gate_order' => 1,
                            'status' => 'approved',
                            'target_duration_days' => 5,
                            'sla_target_minutes' => 2400,
                            'sla_due_at' => '2026-03-10 17:00:00',
                            'net_processing_minutes' => 1440,
                            'sla_pause_minutes' => 0,
                            'activated_at' => '2026-03-02 09:00:00',
                            'decided_at' => '2026-03-05 09:00:00',
                            'created_at' => '2026-03-02 09:00:00',
                            'is_adhoc' => 0,
                        ],
                    ];
                    if (isset($rows[$this->gateRowIdx])) {
                        return $rows[$this->gateRowIdx++];
                    }
                    return false;
                }
                if (str_contains($this->q, 'r.deployment_model') && !$this->fetchedTco) {
                    $this->fetchedTco = true;
                    return [
                        'id' => 1,
                        'blueprint_id' => 1,
                        'request_number' => 'APP-2026-0001',
                        'title' => 'Test App',
                        'application_name' => 'Slack',
                        'vendor_name' => 'Salesforce',
                        'deployment_model' => 'cloud_saas',
                        'service_center_name' => 'IT Services',
                        'status' => 'completed',
                        'sla_target_days' => 14,
                        'sla_due_at' => '2026-11-10 12:00:00',
                        'total_applicant_wait_minutes' => 0,
                        'total_sla_pause_minutes' => 0,
                        'submitted_at' => '2026-10-01 10:00:00',
                        'completed_at' => '2026-11-12 12:00:00',
                        'created_at' => '2026-10-01 10:00:00',
                        'estimated_one_time_cost' => 1000.0,
                        'estimated_annual_cost' => 2000.0,
                    ];
                }
                return false;
            }
            public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
                if (str_contains($this->q, "SELECT id FROM app_procurement_requests")) {
                    return [10];
                }
                if (str_contains($this->q, "SELECT \n                b.id AS blueprint_id")) {
                    return [
                        [
                            'blueprint_id' => 1,
                            'blueprint_name' => 'Cloud SaaS',
                            'total' => 1,
                            'breached' => 0,
                            'avg_target_days' => 20.0,
                        ]
                    ];
                }
                if (str_contains($this->q, "SELECT \n                g.gate_key")) {
                    return [
                        [
                            'gate_key' => 'gate_dsb',
                            'gate_title' => 'Datenschutz',
                            'assignee_value' => 'revisor',
                            'total_evaluations' => 1,
                            'overdue_count' => 0,
                            'avg_net_min' => 480.0,
                        ]
                    ];
                }
                return [];
            }
        };
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        return $this->prepare($query);
    }
    public function exec(string $statement): int|false { return 1; }
}

class InMemoryTestBlueprintRepo extends AppProcurementBlueprintRepository
{
    /** @var array<int, AppProcurementBlueprint> */
    public array $blueprints = [];
    private int $seq = 10;

    public function __construct(PDO $pdo) { parent::__construct($pdo); }
    public function findById(int $id): ?AppProcurementBlueprint { return $this->blueprints[$id] ?? null; }
    public function findBySlug(string $slug): ?AppProcurementBlueprint {
        foreach ($this->blueprints as $b) {
            if ($b->slug === $slug) return $b;
        }
        return null;
    }
    public function findAll(bool $onlyActive = false): array { return array_values($this->blueprints); }
    public function insert(SaveProcurementBlueprintDto $dto, ?int $createdByUserId, string $nowStr): int {
        $this->seq++;
        $utc = new DateTimeZone('UTC');
        $bp = new AppProcurementBlueprint(
            id: $this->seq,
            name: $dto->name,
            slug: $dto->slug,
            description: $dto->description,
            icon: $dto->icon,
            intakeFormSchema: $dto->intakeFormSchema,
            stagesDefinition: $dto->stagesDefinition,
            pdfConfig: $dto->pdfConfig,
            defaultServiceCenterId: $dto->defaultServiceCenterId,
            isActive: $dto->isActive,
            createdByUserId: $createdByUserId,
            createdAt: new DateTimeImmutable($nowStr, $utc),
            updatedAt: new DateTimeImmutable($nowStr, $utc),
            targetCompletionDays: $dto->targetCompletionDays,
            slaProfileId: $dto->slaProfileId,
            escalationConfig: $dto->escalationConfig,
        );
        $this->blueprints[$this->seq] = $bp;
        return $this->seq;
    }
}

class InMemoryTestProcurementRepo extends AppProcurementRepository
{
    /** @var array<int, AppProcurementRequest> */
    public array $requests = [];
    private int $seq = 20;

    public function __construct(PDO $pdo) { parent::__construct($pdo); }
    public function findById(int $id): ?AppProcurementRequest { return $this->requests[$id] ?? null; }
    public function countForDatePrefix(string $datePrefix): int { return count($this->requests); }
    public function findAll(?ProcurementStatus $status = null, ?string $search = null, ?int $requesterUserId = null, ?array $pendingForUser = null): array { return array_values($this->requests); }
    public function insert(array $data): int {
        $this->seq++;
        $utc = new DateTimeZone('UTC');
        $req = new AppProcurementRequest(
            id: $this->seq,
            requestNumber: $data[':request_number'],
            blueprintId: (int) $data[':blueprint_id'],
            title: $data[':title'],
            applicationName: $data[':application_name'],
            vendorName: $data[':vendor_name'],
            targetVersion: $data[':target_version'] ?? null,
            deploymentModel: ApplicationDeploymentModel::tryFrom($data[':deployment_model']) ?? ApplicationDeploymentModel::SAAS,
            status: ProcurementStatus::tryFrom($data[':status']) ?? ProcurementStatus::DRAFT,
            currentStageKey: $data[':current_stage_key'] ?? null,
            requesterUserId: (int) $data[':requester_user_id'],
            businessOwnerUserId: null,
            technicalOwnerUserId: null,
            serviceCenterId: (int) ($data[':service_center_id'] ?? 1),
            costCenter: null,
            estimatedUsersCount: null,
            estimatedOneTimeCost: null,
            estimatedAnnualCost: null,
            currency: 'EUR',
            intakeData: [],
            blueprintSnapshot: [],
            finalDecisionSummary: null,
            compiledConditionsText: null,
            linkedCmdbCiId: null,
            linkedContractId: null,
            linkedLicenseId: null,
            linkedChangeTicketId: null,
            finalPdfStoragePath: null,
            finalPdfSha256: null,
            submittedAt: new DateTimeImmutable('now', $utc),
            completedAt: null,
            createdAt: new DateTimeImmutable('now', $utc),
            updatedAt: new DateTimeImmutable('now', $utc),
            slaProfileId: 1,
            slaTargetDays: 20,
            slaDueAt: (new DateTimeImmutable('now', $utc))->modify('+20 days'),
        );
        $this->requests[$this->seq] = $req;
        return $this->seq;
    }
    public function pauseSla(int $id, string $pausedAt, string $updatedAt): void {
        if (isset($this->requests[$id])) {
            $r = $this->requests[$id];
            $this->requests[$id] = new AppProcurementRequest(
                id: $r->id, requestNumber: $r->requestNumber, blueprintId: $r->blueprintId, title: $r->title,
                applicationName: $r->applicationName, vendorName: $r->vendorName, targetVersion: $r->targetVersion,
                deploymentModel: $r->deploymentModel, status: $r->status, currentStageKey: $r->currentStageKey,
                requesterUserId: $r->requesterUserId, businessOwnerUserId: $r->businessOwnerUserId, technicalOwnerUserId: $r->technicalOwnerUserId,
                serviceCenterId: $r->serviceCenterId, costCenter: $r->costCenter, estimatedUsersCount: $r->estimatedUsersCount,
                estimatedOneTimeCost: $r->estimatedOneTimeCost, estimatedAnnualCost: $r->estimatedAnnualCost, currency: $r->currency,
                intakeData: $r->intakeData, blueprintSnapshot: $r->blueprintSnapshot, finalDecisionSummary: $r->finalDecisionSummary,
                compiledConditionsText: $r->compiledConditionsText, linkedCmdbCiId: $r->linkedCmdbCiId, linkedContractId: $r->linkedContractId,
                linkedLicenseId: $r->linkedLicenseId, linkedChangeTicketId: $r->linkedChangeTicketId, finalPdfStoragePath: $r->finalPdfStoragePath,
                finalPdfSha256: $r->finalPdfSha256, submittedAt: $r->submittedAt, completedAt: $r->completedAt, createdAt: $r->createdAt,
                updatedAt: new DateTimeImmutable($updatedAt, new DateTimeZone('UTC')), slaProfileId: $r->slaProfileId,
                slaPausedAt: new DateTimeImmutable($pausedAt, new DateTimeZone('UTC')), totalSlaPauseMinutes: $r->totalSlaPauseMinutes,
                slaTargetDays: $r->slaTargetDays, slaDueAt: $r->slaDueAt, totalApplicantWaitMinutes: $r->totalApplicantWaitMinutes
            );
        }
    }
    public function resumeSla(int $id, int $addedMinutes, string $updatedAt): void {
        if (isset($this->requests[$id])) {
            $r = $this->requests[$id];
            $this->requests[$id] = new AppProcurementRequest(
                id: $r->id, requestNumber: $r->requestNumber, blueprintId: $r->blueprintId, title: $r->title,
                applicationName: $r->applicationName, vendorName: $r->vendorName, targetVersion: $r->targetVersion,
                deploymentModel: $r->deploymentModel, status: $r->status, currentStageKey: $r->currentStageKey,
                requesterUserId: $r->requesterUserId, businessOwnerUserId: $r->businessOwnerUserId, technicalOwnerUserId: $r->technicalOwnerUserId,
                serviceCenterId: $r->serviceCenterId, costCenter: $r->costCenter, estimatedUsersCount: $r->estimatedUsersCount,
                estimatedOneTimeCost: $r->estimatedOneTimeCost, estimatedAnnualCost: $r->estimatedAnnualCost, currency: $r->currency,
                intakeData: $r->intakeData, blueprintSnapshot: $r->blueprintSnapshot, finalDecisionSummary: $r->finalDecisionSummary,
                compiledConditionsText: $r->compiledConditionsText, linkedCmdbCiId: $r->linkedCmdbCiId, linkedContractId: $r->linkedContractId,
                linkedLicenseId: $r->linkedLicenseId, linkedChangeTicketId: $r->linkedChangeTicketId, finalPdfStoragePath: $r->finalPdfStoragePath,
                finalPdfSha256: $r->finalPdfSha256, submittedAt: $r->submittedAt, completedAt: $r->completedAt, createdAt: $r->createdAt,
                updatedAt: new DateTimeImmutable($updatedAt, new DateTimeZone('UTC')), slaProfileId: $r->slaProfileId,
                slaPausedAt: null, totalSlaPauseMinutes: $r->totalSlaPauseMinutes + $addedMinutes,
                slaTargetDays: $r->slaTargetDays, slaDueAt: $r->slaDueAt, totalApplicantWaitMinutes: $r->totalApplicantWaitMinutes + $addedMinutes
            );
        }
    }
}

class InMemoryTestGateRepo extends AppProcurementGateRepository
{
    /** @var array<int, AppProcurementGateInstance> */
    public array $gates = [];
    /** @var array<int, AppProcurementClarification> */
    public array $clarifications = [];
    private int $seq = 50;

    public function __construct(PDO $pdo) { parent::__construct($pdo); }
    public function getLastSeq(): int { return $this->seq; }
    public function addFromParams(array $p): int {
        $this->seq++;
        $utc = new DateTimeZone('UTC');
        $targetMin = isset($p[':sla_target_minutes']) ? (int) $p[':sla_target_minutes'] : null;
        $targetDays = $targetMin ? (int) ceil($targetMin / (8 * 60)) : null;

        $g = new AppProcurementGateInstance(
            id: $this->seq,
            procurementId: (int) $p[':procurement_id'],
            stageKey: (string) $p[':stage_key'],
            stageTitle: (string) $p[':stage_title'],
            stageOrder: (int) $p[':stage_order'],
            gateKey: (string) $p[':gate_key'],
            gateTitle: (string) $p[':gate_title'],
            gateOrder: (int) $p[':gate_order'],
            dependsOnGateKeys: isset($p[':depends_on_gate_keys_json']) ? json_decode((string) $p[':depends_on_gate_keys_json'], true) : [],
            assigneeType: (string) $p[':assignee_type'],
            assigneeValue: (string) $p[':assignee_value'],
            status: ProcurementGateStatus::tryFrom((string) $p[':status']) ?? ProcurementGateStatus::PENDING,
            formSchema: [],
            formData: [],
            conditionsText: null,
            decisionComment: null,
            aiAssisted: false,
            aiSourceAttachmentIds: [],
            decidedByUserId: null,
            onBehalfOfUserId: null,
            activatedAt: !empty($p[':activated_at']) ? new DateTimeImmutable((string) $p[':activated_at'], $utc) : null,
            decidedAt: null,
            createdAt: new DateTimeImmutable('now', $utc),
            updatedAt: new DateTimeImmutable('now', $utc),
            targetDurationDays: $targetDays,
            slaTargetMinutes: $targetMin,
        );
        $this->gates[$this->seq] = $g;
        return $this->seq;
    }
    public function findById(int $id): ?AppProcurementGateInstance { return $this->gates[$id] ?? null; }
    public function findByProcurementId(int $procurementId): array {
        $res = [];
        foreach ($this->gates as $g) {
            if ($g->procurementId === $procurementId) $res[] = $g;
        }
        return $res;
    }
    public function findByKey(int $procurementId, string $gateKey): ?AppProcurementGateInstance {
        foreach ($this->gates as $g) {
            if ($g->procurementId === $procurementId && $g->gateKey === $gateKey) return $g;
        }
        return null;
    }
    public function updateStatus(int $id, ProcurementGateStatus $status, ?string $decidedAt, string $updatedAt): void {
        if (isset($this->gates[$id])) {
            $g = $this->gates[$id];
            $utc = new DateTimeZone('UTC');
            $this->gates[$id] = new AppProcurementGateInstance(
                id: $g->id, procurementId: $g->procurementId, stageKey: $g->stageKey, stageTitle: $g->stageTitle,
                stageOrder: $g->stageOrder, gateKey: $g->gateKey, gateTitle: $g->gateTitle, gateOrder: $g->gateOrder,
                dependsOnGateKeys: $g->dependsOnGateKeys, assigneeType: $g->assigneeType, assigneeValue: $g->assigneeValue,
                status: $status, formSchema: $g->formSchema, formData: $g->formData, conditionsText: $g->conditionsText,
                decisionComment: $g->decisionComment, aiAssisted: $g->aiAssisted, aiSourceAttachmentIds: $g->aiSourceAttachmentIds,
                decidedByUserId: $g->decidedByUserId, onBehalfOfUserId: $g->onBehalfOfUserId, activatedAt: $g->activatedAt,
                decidedAt: $decidedAt !== null ? new DateTimeImmutable($decidedAt, $utc) : $g->decidedAt, createdAt: $g->createdAt,
                updatedAt: new DateTimeImmutable($updatedAt, $utc), requiredApprovalsCount: $g->requiredApprovalsCount,
                approvalsReceivedCount: $g->approvalsReceivedCount, slaTargetMinutes: $g->slaTargetMinutes, slaDueAt: $g->slaDueAt,
                targetDurationDays: $g->targetDurationDays, netProcessingMinutes: $g->netProcessingMinutes, slaPauseMinutes: $g->slaPauseMinutes
            );
        }
    }
    public function insertClarification(int $procurementId, int $gateInstanceId, int $requestedByUserId, ?int $targetUserId, string $question, ?string $dueAt, string $createdAt): int {
        $id = count($this->clarifications) + 1;
        $utc = new DateTimeZone('UTC');
        $this->clarifications[$id] = new AppProcurementClarification(
            id: $id, procurementId: $procurementId, gateInstanceId: $gateInstanceId, requestedByUserId: $requestedByUserId,
            targetUserId: $targetUserId, question: $question, dueAt: null, status: 'open', answer: null, answeredByUserId: null,
            answeredAt: null, slaPauseMinutes: 0, createdAt: new DateTimeImmutable($createdAt, $utc), updatedAt: new DateTimeImmutable($createdAt, $utc)
        );
        return $id;
    }
    public function findClarificationById(int $id): ?AppProcurementClarification { return $this->clarifications[$id] ?? null; }
    public function findClarificationsByProcurementId(int $procurementId): array { return array_values($this->clarifications); }
    public function answerClarification(int $id, int $answeredByUserId, string $answer, int $slaPauseMinutes, string $answeredAt): void {
        if (isset($this->clarifications[$id])) {
            $c = $this->clarifications[$id];
            $utc = new DateTimeZone('UTC');
            $this->clarifications[$id] = new AppProcurementClarification(
                id: $c->id, procurementId: $c->procurementId, gateInstanceId: $c->gateInstanceId, requestedByUserId: $c->requestedByUserId,
                targetUserId: $c->targetUserId, question: $c->question, dueAt: null, status: 'answered', answer: $answer,
                answeredByUserId: $answeredByUserId, answeredAt: new DateTimeImmutable($answeredAt, $utc), slaPauseMinutes: $slaPauseMinutes,
                createdAt: $c->createdAt, updatedAt: new DateTimeImmutable($answeredAt, $utc)
            );
        }
    }
}

class InMemoryTestSlaRepo extends AppProcurementSlaRepository
{
    /** @var array<int, AppProcurementSlaPause> */
    public array $pauses = [];
    private int $seq = 0;

    public function __construct(PDO $pdo) { parent::__construct($pdo); }
    public function insertPause(int $procurementId, ?int $gateInstanceId, string $pauseReason, ?int $clarificationId, DateTimeImmutable $startedAt): int {
        $this->seq++;
        $this->pauses[$this->seq] = new AppProcurementSlaPause(
            id: $this->seq, procurementId: $procurementId, gateInstanceId: $gateInstanceId, pauseReason: $pauseReason,
            clarificationId: $clarificationId, startedAt: $startedAt, endedAt: null, netPausedMinutes: 0,
            createdAt: $startedAt, updatedAt: $startedAt
        );
        return $this->seq;
    }
    public function closePause(int $pauseId, DateTimeImmutable $endedAt, int $netPausedMinutes): void {
        if (isset($this->pauses[$pauseId])) {
            $p = $this->pauses[$pauseId];
            $this->pauses[$pauseId] = new AppProcurementSlaPause(
                id: $p->id, procurementId: $p->procurementId, gateInstanceId: $p->gateInstanceId, pauseReason: $p->pauseReason,
                clarificationId: $p->clarificationId, startedAt: $p->startedAt, endedAt: $endedAt, netPausedMinutes: $netPausedMinutes,
                createdAt: $p->createdAt, updatedAt: $endedAt
            );
        }
    }
    public function findOpenPauseByGateId(int $gateInstanceId): ?AppProcurementSlaPause {
        foreach ($this->pauses as $p) {
            if ($p->gateInstanceId === $gateInstanceId && $p->endedAt === null) return $p;
        }
        return null;
    }
    public function findOpenClarificationPause(int $clarificationId): ?AppProcurementSlaPause {
        foreach ($this->pauses as $p) {
            if ($p->clarificationId === $clarificationId && $p->endedAt === null) return $p;
        }
        return null;
    }
    public function updateGateSlaData(int $gateId, int $netMinutes, int $pauseMinutes, ?DateTimeImmutable $slaDueAt = null, ?int $escalationLevel = null, ?DateTimeImmutable $lastEscalatedAt = null): void {}
    public function updateRequestSlaData(int $requestId, ?DateTimeImmutable $slaDueAt, int $applicantWaitMinutes, ?int $escalationLevel = null, ?DateTimeImmutable $lastEscalatedAt = null): void {}
}

class InMemoryCoreSlaRepo extends SlaRepository
{
    /** @var list<EnqueueMailDto> */
    public array $enqueuedMails = [];
    public function __construct(PDO $pdo) { parent::__construct($pdo); }
    public function findProfileById(int $id): ?SlaProfile {
        $utc = new DateTimeZone('UTC');
        return new SlaProfile(
            id: 1, slug: 'standard', name: 'Standard Office', priority: \App\Enums\Priority::P3_MEDIUM,
            responseTimeMinutes: 240, resolutionTimeMinutes: 2400, warningThresholdPercent: 80,
            timezone: 'Europe/Berlin', calendarCode: 'DE-BUND', is24x7: false, businessDays: [1,2,3,4,5],
            workStartTime: '08:00:00', workEndTime: '17:00:00', isActive: true,
            createdAt: new DateTimeImmutable('now', $utc), updatedAt: new DateTimeImmutable('now', $utc)
        );
    }
    public function findHolidaysByCalendar(string $calendarCode = 'DE-BUND'): array { return []; }
    public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $nowUtc): int {
        $this->enqueuedMails[] = $dto;
        return count($this->enqueuedMails);
    }
}
