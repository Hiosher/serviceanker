<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Typisiertes DTO zum begründeten Stornieren einer offenen Ad-hoc-Genehmigung (F-077).
 */
final readonly class CancelAdhocApprovalDto
{
    public function __construct(
        public int $ticketId,
        public int $approvalId,
        public string $cancellationReason,
        public int $actorUserId,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
