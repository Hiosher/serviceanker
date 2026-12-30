<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\DTOs\TicketFilterDto;
use App\Enums\CollisionMode;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketFollowUpStatus;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Models\ServiceCatalogItem;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketComment;
use App\Models\TicketLock;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Kapselt sämtliche SQL-Zugriffe für Tickets, Service-Katalog, Kommentare,
 * Dateianhänge und Agent Collision Detection (Architekturregel 3).
 * WICHTIG: Keine Transaktionssteuerung und keine Geschäftslogik in diesem Repository!
 */
class TicketRepository
{
    private ?DateTimeZone $utc = null;

    public function __construct(
        private PDO $pdo,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @return list<ServiceCatalogItem>
     */
    public function findAllActiveCatalogItems(bool $onlyServiceRequests = true): array
    {
        $where = "WHERE `is_active` = 1";
        if ($onlyServiceRequests) {
            $where .= " AND `template_type` = 'service_request'";
        }

        $stmt = $this->pdo->query("
            SELECT *
            FROM `service_catalog_items`
            {$where}
            ORDER BY `sort_order` ASC, `category` ASC, `name` ASC
        ");

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrateCatalogItem($row);
        }

        return $items;
    }

    public function findCatalogItemById(int $id): ?ServiceCatalogItem
    {
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `service_catalog_items`
            WHERE `id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrateCatalogItem($row) : null;
    }

    public function findCatalogItemBySlug(string $slug): ?ServiceCatalogItem
    {
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `service_catalog_items`
            WHERE `slug` = :slug
            LIMIT 1
        ");
        $stmt->execute([':slug' => $slug]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrateCatalogItem($row) : null;
    }

    public function findById(int $id): ?Ticket
    {
        $stmt = $this->pdo->prepare(
            $this->baseTicketSelectSql()
            . " WHERE t.`id` = :id AND t.`type` IN (" . $this->validTicketTypesSql() . ") LIMIT 1"
        );
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->tryHydrateTicket($row) : null;
    }

    public function findByExactTicketNumber(string $ticketNumber): ?Ticket
    {
        $normalized = strtoupper(trim($ticketNumber));
        if ($normalized === '') {
            return null;
        }

        $stmt = $this->pdo->prepare(
            $this->baseTicketSelectSql()
            . " WHERE UPPER(t.`ticket_number`) = :ticket_number AND t.`type` IN (" . $this->validTicketTypesSql() . ") LIMIT 1"
        );
        $stmt->execute([':ticket_number' => $normalized]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->tryHydrateTicket($row) : null;
    }

    public function findByTicketNumber(string $ticketNumber): ?Ticket
    {
        $normalized = strtoupper(trim($ticketNumber));
        if ($normalized === '') {
            return null;
        }

        $stmt = $this->pdo->prepare(
            $this->baseTicketSelectSql()
            . " WHERE UPPER(t.`ticket_number`) = :ticket_number AND t.`type` IN (" . $this->validTicketTypesSql() . ") LIMIT 1"
        );
        $stmt->execute([':ticket_number' => $normalized]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) {
            return $this->tryHydrateTicket($row);
        }

        if ($this->hasNumberAliasesTable()) {
            try {
                $aliasStmt = $this->pdo->prepare("
                    SELECT `ticket_id`
                    FROM `ticket_number_aliases`
                    WHERE UPPER(`alias_number`) = :alias_number
                    LIMIT 1
                ");
                $aliasStmt->execute([':alias_number' => $normalized]);
                $aliasTicketId = $aliasStmt->fetchColumn();
                if ($aliasTicketId !== false && (int) $aliasTicketId > 0) {
                    return $this->findById((int) $aliasTicketId);
                }
            } catch (\Throwable) {
                // Toleranter Fallback bei Mock-PDOs in isolierten Unit-Tests
            }
        }

        return null;
    }

    /**
     * Erzeugt gemeinsame WHERE-Bedingungen und PDO-Parameter für Listen- und Zählabfragen (F-094).
     * Gibt `null` zurück, wenn `onlyTicketIds` explizit leer ist (garantiert 0 Treffer).
     *
     * @return array{where: string, params: array<string, mixed>, needsUserReadsJoin: bool}|null
     */
    private function buildFilterWhereClause(TicketFilterDto $filter): ?array
    {
        // F-071: Verwaiste Legacy-Einträge (z. B. type = 'change') vor/ohne Bereinigungsmigration 070 ausschließen
        $where = "t.`type` IN (" . $this->validTicketTypesSql() . ")";
        $params = [];
        $needsUserReadsJoin = false;

        if ($filter->type !== null) {
            $where .= " AND t.`type` = :type";
            $params[':type'] = $filter->type->value;
        }

        if ($filter->status !== null) {
            $where .= " AND t.`status` = :status";
            $params[':status'] = $filter->status->value;
        } elseif ($filter->statusGroup === 'open') {
            $where .= " AND t.`status` NOT IN ('resolved', 'closed')";
        } elseif ($filter->statusGroup === 'pending') {
            $where .= " AND t.`status` IN ('pending_customer', 'pending_vendor')";
        }

        if ($filter->priority !== null) {
            $where .= " AND t.`priority` = :priority";
            $params[':priority'] = $filter->priority->value;
        }

        $extraVisibleIds = array_values(array_unique(array_filter(array_map('intval', $filter->extraVisibleTicketIds), static fn(int $id): bool => $id > 0)));

        if ($filter->onlyTicketIds !== null) {
            $onlyIds = array_values(array_unique(array_filter(array_map('intval', $filter->onlyTicketIds), static fn(int $id): bool => $id > 0)));
            if ($onlyIds === []) {
                return null;
            }
            $onlyPlaceholders = [];
            foreach ($onlyIds as $idx => $tid) {
                $key = ':only_tid_' . $idx;
                $onlyPlaceholders[] = $key;
                $params[$key] = $tid;
            }
            $where .= " AND t.`id` IN (" . implode(', ', $onlyPlaceholders) . ")";

            if ($filter->serviceCenterId !== null) {
                $where .= " AND t.`service_center_id` = :service_center_id";
                $params[':service_center_id'] = $filter->serviceCenterId;
            }
        } else {
            if ($filter->requesterId !== null) {
                if ($extraVisibleIds !== []) {
                    $extraPlaceholders = [];
                    foreach ($extraVisibleIds as $idx => $tid) {
                        $key = ':extra_req_tid_' . $idx;
                        $extraPlaceholders[] = $key;
                        $params[$key] = $tid;
                    }
                    $where .= " AND (t.`requester_id` = :requester_id OR t.`id` IN (" . implode(', ', $extraPlaceholders) . "))";
                } else {
                    $where .= " AND t.`requester_id` = :requester_id";
                }
                $params[':requester_id'] = $filter->requesterId;
            }

            // Strikte Schnittmenge: ein manuelles center_id darf allowedServiceCenterIds niemals umgehen (Security-Invariante)
            if ($filter->allowedServiceCenterIds !== null) {
                if ($filter->allowedServiceCenterIds === [] && $extraVisibleIds === []) {
                    $where .= " AND 1 = 0";
                } elseif ($filter->serviceCenterId !== null) {
                    if (in_array($filter->serviceCenterId, $filter->allowedServiceCenterIds, true)) {
                        $where .= " AND t.`service_center_id` = :service_center_id";
                        $params[':service_center_id'] = $filter->serviceCenterId;
                    } elseif ($extraVisibleIds !== []) {
                        $extraPlaceholders = [];
                        foreach ($extraVisibleIds as $idx => $tid) {
                            $key = ':extra_sc_tid_' . $idx;
                            $extraPlaceholders[] = $key;
                            $params[$key] = $tid;
                        }
                        $where .= " AND t.`service_center_id` = :service_center_id AND t.`id` IN (" . implode(', ', $extraPlaceholders) . ")";
                        $params[':service_center_id'] = $filter->serviceCenterId;
                    } else {
                        $where .= " AND 1 = 0";
                    }
                } else {
                    $visibilityParts = [];
                    if ($filter->allowedServiceCenterIds !== []) {
                        $scPlaceholders = [];
                        foreach (array_values($filter->allowedServiceCenterIds) as $idx => $scId) {
                            $key = ':sc_allowed_' . $idx;
                            $scPlaceholders[] = $key;
                            $params[$key] = (int) $scId;
                        }
                        $visibilityParts[] = "t.`service_center_id` IN (" . implode(', ', $scPlaceholders) . ")";
                    }
                    if ($extraVisibleIds !== []) {
                        $extraPlaceholders = [];
                        foreach ($extraVisibleIds as $idx => $tid) {
                            $key = ':extra_vis_tid_' . $idx;
                            $extraPlaceholders[] = $key;
                            $params[$key] = $tid;
                        }
                        $visibilityParts[] = "t.`id` IN (" . implode(', ', $extraPlaceholders) . ")";
                    }
                    $where .= " AND (" . implode(' OR ', $visibilityParts) . ")";
                }
            } elseif ($filter->serviceCenterId !== null) {
                $where .= " AND t.`service_center_id` = :service_center_id";
                $params[':service_center_id'] = $filter->serviceCenterId;
            }
        }

        if ($filter->onlyUnassigned) {
            $where .= " AND t.`assigned_agent_id` IS NULL";
        } elseif ($filter->assignedAgentId !== null) {
            $where .= " AND t.`assigned_agent_id` = :assigned_agent_id";
            $params[':assigned_agent_id'] = $filter->assignedAgentId;
        }

        if ($filter->searchQuery !== null && trim($filter->searchQuery) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($filter->searchQuery));
            $q = '%' . $escaped . '%';
            $searchClauses = [
                "t.`ticket_number` LIKE :q1 ESCAPE '!'",
                "t.`title` LIKE :q2 ESCAPE '!'",
                "t.`description` LIKE :q3 ESCAPE '!'",
            ];
            $params[':q1'] = $q;
            $params[':q2'] = $q;
            $params[':q3'] = $q;

            if ($this->hasCoRequestersTable()) {
                $searchClauses[] = "EXISTS (SELECT 1 FROM `ticket_co_requesters` tcr_s INNER JOIN `users` u_crs ON u_crs.`id` = tcr_s.`user_id` WHERE tcr_s.`ticket_id` = t.`id` AND (u_crs.`first_name` LIKE :q4 ESCAPE '!' OR u_crs.`last_name` LIKE :q5 ESCAPE '!' OR u_crs.`email` LIKE :q6 ESCAPE '!'))";
                $params[':q4'] = $q;
                $params[':q5'] = $q;
                $params[':q6'] = $q;
            }

            if ($this->hasNumberAliasesTable()) {
                $lowerEscaped = function_exists('mb_strtolower') ? mb_strtolower($escaped, 'UTF-8') : strtolower($escaped);
                $searchClauses[] = "EXISTS (SELECT 1 FROM `ticket_number_aliases` tna_s WHERE tna_s.`ticket_id` = t.`id` AND LOWER(tna_s.`alias_number`) LIKE :q_alias ESCAPE '!')";
                $params[':q_alias'] = '%' . $lowerEscaped . '%';
            }

            $where .= " AND (" . implode(' OR ', $searchClauses) . ")";
        }

        if ($filter->activityFilter === 'needs_attention') {
            if ($filter->isRequesterPerspective) {
                // Melder-Perspektive (F-093): Aktion erforderlich bedeutet Support wartet auf Rückmeldung des Melders
                $where .= " AND t.`status` = 'pending_customer'";
            } else {
                $customerResponseSql = $this->hasOptionalTable('ticket_comments')
                    ? "(t.`last_activity_is_requester` = 1 AND t.`status` NOT IN ('resolved', 'closed') AND (EXISTS (SELECT 1 FROM `ticket_comments` tc_r WHERE tc_r.`ticket_id` = t.`id`) OR (t.`version` > 1 AND t.`status` NOT IN ('new', 'assigned'))))"
                    : "(t.`last_activity_is_requester` = 1 AND t.`status` NOT IN ('resolved', 'closed'))";
                if ($filter->viewerUserId !== null) {
                    $needsUserReadsJoin = true;
                    $baseAttentionSql = "({$customerResponseSql} OR tur.`last_read_at` IS NULL OR t.`updated_at` > tur.`last_read_at`)";
                } else {
                    $baseAttentionSql = $customerResponseSql;
                }

                if ($this->hasFollowUpColumns()) {
                    // Gezieltes Snooze (F-122): Zukünftige Wiedervorlagen bleiben in „Aktion erforderlich“ ausgeblendet,
                    // sofern keine neue Melder-Antwort nach dem Setzen eingegangen ist; fällige Wiedervorlagen erscheinen immer.
                    $where .= " AND ("
                        . "(t.`follow_up_status` = 'due' AND t.`status` NOT IN ('resolved', 'closed'))"
                        . " OR ((t.`follow_up_status` IS NULL OR t.`follow_up_status` <> 'scheduled') AND {$baseAttentionSql})"
                        . " OR (t.`follow_up_status` = 'scheduled' AND {$customerResponseSql} AND (t.`follow_up_set_at` IS NULL OR COALESCE(t.`last_activity_at`, t.`updated_at`) > t.`follow_up_set_at`))"
                        . ")";
                } else {
                    $where .= " AND {$baseAttentionSql}";
                }
            }
        } elseif ($filter->activityFilter === 'waiting_on_others') {
            if ($filter->isRequesterPerspective) {
                // Melder-Perspektive (F-093): Warten auf Support/Dritte
                $where .= " AND t.`status` IN ('new', 'assigned', 'in_progress', 'pending_vendor')";
            } else {
                $where .= " AND t.`status` IN ('pending_customer', 'pending_vendor') AND t.`last_activity_is_requester` = 0";
            }
        } elseif ($filter->activityFilter === 'unread' && $filter->viewerUserId !== null) {
            $needsUserReadsJoin = true;
            $where .= " AND (tur.`last_read_at` IS NULL OR t.`updated_at` > tur.`last_read_at`)";
        } elseif ($filter->activityFilter === 'follow_ups') {
            // Wiedervorlagen sind strikt rein intern (F-122): Melder-Perspektive bleibt fail-closed leer.
            if ($filter->isRequesterPerspective || !$this->hasFollowUpColumns()) {
                $where .= " AND 1 = 0";
            } else {
                $where .= " AND t.`status` NOT IN ('resolved', 'closed') AND t.`follow_up_status` IN ('due', 'scheduled') AND t.`follow_up_at` IS NOT NULL";
                $scope = $filter->followUpScope ?? 'mine';
                if ($scope !== 'center' && $filter->viewerUserId !== null && $filter->assignedAgentId === null && !$filter->onlyUnassigned) {
                    $where .= " AND (t.`assigned_agent_id` = :fu_viewer_uid OR t.`assigned_agent_id` IS NULL)";
                    $params[':fu_viewer_uid'] = $filter->viewerUserId;
                }
            }
        }

        if (
            $filter->hideScheduledFollowUps
            && !$filter->isRequesterPerspective
            && $filter->activityFilter !== 'follow_ups'
            && $this->hasFollowUpColumns()
        ) {
            $where .= " AND (t.`follow_up_status` IS NULL OR t.`follow_up_status` <> 'scheduled')";
        }

        return [
            'where'              => $where,
            'params'             => $params,
            'needsUserReadsJoin' => $needsUserReadsJoin,
        ];
    }

    public function countByFilter(TicketFilterDto $filter): int
    {
        $built = $this->buildFilterWhereClause($filter);
        if ($built === null) {
            return 0;
        }

        $params = $built['params'];
        $turJoin = '';
        if ($built['needsUserReadsJoin'] && $filter->viewerUserId !== null) {
            $turJoin = " LEFT JOIN `ticket_user_reads` tur ON tur.`ticket_id` = t.`id` AND tur.`user_id` = :viewer_user_id";
            $params[':viewer_user_id'] = $filter->viewerUserId;
        }

        $sql = "SELECT COUNT(*) FROM `tickets` t{$turJoin} WHERE " . $built['where'];
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @return list<Ticket>
     */
    public function findByFilter(TicketFilterDto $filter): array
    {
        $built = $this->buildFilterWhereClause($filter);
        if ($built === null) {
            return [];
        }

        $sql = $this->baseTicketSelectSql($filter->viewerUserId)
            . " WHERE " . $built['where'];
        $params = $built['params'];

        if ($filter->viewerUserId !== null) {
            $params[':viewer_user_id'] = $filter->viewerUserId;
        }

        $limit = max(1, min(500, $filter->limit));
        $offset = max(0, $filter->offset);

        $sortBy = $filter->sortBy ?? 'updated_at';
        $sortOrder = strtolower($filter->sortOrder) === 'asc' ? 'ASC' : 'DESC';

        if (($sortBy === 'follow_up' || $sortBy === 'follow_up_at') && !$filter->isRequesterPerspective && $this->hasFollowUpColumns()) {
            $orderClause = "CASE WHEN t.`follow_up_at` IS NULL THEN 1 ELSE 0 END ASC, t.`follow_up_at` {$sortOrder}, t.`id` DESC";
        } elseif ($filter->activityFilter === 'follow_ups' && $sortBy === 'updated_at' && !$filter->isRequesterPerspective && $this->hasFollowUpColumns()) {
            // Im Tab „Wiedervorlagen“ stehen fällige/überfällige Termine immer ganz oben, gefolgt von den nächsten geplanten Terminen.
            $orderClause = "CASE WHEN t.`follow_up_status` = 'due' THEN 0 ELSE 1 END ASC, t.`follow_up_at` ASC, t.`id` DESC";
        } elseif ($filter->activityFilter === 'needs_attention' && $sortBy === 'updated_at' && !$filter->isRequesterPerspective && $this->hasFollowUpColumns()) {
            $orderClause = "CASE WHEN t.`follow_up_status` = 'due' THEN 0 ELSE 1 END ASC, COALESCE(t.`last_activity_at`, t.`updated_at`, t.`created_at`) {$sortOrder}, t.`id` DESC";
        } else {
            $orderCol = match ($sortBy) {
                'number', 'ticket_number'       => 't.`ticket_number`',
                'created_at'                    => 't.`created_at`',
                'priority'                      => 't.`priority`',
                'status'                        => 't.`status`',
                'due_date', 'resolution_due_at' => 't.`resolution_due_at`',
                default                         => 'COALESCE(t.`last_activity_at`, t.`updated_at`, t.`created_at`)',
            };
            $orderClause = "{$orderCol} {$sortOrder}, t.`id` DESC";
        }

        $sql .= " ORDER BY {$orderClause} OFFSET {$offset} ROWS FETCH NEXT {$limit} ROWS ONLY";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $tickets = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $ticket = $this->tryHydrateTicket($row);
            if ($ticket !== null) {
                $tickets[] = $ticket;
            }
        }

        return $tickets;
    }

    /**
     * @param array<string, mixed>|null $customFields
     */
    public function insertTicket(
        string $ticketNumber,
        TicketType $type,
        ?int $catalogItemId,
        int $requesterId,
        ?int $assignedAgentId,
        string $title,
        string $description,
        string $category,
        TicketStatus $status,
        Impact $impact,
        Urgency $urgency,
        Priority $priority,
        ?array $customFields,
        DateTimeImmutable $nowUtc,
        int $serviceCenterId = 1,
    ): int {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $isSlaExempt = 0;
        if ($catalogItemId !== null) {
            $cat = $this->findCatalogItemById($catalogItemId);
            if ($cat !== null && !$cat->isSlaEnabled) {
                $isSlaExempt = 1;
            }
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `tickets` (
                `ticket_number`,
                `type`,
                `catalog_item_id`,
                `service_center_id`,
                `requester_id`,
                `assigned_agent_id`,
                `title`,
                `description`,
                `category`,
                `status`,
                `impact`,
                `urgency`,
                `priority`,
                `custom_fields`,
                `is_sla_exempt`,
                `version`,
                `created_at`,
                `updated_at`
            ) VALUES (
                :ticket_number,
                :type,
                :catalog_item_id,
                :service_center_id,
                :requester_id,
                :assigned_agent_id,
                :title,
                :description,
                :category,
                :status,
                :impact,
                :urgency,
                :priority,
                :custom_fields,
                :is_sla_exempt,
                1,
                :created_at,
                :updated_at
            )
        ");

        $stmt->execute([
            ':ticket_number'     => $ticketNumber,
            ':type'              => $type->value,
            ':catalog_item_id'   => $catalogItemId,
            ':service_center_id' => $serviceCenterId,
            ':requester_id'      => $requesterId,
            ':assigned_agent_id' => $assignedAgentId,
            ':title'             => $title,
            ':description'       => $description,
            ':category'          => $category,
            ':status'            => $status->value,
            ':impact'            => $impact->value,
            ':urgency'           => $urgency->value,
            ':priority'          => $priority->value,
            ':custom_fields'     => $customFields !== null
                ? json_encode($customFields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
                : null,
            ':is_sla_exempt'     => $isSlaExempt,
            ':created_at'        => $timestamp,
            ':updated_at'        => $timestamp,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Speichert den tatsächlichen Ersteller bei Im-Auftrag-Meldungen (F-114).
     */
    public function setCreatedByUserId(int $ticketId, int $createdByUserId): void
    {
        if ($ticketId <= 0 || $createdByUserId <= 0 || !$this->hasCreatedByColumn()) {
            return;
        }

        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `created_by_user_id` = :created_by_user_id
            WHERE `id` = :ticket_id
        ");
        $stmt->execute([
            ':created_by_user_id' => $createdByUserId,
            ':ticket_id'          => $ticketId,
        ]);
    }

    /**
     * Speichert den gewählten Störungs-Einstiegsbereich (`intake_area_id`) fehlertolerant (F-127).
     */
    public function setIntakeAreaId(int $ticketId, ?int $intakeAreaId): void
    {
        if ($ticketId <= 0 || $intakeAreaId === null || $intakeAreaId <= 0) {
            return;
        }
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `tickets`
                SET `intake_area_id` = :intake_area_id
                WHERE `id` = :ticket_id
            ");
            $stmt->execute([
                ':intake_area_id' => $intakeAreaId,
                ':ticket_id'      => $ticketId,
            ]);
        } catch (\Throwable) {
            // Tolerieren falls Minimal-Testschema ohne intake_area_id
        }
    }

    /**
     * Speichert den unveränderlichen Erfassungs-Snapshot (`intake_snapshot_json`) fehlertolerant (F-127).
     */
    public function setIntakeSnapshot(int $ticketId, ?\App\DTOs\TicketIntakeSnapshotDto $snapshot): void
    {
        if ($ticketId <= 0 || $snapshot === null) {
            return;
        }
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `tickets`
                SET `intake_snapshot_json` = :snapshot_json
                WHERE `id` = :ticket_id
            ");
            $stmt->execute([
                ':snapshot_json' => $snapshot->toJson(),
                ':ticket_id'     => $ticketId,
            ]);
        } catch (\Throwable) {
            // Tolerieren falls Minimal-Testschema ohne intake_snapshot_json
        }
    }

    /**
     * Bereinigt bei DSGVO-Anonymisierung den personenbezogenen Melder-Standort in Erfassungs-Snapshots (Art. 17 DSGVO, F-127).
     */
    public function scrubRequesterLocationInSnapshotsForUser(int $requesterUserId): void
    {
        if ($requesterUserId <= 0) {
            return;
        }
        try {
            $stmt = $this->pdo->prepare("
                SELECT `id`, `intake_snapshot_json`
                FROM `tickets`
                WHERE `requester_id` = :uid
                  AND `intake_snapshot_json` IS NOT NULL
            ");
            if ($stmt === false || !$stmt->execute([':uid' => $requesterUserId])) {
                return;
            }
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (!is_array($rows) || $rows === []) {
                return;
            }
            $upd = $this->pdo->prepare("
                UPDATE `tickets`
                SET `intake_snapshot_json` = :snapshot_json
                WHERE `id` = :ticket_id
            ");
            foreach ($rows as $row) {
                $tid = (int) ($row['id'] ?? 0);
                $raw = isset($row['intake_snapshot_json']) && is_string($row['intake_snapshot_json'])
                    ? $row['intake_snapshot_json']
                    : null;
                $parsed = \App\DTOs\TicketIntakeSnapshotDto::fromJson($raw);
                if ($tid > 0 && $parsed !== null && $parsed->requesterLocation !== null) {
                    $upd->execute([
                        ':snapshot_json' => $parsed->withoutRequesterLocation()->toJson(),
                        ':ticket_id'     => $tid,
                    ]);
                }
            }
        } catch (\Throwable) {
            // Tolerieren falls Minimal-Testschema ohne intake_snapshot_json
        }
    }

    /**
     * Wechselt den Hauptmelder eines Tickets atomar mit Versions-Inkrement (F-114).
     */
    public function updatePrimaryRequester(int $ticketId, int $newRequesterId, DateTimeImmutable $nowUtc): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `requester_id` = :new_requester_id,
                `version`      = `version` + 1,
                `updated_at`   = :updated_at
            WHERE `id` = :ticket_id
        ");
        $stmt->execute([
            ':new_requester_id' => $newRequesterId,
            ':updated_at'       => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':ticket_id'        => $ticketId,
        ]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Ermittelt die nächste fortlaufende Ticketnummer für das gegebene Präfix und Datum.
     * Format: PREFIX#YYYY-MM-DD-lfd.Nummer (z. B. SRQ#2026-10-27-0001, INC#2026-10-27-0001).
     * Berücksichtigt sowohl aktive `tickets.ticket_number` als auch archivierte `ticket_number_aliases.alias_number` (F-117),
     * sodass eine historische Vorgangsnummer niemals erneut vergeben wird.
     */
    public function nextTicketNumber(string $prefix, DateTimeImmutable $date): string
    {
        $cleanPrefix = strtoupper(trim($prefix));
        $utc = $this->utc ?? new DateTimeZone('UTC');
        $dayStr = $date->setTimezone($utc)->format('Y-m-d');
        $escapedPrefix = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cleanPrefix);
        $escapedDay = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $dayStr);
        $pattern = $escapedPrefix . '#' . $escapedDay . '-%';

        $maxSeq = 0;
        if (isset($this->pdo)) {
            try {
                $stmt = $this->pdo->prepare("
                    SELECT `ticket_number`
                    FROM `tickets`
                    WHERE `ticket_number` LIKE :pattern ESCAPE '!'
                    ORDER BY `id` DESC
                ");
                if ($stmt !== false && $stmt->execute([':pattern' => $pattern])) {
                    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
                    if (is_array($rows)) {
                        foreach ($rows as $num) {
                            if (preg_match('/-(\d+)$/', (string) $num, $matches)) {
                                $val = (int) $matches[1];
                                if ($val > $maxSeq) {
                                    $maxSeq = $val;
                                }
                            }
                        }
                    }
                }
            } catch (\Throwable) {
                // Toleranter Fallback für Mock-PDOs in Unit-Tests
            }

            if ($this->hasNumberAliasesTable()) {
                try {
                    $aliasStmt = $this->pdo->prepare("
                        SELECT `alias_number`
                        FROM `ticket_number_aliases`
                        WHERE `alias_number` LIKE :alias_pattern ESCAPE '!'
                    ");
                    if ($aliasStmt !== false && $aliasStmt->execute([':alias_pattern' => $pattern])) {
                        $aliasRows = $aliasStmt->fetchAll(PDO::FETCH_COLUMN);
                        if (is_array($aliasRows)) {
                            foreach ($aliasRows as $aliasNum) {
                                if (preg_match('/-(\d+)$/', (string) $aliasNum, $matches)) {
                                    $val = (int) $matches[1];
                                    if ($val > $maxSeq) {
                                        $maxSeq = $val;
                                    }
                                }
                            }
                        }
                    }
                } catch (\Throwable) {
                    // Toleranter Fallback für Mock-PDOs / noch nicht migrierte Schemas in isolierten Tests
                }
            }
        }

        $nextSeq = $maxSeq + 1;
        return sprintf('%s#%s-%04d', $cleanPrefix, $dayStr, $nextSeq);
    }

    /**
     * Vergibt eine eindeutige Ticketnummer kollisionssicher per Multi-DBMS-Savepoint & Retry-Schleife (F-123).
     * Der wachsende `$attempt`-Offset umgeht zuverlässig auch InnoDB-`REPEATABLE READ`-Snapshots bei parallelen Anlagen.
     */
    public function assignUniqueTicketNumber(
        int $ticketId,
        string $prefix,
        DateTimeImmutable $date,
        int $maxRetries = 12,
    ): string {
        $retries = max(1, $maxRetries);
        $lastException = null;

        for ($attempt = 0; $attempt < $retries; $attempt++) {
            $base = $this->nextTicketNumber($prefix, $date);
            $candidate = $attempt === 0 ? $base : Database::incrementSequentialNumber($base, $attempt);
            try {
                if (isset($this->pdo)) {
                    Database::runWithSavepoint($this->pdo, function () use ($ticketId, $candidate): void {
                        $this->updateTicketNumber($ticketId, $candidate);
                    });
                } else {
                    $this->updateTicketNumber($ticketId, $candidate);
                }
                return $candidate;
            } catch (\Throwable $e) {
                if (Database::isUniqueConstraintViolation($e) && ($attempt + 1) < $retries) {
                    $lastException = $e;
                    continue;
                }
                throw $e;
            }
        }

        throw $lastException ?? new \RuntimeException('Ticketnummer konnte nach mehreren Versuchen nicht eindeutig vergeben werden.');
    }

    public function updateTicketNumber(int $ticketId, string $ticketNumber): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `ticket_number` = :ticket_number
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':ticket_number' => $ticketNumber,
            ':id'            => $ticketId,
        ]);
    }

    /**
     * Aktualisiert den Ticket-Status unter Prüfung der erwarteten Versionsnummer (Optimistic Locking).
     * Gibt false zurück, wenn das Ticket zwischenzeitlich von einem anderen Prozess verändert wurde.
     */
    public function updateStatusWithOptimisticLock(
        int $ticketId,
        TicketStatus $newStatus,
        ?string $resolutionSummary,
        ?DateTimeImmutable $resolvedAtUtc,
        ?DateTimeImmutable $closedAtUtc,
        int $expectedVersion,
        DateTimeImmutable $nowUtc,
    ): bool {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `status`             = :status,
                `resolution_summary` = :resolution_summary,
                `resolved_at`        = :resolved_at,
                `closed_at`          = :closed_at,
                `version`            = `version` + 1,
                `updated_at`         = :updated_at
            WHERE `id` = :id
              AND `version` = :expected_version
        ");

        $stmt->execute([
            ':status'             => $newStatus->value,
            ':resolution_summary' => $resolutionSummary,
            ':resolved_at'        => $resolvedAtUtc?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':closed_at'          => $closedAtUtc?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':updated_at'         => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'                 => $ticketId,
            ':expected_version'   => $expectedVersion,
        ]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Aktualisiert die Bearbeiter-Zuweisung (und optional den Status) mit Optimistic Locking.
     */
    public function updateAssignmentWithOptimisticLock(
        int $ticketId,
        ?int $assignedAgentId,
        TicketStatus $newStatus,
        int $expectedVersion,
        DateTimeImmutable $nowUtc,
    ): bool {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `assigned_agent_id` = :assigned_agent_id,
                `status`            = :status,
                `version`           = `version` + 1,
                `updated_at`        = :updated_at
            WHERE `id` = :id
              AND `version` = :expected_version
        ");

        $stmt->execute([
            ':assigned_agent_id' => $assignedAgentId,
            ':status'            => $newStatus->value,
            ':updated_at'        => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'                => $ticketId,
            ':expected_version'  => $expectedVersion,
        ]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Verschiebt ein Ticket an ein anderes Service-Center inkl. optionalem Ziel-Agent
     * und Optimistic-Locking-Prüfung (Architekturregel 4 & F-002).
     */
    public function transferServiceCenterWithOptimisticLock(
        int $ticketId,
        int $targetServiceCenterId,
        ?int $targetAgentId,
        TicketStatus $newStatus,
        int $expectedVersion,
        DateTimeImmutable $nowUtc,
    ): bool {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `service_center_id` = :service_center_id,
                `assigned_agent_id` = :assigned_agent_id,
                `status`            = :status,
                `version`           = `version` + 1,
                `updated_at`        = :updated_at
            WHERE `id` = :id
              AND `version` = :expected_version
        ");

        $stmt->execute([
            ':service_center_id' => $targetServiceCenterId,
            ':assigned_agent_id' => $targetAgentId,
            ':status'            => $newStatus->value,
            ':updated_at'        => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'                => $ticketId,
            ':expected_version'  => $expectedVersion,
        ]);

        return $stmt->rowCount() === 1;
    }

    public function insertComment(
        int $ticketId,
        int $authorId,
        string $body,
        bool $isInternal,
        DateTimeImmutable $nowUtc,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_comments` (
                `ticket_id`,
                `author_id`,
                `body`,
                `is_internal`,
                `created_at`
            ) VALUES (
                :ticket_id,
                :author_id,
                :body,
                :is_internal,
                :created_at
            )
        ");

        $stmt->execute([
            ':ticket_id'   => $ticketId,
            ':author_id'   => $authorId,
            ':body'        => $body,
            ':is_internal' => $isInternal ? 1 : 0,
            ':created_at'  => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        $insertedId = (int) $this->pdo->lastInsertId();

        $upd = $this->pdo->prepare("
            UPDATE `tickets`
            SET `updated_at` = :updated_at,
                `last_activity_at` = :last_activity_at
            WHERE `id` = :ticket_id
        ");
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $upd->execute([
            ':ticket_id'        => $ticketId,
            ':updated_at'       => $timestamp,
            ':last_activity_at' => $timestamp,
        ]);

        return $insertedId;
    }

    /**
     * Fügt einen revisionssicheren Systemkommentar ohne Benutzerkonto (author_id = NULL) hinzu (F-112).
     */
    public function insertSystemComment(
        int $ticketId,
        string $body,
        DateTimeImmutable $nowUtc,
        bool $isInternal = false,
    ): int {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_comments` (
                `ticket_id`,
                `author_id`,
                `body`,
                `is_internal`,
                `created_at`
            ) VALUES (
                :ticket_id,
                NULL,
                :body,
                :is_internal,
                :created_at
            )
        ");

        $stmt->execute([
            ':ticket_id'   => $ticketId,
            ':body'        => $body,
            ':is_internal' => $isInternal ? 1 : 0,
            ':created_at'  => $timestamp,
        ]);

        $insertedId = (int) $this->pdo->lastInsertId();

        $upd = $this->pdo->prepare("
            UPDATE `tickets`
            SET `updated_at` = :updated_at,
                `last_activity_at` = :last_activity_at
            WHERE `id` = :ticket_id
        ");
        $upd->execute([
            ':ticket_id'        => $ticketId,
            ':updated_at'       => $timestamp,
            ':last_activity_at' => $timestamp,
        ]);

        return $insertedId;
    }

    public function recordTicketActivity(
        int $ticketId,
        DateTimeImmutable $nowUtc,
        ?string $authorName = null,
        bool $isRequester = false
    ): void {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `updated_at` = :updated_at,
                `last_activity_at` = :last_activity_at,
                `last_activity_author_name` = :author_name,
                `last_activity_is_requester` = :is_requester
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'                        => $ticketId,
            ':updated_at'                => $timestamp,
            ':last_activity_at'          => $timestamp,
            ':author_name'               => $authorName,
            ':is_requester'              => $isRequester ? 1 : 0,
        ]);
    }

    public function markTicketReadByUser(int $ticketId, int $userId, DateTimeImmutable $nowUtc): void
    {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $check = $this->pdo->prepare("SELECT 1 FROM `ticket_user_reads` WHERE `ticket_id` = :t_id AND `user_id` = :u_id LIMIT 1");
        $check->execute([':t_id' => $ticketId, ':u_id' => $userId]);
        if ($check->fetchColumn()) {
            $stmt = $this->pdo->prepare("UPDATE `ticket_user_reads` SET `last_read_at` = :last_read_at WHERE `ticket_id` = :t_id AND `user_id` = :u_id");
            $stmt->execute([
                ':last_read_at' => $timestamp,
                ':t_id'         => $ticketId,
                ':u_id'         => $userId,
            ]);
        } else {
            $stmt = $this->pdo->prepare("INSERT INTO `ticket_user_reads` (`ticket_id`, `user_id`, `last_read_at`) VALUES (:t_id, :u_id, :last_read_at)");
            $stmt->execute([
                ':t_id'         => $ticketId,
                ':u_id'         => $userId,
                ':last_read_at' => $timestamp,
            ]);
        }
    }

    public function updateCommentEmailId(int $commentId, int $emailId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `ticket_comments`
            SET `is_email` = 1, `email_id` = :email_id
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':email_id' => $emailId,
            ':id'       => $commentId,
        ]);
    }

    /**
     * @return list<TicketComment>
     */
    public function findCommentsByTicketId(int $ticketId, bool $includeInternal): array
    {
        $sql = "
            SELECT
                tc.*,
                CASE
                    WHEN te.`id` IS NOT NULL
                         AND te.`direction` = 'inbound'
                         AND (
                             te.`recipient_type` = 'third_party'
                             OR LOWER(TRIM(te.`sender_email`)) <> LOWER(TRIM(COALESCE(req.`email`, '')))
                         )
                    THEN COALESCE(NULLIF(TRIM(te.`sender_name`), ''), te.`sender_email`)
                    WHEN u.`id` IS NOT NULL
                    THEN CONCAT(u.`first_name`, ' ', u.`last_name`)
                    WHEN tc.`author_id` IS NULL
                    THEN ''
                    ELSE 'Benutzer'
                END AS `author_name`,
                r.`slug` AS `author_role_slug`,
                r.`base_role` AS `author_base_role`
            FROM `ticket_comments` tc
            LEFT JOIN `users` u ON u.`id` = tc.`author_id`
            LEFT JOIN `roles` r ON r.`id` = u.`role_id`
            INNER JOIN `tickets` t ON t.`id` = tc.`ticket_id`
            LEFT JOIN `users` req ON req.`id` = t.`requester_id`
            LEFT JOIN `ticket_emails` te ON (te.`id` = tc.`email_id` OR (tc.`email_id` IS NULL AND te.`comment_id` = tc.`id`))
            WHERE tc.`ticket_id` = :ticket_id
        ";

        if (!$includeInternal) {
            $sql .= " AND tc.`is_internal` = 0";
        }

        $sql .= " ORDER BY tc.`created_at` ASC, tc.`id` ASC";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':ticket_id' => $ticketId]);
        } catch (\Throwable) {
            // Fallback falls ticket_emails / email_id Spalte auf dem Zielsystem noch fehlt
            $fallbackSql = "
                SELECT
                    tc.*,
                    CASE
                        WHEN u.`id` IS NOT NULL THEN CONCAT(u.`first_name`, ' ', u.`last_name`)
                        WHEN tc.`author_id` IS NULL THEN ''
                        ELSE 'Benutzer'
                    END AS `author_name`,
                    r.`slug` AS `author_role_slug`,
                    r.`base_role` AS `author_base_role`
                FROM `ticket_comments` tc
                LEFT JOIN `users` u ON u.`id` = tc.`author_id`
                LEFT JOIN `roles` r ON r.`id` = u.`role_id`
                WHERE tc.`ticket_id` = :ticket_id
            ";
            if (!$includeInternal) {
                $fallbackSql .= " AND tc.`is_internal` = 0";
            }
            $fallbackSql .= " ORDER BY tc.`created_at` ASC, tc.`id` ASC";
            $stmt = $this->pdo->prepare($fallbackSql);
            $stmt->execute([':ticket_id' => $ticketId]);
        }

        $comments = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $comments[] = $this->hydrateComment($row);
        }

        return $comments;
    }

    public function insertAttachment(
        int $ticketId,
        ?int $commentId,
        int $uploadedByUserId,
        string $originalFilename,
        string $storedUuidFilename,
        string $mimeType,
        int $sizeBytes,
        string $sha256Hash,
        bool $isInternal,
        DateTimeImmutable $nowUtc,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_attachments` (
                `ticket_id`,
                `comment_id`,
                `uploaded_by_user_id`,
                `original_filename`,
                `stored_uuid_filename`,
                `mime_type`,
                `size_bytes`,
                `sha256_hash`,
                `is_internal`,
                `created_at`
            ) VALUES (
                :ticket_id,
                :comment_id,
                :uploaded_by_user_id,
                :original_filename,
                :stored_uuid_filename,
                :mime_type,
                :size_bytes,
                :sha256_hash,
                :is_internal,
                :created_at
            )
        ");

        $stmt->execute([
            ':ticket_id'            => $ticketId,
            ':comment_id'           => $commentId,
            ':uploaded_by_user_id'  => $uploadedByUserId,
            ':original_filename'    => $originalFilename,
            ':stored_uuid_filename' => $storedUuidFilename,
            ':mime_type'            => $mimeType,
            ':size_bytes'           => $sizeBytes,
            ':sha256_hash'          => $sha256Hash,
            ':is_internal'          => $isInternal ? 1 : 0,
            ':created_at'           => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<TicketAttachment>
     */
    public function findAttachmentsByTicketId(int $ticketId, bool $includeInternal): array
    {
        $sql = "
            SELECT
                ta.*,
                COALESCE(CONCAT(u.`first_name`, ' ', u.`last_name`), 'Benutzer') AS `uploader_name`
            FROM `ticket_attachments` ta
            LEFT JOIN `users` u ON u.`id` = ta.`uploaded_by_user_id`
            WHERE ta.`ticket_id` = :ticket_id
        ";

        if (!$includeInternal) {
            $sql .= " AND ta.`is_internal` = 0";
        }

        $sql .= " ORDER BY ta.`created_at` ASC, ta.`id` ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':ticket_id' => $ticketId]);

        $attachments = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $attachments[] = $this->hydrateAttachment($row);
        }

        return $attachments;
    }

    public function findAttachmentById(int $attachmentId): ?TicketAttachment
    {
        $stmt = $this->pdo->prepare("
            SELECT
                ta.*,
                CONCAT(u.`first_name`, ' ', u.`last_name`) AS `uploader_name`
            FROM `ticket_attachments` ta
            INNER JOIN `users` u ON u.`id` = ta.`uploaded_by_user_id`
            WHERE ta.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $attachmentId]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrateAttachment($row) : null;
    }

    public function upsertHeartbeat(
        int $ticketId,
        int $userId,
        CollisionMode $mode,
        DateTimeImmutable $nowUtc,
    ): void {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $checkStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM `ticket_locks`
            WHERE `ticket_id` = :ticket_id AND `user_id` = :user_id
        ");
        $checkStmt->execute([
            ':ticket_id' => $ticketId,
            ':user_id'   => $userId,
        ]);

        if ((int) $checkStmt->fetchColumn() > 0) {
            $stmt = $this->pdo->prepare("
                UPDATE `ticket_locks`
                SET `mode`              = :mode,
                    `last_heartbeat_at` = :last_heartbeat_at
                WHERE `ticket_id` = :ticket_id AND `user_id` = :user_id
            ");
            $stmt->execute([
                ':mode'              => $mode->value,
                ':last_heartbeat_at' => $timestamp,
                ':ticket_id'         => $ticketId,
                ':user_id'           => $userId,
            ]);
            return;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_locks` (`ticket_id`, `user_id`, `mode`, `last_heartbeat_at`)
            VALUES (:ticket_id, :user_id, :mode, :last_heartbeat_at)
        ");

        $stmt->execute([
            ':ticket_id'         => $ticketId,
            ':user_id'           => $userId,
            ':mode'              => $mode->value,
            ':last_heartbeat_at' => $timestamp,
        ]);
    }

    public function deleteExpiredHeartbeats(DateTimeImmutable $thresholdUtc): void
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM `ticket_locks`
            WHERE `last_heartbeat_at` < :threshold
        ");
        $stmt->execute([
            ':threshold' => $thresholdUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @return list<TicketLock>
     */
    public function findActiveLocksForTicket(
        int $ticketId,
        int $excludeUserId,
        DateTimeImmutable $thresholdUtc,
    ): array {
        $stmt = $this->pdo->prepare("
            SELECT
                tl.`ticket_id`,
                tl.`user_id`,
                tl.`mode`,
                tl.`last_heartbeat_at`,
                u.`username`,
                CONCAT(u.`first_name`, ' ', u.`last_name`) AS `full_name`,
                r.`slug` AS `role_slug`,
                r.`base_role` AS `base_role`
            FROM `ticket_locks` tl
            INNER JOIN `users` u ON u.`id` = tl.`user_id`
            INNER JOIN `roles` r ON r.`id` = u.`role_id`
            WHERE tl.`ticket_id` = :ticket_id
              AND tl.`user_id` != :exclude_user_id
              AND tl.`last_heartbeat_at` >= :threshold
            ORDER BY tl.`last_heartbeat_at` DESC
        ");

        $stmt->execute([
            ':ticket_id'       => $ticketId,
            ':exclude_user_id' => $excludeUserId,
            ':threshold'       => $thresholdUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        $locks = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $roleEnum = UserRole::tryFrom((string) ($row['role_slug'] ?? ''))
                ?? (isset($row['base_role']) ? UserRole::tryFrom((string) $row['base_role']) : null)
                ?? UserRole::AGENT;

            $locks[] = new TicketLock(
                ticketId:        (int) $row['ticket_id'],
                userId:          (int) $row['user_id'],
                username:        (string) $row['username'],
                fullName:        (string) $row['full_name'],
                role:            $roleEnum,
                mode:            CollisionMode::tryFrom((string) ($row['mode'] ?? '')) ?? CollisionMode::VIEWING,
                lastHeartbeatAt: new DateTimeImmutable((string) $row['last_heartbeat_at'], $this->utc),
            );
        }

        return $locks;
    }

    /**
     * Berechnet Kennzahlen strikt innerhalb des sichtbaren Bereichs (Melder, erlaubte Service-Center
     * sowie optional aktiv gefiltertes Service-Center, F-076).
     *
     * @param list<int>|null $allowedServiceCenterIds
     * @return array{total: int, open_incidents: int, open_requests: int, pending: int}
     */
    public function getSummaryStats(
        ?int $requesterId = null,
        ?array $allowedServiceCenterIds = null,
        ?int $serviceCenterId = null,
    ): array {
        return $this->getSummaryStatsWithExtraVisible(
            requesterId:             $requesterId,
            allowedServiceCenterIds: $allowedServiceCenterIds,
            serviceCenterId:         $serviceCenterId,
            extraVisibleTicketIds:   [],
        );
    }

    /**
     * Erweiterte Kennzahlen-Berechnung inkl. temporär sichtbarer Tickets durch Beteiligungen
     * oder offene Genehmigungen (F-077).
     *
     * @param list<int>|null $allowedServiceCenterIds
     * @param list<int> $extraVisibleTicketIds
     * @return array{total: int, open_incidents: int, open_requests: int, pending: int}
     */
    public function getSummaryStatsWithExtraVisible(
        ?int $requesterId = null,
        ?array $allowedServiceCenterIds = null,
        ?int $serviceCenterId = null,
        array $extraVisibleTicketIds = [],
    ): array {
        $where = " WHERE `type` IN (" . $this->validTicketTypesSql() . ")";
        $params = [];
        $extraIds = array_values(array_unique(array_filter(array_map('intval', $extraVisibleTicketIds), static fn(int $id): bool => $id > 0)));

        if ($requesterId !== null) {
            if ($extraIds !== []) {
                $extraPh = [];
                foreach ($extraIds as $idx => $tid) {
                    $key = ':extra_sreq_' . $idx;
                    $extraPh[] = $key;
                    $params[$key] = $tid;
                }
                $where .= " AND (`requester_id` = :requester_id OR `id` IN (" . implode(', ', $extraPh) . "))";
            } else {
                $where .= " AND `requester_id` = :requester_id";
            }
            $params[':requester_id'] = $requesterId;
        }

        if ($allowedServiceCenterIds !== null) {
            if ($allowedServiceCenterIds === [] && $extraIds === []) {
                return [
                    'total'          => 0,
                    'open_incidents' => 0,
                    'open_requests'  => 0,
                    'pending'        => 0,
                ];
            }
            if ($serviceCenterId !== null) {
                if (in_array($serviceCenterId, $allowedServiceCenterIds, true)) {
                    $where .= " AND `service_center_id` = :service_center_id";
                    $params[':service_center_id'] = $serviceCenterId;
                } elseif ($extraIds !== []) {
                    $extraPh = [];
                    foreach ($extraIds as $idx => $tid) {
                        $key = ':extra_ssc_' . $idx;
                        $extraPh[] = $key;
                        $params[$key] = $tid;
                    }
                    $where .= " AND `service_center_id` = :service_center_id AND `id` IN (" . implode(', ', $extraPh) . ")";
                    $params[':service_center_id'] = $serviceCenterId;
                } else {
                    return [
                        'total'          => 0,
                        'open_incidents' => 0,
                        'open_requests'  => 0,
                        'pending'        => 0,
                    ];
                }
            } else {
                $parts = [];
                if ($allowedServiceCenterIds !== []) {
                    $scPlaceholders = [];
                    foreach (array_values($allowedServiceCenterIds) as $idx => $scId) {
                        $key = ':sc_stats_' . $idx;
                        $scPlaceholders[] = $key;
                        $params[$key] = (int) $scId;
                    }
                    $parts[] = "`service_center_id` IN (" . implode(', ', $scPlaceholders) . ")";
                }
                if ($extraIds !== []) {
                    $extraPh = [];
                    foreach ($extraIds as $idx => $tid) {
                        $key = ':extra_svis_' . $idx;
                        $extraPh[] = $key;
                        $params[$key] = $tid;
                    }
                    $parts[] = "`id` IN (" . implode(', ', $extraPh) . ")";
                }
                $where .= " AND (" . implode(' OR ', $parts) . ")";
            }
        } elseif ($serviceCenterId !== null) {
            $where .= " AND `service_center_id` = :service_center_id";
            $params[':service_center_id'] = $serviceCenterId;
        }

        $stmt = $this->pdo->prepare("
            SELECT
                COUNT(*) AS `total`,
                COALESCE(SUM(CASE WHEN `type` = 'incident' AND `status` NOT IN ('resolved', 'closed') THEN 1 ELSE 0 END), 0) AS `open_incidents`,
                COALESCE(SUM(CASE WHEN `type` = 'service_request' AND `status` NOT IN ('resolved', 'closed') THEN 1 ELSE 0 END), 0) AS `open_requests`,
                COALESCE(SUM(CASE WHEN `status` IN ('pending_customer', 'pending_vendor') THEN 1 ELSE 0 END), 0) AS `pending`
            FROM `tickets`
            {$where}
        ");
        $stmt->execute($params);
        $row = (array) $stmt->fetch(PDO::FETCH_ASSOC);

        return [
            'total'          => (int) ($row['total'] ?? 0),
            'open_incidents' => (int) ($row['open_incidents'] ?? 0),
            'open_requests'  => (int) ($row['open_requests'] ?? 0),
            'pending'        => (int) ($row['pending'] ?? 0),
        ];
    }

    /**
     * Setzt initial das SLA-Profil sowie Reaktions- und Lösungsfristen für ein Ticket.
     */
    public function updateSlaTimers(
        int $ticketId,
        ?int $slaProfileId,
        ?DateTimeImmutable $firstResponseDueAtUtc,
        ?DateTimeImmutable $resolutionDueAtUtc,
        DateTimeImmutable $nowUtc,
        bool $isSlaExempt = false,
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `sla_profile_id`        = :sla_profile_id,
                `first_response_due_at` = :first_response_due_at,
                `resolution_due_at`     = :resolution_due_at,
                `is_sla_exempt`         = :is_sla_exempt,
                `updated_at`            = :updated_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':sla_profile_id'        => $slaProfileId,
            ':first_response_due_at' => $firstResponseDueAtUtc?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':resolution_due_at'     => $resolutionDueAtUtc?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':is_sla_exempt'         => $isSlaExempt ? 1 : 0,
            ':updated_at'            => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'                    => $ticketId,
        ]);
    }

    /**
     * Verschiebt nach Beendigung einer SLA-Pause die Netto-Lösungsfrist und speichert die kumulierte Pausenzeit.
     */
    public function updateSlaPauseExtension(
        int $ticketId,
        ?DateTimeImmutable $newResolutionDueAtUtc,
        int $totalPausedSeconds,
        DateTimeImmutable $nowUtc,
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `resolution_due_at`  = :resolution_due_at,
                `sla_paused_seconds` = :sla_paused_seconds,
                `updated_at`         = :updated_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':resolution_due_at'  => $newResolutionDueAtUtc?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':sla_paused_seconds' => max(0, $totalPausedSeconds),
            ':updated_at'         => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'                 => $ticketId,
        ]);
    }

    /**
     * Dokumentiert den Zeitstempel der ersten Reaktion durch das IT-Service-Desk (nur wenn noch NULL).
     */
    public function markFirstResponded(int $ticketId, DateTimeImmutable $respondedAtUtc): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `first_responded_at` = :first_responded_at
            WHERE `id` = :id
              AND `first_responded_at` IS NULL
        ");

        $stmt->execute([
            ':first_responded_at' => $respondedAtUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'                  => $ticketId,
        ]);
    }

    public function markSlaWarningSent(int $ticketId, DateTimeImmutable $warningAtUtc): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `sla_warning_sent_at` = :warning_at
            WHERE `id` = :id
              AND `sla_warning_sent_at` IS NULL
        ");

        $stmt->execute([
            ':warning_at' => $warningAtUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'          => $ticketId,
        ]);
    }

    public function markSlaBreached(int $ticketId, DateTimeImmutable $breachedAtUtc): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `sla_breached_at` = :breached_at
            WHERE `id` = :id
              AND `sla_breached_at` IS NULL
        ");

        $stmt->execute([
            ':breached_at' => $breachedAtUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'          => $ticketId,
        ]);
    }

    public function updateExternalMessageId(int $ticketId, string $externalMessageId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `external_message_id` = :external_message_id
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':external_message_id' => substr(trim($externalMessageId), 0, 255),
            ':id'                  => $ticketId,
        ]);
    }

    public function updateExternalAlarmId(int $ticketId, ?string $externalAlarmId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `external_alarm_id` = :external_alarm_id
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':external_alarm_id' => $externalAlarmId !== null ? substr(trim($externalAlarmId), 0, 100) : null,
            ':id'                => $ticketId,
        ]);
    }

    /**
     * Übersteuert Impact, Urgency, Priority und das zugehörige SLA-Profil unter Optimistic Locking.
     */
    public function updatePriorityAndSlaWithOptimisticLock(
        int $ticketId,
        Impact $impact,
        Urgency $urgency,
        Priority $priority,
        ?int $slaProfileId,
        ?DateTimeImmutable $firstResponseDueAtUtc,
        ?DateTimeImmutable $resolutionDueAtUtc,
        int $expectedVersion,
        DateTimeImmutable $nowUtc,
        bool $isSlaExempt = false,
    ): bool {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `impact`                = :impact,
                `urgency`               = :urgency,
                `priority`              = :priority,
                `sla_profile_id`        = :sla_profile_id,
                `first_response_due_at` = :first_response_due_at,
                `resolution_due_at`     = :resolution_due_at,
                `is_sla_exempt`         = :is_sla_exempt,
                `version`               = `version` + 1,
                `updated_at`            = :updated_at
            WHERE `id` = :id
              AND `version` = :expected_version
        ");

        $stmt->execute([
            ':impact'                => $impact->value,
            ':urgency'               => $urgency->value,
            ':priority'              => $priority->value,
            ':sla_profile_id'        => $slaProfileId,
            ':first_response_due_at' => $firstResponseDueAtUtc?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':resolution_due_at'     => $resolutionDueAtUtc?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':is_sla_exempt'         => $isSlaExempt ? 1 : 0,
            ':updated_at'            => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'                    => $ticketId,
            ':expected_version'      => $expectedVersion,
        ]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Führt eine atomare In-Place-Umklassifizierung (SRQ# <-> INC#) inkl. neuer Vorgangsnummer,
     * Kategorie, optionaler Katalogvorlage sowie Prioritäts-/SLA-Aktualisierung unter Optimistic Locking aus (F-117).
     */
    public function updateReclassificationWithOptimisticLock(
        int $ticketId,
        string $newTicketNumber,
        TicketType $newType,
        string $category,
        ?int $catalogItemId,
        Impact $impact,
        Urgency $urgency,
        Priority $priority,
        ?int $slaProfileId,
        ?DateTimeImmutable $firstResponseDueAtUtc,
        ?DateTimeImmutable $resolutionDueAtUtc,
        bool $isSlaExempt,
        int $expectedVersion,
        DateTimeImmutable $nowUtc,
    ): bool {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `ticket_number`         = :ticket_number,
                `type`                  = :type,
                `category`              = :category,
                `catalog_item_id`       = :catalog_item_id,
                `impact`                = :impact,
                `urgency`               = :urgency,
                `priority`              = :priority,
                `sla_profile_id`        = :sla_profile_id,
                `first_response_due_at` = :first_response_due_at,
                `resolution_due_at`     = :resolution_due_at,
                `is_sla_exempt`         = :is_sla_exempt,
                `version`               = `version` + 1,
                `updated_at`            = :updated_at
            WHERE `id` = :id
              AND `version` = :expected_version
        ");

        $stmt->execute([
            ':ticket_number'         => $newTicketNumber,
            ':type'                  => $newType->value,
            ':category'              => $category,
            ':catalog_item_id'       => $catalogItemId,
            ':impact'                => $impact->value,
            ':urgency'               => $urgency->value,
            ':priority'              => $priority->value,
            ':sla_profile_id'        => $slaProfileId,
            ':first_response_due_at' => $firstResponseDueAtUtc?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':resolution_due_at'     => $resolutionDueAtUtc?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':is_sla_exempt'         => $isSlaExempt ? 1 : 0,
            ':updated_at'            => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'                    => $ticketId,
            ':expected_version'      => $expectedVersion,
        ]);

        return $stmt->rowCount() === 1;
    }

    public function hasIrmEntitlementOrQueueLink(int $ticketId): bool
    {
        if ($this->hasOptionalTable('irm_user_entitlements')) {
            $stmt = $this->pdo->prepare("SELECT 1 FROM `irm_user_entitlements` WHERE `ticket_id` = :tid LIMIT 1");
            $stmt->execute([':tid' => $ticketId]);
            if ($stmt->fetchColumn() !== false) {
                return true;
            }
        }

        if ($this->hasOptionalTable('irm_provisioning_queue')) {
            $stmt = $this->pdo->prepare("SELECT 1 FROM `irm_provisioning_queue` WHERE `manual_ticket_id` = :tid LIMIT 1");
            $stmt->execute([':tid' => $ticketId]);
            if ($stmt->fetchColumn() !== false) {
                return true;
            }
        }

        return false;
    }

    public function hasWorkflowSteps(int $ticketId): bool
    {
        if (!$this->hasOptionalTable('ticket_workflow_steps')) {
            return false;
        }
        $stmt = $this->pdo->prepare("SELECT 1 FROM `ticket_workflow_steps` WHERE `ticket_id` = :tid LIMIT 1");
        $stmt->execute([':tid' => $ticketId]);
        return $stmt->fetchColumn() !== false;
    }

    public function hasChildTickets(int $ticketId): bool
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM `tickets` WHERE `master_ticket_id` = :tid LIMIT 1");
        $stmt->execute([':tid' => $ticketId]);
        return $stmt->fetchColumn() !== false;
    }

    public function hasMajorIncidentRecord(int $ticketId): bool
    {
        if (!$this->hasOptionalTable('major_incidents')) {
            return false;
        }
        $stmt = $this->pdo->prepare("SELECT 1 FROM `major_incidents` WHERE `ticket_id` = :tid LIMIT 1");
        $stmt->execute([':tid' => $ticketId]);
        return $stmt->fetchColumn() !== false;
    }

    public function hasProblemLink(int $ticketId): bool
    {
        if (!$this->hasOptionalTable('problem_incident_links')) {
            return false;
        }
        $stmt = $this->pdo->prepare("SELECT 1 FROM `problem_incident_links` WHERE `incident_id` = :tid LIMIT 1");
        $stmt->execute([':tid' => $ticketId]);
        return $stmt->fetchColumn() !== false;
    }

    public function hasVulnerabilityLink(int $ticketId): bool
    {
        if (!$this->hasOptionalTable('vulnerability_itsm_links')) {
            return false;
        }
        $stmt = $this->pdo->prepare("SELECT 1 FROM `vulnerability_itsm_links` WHERE `target_type` = 'ticket' AND `target_id` = :tid LIMIT 1");
        $stmt->execute([':tid' => $ticketId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Lädt alle offenen Tickets für den zyklischen SLA-Überwachungs-Worker (Meilenstein 3).
     *
     * @return list<Ticket>
     */
    public function findOpenTicketsForSlaCheck(): array
    {
        $stmt = $this->pdo->query(
            $this->baseTicketSelectSql()
            . " WHERE t.`type` IN (" . $this->validTicketTypesSql() . ") AND t.`status` NOT IN ('resolved', 'closed') AND t.`is_sla_exempt` = 0 AND t.`sla_profile_id` IS NOT NULL ORDER BY t.`resolution_due_at` ASC, t.`id` ASC"
        );

        $tickets = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $ticket = $this->tryHydrateTicket($row);
            if ($ticket !== null) {
                $tickets[] = $ticket;
            }
        }

        return $tickets;
    }

    /**
     * Lädt alle offenen Child-Tickets eines Master-Tickets (für CloseChildTicketsListener).
     *
     * @return list<Ticket>
     */
    public function findOpenChildTickets(int $masterTicketId): array
    {
        $stmt = $this->pdo->prepare(
            $this->baseTicketSelectSql()
            . " WHERE t.`master_ticket_id` = :master_id AND t.`type` IN (" . $this->validTicketTypesSql() . ") AND t.`status` NOT IN ('resolved', 'closed') ORDER BY t.`id` ASC"
        );
        $stmt->execute([':master_id' => $masterTicketId]);

        $children = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $child = $this->tryHydrateTicket($row);
            if ($child !== null) {
                $children[] = $child;
            }
        }

        return $children;
    }

    /**
     * Zählt noch offene Child-Tickets eines Master-Tickets (Sperrprüfung für Auto-Close, F-112).
     */
    public function countOpenChildTickets(int $masterTicketId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM `tickets`
             WHERE `master_ticket_id` = :master_id
               AND `type` IN (" . $this->validTicketTypesSql() . ")
               AND `status` NOT IN ('resolved', 'closed')"
        );
        $stmt->execute([':master_id' => $masterTicketId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Zählt offene Unteraufgaben (Subtasks) eines Tickets (Sperrprüfung für Auto-Close, F-112).
     */
    public function countOpenSubtasks(int $ticketId): int
    {
        try {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) FROM `ticket_subtasks`
                 WHERE `ticket_id` = :ticket_id
                   AND `is_completed` = 0"
            );
            $stmt->execute([':ticket_id' => $ticketId]);
            return (int) $stmt->fetchColumn();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Zählt offene Kollaborationen / interne Rückfragen eines Tickets (Sperrprüfung für Auto-Close, F-112).
     */
    public function countOpenCollaborations(int $ticketId): int
    {
        try {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) FROM `ticket_collaborations`
                 WHERE `ticket_id` = :ticket_id
                   AND `status` = 'open'"
            );
            $stmt->execute([':ticket_id' => $ticketId]);
            return (int) $stmt->fetchColumn();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Lädt alle gelösten Tickets mit gesetztem resolved_at für die Auto-Close-Auswertung (F-112).
     *
     * @param list<string>|null $enabledTypes Optionaler Filter auf erlaubte TicketType-Werte
     * @return list<Ticket>
     */
    public function findResolvedTicketsForAutoClose(?array $enabledTypes = null): array
    {
        $validTypes = array_map(static fn(TicketType $t): string => $t->value, TicketType::cases());
        $filterTypes = $validTypes;
        if ($enabledTypes !== null) {
            $filterTypes = array_values(array_intersect($validTypes, $enabledTypes));
            if ($filterTypes === []) {
                return [];
            }
        }

        $placeholders = [];
        $params = [':status' => TicketStatus::RESOLVED->value];
        foreach ($filterTypes as $idx => $typeVal) {
            $ph = ':type_' . $idx;
            $placeholders[] = $ph;
            $params[$ph] = $typeVal;
        }

        $sql = $this->baseTicketSelectSql()
            . " WHERE t.`status` = :status"
            . " AND t.`resolved_at` IS NOT NULL"
            . " AND t.`type` IN (" . implode(', ', $placeholders) . ")"
            . " ORDER BY t.`resolved_at` ASC, t.`id` ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $tickets = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $ticket = $this->tryHydrateTicket($row);
            if ($ticket !== null) {
                $tickets[] = $ticket;
            }
        }

        return $tickets;
    }

    /**
     * Setzt den Zeitstempel der einmalig versandten Auto-Close-Vorwarnung (F-112).
     */
    public function markAutoCloseWarningSent(int $ticketId, DateTimeImmutable $nowUtc): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `auto_close_warning_sent_at` = :warned_at
            WHERE `id` = :id
              AND `status` = :status
              AND `auto_close_warning_sent_at` IS NULL
        ");
        $stmt->execute([
            ':warned_at' => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'        => $ticketId,
            ':status'    => TicketStatus::RESOLVED->value,
        ]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Setzt den Auto-Close-Vorwarnzeitstempel zurück (z. B. bei Wiedereröffnung oder erneuter Lösung, F-112).
     */
    public function clearAutoCloseWarningSentAt(int $ticketId): void
    {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `tickets`
                SET `auto_close_warning_sent_at` = NULL
                WHERE `id` = :id
                  AND `auto_close_warning_sent_at` IS NOT NULL
            ");
            $stmt->execute([':id' => $ticketId]);
        } catch (\Throwable) {
            // Tolerant gegenüber älteren Schemas in isolierten Legacy-Tests
        }
    }

    /**
     * Schaltet die dauerhafte Per-Ticket-Ausnahme gegen automatisches Schließen um (F-112).
     */
    public function updateAutoCloseExempt(int $ticketId, bool $exempt, DateTimeImmutable $nowUtc): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `auto_close_exempt` = :exempt,
                `updated_at`        = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':exempt'     => $exempt ? 1 : 0,
            ':updated_at' => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'         => $ticketId,
        ]);

        return $stmt->rowCount() === 1;
    }

    public function updateMasterTicketId(int $childTicketId, ?int $masterTicketId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `master_ticket_id` = :master_id, `updated_at` = UTC_TIMESTAMP()
            WHERE `id` = :child_id
        ");
        $stmt->execute([
            ':master_id' => $masterTicketId,
            ':child_id'  => $childTicketId,
        ]);
    }

    public function findOpenByExternalAlarmId(string $externalAlarmId, ?int $serviceCenterId = null): ?Ticket
    {
        $sql = $this->baseTicketSelectSql() . "
            WHERE t.`external_alarm_id` = :alarm_id
              AND t.`type` IN (" . $this->validTicketTypesSql() . ")
              AND t.`status` NOT IN ('resolved', 'closed')
        ";
        $params = [':alarm_id' => $externalAlarmId];
        if ($serviceCenterId !== null && $serviceCenterId > 0) {
            $sql .= " AND t.`service_center_id` = :service_center_id";
            $params[':service_center_id'] = $serviceCenterId;
        }
        $sql .= "
            ORDER BY t.`id` DESC
            LIMIT 1
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->tryHydrateTicket($row) : null;
    }

    private ?bool $hasCreatedByColCache = null;
    private ?bool $hasCoReqTableCache = null;
    private ?bool $hasNumberAliasesTableCache = null;
    private ?bool $hasFollowUpColsCache = null;
    /** @var array<string, bool> */
    private array $optionalTableCache = [];

    public function hasFollowUpColumns(): bool
    {
        if ($this->hasFollowUpColsCache !== null) {
            return $this->hasFollowUpColsCache;
        }
        try {
            if (strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) !== 'sqlite') {
                return $this->hasFollowUpColsCache = true;
            }
            $stmt = $this->pdo->query("PRAGMA table_info(`tickets`)");
            if ($stmt === false) {
                return $this->hasFollowUpColsCache = false;
            }
            while ($col = $stmt->fetch(PDO::FETCH_ASSOC)) {
                if (($col['name'] ?? '') === 'follow_up_status') {
                    return $this->hasFollowUpColsCache = true;
                }
            }
            return $this->hasFollowUpColsCache = false;
        } catch (\Throwable) {
            return $this->hasFollowUpColsCache = true;
        }
    }

    private function hasOptionalTable(string $tableName): bool
    {
        if (array_key_exists($tableName, $this->optionalTableCache)) {
            return $this->optionalTableCache[$tableName];
        }
        try {
            if (strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) !== 'sqlite') {
                return $this->optionalTableCache[$tableName] = true;
            }
            $stmt = $this->pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :tbl LIMIT 1");
            $stmt->execute([':tbl' => $tableName]);
            return $this->optionalTableCache[$tableName] = ($stmt->fetchColumn() !== false);
        } catch (\Throwable) {
            return $this->optionalTableCache[$tableName] = true;
        }
    }

    public function hasNumberAliasesTable(): bool
    {
        if ($this->hasNumberAliasesTableCache !== null) {
            return $this->hasNumberAliasesTableCache;
        }
        return $this->hasNumberAliasesTableCache = $this->hasOptionalTable('ticket_number_aliases');
    }

    private function hasCreatedByColumn(): bool
    {
        if ($this->hasCreatedByColCache !== null) {
            return $this->hasCreatedByColCache;
        }
        try {
            if (strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) !== 'sqlite') {
                return $this->hasCreatedByColCache = true;
            }
            $stmt = $this->pdo->query("PRAGMA table_info(`tickets`)");
            if ($stmt === false) {
                return $this->hasCreatedByColCache = false;
            }
            while ($col = $stmt->fetch(PDO::FETCH_ASSOC)) {
                if (($col['name'] ?? '') === 'created_by_user_id') {
                    return $this->hasCreatedByColCache = true;
                }
            }
            return $this->hasCreatedByColCache = false;
        } catch (\Throwable) {
            return $this->hasCreatedByColCache = true;
        }
    }

    private function hasCoRequestersTable(): bool
    {
        if ($this->hasCoReqTableCache !== null) {
            return $this->hasCoReqTableCache;
        }
        try {
            if (strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) !== 'sqlite') {
                return $this->hasCoReqTableCache = true;
            }
            $stmt = $this->pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'ticket_co_requesters' LIMIT 1");
            return $this->hasCoReqTableCache = ($stmt !== false && $stmt->fetchColumn() !== false);
        } catch (\Throwable) {
            return $this->hasCoReqTableCache = true;
        }
    }

    private function baseTicketSelectSql(?int $viewerUserId = null): string
    {
        $turSelect = $viewerUserId !== null
            ? "CASE WHEN tur.`last_read_at` IS NULL OR t.`updated_at` > tur.`last_read_at` THEN 1 ELSE 0 END AS `has_unread_update`,"
            : "0 AS `has_unread_update`,";
        $turJoin = $viewerUserId !== null
            ? "LEFT JOIN `ticket_user_reads` tur ON tur.`ticket_id` = t.`id` AND tur.`user_id` = :viewer_user_id"
            : "";

        $createdBySelect = $this->hasCreatedByColumn()
            ? "CASE WHEN cr.`id` IS NOT NULL THEN TRIM(CONCAT(COALESCE(cr.`first_name`, ''), ' ', COALESCE(cr.`last_name`, ''))) ELSE NULL END AS `created_by_name`,"
            : "NULL AS `created_by_name`,";
        $createdByJoin = $this->hasCreatedByColumn()
            ? "LEFT JOIN `users` cr ON cr.`id` = t.`created_by_user_id`"
            : "";

        $coReqCountSelect = $this->hasCoRequestersTable()
            ? "(SELECT COUNT(*) FROM `ticket_co_requesters` tcr_c WHERE tcr_c.`ticket_id` = t.`id`) AS `co_requester_count`,"
            : "0 AS `co_requester_count`,";

        $commentCountSelect = $this->hasOptionalTable('ticket_comments')
            ? "(SELECT COUNT(*) FROM `ticket_comments` tc_c WHERE tc_c.`ticket_id` = t.`id`) AS `comment_count`,"
            : "NULL AS `comment_count`,";

        return "
            SELECT
                t.*,
                sci.`name` AS `catalog_item_name`,
                sp.`name` AS `sla_profile_name`,
                sc.`name` AS `service_center_name`,
                TRIM(CONCAT(COALESCE(req.`first_name`, ''), ' ', COALESCE(req.`last_name`, ''))) AS `requester_name`,
                req.`department` AS `requester_department`,
                req.`email` AS `requester_email`,
                CASE
                    WHEN ag.`id` IS NOT NULL THEN TRIM(CONCAT(COALESCE(ag.`first_name`, ''), ' ', COALESCE(ag.`last_name`, '')))
                    ELSE NULL
                END AS `assigned_agent_name`,
                {$createdBySelect}
                {$coReqCountSelect}
                {$commentCountSelect}
                {$turSelect}
                COALESCE(t.`last_activity_at`, t.`updated_at`, t.`created_at`) AS `effective_last_activity_at`
            FROM `tickets` t
            INNER JOIN `users` req ON req.`id` = t.`requester_id`
            LEFT JOIN `users` ag ON ag.`id` = t.`assigned_agent_id`
            {$createdByJoin}
            LEFT JOIN `service_catalog_items` sci ON sci.`id` = t.`catalog_item_id`
            LEFT JOIN `sla_profiles` sp ON sp.`id` = t.`sla_profile_id`
            LEFT JOIN `service_centers` sc ON sc.`id` = t.`service_center_id`
            {$turJoin}
        ";
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateCatalogItem(array $row): ServiceCatalogItem
    {
        $schema = isset($row['form_schema']) && is_string($row['form_schema'])
            ? json_decode($row['form_schema'], true)
            : [];

        $templateType = isset($row['template_type']) && is_string($row['template_type']) && $row['template_type'] !== ''
            ? TicketType::tryFrom($row['template_type']) ?? TicketType::SERVICE_REQUEST
            : TicketType::SERVICE_REQUEST;

        $workflowDefinition = isset($row['workflow_definition']) && is_string($row['workflow_definition']) && trim($row['workflow_definition']) !== ''
            ? json_decode($row['workflow_definition'], true)
            : (isset($row['workflow_definition']) && is_array($row['workflow_definition']) ? $row['workflow_definition'] : null);

        $subtaskTemplates = isset($row['subtask_templates']) && is_string($row['subtask_templates']) && trim($row['subtask_templates']) !== ''
            ? json_decode($row['subtask_templates'], true)
            : (isset($row['subtask_templates']) && is_array($row['subtask_templates']) ? $row['subtask_templates'] : []);

        return new ServiceCatalogItem(
            id:                         (int) $row['id'],
            slug:                       (string) $row['slug'],
            name:                       (string) $row['name'],
            category:                   (string) $row['category'],
            description:                (string) $row['description'],
            formSchema:                 is_array($schema) ? array_values($schema) : [],
            defaultImpact:              Impact::from((string) $row['default_impact']),
            defaultUrgency:             Urgency::from((string) $row['default_urgency']),
            defaultPriority:            Priority::from((string) $row['default_priority']),
            requiresApproval:           (bool) $row['requires_approval'],
            isActive:                   (bool) $row['is_active'],
            createdAt:                  new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:                  new DateTimeImmutable((string) $row['updated_at'], $this->utc),
            templateType:               $templateType,
            defaultTitlePrefix:         isset($row['default_title_prefix']) && is_string($row['default_title_prefix']) ? $row['default_title_prefix'] : null,
            defaultDescriptionTemplate: isset($row['default_description_template']) && is_string($row['default_description_template']) ? $row['default_description_template'] : null,
            isPublic:                   isset($row['is_public']) ? (bool) $row['is_public'] : true,
            sortOrder:                  isset($row['sort_order']) ? (int) $row['sort_order'] : 100,
            defaultServiceCenterId:     isset($row['default_service_center_id']) ? (int) $row['default_service_center_id'] : null,
            keywords:                   isset($row['keywords']) && is_string($row['keywords']) ? $row['keywords'] : null,
            isCsatEnabled:              (bool) ($row['is_csat_enabled'] ?? false),
            workflowDefinition:         is_array($workflowDefinition) ? $workflowDefinition : null,
            defaultChangeCategory:      isset($row['default_change_category']) && is_string($row['default_change_category'])
                ? \App\Enums\ChangeCategory::tryFrom($row['default_change_category'])
                : null,
            defaultTargetType:          isset($row['default_target_type']) && is_string($row['default_target_type'])
                ? \App\Enums\ChangeTargetType::tryFrom($row['default_target_type'])
                : null,
            defaultDeploymentTypeId:    isset($row['default_deployment_type_id']) && $row['default_deployment_type_id'] !== null
                ? (int) $row['default_deployment_type_id']
                : null,
            defaultRiskLevel:           isset($row['default_risk_level']) && is_string($row['default_risk_level'])
                ? \App\Enums\ChangeRiskLevel::tryFrom($row['default_risk_level'])
                : null,
            defaultRollbackTemplate:    isset($row['default_rollback_template']) && is_string($row['default_rollback_template'])
                ? $row['default_rollback_template']
                : null,
            defaultTestPlanTemplate:    isset($row['default_test_plan_template']) && is_string($row['default_test_plan_template'])
                ? $row['default_test_plan_template']
                : null,
            subtaskTemplates:           is_array($subtaskTemplates) ? $subtaskTemplates : [],
            isSlaEnabled:               isset($row['is_sla_enabled']) ? (bool) $row['is_sla_enabled'] : true,
            allowCoRequesters:          isset($row['allow_co_requesters']) ? (bool) $row['allow_co_requesters'] : true,
            allowOnBehalfOf:            isset($row['allow_on_behalf_of']) ? (bool) $row['allow_on_behalf_of'] : true,
            intakeAreaId:               isset($row['intake_area_id']) && $row['intake_area_id'] !== null && (int) $row['intake_area_id'] > 0
                ? (int) $row['intake_area_id']
                : null,
        );
    }

    /**
     * Liefert alle aktuell gültigen TicketType-Enum-Werte als SQL-IN-Liste.
     * Verhindert Hydration-Abstürze durch verwaiste Legacy-Typen (z. B. 'change' aus der Zeit vor F-071).
     */
    private function validTicketTypesSql(): string
    {
        return implode(
            ', ',
            array_map(
                static fn(TicketType $type): string => "'" . $type->value . "'",
                TicketType::cases()
            )
        );
    }

    /**
     * Defensiver Wrapper um hydrateTicket(), der Datensätze mit nicht mehr unterstütztem
     * Ticket-Typ (z. B. Legacy-'change' vor Migration 070) ignoriert statt HTTP 500 auszulösen.
     *
     * @param array<string, mixed> $row
     */
    private function tryHydrateTicket(array $row): ?Ticket
    {
        if (TicketType::tryFrom((string) ($row['type'] ?? '')) === null) {
            return null;
        }

        return $this->hydrateTicket($row);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateTicket(array $row): Ticket
    {
        $customFields = isset($row['custom_fields']) && is_string($row['custom_fields']) && $row['custom_fields'] !== ''
            ? json_decode($row['custom_fields'], true)
            : null;

        return new Ticket(
            id:                  (int) $row['id'],
            ticketNumber:        (string) $row['ticket_number'],
            type:                TicketType::from((string) $row['type']),
            catalogItemId:       isset($row['catalog_item_id']) ? (int) $row['catalog_item_id'] : null,
            catalogItemName:     isset($row['catalog_item_name']) ? (string) $row['catalog_item_name'] : null,
            requesterId:         (int) $row['requester_id'],
            requesterName:       (string) $row['requester_name'],
            requesterDepartment: isset($row['requester_department']) ? (string) $row['requester_department'] : null,
            assignedAgentId:     isset($row['assigned_agent_id']) ? (int) $row['assigned_agent_id'] : null,
            assignedAgentName:   isset($row['assigned_agent_name']) ? (string) $row['assigned_agent_name'] : null,
            masterTicketId:      isset($row['master_ticket_id']) ? (int) $row['master_ticket_id'] : null,
            title:               (string) $row['title'],
            description:         (string) $row['description'],
            category:            (string) $row['category'],
            status:              TicketStatus::from((string) $row['status']),
            impact:              Impact::from((string) $row['impact']),
            urgency:             Urgency::from((string) $row['urgency']),
            priority:            Priority::from((string) $row['priority']),
            customFields:        is_array($customFields) ? $customFields : null,
            resolutionSummary:   isset($row['resolution_summary']) ? (string) $row['resolution_summary'] : null,
            version:             (int) $row['version'],
            resolvedAt:          !empty($row['resolved_at'])
                ? new DateTimeImmutable((string) $row['resolved_at'], $this->utc)
                : null,
            closedAt:            !empty($row['closed_at'])
                ? new DateTimeImmutable((string) $row['closed_at'], $this->utc)
                : null,
            createdAt:           new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:           new DateTimeImmutable((string) $row['updated_at'], $this->utc),
            slaProfileId:        isset($row['sla_profile_id']) ? (int) $row['sla_profile_id'] : null,
            slaProfileName:      isset($row['sla_profile_name']) ? (string) $row['sla_profile_name'] : null,
            firstResponseDueAt:  !empty($row['first_response_due_at'])
                ? new DateTimeImmutable((string) $row['first_response_due_at'], $this->utc)
                : null,
            firstRespondedAt:    !empty($row['first_responded_at'])
                ? new DateTimeImmutable((string) $row['first_responded_at'], $this->utc)
                : null,
            resolutionDueAt:     !empty($row['resolution_due_at'])
                ? new DateTimeImmutable((string) $row['resolution_due_at'], $this->utc)
                : null,
            slaPausedSeconds:    isset($row['sla_paused_seconds']) ? (int) $row['sla_paused_seconds'] : 0,
            slaWarningSentAt:    !empty($row['sla_warning_sent_at'])
                ? new DateTimeImmutable((string) $row['sla_warning_sent_at'], $this->utc)
                : null,
            slaBreachedAt:       !empty($row['sla_breached_at'])
                ? new DateTimeImmutable((string) $row['sla_breached_at'], $this->utc)
                : null,
            isSlaExempt:         !empty($row['is_sla_exempt']),
            externalMessageId:   isset($row['external_message_id']) ? (string) $row['external_message_id'] : null,
            serviceCenterId:     isset($row['service_center_id']) ? (int) $row['service_center_id'] : 1,
            serviceCenterName:   isset($row['service_center_name']) ? (string) $row['service_center_name'] : null,
            externalAlarmId:     isset($row['external_alarm_id']) ? (string) $row['external_alarm_id'] : null,
            requesterEmail:      isset($row['requester_email']) ? (string) $row['requester_email'] : null,
            lastActivityAt:      !empty($row['last_activity_at'])
                ? new DateTimeImmutable((string) $row['last_activity_at'], $this->utc)
                : (!empty($row['effective_last_activity_at'])
                    ? new DateTimeImmutable((string) $row['effective_last_activity_at'], $this->utc)
                    : (!empty($row['updated_at']) ? new DateTimeImmutable((string) $row['updated_at'], $this->utc) : null)),
            lastActivityAuthorName: isset($row['last_activity_author_name']) ? (string) $row['last_activity_author_name'] : null,
            lastActivityIsRequester: !empty($row['last_activity_is_requester']),
            hasUnreadUpdate:     !empty($row['has_unread_update']),
            aiSummary:           isset($row['ai_summary']) && is_string($row['ai_summary']) ? $row['ai_summary'] : null,
            aiSummaryGeneratedAt: !empty($row['ai_summary_generated_at'])
                ? new DateTimeImmutable((string) $row['ai_summary_generated_at'], $this->utc)
                : null,
            autoCloseWarningSentAt: !empty($row['auto_close_warning_sent_at'])
                ? new DateTimeImmutable((string) $row['auto_close_warning_sent_at'], $this->utc)
                : null,
            autoCloseExempt:     !empty($row['auto_close_exempt']),
            createdByUserId:     isset($row['created_by_user_id']) && $row['created_by_user_id'] !== null && (int) $row['created_by_user_id'] > 0
                ? (int) $row['created_by_user_id']
                : null,
            createdByName:       isset($row['created_by_name']) && is_string($row['created_by_name']) && trim($row['created_by_name']) !== ''
                ? trim($row['created_by_name'])
                : null,
            coRequesterCount:    isset($row['co_requester_count']) ? (int) $row['co_requester_count'] : 0,
            commentCount:        array_key_exists('comment_count', $row) && $row['comment_count'] !== null
                ? (int) $row['comment_count']
                : null,
            followUpAt:          !empty($row['follow_up_at'])
                ? new DateTimeImmutable((string) $row['follow_up_at'], $this->utc)
                : null,
            followUpStatus:      isset($row['follow_up_status']) && is_string($row['follow_up_status']) && $row['follow_up_status'] !== ''
                ? TicketFollowUpStatus::tryFrom($row['follow_up_status'])
                : null,
            followUpSetAt:       !empty($row['follow_up_set_at'])
                ? new DateTimeImmutable((string) $row['follow_up_set_at'], $this->utc)
                : null,
            intakeAreaId:        isset($row['intake_area_id']) && $row['intake_area_id'] !== null && (int) $row['intake_area_id'] > 0
                ? (int) $row['intake_area_id']
                : null,
            intakeAreaName:      isset($row['intake_area_name']) && is_string($row['intake_area_name']) && trim($row['intake_area_name']) !== ''
                ? trim($row['intake_area_name'])
                : null,
            intakeSnapshot:      isset($row['intake_snapshot_json']) && is_string($row['intake_snapshot_json'])
                ? \App\DTOs\TicketIntakeSnapshotDto::fromJson($row['intake_snapshot_json'])
                : null,
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateComment(array $row): TicketComment
    {
        $authorId = isset($row['author_id']) && $row['author_id'] !== null
            ? (int) $row['author_id']
            : null;

        $authorRole = UserRole::tryFrom((string) ($row['author_role_slug'] ?? ''))
            ?? (isset($row['author_base_role']) ? UserRole::tryFrom((string) $row['author_base_role']) : null)
            ?? UserRole::REQUESTER;

        $rawAuthorName = trim((string) ($row['author_name'] ?? ''));
        $authorName = $authorId === null
            ? \App\Core\Translator::trans('tickets.auto_close.system_author_name')
            : ($rawAuthorName !== '' ? $rawAuthorName : 'Benutzer');

        return new TicketComment(
            id:         (int) $row['id'],
            ticketId:   (int) $row['ticket_id'],
            authorId:   $authorId,
            authorName: $authorName,
            authorRole: $authorRole,
            body:       (string) $row['body'],
            isInternal: (bool) $row['is_internal'],
            createdAt:  new DateTimeImmutable((string) $row['created_at'], $this->utc),
            isEmail:    !empty($row['is_email']),
            emailId:    isset($row['email_id']) && $row['email_id'] !== null ? (int) $row['email_id'] : null,
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateAttachment(array $row): TicketAttachment
    {
        return new TicketAttachment(
            id:                 (int) $row['id'],
            ticketId:           (int) $row['ticket_id'],
            commentId:          isset($row['comment_id']) ? (int) $row['comment_id'] : null,
            uploadedByUserId:   (int) $row['uploaded_by_user_id'],
            uploaderName:       (string) $row['uploader_name'],
            originalFilename:   (string) $row['original_filename'],
            storedUuidFilename: (string) $row['stored_uuid_filename'],
            mimeType:           (string) $row['mime_type'],
            sizeBytes:          (int) $row['size_bytes'],
            sha256Hash:         (string) $row['sha256_hash'],
            isInternal:         (bool) $row['is_internal'],
            createdAt:          new DateTimeImmutable((string) $row['created_at'], $this->utc),
        );
    }

    public function updateAiSummary(int $ticketId, ?string $summary, ?DateTimeImmutable $generatedAt): void
    {
        $genStr = $generatedAt !== null ? $generatedAt->setTimezone($this->utc)->format('Y-m-d H:i:s') : null;
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `ai_summary` = :ai_summary,
                `ai_summary_generated_at` = :ai_summary_generated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'                      => $ticketId,
            ':ai_summary'              => $summary,
            ':ai_summary_generated_at' => $genStr,
        ]);
    }

    public function updateTriage(
        int $ticketId,
        ?TicketType $type,
        ?Priority $priority,
        ?string $category,
        int $expectedVersion,
        DateTimeImmutable $nowUtc
    ): bool {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $sets = ['`version` = `version` + 1', '`updated_at` = :updated_at'];
        $params = [
            ':id'               => $ticketId,
            ':expected_version' => $expectedVersion,
            ':updated_at'       => $nowStr,
        ];

        if ($type !== null) {
            $sets[] = '`type` = :type';
            $params[':type'] = $type->value;
        }
        if ($priority !== null) {
            $sets[] = '`priority` = :priority';
            $params[':priority'] = $priority->value;
        }
        if ($category !== null && trim($category) !== '') {
            $sets[] = '`category` = :category';
            $params[':category'] = trim($category);
        }

        $sql = "UPDATE `tickets` SET " . implode(', ', $sets) . " WHERE `id` = :id AND `version` = :expected_version";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount() > 0;
    }
}
