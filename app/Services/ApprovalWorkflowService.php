<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\DecideApprovalDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\WorkflowStepDefinitionDto;
use App\Enums\ApprovalStatus;
use App\Enums\CustomFieldType;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\WorkflowApproverSource;
use App\Enums\WorkflowConditionOperator;
use App\Enums\WorkflowStepStatus;
use App\Enums\WorkflowStepType;
use App\Events\ApprovalRequestedEvent;
use App\Events\TicketCreatedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ServiceCatalogItem;
use App\Models\Ticket;
use App\Models\TicketApproval;
use App\Models\TicketWorkflowStep;
use App\Repositories\CmdbRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketRepository;
use App\Repositories\WorkflowRepository;
use PDO;
use Throwable;

final class ApprovalWorkflowService
{
    private WorkflowRepository $workflowRepo;
    private SlaRepository $slaRepo;

    public function __construct(
        private readonly PDO $pdo,
        private readonly CmdbRepository $cmdbRepository,
        private readonly TicketRepository $ticketRepository,
        private readonly AuditLoggerService $auditLogger,
        private readonly ClockInterface $clock,
        private readonly ?EventDispatcher $eventDispatcher = null,
        ?WorkflowRepository $workflowRepository = null,
        ?SlaRepository $slaRepository = null,
        private readonly ?WebhookQueueService $webhookQueueService = null,
    ) {
        $this->workflowRepo = $workflowRepository ?? new WorkflowRepository($this->pdo);
        $this->slaRepo = $slaRepository ?? new SlaRepository($this->pdo);
    }

    /**
     * Erstellt die erforderlichen Genehmigungs- und Workflowschritte für ein Ticket.
     * Unterstützt DAG-basierte, parallele Workflows mit Approvals, Child-Tickets,
     * Subtasks und automatisierten Aktionen (F-015).
     *
     * @param array<string, mixed> $customFields
     */
    public function initializeApprovalsForTicket(
        int $ticketId,
        TicketType $type,
        bool $requiresApproval = false,
        ?ServiceCatalogItem $catalogItem = null,
        array $customFields = [],
    ): void {
        $now = $this->clock->now();

        if ($type === TicketType::SERVICE_REQUEST || $type === TicketType::CHANGE) {
            $ticket = null;
            try {
                $ticket = $this->ticketRepository->findById($ticketId);
            } catch (Throwable) {
                $ticket = null;
            }

            if ($catalogItem === null && $ticket?->catalogItemId !== null) {
                try {
                    $catalogItem = $this->ticketRepository->findCatalogItemById($ticket->catalogItemId);
                } catch (Throwable) {
                    $catalogItem = null;
                }
            }

            if ($customFields === [] && $ticket?->customFields !== null) {
                $customFields = $ticket->customFields;
            }

            $workflowSteps = $catalogItem?->getWorkflowSteps() ?? [];

            if ($workflowSteps !== []) {
                WorkflowStepDefinitionDto::validateDag($workflowSteps);

                foreach ($workflowSteps as $stepDef) {
                    // 1. Bedingungsprüfung (Condition)
                    $isSkipped = false;
                    if ($stepDef->condition !== null && is_array($stepDef->condition)) {
                        $condField    = (string) ($stepDef->condition['field'] ?? '');
                        $condOpRaw    = (string) ($stepDef->condition['operator'] ?? 'equals');
                        $condExpected = $stepDef->condition['value'] ?? null;
                        $condActual   = $customFields[$condField] ?? null;

                        $operator = WorkflowConditionOperator::tryFrom($condOpRaw) ?? WorkflowConditionOperator::EQUALS;
                        if (!$operator->evaluate($condActual, $condExpected)) {
                            $isSkipped = true;
                        }
                    }

                    $this->workflowRepo->insertStep(
                        ticketId:               $ticketId,
                        stepKey:                $stepDef->stepKey,
                        name:                   $stepDef->name,
                        stepType:               $stepDef->stepType,
                        status:                 $isSkipped ? WorkflowStepStatus::SKIPPED : WorkflowStepStatus::WAITING,
                        dependsOn:              $stepDef->dependsOn,
                        isVisibleToRequester:   $stepDef->isVisibleToRequester,
                        config:                 $stepDef->toArray(),
                        linkedEntityType:       null,
                        linkedEntityId:         null,
                    );
                }

                // Initial-Schritte aktivieren
                $this->advanceWorkflow($ticketId);
                return;
            }

            if ($type === TicketType::CHANGE) {
                if (!$requiresApproval && ($catalogItem === null || !$catalogItem->requiresApproval)) {
                    // Vorautorisierter Standard-Change ohne Genehmigungspflicht
                    return;
                }

                // Standard-Fallback für mehrstufiges Change Enablement:
                // Stufe 1: Fachbereich / Teamlead
                // Stufe 2: Change Advisory Board (CAB) / IT-Security
                $appr1 = $this->cmdbRepository->insertApproval(
                    ticketId: $ticketId,
                    stepNumber: 1,
                    approverId: null,
                    roleSlug: 'teamlead',
                    status: ApprovalStatus::PENDING,
                );
                $appr2 = $this->cmdbRepository->insertApproval(
                    ticketId: $ticketId,
                    stepNumber: 2,
                    approverId: null,
                    roleSlug: 'approver',
                    status: ApprovalStatus::PENDING,
                );

                $this->workflowRepo->insertStep(
                    ticketId:               $ticketId,
                    stepKey:                'change_step_1',
                    name:                   'Stufe 1: Fachbereichs-Freigabe',
                    stepType:               WorkflowStepType::APPROVAL,
                    status:                 WorkflowStepStatus::IN_PROGRESS,
                    dependsOn:              [],
                    isVisibleToRequester:   true,
                    config:                 ['role_slug' => 'teamlead'],
                    linkedEntityType:       'ticket_approval',
                    linkedEntityId:         $appr1,
                );
                $this->workflowRepo->insertStep(
                    ticketId:               $ticketId,
                    stepKey:                'change_step_2',
                    name:                   'Stufe 2: CAB / Security-Freigabe',
                    stepType:               WorkflowStepType::APPROVAL,
                    status:                 WorkflowStepStatus::WAITING,
                    dependsOn:              ['change_step_1'],
                    isVisibleToRequester:   true,
                    config:                 ['role_slug' => 'approver'],
                    linkedEntityType:       'ticket_approval',
                    linkedEntityId:         $appr2,
                );

                if ($this->eventDispatcher !== null) {
                    $approval = $this->cmdbRepository->findApprovalById($appr1);
                    if ($ticket !== null && $approval !== null) {
                        $this->eventDispatcher->dispatch(new ApprovalRequestedEvent(
                            ticket:     $ticket,
                            approval:   $approval,
                            occurredAt: $now,
                        ));
                    }
                }
                return;
            }

            if ($requiresApproval || ($catalogItem !== null && $catalogItem->requiresApproval)) {
                $approvalId = $this->cmdbRepository->insertApproval(
                    ticketId:   $ticketId,
                    stepNumber: 1,
                    approverId: null,
                    roleSlug:   'approver',
                    status:     ApprovalStatus::PENDING,
                );

                $this->workflowRepo->insertStep(
                    ticketId:               $ticketId,
                    stepKey:                'step_1',
                    name:                   'Genehmigung',
                    stepType:               WorkflowStepType::APPROVAL,
                    status:                 WorkflowStepStatus::IN_PROGRESS,
                    dependsOn:              [],
                    isVisibleToRequester:   true,
                    config:                 ['role_slug' => 'approver'],
                    linkedEntityType:       'ticket_approval',
                    linkedEntityId:         $approvalId,
                );

                if ($this->eventDispatcher !== null && $ticket !== null) {
                    $approval = $this->cmdbRepository->findApprovalById($approvalId);
                    if ($approval !== null) {
                        $this->eventDispatcher->dispatch(new ApprovalRequestedEvent(
                            ticket:     $ticket,
                            approval:   $approval,
                            occurredAt: $now,
                        ));
                    }
                }
            }
        }
    }

    /**
     * Erzeugt für einen Notfallpatch im Fast-Track-Verfahren eine einstufige
     * Eil-/Nachtrags-Freigabe durch die Teamleitung (ECAB).
     */
    public function initializeEmergencyFastTrackApproval(int $ticketId): void
    {
        $now = $this->clock->now();
        $approvalId = $this->cmdbRepository->insertApproval(
            ticketId:   $ticketId,
            stepNumber: 1,
            approverId: null,
            roleSlug:   'teamlead',
            status:     ApprovalStatus::PENDING,
        );

        $this->workflowRepo->insertStep(
            ticketId:             $ticketId,
            stepKey:              'emergency_fast_track_1',
            name:                 'Eil-/Nachtrags-Freigabe (Notfallpatch)',
            stepType:             WorkflowStepType::APPROVAL,
            status:               WorkflowStepStatus::IN_PROGRESS,
            dependsOn:            [],
            isVisibleToRequester: true,
            config:               ['role_slug' => 'teamlead'],
            linkedEntityType:     'ticket_approval',
            linkedEntityId:       $approvalId,
        );

        if ($this->eventDispatcher !== null) {
            $ticket = $this->ticketRepository->findById($ticketId);
            $approval = $this->cmdbRepository->findApprovalById($approvalId);
            if ($ticket !== null && $approval !== null) {
                $this->eventDispatcher->dispatch(new ApprovalRequestedEvent(
                    ticket:     $ticket,
                    approval:   $approval,
                    occurredAt: $now,
                ));
            }
        }
    }

    /**
     * Aktiviert einen Workflow-Schritt und erzeugt die entsprechende Entität (Approval, Child-Ticket, Subtask).
     *
     * @param array<string, mixed> $customFields
     */
    public function activateStep(TicketWorkflowStep $step, ?Ticket $ticket = null, array $customFields = []): void
    {
        if ($ticket === null) {
            $ticket = $this->ticketRepository->findById($step->ticketId);
        }
        if ($ticket === null) {
            return;
        }

        $now = $this->clock->now();
        $config = $step->config;

        switch ($step->stepType) {
            case WorkflowStepType::APPROVAL:
                $approverId = null;
                $roleSlug = (string) ($config['role_slug'] ?? 'approver');
                $sourceRaw = (string) ($config['approver_source'] ?? 'role');
                $approverSource = WorkflowApproverSource::tryFrom($sourceRaw) ?? WorkflowApproverSource::ROLE;

                if ($approverSource === WorkflowApproverSource::CI_OWNER) {
                    $ciId = null;
                    $sourceCiField = $config['source_ci_field'] ?? null;
                    if ($sourceCiField !== null && isset($customFields[$sourceCiField])) {
                        $ciId = $customFields[$sourceCiField];
                    } else {
                        // Fallback: cmdb_ci Feld im Ticket suchen
                        foreach ($customFields as $k => $v) {
                            if (is_numeric($v) && (int) $v > 0) {
                                $ciId = $v;
                                break;
                            }
                        }
                    }

                    if ($ciId === null) {
                        $linkedAssets = $this->cmdbRepository->findAssetsByTicketId($ticket->id);
                        if ($linkedAssets !== []) {
                            $ciId = $linkedAssets[0]->id;
                        }
                    }

                    if ($ciId !== null && is_numeric($ciId) && (int) $ciId > 0) {
                        $ci = $this->cmdbRepository->findById((int) $ciId);
                        if ($ci !== null && $ci->ownerId !== null) {
                            $approverId = $ci->ownerId;
                        }
                    }
                    $roleSlug = 'dataowner';
                } elseif ($approverSource === WorkflowApproverSource::USER) {
                    $approverId = isset($config['user_id']) ? (int) $config['user_id'] : null;
                }

                // Auto-Approval-Prüfung
                $isAutoApproved = false;
                $autoApproveSetting = !empty($config['auto_approve_if_requester']);
                if ($autoApproveSetting && $approverId !== null && $ticket->requesterId === $approverId) {
                    $isAutoApproved = true;
                }

                if ($isAutoApproved) {
                    $approvalId = $this->cmdbRepository->insertApproval(
                        ticketId:   $ticket->id,
                        stepNumber: (int) ($config['step_number'] ?? 1),
                        approverId: $approverId,
                        roleSlug:   $roleSlug,
                        status:     ApprovalStatus::APPROVED,
                    );

                    $this->cmdbRepository->updateApprovalDecision(
                        approvalId:   $approvalId,
                        status:       ApprovalStatus::APPROVED,
                        comment:      'Automatisch genehmigt: Ticketersteller ist verantwortlicher Dataowner.',
                        approverId:   $approverId,
                        decidedAtUtc: $now,
                    );

                    $this->workflowRepo->updateStepLinkedEntity($step->id, 'ticket_approval', $approvalId);
                    $this->workflowRepo->updateStepStatus($step->id, WorkflowStepStatus::COMPLETED, $now);

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: $ticket->requesterId,
                        entityType:  'ticket_approval',
                        entityId:    $approvalId,
                        action:      'ticket_approval_auto_approved',
                        oldValues:   null,
                        newValues:   [
                            'step_key'    => $step->stepKey,
                            'step_name'   => $step->name,
                            'approver_id' => $approverId,
                            'reason'      => 'Ticketersteller ist verantwortlicher Dataowner.',
                        ],
                        ipAddress:   '127.0.0.1',
                        userAgent:   'System/Workflow',
                    ));

                    // Nächste Schritte prüfen
                    $this->advanceWorkflow($ticket->id);
                } else {
                    $approvalId = $this->cmdbRepository->insertApproval(
                        ticketId:   $ticket->id,
                        stepNumber: (int) ($config['step_number'] ?? 1),
                        approverId: $approverId,
                        roleSlug:   $roleSlug,
                        status:     ApprovalStatus::PENDING,
                    );

                    $this->workflowRepo->updateStepLinkedEntity($step->id, 'ticket_approval', $approvalId);
                    $this->workflowRepo->updateStepStatus($step->id, WorkflowStepStatus::IN_PROGRESS);

                    if ($this->eventDispatcher !== null) {
                        $approval = $this->cmdbRepository->findApprovalById($approvalId);
                        if ($approval !== null) {
                            $this->eventDispatcher->dispatch(new ApprovalRequestedEvent(
                                ticket:     $ticket,
                                approval:   $approval,
                                occurredAt: $now,
                            ));
                        }
                    }
                }
                break;

            case WorkflowStepType::SUB_REQUEST:
                $childCatalogId = isset($config['sub_request_catalog_item_id']) ? (int) $config['sub_request_catalog_item_id'] : null;
                $childCatalog = $childCatalogId !== null ? $this->ticketRepository->findCatalogItemById($childCatalogId) : null;

                if ($childCatalog === null) {
                    $this->handleStepFailure('ticket_workflow_step', $step->id, "Unterauftrag-Vorlage #{$childCatalogId} nicht gefunden.");
                    return;
                }

                $tempNum = 'TMP-' . bin2hex(random_bytes(4));
                $childTitle = sprintf('[Unterauftrag zu %s]: %s', $ticket->ticketNumber, $childCatalog->name);
                $childDesc = sprintf(
                    "Automatisch erzeugter Unterauftrag für Workflow-Schritt '%s' (Hauptauftrag: %s).",
                    $step->name,
                    $ticket->ticketNumber
                );

                $childId = $this->ticketRepository->insertTicket(
                    ticketNumber:    $tempNum,
                    type:            TicketType::SERVICE_REQUEST,
                    catalogItemId:   $childCatalog->id,
                    requesterId:     $ticket->requesterId,
                    assignedAgentId: null,
                    title:           $childTitle,
                    description:     $childDesc,
                    category:        $childCatalog->category,
                    status:          TicketStatus::NEW,
                    impact:          $childCatalog->defaultImpact,
                    urgency:         $childCatalog->defaultUrgency,
                    priority:        $childCatalog->defaultPriority,
                    customFields:    [],
                    nowUtc:          $now,
                    serviceCenterId: $childCatalog->defaultServiceCenterId ?? $ticket->serviceCenterId,
                );

                $childNumber = $this->ticketRepository->nextTicketNumber(TicketType::SERVICE_REQUEST->prefix(), $now);
                $this->ticketRepository->updateTicketNumber($childId, $childNumber);
                $this->ticketRepository->updateMasterTicketId($childId, $ticket->id);

                $this->workflowRepo->updateStepLinkedEntity($step->id, 'child_ticket', $childId);
                $this->workflowRepo->updateStepStatus($step->id, WorkflowStepStatus::IN_PROGRESS);

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $ticket->requesterId,
                    entityType:  'ticket',
                    entityId:    $ticket->id,
                    action:      'workflow_child_ticket_spawned',
                    oldValues:   null,
                    newValues:   [
                        'step_key'         => $step->stepKey,
                        'child_ticket_id'  => $childId,
                        'child_ticket_num' => $childNumber,
                        'catalog_item_id'  => $childCatalog->id,
                    ],
                    ipAddress:   '127.0.0.1',
                    userAgent:   'System/Workflow',
                ));

                if ($this->eventDispatcher !== null) {
                    $childTicket = $this->ticketRepository->findById($childId);
                    if ($childTicket !== null) {
                        $this->eventDispatcher->dispatch(new TicketCreatedEvent(
                            ticket:      $childTicket,
                            actorUserId: $ticket->requesterId,
                            occurredAt:  $now,
                        ));
                    }
                }
                break;

            case WorkflowStepType::SUBTASK:
                $subtaskTitle = (string) ($config['subtask_title'] ?? $step->name);
                $assignedGroup = (string) ($config['subtask_assigned_group'] ?? 'IT');

                $subtaskId = $this->slaRepo->insertSubtask(
                    ticketId:      $ticket->id,
                    title:         $subtaskTitle,
                    assignedGroup: $assignedGroup,
                    nowUtc:        $now,
                );

                $this->workflowRepo->updateStepLinkedEntity($step->id, 'ticket_subtask', $subtaskId);
                $this->workflowRepo->updateStepStatus($step->id, WorkflowStepStatus::IN_PROGRESS);

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $ticket->requesterId,
                    entityType:  'ticket',
                    entityId:    $ticket->id,
                    action:      'workflow_subtask_spawned',
                    oldValues:   null,
                    newValues:   [
                        'step_key'       => $step->stepKey,
                        'subtask_id'     => $subtaskId,
                        'title'          => $subtaskTitle,
                        'assigned_group' => $assignedGroup,
                    ],
                    ipAddress:   '127.0.0.1',
                    userAgent:   'System/Workflow',
                ));
                break;

            case WorkflowStepType::WEBHOOK:
                $eventName = (string) ($config['webhook_event'] ?? 'custom.workflow.triggered');

                if ($this->webhookQueueService !== null) {
                    $this->webhookQueueService->enqueueEvent(
                        eventName:       $eventName,
                        eventData:       [
                            'ticket_id'     => $ticket->id,
                            'ticket_number' => $ticket->ticketNumber,
                            'step_key'      => $step->stepKey,
                            'step_name'     => $step->name,
                        ],
                        serviceCenterId: $ticket->serviceCenterId,
                    );
                }

                $this->workflowRepo->updateStepStatus($step->id, WorkflowStepStatus::COMPLETED, $now);

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $ticket->requesterId,
                    entityType:  'ticket',
                    entityId:    $ticket->id,
                    action:      'workflow_webhook_executed',
                    oldValues:   null,
                    newValues:   [
                        'step_key' => $step->stepKey,
                        'event'    => $eventName,
                    ],
                    ipAddress:   '127.0.0.1',
                    userAgent:   'System/Workflow',
                ));

                $this->advanceWorkflow($ticket->id);
                break;
        }
    }

    /**
     * Prüft alle wartenden Schritte des Tickets und aktiviert diejenigen,
     * deren Vorgänger alle erfolgreich abgeschlossen (COMPLETED oder SKIPPED) sind.
     */
    public function advanceWorkflow(int $ticketId): void
    {
        $steps = $this->workflowRepo->findStepsByTicketId($ticketId);
        if ($steps === []) {
            return;
        }

        // Falls ein Schritt FAILED oder ABORTED ist -> Workflow pausieren / keine Folgeschritte aktivieren
        foreach ($steps as $step) {
            if ($step->status === WorkflowStepStatus::FAILED || $step->status === WorkflowStepStatus::ABORTED) {
                return;
            }
        }

        $stepsByKey = [];
        foreach ($steps as $s) {
            $stepsByKey[$s->stepKey] = $s;
        }

        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            return;
        }

        $activatedAny = false;
        foreach ($steps as $step) {
            if ($step->status !== WorkflowStepStatus::WAITING) {
                continue;
            }

            $allDepsSatisfied = true;
            foreach ($step->dependsOn as $depKey) {
                $depStep = $stepsByKey[$depKey] ?? null;
                if ($depStep === null || !$depStep->status->isSuccessful()) {
                    $allDepsSatisfied = false;
                    break;
                }
            }

            if ($allDepsSatisfied) {
                $this->activateStep($step, $ticket, $ticket->customFields ?? []);
                $activatedAny = true;
            }
        }

        if ($activatedAny) {
            $steps = $this->workflowRepo->findStepsByTicketId($ticketId);
        }

        // Prüfen, ob der gesamte Workflow abgeschlossen ist
        $allSuccessful = true;
        foreach ($steps as $step) {
            if (!$step->status->isSuccessful()) {
                $allSuccessful = false;
                break;
            }
        }

        if ($allSuccessful && $steps !== []) {
            $now = $this->clock->now();
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $ticket->requesterId,
                entityType:  'ticket',
                entityId:    $ticket->id,
                action:      'workflow_fully_completed',
                oldValues:   null,
                newValues:   ['total_steps' => count($steps)],
                ipAddress:   '127.0.0.1',
                userAgent:   'System/Workflow',
            ));

            if ($this->eventDispatcher !== null) {
                $this->eventDispatcher->dispatch(new \App\Events\TicketFullyApprovedEvent(
                    ticketId:        $ticketId,
                    decidedByUserId: $ticket->requesterId,
                    occurredAt:      $now,
                ));
            }
        }
    }

    /**
     * Markiert einen Workflow-Schritt als abgeschlossen (z.B. Genehmigung erteilt, Child-Ticket gelöst, Subtask abgehakt)
     * und triggert die Weiterführung abhängiger paralleler Zweige (Fork-Join).
     */
    public function handleStepCompletion(string $linkedEntityType, int $linkedEntityId, ?int $actorUserId = null): void
    {
        $step = $this->workflowRepo->findStepByLinkedEntity($linkedEntityType, $linkedEntityId);
        if ($step === null || $step->status === WorkflowStepStatus::COMPLETED) {
            return;
        }

        $now = $this->clock->now();
        $this->workflowRepo->updateStepStatus(
            stepId:      $step->id,
            status:      WorkflowStepStatus::COMPLETED,
            completedAt: $now,
        );

        $this->auditLogger->record(new RecordAuditLogDto(
            actorUserId: ($actorUserId !== null && $actorUserId > 0) ? $actorUserId : null,
            entityType:  'ticket',
            entityId:    $step->ticketId,
            action:      'workflow_step_completed',
            oldValues:   ['step_key' => $step->stepKey, 'status' => $step->status->value],
            newValues:   ['step_key' => $step->stepKey, 'status' => WorkflowStepStatus::COMPLETED->value],
            ipAddress:   '127.0.0.1',
            userAgent:   'System/Workflow',
        ));

        $this->advanceWorkflow($step->ticketId);
    }

    /**
     * Behandelt den Abbruch / das Fehlschlagen eines Schritts (z.B. Genehmigung abgelehnt).
     * Bricht alle noch wartenden Schritte ab und markiert den Workflow als gestoppt.
     */
    public function handleStepFailure(string $linkedEntityType, int $linkedEntityId, string $reason, ?int $actorUserId = null): void
    {
        $step = $this->workflowRepo->findStepByLinkedEntity($linkedEntityType, $linkedEntityId);
        if ($step === null) {
            return;
        }

        $now = $this->clock->now();
        $this->workflowRepo->updateStepStatus(
            stepId:       $step->id,
            status:       WorkflowStepStatus::FAILED,
            completedAt:  $now,
            errorMessage: $reason,
        );

        $allSteps = $this->workflowRepo->findStepsByTicketId($step->ticketId);
        foreach ($allSteps as $s) {
            if ($s->status === WorkflowStepStatus::WAITING) {
                $this->workflowRepo->updateStepStatus(
                    stepId:       $s->id,
                    status:       WorkflowStepStatus::ABORTED,
                    completedAt:  $now,
                    errorMessage: "Vorgänger-Workflow abgebrochen wegen Fehler in Schritt '{$step->name}'.",
                );
            }
        }

        $this->auditLogger->record(new RecordAuditLogDto(
            actorUserId: ($actorUserId !== null && $actorUserId > 0) ? $actorUserId : null,
            entityType:  'ticket',
            entityId:    $step->ticketId,
            action:      'workflow_aborted',
            oldValues:   ['failed_step_key' => $step->stepKey],
            newValues:   [
                'reason'                             => $reason,
                'failed_step'                        => $step->name,
                'requires_manual_staff_intervention' => true,
            ],
            ipAddress:   '127.0.0.1',
            userAgent:   'System/Workflow',
        ));
    }

    public function decide(DecideApprovalDto $dto): void
    {
        $approval = $this->cmdbRepository->findApprovalById($dto->approvalId);
        if ($approval === null) {
            throw new NotFoundException("Genehmigungsschritt #{$dto->approvalId} nicht gefunden.");
        }

        if ($approval->status !== ApprovalStatus::PENDING) {
            throw new ValidationException('Dieser Genehmigungsschritt wurde bereits entschieden.');
        }

        $isAssignedApprover = ($approval->approverId !== null && $approval->approverId === $dto->userId);
        $isAuthorizedRole   = ($dto->userRoleSlug === $approval->roleSlug);

        // Bei Changes dürfen sowohl approver (CAB) als auch teamlead (Change Manager) und admin freigeben
        if (!$isAuthorizedRole && in_array($dto->userRoleSlug, ['approver', 'teamlead', 'admin'], true)) {
            try {
                $t = $this->ticketRepository->findById($approval->ticketId);
                if ($t !== null && $t->isChange()) {
                    $isAuthorizedRole = true;
                }
            } catch (Throwable) {}
        }

        if ($dto->userRoleSlug !== 'admin' && !$isAuthorizedRole && !$isAssignedApprover) {
            throw new AuthorizationException(
                "Sie besitzen nicht die erforderliche Rolle ({$approval->roleSlug}) für diese Freigabe."
            );
        }

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->cmdbRepository->updateApprovalDecision(
                approvalId:   $dto->approvalId,
                status:       $dto->decision,
                comment:      $dto->comment,
                approverId:   $dto->userId,
                decidedAtUtc: $now,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType:  'ticket_approval',
                entityId:    $dto->approvalId,
                action:      'ticket_approval_decided',
                oldValues:   ['status' => ApprovalStatus::PENDING->value],
                newValues:   [
                    'decision'    => $dto->decision->value,
                    'step_number' => $approval->stepNumber,
                    'comment'     => $dto->comment,
                ],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();

            // Workflow-Fortschritt triggern
            if ($dto->decision === ApprovalStatus::APPROVED) {
                $this->handleStepCompletion('ticket_approval', $dto->approvalId, $dto->userId);
            } elseif ($dto->decision === ApprovalStatus::REJECTED) {
                $this->handleStepFailure('ticket_approval', $dto->approvalId, $dto->comment ?? 'Genehmigung abgelehnt.', $dto->userId);
            }

            if ($this->eventDispatcher !== null) {
                if ($dto->decision === ApprovalStatus::APPROVED && $this->isTicketFullyApproved($approval->ticketId)) {
                    $this->eventDispatcher->dispatch(new \App\Events\TicketFullyApprovedEvent(
                        ticketId:        $approval->ticketId,
                        decidedByUserId: $dto->userId,
                        occurredAt:      $now,
                    ));
                } elseif ($dto->decision === ApprovalStatus::REJECTED) {
                    $this->eventDispatcher->dispatch(new \App\Events\TicketApprovalRejectedEvent(
                        ticketId:        $approval->ticketId,
                        decidedByUserId: $dto->userId,
                        occurredAt:      $now,
                    ));
                }
            }
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return list<TicketApproval>
     */
    public function getApprovalsForTicket(int $ticketId): array
    {
        return $this->cmdbRepository->findApprovalsByTicketId($ticketId);
    }

    /**
     * @return list<TicketWorkflowStep>
     */
    public function getWorkflowStepsForTicket(int $ticketId): array
    {
        return $this->workflowRepo->findStepsByTicketId($ticketId);
    }

    public function isWorkflowBlockedOrAborted(int $ticketId): bool
    {
        $steps = $this->getWorkflowStepsForTicket($ticketId);
        foreach ($steps as $s) {
            if ($s->status === WorkflowStepStatus::FAILED || $s->status === WorkflowStepStatus::ABORTED) {
                return true;
            }
        }
        return false;
    }

    public function isTicketFullyApproved(int $ticketId): bool
    {
        $steps = $this->getWorkflowStepsForTicket($ticketId);
        if ($steps !== []) {
            foreach ($steps as $step) {
                if (!$step->status->isSuccessful()) {
                    return false;
                }
            }
            return true;
        }

        $approvals = $this->getApprovalsForTicket($ticketId);
        if (empty($approvals)) {
            return true;
        }

        foreach ($approvals as $approval) {
            if ($approval->status !== ApprovalStatus::APPROVED) {
                return false;
            }
        }

        return true;
    }

    public function hasRejectedApproval(int $ticketId): bool
    {
        $steps = $this->getWorkflowStepsForTicket($ticketId);
        if ($steps !== []) {
            foreach ($steps as $step) {
                if ($step->status === WorkflowStepStatus::FAILED || $step->status === WorkflowStepStatus::ABORTED) {
                    return true;
                }
            }
            return false;
        }

        $approvals = $this->getApprovalsForTicket($ticketId);
        foreach ($approvals as $approval) {
            if ($approval->status === ApprovalStatus::REJECTED) {
                return true;
            }
        }

        return false;
    }
}
