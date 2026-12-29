<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\EmailRecipientType;
use App\Enums\TicketStatus;
use App\Enums\UserRole;

final readonly class SendTicketEmailDto
{
    public function __construct(
        public int $ticketId,
        public int $authorId,
        public UserRole $authorRole,
        public EmailRecipientType $recipientType,
        public string $recipientEmail,
        public ?string $recipientName,
        public ?string $ccEmails,
        public string $subject,
        public string $body,
        public ?TicketStatus $transitionStatus,
        public ?UploadedFileDto $attachment,
        public string $ipAddress,
        public string $userAgent,
        public ?int $replyToEmailId = null,
        public ?string $actionType = null,
        public bool $aiAssisted = false,
        public ?\DateTimeImmutable $followUpDueAtUtc = null,
        public ?string $followUpNote = null,
        public ?bool $followUpAutoResume = null,
        public ?bool $followUpCancelOnReply = null,
    ) {}
}
