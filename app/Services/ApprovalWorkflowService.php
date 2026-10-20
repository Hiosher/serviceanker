<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\DecideApprovalDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ApprovalStatus;
use App\Enums\TicketType;
use App\Enums\WorkflowApproverSource;
use App\Enums\WorkflowConditionOperator;
use App\Events\ApprovalRequestedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ServiceCatalogItem;
use App\Models\TicketApproval;
use App\Repositories\CmdbRepository;
use App\Repositories\TicketRepository;
use PDO;
use Throwable;

final readonly class ApprovalWorkflowService
{
    public function __construct(
        private PDO $pdo,
        private CmdbRepository $cmdbRepository,
        private TicketRepository $ticketRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private ?EventDispatcher $eventDispatcher = null,
    ) {}

    /**
     * Erstellt die erforderlichen Genehmigungsschritte für ein Ticket.
     * Unterstützt mehrstufige Genehmigungsketten, Bedingungen, Dataowner-Auflösung
     * und transparente Auto-Approvals (F-015).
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

        if ($type === TicketType::CHANGE) {
            // Mehrstufiges Change Enablement:
            // Stufe 1: Fachbereich / Teamlead
            // Stufe 2: Change Advisory Board (CAB) / IT-Security
            $this->cmdbRepository->insertApproval(
                ticketId: $ticketId,
                stepNumber: 1,
                approverId: null,
                roleSlug: 'teamlead',
                status: ApprovalStatus::PENDING,
            );
            $this->cmdbRepository->insertApproval(
                ticketId: $ticketId,
                stepNumber: 2,
                approverId: null,
                roleSlug: 'approver',
                status: ApprovalStatus::PENDING,
            );
        } elseif ($type === TicketType::SERVICE_REQUEST) {
            $ticket = $this->ticketRepository->findById($ticketId);

            if ($catalogItem === null && $ticket?->catalogItemId !== null) {
                $catalogItem = $this->ticketRepository->findCatalogItemById($ticket->catalogItemId);
            }

            if ($customFields === [] && $ticket?->customFields !== null) {
                $customFields = $ticket->customFields;
            }

            $workflowSteps = $catalogItem?->getWorkflowSteps() ?? [];

            if ($workflowSteps !== []) {
                foreach ($workflowSteps as $step) {
                    // 1. Bedingungsprüfung
                    if ($step->condition !== null && is_array($step->condition)) {
                        $condField    = (string) ($step->condition['field'] ?? '');
                        $condOpRaw    = (string) ($step->condition['operator'] ?? 'equals');
                        $condExpected = $step->condition['value'] ?? null;
                        $condActual   = $customFields[$condField] ?? null;

                        $operator = WorkflowConditionOperator::tryFrom($condOpRaw) ?? WorkflowConditionOperator::EQUALS;
                        if (!$operator->evaluate($condActual, $condExpected)) {
                            // Bedingung nicht erfüllt -> Schritt überspringen
                            continue;
                        }
                    }

                    // 2. Genehmiger-Ermittlung
                    $approverId = null;
                    $roleSlug   = $step->roleSlug ?? 'approver';

                    if ($step->approverSource === WorkflowApproverSource::CI_OWNER) {
                        $ciId = null;
                        if ($step->sourceCiField !== null && isset($customFields[$step->sourceCiField])) {
                            $ciId = $customFields[$step->sourceCiField];
                        } elseif ($catalogItem !== null) {
                            // Fallback: Erstes Feld vom Typ cmdb_ci suchen
                            foreach ($catalogItem->formSchema as $fDef) {
                                $ft = (string) ($fDef['type'] ?? 'text');
                                if ($ft === 'cmdb_ci') {
                                    $k = (string) ($fDef['name'] ?? $fDef['key'] ?? '');
                                    if (isset($customFields[$k])) {
                                        $ciId = $customFields[$k];
                                        break;
                                    }
                                }
                            }
                        }

                        if ($ciId !== null && is_numeric($ciId) && (int) $ciId > 0) {
                            $ci = $this->cmdbRepository->findById((int) $ciId);
                            if ($ci !== null && $ci->ownerId !== null) {
                                $approverId = $ci->ownerId;
                            }
                        }

                        $roleSlug = $step->roleSlug ?? 'dataowner';
                    } elseif ($step->approverSource === WorkflowApproverSource::USER) {
                        $approverId = $step->userId;
                    }

                    // 3. Auto-Approval-Prüfung
                    $isAutoApproved = false;
                    if ($step->autoApproveIfRequester
                        && $approverId !== null
                        && $ticket !== null
                        && $ticket->requesterId === $approverId
                    ) {
                        $isAutoApproved = true;
                    }

                    if ($isAutoApproved) {
                        $approvalId = $this->cmdbRepository->insertApproval(
                            ticketId:    $ticketId,
                            stepNumber:  $step->stepNumber,
                            approverId:  $approverId,
                            roleSlug:    $roleSlug,
                            status:      ApprovalStatus::PENDING,
                        );

                        $this->cmdbRepository->updateApprovalDecision(
                            approvalId:   $approvalId,
                            status:       ApprovalStatus::APPROVED,
                            comment:      'Automatisch genehmigt: Ticketersteller ist verantwortlicher Dataowner.',
                            approverId:   $approverId,
                            decidedAtUtc: $now,
                        );

                        $this->auditLogger->record(new RecordAuditLogDto(
                            actorUserId: $ticket->requesterId,
                            entityType:  'ticket_approval',
                            entityId:    $approvalId,
                            action:      'ticket_approval_auto_approved',
                            oldValues:   null,
                            newValues:   [
                                'step_number' => $step->stepNumber,
                                'approver_id' => $approverId,
                                'reason'      => 'Ticketersteller ist verantwortlicher Dataowner.',
                            ],
                            ipAddress:   '127.0.0.1',
                            userAgent:   'System/Workflow',
                        ));
                    } else {
                        $approvalId = $this->cmdbRepository->insertApproval(
                            ticketId:    $ticketId,
                            stepNumber:  $step->stepNumber,
                            approverId:  $approverId,
                            roleSlug:    $roleSlug,
                            status:      ApprovalStatus::PENDING,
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
            } elseif ($requiresApproval || ($catalogItem !== null && $catalogItem->requiresApproval)) {
                // Ein- oder mehrstufiger Standard Service-Request Approval
                $approvalId = $this->cmdbRepository->insertApproval(
                    ticketId:   $ticketId,
                    stepNumber: 1,
                    approverId: null,
                    roleSlug:   'approver',
                    status:     ApprovalStatus::PENDING,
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

        if ($type === TicketType::CHANGE && $this->eventDispatcher !== null) {
            $approvals = $this->cmdbRepository->findApprovalsByTicketId($ticketId);
            $ticket = $this->ticketRepository->findById($ticketId);
            if ($ticket !== null) {
                foreach ($approvals as $approval) {
                    if ($approval->status === ApprovalStatus::PENDING) {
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

    public function decide(DecideApprovalDto $dto): void
    {
        $approval = $this->cmdbRepository->findApprovalById($dto->approvalId);
        if ($approval === null) {
            throw new NotFoundException("Genehmigungsschritt #{$dto->approvalId} nicht gefunden.");
        }

        if ($approval->status !== ApprovalStatus::PENDING) {
            throw new ValidationException('Dieser Genehmigungsschritt wurde bereits entschieden.');
        }

        // Berechtigungsprüfung: Benutzer muss die geforderte Rolle besitzen, Admin sein,
        // oder der explizit zugewiesene Genehmiger (z. B. Dataowner) sein
        $isAssignedApprover = ($approval->approverId !== null && $approval->approverId === $dto->userId);
        if ($dto->userRoleSlug !== 'admin' && $dto->userRoleSlug !== $approval->roleSlug && !$isAssignedApprover) {
            throw new AuthorizationException(
                "Sie besitzen nicht die erforderliche Rolle ({$approval->roleSlug}) für diese Freigabe."
            );
        }

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->cmdbRepository->updateApprovalDecision(
                approvalId: $dto->approvalId,
                status: $dto->decision,
                comment: $dto->comment,
                approverId: $dto->userId,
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

    public function isTicketFullyApproved(int $ticketId): bool
    {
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
        $approvals = $this->getApprovalsForTicket($ticketId);
        foreach ($approvals as $approval) {
            if ($approval->status === ApprovalStatus::REJECTED) {
                return true;
            }
        }

        return false;
    }
}
