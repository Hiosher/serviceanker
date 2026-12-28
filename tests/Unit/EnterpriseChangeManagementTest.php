<?php
declare(strict_types=1);

namespace Tests\Unit;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__, 2));

use App\Core\ClockInterface;
use App\DTOs\AddChangeCommentDto;
use App\DTOs\AdvanceChangePhaseDto;
use App\DTOs\AuditLogFilterDto;
use App\DTOs\CreateChangeRequestDto;
use App\DTOs\CreateChangeSubtaskDto;
use App\DTOs\DecideChangeApprovalDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveBroadcastDto;
use App\DTOs\SaveChangeTemplateDto;
use App\DTOs\SaveDeploymentTypeDto;
use App\DTOs\TicketFilterDto;
use App\Enums\ApprovalStatus;
use App\Enums\BroadcastSeverity;
use App\Enums\BroadcastStatus;
use App\Enums\ChangeCategory;
use App\Enums\ChangeOutcome;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\CiStatus;
use App\Enums\EmailDirection;
use App\Enums\EmailRecipientType;
use App\Enums\Impact;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Exceptions\AuthorizationException;
use App\Models\ChangeApproval;
use App\Models\ChangeComment;
use App\Models\ChangeDeploymentType;
use App\Models\ChangeEmail;
use App\Models\ChangeRequest;
use App\Models\ChangeSubtask;
use App\Models\ChangeTemplate;
use App\Models\ChangeWorkflowStep;
use App\Repositories\AuditLogRepository;
use App\Repositories\ChangeEmailRepository;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\ChangeTemplateRepository;
use App\Repositories\ChangeWorkflowRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\StatusPageRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserDeputyRepository;
use App\Repositories\UserRepository;
use App\Services\ChangeEmailService;
use App\Services\ChangeManagementService;
use App\Services\ChangeTemplateService;
use App\Services\ChangeWorkflowService;
use App\Services\PriorityMatrixService;
use App\Services\SmtpQueueService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use ReflectionClass;
use RuntimeException;

/**
 * Unit- & Integrations-Tests für das eigenständige Enterprise Change Management (F-018 / F-071).
 */
final class EnterpriseChangeManagementTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testChangeDomainEnums();
        $this->testTicketTypeHasNoChangeCase();
        $this->testStandaloneChangeLifecycleAndWorkflow();
        $this->testChangeTemplatesAndRequesterIsolation();
        $this->testBidirectionalChangeEmailMatching();
        $this->testMigrationsExistForAllDialects();
        $this->testTicketRepositoryIgnoresLegacyChangeTickets();
        $this->testFindLinkedAssetsMatchesCmdbSchema();
        $this->testChangeDetailDependenciesAndIntegrations();

        echo "✅ [OK] EnterpriseChangeManagementTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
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

    private function createClock(string $ts = '2026-11-27 10:00:00'): ClockInterface
    {
        return new class($ts) implements ClockInterface {
            public function __construct(private string $ts) {}
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable($this->ts, new DateTimeZone('UTC'));
            }
        };
    }

    /**
     * @return array{
     *   pdo: PDO,
     *   changeRepo: ChangeManagementRepository,
     *   tplRepo: ChangeTemplateRepository,
     *   wfRepo: ChangeWorkflowRepository,
     *   emailRepo: ChangeEmailRepository,
     *   cmdbRepo: CmdbRepository,
     *   auditRepo: AuditLogRepository,
     *   auditEntries: \ArrayObject<int, RecordAuditLogDto>
     * }
     */
    private function createInMemoryStack(): array
    {
        $pdo = $this->createFakePdo();
        /** @var \ArrayObject<int, RecordAuditLogDto> $auditEntries */
        $auditEntries = new \ArrayObject();

        $auditRepo = new class($pdo, $auditEntries) extends AuditLogRepository {
            public function __construct(PDO $p, private \ArrayObject $entries) { parent::__construct($p); }
            public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $occurredAt = null): int
            {
                $this->entries->append($dto);
                return $this->entries->count();
            }
        };

        $cmdbRepo = new class($pdo) extends CmdbRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function updateStatus(int $ciId, CiStatus $status, ?DateTimeImmutable $now = null): void {}
        };

        $changeRepo = new class($pdo) extends ChangeManagementRepository {
            /** @var array<int, ChangeDeploymentType> */
            private array $depTypes = [];
            /** @var array<int, ChangeRequest> */
            private array $changes = [];
            /** @var array<int, list<int>> */
            private array $assetLinks = [];
            /** @var array<int, list<int>> */
            private array $ticketLinks = [];
            /** @var array<int, list<ChangeComment>> */
            private array $comments = [];
            /** @var array<int, ChangeSubtask> */
            private array $subtasks = [];
            private int $nextId = 1;

            public function __construct(PDO $p) { parent::__construct($p); }
            public function findDeploymentTypeBySlug(string $slug): ?ChangeDeploymentType
            {
                foreach ($this->depTypes as $dt) { if ($dt->slug === $slug) return $dt; }
                return null;
            }
            public function findDeploymentTypeById(int $id): ?ChangeDeploymentType { return $this->depTypes[$id] ?? null; }
            public function insertDeploymentType(ChangeDeploymentType $type): int
            {
                $id = $this->nextId++;
                $this->depTypes[$id] = new ChangeDeploymentType($id, $type->slug, $type->name, $type->description, $type->icon, $type->defaultRiskLevel, $type->requiresCabByDefault, $type->sortOrder, $type->isActive, $type->createdAt, $type->updatedAt);
                return $id;
            }
            public function nextChangeNumber(DateTimeImmutable $now): string
            {
                return 'CHG#' . $now->format('Y-m-d') . '-' . str_pad((string) (count($this->changes) + 1), 4, '0', STR_PAD_LEFT);
            }
            public function insertChange(ChangeRequest $change): int
            {
                $id = $this->nextId++;
                $this->changes[$id] = new ChangeRequest(
                    id: $id, changeNumber: $change->changeNumber, templateId: $change->templateId, serviceCenterId: $change->serviceCenterId,
                    requesterId: $change->requesterId, assignedUserId: $change->assignedUserId, title: $change->title, description: $change->description,
                    changeCategory: $change->changeCategory, targetType: $change->targetType, deploymentTypeId: $change->deploymentTypeId,
                    riskLevel: $change->riskLevel, impact: $change->impact, urgency: $change->urgency, priority: $change->priority,
                    changePhase: $change->changePhase, isEmergencyFastTrack: $change->isEmergencyFastTrack, emergencyJustification: $change->emergencyJustification,
                    plannedStartAt: $change->plannedStartAt, plannedEndAt: $change->plannedEndAt, actualStartAt: $change->actualStartAt, actualEndAt: $change->actualEndAt,
                    requiresDowntime: $change->requiresDowntime, estimatedDowntimeMinutes: $change->estimatedDowntimeMinutes,
                    implementationPlan: $change->implementationPlan, rollbackPlan: $change->rollbackPlan, testPlan: $change->testPlan,
                    communicationPlan: $change->communicationPlan, customFields: $change->customFields, publishMaintenanceWindow: $change->publishMaintenanceWindow,
                    monitoredServiceId: $change->monitoredServiceId, broadcastId: $change->broadcastId, relatedProblemId: $change->relatedProblemId,
                    relatedKnownErrorId: $change->relatedKnownErrorId, pirSummary: $change->pirSummary, outcome: $change->outcome,
                    pirCompletedByUserId: $change->pirCompletedByUserId, pirCompletedAt: $change->pirCompletedAt,
                    createdAt: $change->createdAt, updatedAt: $change->updatedAt,
                );
                return $id;
            }
            public function findById(int $changeId): ?ChangeRequest { return $this->changes[$changeId] ?? null; }
            public function findByNumber(string $changeNumber): ?ChangeRequest
            {
                foreach ($this->changes as $c) { if ($c->changeNumber === $changeNumber) return $c; }
                return null;
            }
            public function updatePhaseAndExecution(
                int $changeId, ChangePhase $phase, ?DateTimeImmutable $actualStartAt, ?DateTimeImmutable $actualEndAt,
                ?ChangeOutcome $outcome, ?string $pirSummary, ?int $pirCompletedByUserId, ?DateTimeImmutable $pirCompletedAt, DateTimeImmutable $now
            ): void {
                $c = $this->changes[$changeId];
                $this->changes[$changeId] = new ChangeRequest(
                    id: $c->id, changeNumber: $c->changeNumber, templateId: $c->templateId, serviceCenterId: $c->serviceCenterId,
                    requesterId: $c->requesterId, assignedUserId: $c->assignedUserId, title: $c->title, description: $c->description,
                    changeCategory: $c->changeCategory, targetType: $c->targetType, deploymentTypeId: $c->deploymentTypeId,
                    riskLevel: $c->riskLevel, impact: $c->impact, urgency: $c->urgency, priority: $c->priority,
                    changePhase: $phase, isEmergencyFastTrack: $c->isEmergencyFastTrack, emergencyJustification: $c->emergencyJustification,
                    plannedStartAt: $c->plannedStartAt, plannedEndAt: $c->plannedEndAt, actualStartAt: $actualStartAt, actualEndAt: $actualEndAt,
                    requiresDowntime: $c->requiresDowntime, estimatedDowntimeMinutes: $c->estimatedDowntimeMinutes,
                    implementationPlan: $c->implementationPlan, rollbackPlan: $c->rollbackPlan, testPlan: $c->testPlan,
                    communicationPlan: $c->communicationPlan, customFields: $c->customFields, publishMaintenanceWindow: $c->publishMaintenanceWindow,
                    monitoredServiceId: $c->monitoredServiceId, broadcastId: $c->broadcastId, relatedProblemId: $c->relatedProblemId,
                    relatedKnownErrorId: $c->relatedKnownErrorId, pirSummary: $pirSummary, outcome: $outcome,
                    pirCompletedByUserId: $pirCompletedByUserId, pirCompletedAt: $pirCompletedAt,
                    createdAt: $c->createdAt, updatedAt: $now,
                );
            }
            public function syncAssetLinks(int $changeId, array $ciIds): void { $this->assetLinks[$changeId] = array_values($ciIds); }
            public function findLinkedAssetIds(int $changeId): array { return $this->assetLinks[$changeId] ?? []; }
            public function linkTicket(int $changeId, int $ticketId, ?int $userId): void { $this->ticketLinks[$changeId][] = $ticketId; }
            public function findLinkedTickets(int $changeId): array
            {
                return array_map(static fn(int $tid): array => ['id' => $tid, 'ticket_number' => 'INC#' . $tid, 'title' => 'T', 'status' => 'new', 'type' => 'incident'], $this->ticketLinks[$changeId] ?? []);
            }
            public function insertComment(int $changeId, int $authorId, string $body, bool $isInternal, DateTimeImmutable $now): int
            {
                $id = $this->nextId++;
                $this->comments[$changeId][] = new ChangeComment($id, $changeId, $authorId, 'User #' . $authorId, 'agent', $body, $isInternal, $now);
                return $id;
            }
            public function findCommentsByChangeId(int $changeId, bool $includeInternal = true): array
            {
                $list = $this->comments[$changeId] ?? [];
                return $includeInternal ? $list : array_values(array_filter($list, static fn(ChangeComment $c): bool => !$c->isInternal));
            }
            public function insertSubtask(int $changeId, string $title, ?int $assignedUserId, int $sortOrder, DateTimeImmutable $now): int
            {
                $id = $this->nextId++;
                $this->subtasks[$id] = new ChangeSubtask($id, $changeId, $title, $assignedUserId, null, false, null, null, null, $sortOrder, $now);
                return $id;
            }
            public function findSubtaskById(int $subtaskId): ?ChangeSubtask { return $this->subtasks[$subtaskId] ?? null; }
            public function setSubtaskCompleted(int $subtaskId, bool $completed, ?int $userId, ?DateTimeImmutable $completedAt): void
            {
                $s = $this->subtasks[$subtaskId];
                $this->subtasks[$subtaskId] = new ChangeSubtask($s->id, $s->changeId, $s->title, $s->assignedUserId, $s->assignedUserName, $completed, $userId, null, $completedAt, $s->sortOrder, $s->createdAt);
            }
            public function findSubtasksByChangeId(int $changeId): array
            {
                return array_values(array_filter($this->subtasks, static fn(ChangeSubtask $s): bool => $s->changeId === $changeId));
            }
        };

        $tplRepo = new class($pdo) extends ChangeTemplateRepository {
            /** @var array<int, ChangeTemplate> */
            private array $items = [];
            private int $nextId = 1;
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findAll(bool $onlyActive = false, bool $onlyPublic = false): array
            {
                return array_values(array_filter($this->items, static function (ChangeTemplate $t) use ($onlyActive, $onlyPublic): bool {
                    if ($onlyActive && !$t->isActive) return false;
                    if ($onlyPublic && !$t->isPublic) return false;
                    return true;
                }));
            }
            public function findById(int $id): ?ChangeTemplate { return $this->items[$id] ?? null; }
            public function findBySlug(string $slug): ?ChangeTemplate
            {
                foreach ($this->items as $t) { if ($t->slug === $slug) return $t; }
                return null;
            }
            public function insert(ChangeTemplate $template): int
            {
                $id = $this->nextId++;
                $this->items[$id] = new ChangeTemplate(
                    $id, $template->name, $template->slug, $template->category, $template->description,
                    $template->formSchema, $template->workflowDefinition, $template->requiresApproval,
                    $template->defaultChangeCategory, $template->defaultTargetType, $template->defaultDeploymentTypeId,
                    $template->defaultRiskLevel, $template->defaultImpact, $template->defaultUrgency,
                    $template->defaultRollbackTemplate, $template->defaultTestPlanTemplate,
                    $template->isPublic, $template->isActive, $template->createdAt, $template->updatedAt
                );
                return $id;
            }
        };

        $wfRepo = new class($pdo) extends ChangeWorkflowRepository {
            /** @var array<int, ChangeApproval> */
            private array $approvals = [];
            private int $nextId = 1;
            public function __construct(PDO $p) { parent::__construct($p); }
            public function insertApproval(int $changeId, int $stepOrder, string $stepName, ?string $approverRole, ?int $approverId, ?string $approverSource, ?string $approverSourceRef, ?int $deputyUserId, ApprovalStatus $status, DateTimeImmutable $now): int
            {
                $id = $this->nextId++;
                $this->approvals[$id] = new ChangeApproval($id, $changeId, $stepOrder, $stepName, $approverRole, $approverId, null, $approverSource, $approverSourceRef, $deputyUserId, null, $status, null, null, null, null, $now);
                return $id;
            }
            public function findApprovalById(int $approvalId): ?ChangeApproval { return $this->approvals[$approvalId] ?? null; }
            public function findApprovalsByChangeId(int $changeId): array
            {
                return array_values(array_filter($this->approvals, static fn(ChangeApproval $a): bool => $a->changeId === $changeId));
            }
            public function decideApproval(int $approvalId, ApprovalStatus $decision, ?string $comment, int $decidedByUserId, DateTimeImmutable $now, bool $isOverride = false): void
            {
                $a = $this->approvals[$approvalId];
                $this->approvals[$approvalId] = new ChangeApproval($a->id, $a->changeId, $a->stepOrder, $a->stepName, $a->approverRole, $a->approverId, $a->approverName, $a->approverSource, $a->approverSourceRef, $a->deputyUserId, $a->deputyName, $decision, $comment, $decidedByUserId, null, $now, $a->createdAt, $isOverride);
            }
            public function findWorkflowStepByLinkedApproval(int $approvalId): ?ChangeWorkflowStep { return null; }
            public function findWorkflowStepsByChangeId(int $changeId, bool $onlyVisibleToRequester = false): array { return []; }
        };

        $emailRepo = new class($pdo) extends ChangeEmailRepository {
            /** @var array<int, ChangeEmail> */
            private array $emails = [];
            private int $nextId = 1;
            public function __construct(PDO $p) { parent::__construct($p); }
            public function insert(int $changeId, ?int $commentId, EmailDirection $direction, EmailRecipientType $recipientType, string $fromEmail, string $toEmail, ?string $ccEmails, string $subject, string $bodyText, ?string $messageId, ?string $inReplyTo, ?string $referencesHeader, ?int $sentByUserId, ?int $mailAccountId, DateTimeImmutable $now): int
            {
                $id = $this->nextId++;
                $this->emails[$id] = new ChangeEmail($id, $changeId, $commentId, $direction, $recipientType, $fromEmail, $toEmail, $ccEmails, $subject, $bodyText, $messageId, $inReplyTo, $referencesHeader, $sentByUserId, null, $mailAccountId, $now);
                return $id;
            }
            public function findByChangeId(int $changeId): array
            {
                return array_values(array_filter($this->emails, static fn(ChangeEmail $e): bool => $e->changeId === $changeId));
            }
            public function findChangeIdByMessageId(string $messageId): ?int
            {
                foreach ($this->emails as $e) { if ($e->messageId === $messageId) return $e->changeId; }
                return null;
            }
            public function markEmailInternal(int $emailId, bool $isInternal = true): void
            {
                $e = $this->emails[$emailId] ?? null;
                if ($e === null) {
                    return;
                }
                $this->emails[$emailId] = new ChangeEmail(
                    id: $e->id,
                    changeId: $e->changeId,
                    commentId: $e->commentId,
                    direction: $e->direction,
                    recipientType: $e->recipientType,
                    fromEmail: $e->fromEmail,
                    toEmail: $e->toEmail,
                    ccEmails: $e->ccEmails,
                    subject: $e->subject,
                    bodyText: $e->bodyText,
                    messageId: $e->messageId,
                    inReplyTo: $e->inReplyTo,
                    referencesHeader: $e->referencesHeader,
                    sentByUserId: $e->sentByUserId,
                    sentByUserName: $e->sentByUserName,
                    mailAccountId: $e->mailAccountId,
                    createdAt: $e->createdAt,
                    isInternal: $isInternal,
                );
            }
        };

        return [
            'pdo'          => $pdo,
            'changeRepo'   => $changeRepo,
            'tplRepo'      => $tplRepo,
            'wfRepo'       => $wfRepo,
            'emailRepo'    => $emailRepo,
            'cmdbRepo'     => $cmdbRepo,
            'auditRepo'    => $auditRepo,
            'auditEntries' => $auditEntries,
        ];
    }

    private function testChangeDomainEnums(): void
    {
        $this->assert(ChangePhase::DRAFT->value === 'draft', 'ChangePhase::DRAFT existiert');
        $this->assert(ChangePhase::DRAFT->label() === 'Entwurf', 'ChangePhase::DRAFT Label stimmt');
        $this->assert(ChangePhase::COMPLETED->isTerminal(), 'COMPLETED ist Endphase');
        $this->assert(!ChangePhase::SCHEDULED->isTerminal(), 'SCHEDULED ist keine Endphase');
        $this->assert(ChangePhase::IMPLEMENTING->isActiveForConflict(), 'IMPLEMENTING ist konfliktrelevant');
        $this->assert(!ChangePhase::DRAFT->isActiveForConflict(), 'DRAFT ist nicht konfliktrelevant');
        $this->assert(ChangeCategory::EMERGENCY_PATCH->value === 'emergency_patch', 'ChangeCategory::EMERGENCY_PATCH existiert');
        $this->assert(ChangeRiskLevel::HIGH->value === 'high', 'ChangeRiskLevel::HIGH existiert');
        $this->assert(ChangeTargetType::CMDB_ASSETS->value === 'cmdb_assets', 'ChangeTargetType::CMDB_ASSETS existiert');
        $this->assert(ChangeOutcome::SUCCESSFUL->value === 'successful', 'ChangeOutcome::SUCCESSFUL existiert');
    }

    private function testTicketTypeHasNoChangeCase(): void
    {
        $values = array_map(static fn(TicketType $t): string => $t->value, TicketType::cases());
        $this->assert(!in_array('change', $values, true), 'TicketType::CHANGE wurde vollständig entfernt (F-071)');
        $this->assert(in_array('incident', $values, true), 'TicketType::INCIDENT bleibt erhalten');
        $this->assert(in_array('service_request', $values, true), 'TicketType::SERVICE_REQUEST bleibt erhalten');
    }

    private function testStandaloneChangeLifecycleAndWorkflow(): void
    {
        $s = $this->createInMemoryStack();
        $clock = $this->createClock();

        $wfService = new ChangeWorkflowService($s['pdo'], $s['wfRepo'], $s['changeRepo'], $s['auditRepo'], $clock);
        $service = new ChangeManagementService(
            pdo:                $s['pdo'],
            changeRepository:   $s['changeRepo'],
            cmdbRepository:     $s['cmdbRepo'],
            auditLogRepository: $s['auditRepo'],
            priorityMatrix:     (new ReflectionClass(PriorityMatrixService::class))->newInstanceWithoutConstructor(),
            clock:              $clock,
            templateRepository: $s['tplRepo'],
            workflowService:    $wfService,
        );

        $dep = $service->createDeploymentType(
            new SaveDeploymentTypeDto(
                name:                 'Intune Rollout',
                slug:                 'intune',
                description:          'Client-Deployment',
                icon:                 'package',
                defaultRiskLevel:     ChangeRiskLevel::MEDIUM,
                requiresCabByDefault: true,
                sortOrder:            10,
                isActive:             true,
            ),
            1
        );
        $this->assert($dep->id > 0 && $dep->slug === 'intune', 'Ausbringungstyp wurde angelegt');

        $draft = $service->createChange(new CreateChangeRequestDto(
            requesterId:              2,
            requesterRoleSlug:        'agent',
            title:                    'Mail-Relay Patch',
            description:              'Sicherheitsupdate auf Mail-Relay-01',
            changeCategory:           ChangeCategory::UPDATE,
            targetType:               ChangeTargetType::CMDB_ASSETS,
            affectedCiIds:            [10],
            deploymentTypeId:         null,
            riskLevel:                ChangeRiskLevel::HIGH,
            impact:                   Impact::HIGH,
            urgency:                  Urgency::MEDIUM,
            plannedStartAt:           new DateTimeImmutable('2026-11-28 20:00:00', new DateTimeZone('UTC')),
            plannedEndAt:             new DateTimeImmutable('2026-11-28 22:00:00', new DateTimeZone('UTC')),
            requiresDowntime:         true,
            estimatedDowntimeMinutes: 15,
            implementationPlan:       'Paket einspielen und Dienst neu starten',
            rollbackPlan:             'VM-Snapshot zurückrollen',
            saveAsDraft:              true,
            initialLinkedTicketId:    77,
        ));
        $this->assert($draft->changePhase === ChangePhase::DRAFT, 'Entwurf startet in Phase DRAFT');
        $this->assert(str_starts_with($draft->changeNumber, 'CHG#2026-11-27-'), 'Change-Nummer nutzt CHG#-Schema');
        $this->assert(count($service->listLinkedTickets($draft->id)) === 1, 'Optionale Ticket-Verknüpfung wurde gespeichert');

        $submitted = $service->advancePhase(new AdvanceChangePhaseDto($draft->id, 2, 'agent', ChangePhase::SUBMITTED));
        $this->assert($submitted->changePhase === ChangePhase::CAB_REVIEW, 'HIGH-Change wechselt nach Einreichen in CAB_REVIEW');

        $approvals = $s['wfRepo']->findApprovalsByChangeId($draft->id);
        $this->assert(count($approvals) === 2, 'HIGH-Change erzeugt 2 CAB-Genehmigungsstufen');

        $afterStep1 = $wfService->decideApproval(new DecideChangeApprovalDto($approvals[0]->id, 5, 'teamlead', ApprovalStatus::APPROVED, 'OK'));
        $this->assert($afterStep1->changePhase === ChangePhase::CAB_REVIEW, 'Nach Stufe 1 bleibt Change in CAB_REVIEW');

        $afterStep2 = $wfService->decideApproval(new DecideChangeApprovalDto($approvals[1]->id, 3, 'approver', ApprovalStatus::APPROVED, 'CAB OK'));
        $this->assert($afterStep2->changePhase === ChangePhase::SCHEDULED, 'Nach voller Freigabe wechselt Change automatisch auf SCHEDULED');

        $service->addComment(new AddChangeCommentDto($draft->id, 2, 'Öffentlicher Hinweis', false));
        $service->addComment(new AddChangeCommentDto($draft->id, 2, 'Interne CAB-Notiz', true));
        $this->assert(count($service->listComments($draft->id, true)) === 2, 'Bearbeiter sieht interne und öffentliche Kommentare');
        $this->assert(count($service->listComments($draft->id, false)) === 1, 'Endanwender sieht nur öffentliche Kommentare');

        $stId = $service->addSubtask(new CreateChangeSubtaskDto($draft->id, 'Snapshot erstellen', 2), 2);
        $service->toggleSubtask($draft->id, $stId, 2);
        $subtasks = $service->listSubtasks($draft->id);
        $this->assert(count($subtasks) === 1 && $subtasks[0]->isCompleted, 'Teilaufgabe angelegt und abgehakt');

        $impl = $service->advancePhase(new AdvanceChangePhaseDto($draft->id, 2, 'agent', ChangePhase::IMPLEMENTING));
        $this->assert($impl->changePhase === ChangePhase::IMPLEMENTING && $impl->actualStartAt !== null, 'Durchführung gestartet');

        $done = $service->advancePhase(new AdvanceChangePhaseDto($draft->id, 2, 'agent', ChangePhase::COMPLETED, outcome: ChangeOutcome::SUCCESSFUL, pirSummary: 'Erfolgreich.'));
        $this->assert($done->changePhase === ChangePhase::COMPLETED && $done->outcome === ChangeOutcome::SUCCESSFUL, 'Change mit PIR abgeschlossen');
        $this->assert($s['auditEntries']->count() >= 8, 'Audit-Trail protokolliert alle Lebenszyklus-Aktionen');
    }

    private function testChangeTemplatesAndRequesterIsolation(): void
    {
        $s = $this->createInMemoryStack();
        $clock = $this->createClock();

        $tplService = new ChangeTemplateService($s['pdo'], $s['tplRepo'], $s['auditRepo'], $clock);
        $publicTpl = $tplService->create(new SaveChangeTemplateDto(
            'Standard-Software-Update', 'std-sw-update', 'Software', 'Öffentliche Vorlage',
            [['name' => 'app', 'label' => 'App', 'type' => 'text', 'required' => true]], [],
            false, ChangeCategory::UPDATE, ChangeTargetType::CMDB_ASSETS, null,
            ChangeRiskLevel::LOW, Impact::LOW, Urgency::LOW, 'Rollback', 'Test', true, true
        ), 1);

        $privateTpl = $tplService->create(new SaveChangeTemplateDto(
            'Interner Firewall-Umbau', 'int-fw-change', 'Netzwerk', 'Nur IT',
            [], [], true, ChangeCategory::MAINTENANCE, ChangeTargetType::CMDB_ASSETS, null,
            ChangeRiskLevel::HIGH, Impact::HIGH, Urgency::MEDIUM, null, null, false, true
        ), 1);

        $this->assert(count($tplService->listTemplates(true, true)) === 1, 'Nur 1 öffentliche Vorlage für Endanwender sichtbar');

        $service = new ChangeManagementService(
            pdo:                $s['pdo'],
            changeRepository:   $s['changeRepo'],
            cmdbRepository:     $s['cmdbRepo'],
            auditLogRepository: $s['auditRepo'],
            priorityMatrix:     (new ReflectionClass(PriorityMatrixService::class))->newInstanceWithoutConstructor(),
            clock:              $clock,
            templateRepository: $s['tplRepo'],
            workflowService:    new ChangeWorkflowService($s['pdo'], $s['wfRepo'], $s['changeRepo'], $s['auditRepo'], $clock),
        );

        $blocked = false;
        try {
            $service->createChange(new CreateChangeRequestDto(
                4, 'requester', 'Verbotener Change', 'Test', ChangeCategory::MAINTENANCE,
                ChangeTargetType::CMDB_ASSETS, [10], null, ChangeRiskLevel::HIGH, Impact::HIGH, Urgency::MEDIUM,
                new DateTimeImmutable('2026-11-28 20:00:00', new DateTimeZone('UTC')),
                new DateTimeImmutable('2026-11-28 22:00:00', new DateTimeZone('UTC')),
                false, 0, 'Plan', 'Rollback', templateId: $privateTpl->id
            ));
        } catch (AuthorizationException) {
            $blocked = true;
        }
        $this->assert($blocked, 'Endanwender wird bei nicht-öffentlicher Change-Vorlage blockiert');

        $reqChange = $service->createChange(new CreateChangeRequestDto(
            4, 'requester', 'Erlaubter Change', 'Update-Wunsch', ChangeCategory::UPDATE,
            ChangeTargetType::CMDB_ASSETS, [10], null, ChangeRiskLevel::LOW, Impact::LOW, Urgency::LOW,
            new DateTimeImmutable('2026-11-28 20:00:00', new DateTimeZone('UTC')),
            new DateTimeImmutable('2026-11-28 22:00:00', new DateTimeZone('UTC')),
            false, 0, 'Standard-Update', 'Rollback', templateId: $publicTpl->id
        ));
        $this->assert($reqChange->id > 0 && $reqChange->requesterId === 4, 'Endanwender kann öffentlichen Change anlegen');

        // Vorrangregel: Vorautorisierte Vorlage schlägt CAB-Pflicht des Ausbringungstyps
        $cabDep = $service->createDeploymentType(
            new SaveDeploymentTypeDto('gpo', 'GPO', 'AD GPO', 'sliders', ChangeRiskLevel::HIGH, true, 20, true),
            1
        );
        $stdOnCabDep = $service->createChange(new CreateChangeRequestDto(
            2, 'agent', 'Standard-GPO-Änderung', 'Vorautorisiert', ChangeCategory::UPDATE,
            ChangeTargetType::DEPLOYMENT_TYPE, [], $cabDep->id, ChangeRiskLevel::LOW, Impact::LOW, Urgency::LOW,
            new DateTimeImmutable('2026-11-28 20:00:00', new DateTimeZone('UTC')),
            new DateTimeImmutable('2026-11-28 22:00:00', new DateTimeZone('UTC')),
            false, 0, 'Standard-Plan', 'Rollback', templateId: $publicTpl->id
        ));
        $this->assert($stdOnCabDep->changePhase === ChangePhase::SCHEDULED, 'Vorautorisierte Vorlage überspringt CAB trotz CAB-Ausbringungstyp');

        // Fallback: Freier Change ohne Vorlage auf demselben Ausbringungstyp geht in CAB_REVIEW
        $freeOnCabDep = $service->createChange(new CreateChangeRequestDto(
            2, 'agent', 'Freie GPO-Änderung', 'Ohne Vorlage', ChangeCategory::UPDATE,
            ChangeTargetType::DEPLOYMENT_TYPE, [], $cabDep->id, ChangeRiskLevel::LOW, Impact::LOW, Urgency::LOW,
            new DateTimeImmutable('2026-11-28 20:00:00', new DateTimeZone('UTC')),
            new DateTimeImmutable('2026-11-28 22:00:00', new DateTimeZone('UTC')),
            false, 0, 'Freier Plan', 'Rollback', templateId: null
        ));
        $this->assert($freeOnCabDep->changePhase === ChangePhase::CAB_REVIEW, 'Freier Change ohne Vorlage nutzt CAB-Fallback des Ausbringungstyps');
    }

    private function testBidirectionalChangeEmailMatching(): void
    {
        $s = $this->createInMemoryStack();
        $clock = $this->createClock();

        $service = new ChangeManagementService(
            pdo:                $s['pdo'],
            changeRepository:   $s['changeRepo'],
            cmdbRepository:     $s['cmdbRepo'],
            auditLogRepository: $s['auditRepo'],
            priorityMatrix:     (new ReflectionClass(PriorityMatrixService::class))->newInstanceWithoutConstructor(),
            clock:              $clock,
        );

        $chg = $service->createChange(new CreateChangeRequestDto(
            2, 'agent', 'Zertifikatswechsel', 'TLS-Zertifikat erneuern', ChangeCategory::MAINTENANCE,
            ChangeTargetType::CMDB_ASSETS, [10], null, ChangeRiskLevel::LOW, Impact::LOW, Urgency::LOW,
            new DateTimeImmutable('2026-11-29 18:00:00', new DateTimeZone('UTC')),
            new DateTimeImmutable('2026-11-29 19:00:00', new DateTimeZone('UTC')),
            false, 0, 'Zertifikat austauschen', 'Altes Zertifikat wiederherstellen'
        ));

        $smtpStub = (new ReflectionClass(SmtpQueueService::class))->newInstanceWithoutConstructor();
        $emailService = new ChangeEmailService($s['pdo'], $s['changeRepo'], $s['emailRepo'], $s['auditRepo'], $smtpStub, $clock);

        $matchedId = $emailService->ingestInboundReply(
            fromEmail:            'partner@vendor.example',
            toEmail:              'changes@serviceanker.local',
            subject:              "Re: [{$chg->changeNumber}] Rückfrage zum Zeitfenster",
            bodyText:             'Wir bestätigen das Wartungsfenster.',
            messageId:            '<vendor-reply-1@vendor.example>',
            fallbackAuthorUserId: 2,
        );

        $this->assert($matchedId === $chg->id, 'Eingehende Antwort auf [CHG#...] wird automatisch dem Change zugeordnet');
        $emails = $emailService->listEmailsForChange($chg->id);
        $this->assert(count($emails) === 1 && $emails[0]->isInternal, 'Eingehende Antwort unbekannter Dritter wird intern in change_emails gespeichert (F-118)');
        $allComments = $service->listComments($chg->id, true);
        $this->assert(count($allComments) === 1 && $allComments[0]->isInternal, 'Eingehende Antwort unbekannter Dritter wird strikt als interner Kommentar ergänzt');
        $this->assert($service->listComments($chg->id, false) === [], 'Eingehende Antwort unbekannter Dritter bleibt für Endanwender verborgen');
    }

    private function testMigrationsExistForAllDialects(): void
    {
        $base = dirname(__DIR__, 2) . '/database/migrations';
        $this->assert(is_file($base . '/068_decouple_change_management.sql'), 'Root-Migration 068 existiert');
        $this->assert(is_file($base . '/mysql/068_decouple_change_management.sql'), 'MySQL-Migration 068 existiert');
        $this->assert(is_file($base . '/pgsql/068_decouple_change_management.sql'), 'PostgreSQL-Migration 068 existiert');
        $this->assert(is_file($base . '/sqlsrv/068_decouple_change_management.sql'), 'SQL-Server-Migration 068 existiert');

        foreach ([
            $base . '/070_cleanup_legacy_change_tickets.sql',
            $base . '/mysql/070_cleanup_legacy_change_tickets.sql',
            $base . '/pgsql/070_cleanup_legacy_change_tickets.sql',
            $base . '/sqlsrv/070_cleanup_legacy_change_tickets.sql',
        ] as $mig070) {
            $this->assert(is_file($mig070), 'Bereinigungsmigration 070 existiert: ' . basename(dirname($mig070)) . '/' . basename($mig070));
            $sql = (string) file_get_contents($mig070);
            $this->assert(str_contains($sql, "'change'"), 'Migration 070 bereinigt Legacy-Tickets mit type=change');
            $this->assert(!preg_match('/\b(DELETE|UPDATE)\b[^;]*audit_logs/i', $sql), 'Migration 070 lässt audit_logs (Append-Only) unangetastet');
        }
    }

    private function testTicketRepositoryIgnoresLegacyChangeTickets(): void
    {
        $now = '2026-12-04 12:00:00';
        $legacyChangeRow = [
            'id' => 501,
            'ticket_number' => 'CHG#2026-11-10-0001',
            'type' => 'change',
            'catalog_item_id' => null,
            'catalog_item_name' => null,
            'requester_id' => 1,
            'requester_name' => 'Max Mustermann',
            'requester_department' => 'IT',
            'assigned_agent_id' => null,
            'assigned_agent_name' => null,
            'master_ticket_id' => null,
            'title' => 'Alter Change-Eintrag',
            'description' => 'Altlast aus der Zeit vor F-071',
            'category' => 'Infrastruktur',
            'status' => 'new',
            'impact' => 'medium',
            'urgency' => 'medium',
            'priority' => 'p3_medium',
            'custom_fields' => null,
            'resolution_summary' => null,
            'version' => 1,
            'resolved_at' => null,
            'closed_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $validIncidentRow = array_merge($legacyChangeRow, [
            'id' => 502,
            'ticket_number' => 'INC#2026-12-04-0001',
            'type' => 'incident',
            'title' => 'Gültige Störung',
        ]);

        $makeMockPdo = static function (array $rows): PDO {
            return new class($rows) extends PDO {
                public string $lastSql = '';
                /** @var list<array<string, mixed>> */
                private array $rows;

                /** @param list<array<string, mixed>> $rows */
                public function __construct(array $rows)
                {
                    $this->rows = $rows;
                }

                public function prepare(string $query, array $options = []): \PDOStatement|false
                {
                    $this->lastSql = $query;
                    return $this->makeStmt($this->rows);
                }

                public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
                {
                    $this->lastSql = $query;
                    return $this->makeStmt($this->rows);
                }

                /** @param list<array<string, mixed>> $rows */
                private function makeStmt(array $rows): \PDOStatement
                {
                    return new class($rows) extends \PDOStatement {
                        private int $idx = 0;
                        /** @var list<array<string, mixed>> */
                        private array $rows;

                        /** @param list<array<string, mixed>> $rows */
                        public function __construct(array $rows)
                        {
                            $this->rows = $rows;
                        }

                        public function execute(?array $params = null): bool
                        {
                            $this->idx = 0;
                            return true;
                        }

                        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                        {
                            if ($this->idx >= count($this->rows)) {
                                return false;
                            }
                            return $this->rows[$this->idx++];
                        }
                    };
                }
            };
        };

        // 1. findByFilter filtert im SQL auf gültige Typen und überspringt defensive Altlasten ohne ValueError
        $pdoList = $makeMockPdo([$legacyChangeRow, $validIncidentRow]);
        $repoList = new TicketRepository($pdoList);
        $tickets = $repoList->findByFilter(new TicketFilterDto());
        $this->assert(str_contains($pdoList->lastSql, "t.`type` IN ('incident', 'service_request', 'problem')"), 'findByFilter schränkt SQL auf gültige TicketType-Werte ein');
        $this->assert(count($tickets) === 1 && $tickets[0]->id === 502 && $tickets[0]->type === TicketType::INCIDENT, 'findByFilter überspringt Legacy-Change-Zeile ohne HTTP 500');

        // 2. findById & findByTicketNumber liefern null statt ValueError bei Legacy-Change
        $pdoSingle = $makeMockPdo([$legacyChangeRow]);
        $repoSingle = new TicketRepository($pdoSingle);
        $this->assert($repoSingle->findById(501) === null, 'findById liefert null für Legacy-Change-Datensatz');
        $this->assert(str_contains($pdoSingle->lastSql, "t.`type` IN ('incident', 'service_request', 'problem')"), 'findById filtert SQL auf gültige TicketType-Werte');
        $this->assert($repoSingle->findByTicketNumber('CHG#2026-11-10-0001') === null, 'findByTicketNumber liefert null für Legacy-Change-Datensatz');
        $this->assert(str_contains($pdoSingle->lastSql, "t.`type` IN ('incident', 'service_request', 'problem')"), 'findByTicketNumber filtert SQL auf gültige TicketType-Werte');

        // 3. SLA-Check, Child-Tickets & External-Alarm-Lookup sind ebenfalls gegen Legacy-Change abgesichert
        $slaTickets = $repoList->findOpenTicketsForSlaCheck();
        $this->assert(str_contains($pdoList->lastSql, "t.`type` IN ('incident', 'service_request', 'problem')"), 'findOpenTicketsForSlaCheck filtert SQL auf gültige TicketType-Werte');
        $this->assert(count($slaTickets) === 1 && $slaTickets[0]->id === 502, 'findOpenTicketsForSlaCheck überspringt Legacy-Change-Zeile');

        $childTickets = $repoList->findOpenChildTickets(99);
        $this->assert(str_contains($pdoList->lastSql, "t.`type` IN ('incident', 'service_request', 'problem')"), 'findOpenChildTickets filtert SQL auf gültige TicketType-Werte');
        $this->assert(count($childTickets) === 1 && $childTickets[0]->id === 502, 'findOpenChildTickets überspringt Legacy-Change-Zeile');

        $this->assert($repoSingle->findOpenByExternalAlarmId('ALM-1') === null, 'findOpenByExternalAlarmId liefert null für Legacy-Change');
        $this->assert(str_contains($pdoSingle->lastSql, "t.`type` IN ('incident', 'service_request', 'problem')"), 'findOpenByExternalAlarmId filtert SQL auf gültige TicketType-Werte');

        // 4. getSummaryStats filtert SQL auf gültige TicketType-Werte
        $pdoStats = $makeMockPdo([['total' => 1, 'open_incidents' => 1, 'open_requests' => 0, 'pending' => 0]]);
        $repoStats = new TicketRepository($pdoStats);
        $stats = $repoStats->getSummaryStats();
        $this->assert(str_contains($pdoStats->lastSql, "`type` IN ('incident', 'service_request', 'problem')"), 'getSummaryStats schließt Legacy-Change-Datensätze aus');
        $this->assert($stats['total'] === 1, 'getSummaryStats liefert erwartete Gesamtanzahl');
    }

    private function testFindLinkedAssetsMatchesCmdbSchema(): void
    {
        $rows = [
            [
                'id'            => 11,
                'ci_number'     => 'CI-APP-002',
                'asset_tag'     => null,
                'name'          => 'ERP-Core',
                'ci_type'       => 'software',
                'status'        => 'maintenance',
                'owner_user_id' => null,
            ],
            [
                'id'            => 10,
                'ci_number'     => 'CI-SRV-001',
                'asset_tag'     => 'AT-001',
                'name'          => 'Mail-Relay-01',
                'ci_type'       => 'server',
                'status'        => 'operational',
                'owner_user_id' => 42,
            ],
        ];

        $mockPdo = new class($rows) extends PDO {
            public string $lastSql = '';
            /** @var list<array<string, mixed>> */
            private array $rows;

            /** @param list<array<string, mixed>> $rows */
            public function __construct(array $rows)
            {
                $this->rows = $rows;
            }

            public function prepare(string $query, array $options = []): \PDOStatement|false
            {
                $this->lastSql = $query;
                return new class($this->rows) extends \PDOStatement {
                    private int $idx = 0;
                    /** @var list<array<string, mixed>> */
                    private array $rows;

                    /** @param list<array<string, mixed>> $rows */
                    public function __construct(array $rows)
                    {
                        $this->rows = $rows;
                    }

                    public function execute(?array $params = null): bool
                    {
                        $this->idx = 0;
                        return true;
                    }

                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                    {
                        if ($this->idx >= count($this->rows)) {
                            return false;
                        }
                        return $this->rows[$this->idx++];
                    }
                };
            }
        };

        $repo = new ChangeManagementRepository($mockPdo);
        $linked = $repo->findLinkedAssets(1);

        $this->assert(str_contains($mockPdo->lastSql, 'ci.`type` AS ci_type'), 'findLinkedAssets liest ci.type statt nicht existierender Spalte ci.ci_type');
        $this->assert(str_contains($mockPdo->lastSql, 'ci.`owner_id` AS owner_user_id'), 'findLinkedAssets liest ci.owner_id statt nicht existierender Spalte ci.owner_user_id');
        $this->assert(!str_contains($mockPdo->lastSql, 'ci.`ci_type`'), 'SQL enthält kein ungültiges ci.ci_type');
        $this->assert(!str_contains($mockPdo->lastSql, 'ci.`owner_user_id`'), 'SQL enthält kein ungültiges ci.owner_user_id');
        $this->assert(count($linked) === 2, 'findLinkedAssets lädt beide verknüpften CIs aus configuration_items');
        $this->assert($linked[0]['name'] === 'ERP-Core' && $linked[0]['asset_tag'] === 'CI-APP-002', 'Fehlendes asset_tag fällt sauber auf ci_number zurück');
        $this->assert($linked[0]['ci_type'] === 'software' && $linked[0]['owner_user_id'] === null, 'type und NULL owner_id werden korrekt gemappt');
        $this->assert($linked[1]['name'] === 'Mail-Relay-01' && $linked[1]['asset_tag'] === 'AT-001', 'Vorhandenes asset_tag wird bevorzugt');
        $this->assert($linked[1]['ci_type'] === 'server' && $linked[1]['owner_user_id'] === 42, 'ci.type -> ci_type und ci.owner_id -> owner_user_id werden korrekt hydriert');
    }

    private function testChangeDetailDependenciesAndIntegrations(): void
    {
        // 1. ChangeController darf nur real existierende Repository-Methoden aufrufen
        $this->assert(method_exists(AuditLogRepository::class, 'findByFilter'), 'AuditLogRepository::findByFilter existiert');
        $this->assert(method_exists(UserRepository::class, 'findAssignableStaff'), 'UserRepository::findAssignableStaff existiert');
        $controllerSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Controllers/ChangeController.php');
        $this->assert(!str_contains($controllerSrc, 'findByEntity('), 'ChangeController ruft kein nicht existierendes AuditLogRepository::findByEntity() auf');
        $this->assert(!str_contains($controllerSrc, 'findAssignableAgents('), 'ChangeController ruft kein nicht existierendes UserRepository::findAssignableAgents() auf');
        $this->assert(str_contains($controllerSrc, 'new AuditLogFilterDto('), 'ChangeController nutzt AuditLogFilterDto mit findByFilter()');
        $this->assert(str_contains($controllerSrc, '->findAssignableStaff()'), 'ChangeController nutzt UserRepository::findAssignableStaff()');
        $this->assert(str_contains($controllerSrc, '$asset->ciItemId'), 'ChangeController übernimmt bei Problem-Vorbelegung die echte ciItemId statt der Link-ID');

        // 2. Status-Page Wartungsfenster-Broadcast nutzt insertBroadcast + SaveBroadcastDto korrekt
        $s = $this->createInMemoryStack();
        $clock = $this->createClock();
        $capturedBroadcasts = new \ArrayObject();
        $statusRepo = new class($s['pdo'], $capturedBroadcasts) extends StatusPageRepository {
            public function __construct(PDO $p, private \ArrayObject $captured) { parent::__construct($p); }
            public function insertBroadcast(SaveBroadcastDto $dto, DateTimeImmutable $now): int
            {
                $this->captured->append($dto);
                return 777;
            }
        };
        $changeRepoWithBroadcast = new class($s['pdo']) extends ChangeManagementRepository {
            public ?int $savedBroadcastId = null;
            private ?ChangeRequest $stored = null;
            public function __construct(PDO $p) { parent::__construct($p); }
            public function nextChangeNumber(DateTimeImmutable $now): string { return 'CHG#2026-11-27-0001'; }
            public function insertChange(ChangeRequest $change): int
            {
                $this->stored = new ChangeRequest(
                    id: 1, changeNumber: $change->changeNumber, templateId: $change->templateId, serviceCenterId: $change->serviceCenterId,
                    requesterId: $change->requesterId, assignedUserId: $change->assignedUserId, title: $change->title, description: $change->description,
                    changeCategory: $change->changeCategory, targetType: $change->targetType, deploymentTypeId: $change->deploymentTypeId,
                    riskLevel: $change->riskLevel, impact: $change->impact, urgency: $change->urgency, priority: $change->priority,
                    changePhase: $change->changePhase, isEmergencyFastTrack: $change->isEmergencyFastTrack, emergencyJustification: $change->emergencyJustification,
                    plannedStartAt: $change->plannedStartAt, plannedEndAt: $change->plannedEndAt, actualStartAt: $change->actualStartAt, actualEndAt: $change->actualEndAt,
                    requiresDowntime: $change->requiresDowntime, estimatedDowntimeMinutes: $change->estimatedDowntimeMinutes,
                    implementationPlan: $change->implementationPlan, rollbackPlan: $change->rollbackPlan, testPlan: $change->testPlan,
                    communicationPlan: $change->communicationPlan, customFields: $change->customFields, publishMaintenanceWindow: $change->publishMaintenanceWindow,
                    monitoredServiceId: $change->monitoredServiceId, broadcastId: $change->broadcastId, relatedProblemId: $change->relatedProblemId,
                    relatedKnownErrorId: $change->relatedKnownErrorId, pirSummary: $change->pirSummary, outcome: $change->outcome,
                    pirCompletedByUserId: $change->pirCompletedByUserId, pirCompletedAt: $change->pirCompletedAt,
                    createdAt: $change->createdAt, updatedAt: $change->updatedAt,
                );
                return 1;
            }
            public function syncAssetLinks(int $changeId, array $ciIds): void {}
            public function findById(int $changeId): ?ChangeRequest { return $this->stored; }
            public function updatePhaseAndExecution(
                int $changeId, ChangePhase $phase, ?DateTimeImmutable $actualStartAt, ?DateTimeImmutable $actualEndAt,
                ?ChangeOutcome $outcome, ?string $pirSummary, ?int $pirCompletedByUserId, ?DateTimeImmutable $pirCompletedAt, DateTimeImmutable $now
            ): void {}
            public function setBroadcastId(int $changeId, ?int $broadcastId, DateTimeImmutable $now): void
            {
                $this->savedBroadcastId = $broadcastId;
            }
        };

        $wfService = new ChangeWorkflowService($s['pdo'], $s['wfRepo'], $changeRepoWithBroadcast, $s['auditRepo'], $clock);
        $service = new ChangeManagementService(
            pdo:                  $s['pdo'],
            changeRepository:     $changeRepoWithBroadcast,
            cmdbRepository:       $s['cmdbRepo'],
            auditLogRepository:   $s['auditRepo'],
            priorityMatrix:       (new ReflectionClass(PriorityMatrixService::class))->newInstanceWithoutConstructor(),
            clock:                $clock,
            templateRepository:   $s['tplRepo'],
            workflowService:      $wfService,
            statusPageRepository: $statusRepo,
        );

        $service->createChange(new CreateChangeRequestDto(
            requesterId:              2,
            requesterRoleSlug:        'agent',
            title:                    'Wartung Portal-Cluster',
            description:              'Geplantes Minor-Update',
            changeCategory:           ChangeCategory::MAINTENANCE,
            targetType:               ChangeTargetType::CMDB_ASSETS,
            affectedCiIds:            [10],
            deploymentTypeId:         null,
            riskLevel:                ChangeRiskLevel::LOW,
            impact:                   Impact::LOW,
            urgency:                  Urgency::LOW,
            plannedStartAt:           new DateTimeImmutable('2026-11-28 20:00:00', new DateTimeZone('UTC')),
            plannedEndAt:             new DateTimeImmutable('2026-11-28 22:00:00', new DateTimeZone('UTC')),
            requiresDowntime:         true,
            estimatedDowntimeMinutes: 10,
            implementationPlan:       'Patch einspielen',
            rollbackPlan:             'Snapshot zurückspielen',
            publishMaintenanceWindow: true,
            monitoredServiceId:       5,
        ));

        $this->assert($capturedBroadcasts->count() === 1, 'Geplantes Wartungsfenster ruft StatusPageRepository::insertBroadcast() auf');
        /** @var SaveBroadcastDto $bDto */
        $bDto = $capturedBroadcasts[0];
        $this->assert($bDto->serviceId === 5 && $bDto->severity === BroadcastSeverity::INFO && $bDto->status === BroadcastStatus::SCHEDULED && $bDto->pauseSla === true, 'SaveBroadcastDto enthält korrekte Wartungsfenster-Daten');
        $this->assert($changeRepoWithBroadcast->savedBroadcastId === 777, 'Erzeugte broadcast_id wird am Change gespeichert');

        // 3. Persönliche Stellvertretung in ChangeWorkflowService nutzt UserDeputyRepository::isDeputyFor()
        $deputyRepo = new class($s['pdo']) extends UserDeputyRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function isDeputyFor(int $principalUserId, int $deputyUserId, ?DateTimeImmutable $date = null): bool
            {
                return $principalUserId === 20 && $deputyUserId === 21;
            }
        };
        $wfWithDeputy = new ChangeWorkflowService($s['pdo'], $s['wfRepo'], $s['changeRepo'], $s['auditRepo'], $clock, deputyRepository: $deputyRepo);
        $approval = new ChangeApproval(
            id: 1, changeId: 1, stepOrder: 1, stepName: 'CI-Owner Freigabe',
            approverRole: null, approverId: 20, approverName: 'Owner', approverSource: 'ci_owner',
            approverSourceRef: '10', deputyUserId: null, deputyName: null,
            status: ApprovalStatus::PENDING, decisionComment: null, decidedByUserId: null,
            decidedByName: null, decidedAt: null, createdAt: $clock->now()
        );
        $this->assert($wfWithDeputy->canUserDecideApproval($approval, 21, 'agent'), 'Aktiver persönlicher Stellvertreter darf Change-Freigabe entscheiden');
        $this->assert(!$wfWithDeputy->canUserDecideApproval($approval, 22, 'agent'), 'Nicht bevollmächtigter Benutzer darf personenbezogene Change-Freigabe nicht entscheiden');
    }
}
