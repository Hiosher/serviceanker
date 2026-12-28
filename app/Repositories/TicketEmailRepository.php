<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\EmailDirection;
use App\Enums\EmailRecipientType;
use App\Models\TicketEmail;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class TicketEmailRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function insert(TicketEmail $email): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_emails` (
                `ticket_id`,
                `comment_id`,
                `direction`,
                `recipient_type`,
                `sender_email`,
                `sender_name`,
                `recipient_email`,
                `recipient_name`,
                `cc_emails`,
                `subject`,
                `body_text`,
                `body_html`,
                `message_id`,
                `in_reply_to`,
                `references_header`,
                `mail_account_id`,
                `service_center_id`,
                `created_by_user_id`,
                `created_at`
            ) VALUES (
                :ticket_id,
                :comment_id,
                :direction,
                :recipient_type,
                :sender_email,
                :sender_name,
                :recipient_email,
                :recipient_name,
                :cc_emails,
                :subject,
                :body_text,
                :body_html,
                :message_id,
                :in_reply_to,
                :references_header,
                :mail_account_id,
                :service_center_id,
                :created_by_user_id,
                :created_at
            )
        ");

        $stmt->execute([
            ':ticket_id'          => $email->ticketId,
            ':comment_id'         => $email->commentId,
            ':direction'          => $email->direction->value,
            ':recipient_type'     => $email->recipientType->value,
            ':sender_email'       => $email->senderEmail,
            ':sender_name'        => $email->senderName,
            ':recipient_email'    => $email->recipientEmail,
            ':recipient_name'     => $email->recipientName,
            ':cc_emails'          => $email->ccEmails,
            ':subject'            => $email->subject,
            ':body_text'          => $email->bodyText,
            ':body_html'          => $email->bodyHtml,
            ':message_id'         => $email->messageId,
            ':in_reply_to'        => $email->inReplyTo,
            ':references_header'  => $email->referencesHeader,
            ':mail_account_id'    => $email->mailAccountId,
            ':service_center_id'  => $email->serviceCenterId,
            ':created_by_user_id' => $email->createdByUserId,
            ':created_at'         => $email->createdAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findById(int $id): ?TicketEmail
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM `ticket_emails`
            WHERE `id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findByMessageId(string $messageId): ?TicketEmail
    {
        $clean = trim($messageId);
        if ($clean === '') {
            return null;
        }

        $stmt = $this->pdo->prepare("
            SELECT * FROM `ticket_emails`
            WHERE `message_id` = :message_id
            LIMIT 1
        ");
        $stmt->execute([':message_id' => $clean]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * @return list<TicketEmail>
     */
    public function findByInReplyTo(string $inReplyTo): array
    {
        $clean = trim($inReplyTo);
        if ($clean === '') {
            return [];
        }

        $stmt = $this->pdo->prepare("
            SELECT * FROM `ticket_emails`
            WHERE `in_reply_to` = :in_reply_to
            ORDER BY `id` ASC
        ");
        $stmt->execute([':in_reply_to' => $clean]);

        $emails = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $emails[] = $this->hydrate($row);
        }

        return $emails;
    }

    /**
     * @return list<TicketEmail>
     */
    public function findThreadByTicketId(int $ticketId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM `ticket_emails`
            WHERE `ticket_id` = :ticket_id
            ORDER BY `created_at` ASC, `id` ASC
        ");
        $stmt->execute([':ticket_id' => $ticketId]);

        $emails = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $emails[] = $this->hydrate($row);
        }

        return $emails;
    }

    public function findLatestOutboundByTicketId(int $ticketId): ?TicketEmail
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM `ticket_emails`
            WHERE `ticket_id` = :ticket_id
              AND `direction` = 'outbound'
            ORDER BY `created_at` DESC, `id` DESC
            LIMIT 1
        ");
        $stmt->execute([':ticket_id' => $ticketId]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findLatestInboundByTicketId(int $ticketId): ?TicketEmail
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM `ticket_emails`
            WHERE `ticket_id` = :ticket_id
              AND `direction` = 'inbound'
            ORDER BY `created_at` DESC, `id` DESC
            LIMIT 1
        ");
        $stmt->execute([':ticket_id' => $ticketId]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findInitialInboundByTicketId(int $ticketId): ?TicketEmail
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM `ticket_emails`
            WHERE `ticket_id` = :ticket_id
              AND `direction` = 'inbound'
              AND `comment_id` IS NULL
            ORDER BY `created_at` ASC, `id` ASC
            LIMIT 1
        ");
        $stmt->execute([':ticket_id' => $ticketId]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function updateCommentId(int $emailId, int $commentId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `ticket_emails`
            SET `comment_id` = :comment_id
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':comment_id' => $commentId,
            ':id'         => $emailId,
        ]);
    }

    /**
     * Liefert alle aktiv über ausgehende Ticket-E-Mails (An / CC) kontaktierten Adressen in Kleinschreibung (F-118).
     *
     * @return list<string>
     */
    public function findOutboundRecipientEmailsByTicketId(int $ticketId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT `recipient_email`, `cc_emails`
            FROM `ticket_emails`
            WHERE `ticket_id` = :ticket_id
              AND `direction` = 'outbound'
        ");
        $stmt->execute([':ticket_id' => $ticketId]);

        $addresses = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $primary = strtolower(trim((string) ($row['recipient_email'] ?? '')));
            if ($primary !== '') {
                $addresses[$primary] = true;
            }
            $ccRaw = trim((string) ($row['cc_emails'] ?? ''));
            if ($ccRaw !== '') {
                foreach (preg_split('/[,;]+/', $ccRaw) ?: [] as $part) {
                    $cleanCc = strtolower(trim($part));
                    if ($cleanCc !== '') {
                        $addresses[$cleanCc] = true;
                    }
                }
            }
        }

        return array_keys($addresses);
    }

    /**
     * @param array<string, mixed> $row
     */
    public function hydrate(array $row): TicketEmail
    {
        return new TicketEmail(
            id:                 (int) $row['id'],
            ticketId:           (int) $row['ticket_id'],
            commentId:          isset($row['comment_id']) && $row['comment_id'] !== null ? (int) $row['comment_id'] : null,
            direction:          EmailDirection::from((string) $row['direction']),
            recipientType:      EmailRecipientType::from((string) $row['recipient_type']),
            senderEmail:        (string) $row['sender_email'],
            senderName:         isset($row['sender_name']) ? (string) $row['sender_name'] : null,
            recipientEmail:     (string) $row['recipient_email'],
            recipientName:      isset($row['recipient_name']) ? (string) $row['recipient_name'] : null,
            ccEmails:           isset($row['cc_emails']) ? (string) $row['cc_emails'] : null,
            subject:            (string) $row['subject'],
            bodyText:           (string) $row['body_text'],
            bodyHtml:           isset($row['body_html']) ? (string) $row['body_html'] : null,
            messageId:          (string) $row['message_id'],
            inReplyTo:          isset($row['in_reply_to']) ? (string) $row['in_reply_to'] : null,
            referencesHeader:   isset($row['references_header']) ? (string) $row['references_header'] : null,
            mailAccountId:      isset($row['mail_account_id']) && $row['mail_account_id'] !== null ? (int) $row['mail_account_id'] : null,
            serviceCenterId:    (int) $row['service_center_id'],
            createdByUserId:    isset($row['created_by_user_id']) && $row['created_by_user_id'] !== null ? (int) $row['created_by_user_id'] : null,
            createdAt:          new DateTimeImmutable((string) $row['created_at'], $this->utc),
        );
    }
}
