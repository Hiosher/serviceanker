<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class SaveGlobalMailSettingsDto
{
    public function __construct(
        public int $rateLimitWindowMinutes = 15,
        public int $rateLimitMaxEmails = 5,
        public int $maxAttachmentSizeMb = 10,
        public ?string $globalDisclaimerHtml = null,
        public ?string $globalDisclaimerText = null,
        public string $fallbackSenderName = 'ServiceAnker Service Desk',
        public string $fallbackSenderEmail = 'servicedesk@serviceanker.local',
        public bool $loopProtectionEnabled = true,
        public bool $autoReplyEnabled = true,
        public int $quarantineRetentionDays = 30,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'rate_limit_window_minutes' => $this->rateLimitWindowMinutes,
            'rate_limit_max_emails'     => $this->rateLimitMaxEmails,
            'max_attachment_size_mb'    => $this->maxAttachmentSizeMb,
            'global_disclaimer_html'    => $this->globalDisclaimerHtml,
            'global_disclaimer_text'    => $this->globalDisclaimerText,
            'fallback_sender_name'      => $this->fallbackSenderName,
            'fallback_sender_email'     => $this->fallbackSenderEmail,
            'loop_protection_enabled'   => $this->loopProtectionEnabled,
            'auto_reply_enabled'        => $this->autoReplyEnabled,
            'quarantine_retention_days' => $this->quarantineRetentionDays,
        ];
    }
}
