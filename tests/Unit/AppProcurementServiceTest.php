<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\DTOs\Procurement\AnalyzeProcurementDocumentsRequestDto;
use App\DTOs\Procurement\CreateProcurementRequestDto;
use App\DTOs\Procurement\ExecuteProcurementTransitionDto;
use App\DTOs\Procurement\ReassignProcurementGateDto;
use App\DTOs\Procurement\SaveProcurementBlueprintDto;
use App\DTOs\Procurement\SubmitGateDecisionDto;
use App\DTOs\Procurement\UploadProcurementAttachmentDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\AiTask;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\ProcurementDocumentCategory;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Exceptions\ValidationException;
use App\Models\AiTaskConfiguration;
use App\Models\AppProcurementAttachment;
use App\Models\AppProcurementBlueprint;
use App\Models\AppProcurementComment;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Models\LlmConfiguration;
use App\Repositories\AiTaskConfigurationRepository;
use App\Repositories\AppProcurementBlueprintRepository;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\AppProcurementRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\LlmConfigurationRepository;
use App\Repositories\ServiceCenterRepository;
use App\Services\AiConfigurationService;
use App\Services\AppProcurementAiAssistantService;
use App\Services\AppProcurementBlueprintService;
use App\Services\AppProcurementPdfService;
use App\Services\AppProcurementService;
use App\Services\AuditLoggerService;
use App\Services\Llm\OllamaClient;
use App\Services\ModuleManagementService;
use App\Services\ProcurementDocumentExtractorService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockProcurementPdoStatement')) {
    final class MockProcurementPdoStatement extends PDOStatement
    {
        public function __construct() {}
        public function execute(?array $params = null): bool
        {
            return true;
        }
        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            return false;
        }
        public function fetchColumn(int $column = 0): mixed
        {
            return false;
        }
        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, ...$args): array
        {
            return [];
        }
    }
}

if (!class_exists('Tests\Unit\MockProcurementPdo')) {
    final class MockProcurementPdo extends PDO
    {
        public bool $inTx = false;
        private int $seq = 500;
        /** @var list<string> */
        public array $queries = [];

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

        public function exec(string $statement): int|false
        {
            $this->queries[] = $statement;
            return 1;
        }

        public function getAttribute(int $attribute): mixed
        {
            return 'mysql';
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            $this->queries[] = $query;
            return new MockProcurementPdoStatement();
        }

        public function lastInsertId(?string $name = null): string|false
        {
            $this->seq++;
            return (string) $this->seq;
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryProcurementAuditRepo')) {
    final class InMemoryProcurementAuditRepo extends AuditLogRepository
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
}

if (!class_exists('Tests\Unit\InMemoryBlueprintRepo')) {
    final class InMemoryBlueprintRepo extends AppProcurementBlueprintRepository
    {
        /** @var array<int, AppProcurementBlueprint> */
        public array $items = [];
        private int $nextId = 1;

        public function __construct() {}

        public function ensureCiTypeColumn(): void {}
        public function ensureGovernanceSchemaColumn(): void {}

        public function findAll(bool $onlyActive = false): array
        {
            $res = array_values($this->items);
            if ($onlyActive) {
                $res = array_values(array_filter($res, static fn(AppProcurementBlueprint $b): bool => $b->isActive));
            }
            return $res;
        }

        public function findById(int $id): ?AppProcurementBlueprint
        {
            return $this->items[$id] ?? null;
        }

        public function findBySlug(string $slug): ?AppProcurementBlueprint
        {
            foreach ($this->items as $bp) {
                if ($bp->slug === $slug) {
                    return $bp;
                }
            }
            return null;
        }

        public function insert(SaveProcurementBlueprintDto $dto, ?int $createdByUserId, string $nowStr): int
        {
            $id = $this->nextId++;
            $now = new DateTimeImmutable($nowStr, new DateTimeZone('UTC'));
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
                defaultCiType: $dto->defaultCiType,
                governanceFormSchema: $dto->governanceFormSchema,
            );
            return $id;
        }

        public function update(SaveProcurementBlueprintDto $dto, string $nowStr): void
        {
            $id = (int) $dto->id;
            $existing = $this->items[$id] ?? null;
            if ($existing === null) {
                return;
            }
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
                createdByUserId: $existing->createdByUserId,
                createdAt: $existing->createdAt,
                updatedAt: new DateTimeImmutable($nowStr, new DateTimeZone('UTC')),
                defaultCiType: $dto->defaultCiType,
                governanceFormSchema: $dto->governanceFormSchema,
            );
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryProcurementRepo')) {
    final class InMemoryProcurementRepo extends AppProcurementRepository
    {
        /** @var array<int, AppProcurementRequest> */
        public array $requests = [];
        /** @var array<int, AppProcurementComment> */
        public array $comments = [];
        /** @var array<int, AppProcurementAttachment> */
        public array $attachments = [];
        private int $nextReqId = 1;
        private int $nextCommentId = 1;
        private int $nextAttId = 1;

        public function __construct() {}

        public function findAll(
            ?ProcurementStatus $status = null,
            ?string $search = null,
            ?int $requesterUserId = null,
            ?array $pendingForUser = null
        ): array {
            return array_values($this->requests);
        }

        public function countPendingForUser(array $pendingForUser): int
        {
            return 1;
        }

        public function markSubmitted(int $id, string $submittedAt, string $updatedAt): void
        {
            $old = $this->requests[$id] ?? null;
            if ($old === null) {
                return;
            }
            $utc = new DateTimeZone('UTC');
            $this->requests[$id] = new AppProcurementRequest(
                id: $old->id,
                requestNumber: $old->requestNumber,
                blueprintId: $old->blueprintId,
                title: $old->title,
                applicationName: $old->applicationName,
                vendorName: $old->vendorName,
                targetVersion: $old->targetVersion,
                deploymentModel: $old->deploymentModel,
                status: ProcurementStatus::IN_REVIEW,
                currentStageKey: $old->currentStageKey,
                requesterUserId: $old->requesterUserId,
                businessOwnerUserId: $old->businessOwnerUserId,
                technicalOwnerUserId: $old->technicalOwnerUserId,
                serviceCenterId: $old->serviceCenterId,
                costCenter: $old->costCenter,
                estimatedUsersCount: $old->estimatedUsersCount,
                estimatedOneTimeCost: $old->estimatedOneTimeCost,
                estimatedAnnualCost: $old->estimatedAnnualCost,
                currency: $old->currency,
                intakeData: $old->intakeData,
                blueprintSnapshot: $old->blueprintSnapshot,
                finalDecisionSummary: $old->finalDecisionSummary,
                compiledConditionsText: $old->compiledConditionsText,
                linkedCmdbCiId: $old->linkedCmdbCiId,
                linkedContractId: $old->linkedContractId,
                linkedLicenseId: $old->linkedLicenseId,
                linkedChangeTicketId: $old->linkedChangeTicketId,
                finalPdfStoragePath: $old->finalPdfStoragePath,
                finalPdfSha256: $old->finalPdfSha256,
                submittedAt: new DateTimeImmutable($submittedAt, $utc),
                completedAt: $old->completedAt,
                createdAt: $old->createdAt,
                updatedAt: new DateTimeImmutable($updatedAt, $utc),
                completionRecipients: $old->completionRecipients,
                slaProfileId: $old->slaProfileId,
                slaPausedAt: $old->slaPausedAt,
                totalSlaPauseMinutes: $old->totalSlaPauseMinutes,
                businessOwnerType: $old->businessOwnerType,
                businessOwnerValue: $old->businessOwnerValue,
                functionalAdminUserId: $old->functionalAdminUserId,
                functionalAdminType: $old->functionalAdminType,
                functionalAdminValue: $old->functionalAdminValue,
                technicalOwnerType: $old->technicalOwnerType,
                technicalOwnerValue: $old->technicalOwnerValue,
                targetCiType: $old->targetCiType,
                blueprintName: $old->blueprintName,
                requesterName: $old->requesterName,
                businessOwnerName: $old->businessOwnerName,
                functionalAdminName: $old->functionalAdminName,
                technicalOwnerName: $old->technicalOwnerName,
                serviceCenterName: $old->serviceCenterName,
            );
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

        public function countForDatePrefix(string $datePrefix): int
        {
            return count($this->requests);
        }

        public function insert(array $data): int
        {
            $id = $this->nextReqId++;
            $utc = new DateTimeZone('UTC');
            $now = new DateTimeImmutable((string) ($data[':created_at'] ?? 'now'), $utc);
            $intakeDecoded = json_decode((string) ($data[':intake_data_json'] ?? '{}'), true);
            $snapshotDecoded = json_decode((string) ($data[':blueprint_snapshot_json'] ?? '{}'), true);

            $this->requests[$id] = new AppProcurementRequest(
                id: $id,
                requestNumber: (string) $data[':request_number'],
                blueprintId: (int) $data[':blueprint_id'],
                title: (string) $data[':title'],
                applicationName: (string) $data[':application_name'],
                vendorName: (string) $data[':vendor_name'],
                targetVersion: isset($data[':target_version']) ? (string) $data[':target_version'] : null,
                deploymentModel: ApplicationDeploymentModel::tryFrom((string) ($data[':deployment_model'] ?? 'saas')) ?? ApplicationDeploymentModel::SAAS,
                status: ProcurementStatus::tryFrom((string) ($data[':status'] ?? 'in_review')) ?? ProcurementStatus::IN_REVIEW,
                currentStageKey: isset($data[':current_stage_key']) ? (string) $data[':current_stage_key'] : null,
                requesterUserId: (int) $data[':requester_user_id'],
                businessOwnerUserId: isset($data[':business_owner_user_id']) ? (int) $data[':business_owner_user_id'] : null,
                technicalOwnerUserId: isset($data[':technical_owner_user_id']) ? (int) $data[':technical_owner_user_id'] : null,
                serviceCenterId: isset($data[':service_center_id']) ? (int) $data[':service_center_id'] : null,
                costCenter: isset($data[':cost_center']) ? (string) $data[':cost_center'] : null,
                estimatedUsersCount: isset($data[':estimated_users_count']) ? (int) $data[':estimated_users_count'] : null,
                estimatedOneTimeCost: isset($data[':estimated_one_time_cost']) ? (float) $data[':estimated_one_time_cost'] : null,
                estimatedAnnualCost: isset($data[':estimated_annual_cost']) ? (float) $data[':estimated_annual_cost'] : null,
                currency: (string) ($data[':currency'] ?? 'EUR'),
                intakeData: is_array($intakeDecoded) ? $intakeDecoded : [],
                blueprintSnapshot: is_array($snapshotDecoded) ? $snapshotDecoded : [],
                finalDecisionSummary: null,
                compiledConditionsText: null,
                linkedCmdbCiId: null,
                linkedContractId: null,
                linkedLicenseId: null,
                linkedChangeTicketId: null,
                finalPdfStoragePath: null,
                finalPdfSha256: null,
                submittedAt: !empty($data[':submitted_at']) ? new DateTimeImmutable((string) $data[':submitted_at'], $utc) : null,
                completedAt: null,
                createdAt: $now,
                updatedAt: $now,
                completionRecipients: json_decode((string) ($data[':completion_recipients_json'] ?? '[]'), true) ?: [],
                slaProfileId: isset($data[':sla_profile_id']) ? (int) $data[':sla_profile_id'] : null,
                slaPausedAt: null,
                totalSlaPauseMinutes: 0,
                businessOwnerType: (string) ($data[':business_owner_type'] ?? 'role'),
                businessOwnerValue: (string) ($data[':business_owner_value'] ?? ''),
                functionalAdminUserId: isset($data[':functional_admin_user_id']) ? (int) $data[':functional_admin_user_id'] : null,
                functionalAdminType: (string) ($data[':functional_admin_type'] ?? 'role'),
                functionalAdminValue: (string) ($data[':functional_admin_value'] ?? ''),
                technicalOwnerType: (string) ($data[':technical_owner_type'] ?? 'role'),
                technicalOwnerValue: (string) ($data[':technical_owner_value'] ?? ''),
                targetCiType: (string) ($data[':target_ci_type'] ?? 'software'),
                blueprintName: (string) ($snapshotDecoded['blueprint_name'] ?? 'Blueprint'),
                requesterName: 'Sabine Antragsteller',
                businessOwnerName: 'Sabine Antragsteller',
                functionalAdminName: 'Felix Fachadmin',
                technicalOwnerName: 'Martin Security',
                serviceCenterName: 'IT Governance & Einkauf',
            );
            return $id;
        }

        public function updateDraft(int $id, array $data): void
        {
            $old = $this->requests[$id] ?? null;
            if ($old === null) return;
            $utc = new DateTimeZone('UTC');
            $newStatus = isset($data[':status']) && $data[':status'] !== null
                ? (ProcurementStatus::tryFrom((string) $data[':status']) ?? $old->status)
                : $old->status;
            $submittedAt = isset($data[':submitted_at']) && $data[':submitted_at'] !== null
                ? new DateTimeImmutable((string) $data[':submitted_at'], $utc)
                : $old->submittedAt;
            $intakeDecoded = isset($data[':intake_data_json'])
                ? json_decode((string) $data[':intake_data_json'], true)
                : $old->intakeData;

            $this->requests[$id] = new AppProcurementRequest(
                id: $old->id,
                requestNumber: $old->requestNumber,
                blueprintId: $old->blueprintId,
                title: (string) ($data[':title'] ?? $old->title),
                applicationName: (string) ($data[':application_name'] ?? $old->applicationName),
                vendorName: (string) ($data[':vendor_name'] ?? $old->vendorName),
                targetVersion: isset($data[':target_version']) ? (string) $data[':target_version'] : $old->targetVersion,
                deploymentModel: isset($data[':deployment_model']) ? (ApplicationDeploymentModel::tryFrom((string) $data[':deployment_model']) ?? $old->deploymentModel) : $old->deploymentModel,
                status: $newStatus,
                currentStageKey: $old->currentStageKey,
                requesterUserId: $old->requesterUserId,
                businessOwnerUserId: isset($data[':business_owner_user_id']) ? (int) $data[':business_owner_user_id'] : $old->businessOwnerUserId,
                technicalOwnerUserId: isset($data[':technical_owner_user_id']) ? (int) $data[':technical_owner_user_id'] : $old->technicalOwnerUserId,
                serviceCenterId: isset($data[':service_center_id']) ? (int) $data[':service_center_id'] : $old->serviceCenterId,
                costCenter: isset($data[':cost_center']) ? (string) $data[':cost_center'] : $old->costCenter,
                estimatedUsersCount: isset($data[':estimated_users_count']) ? (int) $data[':estimated_users_count'] : $old->estimatedUsersCount,
                estimatedOneTimeCost: isset($data[':estimated_one_time_cost']) ? (float) $data[':estimated_one_time_cost'] : $old->estimatedOneTimeCost,
                estimatedAnnualCost: isset($data[':estimated_annual_cost']) ? (float) $data[':estimated_annual_cost'] : $old->estimatedAnnualCost,
                currency: (string) ($data[':currency'] ?? $old->currency),
                intakeData: is_array($intakeDecoded) ? $intakeDecoded : $old->intakeData,
                blueprintSnapshot: $old->blueprintSnapshot,
                finalDecisionSummary: $old->finalDecisionSummary,
                compiledConditionsText: $old->compiledConditionsText,
                linkedCmdbCiId: $old->linkedCmdbCiId,
                linkedContractId: $old->linkedContractId,
                linkedLicenseId: $old->linkedLicenseId,
                linkedChangeTicketId: $old->linkedChangeTicketId,
                finalPdfStoragePath: $old->finalPdfStoragePath,
                finalPdfSha256: $old->finalPdfSha256,
                submittedAt: $submittedAt,
                completedAt: $old->completedAt,
                createdAt: $old->createdAt,
                updatedAt: new DateTimeImmutable((string) ($data[':updated_at'] ?? 'now'), $utc),
                completionRecipients: $old->completionRecipients,
                slaProfileId: $old->slaProfileId,
                slaPausedAt: $old->slaPausedAt,
                totalSlaPauseMinutes: $old->totalSlaPauseMinutes,
                businessOwnerType: (string) ($data[':business_owner_type'] ?? $old->businessOwnerType),
                businessOwnerValue: (string) ($data[':business_owner_value'] ?? $old->businessOwnerValue),
                functionalAdminUserId: isset($data[':functional_admin_user_id']) ? (int) $data[':functional_admin_user_id'] : $old->functionalAdminUserId,
                functionalAdminType: (string) ($data[':functional_admin_type'] ?? $old->functionalAdminType),
                functionalAdminValue: (string) ($data[':functional_admin_value'] ?? $old->functionalAdminValue),
                technicalOwnerType: (string) ($data[':technical_owner_type'] ?? $old->technicalOwnerType),
                technicalOwnerValue: (string) ($data[':technical_owner_value'] ?? $old->technicalOwnerValue),
                targetCiType: (string) ($data[':target_ci_type'] ?? $old->targetCiType),
                blueprintName: $old->blueprintName,
                requesterName: $old->requesterName,
                businessOwnerName: $old->businessOwnerName,
                functionalAdminName: $old->functionalAdminName,
                technicalOwnerName: $old->technicalOwnerName,
                serviceCenterName: $old->serviceCenterName,
            );
        }

        public function pauseSla(int $id, string $pausedAt, string $updatedAt): void
        {
            $old = $this->requests[$id] ?? null;
            if ($old === null) return;
            $utc = new DateTimeZone('UTC');
            $this->requests[$id] = new AppProcurementRequest(
                id: $old->id, requestNumber: $old->requestNumber, blueprintId: $old->blueprintId, title: $old->title,
                applicationName: $old->applicationName, vendorName: $old->vendorName, targetVersion: $old->targetVersion,
                deploymentModel: $old->deploymentModel, status: $old->status, currentStageKey: $old->currentStageKey,
                requesterUserId: $old->requesterUserId, businessOwnerUserId: $old->businessOwnerUserId,
                technicalOwnerUserId: $old->technicalOwnerUserId, serviceCenterId: $old->serviceCenterId,
                costCenter: $old->costCenter, estimatedUsersCount: $old->estimatedUsersCount,
                estimatedOneTimeCost: $old->estimatedOneTimeCost, estimatedAnnualCost: $old->estimatedAnnualCost,
                currency: $old->currency, intakeData: $old->intakeData, blueprintSnapshot: $old->blueprintSnapshot,
                finalDecisionSummary: $old->finalDecisionSummary, compiledConditionsText: $old->compiledConditionsText,
                linkedCmdbCiId: $old->linkedCmdbCiId, linkedContractId: $old->linkedContractId,
                linkedLicenseId: $old->linkedLicenseId, linkedChangeTicketId: $old->linkedChangeTicketId,
                finalPdfStoragePath: $old->finalPdfStoragePath, finalPdfSha256: $old->finalPdfSha256,
                submittedAt: $old->submittedAt, completedAt: $old->completedAt, createdAt: $old->createdAt,
                updatedAt: new DateTimeImmutable($updatedAt, $utc),
                completionRecipients: $old->completionRecipients, slaProfileId: $old->slaProfileId,
                slaPausedAt: $old->slaPausedAt ?? new DateTimeImmutable($pausedAt, $utc),
                totalSlaPauseMinutes: $old->totalSlaPauseMinutes,
                businessOwnerType: $old->businessOwnerType,
                businessOwnerValue: $old->businessOwnerValue,
                functionalAdminUserId: $old->functionalAdminUserId,
                functionalAdminType: $old->functionalAdminType,
                functionalAdminValue: $old->functionalAdminValue,
                technicalOwnerType: $old->technicalOwnerType,
                technicalOwnerValue: $old->technicalOwnerValue,
                targetCiType: $old->targetCiType,
                blueprintName: $old->blueprintName,
                requesterName: $old->requesterName,
                businessOwnerName: $old->businessOwnerName,
                functionalAdminName: $old->functionalAdminName,
                technicalOwnerName: $old->technicalOwnerName,
                serviceCenterName: $old->serviceCenterName
            );
        }

        public function resumeSla(int $id, int $addedMinutes, string $updatedAt): void
        {
            $old = $this->requests[$id] ?? null;
            if ($old === null) return;
            $utc = new DateTimeZone('UTC');
            $this->requests[$id] = new AppProcurementRequest(
                id: $old->id, requestNumber: $old->requestNumber, blueprintId: $old->blueprintId, title: $old->title,
                applicationName: $old->applicationName, vendorName: $old->vendorName, targetVersion: $old->targetVersion,
                deploymentModel: $old->deploymentModel, status: $old->status, currentStageKey: $old->currentStageKey,
                requesterUserId: $old->requesterUserId, businessOwnerUserId: $old->businessOwnerUserId,
                technicalOwnerUserId: $old->technicalOwnerUserId, serviceCenterId: $old->serviceCenterId,
                costCenter: $old->costCenter, estimatedUsersCount: $old->estimatedUsersCount,
                estimatedOneTimeCost: $old->estimatedOneTimeCost, estimatedAnnualCost: $old->estimatedAnnualCost,
                currency: $old->currency, intakeData: $old->intakeData, blueprintSnapshot: $old->blueprintSnapshot,
                finalDecisionSummary: $old->finalDecisionSummary, compiledConditionsText: $old->compiledConditionsText,
                linkedCmdbCiId: $old->linkedCmdbCiId, linkedContractId: $old->linkedContractId,
                linkedLicenseId: $old->linkedLicenseId, linkedChangeTicketId: $old->linkedChangeTicketId,
                finalPdfStoragePath: $old->finalPdfStoragePath, finalPdfSha256: $old->finalPdfSha256,
                submittedAt: $old->submittedAt, completedAt: $old->completedAt, createdAt: $old->createdAt,
                updatedAt: new DateTimeImmutable($updatedAt, $utc),
                completionRecipients: $old->completionRecipients, slaProfileId: $old->slaProfileId,
                slaPausedAt: null, totalSlaPauseMinutes: $old->totalSlaPauseMinutes + $addedMinutes,
                businessOwnerType: $old->businessOwnerType,
                businessOwnerValue: $old->businessOwnerValue,
                functionalAdminUserId: $old->functionalAdminUserId,
                functionalAdminType: $old->functionalAdminType,
                functionalAdminValue: $old->functionalAdminValue,
                technicalOwnerType: $old->technicalOwnerType,
                technicalOwnerValue: $old->technicalOwnerValue,
                targetCiType: $old->targetCiType,
                blueprintName: $old->blueprintName, requesterName: $old->requesterName,
                businessOwnerName: $old->businessOwnerName,
                functionalAdminName: $old->functionalAdminName,
                technicalOwnerName: $old->technicalOwnerName,
                serviceCenterName: $old->serviceCenterName
            );
        }

        public function updateCompletionRecipients(int $id, array $recipients, string $updatedAt): void
        {
            $old = $this->requests[$id] ?? null;
            if ($old === null) return;
            $utc = new DateTimeZone('UTC');
            $this->requests[$id] = new AppProcurementRequest(
                id: $old->id, requestNumber: $old->requestNumber, blueprintId: $old->blueprintId, title: $old->title,
                applicationName: $old->applicationName, vendorName: $old->vendorName, targetVersion: $old->targetVersion,
                deploymentModel: $old->deploymentModel, status: $old->status, currentStageKey: $old->currentStageKey,
                requesterUserId: $old->requesterUserId, businessOwnerUserId: $old->businessOwnerUserId,
                technicalOwnerUserId: $old->technicalOwnerUserId, serviceCenterId: $old->serviceCenterId,
                costCenter: $old->costCenter, estimatedUsersCount: $old->estimatedUsersCount,
                estimatedOneTimeCost: $old->estimatedOneTimeCost, estimatedAnnualCost: $old->estimatedAnnualCost,
                currency: $old->currency, intakeData: $old->intakeData, blueprintSnapshot: $old->blueprintSnapshot,
                finalDecisionSummary: $old->finalDecisionSummary, compiledConditionsText: $old->compiledConditionsText,
                linkedCmdbCiId: $old->linkedCmdbCiId, linkedContractId: $old->linkedContractId,
                linkedLicenseId: $old->linkedLicenseId, linkedChangeTicketId: $old->linkedChangeTicketId,
                finalPdfStoragePath: $old->finalPdfStoragePath, finalPdfSha256: $old->finalPdfSha256,
                submittedAt: $old->submittedAt, completedAt: $old->completedAt, createdAt: $old->createdAt,
                updatedAt: new DateTimeImmutable($updatedAt, $utc),
                completionRecipients: array_values($recipients), slaProfileId: $old->slaProfileId,
                slaPausedAt: $old->slaPausedAt, totalSlaPauseMinutes: $old->totalSlaPauseMinutes,
                businessOwnerType: $old->businessOwnerType,
                businessOwnerValue: $old->businessOwnerValue,
                functionalAdminUserId: $old->functionalAdminUserId,
                functionalAdminType: $old->functionalAdminType,
                functionalAdminValue: $old->functionalAdminValue,
                technicalOwnerType: $old->technicalOwnerType,
                technicalOwnerValue: $old->technicalOwnerValue,
                targetCiType: $old->targetCiType,
                blueprintName: $old->blueprintName, requesterName: $old->requesterName,
                businessOwnerName: $old->businessOwnerName,
                functionalAdminName: $old->functionalAdminName,
                technicalOwnerName: $old->technicalOwnerName,
                serviceCenterName: $old->serviceCenterName
            );
        }

        public function updateStatusAndStage(
            int $id,
            ProcurementStatus $status,
            ?string $currentStageKey,
            ?string $compiledConditionsText,
            ?string $completedAt,
            string $updatedAt
        ): void {
            $old = $this->requests[$id] ?? null;
            if ($old === null) {
                return;
            }
            $utc = new DateTimeZone('UTC');
            $this->requests[$id] = new AppProcurementRequest(
                id: $old->id,
                requestNumber: $old->requestNumber,
                blueprintId: $old->blueprintId,
                title: $old->title,
                applicationName: $old->applicationName,
                vendorName: $old->vendorName,
                targetVersion: $old->targetVersion,
                deploymentModel: $old->deploymentModel,
                status: $status,
                currentStageKey: $currentStageKey,
                requesterUserId: $old->requesterUserId,
                businessOwnerUserId: $old->businessOwnerUserId,
                technicalOwnerUserId: $old->technicalOwnerUserId,
                serviceCenterId: $old->serviceCenterId,
                costCenter: $old->costCenter,
                estimatedUsersCount: $old->estimatedUsersCount,
                estimatedOneTimeCost: $old->estimatedOneTimeCost,
                estimatedAnnualCost: $old->estimatedAnnualCost,
                currency: $old->currency,
                intakeData: $old->intakeData,
                blueprintSnapshot: $old->blueprintSnapshot,
                finalDecisionSummary: $old->finalDecisionSummary,
                compiledConditionsText: $compiledConditionsText ?? $old->compiledConditionsText,
                linkedCmdbCiId: $old->linkedCmdbCiId,
                linkedContractId: $old->linkedContractId,
                linkedLicenseId: $old->linkedLicenseId,
                linkedChangeTicketId: $old->linkedChangeTicketId,
                finalPdfStoragePath: $old->finalPdfStoragePath,
                finalPdfSha256: $old->finalPdfSha256,
                submittedAt: $old->submittedAt,
                completedAt: $completedAt !== null ? new DateTimeImmutable($completedAt, $utc) : $old->completedAt,
                createdAt: $old->createdAt,
                updatedAt: new DateTimeImmutable($updatedAt, $utc),
                completionRecipients: $old->completionRecipients,
                slaProfileId: $old->slaProfileId,
                slaPausedAt: $old->slaPausedAt,
                totalSlaPauseMinutes: $old->totalSlaPauseMinutes,
                businessOwnerType: $old->businessOwnerType,
                businessOwnerValue: $old->businessOwnerValue,
                functionalAdminUserId: $old->functionalAdminUserId,
                functionalAdminType: $old->functionalAdminType,
                functionalAdminValue: $old->functionalAdminValue,
                technicalOwnerType: $old->technicalOwnerType,
                technicalOwnerValue: $old->technicalOwnerValue,
                targetCiType: $old->targetCiType,
                blueprintName: $old->blueprintName,
                requesterName: $old->requesterName,
                businessOwnerName: $old->businessOwnerName,
                functionalAdminName: $old->functionalAdminName,
                technicalOwnerName: $old->technicalOwnerName,
                serviceCenterName: $old->serviceCenterName,
            );
        }

        public function updateTransitionLinks(
            int $id,
            ?int $cmdbCiId,
            ?int $contractId,
            ?int $licenseId,
            ?int $changeTicketId,
            ProcurementStatus $newStatus,
            ?string $completedAt,
            string $updatedAt
        ): void {
            $old = $this->requests[$id] ?? null;
            if ($old === null) {
                return;
            }
            $utc = new DateTimeZone('UTC');
            $this->requests[$id] = new AppProcurementRequest(
                id: $old->id,
                requestNumber: $old->requestNumber,
                blueprintId: $old->blueprintId,
                title: $old->title,
                applicationName: $old->applicationName,
                vendorName: $old->vendorName,
                targetVersion: $old->targetVersion,
                deploymentModel: $old->deploymentModel,
                status: $newStatus,
                currentStageKey: $old->currentStageKey,
                requesterUserId: $old->requesterUserId,
                businessOwnerUserId: $old->businessOwnerUserId,
                technicalOwnerUserId: $old->technicalOwnerUserId,
                serviceCenterId: $old->serviceCenterId,
                costCenter: $old->costCenter,
                estimatedUsersCount: $old->estimatedUsersCount,
                estimatedOneTimeCost: $old->estimatedOneTimeCost,
                estimatedAnnualCost: $old->estimatedAnnualCost,
                currency: $old->currency,
                intakeData: $old->intakeData,
                blueprintSnapshot: $old->blueprintSnapshot,
                finalDecisionSummary: $old->finalDecisionSummary,
                compiledConditionsText: $old->compiledConditionsText,
                linkedCmdbCiId: $cmdbCiId,
                linkedContractId: $contractId,
                linkedLicenseId: $licenseId,
                linkedChangeTicketId: $changeTicketId,
                finalPdfStoragePath: $old->finalPdfStoragePath,
                finalPdfSha256: $old->finalPdfSha256,
                submittedAt: $old->submittedAt,
                completedAt: $completedAt !== null ? new DateTimeImmutable($completedAt, $utc) : $old->completedAt,
                createdAt: $old->createdAt,
                updatedAt: new DateTimeImmutable($updatedAt, $utc),
                completionRecipients: $old->completionRecipients,
                slaProfileId: $old->slaProfileId,
                slaPausedAt: $old->slaPausedAt,
                totalSlaPauseMinutes: $old->totalSlaPauseMinutes,
                businessOwnerType: $old->businessOwnerType,
                businessOwnerValue: $old->businessOwnerValue,
                functionalAdminUserId: $old->functionalAdminUserId,
                functionalAdminType: $old->functionalAdminType,
                functionalAdminValue: $old->functionalAdminValue,
                technicalOwnerType: $old->technicalOwnerType,
                technicalOwnerValue: $old->technicalOwnerValue,
                targetCiType: $old->targetCiType,
                blueprintName: $old->blueprintName,
                requesterName: $old->requesterName,
                businessOwnerName: $old->businessOwnerName,
                functionalAdminName: $old->functionalAdminName,
                technicalOwnerName: $old->technicalOwnerName,
                serviceCenterName: $old->serviceCenterName,
            );
        }

        public function updateFinalPdfArchive(int $id, string $storagePath, string $sha256, string $updatedAt): void
        {
            $old = $this->requests[$id] ?? null;
            if ($old === null) {
                return;
            }
            $utc = new DateTimeZone('UTC');
            $this->requests[$id] = new AppProcurementRequest(
                id: $old->id,
                requestNumber: $old->requestNumber,
                blueprintId: $old->blueprintId,
                title: $old->title,
                applicationName: $old->applicationName,
                vendorName: $old->vendorName,
                targetVersion: $old->targetVersion,
                deploymentModel: $old->deploymentModel,
                status: $old->status,
                currentStageKey: $old->currentStageKey,
                requesterUserId: $old->requesterUserId,
                businessOwnerUserId: $old->businessOwnerUserId,
                technicalOwnerUserId: $old->technicalOwnerUserId,
                serviceCenterId: $old->serviceCenterId,
                costCenter: $old->costCenter,
                estimatedUsersCount: $old->estimatedUsersCount,
                estimatedOneTimeCost: $old->estimatedOneTimeCost,
                estimatedAnnualCost: $old->estimatedAnnualCost,
                currency: $old->currency,
                intakeData: $old->intakeData,
                blueprintSnapshot: $old->blueprintSnapshot,
                finalDecisionSummary: $old->finalDecisionSummary,
                compiledConditionsText: $old->compiledConditionsText,
                linkedCmdbCiId: $old->linkedCmdbCiId,
                linkedContractId: $old->linkedContractId,
                linkedLicenseId: $old->linkedLicenseId,
                linkedChangeTicketId: $old->linkedChangeTicketId,
                finalPdfStoragePath: $storagePath,
                finalPdfSha256: $sha256,
                submittedAt: $old->submittedAt,
                completedAt: $old->completedAt,
                createdAt: $old->createdAt,
                updatedAt: new DateTimeImmutable($updatedAt, $utc),
                completionRecipients: $old->completionRecipients,
                slaProfileId: $old->slaProfileId,
                slaPausedAt: $old->slaPausedAt,
                totalSlaPauseMinutes: $old->totalSlaPauseMinutes,
                businessOwnerType: $old->businessOwnerType,
                businessOwnerValue: $old->businessOwnerValue,
                functionalAdminUserId: $old->functionalAdminUserId,
                functionalAdminType: $old->functionalAdminType,
                functionalAdminValue: $old->functionalAdminValue,
                technicalOwnerType: $old->technicalOwnerType,
                technicalOwnerValue: $old->technicalOwnerValue,
                targetCiType: $old->targetCiType,
                blueprintName: $old->blueprintName,
                requesterName: $old->requesterName,
                businessOwnerName: $old->businessOwnerName,
                functionalAdminName: $old->functionalAdminName,
                technicalOwnerName: $old->technicalOwnerName,
                serviceCenterName: $old->serviceCenterName,
            );
        }

        public function findCommentsByProcurementId(int $procurementId): array
        {
            return array_values(array_filter(
                $this->comments,
                static fn(AppProcurementComment $c): bool => $c->procurementId === $procurementId
            ));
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
            $id = $this->nextCommentId++;
            $this->comments[$id] = new AppProcurementComment(
                id: $id,
                procurementId: $procurementId,
                gateInstanceId: $gateInstanceId,
                userId: $userId,
                commentType: $commentType,
                isInternal: $isInternal,
                body: $body,
                createdAt: new DateTimeImmutable($createdAt, new DateTimeZone('UTC')),
                authorName: 'Martin Security',
            );
            return $id;
        }

        public function findAttachmentsByProcurementId(int $procurementId): array
        {
            return array_values(array_filter(
                $this->attachments,
                static fn(AppProcurementAttachment $a): bool => $a->procurementId === $procurementId
            ));
        }

        public function findAttachmentById(int $attachmentId): ?AppProcurementAttachment
        {
            return $this->attachments[$attachmentId] ?? null;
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
            $id = $this->nextAttId++;
            $this->attachments[$id] = new AppProcurementAttachment(
                id: $id,
                procurementId: $procurementId,
                gateInstanceId: $gateInstanceId,
                uploadedByUserId: $uploadedByUserId,
                documentCategory: $category,
                originalFilename: $originalFilename,
                storagePath: $storagePath,
                mimeType: $mimeType,
                fileSizeBytes: $fileSizeBytes,
                sha256Hash: $sha256Hash,
                extractedText: $extractedText,
                extractionStatus: $extractionStatus,
                createdAt: new DateTimeImmutable($createdAt, new DateTimeZone('UTC')),
                uploadedByName: 'Sabine Antragsteller',
                gateTitle: null,
                testCaseId: $testCaseId
            );
            return $id;
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryGateRepo')) {
    final class InMemoryGateRepo extends AppProcurementGateRepository
    {
        /** @var array<int, AppProcurementGateInstance> */
        public array $gates = [];
        /** @var array<int, \App\Models\AppProcurementGateVote> */
        public array $votes = [];
        /** @var array<int, \App\Models\AppProcurementClarification> */
        public array $clarifications = [];
        private int $nextId = 1;
        private int $nextVoteId = 1;
        private int $nextClarId = 1;

        public function __construct() {}

        public function ensureCiTypeColumn(): void {}
        public function ensureGovernanceSchemaColumn(): void {}

        public function findByProcurementId(int $procurementId): array
        {
            return array_values(array_filter(
                $this->gates,
                static fn(AppProcurementGateInstance $g): bool => $g->procurementId === $procurementId
            ));
        }

        public function findById(int $id): ?AppProcurementGateInstance
        {
            return $this->gates[$id] ?? null;
        }

        public function findByKey(int $procurementId, string $gateKey): ?AppProcurementGateInstance
        {
            foreach ($this->gates as $g) {
                if ($g->procurementId === $procurementId && $g->gateKey === $gateKey) {
                    return $g;
                }
            }
            return null;
        }

        public function updateAssignee(int $id, string $assigneeType, string $assigneeValue, string $updatedAt): void
        {
            $old = $this->gates[$id] ?? null;
            if ($old === null) return;
            $utc = new DateTimeZone('UTC');
            $this->gates[$id] = new AppProcurementGateInstance(
                id: $old->id,
                procurementId: $old->procurementId,
                stageKey: $old->stageKey,
                stageTitle: $old->stageTitle,
                stageOrder: $old->stageOrder,
                gateKey: $old->gateKey,
                gateTitle: $old->gateTitle,
                gateOrder: $old->gateOrder,
                dependsOnGateKeys: $old->dependsOnGateKeys,
                assigneeType: $assigneeType,
                assigneeValue: $assigneeValue,
                status: $old->status,
                formSchema: $old->formSchema,
                formData: $old->formData,
                conditionsText: $old->conditionsText,
                decisionComment: $old->decisionComment,
                aiAssisted: $old->aiAssisted,
                aiSourceAttachmentIds: $old->aiSourceAttachmentIds,
                decidedByUserId: $old->decidedByUserId,
                onBehalfOfUserId: $old->onBehalfOfUserId,
                activatedAt: $old->activatedAt,
                decidedAt: $old->decidedAt,
                createdAt: $old->createdAt,
                updatedAt: new DateTimeImmutable($updatedAt, $utc),
                requiredApprovalsCount: $old->requiredApprovalsCount,
                approvalsReceivedCount: $old->approvalsReceivedCount,
                slaTargetMinutes: $old->slaTargetMinutes,
                slaDueAt: $old->slaDueAt,
                isAdhoc: $old->isAdhoc,
                reopenedCount: $old->reopenedCount,
                decidedByName: $old->decidedByName,
                onBehalfOfName: $old->onBehalfOfName,
            );
        }

        public function insert(array $data): int
        {
            $id = $this->nextId++;
            $utc = new DateTimeZone('UTC');
            $now = new DateTimeImmutable((string) ($data[':created_at'] ?? 'now'), $utc);
            $deps = json_decode((string) ($data[':depends_on_gate_keys_json'] ?? '[]'), true);
            $schema = json_decode((string) ($data[':form_schema_json'] ?? '[]'), true);

            $this->gates[$id] = new AppProcurementGateInstance(
                id: $id,
                procurementId: (int) $data[':procurement_id'],
                stageKey: (string) $data[':stage_key'],
                stageTitle: (string) $data[':stage_title'],
                stageOrder: (int) $data[':stage_order'],
                gateKey: (string) $data[':gate_key'],
                gateTitle: (string) $data[':gate_title'],
                gateOrder: (int) $data[':gate_order'],
                dependsOnGateKeys: is_array($deps) ? array_values(array_map('strval', $deps)) : [],
                assigneeType: (string) ($data[':assignee_type'] ?? 'role'),
                assigneeValue: (string) ($data[':assignee_value'] ?? 'agent'),
                status: ProcurementGateStatus::tryFrom((string) ($data[':status'] ?? 'locked')) ?? ProcurementGateStatus::LOCKED,
                formSchema: is_array($schema) ? $schema : [],
                formData: [],
                conditionsText: null,
                decisionComment: isset($data[':decision_comment']) ? (string) $data[':decision_comment'] : null,
                aiAssisted: false,
                aiSourceAttachmentIds: [],
                decidedByUserId: null,
                onBehalfOfUserId: null,
                activatedAt: !empty($data[':activated_at']) ? new DateTimeImmutable((string) $data[':activated_at'], $utc) : null,
                decidedAt: !empty($data[':decided_at']) ? new DateTimeImmutable((string) $data[':decided_at'], $utc) : null,
                createdAt: $now,
                updatedAt: $now,
                requiredApprovalsCount: (int) ($data[':required_approvals_count'] ?? 1),
                approvalsReceivedCount: (int) ($data[':approvals_received_count'] ?? 0),
                slaTargetMinutes: isset($data[':sla_target_minutes']) && $data[':sla_target_minutes'] !== null ? (int) $data[':sla_target_minutes'] : null,
                slaDueAt: !empty($data[':sla_due_at']) ? new DateTimeImmutable((string) $data[':sla_due_at'], $utc) : null,
                isAdhoc: ((int) ($data[':is_adhoc'] ?? 0)) === 1,
                reopenedCount: (int) ($data[':reopened_count'] ?? 0),
            );
            return $id;
        }

        public function updateStatus(int $id, ProcurementGateStatus $status, ?string $activatedAt, string $updatedAt): void
        {
            $old = $this->gates[$id] ?? null;
            if ($old === null) {
                return;
            }
            $utc = new DateTimeZone('UTC');
            $this->gates[$id] = new AppProcurementGateInstance(
                id: $old->id,
                procurementId: $old->procurementId,
                stageKey: $old->stageKey,
                stageTitle: $old->stageTitle,
                stageOrder: $old->stageOrder,
                gateKey: $old->gateKey,
                gateTitle: $old->gateTitle,
                gateOrder: $old->gateOrder,
                dependsOnGateKeys: $old->dependsOnGateKeys,
                assigneeType: $old->assigneeType,
                assigneeValue: $old->assigneeValue,
                status: $status,
                formSchema: $old->formSchema,
                formData: $old->formData,
                conditionsText: $old->conditionsText,
                decisionComment: $old->decisionComment,
                aiAssisted: $old->aiAssisted,
                aiSourceAttachmentIds: $old->aiSourceAttachmentIds,
                decidedByUserId: $old->decidedByUserId,
                onBehalfOfUserId: $old->onBehalfOfUserId,
                activatedAt: $activatedAt !== null ? new DateTimeImmutable($activatedAt, $utc) : $old->activatedAt,
                decidedAt: $old->decidedAt,
                createdAt: $old->createdAt,
                updatedAt: new DateTimeImmutable($updatedAt, $utc),
                requiredApprovalsCount: $old->requiredApprovalsCount,
                approvalsReceivedCount: $old->approvalsReceivedCount,
                slaTargetMinutes: $old->slaTargetMinutes,
                slaDueAt: $old->slaDueAt,
                isAdhoc: $old->isAdhoc,
                reopenedCount: $old->reopenedCount,
                decidedByName: $old->decidedByName,
                onBehalfOfName: $old->onBehalfOfName,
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
            $old = $this->gates[$id] ?? null;
            if ($old === null) {
                return;
            }
            $utc = new DateTimeZone('UTC');
            $dt = $decidedAt !== null ? new DateTimeImmutable($decidedAt, $utc) : null;
            $this->gates[$id] = new AppProcurementGateInstance(
                id: $old->id,
                procurementId: $old->procurementId,
                stageKey: $old->stageKey,
                stageTitle: $old->stageTitle,
                stageOrder: $old->stageOrder,
                gateKey: $old->gateKey,
                gateTitle: $old->gateTitle,
                gateOrder: $old->gateOrder,
                dependsOnGateKeys: $old->dependsOnGateKeys,
                assigneeType: $old->assigneeType,
                assigneeValue: $old->assigneeValue,
                status: $status,
                formSchema: $old->formSchema,
                formData: $formData,
                conditionsText: $conditionsText,
                decisionComment: $decisionComment,
                aiAssisted: $aiAssisted,
                aiSourceAttachmentIds: $aiSourceAttachmentIds,
                decidedByUserId: $decidedByUserId,
                onBehalfOfUserId: $onBehalfOfUserId,
                activatedAt: $old->activatedAt,
                decidedAt: $dt,
                createdAt: $old->createdAt,
                updatedAt: new DateTimeImmutable($updatedAt, $utc),
                requiredApprovalsCount: $old->requiredApprovalsCount,
                approvalsReceivedCount: $approvalsReceivedCount,
                slaTargetMinutes: $old->slaTargetMinutes,
                slaDueAt: $old->slaDueAt,
                isAdhoc: $old->isAdhoc,
                reopenedCount: $old->reopenedCount,
                decidedByName: 'Martin Security (ISB)',
                onBehalfOfName: null,
                isOverride: $isOverride,
            );
        }

        public function insertVote(
            int $procurementId,
            int $gateInstanceId,
            int $userId,
            ?int $onBehalfOfUserId,
            ProcurementGateStatus $voteStatus,
            ?string $conditionsText,
            ?string $decisionComment,
            array $formData,
            bool $aiAssisted,
            array $aiSourceAttachmentIds,
            string $createdAt,
            bool $isOverride = false
        ): int {
            $id = $this->nextVoteId++;
            $utc = new DateTimeZone('UTC');
            $this->votes[$id] = new \App\Models\AppProcurementGateVote(
                id: $id,
                procurementId: $procurementId,
                gateInstanceId: $gateInstanceId,
                userId: $userId,
                onBehalfOfUserId: $onBehalfOfUserId,
                voteStatus: $voteStatus,
                conditionsText: $conditionsText,
                decisionComment: $decisionComment,
                formData: $formData,
                aiAssisted: $aiAssisted,
                aiSourceAttachmentIds: $aiSourceAttachmentIds,
                createdAt: new DateTimeImmutable($createdAt, $utc),
                voterName: 'Prüfer #' . $userId,
                onBehalfOfName: null,
                isOverride: $isOverride,
            );
            return $id;
        }

        public function findVotesByGateId(int $gateId): array
        {
            return array_values(array_filter(
                $this->votes,
                static fn(\App\Models\AppProcurementGateVote $v): bool => $v->gateInstanceId === $gateId
            ));
        }

        public function findVotesByProcurementId(int $procurementId): array
        {
            $gateIds = array_keys(array_filter(
                $this->gates,
                static fn(AppProcurementGateInstance $g): bool => $g->procurementId === $procurementId
            ));
            return array_values(array_filter(
                $this->votes,
                static fn(\App\Models\AppProcurementGateVote $v): bool => in_array($v->gateInstanceId, $gateIds, true)
            ));
        }

        public function countApprovalsForGate(int $gateId): int
        {
            $count = 0;
            foreach ($this->votes as $v) {
                if ($v->gateInstanceId === $gateId && $v->isApproval()) {
                    $count++;
                }
            }
            return $count;
        }

        public function hasUserVotedOnGate(int $gateId, int $userId): bool
        {
            foreach ($this->votes as $v) {
                if ($v->gateInstanceId === $gateId && ($v->userId === $userId || $v->onBehalfOfUserId === $userId)) {
                    return true;
                }
            }
            return false;
        }

        public function updateApprovalsCount(int $id, int $count, string $updatedAt, ?ProcurementGateStatus $status = null): void
        {
            $old = $this->gates[$id] ?? null;
            if ($old === null) return;
            $utc = new DateTimeZone('UTC');
            $this->gates[$id] = new AppProcurementGateInstance(
                id: $old->id, procurementId: $old->procurementId, stageKey: $old->stageKey, stageTitle: $old->stageTitle,
                stageOrder: $old->stageOrder, gateKey: $old->gateKey, gateTitle: $old->gateTitle, gateOrder: $old->gateOrder,
                dependsOnGateKeys: $old->dependsOnGateKeys, assigneeType: $old->assigneeType, assigneeValue: $old->assigneeValue,
                status: $status ?? $old->status, formSchema: $old->formSchema, formData: $old->formData,
                conditionsText: $old->conditionsText, decisionComment: $old->decisionComment, aiAssisted: $old->aiAssisted,
                aiSourceAttachmentIds: $old->aiSourceAttachmentIds, decidedByUserId: $old->decidedByUserId,
                onBehalfOfUserId: $old->onBehalfOfUserId, activatedAt: $old->activatedAt, decidedAt: $old->decidedAt,
                createdAt: $old->createdAt, updatedAt: new DateTimeImmutable($updatedAt, $utc),
                requiredApprovalsCount: $old->requiredApprovalsCount, approvalsReceivedCount: $count,
                slaTargetMinutes: $old->slaTargetMinutes, slaDueAt: $old->slaDueAt, isAdhoc: $old->isAdhoc,
                reopenedCount: $old->reopenedCount, decidedByName: $old->decidedByName, onBehalfOfName: $old->onBehalfOfName
            );
        }

        public function insertClarification(
            int $procurementId,
            int $gateInstanceId,
            int $requestedByUserId,
            ?int $targetUserId,
            string $question,
            ?string $dueAt,
            string $createdAt
        ): int {
            $id = $this->nextClarId++;
            $utc = new DateTimeZone('UTC');
            $this->clarifications[$id] = new \App\Models\AppProcurementClarification(
                id: $id,
                procurementId: $procurementId,
                gateInstanceId: $gateInstanceId,
                requestedByUserId: $requestedByUserId,
                targetUserId: $targetUserId,
                question: $question,
                dueAt: $dueAt !== null ? new DateTimeImmutable($dueAt, $utc) : null,
                status: 'open',
                answer: null,
                answeredByUserId: null,
                answeredAt: null,
                slaPauseMinutes: 0,
                createdAt: new DateTimeImmutable($createdAt, $utc),
                updatedAt: new DateTimeImmutable($createdAt, $utc),
                requestedByName: 'Prüfer #' . $requestedByUserId
            );
            return $id;
        }

        public function findClarificationById(int $id): ?\App\Models\AppProcurementClarification
        {
            return $this->clarifications[$id] ?? null;
        }

        public function findClarificationsByProcurementId(int $procurementId): array
        {
            return array_values(array_filter(
                $this->clarifications,
                static fn(\App\Models\AppProcurementClarification $c): bool => $c->procurementId === $procurementId
            ));
        }

        public function answerClarification(int $id, int $answeredByUserId, string $answer, int $slaPauseMinutes, string $answeredAt): void
        {
            $old = $this->clarifications[$id] ?? null;
            if ($old === null) return;
            $utc = new DateTimeZone('UTC');
            $this->clarifications[$id] = new \App\Models\AppProcurementClarification(
                id: $old->id,
                procurementId: $old->procurementId,
                gateInstanceId: $old->gateInstanceId,
                requestedByUserId: $old->requestedByUserId,
                targetUserId: $old->targetUserId,
                question: $old->question,
                dueAt: $old->dueAt,
                status: 'answered',
                answer: $answer,
                answeredByUserId: $answeredByUserId,
                answeredAt: new DateTimeImmutable($answeredAt, $utc),
                slaPauseMinutes: $slaPauseMinutes,
                createdAt: $old->createdAt,
                updatedAt: new DateTimeImmutable($answeredAt, $utc),
                requestedByName: $old->requestedByName,
                answeredByName: 'Antragsteller #' . $answeredByUserId
            );
        }

        public function reopenGate(int $id, int $reopenedByUserId, string $nowStr): void
        {
            $old = $this->gates[$id] ?? null;
            if ($old === null) return;
            $utc = new DateTimeZone('UTC');
            $this->gates[$id] = new AppProcurementGateInstance(
                id: $old->id, procurementId: $old->procurementId, stageKey: $old->stageKey, stageTitle: $old->stageTitle,
                stageOrder: $old->stageOrder, gateKey: $old->gateKey, gateTitle: $old->gateTitle, gateOrder: $old->gateOrder,
                dependsOnGateKeys: $old->dependsOnGateKeys, assigneeType: $old->assigneeType, assigneeValue: $old->assigneeValue,
                status: ProcurementGateStatus::PENDING, formSchema: $old->formSchema, formData: $old->formData,
                conditionsText: null, decisionComment: null, aiAssisted: $old->aiAssisted,
                aiSourceAttachmentIds: $old->aiSourceAttachmentIds, decidedByUserId: null,
                onBehalfOfUserId: null, activatedAt: new DateTimeImmutable($nowStr, $utc), decidedAt: null,
                createdAt: $old->createdAt, updatedAt: new DateTimeImmutable($nowStr, $utc),
                requiredApprovalsCount: $old->requiredApprovalsCount, approvalsReceivedCount: 0,
                slaTargetMinutes: $old->slaTargetMinutes, slaDueAt: null, isAdhoc: $old->isAdhoc,
                reopenedCount: $old->reopenedCount + 1, decidedByName: null, onBehalfOfName: null
            );
        }
    }
}

final class AppProcurementServiceTest
{
    private MockProcurementPdo $pdo;
    private InMemoryBlueprintRepo $blueprintRepo;
    private InMemoryProcurementRepo $procurementRepo;
    private InMemoryGateRepo $gateRepo;
    private InMemoryProcurementAuditRepo $auditRepo;
    private AppProcurementBlueprintService $blueprintService;
    private AppProcurementService $procurementService;
    private AppProcurementAiAssistantService $aiAssistantService;
    private AppProcurementPdfService $pdfService;

    public function runAll(): void
    {
        $this->setUp();
        $this->testBlueprintValidationRejectsCircularGateDependencies();

        $this->setUp();
        $this->testFullProcurementLifecycleWithAiDocumentAnalysisTransitionAndPdf();

        $this->setUp();
        $this->testQuorumVotingMultipleApproversRequired();

        $this->setUp();
        $this->testSelfApprovalBlockedForRequester();

        $this->setUp();
        $this->testClarificationLoopPausesAndResumesSla();

        $this->setUp();
        $this->testReopenGate();

        $this->setUp();
        $this->testAdhocGateInsertion();

        $this->setUp();
        $this->testDraftCreationAndSubsequentSubmission();

        $this->setUp();
        $this->testIrmPositionFullLabelResolutionInPdf();

        $this->setUp();
        $this->testPhase0TriageApprovalAndOwnerAcceptanceGateCascading();

        $this->setUp();
        $this->testDraftResumptionAndIntakeEditWizard();

        $this->setUp();
        $this->testBlueprintAndProcurementTargetCiTypeMappingAndTransition();

        $this->setUp();
        $this->testEvaluateGateConditionExtendedOperators();

        $this->setUp();
        $this->testGovernanceFormSchemaCustomizationAndCloning();

        $this->setUp();
        $this->testReassignGate();

        $this->setUp();
        $this->testThreeApplicationRolesInBlueprintAndProcurementDossier();

        $this->setUp();
        $this->testTransitionArtifactLinksPointToDecoupledChangeAndLicenseRoutes();

        echo "AppProcurementServiceTest: Alle Tests erfolgreich bestanden." . PHP_EOL;
    }

    private function setUp(): void
    {
        $this->pdo             = new MockProcurementPdo();
        $this->blueprintRepo   = new InMemoryBlueprintRepo();
        $this->procurementRepo = new InMemoryProcurementRepo();
        $this->gateRepo        = new InMemoryGateRepo();
        $this->auditRepo       = new InMemoryProcurementAuditRepo();
        $this->pdfService      = new AppProcurementPdfService();

        $this->blueprintService = new AppProcurementBlueprintService(
            $this->pdo,
            $this->blueprintRepo,
            $this->auditRepo
        );

        $this->procurementService = new AppProcurementService(
            $this->pdo,
            $this->procurementRepo,
            $this->gateRepo,
            $this->blueprintRepo,
            $this->auditRepo,
            new ProcurementDocumentExtractorService(),
            $this->pdfService,
            null,
            sys_get_temp_dir() . '/serviceanker_proc_test_' . getmypid()
        );

        $clock = new \App\Core\SystemClock();
        $aiTaskRepo = new class($this->pdo) extends AiTaskConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function ensureDefaultTasksExist(): void {}
            public function findByTask(AiTask $task): ?AiTaskConfiguration { return null; }
        };
        $llmGlobalRepo = new class($this->pdo) extends LlmConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findConfig(): ?LlmConfiguration {
                return LlmConfiguration::fromDatabaseRow([
                    'id' => 1,
                    'is_enabled' => 1,
                    'provider' => 'ollama',
                    'api_url' => 'http://localhost:11434',
                    'model_name' => 'llama3.2',
                ]);
            }
        };
        $moduleService = new class($this->pdo) extends ModuleManagementService {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function isEnabled(\App\Enums\SystemModule|string $module): bool { return true; }
        };
        $mockAiConfig = new AiConfigurationService(
            $this->pdo,
            $aiTaskRepo,
            $llmGlobalRepo,
            new OllamaClient(),
            new AuditLoggerService($this->auditRepo, $clock),
            $moduleService,
            $clock
        );

        $mockScRepo = new class($this->pdo) extends ServiceCenterRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findById(int $id): ?\App\Models\ServiceCenter {
                return new \App\Models\ServiceCenter(
                    id: $id,
                    slug: 'it',
                    codePrefix: 'IT',
                    name: 'IT Service Center',
                    isConfidential: false,
                    isActive: true,
                    aiEnabled: true,
                );
            }
            public function findAllActive(): array {
                return [$this->findById(1)];
            }
        };

        $this->aiAssistantService = new AppProcurementAiAssistantService(
            $this->pdo,
            $mockAiConfig,
            $this->procurementRepo,
            $mockScRepo
        );
    }

    private function assertTrue(bool $cond, string $msg = 'Assertion failed'): void
    {
        if (!$cond) {
            throw new RuntimeException($msg);
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $msg = ''): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(($msg !== '' ? $msg . ': ' : '') . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }

    private function assertFalse(bool $cond, string $msg = 'Assertion failed'): void
    {
        if ($cond) {
            throw new RuntimeException($msg);
        }
    }

    private function assertNotNull(mixed $val, string $msg = 'Value is null'): void
    {
        if ($val === null) {
            throw new RuntimeException($msg);
        }
    }

    private function assertNull(mixed $val, string $msg = 'Value is not null'): void
    {
        if ($val !== null) {
            throw new RuntimeException($msg . ': ' . var_export($val, true));
        }
    }

    private function passPhase0TriageAndAcceptance(int $procurementId, int $actorUserId = 2): void
    {
        $gates = $this->procurementService->getGatesForRequest($procurementId);
        $triageGate = null;
        $boGate = null;
        $faGate = null;
        $toGate = null;
        foreach ($gates as $g) {
            if ($g->gateKey === 'gate_triage_sc') {
                $triageGate = $g;
            } elseif ($g->gateKey === 'gate_acceptance_business_owner') {
                $boGate = $g;
            } elseif ($g->gateKey === 'gate_acceptance_functional_admin') {
                $faGate = $g;
            } elseif ($g->gateKey === 'gate_acceptance_technical_owner') {
                $toGate = $g;
            }
        }

        if ($triageGate !== null && $triageGate->status === ProcurementGateStatus::PENDING) {
            $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
                procurementId: $procurementId,
                gateInstanceId: $triageGate->id,
                actorUserId: $actorUserId,
                decisionStatus: ProcurementGateStatus::APPROVED,
                formData: ['triage_assessment' => 'Vollständigkeit und Zuständigkeit geprüft. Freigabe erteilt.'],
                conditionsText: null,
                decisionComment: 'Triage durch Service-Center freigegeben',
            ));
        }

        if ($boGate !== null) {
            $refreshed = $this->gateRepo->findById($boGate->id);
            if ($refreshed !== null && $refreshed->status === ProcurementGateStatus::PENDING) {
                $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
                    procurementId: $procurementId,
                    gateInstanceId: $refreshed->id,
                    actorUserId: $actorUserId,
                    decisionStatus: ProcurementGateStatus::APPROVED,
                    formData: ['owner_consent' => 'Zustimmung als Fachverantwortlicher erteilt'],
                    conditionsText: null,
                    decisionComment: 'Fachverantwortung übernommen',
                ));
            }
        }

        if ($faGate !== null) {
            $refreshed = $this->gateRepo->findById($faGate->id);
            if ($refreshed !== null && $refreshed->status === ProcurementGateStatus::PENDING) {
                $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
                    procurementId: $procurementId,
                    gateInstanceId: $refreshed->id,
                    actorUserId: $actorUserId,
                    decisionStatus: ProcurementGateStatus::APPROVED,
                    formData: ['functional_consent' => 'Zustimmung als fachliche Administration erteilt'],
                    conditionsText: null,
                    decisionComment: 'Fachliche Administration übernommen',
                ));
            }
        }

        if ($toGate !== null) {
            $refreshed = $this->gateRepo->findById($toGate->id);
            if ($refreshed !== null && $refreshed->status === ProcurementGateStatus::PENDING) {
                $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
                    procurementId: $procurementId,
                    gateInstanceId: $refreshed->id,
                    actorUserId: $actorUserId,
                    decisionStatus: ProcurementGateStatus::APPROVED,
                    formData: ['tech_consent' => 'Zustimmung zur technischen Betreuung erteilt'],
                    conditionsText: null,
                    decisionComment: 'Technische Betreuung übernommen',
                ));
            }
        }
    }

    public function testBlueprintValidationRejectsCircularGateDependencies(): void
    {
        $caught = false;
        try {
            $dto = new SaveProcurementBlueprintDto(
                id: null,
                name: 'Zyklischer Prozess',
                slug: 'cyclic-bp',
                description: null,
                icon: 'layers',
                intakeFormSchema: [],
                stagesDefinition: [
                    [
                        'stage_key' => 's1',
                        'title' => 'Phase 1',
                        'gates' => [
                            [
                                'gate_key' => 'gate_a',
                                'title' => 'Gate A',
                                'depends_on_gate_keys' => ['gate_b'],
                                'form_schema' => [],
                            ],
                            [
                                'gate_key' => 'gate_b',
                                'title' => 'Gate B',
                                'depends_on_gate_keys' => ['gate_a'],
                                'form_schema' => [],
                            ],
                        ],
                    ],
                ],
                pdfConfig: [],
                defaultServiceCenterId: 1,
                isActive: true,
            );

            $this->blueprintService->saveBlueprint($dto, 1);
        } catch (ValidationException $e) {
            $caught = str_contains($e->getMessage(), 'Zyklische Gate-Abhängigkeit');
        }

        $this->assertTrue($caught, 'Zyklische Gate-Abhängigkeiten müssen mit ValidationException abgewiesen werden.');
    }

    public function testFullProcurementLifecycleWithAiDocumentAnalysisTransitionAndPdf(): void
    {
        // 1. Blueprint mit bedingten und abhängigen Gates (DAG) speichern
        $bpDto = new SaveProcurementBlueprintDto(
            id: null,
            name: 'Enterprise SaaS Onboarding',
            slug: 'enterprise-saas',
            description: 'Mehrstufiger Prüfprozess',
            icon: 'layers',
            intakeFormSchema: [
                [
                    'key' => 'processes_personal_data',
                    'label' => 'Personenbezogene Daten (DSGVO)?',
                    'type' => 'select',
                    'required' => true,
                    'options' => [
                        ['value' => 'no', 'label' => 'Nein'],
                        ['value' => 'yes_standard', 'label' => 'Ja'],
                    ],
                ],
            ],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1',
                    'title' => 'Phase 1: Architektur',
                    'gates' => [
                        [
                            'gate_key' => 'gate_arch',
                            'title' => 'Enterprise Architecture',
                            'assignee_type' => 'role',
                            'assignee_value' => 'agent',
                            'required' => true,
                            'depends_on_gate_keys' => [],
                            'form_schema' => [
                                ['key' => 'arch_ok', 'label' => 'Architekturkonform?', 'type' => 'select', 'required' => true],
                            ],
                        ],
                    ],
                ],
                [
                    'stage_key' => 'stage_2',
                    'title' => 'Phase 2: Compliance (ISB & DSB)',
                    'gates' => [
                        [
                            'gate_key' => 'gate_isb',
                            'title' => 'Informationssicherheit (ISB) & TOM-Prüfung',
                            'assignee_type' => 'role',
                            'assignee_value' => 'revisor',
                            'required' => true,
                            'depends_on_gate_keys' => ['gate_arch'],
                            'preferred_document_categories' => ['toms_security'],
                            'form_schema' => [
                                [
                                    'key' => 'toms_evaluated',
                                    'label' => 'Bewertung der TOMs',
                                    'type' => 'select',
                                    'required' => true,
                                    'options' => [
                                        'complete' => 'TOMs vollständig',
                                        'incomplete' => 'Unvollständig',
                                    ],
                                ],
                                [
                                    'key' => 'encryption_standard',
                                    'label' => 'Verschlüsselung laut TOMs',
                                    'type' => 'text',
                                    'required' => true,
                                ],
                                [
                                    'key' => 'hosting_location',
                                    'label' => 'Hosting-Standort',
                                    'type' => 'text',
                                    'required' => true,
                                ],
                            ],
                        ],
                        [
                            'gate_key' => 'gate_dsb',
                            'title' => 'Datenschutz (DSB)',
                            'assignee_type' => 'role',
                            'assignee_value' => 'revisor',
                            'required' => true,
                            'depends_on_gate_keys' => ['gate_arch'],
                            'condition' => [
                                'field' => 'intake.processes_personal_data',
                                'operator' => 'neq',
                                'value' => 'no',
                            ],
                            'form_schema' => [
                                ['key' => 'dsb_avv', 'label' => 'AVV Status', 'type' => 'text', 'required' => true],
                            ],
                        ],
                    ],
                ],
            ],
            pdfConfig: [
                'include_intake' => true,
                'include_gate_details' => true,
                'include_conditions_summary' => true,
                'include_signature_block' => true,
                'footer_text' => 'ServiceAnker Revisions-PDF',
            ],
            defaultServiceCenterId: 1,
            isActive: true,
        );

        $blueprint = $this->blueprintService->saveBlueprint($bpDto, 1);
        $this->assertTrue($blueprint->id > 0);

        // 1b. Blueprint klonen testen (inkl. eindeutiger Slug-Generierung -copy / -copy-2)
        $clonedBp1 = $this->blueprintService->cloneBlueprint($blueprint->id, 1);
        $this->assertTrue($clonedBp1->id > $blueprint->id);
        $this->assertSame('enterprise-saas-copy', $clonedBp1->slug);
        $this->assertSame('Enterprise SaaS Onboarding (Kopie)', $clonedBp1->name);
        $this->assertSame(count($blueprint->stagesDefinition), count($clonedBp1->stagesDefinition));

        $clonedBp2 = $this->blueprintService->cloneBlueprint($blueprint->id, 1);
        $this->assertSame('enterprise-saas-copy-2', $clonedBp2->slug);
        $this->assertSame('Enterprise SaaS Onboarding (Kopie 2)', $clonedBp2->name);

        // 2. Beschaffungsantrag einreichen (ohne personenbezogene Daten -> DSB-Gate muss automatisch SKIPPED_BY_CONDITION werden!)
        $reqDto = new CreateProcurementRequestDto(
            blueprintId: $blueprint->id,
            title: 'Einführung Cloud-Whiteboard für Architektur-Workshops',
            applicationName: 'CollabBoard Enterprise',
            vendorName: 'CollabSystems GmbH',
            targetVersion: '2026.4',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            requesterUserId: 1,
            businessOwnerUserId: 1,
            functionalAdminUserId: 1,
            technicalOwnerUserId: 2,
            serviceCenterId: 1,
            costCenter: 'KST-9000',
            estimatedUsersCount: 75,
            estimatedOneTimeCost: 1500.00,
            estimatedAnnualCost: 9000.00,
            currency: 'EUR',
            intakeData: [
                'processes_personal_data' => 'no',
            ],
            submitImmediately: true,
        );

        $request = $this->procurementService->createRequest($reqDto);
        $this->assertSame(ProcurementStatus::IN_REVIEW, $request->status);
        $this->assertSame(28500.00, $request->calculateThreeYearTco());

        $gates = $this->procurementService->getGatesForRequest($request->id);
        $this->assertSame(7, count($gates));

        $triageGate = $this->gateRepo->findByKey($request->id, 'gate_triage_sc');
        $this->assertNotNull($triageGate);
        $this->assertSame(ProcurementGateStatus::PENDING, $triageGate->status);

        $boGate = $this->gateRepo->findByKey($request->id, 'gate_acceptance_business_owner');
        $this->assertNotNull($boGate);
        $this->assertSame(ProcurementGateStatus::LOCKED, $boGate->status);

        $faGate = $this->gateRepo->findByKey($request->id, 'gate_acceptance_functional_admin');
        $this->assertNotNull($faGate);
        $this->assertSame(ProcurementGateStatus::LOCKED, $faGate->status);

        $toGate = $this->gateRepo->findByKey($request->id, 'gate_acceptance_technical_owner');
        $this->assertNotNull($toGate);
        $this->assertSame(ProcurementGateStatus::LOCKED, $toGate->status);

        $archGate = $this->gateRepo->findByKey($request->id, 'gate_arch');
        $this->assertNotNull($archGate);
        $this->assertSame(ProcurementGateStatus::LOCKED, $archGate->status);

        $isbGate = $this->gateRepo->findByKey($request->id, 'gate_isb');
        $this->assertNotNull($isbGate);
        $this->assertSame(ProcurementGateStatus::LOCKED, $isbGate->status);

        $dsbGate = $this->gateRepo->findByKey($request->id, 'gate_dsb');
        $this->assertNotNull($dsbGate);
        $this->assertSame(ProcurementGateStatus::SKIPPED_BY_CONDITION, $dsbGate->status);

        // Phase 0: Triage & Rollen-Zustimmung durchlaufen -> schaltet Phase 1 frei!
        $this->passPhase0TriageAndAcceptance($request->id, 2);

        $archGate = $this->gateRepo->findByKey($request->id, 'gate_arch');
        $this->assertSame(ProcurementGateStatus::PENDING, $archGate->status);

        // 3. Hersteller-TOMs hochladen & KI-Analyse für das ISB-Gate testen
        $tmpTomFile = tempnam(sys_get_temp_dir(), 'tom_test_');
        file_put_contents(
            $tmpTomFile,
            "Technische und Organisatorische Maßnahmen (TOMs) CollabBoard Enterprise:\n" .
            "Verschlüsselung: Alle Datenübertragungen erfolgen über TLS 1.3, Ruhedaten werden mit AES-256 verschlüsselt.\n" .
            "Zutrittskontrolle: ISO/IEC 27001 zertifiziertes Rechenzentrum in Frankfurt am Main (EU/EWR).\n" .
            "Authentifizierung: SAML 2.0 Single Sign-On und Multi-Faktor-Authentifizierung (MFA)."
        );

        $uploadedTom = $this->procurementService->uploadAttachment(
            new UploadProcurementAttachmentDto(
                procurementId: $request->id,
                gateInstanceId: null,
                uploadedByUserId: 1,
                documentCategory: ProcurementDocumentCategory::TOMS_SECURITY,
                originalFilename: 'Hersteller_TOMs_CollabBoard_2026.txt',
                tmpFilePath: $tmpTomFile,
                mimeType: 'text/plain',
                fileSizeBytes: (int) filesize($tmpTomFile),
            )
        );
        @unlink($tmpTomFile);

        $this->assertTrue($uploadedTom->hasExtractedText());
        $this->assertTrue(str_contains((string) $uploadedTom->extractedText, 'AES-256'));

        // 4. Gate 1 (Architektur) freigeben -> entsperrt automatisch Gate 2 (ISB) via DAG!
        $this->procurementService->submitGateDecision(
            new SubmitGateDecisionDto(
                procurementId: $request->id,
                gateInstanceId: $archGate->id,
                actorUserId: 2,
                decisionStatus: ProcurementGateStatus::APPROVED,
                formData: ['arch_ok' => 'Ja, passt in Zielarchitektur'],
                conditionsText: null,
                decisionComment: 'Keine Überschneidung im Portfolio.',
                aiAssisted: false,
                aiSourceAttachmentIds: [],
            )
        );

        $isbGate = $this->gateRepo->findByKey($request->id, 'gate_isb');
        $this->assertSame(ProcurementGateStatus::PENDING, $isbGate->status);

        // 5. KI-Assistent wertet die hochgeladenen TOMs gezielt für das ISB-Gate aus
        $aiPrefill = $this->aiAssistantService->analyzeDocumentsForSchema(
            new AnalyzeProcurementDocumentsRequestDto(
                procurementId: $request->id,
                blueprintId: null,
                gateInstanceId: $isbGate->id,
                targetContext: 'gate:gate_isb',
                targetFormSchema: $isbGate->formSchema,
                attachmentIds: [$uploadedTom->id],
            )
        );
        $this->assertTrue($aiPrefill->success);
        $this->assertSame('complete', $aiPrefill->suggestedFields['toms_evaluated'] ?? null);
        $this->assertTrue(str_contains((string) ($aiPrefill->suggestedFields['encryption_standard'] ?? ''), 'AES-256'));
        $this->assertSame('eu_eea', $aiPrefill->suggestedFields['hosting_location'] ?? null);
        $this->assertTrue(in_array($uploadedTom->id, $aiPrefill->usedAttachmentIds, true));

        // 6. ISB gibt Gate 2 mit verbindlichen Betriebsauflagen frei
        $afterIsb = $this->procurementService->submitGateDecision(
            new SubmitGateDecisionDto(
                procurementId: $request->id,
                gateInstanceId: $isbGate->id,
                actorUserId: 2,
                decisionStatus: ProcurementGateStatus::APPROVED_WITH_CONDITIONS,
                formData: $aiPrefill->suggestedFields,
                conditionsText: 'Verpflichtende Anbindung an zentrales SAML-2.0 IdP & MFA vor Produktivsetzung.',
                decisionComment: 'TOMs durch ISB geprüft und bestätigt.',
                aiAssisted: true,
                aiSourceAttachmentIds: $aiPrefill->usedAttachmentIds,
            )
        );

        // Da alle Pflicht-Gates nun abgeschlossen sind (Arch=APPROVED, ISB=APPROVED_WITH_CONDITIONS, DSB=SKIPPED_BY_CONDITION),
        // muss das Gesamtverfahren automatisch auf APPROVED_WITH_CONDITIONS wechseln!
        $this->assertSame(ProcurementStatus::APPROVED_WITH_CONDITIONS, $afterIsb->status);

        // 7. 1-Klick Go-Live Transition ausführen (erzeugt CMDB-CI, SAM-Vertrag, Lizenzpool, Rollout-Change & Abschluss-PDF)
        $transitioned = $this->procurementService->executeTransition(
            new ExecuteProcurementTransitionDto(
                procurementId: $afterIsb->id,
                actorUserId: 2,
                createCmdbCi: true,
                cmdbCriticality: 'high',
                createSamContract: true,
                contractCancellationDays: 90,
                contractRenewalMonths: 12,
                createSamLicensePool: true,
                licenseMetric: 'named_user',
                createRolloutChange: true,
                transitionNotes: 'Initiales Onboarding abgeschlossen.',
            )
        );

        $this->assertSame(ProcurementStatus::COMPLETED, $transitioned->status);
        $this->assertTrue($transitioned->linkedCmdbCiId !== null && $transitioned->linkedCmdbCiId > 0);
        $this->assertTrue($transitioned->linkedContractId !== null && $transitioned->linkedContractId > 0);
        $this->assertTrue($transitioned->linkedLicenseId !== null && $transitioned->linkedLicenseId > 0);
        $this->assertTrue($transitioned->linkedChangeTicketId !== null && $transitioned->linkedChangeTicketId > 0);
        $this->assertSame(64, strlen((string) $transitioned->finalPdfSha256));

        $allQueries = implode("\n", $this->pdo->queries);
        $this->assertTrue(str_contains($allQueries, '(ci_number, name, type, status, owner_id, attributes, created_at, updated_at)'));
        $this->assertTrue(str_contains($allQueries, '(name, publisher, license_model, total_quantity, contract_id, expiry_date, created_at, updated_at)'));
        $this->assertTrue(str_contains($allQueries, 'service_center_id, requester_id, assigned_user_id'));

        // 8. Mehrseitiges Revisions-PDF Dossier direkt prüfen
        $finalGates = $this->procurementService->getGatesForRequest($transitioned->id);
        $finalAttachments = $this->procurementService->getAttachmentsForRequest($transitioned->id);
        $pdfBytes = $this->pdfService->generateDossierPdf($transitioned, $finalGates, $finalAttachments);

        $this->assertTrue(str_starts_with($pdfBytes, '%PDF-1.4'));
        $this->assertTrue(str_contains($pdfBytes, 'CollabBoard Enterprise'));
        $this->assertTrue(str_contains($pdfBytes, 'SAML-2.0 IdP'));
        $this->assertTrue(str_contains($pdfBytes, 'Change-ID #' . $transitioned->linkedChangeTicketId));
        $this->assertTrue(str_contains($pdfBytes, '%%EOF'));

        $transitionAudit = null;
        foreach ($this->auditRepo->logs as $rec) {
            if ($rec->action === 'procurement.transition.executed') {
                $transitionAudit = $rec;
            }
        }
        $this->assertNotNull($transitionAudit);
        $this->assertSame($transitioned->linkedChangeTicketId, $transitionAudit->newValues['linked_change_id'] ?? null);
    }

    public function testQuorumVotingMultipleApproversRequired(): void
    {
        // Erzeuge Blueprint mit einem Gate, das 2 Freigabestimmen erfordert
        $bp = $this->blueprintService->saveBlueprint(new SaveProcurementBlueprintDto(
            id: null,
            name: 'Dual Approval Blueprint',
            slug: 'dual-approval',
            description: 'Vier-Augen-Prinzip',
            icon: 'shield',
            intakeFormSchema: [],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1',
                    'title' => 'Sicherheitsprüfung',
                    'gates' => [
                        [
                            'gate_key' => 'gate_security',
                            'title' => 'Sicherheits- & ISB-Freigabe',
                            'assignee_type' => 'role',
                            'assignee_value' => 'revisor',
                            'required_approvals_count' => 2,
                            'depends_on_gate_keys' => [],
                            'condition' => null,
                            'form_schema' => [],
                        ],
                    ],
                ],
            ],
            pdfConfig: [],
            defaultServiceCenterId: 1,
            isActive: true,
        ));

        // Starte Beschaffung (Antragsteller = User 10)
        $req = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId: $bp->id,
            title: 'SaaS Tool Beschaffung',
            applicationName: 'SecureTool',
            vendorName: 'SecCorp',
            targetVersion: '2.0',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            requesterUserId: 10,
            serviceCenterId: 1,
            submitImmediately: true,
        ));

        // Phase 0 (Triage & Owner Acceptance) durchlaufen, damit das Security-Gate aktiv wird
        $this->passPhase0TriageAndAcceptance($req->id, 2);

        $secGate = $this->gateRepo->findByKey($req->id, 'gate_security');
        $this->assertNotNull($secGate);
        $this->assertSame(2, $secGate->requiredApprovalsCount);
        $this->assertSame(0, $secGate->approvalsReceivedCount);
        $this->assertSame(ProcurementGateStatus::PENDING, $secGate->status);

        // 1. Erste Stimme von User 20 -> Quorum noch nicht erreicht -> Status IN_PROGRESS
        $afterVote1 = $this->procurementService->submitGateVote(new \App\DTOs\Procurement\SubmitGateVoteDto(
            procurementId: $req->id,
            gateInstanceId: $secGate->id,
            actorUserId: 20,
            voteStatus: ProcurementGateStatus::APPROVED,
            decisionComment: 'ISB Freigabe erteilt'
        ));

        $secGateAfter1 = $this->gateRepo->findById($secGate->id);
        $this->assertSame(1, $secGateAfter1->approvalsReceivedCount);
        $this->assertSame(ProcurementGateStatus::IN_PROGRESS, $secGateAfter1->status);
        $this->assertSame(ProcurementStatus::IN_REVIEW, $afterVote1->status);

        // Dublettenprüfung: User 20 darf nicht nochmals stimmen
        $caughtDup = false;
        try {
            $this->procurementService->submitGateVote(new \App\DTOs\Procurement\SubmitGateVoteDto(
                procurementId: $req->id,
                gateInstanceId: $secGate->id,
                actorUserId: 20,
                voteStatus: ProcurementGateStatus::APPROVED,
            ));
        } catch (ValidationException $e) {
            $caughtDup = true;
            $this->assertTrue(str_contains($e->getMessage(), 'bereits eine Stimme abgegeben'));
        }
        $this->assertTrue($caughtDup);

        // 2. Zweite Stimme von User 21 -> Quorum erreicht! -> Status APPROVED
        $afterVote2 = $this->procurementService->submitGateVote(new \App\DTOs\Procurement\SubmitGateVoteDto(
            procurementId: $req->id,
            gateInstanceId: $secGate->id,
            actorUserId: 21,
            voteStatus: ProcurementGateStatus::APPROVED,
            decisionComment: 'CISO Zweitfreigabe erteilt'
        ));

        $secGateAfter2 = $this->gateRepo->findById($secGate->id);
        $this->assertSame(2, $secGateAfter2->approvalsReceivedCount);
        $this->assertSame(ProcurementGateStatus::APPROVED, $secGateAfter2->status);
        $this->assertSame(ProcurementStatus::APPROVED, $afterVote2->status);

        $votes = $this->procurementService->getVotesForGate($secGate->id);
        $this->assertSame(2, count($votes));
    }

    public function testSelfApprovalBlockedForRequester(): void
    {
        $bp = $this->blueprintService->saveBlueprint(new SaveProcurementBlueprintDto(
            id: null,
            name: 'Self Approval Test BP',
            slug: 'self-approval-bp',
            description: 'Test',
            icon: 'shield',
            intakeFormSchema: [],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1',
                    'title' => 'Prüfung',
                    'gates' => [
                        [
                            'gate_key' => 'gate_approval',
                            'title' => 'Freigabe',
                            'assignee_type' => 'role',
                            'assignee_value' => 'agent',
                            'required_approvals_count' => 1,
                            'depends_on_gate_keys' => [],
                            'condition' => null,
                            'form_schema' => [],
                        ],
                    ],
                ],
            ],
            pdfConfig: [],
            defaultServiceCenterId: 1,
            isActive: true,
        ));

        // Antragsteller ist User 10
        $req = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId: $bp->id,
            title: 'Eigenantrag',
            applicationName: 'ToolX',
            vendorName: 'VendorX',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            requesterUserId: 10,
            serviceCenterId: 1,
            submitImmediately: true,
        ));

        $this->passPhase0TriageAndAcceptance($req->id, 2);
        $gate = $this->gateRepo->findByKey($req->id, 'gate_approval');
        $this->assertNotNull($gate);

        $caught = false;
        try {
            $this->procurementService->submitGateVote(new \App\DTOs\Procurement\SubmitGateVoteDto(
                procurementId: $req->id,
                gateInstanceId: $gate->id,
                actorUserId: 10, // Selber Benutzer wie requesterUserId!
                voteStatus: ProcurementGateStatus::APPROVED,
            ));
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertTrue(str_contains($e->getMessage(), 'Selbstfreigabe nicht zulässig'));
        }
        $this->assertTrue($caught);
    }

    public function testClarificationLoopPausesAndResumesSla(): void
    {
        $bp = $this->blueprintService->saveBlueprint(new SaveProcurementBlueprintDto(
            id: null,
            name: 'Clarification BP',
            slug: 'clarification-bp',
            description: 'Test',
            icon: 'help-circle',
            intakeFormSchema: [],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1',
                    'title' => 'Prüfphase',
                    'gates' => [
                        [
                            'gate_key' => 'gate_data_privacy',
                            'title' => 'Datenschutz (DSB)',
                            'assignee_type' => 'role',
                            'assignee_value' => 'revisor',
                            'required_approvals_count' => 1,
                            'depends_on_gate_keys' => [],
                            'condition' => null,
                            'form_schema' => [],
                        ],
                    ],
                ],
            ],
            pdfConfig: [],
            defaultServiceCenterId: 1,
            isActive: true,
        ));

        $req = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId: $bp->id,
            title: 'SaaS Onboarding',
            applicationName: 'CRM Tool',
            vendorName: 'Vendor Y',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            requesterUserId: 5,
            serviceCenterId: 1,
            submitImmediately: true,
        ));

        $this->passPhase0TriageAndAcceptance($req->id, 2);
        $gate = $this->gateRepo->findByKey($req->id, 'gate_data_privacy');
        $this->assertNotNull($gate);

        // 1. DSB stellt Rückfrage -> SLA wird pausiert
        $afterClarRequest = $this->procurementService->requestClarification(new \App\DTOs\Procurement\RequestClarificationDto(
            procurementId: $req->id,
            gateInstanceId: $gate->id,
            actorUserId: 30,
            question: 'Liegt eine AVV-Ergänzung für Datentransfers in Drittländer vor?'
        ));

        $this->assertSame(ProcurementStatus::CLARIFICATION_NEEDED, $afterClarRequest->status);
        $this->assertTrue($afterClarRequest->isSlaPaused());
        $this->assertNotNull($afterClarRequest->slaPausedAt);

        $gateAfterClar = $this->gateRepo->findById($gate->id);
        $this->assertSame(ProcurementGateStatus::CLARIFICATION_REQUESTED, $gateAfterClar->status);

        $clars = $this->procurementService->getClarificationsForRequest($req->id);
        $this->assertSame(1, count($clars));
        $this->assertFalse($clars[0]->isAnswered());

        // 2. Antragsteller (User 5) beantwortet die Rückfrage -> SLA wird fortgesetzt
        $afterAnswer = $this->procurementService->answerClarification(new \App\DTOs\Procurement\AnswerClarificationDto(
            clarificationId: $clars[0]->id,
            actorUserId: 5,
            answer: 'Ja, Standardvertragsklauseln (SCCs) mit TIA wurden beigefügt.'
        ));

        $this->assertFalse($afterAnswer->isSlaPaused());
        $this->assertNull($afterAnswer->slaPausedAt);
        $this->assertSame(ProcurementStatus::IN_REVIEW, $afterAnswer->status);

        $gateAfterAns = $this->gateRepo->findById($gate->id);
        $this->assertSame(ProcurementGateStatus::PENDING, $gateAfterAns->status);

        $updatedClars = $this->procurementService->getClarificationsForRequest($req->id);
        $this->assertTrue($updatedClars[0]->isAnswered());
        $this->assertSame('Ja, Standardvertragsklauseln (SCCs) mit TIA wurden beigefügt.', $updatedClars[0]->answer);
    }

    public function testReopenGate(): void
    {
        $bp = $this->blueprintService->saveBlueprint(new SaveProcurementBlueprintDto(
            id: null,
            name: 'Reopen BP',
            slug: 'reopen-bp',
            description: 'Test',
            icon: 'refresh-cw',
            intakeFormSchema: [],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1',
                    'title' => 'Phase 1',
                    'gates' => [
                        [
                            'gate_key' => 'gate_it_sec',
                            'title' => 'IT-Security',
                            'assignee_type' => 'role',
                            'assignee_value' => 'revisor',
                            'required_approvals_count' => 1,
                            'depends_on_gate_keys' => [],
                            'condition' => null,
                            'form_schema' => [],
                        ],
                    ],
                ],
            ],
            pdfConfig: [],
            defaultServiceCenterId: 1,
            isActive: true,
        ));

        $req = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId: $bp->id,
            title: 'Procurement Reopen Test',
            applicationName: 'SecGateApp',
            vendorName: 'SecCorp',
            deploymentModel: ApplicationDeploymentModel::ON_PREMISE,
            requesterUserId: 8,
            serviceCenterId: 1,
            submitImmediately: true,
        ));

        $this->passPhase0TriageAndAcceptance($req->id, 2);
        $gate = $this->gateRepo->findByKey($req->id, 'gate_it_sec');
        $this->assertNotNull($gate);

        // Freigabe erteilen
        $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
            procurementId: $req->id,
            gateInstanceId: $gate->id,
            actorUserId: 40,
            decisionStatus: ProcurementGateStatus::APPROVED,
        ));

        $approvedGate = $this->gateRepo->findById($gate->id);
        $this->assertSame(ProcurementGateStatus::APPROVED, $approvedGate->status);

        // Wiedereröffnung (Reopening) auslösen
        $afterReopen = $this->procurementService->reopenGate(new \App\DTOs\Procurement\ReopenGateDto(
            procurementId: $req->id,
            gateInstanceId: $gate->id,
            actorUserId: 40,
            reason: 'Schwachstelle CVE-2026-9999 im Hersteller-Produkt bekannt geworden.'
        ));

        $reopenedGate = $this->gateRepo->findById($gate->id);
        $this->assertSame(ProcurementGateStatus::PENDING, $reopenedGate->status);
        $this->assertSame(1, $reopenedGate->reopenedCount);
        $this->assertSame(ProcurementStatus::IN_REVIEW, $afterReopen->status);
    }

    public function testAdhocGateInsertion(): void
    {
        $bp = $this->blueprintService->saveBlueprint(new SaveProcurementBlueprintDto(
            id: null,
            name: 'Adhoc BP',
            slug: 'adhoc-bp',
            description: 'Test',
            icon: 'plus',
            intakeFormSchema: [],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1',
                    'title' => 'Initial Phase',
                    'gates' => [
                        [
                            'gate_key' => 'gate_initial',
                            'title' => 'Vorprüfung',
                            'assignee_type' => 'role',
                            'assignee_value' => 'agent',
                            'required_approvals_count' => 1,
                            'depends_on_gate_keys' => [],
                            'condition' => null,
                            'form_schema' => [],
                        ],
                    ],
                ],
            ],
            pdfConfig: [],
            defaultServiceCenterId: 1,
            isActive: true,
        ));

        $req = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId: $bp->id,
            title: 'Ad-hoc Gate Test',
            applicationName: 'CustomSoftware',
            vendorName: 'Vendor Custom',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            requesterUserId: 8,
            serviceCenterId: 1,
            submitImmediately: true,
        ));

        $this->passPhase0TriageAndAcceptance($req->id, 2);

        $initialGates = $this->procurementService->getGatesForRequest($req->id);
        $this->assertSame(5, count($initialGates)); // 4 Phase 0 + 1 initial gate

        // Füge dynamisch ein Ad-hoc Gate für den Betriebsrat ein
        $afterAdhoc = $this->procurementService->insertAdhocGate(new \App\DTOs\Procurement\InsertAdhocGateDto(
            procurementId: $req->id,
            actorUserId: 1,
            gateTitle: 'Betriebsrat (BR) Mitbestimmungsprüfung',
            stageKey: 'stage_1',
            insertAfterGateKey: 'gate_initial',
            assigneeType: 'role',
            assigneeValue: 'works_council',
            requiredApprovalsCount: 2,
            slaTargetMinutes: 2880
        ));

        $gatesAfterAdhoc = $this->procurementService->getGatesForRequest($req->id);
        $this->assertSame(6, count($gatesAfterAdhoc));

        $adhocGate = null;
        foreach ($gatesAfterAdhoc as $g) {
            if ($g->isAdhoc) {
                $adhocGate = $g;
                break;
            }
        }
        $this->assertNotNull($adhocGate);
        $this->assertTrue($adhocGate->isAdhoc);
        $this->assertSame('Betriebsrat (BR) Mitbestimmungsprüfung', $adhocGate->gateTitle);
        $this->assertSame(2, $adhocGate->requiredApprovalsCount);
        $this->assertSame(2880, $adhocGate->slaTargetMinutes);
        $this->assertSame(['gate_initial'], $adhocGate->dependsOnGateKeys);
        $this->assertSame(ProcurementGateStatus::LOCKED, $adhocGate->status);
    }

    private function testDraftCreationAndSubsequentSubmission(): void
    {
        $bp = $this->blueprintService->saveBlueprint(new SaveProcurementBlueprintDto(
            id: null,
            name: 'Draft Process',
            slug: 'draft-process',
            description: 'Test process for draft workflow',
            icon: 'layers',
            intakeFormSchema: [],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1',
                    'title' => 'Phase 1',
                    'gates' => [
                        [
                            'gate_key' => 'gate_1',
                            'title' => 'Check Gate',
                            'assignee_type' => 'role',
                            'assignee_value' => 'revisor',
                            'required' => true,
                            'depends_on_gate_keys' => [],
                            'condition' => null,
                            'form_schema' => [],
                        ],
                    ],
                ],
            ],
            pdfConfig: [],
            defaultServiceCenterId: 1,
            isActive: true,
        ));

        // 1. Speichere Antrag explizit als Entwurf (submitImmediately: false)
        $draftReq = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId: $bp->id,
            title: 'Draft Application',
            applicationName: 'DraftTool',
            vendorName: 'DraftVendor',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            requesterUserId: 12,
            submitImmediately: false,
        ));

        $this->assertSame(ProcurementStatus::DRAFT, $draftReq->status);
        $this->assertNull($draftReq->submittedAt);

        // 2. Verbindlich einreichen
        $submittedReq = $this->procurementService->submitDraft($draftReq->id, 12, '127.0.0.1', 'PHPUnit');

        $this->assertSame(ProcurementStatus::IN_REVIEW, $submittedReq->status);
        $this->assertNotNull($submittedReq->submittedAt);

        // Audit-Log prüfen
        $lastAudit = end($this->auditRepo->logs);
        $this->assertSame('procurement.submitted', $lastAudit->action);
        $this->assertSame(12, $lastAudit->actorUserId);

        // Erneutes Einreichen muss fehlschlagen
        try {
            $this->procurementService->submitDraft($draftReq->id, 12);
            $this->assertTrue(false, 'Erneutes Einreichen eines bereits eingereichten Antrags muss ValidationException werfen');
        } catch (ValidationException $e) {
            $this->assertTrue(str_contains($e->getMessage(), 'Entwurfsstatus'));
        }
    }

    public function testPhase0TriageApprovalAndOwnerAcceptanceGateCascading(): void
    {
        $bp = $this->blueprintService->saveBlueprint(new SaveProcurementBlueprintDto(
            id: null,
            name: 'Governance BP',
            slug: 'governance-bp',
            description: 'Test process for Phase 0 cascading',
            icon: 'shield',
            intakeFormSchema: [],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1',
                    'title' => 'Phase 1: Fachprüfung',
                    'gates' => [
                        [
                            'gate_key' => 'gate_specialist_1',
                            'title' => 'Fachprüfung 1',
                            'assignee_type' => 'role',
                            'assignee_value' => 'agent',
                            'required' => true,
                            'depends_on_gate_keys' => [],
                            'condition' => null,
                            'form_schema' => [],
                        ],
                    ],
                ],
            ],
            pdfConfig: [],
            defaultServiceCenterId: 4,
            isActive: true,
        ));

        // 1. Triage-Ablehnung testet vorzeitiges Verfahrensende
        $req1 = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId: $bp->id,
            title: 'Triage Ablehnungstest',
            applicationName: 'RejectedApp',
            vendorName: 'BadVendor',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            requesterUserId: 3,
            businessOwnerType: 'position',
            businessOwnerValue: 'pos-10',
            technicalOwnerType: 'role',
            technicalOwnerValue: 'agent',
            serviceCenterId: 4,
            submitImmediately: true,
        ));

        $triageGate1 = $this->gateRepo->findByKey($req1->id, 'gate_triage_sc');
        $this->assertNotNull($triageGate1);
        $this->assertSame(ProcurementGateStatus::PENDING, $triageGate1->status);

        $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
            procurementId: $req1->id,
            gateInstanceId: $triageGate1->id,
            actorUserId: 99,
            decisionStatus: ProcurementGateStatus::REJECTED,
            formData: ['triage_assessment' => 'Software passt nicht zur IT-Strategie.'],
            conditionsText: null,
            decisionComment: 'Keine Relevanz für den IT-Betrieb.',
        ));

        $req1Refreshed = $this->procurementService->getRequestById($req1->id);
        $this->assertSame(ProcurementStatus::REJECTED, $req1Refreshed->status);

        // 2. Triage Freigabe und stufenweise Rollen-Zustimmung
        $req2 = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId: $bp->id,
            title: 'Triage & Owner Approval Cascade',
            applicationName: 'CascadedApp',
            vendorName: 'GoodVendor',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            requesterUserId: 3,
            businessOwnerType: 'position',
            businessOwnerValue: 'pos-10',
            technicalOwnerType: 'role',
            technicalOwnerValue: 'agent',
            serviceCenterId: 4,
            submitImmediately: true,
        ));

        $triageGate2 = $this->gateRepo->findByKey($req2->id, 'gate_triage_sc');
        $boGate2 = $this->gateRepo->findByKey($req2->id, 'gate_acceptance_business_owner');
        $faGate2 = $this->gateRepo->findByKey($req2->id, 'gate_acceptance_functional_admin');
        $toGate2 = $this->gateRepo->findByKey($req2->id, 'gate_acceptance_technical_owner');
        $phase1Gate = $this->gateRepo->findByKey($req2->id, 'gate_specialist_1');

        $this->assertSame(ProcurementGateStatus::PENDING, $triageGate2->status);
        $this->assertSame(ProcurementGateStatus::LOCKED, $boGate2->status);
        $this->assertSame(ProcurementGateStatus::LOCKED, $faGate2->status);
        $this->assertSame(ProcurementGateStatus::LOCKED, $toGate2->status);
        $this->assertSame(ProcurementGateStatus::LOCKED, $phase1Gate->status);

        // Triage freigeben
        $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
            procurementId: $req2->id,
            gateInstanceId: $triageGate2->id,
            actorUserId: 4,
            decisionStatus: ProcurementGateStatus::APPROVED,
            formData: ['triage_assessment' => 'Vollständigkeit bestätigt.'],
            conditionsText: null,
            decisionComment: 'Triage bestanden.',
        ));

        // Nun müssen ALLE DREI Rollen-Gates PENDING sein, aber das Blueprint-Gate weiterhin LOCKED!
        $boGate2 = $this->gateRepo->findById($boGate2->id);
        $faGate2 = $this->gateRepo->findById($faGate2->id);
        $toGate2 = $this->gateRepo->findById($toGate2->id);
        $phase1Gate = $this->gateRepo->findById($phase1Gate->id);

        $this->assertSame(ProcurementGateStatus::PENDING, $boGate2->status);
        $this->assertSame(ProcurementGateStatus::PENDING, $faGate2->status);
        $this->assertSame(ProcurementGateStatus::PENDING, $toGate2->status);
        $this->assertSame(ProcurementGateStatus::LOCKED, $phase1Gate->status);

        // Anwendungsverantwortlicher stimmt zu -> Phase 1 weiterhin LOCKED
        $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
            procurementId: $req2->id,
            gateInstanceId: $boGate2->id,
            actorUserId: 10,
            decisionStatus: ProcurementGateStatus::APPROVED,
            formData: ['owner_consent' => 'Zustimmung erteilt.'],
            conditionsText: null,
            decisionComment: 'Anwendungsverantwortung übernommen.',
        ));

        $phase1Gate = $this->gateRepo->findById($phase1Gate->id);
        $this->assertSame(ProcurementGateStatus::LOCKED, $phase1Gate->status);

        // Fachliche Administration stimmt zu -> Phase 1 weiterhin LOCKED
        $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
            procurementId: $req2->id,
            gateInstanceId: $faGate2->id,
            actorUserId: 12,
            decisionStatus: ProcurementGateStatus::APPROVED,
            formData: ['functional_consent' => 'Zustimmung erteilt.'],
            conditionsText: null,
            decisionComment: 'Fachliche Administration übernommen.',
        ));

        $phase1Gate = $this->gateRepo->findById($phase1Gate->id);
        $this->assertSame(ProcurementGateStatus::LOCKED, $phase1Gate->status);

        // Technische Administration stimmt zu -> JETZT schaltet Phase 1 frei!
        $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
            procurementId: $req2->id,
            gateInstanceId: $toGate2->id,
            actorUserId: 11,
            decisionStatus: ProcurementGateStatus::APPROVED,
            formData: ['tech_consent' => 'Zustimmung zur technischen Administration erteilt.'],
            conditionsText: null,
            decisionComment: 'Betreuung übernommen.',
        ));

        $phase1Gate = $this->gateRepo->findById($phase1Gate->id);
        $this->assertSame(ProcurementGateStatus::PENDING, $phase1Gate->status);
    }

    public function testDraftResumptionAndIntakeEditWizard(): void
    {
        $bp = $this->blueprintService->saveBlueprint(new SaveProcurementBlueprintDto(
            id: null,
            name: 'Intake BP',
            slug: 'intake-bp',
            description: 'Test process for draft intake edit',
            icon: 'edit',
            intakeFormSchema: [
                ['key' => 'cloud_region', 'label' => 'Cloud Region', 'type' => 'text', 'required' => true],
                ['key' => 'notes', 'label' => 'Zusatznotizen', 'type' => 'textarea', 'required' => false],
            ],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1',
                    'title' => 'Phase 1',
                    'gates' => [
                        [
                            'gate_key' => 'gate_1',
                            'title' => 'Gate 1',
                            'assignee_type' => 'role',
                            'assignee_value' => 'revisor',
                            'required' => true,
                            'depends_on_gate_keys' => [],
                            'condition' => null,
                            'form_schema' => [],
                        ],
                    ],
                ],
            ],
            pdfConfig: [],
            defaultServiceCenterId: 2,
            isActive: true,
        ));

        // 1. Entwurf anlegen mit vorläufigen Daten
        $draftReq = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId: $bp->id,
            title: 'Entwurf Tool',
            applicationName: 'DraftToolX',
            vendorName: 'DraftVendorY',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            requesterUserId: 7,
            intakeData: ['cloud_region' => ''],
            submitImmediately: false,
        ));

        $this->assertSame(ProcurementStatus::DRAFT, $draftReq->status);
        $this->assertNull($draftReq->submittedAt);

        // 2. Entwurf im Wizard weiterbearbeiten (Zwischenspeichern ohne Pflichtfelder zu erzwingen)
        $updatedDraft = $this->procurementService->updateDraft(new \App\DTOs\Procurement\UpdateProcurementRequestDto(
            id: $draftReq->id,
            actorUserId: 7,
            title: 'Entwurf Tool (Aktualisiert)',
            applicationName: 'DraftToolX Enterprise',
            vendorName: 'DraftVendorY Global',
            targetVersion: '3.1.0',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            businessOwnerType: 'role',
            businessOwnerValue: 'manager',
            functionalAdminType: 'role',
            functionalAdminValue: 'teamlead',
            technicalOwnerType: 'role',
            technicalOwnerValue: 'agent',
            serviceCenterId: 2,
            costCenter: 'KST-555',
            estimatedUsersCount: 150,
            estimatedOneTimeCost: 5000.00,
            estimatedAnnualCost: 12000.00,
            currency: 'EUR',
            intakeData: ['notes' => 'Vorläufige Notizen'],
            submitImmediately: false,
        ));

        $this->assertSame(ProcurementStatus::DRAFT, $updatedDraft->status);
        $this->assertSame('DraftToolX Enterprise', $updatedDraft->applicationName);
        $this->assertSame('Vorläufige Notizen', $updatedDraft->intakeData['notes'] ?? null);

        // 3. Versuch der verbindlichen Einreichung ohne erforderliches Intake-Feld 'cloud_region' -> muss scheitern!
        $caughtValidation = false;
        try {
            $this->procurementService->updateDraft(new \App\DTOs\Procurement\UpdateProcurementRequestDto(
                id: $draftReq->id,
                actorUserId: 7,
                title: 'Entwurf Tool (Finalisieren)',
                applicationName: 'DraftToolX Enterprise',
                vendorName: 'DraftVendorY Global',
                targetVersion: '3.1.0',
                deploymentModel: ApplicationDeploymentModel::SAAS,
                businessOwnerType: 'role',
                businessOwnerValue: 'manager',
                functionalAdminType: 'role',
                functionalAdminValue: 'teamlead',
                technicalOwnerType: 'role',
                technicalOwnerValue: 'agent',
                serviceCenterId: 2,
                costCenter: 'KST-555',
                estimatedUsersCount: 150,
                estimatedOneTimeCost: 5000.00,
                estimatedAnnualCost: 12000.00,
                currency: 'EUR',
                intakeData: ['cloud_region' => '', 'notes' => 'Notizen'],
                submitImmediately: true,
            ));
        } catch (ValidationException $e) {
            $caughtValidation = true;
            $this->assertTrue(str_contains($e->getMessage(), 'Cloud Region'));
        }
        $this->assertTrue($caughtValidation);

        // 4. Verbindlich einreichen mit vollständigen Pflichtfeldern
        $finalSubmitted = $this->procurementService->updateDraft(new \App\DTOs\Procurement\UpdateProcurementRequestDto(
            id: $draftReq->id,
            actorUserId: 7,
            title: 'Entwurf Tool (Finalisieren)',
            applicationName: 'DraftToolX Enterprise',
            vendorName: 'DraftVendorY Global',
            targetVersion: '3.1.0',
            deploymentModel: ApplicationDeploymentModel::SAAS,
            businessOwnerType: 'role',
            businessOwnerValue: 'manager',
            functionalAdminType: 'role',
            functionalAdminValue: 'teamlead',
            technicalOwnerType: 'role',
            technicalOwnerValue: 'agent',
            serviceCenterId: 2,
            costCenter: 'KST-555',
            estimatedUsersCount: 150,
            estimatedOneTimeCost: 5000.00,
            estimatedAnnualCost: 12000.00,
            currency: 'EUR',
            intakeData: ['cloud_region' => 'Frankfurt (eu-central-1)', 'notes' => 'Vollständig ausgefüllt'],
            submitImmediately: true,
        ));

        $this->assertSame(ProcurementStatus::IN_REVIEW, $finalSubmitted->status);
        $this->assertNotNull($finalSubmitted->submittedAt);

        // Phase 0 Triage Gate muss nach Einreichung PENDING sein
        $triageGate = $this->gateRepo->findByKey($finalSubmitted->id, 'gate_triage_sc');
        $this->assertNotNull($triageGate);
        $this->assertSame(ProcurementGateStatus::PENDING, $triageGate->status);
    }

    public function testBlueprintAndProcurementTargetCiTypeMappingAndTransition(): void
    {
        // 1. Blueprint mit default_ci_type = 'cloud_service' anlegen
        $bpDto = new SaveProcurementBlueprintDto(
            id: null,
            name: 'Cloud Custom Blueprint',
            slug: 'cloud-custom-ci-bp',
            description: 'Test Blueprint für CI-Typ Zuordnung',
            icon: 'cloud',
            intakeFormSchema: [],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1',
                    'stage_title' => 'Prüfung',
                    'stage_order' => 1,
                    'gates' => [
                        [
                            'gate_key' => 'gate_test',
                            'gate_title' => 'Gate Test',
                            'gate_order' => 1,
                            'assignee_type' => 'role',
                            'assignee_value' => 'admin',
                            'depends_on_gate_keys' => [],
                            'condition' => null,
                            'preferred_doc_categories' => [],
                            'form_schema' => [],
                        ],
                    ],
                ],
            ],
            pdfConfig: [],
            defaultServiceCenterId: 1,
            isActive: true,
            defaultCiType: 'cloud_service',
        );

        $savedBp = $this->blueprintService->saveBlueprint($bpDto, 1);
        $this->assertSame('cloud_service', $savedBp->defaultCiType);

        // 2. Blueprint klonen und prüfen, ob defaultCiType übernommen wird
        $clonedBp = $this->blueprintService->cloneBlueprint($savedBp->id, 1);
        $this->assertSame('cloud_service', $clonedBp->defaultCiType);

        // 3. Beschaffungsantrag erstellen mit abweichendem target_ci_type = 'server'
        $createDto = new CreateProcurementRequestDto(
            blueprintId: $savedBp->id,
            title: 'On-Prem Server Application',
            applicationName: 'ServerApp Enterprise',
            vendorName: 'ServerCorp',
            deploymentModel: ApplicationDeploymentModel::ON_PREMISE,
            requesterUserId: 5,
            serviceCenterId: 1,
            businessOwnerType: 'role',
            businessOwnerValue: 'manager',
            functionalAdminType: 'role',
            functionalAdminValue: 'agent',
            technicalOwnerType: 'role',
            technicalOwnerValue: 'agent',
            submitImmediately: false,
            targetCiType: 'server',
        );
        $req = $this->procurementService->createRequest($createDto);
        $this->assertSame('server', $req->targetCiType);

        // 4. Entwurf aktualisieren und target_ci_type auf 'database' ändern
        $updateDto = new \App\DTOs\Procurement\UpdateProcurementRequestDto(
            id: $req->id,
            title: 'On-Prem Database Application',
            applicationName: 'ServerApp Enterprise DB',
            vendorName: 'ServerCorp',
            deploymentModel: ApplicationDeploymentModel::ON_PREMISE,
            actorUserId: 5,
            businessOwnerType: 'role',
            businessOwnerValue: 'manager',
            functionalAdminType: 'role',
            functionalAdminValue: 'agent',
            technicalOwnerType: 'role',
            technicalOwnerValue: 'agent',
            serviceCenterId: 1,
            submitImmediately: true,
            targetCiType: 'database',
        );
        $updatedReq = $this->procurementService->updateDraft($updateDto);
        $this->assertSame('database', $updatedReq->targetCiType);
        $this->assertSame(ProcurementStatus::IN_REVIEW, $updatedReq->status);

        // 5. Triage und Gate-Entscheidungen freigeben
        $scGate = $this->gateRepo->findByKey($updatedReq->id, 'gate_triage_sc');
        $this->assertNotNull($scGate);
        $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
            procurementId: $updatedReq->id,
            gateInstanceId: $scGate->id,
            actorUserId: 1,
            decisionStatus: ProcurementGateStatus::APPROVED,
            formData: ['triage_assessment' => 'Vollständigkeit bestätigt.'],
        ));

        $boGate = $this->gateRepo->findByKey($updatedReq->id, 'gate_acceptance_business_owner');
        if ($boGate !== null) {
            $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
                procurementId: $updatedReq->id,
                gateInstanceId: $boGate->id,
                actorUserId: 1,
                decisionStatus: ProcurementGateStatus::APPROVED,
                formData: ['owner_consent' => 'Zustimmung erteilt.'],
            ));
        }

        $faGate = $this->gateRepo->findByKey($updatedReq->id, 'gate_acceptance_functional_admin');
        if ($faGate !== null) {
            $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
                procurementId: $updatedReq->id,
                gateInstanceId: $faGate->id,
                actorUserId: 1,
                decisionStatus: ProcurementGateStatus::APPROVED,
                formData: ['functional_consent' => 'Zustimmung erteilt.'],
            ));
        }

        $toGate = $this->gateRepo->findByKey($updatedReq->id, 'gate_acceptance_technical_owner');
        if ($toGate !== null) {
            $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
                procurementId: $updatedReq->id,
                gateInstanceId: $toGate->id,
                actorUserId: 1,
                decisionStatus: ProcurementGateStatus::APPROVED,
                formData: ['tech_consent' => 'Zustimmung erteilt.'],
            ));
        }

        $testGate = $this->gateRepo->findByKey($updatedReq->id, 'gate_test');
        $this->assertNotNull($testGate);
        $approvedProc = $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
            procurementId: $updatedReq->id,
            gateInstanceId: $testGate->id,
            actorUserId: 1,
            decisionStatus: ProcurementGateStatus::APPROVED,
        ));
        $this->assertSame(ProcurementStatus::APPROVED, $approvedProc->status);

        // 6. Transition mit individuellem cmdbCiType = 'software'
        $transDto = new ExecuteProcurementTransitionDto(
            procurementId: $approvedProc->id,
            actorUserId: 1,
            createCmdbCi: true,
            cmdbCriticality: 'high',
            createSamContract: false,
            createSamLicensePool: false,
            createRolloutChange: false,
            cmdbCiType: 'software',
        );
        $transitioned = $this->procurementService->executeTransition($transDto);
        $this->assertSame(ProcurementStatus::COMPLETED, $transitioned->status);

        $ciStatements = array_filter(
            $this->pdo->queries,
            static fn(string $q): bool => str_contains($q, 'INSERT INTO configuration_items')
        );
        $this->assertTrue($ciStatements !== []);
    }

    public function testEvaluateGateConditionExtendedOperators(): void
    {
        $context = [
            'personal_data' => 'yes',
            'hosting_loc'   => 'eu',
            'users'         => '150',
            'tco'           => '45000',
            'comment'       => 'test',
            'empty_val'     => '',
        ];

        // eq / equals
        $this->assertTrue($this->procurementService->evaluateGateCondition(['field' => 'personal_data', 'operator' => 'equals', 'value' => 'yes'], $context));
        $this->assertFalse($this->procurementService->evaluateGateCondition(['field' => 'personal_data', 'operator' => 'equals', 'value' => 'no'], $context));

        // neq / not_equals
        $this->assertTrue($this->procurementService->evaluateGateCondition(['field' => 'personal_data', 'operator' => 'neq', 'value' => 'no'], $context));

        // in / not_in
        $this->assertTrue($this->procurementService->evaluateGateCondition(['field' => 'hosting_loc', 'operator' => 'in', 'value' => 'de|eu|ch'], $context));
        $this->assertFalse($this->procurementService->evaluateGateCondition(['field' => 'hosting_loc', 'operator' => 'in', 'value' => 'us|ca'], $context));
        $this->assertTrue($this->procurementService->evaluateGateCondition(['field' => 'hosting_loc', 'operator' => 'not_in', 'value' => 'us|ca'], $context));

        // gt / gte / lt / lte
        $this->assertTrue($this->procurementService->evaluateGateCondition(['field' => 'users', 'operator' => 'gt', 'value' => '100'], $context));
        $this->assertFalse($this->procurementService->evaluateGateCondition(['field' => 'users', 'operator' => 'gt', 'value' => '200'], $context));
        $this->assertTrue($this->procurementService->evaluateGateCondition(['field' => 'users', 'operator' => 'gte', 'value' => '150'], $context));
        $this->assertTrue($this->procurementService->evaluateGateCondition(['field' => 'tco', 'operator' => 'lt', 'value' => '50000'], $context));
        $this->assertTrue($this->procurementService->evaluateGateCondition(['field' => 'tco', 'operator' => 'lte', 'value' => '45000'], $context));

        // not_empty / empty
        $this->assertTrue($this->procurementService->evaluateGateCondition(['field' => 'comment', 'operator' => 'not_empty', 'value' => '1'], $context));
        $this->assertTrue($this->procurementService->evaluateGateCondition(['field' => 'empty_val', 'operator' => 'empty', 'value' => '1'], $context));

        // intake. prefix support
        $this->assertTrue($this->procurementService->evaluateGateCondition(['field' => 'intake.personal_data', 'operator' => 'eq', 'value' => 'yes'], $context));
    }

    public function testGovernanceFormSchemaCustomizationAndCloning(): void
    {
        $customGovSchema = [
            [
                'key'            => 'service_center_id',
                'label'          => 'Zuständiges Fachzentrum',
                'type'           => 'select',
                'options_source' => 'service_centers',
                'required'       => true,
                'is_standard'    => true,
            ],
            [
                'key'         => 'project_code',
                'label'       => 'Internes Projektkonto (PSP)',
                'type'        => 'text',
                'required'    => true,
                'is_standard' => false,
            ],
        ];

        $dto = new SaveProcurementBlueprintDto(
            id: null,
            name: 'Custom Governance Blueprint',
            slug: 'custom-gov-blueprint',
            description: 'Test blueprint mit angepasstem Schritt 2 Schema',
            icon: 'layers',
            intakeFormSchema: [],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1',
                    'title'     => 'Phase 1',
                    'gates'     => [
                        [
                            'gate_key'      => 'gate_1',
                            'title'         => 'Gate 1',
                            'assignee_type' => 'role',
                            'assignee_value'=> 'agent',
                        ],
                    ],
                ],
            ],
            pdfConfig: [],
            defaultServiceCenterId: 1,
            isActive: true,
            defaultCiType: 'software',
            governanceFormSchema: $customGovSchema,
        );

        $saved = $this->blueprintService->saveBlueprint($dto);
        $this->assertSame($customGovSchema, $saved->governanceFormSchema);

        // Klonen testen
        $cloned = $this->blueprintService->cloneBlueprint($saved->id);
        $this->assertSame($customGovSchema, $cloned->governanceFormSchema);

        // Antrag anlegen mit Blueprint, bei dem Standardfelder entfernt wurden
        $req = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId:       $saved->id,
            title:             'Test Antrag mit reduzierten Governance-Feldern',
            applicationName:   'CustomGovApp',
            vendorName:        'VendorXYZ',
            deploymentModel:   ApplicationDeploymentModel::SAAS,
            requesterUserId:   1,
            submitImmediately: false,
            serviceCenterId:   1,
        ));

        $this->assertSame('draft', $req->status->value);

        // Update & Submit ohne business_owner/technical_owner (da im Blueprint nicht konfiguriert)
        $updated = $this->procurementService->updateDraft(new \App\DTOs\Procurement\UpdateProcurementRequestDto(
            id:                $req->id,
            title:             $req->title,
            applicationName:   $req->applicationName,
            vendorName:        $req->vendorName,
            deploymentModel:   $req->deploymentModel,
            actorUserId:       1,
            submitImmediately: true,
            serviceCenterId:   1,
            businessOwnerType: 'role',
            businessOwnerValue: '',
            technicalOwnerType: 'role',
            technicalOwnerValue: '',
        ));

        $this->assertSame('in_review', $updated->status->value);
    }

    public function testDateFieldTypeAndRequesterAssigneeInBlueprintAndGateWorkflow(): void
    {
        $govSchemaWithDate = [
            [
                'key' => 'go_live_target_date',
                'label' => 'Geplantes Go-Live-Datum',
                'type' => 'date',
                'required' => true,
                'is_standard' => false,
                'is_active' => true,
            ],
        ];

        $intakeSchemaWithDate = [
            [
                'key' => 'contract_start_date',
                'label' => 'Gewünschter Vertragsbeginn',
                'type' => 'date',
                'required' => false,
            ],
        ];

        $stagesWithRequesterGate = [
            [
                'stage_key' => 'stage_requester_confirmation',
                'title' => 'Phase Antragsteller-Bestätigung',
                'description' => 'Bestätigung von Rahmenbedingungen durch den Antragsteller',
                'gates' => [
                    [
                        'gate_key' => 'gate_applicant_acceptance',
                        'title' => 'Nutzungsvereinbarung & Datenschutzunterweisung',
                        'assignee_type' => 'requester',
                        'assignee_value' => 'requester',
                        'required' => true,
                        'required_approvals_count' => 1,
                        'form_schema' => [
                            [
                                'key' => 'accepted_terms_date',
                                'label' => 'Datum der Bestätigung',
                                'type' => 'date',
                                'required' => true,
                            ],
                        ],
                    ],
                    [
                        'gate_key' => 'gate_secondary_review',
                        'title' => 'Sekundärprüfung Fachabteilung',
                        'assignee_type' => 'role',
                        'assignee_value' => 'agent',
                        'required' => true,
                        'required_approvals_count' => 1,
                        'form_schema' => [],
                    ],
                ],
            ],
        ];

        $dto = new SaveProcurementBlueprintDto(
            id: null,
            name: 'Blueprint mit Datum und Antragsteller-Zuweisung',
            slug: 'bp-date-requester-test',
            description: 'Test für Feldtyp Datum und Zuständigkeitstyp Antragsteller',
            icon: 'calendar',
            intakeFormSchema: $intakeSchemaWithDate,
            stagesDefinition: $stagesWithRequesterGate,
            pdfConfig: [],
            defaultServiceCenterId: 1,
            isActive: true,
            defaultCiType: 'cloud_service',
            governanceFormSchema: $govSchemaWithDate,
        );

        $savedBp = $this->blueprintService->saveBlueprint($dto);
        $this->assertSame('date', $savedBp->governanceFormSchema[0]['type']);
        $this->assertSame('date', $savedBp->intakeFormSchema[0]['type']);
        $this->assertSame('requester', $savedBp->stagesDefinition[0]['gates'][0]['assignee_type']);
        $this->assertSame('date', $savedBp->stagesDefinition[0]['gates'][0]['form_schema'][0]['type']);

        // Beschaffungsantrag erstellen
        $requesterUserId = 42;
        $req = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId:       $savedBp->id,
            title:             'Beschaffung mit Antragsteller-Gate',
            applicationName:   'DateApp',
            vendorName:        'DateVendor',
            deploymentModel:   ApplicationDeploymentModel::SAAS,
            requesterUserId:   $requesterUserId,
            submitImmediately: true,
            serviceCenterId:   1,
            intakeData: [
                'go_live_target_date' => '2026-12-01',
                'contract_start_date' => '2026-11-15',
            ],
            businessOwnerType: 'user',
            businessOwnerValue: '42',
            technicalOwnerType: 'user',
            technicalOwnerValue: '42',
        ));

        $gates = $this->procurementService->getGatesForRequest($req->id);
        $applicantGate = null;
        $secondaryGate = null;
        foreach ($gates as $g) {
            if ($g->gateKey === 'gate_applicant_acceptance') {
                $applicantGate = $g;
            } elseif ($g->gateKey === 'gate_secondary_review') {
                $secondaryGate = $g;
            }
        }

        $this->assertNotNull($applicantGate);
        $this->assertSame('requester', $applicantGate->assigneeType);
        $this->assertSame((string) $requesterUserId, $applicantGate->assigneeValue);

        // Vorgänger-Gates freigeben, damit applicantGate auf PENDING springt
        foreach ($gates as $g) {
            if (in_array($g->gateKey, ['gate_triage_sc', 'gate_acceptance_business_owner', 'gate_acceptance_technical_owner'], true)) {
                $this->gateRepository->updateDecision(
                    id:              $g->id,
                    status:          ProcurementGateStatus::APPROVED,
                    formData:        [],
                    conditionsText:  null,
                    decisionComment: 'OK',
                    aiAssisted:      false,
                    aiSourceAttachmentIds: [],
                    decidedByUserId: 1,
                    onBehalfOfUserId: null,
                    decidedAt:       '2026-11-08 12:00:00',
                    updatedAt:       '2026-11-08 12:00:00'
                );
            }
        }
        $this->procurementService->reconcileDagAndRequestStatus($req->id, '2026-11-08 12:01:00');

        $reloadedApplicantGate = $this->gateRepository->findById($applicantGate->id);
        $this->assertSame(ProcurementGateStatus::PENDING, $reloadedApplicantGate->status);

        // Antragsteller darf für das ihm zugewiesene Gate abstimmen (Selbstfreigabe-Sperre greift hier nicht)
        $this->procurementService->submitGateVote(new SubmitGateVoteDto(
            procurementId:   $req->id,
            gateInstanceId:  $applicantGate->id,
            actorUserId:     $requesterUserId,
            voteStatus:      ProcurementGateStatus::APPROVED,
            formData:        ['accepted_terms_date' => '2026-11-08'],
            conditionsText:  null,
            decisionComment: 'Ich habe die Vereinbarung zur Kenntnis genommen und akzeptiert.',
            aiAssisted:      false,
            aiSourceAttachmentIds: [],
        ));

        $afterVoteGate = $this->gateRepository->findById($applicantGate->id);
        $this->assertSame(ProcurementGateStatus::APPROVED, $afterVoteGate->status);

        // Aber auf einem Nicht-Antragsteller-Gate (z.B. secondaryGate) greift die Selbstfreigabe-Sperre für den Antragsteller weiterhin!
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Selbstfreigabe nicht zulässig');

        $this->procurementService->submitGateVote(new SubmitGateVoteDto(
            procurementId:   $req->id,
            gateInstanceId:  $secondaryGate->id,
            actorUserId:     $requesterUserId,
            voteStatus:      ProcurementGateStatus::APPROVED,
            formData:        [],
            conditionsText:  null,
            decisionComment: 'Versuch der Selbstfreigabe',
            aiAssisted:      false,
            aiSourceAttachmentIds: [],
        ));
    }

    public function testIrmPositionFullLabelResolutionInPdf(): void
    {
        $bp = $this->blueprintService->saveBlueprint(new SaveProcurementBlueprintDto(
            id: null,
            name: 'Position Test Blueprint',
            slug: 'position-test-bp',
            description: 'Test IRM-Stellenaufloesung',
            icon: 'award',
            intakeFormSchema: [],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1',
                    'title' => 'Testphase',
                    'gates' => [
                        [
                            'gate_key' => 'gate_test_1',
                            'title' => 'Testgate',
                            'assignee_type' => 'role',
                            'assignee_value' => 'admin',
                            'required_approvals_count' => 1,
                            'depends_on_gate_keys' => [],
                            'condition' => null,
                        ],
                    ],
                ],
            ],
            governanceFormSchema: [],
            pdfConfig: [],
            isActive: true,
            defaultServiceCenterId: 1,
            defaultCiType: 'software',
        ));

        $req = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId:       $bp->id,
            title:             'Test App mit IRM Stelle',
            applicationName:   'IRMApp',
            vendorName:        'VendorXYZ',
            targetVersion:     '1.0',
            deploymentModel:   ApplicationDeploymentModel::SAAS,
            requesterUserId:   1,
            businessOwnerType: 'position',
            businessOwnerValue: '10',
            technicalOwnerType: 'position',
            technicalOwnerValue: '20',
            serviceCenterId:   1,
            submitImmediately: false,
        ));

        $pdfBytes = $this->pdfService->generateDossierPdf(
            $req,
            [],
            [],
            [],
            [],
            [
                'positions' => [
                    10 => 'IT-Leitung (ITL – IT)',
                    20 => 'Applikationsbetrieb (APP-OPS)',
                ],
            ]
        );

        $this->assertTrue(str_contains($pdfBytes, 'IT-Leitung'));
        $this->assertTrue(str_contains($pdfBytes, 'Applikationsbetrieb'));
    }

    private function testReassignGate(): void
    {
        $bp = $this->blueprintService->saveBlueprint(new SaveProcurementBlueprintDto(
            id: null,
            name: 'Procurement Workflow mit Delegation',
            slug: 'procurement-delegation-test',
            description: null,
            icon: 'award',
            intakeFormSchema: [],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1',
                    'title' => 'Prüfphase',
                    'gates' => [
                        [
                            'gate_key' => 'gate_sec',
                            'title' => 'Security Audit',
                            'assignee_type' => 'role',
                            'assignee_value' => 'security_officer',
                            'required_approvals_count' => 1,
                            'depends_on_gate_keys' => [],
                            'condition' => null,
                        ],
                    ],
                ],
            ],
            governanceFormSchema: [],
            pdfConfig: [],
            isActive: true,
            defaultServiceCenterId: 1,
            defaultCiType: 'software',
        ));

        $req = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId:       $bp->id,
            title:             'Security Test App',
            applicationName:   'SecApp',
            vendorName:        'VendorXYZ',
            targetVersion:     '1.0',
            deploymentModel:   ApplicationDeploymentModel::SAAS,
            requesterUserId:   1,
            businessOwnerType: 'role',
            businessOwnerValue: 'manager',
            technicalOwnerType: 'role',
            technicalOwnerValue: 'admin',
            serviceCenterId:   1,
            submitImmediately: true,
        ));

        $gates = $this->procurementService->getGatesForRequest($req->id);
        $gate = null;
        foreach ($gates as $g) {
            if ($g->gateKey === 'gate_sec') {
                $gate = $g;
                break;
            }
        }
        $this->assertNotNull($gate);
        $this->assertSame('role', $gate->assigneeType);
        $this->assertSame('security_officer', $gate->assigneeValue);

        // Reassign to position (durch unabhängigen Bearbeiter != Antragsteller 1)
        $dto = new ReassignProcurementGateDto(
            procurementId:  $req->id,
            gateInstanceId: $gate->id,
            actorUserId:    99,
            assigneeType:   'position',
            assigneeValue:  '42',
            reason:         'Fachliche Delegation an IRM-Stelle',
        );

        $this->procurementService->reassignGate($dto);

        $updatedGate = $this->gateRepo->findById($gate->id);
        $this->assertNotNull($updatedGate);
        $this->assertSame('position', $updatedGate->assigneeType);
        $this->assertSame('42', $updatedGate->assigneeValue);

        // Check comment was logged
        $comments = $this->procurementService->getCommentsForRequest($req->id);
        $foundComment = false;
        foreach ($comments as $c) {
            if (str_contains($c->body, 'Zuständigkeit für Prüf-Gate „Security Audit“ wurde geändert')
                && str_contains($c->body, 'Fachliche Delegation an IRM-Stelle')) {
                $foundComment = true;
                break;
            }
        }
        $this->assertTrue($foundComment);

        // Check audit log
        $foundAudit = false;
        foreach ($this->auditRepo->logs as $log) {
            if ($log->action === 'procurement.gate.reassigned' && $log->entityId === $gate->id) {
                $foundAudit = true;
                $this->assertSame('position', $log->newValues['assignee_type'] ?? null);
                $this->assertSame('42', $log->newValues['assignee_value'] ?? null);
                break;
            }
        }
        $this->assertTrue($foundAudit);

        // Validation: Invalid type
        $rejectedType = false;
        try {
            $this->procurementService->reassignGate(new ReassignProcurementGateDto(
                procurementId:  $req->id,
                gateInstanceId: $gate->id,
                actorUserId:    1,
                assigneeType:   'invalid_type',
                assigneeValue:  'test',
            ));
        } catch (ValidationException $e) {
            $rejectedType = true;
        }
        $this->assertTrue($rejectedType);

        // Validation: Empty value
        $rejectedVal = false;
        try {
            $this->procurementService->reassignGate(new ReassignProcurementGateDto(
                procurementId:  $req->id,
                gateInstanceId: $gate->id,
                actorUserId:    1,
                assigneeType:   'user',
                assigneeValue:  '',
            ));
        } catch (ValidationException $e) {
            $rejectedVal = true;
        }
        $this->assertTrue($rejectedVal);
    }

    private function testThreeApplicationRolesInBlueprintAndProcurementDossier(): void
    {
        // 1. Prüfe Default Governance Form Schema auf die drei Anwendungsrollen
        $defaultGov = AppProcurementBlueprintService::getDefaultGovernanceFormSchema();
        $fieldsByKey = [];
        foreach ($defaultGov as $f) {
            $fieldsByKey[$f['key']] = $f;
        }

        $this->assertTrue(isset($fieldsByKey['business_owner']));
        $this->assertSame('Anwendungsverantwortung', $fieldsByKey['business_owner']['label']);
        $this->assertTrue($fieldsByKey['business_owner']['required']);
        $this->assertSame('irm_positions', $fieldsByKey['business_owner']['options_source']);

        $this->assertTrue(isset($fieldsByKey['functional_admin']));
        $this->assertSame('Fachliche Administration', $fieldsByKey['functional_admin']['label']);
        $this->assertTrue($fieldsByKey['functional_admin']['required']);
        $this->assertSame('irm_positions', $fieldsByKey['functional_admin']['options_source']);

        $this->assertTrue(isset($fieldsByKey['technical_owner']));
        $this->assertSame('Technische Administration', $fieldsByKey['technical_owner']['label']);
        $this->assertTrue($fieldsByKey['technical_owner']['required']);
        $this->assertSame('irm_positions', $fieldsByKey['technical_owner']['options_source']);

        // 2. Blueprint anlegen
        $bp = $this->blueprintService->saveBlueprint(new SaveProcurementBlueprintDto(
            id: null,
            name: 'Drei Rollen Prozess',
            slug: 'drei-rollen-prozess',
            description: 'Testprozess für Anwendungsverantwortung, fachl. Admin & techn. Admin',
            icon: 'layers',
            intakeFormSchema: [],
            stagesDefinition: [
                [
                    'stage_key' => 'stage_1',
                    'stage_title' => 'Fachprüfung',
                    'stage_order' => 1,
                    'gates' => [
                        [
                            'gate_key' => 'gate_sec_review',
                            'gate_title' => 'Sicherheitsprüfung',
                            'gate_order' => 1,
                            'assignee_type' => 'role',
                            'assignee_value' => 'approver',
                            'depends_on_gate_keys' => [],
                            'condition' => null,
                            'form_schema' => [],
                        ],
                    ],
                ],
            ],
            pdfConfig: [],
            defaultServiceCenterId: 1,
            isActive: true,
            defaultCiType: 'software',
            governanceFormSchema: $defaultGov,
        ));

        // 3. Validierung: Fehlen von functional_admin bei verbindlicher Einreichung wirft Fehler
        $draft = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId:           $bp->id,
            title:                 'App ohne fachlichen Admin (Entwurf)',
            applicationName:       'TestApp Roles',
            vendorName:            'TestVendor',
            deploymentModel:       ApplicationDeploymentModel::SAAS,
            requesterUserId:       1,
            businessOwnerType:     'position',
            businessOwnerValue:    '12',
            functionalAdminType:   'role',
            functionalAdminValue:  '', // Leer
            technicalOwnerType:    'role',
            technicalOwnerValue:   'admin',
            serviceCenterId:       1,
            submitImmediately:     false,
        ));

        $failedFaValidation = false;
        try {
            $this->procurementService->updateDraft(new \App\DTOs\Procurement\UpdateProcurementRequestDto(
                id:                    $draft->id,
                title:                 $draft->title,
                applicationName:       $draft->applicationName,
                vendorName:            $draft->vendorName,
                deploymentModel:       $draft->deploymentModel,
                actorUserId:           1,
                businessOwnerType:     'position',
                businessOwnerValue:    '12',
                functionalAdminType:   'role',
                functionalAdminValue:  '', // Leer -> Fehler bei Einreichung erwartet!
                technicalOwnerType:    'role',
                technicalOwnerValue:   'admin',
                serviceCenterId:       1,
                submitImmediately:     true,
            ));
        } catch (ValidationException $e) {
            $failedFaValidation = true;
            $this->assertTrue(str_contains($e->getMessage(), 'fachliche Administration'));
        }
        $this->assertTrue($failedFaValidation);

        // 4. Erfolgreiche Erstellung mit allen drei Rollen
        $req = $this->procurementService->createRequest(new CreateProcurementRequestDto(
            blueprintId:           $bp->id,
            title:                 'Enterprise Portal Onboarding',
            applicationName:       'EnterprisePortal',
            vendorName:            'PortalVendor',
            deploymentModel:       ApplicationDeploymentModel::SAAS,
            requesterUserId:       1,
            businessOwnerType:     'position',
            businessOwnerValue:    '101',
            functionalAdminType:   'position',
            functionalAdminValue:  '102',
            technicalOwnerType:    'role',
            technicalOwnerValue:   'admin',
            serviceCenterId:       1,
            submitImmediately:     true,
        ));

        $this->assertSame('position', $req->businessOwnerType);
        $this->assertSame('101', $req->businessOwnerValue);
        $this->assertSame('position', $req->functionalAdminType);
        $this->assertSame('102', $req->functionalAdminValue);
        $this->assertSame('role', $req->technicalOwnerType);
        $this->assertSame('admin', $req->technicalOwnerValue);

        // Prüfe Phase 0 Gates
        $gates = $this->procurementService->getGatesForRequest($req->id);
        $boGate = null;
        $faGate = null;
        $toGate = null;
        $secGate = null;
        foreach ($gates as $g) {
            if ($g->gateKey === 'gate_acceptance_business_owner') {
                $boGate = $g;
            } elseif ($g->gateKey === 'gate_acceptance_functional_admin') {
                $faGate = $g;
            } elseif ($g->gateKey === 'gate_acceptance_technical_owner') {
                $toGate = $g;
            } elseif ($g->gateKey === 'gate_sec_review') {
                $secGate = $g;
            }
        }

        $this->assertNotNull($boGate);
        $this->assertSame('Zustimmung Anwendungsverantwortung', $boGate->gateTitle);
        $this->assertSame('position', $boGate->assigneeType);
        $this->assertSame('101', $boGate->assigneeValue);

        $this->assertNotNull($faGate);
        $this->assertSame('Zustimmung Fachliche Administration', $faGate->gateTitle);
        $this->assertSame('position', $faGate->assigneeType);
        $this->assertSame('102', $faGate->assigneeValue);

        $this->assertNotNull($toGate);
        $this->assertSame('Zustimmung Technische Administration', $toGate->gateTitle);
        $this->assertSame('role', $toGate->assigneeType);
        $this->assertSame('admin', $toGate->assigneeValue);

        // Das Blueprint-Gate muss von allen drei Rollen-Zustimmungen abhängen
        $this->assertNotNull($secGate);
        $this->assertSame(
            ['gate_acceptance_business_owner', 'gate_acceptance_functional_admin', 'gate_acceptance_technical_owner'],
            $secGate->dependsOnGateKeys
        );
    }

    private function testTransitionArtifactLinksPointToDecoupledChangeAndLicenseRoutes(): void
    {
        $viewPath = dirname(__DIR__, 2) . '/views/procurement/show.php';
        $content  = file_get_contents($viewPath);
        $this->assertTrue(is_string($content) && $content !== '', 'Procurement-Detailview muss lesbar sein.');

        $this->assertTrue(
            str_contains($content, 'href="/changes/<?= e((string) $procurement->linkedChangeTicketId) ?>"'),
            'Betriebsartefakt Einführungs-Änderung muss auf /changes/{id} verlinken.'
        );
        $this->assertFalse(
            str_contains($content, 'href="/tickets/<?= e((string) $procurement->linkedChangeTicketId) ?>"'),
            'Betriebsartefakt Einführungs-Änderung darf nicht mehr auf Legacy-/tickets/{id} verlinken.'
        );
        $this->assertTrue(
            str_contains($content, 'href="/licenses/<?= e((string) $procurement->linkedLicenseId) ?>"'),
            'Betriebsartefakt Lizenzbestand muss direkt auf /licenses/{id} verlinken.'
        );
    }
}
