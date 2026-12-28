<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MailAuthCheckMode;
use App\Enums\MailPostProcessAction;
use App\Enums\MailProviderType;
use App\Enums\MailSyncStatus;
use DateTimeImmutable;

final readonly class MailAccount
{
    public function __construct(
        public int $id,
        public string $name,
        public string $emailAddress,
        public string $fromName,
        public MailProviderType $providerType,
        public int $targetServiceCenterId,
        public string $defaultCategory,
        // Microsoft Graph
        public ?string $tenantId,
        public ?string $clientId,
        public ?string $clientSecretEncrypted,
        public ?string $graphMailboxUpn,
        public string $graphFolder,
        public MailPostProcessAction $graphPostAction,
        public ?string $graphArchiveFolder,
        public ?string $cachedAccessTokenEncrypted,
        public ?DateTimeImmutable $tokenExpiresAt,
        // IMAP / SMTP
        public ?string $imapHost,
        public ?int $imapPort,
        public ?string $imapEncryption,
        public ?string $imapUsername,
        public ?string $imapPasswordEncrypted,
        public ?string $smtpHost,
        public ?int $smtpPort,
        public ?string $smtpEncryption,
        public ?string $smtpUsername,
        public ?string $smtpPasswordEncrypted,
        // Steuerung & Status
        public bool $isIngestEnabled,
        public bool $isOutboundEnabled,
        public bool $isDefaultOutbound,
        public bool $importAttachments,
        public ?DateTimeImmutable $lastPolledAt,
        public ?MailSyncStatus $lastPollStatus,
        public ?string $lastPollMessage,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $serviceCenterName = null,
        public MailAuthCheckMode $authCheckMode = MailAuthCheckMode::OFF,
        public ?string $trustedAuthservId = null,
    ) {}

    public function hasClientSecret(): bool
    {
        return !empty($this->clientSecretEncrypted);
    }

    public function hasImapPassword(): bool
    {
        return !empty($this->imapPasswordEncrypted);
    }

    public function hasSmtpPassword(): bool
    {
        return !empty($this->smtpPasswordEncrypted);
    }

    public function hasCachedToken(): bool
    {
        return !empty($this->cachedAccessTokenEncrypted);
    }

    public function isTokenExpired(DateTimeImmutable $nowUtc): bool
    {
        if ($this->tokenExpiresAt === null || empty($this->cachedAccessTokenEncrypted)) {
            return true;
        }

        // Als abgelaufen werten, wenn weniger als 5 Minuten verbleiben
        return $this->tokenExpiresAt->getTimestamp() - $nowUtc->getTimestamp() < 300;
    }

    public function getEffectiveMailboxUpn(): string
    {
        return !empty($this->graphMailboxUpn) ? $this->graphMailboxUpn : $this->emailAddress;
    }

    /**
     * @return array<string, mixed> Revisionssichere Repräsentation ohne Passwörter/Secrets
     */
    public function toArrayWithoutSecrets(): array
    {
        return [
            'id'                       => $this->id,
            'name'                     => $this->name,
            'email_address'            => $this->emailAddress,
            'from_name'                => $this->fromName,
            'provider_type'            => $this->providerType->value,
            'provider_type_label'      => $this->providerType->label(),
            'target_service_center_id' => $this->targetServiceCenterId,
            'service_center_name'      => $this->serviceCenterName,
            'default_category'         => $this->defaultCategory,
            'tenant_id'                => $this->tenantId,
            'client_id'                => $this->clientId,
            'has_client_secret'        => $this->hasClientSecret(),
            'graph_mailbox_upn'        => $this->graphMailboxUpn,
            'graph_folder'             => $this->graphFolder,
            'graph_post_action'        => $this->graphPostAction->value,
            'graph_archive_folder'     => $this->graphArchiveFolder,
            'has_cached_token'         => $this->hasCachedToken(),
            'token_expires_at'         => $this->tokenExpiresAt?->format('Y-m-d H:i:s'),
            'imap_host'                => $this->imapHost,
            'imap_port'                => $this->imapPort,
            'imap_encryption'          => $this->imapEncryption,
            'imap_username'            => $this->imapUsername,
            'has_imap_password'        => $this->hasImapPassword(),
            'smtp_host'                => $this->smtpHost,
            'smtp_port'                => $this->smtpPort,
            'smtp_encryption'          => $this->smtpEncryption,
            'smtp_username'            => $this->smtpUsername,
            'has_smtp_password'        => $this->hasSmtpPassword(),
            'is_ingest_enabled'        => $this->isIngestEnabled,
            'is_outbound_enabled'      => $this->isOutboundEnabled,
            'is_default_outbound'      => $this->isDefaultOutbound,
            'import_attachments'       => $this->importAttachments,
            'auth_check_mode'          => $this->authCheckMode->value,
            'auth_check_mode_label'    => $this->authCheckMode->label(),
            'trusted_authserv_id'      => $this->trustedAuthservId,
            'last_polled_at'           => $this->lastPolledAt?->format('Y-m-d H:i:s'),
            'last_poll_status'         => $this->lastPollStatus?->value,
            'last_poll_status_label'   => $this->lastPollStatus?->label(),
            'last_poll_message'        => $this->lastPollMessage,
            'created_at'               => $this->createdAt->format('Y-m-d H:i:s'),
            'updated_at'               => $this->updatedAt->format('Y-m-d H:i:s'),
        ];
    }
}
