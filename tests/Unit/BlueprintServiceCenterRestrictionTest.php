<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\DTOs\Procurement\CreateProcurementRequestDto;
use App\DTOs\Procurement\SaveProcurementBlueprintDto;
use App\DTOs\Procurement\UpdateProcurementRequestDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Exceptions\ValidationException;
use App\Models\AppProcurementBlueprint;
use App\Models\AppProcurementRequest;
use App\Repositories\AppProcurementBlueprintRepository;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\AppProcurementRepository;
use App\Repositories\AuditLogRepository;
use App\Services\AppProcurementBlueprintService;
use App\Services\AppProcurementService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class MockBpRestrPdo extends PDO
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

    public function exec(string $statement): int|false
    {
        return 1;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
    {
        return false;
    }
}

final class BlueprintServiceCenterRestrictionTest
{
    private MockBpRestrPdo $pdo;
    private InMemoryBpRestrBlueprintRepo $bpRepo;
    private InMemoryBpRestrProcurementRepo $procRepo;
    private InMemoryBpRestrGateRepo $gateRepo;
    private InMemoryBpRestrAuditRepo $auditRepo;
    private AppProcurementBlueprintService $bpService;
    private AppProcurementService $procService;
    private int $assertionCount = 0;

    public function __construct()
    {
        $this->pdo = new MockBpRestrPdo();

        $this->bpRepo    = new InMemoryBpRestrBlueprintRepo($this->pdo);
        $this->procRepo  = new InMemoryBpRestrProcurementRepo($this->pdo);
        $this->gateRepo  = new InMemoryBpRestrGateRepo($this->pdo);
        $this->auditRepo = new InMemoryBpRestrAuditRepo($this->pdo);

        $this->bpService = new AppProcurementBlueprintService(
            $this->pdo,
            $this->bpRepo,
            $this->auditRepo
        );

        $this->procService = new AppProcurementService(
            $this->pdo,
            $this->procRepo,
            $this->gateRepo,
            $this->bpRepo,
            $this->auditRepo
        );
    }

    private function assert(bool $condition, string $msg): void
    {
        $this->assertionCount++;
        if (!$condition) {
            throw new \RuntimeException("Assertion failed: {$msg}");
        }
    }

    public function runAll(): void
    {
        $this->testModelAllowedCheck();
        $this->testBlueprintSaveValidationRequiresDefaultSc();
        $this->testBlueprintSaveValidationRequiresDefaultScInAllowedList();
        $this->testBlueprintSaveSuccessAndClone();
        $this->testCreateRequestValidationEnforcesAllowedSc();
        $this->testUpdateDraftValidationEnforcesAllowedSc();

        echo "✅ [OK] BlueprintServiceCenterRestrictionTest: Alle {$this->assertionCount} Assertions erfolgreich bestanden.\n";
    }

    public function testModelAllowedCheck(): void
    {
        $utc = new DateTimeZone('UTC');
        $now = new DateTimeImmutable('now', $utc);

        // Blueprint ohne Restriktion (Fallback)
        $bpAll = new AppProcurementBlueprint(
            id: 1,
            name: 'All SCs Blueprint',
            slug: 'all-sc',
            description: null,
            icon: 'layers',
            intakeFormSchema: [],
            stagesDefinition: [],
            pdfConfig: [],
            defaultServiceCenterId: 1,
            isActive: true,
            createdByUserId: 1,
            createdAt: $now,
            updatedAt: $now,
            allowedServiceCenterIds: []
        );

        $this->assert($bpAll->isServiceCenterAllowed(1), 'SC 1 erlaubt bei leerer Whitelist');
        $this->assert($bpAll->isServiceCenterAllowed(2), 'SC 2 erlaubt bei leerer Whitelist');
        $this->assert($bpAll->isServiceCenterAllowed(99), 'SC 99 erlaubt bei leerer Whitelist');

        // Blueprint mit Restriktion [2, 5]
        $bpRestricted = new AppProcurementBlueprint(
            id: 2,
            name: 'Restricted Blueprint',
            slug: 'restricted-sc',
            description: null,
            icon: 'layers',
            intakeFormSchema: [],
            stagesDefinition: [],
            pdfConfig: [],
            defaultServiceCenterId: 2,
            isActive: true,
            createdByUserId: 1,
            createdAt: $now,
            updatedAt: $now,
            allowedServiceCenterIds: [2, 5]
        );

        $this->assert($bpRestricted->isServiceCenterAllowed(2), 'SC 2 ist in Whitelist [2, 5]');
        $this->assert($bpRestricted->isServiceCenterAllowed(5), 'SC 5 ist in Whitelist [2, 5]');
        $this->assert(!$bpRestricted->isServiceCenterAllowed(1), 'SC 1 ist NICHT in Whitelist [2, 5]');
        $this->assert(!$bpRestricted->isServiceCenterAllowed(3), 'SC 3 ist NICHT in Whitelist [2, 5]');
    }

    public function testBlueprintSaveValidationRequiresDefaultSc(): void
    {
        $dto = new SaveProcurementBlueprintDto(
            id: null,
            name: 'Test Blueprint',
            slug: 'test-bp',
            description: null,
            icon: 'layers',
            intakeFormSchema: [],
            stagesDefinition: [
                ['stage_key' => 's1', 'title' => 'Phase 1', 'gates' => [['gate_key' => 'g1', 'title' => 'Gate 1']]],
            ],
            pdfConfig: [],
            defaultServiceCenterId: null, // Fehlend!
            isActive: true,
            allowedServiceCenterIds: [1, 2]
        );

        $caught = false;
        try {
            $this->bpService->saveBlueprint($dto, 1);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assert(isset($e->errors()['default_service_center_id']), 'Fehler auf default_service_center_id');
        }
        $this->assert($caught, 'ValidationException bei fehlendem defaultServiceCenterId');
    }

    public function testBlueprintSaveValidationRequiresDefaultScInAllowedList(): void
    {
        $dto = new SaveProcurementBlueprintDto(
            id: null,
            name: 'Test Blueprint 2',
            slug: 'test-bp-2',
            description: null,
            icon: 'layers',
            intakeFormSchema: [],
            stagesDefinition: [
                ['stage_key' => 's1', 'title' => 'Phase 1', 'gates' => [['gate_key' => 'g1', 'title' => 'Gate 1']]],
            ],
            pdfConfig: [],
            defaultServiceCenterId: 3, // Nicht in [1, 2]
            isActive: true,
            allowedServiceCenterIds: [1, 2]
        );

        $caught = false;
        try {
            $this->bpService->saveBlueprint($dto, 1);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assert(isset($e->errors()['default_service_center_id']), 'Fehler auf default_service_center_id');
        }
        $this->assert($caught, 'ValidationException wenn Standard-SC nicht in erlaubter Liste');
    }

    public function testBlueprintSaveSuccessAndClone(): void
    {
        $dto = new SaveProcurementBlueprintDto(
            id: null,
            name: 'SaaS Cloud Blueprint',
            slug: 'saas-cloud-custom',
            description: 'Customized SaaS process',
            icon: 'cloud',
            intakeFormSchema: [],
            stagesDefinition: [
                ['stage_key' => 's1', 'title' => 'Phase 1', 'gates' => [['gate_key' => 'g1', 'title' => 'Gate 1']]],
            ],
            pdfConfig: [],
            defaultServiceCenterId: 2,
            isActive: true,
            allowedServiceCenterIds: [2, 4]
        );

        $saved = $this->bpService->saveBlueprint($dto, 1);
        $this->assert($saved->id > 0, 'Blueprint erfolgreich angelegt');
        $this->assert($saved->defaultServiceCenterId === 2, 'defaultServiceCenterId = 2');
        $this->assert($saved->allowedServiceCenterIds === [2, 4], 'allowedServiceCenterIds = [2, 4]');

        // Klonen
        $cloned = $this->bpService->cloneBlueprint($saved->id, 1);
        $this->assert($cloned->id !== $saved->id, 'Klon hat eigene ID');
        $this->assert($cloned->defaultServiceCenterId === 2, 'Klon übernimmt defaultServiceCenterId');
        $this->assert($cloned->allowedServiceCenterIds === [2, 4], 'Klon übernimmt allowedServiceCenterIds');
    }

    public function testCreateRequestValidationEnforcesAllowedSc(): void
    {
        $utc = new DateTimeZone('UTC');
        $now = new DateTimeImmutable('now', $utc);

        $bp = new AppProcurementBlueprint(
            id: 10,
            name: 'Restricted Blueprint 10',
            slug: 'restr-10',
            description: null,
            icon: 'layers',
            intakeFormSchema: [],
            stagesDefinition: [
                ['stage_key' => 'stage_0_triage', 'title' => 'Triage', 'gates' => [['gate_key' => 'gate_triage_sc', 'title' => 'Triage']]],
            ],
            pdfConfig: [],
            defaultServiceCenterId: 3,
            isActive: true,
            createdByUserId: 1,
            createdAt: $now,
            updatedAt: $now,
            allowedServiceCenterIds: [3, 7]
        );
        $this->bpRepo->items[10] = $bp;

        // Versuch 1: service_center_id = 1 (Nicht in [3, 7]) mit submitImmediately = true
        $dtoInvalid = new CreateProcurementRequestDto(
            blueprintId: 10,
            title: 'Neues Tool',
            applicationName: 'SaaS Tool',
            vendorName: 'Tool Corp',
            targetVersion: '1.0',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            requesterUserId: 1,
            submitImmediately: true,
            serviceCenterId: 1 // Ungültig!
        );

        $caught = false;
        try {
            $this->procService->createRequest($dtoInvalid);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assert(isset($e->errors()['service_center_id']), 'Fehler auf service_center_id');
        }
        $this->assert($caught, 'ValidationException bei unzulässigem Service-Center');

        // Versuch 2: service_center_id = 7 (Zulässig in [3, 7])
        $dtoValid = new CreateProcurementRequestDto(
            blueprintId: 10,
            title: 'Neues Tool',
            applicationName: 'SaaS Tool',
            vendorName: 'Tool Corp',
            targetVersion: '1.0',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            requesterUserId: 1,
            submitImmediately: true,
            serviceCenterId: 7
        );

        $created = $this->procService->createRequest($dtoValid);
        $this->assert($created->id > 0, 'Antrag erfolgreich angelegt');
        $this->assert($created->serviceCenterId === 7, 'Antrag hat SC 7');
    }

    public function testUpdateDraftValidationEnforcesAllowedSc(): void
    {
        $utc = new DateTimeZone('UTC');
        $now = new DateTimeImmutable('now', $utc);

        $bp = new AppProcurementBlueprint(
            id: 20,
            name: 'Restricted Blueprint 20',
            slug: 'restr-20',
            description: null,
            icon: 'layers',
            intakeFormSchema: [],
            stagesDefinition: [
                ['stage_key' => 'stage_0_triage', 'title' => 'Triage', 'gates' => [['gate_key' => 'gate_triage_sc', 'title' => 'Triage']]],
            ],
            pdfConfig: [],
            defaultServiceCenterId: 5,
            isActive: true,
            createdByUserId: 1,
            createdAt: $now,
            updatedAt: $now,
            allowedServiceCenterIds: [5]
        );
        $this->bpRepo->items[20] = $bp;

        // Entwurf erstellen mit erlaubtem SC 5
        $req = new AppProcurementRequest(
            id:                    100,
            requestNumber:         'APP#2026-11-09-0099',
            blueprintId:           20,
            title:                 'Entwurf Tool',
            applicationName:       'Draft Tool',
            vendorName:            'Draft Corp',
            targetVersion:         '1.0',
            deploymentModel:       ApplicationDeploymentModel::SAAS,
            status:                ProcurementStatus::DRAFT,
            currentStageKey:       'stage_0_triage',
            requesterUserId:       1,
            businessOwnerUserId:   null,
            technicalOwnerUserId:  null,
            serviceCenterId:       5,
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
            submittedAt:           null,
            completedAt:           null,
            createdAt:             $now,
            updatedAt:             $now,
            targetCiType:          'software'
        );
        $this->procRepo->requests[100] = $req;

        // Update mit unzulässigem SC 2 beim Einreichen
        $dtoSubmitInvalid = new UpdateProcurementRequestDto(
            id: 100,
            title: 'Entwurf Tool',
            applicationName: 'Draft Tool',
            vendorName: 'Draft Corp',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            actorUserId: 1,
            targetVersion: '1.0',
            submitImmediately: true,
            serviceCenterId: 2 // Nicht in [5]
        );

        $caught = false;
        try {
            $this->procService->updateDraft($dtoSubmitInvalid);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assert(isset($e->errors()['service_center_id']), 'Fehler auf service_center_id');
        }
        $this->assert($caught, 'updateDraft verweigert unzulässiges SC bei Einreichung');
    }
}

// In-Memory Repositories für den Test
final class InMemoryBpRestrBlueprintRepo extends AppProcurementBlueprintRepository
{
    /** @var array<int, AppProcurementBlueprint> */
    public array $items = [];
    private int $autoId = 1000;

    public function __construct(PDO $pdo) { parent::__construct($pdo); }
    public function findById(int $id): ?AppProcurementBlueprint { return $this->items[$id] ?? null; }
    public function findBySlug(string $slug): ?AppProcurementBlueprint
    {
        foreach ($this->items as $item) {
            if ($item->slug === $slug) return $item;
        }
        return null;
    }
    public function insert(SaveProcurementBlueprintDto $dto, ?int $createdByUserId, string $nowStr): int
    {
        $id = $this->autoId++;
        $utc = new DateTimeZone('UTC');
        $now = new DateTimeImmutable('now', $utc);
        $this->items[$id] = new AppProcurementBlueprint(
            id: $id,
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
            createdAt: $now,
            updatedAt: $now,
            allowedServiceCenterIds: $dto->allowedServiceCenterIds
        );
        return $id;
    }
    public function update(SaveProcurementBlueprintDto $dto, string $nowStr): void
    {
        if (isset($this->items[$dto->id])) {
            $old = $this->items[$dto->id];
            $utc = new DateTimeZone('UTC');
            $now = new DateTimeImmutable('now', $utc);
            $this->items[$dto->id] = new AppProcurementBlueprint(
                id: $dto->id,
                name: $dto->name,
                slug: $dto->slug,
                description: $dto->description,
                icon: $dto->icon,
                intakeFormSchema: $dto->intakeFormSchema,
                stagesDefinition: $dto->stagesDefinition,
                pdfConfig: $dto->pdfConfig,
                defaultServiceCenterId: $dto->defaultServiceCenterId,
                isActive: $dto->isActive,
                createdByUserId: $old->createdByUserId,
                createdAt: $old->createdAt,
                updatedAt: $now,
                allowedServiceCenterIds: $dto->allowedServiceCenterIds
            );
        }
    }
}

final class InMemoryBpRestrProcurementRepo extends AppProcurementRepository
{
    /** @var array<int, AppProcurementRequest> */
    public array $requests = [];
    private int $autoId = 500;

    public function __construct(PDO $pdo) { parent::__construct($pdo); }
    public function findById(int $id): ?AppProcurementRequest { return $this->requests[$id] ?? null; }
    public function countForDatePrefix(string $prefix): int { return count($this->requests); }
    public function findByRequestNumber(string $requestNumber): ?AppProcurementRequest { return null; }
    public function updateStatusAndStage(int $id, ProcurementStatus $status, ?string $currentStageKey, ?string $compiledConditionsText, ?string $completedAt, string $updatedAt): void {}
    public function insert(array $data): int
    {
        $id = $this->autoId++;
        $utc = new DateTimeZone('UTC');
        $now = new DateTimeImmutable('now', $utc);
        $intake = isset($data[':intake_data_json']) ? json_decode((string) $data[':intake_data_json'], true) : [];
        $snapshot = isset($data[':blueprint_snapshot_json']) ? json_decode((string) $data[':blueprint_snapshot_json'], true) : [];

        $req = new AppProcurementRequest(
            id:                    $id,
            requestNumber:         (string) $data[':request_number'],
            blueprintId:           (int) $data[':blueprint_id'],
            title:                 (string) $data[':title'],
            applicationName:       (string) $data[':application_name'],
            vendorName:            (string) $data[':vendor_name'],
            targetVersion:         isset($data[':target_version']) && $data[':target_version'] !== null ? (string) $data[':target_version'] : null,
            deploymentModel:       ApplicationDeploymentModel::tryFrom((string) $data[':deployment_model']) ?? ApplicationDeploymentModel::SAAS,
            status:                ProcurementStatus::tryFrom((string) $data[':status']) ?? ProcurementStatus::DRAFT,
            currentStageKey:       (string) ($data[':current_stage_key'] ?? 'stage_0_triage'),
            requesterUserId:       (int) ($data[':requester_id'] ?? $data[':requester_user_id'] ?? 1),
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
            createdAt:             $now,
            updatedAt:             $now,
            targetCiType:          (string) ($data[':target_ci_type'] ?? 'software'),
            replacesProcurementId: isset($data[':replaces_procurement_id']) && $data[':replaces_procurement_id'] !== null ? (int) $data[':replaces_procurement_id'] : null
        );
        $this->requests[$id] = $req;
        return $id;
    }
    public function updateDraft(int $id, array $data): void
    {
        if (isset($this->requests[$id])) {
            $req = $this->requests[$id];
            $utc = new DateTimeZone('UTC');
            $now = new DateTimeImmutable('now', $utc);
            $this->requests[$id] = new AppProcurementRequest(
                id:                    $req->id,
                requestNumber:         $req->requestNumber,
                blueprintId:           $req->blueprintId,
                title:                 (string) $data[':title'],
                applicationName:       (string) $data[':application_name'],
                vendorName:            (string) $data[':vendor_name'],
                targetVersion:         (string) $data[':target_version'],
                deploymentModel:       ApplicationDeploymentModel::from((string) $data[':deployment_model']),
                status:                isset($data[':status']) && $data[':status'] !== null ? ProcurementStatus::from((string) $data[':status']) : $req->status,
                currentStageKey:       $req->currentStageKey,
                requesterUserId:       $req->requesterUserId,
                businessOwnerUserId:   $req->businessOwnerUserId,
                technicalOwnerUserId:  $req->technicalOwnerUserId,
                serviceCenterId:       isset($data[':service_center_id']) ? (int) $data[':service_center_id'] : $req->serviceCenterId,
                costCenter:            $req->costCenter,
                estimatedUsersCount:   $req->estimatedUsersCount,
                estimatedOneTimeCost:  $req->estimatedOneTimeCost,
                estimatedAnnualCost:   $req->estimatedAnnualCost,
                currency:              $req->currency,
                intakeData:            $req->intakeData,
                blueprintSnapshot:     $req->blueprintSnapshot,
                finalDecisionSummary:  null,
                compiledConditionsText:null,
                linkedCmdbCiId:        null,
                linkedContractId:      null,
                linkedLicenseId:       null,
                linkedChangeTicketId:  null,
                finalPdfStoragePath:   null,
                finalPdfSha256:        null,
                submittedAt:           $req->submittedAt,
                completedAt:           $req->completedAt,
                createdAt:             $req->createdAt,
                updatedAt:             $now,
                targetCiType:          'software'
            );
        }
    }
}

final class InMemoryBpRestrGateRepo extends AppProcurementGateRepository
{
    public function __construct(PDO $pdo) { parent::__construct($pdo); }
    public function insert(array $data): int { return 1; }
    public function findByKey(int $procurementId, string $gateKey): ?\App\Models\AppProcurementGateInstance { return null; }
    public function findByProcurementId(int $procurementId): array { return []; }
    public function updateAssignee(int $gateId, string $type, string $value, string $nowStr): void {}
    public function updateStatus(int $id, ProcurementGateStatus $status, ?string $activatedAt, string $updatedAt): void {}
}

final class InMemoryBpRestrAuditRepo extends AuditLogRepository
{
    /** @var list<RecordAuditLogDto> */
    public array $entries = [];
    public function __construct(PDO $pdo) { parent::__construct($pdo); }
    public function record(RecordAuditLogDto $dto): int
    {
        $this->entries[] = $dto;
        return count($this->entries);
    }
}

if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    $test = new BlueprintServiceCenterRestrictionTest();
    $test->runAll();
}
