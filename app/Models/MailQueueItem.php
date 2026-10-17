<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\MailQueueStatus;
use DateTimeImmutable;

final readonly class MailQueueItem
{
    public function __construct(
        public int $id,
        public ?int $ticketId,
        public string $recipientEmail,
        public ?string $recipientName,
        public string $subject,
        public string $bodyText,
        public string $eventName,
        public string $messageIdHeader,
        public ?string $inReplyToHeader,
        public MailQueueStatus $status,
        public int $attempts,
        public int $maxAttempts,
        public ?string $lastError,
        public DateTimeImmutable $scheduledAt,
        public ?DateTimeImmutable $sentAt,
        public DateTimeImmutable $createdAt,
        public ?int $mailAccountId = null,
    ) {}
}
