<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\EmailDirection;
use App\Enums\EmailRecipientType;
use App\Models\ChangeEmail;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Persistenz-Repository für bidirektionale E-Mail-Kommunikation in Changes (`change_emails`, F-071).
 */
class ChangeEmailRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function insert(
        int $changeId,
        ?int $commentId,
        EmailDirection $direction,
        EmailRecipientType $recipientType,
        string $fromEmail,
        string $toEmail,
        ?string $ccEmails,
        string $subject,
        string $bodyText,
        ?string $messageId,
        ?string $inReplyTo,
        ?string $referencesHeader,
        ?int $sentByUserId,
        ?int $mailAccountId,
        DateTimeImmutable $now
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `change_emails` (
                `change_id`, `comment_id`, `direction`, `recipient_type`,
                `from_email`, `to_email`, `cc_emails`, `subject`, `body_text`,
                `message_id`, `in_reply_to`, `references_header`,
                `sent_by_user_id`, `mail_account_id`, `created_at`
            ) VALUES (
                :cid, :comment_id, :direction, :recipient_type,
                :from_email, :to_email, :cc_emails, :subject, :body_text,
                :message_id, :in_reply_to, :references_header,
                :sent_by, :mail_account_id, :created_at
            )
        ");

        $stmt->execute([
            ':cid'               => $changeId,
            ':comment_id'        => $commentId,
            ':direction'         => $direction->value,
            ':recipient_type'    => $recipientType->value,
            ':from_email'        => $fromEmail,
            ':to_email'          => $toEmail,
            ':cc_emails'         => $ccEmails,
            ':subject'           => $subject,
            ':body_text'         => $bodyText,
            ':message_id'        => $messageId,
            ':in_reply_to'       => $inReplyTo,
            ':references_header' => $referencesHeader,
            ':sent_by'           => $sentByUserId,
            ':mail_account_id'   => $mailAccountId,
            ':created_at'        => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function markEmailInternal(int $emailId, bool $isInternal = true): void
    {
        $stmt = $this->pdo->prepare("UPDATE `change_emails` SET `is_internal` = :internal WHERE `id` = :id");
        if ($stmt instanceof \PDOStatement) {
            $stmt->execute([':internal' => $isInternal ? 1 : 0, ':id' => $emailId]);
        }
    }

    /**
     * @return list<ChangeEmail>
     */
    public function findByChangeId(int $changeId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT ce.*, u.`first_name`, u.`last_name`
            FROM `change_emails` ce
            LEFT JOIN `users` u ON u.`id` = ce.`sent_by_user_id`
            WHERE ce.`change_id` = :cid
            ORDER BY ce.`created_at` ASC, ce.`id` ASC
        ");
        $stmt->execute([':cid' => $changeId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrate($row);
        }

        return $items;
    }

    public function findChangeIdByMessageId(string $messageId): ?int
    {
        $clean = trim($messageId);
        if ($clean === '') {
            return null;
        }

        $stmt = $this->pdo->prepare("
            SELECT `change_id`
            FROM `change_emails`
            WHERE `message_id` = :mid
            LIMIT 1
        ");
        $stmt->execute([':mid' => $clean]);
        $val = $stmt->fetchColumn();

        return $val !== false && $val !== null ? (int) $val : null;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): ChangeEmail
    {
        $senderName = trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));

        return new ChangeEmail(
            id:               (int) $row['id'],
            changeId:         (int) $row['change_id'],
            commentId:        isset($row['comment_id']) && $row['comment_id'] !== null ? (int) $row['comment_id'] : null,
            direction:        EmailDirection::tryFrom((string) ($row['direction'] ?? 'outbound')) ?? EmailDirection::OUTBOUND,
            recipientType:    EmailRecipientType::tryFrom((string) ($row['recipient_type'] ?? 'third_party')) ?? EmailRecipientType::THIRD_PARTY,
            fromEmail:        (string) $row['from_email'],
            toEmail:          (string) $row['to_email'],
            ccEmails:         isset($row['cc_emails']) && $row['cc_emails'] !== '' ? (string) $row['cc_emails'] : null,
            subject:          (string) $row['subject'],
            bodyText:         (string) $row['body_text'],
            messageId:        isset($row['message_id']) && $row['message_id'] !== '' ? (string) $row['message_id'] : null,
            inReplyTo:        isset($row['in_reply_to']) && $row['in_reply_to'] !== '' ? (string) $row['in_reply_to'] : null,
            referencesHeader: isset($row['references_header']) && $row['references_header'] !== '' ? (string) $row['references_header'] : null,
            sentByUserId:     isset($row['sent_by_user_id']) && $row['sent_by_user_id'] !== null ? (int) $row['sent_by_user_id'] : null,
            sentByUserName:   $senderName !== '' ? $senderName : null,
            mailAccountId:    isset($row['mail_account_id']) && $row['mail_account_id'] !== null ? (int) $row['mail_account_id'] : null,
            createdAt:        new DateTimeImmutable((string) $row['created_at'], $this->utc),
            isInternal:       ((int) ($row['is_internal'] ?? 0)) === 1,
        );
    }
}
