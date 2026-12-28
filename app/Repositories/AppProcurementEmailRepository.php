<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\EmailDirection;
use App\Enums\EmailRecipientType;
use App\Models\AppProcurementEmail;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Persistenz-Repository für bidirektionale E-Mail-Kommunikation in Beschaffungsakten (`app_procurement_emails`, F-072).
 */
class AppProcurementEmailRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function insert(
        int $procurementId,
        ?int $gateInstanceId,
        EmailDirection $direction,
        EmailRecipientType $recipientType,
        string $actionType,
        string $fromEmail,
        ?string $fromName,
        string $toEmail,
        ?string $toName,
        ?string $ccEmails,
        string $subject,
        string $bodyText,
        ?string $messageId,
        ?string $inReplyTo,
        ?string $referencesHeader,
        ?int $replyToEmailId,
        ?int $sentByUserId,
        ?int $mailAccountId,
        DateTimeImmutable $now
    ): int {
        $stmt = $this->pdo->prepare('
            INSERT INTO `app_procurement_emails` (
                `procurement_id`, `gate_instance_id`, `direction`, `recipient_type`, `action_type`,
                `from_email`, `from_name`, `to_email`, `to_name`, `cc_emails`,
                `subject`, `body_text`, `message_id`, `in_reply_to`, `references_header`,
                `reply_to_email_id`, `sent_by_user_id`, `mail_account_id`, `created_at`
            ) VALUES (
                :pid, :gid, :direction, :recipient_type, :action_type,
                :from_email, :from_name, :to_email, :to_name, :cc_emails,
                :subject, :body_text, :message_id, :in_reply_to, :references_header,
                :reply_to_email_id, :sent_by, :mail_account_id, :created_at
            )
        ');

        $stmt->execute([
            ':pid'               => $procurementId,
            ':gid'               => $gateInstanceId,
            ':direction'         => $direction->value,
            ':recipient_type'    => $recipientType->value,
            ':action_type'       => $actionType,
            ':from_email'        => $fromEmail,
            ':from_name'         => $fromName !== null && trim($fromName) !== '' ? trim($fromName) : null,
            ':to_email'          => $toEmail,
            ':to_name'           => $toName !== null && trim($toName) !== '' ? trim($toName) : null,
            ':cc_emails'         => $ccEmails !== null && trim($ccEmails) !== '' ? trim($ccEmails) : null,
            ':subject'           => $subject,
            ':body_text'         => $bodyText,
            ':message_id'        => $messageId !== null && trim($messageId) !== '' ? trim($messageId) : null,
            ':in_reply_to'       => $inReplyTo !== null && trim($inReplyTo) !== '' ? trim($inReplyTo) : null,
            ':references_header' => $referencesHeader !== null && trim($referencesHeader) !== '' ? trim($referencesHeader) : null,
            ':reply_to_email_id' => $replyToEmailId,
            ':sent_by'           => $sentByUserId,
            ':mail_account_id'   => $mailAccountId,
            ':created_at'        => $now->setTimezone($this->utc)->format('Y-m-d H:i:s.v'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function markEmailInternal(int $emailId, bool $isInternal = true): void
    {
        $stmt = $this->pdo->prepare('UPDATE `app_procurement_emails` SET `is_internal` = :internal WHERE `id` = :id');
        if ($stmt instanceof \PDOStatement) {
            $stmt->execute([':internal' => $isInternal ? 1 : 0, ':id' => $emailId]);
        }
    }

    public function findById(int $id): ?AppProcurementEmail
    {
        $stmt = $this->pdo->prepare('
            SELECT pe.*, u.`first_name`, u.`last_name`, g.`gate_title`
            FROM `app_procurement_emails` pe
            LEFT JOIN `users` u ON u.`id` = pe.`sent_by_user_id`
            LEFT JOIN `app_procurement_gate_instances` g ON g.`id` = pe.`gate_instance_id`
            WHERE pe.`id` = :id
            LIMIT 1
        ');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * @return list<AppProcurementEmail>
     */
    public function findByProcurementId(int $procurementId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT pe.*, u.`first_name`, u.`last_name`, g.`gate_title`
            FROM `app_procurement_emails` pe
            LEFT JOIN `users` u ON u.`id` = pe.`sent_by_user_id`
            LEFT JOIN `app_procurement_gate_instances` g ON g.`id` = pe.`gate_instance_id`
            WHERE pe.`procurement_id` = :pid
            ORDER BY pe.`created_at` ASC, pe.`id` ASC
        ');
        $stmt->execute([':pid' => $procurementId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrate($row);
        }

        return $items;
    }

    public function findByMessageId(string $messageId): ?AppProcurementEmail
    {
        $clean = trim($messageId);
        if ($clean === '') {
            return null;
        }

        $stmt = $this->pdo->prepare('
            SELECT pe.*, u.`first_name`, u.`last_name`, g.`gate_title`
            FROM `app_procurement_emails` pe
            LEFT JOIN `users` u ON u.`id` = pe.`sent_by_user_id`
            LEFT JOIN `app_procurement_gate_instances` g ON g.`id` = pe.`gate_instance_id`
            WHERE pe.`message_id` = :mid
            LIMIT 1
        ');
        $stmt->execute([':mid' => $clean]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findLatestByProcurementIdAndDirection(int $procurementId, EmailDirection $direction): ?AppProcurementEmail
    {
        $stmt = $this->pdo->prepare('
            SELECT pe.*, u.`first_name`, u.`last_name`, g.`gate_title`
            FROM `app_procurement_emails` pe
            LEFT JOIN `users` u ON u.`id` = pe.`sent_by_user_id`
            LEFT JOIN `app_procurement_gate_instances` g ON g.`id` = pe.`gate_instance_id`
            WHERE pe.`procurement_id` = :pid
              AND pe.`direction` = :dir
            ORDER BY pe.`created_at` DESC, pe.`id` DESC
            LIMIT 1
        ');
        $stmt->execute([
            ':pid' => $procurementId,
            ':dir' => $direction->value,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): AppProcurementEmail
    {
        $senderName = trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));

        return new AppProcurementEmail(
            id:               (int) $row['id'],
            procurementId:    (int) $row['procurement_id'],
            gateInstanceId:   isset($row['gate_instance_id']) && $row['gate_instance_id'] !== null ? (int) $row['gate_instance_id'] : null,
            direction:        EmailDirection::tryFrom((string) ($row['direction'] ?? 'outbound')) ?? EmailDirection::OUTBOUND,
            recipientType:    EmailRecipientType::tryFrom((string) ($row['recipient_type'] ?? 'third_party')) ?? EmailRecipientType::THIRD_PARTY,
            actionType:       (string) ($row['action_type'] ?? 'compose'),
            fromEmail:        (string) $row['from_email'],
            fromName:         isset($row['from_name']) && $row['from_name'] !== '' ? (string) $row['from_name'] : null,
            toEmail:          (string) $row['to_email'],
            toName:           isset($row['to_name']) && $row['to_name'] !== '' ? (string) $row['to_name'] : null,
            ccEmails:         isset($row['cc_emails']) && $row['cc_emails'] !== '' ? (string) $row['cc_emails'] : null,
            subject:          (string) $row['subject'],
            bodyText:         (string) $row['body_text'],
            messageId:        isset($row['message_id']) && $row['message_id'] !== '' ? (string) $row['message_id'] : null,
            inReplyTo:        isset($row['in_reply_to']) && $row['in_reply_to'] !== '' ? (string) $row['in_reply_to'] : null,
            referencesHeader: isset($row['references_header']) && $row['references_header'] !== '' ? (string) $row['references_header'] : null,
            replyToEmailId:   isset($row['reply_to_email_id']) && $row['reply_to_email_id'] !== null ? (int) $row['reply_to_email_id'] : null,
            sentByUserId:     isset($row['sent_by_user_id']) && $row['sent_by_user_id'] !== null ? (int) $row['sent_by_user_id'] : null,
            sentByUserName:   $senderName !== '' ? $senderName : null,
            mailAccountId:    isset($row['mail_account_id']) && $row['mail_account_id'] !== null ? (int) $row['mail_account_id'] : null,
            createdAt:        new DateTimeImmutable((string) ($row['created_at'] ?? 'now'), $this->utc),
            gateTitle:        isset($row['gate_title']) && $row['gate_title'] !== '' ? (string) $row['gate_title'] : null,
            isInternal:       ((int) ($row['is_internal'] ?? 0)) === 1,
        );
    }
}
