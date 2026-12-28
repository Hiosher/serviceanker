<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\EmailDirection;
use App\Enums\EmailRecipientType;
use DateTimeImmutable;

final readonly class ChangeEmail
{
    public function __construct(
        public int $id,
        public int $changeId,
        public ?int $commentId,
        public EmailDirection $direction,
        public EmailRecipientType $recipientType,
        public string $fromEmail,
        public string $toEmail,
        public ?string $ccEmails,
        public string $subject,
        public string $bodyText,
        public ?string $messageId,
        public ?string $inReplyTo,
        public ?string $referencesHeader,
        public ?int $sentByUserId,
        public ?string $sentByUserName,
        public ?int $mailAccountId,
        public DateTimeImmutable $createdAt,
        public bool $isInternal = false,
    ) {}
}
