<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\TransferNotificationMode;

final readonly class SaveMailCenterProfileDto
{
    public function __construct(
        public int $serviceCenterId,
        public ?int $inboundAccountId = null,
        public ?int $outboundAccountId = null,
        public ?string $senderDisplayName = null,
        public ?string $emailSignatureHtml = null,
        public ?string $emailSignatureText = null,
        public bool $autoReplyEnabled = true,
        public ?string $autoReplySubjectTemplate = 'Eingangsbestätigung: [{ticket_number}] {subject}',
        public ?string $autoReplyBodyTemplate = null,
        public TransferNotificationMode $transferNotificationMode = TransferNotificationMode::AGENTS,
        public ?string $transferNotificationEmail = null,
    ) {}
}
