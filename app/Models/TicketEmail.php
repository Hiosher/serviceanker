<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EmailDirection;
use App\Enums\EmailRecipientType;
use DateTimeImmutable;

final readonly class TicketEmail
{
    public function __construct(
        public int $id,
        public int $ticketId,
        public ?int $commentId,
        public EmailDirection $direction,
        public EmailRecipientType $recipientType,
        public string $senderEmail,
        public ?string $senderName,
        public string $recipientEmail,
        public ?string $recipientName,
        public ?string $ccEmails,
        public string $subject,
        public string $bodyText,
        public ?string $bodyHtml,
        public string $messageId,
        public ?string $inReplyTo,
        public ?string $referencesHeader,
        public ?int $mailAccountId,
        public int $serviceCenterId,
        public ?int $createdByUserId,
        public DateTimeImmutable $createdAt,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'                 => $this->id,
            'ticket_id'          => $this->ticketId,
            'comment_id'         => $this->commentId,
            'direction'          => $this->direction->value,
            'recipient_type'     => $this->recipientType->value,
            'sender_email'       => $this->senderEmail,
            'sender_name'        => $this->senderName,
            'recipient_email'    => $this->recipientEmail,
            'recipient_name'     => $this->recipientName,
            'cc_emails'          => $this->ccEmails,
            'subject'            => $this->subject,
            'body_text'          => $this->bodyText,
            'body_html'          => $this->bodyHtml,
            'message_id'         => $this->messageId,
            'in_reply_to'        => $this->inReplyTo,
            'references_header'  => $this->referencesHeader,
            'mail_account_id'    => $this->mailAccountId,
            'service_center_id'  => $this->serviceCenterId,
            'created_by_user_id' => $this->createdByUserId,
            'created_at'         => $this->createdAt->format('Y-m-d H:i:s'),
        ];
    }
}
