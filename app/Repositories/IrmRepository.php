<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\CreateCertificationCampaignDto;
use App\DTOs\CreateIrmEntitlementDto;
use App\DTOs\CreateOrgPositionDto;
use App\DTOs\UpdateIrmEntitlementDto;
use App\DTOs\UpdateOrgPositionDto;
use App\Enums\IrmAssignmentType;
use App\Enums\IrmCampaignStatus;
use App\Enums\IrmDecision;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmQueueAction;
use App\Enums\IrmQueueStatus;
use App\Enums\IrmRiskLevel;
use App\Models\IrmCertificationCampaign;
use App\Models\IrmCertificationItem;
use App\Models\IrmEntitlement;
use App\Models\IrmProvisioningQueueItem;
use App\Models\IrmUserEntitlement;
use App\Models\OrgPosition;
use App\Models\User;
use App\Models\UserPosition;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class IrmRepository
{
    protected ?DateTimeZone $utc = null;

    public function __construct(
        protected PDO $pdo,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    // =========================================================================
    // 1. Organisatorische Stellen (org_positions)
    // =========================================================================

    public function findPositionById(int $id): ?OrgPosition
    {
        $stmt = $this->pdo->prepare("
            SELECT p.*,
                   sup.name AS supervisor_position_name,
                   (SELECT COUNT(DISTINCT up.user_id) 
                    FROM user_positions up 
                    INNER JOIN users u ON u.id = up.user_id
                    WHERE up.position_id = p.id 
                      AND u.is_active = 1
                      AND (up.valid_until IS NULL OR up.valid_until >= CURRENT_DATE())) AS assigned_users_count
            FROM org_positions p
            LEFT JOIN org_positions sup ON p.supervisor_position_id = sup.id
            WHERE p.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? OrgPosition::fromDatabaseRow($row) : null;
    }

    public function findPositionByCode(string $code): ?OrgPosition
    {
        $stmt = $this->pdo->prepare("
            SELECT p.*, sup.name AS supervisor_position_name
            FROM org_positions p
            LEFT JOIN org_positions sup ON p.supervisor_position_id = sup.id
            WHERE p.code = :code
            LIMIT 1
        ");
        $stmt->execute([':code' => $code]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? OrgPosition::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<OrgPosition>
     */
    public function findAllPositions(bool $onlyActive = false, ?int $limit = null, int $offset = 0): array
    {
        $sql = "
            SELECT p.*,
                   sup.name AS supervisor_position_name,
                   (SELECT COUNT(DISTINCT up.user_id) 
                    FROM user_positions up 
                    INNER JOIN users u ON u.id = up.user_id
                    WHERE up.position_id = p.id 
                      AND u.is_active = 1
                      AND (up.valid_until IS NULL OR up.valid_until >= CURRENT_DATE())) AS assigned_users_count
            FROM org_positions p
            LEFT JOIN org_positions sup ON p.supervisor_position_id = sup.id
        ";
        if ($onlyActive) {
            $sql .= " WHERE p.is_active = 1";
        }
        $sql .= " ORDER BY p.department ASC, p.name ASC, p.id ASC";
        if ($limit !== null) {
            $safeLimit = max(1, min(500, $limit));
            $safeOffset = max(0, $offset);
            $sql .= " LIMIT {$safeLimit} OFFSET {$safeOffset}";
        }

        $stmt = $this->pdo->query($sql);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => OrgPosition::fromDatabaseRow($r), $rows);
    }

    public function countPositions(bool $onlyActive = false): int
    {
        $sql = "SELECT COUNT(*) FROM org_positions p";
        if ($onlyActive) {
            $sql .= " WHERE p.is_active = 1";
        }

        return (int) $this->pdo->query($sql)->fetchColumn();
    }

    public function insertPosition(CreateOrgPositionDto $dto): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO org_positions
                (name, code, description, department, supervisor_position_id, is_active, created_at, updated_at)
            VALUES
                (:name, :code, :description, :department, :supervisor_position_id, :is_active, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':name'                   => $dto->name,
            ':code'                   => $dto->code,
            ':description'            => $dto->description,
            ':department'             => $dto->department,
            ':supervisor_position_id' => $dto->supervisorPositionId,
            ':is_active'              => $dto->isActive ? 1 : 0,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updatePosition(UpdateOrgPositionDto $dto): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE org_positions
            SET name = :name,
                code = :code,
                description = :description,
                department = :department,
                supervisor_position_id = :supervisor_position_id,
                is_active = :is_active,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'                     => $dto->id,
            ':name'                   => $dto->name,
            ':code'                   => $dto->code,
            ':description'            => $dto->description,
            ':department'             => $dto->department,
            ':supervisor_position_id' => $dto->supervisorPositionId,
            ':is_active'              => $dto->isActive ? 1 : 0,
        ]);
    }

    public function deletePosition(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM org_positions WHERE id = :id");
        $stmt->execute([':id' => $id]);
    }

    // =========================================================================
    // 2. Zuordnungen Mitarbeiter <-> Stellen (user_positions)
    // =========================================================================

    /**
     * @return list<UserPosition>
     */
    public function findUserPositions(int $userId, bool $onlyActive = false): array
    {
        $sql = "
            SELECT up.*, p.name AS position_name, p.code AS position_code, p.department
            FROM user_positions up
            JOIN org_positions p ON up.position_id = p.id
            WHERE up.user_id = :user_id
        ";
        if ($onlyActive) {
            $sql .= " AND (up.valid_until IS NULL OR up.valid_until >= CURRENT_DATE())";
        }
        $sql .= " ORDER BY up.is_primary DESC, up.valid_from DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':user_id' => $userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => UserPosition::fromDatabaseRow($r), $rows);
    }

    public function findPrimaryPositionForUser(int $userId): ?UserPosition
    {
        $stmt = $this->pdo->prepare("
            SELECT up.*, p.name AS position_name, p.code AS position_code, p.department
            FROM user_positions up
            JOIN org_positions p ON up.position_id = p.id
            WHERE up.user_id = :user_id
              AND (up.valid_until IS NULL OR up.valid_until >= CURRENT_DATE())
            ORDER BY up.is_primary DESC, up.valid_from DESC
            LIMIT 1
        ");
        $stmt->execute([':user_id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? UserPosition::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<UserPosition>
     */
    public function findUsersByPosition(int $positionId, bool $onlyActive = true): array
    {
        $sql = "
            SELECT up.*, u.first_name, u.last_name, u.username AS user_username, u.is_active AS user_is_active, u.department, p.name AS position_name, p.code AS position_code
            FROM user_positions up
            JOIN users u ON up.user_id = u.id
            JOIN org_positions p ON up.position_id = p.id
            WHERE up.position_id = :position_id
        ";
        if ($onlyActive) {
            $sql .= " AND (up.valid_until IS NULL OR up.valid_until >= CURRENT_DATE()) AND u.is_active = 1";
        }
        $sql .= " ORDER BY up.is_primary DESC, u.last_name ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':position_id' => $positionId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => UserPosition::fromDatabaseRow($r), $rows);
    }

    /**
     * Liefert alle aktuell aktiven Stellenbesetzungen aktiver Benutzer über alle Stellen hinweg
     * (z. B. für die zentrale Mover-/Leaver-Erfassung unter /irm/positions).
     *
     * @return list<UserPosition>
     */
    public function findAllActiveUserPositions(): array
    {
        $stmt = $this->pdo->query("
            SELECT up.*, u.first_name, u.last_name, u.username AS user_username, u.is_active AS user_is_active, u.department,
                   p.name AS position_name, p.code AS position_code
            FROM user_positions up
            JOIN users u ON up.user_id = u.id
            JOIN org_positions p ON up.position_id = p.id
            WHERE (up.valid_until IS NULL OR up.valid_until >= CURRENT_DATE())
              AND u.is_active = 1
            ORDER BY u.last_name ASC, u.first_name ASC, up.is_primary DESC, p.name ASC, up.id ASC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => UserPosition::fromDatabaseRow($r), $rows);
    }

    public function assignUserToPosition(
        int $userId,
        int $positionId,
        bool $isPrimary,
        string $validFrom,
        ?string $validUntil = null,
    ): int {
        if ($isPrimary) {
            // Falls neu primär, bestehende primäre Stellen auf sekundär setzen
            $clearStmt = $this->pdo->prepare("
                UPDATE user_positions SET is_primary = 0 WHERE user_id = :user_id
            ");
            $clearStmt->execute([':user_id' => $userId]);
        }

        // Warum: Historische, bereits beendete Zuordnungen bleiben erhalten; nur aktive/überlappende
        // oder tagesgleiche (uq_user_pos_period) Einträge derselben Stelle werden aktualisiert.
        $checkStmt = $this->pdo->prepare("
            SELECT id FROM user_positions
            WHERE user_id = :user_id
              AND position_id = :position_id
              AND (valid_from = :valid_from_exact OR valid_until IS NULL OR valid_until >= :valid_from_check)
            ORDER BY id DESC
            LIMIT 1
        ");
        $checkStmt->execute([
            ':user_id'          => $userId,
            ':position_id'      => $positionId,
            ':valid_from_exact' => $validFrom,
            ':valid_from_check' => $validFrom,
        ]);
        $existingId = $checkStmt->fetchColumn();

        if ($existingId !== false) {
            $updStmt = $this->pdo->prepare("
                UPDATE user_positions
                SET is_primary = :is_primary,
                    valid_until = :valid_until
                WHERE id = :id
            ");
            $updStmt->execute([
                ':is_primary'  => $isPrimary ? 1 : 0,
                ':valid_until' => $validUntil,
                ':id'          => (int) $existingId,
            ]);
            return (int) $existingId;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO user_positions
                (user_id, position_id, is_primary, valid_from, valid_until, created_at)
            VALUES
                (:user_id, :position_id, :is_primary, :valid_from, :valid_until, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':user_id'     => $userId,
            ':position_id' => $positionId,
            ':is_primary'  => $isPrimary ? 1 : 0,
            ':valid_from'  => $validFrom,
            ':valid_until' => $validUntil,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function endUserPosition(int $userId, int $positionId, string $validUntilDate): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE user_positions
            SET valid_until = :valid_until
            WHERE user_id = :user_id
              AND position_id = :position_id
              AND (valid_until IS NULL OR valid_until > :valid_until_check)
        ");
        $stmt->execute([
            ':user_id'            => $userId,
            ':position_id'        => $positionId,
            ':valid_until'        => $validUntilDate,
            ':valid_until_check'  => $validUntilDate,
        ]);
    }

    public function endAllUserPositions(int $userId, string $validUntilDate): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE user_positions
            SET valid_until = :valid_until
            WHERE user_id = :user_id
              AND (valid_until IS NULL OR valid_until > :valid_until_check)
        ");
        $stmt->execute([
            ':user_id'           => $userId,
            ':valid_until'       => $validUntilDate,
            ':valid_until_check' => $validUntilDate,
        ]);
    }

    /**
     * Ermittelt den disziplinarischen Vorgesetzten (User) für eine Stelle.
     */
    public function findSupervisorUserForPosition(int $positionId): ?User
    {
        $stmt = $this->pdo->prepare("
            SELECT u.*, r.name AS role_name, r.slug AS role_slug
            FROM org_positions p
            JOIN org_positions sup_pos ON p.supervisor_position_id = sup_pos.id
            JOIN user_positions up ON up.position_id = sup_pos.id
            JOIN users u ON up.user_id = u.id
            JOIN roles r ON u.role_id = r.id
            WHERE p.id = :position_id
              AND (up.valid_until IS NULL OR up.valid_until >= CURRENT_DATE())
              AND u.is_active = 1
            ORDER BY up.is_primary DESC, u.id ASC
            LIMIT 1
        ");
        $stmt->execute([':position_id' => $positionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? UserRepository::hydrateUser($row) : null;
    }

    /**
     * Ermittelt den disziplinarischen Vorgesetzten eines Benutzers anhand seiner primären Stelle.
     */
    public function findSupervisorUserForUser(int $userId): ?User
    {
        $primary = $this->findPrimaryPositionForUser($userId);
        if ($primary === null) {
            return null;
        }

        return $this->findSupervisorUserForPosition($primary->positionId);
    }

    // =========================================================================
    // 3. Berechtigungen an CIs / Anwendungen (irm_entitlements)
    // =========================================================================

    public function findEntitlementById(int $id): ?IrmEntitlement
    {
        $stmt = $this->pdo->prepare("
            SELECT e.*, ci.name AS ci_name,
                   pc.name AS provisioning_connector_name,
                   (SELECT COUNT(*) FROM irm_position_entitlements pe WHERE pe.entitlement_id = e.id) AS assigned_positions_count,
                   (SELECT COUNT(*) FROM irm_user_entitlements ue WHERE ue.entitlement_id = e.id AND ue.status = 'active') AS active_users_count
            FROM irm_entitlements e
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN irm_provisioning_connectors pc ON e.provisioning_connector_id = pc.id
            WHERE e.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? IrmEntitlement::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<IrmEntitlement>
     */
    public function findEntitlementsByCiId(int $ciId, bool $onlyActive = false, ?int $limit = null, int $offset = 0): array
    {
        $sql = "
            SELECT e.*, ci.name AS ci_name,
                   pc.name AS provisioning_connector_name,
                   (SELECT COUNT(*) FROM irm_position_entitlements pe WHERE pe.entitlement_id = e.id) AS assigned_positions_count,
                   (SELECT COUNT(*) FROM irm_user_entitlements ue WHERE ue.entitlement_id = e.id AND ue.status = 'active') AS active_users_count
            FROM irm_entitlements e
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN irm_provisioning_connectors pc ON e.provisioning_connector_id = pc.id
            WHERE e.ci_id = :ci_id
        ";
        if ($onlyActive) {
            $sql .= " AND e.is_active = 1";
        }
        $sql .= " ORDER BY e.name ASC, e.id ASC";
        if ($limit !== null) {
            $safeLimit = max(1, min(500, $limit));
            $safeOffset = max(0, $offset);
            $sql .= " LIMIT {$safeLimit} OFFSET {$safeOffset}";
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':ci_id' => $ciId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmEntitlement::fromDatabaseRow($r), $rows);
    }

    public function countEntitlementsByCiId(int $ciId, bool $onlyActive = false): int
    {
        $sql = "SELECT COUNT(*) FROM irm_entitlements e WHERE e.ci_id = :ci_id";
        if ($onlyActive) {
            $sql .= " AND e.is_active = 1";
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':ci_id' => $ciId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @return list<IrmEntitlement>
     */
    public function findAllEntitlements(bool $onlyActive = false, ?int $limit = null, int $offset = 0): array
    {
        $sql = "
            SELECT e.*, ci.name AS ci_name,
                   pc.name AS provisioning_connector_name,
                   (SELECT COUNT(*) FROM irm_position_entitlements pe WHERE pe.entitlement_id = e.id) AS assigned_positions_count,
                   (SELECT COUNT(*) FROM irm_user_entitlements ue WHERE ue.entitlement_id = e.id AND ue.status = 'active') AS active_users_count
            FROM irm_entitlements e
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN irm_provisioning_connectors pc ON e.provisioning_connector_id = pc.id
        ";
        if ($onlyActive) {
            $sql .= " WHERE e.is_active = 1";
        }
        $sql .= " ORDER BY ci.name ASC, e.name ASC, e.id ASC";
        if ($limit !== null) {
            $safeLimit = max(1, min(500, $limit));
            $safeOffset = max(0, $offset);
            $sql .= " LIMIT {$safeLimit} OFFSET {$safeOffset}";
        }

        $stmt = $this->pdo->query($sql);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmEntitlement::fromDatabaseRow($r), $rows);
    }

    public function countAllEntitlements(bool $onlyActive = false): int
    {
        $sql = "SELECT COUNT(*) FROM irm_entitlements e";
        if ($onlyActive) {
            $sql .= " WHERE e.is_active = 1";
        }

        return (int) $this->pdo->query($sql)->fetchColumn();
    }

    public function insertEntitlement(CreateIrmEntitlementDto $dto): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO irm_entitlements
                (ci_id, name, identifier, description, risk_level, is_auto_provisionable, provisioning_type, provisioning_target, provisioning_connector_id, is_active, created_at, updated_at)
            VALUES
                (:ci_id, :name, :identifier, :description, :risk_level, :is_auto_provisionable, :provisioning_type, :provisioning_target, :provisioning_connector_id, :is_active, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':ci_id'                     => $dto->ciId,
            ':name'                      => $dto->name,
            ':identifier'                => $dto->identifier,
            ':description'               => $dto->description,
            ':risk_level'                => $dto->riskLevel->value,
            ':is_auto_provisionable'     => $dto->isAutoProvisionable ? 1 : 0,
            ':provisioning_type'         => $dto->provisioningType->value,
            ':provisioning_target'       => $dto->provisioningTarget,
            ':provisioning_connector_id' => $dto->provisioningConnectorId,
            ':is_active'                 => $dto->isActive ? 1 : 0,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateEntitlement(UpdateIrmEntitlementDto $dto): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE irm_entitlements
            SET name = :name,
                identifier = :identifier,
                description = :description,
                risk_level = :risk_level,
                is_auto_provisionable = :is_auto_provisionable,
                provisioning_type = :provisioning_type,
                provisioning_target = :provisioning_target,
                provisioning_connector_id = :provisioning_connector_id,
                is_active = :is_active,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'                        => $dto->id,
            ':name'                      => $dto->name,
            ':identifier'                => $dto->identifier,
            ':description'               => $dto->description,
            ':risk_level'                => $dto->riskLevel->value,
            ':is_auto_provisionable'     => $dto->isAutoProvisionable ? 1 : 0,
            ':provisioning_type'         => $dto->provisioningType->value,
            ':provisioning_target'       => $dto->provisioningTarget,
            ':provisioning_connector_id' => $dto->provisioningConnectorId,
            ':is_active'                 => $dto->isActive ? 1 : 0,
        ]);
    }

    // =========================================================================
    // 4. Sollkonzept (irm_position_entitlements)
    // =========================================================================

    /**
     * @return list<IrmEntitlement>
     */
    public function findEntitlementsForPosition(int $positionId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT e.*, ci.name AS ci_name
            FROM irm_position_entitlements pe
            JOIN irm_entitlements e ON pe.entitlement_id = e.id
            JOIN configuration_items ci ON e.ci_id = ci.id
            WHERE pe.position_id = :position_id
            ORDER BY ci.name ASC, e.name ASC
        ");
        $stmt->execute([':position_id' => $positionId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmEntitlement::fromDatabaseRow($r), $rows);
    }

    /**
     * @return list<int>
     */
    public function findEntitlementIdsForPosition(int $positionId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT entitlement_id FROM irm_position_entitlements WHERE position_id = :position_id
        ");
        $stmt->execute([':position_id' => $positionId]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @param list<int> $positionIds
     * @return list<int>
     */
    public function findEntitlementIdsForPositions(array $positionIds): array
    {
        if (empty($positionIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($positionIds), '?'));
        $stmt = $this->pdo->prepare("
            SELECT DISTINCT entitlement_id 
            FROM irm_position_entitlements 
            WHERE position_id IN ({$placeholders})
        ");
        $stmt->execute(array_values($positionIds));

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Liefert alle Berechtigungs-IDs, für die bereits ein offener, nicht abgelehnter
     * Genehmigungsantrag für die angegebene organisatorische Stelle vorliegt (F-104).
     *
     * Warum Auswertung von `custom_fields` in PHP statt `JSON_EXTRACT`:
     * Garantiert strikte Multi-DBMS-Portabilität (MySQL/MariaDB, PostgreSQL, MS SQL Server, SQLite).
     *
     * @return list<int>
     */
    public function findPendingPositionEntitlementIds(int $positionId): array
    {
        if ($positionId <= 0) {
            return [];
        }

        $stmt = $this->pdo->prepare("
            SELECT t.custom_fields
            FROM tickets t
            WHERE t.ticket_number LIKE :prefix ESCAPE '!'
              AND t.status NOT IN ('resolved', 'closed')
              AND t.custom_fields IS NOT NULL
              AND EXISTS (
                  SELECT 1 FROM ticket_approvals ta_pending
                  WHERE ta_pending.ticket_id = t.id
                    AND ta_pending.status = 'pending'
              )
              AND NOT EXISTS (
                  SELECT 1 FROM ticket_approvals ta_rejected
                  WHERE ta_rejected.ticket_id = t.id
                    AND ta_rejected.status = 'rejected'
              )
        ");
        $stmt->execute([':prefix' => 'IRM#%']);
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $ids = [];
        foreach ($rows as $rawCustomFields) {
            if (!is_string($rawCustomFields) || $rawCustomFields === '') {
                continue;
            }
            $decoded = json_decode($rawCustomFields, true);
            if (!is_array($decoded)) {
                continue;
            }
            if (($decoded['recipient_type'] ?? null) !== 'position') {
                continue;
            }
            if ((int) ($decoded['target_position_id'] ?? 0) !== $positionId) {
                continue;
            }
            $entId = (int) ($decoded['entitlement_id'] ?? 0);
            if ($entId > 0) {
                $ids[$entId] = $entId;
            }
        }

        return array_values($ids);
    }

    public function assignEntitlementToPosition(int $positionId, int $entitlementId): void
    {
        $checkStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM irm_position_entitlements
            WHERE position_id = :position_id AND entitlement_id = :entitlement_id
        ");
        $checkStmt->execute([
            ':position_id'    => $positionId,
            ':entitlement_id' => $entitlementId,
        ]);
        if ((int) $checkStmt->fetchColumn() > 0) {
            return;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO irm_position_entitlements (position_id, entitlement_id, created_at)
            VALUES (:position_id, :entitlement_id, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':position_id'    => $positionId,
            ':entitlement_id' => $entitlementId,
        ]);
    }

    public function removeEntitlementFromPosition(int $positionId, int $entitlementId): void
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM irm_position_entitlements
            WHERE position_id = :position_id AND entitlement_id = :entitlement_id
        ");
        $stmt->execute([
            ':position_id'    => $positionId,
            ':entitlement_id' => $entitlementId,
        ]);
    }

    /**
     * @param list<int> $entitlementIds
     */
    public function syncPositionEntitlements(int $positionId, array $entitlementIds): void
    {
        $existing = $this->findEntitlementIdsForPosition($positionId);
        $toAdd = array_diff($entitlementIds, $existing);
        $toRemove = array_diff($existing, $entitlementIds);

        foreach ($toAdd as $addId) {
            $this->assignEntitlementToPosition($positionId, (int) $addId);
        }
        foreach ($toRemove as $remId) {
            $this->removeEntitlementFromPosition($positionId, (int) $remId);
        }
    }

    // =========================================================================
    // 5. Ist-Zuweisungen (irm_user_entitlements)
    // =========================================================================

    public function findUserEntitlementById(int $id): ?IrmUserEntitlement
    {
        $stmt = $this->pdo->prepare("
            SELECT ue.*,
                   u.first_name AS user_first_name, u.last_name AS user_last_name, u.email AS user_email,
                   e.name AS entitlement_name, e.identifier AS entitlement_identifier, e.risk_level, e.provisioning_type,
                   ci.id AS ci_id, ci.name AS ci_name,
                   pos.name AS source_position_name,
                   cert.first_name AS cert_first_name, cert.last_name AS cert_last_name
            FROM irm_user_entitlements ue
            JOIN users u ON ue.user_id = u.id
            JOIN irm_entitlements e ON ue.entitlement_id = e.id
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN org_positions pos ON ue.source_position_id = pos.id
            LEFT JOIN users cert ON ue.last_certified_by = cert.id
            WHERE ue.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? IrmUserEntitlement::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<IrmUserEntitlement>
     */
    public function findUserEntitlements(int $userId, ?IrmEntitlementStatus $status = null): array
    {
        $sql = "
            SELECT ue.*,
                   u.first_name AS user_first_name, u.last_name AS user_last_name, u.email AS user_email,
                   e.name AS entitlement_name, e.identifier AS entitlement_identifier, e.risk_level, e.provisioning_type,
                   ci.id AS ci_id, ci.name AS ci_name,
                   pos.name AS source_position_name,
                   cert.first_name AS cert_first_name, cert.last_name AS cert_last_name
            FROM irm_user_entitlements ue
            JOIN users u ON ue.user_id = u.id
            JOIN irm_entitlements e ON ue.entitlement_id = e.id
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN org_positions pos ON ue.source_position_id = pos.id
            LEFT JOIN users cert ON ue.last_certified_by = cert.id
            WHERE ue.user_id = :user_id
        ";
        $params = [':user_id' => $userId];
        if ($status !== null) {
            $sql .= " AND ue.status = :status";
            $params[':status'] = $status->value;
        }
        $sql .= " ORDER BY ci.name ASC, e.name ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmUserEntitlement::fromDatabaseRow($r), $rows);
    }

    /**
     * Liefert alle aktuell aktiven oder in Genehmigung/Bereitstellung befindlichen
     * Berechtigungs-IDs eines Benutzers samt normalisiertem Status (`active` | `pending`, F-104).
     *
     * @return array<int, 'active'|'pending'>
     */
    public function findActiveOrPendingEntitlementStatusesForUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        $statuses = [];
        foreach ($this->findUserEntitlements($userId) as $ue) {
            if ($ue->status === IrmEntitlementStatus::ACTIVE) {
                $statuses[$ue->entitlementId] = 'active';
            } elseif (
                $ue->status === IrmEntitlementStatus::PENDING_PROVISIONING
                && !isset($statuses[$ue->entitlementId])
            ) {
                $statuses[$ue->entitlementId] = 'pending';
            }
        }

        return $statuses;
    }

    public function findUserEntitlement(int $userId, int $entitlementId): ?IrmUserEntitlement
    {
        $stmt = $this->pdo->prepare("
            SELECT ue.*,
                   u.first_name AS user_first_name, u.last_name AS user_last_name, u.email AS user_email,
                   e.name AS entitlement_name, e.identifier AS entitlement_identifier, e.risk_level, e.provisioning_type,
                   ci.id AS ci_id, ci.name AS ci_name,
                   pos.name AS source_position_name,
                   cert.first_name AS cert_first_name, cert.last_name AS cert_last_name
            FROM irm_user_entitlements ue
            JOIN users u ON ue.user_id = u.id
            JOIN irm_entitlements e ON ue.entitlement_id = e.id
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN org_positions pos ON ue.source_position_id = pos.id
            LEFT JOIN users cert ON ue.last_certified_by = cert.id
            WHERE ue.user_id = :user_id AND ue.entitlement_id = :entitlement_id
            ORDER BY ue.id DESC
            LIMIT 1
        ");
        $stmt->execute([
            ':user_id'        => $userId,
            ':entitlement_id' => $entitlementId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? IrmUserEntitlement::fromDatabaseRow($row) : null;
    }

    public function findUserEntitlementByTicketId(int $ticketId): ?IrmUserEntitlement
    {
        $stmt = $this->pdo->prepare("
            SELECT ue.*,
                   u.first_name AS user_first_name, u.last_name AS user_last_name, u.email AS user_email,
                   e.name AS entitlement_name, e.identifier AS entitlement_identifier, e.risk_level, e.provisioning_type,
                   ci.id AS ci_id, ci.name AS ci_name,
                   pos.name AS source_position_name,
                   cert.first_name AS cert_first_name, cert.last_name AS cert_last_name
            FROM irm_user_entitlements ue
            JOIN users u ON ue.user_id = u.id
            JOIN irm_entitlements e ON ue.entitlement_id = e.id
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN org_positions pos ON ue.source_position_id = pos.id
            LEFT JOIN users cert ON ue.last_certified_by = cert.id
            WHERE ue.ticket_id = :ticket_id
            LIMIT 1
        ");
        $stmt->execute([':ticket_id' => $ticketId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? IrmUserEntitlement::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<IrmUserEntitlement>
     */
    public function findUserEntitlementsByTicketId(int $ticketId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT ue.*,
                   u.first_name AS user_first_name, u.last_name AS user_last_name, u.email AS user_email,
                   e.name AS entitlement_name, e.identifier AS entitlement_identifier, e.risk_level, e.provisioning_type,
                   ci.id AS ci_id, ci.name AS ci_name,
                   pos.name AS source_position_name,
                   cert.first_name AS cert_first_name, cert.last_name AS cert_last_name
            FROM irm_user_entitlements ue
            JOIN users u ON ue.user_id = u.id
            JOIN irm_entitlements e ON ue.entitlement_id = e.id
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN org_positions pos ON ue.source_position_id = pos.id
            LEFT JOIN users cert ON ue.last_certified_by = cert.id
            WHERE ue.ticket_id = :ticket_id
            ORDER BY ue.id ASC
        ");
        $stmt->execute([':ticket_id' => $ticketId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmUserEntitlement::fromDatabaseRow($r), $rows);
    }

    /**
     * @return list<IrmUserEntitlement>
     */
    public function findActiveUserEntitlementsByCi(int $ciId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT ue.*,
                   u.first_name AS user_first_name, u.last_name AS user_last_name, u.email AS user_email,
                   e.name AS entitlement_name, e.identifier AS entitlement_identifier, e.risk_level, e.provisioning_type,
                   ci.id AS ci_id, ci.name AS ci_name,
                   pos.name AS source_position_name,
                   cert.first_name AS cert_first_name, cert.last_name AS cert_last_name
            FROM irm_user_entitlements ue
            JOIN users u ON ue.user_id = u.id
            JOIN irm_entitlements e ON ue.entitlement_id = e.id
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN org_positions pos ON ue.source_position_id = pos.id
            LEFT JOIN users cert ON ue.last_certified_by = cert.id
            WHERE ci.id = :ci_id AND ue.status IN ('active', 'pending_provisioning')
            ORDER BY u.last_name ASC, e.name ASC
        ");
        $stmt->execute([':ci_id' => $ciId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmUserEntitlement::fromDatabaseRow($r), $rows);
    }

    public function insertUserEntitlement(
        int $userId,
        int $entitlementId,
        IrmAssignmentType $assignmentType,
        ?int $sourcePositionId,
        ?int $ticketId,
        IrmEntitlementStatus $status,
        string $validFrom,
        ?string $validUntil = null,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO irm_user_entitlements
                (user_id, entitlement_id, assignment_type, source_position_id, ticket_id, status, valid_from, valid_until, created_at, updated_at)
            VALUES
                (:user_id, :entitlement_id, :assignment_type, :source_position_id, :ticket_id, :status, :valid_from, :valid_until, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':user_id'            => $userId,
            ':entitlement_id'     => $entitlementId,
            ':assignment_type'    => $assignmentType->value,
            ':source_position_id' => $sourcePositionId,
            ':ticket_id'          => $ticketId,
            ':status'             => $status->value,
            ':valid_from'         => $validFrom,
            ':valid_until'        => $validUntil,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateUserEntitlementStatus(int $id, IrmEntitlementStatus $status): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE irm_user_entitlements
            SET status = :status, updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'     => $id,
            ':status' => $status->value,
        ]);
    }

    public function certifyUserEntitlement(int $id, int $certifiedByUserId, DateTimeImmutable $certifiedAt): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE irm_user_entitlements
            SET last_certified_at = :last_certified_at,
                last_certified_by = :last_certified_by,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'                => $id,
            ':last_certified_at' => $certifiedAt->format('Y-m-d H:i:s'),
            ':last_certified_by' => $certifiedByUserId,
        ]);
    }

    /**
     * @return list<IrmUserEntitlement>
     */
    public function findExpiredActiveUserEntitlements(string $currentDate): array
    {
        $stmt = $this->pdo->prepare("
            SELECT ue.*,
                   u.first_name AS user_first_name, u.last_name AS user_last_name, u.email AS user_email,
                   e.name AS entitlement_name, e.identifier AS entitlement_identifier, e.risk_level, e.provisioning_type,
                   ci.id AS ci_id, ci.name AS ci_name,
                   pos.name AS source_position_name,
                   cert.first_name AS cert_first_name, cert.last_name AS cert_last_name
            FROM irm_user_entitlements ue
            JOIN users u ON ue.user_id = u.id
            JOIN irm_entitlements e ON ue.entitlement_id = e.id
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN org_positions pos ON ue.source_position_id = pos.id
            LEFT JOIN users cert ON ue.last_certified_by = cert.id
            WHERE ue.status = 'active'
              AND ue.valid_until IS NOT NULL
              AND ue.valid_until < :current_date
        ");
        $stmt->execute([':current_date' => $currentDate]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmUserEntitlement::fromDatabaseRow($r), $rows);
    }

    // =========================================================================
    // 6. Asynchrone Provisioning-Queue (irm_provisioning_queue)
    // =========================================================================

    public function insertQueueItem(
        int $userEntitlementId,
        IrmQueueAction $action,
        IrmQueueStatus $status = IrmQueueStatus::PENDING,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO irm_provisioning_queue
                (user_entitlement_id, action, status, attempts, scheduled_at, created_at)
            VALUES
                (:user_entitlement_id, :action, :status, 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':user_entitlement_id' => $userEntitlementId,
            ':action'              => $action->value,
            ':status'              => $status->value,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<IrmProvisioningQueueItem>
     */
    public function findPendingQueueItems(int $limit = 50): array
    {
        $stmt = $this->pdo->prepare("
            SELECT q.*,
                   ue.user_id, u.first_name, u.last_name, u.email AS user_email, u.ldap_dn,
                   e.name AS entitlement_name, e.identifier AS entitlement_identifier,
                   e.provisioning_type, e.provisioning_target, e.provisioning_connector_id,
                   ci.id AS ci_id, ci.name AS ci_name, ci.access_manager_id, ci.access_manager_position_id,
                   t.ticket_number AS manual_ticket_number, t.status AS manual_ticket_status
            FROM irm_provisioning_queue q
            JOIN irm_user_entitlements ue ON q.user_entitlement_id = ue.id
            JOIN users u ON ue.user_id = u.id
            JOIN irm_entitlements e ON ue.entitlement_id = e.id
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN tickets t ON q.manual_ticket_id = t.id
            WHERE q.status = 'pending'
              AND q.scheduled_at <= CURRENT_TIMESTAMP
            ORDER BY q.id ASC
            LIMIT :limit
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmProvisioningQueueItem::fromDatabaseRow($r), $rows);
    }

    public function findQueueItemById(int $id): ?IrmProvisioningQueueItem
    {
        $stmt = $this->pdo->prepare("
            SELECT q.*,
                   ue.user_id, u.first_name, u.last_name, u.email AS user_email, u.ldap_dn,
                   e.name AS entitlement_name, e.identifier AS entitlement_identifier,
                   e.provisioning_type, e.provisioning_target, e.provisioning_connector_id,
                   ci.id AS ci_id, ci.name AS ci_name, ci.access_manager_id, ci.access_manager_position_id,
                   t.ticket_number AS manual_ticket_number, t.status AS manual_ticket_status
            FROM irm_provisioning_queue q
            JOIN irm_user_entitlements ue ON q.user_entitlement_id = ue.id
            JOIN users u ON ue.user_id = u.id
            JOIN irm_entitlements e ON ue.entitlement_id = e.id
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN tickets t ON q.manual_ticket_id = t.id
            WHERE q.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? IrmProvisioningQueueItem::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<IrmProvisioningQueueItem>
     */
    public function findAllQueueItems(?IrmQueueStatus $status = null, int $limit = 100, int $offset = 0): array
    {
        $sql = "
            SELECT q.*,
                   ue.user_id, u.first_name, u.last_name, u.email AS user_email, u.ldap_dn,
                   e.name AS entitlement_name, e.identifier AS entitlement_identifier,
                   e.provisioning_type, e.provisioning_target, e.provisioning_connector_id,
                   ci.id AS ci_id, ci.name AS ci_name, ci.access_manager_id, ci.access_manager_position_id,
                   t.ticket_number AS manual_ticket_number, t.status AS manual_ticket_status
            FROM irm_provisioning_queue q
            JOIN irm_user_entitlements ue ON q.user_entitlement_id = ue.id
            JOIN users u ON ue.user_id = u.id
            JOIN irm_entitlements e ON ue.entitlement_id = e.id
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN tickets t ON q.manual_ticket_id = t.id
        ";
        $params = [];
        if ($status !== null) {
            $sql .= " WHERE q.status = :status";
            $params[':status'] = $status->value;
        }
        $safeLimit = max(1, min(500, $limit));
        $safeOffset = max(0, $offset);
        $sql .= " ORDER BY q.id DESC LIMIT {$safeLimit} OFFSET {$safeOffset}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmProvisioningQueueItem::fromDatabaseRow($r), $rows);
    }

    public function countQueueItems(?IrmQueueStatus $status = null): int
    {
        $sql = "
            SELECT COUNT(*)
            FROM irm_provisioning_queue q
            JOIN irm_user_entitlements ue ON q.user_entitlement_id = ue.id
            JOIN users u ON ue.user_id = u.id
            JOIN irm_entitlements e ON ue.entitlement_id = e.id
            JOIN configuration_items ci ON e.ci_id = ci.id
        ";
        $params = [];
        if ($status !== null) {
            $sql .= " WHERE q.status = :status";
            $params[':status'] = $status->value;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public function linkManualTicketToQueueItem(int $id, int $ticketId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE irm_provisioning_queue
            SET manual_ticket_id = :ticket_id
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'        => $id,
            ':ticket_id' => $ticketId,
        ]);
    }

    public function updateQueueItemStatus(
        int $id,
        IrmQueueStatus $status,
        int $attempts,
        ?string $errorMessage,
        ?DateTimeImmutable $processedAt = null,
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE irm_provisioning_queue
            SET status = :status,
                attempts = :attempts,
                error_message = :error_message,
                processed_at = :processed_at
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'            => $id,
            ':status'        => $status->value,
            ':attempts'      => $attempts,
            ':error_message' => $errorMessage,
            ':processed_at'  => $processedAt?->format('Y-m-d H:i:s'),
        ]);
    }

    public function retryQueueItem(int $id): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE irm_provisioning_queue
            SET status = 'pending',
                scheduled_at = CURRENT_TIMESTAMP,
                error_message = NULL
            WHERE id = :id
        ");
        $stmt->execute([':id' => $id]);
    }

    // =========================================================================
    // 7. Rezertifizierungs-Kampagnen (Access Reviews)
    // =========================================================================

    public function insertCampaign(CreateCertificationCampaignDto $dto): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO irm_certification_campaigns
                (name, ci_id, reviewer_id, deadline, status, campaign_type, target_snapshot_id, created_at)
            VALUES
                (:name, :ci_id, :reviewer_id, :deadline, 'active', :campaign_type, :target_snapshot_id, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':name'               => $dto->name,
            ':ci_id'              => $dto->ciId,
            ':reviewer_id'        => $dto->reviewerId,
            ':deadline'           => $dto->deadline,
            ':campaign_type'      => $dto->campaignType->value,
            ':target_snapshot_id' => $dto->targetSnapshotId,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findCampaignById(int $id): ?IrmCertificationCampaign
    {
        $stmt = $this->pdo->prepare("
            SELECT c.*, ci.name AS ci_name, u.first_name AS reviewer_first_name, u.last_name AS reviewer_last_name,
                   snap.name AS target_snapshot_name,
                   COUNT(ci_item.id) AS total_items,
                   SUM(CASE WHEN ci_item.decision = 'pending' THEN 1 ELSE 0 END) AS pending_items,
                   SUM(CASE WHEN ci_item.decision IN ('confirmed', 'regularized') THEN 1 ELSE 0 END) AS confirmed_items,
                   SUM(CASE WHEN ci_item.decision = 'revoked' THEN 1 ELSE 0 END) AS revoked_items,
                   SUM(CASE WHEN ci_item.delta_status = 'unauthorized' THEN 1 ELSE 0 END) AS unauthorized_count,
                   SUM(CASE WHEN ci_item.delta_status = 'orphan' THEN 1 ELSE 0 END) AS orphan_count,
                   SUM(CASE WHEN ci_item.delta_status = 'missing' THEN 1 ELSE 0 END) AS missing_count,
                   SUM(CASE WHEN ci_item.delta_status = 'conform' THEN 1 ELSE 0 END) AS conform_count
            FROM irm_certification_campaigns c
            JOIN configuration_items ci ON c.ci_id = ci.id
            JOIN users u ON c.reviewer_id = u.id
            LEFT JOIN irm_target_system_snapshots snap ON c.target_snapshot_id = snap.id
            LEFT JOIN irm_certification_items ci_item ON c.id = ci_item.campaign_id
            WHERE c.id = :id
            GROUP BY c.id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? IrmCertificationCampaign::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<IrmCertificationCampaign>
     */
    public function findAllCampaigns(?IrmCampaignStatus $status = null): array
    {
        $sql = "
            SELECT c.*, ci.name AS ci_name, u.first_name AS reviewer_first_name, u.last_name AS reviewer_last_name,
                   snap.name AS target_snapshot_name,
                   COUNT(ci_item.id) AS total_items,
                   SUM(CASE WHEN ci_item.decision = 'pending' THEN 1 ELSE 0 END) AS pending_items,
                   SUM(CASE WHEN ci_item.decision IN ('confirmed', 'regularized') THEN 1 ELSE 0 END) AS confirmed_items,
                   SUM(CASE WHEN ci_item.decision = 'revoked' THEN 1 ELSE 0 END) AS revoked_items,
                   SUM(CASE WHEN ci_item.delta_status = 'unauthorized' THEN 1 ELSE 0 END) AS unauthorized_count,
                   SUM(CASE WHEN ci_item.delta_status = 'orphan' THEN 1 ELSE 0 END) AS orphan_count,
                   SUM(CASE WHEN ci_item.delta_status = 'missing' THEN 1 ELSE 0 END) AS missing_count,
                   SUM(CASE WHEN ci_item.delta_status = 'conform' THEN 1 ELSE 0 END) AS conform_count
            FROM irm_certification_campaigns c
            JOIN configuration_items ci ON c.ci_id = ci.id
            JOIN users u ON c.reviewer_id = u.id
            LEFT JOIN irm_target_system_snapshots snap ON c.target_snapshot_id = snap.id
            LEFT JOIN irm_certification_items ci_item ON c.id = ci_item.campaign_id
        ";
        $params = [];
        if ($status !== null) {
            $sql .= " WHERE c.status = :status";
            $params[':status'] = $status->value;
        }
        $sql .= " GROUP BY c.id ORDER BY c.deadline ASC, c.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmCertificationCampaign::fromDatabaseRow($r), $rows);
    }

    /**
     * Liefert alle Rezertifizierungs-Kampagnen, bei denen der Benutzer direkt als Reviewer
     * oder als aktiver persönlicher Stellvertreter (`user_deputies`) des Reviewers zuständig ist (F-079).
     *
     * @return list<IrmCertificationCampaign>
     */
    public function findCampaignsForReviewer(int $reviewerId, ?DateTimeImmutable $nowUtc = null): array
    {
        if ($reviewerId <= 0) {
            return [];
        }

        $effectiveReviewerIds = [$reviewerId => true];
        try {
            $deputyRepo = new UserDeputyRepository($this->pdo);
            $refNow = $nowUtc ?? new DateTimeImmutable('now', $this->utc ?? new DateTimeZone('UTC'));
            foreach ($deputyRepo->findPrincipalsForDeputy($reviewerId, onlyActive: true) as $dep) {
                if ($dep->userId > 0 && $dep->isCurrentlyValid($refNow)) {
                    $effectiveReviewerIds[$dep->userId] = true;
                }
            }
        } catch (\Throwable) {
            // Bei fehlender Tabelle auf direkte Reviewer-ID zurückfallen
        }

        $placeholders = [];
        $params = [];
        foreach (array_values(array_keys($effectiveReviewerIds)) as $idx => $rid) {
            $pKey = ':rev_' . $idx;
            $placeholders[] = $pKey;
            $params[$pKey] = (int) $rid;
        }

        $stmt = $this->pdo->prepare("
            SELECT c.*, ci.name AS ci_name, u.first_name AS reviewer_first_name, u.last_name AS reviewer_last_name,
                   snap.name AS target_snapshot_name,
                   COUNT(ci_item.id) AS total_items,
                   SUM(CASE WHEN ci_item.decision = 'pending' THEN 1 ELSE 0 END) AS pending_items,
                   SUM(CASE WHEN ci_item.decision IN ('confirmed', 'regularized') THEN 1 ELSE 0 END) AS confirmed_items,
                   SUM(CASE WHEN ci_item.decision = 'revoked' THEN 1 ELSE 0 END) AS revoked_items,
                   SUM(CASE WHEN ci_item.delta_status = 'unauthorized' THEN 1 ELSE 0 END) AS unauthorized_count,
                   SUM(CASE WHEN ci_item.delta_status = 'orphan' THEN 1 ELSE 0 END) AS orphan_count,
                   SUM(CASE WHEN ci_item.delta_status = 'missing' THEN 1 ELSE 0 END) AS missing_count,
                   SUM(CASE WHEN ci_item.delta_status = 'conform' THEN 1 ELSE 0 END) AS conform_count
            FROM irm_certification_campaigns c
            JOIN configuration_items ci ON c.ci_id = ci.id
            JOIN users u ON c.reviewer_id = u.id
            LEFT JOIN irm_target_system_snapshots snap ON c.target_snapshot_id = snap.id
            LEFT JOIN irm_certification_items ci_item ON c.id = ci_item.campaign_id
            WHERE c.reviewer_id IN (" . implode(', ', $placeholders) . ")
            GROUP BY c.id
            ORDER BY c.deadline ASC, c.id DESC
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmCertificationCampaign::fromDatabaseRow($r), $rows);
    }

    public function insertCertificationItem(
        int $campaignId,
        ?int $userEntitlementId = null,
        \App\Enums\IrmDeltaStatus $deltaStatus = \App\Enums\IrmDeltaStatus::CONFORM,
        ?int $snapshotItemId = null,
        ?string $targetUserIdentifier = null,
        ?string $targetEntitlementIdentifier = null,
        ?string $targetAccountName = null,
        ?int $userId = null,
        ?int $entitlementId = null,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO irm_certification_items (
                campaign_id, user_entitlement_id, decision,
                delta_status, snapshot_item_id, target_user_identifier,
                target_entitlement_identifier, target_account_name,
                user_id, entitlement_id
            ) VALUES (
                :campaign_id, :user_entitlement_id, 'pending',
                :delta_status, :snapshot_item_id, :target_user_identifier,
                :target_entitlement_identifier, :target_account_name,
                :user_id, :entitlement_id
            )
        ");
        $stmt->execute([
            ':campaign_id'                  => $campaignId,
            ':user_entitlement_id'          => $userEntitlementId,
            ':delta_status'                 => $deltaStatus->value,
            ':snapshot_item_id'             => $snapshotItemId,
            ':target_user_identifier'       => $targetUserIdentifier,
            ':target_entitlement_identifier'=> $targetEntitlementIdentifier,
            ':target_account_name'          => $targetAccountName,
            ':user_id'                      => $userId,
            ':entitlement_id'               => $entitlementId,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<IrmCertificationItem>
     */
    public function findCertificationItems(int $campaignId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT ci_item.*,
                   COALESCE(u.id, ci_item.user_id) AS user_id,
                   COALESCE(u.first_name, '') AS first_name,
                   COALESCE(u.last_name, '') AS last_name,
                   COALESCE(u.email, ci_item.target_user_identifier) AS user_email,
                   COALESCE(e.name, ci_item.target_entitlement_identifier) AS entitlement_name,
                   COALESCE(e.identifier, ci_item.target_entitlement_identifier) AS entitlement_identifier,
                   e.risk_level,
                   ue.assignment_type, ue.valid_from, ue.valid_until,
                   pos.name AS source_position_name,
                   decider.first_name AS decider_first_name, decider.last_name AS decider_last_name
            FROM irm_certification_items ci_item
            LEFT JOIN irm_user_entitlements ue ON ci_item.user_entitlement_id = ue.id
            LEFT JOIN users u ON COALESCE(ue.user_id, ci_item.user_id) = u.id
            LEFT JOIN irm_entitlements e ON COALESCE(ue.entitlement_id, ci_item.entitlement_id) = e.id
            LEFT JOIN org_positions pos ON ue.source_position_id = pos.id
            LEFT JOIN users decider ON ci_item.decided_by = decider.id
            WHERE ci_item.campaign_id = :campaign_id
            ORDER BY 
                CASE ci_item.delta_status 
                    WHEN 'unauthorized' THEN 1 
                    WHEN 'orphan' THEN 2 
                    WHEN 'missing' THEN 3 
                    ELSE 4 
                END ASC,
                COALESCE(ue.assignment_type, 'direct_exception') DESC,
                u.last_name ASC,
                ci_item.id ASC
        ");
        $stmt->execute([':campaign_id' => $campaignId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmCertificationItem::fromDatabaseRow($r), $rows);
    }

    public function findCertificationItemById(int $itemId): ?IrmCertificationItem
    {
        $stmt = $this->pdo->prepare("
            SELECT ci_item.*,
                   COALESCE(u.id, ci_item.user_id) AS user_id,
                   COALESCE(u.first_name, '') AS first_name,
                   COALESCE(u.last_name, '') AS last_name,
                   COALESCE(u.email, ci_item.target_user_identifier) AS user_email,
                   COALESCE(e.name, ci_item.target_entitlement_identifier) AS entitlement_name,
                   COALESCE(e.identifier, ci_item.target_entitlement_identifier) AS entitlement_identifier,
                   e.risk_level,
                   ue.assignment_type, ue.valid_from, ue.valid_until,
                   pos.name AS source_position_name,
                   decider.first_name AS decider_first_name, decider.last_name AS decider_last_name
            FROM irm_certification_items ci_item
            LEFT JOIN irm_user_entitlements ue ON ci_item.user_entitlement_id = ue.id
            LEFT JOIN users u ON COALESCE(ue.user_id, ci_item.user_id) = u.id
            LEFT JOIN irm_entitlements e ON COALESCE(ue.entitlement_id, ci_item.entitlement_id) = e.id
            LEFT JOIN org_positions pos ON ue.source_position_id = pos.id
            LEFT JOIN users decider ON ci_item.decided_by = decider.id
            WHERE ci_item.id = :item_id
            LIMIT 1
        ");
        $stmt->execute([':item_id' => $itemId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? IrmCertificationItem::fromDatabaseRow($row) : null;
    }

    public function regularizeCertificationItem(
        int $itemId,
        int $regularizedUserEntitlementId,
        int $decidedByUserId,
        DateTimeImmutable $decidedAt,
        ?string $comment = null,
        bool $isOverride = false,
    ): void {
        $params = [
            ':id'                             => $itemId,
            ':regularized_user_entitlement_id'=> $regularizedUserEntitlementId,
            ':comment'                        => $comment,
            ':decided_by'                     => $decidedByUserId,
            ':decided_at'                     => $decidedAt->format('Y-m-d H:i:s'),
        ];
        try {
            $stmt = $this->pdo->prepare("
                UPDATE irm_certification_items
                SET decision = 'regularized',
                    regularized_user_entitlement_id = :regularized_user_entitlement_id,
                    comment = :comment,
                    decided_by = :decided_by,
                    is_override = :is_override,
                    decided_at = :decided_at
                WHERE id = :id
            ");
            $stmt->execute($params + [':is_override' => $isOverride ? 1 : 0]);
        } catch (\Throwable) {
            $stmt = $this->pdo->prepare("
                UPDATE irm_certification_items
                SET decision = 'regularized',
                    regularized_user_entitlement_id = :regularized_user_entitlement_id,
                    comment = :comment,
                    decided_by = :decided_by,
                    decided_at = :decided_at
                WHERE id = :id
            ");
            $stmt->execute($params);
        }
    }

    public function decideCertificationItem(
        int $itemId,
        IrmDecision $decision,
        ?string $comment,
        int $decidedByUserId,
        DateTimeImmutable $decidedAt,
        bool $isOverride = false,
    ): void {
        $params = [
            ':id'         => $itemId,
            ':decision'   => $decision->value,
            ':comment'    => $comment,
            ':decided_by' => $decidedByUserId,
            ':decided_at' => $decidedAt->format('Y-m-d H:i:s'),
        ];
        try {
            $stmt = $this->pdo->prepare("
                UPDATE irm_certification_items
                SET decision = :decision,
                    comment = :comment,
                    decided_by = :decided_by,
                    is_override = :is_override,
                    decided_at = :decided_at
                WHERE id = :id
            ");
            $stmt->execute($params + [':is_override' => $isOverride ? 1 : 0]);
        } catch (\Throwable) {
            $stmt = $this->pdo->prepare("
                UPDATE irm_certification_items
                SET decision = :decision,
                    comment = :comment,
                    decided_by = :decided_by,
                    decided_at = :decided_at
                WHERE id = :id
            ");
            $stmt->execute($params);
        }
    }

    public function resetCertificationItem(int $itemId): void
    {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE irm_certification_items
                SET decision = 'pending',
                    comment = NULL,
                    decided_by = NULL,
                    is_override = 0,
                    decided_at = NULL
                WHERE id = :id
            ");
            $stmt->execute([':id' => $itemId]);
        } catch (\Throwable) {
            $stmt = $this->pdo->prepare("
                UPDATE irm_certification_items
                SET decision = 'pending',
                    comment = NULL,
                    decided_by = NULL,
                    decided_at = NULL
                WHERE id = :id
            ");
            $stmt->execute([':id' => $itemId]);
        }
    }

    public function updateCampaignStatus(int $campaignId, IrmCampaignStatus $status): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE irm_certification_campaigns
            SET status = :status
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'     => $campaignId,
            ':status' => $status->value,
        ]);
    }

    public function checkAndUpdateCampaignCompletion(int $campaignId): void
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) 
            FROM irm_certification_items 
            WHERE campaign_id = :campaign_id AND decision = 'pending'
        ");
        $stmt->execute([':campaign_id' => $campaignId]);
        $pending = (int) $stmt->fetchColumn();

        if ($pending === 0) {
            $this->updateCampaignStatus($campaignId, IrmCampaignStatus::COMPLETED);
        }
    }
}
