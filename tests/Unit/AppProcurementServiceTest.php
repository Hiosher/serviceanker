<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\DTOs\Procurement\AnalyzeProcurementDocumentsRequestDto;
use App\DTOs\Procurement\CreateProcurementRequestDto;
use App\DTOs\Procurement\ExecuteProcurementTransitionDto;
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
            int $limit = 100
        ): array {
            return array_values($this->requests);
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
                blueprintName: (string) ($snapshotDecoded['blueprint_name'] ?? 'Blueprint'),
                requesterName: 'Sabine Antragsteller',
                businessOwnerName: 'Sabine Antragsteller',
                technicalOwnerName: 'Martin Security',
                serviceCenterName: 'IT Governance & Einkauf',
            );
            return $id;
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
                totalSlaPauseMinutes: $old->totalSlaPauseMinutes, blueprintName: $old->blueprintName,
                requesterName: $old->requesterName, businessOwnerName: $old->businessOwnerName,
                technicalOwnerName: $old->technicalOwnerName, serviceCenterName: $old->serviceCenterName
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
                blueprintName: $old->blueprintName, requesterName: $old->requesterName,
                businessOwnerName: $old->businessOwnerName, technicalOwnerName: $old->technicalOwnerName,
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
                blueprintName: $old->blueprintName, requesterName: $old->requesterName,
                businessOwnerName: $old->businessOwnerName, technicalOwnerName: $old->technicalOwnerName,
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
                blueprintName: $old->blueprintName,
                requesterName: $old->requesterName,
                businessOwnerName: $old->businessOwnerName,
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
                blueprintName: $old->blueprintName,
                requesterName: $old->requesterName,
                businessOwnerName: $old->businessOwnerName,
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
                blueprintName: $old->blueprintName,
                requesterName: $old->requesterName,
                businessOwnerName: $old->businessOwnerName,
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
            string $createdAt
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
            int $decidedByUserId,
            ?int $onBehalfOfUserId,
            ?string $decidedAt,
            string $updatedAt,
            int $approvalsReceivedCount = 1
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
            string $createdAt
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
                onBehalfOfName: null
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
            public function findById(int $id): ?\App\Models\ServiceCenter { return null; }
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
        $this->assertSame(3, count($gates));

        // Gate 1 (gate_arch) muss PENDING sein, Gate 2 (gate_isb) LOCKED, Gate 3 (gate_dsb) SKIPPED_BY_CONDITION
        $this->assertSame(ProcurementGateStatus::PENDING, $gates[0]->status);
        $this->assertSame(ProcurementGateStatus::LOCKED, $gates[1]->status);
        $this->assertSame(ProcurementGateStatus::SKIPPED_BY_CONDITION, $gates[2]->status);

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
                gateInstanceId: $gates[0]->id,
                actorUserId: 2,
                decisionStatus: ProcurementGateStatus::APPROVED,
                formData: ['arch_ok' => 'Ja, passt in Zielarchitektur'],
                conditionsText: null,
                decisionComment: 'Keine Überschneidung im Portfolio.',
                aiAssisted: false,
                aiSourceAttachmentIds: [],
            )
        );

        $gatesAfterArch = $this->procurementService->getGatesForRequest($request->id);
        $isbGate = $gatesAfterArch[1];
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
        $this->assertTrue(str_contains($allQueries, 'requester_id, assigned_agent_id, service_center_id'));

        // 8. Mehrseitiges Revisions-PDF Dossier direkt prüfen
        $finalGates = $this->procurementService->getGatesForRequest($transitioned->id);
        $finalAttachments = $this->procurementService->getAttachmentsForRequest($transitioned->id);
        $pdfBytes = $this->pdfService->generateDossierPdf($transitioned, $finalGates, $finalAttachments);

        $this->assertTrue(str_starts_with($pdfBytes, '%PDF-1.4'));
        $this->assertTrue(str_contains($pdfBytes, 'CollabBoard Enterprise'));
        $this->assertTrue(str_contains($pdfBytes, 'SAML-2.0 IdP'));
        $this->assertTrue(str_contains($pdfBytes, '%%EOF'));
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
            submitImmediately: true,
        ));

        $gates = $this->procurementService->getGatesForRequest($req->id);
        $secGate = $gates[0];
        $this->assertSame(2, $secGate->requiredApprovalsCount);
        $this->assertSame(0, $secGate->approvalsReceivedCount);
        $this->assertSame(ProcurementGateStatus::PENDING, $secGate->status);

        // 1. Erste Stimme von User 20 -> Quorum noch nicht erreicht -> Status IN_PROGRESS
        $afterVote1 = $this->procurementService->submitGateVote(new \App\DTOs\Procurement\SubmitGateVoteDto(
            procurementId: $req->id,
            gateInstanceId: $secGate->id,
            actorUserId: 20,
            voteStatus: \App\Enums\ProcurementGateStatus::APPROVED,
            decisionComment: 'ISB Freigabe erteilt'
        ));

        $gatesAfter1 = $this->procurementService->getGatesForRequest($req->id);
        $this->assertSame(1, $gatesAfter1[0]->approvalsReceivedCount);
        $this->assertSame(ProcurementGateStatus::IN_PROGRESS, $gatesAfter1[0]->status);
        $this->assertSame(ProcurementStatus::IN_REVIEW, $afterVote1->status);

        // Dublettenprüfung: User 20 darf nicht nochmals stimmen
        $caughtDup = false;
        try {
            $this->procurementService->submitGateVote(new \App\DTOs\Procurement\SubmitGateVoteDto(
                procurementId: $req->id,
                gateInstanceId: $secGate->id,
                actorUserId: 20,
                voteStatus: \App\Enums\ProcurementGateStatus::APPROVED,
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
            voteStatus: \App\Enums\ProcurementGateStatus::APPROVED,
            decisionComment: 'CISO Zweitfreigabe erteilt'
        ));

        $gatesAfter2 = $this->procurementService->getGatesForRequest($req->id);
        $this->assertSame(2, $gatesAfter2[0]->approvalsReceivedCount);
        $this->assertSame(ProcurementGateStatus::APPROVED, $gatesAfter2[0]->status);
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
            submitImmediately: true,
        ));

        $gates = $this->procurementService->getGatesForRequest($req->id);
        $gate = $gates[0];

        $caught = false;
        try {
            $this->procurementService->submitGateVote(new \App\DTOs\Procurement\SubmitGateVoteDto(
                procurementId: $req->id,
                gateInstanceId: $gate->id,
                actorUserId: 10, // Selber Benutzer wie requesterUserId!
                voteStatus: \App\Enums\ProcurementGateStatus::APPROVED,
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
            submitImmediately: true,
        ));

        $gates = $this->procurementService->getGatesForRequest($req->id);
        $gate = $gates[0];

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

        $gatesAfterClar = $this->procurementService->getGatesForRequest($req->id);
        $this->assertSame(ProcurementGateStatus::CLARIFICATION_REQUESTED, $gatesAfterClar[0]->status);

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

        $gatesAfterAns = $this->procurementService->getGatesForRequest($req->id);
        $this->assertSame(ProcurementGateStatus::PENDING, $gatesAfterAns[0]->status);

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
            submitImmediately: true,
        ));

        $gates = $this->procurementService->getGatesForRequest($req->id);
        $gate = $gates[0];

        // Freigabe erteilen
        $this->procurementService->submitGateDecision(new SubmitGateDecisionDto(
            procurementId: $req->id,
            gateInstanceId: $gate->id,
            actorUserId: 40,
            decisionStatus: ProcurementGateStatus::APPROVED,
        ));

        $approvedGates = $this->procurementService->getGatesForRequest($req->id);
        $this->assertSame(ProcurementGateStatus::APPROVED, $approvedGates[0]->status);

        // Wiedereröffnung (Reopening) auslösen
        $afterReopen = $this->procurementService->reopenGate(new \App\DTOs\Procurement\ReopenGateDto(
            procurementId: $req->id,
            gateInstanceId: $gate->id,
            actorUserId: 40,
            reason: 'Schwachstelle CVE-2026-9999 im Hersteller-Produkt bekannt geworden.'
        ));

        $reopenedGates = $this->procurementService->getGatesForRequest($req->id);
        $this->assertSame(ProcurementGateStatus::PENDING, $reopenedGates[0]->status);
        $this->assertSame(1, $reopenedGates[0]->reopenedCount);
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
            submitImmediately: true,
        ));

        $initialGates = $this->procurementService->getGatesForRequest($req->id);
        $this->assertSame(1, count($initialGates));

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
        $this->assertSame(2, count($gatesAfterAdhoc));

        $adhocGate = $gatesAfterAdhoc[1];
        $this->assertTrue($adhocGate->isAdhoc);
        $this->assertSame('Betriebsrat (BR) Mitbestimmungsprüfung', $adhocGate->gateTitle);
        $this->assertSame(2, $adhocGate->requiredApprovalsCount);
        $this->assertSame(2880, $adhocGate->slaTargetMinutes);
        $this->assertSame(['gate_initial'], $adhocGate->dependsOnGateKeys);
        $this->assertSame(ProcurementGateStatus::LOCKED, $adhocGate->status);
    }
}
