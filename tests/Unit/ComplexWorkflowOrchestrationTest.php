<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\DecideApprovalDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\WorkflowStepDefinitionDto;
use App\Enums\ApprovalStatus;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\WorkflowApproverSource;
use App\Enums\WorkflowStepStatus;
use App\Enums\WorkflowStepType;
use App\Events\Listeners\WorkflowChildTicketListener;
use App\Events\TicketStatusChangedEvent;
use App\Exceptions\ValidationException;
use App\Models\AuditLog;
use App\Models\ServiceCatalogItem;
use App\Models\Ticket;
use App\Models\TicketApproval;
use App\Models\TicketWorkflowStep;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\TicketRepository;
use App\Repositories\WorkflowRepository;
use App\Services\ApprovalWorkflowService;
use App\Services\AuditLoggerService;
use DateTimeImmutable;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockComplexWorkflowPdo')) {
    final class MockComplexWorkflowPdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public bool $inTx = false;
        public int $nextInsertId = 1;
        public array $workflowSteps = [];

        public function __construct() {}
        public function beginTransaction(): bool { $this->beginTransactionCalls++; $this->inTx = true; return true; }
        public function commit(): bool { $this->commitCalls++; $this->inTx = false; return true; }
        public function rollBack(): bool { $this->rollBackCalls++; $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
        public function lastInsertId(?string $name = null): string { return (string) ($this->nextInsertId++); }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new class($this, $query) extends PDOStatement {
                private array $rows = [];
                private int $cursor = 0;

                public function __construct(private MockComplexWorkflowPdo $pdo, private string $query) {}

                public function execute(?array $params = null): bool
                {
                    $params = $params ?? [];
                    if (str_contains($this->query, 'INSERT INTO `ticket_workflow_steps`')) {
                        $id = $this->pdo->nextInsertId++;
                        $this->pdo->workflowSteps[$id] = [
                            'id'                      => $id,
                            'ticket_id'               => (int) ($params[':ticket_id'] ?? 0),
                            'step_key'                => (string) ($params[':step_key'] ?? ''),
                            'name'                    => (string) ($params[':name'] ?? ''),
                            'step_type'               => (string) ($params[':step_type'] ?? 'approval'),
                            'status'                  => (string) ($params[':status'] ?? 'waiting'),
                            'depends_on'              => (string) ($params[':depends_on'] ?? '[]'),
                            'is_visible_to_requester' => (int) ($params[':is_visible_to_requester'] ?? 1),
                            'config'                  => (string) ($params[':config'] ?? '{}'),
                            'linked_entity_type'      => $params[':linked_entity_type'] ?? null,
                            'linked_entity_id'        => $params[':linked_entity_id'] ?? null,
                            'created_at'              => '2026-10-24 10:00:00',
                            'updated_at'              => '2026-10-24 10:00:00',
                            'completed_at'            => null,
                            'error_message'           => null,
                        ];
                    } elseif (str_contains($this->query, 'UPDATE `ticket_workflow_steps`')) {
                        $id = (int) ($params[':id'] ?? 0);
                        if (isset($this->pdo->workflowSteps[$id])) {
                            if (isset($params[':status'])) {
                                $this->pdo->workflowSteps[$id]['status'] = (string) $params[':status'];
                            }
                            if (isset($params[':completed_at'])) {
                                $this->pdo->workflowSteps[$id]['completed_at'] = (string) $params[':completed_at'];
                            }
                            if (isset($params[':linked_entity_id'])) {
                                $this->pdo->workflowSteps[$id]['linked_entity_id'] = (int) $params[':linked_entity_id'];
                            } elseif (isset($params[':entity_id'])) {
                                $this->pdo->workflowSteps[$id]['linked_entity_id'] = (int) $params[':entity_id'];
                            }
                            if (isset($params[':linked_entity_type'])) {
                                $this->pdo->workflowSteps[$id]['linked_entity_type'] = (string) $params[':linked_entity_type'];
                            } elseif (isset($params[':entity_type'])) {
                                $this->pdo->workflowSteps[$id]['linked_entity_type'] = (string) $params[':entity_type'];
                            }
                            if (isset($params[':error_message'])) {
                                $this->pdo->workflowSteps[$id]['error_message'] = (string) $params[':error_message'];
                            }
                        }
                    } elseif (str_contains($this->query, 'SELECT') && str_contains($this->query, 'ticket_workflow_steps')) {
                        $ticketId = (int) ($params[':ticket_id'] ?? 0);
                        $id = (int) ($params[':id'] ?? 0);
                        $type = (string) ($params[':entity_type'] ?? $params[':linked_entity_type'] ?? '');
                        $entId = (int) ($params[':entity_id'] ?? $params[':linked_entity_id'] ?? 0);

                        $this->rows = [];
                        foreach ($this->pdo->workflowSteps as $step) {
                            if ($ticketId > 0 && $step['ticket_id'] === $ticketId) {
                                $this->rows[] = $step;
                            } elseif ($id > 0 && $step['id'] === $id) {
                                $this->rows[] = $step;
                            } elseif ($entId > 0 && $type !== '' && ($step['linked_entity_id'] ?? 0) === $entId && ($step['linked_entity_type'] ?? '') === $type) {
                                $this->rows[] = $step;
                            }
                        }
                        $this->cursor = 0;
                    }
                    return true;
                }

                public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                {
                    if ($this->cursor < count($this->rows)) {
                        return $this->rows[$this->cursor++];
                    }
                    return false;
                }
            };
        }
    }
}

final class ComplexWorkflowOrchestrationTest
{
    private int $assertions = 0;
    private ClockInterface $clock;
    private MockComplexWorkflowPdo $pdo;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-24 10:00:00');
            }
        };
        $this->pdo = new MockComplexWorkflowPdo();
    }

    public function runAll(): void
    {
        echo "⏳ Starte Tests für Komplexe Workflows & DAG-Orchestrierung (Option B)..." . PHP_EOL;

        $this->testDagCycleDetectionAndValidation();
        $this->testParallelForkJoinWorkflowExecution();
        $this->testChildTicketResolutionAdvancesWorkflow();
        $this->testApprovalRejectionAbortsRemainingWorkflow();
        $this->testRequesterVisibilityMasking();
        $this->testApprovalDecisionAuditLogActorIdAndRepositorySanitization();

        echo "✅ [OK] ComplexWorkflowOrchestrationTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    public function testDagCycleDetectionAndValidation(): void
    {
        echo "  [Test] DAG-Validierung & Zykluserkennung..." . PHP_EOL;

        // 1. Gültiger linearer Ablauf: step_1 -> step_2 -> step_3
        $validLinear = [
            new WorkflowStepDefinitionDto(1, 'Schritt 1', 'step_1', WorkflowStepType::APPROVAL, []),
            new WorkflowStepDefinitionDto(2, 'Schritt 2', 'step_2', WorkflowStepType::SUB_REQUEST, ['step_1']),
            new WorkflowStepDefinitionDto(3, 'Schritt 3', 'step_3', WorkflowStepType::SUBTASK, ['step_2']),
        ];
        WorkflowStepDefinitionDto::validateDag($validLinear);
        $this->assertTrue(true, 'Gültiger linearer DAG ohne Fehler validiert');

        // 2. Gültiger Fork-Join Ablauf:
        //    A (step_init)
        //   / \
        //  B   C (step_approval, step_subrequest)
        //   \ /
        //    D (step_join)
        $validForkJoin = [
            new WorkflowStepDefinitionDto(1, 'Start', 'step_init', WorkflowStepType::WEBHOOK, []),
            new WorkflowStepDefinitionDto(2, 'Genehmigung', 'step_approval', WorkflowStepType::APPROVAL, ['step_init']),
            new WorkflowStepDefinitionDto(3, 'Unterauftrag', 'step_subrequest', WorkflowStepType::SUB_REQUEST, ['step_init']),
            new WorkflowStepDefinitionDto(4, 'Abschlussaufgabe', 'step_join', WorkflowStepType::SUBTASK, ['step_approval', 'step_subrequest']),
        ];
        WorkflowStepDefinitionDto::validateDag($validForkJoin);
        $this->assertTrue(true, 'Gültiger Fork-Join DAG ohne Fehler validiert');

        // 3. Direkter Zyklus: A -> B, B -> A
        $directCycle = [
            new WorkflowStepDefinitionDto(1, 'A', 'step_a', WorkflowStepType::APPROVAL, ['step_b']),
            new WorkflowStepDefinitionDto(2, 'B', 'step_b', WorkflowStepType::APPROVAL, ['step_a']),
        ];
        $threw = false;
        try {
            WorkflowStepDefinitionDto::validateDag($directCycle);
        } catch (ValidationException $e) {
            $threw = true;
            $this->assertStringContains('Zyklisch', $e->getMessage(), 'Fehlermeldung enthält Zyklus-Hinweis');
        }
        $this->assertTrue($threw, 'Direkter Zyklus A <-> B wird abgefangen');

        // 4. Indirekter Zyklus: A -> B -> C -> A
        $indirectCycle = [
            new WorkflowStepDefinitionDto(1, 'A', 'step_a', WorkflowStepType::APPROVAL, []),
            new WorkflowStepDefinitionDto(2, 'B', 'step_b', WorkflowStepType::APPROVAL, ['step_a']),
            new WorkflowStepDefinitionDto(3, 'C', 'step_c', WorkflowStepType::APPROVAL, ['step_b']),
            new WorkflowStepDefinitionDto(4, 'Loop to A', 'step_a_dep', WorkflowStepType::APPROVAL, ['step_c']),
        ];
        // Now connect A to step_a_dep:
        $indirectCycle[0] = new WorkflowStepDefinitionDto(1, 'A', 'step_a', WorkflowStepType::APPROVAL, ['step_a_dep']);
        $threwIndirect = false;
        try {
            WorkflowStepDefinitionDto::validateDag($indirectCycle);
        } catch (ValidationException $e) {
            $threwIndirect = true;
        }
        $this->assertTrue($threwIndirect, 'Indirekter Zyklus A -> B -> C -> A wird abgefangen');

        // 5. Unbekannte Referenz
        $unknownDep = [
            new WorkflowStepDefinitionDto(1, 'A', 'step_a', WorkflowStepType::APPROVAL, ['non_existing_step']),
        ];
        $threwUnknown = false;
        try {
            WorkflowStepDefinitionDto::validateDag($unknownDep);
        } catch (ValidationException $e) {
            $threwUnknown = true;
            $this->assertStringContains('nicht existierenden', $e->getMessage(), 'Unbekannte Referenz gemeldet');
        }
        $this->assertTrue($threwUnknown, 'Unbekannte Referenz wird abgefangen');
    }

    public function testParallelForkJoinWorkflowExecution(): void
    {
        echo "  [Test] Parallele Fork-Join Orchestrierung..." . PHP_EOL;

        $pdo = new MockComplexWorkflowPdo();
        $auditLogger = $this->createMockAuditLogger($pdo);
        $workflowRepo = new WorkflowRepository($pdo);

        $ticket = $this->createTicket(
            id: 100,
            requesterId: 10,
            catalogItemId: 5,
            customFields: ['hardware_type' => 'notebook'],
        );

        $insertedApprovals = [];
        $cmdbRepo = new class($pdo, $insertedApprovals) extends CmdbRepository {
            public function __construct(PDO $pdo, private array &$approvals) { parent::__construct($pdo); }
            public function insertApproval(
                int $ticketId,
                int $stepNumber,
                ?int $approverId,
                string $roleSlug,
                ApprovalStatus $status = ApprovalStatus::PENDING,
                string $approverSource = 'role',
                ?int $deputyUserId = null,
                ?int $positionId = null,
                ?int $customGroupId = null,
                ?string $ldapGroupName = null,
            ): int {
                $id = count($this->approvals) + 1;
                $this->approvals[$id] = [
                    'id'              => $id,
                    'ticket_id'       => $ticketId,
                    'step_number'     => $stepNumber,
                    'approver_id'     => $approverId,
                    'role_slug'       => $roleSlug,
                    'status'          => $status,
                    'approver_source' => $approverSource,
                    'deputy_user_id'  => $deputyUserId,
                    'position_id'     => $positionId,
                    'custom_group_id' => $customGroupId,
                    'ldap_group_name' => $ldapGroupName,
                ];
                return $id;
            }
            public function findApprovalById(int $id): ?TicketApproval {
                if (!isset($this->approvals[$id])) return null;
                $a = $this->approvals[$id];
                return new TicketApproval(
                    id: $a['id'],
                    ticketId: $a['ticket_id'],
                    stepNumber: $a['step_number'],
                    approverId: $a['approver_id'],
                    approverName: 'Approver',
                    roleSlug: (string) ($a['role_slug'] ?? 'approver'),
                    status: $a['status'],
                    comment: null,
                    decidedAt: null,
                    createdAt: new DateTimeImmutable('2026-10-24 10:00:00'),
                    approverSource: $a['approver_source'] ?? 'role',
                    deputyUserId: $a['deputy_user_id'] ?? null,
                    positionId: $a['position_id'] ?? null,
                    customGroupId: $a['custom_group_id'] ?? null,
                    ldapGroupName: $a['ldap_group_name'] ?? null,
                );
            }
            public function updateApprovalDecision(
                int $approvalId,
                ApprovalStatus $status,
                ?string $comment,
                ?int $approverId,
                DateTimeImmutable $decidedAtUtc,
                ?int $decidedByUserId = null,
                bool $isOverride = false,
            ): void {
                if (isset($this->approvals[$approvalId])) {
                    $this->approvals[$approvalId]['status'] = $status;
                }
            }
        };

        $createdTickets = [];
        $self = $this;
        $ticketRepo = new class($pdo, $ticket, $createdTickets, $self) extends TicketRepository {
            public function __construct(PDO $pdo, private Ticket $ticket, private array &$created, private ComplexWorkflowOrchestrationTest $test) { parent::__construct($pdo); }
            public function findById(int $id): ?Ticket {
                if ($id === $this->ticket->id) return $this->ticket;
                if (!isset($this->created[$id])) {
                    $this->created[$id] = $this->test->createTicket(
                        id: $id,
                        requesterId: $this->ticket->requesterId,
                        masterTicketId: $this->ticket->id,
                        title: "Laptop Bereitstellung #{$id}",
                    );
                }
                return $this->created[$id];
            }
            public function create(
                TicketType $type,
                string $title,
                string $description,
                int $requesterId,
                string $requesterName,
                ?string $requesterEmail,
                ?string $requesterDepartment,
                Impact $impact,
                Urgency $urgency,
                Priority $priority,
                ?int $catalogItemId = null,
                ?array $customFields = null,
                ?int $assignedTeamId = null,
                ?int $assignedAgentId = null,
                ?int $masterTicketId = null,
                ?int $serviceCenterId = null,
            ): Ticket {
                $newId = 200 + count($this->created);
                $newTicket = $this->test->createTicket(
                    id: $newId,
                    requesterId: $requesterId,
                    catalogItemId: $catalogItemId,
                    customFields: $customFields,
                    impact: $impact,
                    urgency: $urgency,
                    priority: $priority,
                    masterTicketId: $masterTicketId,
                    title: $title,
                );
                $this->created[$newId] = $newTicket;
                return $newTicket;
            }
            public function findCatalogItemById(int $id): ?ServiceCatalogItem {
                return new ServiceCatalogItem(
                    id: $id,
                    slug: 'sub-item',
                    name: 'Laptop Bereitstellung',
                    category: 'hardware',
                    description: 'Sub-Item Vorlage',
                    formSchema: [],
                    defaultImpact: Impact::LOW,
                    defaultUrgency: Urgency::LOW,
                    defaultPriority: Priority::P4_LOW,
                    requiresApproval: false,
                    isActive: true,
                    createdAt: new DateTimeImmutable('2026-10-24 10:00:00'),
                    updatedAt: new DateTimeImmutable('2026-10-24 10:00:00'),
                );
            }
        };

        $workflowService = new ApprovalWorkflowService(
            pdo:                $pdo,
            cmdbRepository:     $cmdbRepo,
            ticketRepository:   $ticketRepo,
            auditLogger:        $auditLogger,
            clock:              $this->clock,
            eventDispatcher:    null,
            workflowRepository: $workflowRepo,
        );

        // Definition des Fork-Join-Workflows:
        // Schritt 1: Initial-Webhook (z.B. User-Provisioning Vorprüfung) - Startschritt
        // Schritt 2 (PARALLEL A): Genehmigung Teamleiter (approval) depends on Schritt 1
        // Schritt 3 (PARALLEL B): Unterauftrag Hardware-Beschaffung (sub_request) depends on Schritt 1
        // Schritt 4 (JOIN): Checklisten-Aufgabe Übergabe an Mitarbeiter (subtask) depends on [Schritt 2, Schritt 3]
        $workflowDefinition = [
            'steps' => [
                [
                    'step_number' => 1,
                    'step_key' => 'step_init',
                    'name' => 'Initialisierung & Prüfung',
                    'step_type' => 'webhook',
                    'depends_on' => [],
                    'is_visible_to_requester' => true,
                    'webhook_event' => 'workflow.init_check',
                ],
                [
                    'step_number' => 2,
                    'step_key' => 'step_lead_approval',
                    'name' => 'Teamleiter-Genehmigung',
                    'step_type' => 'approval',
                    'depends_on' => ['step_init'],
                    'is_visible_to_requester' => true,
                    'approver_source' => 'role',
                    'role_slug' => 'teamlead',
                ],
                [
                    'step_number' => 3,
                    'step_key' => 'step_hw_order',
                    'name' => 'Hardware-Bestellung',
                    'step_type' => 'sub_request',
                    'depends_on' => ['step_init'],
                    'is_visible_to_requester' => true,
                    'sub_request_catalog_item_id' => 12,
                    'sub_request_title_template' => 'Laptop bereitstellen',
                ],
                [
                    'step_number' => 4,
                    'step_key' => 'step_handover',
                    'name' => 'Geräteübergabe',
                    'step_type' => 'subtask',
                    'depends_on' => ['step_lead_approval', 'step_hw_order'],
                    'is_visible_to_requester' => true,
                    'subtask_title' => 'Gerät an Mitarbeiter übergeben',
                    'subtask_assigned_group' => 'Desktop Support',
                ],
            ],
        ];

        $catalogItem = new ServiceCatalogItem(
            id: 5,
            slug: 'onboarding',
            name: 'Mitarbeiter Onboarding',
            category: 'hr',
            description: 'Onboarding Prozess',
            formSchema: [],
            defaultImpact: Impact::MEDIUM,
            defaultUrgency: Urgency::MEDIUM,
            defaultPriority: Priority::P3_MEDIUM,
            requiresApproval: true,
            isActive: true,
            createdAt: new DateTimeImmutable('2026-10-24 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-10-24 10:00:00'),
            workflowDefinition: $workflowDefinition,
        );

        // 1. Workflow Initialisieren
        $workflowService->initializeApprovalsForTicket(
            ticketId: 100,
            type: TicketType::SERVICE_REQUEST,
            requiresApproval: true,
            catalogItem: $catalogItem,
            customFields: ['hardware_type' => 'notebook'],
        );

        $steps = $workflowRepo->findStepsByTicketId(100);
        $this->assertCount(4, $steps, '4 Schritte in der DB angelegt');

        // Da Schritt 1 (Webhook) sofort als COMPLETED abgeschlossen wird (automatische Aktion),
        // sollten unmittelbar BEIDE parallelen Schritte (Schritt 2 und Schritt 3) IN_PROGRESS sein!
        $stepsByKey = [];
        foreach ($steps as $s) {
            $stepsByKey[$s->stepKey] = $s;
        }

        $this->assertSame(WorkflowStepStatus::COMPLETED, $stepsByKey['step_init']->status, 'Schritt 1 (Init) ist COMPLETED');
        $this->assertSame(WorkflowStepStatus::IN_PROGRESS, $stepsByKey['step_lead_approval']->status, 'Schritt 2 (Genehmigung) ist parallel IN_PROGRESS');
        $this->assertSame(WorkflowStepStatus::IN_PROGRESS, $stepsByKey['step_hw_order']->status, 'Schritt 3 (Unterauftrag) ist parallel IN_PROGRESS');
        $this->assertSame(WorkflowStepStatus::WAITING, $stepsByKey['step_handover']->status, 'Schritt 4 (Join) wartet auf beide Vorgänger (WAITING)');

        // Verifikation: Unterauftrag wurde tatsächlich als Child-Ticket angelegt
        $this->assertNotNull($stepsByKey['step_hw_order']->linkedEntityId, 'Child-Ticket ID verknüpft');
        $childId = $stepsByKey['step_hw_order']->linkedEntityId;
        $childTicket = $ticketRepo->findById($childId);
        $this->assertNotNull($childTicket, 'Child-Ticket existiert im Repository');
        $this->assertSame(100, $childTicket->masterTicketId, 'Child-Ticket ist mit Master 100 verknüpft');

        // 2. Erster Zweig beendet: Teamleiter genehmigt (approvalId = 1)
        $approvalId = $stepsByKey['step_lead_approval']->linkedEntityId;
        $this->assertNotNull($approvalId, 'Approval ID für Schritt 2 vorhanden');

        $workflowService->decide(new DecideApprovalDto(
            approvalId: $approvalId,
            decision: ApprovalStatus::APPROVED,
            comment: 'Genehmigt durch IT-Leitung',
            userId: 2,
            userRoleSlug: 'teamlead',
        ));

        // Nach Genehmigung von Zweig A prüfen:
        $steps = $workflowRepo->findStepsByTicketId(100);
        $stepsByKey = [];
        foreach ($steps as $s) { $stepsByKey[$s->stepKey] = $s; }

        $this->assertSame(WorkflowStepStatus::COMPLETED, $stepsByKey['step_lead_approval']->status, 'Schritt 2 ist jetzt COMPLETED');
        // Join-Barriere Prüfung: Schritt 4 darf NOCH NICHT starten, da Schritt 3 noch nicht fertig ist!
        $this->assertSame(WorkflowStepStatus::WAITING, $stepsByKey['step_handover']->status, 'Schritt 4 wartet weiterhin auf Schritt 3 (Fork-Join-Synchronisation)');

        // 3. Zweiter Zweig beendet: Child-Ticket wird als erledigt gemeldet
        $workflowService->handleStepCompletion('child_ticket', $childId);

        // Jetzt müssen BEIDE Vorgänger abgeschlossen sein -> Schritt 4 (Join) muss automatisch starten!
        $steps = $workflowRepo->findStepsByTicketId(100);
        $stepsByKey = [];
        foreach ($steps as $s) { $stepsByKey[$s->stepKey] = $s; }

        $this->assertSame(WorkflowStepStatus::COMPLETED, $stepsByKey['step_hw_order']->status, 'Schritt 3 ist COMPLETED');
        $this->assertSame(WorkflowStepStatus::IN_PROGRESS, $stepsByKey['step_handover']->status, 'Schritt 4 wurde durch Fork-Join Barriere automatisch aktiviert (IN_PROGRESS)');
    }

    public function testChildTicketResolutionAdvancesWorkflow(): void
    {
        echo "  [Test] Child-Ticket-Auflösung via WorkflowChildTicketListener..." . PHP_EOL;

        $pdo = new MockComplexWorkflowPdo();
        $auditLogger = $this->createMockAuditLogger($pdo);
        $workflowRepo = new WorkflowRepository($pdo);

        $parentTicket = $this->createTicket(
            id: 50,
            requesterId: 1,
            title: 'Master-Ticket',
        );

        $childTicket = $this->createTicket(
            id: 51,
            requesterId: 1,
            masterTicketId: 50,
            title: 'Child-Ticket',
        );

        $ticketRepo = new class($pdo, [$parentTicket, $childTicket]) extends TicketRepository {
            public function __construct(PDO $pdo, private array $tickets) { parent::__construct($pdo); }
            public function findById(int $id): ?Ticket {
                foreach ($this->tickets as $t) {
                    if ($t->id === $id) return $t;
                }
                return null;
            }
        };

        $cmdbRepo = new CmdbRepository($pdo);

        $workflowService = new ApprovalWorkflowService(
            pdo:                $pdo,
            cmdbRepository:     $cmdbRepo,
            ticketRepository:   $ticketRepo,
            auditLogger:        $auditLogger,
            clock:              $this->clock,
            eventDispatcher:    null,
            workflowRepository: $workflowRepo,
        );

        // Schritt manuell in Repo anlegen, der auf Child-Ticket 51 verlinkt ist
        $stepId = $workflowRepo->insertStep(
            ticketId: 50,
            stepKey: 'step_subreq',
            name: 'Unterauftrag prüfen',
            stepType: WorkflowStepType::SUB_REQUEST,
            status: WorkflowStepStatus::IN_PROGRESS,
            dependsOn: [],
            isVisibleToRequester: true,
            config: [],
            linkedEntityType: 'child_ticket',
            linkedEntityId: 51,
        );

        $listener = new WorkflowChildTicketListener($workflowService);

        // Event auslösen: Child-Ticket wechselt auf RESOLVED
        $event = new TicketStatusChangedEvent(
            ticket: $childTicket,
            previousStatus: TicketStatus::IN_PROGRESS,
            newStatus: TicketStatus::RESOLVED,
            actorUserId: 2,
            comment: 'Lösung bereitgestellt',
            occurredAt: new DateTimeImmutable('2026-10-24 11:00:00'),
        );

        $listener->handle($event);

        // Schritt muss jetzt auf COMPLETED stehen!
        $steps = $workflowRepo->findStepsByTicketId(50);
        $this->assertCount(1, $steps, '1 Schritt gefunden');
        $this->assertSame(WorkflowStepStatus::COMPLETED, $steps[0]->status, 'WorkflowStep wurde durch ChildTicketListener abgeschlossen');
    }

    public function testApprovalRejectionAbortsRemainingWorkflow(): void
    {
        echo "  [Test] Abbruch- & Ablehnungsverhalten bei Rejection..." . PHP_EOL;

        $pdo = new MockComplexWorkflowPdo();
        $auditLogger = $this->createMockAuditLogger($pdo);
        $workflowRepo = new WorkflowRepository($pdo);

        $ticket = $this->createTicket(
            id: 300,
            requesterId: 5,
            impact: Impact::HIGH,
            urgency: Urgency::MEDIUM,
            priority: Priority::P2_HIGH,
            title: 'Kritischer Antrag',
        );

        $ticketRepo = new class($pdo, $ticket) extends TicketRepository {
            public function __construct(PDO $pdo, private Ticket $ticket) { parent::__construct($pdo); }
            public function findById(int $id): ?Ticket { return $this->ticket; }
        };

        $approvals = [
            1 => [
                'id' => 1,
                'ticket_id' => 300,
                'step_number' => 1,
                'approver_id' => 8,
                'role_slug' => 'approver',
                'status' => ApprovalStatus::PENDING,
            ],
        ];

        $cmdbRepo = new class($pdo, $approvals) extends CmdbRepository {
            public function __construct(PDO $pdo, private array &$apps) { parent::__construct($pdo); }
            public function findApprovalById(int $id): ?TicketApproval {
                if (!isset($this->apps[$id])) return null;
                $a = $this->apps[$id];
                return new TicketApproval(
                    id: $a['id'],
                    ticketId: $a['ticket_id'],
                    stepNumber: $a['step_number'],
                    approverId: $a['approver_id'],
                    approverName: 'Manager',
                    roleSlug: $a['role_slug'],
                    status: $a['status'],
                    comment: null,
                    decidedAt: null,
                    createdAt: new DateTimeImmutable('2026-10-24 10:00:00'),
                );
            }
            public function updateApprovalDecision(
                int $approvalId,
                ApprovalStatus $status,
                ?string $comment,
                ?int $approverId,
                DateTimeImmutable $decidedAtUtc,
                ?int $decidedByUserId = null,
                bool $isOverride = false,
            ): void {
                if (isset($this->apps[$approvalId])) {
                    $this->apps[$approvalId]['status'] = $status;
                }
            }
        };

        $workflowService = new ApprovalWorkflowService(
            pdo:                $pdo,
            cmdbRepository:     $cmdbRepo,
            ticketRepository:   $ticketRepo,
            auditLogger:        $auditLogger,
            clock:              $this->clock,
            eventDispatcher:    null,
            workflowRepository: $workflowRepo,
        );

        // Schritt 1: Genehmigung (IN_PROGRESS)
        $s1 = $workflowRepo->insertStep(
            ticketId: 300,
            stepKey: 'step_mgr_approval',
            name: 'Manager Genehmigung',
            stepType: WorkflowStepType::APPROVAL,
            status: WorkflowStepStatus::IN_PROGRESS,
            dependsOn: [],
            isVisibleToRequester: true,
            config: [],
            linkedEntityType: 'ticket_approval',
            linkedEntityId: 1,
        );

        // Schritt 2: Nachfolgende Bereitstellung (WAITING)
        $s2 = $workflowRepo->insertStep(
            ticketId: 300,
            stepKey: 'step_provisioning',
            name: 'Bereitstellung durchführen',
            stepType: WorkflowStepType::SUBTASK,
            status: WorkflowStepStatus::WAITING,
            dependsOn: ['step_mgr_approval'],
            isVisibleToRequester: true,
            config: [],
        );

        // Entscheidung: Ablehnung (REJECTED)
        $workflowService->decide(new DecideApprovalDto(
            approvalId: 1,
            decision: ApprovalStatus::REJECTED,
            comment: 'Budget überschritten, Anschaffung wird verweigert',
            userId: 8,
            userRoleSlug: 'approver',
        ));

        // Verifikation:
        // Schritt 1 ist FAILED
        // Schritt 2 ist ABORTED
        // Workflow gilt als blockiert/abgebrochen (Bearbeiter muss manuell eingreifen)
        $steps = $workflowRepo->findStepsByTicketId(300);
        $stepsByKey = [];
        foreach ($steps as $s) { $stepsByKey[$s->stepKey] = $s; }

        $this->assertSame(WorkflowStepStatus::FAILED, $stepsByKey['step_mgr_approval']->status, 'Schritt 1 ist FAILED');
        $this->assertSame(WorkflowStepStatus::ABORTED, $stepsByKey['step_provisioning']->status, 'Folgeschritt ist automatisch ABORTED');
        $this->assertTrue($workflowService->isWorkflowBlockedOrAborted(300), 'Workflow ist als blockiert gemeldet');
    }

    public function testRequesterVisibilityMasking(): void
    {
        echo "  [Test] Sichtbarkeit & Melder-Maskierung..." . PHP_EOL;

        $stepVisible = new TicketWorkflowStep(
            id: 1,
            ticketId: 10,
            stepKey: 'step_vis',
            name: 'Fachbereichs-Freigabe',
            stepType: WorkflowStepType::APPROVAL,
            status: WorkflowStepStatus::IN_PROGRESS,
            dependsOn: [],
            isVisibleToRequester: true,
        );

        $stepInternal = new TicketWorkflowStep(
            id: 2,
            ticketId: 10,
            stepKey: 'step_sec_audit',
            name: 'Interne Sicherheitsprüfung SOC',
            stepType: WorkflowStepType::APPROVAL,
            status: WorkflowStepStatus::WAITING,
            dependsOn: ['step_vis'],
            isVisibleToRequester: false,
        );

        $this->assertTrue($stepVisible->isVisibleToRequester, 'Schritt 1 ist für Melder sichtbar');
        $this->assertFalse($stepInternal->isVisibleToRequester, 'Schritt 2 ist für Melder maskiert (nur intern)');
    }

    public function createTicket(
        int $id,
        int $requesterId,
        ?int $catalogItemId = null,
        ?array $customFields = null,
        Impact $impact = Impact::MEDIUM,
        Urgency $urgency = Urgency::MEDIUM,
        Priority $priority = Priority::P3_MEDIUM,
        ?int $masterTicketId = null,
        string $title = 'Ticket',
    ): Ticket {
        $now = new DateTimeImmutable('2026-10-24 10:00:00');
        return new Ticket(
            id:                  $id,
            ticketNumber:        "SR-2026-{$id}",
            type:                TicketType::SERVICE_REQUEST,
            catalogItemId:       $catalogItemId,
            catalogItemName:     'Catalog Item',
            requesterId:         $requesterId,
            requesterName:       'Test Requester',
            requesterEmail:       'req@example.com',
            requesterDepartment: 'IT',
            assignedAgentId:     null,
            assignedAgentName:   null,
            masterTicketId:      $masterTicketId,
            title:               $title,
            description:         "Description {$id}",
            category:            'general',
            status:              TicketStatus::NEW,
            impact:              $impact,
            urgency:             $urgency,
            priority:            $priority,
            customFields:        $customFields,
            resolutionSummary:   null,
            version:             1,
            resolvedAt:          null,
            closedAt:            null,
            createdAt:           $now,
            updatedAt:           $now,
        );
    }

    public function testApprovalDecisionAuditLogActorIdAndRepositorySanitization(): void
    {
        echo "  [Test] Audit-Log ActorUserId Bereinigung & Validierung bei Genehmigung..." . PHP_EOL;

        // 1. Test: AuditLogRepository wandelt actorUserId <= 0 oder null in NULL für Foreign Key Sicherheit
        $capturedParams = [];
        $mockPdo = new class($capturedParams) extends PDO {
            public function __construct(public array &$captured) {}
            public function prepare(string $query, array $options = []): PDOStatement|false {
                return new class($this, $query) extends PDOStatement {
                    public function __construct(private $pdoRef, private string $sql) {}
                    public function execute(?array $params = null): bool {
                        $this->pdoRef->captured[] = $params;
                        return true;
                    }
                };
            }
            public function lastInsertId(?string $name = null): string {
                return '1';
            }
        };

        $auditRepo = new AuditLogRepository($mockPdo);
        $now = new DateTimeImmutable('2026-10-24 10:00:00');

        // Testfall A: actorUserId = 0 -> muss :actor_user_id => null werden
        $auditRepo->insert(new RecordAuditLogDto(
            actorUserId: 0,
            entityType:  'ticket',
            entityId:    10,
            action:      'workflow_step_completed',
        ), $now);
        $this->assertSame(null, $capturedParams[0][':actor_user_id'], 'actorUserId=0 wird in SQL NULL umgewandelt (verhindert FK-Constraint 1452)');

        // Testfall B: actorUserId = null -> muss :actor_user_id => null werden
        $auditRepo->insert(new RecordAuditLogDto(
            actorUserId: null,
            entityType:  'ticket',
            entityId:    10,
            action:      'system_action',
        ), $now);
        $this->assertSame(null, $capturedParams[1][':actor_user_id'], 'actorUserId=null bleibt SQL NULL');

        // Testfall C: actorUserId = 42 -> muss :actor_user_id => 42 werden
        $auditRepo->insert(new RecordAuditLogDto(
            actorUserId: 42,
            entityType:  'ticket',
            entityId:    10,
            action:      'user_action',
        ), $now);
        $this->assertSame(42, $capturedParams[2][':actor_user_id'], 'actorUserId=42 bleibt int 42');

        // 2. Test: decide() mit Genehmigung (APPROVED) übergibt actorUserId des Genehmigers an den Audit-Trail
        $pdo = new MockComplexWorkflowPdo();
        $recordedAudits = [];
        $auditLogger = $this->createMockAuditLogger($pdo, $recordedAudits);
        $workflowRepo = new WorkflowRepository($pdo);

        $ticket = $this->createTicket(id: 400, requesterId: 5);
        $ticketRepo = new class($pdo, $ticket) extends TicketRepository {
            public function __construct(PDO $pdo, private Ticket $t) { parent::__construct($pdo); }
            public function findById(int $id): ?Ticket { return $this->t; }
        };

        $approvals = [
            1 => [
                'id' => 1,
                'ticket_id' => 400,
                'step_number' => 1,
                'approver_id' => 12,
                'role_slug' => 'approver',
                'status' => ApprovalStatus::PENDING,
            ],
        ];

        $cmdbRepo = new class($pdo, $approvals) extends CmdbRepository {
            public function __construct(PDO $pdo, private array &$approvals) { parent::__construct($pdo); }
            public function findApprovalById(int $id): ?TicketApproval {
                if (!isset($this->approvals[$id])) return null;
                $a = $this->approvals[$id];
                return new TicketApproval(
                    id: $a['id'],
                    ticketId: $a['ticket_id'],
                    stepNumber: $a['step_number'],
                    approverId: $a['approver_id'],
                    approverName: 'Approver 12',
                    roleSlug: (string) ($a['role_slug'] ?? 'approver'),
                    status: $a['status'],
                    comment: null,
                    decidedAt: null,
                    createdAt: new DateTimeImmutable('2026-10-24 10:00:00'),
                );
            }
            public function updateApprovalDecision(
                int $approvalId,
                ApprovalStatus $status,
                ?string $comment,
                ?int $approverId,
                DateTimeImmutable $decidedAtUtc,
                ?int $decidedByUserId = null,
                bool $isOverride = false,
            ): void {
                if (isset($this->approvals[$approvalId])) {
                    $this->approvals[$approvalId]['status'] = $status;
                }
            }
        };

        $workflowService = new ApprovalWorkflowService(
            pdo:                $pdo,
            cmdbRepository:     $cmdbRepo,
            ticketRepository:   $ticketRepo,
            auditLogger:        $auditLogger,
            clock:              $this->clock,
            eventDispatcher:    null,
            workflowRepository: $workflowRepo,
        );

        $workflowRepo->insertStep(
            ticketId: 400,
            stepKey: 'step_mgr_approval',
            name: 'Manager-Genehmigung',
            stepType: WorkflowStepType::APPROVAL,
            status: WorkflowStepStatus::IN_PROGRESS,
            dependsOn: [],
            isVisibleToRequester: true,
            config: [],
            linkedEntityType: 'ticket_approval',
            linkedEntityId: 1,
        );

        $workflowService->decide(new DecideApprovalDto(
            approvalId: 1,
            decision: ApprovalStatus::APPROVED,
            comment: 'Genehmigt',
            userId: 12,
            userRoleSlug: 'approver',
        ));

        // Verifikation: Alle Audit-Einträge haben gültigen actorUserId (niemals 0)
        $this->assertTrue(count($recordedAudits) >= 2, 'Mindestens 2 Audit-Einträge erfasst');
        foreach ($recordedAudits as $audit) {
            $this->assertTrue($audit->actorUserId !== 0, "Audit-Aktion {$audit->action} darf nicht actorUserId=0 besitzen");
            if ($audit->action === 'workflow_step_completed') {
                $this->assertSame(12, $audit->actorUserId, 'workflow_step_completed protokolliert die ID des Genehmigers');
            }
        }
    }

    private function createMockAuditLogger(PDO $pdo, ?array &$recordedDtos = null): AuditLoggerService
    {
        $repo = new class($pdo, $recordedDtos) extends AuditLogRepository {
            public function __construct(PDO $pdo, private ?array &$ref) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                if ($this->ref !== null) {
                    $this->ref[] = $dto;
                }
                return 1;
            }
        };
        return new AuditLoggerService($repo, $this->clock);
    }

    // --- Assertions ---
    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $expStr = var_export($expected, true);
            $actStr = var_export($actual, true);
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: {$expStr}, Erhalten: {$actStr})");
        }
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Bedingung ist false)");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Bedingung ist true)");
        }
    }

    private function assertNotNull(mixed $val, string $message): void
    {
        $this->assertions++;
        if ($val === null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Wert ist null)");
        }
    }

    private function assertCount(int $expectedCount, array $array, string $message): void
    {
        $this->assertions++;
        $actualCount = count($array);
        if ($expectedCount !== $actualCount) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: {$expectedCount}, Erhalten: {$actualCount})");
        }
    }

    private function assertStringContains(string $needle, string $haystack, string $message): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} ('{$needle}' nicht in '{$haystack}')");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new ComplexWorkflowOrchestrationTest())->runAll();
}
