<?php

declare(strict_types=1);

namespace App\Models;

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
    ) {}

    public function isReprocessed(): bool
    {
        return $this->reprocessedAt !== null || $this->actionTaken === 'reprocessed';
    }

    public function isSuppressed(): bool
    {
        return str_starts_with($this->actionTaken, 'suppressed_');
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
        ];
    }
}
