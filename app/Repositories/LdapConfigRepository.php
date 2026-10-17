<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Crypto;
use App\DTOs\SaveLdapConfigDto;
use App\Enums\LdapEncryption;
use App\Enums\LdapSyncStatus;
use App\Models\LdapConfig;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class LdapConfigRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function findConfig(): ?LdapConfig
    {
        $stmt = $this->pdo->query("
            SELECT *
            FROM `ldap_configs`
            ORDER BY `id` ASC
            LIMIT 1
        ");

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function find(int $id): ?LdapConfig
    {
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `ldap_configs`
            WHERE `id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function save(SaveLdapConfigDto $dto, ?int $existingId = null): LdapConfig
    {
        $existing = $existingId !== null ? $this->find($existingId) : $this->findConfig();

        $encryptedPassword = $existing?->bindPasswordEncrypted;
        if ($dto->bindPassword !== null && $dto->bindPassword !== '') {
            $encryptedPassword = Crypto::encrypt($dto->bindPassword);
        }

        $now = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
        $jsonMapping = json_encode($dto->attributeMapping, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($existing !== null) {
            $stmt = $this->pdo->prepare("
                UPDATE `ldap_configs`
                SET `is_enabled` = :is_enabled,
                    `server_name` = :server_name,
                    `host` = :host,
                    `port` = :port,
                    `encryption` = :encryption,
                    `verify_cert` = :verify_cert,
                    `ca_cert_path` = :ca_cert_path,
                    `bind_dn` = :bind_dn,
                    `bind_password_encrypted` = :bind_password_encrypted,
                    `base_dn` = :base_dn,
                    `user_search_filter` = :user_search_filter,
                    `user_sync_filter` = :user_sync_filter,
                    `group_base_dn` = :group_base_dn,
                    `group_search_filter` = :group_search_filter,
                    `group_member_attribute` = :group_member_attribute,
                    `attribute_mapping` = :attribute_mapping,
                    `default_role_id` = :default_role_id,
                    `jit_provisioning` = :jit_provisioning,
                    `sync_on_login` = :sync_on_login,
                    `deactivate_missing_users` = :deactivate_missing_users,
                    `updated_at` = :updated_at
                WHERE `id` = :id
            ");

            $stmt->execute([
                ':is_enabled'               => $dto->isEnabled ? 1 : 0,
                ':server_name'              => $dto->serverName,
                ':host'                     => $dto->host,
                ':port'                     => $dto->port,
                ':encryption'               => $dto->encryption->value,
                ':verify_cert'              => $dto->verifyCert ? 1 : 0,
                ':ca_cert_path'             => $dto->caCertPath,
                ':bind_dn'                  => $dto->bindDn,
                ':bind_password_encrypted'  => $encryptedPassword,
                ':base_dn'                  => $dto->baseDn,
                ':user_search_filter'       => $dto->userSearchFilter,
                ':user_sync_filter'         => $dto->userSyncFilter,
                ':group_base_dn'            => $dto->groupBaseDn,
                ':group_search_filter'      => $dto->groupSearchFilter,
                ':group_member_attribute'   => $dto->groupMemberAttribute,
                ':attribute_mapping'        => $jsonMapping,
                ':default_role_id'          => $dto->defaultRoleId,
                ':jit_provisioning'         => $dto->jitProvisioning ? 1 : 0,
                ':sync_on_login'            => $dto->syncOnLogin ? 1 : 0,
                ':deactivate_missing_users' => $dto->deactivateMissingUsers ? 1 : 0,
                ':updated_at'               => $now,
                ':id'                       => $existing->id,
            ]);

            return $this->find($existing->id) ?? throw new \RuntimeException('Failed to reload updated LDAP config.');
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `ldap_configs` (
                `is_enabled`, `server_name`, `host`, `port`, `encryption`,
                `verify_cert`, `ca_cert_path`, `bind_dn`, `bind_password_encrypted`,
                `base_dn`, `user_search_filter`, `user_sync_filter`,
                `group_base_dn`, `group_search_filter`, `group_member_attribute`,
                `attribute_mapping`, `default_role_id`, `jit_provisioning`,
                `sync_on_login`, `deactivate_missing_users`, `created_at`, `updated_at`
            ) VALUES (
                :is_enabled, :server_name, :host, :port, :encryption,
                :verify_cert, :ca_cert_path, :bind_dn, :bind_password_encrypted,
                :base_dn, :user_search_filter, :user_sync_filter,
                :group_base_dn, :group_search_filter, :group_member_attribute,
                :attribute_mapping, :default_role_id, :jit_provisioning,
                :sync_on_login, :deactivate_missing_users, :created_at, :updated_at
            )
        ");

        $stmt->execute([
            ':is_enabled'               => $dto->isEnabled ? 1 : 0,
            ':server_name'              => $dto->serverName,
            ':host'                     => $dto->host,
            ':port'                     => $dto->port,
            ':encryption'               => $dto->encryption->value,
            ':verify_cert'              => $dto->verifyCert ? 1 : 0,
            ':ca_cert_path'             => $dto->caCertPath,
            ':bind_dn'                  => $dto->bindDn,
            ':bind_password_encrypted'  => $encryptedPassword,
            ':base_dn'                  => $dto->baseDn,
            ':user_search_filter'       => $dto->userSearchFilter,
            ':user_sync_filter'         => $dto->userSyncFilter,
            ':group_base_dn'            => $dto->groupBaseDn,
            ':group_search_filter'      => $dto->groupSearchFilter,
            ':group_member_attribute'   => $dto->groupMemberAttribute,
            ':attribute_mapping'        => $jsonMapping,
            ':default_role_id'          => $dto->defaultRoleId,
            ':jit_provisioning'         => $dto->jitProvisioning ? 1 : 0,
            ':sync_on_login'            => $dto->syncOnLogin ? 1 : 0,
            ':deactivate_missing_users' => $dto->deactivateMissingUsers ? 1 : 0,
            ':created_at'               => $now,
            ':updated_at'               => $now,
        ]);

        $newId = (int) $this->pdo->lastInsertId();
        return $this->find($newId) ?? throw new \RuntimeException('Failed to fetch newly created LDAP config.');
    }

    public function updateSyncStatus(
        int $id,
        LdapSyncStatus $status,
        ?string $message,
        DateTimeImmutable $syncedAt
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE `ldap_configs`
            SET `last_sync_at` = :last_sync_at,
                `last_sync_status` = :last_sync_status,
                `last_sync_message` = :last_sync_message
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':last_sync_at'      => $syncedAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':last_sync_status'  => $status->value,
            ':last_sync_message' => $message,
            ':id'                => $id,
        ]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): LdapConfig
    {
        $mapping = [];
        if (!empty($row['attribute_mapping'])) {
            $decoded = json_decode((string) $row['attribute_mapping'], true);
            if (is_array($decoded)) {
                $mapping = $decoded;
            }
        }

        return new LdapConfig(
            id:                     (int) $row['id'],
            isEnabled:              (bool) $row['is_enabled'],
            serverName:             (string) $row['server_name'],
            host:                   (string) $row['host'],
            port:                   (int) $row['port'],
            encryption:             LdapEncryption::tryFrom((string) $row['encryption']) ?? LdapEncryption::LDAPS,
            verifyCert:             (bool) $row['verify_cert'],
            caCertPath:             isset($row['ca_cert_path']) && $row['ca_cert_path'] !== '' ? (string) $row['ca_cert_path'] : null,
            bindDn:                 isset($row['bind_dn']) && $row['bind_dn'] !== '' ? (string) $row['bind_dn'] : null,
            bindPasswordEncrypted:  isset($row['bind_password_encrypted']) && $row['bind_password_encrypted'] !== '' ? (string) $row['bind_password_encrypted'] : null,
            baseDn:                 (string) $row['base_dn'],
            userSearchFilter:       (string) $row['user_search_filter'],
            userSyncFilter:         (string) $row['user_sync_filter'],
            groupBaseDn:            isset($row['group_base_dn']) && $row['group_base_dn'] !== '' ? (string) $row['group_base_dn'] : null,
            groupSearchFilter:      (string) $row['group_search_filter'],
            groupMemberAttribute:   (string) $row['group_member_attribute'],
            attributeMapping:       $mapping,
            defaultRoleId:          (int) $row['default_role_id'],
            jitProvisioning:        (bool) $row['jit_provisioning'],
            syncOnLogin:            (bool) $row['sync_on_login'],
            deactivateMissingUsers: (bool) $row['deactivate_missing_users'],
            lastSyncAt:             !empty($row['last_sync_at']) ? new DateTimeImmutable((string) $row['last_sync_at'], $this->utc) : null,
            lastSyncStatus:         !empty($row['last_sync_status']) ? LdapSyncStatus::tryFrom((string) $row['last_sync_status']) : null,
            lastSyncMessage:        isset($row['last_sync_message']) && $row['last_sync_message'] !== '' ? (string) $row['last_sync_message'] : null,
            createdAt:              new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:              new DateTimeImmutable((string) $row['updated_at'], $this->utc),
        );
    }
}
