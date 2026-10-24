<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\ApprovalStatus;
use App\Enums\CiRelationType;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\KedbStatus;
use App\Models\CiRelationship;
use App\Models\ConfigurationItem;
use App\Models\KnownError;
use App\Models\TicketApproval;
use App\Models\TicketAssetLink;
use DateTimeImmutable;
use PDO;

/**
 * Kapselt alle Datenbankoperationen für CMDB, Beziehungen, Ticket-Asset-Links,
 * Genehmigungsworkflows und KEDB (Meilenstein 4).
 * Strikt ohne Transaktionssteuerung und Geschäftslogik gemäß Architekturregel 3.
 */
class CmdbRepository
{
    public function __construct(
        private PDO $pdo,
    ) {}

    // =========================================================================
    // 1. Configuration Items (CIs)
    // =========================================================================

    public function findById(int $id): ?ConfigurationItem
    {
        $stmt = $this->pdo->prepare("
            SELECT ci.*, u.first_name, u.last_name, u.email as owner_email
            FROM `configuration_items` ci
            LEFT JOIN `users` u ON ci.owner_id = u.id
            WHERE ci.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? ConfigurationItem::fromDatabaseRow($row) : null;
    }

    public function findByCiNumber(string $ciNumber): ?ConfigurationItem
    {
        $stmt = $this->pdo->prepare("
            SELECT ci.*, u.first_name, u.last_name, u.email as owner_email
            FROM `configuration_items` ci
            LEFT JOIN `users` u ON ci.owner_id = u.id
            WHERE ci.ci_number = :ci_number
            LIMIT 1
        ");
        $stmt->execute([':ci_number' => $ciNumber]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? ConfigurationItem::fromDatabaseRow($row) : null;
    }

    public function findByAssetTag(string $assetTag): ?ConfigurationItem
    {
        $stmt = $this->pdo->prepare("
            SELECT ci.*, u.first_name, u.last_name, u.email as owner_email
            FROM `configuration_items` ci
            LEFT JOIN `users` u ON ci.owner_id = u.id
            WHERE ci.asset_tag = :asset_tag
            LIMIT 1
        ");
        $stmt->execute([':asset_tag' => $assetTag]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? ConfigurationItem::fromDatabaseRow($row) : null;
    }

    public function findBySerialNumber(string $serialNumber): ?ConfigurationItem
    {
        $stmt = $this->pdo->prepare("
            SELECT ci.*, u.first_name, u.last_name, u.email as owner_email
            FROM `configuration_items` ci
            LEFT JOIN `users` u ON ci.owner_id = u.id
            WHERE JSON_UNQUOTE(JSON_EXTRACT(ci.attributes, '$.serial_number')) = :serial1
               OR JSON_UNQUOTE(JSON_EXTRACT(ci.attributes, '$.serial')) = :serial2
            LIMIT 1
        ");
        $stmt->execute([
            ':serial1' => $serialNumber,
            ':serial2' => $serialNumber,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? ConfigurationItem::fromDatabaseRow($row) : null;
    }

    public function findByMacAddress(string $macAddress): ?ConfigurationItem
    {
        $stmt = $this->pdo->prepare("
            SELECT ci.*, u.first_name, u.last_name, u.email as owner_email
            FROM `configuration_items` ci
            LEFT JOIN `users` u ON ci.owner_id = u.id
            WHERE JSON_UNQUOTE(JSON_EXTRACT(ci.attributes, '$.mac_address')) = :mac1
               OR JSON_UNQUOTE(JSON_EXTRACT(ci.attributes, '$.mac')) = :mac2
            LIMIT 1
        ");
        $stmt->execute([
            ':mac1' => $macAddress,
            ':mac2' => $macAddress,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? ConfigurationItem::fromDatabaseRow($row) : null;
    }

    public function findByNameOrHost(string $host): ?ConfigurationItem
    {
        $stmt = $this->pdo->prepare("
            SELECT ci.*, u.first_name, u.last_name, u.email as owner_email
            FROM `configuration_items` ci
            LEFT JOIN `users` u ON ci.owner_id = u.id
            WHERE ci.name = :name
               OR ci.ci_number = :ci_number
               OR ci.asset_tag = :asset_tag
               OR ci.ip_address = :ip
            LIMIT 1
        ");
        $stmt->execute([
            ':name'      => $host,
            ':ci_number' => $host,
            ':asset_tag' => $host,
            ':ip'        => $host,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? ConfigurationItem::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<ConfigurationItem>
     */
    public function findAll(?CiType $type = null, ?CiStatus $status = null, ?string $search = null): array
    {
        return $this->findPaged($type, $status, $search, 500, 0);
    }

    public function findPaged(?CiType $type = null, ?CiStatus $status = null, ?string $search = null, int $limit = 500, int $offset = 0): array
    {
        $sql = "
            SELECT ci.*, u.first_name, u.last_name, u.email as owner_email
            FROM `configuration_items` ci
            LEFT JOIN `users` u ON ci.owner_id = u.id
            WHERE 1=1
        ";
        $params = [];

        if ($type !== null) {
            $sql .= " AND ci.type = :type";
            $params[':type'] = $type->value;
        }

        if ($status !== null) {
            $sql .= " AND ci.status = :status";
            $params[':status'] = $status->value;
        }

        if ($search !== null && trim($search) !== '') {
            $sql .= " AND (ci.name LIKE :search1 OR ci.ci_number LIKE :search2 OR ci.ip_address LIKE :search3 OR ci.location LIKE :search4 OR ci.asset_tag LIKE :search5)";
            $searchTerm = '%' . trim($search) . '%';
            $params[':search1'] = $searchTerm;
            $params[':search2'] = $searchTerm;
            $params[':search3'] = $searchTerm;
            $params[':search4'] = $searchTerm;
            $params[':search5'] = $searchTerm;
        }

        $safeLimit  = max(1, min(1000, $limit));
        $safeOffset = max(0, $offset);
        $sql .= " ORDER BY ci.name ASC OFFSET {$safeOffset} ROWS FETCH NEXT {$safeLimit} ROWS ONLY";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = ConfigurationItem::fromDatabaseRow($row);
        }

        return $items;
    }

    /**
     * @param array<string, mixed>|null $attributes
     */
    public function insertCi(
        string $ciNumber,
        string $name,
        CiType $type,
        CiStatus $status,
        ?int $ownerId,
        ?string $location,
        ?string $ipAddress,
        ?array $attributes,
        ?string $assetTag = null,
        ?string $barcodeData = null,
        ?string $discoverySource = null,
        ?DateTimeImmutable $lastDiscoverySyncAt = null,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `configuration_items`
                (`ci_number`, `asset_tag`, `barcode_data`, `name`, `type`, `status`, `owner_id`, `location`, `ip_address`, `attributes`, `discovery_source`, `last_discovery_sync_at`, `created_at`, `updated_at`)
            VALUES
                (:ci_number, :asset_tag, :barcode_data, :name, :type, :status, :owner_id, :location, :ip_address, :attributes, :discovery_source, :last_discovery_sync_at, UTC_TIMESTAMP(), UTC_TIMESTAMP())
        ");

        $stmt->execute([
            ':ci_number'              => $ciNumber,
            ':asset_tag'              => $assetTag,
            ':barcode_data'           => $barcodeData,
            ':name'                   => $name,
            ':type'                   => $type->value,
            ':status'                 => $status->value,
            ':owner_id'               => $ownerId,
            ':location'               => $location,
            ':ip_address'             => $ipAddress,
            ':attributes'             => $attributes !== null ? json_encode($attributes, JSON_THROW_ON_ERROR) : null,
            ':discovery_source'       => $discoverySource,
            ':last_discovery_sync_at' => $lastDiscoverySyncAt?->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Aktualisiert CI-Felder aus Discovery-Ingest (IP, Attribute, Location, Sync-Zeitstempel).
     * @param array<string, mixed> $data
     */
    public function updateCiDiscovery(int $id, array $data): void
    {
        $fields = [];
        $params = [':id' => $id];

        if (array_key_exists('name', $data) && $data['name'] !== null) {
            $fields[] = "`name` = :name";
            $params[':name'] = (string) $data['name'];
        }
        if (array_key_exists('type', $data) && $data['type'] instanceof CiType) {
            $fields[] = "`type` = :type";
            $params[':type'] = $data['type']->value;
        }
        if (array_key_exists('location', $data)) {
            $fields[] = "`location` = :location";
            $params[':location'] = $data['location'];
        }
        if (array_key_exists('ip_address', $data)) {
            $fields[] = "`ip_address` = :ip_address";
            $params[':ip_address'] = $data['ip_address'];
        }
        if (array_key_exists('attributes', $data)) {
            $fields[] = "`attributes` = :attributes";
            $params[':attributes'] = is_array($data['attributes']) ? json_encode($data['attributes'], JSON_THROW_ON_ERROR) : $data['attributes'];
        }
        if (array_key_exists('asset_tag', $data) && $data['asset_tag'] !== null) {
            $fields[] = "`asset_tag` = :asset_tag";
            $params[':asset_tag'] = $data['asset_tag'];
        }
        if (array_key_exists('owner_id', $data) && $data['owner_id'] !== null) {
            $fields[] = "`owner_id` = :owner_id";
            $params[':owner_id'] = (int) $data['owner_id'];
        }
        if (array_key_exists('discovery_source', $data)) {
            $fields[] = "`discovery_source` = :discovery_source";
            $params[':discovery_source'] = (string) $data['discovery_source'];
        }
        if (array_key_exists('last_discovery_sync_at', $data)) {
            $fields[] = "`last_discovery_sync_at` = :last_discovery_sync_at";
            $val = $data['last_discovery_sync_at'];
            $params[':last_discovery_sync_at'] = $val instanceof DateTimeImmutable ? $val->format('Y-m-d H:i:s') : (string) $val;
        }

        $fields[] = "`updated_at` = UTC_TIMESTAMP()";

        $sql = "UPDATE `configuration_items` SET " . implode(', ', $fields) . " WHERE `id` = :id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findRecentTicketsForCi(int $ciId, int $limit = 5, int $offset = 0): array
    {
        $safeLimit  = max(1, $limit);
        $safeOffset = max(0, $offset);
        $stmt = $this->pdo->prepare("
            SELECT t.id, t.ticket_number, t.title, t.type, t.status, t.priority, t.created_at, tal.impact_type
            FROM `ticket_asset_links` tal
            INNER JOIN `tickets` t ON tal.ticket_id = t.id
            WHERE tal.ci_id = :ci_id
            ORDER BY t.created_at DESC
            OFFSET {$safeOffset} ROWS FETCH NEXT {$safeLimit} ROWS ONLY
        ");
        $stmt->bindValue(':ci_id', $ciId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function updateStatus(int $ciId, CiStatus $status): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `configuration_items`
            SET `status` = :status, `updated_at` = UTC_TIMESTAMP()
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':status' => $status->value,
            ':id'     => $ciId,
        ]);
    }

    // =========================================================================
    // 2. CI Beziehungen (Topology / Dependencies)
    // =========================================================================

    public function insertRelationship(int $parentCiId, int $childCiId, CiRelationType $relationType): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `ci_relationships`
                (`parent_ci_id`, `child_ci_id`, `relation_type`, `created_at`)
            VALUES
                (:parent_id, :child_id, :relation_type, UTC_TIMESTAMP())
        ");
        $stmt->execute([
            ':parent_id'     => $parentCiId,
            ':child_id'      => $childCiId,
            ':relation_type' => $relationType->value,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<CiRelationship>
     */
    public function findRelationshipsForCi(int $ciId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT r.*,
                   p.ci_number as parent_ci_number, p.name as parent_ci_name,
                   c.ci_number as child_ci_number, c.name as child_ci_name
            FROM `ci_relationships` r
            INNER JOIN `configuration_items` p ON r.parent_ci_id = p.id
            INNER JOIN `configuration_items` c ON r.child_ci_id = c.id
            WHERE r.parent_ci_id = :parent_ci_id OR r.child_ci_id = :child_ci_id
            ORDER BY r.created_at ASC
        ");
        $stmt->execute([
            ':parent_ci_id' => $ciId,
            ':child_ci_id'  => $ciId,
        ]);

        $relationships = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $relationships[] = CiRelationship::fromDatabaseRow($row);
        }

        return $relationships;
    }

    // =========================================================================
    // 3. Ticket Asset Links
    // =========================================================================

    public function linkTicketToAsset(int $ticketId, int $ciId, string $impactType = 'affected'): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_asset_links`
                (`ticket_id`, `ci_id`, `impact_type`, `created_at`)
            VALUES
                (:ticket_id, :ci_id, :impact_type, UTC_TIMESTAMP())
            ON DUPLICATE KEY UPDATE `impact_type` = VALUES(`impact_type`)
        ");
        $stmt->execute([
            ':ticket_id'   => $ticketId,
            ':ci_id'       => $ciId,
            ':impact_type' => $impactType,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function unlinkTicketAsset(int $ticketId, int $ciId): void
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM `ticket_asset_links`
            WHERE `ticket_id` = :ticket_id AND `ci_id` = :ci_id
        ");
        $stmt->execute([
            ':ticket_id' => $ticketId,
            ':ci_id'     => $ciId,
        ]);
    }

    /**
     * @return list<TicketAssetLink>
     */
    public function findAssetsByTicketId(int $ticketId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT tal.*, ci.ci_number, ci.name, ci.type, ci.status
            FROM `ticket_asset_links` tal
            INNER JOIN `configuration_items` ci ON tal.ci_id = ci.id
            WHERE tal.ticket_id = :ticket_id
            ORDER BY ci.name ASC
        ");
        $stmt->execute([':ticket_id' => $ticketId]);

        $links = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $links[] = TicketAssetLink::fromDatabaseRow($row);
        }

        return $links;
    }

    // =========================================================================
    // 4. Ticket Approvals
    // =========================================================================

    public function insertApproval(
        int $ticketId,
        int $stepNumber,
        ?int $approverId,
        string $roleSlug,
        ApprovalStatus $status = ApprovalStatus::PENDING,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_approvals`
                (`ticket_id`, `step_number`, `approver_id`, `role_slug`, `status`, `created_at`)
            VALUES
                (:ticket_id, :step_number, :approver_id, :role_slug, :status, UTC_TIMESTAMP())
        ");
        $stmt->execute([
            ':ticket_id'   => $ticketId,
            ':step_number' => $stepNumber,
            ':approver_id' => $approverId,
            ':role_slug'   => $roleSlug,
            ':status'      => $status->value,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findApprovalById(int $id): ?TicketApproval
    {
        $stmt = $this->pdo->prepare("
            SELECT ta.*, u.first_name, u.last_name
            FROM `ticket_approvals` ta
            LEFT JOIN `users` u ON ta.approver_id = u.id
            WHERE ta.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? TicketApproval::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<TicketApproval>
     */
    public function findApprovalsByTicketId(int $ticketId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT ta.*, u.first_name, u.last_name
            FROM `ticket_approvals` ta
            LEFT JOIN `users` u ON ta.approver_id = u.id
            WHERE ta.ticket_id = :ticket_id
            ORDER BY ta.step_number ASC, ta.id ASC
        ");
        $stmt->execute([':ticket_id' => $ticketId]);

        $approvals = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $approvals[] = TicketApproval::fromDatabaseRow($row);
        }

        return $approvals;
    }

    public function updateApprovalDecision(
        int $approvalId,
        ApprovalStatus $status,
        ?string $comment,
        int $approverId,
        DateTimeImmutable $decidedAtUtc,
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE `ticket_approvals`
            SET `status` = :status,
                `comment` = :comment,
                `approver_id` = :approver_id,
                `decided_at` = :decided_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':status'      => $status->value,
            ':comment'     => $comment,
            ':approver_id' => $approverId,
            ':decided_at'  => $decidedAtUtc->format('Y-m-d H:i:s'),
            ':id'          => $approvalId,
        ]);
    }

    // =========================================================================
    // 5. Known Error Database (KEDB)
    // =========================================================================

    public function insertKnownError(
        string $kedbNumber,
        ?int $problemTicketId,
        string $title,
        string $rootCause,
        string $workaround,
        KedbStatus $status,
        int $createdBy,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `known_errors`
                (`kedb_number`, `problem_ticket_id`, `title`, `root_cause`, `workaround`, `status`, `created_by`, `created_at`, `updated_at`)
            VALUES
                (:kedb_number, :problem_ticket_id, :title, :root_cause, :workaround, :status, :created_by, UTC_TIMESTAMP(), UTC_TIMESTAMP())
        ");
        $stmt->execute([
            ':kedb_number'        => $kedbNumber,
            ':problem_ticket_id'  => $problemTicketId,
            ':title'              => $title,
            ':root_cause'         => $rootCause,
            ':workaround'         => $workaround,
            ':status'             => $status->value,
            ':created_by'         => $createdBy,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findKnownErrorById(int $id): ?KnownError
    {
        $stmt = $this->pdo->prepare("
            SELECT ke.*, t.ticket_number as problem_ticket_number, u.first_name, u.last_name
            FROM `known_errors` ke
            LEFT JOIN `tickets` t ON ke.problem_ticket_id = t.id
            LEFT JOIN `users` u ON ke.created_by = u.id
            WHERE ke.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? KnownError::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<KnownError>
     */
    public function findAllKnownErrors(?KedbStatus $status = null): array
    {
        $sql = "
            SELECT ke.*, t.ticket_number as problem_ticket_number, u.first_name, u.last_name
            FROM `known_errors` ke
            LEFT JOIN `tickets` t ON ke.problem_ticket_id = t.id
            LEFT JOIN `users` u ON ke.created_by = u.id
        ";
        $params = [];

        if ($status !== null) {
            $sql .= " WHERE ke.status = :status";
            $params[':status'] = $status->value;
        }

        $sql .= " ORDER BY ke.created_at DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $list = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $list[] = KnownError::fromDatabaseRow($row);
        }

        return $list;
    }
}
