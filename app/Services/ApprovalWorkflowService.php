<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\DecideApprovalDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ApprovalStatus;
use App\Enums\TicketType;
use App\Events\ApprovalRequestedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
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
     */
    public function initializeApprovalsForTicket(int $ticketId, TicketType $type, bool $requiresApproval = false): void
    {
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
        } elseif ($type === TicketType::SERVICE_REQUEST && $requiresApproval) {
            // Ein- oder mehrstufiger Service-Request Approval
            $this->cmdbRepository->insertApproval(
                ticketId: $ticketId,
                stepNumber: 1,
                approverId: null,
                roleSlug: 'approver',
                status: ApprovalStatus::PENDING,
            );
        }

        if ($this->eventDispatcher !== null) {
            $approvals = $this->cmdbRepository->findApprovalsByTicketId($ticketId);
            $ticket = $this->ticketRepository->findById($ticketId);
            if ($ticket !== null) {
                $now = $this->clock->now();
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

        // Berechtigungsprüfung: Benutzer muss die geforderte Rolle besitzen oder Admin sein
        if ($dto->userRoleSlug !== 'admin' && $dto->userRoleSlug !== $approval->roleSlug) {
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
