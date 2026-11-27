<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\EmailRecipientType;

final readonly class SendChangeEmailDto
{
    public function __construct(
        public int $changeId,
        public int $actorUserId,
        public string $toEmail,
        public string $subject,
        public string $bodyText,
        public EmailRecipientType $recipientType = EmailRecipientType::THIRD_PARTY,
        public ?string $ccEmails = null,
        public ?string $inReplyTo = null,
        public ?string $referencesHeader = null,
        public bool $addPublicComment = true,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
