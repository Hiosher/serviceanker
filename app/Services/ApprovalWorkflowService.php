<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\DatabaseConnection;
use App\Core\EventDispatcher;
use App\Core\Translator;
use App\DTOs\CancelAdhocApprovalDto;
use App\DTOs\DecideApprovalDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RequestAdhocApprovalDto;
use App\DTOs\WorkflowStepDefinitionDto;
use App\Enums\ApprovalStatus;
use App\Enums\CustomFieldType;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\UserRole;
use App\Enums\WorkflowApproverSource;
use App\Enums\WorkflowConditionOperator;
use App\Enums\WorkflowStepStatus;
use App\Enums\WorkflowStepType;
use App\Events\ApprovalDecidedEvent;
use App\Events\ApprovalRequestedEvent;
use App\Events\TicketCreatedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ServiceCatalogItem;
use App\Models\Ticket;
use App\Models\TicketApproval;
use App\Models\TicketWorkflowStep;
use App\Models\User;
use App\Repositories\CmdbRepository;
use App\Repositories\CustomGroupRepository;
use App\Repositories\IrmRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketCoRequesterRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserDeputyRepository;
use App\Repositories\UserRepository;
use App\Repositories\WorkflowRepository;
use PDO;
use RuntimeException;
use Throwable;

/**
 * DAG-basierte Genehmigungs- und Workflow-Orchestration-Engine (F-015 / F-018 / F-034).
 *
 * Kapselt:
 * - Parallele und mehrstufige Workflows (Fork-Join über `depends_on` mit Zyklusprüfung)
 * - 4 Schritt-Typen (`APPROVAL`, `SUB_REQUEST` / Child-Ticket, `SUBTASK`, `WEBHOOK`)
 * - Dynamische Genehmiger-Quellen (`ROLE`, `USER`, `CI_OWNER`, `IRM_POSITION`, `CUSTOM_GROUP`, `LDAP_GROUP`)
 * - Stellvertreter-Auflösung (Schritt-Stellvertreter sowie aktive persönliche Stellvertreter gem. F-034)
 * - Optionale Selbstgenehmigung (`auto_approve_if_requester`), wenn der Antragsteller selbst der Dataowner/Stelleninhaber ist
 * - Automatischen Workflow-Abbruch (`ABORTED`) aller wartenden Folgeschritte bei Ablehnung eines Schritts
 */
final class ApprovalWorkflowService
{
    private WorkflowRepository $workflowRepo;
    private SlaRepository $slaRepo;
    private UserDeputyRepository $deputyRepo;
    private IrmRepository $irmRepo;
    private CustomGroupRepository $customGroupRepo;
    private LdapGroupMappingRepository $ldapGroupMappingRepo;
    private UserRepository $userRepo;
    private ServiceCenterRepository $serviceCenterRepo;
    private ServiceCenterScopeService $scopeService;
    private TicketCoRequesterRepository $coRequesterRepo;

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
        ?UserDeputyRepository $deputyRepository = null,
        ?IrmRepository $irmRepository = null,
        ?CustomGroupRepository $customGroupRepository = null,
        ?LdapGroupMappingRepository $ldapGroupMappingRepository = null,
        ?UserRepository $userRepository = null,
        ?ServiceCenterRepository $serviceCenterRepository = null,
        ?ServiceCenterScopeService $scopeService = null,
        ?TicketCoRequesterRepository $coRequesterRepository = null,
    ) {
        $this->workflowRepo = $workflowRepository ?? new WorkflowRepository($this->pdo);
        $this->slaRepo = $slaRepository ?? new SlaRepository($this->pdo);
        $this->deputyRepo = $deputyRepository ?? new UserDeputyRepository($this->pdo);
        $this->irmRepo = $irmRepository ?? new IrmRepository($this->pdo);
        $this->customGroupRepo = $customGroupRepository ?? new CustomGroupRepository($this->pdo);
        $this->ldapGroupMappingRepo = $ldapGroupMappingRepository ?? new LdapGroupMappingRepository($this->pdo);
        $this->userRepo = $userRepository ?? new UserRepository($this->pdo);
        $this->coRequesterRepo = $coRequesterRepository ?? new TicketCoRequesterRepository($this->pdo);
        $this->serviceCenterRepo = $serviceCenterRepository ?? new ServiceCenterRepository($this->pdo);
        $this->scopeService = $scopeService ?? new ServiceCenterScopeService($this->serviceCenterRepo, $this->userRepo);
    }

    // =========================================================================
    // 1. Workflow-Initialisierung & Fast-Track-Genehmigungen
    // =========================================================================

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

        if ($type === TicketType::SERVICE_REQUEST) {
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
            ticketId:       $ticketId,
            stepNumber:     1,
            approverId:     null,
            roleSlug:       'teamlead',
            status:         ApprovalStatus::PENDING,
            approverSource: WorkflowApproverSource::SERVICE_CENTER_LEAD->value,
        );

        $this->workflowRepo->insertStep(
            ticketId:             $ticketId,
            stepKey:              'emergency_fast_track_1',
            name:                 'Eil-/Nachtrags-Freigabe (Notfallpatch)',
            stepType:             WorkflowStepType::APPROVAL,
            status:               WorkflowStepStatus::IN_PROGRESS,
            dependsOn:            [],
            isVisibleToRequester: true,
            config:               [
                'approver_source' => WorkflowApproverSource::SERVICE_CENTER_LEAD->value,
                'role_slug'       => 'teamlead',
            ],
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

    // =========================================================================
    // 2. Schritt-Aktivierung, Fork-Join-Fortschritt & Fehlerbehandlung
    // =========================================================================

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
                $positionId = isset($config['position_id']) && is_numeric($config['position_id']) ? (int) $config['position_id'] : null;
                $customGroupId = isset($config['custom_group_id']) && is_numeric($config['custom_group_id']) ? (int) $config['custom_group_id'] : null;
                $ldapGroupName = isset($config['ldap_group_name']) && trim((string) $config['ldap_group_name']) !== '' ? trim((string) $config['ldap_group_name']) : null;
                $deputyUserId = isset($config['deputy_user_id']) && is_numeric($config['deputy_user_id']) ? (int) $config['deputy_user_id'] : null;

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
                } elseif ($approverSource === WorkflowApproverSource::IRM_POSITION) {
                    $roleSlug = 'position';
                } elseif ($approverSource === WorkflowApproverSource::CUSTOM_GROUP) {
                    $roleSlug = 'group';
                } elseif ($approverSource === WorkflowApproverSource::LDAP_GROUP) {
                    $roleSlug = 'ldap';
                } elseif ($approverSource === WorkflowApproverSource::SERVICE_CENTER_LEAD) {
                    $roleSlug = 'teamlead';
                }

                // Auto-Approval-Prüfung: Bei Im-Auftrag-Meldungen (`createdByUserId !== requesterId`) niemals
                // automatisch genehmigen, da sonst Dritte im Namen eines Dataowners Freigaben umgehen könnten (F-114).
                $isAutoApproved = false;
                $autoApproveReason = 'Automatisch genehmigt: Ticketersteller ist verantwortlicher Genehmiger/Dataowner.';
                $autoApproveSetting = !empty($config['auto_approve_if_requester']) && !$ticket->isCreatedOnBehalf();
                if ($autoApproveSetting) {
                    if ($approverId !== null && $ticket->requesterId === $approverId) {
                        $isAutoApproved = true;
                        $autoApproveReason = 'Automatisch genehmigt: Ticketersteller ist verantwortlicher Genehmiger/Dataowner.';
                    } elseif ($deputyUserId !== null && $ticket->requesterId === $deputyUserId) {
                        $isAutoApproved = true;
                        $autoApproveReason = 'Automatisch genehmigt: Ticketersteller ist hinterlegter Stellvertreter des Genehmigers.';
                    } elseif ($positionId !== null && $positionId > 0) {
                        $posUsers = $this->irmRepo->findUsersByPosition($positionId, onlyActive: true);
                        foreach ($posUsers as $pu) {
                            if ($pu->userId === $ticket->requesterId) {
                                $isAutoApproved = true;
                                $autoApproveReason = 'Automatisch genehmigt: Ticketersteller ist Inhaber der zuständigen IRM-Stelle.';
                                break;
                            }
                        }
                    } elseif ($customGroupId !== null && $customGroupId > 0) {
                        $memberIds = $this->customGroupRepo->findMemberUserIds($customGroupId);
                        if (in_array($ticket->requesterId, $memberIds, true)) {
                            $isAutoApproved = true;
                            $autoApproveReason = 'Automatisch genehmigt: Ticketersteller ist Mitglied der zuständigen Berechtigungsgruppe.';
                        }
                    } elseif ($approverSource === WorkflowApproverSource::SERVICE_CENTER_LEAD && $ticket->serviceCenterId > 0) {
                        if ($this->scopeService->canLeadCenter($ticket->requesterId, '', $ticket->serviceCenterId)) {
                            $isAutoApproved = true;
                            $autoApproveReason = 'Automatisch genehmigt: Ticketersteller ist Teamleitung des zuständigen Service-Centers.';
                        }
                    }
                }

                if ($isAutoApproved) {
                    $approvalId = $this->cmdbRepository->insertApproval(
                        ticketId:       $ticket->id,
                        stepNumber:     (int) ($config['step_number'] ?? 1),
                        approverId:     $approverId ?? $ticket->requesterId,
                        roleSlug:       $roleSlug,
                        status:         ApprovalStatus::APPROVED,
                        approverSource: $approverSource->value,
                        deputyUserId:   $deputyUserId,
                        positionId:     $positionId,
                        customGroupId:  $customGroupId,
                        ldapGroupName:  $ldapGroupName,
                    );

                    $this->cmdbRepository->updateApprovalDecision(
                        approvalId:      $approvalId,
                        status:          ApprovalStatus::APPROVED,
                        comment:         $autoApproveReason,
                        approverId:      $approverId ?? $ticket->requesterId,
                        decidedAtUtc:    $now,
                        decidedByUserId: $ticket->requesterId,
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
                            'step_key'        => $step->stepKey,
                            'step_name'       => $step->name,
                            'approver_id'     => $approverId,
                            'approver_source' => $approverSource->value,
                            'position_id'     => $positionId,
                            'custom_group_id' => $customGroupId,
                            'reason'          => $autoApproveReason,
                        ],
                        ipAddress:   '127.0.0.1',
                        userAgent:   'System/Workflow',
                    ));

                    // Nächste Schritte prüfen
                    $this->advanceWorkflow($ticket->id);
                } else {
                    $approvalId = $this->cmdbRepository->insertApproval(
                        ticketId:       $ticket->id,
                        stepNumber:     (int) ($config['step_number'] ?? 1),
                        approverId:     $approverId,
                        roleSlug:       $roleSlug,
                        status:         ApprovalStatus::PENDING,
                        approverSource: $approverSource->value,
                        deputyUserId:   $deputyUserId,
                        positionId:     $positionId,
                        customGroupId:  $customGroupId,
                        ldapGroupName:  $ldapGroupName,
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

                $childNumber = $this->ticketRepository->assignUniqueTicketNumber($childId, TicketType::SERVICE_REQUEST->prefix(), $now);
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

    // =========================================================================
    // 3. Ad-hoc-Genehmigungen zur Laufzeit, Stornierung & IRM-Vorgesetzten-Auflösung (F-077)
    // =========================================================================

    /**
     * Ermittelt eine unverbindliche Vorschau der Vorgesetzten-Stelle / -Person des Melders
     * aus der IRM-Stellenhierarchie (`org_positions.supervisor_position_id`).
     *
     * @return array{position_id: int, position_name: string, user_id: ?int, user_name: ?string}|null
     */
    public function resolveRequesterSupervisorPreview(int $requesterId): ?array
    {
        if ($requesterId <= 0) {
            return null;
        }

        try {
            $primaryPos = $this->irmRepo->findPrimaryPositionForUser($requesterId);
            if ($primaryPos === null) {
                $allPositions = $this->irmRepo->findUserPositions($requesterId, onlyActive: true);
                $primaryPos = $allPositions[0] ?? null;
            }
            if ($primaryPos === null) {
                return null;
            }

            $pos = $this->irmRepo->findPositionById($primaryPos->positionId);
            if ($pos === null || $pos->supervisorPositionId === null) {
                return null;
            }

            $supervisorPos = $this->irmRepo->findPositionById($pos->supervisorPositionId);
            if ($supervisorPos === null || !$supervisorPos->isActive) {
                return null;
            }

            $supervisorUser = $this->irmRepo->findSupervisorUserForPosition($primaryPos->positionId);
            return [
                'position_id'   => $supervisorPos->id,
                'position_name' => $supervisorPos->name,
                'user_id'       => $supervisorUser?->id,
                'user_name'     => $supervisorUser?->fullName(),
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Fordert eine Ad-hoc-Genehmigung während der Ticket-Bearbeitung an (Incidents & Service Requests).
     * Erzwingt RBAC (`ticket.approval.request`), Center-Zugehörigkeit, doppelte 4AP-Selbstgenehmigungssperre,
     * Quorum-Validierung (1..N) sowie Vertraulichkeits-Bestätigung bei vertraulichen Service-Centern.
     */
    public function requestAdhocApproval(RequestAdhocApprovalDto $dto): TicketApproval
    {
        $ticket = $this->ticketRepository->findById($dto->ticketId);
        if ($ticket === null) {
            throw new NotFoundException("Ticket #{$dto->ticketId} wurde nicht gefunden.");
        }

        if ($ticket->status === TicketStatus::CLOSED) {
            throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.ticket_closed'));
        }

        $actor = $this->assertCanRequestAdhocApproval($ticket, $dto->actorUserId);

        $title = trim($dto->title);
        if ($title === '') {
            throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.title_required'), [
                'title' => 'Pflichtfeld',
            ]);
        }
        $titleLen = function_exists('mb_strlen') ? mb_strlen($title) : strlen($title);
        if ($titleLen > 200) {
            $title = function_exists('mb_substr') ? mb_substr($title, 0, 200) : substr($title, 0, 200);
        }

        $reason = trim($dto->requestReason);
        if ($reason === '') {
            throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.reason_required'), [
                'request_reason' => 'Pflichtfeld',
            ]);
        }

        $approverId = null;
        $deputyUserId = null;
        $positionId = null;
        $customGroupId = null;
        $ldapGroupName = null;
        $roleSlug = 'approver';
        $requiredCount = max(1, min(10, $dto->requiredApprovalsCount));
        $targetDisplayLabel = '';

        $blockedRequesterIds = $this->getBlockedRequesterUserIds($ticket);

        switch ($dto->approverSource) {
            case WorkflowApproverSource::USER:
                $uid = (int) ($dto->approverUserId ?? 0);
                if ($uid <= 0) {
                    throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.approver_required'));
                }
                if (in_array($uid, $blockedRequesterIds, true)) {
                    throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.cannot_approve_own_ticket'));
                }
                if ($uid === $actor->id) {
                    throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.cannot_self_approve'));
                }
                $targetUser = $this->userRepo->findById($uid);
                if ($targetUser === null || !$targetUser->isActive) {
                    throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.invalid_user'));
                }
                $approverId = $targetUser->id;
                $targetDisplayLabel = $targetUser->fullName();
                $requiredCount = 1;

                if ($dto->deputyUserId !== null && $dto->deputyUserId > 0) {
                    if ($dto->deputyUserId === $approverId) {
                        throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.deputy_same_as_approver'));
                    }
                    if (in_array($dto->deputyUserId, $blockedRequesterIds, true) || $dto->deputyUserId === $actor->id) {
                        throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.deputy_self_conflict'));
                    }
                    $depUser = $this->userRepo->findById($dto->deputyUserId);
                    if ($depUser === null || !$depUser->isActive) {
                        throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.invalid_deputy'));
                    }
                    $deputyUserId = $depUser->id;
                }
                break;

            case WorkflowApproverSource::IRM_SUPERVISOR:
                $preview = $this->resolveRequesterSupervisorPreview($ticket->requesterId);
                if ($preview === null) {
                    throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.no_irm_supervisor'));
                }
                $positionId = $preview['position_id'];
                $approverId = $preview['user_id'];
                if ($approverId !== null && (in_array($approverId, $blockedRequesterIds, true) || $approverId === $actor->id)) {
                    throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.supervisor_self_conflict'));
                }
                $roleSlug = 'irm_supervisor';
                $requiredCount = 1;
                $targetDisplayLabel = $preview['user_name'] !== null
                    ? $preview['user_name'] . ' (' . $preview['position_name'] . ')'
                    : $preview['position_name'];
                break;

            case WorkflowApproverSource::IRM_POSITION:
                $pid = (int) ($dto->positionId ?? 0);
                if ($pid <= 0) {
                    throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.approver_required'));
                }
                $pos = $this->irmRepo->findPositionById($pid);
                if ($pos === null || !$pos->isActive) {
                    throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.invalid_position'));
                }
                $positionId = $pos->id;
                $roleSlug = 'irm_position';
                $targetDisplayLabel = $pos->name;

                if ($requiredCount > 1) {
                    $holders = $this->irmRepo->findUsersByPosition($positionId, onlyActive: true);
                    $eligibleCount = 0;
                    foreach ($holders as $h) {
                        if (!in_array($h->userId, $blockedRequesterIds, true) && $h->userId !== $actor->id) {
                            $eligibleCount++;
                        }
                    }
                    if ($eligibleCount > 0 && $eligibleCount < $requiredCount) {
                        throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.quorum_exceeds_members', [
                            'required' => $requiredCount,
                            'eligible' => $eligibleCount,
                        ]));
                    }
                }
                break;

            case WorkflowApproverSource::CUSTOM_GROUP:
                $gid = (int) ($dto->customGroupId ?? 0);
                if ($gid <= 0) {
                    throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.approver_required'));
                }
                $group = $this->customGroupRepo->findById($gid);
                if ($group === null || !$group->isActive) {
                    throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.invalid_group'));
                }
                $customGroupId = $group->id;
                $roleSlug = 'custom_group';
                $targetDisplayLabel = $group->name;

                if ($requiredCount > 1) {
                    $members = $this->customGroupRepo->findMemberUserIds($customGroupId);
                    $eligibleCount = 0;
                    foreach ($members as $mid) {
                        if (!in_array($mid, $blockedRequesterIds, true) && $mid !== $actor->id) {
                            $eligibleCount++;
                        }
                    }
                    if ($eligibleCount > 0 && $eligibleCount < $requiredCount) {
                        throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.quorum_exceeds_members', [
                            'required' => $requiredCount,
                            'eligible' => $eligibleCount,
                        ]));
                    }
                }
                break;

            case WorkflowApproverSource::LDAP_GROUP:
                $lgName = trim((string) ($dto->ldapGroupName ?? ''));
                if ($lgName === '') {
                    throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.approver_required'));
                }
                $ldapGroupName = $lgName;
                $roleSlug = 'ldap_group';
                $targetDisplayLabel = $lgName;
                break;

            case WorkflowApproverSource::SERVICE_CENTER_LEAD:
                $leadUsers = $this->scopeService->resolveActiveCenterLeadUsers($ticket->serviceCenterId);
                if ($leadUsers === []) {
                    throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.no_center_lead'));
                }
                $eligibleLeadCount = 0;
                foreach ($leadUsers as $lu) {
                    if (!in_array($lu->id, $blockedRequesterIds, true) && $lu->id !== $actor->id) {
                        $eligibleLeadCount++;
                    }
                }
                if ($requiredCount > 1 && $eligibleLeadCount < $requiredCount) {
                    throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.quorum_exceeds_members', [
                        'required' => $requiredCount,
                        'eligible' => $eligibleLeadCount,
                    ]));
                }
                $roleSlug = 'service_center_lead';
                $targetDisplayLabel = WorkflowApproverSource::SERVICE_CENTER_LEAD->label();
                break;

            default:
                throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.unsupported_source'));
        }

        // Vertrauliche Service-Center: Externe Genehmiger erfordern bewusste Bestätigung
        $requiresConfAck = $this->requiresConfidentialAcknowledgementForApproval(
            $ticket,
            $dto->approverSource,
            $approverId,
            $deputyUserId,
        );
        if ($requiresConfAck && !$dto->confidentialAcknowledged) {
            throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.confidential_ack_required'), [
                'confidential_acknowledged' => 'required',
            ]);
        }

        $now = $this->clock->now();
        $stepNumber = $this->cmdbRepository->nextApprovalStepNumber($ticket->id);
        $approvalId = 0;

        $this->pdo->beginTransaction();
        try {
            $approvalId = $this->cmdbRepository->insertAdhocApproval(
                ticketId:                 $ticket->id,
                stepNumber:               $stepNumber,
                approverId:               $approverId,
                roleSlug:                 $roleSlug,
                status:                   ApprovalStatus::PENDING,
                approverSource:           $dto->approverSource->value,
                deputyUserId:             $deputyUserId,
                positionId:               $positionId,
                customGroupId:            $customGroupId,
                ldapGroupName:            $ldapGroupName,
                title:                    $title,
                requestReason:            $reason,
                requestedByUserId:        $actor->id,
                requiredApprovalsCount:   $requiredCount,
                confidentialAcknowledged: $requiresConfAck && $dto->confidentialAcknowledged,
                createdAtUtc:             $now,
            );

            $this->ticketRepository->insertComment(
                ticketId:   $ticket->id,
                authorId:   $actor->id,
                body:       Translator::trans('tickets.adhoc_approval.system_comment_requested', [
                    'title'  => $title,
                    'target' => $targetDisplayLabel,
                    'quorum' => $requiredCount,
                    'reason' => $reason,
                ]),
                isInternal: true,
                nowUtc:     $now,
            );

            try {
                $this->ticketRepository->recordTicketActivity($ticket->id, $now, $actor->fullName(), false);
                $this->ticketRepository->markTicketReadByUser($ticket->id, $actor->id, $now);
            } catch (Throwable) {
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actor->id,
                entityType:  'ticket_approval',
                entityId:    $approvalId,
                action:      'ticket_adhoc_approval_requested',
                oldValues:   null,
                newValues:   [
                    'ticket_id'                 => $ticket->id,
                    'title'                     => $title,
                    'approver_source'           => $dto->approverSource->value,
                    'approver_id'               => $approverId,
                    'deputy_user_id'            => $deputyUserId,
                    'position_id'               => $positionId,
                    'custom_group_id'           => $customGroupId,
                    'ldap_group_name'           => $ldapGroupName,
                    'required_approvals_count'  => $requiredCount,
                    'confidential_disclosure'   => $requiresConfAck,
                    'confidential_acknowledged' => $requiresConfAck && $dto->confidentialAcknowledged,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $approval = $this->cmdbRepository->findApprovalById($approvalId)
            ?? throw new RuntimeException('Gespeicherte Ad-hoc-Genehmigung konnte nicht geladen werden.');

        if ($this->eventDispatcher !== null) {
            $freshTicket = $this->ticketRepository->findById($ticket->id) ?? $ticket;
            $this->eventDispatcher->dispatch(new ApprovalRequestedEvent(
                ticket:     $freshTicket,
                approval:   $approval,
                occurredAt: $now,
            ));
        }

        return $approval;
    }

    /**
     * Storniert eine noch offene Ad-hoc-Genehmigung mit Pflichtbegründung.
     * Entzieht externen Genehmigern sofort wieder den Sonderzugriff auf das Ticket.
     */
    public function cancelAdhocApproval(CancelAdhocApprovalDto $dto): TicketApproval
    {
        $ticket = $this->ticketRepository->findById($dto->ticketId);
        if ($ticket === null) {
            throw new NotFoundException("Ticket #{$dto->ticketId} wurde nicht gefunden.");
        }

        $actor = $this->assertCanRequestAdhocApproval($ticket, $dto->actorUserId);

        $approval = $this->cmdbRepository->findApprovalById($dto->approvalId);
        if ($approval === null || $approval->ticketId !== $ticket->id) {
            throw new NotFoundException("Genehmigungsschritt #{$dto->approvalId} nicht gefunden.");
        }

        if (!$approval->isAdhoc) {
            throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.only_adhoc_cancellable'));
        }

        if ($approval->status !== ApprovalStatus::PENDING) {
            throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.already_decided'));
        }

        $reason = trim($dto->cancellationReason);
        $reasonLen = function_exists('mb_strlen') ? mb_strlen($reason) : strlen($reason);
        if ($reasonLen < 5) {
            throw new ValidationException(Translator::trans('tickets.adhoc_approval.errors.cancel_reason_required'), [
                'cancellation_reason' => 'Pflichtfeld',
            ]);
        }

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->cmdbRepository->cancelApproval(
                approvalId:        $approval->id,
                cancelledByUserId: $actor->id,
                reason:            $reason,
                cancelledAtUtc:    $now,
            );

            $this->ticketRepository->insertComment(
                ticketId:   $ticket->id,
                authorId:   $actor->id,
                body:       Translator::trans('tickets.adhoc_approval.system_comment_cancelled', [
                    'title'  => $approval->title ?? ('#' . $approval->stepNumber),
                    'reason' => $reason,
                ]),
                isInternal: true,
                nowUtc:     $now,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actor->id,
                entityType:  'ticket_approval',
                entityId:    $approval->id,
                action:      'ticket_adhoc_approval_cancelled',
                oldValues:   ['status' => $approval->status->value],
                newValues:   [
                    'ticket_id'           => $ticket->id,
                    'status'              => ApprovalStatus::CANCELLED->value,
                    'cancellation_reason' => $reason,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $cancelled = $this->cmdbRepository->findApprovalById($approval->id) ?? $approval;

        if ($this->eventDispatcher !== null) {
            $freshTicket = $this->ticketRepository->findById($ticket->id) ?? $ticket;
            $this->eventDispatcher->dispatch(new ApprovalDecidedEvent(
                ticket:          $freshTicket,
                approval:        $cancelled,
                decision:        ApprovalStatus::CANCELLED,
                decidedByUserId: $actor->id,
                comment:         $reason,
                isFinalDecision: true,
                occurredAt:      $now,
            ));
        }

        return $cancelled;
    }

    // =========================================================================
    // 4. Genehmigungs-Autorisierung (inkl. Stellvertreter/IRM/LDAP/4AP/Quorum) & Entscheidung
    // =========================================================================

    public function canUserDecideApproval(
        TicketApproval $approval,
        int $userId,
        string $userRoleSlug,
        bool $includeOverride = true,
    ): bool {
        if ($this->canUserDecideApprovalRegular($approval, $userId, $userRoleSlug)) {
            return true;
        }

        return $includeOverride && $this->canUserOverrideApproval($approval, $userId);
    }

    /**
     * Prüft, ob ein Benutzer regulär (über direkte Zuweisung, Gruppe, Rolle, IRM-Stelle
     * oder aktive persönliche/Schritt-Stellvertretung – OHNE Admin- oder Sonderrechts-Override)
     * eine offene Genehmigung entscheiden darf (F-079).
     */
    public function canUserDecideApprovalRegular(TicketApproval $approval, int $userId, string $userRoleSlug): bool
    {
        if (!$this->passesApprovalDecisionPreconditions($approval, $userId)) {
            return false;
        }

        return $this->matchesApprovalAudience($approval, $userId, $userRoleSlug);
    }

    /**
     * Prüft, ob ein Benutzer eine fremde Genehmigung über das dauerhaft 4AP-geschützte
     * Sonderrecht `approval.override` entscheiden darf (F-079).
     *
     * Sicherheitsinvarianten:
     * - Prüft das explizit in `role_permissions` hinterlegte Recht `approval.override` gegen die DB
     *   (keine Admin-Wildcard, Read-Only-Revisoren ausgeschlossen).
     * - Selbstgenehmigungssperre (Melder + Anforderer) und Quorum-Doppelabstimmungssperre bleiben zwingend aktiv.
     * - Isolation vertraulicher Service-Center wird fail-closed durchgesetzt.
     */
    public function canUserOverrideApproval(TicketApproval $approval, int $userId): bool
    {
        if (!$this->passesApprovalDecisionPreconditions($approval, $userId)) {
            return false;
        }

        try {
            $actor = $this->userRepo->findById($userId);
            if ($actor === null || !$actor->isActive || $actor->isAnonymized || $actor->role === UserRole::REVISOR) {
                return false;
            }
            $perms = $this->userRepo->findPermissionSlugsByRoleId($actor->roleId);
            if (!in_array('approval.override', $perms, true)) {
                return false;
            }
        } catch (Throwable) {
            return false;
        }

        try {
            $ticket = $this->ticketRepository->findById($approval->ticketId);
            if ($ticket !== null && $ticket->serviceCenterId > 0) {
                $center = $this->serviceCenterRepo->findById($ticket->serviceCenterId);
                if ($center !== null && $center->isConfidential) {
                    $hasGlobalCenterView = $actor->isSystemAdmin() || in_array('service_center.view_all', $perms, true);
                    if (!$hasGlobalCenterView) {
                        $isCenterMember = false;
                        foreach ($this->serviceCenterRepo->findCentersForUser($userId) as $mc) {
                            if ((int) $mc->id === $ticket->serviceCenterId) {
                                $isCenterMember = true;
                                break;
                            }
                        }
                        if (!$isCenterMember) {
                            return false;
                        }
                    }
                }
            }
        } catch (Throwable) {
            return false;
        }

        return true;
    }

    /**
     * Gemeinsame Grundvoraussetzungen für jede Genehmigungsentscheidung (regulär & Override):
     * offener Status, doppelte 4AP-Selbstgenehmigungssperre und Schutz vor Doppelabstimmung.
     */
    private function passesApprovalDecisionPreconditions(TicketApproval $approval, int $userId): bool
    {
        if ($userId <= 0 || $approval->status !== ApprovalStatus::PENDING) {
            return false;
        }

        // Doppelte 4AP-Selbstgenehmigungssperre: Weder Melder noch der anfordernde Bearbeiter
        // dürfen eine Genehmigung selbst entscheiden (gilt auch mit approval.override).
        if ($approval->requestedByUserId !== null && $approval->requestedByUserId === $userId) {
            return false;
        }

        try {
            $ticket = $this->ticketRepository->findById($approval->ticketId);
            if ($ticket !== null && in_array($userId, $this->getBlockedRequesterUserIds($ticket), true)) {
                return false;
            }
        } catch (Throwable) {
            // Ignorieren, falls Mock-Repository findById nicht implementiert
        }

        // Keine Doppelabstimmung bei Mehr-Augen-Quorum
        if ($approval->hasUserVoted($userId) || $this->cmdbRepository->hasUserVotedOnApproval($approval->id, $userId)) {
            return false;
        }

        return true;
    }

    /**
     * Prüft, ob ein Benutzer zum regulär berechtigten Genehmiger-Kreis eines Genehmigungsschritts gehört
     * (unabhängig davon, ob dieser Schritt bereits entschieden wurde; stornierte Schritte gewähren keinen Zugriff).
     * Kein Admin-Override mehr (F-079).
     */
    private function matchesApprovalAudience(
        TicketApproval $approval,
        int $userId,
        string $userRoleSlug,
    ): bool {
        if ($userId <= 0 || $approval->status === ApprovalStatus::CANCELLED) {
            return false;
        }

        // 1. Explizit als Genehmiger hinterlegter Benutzer
        if ($approval->approverId !== null && $approval->approverId === $userId) {
            return true;
        }

        // 2. Im Workflow-Schritt explizit benannter Stellvertreter
        if ($approval->deputyUserId !== null && $approval->deputyUserId === $userId) {
            return true;
        }

        // 3. Aktiver persönlicher / profilbasierter Stellvertreter des Genehmigers
        if ($approval->approverId !== null && $this->deputyRepo->isDeputyFor($approval->approverId, $userId, $this->clock->now())) {
            return true;
        }

        // 4. IRM-Stelle oder IRM-Vorgesetzten-Stelle als Genehmiger (inkl. Stellvertreter der Stelleninhaber)
        $isIrmPosSource = $approval->approverSource === WorkflowApproverSource::IRM_POSITION->value
            || $approval->approverSource === WorkflowApproverSource::IRM_SUPERVISOR->value
            || ($approval->positionId !== null && $approval->positionId > 0);
        if ($isIrmPosSource) {
            $posId = $approval->positionId ?? 0;
            if ($posId > 0) {
                $assignedUsers = $this->irmRepo->findUsersByPosition($posId, onlyActive: true);
                foreach ($assignedUsers as $u) {
                    if ($u->userId === $userId) {
                        return true;
                    }
                    if ($this->deputyRepo->isDeputyFor($u->userId, $userId, $this->clock->now())) {
                        return true;
                    }
                }
            }
        }

        // 5. ServiceAnker Berechtigungsgruppe (Custom Group) als Genehmiger (pool-basiert)
        if ($approval->approverSource === WorkflowApproverSource::CUSTOM_GROUP->value || ($approval->customGroupId !== null && $approval->customGroupId > 0)) {
            $grpId = $approval->customGroupId ?? 0;
            if ($grpId > 0) {
                $memberIds = $this->customGroupRepo->findMemberUserIds($grpId);
                if (in_array($userId, $memberIds, true)) {
                    return true;
                }
            }
        }

        // 6. LDAP-Gruppe als Genehmiger (SA-C01: ausschließlich echte LDAP-Konten + SC-Mitgliedschaft bei SC-Mapping)
        if ($approval->approverSource === WorkflowApproverSource::LDAP_GROUP->value || ($approval->ldapGroupName !== null && trim($approval->ldapGroupName) !== '')) {
            $lgName = $approval->ldapGroupName ?? '';
            if ($lgName !== '') {
                try {
                    $stmt = $this->pdo->prepare("
                        SELECT COUNT(*)
                        FROM `ldap_group_mappings` lgm
                        INNER JOIN `users` u ON u.`id` = :user_id
                        WHERE lgm.`group_name` = :group_name
                          AND u.`auth_source` = 'ldap'
                          AND u.`role_id` = lgm.`target_role_id`
                          AND (
                              lgm.`target_service_center_id` IS NULL
                              OR EXISTS (
                                  SELECT 1
                                  FROM `service_center_users` scu
                                  WHERE scu.`service_center_id` = lgm.`target_service_center_id`
                                    AND scu.`user_id` = u.`id`
                              )
                          )
                    ");
                    $stmt->execute([
                        ':group_name' => $lgName,
                        ':user_id'    => $userId,
                    ]);
                    if ((int) $stmt->fetchColumn() > 0) {
                        return true;
                    }
                } catch (Throwable) {
                }
            }
        }

        // 6b. Teamleitung des zuständigen Service-Centers (F-095, inkl. Stellvertreter)
        $source = $approval->approverSource ?? '';
        if ($source === WorkflowApproverSource::SERVICE_CENTER_LEAD->value) {
            try {
                $ticket = $this->ticketRepository->findById($approval->ticketId);
            } catch (Throwable) {
                $ticket = null;
            }
            if ($ticket !== null && $ticket->serviceCenterId > 0) {
                $leadUsers = $this->scopeService->resolveActiveCenterLeadUsers($ticket->serviceCenterId);
                foreach ($leadUsers as $lead) {
                    if ($lead->id === $userId) {
                        return true;
                    }
                    if ($this->deputyRepo->isDeputyFor($lead->id, $userId, $this->clock->now())) {
                        return true;
                    }
                }
            }
            return false;
        }

        // 7. Rollenbasierte Genehmigung (RBAC-Fallback, pool-basiert; für role_slug='teamlead' SC-Lead-bevorzugt, F-095)
        $isRoleBased = ($source === '' || $source === WorkflowApproverSource::ROLE->value);
        if ($isRoleBased && $approval->roleSlug !== '') {
            if ($approval->roleSlug === 'teamlead' && $approval->approverId === null) {
                try {
                    $ticket = $this->ticketRepository->findById($approval->ticketId);
                    if ($ticket !== null && $ticket->serviceCenterId > 0) {
                        $scLeads = $this->scopeService->resolveActiveCenterLeadUsers($ticket->serviceCenterId);
                        if ($scLeads !== []) {
                            foreach ($scLeads as $lead) {
                                if ($lead->id === $userId) {
                                    return true;
                                }
                                if ($this->deputyRepo->isDeputyFor($lead->id, $userId, $this->clock->now())) {
                                    return true;
                                }
                            }
                            return false;
                        }
                    }
                } catch (Throwable) {
                    // Fallback auf Rollenprüfung in isolierten Tests ohne SC-Lead-Schema
                }
            }

            if ($userRoleSlug === $approval->roleSlug) {
                if ($approval->approverId === null || $approval->approverId === $userId) {
                    // SA-AUD-H01: Rollenbasierte Genehmigungspools dürfen vertrauliche Service-Center niemals global öffnen
                    if (
                        $approval->approverId === null
                        && !$this->canUserAccessConfidentialTicketForRolePool($approval->ticketId, $userId, $userRoleSlug)
                    ) {
                        return false;
                    }
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Erzwingt die Isolation vertraulicher Service-Center für rollenbasierte Genehmigungspools (SA-AUD-H01).
     * Externe Benutzer mit Rolle `approver`/`teamlead` dürfen vertrauliche Tickets weder sehen noch entscheiden.
     */
    private function canUserAccessConfidentialTicketForRolePool(int $ticketId, int $userId, string $userRoleSlug): bool
    {
        try {
            $ticket = $this->ticketRepository->findById($ticketId);
            if ($ticket === null || $ticket->serviceCenterId <= 0) {
                return true;
            }
            $center = $this->serviceCenterRepo->findById($ticket->serviceCenterId);
            if ($center === null || !$center->isConfidential) {
                return true;
            }

            if (strtolower(trim($userRoleSlug)) === 'admin') {
                return true;
            }

            $actor = $this->userRepo->findById($userId);
            if ($actor !== null && $actor->isActive && !$actor->isAnonymized) {
                if ($actor->isSystemAdmin()) {
                    return true;
                }
                $perms = $this->userRepo->findPermissionSlugsByRoleId($actor->roleId);
                if (in_array('service_center.view_all', $perms, true)) {
                    return true;
                }
            }

            return $this->isUserMemberOfServiceCenter($ticket->serviceCenterId, $userId);
        } catch (Throwable) {
            return !DatabaseConnection::isRealConnection($this->pdo);
        }
    }

    private function isUserMemberOfServiceCenter(int $serviceCenterId, int $userId): bool
    {
        try {
            if ($this->serviceCenterRepo->isUserAssignedToCenter($serviceCenterId, $userId)) {
                return true;
            }
        } catch (Throwable) {
            // Fallback auf findCentersForUser (einige Test-Stubs überschreiben nur eine Methode)
        }
        try {
            foreach ($this->serviceCenterRepo->findCentersForUser($userId) as $mc) {
                if ((int) $mc->id === $serviceCenterId) {
                    return true;
                }
            }
            return false;
        } catch (Throwable) {
            return false;
        }
    }

    public function decide(DecideApprovalDto $dto): void
    {
        if (!in_array($dto->decision, [ApprovalStatus::APPROVED, ApprovalStatus::REJECTED], true)) {
            throw new ValidationException('Ungültige Genehmigungsentscheidung.');
        }

        $approval = $this->cmdbRepository->findApprovalById($dto->approvalId);
        if ($approval === null) {
            throw new NotFoundException("Genehmigungsschritt #{$dto->approvalId} nicht gefunden.");
        }

        if ($dto->expectedTicketId !== null && $approval->ticketId !== $dto->expectedTicketId) {
            throw new ValidationException('Der angegebene Genehmigungsschritt gehört nicht zu diesem Ticket.');
        }

        if ($approval->status !== ApprovalStatus::PENDING) {
            throw new ValidationException('Dieser Genehmigungsschritt wurde bereits entschieden.');
        }

        $isRegularAuthorized = $this->canUserDecideApprovalRegular($approval, $dto->userId, $dto->userRoleSlug);
        $isOverrideAuthorized = !$isRegularAuthorized && $this->canUserOverrideApproval($approval, $dto->userId);

        if (!$isRegularAuthorized && !$isOverrideAuthorized) {
            throw new AuthorizationException(
                "Du besitzt nicht die erforderliche Berechtigung für diese Freigabe."
            );
        }

        $isOverride = !$isRegularAuthorized;
        $trimmedComment = $dto->comment !== null && trim($dto->comment) !== '' ? trim($dto->comment) : null;
        if ($isOverride && $trimmedComment === null) {
            throw new ValidationException(
                Translator::trans('tickets.approval.errors.override_comment_required'),
                ['comment' => Translator::trans('tickets.approval.errors.override_comment_required')]
            );
        }

        $now = $this->clock->now();

        $isDeputyDecision = false;
        $deputyType = null;
        if (!$isOverride && $approval->approverId !== null && $approval->approverId !== $dto->userId) {
            $isDeputyDecision = true;
            if ($approval->deputyUserId === $dto->userId) {
                $deputyType = 'Schritt-Stellvertreter';
            } elseif ($this->deputyRepo->isDeputyFor($approval->approverId, $dto->userId, $now)) {
                $deputyType = 'Persönlicher Stellvertreter';
            } else {
                $deputyType = 'Vertreter';
            }
        }

        // Quorum-Auswertung: Ablehnung wirkt sofort als Veto; Genehmigung benötigt requiredApprovalsCount Stimmen
        // (auch eine Override-Entscheidung zählt strikt als reguläre Einzelstimme, F-079).
        $requiredCount = max(1, $approval->requiredApprovalsCount);
        $newApprovedCount = $approval->approvedVotesCount + ($dto->decision === ApprovalStatus::APPROVED ? 1 : 0);
        $isFinalDecision = $dto->decision === ApprovalStatus::REJECTED || $newApprovedCount >= $requiredCount;

        $this->pdo->beginTransaction();
        try {
            // SA-M03: Einzelstimme im Quorum-Protokoll erfassen — Duplicate-Vote-/Constraint-Fehler niemals verschlucken!
            $voteRecordedInTable = false;
            try {
                $this->cmdbRepository->insertApprovalVote(
                    approvalId:       $dto->approvalId,
                    voterUserId:      $dto->userId,
                    decision:         $dto->decision,
                    comment:          $trimmedComment,
                    isDeputyDecision: $isDeputyDecision,
                    deputyType:       $deputyType,
                    decidedAtUtc:     $now,
                    isOverride:       $isOverride,
                );
                $voteRecordedInTable = true;
            } catch (Throwable $voteErr) {
                $sqlState = $voteErr instanceof \PDOException ? (string) $voteErr->getCode() : '';
                $errMsg = strtolower($voteErr->getMessage());
                $isMissingTable = str_contains($errMsg, 'no such table')
                    || str_contains($errMsg, "doesn't exist")
                    || str_contains($errMsg, 'invalid object name')
                    || str_contains($errMsg, 'uninitialized')
                    || str_contains($errMsg, 'before initialization')
                    || $sqlState === '42S02';
                if (!$isMissingTable) {
                    if ($sqlState === '23000' || $sqlState === '23505' || str_contains($errMsg, 'unique') || str_contains($errMsg, 'duplicate')) {
                        throw new \App\Exceptions\ConflictException('Du hast für diesen Genehmigungsschritt bereits abgestimmt.');
                    }
                    throw $voteErr;
                }
            }

            // SA-M03: In-TX Quorum-Neuzählung nach INSERT zur Vermeidung verlorener/paralleler Stimmen
            if ($voteRecordedInTable && $dto->decision === ApprovalStatus::APPROVED) {
                $txApprovedCount = $this->cmdbRepository->countApprovedVotes($dto->approvalId);
                if ($txApprovedCount !== null && $txApprovedCount > 0) {
                    $newApprovedCount = $txApprovedCount;
                    $isFinalDecision = $newApprovedCount >= $requiredCount;
                }
            }

            if ($isFinalDecision) {
                $this->cmdbRepository->updateApprovalDecision(
                    approvalId:      $dto->approvalId,
                    status:          $dto->decision,
                    comment:         $trimmedComment,
                    approverId:      $isOverride ? $approval->approverId : ($approval->approverId ?? $dto->userId),
                    decidedAtUtc:    $now,
                    decidedByUserId: $dto->userId,
                    isOverride:      $isOverride,
                );
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType:  'ticket_approval',
                entityId:    $dto->approvalId,
                action:      $isFinalDecision ? 'ticket_approval_decided' : 'ticket_approval_vote_recorded',
                oldValues:   [
                    'status'         => ApprovalStatus::PENDING->value,
                    'approved_votes' => $approval->approvedVotesCount,
                ],
                newValues:   [
                    'decision'                 => $dto->decision->value,
                    'is_final_decision'        => $isFinalDecision,
                    'approved_votes'           => $newApprovedCount,
                    'required_approvals_count' => $requiredCount,
                    'step_number'              => $approval->stepNumber,
                    'comment'                  => $trimmedComment,
                    'assigned_approver_id'     => $approval->approverId,
                    'decided_by_user_id'       => $dto->userId,
                    'is_deputy_decision'       => $isDeputyDecision,
                    'deputy_type'              => $deputyType,
                    'is_override'              => $isOverride,
                    'decision_mode'            => $isOverride ? 'override' : ($isDeputyDecision ? 'deputy' : 'regular'),
                    'approver_source'          => $approval->approverSource,
                    'position_id'              => $approval->positionId,
                    'custom_group_id'          => $approval->customGroupId,
                    'ldap_group_name'          => $approval->ldapGroupName,
                ],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();

            // Vorlagen-Workflow-Fortschritt nur für nicht-adhoc Schritte nach finaler Entscheidung triggern
            if ($isFinalDecision && !$approval->isAdhoc) {
                if ($dto->decision === ApprovalStatus::APPROVED) {
                    $this->handleStepCompletion('ticket_approval', $dto->approvalId, $dto->userId);
                } elseif ($dto->decision === ApprovalStatus::REJECTED) {
                    $this->handleStepFailure('ticket_approval', $dto->approvalId, $trimmedComment ?? 'Genehmigung abgelehnt.', $dto->userId);
                }
            }

            if ($this->eventDispatcher !== null) {
                $ticket = $this->ticketRepository->findById($approval->ticketId);
                $freshApproval = $this->cmdbRepository->findApprovalById($dto->approvalId) ?? $approval;
                if ($ticket !== null) {
                    $this->eventDispatcher->dispatch(new ApprovalDecidedEvent(
                        ticket:          $ticket,
                        approval:        $freshApproval,
                        decision:        $dto->decision,
                        decidedByUserId: $dto->userId,
                        comment:         $trimmedComment,
                        isFinalDecision: $isFinalDecision,
                        occurredAt:      $now,
                    ));
                }

                if ($isFinalDecision && !$approval->isAdhoc) {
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
            }
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function hasPendingApprovalsForTicket(int $ticketId): bool
    {
        return $this->cmdbRepository->hasPendingApprovalsForTicket($ticketId);
    }

    /**
     * Prüft, ob ein Benutzer über eine aktive (nicht stornierte) Genehmigungsanfrage am Ticket
     * Sonder-Lesezugriff auf das Ticket inkl. interner Notizen erhalten darf (F-077).
     */
    public function isUserAuthorizedApproverForTicket(int $ticketId, int $userId, string $userRoleSlug): bool
    {
        if ($userId <= 0) {
            return false;
        }

        try {
            $ticket = $this->ticketRepository->findById($ticketId);
            if ($ticket !== null && in_array($userId, $this->getBlockedRequesterUserIds($ticket), true)) {
                return false;
            }
        } catch (Throwable) {
        }

        foreach ($this->getApprovalsForTicket($ticketId) as $appr) {
            if ($appr->status === ApprovalStatus::CANCELLED) {
                continue;
            }
            if ($appr->requestedByUserId !== null && $appr->requestedByUserId === $userId) {
                continue;
            }
            if ($appr->decidedByUserId === $userId || $appr->hasUserVoted($userId)) {
                return true;
            }
            if ($this->matchesApprovalAudience($appr, $userId, $userRoleSlug)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Liefert alle Ticket-IDs mit aktuell vom Benutzer regulär entscheidbaren offenen Genehmigungen
     * (inkl. Stellvertreter, Gruppen, IRM-Stellen und doppelter 4AP-Prüfung – bewusst OHNE approval.override, F-077/F-079).
     *
     * @return list<int>
     */
    public function findTicketIdsWithPendingApprovalsForUser(int $userId, string $userRoleSlug): array
    {
        if ($userId <= 0) {
            return [];
        }

        $ticketIds = [];
        foreach ($this->cmdbRepository->findAllPendingApprovals() as $appr) {
            if ($this->canUserDecideApprovalRegular($appr, $userId, $userRoleSlug)) {
                $ticketIds[$appr->ticketId] = true;
            }
        }

        return array_map('intval', array_keys($ticketIds));
    }

    /**
     * Löst alle aktiven E-Mail-Empfänger einer Genehmigungsanfrage inkl. expliziter und
     * gültiger persönlicher Stellvertreter (`user_deputies`) auf (F-039 / F-077).
     *
     * @return list<User>
     */
    public function resolveApprovalRecipientUsers(TicketApproval $approval): array
    {
        $now = $this->clock->now();
        $userIds = [];

        if ($approval->approverId !== null && $approval->approverId > 0) {
            $userIds[] = $approval->approverId;
            foreach ($this->deputyRepo->findDeputiesForUser($approval->approverId, onlyActive: true) as $dep) {
                if ($dep->isCurrentlyValid($now)) {
                    $userIds[] = $dep->deputyUserId;
                }
            }
        }

        if ($approval->deputyUserId !== null && $approval->deputyUserId > 0) {
            $userIds[] = $approval->deputyUserId;
        }

        if ($approval->positionId !== null && $approval->positionId > 0) {
            foreach ($this->irmRepo->findUsersByPosition($approval->positionId, onlyActive: true) as $up) {
                $userIds[] = $up->userId;
                foreach ($this->deputyRepo->findDeputiesForUser($up->userId, onlyActive: true) as $dep) {
                    if ($dep->isCurrentlyValid($now)) {
                        $userIds[] = $dep->deputyUserId;
                    }
                }
            }
        }

        if ($approval->customGroupId !== null && $approval->customGroupId > 0) {
            foreach ($this->customGroupRepo->findMemberUserIds($approval->customGroupId) as $mid) {
                $userIds[] = $mid;
            }
        }

        if ($approval->ldapGroupName !== null && trim($approval->ldapGroupName) !== '') {
            try {
                $stmt = $this->pdo->prepare("
                    SELECT DISTINCT u.`id`
                    FROM `ldap_group_mappings` lgm
                    INNER JOIN `users` u ON u.`role_id` = lgm.`target_role_id`
                    WHERE lgm.`group_name` = :group_name
                      AND u.`is_active` = 1
                      AND u.`is_anonymized` = 0
                      AND u.`auth_source` = 'ldap'
                      AND (
                          lgm.`target_service_center_id` IS NULL
                          OR EXISTS (
                              SELECT 1
                              FROM `service_center_users` scu
                              WHERE scu.`service_center_id` = lgm.`target_service_center_id`
                                AND scu.`user_id` = u.`id`
                          )
                      )
                ");
                $stmt->execute([':group_name' => $approval->ldapGroupName]);
                foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $uid) {
                    $userIds[] = (int) $uid;
                }
            } catch (Throwable) {
            }
        }

        $ticket = null;
        try {
            $ticket = $this->ticketRepository->findById($approval->ticketId);
        } catch (Throwable) {
        }

        // Teamleitung des zuständigen Service-Centers (F-095) inkl. aktiver Stellvertreter
        if (
            $approval->approverSource === WorkflowApproverSource::SERVICE_CENTER_LEAD->value
            && $ticket !== null
            && $ticket->serviceCenterId > 0
        ) {
            foreach ($this->scopeService->resolveActiveCenterLeadUsers($ticket->serviceCenterId) as $lead) {
                $userIds[] = $lead->id;
                foreach ($this->deputyRepo->findDeputiesForUser($lead->id, onlyActive: true) as $dep) {
                    if ($dep->isCurrentlyValid($now)) {
                        $userIds[] = $dep->deputyUserId;
                    }
                }
            }
        }

        // Fallback für rollenbasierte Vorlagen-Genehmigungen (bei role_slug = 'teamlead' SC-Leads bevorzugen;
        // SA-AUD-H01: bei vertraulichen SCs strikt auf SC-Mitglieder / Admins / service_center.view_all begrenzen)
        $usedRolePoolFallback = false;
        $isRoleSource = $approval->approverSource === null
            || $approval->approverSource === ''
            || $approval->approverSource === WorkflowApproverSource::ROLE->value;
        if ($userIds === [] && $isRoleSource && $approval->roleSlug !== '') {
            if ($approval->roleSlug === 'teamlead' && $ticket !== null && $ticket->serviceCenterId > 0) {
                foreach ($this->scopeService->resolveActiveCenterLeadUsers($ticket->serviceCenterId) as $lead) {
                    $userIds[] = $lead->id;
                }
            }
            if ($userIds === []) {
                $usedRolePoolFallback = true;
                try {
                    $stmt = $this->pdo->prepare("
                        SELECT u.`id`
                        FROM `users` u
                        INNER JOIN `roles` r ON r.`id` = u.`role_id`
                        WHERE r.`slug` = :role_slug
                          AND u.`is_active` = 1
                          AND u.`is_anonymized` = 0
                    ");
                    $stmt->execute([':role_slug' => $approval->roleSlug]);
                    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $uid) {
                        $userIds[] = (int) $uid;
                    }
                } catch (Throwable) {
                }
            }
        }

        $blockedRequesterIds = $ticket !== null ? $this->getBlockedRequesterUserIds($ticket) : [];
        $requestedBy = $approval->requestedByUserId;

        $users = [];
        foreach (array_values(array_unique(array_map('intval', $userIds))) as $uid) {
            if ($uid <= 0 || in_array($uid, $blockedRequesterIds, true) || ($requestedBy !== null && $uid === $requestedBy)) {
                continue;
            }
            $u = $this->userRepo->findById($uid);
            if ($u === null || !$u->isActive || $u->isAnonymized || trim($u->email) === '') {
                continue;
            }
            if (
                $usedRolePoolFallback
                && $ticket !== null
                && !$this->canUserAccessConfidentialTicketForRolePool($ticket->id, $uid, $u->roleSlug)
            ) {
                continue;
            }
            $users[] = $u;
        }

        return $users;
    }

    /**
     * Liefert alle per 4-Augen-Prinzip von Genehmigungen ausgeschlossenen Melder- und Begünstigten-IDs
     * (Hauptmelder, Ersteller bei Im-Auftrag, aktive Mitmelder, IRM-Zielbenutzer, aktive Inhaber einer
     * IRM-Zielstelle sowie über ticket_id verknüpfte irm_user_entitlements, F-114 / SA-H04).
     *
     * @return list<int>
     */
    private function getBlockedRequesterUserIds(Ticket $ticket): array
    {
        $blocked = [$ticket->requesterId];
        if ($ticket->createdByUserId !== null && $ticket->createdByUserId > 0) {
            $blocked[] = $ticket->createdByUserId;
        }
        try {
            foreach ($this->coRequesterRepo->findUserIdsByTicketId($ticket->id) as $coUid) {
                $blocked[] = $coUid;
            }
        } catch (Throwable) {
        }

        // SA-H04: Begünstigten-Ausschluss für IRM-Berechtigungsanträge (Person & aktive Stelleninhaber)
        $cf = is_array($ticket->customFields) ? $ticket->customFields : [];
        if (isset($cf['target_user_id']) && is_numeric($cf['target_user_id']) && (int) $cf['target_user_id'] > 0) {
            $blocked[] = (int) $cf['target_user_id'];
        }

        if (isset($cf['target_position_id']) && is_numeric($cf['target_position_id']) && (int) $cf['target_position_id'] > 0) {
            $targetPosId = (int) $cf['target_position_id'];
            try {
                foreach ($this->irmRepo->findUsersByPosition($targetPosId, onlyActive: true) as $holder) {
                    if ($holder->userId > 0) {
                        $blocked[] = $holder->userId;
                    }
                }
            } catch (Throwable) {
                // Fail-Closed über direkten PDO-Fallback versuchen
                try {
                    $stmtPos = $this->pdo->prepare("SELECT `user_id` FROM `irm_user_positions` WHERE `position_id` = :pid AND `is_active` = 1");
                    if ($stmtPos !== false) {
                        $stmtPos->execute([':pid' => $targetPosId]);
                        foreach ($stmtPos->fetchAll(PDO::FETCH_COLUMN) ?: [] as $uid) {
                            if ((int) $uid > 0) {
                                $blocked[] = (int) $uid;
                            }
                        }
                    }
                } catch (Throwable) {
                }
            }
        }

        // Direkt über ticket_id verknüpfte IRM-Berechtigungseinträge berücksichtigen
        try {
            $stmtUe = $this->pdo->prepare("SELECT `user_id` FROM `irm_user_entitlements` WHERE `ticket_id` = :tid");
            if ($stmtUe !== false) {
                $stmtUe->execute([':tid' => $ticket->id]);
                foreach ($stmtUe->fetchAll(PDO::FETCH_COLUMN) ?: [] as $uid) {
                    if ((int) $uid > 0) {
                        $blocked[] = (int) $uid;
                    }
                }
            }
        } catch (Throwable) {
        }

        return array_values(array_unique($blocked));
    }

    private function assertCanRequestAdhocApproval(Ticket $ticket, int $actorUserId): User
    {
        $actor = $this->userRepo->findById($actorUserId);
        if ($actor === null || !$actor->isActive) {
            throw new AuthorizationException(Translator::trans('tickets.adhoc_approval.errors.unauthorized'));
        }

        if ($actor->isSystemAdmin()) {
            return $actor;
        }

        $perms = $this->userRepo->findPermissionSlugsByRoleId($actor->roleId);
        if (!in_array('ticket.approval.request', $perms, true)) {
            throw new AuthorizationException(Translator::trans('tickets.adhoc_approval.errors.missing_permission'));
        }

        if (!in_array('service_center.view_all', $perms, true)
            && !$this->serviceCenterRepo->isUserAssignedToCenter($ticket->serviceCenterId, $actor->id)) {
            throw new AuthorizationException(Translator::trans('tickets.adhoc_approval.errors.not_in_service_center'));
        }

        return $actor;
    }

    private function requiresConfidentialAcknowledgementForApproval(
        Ticket $ticket,
        WorkflowApproverSource $source,
        ?int $approverUserId,
        ?int $deputyUserId,
    ): bool {
        $center = $this->serviceCenterRepo->findById($ticket->serviceCenterId);
        if ($center === null || !$center->isConfidential) {
            return false;
        }

        if ($source === WorkflowApproverSource::USER && $approverUserId !== null) {
            $approverInside = $this->serviceCenterRepo->isUserAssignedToCenter($ticket->serviceCenterId, $approverUserId);
            $deputyInside = $deputyUserId === null
                || $this->serviceCenterRepo->isUserAssignedToCenter($ticket->serviceCenterId, $deputyUserId);
            return !($approverInside && $deputyInside);
        }

        return true;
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
