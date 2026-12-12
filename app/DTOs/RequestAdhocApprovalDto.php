<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\WorkflowApproverSource;

/**
 * Typisiertes DTO zum Einholen einer Ad-hoc-Genehmigung in der Ticket-Bearbeitung (F-077).
 */
final readonly class RequestAdhocApprovalDto
{
    public function __construct(
        public int $ticketId,
        public string $title,
        public string $requestReason,
        public WorkflowApproverSource $approverSource,
        public int $actorUserId,
        public ?int $approverUserId = null,
        public ?int $deputyUserId = null,
        public ?int $positionId = null,
        public ?int $customGroupId = null,
        public ?string $ldapGroupName = null,
        public int $requiredApprovalsCount = 1,
        public bool $confidentialAcknowledged = false,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
