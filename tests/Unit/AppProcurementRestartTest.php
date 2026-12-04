<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\DTOs\Procurement\CreateProcurementRequestDto;
use App\DTOs\Procurement\RestartProcurementFromRejectedDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\ProcurementDocumentCategory;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Exceptions\ValidationException;
use App\Models\AppProcurementAttachment;
use App\Models\AppProcurementBlueprint;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementGateVote;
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
 * Unit-Test für F-049: Anwendungsbeschaffung Neuantrag aus abgelehntem Vorgang mit Intake-Übernahme.
 */
class AppProcurementRestartTest
{
    private MockRestartPdo $pdo;
    private InMemoryRestartProcurementRepo $procurementRepo;
    private InMemoryRestartGateRepo $gateRepo;
    private InMemoryRestartBlueprintRepo $blueprintRepo;
    private InMemoryRestartAuditRepo $auditRepo;
    private AppProcurementService $service;
    private ClockInterface $clock;
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->setUp();
        $this->testRestartDtoAndModelProperties();

        $this->setUp();
        $this->testRestartValidationFailsOnNonRejected();

        $this->setUp();
        $this->testRestartSuccessWithIntakeAndAttachmentDuplication();

        $this->setUp();
        $this->testRejectionDetailsExtraction();

        echo "✅ [OK] AppProcurementRestartTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function setUp(): void
    {
        $this->pdo             = new MockRestartPdo();
        $this->procurementRepo = new InMemoryRestartProcurementRepo($this->pdo);
        $this->gateRepo        = new InMemoryRestartGateRepo($this->pdo);
        $this->blueprintRepo   = new InMemoryRestartBlueprintRepo($this->pdo);
        $this->auditRepo       = new InMemoryRestartAuditRepo($this->pdo);
        $this->clock           = new SystemClock();

        $this->service = new AppProcurementService(
            pdo:                   $this->pdo,
            procurementRepository: $this->procurementRepo,
            gateRepository:        $this->gateRepo,
            blueprintRepository:   $this->blueprintRepo,
            auditLogRepository:    $this->auditRepo,
            extractorService:      new ProcurementDocumentExtractorService(),
            pdfService:            new AppProcurementPdfService($this->clock),
            testService:           null,
            clock:                 $this->clock
        );

        // Blueprint anlegen
        $this->blueprintRepo->blueprints[1] = new AppProcurementBlueprint(
            id:                       1,
            name:                     'Standard SaaS Onboarding',
            slug:                     'saas-standard',
            description:              'Standard Workflow für Cloud- und SaaS-Lösungen',
            icon:                     'cloud',
            defaultServiceCenterId:   1,
            isActive:                 true,
            createdByUserId:          1,
            intakeFormSchema:         [
                ['key' => 'hosting_region', 'label' => 'Hosting Region', 'type' => 'text', 'required' => true],
                ['key' => 'data_types', 'label' => 'Verarbeitete Daten', 'type' => 'textarea', 'required' => false],
            ],
            governanceFormSchema:     [],
            stagesDefinition:         [
                [
                    'stage_key'   => 'stage_1_fachpruefung',
                    'stage_title' => 'Fachprüfung',
                    'stage_order' => 1,
                    'gates'       => [
                        [
                            'gate_key'             => 'gate_isb',
                            'gate_title'           => 'Informationssicherheit',
                            'gate_order'           => 1,
                            'assignee_type'        => 'role',
                            'assignee_value'       => 'isb',
                            'depends_on_gate_keys' => [],
                            'form_schema'          => [],
                        ],
                    ],
                ],
            ],
            pdfConfig:                [],
            createdAt:                new DateTimeImmutable('2026-01-01 10:00:00', new DateTimeZone('UTC')),
            updatedAt:                new DateTimeImmutable('2026-01-01 10:00:00', new DateTimeZone('UTC')),
            defaultCiType:            'cloud_service',
            notificationRecipients:   []
        );
    }

    public function testRestartDtoAndModelProperties(): void
    {
        $dto = new RestartProcurementFromRejectedDto(
            sourceProcurementId: 42,
            actorUserId:         10
        );
        $this->assert($dto->sourceProcurementId === 42, 'SourceProcurementId stimmt');
        $this->assert($dto->actorUserId === 10, 'ActorUserId stimmt');

        $utc = new DateTimeZone('UTC');
        $req = new AppProcurementRequest(
            id:                    100,
            requestNumber:         'REQ#2026-11-09-001',
            blueprintId:           1,
            title:                 'Beschaffung Slack',
            applicationName:       'Slack',
            vendorName:            'Salesforce',
            targetVersion:         'Enterprise Grid',
            deploymentModel:       ApplicationDeploymentModel::SAAS,
            status:                ProcurementStatus::REJECTED,
            currentStageKey:       'stage_1_fachpruefung',
            requesterUserId:       5,
            businessOwnerUserId:   10,
            technicalOwnerUserId:  11,
            serviceCenterId:       1,
            costCenter:            'CC-IT-01',
            estimatedUsersCount:   50,
            estimatedOneTimeCost:  1000.0,
            estimatedAnnualCost:   5000.0,
            currency:              'EUR',
            intakeData:            ['hosting_region' => 'EU-Frankfurt'],
            blueprintSnapshot:     [],
            finalDecisionSummary:  null,
            compiledConditionsText:null,
            linkedCmdbCiId:        null,
            linkedContractId:      null,
            linkedLicenseId:       null,
            linkedChangeTicketId:  null,
            finalPdfStoragePath:   null,
            finalPdfSha256:        null,
            submittedAt:           new DateTimeImmutable('2026-11-01 10:00:00', $utc),
            completedAt:           new DateTimeImmutable('2026-11-02 12:00:00', $utc),
            createdAt:             new DateTimeImmutable('2026-11-01 10:00:00', $utc),
            updatedAt:             new DateTimeImmutable('2026-11-02 12:00:00', $utc),
            replacesProcurementId: 42,
            replacesRequestNumber: 'REQ#2026-10-20-009'
        );

        $this->assert($req->replacesProcurementId === 42, 'replacesProcurementId korrekt gemappt');
        $this->assert($req->replacesRequestNumber === 'REQ#2026-10-20-009', 'replacesRequestNumber korrekt');
    }

    public function testRestartValidationFailsOnNonRejected(): void
    {
        $utc = new DateTimeZone('UTC');
        // Vorgang im Status IN_REVIEW (nicht abgelehnt)
        $this->procurementRepo->requests[10] = new AppProcurementRequest(
            id:                    10,
            requestNumber:         'REQ#2026-11-09-010',
            blueprintId:           1,
            title:                 'Beschaffung Tool X',
            applicationName:       'Tool X',
            vendorName:            'Vendor X',
            targetVersion:         '1.0',
            deploymentModel:       ApplicationDeploymentModel::SAAS,
            status:                ProcurementStatus::IN_REVIEW,
            currentStageKey:       'stage_1_fachpruefung',
            requesterUserId:       5,
            businessOwnerUserId:   null,
            technicalOwnerUserId:  null,
            serviceCenterId:       1,
            costCenter:            null,
            estimatedUsersCount:   null,
            estimatedOneTimeCost:  null,
            estimatedAnnualCost:   null,
            currency:              'EUR',
            intakeData:            [],
            blueprintSnapshot:     [],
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
            updatedAt:             new DateTimeImmutable('now', $utc),
        );

        $caught = false;
        try {
            $this->service->restartFromRejected(new RestartProcurementFromRejectedDto(
                sourceProcurementId: 10,
                actorUserId:         5
            ));
        } catch (ValidationException $e) {
            $caught = true;
            $this->assert(str_contains($e->getMessage(), 'Nur abgelehnte Beschaffungsanträge'), 'Validation error text');
        }
        $this->assert($caught, 'ValidationException wurde geworfen bei nicht-abgelehntem Vorgang');
    }

    public function testRestartSuccessWithIntakeAndAttachmentDuplication(): void
    {
        $utc = new DateTimeZone('UTC');
        $sourceId = 20;

        // Abgelehnter Vorgang
        $this->procurementRepo->requests[$sourceId] = new AppProcurementRequest(
            id:                    $sourceId,
            requestNumber:         'REQ#2026-11-01-020',
            blueprintId:           1,
            title:                 'Einführung / Beschaffung: CloudCRM (CRM Solutions)',
            applicationName:       'CloudCRM',
            vendorName:            'CRM Solutions',
            targetVersion:         'v2026.4',
            deploymentModel:       ApplicationDeploymentModel::SAAS,
            status:                ProcurementStatus::REJECTED,
            currentStageKey:       'stage_1_fachpruefung',
            requesterUserId:       7,
            businessOwnerUserId:   12,
            technicalOwnerUserId:  14,
            serviceCenterId:       1,
            costCenter:            'CC-SALES',
            estimatedUsersCount:   120,
            estimatedOneTimeCost:  2500.0,
            estimatedAnnualCost:   12000.0,
            currency:              'EUR',
            intakeData:            [
                'hosting_region' => 'Frankfurt (AWS)',
                'data_types'     => 'Kundendaten, Kontaktdaten',
            ],
            blueprintSnapshot:     [],
            finalDecisionSummary:  null,
            compiledConditionsText:null,
            linkedCmdbCiId:        null,
            linkedContractId:      null,
            linkedLicenseId:       null,
            linkedChangeTicketId:  null,
            finalPdfStoragePath:   null,
            finalPdfSha256:        null,
            submittedAt:           new DateTimeImmutable('2026-11-01 09:00:00', $utc),
            completedAt:           new DateTimeImmutable('2026-11-03 14:00:00', $utc),
            createdAt:             new DateTimeImmutable('2026-11-01 09:00:00', $utc),
            updatedAt:             new DateTimeImmutable('2026-11-03 14:00:00', $utc),
            targetCiType:          'cloud_service'
        );

        // Dateianhänge des Quell-Vorgangs:
        // 1. Allgemeiner Intake-Anhang (ohne gateInstanceId) -> MUSS kopiert werden
        $this->procurementRepo->attachments[101] = new AppProcurementAttachment(
            id:               101,
            procurementId:    $sourceId,
            gateInstanceId:   null,
            uploadedByUserId: 7,
            documentCategory: ProcurementDocumentCategory::GENERAL,
            originalFilename: 'anforderungskatalog.pdf',
            storagePath:      'storage/attachments/procurement/101_hash.pdf',
            mimeType:         'application/pdf',
            fileSizeBytes:    102400,
            sha256Hash:       'abcdef1234567890abcdef1234567890abcdef1234567890abcdef1234567890',
            extractedText:    'Anforderungskatalog CRM',
            extractionStatus: 'success',
            createdAt:        new DateTimeImmutable('2026-11-01 09:05:00', $utc)
        );

        // 2. Gate-spezifischer Anhang (z. B. ISB-Prüfbericht) -> DARF NICHT in neuen Entwurf kopiert werden
        $this->procurementRepo->attachments[102] = new AppProcurementAttachment(
            id:               102,
            procurementId:    $sourceId,
            gateInstanceId:   55, // Bindung an Gate!
            uploadedByUserId: 99,
            documentCategory: ProcurementDocumentCategory::TOMS_SECURITY,
            originalFilename: 'isb_audit_bericht.pdf',
            storagePath:      'storage/attachments/procurement/102_hash.pdf',
            mimeType:         'application/pdf',
            fileSizeBytes:    204800,
            sha256Hash:       '9999991234567890abcdef1234567890abcdef1234567890abcdef1234567890',
            extractedText:    'ISB Prüfung fehlgeschlagen',
            extractionStatus: 'success',
            createdAt:        new DateTimeImmutable('2026-11-02 11:00:00', $utc)
        );

        // Ausführung: Neustart aus abgelehntem Vorgang
        $newDraft = $this->service->restartFromRejected(new RestartProcurementFromRejectedDto(
            sourceProcurementId: $sourceId,
            actorUserId:         7
        ), '127.0.0.1', 'PHPUnitTest');

        // Prüfungen neuer Entwurf:
        $this->assert($newDraft->status === ProcurementStatus::DRAFT, 'Neuer Vorgang ist im Status DRAFT');
        $this->assert($newDraft->replacesProcurementId === $sourceId, 'replacesProcurementId zeigt auf Quell-Vorgang');
        $this->assert($newDraft->requesterUserId === 7, 'Antragsteller bleibt ursprünglicher Requester (7)');
        $this->assert($newDraft->applicationName === 'CloudCRM', 'Anwendungsname übernommen');
        $this->assert($newDraft->vendorName === 'CRM Solutions', 'Hersteller übernommen');
        $this->assert($newDraft->targetVersion === 'v2026.4', 'Zielversion übernommen');
        $this->assert($newDraft->deploymentModel === ApplicationDeploymentModel::SAAS, 'Deployment-Modell übernommen');
        $this->assert($newDraft->targetCiType === 'cloud_service', 'TargetCiType übernommen');
        $this->assert($newDraft->businessOwnerUserId === 12, 'Business Owner übernommen');
        $this->assert($newDraft->technicalOwnerUserId === 14, 'Technical Owner übernommen');
        $this->assert($newDraft->costCenter === 'CC-SALES', 'Kostenstelle übernommen');
        $this->assert($newDraft->estimatedUsersCount === 120, 'Nutzerzahl übernommen');
        $this->assert($newDraft->estimatedAnnualCost === 12000.0, 'Jährliche Kosten übernommen');
        $this->assert($newDraft->intakeData['hosting_region'] === 'Frankfurt (AWS)', 'Intake-Daten hosting_region übernommen');
        $this->assert($newDraft->intakeData['data_types'] === 'Kundendaten, Kontaktdaten', 'Intake-Daten data_types übernommen');

        // Anhänge prüfen
        $newAttachments = $this->procurementRepo->findAttachmentsByProcurementId($newDraft->id);
        $this->assert(count($newAttachments) === 1, 'Exakt 1 Anhang für neuen Entwurf übernommen');
        $copiedAtt = $newAttachments[0];
        $this->assert($copiedAtt->procurementId === $newDraft->id, 'Anhang gehört zum neuen Entwurf');
        $this->assert($copiedAtt->gateInstanceId === null, 'Anhang hat keine Gate-Bindung');
        $this->assert($copiedAtt->originalFilename === 'anforderungskatalog.pdf', 'Dateiname korrekt');
        $this->assert($copiedAtt->storagePath === 'storage/attachments/procurement/101_hash.pdf', 'Gleicher StoragePath referenziert');
        $this->assert($copiedAtt->sha256Hash === 'abcdef1234567890abcdef1234567890abcdef1234567890abcdef1234567890', 'SHA-256 Hash identisch');

        // Audit-Logs prüfen
        $sourceAudit = $this->auditRepo->findByEntity('app_procurement_request', $sourceId);
        $this->assert(count($sourceAudit) >= 1, 'Mindestens 1 Audit-Eintrag auf Quell-Vorgang');
        $lastSourceAudit = end($sourceAudit);
        $this->assert($lastSourceAudit->action === 'procurement.restarted_as_successor', 'Audit-Action procurement.restarted_as_successor auf Quelle');
        $this->assert($lastSourceAudit->newValues['successor_procurement_id'] === $newDraft->id, 'Nachfolger-ID im Audit');

        $newAudit = $this->auditRepo->findByEntity('app_procurement_request', $newDraft->id);
        $this->assert(count($newAudit) >= 1, 'Mindestens 1 Audit-Eintrag auf neuem Entwurf');
        $replacesAudit = null;
        foreach ($newAudit as $entry) {
            if ($entry->action === 'procurement.created_from_rejected') {
                $replacesAudit = $entry;
                break;
            }
        }
        $this->assert($replacesAudit !== null, 'Audit-Action procurement.created_from_rejected auf neuem Entwurf');
        $this->assert($replacesAudit->newValues['replaces_procurement_id'] === $sourceId, 'Vorantrags-ID im Audit');

        // Nachfolger-Abfrage prüfen
        $successors = $this->service->getSuccessorsForRequest($sourceId);
        $this->assert(count($successors) === 1, '1 Nachfolger über getSuccessorsForRequest gefunden');
        $this->assert($successors[0]->id === $newDraft->id, 'Nachfolger-Objekt stimmt überein');
    }

    public function testRejectionDetailsExtraction(): void
    {
        $utc = new DateTimeZone('UTC');
        $procId = 30;

        // Gate anlegen mit Status REJECTED und Begründung
        $gateId = 77;
        $this->gateRepo->gates[$gateId] = new AppProcurementGateInstance(
            id:                     $gateId,
            procurementId:          $procId,
            stageKey:               'stage_1_fachpruefung',
            stageTitle:             'Fachprüfung',
            stageOrder:             1,
            gateKey:                'gate_isb',
            gateTitle:              'Informationssicherheit (ISB)',
            gateOrder:              1,
            dependsOnGateKeys:      [],
            assigneeType:           'role',
            assigneeValue:          'isb',
            status:                 ProcurementGateStatus::REJECTED,
            formSchema:             [],
            formData:               [],
            conditionsText:         null,
            decisionComment:        'Keine hinreichende Auftragsverarbeitungsvereinbarung (AVV) und unklare Datenspeicherung in Drittstaaten.',
            aiAssisted:             false,
            aiSourceAttachmentIds:  [],
            decidedByUserId:        99,
            onBehalfOfUserId:       null,
            activatedAt:            new DateTimeImmutable('2026-11-01 10:00:00', $utc),
            decidedAt:              new DateTimeImmutable('2026-11-02 15:30:00', $utc),
            createdAt:              new DateTimeImmutable('2026-11-01 10:00:00', $utc),
            updatedAt:              new DateTimeImmutable('2026-11-02 15:30:00', $utc),
            decidedByName:          'Max Mustermann (ISB)'
        );

        $details = $this->service->getRejectionDetails($procId);
        $this->assert($details !== null, 'RejectionDetails wurden gefunden');
        $this->assert($details['gate_key'] === 'gate_isb', 'Gate-Key stimmt');
        $this->assert($details['gate_title'] === 'Informationssicherheit (ISB)', 'Gate-Titel stimmt');
        $this->assert(str_contains($details['decision_comment'], 'Auftragsverarbeitungsvereinbarung'), 'Begründung korrekt');
        $this->assert($details['decided_by_name'] === 'Max Mustermann (ISB)', 'Akteur korrekt');
    }
}

// In-Memory Test Repositories & Mocks

class MockRestartPdo extends PDO
{
    private bool $inTx = false;

    public function __construct() {}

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

    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === PDO::ATTR_DRIVER_NAME) {
            return 'mysql';
        }
        return null;
    }
}

class InMemoryRestartProcurementRepo extends AppProcurementRepository
{
    /** @var array<int, AppProcurementRequest> */
    public array $requests = [];
    /** @var array<int, AppProcurementAttachment> */
    public array $attachments = [];
    private int $reqSeq = 500;
    private int $attSeq = 800;

    public function __construct(?PDO $pdo = null)
    {
        parent::__construct($pdo ?? new MockRestartPdo());
    }

    public function findById(int $id): ?AppProcurementRequest
    {
        return $this->requests[$id] ?? null;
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

    public function insert(array $data): int
    {
        $this->reqSeq++;
        $utc = new DateTimeZone('UTC');
        $intake = isset($data[':intake_data_json']) ? json_decode((string) $data[':intake_data_json'], true) : [];
        $snapshot = isset($data[':blueprint_snapshot_json']) ? json_decode((string) $data[':blueprint_snapshot_json'], true) : [];

        $req = new AppProcurementRequest(
            id:                    $this->reqSeq,
            requestNumber:         (string) $data[':request_number'],
            blueprintId:           (int) $data[':blueprint_id'],
            title:                 (string) $data[':title'],
            applicationName:       (string) $data[':application_name'],
            vendorName:            (string) $data[':vendor_name'],
            targetVersion:         isset($data[':target_version']) && $data[':target_version'] !== null ? (string) $data[':target_version'] : null,
            deploymentModel:       ApplicationDeploymentModel::tryFrom((string) $data[':deployment_model']) ?? ApplicationDeploymentModel::SAAS,
            status:                ProcurementStatus::tryFrom((string) $data[':status']) ?? ProcurementStatus::DRAFT,
            currentStageKey:       (string) ($data[':current_stage_key'] ?? 'stage_0_triage'),
            requesterUserId:       (int) $data[':requester_user_id'],
            businessOwnerUserId:   isset($data[':business_owner_user_id']) && $data[':business_owner_user_id'] !== null ? (int) $data[':business_owner_user_id'] : null,
            technicalOwnerUserId:  isset($data[':technical_owner_user_id']) && $data[':technical_owner_user_id'] !== null ? (int) $data[':technical_owner_user_id'] : null,
            serviceCenterId:       isset($data[':service_center_id']) ? (int) $data[':service_center_id'] : null,
            costCenter:            isset($data[':cost_center']) && $data[':cost_center'] !== null ? (string) $data[':cost_center'] : null,
            estimatedUsersCount:   isset($data[':estimated_users_count']) && $data[':estimated_users_count'] !== null ? (int) $data[':estimated_users_count'] : null,
            estimatedOneTimeCost:  isset($data[':estimated_one_time_cost']) && $data[':estimated_one_time_cost'] !== null ? (float) $data[':estimated_one_time_cost'] : null,
            estimatedAnnualCost:   isset($data[':estimated_annual_cost']) && $data[':estimated_annual_cost'] !== null ? (float) $data[':estimated_annual_cost'] : null,
            currency:              (string) ($data[':currency'] ?? 'EUR'),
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
            targetCiType:          (string) ($data[':target_ci_type'] ?? 'software'),
            replacesProcurementId: isset($data[':replaces_procurement_id']) && $data[':replaces_procurement_id'] !== null ? (int) $data[':replaces_procurement_id'] : null
        );

        $this->requests[$this->reqSeq] = $req;
        return $this->reqSeq;
    }

    public function findAttachmentsByProcurementId(int $procurementId): array
    {
        $res = [];
        foreach ($this->attachments as $att) {
            if ($att->procurementId === $procurementId) {
                $res[] = $att;
            }
        }
        return $res;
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
        $this->attSeq++;
        $utc = new DateTimeZone('UTC');
        $att = new AppProcurementAttachment(
            id:               $this->attSeq,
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
            testCaseId:       $testCaseId
        );
        $this->attachments[$this->attSeq] = $att;
        return $this->attSeq;
    }

    public function findSuccessors(int $sourceProcurementId): array
    {
        $res = [];
        foreach ($this->requests as $req) {
            if ($req->replacesProcurementId === $sourceProcurementId) {
                $res[] = $req;
            }
        }
        return $res;
    }

    public function countForDatePrefix(string $datePrefix): int
    {
        return count($this->requests);
    }
}

class InMemoryRestartGateRepo extends AppProcurementGateRepository
{
    /** @var array<int, AppProcurementGateInstance> */
    public array $gates = [];
    /** @var array<int, list<AppProcurementGateVote>> */
    public array $votes = [];
    private int $seq = 100;

    public function __construct(?PDO $pdo = null)
    {
        parent::__construct($pdo ?? new MockRestartPdo());
    }

    public function findByProcurementId(int $procurementId): array
    {
        $res = [];
        foreach ($this->gates as $g) {
            if ($g->procurementId === $procurementId) {
                $res[] = $g;
            }
        }
        return $res;
    }

    public function insert(array $data): int
    {
        $this->seq++;
        $utc = new DateTimeZone('UTC');
        $gate = new AppProcurementGateInstance(
            id:                     $this->seq,
            procurementId:          (int) $data[':procurement_id'],
            stageKey:               (string) $data[':stage_key'],
            stageTitle:             (string) $data[':stage_title'],
            stageOrder:             (int) $data[':stage_order'],
            gateKey:                (string) $data[':gate_key'],
            gateTitle:              (string) $data[':gate_title'],
            gateOrder:              (int) $data[':gate_order'],
            dependsOnGateKeys:      [],
            assigneeType:           (string) $data[':assignee_type'],
            assigneeValue:          (string) $data[':assignee_value'],
            status:                 ProcurementGateStatus::PENDING,
            formSchema:             [],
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
            updatedAt:              new DateTimeImmutable('now', $utc),
        );
        $this->gates[$this->seq] = $gate;
        return $this->seq;
    }

    public function findVotesByGateId(int $gateInstanceId): array
    {
        return $this->votes[$gateInstanceId] ?? [];
    }
}

class InMemoryRestartBlueprintRepo extends AppProcurementBlueprintRepository
{
    /** @var array<int, AppProcurementBlueprint> */
    public array $blueprints = [];

    public function __construct(?PDO $pdo = null)
    {
        parent::__construct($pdo ?? new MockRestartPdo());
    }

    public function findById(int $id): ?AppProcurementBlueprint
    {
        return $this->blueprints[$id] ?? null;
    }

    public function findDefault(): ?AppProcurementBlueprint
    {
        foreach ($this->blueprints as $bp) {
            if ($bp->isDefault && $bp->isActive) return $bp;
        }
        return reset($this->blueprints) ?: null;
    }
}

class InMemoryRestartAuditRepo extends AuditLogRepository
{
    /** @var list<RecordAuditLogDto> */
    public array $entries = [];

    public function __construct(?PDO $pdo = null)
    {
        parent::__construct($pdo ?? new MockRestartPdo());
    }

    public function record(RecordAuditLogDto $dto): int
    {
        $this->entries[] = $dto;
        return count($this->entries);
    }

    /**
     * @return list<RecordAuditLogDto>
     */
    public function findByEntity(string $entityType, int $entityId): array
    {
        $res = [];
        foreach ($this->entries as $e) {
            if ($e->entityType === $entityType && $e->entityId === $entityId) {
                $res[] = $e;
            }
        }
        return $res;
    }
}

if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    $test = new AppProcurementRestartTest();
    $test->runAll();
}
