<?php

declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\SaveOidcConfigDto;
use App\Models\OidcConfig;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class OidcConfigRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function get(): ?OidcConfig
    {
        $stmt = $this->pdo->query("
            SELECT 
                c.*,
                r.`name` AS `default_role_name`
            FROM `oidc_configs` c
            LEFT JOIN `roles` r ON r.`id` = c.`default_role_id`
            ORDER BY c.`id` ASC
            LIMIT 1
        ");

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        return $this->hydrate($row);
    }

    public function save(SaveOidcConfigDto $dto, ?string $encryptedSecret): OidcConfig
    {
        $existing = $this->get();
        $claimMappingJson = json_encode($dto->claimMapping, JSON_THROW_ON_ERROR);
        $enforceMfaRolesJson = json_encode($dto->enforceMfaRoles, JSON_THROW_ON_ERROR);
        $secretToSave = $encryptedSecret ?? ($existing !== null ? $existing->clientSecretEncrypted : '');

        if ($existing === null) {
            $stmt = $this->pdo->prepare("
                INSERT INTO `oidc_configs` (
                    `provider_name`,
                    `is_enabled`,
                    `discovery_url`,
                    `client_id`,
                    `client_secret_encrypted`,
                    `scopes`,
                    `claim_mapping`,
                    `default_role_id`,
                    `enforce_mfa_roles`
                ) VALUES (
                    :provider_name,
                    :is_enabled,
                    :discovery_url,
                    :client_id,
                    :client_secret_encrypted,
                    :scopes,
                    :claim_mapping,
                    :default_role_id,
                    :enforce_mfa_roles
                )
            ");
            $stmt->execute([
                ':provider_name'            => $dto->providerName,
                ':is_enabled'               => $dto->isEnabled ? 1 : 0,
                ':discovery_url'            => $dto->discoveryUrl,
                ':client_id'                => $dto->clientId,
                ':client_secret_encrypted'  => $secretToSave,
                ':scopes'                   => $dto->scopes,
                ':claim_mapping'            => $claimMappingJson,
                ':default_role_id'          => $dto->defaultRoleId,
                ':enforce_mfa_roles'        => $enforceMfaRolesJson,
            ]);
        } else {
            $stmt = $this->pdo->prepare("
                UPDATE `oidc_configs`
                SET `provider_name`            = :provider_name,
                    `is_enabled`               = :is_enabled,
                    `discovery_url`            = :discovery_url,
                    `client_id`                = :client_id,
                    `client_secret_encrypted`  = :client_secret_encrypted,
                    `scopes`                   = :scopes,
                    `claim_mapping`            = :claim_mapping,
                    `default_role_id`          = :default_role_id,
                    `enforce_mfa_roles`        = :enforce_mfa_roles
                WHERE `id` = :id
            ");
            $stmt->execute([
                ':provider_name'            => $dto->providerName,
                ':is_enabled'               => $dto->isEnabled ? 1 : 0,
                ':discovery_url'            => $dto->discoveryUrl,
                ':client_id'                => $dto->clientId,
                ':client_secret_encrypted'  => $secretToSave,
                ':scopes'                   => $dto->scopes,
                ':claim_mapping'            => $claimMappingJson,
                ':default_role_id'          => $dto->defaultRoleId,
                ':enforce_mfa_roles'        => $enforceMfaRolesJson,
                ':id'                       => $existing->id,
            ]);
        }

        return $this->get() ?? throw new \RuntimeException('OIDC-Konfiguration konnte nicht geladen werden.');
    }

    public function updateEnabled(bool $isEnabled): void
    {
        $stmt = $this->pdo->prepare("UPDATE `oidc_configs` SET `is_enabled` = :enabled");
        $stmt->execute([':enabled' => $isEnabled ? 1 : 0]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): OidcConfig
    {
        $claimMapping = [];
        if (!empty($row['claim_mapping'])) {
            $decoded = json_decode((string) $row['claim_mapping'], true);
            if (is_array($decoded)) {
                $claimMapping = $decoded;
            }
        }

        $enforceMfaRoles = [];
        if (!empty($row['enforce_mfa_roles'])) {
            $decoded = json_decode((string) $row['enforce_mfa_roles'], true);
            if (is_array($decoded)) {
                $enforceMfaRoles = $decoded;
            }
        }

        return new OidcConfig(
            id:                    (int) $row['id'],
            providerName:          (string) ($row['provider_name'] ?? 'Enterprise SSO'),
            isEnabled:             (bool) ($row['is_enabled'] ?? false),
            discoveryUrl:          (string) ($row['discovery_url'] ?? ''),
            clientId:              (string) ($row['client_id'] ?? ''),
            clientSecretEncrypted: (string) ($row['client_secret_encrypted'] ?? ''),
            scopes:                (string) ($row['scopes'] ?? 'openid profile email'),
            claimMapping:          $claimMapping,
            defaultRoleId:         (int) ($row['default_role_id'] ?? 0),
            defaultRoleName:       isset($row['default_role_name']) ? (string) $row['default_role_name'] : null,
            enforceMfaRoles:       $enforceMfaRoles,
            createdAt:             new DateTimeImmutable((string) ($row['created_at'] ?? 'now'), $this->utc),
            updatedAt:             new DateTimeImmutable((string) ($row['updated_at'] ?? 'now'), $this->utc),
        );
    }
}

