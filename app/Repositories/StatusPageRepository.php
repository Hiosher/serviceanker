<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\SaveBroadcastDto;
use App\DTOs\SaveMonitoredServiceDto;
use App\Enums\BroadcastSeverity;
use App\Enums\BroadcastStatus;
use App\Enums\ServiceHealthStatus;
use App\Models\BroadcastSubscriber;
use App\Models\MonitoredService;
use App\Models\ServiceIncidentBroadcast;
use DateTimeImmutable;
use PDO;

class StatusPageRepository
{
    public function __construct(
        protected ?PDO $pdo = null,
    ) {}

    public function findServiceById(int $id): ?MonitoredService
    {
        $stmt = $this->pdo->prepare("
            SELECT ms.*, sc.name AS service_center_name, ci.name AS ci_name, ci.ci_number
            FROM monitored_services ms
            LEFT JOIN service_centers sc ON ms.service_center_id = sc.id
            LEFT JOIN configuration_items ci ON ms.ci_id = ci.id
            WHERE ms.id = :id
            LIMIT 1
        ");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->mapService($row) : null;
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds null = uneingeschränkt; sonst ausschließlich nicht-vertrauliche SCs + erlaubte SC-IDs
     * @return list<MonitoredService>
     */
    public function findAllServices(bool $publicOnly = false, ?array $allowedServiceCenterIds = null): array
    {
        $sql = "
            SELECT ms.*, sc.name AS service_center_name, ci.name AS ci_name, ci.ci_number
            FROM monitored_services ms
            LEFT JOIN service_centers sc ON ms.service_center_id = sc.id
            LEFT JOIN configuration_items ci ON ms.ci_id = ci.id
        ";
        $where = [];
        $params = [];
        if ($publicOnly) {
            $where[] = 'ms.is_visible_public = 1';
            $where[] = 'COALESCE(sc.is_confidential, 0) = 0';
        }
        $confClause = $this->buildConfidentialScopeCondition($allowedServiceCenterIds, 'ms.service_center_id', 'sc', 'svc_sc', $params);
        if ($confClause !== '') {
            $where[] = $confClause;
        }
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= " ORDER BY ms.display_order ASC, ms.name ASC";

        if ($params !== []) {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
        } else {
            $stmt = $this->pdo->query($sql);
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map($this->mapService(...), $rows);
    }

    /**
     * @return list<MonitoredService>
     */
    public function findServicesByCenter(int $serviceCenterId, bool $publicOnly = false): array
    {
        $sql = "
            SELECT ms.*, sc.name AS service_center_name, ci.name AS ci_name, ci.ci_number
            FROM monitored_services ms
            LEFT JOIN service_centers sc ON ms.service_center_id = sc.id
            LEFT JOIN configuration_items ci ON ms.ci_id = ci.id
            WHERE ms.service_center_id = :service_center_id
        ";
        if ($publicOnly) {
            $sql .= " AND ms.is_visible_public = 1";
        }
        $sql .= " ORDER BY ms.display_order ASC, ms.name ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['service_center_id' => $serviceCenterId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map($this->mapService(...), $rows);
    }

    public function insertService(SaveMonitoredServiceDto $dto, DateTimeImmutable $now): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO monitored_services (
                service_center_id, name, description, current_status, ci_id,
                display_order, is_visible_public, created_at, updated_at
            ) VALUES (
                :service_center_id, :name, :description, :current_status, :ci_id,
                :display_order, :is_visible_public, :created_at, :updated_at
            )
        ");
        $stmt->execute([
            'service_center_id' => $dto->serviceCenterId,
            'name'              => $dto->name,
            'description'       => $dto->description,
            'current_status'    => $dto->currentStatus->value,
            'ci_id'             => $dto->ciId,
            'display_order'     => $dto->displayOrder,
            'is_visible_public' => $dto->isVisiblePublic ? 1 : 0,
            'created_at'        => $now->format('Y-m-d H:i:s'),
            'updated_at'        => $now->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateService(int $id, SaveMonitoredServiceDto $dto, DateTimeImmutable $now): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE monitored_services
            SET service_center_id = :service_center_id,
                name = :name,
                description = :description,
                current_status = :current_status,
                ci_id = :ci_id,
                display_order = :display_order,
                is_visible_public = :is_visible_public,
                updated_at = :updated_at
            WHERE id = :id
        ");
        $stmt->execute([
            'id'                => $id,
            'service_center_id' => $dto->serviceCenterId,
            'name'              => $dto->name,
            'description'       => $dto->description,
            'current_status'    => $dto->currentStatus->value,
            'ci_id'             => $dto->ciId,
            'display_order'     => $dto->displayOrder,
            'is_visible_public' => $dto->isVisiblePublic ? 1 : 0,
            'updated_at'        => $now->format('Y-m-d H:i:s'),
        ]);
    }

    public function updateServiceStatus(int $id, ServiceHealthStatus $status, DateTimeImmutable $now): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE monitored_services
            SET current_status = :status, updated_at = :updated_at
            WHERE id = :id
        ");
        $stmt->execute([
            'id'         => $id,
            'status'     => $status->value,
            'updated_at' => $now->format('Y-m-d H:i:s'),
        ]);
    }

    public function deleteService(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM monitored_services WHERE id = :id");
        $stmt->execute(['id' => $id]);
    }

    public function findBroadcastById(int $id): ?ServiceIncidentBroadcast
    {
        $stmt = $this->pdo->prepare("
            SELECT sib.*,
                   ms.name AS service_name,
                   COALESCE(ms.is_visible_public, 1) AS service_is_public,
                   CONCAT(u.first_name, ' ', u.last_name) AS created_by_name,
                   (SELECT COUNT(*) FROM service_broadcast_subscribers sbs WHERE sbs.broadcast_id = sib.id) AS subscriber_count,
                   (SELECT COUNT(*) FROM service_broadcast_tickets sbt WHERE sbt.broadcast_id = sib.id) AS linked_ticket_count
            FROM service_incidents_broadcasts sib
            LEFT JOIN monitored_services ms ON sib.service_id = ms.id
            LEFT JOIN users u ON sib.created_by_user_id = u.id
            WHERE sib.id = :id
            LIMIT 1
        ");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->mapBroadcast($row) : null;
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds null = uneingeschränkt; sonst globale Broadcasts, nicht-vertrauliche SCs + erlaubte SC-IDs
     * @return list<ServiceIncidentBroadcast>
     */
    public function findAllBroadcasts(?bool $activeOnly = null, ?array $allowedServiceCenterIds = null): array
    {
        $sql = "
            SELECT sib.*,
                   ms.name AS service_name,
                   COALESCE(ms.is_visible_public, 1) AS service_is_public,
                   CONCAT(u.first_name, ' ', u.last_name) AS created_by_name,
                   (SELECT COUNT(*) FROM service_broadcast_subscribers sbs WHERE sbs.broadcast_id = sib.id) AS subscriber_count,
                   (SELECT COUNT(*) FROM service_broadcast_tickets sbt WHERE sbt.broadcast_id = sib.id) AS linked_ticket_count
            FROM service_incidents_broadcasts sib
            LEFT JOIN monitored_services ms ON sib.service_id = ms.id
            LEFT JOIN service_centers sc ON ms.service_center_id = sc.id
            LEFT JOIN users u ON sib.created_by_user_id = u.id
        ";
        $where = [];
        $params = [];
        if ($activeOnly === true) {
            $where[] = "sib.status != 'resolved'";
        } elseif ($activeOnly === false) {
            $where[] = "sib.status = 'resolved'";
        }
        $confClause = $this->buildConfidentialScopeCondition($allowedServiceCenterIds, 'ms.service_center_id', 'sc', 'bc_sc', $params);
        if ($confClause !== '') {
            $where[] = $confClause;
        }
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= " ORDER BY sib.start_time DESC, sib.id DESC";

        if ($params !== []) {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
        } else {
            $stmt = $this->pdo->query($sql);
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map($this->mapBroadcast(...), $rows);
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds null = uneingeschränkt; sonst globale Banner, nicht-vertrauliche SCs + erlaubte SC-IDs
     * @return list<ServiceIncidentBroadcast>
     */
    public function findActivePortalBanners(bool $publicOnly = false, ?array $allowedServiceCenterIds = null): array
    {
        $sql = "
            SELECT sib.*,
                   ms.name AS service_name,
                   COALESCE(ms.is_visible_public, 1) AS service_is_public,
                   CONCAT(u.first_name, ' ', u.last_name) AS created_by_name,
                   (SELECT COUNT(*) FROM service_broadcast_subscribers sbs WHERE sbs.broadcast_id = sib.id) AS subscriber_count,
                   (SELECT COUNT(*) FROM service_broadcast_tickets sbt WHERE sbt.broadcast_id = sib.id) AS linked_ticket_count
            FROM service_incidents_broadcasts sib
            LEFT JOIN monitored_services ms ON sib.service_id = ms.id
            LEFT JOIN service_centers sc ON ms.service_center_id = sc.id
            LEFT JOIN users u ON sib.created_by_user_id = u.id
        ";
        $where = [
            'sib.show_banner_in_portal = 1',
            "sib.status != 'resolved'",
        ];
        $params = [];
        if ($publicOnly) {
            $where[] = '(sib.service_id IS NULL OR (ms.is_visible_public = 1 AND COALESCE(sc.is_confidential, 0) = 0))';
        }
        $confClause = $this->buildConfidentialScopeCondition($allowedServiceCenterIds, 'ms.service_center_id', 'sc', 'bn_sc', $params);
        if ($confClause !== '') {
            $where[] = $confClause;
        }
        $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= " ORDER BY CASE WHEN sib.severity = 'critical' THEN 1 ELSE 0 END DESC, sib.start_time DESC";

        if ($params !== []) {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
        } else {
            $stmt = $this->pdo->query($sql);
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map($this->mapBroadcast(...), $rows);
    }

    /**
     * Erzeugt ein Multi-DBMS-portables SQL-Prädikat zur Isolation vertraulicher Service-Center (SA-AUD-H04).
     *
     * @param list<int>|null $allowedServiceCenterIds
     * @param array<string, mixed> $params
     */
    private function buildConfidentialScopeCondition(
        ?array $allowedServiceCenterIds,
        string $scColumnExpr,
        string $scAlias,
        string $paramPrefix,
        array &$params,
    ): string {
        if ($allowedServiceCenterIds === null) {
            return '';
        }

        $cleanIds = array_values(array_unique(array_filter(
            array_map('intval', $allowedServiceCenterIds),
            static fn(int $id): bool => $id > 0
        )));

        if ($cleanIds === []) {
            return "({$scColumnExpr} IS NULL OR COALESCE({$scAlias}.is_confidential, 0) = 0)";
        }

        $placeholders = [];
        foreach ($cleanIds as $idx => $scId) {
            $key = ':' . $paramPrefix . '_' . $idx;
            $placeholders[] = $key;
            $params[$key] = $scId;
        }

        return "({$scColumnExpr} IS NULL OR COALESCE({$scAlias}.is_confidential, 0) = 0 OR {$scColumnExpr} IN (" . implode(', ', $placeholders) . '))';
    }

    /**
     * @return list<ServiceIncidentBroadcast>
     */
    public function findActiveMaintenanceWindows(): array
    {
        $stmt = $this->pdo->query("
            SELECT sib.*,
                   ms.name AS service_name,
                   COALESCE(ms.is_visible_public, 1) AS service_is_public,
                   CONCAT(u.first_name, ' ', u.last_name) AS created_by_name,
                   (SELECT COUNT(*) FROM service_broadcast_subscribers sbs WHERE sbs.broadcast_id = sib.id) AS subscriber_count,
                   (SELECT COUNT(*) FROM service_broadcast_tickets sbt WHERE sbt.broadcast_id = sib.id) AS linked_ticket_count
            FROM service_incidents_broadcasts sib
            LEFT JOIN monitored_services ms ON sib.service_id = ms.id
            LEFT JOIN users u ON sib.created_by_user_id = u.id
            WHERE sib.pause_sla = 1
              AND sib.status != 'resolved'
            ORDER BY sib.start_time ASC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map($this->mapBroadcast(...), $rows);
    }

    /**
     * @return list<ServiceIncidentBroadcast>
     */
    public function findBroadcastsByService(int $serviceId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT sib.*,
                   ms.name AS service_name,
                   COALESCE(ms.is_visible_public, 1) AS service_is_public,
                   CONCAT(u.first_name, ' ', u.last_name) AS created_by_name,
                   (SELECT COUNT(*) FROM service_broadcast_subscribers sbs WHERE sbs.broadcast_id = sib.id) AS subscriber_count,
                   (SELECT COUNT(*) FROM service_broadcast_tickets sbt WHERE sbt.broadcast_id = sib.id) AS linked_ticket_count
            FROM service_incidents_broadcasts sib
            LEFT JOIN monitored_services ms ON sib.service_id = ms.id
            LEFT JOIN users u ON sib.created_by_user_id = u.id
            WHERE sib.service_id = :service_id
            ORDER BY sib.start_time DESC
        ");
        $stmt->execute(['service_id' => $serviceId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map($this->mapBroadcast(...), $rows);
    }

    public function insertBroadcast(SaveBroadcastDto $dto, DateTimeImmutable $now): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO service_incidents_broadcasts (
                service_id, title, message, severity, status, start_time, end_time,
                pause_sla, show_banner_in_portal, created_by_user_id, created_at, updated_at
            ) VALUES (
                :service_id, :title, :message, :severity, :status, :start_time, :end_time,
                :pause_sla, :show_banner_in_portal, :created_by_user_id, :created_at, :updated_at
            )
        ");
        $stmt->execute([
            'service_id'            => $dto->serviceId,
            'title'                 => $dto->title,
            'message'               => $dto->message,
            'severity'              => $dto->severity->value,
            'status'                => $dto->status->value,
            'start_time'            => $dto->startTime->format('Y-m-d H:i:s'),
            'end_time'              => $dto->endTime?->format('Y-m-d H:i:s'),
            'pause_sla'             => $dto->pauseSla ? 1 : 0,
            'show_banner_in_portal' => $dto->showBannerInPortal ? 1 : 0,
            'created_by_user_id'    => $dto->userId,
            'created_at'            => $now->format('Y-m-d H:i:s'),
            'updated_at'            => $now->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateBroadcast(int $id, SaveBroadcastDto $dto, DateTimeImmutable $now): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE service_incidents_broadcasts
            SET service_id = :service_id,
                title = :title,
                message = :message,
                severity = :severity,
                status = :status,
                start_time = :start_time,
                end_time = :end_time,
                pause_sla = :pause_sla,
                show_banner_in_portal = :show_banner_in_portal,
                updated_at = :updated_at
            WHERE id = :id
        ");
        $stmt->execute([
            'id'                    => $id,
            'service_id'            => $dto->serviceId,
            'title'                 => $dto->title,
            'message'               => $dto->message,
            'severity'              => $dto->severity->value,
            'status'                => $dto->status->value,
            'start_time'            => $dto->startTime->format('Y-m-d H:i:s'),
            'end_time'              => $dto->endTime?->format('Y-m-d H:i:s'),
            'pause_sla'             => $dto->pauseSla ? 1 : 0,
            'show_banner_in_portal' => $dto->showBannerInPortal ? 1 : 0,
            'updated_at'            => $now->format('Y-m-d H:i:s'),
        ]);
    }

    public function updateBroadcastStatus(
        int $id,
        BroadcastStatus $status,
        ?DateTimeImmutable $endTime,
        DateTimeImmutable $now,
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE service_incidents_broadcasts
            SET status = :status,
                end_time = :end_time,
                show_banner_in_portal = CASE WHEN :is_resolved = 1 THEN 0 ELSE show_banner_in_portal END,
                updated_at = :updated_at
            WHERE id = :id
        ");
        $stmt->execute([
            'id'          => $id,
            'status'      => $status->value,
            'is_resolved' => ($status === BroadcastStatus::RESOLVED) ? 1 : 0,
            'end_time'    => $endTime?->format('Y-m-d H:i:s'),
            'updated_at'  => $now->format('Y-m-d H:i:s'),
        ]);
    }

    public function deleteBroadcast(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM service_incidents_broadcasts WHERE id = :id");
        $stmt->execute(['id' => $id]);
    }

    public function addSubscriber(int $broadcastId, ?int $userId, string $email, DateTimeImmutable $now): void
    {
        $normalizedEmail = strtolower(trim($email));
        $checkStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM service_broadcast_subscribers
            WHERE broadcast_id = :broadcast_id AND email = :email
        ");
        $checkStmt->execute([
            'broadcast_id' => $broadcastId,
            'email'        => $normalizedEmail,
        ]);

        if ((int) $checkStmt->fetchColumn() > 0) {
            $stmt = $this->pdo->prepare("
                UPDATE service_broadcast_subscribers
                SET user_id = :user_id
                WHERE broadcast_id = :broadcast_id AND email = :email
            ");
            $stmt->execute([
                'user_id'      => $userId,
                'broadcast_id' => $broadcastId,
                'email'        => $normalizedEmail,
            ]);
            return;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO service_broadcast_subscribers (broadcast_id, user_id, email, created_at)
            VALUES (:broadcast_id, :user_id, :email, :created_at)
        ");
        $stmt->execute([
            'broadcast_id' => $broadcastId,
            'user_id'      => $userId,
            'email'        => $normalizedEmail,
            'created_at'   => $now->format('Y-m-d H:i:s'),
        ]);
    }

    public function isSubscribed(int $broadcastId, string $email): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM service_broadcast_subscribers
            WHERE broadcast_id = :broadcast_id AND email = :email
        ");
        $stmt->execute([
            'broadcast_id' => $broadcastId,
            'email'        => strtolower(trim($email)),
        ]);

        return ((int) $stmt->fetchColumn()) > 0;
    }

    /**
     * @return list<BroadcastSubscriber>
     */
    public function findSubscribersByBroadcast(int $broadcastId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT sbs.*, CONCAT(u.first_name, ' ', u.last_name) AS user_name
            FROM service_broadcast_subscribers sbs
            LEFT JOIN users u ON sbs.user_id = u.id
            WHERE sbs.broadcast_id = :broadcast_id
            ORDER BY sbs.created_at ASC
        ");
        $stmt->execute(['broadcast_id' => $broadcastId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(function (array $r): BroadcastSubscriber {
            return new BroadcastSubscriber(
                id:          (int) $r['id'],
                broadcastId: (int) $r['broadcast_id'],
                userId:      $r['user_id'] !== null ? (int) $r['user_id'] : null,
                email:       (string) $r['email'],
                createdAt:   new DateTimeImmutable((string) $r['created_at']),
                userName:    $r['user_name'] ?? null,
            );
        }, $rows);
    }

    public function linkTicket(int $broadcastId, int $ticketId, DateTimeImmutable $now): void
    {
        $nowStr = $now->format('Y-m-d H:i:s');
        $checkStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM service_broadcast_tickets
            WHERE broadcast_id = :broadcast_id AND ticket_id = :ticket_id
        ");
        $checkStmt->execute([
            'broadcast_id' => $broadcastId,
            'ticket_id'    => $ticketId,
        ]);

        if ((int) $checkStmt->fetchColumn() > 0) {
            $stmt = $this->pdo->prepare("
                UPDATE service_broadcast_tickets
                SET created_at = :created_at
                WHERE broadcast_id = :broadcast_id AND ticket_id = :ticket_id
            ");
            $stmt->execute([
                'created_at'   => $nowStr,
                'broadcast_id' => $broadcastId,
                'ticket_id'    => $ticketId,
            ]);
            return;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO service_broadcast_tickets (broadcast_id, ticket_id, created_at)
            VALUES (:broadcast_id, :ticket_id, :created_at)
        ");
        $stmt->execute([
            'broadcast_id' => $broadcastId,
            'ticket_id'    => $ticketId,
            'created_at'   => $nowStr,
        ]);
    }

    public function unlinkTicket(int $broadcastId, int $ticketId): void
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM service_broadcast_tickets
            WHERE broadcast_id = :broadcast_id AND ticket_id = :ticket_id
        ");
        $stmt->execute([
            'broadcast_id' => $broadcastId,
            'ticket_id'    => $ticketId,
        ]);
    }

    /**
     * @return list<int>
     */
    public function findLinkedTicketIds(int $broadcastId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT ticket_id FROM service_broadcast_tickets
            WHERE broadcast_id = :broadcast_id
            ORDER BY ticket_id ASC
        ");
        $stmt->execute(['broadcast_id' => $broadcastId]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @return list<ServiceIncidentBroadcast>
     */
    public function findBroadcastsForTicket(int $ticketId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT sib.*,
                   ms.name AS service_name,
                   COALESCE(ms.is_visible_public, 1) AS service_is_public,
                   CONCAT(u.first_name, ' ', u.last_name) AS created_by_name,
                   (SELECT COUNT(*) FROM service_broadcast_subscribers sbs WHERE sbs.broadcast_id = sib.id) AS subscriber_count,
                   (SELECT COUNT(*) FROM service_broadcast_tickets sbt WHERE sbt.broadcast_id = sib.id) AS linked_ticket_count
            FROM service_incidents_broadcasts sib
            JOIN service_broadcast_tickets sbt ON sib.id = sbt.broadcast_id
            LEFT JOIN monitored_services ms ON sib.service_id = ms.id
            LEFT JOIN users u ON sib.created_by_user_id = u.id
            WHERE sbt.ticket_id = :ticket_id
            ORDER BY sib.start_time DESC
        ");
        $stmt->execute(['ticket_id' => $ticketId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map($this->mapBroadcast(...), $rows);
    }

    /**
     * Ermittelt alle Broadcasts/Wartungsfenster mit pause_sla = 1, die dieses Ticket betreffen.
     * Ein Ticket ist betroffen wenn:
     * 1. Es explizit mit dem Broadcast verknüpft ist (service_broadcast_tickets)
     * 2. ODER der Broadcast an einen Service gebunden ist, dessen CI über ticket_asset_links mit dem Ticket verknüpft ist
     * 3. ODER der Broadcast an einen Service gebunden ist, der zum ServiceCenter des Tickets gehört
     *
     * @return list<ServiceIncidentBroadcast>
     */
    public function findSlaPausingBroadcastsForTicket(int $ticketId, ?int $serviceCenterId = null): array
    {
        $sql = "
            SELECT DISTINCT sib.*,
                   ms.name AS service_name,
                   CONCAT(u.first_name, ' ', u.last_name) AS created_by_name,
                   0 AS subscriber_count,
                   0 AS linked_ticket_count
            FROM service_incidents_broadcasts sib
            LEFT JOIN monitored_services ms ON sib.service_id = ms.id
            LEFT JOIN users u ON sib.created_by_user_id = u.id
            LEFT JOIN service_broadcast_tickets sbt ON sib.id = sbt.broadcast_id AND sbt.ticket_id = :ticket_id_broadcast
            LEFT JOIN ticket_asset_links tal ON tal.ticket_id = :ticket_id_asset AND tal.ci_id = ms.ci_id
            WHERE sib.pause_sla = 1
              AND (
                  sbt.ticket_id IS NOT NULL
                  OR tal.ci_id IS NOT NULL
        ";

        $params = [
            'ticket_id_broadcast' => $ticketId,
            'ticket_id_asset'     => $ticketId,
        ];

        if ($serviceCenterId !== null) {
            $sql .= " OR (ms.service_center_id = :service_center_id)";
            $params['service_center_id'] = $serviceCenterId;
        }

        $sql .= ") ORDER BY sib.start_time ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map($this->mapBroadcast(...), $rows);
    }

    /**
     * @param array<string, mixed> $r
     */
    private function mapService(array $r): MonitoredService
    {
        return new MonitoredService(
            id:                (int) $r['id'],
            serviceCenterId:   (int) $r['service_center_id'],
            name:              (string) $r['name'],
            description:       $r['description'] !== null ? (string) $r['description'] : null,
            currentStatus:     ServiceHealthStatus::from((string) $r['current_status']),
            ciId:              $r['ci_id'] !== null ? (int) $r['ci_id'] : null,
            displayOrder:      (int) $r['display_order'],
            isVisiblePublic:   (bool) $r['is_visible_public'],
            createdAt:         new DateTimeImmutable((string) $r['created_at']),
            updatedAt:         new DateTimeImmutable((string) $r['updated_at']),
            serviceCenterName: $r['service_center_name'] ?? null,
            ciName:            $r['ci_name'] ?? null,
            ciNumber:          $r['ci_number'] ?? null,
        );
    }

    /**
     * @param array<string, mixed> $r
     */
    private function mapBroadcast(array $r): ServiceIncidentBroadcast
    {
        return new ServiceIncidentBroadcast(
            id:                 (int) $r['id'],
            serviceId:          $r['service_id'] !== null ? (int) $r['service_id'] : null,
            title:              (string) $r['title'],
            message:            (string) $r['message'],
            severity:           BroadcastSeverity::from((string) $r['severity']),
            status:             BroadcastStatus::from((string) $r['status']),
            startTime:          new DateTimeImmutable((string) $r['start_time']),
            endTime:            $r['end_time'] !== null ? new DateTimeImmutable((string) $r['end_time']) : null,
            pauseSla:           (bool) $r['pause_sla'],
            showBannerInPortal: (bool) $r['show_banner_in_portal'],
            createdByUserId:    (int) $r['created_by_user_id'],
            createdAt:          new DateTimeImmutable((string) $r['created_at']),
            updatedAt:          new DateTimeImmutable((string) $r['updated_at']),
            serviceName:        $r['service_name'] ?? null,
            createdByName:      $r['created_by_name'] ?? null,
            subscriberCount:    (int) ($r['subscriber_count'] ?? 0),
            linkedTicketCount:  (int) ($r['linked_ticket_count'] ?? 0),
            isPublic:           array_key_exists('service_is_public', $r) ? (bool) $r['service_is_public'] : true,
        );
    }
}
