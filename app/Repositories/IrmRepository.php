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
use App\Exceptions\ConflictException;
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
        ?int $requestedByUserId = null,
    ): int {
        $reqBy = ($requestedByUserId !== null && $requestedByUserId > 0) ? $requestedByUserId : null;
        $stmt = $this->pdo->prepare("
            INSERT INTO irm_provisioning_queue
                (user_entitlement_id, action, status, attempts, requested_by_user_id, scheduled_at, created_at)
            VALUES
                (:user_entitlement_id, :action, :status, 0, :requested_by_user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':user_entitlement_id'  => $userEntitlementId,
            ':action'               => $action->value,
            ':status'               => $status->value,
            ':requested_by_user_id' => $reqBy,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Markiert einen Provisionierungs-Auftrag atomar als zwingend manuell an den
     * Berechtigungsmanager zuzustellen (F-133, z. B. bei Fachverantwortlichen-Selbstvergabe).
     */
    public function markQueueItemForceManualTicket(int $id, string $reason): void
    {
        $cleanReason = trim($reason);
        if (strlen($cleanReason) > 100) {
            $cleanReason = substr($cleanReason, 0, 100);
        }
        $stmt = $this->pdo->prepare("
            UPDATE irm_provisioning_queue
            SET force_manual_ticket = 1,
                manual_ticket_reason = :reason
            WHERE id = :id
        ");
        $stmt->execute([
            ':reason' => $cleanReason !== '' ? $cleanReason : 'business_owner_self_grant',
            ':id'     => $id,
        ]);
    }

    /**
     * @return list<IrmProvisioningQueueItem>
     */
    public function findPendingQueueItems(int $limit = 50): array
    {
        $nowStr = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            SELECT q.*,
                   ue.user_id, u.first_name, u.last_name, u.email AS user_email, u.ldap_dn,
                   e.name AS entitlement_name, e.identifier AS entitlement_identifier,
                   e.provisioning_type, e.provisioning_target, e.provisioning_connector_id,
                   ci.id AS ci_id, ci.name AS ci_name, ci.access_manager_id, ci.access_manager_position_id,
                   t.ticket_number AS manual_ticket_number, t.status AS manual_ticket_status,
                   pgr.status AS permission_grant_status
            FROM irm_provisioning_queue q
            JOIN irm_user_entitlements ue ON q.user_entitlement_id = ue.id
            JOIN users u ON ue.user_id = u.id
            JOIN irm_entitlements e ON ue.entitlement_id = e.id
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN tickets t ON q.manual_ticket_id = t.id
            LEFT JOIN permission_grant_requests pgr ON q.permission_grant_request_id = pgr.id
            WHERE q.status = 'pending'
              AND q.scheduled_at <= :now_utc
            ORDER BY q.id ASC
            LIMIT :limit
        ");
        $stmt->bindValue(':now_utc', $nowStr, PDO::PARAM_STR);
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
                   t.ticket_number AS manual_ticket_number, t.status AS manual_ticket_status,
                   pgr.status AS permission_grant_status
            FROM irm_provisioning_queue q
            JOIN irm_user_entitlements ue ON q.user_entitlement_id = ue.id
            JOIN users u ON ue.user_id = u.id
            JOIN irm_entitlements e ON ue.entitlement_id = e.id
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN tickets t ON q.manual_ticket_id = t.id
            LEFT JOIN permission_grant_requests pgr ON q.permission_grant_request_id = pgr.id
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
                   t.ticket_number AS manual_ticket_number, t.status AS manual_ticket_status,
                   pgr.status AS permission_grant_status
            FROM irm_provisioning_queue q
            JOIN irm_user_entitlements ue ON q.user_entitlement_id = ue.id
            JOIN users u ON ue.user_id = u.id
            JOIN irm_entitlements e ON ue.entitlement_id = e.id
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN tickets t ON q.manual_ticket_id = t.id
            LEFT JOIN permission_grant_requests pgr ON q.permission_grant_request_id = pgr.id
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

    public function linkPermissionGrantToQueueItem(int $id, int $permissionGrantRequestId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE irm_provisioning_queue
            SET permission_grant_request_id = :grant_id
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'       => $id,
            ':grant_id' => $permissionGrantRequestId,
        ]);
    }

    /**
     * Liefert alle auf 4-Augen-Freigabe wartenden Provisionierungsaufträge zu einem RBAC-Antrag (F-125).
     *
     * @return list<IrmProvisioningQueueItem>
     */
    public function findAwaitingApprovalQueueItemsByGrantId(int $permissionGrantRequestId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT q.*,
                   ue.user_id, u.first_name, u.last_name, u.email AS user_email, u.ldap_dn,
                   e.name AS entitlement_name, e.identifier AS entitlement_identifier,
                   e.provisioning_type, e.provisioning_target, e.provisioning_connector_id,
                   ci.id AS ci_id, ci.name AS ci_name, ci.access_manager_id, ci.access_manager_position_id,
                   t.ticket_number AS manual_ticket_number, t.status AS manual_ticket_status,
                   pgr.status AS permission_grant_status
            FROM irm_provisioning_queue q
            JOIN irm_user_entitlements ue ON q.user_entitlement_id = ue.id
            JOIN users u ON ue.user_id = u.id
            JOIN irm_entitlements e ON ue.entitlement_id = e.id
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN tickets t ON q.manual_ticket_id = t.id
            LEFT JOIN permission_grant_requests pgr ON q.permission_grant_request_id = pgr.id
            WHERE q.permission_grant_request_id = :grant_id
              AND q.status = 'awaiting_approval'
            ORDER BY q.id ASC
        ");
        $stmt->execute([':grant_id' => $permissionGrantRequestId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmProvisioningQueueItem::fromDatabaseRow($r), $rows);
    }

    /**
     * Liefert alle noch auf 4AP-Freigabe wartenden `GRANT`-Aufträge zu einem Benutzer-Entitlement (F-125).
     *
     * @return list<IrmProvisioningQueueItem>
     */
    public function findAwaitingApprovalGrantQueueItemsForUserEntitlement(int $userEntitlementId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT q.*,
                   ue.user_id, u.first_name, u.last_name, u.email AS user_email, u.ldap_dn,
                   e.name AS entitlement_name, e.identifier AS entitlement_identifier,
                   e.provisioning_type, e.provisioning_target, e.provisioning_connector_id,
                   ci.id AS ci_id, ci.name AS ci_name, ci.access_manager_id, ci.access_manager_position_id,
                   t.ticket_number AS manual_ticket_number, t.status AS manual_ticket_status,
                   pgr.status AS permission_grant_status
            FROM irm_provisioning_queue q
            JOIN irm_user_entitlements ue ON q.user_entitlement_id = ue.id
            JOIN users u ON ue.user_id = u.id
            JOIN irm_entitlements e ON ue.entitlement_id = e.id
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN tickets t ON q.manual_ticket_id = t.id
            LEFT JOIN permission_grant_requests pgr ON q.permission_grant_request_id = pgr.id
            WHERE q.user_entitlement_id = :ue_id
              AND q.action = 'grant'
              AND q.status = 'awaiting_approval'
            ORDER BY q.id ASC
        ");
        $stmt->execute([':ue_id' => $userEntitlementId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmProvisioningQueueItem::fromDatabaseRow($r), $rows);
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

    /**
     * @return list<IrmProvisioningQueueItem>
     */
    public function findStaleProcessingQueueItems(DateTimeImmutable $cutoffUtc, int $limit = 50): array
    {
        $cutoffStr = $cutoffUtc->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $safeLimit = max(1, min(500, $limit));

        $stmt = $this->pdo->prepare("
            SELECT q.*,
                   ue.user_id, u.first_name, u.last_name, u.email AS user_email, u.ldap_dn,
                   e.name AS entitlement_name, e.identifier AS entitlement_identifier,
                   e.provisioning_type, e.provisioning_target, e.provisioning_connector_id,
                   ci.id AS ci_id, ci.name AS ci_name, ci.access_manager_id, ci.access_manager_position_id,
                   t.ticket_number AS manual_ticket_number, t.status AS manual_ticket_status,
                   pgr.status AS permission_grant_status
            FROM irm_provisioning_queue q
            JOIN irm_user_entitlements ue ON q.user_entitlement_id = ue.id
            JOIN users u ON ue.user_id = u.id
            JOIN irm_entitlements e ON ue.entitlement_id = e.id
            JOIN configuration_items ci ON e.ci_id = ci.id
            LEFT JOIN tickets t ON q.manual_ticket_id = t.id
            LEFT JOIN permission_grant_requests pgr ON q.permission_grant_request_id = pgr.id
            WHERE q.status = 'processing'
              AND q.scheduled_at <= :cutoff_utc
            ORDER BY q.id ASC
            LIMIT :limit
        ");
        $stmt->bindValue(':cutoff_utc', $cutoffStr, PDO::PARAM_STR);
        $stmt->bindValue(':limit', $safeLimit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn(array $r) => IrmProvisioningQueueItem::fromDatabaseRow($r), $rows);
    }

    public function claimQueueItemForProcessing(int $id, ?DateTimeImmutable $nowUtc = null): bool
    {
        $ts = ($nowUtc ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');

        // Atomare Übernahme pending -> processing; scheduled_at speichert den Verarbeitungsbeginn für Stale-Erkennung
        $stmt = $this->pdo->prepare("
            UPDATE irm_provisioning_queue
            SET status = 'processing',
                scheduled_at = :now_utc,
                error_message = NULL
            WHERE id = :id
              AND status = 'pending'
        ");
        $stmt->execute([
            ':id'      => $id,
            ':now_utc' => $ts,
        ]);

        return $stmt->rowCount() === 1;
    }

    public function resetStuckProcessingQueueItem(
        int $id,
        IrmQueueStatus $targetStatus,
        ?string $errorMessage,
        ?DateTimeImmutable $nowUtc = null,
    ): int {
        if ($targetStatus !== IrmQueueStatus::PENDING && $targetStatus !== IrmQueueStatus::FAILED) {
            throw new \InvalidArgumentException('Ungültiger Zielstatus für Reset eines hängenden Queue-Eintrags.');
        }

        $ts = ($nowUtc ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');

        // Atomarer Zustandsübergang ausschließlich aus status = 'processing'
        $stmt = $this->pdo->prepare("
            UPDATE irm_provisioning_queue
            SET status = :target_status,
                scheduled_at = :now_utc,
                error_message = :error_message
            WHERE id = :id
              AND status = 'processing'
        ");
        $stmt->execute([
            ':id'            => $id,
            ':target_status' => $targetStatus->value,
            ':now_utc'       => $ts,
            ':error_message' => $errorMessage,
        ]);

        return $stmt->rowCount();
    }

    public function retryQueueItem(int $id, ?DateTimeImmutable $nowUtc = null): int
    {
        $ts = ($nowUtc ?? new DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');

        // SA-H06: Atomarer Zustandsübergang ausschließlich aus status = 'failed' (kein Replay abgeschlossener Jobs)
        $stmt = $this->pdo->prepare("
            UPDATE irm_provisioning_queue
            SET status = 'pending',
                scheduled_at = :now_utc,
                error_message = NULL
            WHERE id = :id
              AND status = 'failed'
        ");
        $stmt->execute([
            ':id'      => $id,
            ':now_utc' => $ts,
        ]);

        return $stmt->rowCount();
    }

    /**
     * Storniert ausstehende REVOKE-Queue-Aufträge eines User-Entitlements atomar
     * (SA-AUD-M09: verhindert das Ausführen verwaister Entzüge nach Zurücksetzen einer Rezertifizierung).
     */
    public function cancelPendingRevokeQueueItemsForUserEntitlement(
        int $userEntitlementId,
        string $reason,
        ?DateTimeImmutable $nowUtc = null,
    ): int {
        $ts = ($nowUtc ?? new DateTimeImmutable('now', $this->utc ?? new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE irm_provisioning_queue
            SET status = 'failed',
                attempts = 3,
                error_message = :reason,
                processed_at = :processed_at
            WHERE user_entitlement_id = :ue_id
              AND action = 'revoke'
              AND status = 'pending'
        ");
        $stmt->execute([
            ':ue_id'        => $userEntitlementId,
            ':reason'       => $reason,
            ':processed_at' => $ts,
        ]);

        return $stmt->rowCount();
    }

    // =========================================================================
    // 7. Rezertifizierungs-Kampagnen (Access Reviews)
    // =========================================================================

    public function insertCampaign(CreateCertificationCampaignDto $dto): int
    {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO irm_certification_campaigns
                    (name, ci_id, reviewer_id, deadline, status, campaign_type, current_phase, target_snapshot_id, trigger_source, scheduled_due_date, created_at)
                VALUES
                    (:name, :ci_id, :reviewer_id, :deadline, 'active', :campaign_type, :current_phase, :target_snapshot_id, :trigger_source, :scheduled_due_date, CURRENT_TIMESTAMP)
            ");
            $stmt->execute([
                ':name'               => $dto->name,
                ':ci_id'              => $dto->ciId,
                ':reviewer_id'        => $dto->reviewerId,
                ':deadline'           => $dto->deadline,
                ':campaign_type'      => $dto->campaignType->value,
                ':current_phase'      => $dto->campaignType->initialPhase()->value,
                ':target_snapshot_id' => $dto->targetSnapshotId,
                ':trigger_source'     => $dto->triggerSource->value,
                ':scheduled_due_date' => $dto->scheduledDueDate,
            ]);

            return (int) $this->pdo->lastInsertId();
        } catch (\PDOException $e) {
            // Kompatibilitäts-Fallback für Legacy-Schemata/Tests ohne F-105-/F-106-Spalten
            $msg = strtolower($e->getMessage());
            if (!str_contains($msg, 'current_phase')
                && !str_contains($msg, 'trigger_source')
                && !str_contains($msg, 'scheduled_due_date')
                && !str_contains($msg, 'no such column')
                && !str_contains($msg, 'unknown column')
            ) {
                throw $e;
            }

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
     * Erweitertes Einfügen eines Rezertifizierungs-Eintrags mit Phase, Auto-Übernahme und Nacherfassungs-Flag (F-106).
     */
    public function insertCertificationItemForPhase(
        int $campaignId,
        \App\Enums\IrmCampaignPhase $reviewPhase,
        ?int $userEntitlementId = null,
        \App\Enums\IrmDeltaStatus $deltaStatus = \App\Enums\IrmDeltaStatus::CONFORM,
        ?int $snapshotItemId = null,
        ?string $targetUserIdentifier = null,
        ?string $targetEntitlementIdentifier = null,
        ?string $targetAccountName = null,
        ?int $userId = null,
        ?int $entitlementId = null,
        IrmDecision $decision = IrmDecision::PENDING,
        ?string $comment = null,
        ?int $decidedBy = null,
        ?DateTimeImmutable $decidedAt = null,
        bool $isAutoResolved = false,
        bool $isCapturedInReview = false,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO irm_certification_items (
                campaign_id, review_phase, user_entitlement_id, decision,
                comment, decided_at, decided_by,
                delta_status, snapshot_item_id, target_user_identifier,
                target_entitlement_identifier, target_account_name,
                user_id, entitlement_id, is_auto_resolved, is_captured_in_review
            ) VALUES (
                :campaign_id, :review_phase, :user_entitlement_id, :decision,
                :comment, :decided_at, :decided_by,
                :delta_status, :snapshot_item_id, :target_user_identifier,
                :target_entitlement_identifier, :target_account_name,
                :user_id, :entitlement_id, :is_auto_resolved, :is_captured_in_review
            )
        ");
        $stmt->execute([
            ':campaign_id'                   => $campaignId,
            ':review_phase'                  => $reviewPhase->value,
            ':user_entitlement_id'           => $userEntitlementId,
            ':decision'                      => $decision->value,
            ':comment'                       => $comment,
            ':decided_at'                    => $decidedAt?->format('Y-m-d H:i:s'),
            ':decided_by'                    => $decidedBy,
            ':delta_status'                  => $deltaStatus->value,
            ':snapshot_item_id'              => $snapshotItemId,
            ':target_user_identifier'        => $targetUserIdentifier,
            ':target_entitlement_identifier' => $targetEntitlementIdentifier,
            ':target_account_name'           => $targetAccountName,
            ':user_id'                       => $userId,
            ':entitlement_id'                => $entitlementId,
            ':is_auto_resolved'              => $isAutoResolved ? 1 : 0,
            ':is_captured_in_review'         => $isCapturedInReview ? 1 : 0,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Schaltet eine Kombi-Kampagne atomar von Phase 1 (Soll-Soll) in Phase 2 (Soll-Ist) um (F-106).
     */
    public function advanceCampaignToPhase2(
        int $campaignId,
        int $actorUserId,
        DateTimeImmutable $completedAtUtc,
        ?int $targetSnapshotId = null,
        ?string $zeroSollJustification = null,
    ): void {
        if ($targetSnapshotId !== null && $targetSnapshotId > 0) {
            $stmt = $this->pdo->prepare("
                UPDATE irm_certification_campaigns
                SET current_phase = :phase,
                    phase1_completed_at = :completed_at,
                    phase1_completed_by = :completed_by,
                    target_snapshot_id = :snapshot_id,
                    zero_soll_justification = COALESCE(:zero_just, zero_soll_justification)
                WHERE id = :id
            ");
            $stmt->execute([
                ':id'           => $campaignId,
                ':phase'        => \App\Enums\IrmCampaignPhase::SOLL_IST->value,
                ':completed_at' => $completedAtUtc->format('Y-m-d H:i:s'),
                ':completed_by' => $actorUserId > 0 ? $actorUserId : null,
                ':snapshot_id'  => $targetSnapshotId,
                ':zero_just'    => $zeroSollJustification,
            ]);
            return;
        }

        $stmt = $this->pdo->prepare("
            UPDATE irm_certification_campaigns
            SET current_phase = :phase,
                phase1_completed_at = :completed_at,
                phase1_completed_by = :completed_by,
                zero_soll_justification = COALESCE(:zero_just, zero_soll_justification)
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'           => $campaignId,
            ':phase'        => \App\Enums\IrmCampaignPhase::SOLL_IST->value,
            ':completed_at' => $completedAtUtc->format('Y-m-d H:i:s'),
            ':completed_by' => $actorUserId > 0 ? $actorUserId : null,
            ':zero_just'    => $zeroSollJustification,
        ]);
    }

    public function recordZeroSollJustification(int $campaignId, string $justification): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE irm_certification_campaigns
            SET zero_soll_justification = :just
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'   => $campaignId,
            ':just' => $justification,
        ]);
    }

    public function countPositionEntitlementsByCiId(int $ciId): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM irm_position_entitlements pe
            INNER JOIN irm_entitlements e ON pe.entitlement_id = e.id
            WHERE e.ci_id = :ci_id
        ");
        if ($stmt === false) {
            return 0;
        }
        $stmt->execute([':ci_id' => $ciId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Liefert bestehende Stellen-Sollkonzept-Einträge für ein CI zur Anzeige im Soll-Soll-Review (F-106).
     *
     * @return list<array{position_id: int, position_name: string, position_code: string, entitlement_id: int, entitlement_name: string, entitlement_identifier: string}>
     */
    public function findPositionEntitlementsByCiId(int $ciId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT pos.id AS position_id, pos.name AS position_name, pos.code AS position_code,
                   e.id AS entitlement_id, e.name AS entitlement_name, e.identifier AS entitlement_identifier
            FROM irm_position_entitlements pe
            INNER JOIN org_positions pos ON pe.position_id = pos.id
            INNER JOIN irm_entitlements e ON pe.entitlement_id = e.id
            WHERE e.ci_id = :ci_id
            ORDER BY pos.name ASC, e.name ASC
        ");
        if ($stmt === false) {
            return [];
        }
        $stmt->execute([':ci_id' => $ciId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'position_id'            => (int) $r['position_id'],
                'position_name'          => (string) $r['position_name'],
                'position_code'          => (string) $r['position_code'],
                'entitlement_id'         => (int) $r['entitlement_id'],
                'entitlement_name'       => (string) $r['entitlement_name'],
                'entitlement_identifier' => (string) $r['entitlement_identifier'],
            ];
        }
        return $out;
    }

    /**
     * Zählt aktive IRM-Abhängigkeiten eines CIs als Schutz vor dem Wechsel `access_control_status = yes -> no` (F-106).
     *
     * @return array{active_user_entitlements: int, position_entitlements: int, active_campaigns: int, active_schedule: bool}
     */
    public function countBlockingIrmRecordsForCi(int $ciId): array
    {
        $activeUe = 0;
        $posEnt = 0;
        $activeCamp = 0;
        $activeSched = false;

        try {
            $s1 = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM irm_user_entitlements ue
                INNER JOIN irm_entitlements e ON ue.entitlement_id = e.id
                WHERE e.ci_id = :ci_id AND ue.status IN ('active', 'pending_provisioning')
            ");
            if ($s1 !== false) {
                $s1->execute([':ci_id' => $ciId]);
                $activeUe = (int) $s1->fetchColumn();
            }
        } catch (\Throwable) {
        }

        try {
            $posEnt = $this->countPositionEntitlementsByCiId($ciId);
        } catch (\Throwable) {
        }

        try {
            $s3 = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM irm_certification_campaigns
                WHERE ci_id = :ci_id AND status = 'active'
            ");
            if ($s3 !== false) {
                $s3->execute([':ci_id' => $ciId]);
                $activeCamp = (int) $s3->fetchColumn();
            }
        } catch (\Throwable) {
        }

        try {
            $s4 = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM irm_certification_schedules
                WHERE ci_id = :ci_id AND interval_type <> 'none'
            ");
            if ($s4 !== false) {
                $s4->execute([':ci_id' => $ciId]);
                $activeSched = (int) $s4->fetchColumn() > 0;
            }
        } catch (\Throwable) {
        }

        return [
            'active_user_entitlements' => $activeUe,
            'position_entitlements'    => $posEnt,
            'active_campaigns'         => $activeCamp,
            'active_schedule'          => $activeSched,
        ];
    }

    /**
     * Fügt eine einzelne Stellen-Berechtigung idempotent hinzu (ohne bestehende Zuordnungen zu löschen).
     */
    public function addPositionEntitlement(int $positionId, int $entitlementId): bool
    {
        $check = $this->pdo->prepare("
            SELECT COUNT(*) FROM irm_position_entitlements
            WHERE position_id = :pos_id AND entitlement_id = :ent_id
        ");
        $check->execute([':pos_id' => $positionId, ':ent_id' => $entitlementId]);
        if ((int) $check->fetchColumn() > 0) {
            return false;
        }

        $ins = $this->pdo->prepare("
            INSERT INTO irm_position_entitlements (position_id, entitlement_id, created_at)
            VALUES (:pos_id, :ent_id, CURRENT_TIMESTAMP)
        ");
        $ins->execute([':pos_id' => $positionId, ':ent_id' => $entitlementId]);
        return true;
    }

    /**
     * Prüft, ob ein Benutzer aktuell eine bestimmte Position aktiv besetzt (für 4AP-Selbstbegünstigungssperre).
     */
    public function isUserActiveHolderOfPosition(int $userId, int $positionId, string $todayYmd): bool
    {
        if ($userId <= 0 || $positionId <= 0) {
            return false;
        }
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM user_positions
            WHERE user_id = :user_id
              AND position_id = :pos_id
              AND valid_from <= :today_from
              AND (valid_until IS NULL OR valid_until >= :today_until)
        ");
        $stmt->execute([
            ':user_id'     => $userId,
            ':pos_id'      => $positionId,
            ':today_from'  => $todayYmd,
            ':today_until' => $todayYmd,
        ]);
        return (int) $stmt->fetchColumn() > 0;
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
                  AND decision = 'pending'
            ");
            $stmt->execute($params + [':is_override' => $isOverride ? 1 : 0]);
            if ($stmt->rowCount() === 0) {
                throw new ConflictException('Dieser Rezertifizierungs-Eintrag wurde bereits parallel entschieden.');
            }
        } catch (ConflictException $e) {
            throw $e;
        } catch (\Throwable) {
            $stmt = $this->pdo->prepare("
                UPDATE irm_certification_items
                SET decision = 'regularized',
                    regularized_user_entitlement_id = :regularized_user_entitlement_id,
                    comment = :comment,
                    decided_by = :decided_by,
                    decided_at = :decided_at
                WHERE id = :id
                  AND decision = 'pending'
            ");
            $stmt->execute($params);
            if ($stmt->rowCount() === 0) {
                throw new ConflictException('Dieser Rezertifizierungs-Eintrag wurde bereits parallel entschieden.');
            }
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
                  AND decision = 'pending'
            ");
            $stmt->execute($params + [':is_override' => $isOverride ? 1 : 0]);
            if ($stmt->rowCount() === 0) {
                throw new ConflictException('Dieser Rezertifizierungs-Eintrag wurde bereits parallel entschieden.');
            }
        } catch (ConflictException $e) {
            throw $e;
        } catch (\Throwable) {
            $stmt = $this->pdo->prepare("
                UPDATE irm_certification_items
                SET decision = :decision,
                    comment = :comment,
                    decided_by = :decided_by,
                    decided_at = :decided_at
                WHERE id = :id
                  AND decision = 'pending'
            ");
            $stmt->execute($params);
            if ($stmt->rowCount() === 0) {
                throw new ConflictException('Dieser Rezertifizierungs-Eintrag wurde bereits parallel entschieden.');
            }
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

    public function updateCampaignStatus(
        int $campaignId,
        IrmCampaignStatus $status,
        ?DateTimeImmutable $completedAtUtc = null,
    ): void {
        if ($status === IrmCampaignStatus::COMPLETED) {
            $ts = ($completedAtUtc ?? new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
            try {
                $stmt = $this->pdo->prepare("
                    UPDATE irm_certification_campaigns
                    SET status = :status,
                        completed_at = :completed_at
                    WHERE id = :id
                ");
                $stmt->execute([
                    ':id'           => $campaignId,
                    ':status'       => $status->value,
                    ':completed_at' => $ts,
                ]);
                return;
            } catch (\PDOException $e) {
                if (!str_contains(strtolower($e->getMessage()), 'completed_at')
                    && !str_contains(strtolower($e->getMessage()), 'no such column')
                    && !str_contains(strtolower($e->getMessage()), 'unknown column')
                ) {
                    throw $e;
                }
            }
        }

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

    /**
     * Prüft, ob alle Einträge einer aktiven Kampagne entschieden wurden, und schließt sie atomar ab.
     * Kombi-Kampagnen in Phase 1 (Soll-Soll) schließen NICHT automatisch ab (expliziter Übergang zu Phase 2),
     * und Kampagnen mit 0 Einträgen schließen nur über explizite Null-Soll-Bestätigung ab (F-106).
     */
    public function checkAndUpdateCampaignCompletion(int $campaignId): void
    {
        $campStmt = $this->pdo->prepare("
            SELECT status, campaign_type, current_phase FROM irm_certification_campaigns WHERE id = :id LIMIT 1
        ");
        $campRow = null;
        try {
            $campStmt->execute([':id' => $campaignId]);
            $campRow = $campStmt->fetch(PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            // Fallback für Alt-Schemata ohne current_phase
            $fallbackStmt = $this->pdo->prepare("
                SELECT status, campaign_type FROM irm_certification_campaigns WHERE id = :id LIMIT 1
            ");
            $fallbackStmt->execute([':id' => $campaignId]);
            $campRow = $fallbackStmt->fetch(PDO::FETCH_ASSOC);
        }

        if (!is_array($campRow) || (string) ($campRow['status'] ?? '') !== IrmCampaignStatus::ACTIVE->value) {
            return;
        }

        $campType = (string) ($campRow['campaign_type'] ?? 'soll_soll');
        $curPhase = (string) ($campRow['current_phase'] ?? ($campType === 'soll_ist' ? 'soll_ist' : 'soll_soll'));

        // Kombi-Kampagne in Phase 1 wartet immer auf den expliziten Phasenübergang zu Phase 2 (F-106)
        if ($campType === \App\Enums\IrmCampaignType::COMBINED->value && $curPhase === \App\Enums\IrmCampaignPhase::SOLL_SOLL->value) {
            return;
        }

        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) AS total_cnt,
                   SUM(CASE WHEN decision = 'pending' THEN 1 ELSE 0 END) AS pending_cnt
            FROM irm_certification_items
            WHERE campaign_id = :campaign_id
        ");
        $stmt->execute([':campaign_id' => $campaignId]);
        $counts = $stmt->fetch(PDO::FETCH_ASSOC);
        $total = (int) ($counts['total_cnt'] ?? 0);
        $pending = (int) ($counts['pending_cnt'] ?? 0);

        if ($total === 0 || $pending !== 0) {
            return;
        }

        $this->updateCampaignStatus($campaignId, IrmCampaignStatus::COMPLETED);
    }

    /**
     * Liefert aktive Kampagnen indexiert nach CI-ID (neueste zuerst).
     *
     * @return array<int, IrmCertificationCampaign>
     */
    public function findActiveCampaignsIndexedByCiId(): array
    {
        $indexed = [];
        foreach ($this->findAllCampaigns(IrmCampaignStatus::ACTIVE) as $camp) {
            if (!isset($indexed[$camp->ciId])) {
                $indexed[$camp->ciId] = $camp;
            }
        }
        return $indexed;
    }

    /**
     * Liefert die jeweils zuletzt abgeschlossene Kampagne pro CI-ID.
     *
     * @return array<int, IrmCertificationCampaign>
     */
    public function findLatestCompletedCampaignsIndexedByCiId(): array
    {
        $completed = $this->findAllCampaigns(IrmCampaignStatus::COMPLETED);
        usort($completed, static function (IrmCertificationCampaign $a, IrmCertificationCampaign $b): int {
            $aTs = ($a->completedAt ?? $a->createdAt)->getTimestamp();
            $bTs = ($b->completedAt ?? $b->createdAt)->getTimestamp();
            if ($aTs !== $bTs) {
                return $bTs <=> $aTs;
            }
            return $b->id <=> $a->id;
        });

        $indexed = [];
        foreach ($completed as $camp) {
            if (!isset($indexed[$camp->ciId])) {
                $indexed[$camp->ciId] = $camp;
            }
        }
        return $indexed;
    }

    /**
     * Liefert aktive interne ServiceAnker-Berechtigungsziele eines Benutzers auf einem CI
     * (optional exklusive einer bestimmten `irm_user_entitlements.id`) zur 1:1-Rollen-Konfliktprüfung
     * sowie `agent`/`lead`-Fallback-Auflösung (F-124).
     *
     * @return list<array{
     *     user_entitlement_id: int,
     *     entitlement_id: int,
     *     identifier: string,
     *     provisioning_target: ?string
     * }>
     */
    public function findActiveInternalTargetsForUserOnCi(
        int $userId,
        int $ciId,
        ?int $excludeUserEntitlementId = null,
    ): array {
        $sql = "
            SELECT ue.id AS user_entitlement_id,
                   e.id AS entitlement_id,
                   e.identifier,
                   e.provisioning_target
            FROM irm_user_entitlements ue
            INNER JOIN irm_entitlements e ON e.id = ue.entitlement_id
            WHERE ue.user_id = :user_id
              AND e.ci_id = :ci_id
              AND e.provisioning_type = :prov_type
              AND ue.status = :status_active
        ";
        $params = [
            ':user_id'       => $userId,
            ':ci_id'         => $ciId,
            ':prov_type'     => IrmProvisioningType::INTERNAL_SERVICEANKER->value,
            ':status_active' => IrmEntitlementStatus::ACTIVE->value,
        ];

        if ($excludeUserEntitlementId !== null && $excludeUserEntitlementId > 0) {
            $sql .= " AND ue.id <> :exclude_ue_id";
            $params[':exclude_ue_id'] = $excludeUserEntitlementId;
        }

        $sql .= " ORDER BY ue.id ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $rows[] = [
                'user_entitlement_id' => (int) $row['user_entitlement_id'],
                'entitlement_id'      => (int) $row['entitlement_id'],
                'identifier'          => (string) $row['identifier'],
                'provisioning_target' => isset($row['provisioning_target']) && $row['provisioning_target'] !== null
                    ? (string) $row['provisioning_target']
                    : null,
            ];
        }

        return $rows;
    }
}
