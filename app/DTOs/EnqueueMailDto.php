<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class EnqueueMailDto
{
    public function __construct(
        public ?int $ticketId,
        public string $recipientEmail,
        public ?string $recipientName,
        public string $subject,
        public string $bodyText,
        public string $eventName,
        public string $messageIdHeader,
        public ?string $inReplyToHeader = null,
        public ?int $mailAccountId = null,
        public ?int $serviceCenterId = null,
        public ?string $ccEmails = null,
    ) {}
}
