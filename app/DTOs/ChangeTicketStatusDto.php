<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\TicketStatus;
use App\Enums\UserRole;

final readonly class ChangeTicketStatusDto
{
    public function __construct(
        public int $ticketId,
        public TicketStatus $targetStatus,
        public int $expectedVersion,
        public int $actorUserId,
        public UserRole $actorRole,
        public ?string $resolutionSummary,
        public ?string $comment,
        public bool $isInternalComment,
        public string $ipAddress,
        public string $userAgent,
        public ?\DateTimeImmutable $followUpDueAtUtc = null,
        public ?string $followUpNote = null,
        public ?bool $followUpAutoResume = null,
        public ?bool $followUpCancelOnReply = null,
    ) {}
}
