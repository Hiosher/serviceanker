<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\CreateIrmProvisioningConnectorDto;
use App\DTOs\UpdateInternalServiceAnkerConnectorDto;
use App\DTOs\UpdateIrmProvisioningConnectorDto;
use App\Enums\IrmConnectorType;
use App\Models\IrmProvisioningConnector;
use DateTimeImmutable;
use PDO;

class IrmProvisioningConnectorRepository
{
    public function __construct(
        private PDO $pdo,
    ) {}

    /**
     * @return list<IrmProvisioningConnector>
     */
    public function findAll(?int $ciId = null, bool $onlyActive = false): array
    {
        $sql = "
            SELECT c.*,
                   ci.name AS ci_name,
                   ci.ci_number AS ci_number,
                   (SELECT COUNT(*) FROM irm_entitlements e WHERE e.provisioning_connector_id = c.id) AS entitlements_count
            FROM irm_provisioning_connectors c
            LEFT JOIN configuration_items ci ON c.ci_id = ci.id
            WHERE 1 = 1
        ";
        $params = [];

        if ($ciId !== null && $ciId > 0) {
            $sql .= " AND (c.ci_id = :ci_id OR (c.ci_id IS NULL AND c.is_system = 0))";
            $params[':ci_id'] = $ciId;
        }
        if ($onlyActive) {
            $sql .= " AND c.is_active = 1";
        }

        $sql .= " ORDER BY c.is_system DESC, CASE WHEN c.ci_id IS NULL THEN 1 ELSE 0 END ASC, ci.name ASC, c.name ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmProvisioningConnector::fromDatabaseRow($r), $rows);
    }

    /**
     * Liefert den fest eingebauten ServiceAnker-System-Konnektor (Singleton, F-124).
     */
    public function findInternalServiceAnker(): ?IrmProvisioningConnector
    {
        $stmt = $this->pdo->prepare("
            SELECT c.*,
                   ci.name AS ci_name,
                   ci.ci_number AS ci_number,
                   (SELECT COUNT(*) FROM irm_entitlements e WHERE e.provisioning_connector_id = c.id) AS entitlements_count
            FROM irm_provisioning_connectors c
            LEFT JOIN configuration_items ci ON c.ci_id = ci.id
            WHERE c.connector_type = :connector_type
            ORDER BY c.is_system DESC, c.id ASC
            LIMIT 1
        ");
        $stmt->execute([':connector_type' => IrmConnectorType::INTERNAL_SERVICEANKER->value]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? IrmProvisioningConnector::fromDatabaseRow($row) : null;
    }

    /**
     * Liefert alle Konnektoren, die direkt an ein bestimmtes CI gebunden sind (für CMDB-Detailansicht).
     *
     * @return list<IrmProvisioningConnector>
     */
    public function findDirectlyBoundToCi(int $ciId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT c.*,
                   ci.name AS ci_name,
                   ci.ci_number AS ci_number,
                   (SELECT COUNT(*) FROM irm_entitlements e WHERE e.provisioning_connector_id = c.id) AS entitlements_count
            FROM irm_provisioning_connectors c
            LEFT JOIN configuration_items ci ON c.ci_id = ci.id
            WHERE c.ci_id = :ci_id
            ORDER BY c.is_system DESC, c.is_active DESC, c.name ASC
        ");
        $stmt->execute([':ci_id' => $ciId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmProvisioningConnector::fromDatabaseRow($r), $rows);
    }

    public function findById(int $id): ?IrmProvisioningConnector
    {
        $stmt = $this->pdo->prepare("
            SELECT c.*,
                   ci.name AS ci_name,
                   ci.ci_number AS ci_number,
                   (SELECT COUNT(*) FROM irm_entitlements e WHERE e.provisioning_connector_id = c.id) AS entitlements_count
            FROM irm_provisioning_connectors c
            LEFT JOIN configuration_items ci ON c.ci_id = ci.id
            WHERE c.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? IrmProvisioningConnector::fromDatabaseRow($row) : null;
    }

    /**
     * Ermittelt den ersten aktiven Konnektor für ein CI (standardmäßig Webhook-Konnektor).
     */
    public function findActiveForCi(int $ciId, ?IrmConnectorType $connectorType = IrmConnectorType::WEBHOOK): ?IrmProvisioningConnector
    {
        $sql = "
            SELECT c.*,
                   ci.name AS ci_name,
                   ci.ci_number AS ci_number,
                   (SELECT COUNT(*) FROM irm_entitlements e WHERE e.provisioning_connector_id = c.id) AS entitlements_count
            FROM irm_provisioning_connectors c
            LEFT JOIN configuration_items ci ON c.ci_id = ci.id
            WHERE c.ci_id = :ci_id
              AND c.is_active = 1
        ";
        $params = [':ci_id' => $ciId];
        if ($connectorType !== null) {
            $sql .= " AND c.connector_type = :connector_type";
            $params[':connector_type'] = $connectorType->value;
        }
        $sql .= " ORDER BY c.id ASC LIMIT 1";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? IrmProvisioningConnector::fromDatabaseRow($row) : null;
    }

    public function insert(CreateIrmProvisioningConnectorDto $dto, ?string $encryptedSecret): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO irm_provisioning_connectors
                (name, connector_type, ci_id, target_url, http_method, auth_type, auth_header_name, auth_secret_encrypted,
                 timeout_seconds, is_active, is_system, created_at, updated_at)
            VALUES
                (:name, :connector_type, :ci_id, :target_url, :http_method, :auth_type, :auth_header_name, :auth_secret_encrypted,
                 :timeout_seconds, :is_active, 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':name'                  => trim($dto->name),
            ':connector_type'        => IrmConnectorType::WEBHOOK->value,
            ':ci_id'                 => $dto->ciId,
            ':target_url'            => trim($dto->targetUrl),
            ':http_method'           => strtoupper(trim($dto->httpMethod)),
            ':auth_type'             => $dto->authType->value,
            ':auth_header_name'      => $dto->authHeaderName !== null && trim($dto->authHeaderName) !== '' ? trim($dto->authHeaderName) : null,
            ':auth_secret_encrypted' => $encryptedSecret,
            ':timeout_seconds'       => max(2, min(30, $dto->timeoutSeconds)),
            ':is_active'             => $dto->isActive ? 1 : 0,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(UpdateIrmProvisioningConnectorDto $dto, ?string $encryptedSecret): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE irm_provisioning_connectors
            SET name = :name,
                ci_id = :ci_id,
                target_url = :target_url,
                http_method = :http_method,
                auth_type = :auth_type,
                auth_header_name = :auth_header_name,
                auth_secret_encrypted = :auth_secret_encrypted,
                timeout_seconds = :timeout_seconds,
                is_active = :is_active,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
              AND is_system = 0
        ");
        $stmt->execute([
            ':id'                    => $dto->id,
            ':name'                  => trim($dto->name),
            ':ci_id'                 => $dto->ciId,
            ':target_url'            => trim($dto->targetUrl),
            ':http_method'           => strtoupper(trim($dto->httpMethod)),
            ':auth_type'             => $dto->authType->value,
            ':auth_header_name'      => $dto->authHeaderName !== null && trim($dto->authHeaderName) !== '' ? trim($dto->authHeaderName) : null,
            ':auth_secret_encrypted' => $encryptedSecret,
            ':timeout_seconds'       => max(2, min(30, $dto->timeoutSeconds)),
            ':is_active'             => $dto->isActive ? 1 : 0,
        ]);
    }

    public function updateInternalSystemConnector(UpdateInternalServiceAnkerConnectorDto $dto): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE irm_provisioning_connectors
            SET name = :name,
                ci_id = :ci_id,
                is_active = :is_active,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
              AND connector_type = :connector_type
        ");
        $stmt->execute([
            ':id'             => $dto->id,
            ':name'           => trim($dto->name),
            ':ci_id'          => $dto->ciId,
            ':is_active'      => $dto->isActive ? 1 : 0,
            ':connector_type' => IrmConnectorType::INTERNAL_SERVICEANKER->value,
        ]);
    }

    public function toggleActive(int $id, bool $isActive): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE irm_provisioning_connectors
            SET is_active = :is_active,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'        => $id,
            ':is_active' => $isActive ? 1 : 0,
        ]);
    }

    public function recordTestResult(int $id, string $status, ?string $message, DateTimeImmutable $testedAtUtc): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE irm_provisioning_connectors
            SET last_tested_at = :tested_at,
                last_test_status = :status,
                last_test_message = :message,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'        => $id,
            ':tested_at' => $testedAtUtc->format('Y-m-d H:i:s'),
            ':status'    => $status,
            ':message'   => $message !== null ? substr($message, 0, 1000) : null,
        ]);
    }

    public function delete(int $id): void
    {
        // Multi-DBMS-sicher (SQL Server nutzt ON DELETE NO ACTION): Referenzen vorab lösen
        $detach = $this->pdo->prepare("
            UPDATE irm_entitlements
            SET provisioning_connector_id = NULL,
                updated_at = CURRENT_TIMESTAMP
            WHERE provisioning_connector_id = :id
        ");
        $detach->execute([':id' => $id]);

        $stmt = $this->pdo->prepare("DELETE FROM irm_provisioning_connectors WHERE id = :id AND is_system = 0");
        $stmt->execute([':id' => $id]);
    }
}
