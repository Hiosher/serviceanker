<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MailQuarantineStatus;
use DateTimeImmutable;

final readonly class MailIngestLog
{
    public function __construct(
        public int $id,
        public string $messageId,
        public ?string $inReplyTo,
        public string $senderEmail,
        public string $subject,
        public ?int $ticketId,
        public string $actionTaken,
        public ?string $suppressionReason,
        public DateTimeImmutable $processedAt,
        public ?int $mailAccountId = null,
        public ?int $serviceCenterId = null,
        public ?string $rawHeaders = null,
        public ?DateTimeImmutable $reprocessedAt = null,
        public ?int $reprocessedByUserId = null,
        public ?string $ticketNumber = null,
        public ?string $mailAccountName = null,
        public ?string $serviceCenterName = null,
        public ?string $reprocessedByUserName = null,
        public ?MailQuarantineStatus $quarantineStatus = null,
        public ?string $quarantineReason = null,
        public ?string $matchedEntityType = null,
        public ?int $matchedEntityId = null,
        public ?string $matchedVia = null,
        public ?string $authVerificationStatus = null,
        public ?string $quarantineBodyText = null,
        public ?string $quarantineFromName = null,
        public ?string $quarantineCcEmails = null,
        public ?DateTimeImmutable $quarantineExpiresAt = null,
        public ?DateTimeImmutable $quarantinePurgedAt = null,
    ) {}

    public function isReprocessed(): bool
    {
        return $this->reprocessedAt !== null || $this->actionTaken === 'reprocessed';
    }

    public function isSuppressed(): bool
    {
        return str_starts_with($this->actionTaken, 'suppressed_') || $this->actionTaken === 'quarantined';
    }

    public function isQuarantinePending(): bool
    {
        return $this->quarantineStatus === MailQuarantineStatus::PENDING;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'                    => $this->id,
            'message_id'            => $this->messageId,
            'in_reply_to'           => $this->inReplyTo,
            'sender_email'          => $this->senderEmail,
            'subject'               => $this->subject,
            'ticket_id'             => $this->ticketId,
            'action_taken'          => $this->actionTaken,
            'suppression_reason'    => $this->suppressionReason,
            'processed_at'          => $this->processedAt->format('Y-m-d H:i:s'),
            'mail_account_id'       => $this->mailAccountId,
            'service_center_id'     => $this->serviceCenterId,
            'raw_headers'           => $this->rawHeaders,
            'reprocessed_at'        => $this->reprocessedAt?->format('Y-m-d H:i:s'),
            'reprocessed_by_user_id'=> $this->reprocessedByUserId,
            'ticket_number'         => $this->ticketNumber,
            'mail_account_name'     => $this->mailAccountName,
            'service_center_name'   => $this->serviceCenterName,
            'reprocessed_by_user_name' => $this->reprocessedByUserName,
            'quarantine_status'     => $this->quarantineStatus?->value,
            'quarantine_reason'     => $this->quarantineReason,
            'matched_entity_type'   => $this->matchedEntityType,
            'matched_entity_id'     => $this->matchedEntityId,
            'matched_via'           => $this->matchedVia,
            'auth_verification_status' => $this->authVerificationStatus,
            'quarantine_body_text'  => $this->quarantineBodyText,
            'quarantine_from_name'  => $this->quarantineFromName,
            'quarantine_cc_emails'  => $this->quarantineCcEmails,
            'quarantine_expires_at' => $this->quarantineExpiresAt?->format('Y-m-d H:i:s'),
            'quarantine_purged_at'  => $this->quarantinePurgedAt?->format('Y-m-d H:i:s'),
        ];
    }
}
