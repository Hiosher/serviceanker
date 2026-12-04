<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

use App\Enums\EmailRecipientType;

final readonly class SendProcurementEmailDto
{
    public function __construct(
        public int $procurementId,
        public int $actorUserId,
        public string $toEmail,
        public string $subject,
        public string $bodyText,
        public ?string $toName = null,
        public ?string $ccEmails = null,
        public EmailRecipientType $recipientType = EmailRecipientType::THIRD_PARTY,
        public ?int $gateInstanceId = null,
        public ?int $replyToEmailId = null,
        public string $actionType = 'compose',
        public bool $pauseSlaForVendor = false,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
