<?php

declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\SaveMailCenterProfileDto;
use App\Enums\TransferNotificationMode;
use App\Models\MailCenterProfile;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class MailCenterProfileRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function findById(int $id): ?MailCenterProfile
    {
        $stmt = $this->pdo->prepare("
            SELECT
                mcp.*,
                sc.name AS service_center_name,
                in_acc.name AS inbound_account_name,
                in_acc.email_address AS inbound_account_email,
                out_acc.name AS outbound_account_name,
                out_acc.email_address AS outbound_account_email
            FROM `mail_center_profiles` mcp
            JOIN `service_centers` sc ON sc.id = mcp.service_center_id
            LEFT JOIN `mail_accounts` in_acc ON in_acc.id = mcp.inbound_account_id
            LEFT JOIN `mail_accounts` out_acc ON out_acc.id = mcp.outbound_account_id
            WHERE mcp.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findByServiceCenterId(int $serviceCenterId): ?MailCenterProfile
    {
        $stmt = $this->pdo->prepare("
            SELECT
                mcp.*,
                sc.name AS service_center_name,
                in_acc.name AS inbound_account_name,
                in_acc.email_address AS inbound_account_email,
                out_acc.name AS outbound_account_name,
                out_acc.email_address AS outbound_account_email
            FROM `mail_center_profiles` mcp
            JOIN `service_centers` sc ON sc.id = mcp.service_center_id
            LEFT JOIN `mail_accounts` in_acc ON in_acc.id = mcp.inbound_account_id
            LEFT JOIN `mail_accounts` out_acc ON out_acc.id = mcp.outbound_account_id
            WHERE mcp.service_center_id = :service_center_id
            LIMIT 1
        ");
        $stmt->execute([':service_center_id' => $serviceCenterId]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * @return list<MailCenterProfile>
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->query("
            SELECT
                mcp.*,
                sc.name AS service_center_name,
                in_acc.name AS inbound_account_name,
                in_acc.email_address AS inbound_account_email,
                out_acc.name AS outbound_account_name,
                out_acc.email_address AS outbound_account_email
            FROM `mail_center_profiles` mcp
            JOIN `service_centers` sc ON sc.id = mcp.service_center_id
            LEFT JOIN `mail_accounts` in_acc ON in_acc.id = mcp.inbound_account_id
            LEFT JOIN `mail_accounts` out_acc ON out_acc.id = mcp.outbound_account_id
            ORDER BY sc.name ASC, mcp.id ASC
        ");

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrate($row);
        }

        return $items;
    }

    public function save(SaveMailCenterProfileDto $dto, DateTimeImmutable $nowUtc): MailCenterProfile
    {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $displayName = $dto->senderDisplayName !== null ? trim($dto->senderDisplayName) : null;
        $transferEmail = $dto->transferNotificationEmail !== null && trim($dto->transferNotificationEmail) !== ''
            ? trim($dto->transferNotificationEmail)
            : null;

        $checkStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM `mail_center_profiles`
            WHERE `service_center_id` = :service_center_id
        ");
        $checkStmt->execute([':service_center_id' => $dto->serviceCenterId]);

        if ((int) $checkStmt->fetchColumn() > 0) {
            $stmt = $this->pdo->prepare("
                UPDATE `mail_center_profiles`
                SET `inbound_account_id`          = :inbound_account_id,
                    `outbound_account_id`         = :outbound_account_id,
                    `sender_display_name`         = :sender_display_name,
                    `email_signature_html`        = :email_signature_html,
                    `email_signature_text`        = :email_signature_text,
                    `auto_reply_enabled`          = :auto_reply_enabled,
                    `auto_reply_subject_template` = :auto_reply_subject_template,
                    `auto_reply_body_template`    = :auto_reply_body_template,
                    `transfer_notification_mode`  = :transfer_notification_mode,
                    `transfer_notification_email` = :transfer_notification_email,
                    `updated_at`                  = :updated_at
                WHERE `service_center_id` = :service_center_id
            ");
            $stmt->execute([
                ':inbound_account_id'          => $dto->inboundAccountId,
                ':outbound_account_id'         => $dto->outboundAccountId,
                ':sender_display_name'         => $displayName,
                ':email_signature_html'        => $dto->emailSignatureHtml,
                ':email_signature_text'        => $dto->emailSignatureText,
                ':auto_reply_enabled'          => $dto->autoReplyEnabled ? 1 : 0,
                ':auto_reply_subject_template' => $dto->autoReplySubjectTemplate,
                ':auto_reply_body_template'    => $dto->autoReplyBodyTemplate,
                ':transfer_notification_mode'  => $dto->transferNotificationMode->value,
                ':transfer_notification_email' => $transferEmail,
                ':updated_at'                  => $timestamp,
                ':service_center_id'           => $dto->serviceCenterId,
            ]);
        } else {
            $stmt = $this->pdo->prepare("
                INSERT INTO `mail_center_profiles` (
                    `service_center_id`,
                    `inbound_account_id`,
                    `outbound_account_id`,
                    `sender_display_name`,
                    `email_signature_html`,
                    `email_signature_text`,
                    `auto_reply_enabled`,
                    `auto_reply_subject_template`,
                    `auto_reply_body_template`,
                    `transfer_notification_mode`,
                    `transfer_notification_email`,
                    `created_at`,
                    `updated_at`
                ) VALUES (
                    :service_center_id,
                    :inbound_account_id,
                    :outbound_account_id,
                    :sender_display_name,
                    :email_signature_html,
                    :email_signature_text,
                    :auto_reply_enabled,
                    :auto_reply_subject_template,
                    :auto_reply_body_template,
                    :transfer_notification_mode,
                    :transfer_notification_email,
                    :created_at,
                    :updated_at
                )
            ");
            $stmt->execute([
                ':service_center_id'           => $dto->serviceCenterId,
                ':inbound_account_id'          => $dto->inboundAccountId,
                ':outbound_account_id'         => $dto->outboundAccountId,
                ':sender_display_name'         => $displayName,
                ':email_signature_html'        => $dto->emailSignatureHtml,
                ':email_signature_text'        => $dto->emailSignatureText,
                ':auto_reply_enabled'          => $dto->autoReplyEnabled ? 1 : 0,
                ':auto_reply_subject_template' => $dto->autoReplySubjectTemplate,
                ':auto_reply_body_template'    => $dto->autoReplyBodyTemplate,
                ':transfer_notification_mode'  => $dto->transferNotificationMode->value,
                ':transfer_notification_email' => $transferEmail,
                ':created_at'                  => $timestamp,
                ':updated_at'                  => $timestamp,
            ]);
        }

        $profile = $this->findByServiceCenterId($dto->serviceCenterId);
        if ($profile === null) {
            throw new \RuntimeException("MailCenterProfile konnte nach dem Speichern nicht geladen werden.");
        }

        return $profile;
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM `mail_center_profiles` WHERE id = :id");
        return $stmt->execute([':id' => $id]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): MailCenterProfile
    {
        $rawMode = isset($row['transfer_notification_mode']) && is_string($row['transfer_notification_mode'])
            ? trim($row['transfer_notification_mode'])
            : '';
        $transferMode = TransferNotificationMode::tryFrom($rawMode) ?? TransferNotificationMode::AGENTS;
        $transferEmail = isset($row['transfer_notification_email']) && is_string($row['transfer_notification_email']) && trim($row['transfer_notification_email']) !== ''
            ? trim($row['transfer_notification_email'])
            : null;

        return new MailCenterProfile(
            id:                          (int) $row['id'],
            serviceCenterId:             (int) $row['service_center_id'],
            inboundAccountId:            isset($row['inbound_account_id']) ? (int) $row['inbound_account_id'] : null,
            outboundAccountId:           isset($row['outbound_account_id']) ? (int) $row['outbound_account_id'] : null,
            senderDisplayName:           isset($row['sender_display_name']) ? (string) $row['sender_display_name'] : null,
            emailSignatureHtml:          isset($row['email_signature_html']) ? (string) $row['email_signature_html'] : null,
            emailSignatureText:          isset($row['email_signature_text']) ? (string) $row['email_signature_text'] : null,
            autoReplyEnabled:            (bool) $row['auto_reply_enabled'],
            autoReplySubjectTemplate:    isset($row['auto_reply_subject_template']) ? (string) $row['auto_reply_subject_template'] : null,
            autoReplyBodyTemplate:       isset($row['auto_reply_body_template']) ? (string) $row['auto_reply_body_template'] : null,
            createdAt:                   new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:                   new DateTimeImmutable((string) $row['updated_at'], $this->utc),
            serviceCenterName:           isset($row['service_center_name']) ? (string) $row['service_center_name'] : null,
            inboundAccountName:          isset($row['inbound_account_name']) ? (string) $row['inbound_account_name'] : null,
            inboundAccountEmail:         isset($row['inbound_account_email']) ? (string) $row['inbound_account_email'] : null,
            outboundAccountName:         isset($row['outbound_account_name']) ? (string) $row['outbound_account_name'] : null,
            outboundAccountEmail:        isset($row['outbound_account_email']) ? (string) $row['outbound_account_email'] : null,
            transferNotificationMode:    $transferMode,
            transferNotificationEmail:   $transferEmail,
        );
    }
}
