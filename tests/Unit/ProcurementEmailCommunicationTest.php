<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\EnqueueMailDto;
use App\DTOs\InboundEmailAttachmentDto;
use App\DTOs\InboundEmailDto;
use App\DTOs\Procurement\CreateProcurementRequestDto;
use App\DTOs\Procurement\SendProcurementEmailDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\EmailDirection;
use App\Enums\EmailRecipientType;
use App\Enums\MailPostProcessAction;
use App\Enums\MailProviderType;
use App\Enums\NotificationEvent;
use App\Enums\ProcurementDocumentCategory;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Enums\SystemEmailTemplate;
use App\Enums\SystemModule;
use App\Enums\UserRole;
use App\Events\Listeners\QueueProcurementNotificationMailListener;
use App\Events\ProcurementEmailReceivedEvent;
use App\Exceptions\ValidationException;
use App\Models\AppProcurementAttachment;
use App\Models\AppProcurementBlueprint;
use App\Models\AppProcurementEmail;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Models\AppProcurementSlaPause;
use App\Models\MailAccount;
use App\Models\MailCenterProfile;
use App\Models\ServiceCenter;
use App\Models\SlaProfile;
use App\Models\User;
use App\Repositories\AppProcurementBlueprintRepository;
use App\Repositories\AppProcurementEmailRepository;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\AppProcurementRepository;
use App\Repositories\AppProcurementSlaRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\MailAccountRepository;
use App\Repositories\MailCenterProfileRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AppProcurementPdfService;
use App\Services\AppProcurementService;
use App\Services\AppProcurementSlaService;
use App\Services\DatabaseMigrationService;
use App\Services\ImapIngestService;
use App\Services\ModuleManagementService;
use App\Services\ProcurementEmailService;
use App\Services\SlaCalculatorService;
use App\Services\SmtpQueueService;
use App\Services\TicketService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use ReflectionClass;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Zero-Dependency Unit- & Integrations-Tests für F-072:
 * Bidirektionale E-Mail-Kommunikation in der Anwendungsbeschaffung (APP#YYYY-MM-DD-XXXX).
 */
final class ProcurementEmailCommunicationTest
{
    private int $assertions = 0;
    private string $tempStorageDir;
    private DateTimeImmutable $currentTime;
    private ClockInterface $clock;

    public function runAll(): void
    {
        $this->tempStorageDir = sys_get_temp_dir() . '/sa_proc_email_test_' . bin2hex(random_bytes(4));
        @mkdir($this->tempStorageDir, 0750, true);

        try {
            $this->testEnumsAndTemplates();
            $this->testMigrationAndTransferOrderIntegrity();
            $this->testVendorContactAndOutboundEmailWithCcAndThreading();
            $this->testInboundReplyWithAttachmentsAutoResumesVendorSlaAndNotifies();
            $this->testInboundMatchingWorksInDraftAndCompletedAndWithoutTicketing();
            $this->testConfidentialServiceCenterBlocksUnknownSubjectGuessing();
            $this->testPdfDossierContainsVendorContactAndEmailSummaryTable();

            echo "[OK] ProcurementEmailCommunicationTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
        } finally {
            $this->cleanupDir($this->tempStorageDir);
        }
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    public function getCurrentTime(): DateTimeImmutable
    {
        return $this->currentTime;
    }

    private function createFakePdo(): PDO
    {
        return new class extends PDO {
            private bool $inTx = false;
            public function __construct() {}
            public function beginTransaction(): bool { $this->inTx = true; return true; }
            public function commit(): bool { $this->inTx = false; return true; }
            public function rollBack(): bool { $this->inTx = false; return true; }
            public function inTransaction(): bool { return $this->inTx; }
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function createInMemoryStack(): array
    {
        $this->currentTime = new DateTimeImmutable('2026-12-04 09:00:00', new DateTimeZone('UTC'));
        $owner = $this;
        $this->clock = new class($owner) implements ClockInterface {
            public function __construct(private ProcurementEmailCommunicationTest $owner) {}
            public function now(): DateTimeImmutable { return $this->owner->getCurrentTime(); }
        };

        $pdo = $this->createFakePdo();
        $utc = new DateTimeZone('UTC');
        $now = $this->currentTime;

        $state = (object) [
            'requests'    => [],
            'gates'       => [],
            'emails'      => [],
            'attachments' => [],
            'pauses'      => [],
            'mailQueue'   => [],
            'ingestLogs'  => [],
            'audits'      => [],
            'nextId'      => 1,
        ];

        $users = [
            1 => new User(id: 1, roleId: 1, role: UserRole::REQUESTER, roleName: 'Endanwender', username: 'requester', email: 'antragsteller@example.test', passwordHash: 'x', firstName: 'Anna', lastName: 'Antrag', department: null, phone: null, isActive: true, isAnonymized: false, anonymizedAt: null, failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null, createdAt: $now, updatedAt: $now),
            2 => new User(id: 2, roleId: 2, role: UserRole::AGENT, roleName: 'Agent', username: 'isb_agent', email: 'isb@example.test', passwordHash: 'x', firstName: 'Ingo', lastName: 'Sicherheit', department: null, phone: null, isActive: true, isAnonymized: false, anonymizedAt: null, failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null, createdAt: $now, updatedAt: $now),
            3 => new User(id: 3, roleId: 3, role: UserRole::APPROVER, roleName: 'Fachprüfer', username: 'dsb_approver', email: 'dsb@example.test', passwordHash: 'x', firstName: 'Dora', lastName: 'Datenschutz', department: null, phone: null, isActive: true, isAnonymized: false, anonymizedAt: null, failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null, createdAt: $now, updatedAt: $now),
        ];

        $centers = [
            1 => new ServiceCenter(id: 1, slug: 'it-einkauf', codePrefix: 'IT', name: 'IT-Einkauf & Architektur', isConfidential: false, isActive: true, createdAt: $now, updatedAt: $now),
            2 => new ServiceCenter(id: 2, slug: 'revision-secret', codePrefix: 'REV', name: 'Vertrauliche Revision', isConfidential: true, isActive: true, createdAt: $now, updatedAt: $now),
        ];

        $mailAccount = new MailAccount(
            id: 10, name: 'Einkauf Postfach', emailAddress: 'beschaffung@example.test', fromName: 'IT-Beschaffung',
            providerType: MailProviderType::IMAP_SMTP, targetServiceCenterId: 1, defaultCategory: 'Allgemein',
            tenantId: null, clientId: null, clientSecretEncrypted: null, graphMailboxUpn: null, graphFolder: 'Inbox',
            graphPostAction: MailPostProcessAction::MARK_READ, graphArchiveFolder: null, cachedAccessTokenEncrypted: null,
            tokenExpiresAt: null, imapHost: null, imapPort: null, imapEncryption: null, imapUsername: null, imapPasswordEncrypted: null,
            smtpHost: null, smtpPort: null, smtpEncryption: null, smtpUsername: null, smtpPasswordEncrypted: null,
            isIngestEnabled: true, isOutboundEnabled: true, isDefaultOutbound: true, importAttachments: true,
            lastPolledAt: null, lastPollStatus: null, lastPollMessage: null, createdAt: $now, updatedAt: $now, serviceCenterName: 'IT-Einkauf & Architektur'
        );

        $centerProfile = new MailCenterProfile(
            id: 1, serviceCenterId: 1, inboundAccountId: 10, outboundAccountId: 10,
            senderDisplayName: 'ServiceAnker Beschaffungsteam', emailSignatureHtml: null,
            emailSignatureText: "Mit freundlichen Grüßen\nIT-Beschaffung", autoReplyEnabled: false,
            autoReplySubjectTemplate: null, autoReplyBodyTemplate: null, createdAt: $now, updatedAt: $now,
            serviceCenterName: 'IT-Einkauf & Architektur'
        );

        $blueprint = new AppProcurementBlueprint(
            id: 1, name: 'SaaS Standard', slug: 'saas-standard', description: null, icon: 'package',
            intakeFormSchema: [],
            stagesDefinition: [[
                'key' => 'stage_review', 'title' => 'Fachprüfung', 'order' => 1,
                'gates' => [
                    ['key' => 'isb_security', 'title' => 'Informationssicherheit (ISB)', 'order' => 1, 'assignee_type' => 'user', 'assignee_value' => '2', 'target_duration_days' => 5],
                    ['key' => 'dsb_privacy', 'title' => 'Datenschutz (DSB)', 'order' => 2, 'assignee_type' => 'user', 'assignee_value' => '3', 'target_duration_days' => 5],
                ],
            ]],
            pdfConfig: [], defaultServiceCenterId: 1, isActive: true, createdByUserId: 2,
            createdAt: $now, updatedAt: $now, serviceCenterName: 'IT-Einkauf & Architektur',
            targetCompletionDays: 10, slaProfileId: 1
        );

        $userRepo = new class($pdo, $users) extends UserRepository {
            public function __construct(PDO $pdo, private array $users) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->users[$id] ?? null; }
            public function findByIdentifier(string $identifier): ?User
            {
                $lower = strtolower(trim($identifier));
                foreach ($this->users as $u) {
                    if (strtolower($u->email) === $lower || strtolower($u->username) === $lower) {
                        return $u;
                    }
                }
                return null;
            }
            public function findAll(): array { return array_values($this->users); }
        };

        $scRepo = new class($pdo, $centers) extends ServiceCenterRepository {
            public function __construct(PDO $pdo, private array $centers) { parent::__construct($pdo); }
            public function findById(int $id): ?ServiceCenter { return $this->centers[$id] ?? null; }
            public function findAll(): array { return array_values($this->centers); }
        };

        $mailAccRepo = new class($pdo, $mailAccount) extends MailAccountRepository {
            public function __construct(PDO $pdo, private MailAccount $acc) { parent::__construct($pdo); }
            public function findById(int $id): ?MailAccount { return $id === $this->acc->id ? $this->acc : null; }
            public function findOutboundAccountForServiceCenter(int $serviceCenterId): ?MailAccount { return $serviceCenterId === 1 ? $this->acc : null; }
            public function findDefaultOutboundAccount(): ?MailAccount { return $this->acc; }
            public function getAllConfiguredEmailAddresses(): array { return [strtolower($this->acc->emailAddress)]; }
        };

        $mailProfRepo = new class($pdo, $centerProfile) extends MailCenterProfileRepository {
            public function __construct(PDO $pdo, private MailCenterProfile $profile) { parent::__construct($pdo); }
            public function findByServiceCenterId(int $serviceCenterId): ?MailCenterProfile { return $serviceCenterId === 1 ? $this->profile : null; }
        };

        $bpRepo = new class($pdo, $blueprint) extends AppProcurementBlueprintRepository {
            public function __construct(PDO $pdo, private AppProcurementBlueprint $bp) { parent::__construct($pdo); }
            public function findById(int $id): ?AppProcurementBlueprint { return $id === 1 ? $this->bp : null; }
            public function findDefault(): ?AppProcurementBlueprint { return $this->bp; }
        };

        $procRepo = new class($pdo, $state, $utc, $users, $centers) extends AppProcurementRepository {
            public function __construct(PDO $pdo, private object $state, private DateTimeZone $utc, private array $users, private array $centers) { parent::__construct($pdo); }
            public function countForDatePrefix(string $datePrefix): int
            {
                $cnt = 0;
                foreach ($this->state->requests as $r) {
                    if (str_starts_with($r->requestNumber, $datePrefix)) { $cnt++; }
                }
                return $cnt;
            }
            public function findById(int $id): ?AppProcurementRequest { return $this->state->requests[$id] ?? null; }
            public function findByRequestNumber(string $requestNumber): ?AppProcurementRequest
            {
                foreach ($this->state->requests as $r) {
                    if ($r->requestNumber === $requestNumber) { return $r; }
                }
                return null;
            }
            public function insert(array $data): int
            {
                $id = $this->state->nextId++;
                $scId = $data[':service_center_id'] ?? 1;
                $reqUser = $this->users[(int) $data[':requester_user_id']] ?? null;
                $this->state->requests[$id] = new AppProcurementRequest(
                    id: $id, requestNumber: (string) $data[':request_number'], blueprintId: (int) $data[':blueprint_id'],
                    title: (string) $data[':title'], applicationName: (string) $data[':application_name'],
                    vendorName: (string) $data[':vendor_name'], targetVersion: $data[':target_version'] ?? null,
                    deploymentModel: ApplicationDeploymentModel::tryFrom((string) $data[':deployment_model']) ?? ApplicationDeploymentModel::SAAS,
                    status: ProcurementStatus::tryFrom((string) $data[':status']) ?? ProcurementStatus::DRAFT,
                    currentStageKey: $data[':current_stage_key'] ?? null, requesterUserId: (int) $data[':requester_user_id'],
                    businessOwnerUserId: null, technicalOwnerUserId: null, serviceCenterId: $scId,
                    costCenter: null, estimatedUsersCount: null, estimatedOneTimeCost: null, estimatedAnnualCost: null,
                    currency: 'EUR', intakeData: [], blueprintSnapshot: [], finalDecisionSummary: null,
                    compiledConditionsText: null, linkedCmdbCiId: null, linkedContractId: null, linkedLicenseId: null,
                    linkedChangeTicketId: null, finalPdfStoragePath: null, finalPdfSha256: null,
                    submittedAt: !empty($data[':submitted_at']) ? new DateTimeImmutable((string) $data[':submitted_at'], $this->utc) : null,
                    completedAt: null,
                    createdAt: new DateTimeImmutable((string) $data[':created_at'], $this->utc),
                    updatedAt: new DateTimeImmutable((string) $data[':updated_at'], $this->utc),
                    slaProfileId: 1, slaTargetDays: 10,
                    slaDueAt: (new DateTimeImmutable((string) $data[':created_at'], $this->utc))->modify('+10 days'),
                    requesterName: $reqUser?->fullName(),
                    serviceCenterName: $scId !== null && isset($this->centers[$scId]) ? $this->centers[$scId]->name : null,
                    vendorContactName: $data[':vendor_contact_name'] ?? null,
                    vendorContactEmail: $data[':vendor_contact_email'] ?? null,
                );
                return $id;
            }
            public function updateVendorContact(int $id, ?string $vendorContactName, ?string $vendorContactEmail, string $updatedAt): void
            {
                $old = $this->state->requests[$id] ?? null;
                if ($old === null) { return; }
                $this->state->requests[$id] = $this->cloneReq($old, [
                    'vendorContactName'  => $vendorContactName !== null && trim($vendorContactName) !== '' ? trim($vendorContactName) : null,
                    'vendorContactEmail' => $vendorContactEmail !== null && trim($vendorContactEmail) !== '' ? trim($vendorContactEmail) : null,
                ]);
            }
            public function updateStatusAndStage(int $id, ProcurementStatus $status, ?string $currentStageKey, ?string $compiledConditionsText, ?string $completedAt, string $updatedAt): void
            {
                $old = $this->state->requests[$id] ?? null;
                if ($old === null) { return; }
                $this->state->requests[$id] = $this->cloneReq($old, [
                    'status' => $status, 'currentStageKey' => $currentStageKey,
                ]);
            }
            public function insertAttachment(int $procurementId, ?int $gateInstanceId, int $uploadedByUserId, ProcurementDocumentCategory $category, string $originalFilename, string $storagePath, string $mimeType, int $fileSizeBytes, string $sha256Hash, ?string $extractedText, string $extractionStatus, string $createdAt, ?int $testCaseId = null, ?int $procurementEmailId = null): int
            {
                $id = $this->state->nextId++;
                $this->state->attachments[$id] = new AppProcurementAttachment(
                    id: $id, procurementId: $procurementId, gateInstanceId: $gateInstanceId,
                    uploadedByUserId: $uploadedByUserId, documentCategory: $category, originalFilename: $originalFilename,
                    storagePath: $storagePath, mimeType: $mimeType, fileSizeBytes: $fileSizeBytes, sha256Hash: $sha256Hash,
                    extractedText: $extractedText, extractionStatus: $extractionStatus,
                    createdAt: new DateTimeImmutable($createdAt, $this->utc), testCaseId: $testCaseId,
                    procurementEmailId: $procurementEmailId,
                );
                return $id;
            }
            public function findAttachmentsByProcurementId(int $procurementId): array
            {
                return array_values(array_filter($this->state->attachments, static fn(AppProcurementAttachment $a): bool => $a->procurementId === $procurementId));
            }
            public function markAttachmentInternal(int $attachmentId, bool $isInternal = true): void
            {
                $a = $this->state->attachments[$attachmentId] ?? null;
                if ($a === null) { return; }
                $this->state->attachments[$attachmentId] = new AppProcurementAttachment(
                    id: $a->id, procurementId: $a->procurementId, gateInstanceId: $a->gateInstanceId,
                    uploadedByUserId: $a->uploadedByUserId, documentCategory: $a->documentCategory,
                    originalFilename: $a->originalFilename, storagePath: $a->storagePath,
                    mimeType: $a->mimeType, fileSizeBytes: $a->fileSizeBytes, sha256Hash: $a->sha256Hash,
                    extractedText: $a->extractedText, extractionStatus: $a->extractionStatus,
                    createdAt: $a->createdAt, uploadedByName: $a->uploadedByName,
                    gateTitle: $a->gateTitle, testCaseId: $a->testCaseId,
                    procurementEmailId: $a->procurementEmailId, isInternal: $isInternal,
                );
            }
            public function ensureEnterpriseGovernanceSchema(): void {}
            public function cloneReq(AppProcurementRequest $r, array $overrides): AppProcurementRequest
            {
                return new AppProcurementRequest(
                    id: $r->id, requestNumber: $r->requestNumber, blueprintId: $r->blueprintId,
                    title: $r->title, applicationName: $r->applicationName, vendorName: $r->vendorName,
                    targetVersion: $r->targetVersion, deploymentModel: $r->deploymentModel,
                    status: $overrides['status'] ?? $r->status, currentStageKey: $overrides['currentStageKey'] ?? $r->currentStageKey,
                    requesterUserId: $r->requesterUserId, businessOwnerUserId: $r->businessOwnerUserId,
                    technicalOwnerUserId: $r->technicalOwnerUserId, serviceCenterId: $r->serviceCenterId,
                    costCenter: $r->costCenter, estimatedUsersCount: $r->estimatedUsersCount,
                    estimatedOneTimeCost: $r->estimatedOneTimeCost, estimatedAnnualCost: $r->estimatedAnnualCost,
                    currency: $r->currency, intakeData: $r->intakeData, blueprintSnapshot: $r->blueprintSnapshot,
                    finalDecisionSummary: $r->finalDecisionSummary, compiledConditionsText: $r->compiledConditionsText,
                    linkedCmdbCiId: $r->linkedCmdbCiId, linkedContractId: $r->linkedContractId,
                    linkedLicenseId: $r->linkedLicenseId, linkedChangeTicketId: $r->linkedChangeTicketId,
                    finalPdfStoragePath: $r->finalPdfStoragePath, finalPdfSha256: $r->finalPdfSha256,
                    submittedAt: $r->submittedAt, completedAt: $r->completedAt, createdAt: $r->createdAt, updatedAt: $r->updatedAt,
                    slaProfileId: $r->slaProfileId,
                    slaPausedAt: array_key_exists('slaPausedAt', $overrides) ? $overrides['slaPausedAt'] : $r->slaPausedAt,
                    totalSlaPauseMinutes: $overrides['totalSlaPauseMinutes'] ?? $r->totalSlaPauseMinutes,
                    slaTargetDays: $r->slaTargetDays,
                    slaDueAt: array_key_exists('slaDueAt', $overrides) ? $overrides['slaDueAt'] : $r->slaDueAt,
                    totalApplicantWaitMinutes: $overrides['totalApplicantWaitMinutes'] ?? $r->totalApplicantWaitMinutes,
                    requesterName: $r->requesterName, serviceCenterName: $r->serviceCenterName,
                    vendorContactName: array_key_exists('vendorContactName', $overrides) ? $overrides['vendorContactName'] : $r->vendorContactName,
                    vendorContactEmail: array_key_exists('vendorContactEmail', $overrides) ? $overrides['vendorContactEmail'] : $r->vendorContactEmail,
                );
            }
        };

        $gateRepo = new class($pdo, $state, $utc) extends AppProcurementGateRepository {
            public function __construct(PDO $pdo, private object $state, private DateTimeZone $utc) { parent::__construct($pdo); }
            public function insert(array $data): int
            {
                $id = $this->state->nextId++;
                $nowDt = new DateTimeImmutable((string) ($data[':created_at'] ?? '2026-12-04 09:00:00'), $this->utc);
                $this->state->gates[$id] = new AppProcurementGateInstance(
                    id: $id, procurementId: (int) $data[':procurement_id'], stageKey: (string) $data[':stage_key'],
                    stageTitle: (string) $data[':stage_title'], stageOrder: (int) $data[':stage_order'],
                    gateKey: (string) $data[':gate_key'], gateTitle: (string) $data[':gate_title'],
                    gateOrder: (int) $data[':gate_order'], dependsOnGateKeys: [],
                    assigneeType: (string) $data[':assignee_type'], assigneeValue: (string) $data[':assignee_value'],
                    status: ProcurementGateStatus::tryFrom((string) $data[':status']) ?? ProcurementGateStatus::PENDING,
                    formSchema: [], formData: [], conditionsText: null, decisionComment: null,
                    aiAssisted: false, aiSourceAttachmentIds: [],
                    decidedByUserId: null, onBehalfOfUserId: null, activatedAt: $nowDt, decidedAt: null,
                    createdAt: $nowDt, updatedAt: $nowDt, slaDueAt: $nowDt->modify('+5 days'),
                );
                return $id;
            }
            public function findById(int $id): ?AppProcurementGateInstance { return $this->state->gates[$id] ?? null; }
            public function findByProcurementId(int $procurementId): array
            {
                return array_values(array_filter($this->state->gates, static fn(AppProcurementGateInstance $g): bool => $g->procurementId === $procurementId));
            }
            public function updateStatus(int $id, ProcurementGateStatus $status, ?string $activatedAt, string $updatedAt): void
            {
                $g = $this->state->gates[$id] ?? null;
                if ($g === null) { return; }
                $this->state->gates[$id] = new AppProcurementGateInstance(
                    id: $g->id, procurementId: $g->procurementId, stageKey: $g->stageKey, stageTitle: $g->stageTitle,
                    stageOrder: $g->stageOrder, gateKey: $g->gateKey, gateTitle: $g->gateTitle, gateOrder: $g->gateOrder,
                    dependsOnGateKeys: $g->dependsOnGateKeys, assigneeType: $g->assigneeType, assigneeValue: $g->assigneeValue, status: $status,
                    formSchema: $g->formSchema, formData: $g->formData, conditionsText: $g->conditionsText,
                    decisionComment: $g->decisionComment, aiAssisted: $g->aiAssisted, aiSourceAttachmentIds: $g->aiSourceAttachmentIds,
                    decidedByUserId: $g->decidedByUserId, onBehalfOfUserId: $g->onBehalfOfUserId,
                    activatedAt: $g->activatedAt, decidedAt: $g->decidedAt, createdAt: $g->createdAt, updatedAt: $g->updatedAt,
                    slaDueAt: $g->slaDueAt, slaPauseMinutes: $g->slaPauseMinutes,
                );
            }
        };

        $emailRepo = new class($pdo, $state, $users) extends AppProcurementEmailRepository {
            public function __construct(PDO $pdo, private object $state, private array $users) { parent::__construct($pdo); }
            public function insert(int $procurementId, ?int $gateInstanceId, EmailDirection $direction, EmailRecipientType $recipientType, string $actionType, string $fromEmail, ?string $fromName, string $toEmail, ?string $toName, ?string $ccEmails, string $subject, string $bodyText, ?string $messageId, ?string $inReplyTo, ?string $referencesHeader, ?int $replyToEmailId, ?int $sentByUserId, ?int $mailAccountId, DateTimeImmutable $now): int
            {
                $id = $this->state->nextId++;
                $gateTitle = $gateInstanceId !== null && isset($this->state->gates[$gateInstanceId]) ? $this->state->gates[$gateInstanceId]->gateTitle : null;
                $senderUser = $sentByUserId !== null && isset($this->users[$sentByUserId]) ? $this->users[$sentByUserId]->fullName() : null;
                $this->state->emails[$id] = new AppProcurementEmail(
                    id: $id, procurementId: $procurementId, gateInstanceId: $gateInstanceId,
                    direction: $direction, recipientType: $recipientType, actionType: $actionType,
                    fromEmail: $fromEmail, fromName: $fromName, toEmail: $toEmail, toName: $toName,
                    ccEmails: $ccEmails, subject: $subject, bodyText: $bodyText, messageId: $messageId,
                    inReplyTo: $inReplyTo, referencesHeader: $referencesHeader, replyToEmailId: $replyToEmailId,
                    sentByUserId: $sentByUserId, sentByUserName: $senderUser, mailAccountId: $mailAccountId,
                    createdAt: $now, gateTitle: $gateTitle,
                );
                return $id;
            }
            public function findById(int $id): ?AppProcurementEmail { return $this->state->emails[$id] ?? null; }
            public function findByProcurementId(int $procurementId): array
            {
                return array_values(array_filter($this->state->emails, static fn(AppProcurementEmail $e): bool => $e->procurementId === $procurementId));
            }
            public function findByMessageId(string $messageId): ?AppProcurementEmail
            {
                $clean = trim($messageId);
                foreach ($this->state->emails as $e) {
                    if ($e->messageId === $clean) { return $e; }
                }
                return null;
            }
            public function findLatestByProcurementIdAndDirection(int $procurementId, EmailDirection $direction): ?AppProcurementEmail
            {
                $matches = array_values(array_filter($this->state->emails, static fn(AppProcurementEmail $e): bool => $e->procurementId === $procurementId && $e->direction === $direction));
                return $matches !== [] ? end($matches) : null;
            }
            public function markEmailInternal(int $emailId, bool $isInternal = true): void
            {
                $e = $this->state->emails[$emailId] ?? null;
                if ($e === null) { return; }
                $this->state->emails[$emailId] = new AppProcurementEmail(
                    id: $e->id, procurementId: $e->procurementId, gateInstanceId: $e->gateInstanceId,
                    direction: $e->direction, recipientType: $e->recipientType, actionType: $e->actionType,
                    fromEmail: $e->fromEmail, fromName: $e->fromName, toEmail: $e->toEmail, toName: $e->toName,
                    ccEmails: $e->ccEmails, subject: $e->subject, bodyText: $e->bodyText, messageId: $e->messageId,
                    inReplyTo: $e->inReplyTo, referencesHeader: $e->referencesHeader, replyToEmailId: $e->replyToEmailId,
                    sentByUserId: $e->sentByUserId, sentByUserName: $e->sentByUserName, mailAccountId: $e->mailAccountId,
                    createdAt: $e->createdAt, gateTitle: $e->gateTitle, isInternal: $isInternal,
                );
            }
        };

        $slaRepo = new class($pdo, $state, $procRepo) extends AppProcurementSlaRepository {
            public function __construct(PDO $pdo, private object $state, private $procRepo) { parent::__construct($pdo); }
            public function insertPause(int $procurementId, ?int $gateInstanceId, string $pauseReason, ?int $clarificationId, DateTimeImmutable $startedAt): int
            {
                $id = $this->state->nextId++;
                $this->state->pauses[$id] = new AppProcurementSlaPause($id, $procurementId, $gateInstanceId, $pauseReason, $clarificationId, $startedAt, null, 0, $startedAt, $startedAt);
                return $id;
            }
            public function closePause(int $pauseId, DateTimeImmutable $endedAt, int $netPausedMinutes): void
            {
                $p = $this->state->pauses[$pauseId] ?? null;
                if ($p === null) { return; }
                $this->state->pauses[$pauseId] = new AppProcurementSlaPause($p->id, $p->procurementId, $p->gateInstanceId, $p->pauseReason, $p->clarificationId, $p->startedAt, $endedAt, $netPausedMinutes, $p->createdAt, $endedAt);
            }
            public function hasOpenVendorPause(int $procurementId, ?int $gateInstanceId = null): bool
            {
                foreach ($this->state->pauses as $p) {
                    if ($p->procurementId === $procurementId && $p->pauseReason === 'waiting_for_vendor' && $p->endedAt === null && $p->gateInstanceId === $gateInstanceId) {
                        return true;
                    }
                }
                return false;
            }
            public function findOpenVendorPausesByProcurementId(int $procurementId, ?int $gateInstanceId = null): array
            {
                return array_values(array_filter($this->state->pauses, static fn(AppProcurementSlaPause $p): bool =>
                    $p->procurementId === $procurementId
                    && $p->pauseReason === 'waiting_for_vendor'
                    && $p->endedAt === null
                    && ($gateInstanceId === null || $p->gateInstanceId === $gateInstanceId || $p->gateInstanceId === null)
                ));
            }
            public function findPausesByProcurementId(int $procurementId): array
            {
                return array_values(array_filter($this->state->pauses, static fn(AppProcurementSlaPause $p): bool => $p->procurementId === $procurementId));
            }
            public function updateGateSlaData(int $gateId, int $netMinutes, int $pauseMinutes, ?DateTimeImmutable $slaDueAt = null, ?int $escalationLevel = null, ?DateTimeImmutable $lastEscalatedAt = null): void
            {
                $g = $this->state->gates[$gateId] ?? null;
                if ($g === null) { return; }
                $this->state->gates[$gateId] = new AppProcurementGateInstance(
                    id: $g->id, procurementId: $g->procurementId, stageKey: $g->stageKey, stageTitle: $g->stageTitle,
                    stageOrder: $g->stageOrder, gateKey: $g->gateKey, gateTitle: $g->gateTitle, gateOrder: $g->gateOrder,
                    dependsOnGateKeys: $g->dependsOnGateKeys, assigneeType: $g->assigneeType, assigneeValue: $g->assigneeValue, status: $g->status,
                    formSchema: $g->formSchema, formData: $g->formData, conditionsText: $g->conditionsText,
                    decisionComment: $g->decisionComment, aiAssisted: $g->aiAssisted, aiSourceAttachmentIds: $g->aiSourceAttachmentIds,
                    decidedByUserId: $g->decidedByUserId, onBehalfOfUserId: $g->onBehalfOfUserId,
                    activatedAt: $g->activatedAt, decidedAt: $g->decidedAt, createdAt: $g->createdAt, updatedAt: $g->updatedAt,
                    slaDueAt: $slaDueAt ?? $g->slaDueAt, netProcessingMinutes: $netMinutes, slaPauseMinutes: $pauseMinutes,
                );
            }
            public function updateRequestVendorPauseState(int $requestId, ?DateTimeImmutable $slaPausedAt, int $totalSlaPauseMinutes, ?DateTimeImmutable $slaDueAt = null): void
            {
                $old = $this->state->requests[$requestId] ?? null;
                if ($old === null) { return; }
                $overrides = ['slaPausedAt' => $slaPausedAt, 'totalSlaPauseMinutes' => $totalSlaPauseMinutes];
                if ($slaDueAt !== null) {
                    $overrides['slaDueAt'] = $slaDueAt;
                }
                $this->state->requests[$requestId] = $this->procRepo->cloneReq($old, $overrides);
            }
        };

        $coreSlaRepo = new class($pdo, $state, $now) extends SlaRepository {
            public function __construct(PDO $pdo, private object $state, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findProfileById(int $id): ?SlaProfile
            {
                return new SlaProfile(
                    id: 1, slug: 'standard-office', name: 'Standard Bürozeit', priority: \App\Enums\Priority::P3_MEDIUM,
                    responseTimeMinutes: 480, resolutionTimeMinutes: 2400, warningThresholdPercent: 75,
                    timezone: 'UTC', calendarCode: 'DE-BY', is24x7: false, businessDays: [1, 2, 3, 4, 5],
                    workStartTime: '08:00:00', workEndTime: '17:00:00', isActive: true, createdAt: $this->now, updatedAt: $this->now
                );
            }
            public function findHolidaysByCalendar(string $calendarCode = 'DE-BUND'): array { return []; }
            public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $scheduledAtUtc): int
            {
                $id = $this->state->nextId++;
                $this->state->mailQueue[] = $dto;
                return $id;
            }
            public function hasIngestedMessageId(string $messageId): bool
            {
                foreach ($this->state->ingestLogs as $log) {
                    if ($log['message_id'] === $messageId) { return true; }
                }
                return false;
            }
            public function countRecentIngestsBySender(string $senderEmail, DateTimeImmutable $sinceUtc): int { return 0; }
            public function insertIngestLog(string $messageId, ?string $inReplyTo, string $senderEmail, string $subject, ?int $ticketId, string $actionTaken, ?string $suppressionReason, DateTimeImmutable $processedAtUtc, ?int $mailAccountId = null, ?int $serviceCenterId = null, ?string $rawHeaders = null): int
            {
                $id = $this->state->nextId++;
                $this->state->ingestLogs[] = ['message_id' => $messageId, 'action_taken' => $actionTaken, 'reason' => $suppressionReason];
                return $id;
            }
        };

        $auditRepo = new class($pdo, $state) extends AuditLogRepository {
            public function __construct(PDO $pdo, private object $state) { parent::__construct($pdo); }
            public function record(RecordAuditLogDto $dto): int { $this->state->audits[] = $dto; return count($this->state->audits); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int { $this->state->audits[] = $dto; return count($this->state->audits); }
        };

        $slaService = new AppProcurementSlaService(
            clock:                 $this->clock,
            pdo:                   $pdo,
            slaCalculator:         new SlaCalculatorService($this->clock),
            procurementRepository: $procRepo,
            gateRepository:        $gateRepo,
            blueprintRepository:   $bpRepo,
            slaRepository:         $slaRepo,
            coreSlaRepository:     $coreSlaRepo,
            userRepository:        $userRepo,
            auditLogRepository:    $auditRepo,
        );

        $dispatcher = new EventDispatcher();
        $listener   = new QueueProcurementNotificationMailListener($coreSlaRepo, $userRepo, $pdo);
        $dispatcher->listen(ProcurementEmailReceivedEvent::class, $listener);

        $procService = new AppProcurementService(
            pdo:                   $pdo,
            procurementRepository: $procRepo,
            gateRepository:        $gateRepo,
            blueprintRepository:   $bpRepo,
            auditLogRepository:    $auditRepo,
            pdfService:            new AppProcurementPdfService($this->clock, $pdo, $auditRepo),
            clock:                 $this->clock,
            slaService:            $slaService,
            storageBaseDir:        $this->tempStorageDir,
        );

        $smtpQueue = new SmtpQueueService($coreSlaRepo, $this->clock, $mailAccRepo);

        $emailService = new ProcurementEmailService(
            pdo:                         $pdo,
            procurementRepository:       $procRepo,
            gateRepository:              $gateRepo,
            emailRepository:             $emailRepo,
            auditLogRepository:          $auditRepo,
            smtpQueueService:            $smtpQueue,
            clock:                       $this->clock,
            mailCenterProfileRepository: $mailProfRepo,
            mailAccountRepository:       $mailAccRepo,
            serviceCenterRepository:     $scRepo,
            userRepository:              $userRepo,
            slaService:                  $slaService,
            eventDispatcher:             $dispatcher,
            storageBaseDir:              $this->tempStorageDir,
        );

        return compact(
            'pdo', 'state', 'procService', 'emailService', 'slaService',
            'procRepo', 'gateRepo', 'emailRepo', 'coreSlaRepo', 'userRepo', 'auditRepo', 'scRepo'
        );
    }

    private function testEnumsAndTemplates(): void
    {
        $ev = NotificationEvent::PROCUREMENT_EMAIL_RECEIVED;
        $this->assert($ev->value === 'procurement.email_received', 'NotificationEvent::PROCUREMENT_EMAIL_RECEIVED Wert korrekt.');
        $this->assert($ev->categoryKey() === 'procurement', 'NotificationEvent Kategorie ist procurement.');
        $this->assert($ev->requiredModule() === SystemModule::APP_PROCUREMENT, 'NotificationEvent Modulbindung ist APP_PROCUREMENT.');
        $this->assert(!$ev->isMandatory(), 'PROCUREMENT_EMAIL_RECEIVED ist optional abwählbar.');

        $tpl = SystemEmailTemplate::PROCUREMENT_EMAIL_RECEIVED;
        $this->assert($tpl->value === 'procurement.email_received', 'SystemEmailTemplate Wert korrekt.');
        $this->assert($tpl->requiredModule() === SystemModule::APP_PROCUREMENT, 'SystemEmailTemplate Modulbindung ist APP_PROCUREMENT.');
        $this->assert(str_contains($tpl->defaultSubject(), '{request_number}'), 'Standard-Betreff enthält {request_number}.');
        $this->assert(str_contains($tpl->defaultBody(), '{email_excerpt}'), 'Standard-Text enthält {email_excerpt}.');
        $this->assert(count($tpl->placeholders()) >= 10, 'SystemEmailTemplate definiert alle Platzhalter.');
    }

    private function testMigrationAndTransferOrderIntegrity(): void
    {
        $root = dirname(__DIR__, 2);
        $files = [
            $root . '/database/migrations/071_add_procurement_email_communication.sql',
            $root . '/database/migrations/mysql/071_add_procurement_email_communication.sql',
            $root . '/database/migrations/pgsql/071_add_procurement_email_communication.sql',
            $root . '/database/migrations/sqlsrv/071_add_procurement_email_communication.sql',
        ];
        foreach ($files as $file) {
            $this->assert(is_file($file), "Migrationsdatei vorhanden: {$file}");
            $content = (string) file_get_contents($file);
            $this->assert(str_contains($content, 'app_procurement_emails'), "Migration enthält app_procurement_emails: {$file}");
            $this->assert(str_contains($content, 'vendor_contact_email'), "Migration enthält vendor_contact_email: {$file}");
            $this->assert(str_contains($content, 'procurement.email.send'), "Migration enthält procurement.email.send: {$file}");
        }

        $sqlsrvContent = (string) file_get_contents($root . '/database/migrations/sqlsrv/071_add_procurement_email_communication.sql');
        $this->assert(str_contains($sqlsrvContent, 'fk_proc_att_email') && str_contains($sqlsrvContent, 'ON DELETE NO ACTION'), 'SQL Server Migration nutzt ON DELETE NO ACTION (Msg 1785 Schutz).');

        $transferOrder = (new DatabaseMigrationService())->getTableTransferOrder();
        $idxEmails = array_search('app_procurement_emails', $transferOrder, true);
        $idxAtts   = array_search('app_procurement_attachments', $transferOrder, true);
        $this->assert($idxEmails !== false && $idxAtts !== false && $idxEmails < $idxAtts, 'app_procurement_emails steht vor app_procurement_attachments in TRANSFER_ORDER.');
    }

    private function testVendorContactAndOutboundEmailWithCcAndThreading(): void
    {
        $s = $this->createInMemoryStack();

        $req = $s['procService']->createRequest(new CreateProcurementRequestDto(
            blueprintId:        1,
            title:              'Einführung Acme SaaS',
            applicationName:    'Acme Cloud',
            vendorName:         'Acme Corp',
            deploymentModel:    ApplicationDeploymentModel::SAAS,
            requesterUserId:    1,
            serviceCenterId:    1,
            submitImmediately:  true,
            vendorContactName:  'Vertrieb Acme',
            vendorContactEmail: 'sales@acme.example',
        ));

        $this->assert(str_starts_with($req->requestNumber, 'APP#2026-12-04-'), 'Vorgangsnummer folgt APP#YYYY-MM-DD-XXXX.');
        $this->assert($req->vendorContactName === 'Vertrieb Acme', 'Hersteller-Ansprechpartner persistiert.');
        $this->assert($req->vendorContactEmail === 'sales@acme.example', 'Hersteller-E-Mail persistiert.');

        $invalidRejected = false;
        try {
            $s['procService']->updateVendorContact($req->id, 'Test', 'keine-mail', 2);
        } catch (ValidationException) {
            $invalidRejected = true;
        }
        $this->assert($invalidRejected, 'Ungültige Hersteller-E-Mail wird mit ValidationException abgewiesen.');

        $gates   = $s['gateRepo']->findByProcurementId($req->id);
        $isbGate = $gates[0];

        $sent = $s['emailService']->sendEmail(new SendProcurementEmailDto(
            procurementId:     $req->id,
            actorUserId:       2,
            toEmail:           'sales@acme.example',
            toName:            'Vertrieb Acme',
            ccEmails:          'legal@acme.example, sales@acme.example, security@acme.example',
            subject:           'Anforderung TOMs & ISO 27001',
            bodyText:          'Bitte senden Sie uns die aktuellen TOMs und das ISO-Zertifikat zu.',
            recipientType:     EmailRecipientType::THIRD_PARTY,
            gateInstanceId:    $isbGate->id,
            actionType:        'compose',
            pauseSlaForVendor: true,
        ));

        $this->assert($sent->direction === EmailDirection::OUTBOUND, 'Ausgehende E-Mail hat Direction OUTBOUND.');
        $this->assert($sent->fromEmail === 'beschaffung@example.test', 'Absender wird über Service-Center MailCenterProfile aufgelöst.');
        $this->assert(str_contains($sent->subject, "[{$req->requestNumber}]"), 'Betreff wird automatisch mit [APP#...] getaggt.');
        $this->assert($sent->gateInstanceId === $isbGate->id, 'Prüf-Gate-Zuordnung wurde gespeichert.');

        $sentQueue = array_values(array_filter($s['state']->mailQueue, static fn(EnqueueMailDto $m): bool => str_starts_with($m->eventName, 'procurement.email_sent')));
        $this->assert(count($sentQueue) === 3, 'Hauptempfänger und 2 deduplizierte CC-Empfänger landen in mail_queue.');
        $this->assert(str_contains($sentQueue[0]->bodyText, 'IT-Beschaffung'), 'Service-Center-Signatur wird an Queue-Mail angehängt.');

        $sentAudits = array_filter($s['state']->audits, static fn(RecordAuditLogDto $a): bool => $a->action === 'procurement.email.sent');
        $this->assert(count($sentAudits) === 1, 'Ausgehende E-Mail erzeugt atomaren Audit-Log-Eintrag.');

        $openPauses = $s['slaService']->getOpenVendorPauses($req->id);
        $this->assert(count($openPauses) === 1 && $openPauses[0]->pauseReason === 'waiting_for_vendor', 'Optionale Hersteller-SLA-Pause wurde gestartet.');
    }

    private function testInboundReplyWithAttachmentsAutoResumesVendorSlaAndNotifies(): void
    {
        $s = $this->createInMemoryStack();

        $req = $s['procService']->createRequest(new CreateProcurementRequestDto(
            blueprintId:        1,
            title:              'Einführung SecureTool',
            applicationName:    'SecureTool',
            vendorName:         'Secure GmbH',
            deploymentModel:    ApplicationDeploymentModel::SAAS,
            requesterUserId:    1,
            serviceCenterId:    1,
            submitImmediately:  true,
            vendorContactEmail: 'info@secure.example',
        ));
        $gates   = $s['gateRepo']->findByProcurementId($req->id);
        $isbGate = $gates[0];

        // 09:00 UTC: ISB sendet Anfrage an Hersteller und pausiert SLA
        $outbound = $s['emailService']->sendEmail(new SendProcurementEmailDto(
            procurementId:     $req->id,
            actorUserId:       2,
            toEmail:           'info@secure.example',
            subject:           'Bitte TOMs zusenden',
            bodyText:          'Wir benötigen die TOMs.',
            gateInstanceId:    $isbGate->id,
            pauseSlaForVendor: true,
        ));

        // 2 Stunden später (11:00 UTC): Verifizierter Hersteller-Kontakt antwortet per In-Reply-To mit 1 validem Text-Anhang + 1 blockierter PHP-Datei
        $this->currentTime = new DateTimeImmutable('2026-12-04 11:00:00', new DateTimeZone('UTC'));

        $res = $s['emailService']->ingestInboundReply(
            fromEmail:            'info@secure.example',
            toEmail:              'beschaffung@example.test',
            subject:              'AW: Ihre Anfrage (ohne Tag im Betreff)',
            bodyText:             'Anbei erhalten Sie unsere aktuellen TOMs.',
            fromName:             'Secure Compliance Team',
            messageId:            '<vendor-reply-001@secure.example>',
            inReplyTo:            $outbound->messageId,
            referencesHeader:     $outbound->messageId,
            mailAccountId:        10,
            fallbackAuthorUserId: 1,
            attachments: [
                new InboundEmailAttachmentDto('TOMs_2026.txt', 'text/plain', 'Verschluesselung AES-256 und MFA verpflichtend.', strlen('Verschluesselung AES-256 und MFA verpflichtend.')),
                new InboundEmailAttachmentDto('shell.php', 'application/x-php', '<?php echo "bad";', strlen('<?php echo "bad";')),
            ],
        );

        $this->assert($res !== null && $res['procurementId'] === $req->id, 'Antwort wird auch ohne Betreff-Tag über In-Reply-To zugeordnet.');
        $this->assert($res['attachmentsImported'] === 1, 'Valider Anhang wird importiert, gefährliche .php-Datei sicher blockiert.');

        $emails = $s['emailService']->listEmailsForProcurement($req->id);
        $this->assert(count($emails) === 2, 'Thread enthält ausgehende und eingehende Nachricht.');
        $inbound = $emails[1];
        $this->assert($inbound->direction === EmailDirection::INBOUND, 'Zweite Mail hat Direction INBOUND.');
        $this->assert($inbound->gateInstanceId === $isbGate->id, 'Eingehende Antwort erbt gate_instance_id aus dem Thread.');
        $this->assert($inbound->replyToEmailId === $outbound->id, 'reply_to_email_id verweist auf Ausgangsmail.');

        $atts = $s['procRepo']->findAttachmentsByProcurementId($req->id);
        $this->assert(count($atts) === 1, 'Genau 1 sicherer Anhang in app_procurement_attachments.');
        $this->assert($atts[0]->documentCategory === ProcurementDocumentCategory::GENERAL, 'Importierter Anhang hat Kategorie GENERAL.');
        $this->assert($atts[0]->procurementEmailId === $inbound->id, 'Anhang ist mit procurement_email_id verknüpft.');
        $this->assert($atts[0]->extractedText !== null && str_contains($atts[0]->extractedText, 'AES-256'), 'Text aus Anhang wurde automatisch extrahiert.');

        $this->assert($s['slaService']->getOpenVendorPauses($req->id) === [], 'Hersteller-SLA-Pause wurde bei Antwort automatisch beendet.');
        $reloadedReq = $s['procRepo']->findById($req->id);
        $this->assert($reloadedReq !== null && $reloadedReq->totalSlaPauseMinutes === 120, '120 Minuten Hersteller-Wartezeit in total_sla_pause_minutes verbucht.');
        $this->assert($reloadedReq->totalApplicantWaitMinutes === 0, 'Antragsteller-Wartezeit bleibt unberührt (0 Min).');
        $this->assert(!$reloadedReq->isSlaPaused(), 'sla_paused_at wurde nach Wiederaufnahme geleert.');

        $notifs = array_values(array_filter($s['state']->mailQueue, static fn(EnqueueMailDto $m): bool => $m->eventName === 'procurement.email_received'));
        $this->assert(count($notifs) === 1 && $notifs[0]->recipientEmail === 'isb@example.test', 'Ursprünglicher Absender (ISB) wird per PROCUREMENT_EMAIL_RECEIVED benachrichtigt.');
        $this->assert(str_contains($notifs[0]->bodyText, 'TOMs_2026.txt'), 'Benachrichtigung nennt importierte Anhänge.');
    }

    private function testInboundMatchingWorksInDraftAndCompletedAndWithoutTicketing(): void
    {
        $s = $this->createInMemoryStack();

        $draft = $s['procService']->createRequest(new CreateProcurementRequestDto(
            blueprintId:       1,
            title:             'Entwurf Tool',
            applicationName:   'DraftApp',
            vendorName:        'DraftVendor',
            deploymentModel:   ApplicationDeploymentModel::SAAS,
            requesterUserId:   1,
            serviceCenterId:   1,
            submitImmediately: false,
        ));
        $this->assert($draft->status === ProcurementStatus::DRAFT, 'Vorgang ist im Status DRAFT.');

        $_ENV['MODULE_TICKETING_ENABLED'] = 'false';
        $_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED'] = 'false';
        $_ENV['MODULE_APP_PROCUREMENT_ENABLED'] = 'true';
        ModuleManagementService::clearCache();

        try {
            $ticketRepo    = new TicketRepository($s['pdo']);
            $ticketService = (new ReflectionClass(TicketService::class))->newInstanceWithoutConstructor();
            $ingest        = new ImapIngestService(
                ticketService:           $ticketService,
                ticketRepository:        $ticketRepo,
                slaRepository:           $s['coreSlaRepo'],
                userRepository:          $s['userRepo'],
                clock:                   $this->clock,
                moduleService:           new ModuleManagementService($s['pdo']),
                serviceCenterRepository: $s['scRepo'],
                procurementEmailService: $s['emailService'],
            );

            $result = $ingest->processInboundEmail(new InboundEmailDto(
                messageId:  '<draft-offer-01@draftvendor.example>',
                inReplyTo:  null,
                references: null,
                fromEmail:  'angebot@draftvendor.example',
                fromName:   'DraftVendor Sales',
                subject:    "Ihr unverbindliches Angebot [{$draft->requestNumber}]",
                bodyText:   'Hier vorab unser Angebot für DraftApp.',
                headers:    ['to' => 'beschaffung@example.test'],
            ));
            $this->assert($result['action'] === 'commented_procurement', 'ImapIngestService ordnet APP#-Mail auch bei deaktiviertem Ticketing & Status DRAFT zu.');

            $s['procRepo']->updateStatusAndStage($draft->id, ProcurementStatus::COMPLETED, null, null, '2026-12-04 10:00:00', '2026-12-04 10:00:00');

            $result2 = $ingest->processInboundEmail(new InboundEmailDto(
                messageId:  '<completed-cert-02@draftvendor.example>',
                inReplyTo:  null,
                references: null,
                fromEmail:  'support@draftvendor.example',
                fromName:   'DraftVendor Support',
                subject:    "Aktualisiertes Zertifikat {$draft->requestNumber}",
                bodyText:   'Anbei das neue Jahreszertifikat.',
                headers:    ['to' => 'beschaffung@example.test'],
            ));
            $this->assert($result2['action'] === 'commented_procurement', 'ImapIngestService archiviert E-Mails auch bei abgeschlossenen Akten (COMPLETED).');
            $reloaded = $s['procRepo']->findById($draft->id);
            $this->assert($reloaded !== null && $reloaded->status === ProcurementStatus::COMPLETED, 'Status einer abgeschlossenen Akte bleibt unverändert.');
        } finally {
            unset($_ENV['MODULE_TICKETING_ENABLED'], $_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED'], $_ENV['MODULE_APP_PROCUREMENT_ENABLED']);
            ModuleManagementService::clearCache();
        }
    }

    private function testConfidentialServiceCenterBlocksUnknownSubjectGuessing(): void
    {
        $s = $this->createInMemoryStack();

        $secretReq = $s['procService']->createRequest(new CreateProcurementRequestDto(
            blueprintId:        1,
            title:              'Vertrauliches Forensik-Tool',
            applicationName:    'SecretScan',
            vendorName:         'SecretVendor',
            deploymentModel:    ApplicationDeploymentModel::ON_PREMISE,
            requesterUserId:    1,
            serviceCenterId:    2,
            submitImmediately:  true,
            vendorContactEmail: 'known@secretvendor.example',
        ));

        $blocked = $s['emailService']->ingestInboundReply(
            fromEmail: 'attacker@evil.example',
            toEmail:   'beschaffung@example.test',
            subject:   "Re: [{$secretReq->requestNumber}] Geheim",
            bodyText:  'Ich versuche Daten einzuschleusen.',
            messageId: '<evil-1@evil.example>',
        );
        $this->assert($blocked === null, 'Vertrauliches Service-Center blockiert unbekannten Absender ohne Thread-Header.');

        $allowed = $s['emailService']->ingestInboundReply(
            fromEmail: 'known@secretvendor.example',
            toEmail:   'beschaffung@example.test',
            subject:   "Re: [{$secretReq->requestNumber}] Angebot",
            bodyText:  'Hier unser vertrauliches Angebot.',
            messageId: '<vendor-secret-1@secretvendor.example>',
        );
        $this->assert($allowed !== null && $allowed['procurementId'] === $secretReq->id, 'Bekannter Hersteller-Kontakt wird im vertraulichen Service-Center akzeptiert.');
    }

    private function testPdfDossierContainsVendorContactAndEmailSummaryTable(): void
    {
        $s = $this->createInMemoryStack();

        $req = $s['procService']->createRequest(new CreateProcurementRequestDto(
            blueprintId:        1,
            title:              'PDF Korrespondenz-Test',
            applicationName:    'DocMaster',
            vendorName:         'DocVendor AG',
            deploymentModel:    ApplicationDeploymentModel::SAAS,
            requesterUserId:    1,
            serviceCenterId:    1,
            submitImmediately:  true,
            vendorContactName:  'Erika Einkauf',
            vendorContactEmail: 'erika@docvendor.example',
        ));

        $s['emailService']->sendEmail(new SendProcurementEmailDto(
            procurementId: $req->id,
            actorUserId:   2,
            toEmail:       'erika@docvendor.example',
            subject:       'Angebotsanfrage DocMaster',
            bodyText:      'SEHR_GEHEIMER_VOLLTEXT_NICHT_IM_PDF',
        ));

        $emails     = $s['emailService']->listEmailsForProcurement($req->id);
        $pdfService = new AppProcurementPdfService($this->clock, $s['pdo'], $s['auditRepo']);
        $pdfBytes   = $pdfService->generateDossierPdf($req, [], [], [], [], [], [], [], $emails);

        $this->assert(str_starts_with($pdfBytes, '%PDF-1.4'), 'PDF-Dossier ist gültiges PDF 1.4.');
        $this->assert(str_contains($pdfBytes, 'Hersteller-Kontakt:'), 'PDF-Steckbrief enthält Hersteller-Kontakt.');
        $this->assert(str_contains($pdfBytes, 'erika@docvendor.example'), 'PDF enthält Hersteller-E-Mail.');
        $this->assert(str_contains($pdfBytes, '9. Chronologie'), 'Bestehendes Kapitel 9 bleibt unverändert erhalten.');
        $this->assert(str_contains($pdfBytes, '10. '), 'Neues Kapitel 10 (E-Mail-Korrespondenz) ist im PDF vorhanden.');
        $this->assert(str_contains($pdfBytes, 'Angebotsanfrage DocMaster'), 'PDF-Tabelle listet den Betreff der E-Mail.');
        $this->assert(!str_contains($pdfBytes, 'SEHR_GEHEIMER_VOLLTEXT_NICHT_IM_PDF'), 'PDF-Übersicht enthält bewusst keine Volltexte.');
    }

    private function cleanupDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = $dir . '/' . $entry;
            if (is_dir($full)) {
                $this->cleanupDir($full);
            } else {
                @unlink($full);
            }
        }
        @rmdir($dir);
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new ProcurementEmailCommunicationTest())->runAll();
}
