<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\MailAuthCheckMode;
use App\Enums\MailPostProcessAction;
use App\Enums\MailProviderType;

final readonly class SaveMailAccountDto
{
    public function __construct(
        public string $name,
        public string $emailAddress,
        public string $fromName,
        public MailProviderType $providerType,
        public int $targetServiceCenterId,
        public string $defaultCategory = 'E-Mail & Kommunikation',
        // Microsoft Graph
        public ?string $tenantId = null,
        public ?string $clientId = null,
        public ?string $clientSecret = null,
        public ?string $graphMailboxUpn = null,
        public string $graphFolder = 'Inbox',
        public MailPostProcessAction $graphPostAction = MailPostProcessAction::MARK_READ,
        public ?string $graphArchiveFolder = 'Archive',
        // IMAP / SMTP
        public ?string $imapHost = null,
        public ?int $imapPort = 993,
        public string $imapEncryption = 'ssl',
        public ?string $imapUsername = null,
        public ?string $imapPassword = null,
        public ?string $smtpHost = null,
        public ?int $smtpPort = 587,
        public string $smtpEncryption = 'starttls',
        public ?string $smtpUsername = null,
        public ?string $smtpPassword = null,
        // Status & Steuerung
        public bool $isIngestEnabled = true,
        public bool $isOutboundEnabled = true,
        public bool $isDefaultOutbound = false,
        public bool $importAttachments = true,
        public MailAuthCheckMode $authCheckMode = MailAuthCheckMode::OFF,
        public ?string $trustedAuthservId = null,
    ) {}
}
