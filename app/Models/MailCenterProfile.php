<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TransferNotificationMode;
use DateTimeImmutable;

final readonly class MailCenterProfile
{
    public function __construct(
        public int $id,
        public int $serviceCenterId,
        public ?int $inboundAccountId,
        public ?int $outboundAccountId,
        public ?string $senderDisplayName,
        public ?string $emailSignatureHtml,
        public ?string $emailSignatureText,
        public bool $autoReplyEnabled,
        public ?string $autoReplySubjectTemplate,
        public ?string $autoReplyBodyTemplate,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $serviceCenterName = null,
        public ?string $inboundAccountName = null,
        public ?string $inboundAccountEmail = null,
        public ?string $outboundAccountName = null,
        public ?string $outboundAccountEmail = null,
        public TransferNotificationMode $transferNotificationMode = TransferNotificationMode::AGENTS,
        public ?string $transferNotificationEmail = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'                          => $this->id,
            'service_center_id'           => $this->serviceCenterId,
            'inbound_account_id'          => $this->inboundAccountId,
            'outbound_account_id'         => $this->outboundAccountId,
            'sender_display_name'         => $this->senderDisplayName,
            'email_signature_html'        => $this->emailSignatureHtml,
            'email_signature_text'        => $this->emailSignatureText,
            'auto_reply_enabled'          => $this->autoReplyEnabled,
            'auto_reply_subject_template' => $this->autoReplySubjectTemplate,
            'auto_reply_body_template'    => $this->autoReplyBodyTemplate,
            'transfer_notification_mode'  => $this->transferNotificationMode->value,
            'transfer_notification_email' => $this->transferNotificationEmail,
            'created_at'                  => $this->createdAt->format('Y-m-d H:i:s'),
            'updated_at'                  => $this->updatedAt->format('Y-m-d H:i:s'),
            'service_center_name'         => $this->serviceCenterName,
            'inbound_account_name'        => $this->inboundAccountName,
            'inbound_account_email'       => $this->inboundAccountEmail,
            'outbound_account_name'       => $this->outboundAccountName,
            'outbound_account_email'      => $this->outboundAccountEmail,
        ];
    }
}
