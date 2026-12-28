<?php

declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\SaveMailAccountDto;
use App\Enums\MailAuthCheckMode;
use App\Enums\MailPostProcessAction;
use App\Enums\MailProviderType;
use App\Enums\MailSyncStatus;
use App\Models\MailAccount;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class MailAccountRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function findById(int $id): ?MailAccount
    {
        $stmt = $this->pdo->prepare("
            SELECT ma.*, sc.name AS service_center_name
            FROM `mail_accounts` ma
            LEFT JOIN `service_centers` sc ON ma.target_service_center_id = sc.id
            WHERE ma.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findByEmail(string $email): ?MailAccount
    {
        $stmt = $this->pdo->prepare("
            SELECT ma.*, sc.name AS service_center_name
            FROM `mail_accounts` ma
            LEFT JOIN `service_centers` sc ON ma.target_service_center_id = sc.id
            WHERE LOWER(ma.email_address) = LOWER(:email)
            LIMIT 1
        ");
        $stmt->execute([':email' => trim($email)]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * @return list<MailAccount>
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->query("
            SELECT ma.*, sc.name AS service_center_name
            FROM `mail_accounts` ma
            LEFT JOIN `service_centers` sc ON ma.target_service_center_id = sc.id
            ORDER BY ma.id ASC
        ");

        $accounts = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $accounts[] = $this->hydrate($row);
        }

        return $accounts;
    }

    /**
     * @return list<MailAccount>
     */
    public function findAllActiveForIngest(): array
    {
        $stmt = $this->pdo->query("
            SELECT ma.*, sc.name AS service_center_name
            FROM `mail_accounts` ma
            LEFT JOIN `service_centers` sc ON ma.target_service_center_id = sc.id
            WHERE ma.is_ingest_enabled = 1
            ORDER BY ma.id ASC
        ");

        $accounts = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $accounts[] = $this->hydrate($row);
        }

        return $accounts;
    }

    public function findOutboundAccountForServiceCenter(int $serviceCenterId): ?MailAccount
    {
        $stmt = $this->pdo->prepare("
            SELECT ma.*, sc.name AS service_center_name
            FROM `mail_accounts` ma
            LEFT JOIN `service_centers` sc ON ma.target_service_center_id = sc.id
            WHERE ma.target_service_center_id = :sc_id
              AND ma.is_outbound_enabled = 1
            ORDER BY ma.is_default_outbound DESC, ma.id ASC
            LIMIT 1
        ");
        $stmt->execute([':sc_id' => $serviceCenterId]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findDefaultOutboundAccount(): ?MailAccount
    {
        $stmt = $this->pdo->query("
            SELECT ma.*, sc.name AS service_center_name
            FROM `mail_accounts` ma
            LEFT JOIN `service_centers` sc ON ma.target_service_center_id = sc.id
            WHERE ma.is_default_outbound = 1
              AND ma.is_outbound_enabled = 1
            ORDER BY ma.id ASC
            LIMIT 1
        ");

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * @return array{client_secret_encrypted: ?string, imap_password_encrypted: ?string, smtp_password_encrypted: ?string, cached_access_token_encrypted: ?string, token_expires_at: ?string}|null
     */
    public function findRawSecretsById(int $id): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT client_secret_encrypted, imap_password_encrypted, smtp_password_encrypted,
                   cached_access_token_encrypted, token_expires_at
            FROM `mail_accounts`
            WHERE id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function insert(
        SaveMailAccountDto $dto,
        ?string $encryptedClientSecret,
        ?string $encryptedImapPass,
        ?string $encryptedSmtpPass,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `mail_accounts` (
                name, email_address, from_name, provider_type,
                target_service_center_id, default_category,
                tenant_id, client_id, client_secret_encrypted,
                graph_mailbox_upn, graph_folder, graph_post_action, graph_archive_folder,
                imap_host, imap_port, imap_encryption, imap_username, imap_password_encrypted,
                smtp_host, smtp_port, smtp_encryption, smtp_username, smtp_password_encrypted,
                is_ingest_enabled, is_outbound_enabled, is_default_outbound, import_attachments,
                auth_check_mode, trusted_authserv_id
            ) VALUES (
                :name, :email_address, :from_name, :provider_type,
                :target_service_center_id, :default_category,
                :tenant_id, :client_id, :client_secret_encrypted,
                :graph_mailbox_upn, :graph_folder, :graph_post_action, :graph_archive_folder,
                :imap_host, :imap_port, :imap_encryption, :imap_username, :imap_password_encrypted,
                :smtp_host, :smtp_port, :smtp_encryption, :smtp_username, :smtp_password_encrypted,
                :is_ingest_enabled, :is_outbound_enabled, :is_default_outbound, :import_attachments,
                :auth_check_mode, :trusted_authserv_id
            )
        ");

        $stmt->execute([
            ':name'                     => $dto->name,
            ':email_address'            => strtolower(trim($dto->emailAddress)),
            ':from_name'                => $dto->fromName,
            ':provider_type'            => $dto->providerType->value,
            ':target_service_center_id' => $dto->targetServiceCenterId,
            ':default_category'         => $dto->defaultCategory,
            ':tenant_id'                => $dto->tenantId,
            ':client_id'                => $dto->clientId,
            ':client_secret_encrypted'  => $encryptedClientSecret,
            ':graph_mailbox_upn'        => $dto->graphMailboxUpn,
            ':graph_folder'             => $dto->graphFolder,
            ':graph_post_action'        => $dto->graphPostAction->value,
            ':graph_archive_folder'     => $dto->graphArchiveFolder,
            ':imap_host'                => $dto->imapHost,
            ':imap_port'                => $dto->imapPort,
            ':imap_encryption'          => $dto->imapEncryption,
            ':imap_username'            => $dto->imapUsername,
            ':imap_password_encrypted'  => $encryptedImapPass,
            ':smtp_host'                => $dto->smtpHost,
            ':smtp_port'                => $dto->smtpPort,
            ':smtp_encryption'          => $dto->smtpEncryption,
            ':smtp_username'            => $dto->smtpUsername,
            ':smtp_password_encrypted'  => $encryptedSmtpPass,
            ':is_ingest_enabled'        => $dto->isIngestEnabled ? 1 : 0,
            ':is_outbound_enabled'      => $dto->isOutboundEnabled ? 1 : 0,
            ':is_default_outbound'      => $dto->isDefaultOutbound ? 1 : 0,
            ':import_attachments'       => $dto->importAttachments ? 1 : 0,
            ':auth_check_mode'          => $dto->authCheckMode->value,
            ':trusted_authserv_id'      => $dto->trustedAuthservId !== null && trim($dto->trustedAuthservId) !== '' ? strtolower(trim($dto->trustedAuthservId)) : null,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(
        int $id,
        SaveMailAccountDto $dto,
        ?string $encryptedClientSecret,
        ?string $encryptedImapPass,
        ?string $encryptedSmtpPass,
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE `mail_accounts`
            SET name                     = :name,
                email_address            = :email_address,
                from_name                = :from_name,
                provider_type            = :provider_type,
                target_service_center_id = :target_service_center_id,
                default_category         = :default_category,
                tenant_id                = :tenant_id,
                client_id                = :client_id,
                client_secret_encrypted  = :client_secret_encrypted,
                graph_mailbox_upn        = :graph_mailbox_upn,
                graph_folder             = :graph_folder,
                graph_post_action        = :graph_post_action,
                graph_archive_folder     = :graph_archive_folder,
                imap_host                = :imap_host,
                imap_port                = :imap_port,
                imap_encryption          = :imap_encryption,
                imap_username            = :imap_username,
                imap_password_encrypted  = :imap_password_encrypted,
                smtp_host                = :smtp_host,
                smtp_port                = :smtp_port,
                smtp_encryption          = :smtp_encryption,
                smtp_username            = :smtp_username,
                smtp_password_encrypted  = :smtp_password_encrypted,
                is_ingest_enabled        = :is_ingest_enabled,
                is_outbound_enabled      = :is_outbound_enabled,
                is_default_outbound      = :is_default_outbound,
                import_attachments       = :import_attachments,
                auth_check_mode          = :auth_check_mode,
                trusted_authserv_id      = :trusted_authserv_id
            WHERE id = :id
        ");

        $stmt->execute([
            ':id'                       => $id,
            ':name'                     => $dto->name,
            ':email_address'            => strtolower(trim($dto->emailAddress)),
            ':from_name'                => $dto->fromName,
            ':provider_type'            => $dto->providerType->value,
            ':target_service_center_id' => $dto->targetServiceCenterId,
            ':default_category'         => $dto->defaultCategory,
            ':tenant_id'                => $dto->tenantId,
            ':client_id'                => $dto->clientId,
            ':client_secret_encrypted'  => $encryptedClientSecret,
            ':graph_mailbox_upn'        => $dto->graphMailboxUpn,
            ':graph_folder'             => $dto->graphFolder,
            ':graph_post_action'        => $dto->graphPostAction->value,
            ':graph_archive_folder'     => $dto->graphArchiveFolder,
            ':imap_host'                => $dto->imapHost,
            ':imap_port'                => $dto->imapPort,
            ':imap_encryption'          => $dto->imapEncryption,
            ':imap_username'            => $dto->imapUsername,
            ':imap_password_encrypted'  => $encryptedImapPass,
            ':smtp_host'                => $dto->smtpHost,
            ':smtp_port'                => $dto->smtpPort,
            ':smtp_encryption'          => $dto->smtpEncryption,
            ':smtp_username'            => $dto->smtpUsername,
            ':smtp_password_encrypted'  => $encryptedSmtpPass,
            ':is_ingest_enabled'        => $dto->isIngestEnabled ? 1 : 0,
            ':is_outbound_enabled'      => $dto->isOutboundEnabled ? 1 : 0,
            ':is_default_outbound'      => $dto->isDefaultOutbound ? 1 : 0,
            ':import_attachments'       => $dto->importAttachments ? 1 : 0,
            ':auth_check_mode'          => $dto->authCheckMode->value,
            ':trusted_authserv_id'      => $dto->trustedAuthservId !== null && trim($dto->trustedAuthservId) !== '' ? strtolower(trim($dto->trustedAuthservId)) : null,
        ]);
    }

    public function updateCachedToken(int $id, string $encryptedToken, DateTimeImmutable $expiresAtUtc): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `mail_accounts`
            SET cached_access_token_encrypted = :token,
                token_expires_at              = :expires_at
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'         => $id,
            ':token'      => $encryptedToken,
            ':expires_at' => $expiresAtUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    public function clearCachedToken(int $id): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `mail_accounts`
            SET cached_access_token_encrypted = NULL,
                token_expires_at              = NULL
            WHERE id = :id
        ");
        $stmt->execute([':id' => $id]);
    }

    public function updatePollStatus(int $id, MailSyncStatus $status, string $message, DateTimeImmutable $polledAtUtc): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `mail_accounts`
            SET last_polled_at    = :polled_at,
                last_poll_status  = :status,
                last_poll_message = :message
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'        => $id,
            ':polled_at' => $polledAtUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':status'    => $status->value,
            ':message'   => $message,
        ]);
    }

    public function toggleActive(int $id, string $field): void
    {
        $column = match ($field) {
            'is_ingest_enabled'   => 'is_ingest_enabled',
            'is_outbound_enabled' => 'is_outbound_enabled',
            'is_default_outbound' => 'is_default_outbound',
            default               => 'is_ingest_enabled',
        };

        $stmt = $this->pdo->prepare("
            UPDATE `mail_accounts`
            SET `{$column}` = CASE WHEN `{$column}` = 1 THEN 0 ELSE 1 END
            WHERE id = :id
        ");
        $stmt->execute([':id' => $id]);
    }

    public function resetDefaultOutboundExcept(int $exceptId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `mail_accounts`
            SET is_default_outbound = 0
            WHERE id != :id
        ");
        $stmt->execute([':id' => $exceptId]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM `mail_accounts` WHERE id = :id");
        $stmt->execute([':id' => $id]);
    }

    /**
     * @return list<string> Alle konfigurierten Adressen und UPNs zur Loop-Protection
     */
    public function getAllConfiguredEmailAddresses(): array
    {
        $stmt = $this->pdo->query("
            SELECT DISTINCT email_address, graph_mailbox_upn
            FROM `mail_accounts`
        ");

        $addresses = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!empty($row['email_address'])) {
                $addresses[] = strtolower(trim((string) $row['email_address']));
            }
            if (!empty($row['graph_mailbox_upn'])) {
                $addresses[] = strtolower(trim((string) $row['graph_mailbox_upn']));
            }
        }

        return array_values(array_unique($addresses));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): MailAccount
    {
        $providerType = MailProviderType::tryFrom((string) ($row['provider_type'] ?? ''))
            ?? MailProviderType::MS_GRAPH;

        $graphPostAction = MailPostProcessAction::tryFrom((string) ($row['graph_post_action'] ?? ''))
            ?? MailPostProcessAction::MARK_READ;

        $lastPollStatus = !empty($row['last_poll_status'])
            ? MailSyncStatus::tryFrom((string) $row['last_poll_status'])
            : null;

        $tokenExpiresAt = !empty($row['token_expires_at'])
            ? new DateTimeImmutable((string) $row['token_expires_at'], $this->utc)
            : null;

        $lastPolledAt = !empty($row['last_polled_at'])
            ? new DateTimeImmutable((string) $row['last_polled_at'], $this->utc)
            : null;

        $graphFolder = (string) ($row['graph_folder'] ?? $row['graph_inbox_folder'] ?? $row['graph_Step_folder'] ?? 'Inbox');

        return new MailAccount(
            id:                         (int) $row['id'],
            name:                       (string) $row['name'],
            emailAddress:               (string) $row['email_address'],
            fromName:                   (string) ($row['from_name'] ?? 'ServiceAnker Service Desk'),
            providerType:               $providerType,
            targetServiceCenterId:      (int) ($row['target_service_center_id'] ?? 1),
            defaultCategory:            (string) ($row['default_category'] ?? 'E-Mail & Kommunikation'),
            tenantId:                   isset($row['tenant_id']) ? (string) $row['tenant_id'] : null,
            clientId:                   isset($row['client_id']) ? (string) $row['client_id'] : null,
            clientSecretEncrypted:      isset($row['client_secret_encrypted']) ? (string) $row['client_secret_encrypted'] : null,
            graphMailboxUpn:            isset($row['graph_mailbox_upn']) ? (string) $row['graph_mailbox_upn'] : null,
            graphFolder:                $graphFolder !== '' ? $graphFolder : 'Inbox',
            graphPostAction:            $graphPostAction,
            graphArchiveFolder:         isset($row['graph_archive_folder']) ? (string) $row['graph_archive_folder'] : 'Archive',
            cachedAccessTokenEncrypted: isset($row['cached_access_token_encrypted']) ? (string) $row['cached_access_token_encrypted'] : null,
            tokenExpiresAt:             $tokenExpiresAt,
            imapHost:                   isset($row['imap_host']) ? (string) $row['imap_host'] : null,
            imapPort:                   isset($row['imap_port']) ? (int) $row['imap_port'] : 993,
            imapEncryption:             isset($row['imap_encryption']) ? (string) $row['imap_encryption'] : 'ssl',
            imapUsername:               isset($row['imap_username']) ? (string) $row['imap_username'] : null,
            imapPasswordEncrypted:      isset($row['imap_password_encrypted']) ? (string) $row['imap_password_encrypted'] : null,
            smtpHost:                   isset($row['smtp_host']) ? (string) $row['smtp_host'] : null,
            smtpPort:                   isset($row['smtp_port']) ? (int) $row['smtp_port'] : 587,
            smtpEncryption:             isset($row['smtp_encryption']) ? (string) $row['smtp_encryption'] : 'starttls',
            smtpUsername:               isset($row['smtp_username']) ? (string) $row['smtp_username'] : null,
            smtpPasswordEncrypted:      isset($row['smtp_password_encrypted']) ? (string) $row['smtp_password_encrypted'] : null,
            isIngestEnabled:            (bool) ($row['is_ingest_enabled'] ?? 1),
            isOutboundEnabled:          (bool) ($row['is_outbound_enabled'] ?? 1),
            isDefaultOutbound:          (bool) ($row['is_default_outbound'] ?? 0),
            importAttachments:          (bool) ($row['import_attachments'] ?? 1),
            lastPolledAt:               $lastPolledAt,
            lastPollStatus:             $lastPollStatus,
            lastPollMessage:            isset($row['last_poll_message']) ? (string) $row['last_poll_message'] : null,
            createdAt:                  new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:                  new DateTimeImmutable((string) $row['updated_at'], $this->utc),
            serviceCenterName:          isset($row['service_center_name']) ? (string) $row['service_center_name'] : null,
            authCheckMode:              MailAuthCheckMode::tryFrom((string) ($row['auth_check_mode'] ?? 'off')) ?? MailAuthCheckMode::OFF,
            trustedAuthservId:          isset($row['trusted_authserv_id']) && trim((string) $row['trusted_authserv_id']) !== '' ? (string) $row['trusted_authserv_id'] : null,
        );
    }
}
