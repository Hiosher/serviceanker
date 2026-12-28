<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\Procurement\ProcurementAccessContextDto;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\ProcurementDocumentCategory;
use App\Enums\ProcurementStatus;
use App\Models\AppProcurementAttachment;
use App\Models\AppProcurementComment;
use App\Models\AppProcurementRequest;
use App\Services\AppProcurementAccessService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class AppProcurementRepository
{
    private DateTimeZone $utc;
    private static bool $enterpriseSchemaEnsured = false;
    /** @var array<int, string> */
    private array $positionLabelCache = [];

    public function __construct(private readonly PDO $pdo)
    {
        $this->utc = new DateTimeZone('UTC');
        if (!self::$enterpriseSchemaEnsured) {
            try {
                if (!$this->pdo->inTransaction()) {
                    $this->ensureEnterpriseGovernanceSchema();
                }
            } catch (\Throwable) {
                // Bei Mock-PDO oder Rechten ignorieren
            }
        }
    }

    /**
     * @param array{user_id: int, role_slug: string, service_center_ids?: list<int>, position_ids?: list<int>}|null $pendingForUser
     * @return list<AppProcurementRequest>
     */
    public function findAll(
        ?ProcurementStatus $status = null,
        ?string $search = null,
        ?int $requesterUserId = null,
        ?array $pendingForUser = null
    ): array {
        $pendingCtx = $pendingForUser !== null ? $this->normalizeAccessContext($pendingForUser) : null;
        return $this->findAllWithAccessContext($status, $search, $requesterUserId, $pendingCtx, null);
    }

    /**
     * @return list<AppProcurementRequest>
     */
    public function findAllWithAccessContext(
        ?ProcurementStatus $status = null,
        ?string $search = null,
        ?int $requesterUserId = null,
        ?ProcurementAccessContextDto $pendingForUser = null,
        ?ProcurementAccessContextDto $accessibleForUser = null,
        ?ProcurementAccessContextDto $confidentialScopeForUser = null
    ): array {
        $sql = "SELECT r.*,
                       r_parent.request_number AS replaces_request_number,
                       bp.name AS blueprint_name,
                       sc.name AS service_center_name,
                       u_req.first_name AS req_fn, u_req.last_name AS req_ln,
                       u_bo.first_name AS bo_fn, u_bo.last_name AS bo_ln,
                       u_fa.first_name AS fa_fn, u_fa.last_name AS fa_ln,
                       u_to.first_name AS to_fn, u_to.last_name AS to_ln
                FROM app_procurement_requests r
                LEFT JOIN app_procurement_requests r_parent ON r_parent.id = r.replaces_procurement_id
                LEFT JOIN app_procurement_blueprints bp ON bp.id = r.blueprint_id
                LEFT JOIN service_centers sc ON sc.id = r.service_center_id
                LEFT JOIN users u_req ON u_req.id = r.requester_user_id
                LEFT JOIN users u_bo ON u_bo.id = r.business_owner_user_id
                LEFT JOIN users u_fa ON u_fa.id = r.functional_admin_user_id
                LEFT JOIN users u_to ON u_to.id = r.technical_owner_user_id
                WHERE 1=1";
        $params = [];

        if ($status !== null) {
            $sql .= ' AND r.status = :status';
            $params[':status'] = $status->value;
        }
        if ($requesterUserId !== null) {
            $sql .= ' AND r.requester_user_id = :req_id';
            $params[':req_id'] = $requesterUserId;
        }
        if ($search !== null && trim($search) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search));
            $like = '%' . $escaped . '%';
            $sql .= " AND (r.request_number LIKE :q1 ESCAPE '!' OR r.title LIKE :q2 ESCAPE '!' OR r.application_name LIKE :q3 ESCAPE '!' OR r.vendor_name LIKE :q4 ESCAPE '!')";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
        }
        if ($pendingForUser !== null) {
            $accessService = new AppProcurementAccessService($this->pdo);
            $gateClause = $accessService->buildGateAccessSqlClause($pendingForUser, 'g_pend', 'r', 'pa', onlyActionable: true);
            $sql .= " AND r.status NOT IN ('draft', 'completed', 'rejected', 'cancelled') AND " . $gateClause['sql'];
            $params = array_merge($params, $gateClause['params']);
        } elseif ($accessibleForUser !== null) {
            $accessService = new AppProcurementAccessService($this->pdo);
            $gateClause = $accessService->buildGateAccessSqlClause($accessibleForUser, 'g_acc', 'r', 'acc', onlyActionable: false);
            $sql .= " AND (r.requester_user_id = :acc_req_uid OR (r.status <> 'draft' AND " . $gateClause['sql'] . '))';
            $params[':acc_req_uid'] = $accessibleForUser->userId;
            $params = array_merge($params, $gateClause['params']);
        }

        // Vertrauliche Service-Center-Isolation auch für globale Ansichten (procurement.view.all / procurement.manage)
        $scopeCtx = $confidentialScopeForUser ?? $accessibleForUser;
        if ($scopeCtx !== null && !$scopeCtx->isAdmin && !$scopeCtx->hasServiceCenterViewAll) {
            $accessService = new AppProcurementAccessService($this->pdo);
            $confParts = [
                'r.service_center_id IS NULL',
                'COALESCE(sc.is_confidential, 0) = 0',
                'r.requester_user_id = :conf_req_uid',
            ];
            $params[':conf_req_uid'] = $scopeCtx->userId;

            if ($scopeCtx->serviceCenterIds !== []) {
                $scPlaceholders = [];
                foreach (array_values($scopeCtx->serviceCenterIds) as $idx => $scId) {
                    $pKey = ':conf_sc_' . $idx;
                    $scPlaceholders[] = $pKey;
                    $params[$pKey] = (int) $scId;
                }
                $confParts[] = 'r.service_center_id IN (' . implode(', ', $scPlaceholders) . ')';
            }

            $confGateClause = $accessService->buildGateAccessSqlClause($scopeCtx, 'g_conf', 'r', 'confg', onlyActionable: false);
            $confParts[] = "(r.status <> 'draft' AND " . $confGateClause['sql'] . ')';
            $params = array_merge($params, $confGateClause['params']);

            $sql .= ' AND (' . implode(' OR ', $confParts) . ')';
        }

        $sql .= ' ORDER BY r.updated_at DESC, r.id DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrateRequest($row);
        }
        return $items;
    }

    /**
     * @param array{user_id: int, role_slug: string, service_center_ids?: list<int>, position_ids?: list<int>} $pendingForUser
     */
    public function countPendingForUser(array $pendingForUser): int
    {
        return $this->countPendingWithAccessContext($this->normalizeAccessContext($pendingForUser));
    }

    public function countPendingWithAccessContext(ProcurementAccessContextDto $ctx): int
    {
        $accessService = new AppProcurementAccessService($this->pdo);
        $gateClause = $accessService->buildGateAccessSqlClause($ctx, 'g_cnt', 'r', 'pcnt', onlyActionable: true);

        $sql = "SELECT COUNT(DISTINCT r.id) AS cnt
                FROM app_procurement_requests r
                WHERE r.status NOT IN ('draft', 'completed', 'rejected', 'cancelled')
                  AND " . $gateClause['sql'];

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($gateClause['params']);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @param ProcurementAccessContextDto|array{user_id: int, role_slug: string, service_center_ids?: list<int>, position_ids?: list<int>} $criteria
     */
    private function normalizeAccessContext(ProcurementAccessContextDto|array $criteria): ProcurementAccessContextDto
    {
        if ($criteria instanceof ProcurementAccessContextDto) {
            return $criteria;
        }

        $uId = (int) ($criteria['user_id'] ?? 0);
        $rSlug = strtolower(trim((string) ($criteria['role_slug'] ?? 'requester')));
        $roleSlugs = $rSlug !== '' ? [$rSlug] : [];
        $scIds = array_values(array_map('intval', (array) ($criteria['service_center_ids'] ?? [])));
        $posIds = array_values(array_map('intval', (array) ($criteria['position_ids'] ?? [])));

        return new ProcurementAccessContextDto(
            userId:           $uId,
            roleSlug:         $rSlug !== '' ? $rSlug : 'requester',
            matchedRoleSlugs: $roleSlugs,
            effectiveUserIds: $uId > 0 ? [$uId] : [],
            serviceCenterIds: $scIds,
            positionIds:      $posIds,
            isAdmin:          $rSlug === 'admin',
        );
    }

    public function findById(int $id): ?AppProcurementRequest
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.*,
                    r_parent.request_number AS replaces_request_number,
                    bp.name AS blueprint_name,
                    sc.name AS service_center_name,
                    u_req.first_name AS req_fn, u_req.last_name AS req_ln,
                    u_bo.first_name AS bo_fn, u_bo.last_name AS bo_ln,
                    u_fa.first_name AS fa_fn, u_fa.last_name AS fa_ln,
                    u_to.first_name AS to_fn, u_to.last_name AS to_ln
             FROM app_procurement_requests r
             LEFT JOIN app_procurement_requests r_parent ON r_parent.id = r.replaces_procurement_id
             LEFT JOIN app_procurement_blueprints bp ON bp.id = r.blueprint_id
             LEFT JOIN service_centers sc ON sc.id = r.service_center_id
             LEFT JOIN users u_req ON u_req.id = r.requester_user_id
             LEFT JOIN users u_bo ON u_bo.id = r.business_owner_user_id
             LEFT JOIN users u_fa ON u_fa.id = r.functional_admin_user_id
             LEFT JOIN users u_to ON u_to.id = r.technical_owner_user_id
             WHERE r.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateRequest($row) : null;
    }

    public function findByRequestNumber(string $requestNumber): ?AppProcurementRequest
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.*,
                    r_parent.request_number AS replaces_request_number,
                    bp.name AS blueprint_name,
                    sc.name AS service_center_name,
                    u_req.first_name AS req_fn, u_req.last_name AS req_ln,
                    u_bo.first_name AS bo_fn, u_bo.last_name AS bo_ln,
                    u_fa.first_name AS fa_fn, u_fa.last_name AS fa_ln,
                    u_to.first_name AS to_fn, u_to.last_name AS to_ln
             FROM app_procurement_requests r
             LEFT JOIN app_procurement_requests r_parent ON r_parent.id = r.replaces_procurement_id
             LEFT JOIN app_procurement_blueprints bp ON bp.id = r.blueprint_id
             LEFT JOIN service_centers sc ON sc.id = r.service_center_id
             LEFT JOIN users u_req ON u_req.id = r.requester_user_id
             LEFT JOIN users u_bo ON u_bo.id = r.business_owner_user_id
             LEFT JOIN users u_fa ON u_fa.id = r.functional_admin_user_id
             LEFT JOIN users u_to ON u_to.id = r.technical_owner_user_id
             WHERE r.request_number = :num LIMIT 1'
        );
        $stmt->execute([':num' => $requestNumber]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateRequest($row) : null;
    }

    public function countForDatePrefix(string $datePrefix): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM app_procurement_requests WHERE request_number LIKE :prefix'
        );
        $stmt->execute([':prefix' => $datePrefix . '%']);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @return list<AppProcurementRequest>
     */
    public function findSuccessors(int $sourceProcurementId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.*,
                    r_parent.request_number AS replaces_request_number,
                    bp.name AS blueprint_name,
                    sc.name AS service_center_name,
                    u_req.first_name AS req_fn, u_req.last_name AS req_ln,
                    u_bo.first_name AS bo_fn, u_bo.last_name AS bo_ln,
                    u_fa.first_name AS fa_fn, u_fa.last_name AS fa_ln,
                    u_to.first_name AS to_fn, u_to.last_name AS to_ln
             FROM app_procurement_requests r
             LEFT JOIN app_procurement_requests r_parent ON r_parent.id = r.replaces_procurement_id
             LEFT JOIN app_procurement_blueprints bp ON bp.id = r.blueprint_id
             LEFT JOIN service_centers sc ON sc.id = r.service_center_id
             LEFT JOIN users u_req ON u_req.id = r.requester_user_id
             LEFT JOIN users u_bo ON u_bo.id = r.business_owner_user_id
             LEFT JOIN users u_fa ON u_fa.id = r.functional_admin_user_id
             LEFT JOIN users u_to ON u_to.id = r.technical_owner_user_id
             WHERE r.replaces_procurement_id = :source_id
             ORDER BY r.id DESC'
        );
        $stmt->execute([':source_id' => $sourceProcurementId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->hydrateRequest($row);
        }
        return $items;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function insert(array $data): int
    {
        if (!array_key_exists(':replaces_procurement_id', $data)) {
            $data[':replaces_procurement_id'] = null;
        }
        if (!array_key_exists(':vendor_contact_name', $data)) {
            $data[':vendor_contact_name'] = null;
        }
        if (!array_key_exists(':vendor_contact_email', $data)) {
            $data[':vendor_contact_email'] = null;
        }

        $sql = 'INSERT INTO app_procurement_requests
                (request_number, blueprint_id, title, application_name, vendor_name, vendor_contact_name, vendor_contact_email, target_version, deployment_model, target_ci_type,
                 replaces_procurement_id,
                 status, current_stage_key, requester_user_id, business_owner_user_id, technical_owner_user_id,
                 business_owner_type, business_owner_value, functional_admin_user_id, functional_admin_type, functional_admin_value, technical_owner_type, technical_owner_value,
                 service_center_id, cost_center, estimated_users_count, estimated_one_time_cost, estimated_annual_cost,
                 currency, intake_data_json, blueprint_snapshot_json, completion_recipients_json, sla_profile_id,
                 submitted_at, created_at, updated_at)
             VALUES
                (:request_number, :blueprint_id, :title, :application_name, :vendor_name, :vendor_contact_name, :vendor_contact_email, :target_version, :deployment_model, :target_ci_type,
                 :replaces_procurement_id,
                 :status, :current_stage_key, :requester_user_id, :business_owner_user_id, :technical_owner_user_id,
                 :business_owner_type, :business_owner_value, :functional_admin_user_id, :functional_admin_type, :functional_admin_value, :technical_owner_type, :technical_owner_value,
                 :service_center_id, :cost_center, :estimated_users_count, :estimated_one_time_cost, :estimated_annual_cost,
                 :currency, :intake_data_json, :blueprint_snapshot_json, :completion_recipients_json, :sla_profile_id,
                 :submitted_at, :created_at, :updated_at)';

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($data);
            return (int) $this->pdo->lastInsertId();
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '42S22' || str_contains($e->getMessage(), '1054') || str_contains($e->getMessage(), 'no such column') || str_contains($e->getMessage(), 'completion_recipients_json') || str_contains($e->getMessage(), 'business_owner_type') || str_contains($e->getMessage(), 'target_ci_type') || str_contains($e->getMessage(), 'replaces_procurement_id') || str_contains($e->getMessage(), 'vendor_contact_')) {
                self::$enterpriseSchemaEnsured = false;
                $this->ensureEnterpriseGovernanceSchema();
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($data);
                return (int) $this->pdo->lastInsertId();
            }
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateDraft(int $id, array $data): void
    {
        if (!array_key_exists(':vendor_contact_name', $data)) {
            $data[':vendor_contact_name'] = null;
        }
        if (!array_key_exists(':vendor_contact_email', $data)) {
            $data[':vendor_contact_email'] = null;
        }

        $sql = 'UPDATE app_procurement_requests
                SET title = :title,
                    application_name = :application_name,
                    vendor_name = :vendor_name,
                    vendor_contact_name = :vendor_contact_name,
                    vendor_contact_email = :vendor_contact_email,
                    target_version = :target_version,
                    deployment_model = :deployment_model,
                    target_ci_type = :target_ci_type,
                    business_owner_user_id = :business_owner_user_id,
                    business_owner_type = :business_owner_type,
                    business_owner_value = :business_owner_value,
                    functional_admin_user_id = :functional_admin_user_id,
                    functional_admin_type = :functional_admin_type,
                    functional_admin_value = :functional_admin_value,
                    technical_owner_user_id = :technical_owner_user_id,
                    technical_owner_type = :technical_owner_type,
                    technical_owner_value = :technical_owner_value,
                    service_center_id = :service_center_id,
                    cost_center = :cost_center,
                    estimated_users_count = :estimated_users_count,
                    estimated_one_time_cost = :estimated_one_time_cost,
                    estimated_annual_cost = :estimated_annual_cost,
                    currency = :currency,
                    intake_data_json = :intake_data_json,
                    status = COALESCE(:status, status),
                    submitted_at = COALESCE(:submitted_at, submitted_at),
                    updated_at = :updated_at
                WHERE id = :id';

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(array_merge([':id' => $id], $data));
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '42S22' || str_contains($e->getMessage(), '1054') || str_contains($e->getMessage(), 'no such column') || str_contains($e->getMessage(), 'business_owner_type') || str_contains($e->getMessage(), 'target_ci_type') || str_contains($e->getMessage(), 'vendor_contact_')) {
                self::$enterpriseSchemaEnsured = false;
                $this->ensureEnterpriseGovernanceSchema();
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute(array_merge([':id' => $id], $data));
                return;
            }
            throw $e;
        }
    }

    public function updateVendorContact(int $id, ?string $vendorContactName, ?string $vendorContactEmail, string $updatedAt): void
    {
        $sql = 'UPDATE app_procurement_requests
                SET vendor_contact_name = :vcn,
                    vendor_contact_email = :vce,
                    updated_at = :updated_at
                WHERE id = :id';
        $params = [
            ':id'         => $id,
            ':vcn'        => $vendorContactName !== null && trim($vendorContactName) !== '' ? trim($vendorContactName) : null,
            ':vce'        => $vendorContactEmail !== null && trim($vendorContactEmail) !== '' ? trim($vendorContactEmail) : null,
            ':updated_at' => $updatedAt,
        ];

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '42S22' || str_contains($e->getMessage(), '1054') || str_contains($e->getMessage(), 'no such column') || str_contains($e->getMessage(), 'vendor_contact_')) {
                self::$enterpriseSchemaEnsured = false;
                $this->ensureEnterpriseGovernanceSchema();
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($params);
                return;
            }
            throw $e;
        }
    }

    /**
     * Stellt sicher, dass alle Enterprise-Governance-Spalten und Tabellen (Migration 054)
     * in der Datenbank vorhanden sind (Self-Healing bei unvollständigen Bestandsdatenbanken).
     */
    public function ensureEnterpriseGovernanceSchema(): void
    {
        if (self::$enterpriseSchemaEnsured) {
            return;
        }

        // DDL (`ALTER TABLE` / `CREATE TABLE`) erzwingt in MySQL/MariaDB ein implizites COMMIT
        // und darf niemals innerhalb einer laufenden Transaktion ausgeführt werden.
        try {
            if ($this->pdo->inTransaction()) {
                return;
            }
        } catch (\Throwable) {
            // Bei uninitialisiertem Mock-PDO ignorieren
        }

        try {
            $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        } catch (\Throwable) {
            $driver = 'mysql';
        }

        if ($driver === 'pgsql') {
            $statements = [
                'ALTER TABLE "app_procurement_requests" ADD COLUMN IF NOT EXISTS "business_owner_type" VARCHAR(32) NOT NULL DEFAULT \'role\'',
                'ALTER TABLE "app_procurement_requests" ADD COLUMN IF NOT EXISTS "business_owner_value" VARCHAR(150) NOT NULL DEFAULT \'\'',
                'ALTER TABLE "app_procurement_requests" ADD COLUMN IF NOT EXISTS "functional_admin_user_id" INTEGER NULL',
                'ALTER TABLE "app_procurement_requests" ADD COLUMN IF NOT EXISTS "functional_admin_type" VARCHAR(32) NOT NULL DEFAULT \'role\'',
                'ALTER TABLE "app_procurement_requests" ADD COLUMN IF NOT EXISTS "functional_admin_value" VARCHAR(150) NOT NULL DEFAULT \'\'',
                'ALTER TABLE "app_procurement_requests" ADD COLUMN IF NOT EXISTS "technical_owner_type" VARCHAR(32) NOT NULL DEFAULT \'role\'',
                'ALTER TABLE "app_procurement_requests" ADD COLUMN IF NOT EXISTS "technical_owner_value" VARCHAR(150) NOT NULL DEFAULT \'\'',
                'ALTER TABLE "app_procurement_requests" ADD COLUMN IF NOT EXISTS "target_ci_type" VARCHAR(50) NOT NULL DEFAULT \'software\'',
                'ALTER TABLE "app_procurement_requests" ADD COLUMN IF NOT EXISTS "replaces_procurement_id" INTEGER NULL',
                'ALTER TABLE "app_procurement_requests" ADD COLUMN IF NOT EXISTS "vendor_contact_name" VARCHAR(255) NULL',
                'ALTER TABLE "app_procurement_requests" ADD COLUMN IF NOT EXISTS "vendor_contact_email" VARCHAR(255) NULL',
                'ALTER TABLE "app_procurement_attachments" ADD COLUMN IF NOT EXISTS "procurement_email_id" INTEGER NULL',
                'ALTER TABLE "app_procurement_attachments" ADD COLUMN IF NOT EXISTS "is_internal" SMALLINT NOT NULL DEFAULT 0',
                'ALTER TABLE "app_procurement_emails" ADD COLUMN IF NOT EXISTS "is_internal" SMALLINT NOT NULL DEFAULT 0',
                'ALTER TABLE "app_procurement_requests" ADD COLUMN IF NOT EXISTS "completion_recipients_json" TEXT NULL',
                'ALTER TABLE "app_procurement_requests" ADD COLUMN IF NOT EXISTS "sla_profile_id" INTEGER NULL',
                'ALTER TABLE "app_procurement_requests" ADD COLUMN IF NOT EXISTS "sla_paused_at" TIMESTAMP(3) WITHOUT TIME ZONE NULL',
                'ALTER TABLE "app_procurement_requests" ADD COLUMN IF NOT EXISTS "total_sla_pause_minutes" INTEGER NOT NULL DEFAULT 0',
                'ALTER TABLE "app_procurement_gate_instances" ADD COLUMN IF NOT EXISTS "required_approvals_count" INTEGER NOT NULL DEFAULT 1',
                'ALTER TABLE "app_procurement_gate_instances" ADD COLUMN IF NOT EXISTS "approvals_received_count" INTEGER NOT NULL DEFAULT 0',
                'ALTER TABLE "app_procurement_gate_instances" ADD COLUMN IF NOT EXISTS "sla_target_minutes" INTEGER NULL',
                'ALTER TABLE "app_procurement_gate_instances" ADD COLUMN IF NOT EXISTS "sla_due_at" TIMESTAMP(3) WITHOUT TIME ZONE NULL',
                'ALTER TABLE "app_procurement_gate_instances" ADD COLUMN IF NOT EXISTS "is_adhoc" BOOLEAN NOT NULL DEFAULT FALSE',
                'ALTER TABLE "app_procurement_gate_instances" ADD COLUMN IF NOT EXISTS "reopened_count" INTEGER NOT NULL DEFAULT 0',
                'ALTER TABLE "app_procurement_gate_instances" ADD COLUMN IF NOT EXISTS "reopened_at" TIMESTAMP(3) WITHOUT TIME ZONE NULL',
                'ALTER TABLE "app_procurement_gate_instances" ADD COLUMN IF NOT EXISTS "reopened_by_user_id" INTEGER NULL',
                'CREATE TABLE IF NOT EXISTS "app_procurement_gate_votes" (
                    "id" SERIAL PRIMARY KEY,
                    "procurement_id" INTEGER NOT NULL,
                    "gate_instance_id" INTEGER NOT NULL,
                    "user_id" INTEGER NOT NULL,
                    "on_behalf_of_user_id" INTEGER NULL,
                    "vote_status" VARCHAR(32) NOT NULL,
                    "conditions_text" TEXT NULL,
                    "decision_comment" TEXT NULL,
                    "form_data_json" TEXT NULL,
                    "ai_assisted" BOOLEAN NOT NULL DEFAULT FALSE,
                    "ai_source_attachment_ids_json" TEXT NULL,
                    "created_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP
                )',
                'CREATE TABLE IF NOT EXISTS "app_procurement_clarifications" (
                    "id" SERIAL PRIMARY KEY,
                    "procurement_id" INTEGER NOT NULL,
                    "gate_instance_id" INTEGER NOT NULL,
                    "requested_by_user_id" INTEGER NOT NULL,
                    "target_user_id" INTEGER NULL,
                    "question" TEXT NOT NULL,
                    "due_at" TIMESTAMP(3) WITHOUT TIME ZONE NULL,
                    "status" VARCHAR(32) NOT NULL DEFAULT \'open\',
                    "answer" TEXT NULL,
                    "answered_by_user_id" INTEGER NULL,
                    "answered_at" TIMESTAMP(3) WITHOUT TIME ZONE NULL,
                    "sla_pause_minutes" INTEGER NOT NULL DEFAULT 0,
                    "created_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    "updated_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP
                )',
            ];
        } elseif ($driver === 'sqlsrv') {
            $statements = [
                "IF COL_LENGTH('app_procurement_requests', 'business_owner_type') IS NULL ALTER TABLE app_procurement_requests ADD business_owner_type NVARCHAR(32) NOT NULL DEFAULT 'role'",
                "IF COL_LENGTH('app_procurement_requests', 'business_owner_value') IS NULL ALTER TABLE app_procurement_requests ADD business_owner_value NVARCHAR(150) NOT NULL DEFAULT ''",
                "IF COL_LENGTH('app_procurement_requests', 'functional_admin_user_id') IS NULL ALTER TABLE app_procurement_requests ADD functional_admin_user_id INT NULL",
                "IF COL_LENGTH('app_procurement_requests', 'functional_admin_type') IS NULL ALTER TABLE app_procurement_requests ADD functional_admin_type NVARCHAR(32) NOT NULL DEFAULT 'role'",
                "IF COL_LENGTH('app_procurement_requests', 'functional_admin_value') IS NULL ALTER TABLE app_procurement_requests ADD functional_admin_value NVARCHAR(150) NOT NULL DEFAULT ''",
                "IF COL_LENGTH('app_procurement_requests', 'technical_owner_type') IS NULL ALTER TABLE app_procurement_requests ADD technical_owner_type NVARCHAR(32) NOT NULL DEFAULT 'role'",
                "IF COL_LENGTH('app_procurement_requests', 'technical_owner_value') IS NULL ALTER TABLE app_procurement_requests ADD technical_owner_value NVARCHAR(150) NOT NULL DEFAULT ''",
                "IF COL_LENGTH('app_procurement_requests', 'target_ci_type') IS NULL ALTER TABLE app_procurement_requests ADD target_ci_type NVARCHAR(50) NOT NULL DEFAULT 'software'",
                "IF COL_LENGTH('app_procurement_requests', 'replaces_procurement_id') IS NULL ALTER TABLE app_procurement_requests ADD replaces_procurement_id INT NULL",
                "IF COL_LENGTH('app_procurement_requests', 'vendor_contact_name') IS NULL ALTER TABLE app_procurement_requests ADD vendor_contact_name NVARCHAR(255) NULL",
                "IF COL_LENGTH('app_procurement_requests', 'vendor_contact_email') IS NULL ALTER TABLE app_procurement_requests ADD vendor_contact_email NVARCHAR(255) NULL",
                "IF COL_LENGTH('app_procurement_attachments', 'procurement_email_id') IS NULL ALTER TABLE app_procurement_attachments ADD procurement_email_id INT NULL",
                "IF COL_LENGTH('app_procurement_attachments', 'is_internal') IS NULL ALTER TABLE app_procurement_attachments ADD is_internal BIT NOT NULL DEFAULT 0",
                "IF COL_LENGTH('app_procurement_emails', 'is_internal') IS NULL ALTER TABLE app_procurement_emails ADD is_internal BIT NOT NULL DEFAULT 0",
                "IF COL_LENGTH('app_procurement_requests', 'completion_recipients_json') IS NULL ALTER TABLE app_procurement_requests ADD completion_recipients_json NVARCHAR(MAX) NULL",
                "IF COL_LENGTH('app_procurement_requests', 'sla_profile_id') IS NULL ALTER TABLE app_procurement_requests ADD sla_profile_id INT NULL",
                "IF COL_LENGTH('app_procurement_requests', 'sla_paused_at') IS NULL ALTER TABLE app_procurement_requests ADD sla_paused_at DATETIME2 NULL",
                "IF COL_LENGTH('app_procurement_requests', 'total_sla_pause_minutes') IS NULL ALTER TABLE app_procurement_requests ADD total_sla_pause_minutes INT NOT NULL DEFAULT 0",
                "IF COL_LENGTH('app_procurement_gate_instances', 'required_approvals_count') IS NULL ALTER TABLE app_procurement_gate_instances ADD required_approvals_count INT NOT NULL DEFAULT 1",
                "IF COL_LENGTH('app_procurement_gate_instances', 'approvals_received_count') IS NULL ALTER TABLE app_procurement_gate_instances ADD approvals_received_count INT NOT NULL DEFAULT 0",
                "IF COL_LENGTH('app_procurement_gate_instances', 'sla_target_minutes') IS NULL ALTER TABLE app_procurement_gate_instances ADD sla_target_minutes INT NULL",
                "IF COL_LENGTH('app_procurement_gate_instances', 'sla_due_at') IS NULL ALTER TABLE app_procurement_gate_instances ADD sla_due_at DATETIME2 NULL",
                "IF COL_LENGTH('app_procurement_gate_instances', 'is_adhoc') IS NULL ALTER TABLE app_procurement_gate_instances ADD is_adhoc BIT NOT NULL DEFAULT 0",
                "IF COL_LENGTH('app_procurement_gate_instances', 'reopened_count') IS NULL ALTER TABLE app_procurement_gate_instances ADD reopened_count INT NOT NULL DEFAULT 0",
                "IF COL_LENGTH('app_procurement_gate_instances', 'reopened_at') IS NULL ALTER TABLE app_procurement_gate_instances ADD reopened_at DATETIME2 NULL",
                "IF COL_LENGTH('app_procurement_gate_instances', 'reopened_by_user_id') IS NULL ALTER TABLE app_procurement_gate_instances ADD reopened_by_user_id INT NULL",
            ];
        } else {
            // MySQL / MariaDB / SQLite
            $statements = [
                'ALTER TABLE `app_procurement_requests` ADD COLUMN `business_owner_type` VARCHAR(32) NOT NULL DEFAULT \'role\'',
                'ALTER TABLE `app_procurement_requests` ADD COLUMN `business_owner_value` VARCHAR(150) NOT NULL DEFAULT \'\'',
                'ALTER TABLE `app_procurement_requests` ADD COLUMN `functional_admin_user_id` INT UNSIGNED NULL',
                'ALTER TABLE `app_procurement_requests` ADD COLUMN `functional_admin_type` VARCHAR(32) NOT NULL DEFAULT \'role\'',
                'ALTER TABLE `app_procurement_requests` ADD COLUMN `functional_admin_value` VARCHAR(150) NOT NULL DEFAULT \'\'',
                'ALTER TABLE `app_procurement_requests` ADD COLUMN `technical_owner_type` VARCHAR(32) NOT NULL DEFAULT \'role\'',
                'ALTER TABLE `app_procurement_requests` ADD COLUMN `technical_owner_value` VARCHAR(150) NOT NULL DEFAULT \'\'',
                'ALTER TABLE `app_procurement_requests` ADD COLUMN `target_ci_type` VARCHAR(50) NOT NULL DEFAULT \'software\'',
                'ALTER TABLE `app_procurement_requests` ADD COLUMN `replaces_procurement_id` INT UNSIGNED NULL',
                'ALTER TABLE `app_procurement_requests` ADD COLUMN `vendor_contact_name` VARCHAR(255) NULL',
                'ALTER TABLE `app_procurement_requests` ADD COLUMN `vendor_contact_email` VARCHAR(255) NULL',
                'ALTER TABLE `app_procurement_attachments` ADD COLUMN `procurement_email_id` INT UNSIGNED NULL',
                'ALTER TABLE `app_procurement_attachments` ADD COLUMN `is_internal` TINYINT(1) NOT NULL DEFAULT 0',
                'ALTER TABLE `app_procurement_emails` ADD COLUMN `is_internal` TINYINT(1) NOT NULL DEFAULT 0',
                'ALTER TABLE `app_procurement_requests` ADD COLUMN `completion_recipients_json` TEXT NULL',
                'ALTER TABLE `app_procurement_requests` ADD COLUMN `sla_profile_id` INT UNSIGNED NULL',
                'ALTER TABLE `app_procurement_requests` ADD COLUMN `sla_paused_at` DATETIME(3) NULL',
                'ALTER TABLE `app_procurement_requests` ADD COLUMN `total_sla_pause_minutes` INT UNSIGNED NOT NULL DEFAULT 0',
                'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `required_approvals_count` INT UNSIGNED NOT NULL DEFAULT 1',
                'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `approvals_received_count` INT UNSIGNED NOT NULL DEFAULT 0',
                'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `sla_target_minutes` INT UNSIGNED NULL',
                'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `sla_due_at` DATETIME(3) NULL',
                'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `is_adhoc` TINYINT(1) NOT NULL DEFAULT 0',
                'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `reopened_count` INT UNSIGNED NOT NULL DEFAULT 0',
                'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `reopened_at` DATETIME(3) NULL',
                'ALTER TABLE `app_procurement_gate_instances` ADD COLUMN `reopened_by_user_id` INT UNSIGNED NULL',
                'CREATE TABLE IF NOT EXISTS `app_procurement_gate_votes` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `procurement_id` INT UNSIGNED NOT NULL,
                    `gate_instance_id` INT UNSIGNED NOT NULL,
                    `user_id` INT UNSIGNED NOT NULL,
                    `on_behalf_of_user_id` INT UNSIGNED NULL,
                    `vote_status` VARCHAR(32) NOT NULL,
                    `conditions_text` MEDIUMTEXT NULL,
                    `decision_comment` MEDIUMTEXT NULL,
                    `form_data_json` LONGTEXT NULL,
                    `ai_assisted` TINYINT(1) NOT NULL DEFAULT 0,
                    `ai_source_attachment_ids_json` LONGTEXT NULL,
                    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
                'CREATE TABLE IF NOT EXISTS `app_procurement_clarifications` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `procurement_id` INT UNSIGNED NOT NULL,
                    `gate_instance_id` INT UNSIGNED NOT NULL,
                    `requested_by_user_id` INT UNSIGNED NOT NULL,
                    `target_user_id` INT UNSIGNED NULL,
                    `question` MEDIUMTEXT NOT NULL,
                    `due_at` DATETIME(3) NULL,
                    `status` VARCHAR(32) NOT NULL DEFAULT \'open\',
                    `answer` MEDIUMTEXT NULL,
                    `answered_by_user_id` INT UNSIGNED NULL,
                    `answered_at` DATETIME(3) NULL,
                    `sla_pause_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
                    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
                    `updated_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            ];
        }

        foreach ($statements as $sql) {
            try {
                $this->pdo->exec($sql);
            } catch (\Throwable) {
                // Falls Spalte oder Tabelle bereits existiert, silent ignorieren
            }
        }
        self::$enterpriseSchemaEnsured = true;
    }

    public function updateStatusAndStage(
        int $id,
        ProcurementStatus $status,
        ?string $currentStageKey,
        ?string $compiledConditionsText,
        ?string $completedAt,
        string $updatedAt
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE app_procurement_requests
             SET status = :status,
                 current_stage_key = :stage_key,
                 compiled_conditions_text = :conditions,
                 completed_at = COALESCE(:completed_at, completed_at),
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':id'           => $id,
            ':status'       => $status->value,
            ':stage_key'    => $currentStageKey,
            ':conditions'   => $compiledConditionsText,
            ':completed_at' => $completedAt,
            ':updated_at'   => $updatedAt,
        ]);
    }

    public function markSubmitted(int $id, string $submittedAt, string $updatedAt): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE app_procurement_requests
             SET status = :status,
                 submitted_at = :submitted_at,
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':id'           => $id,
            ':status'       => ProcurementStatus::IN_REVIEW->value,
            ':submitted_at' => $submittedAt,
            ':updated_at'   => $updatedAt,
        ]);
    }

    public function updateTransitionLinks(
        int $id,
        ?int $cmdbCiId,
        ?int $contractId,
        ?int $licenseId,
        ?int $changeTicketId,
        ProcurementStatus $newStatus,
        ?string $completedAt,
        string $updatedAt
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE app_procurement_requests
             SET linked_cmdb_ci_id = COALESCE(:ci_id, linked_cmdb_ci_id),
                 linked_contract_id = COALESCE(:contract_id, linked_contract_id),
                 linked_license_id = COALESCE(:license_id, linked_license_id),
                 linked_change_id = COALESCE(:change_id, linked_change_id),
                 status = :status,
                 completed_at = COALESCE(:completed_at, completed_at),
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':id'           => $id,
            ':ci_id'        => $cmdbCiId,
            ':contract_id'  => $contractId,
            ':license_id'   => $licenseId,
            ':change_id'    => $changeTicketId,
            ':status'       => $newStatus->value,
            ':completed_at' => $completedAt,
            ':updated_at'   => $updatedAt,
        ]);
    }

    public function pauseSla(int $id, string $pausedAt, string $updatedAt): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE app_procurement_requests
             SET sla_paused_at = COALESCE(sla_paused_at, :paused_at),
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([':id' => $id, ':paused_at' => $pausedAt, ':updated_at' => $updatedAt]);
    }

    public function resumeSla(int $id, int $addedMinutes, string $updatedAt): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE app_procurement_requests
             SET sla_paused_at = NULL,
                 total_sla_pause_minutes = total_sla_pause_minutes + :added_minutes,
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([':id' => $id, ':added_minutes' => max(0, $addedMinutes), ':updated_at' => $updatedAt]);
    }

    public function updateCompletionRecipients(int $id, array $recipients, string $updatedAt): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE app_procurement_requests
             SET completion_recipients_json = :json,
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([':id' => $id, ':json' => json_encode(array_values($recipients)), ':updated_at' => $updatedAt]);
    }

    public function updateFinalPdfArchive(int $id, string $storagePath, string $sha256, string $updatedAt): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE app_procurement_requests
             SET final_pdf_storage_path = :path,
                 final_pdf_sha256 = :sha,
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':id'         => $id,
            ':path'       => $storagePath,
            ':sha'        => $sha256,
            ':updated_at' => $updatedAt,
        ]);
    }

    /**
     * Sucht nach ähnlichen Anwendungen in CMDB und laufenden Beschaffungen (Duplikat-Check).
     *
     * @return array{cmdb_matches: list<array<string, mixed>>, procurement_matches: list<array<string, mixed>>}
     */
    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return array{cmdb_matches: list<array<string, mixed>>, procurement_matches: list<array<string, mixed>>}
     */
    public function findSimilarApplications(
        string $query,
        ?array $allowedServiceCenterIds = null,
        bool $includeCmdb = true,
        ?int $viewerUserId = null,
        bool $canViewAllDrafts = true,
    ): array {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($query));
        $q = '%' . $escaped . '%';
        $cmdbMatches = [];
        if ($includeCmdb) {
            try {
                $stmtCi = $this->pdo->prepare(
                    "SELECT id, ci_number, name, type AS ci_type, status
                     FROM configuration_items
                     WHERE name LIKE :q ESCAPE '!'
                     ORDER BY name ASC LIMIT 5"
                );
                $stmtCi->execute([':q' => $q]);
                while ($r = $stmtCi->fetch(PDO::FETCH_ASSOC)) {
                    $cmdbMatches[] = $r;
                }
            } catch (\Throwable) {
                // Ignoriere falls Tabelle im Test nicht existiert
            }
        }

        $procMatches = [];
        $scClause = '';
        if ($allowedServiceCenterIds !== null) {
            $ids = array_values(array_unique(array_filter(array_map('intval', $allowedServiceCenterIds), static fn(int $id): bool => $id > 0)));
            $scClause = $ids === []
                ? ' AND 1 = 0'
                : ' AND (service_center_id IS NULL OR service_center_id IN (' . implode(',', $ids) . '))';
        }
        $draftClause = '';
        $procParams = [':q1' => $q, ':q2' => $q];
        if (!$canViewAllDrafts) {
            if ($viewerUserId !== null && $viewerUserId > 0) {
                $draftClause = " AND (status <> 'draft' OR requester_user_id = :viewer_uid)";
                $procParams[':viewer_uid'] = $viewerUserId;
            } else {
                $draftClause = " AND status <> 'draft'";
            }
        }
        $stmtProc = $this->pdo->prepare(
            "SELECT id, request_number, application_name, vendor_name, status, deployment_model
             FROM app_procurement_requests
             WHERE (application_name LIKE :q1 ESCAPE '!' OR title LIKE :q2 ESCAPE '!')" . $scClause . $draftClause . "
             ORDER BY id DESC LIMIT 5"
        );
        $stmtProc->execute($procParams);
        while ($r = $stmtProc->fetch(PDO::FETCH_ASSOC)) {
            $procMatches[] = $r;
        }

        return [
            'cmdb_matches'        => $cmdbMatches,
            'procurement_matches' => $procMatches,
        ];
    }

    /**
     * @return list<AppProcurementComment>
     */
    public function findCommentsByProcurementId(int $procurementId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.*, u.first_name, u.last_name, g.gate_title
             FROM app_procurement_comments c
             LEFT JOIN users u ON u.id = c.user_id
             LEFT JOIN app_procurement_gate_instances g ON g.id = c.gate_instance_id
             WHERE c.procurement_id = :pid
             ORDER BY c.created_at ASC, c.id ASC'
        );
        $stmt->execute([':pid' => $procurementId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $author = trim(((string) ($row['first_name'] ?? '')) . ' ' . ((string) ($row['last_name'] ?? '')));
            $items[] = new AppProcurementComment(
                id:             (int) $row['id'],
                procurementId:  (int) $row['procurement_id'],
                gateInstanceId: isset($row['gate_instance_id']) ? (int) $row['gate_instance_id'] : null,
                userId:         (int) $row['user_id'],
                commentType:    (string) ($row['comment_type'] ?? 'note'),
                isInternal:     ((int) ($row['is_internal'] ?? 0)) === 1,
                body:           (string) $row['body'],
                createdAt:      new DateTimeImmutable((string) ($row['created_at'] ?? 'now'), $this->utc),
                authorName:     $author !== '' ? $author : null,
                gateTitle:      isset($row['gate_title']) ? (string) $row['gate_title'] : null,
            );
        }
        return $items;
    }

    public function insertComment(
        int $procurementId,
        ?int $gateInstanceId,
        int $userId,
        string $commentType,
        bool $isInternal,
        string $body,
        string $createdAt
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO app_procurement_comments
                (procurement_id, gate_instance_id, user_id, comment_type, is_internal, body, created_at)
             VALUES
                (:pid, :gid, :uid, :type, :internal, :body, :created_at)'
        );
        $stmt->execute([
            ':pid'        => $procurementId,
            ':gid'        => $gateInstanceId,
            ':uid'        => $userId,
            ':type'       => $commentType,
            ':internal'   => $isInternal ? 1 : 0,
            ':body'       => $body,
            ':created_at' => $createdAt,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<AppProcurementAttachment>
     */
    public function findAttachmentsByProcurementId(int $procurementId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.*, u.first_name, u.last_name, g.gate_title
             FROM app_procurement_attachments a
             LEFT JOIN users u ON u.id = a.uploaded_by_user_id
             LEFT JOIN app_procurement_gate_instances g ON g.id = a.gate_instance_id
             WHERE a.procurement_id = :pid
             ORDER BY a.created_at ASC, a.id ASC'
        );
        $stmt->execute([':pid' => $procurementId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrateAttachment($row);
        }
        return $items;
    }

    public function findAttachmentById(int $attachmentId): ?AppProcurementAttachment
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.*, u.first_name, u.last_name, g.gate_title
             FROM app_procurement_attachments a
             LEFT JOIN users u ON u.id = a.uploaded_by_user_id
             LEFT JOIN app_procurement_gate_instances g ON g.id = a.gate_instance_id
             WHERE a.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $attachmentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateAttachment($row) : null;
    }

    public function insertAttachment(
        int $procurementId,
        ?int $gateInstanceId,
        int $uploadedByUserId,
        ProcurementDocumentCategory $category,
        string $originalFilename,
        string $storagePath,
        string $mimeType,
        int $fileSizeBytes,
        string $sha256Hash,
        ?string $extractedText,
        string $extractionStatus,
        string $createdAt,
        ?int $testCaseId = null,
        ?int $procurementEmailId = null
    ): int {
        $sql = 'INSERT INTO app_procurement_attachments
                (procurement_id, gate_instance_id, procurement_email_id, test_case_id, uploaded_by_user_id, document_category, original_filename,
                 storage_path, mime_type, file_size_bytes, sha256_hash, extracted_text, extraction_status, created_at)
             VALUES
                (:pid, :gid, :peid, :tcid, :uid, :cat, :orig, :path, :mime, :size, :sha, :text, :status, :created_at)';
        $params = [
            ':pid'        => $procurementId,
            ':gid'        => $gateInstanceId,
            ':peid'       => $procurementEmailId,
            ':tcid'       => $testCaseId,
            ':uid'        => $uploadedByUserId,
            ':cat'        => $category->value,
            ':orig'       => $originalFilename,
            ':path'       => $storagePath,
            ':mime'       => $mimeType,
            ':size'       => $fileSizeBytes,
            ':sha'        => $sha256Hash,
            ':text'       => $extractedText,
            ':status'     => $extractionStatus,
            ':created_at' => $createdAt,
        ];

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return (int) $this->pdo->lastInsertId();
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '42S22' || str_contains($e->getMessage(), '1054') || str_contains($e->getMessage(), 'no such column') || str_contains($e->getMessage(), 'procurement_email_id')) {
                self::$enterpriseSchemaEnsured = false;
                $this->ensureEnterpriseGovernanceSchema();
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($params);
                return (int) $this->pdo->lastInsertId();
            }
            throw $e;
        }
    }

    public function markAttachmentInternal(int $attachmentId, bool $isInternal = true): void
    {
        try {
            $stmt = $this->pdo->prepare('UPDATE `app_procurement_attachments` SET `is_internal` = :internal WHERE `id` = :id');
            if ($stmt instanceof \PDOStatement) {
                $stmt->execute([':internal' => $isInternal ? 1 : 0, ':id' => $attachmentId]);
            }
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '42S22' || str_contains($e->getMessage(), 'is_internal')) {
                self::$enterpriseSchemaEnsured = false;
                $this->ensureEnterpriseGovernanceSchema();
                $stmt = $this->pdo->prepare('UPDATE `app_procurement_attachments` SET `is_internal` = :internal WHERE `id` = :id');
                if ($stmt instanceof \PDOStatement) {
                    $stmt->execute([':internal' => $isInternal ? 1 : 0, ':id' => $attachmentId]);
                }
                return;
            }
            throw $e;
        }
    }

    private function resolvePositionLabel(string $posVal): string
    {
        $id = (int) $posVal;
        if ($id <= 0) {
            return 'Stelle #' . $posVal;
        }

        if (isset($this->positionLabelCache[$id])) {
            return $this->positionLabelCache[$id];
        }

        try {
            $stmt = $this->pdo->prepare('SELECT name, code, department FROM org_positions WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row) && !empty($row['name'])) {
                $code = trim((string) ($row['code'] ?? ''));
                $dept = trim((string) ($row['department'] ?? ''));
                $suffix = '';
                if ($code !== '') {
                    $suffix = ' (' . $code . ($dept !== '' ? ' – ' . $dept : '') . ')';
                } elseif ($dept !== '') {
                    $suffix = ' (' . $dept . ')';
                }
                $label = 'Stelle: ' . $row['name'] . $suffix;
                $this->positionLabelCache[$id] = $label;
                return $label;
            }
        } catch (\Throwable) {
            // Bei nicht migrierter Tabelle oder DB-Fehler
        }

        $fallback = 'Stelle #' . $posVal;
        $this->positionLabelCache[$id] = $fallback;
        return $fallback;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateRequest(array $row): AppProcurementRequest
    {
        $intakeDecoded     = json_decode((string) ($row['intake_data_json'] ?? '{}'), true);
        $snapshotDecoded   = json_decode((string) ($row['blueprint_snapshot_json'] ?? '{}'), true);
        $recipientsDecoded = json_decode((string) ($row['completion_recipients_json'] ?? '[]'), true);

        $reqName = trim(((string) ($row['req_fn'] ?? '')) . ' ' . ((string) ($row['req_ln'] ?? '')));
        $boName  = trim(((string) ($row['bo_fn'] ?? '')) . ' ' . ((string) ($row['bo_ln'] ?? '')));
        $faName  = trim(((string) ($row['fa_fn'] ?? '')) . ' ' . ((string) ($row['fa_ln'] ?? '')));
        $toName  = trim(((string) ($row['to_fn'] ?? '')) . ' ' . ((string) ($row['to_ln'] ?? '')));

        if ($boName === '' && !empty($row['business_owner_value'])) {
            $boType = (string) ($row['business_owner_type'] ?? 'role');
            $boVal  = (string) $row['business_owner_value'];
            $boName = $boType === 'position' ? $this->resolvePositionLabel($boVal) : ($boType === 'role' ? 'Rolle: ' . $boVal : $boVal);
        }
        if ($faName === '' && !empty($row['functional_admin_value'])) {
            $faType = (string) ($row['functional_admin_type'] ?? 'role');
            $faVal  = (string) $row['functional_admin_value'];
            $faName = $faType === 'position' ? $this->resolvePositionLabel($faVal) : ($faType === 'role' ? 'Rolle: ' . $faVal : $faVal);
        }
        if ($toName === '' && !empty($row['technical_owner_value'])) {
            $toType = (string) ($row['technical_owner_type'] ?? 'role');
            $toVal  = (string) $row['technical_owner_value'];
            $toName = $toType === 'position' ? $this->resolvePositionLabel($toVal) : ($toType === 'role' ? 'Rolle: ' . $toVal : $toVal);
        }

        return new AppProcurementRequest(
            id:                    (int) $row['id'],
            requestNumber:         (string) $row['request_number'],
            blueprintId:           (int) $row['blueprint_id'],
            title:                 (string) $row['title'],
            applicationName:       (string) $row['application_name'],
            vendorName:            (string) $row['vendor_name'],
            targetVersion:         isset($row['target_version']) && $row['target_version'] !== '' ? (string) $row['target_version'] : null,
            deploymentModel:       ApplicationDeploymentModel::tryFrom((string) ($row['deployment_model'] ?? 'saas')) ?? ApplicationDeploymentModel::SAAS,
            status:                ProcurementStatus::tryFrom((string) ($row['status'] ?? 'draft')) ?? ProcurementStatus::DRAFT,
            currentStageKey:       isset($row['current_stage_key']) && $row['current_stage_key'] !== '' ? (string) $row['current_stage_key'] : null,
            requesterUserId:       (int) $row['requester_user_id'],
            businessOwnerUserId:   isset($row['business_owner_user_id']) ? (int) $row['business_owner_user_id'] : null,
            technicalOwnerUserId:  isset($row['technical_owner_user_id']) ? (int) $row['technical_owner_user_id'] : null,
            serviceCenterId:       isset($row['service_center_id']) ? (int) $row['service_center_id'] : null,
            costCenter:            isset($row['cost_center']) && $row['cost_center'] !== '' ? (string) $row['cost_center'] : null,
            estimatedUsersCount:   isset($row['estimated_users_count']) ? (int) $row['estimated_users_count'] : null,
            estimatedOneTimeCost:  isset($row['estimated_one_time_cost']) ? (float) $row['estimated_one_time_cost'] : null,
            estimatedAnnualCost:   isset($row['estimated_annual_cost']) ? (float) $row['estimated_annual_cost'] : null,
            currency:              (string) ($row['currency'] ?? 'EUR'),
            intakeData:            is_array($intakeDecoded) ? $intakeDecoded : [],
            blueprintSnapshot:     is_array($snapshotDecoded) ? $snapshotDecoded : [],
            finalDecisionSummary:  isset($row['final_decision_summary']) ? (string) $row['final_decision_summary'] : null,
            compiledConditionsText: isset($row['compiled_conditions_text']) && $row['compiled_conditions_text'] !== '' ? (string) $row['compiled_conditions_text'] : null,
            linkedCmdbCiId:        isset($row['linked_cmdb_ci_id']) ? (int) $row['linked_cmdb_ci_id'] : null,
            linkedContractId:      isset($row['linked_contract_id']) ? (int) $row['linked_contract_id'] : null,
            linkedLicenseId:       isset($row['linked_license_id']) ? (int) $row['linked_license_id'] : null,
            linkedChangeTicketId:  isset($row['linked_change_id']) ? (int) $row['linked_change_id'] : (isset($row['linked_change_ticket_id']) ? (int) $row['linked_change_ticket_id'] : null),
            finalPdfStoragePath:   isset($row['final_pdf_storage_path']) ? (string) $row['final_pdf_storage_path'] : null,
            finalPdfSha256:        isset($row['final_pdf_sha256']) ? (string) $row['final_pdf_sha256'] : null,
            submittedAt:           !empty($row['submitted_at']) ? new DateTimeImmutable((string) $row['submitted_at'], $this->utc) : null,
            completedAt:           !empty($row['completed_at']) ? new DateTimeImmutable((string) $row['completed_at'], $this->utc) : null,
            createdAt:             new DateTimeImmutable((string) ($row['created_at'] ?? 'now'), $this->utc),
            updatedAt:             new DateTimeImmutable((string) ($row['updated_at'] ?? 'now'), $this->utc),
            completionRecipients:  is_array($recipientsDecoded) ? array_values(array_filter($recipientsDecoded, 'is_string')) : [],
            slaProfileId:          isset($row['sla_profile_id']) ? (int) $row['sla_profile_id'] : null,
            slaPausedAt:           !empty($row['sla_paused_at']) ? new DateTimeImmutable((string) $row['sla_paused_at'], $this->utc) : null,
            totalSlaPauseMinutes:  (int) ($row['total_sla_pause_minutes'] ?? 0),
            slaTargetDays:         isset($row['sla_target_days']) && $row['sla_target_days'] !== null ? (int) $row['sla_target_days'] : null,
            slaDueAt:              !empty($row['sla_due_at']) ? new DateTimeImmutable((string) $row['sla_due_at'], $this->utc) : null,
            totalApplicantWaitMinutes: (int) ($row['total_applicant_wait_minutes'] ?? 0),
            slaEscalationLevel:    (int) ($row['sla_escalation_level'] ?? 0),
            lastSlaEscalatedAt:    !empty($row['last_sla_escalated_at']) ? new DateTimeImmutable((string) $row['last_sla_escalated_at'], $this->utc) : null,
            businessOwnerType:     (string) ($row['business_owner_type'] ?? 'role'),
            businessOwnerValue:    (string) ($row['business_owner_value'] ?? ''),
            functionalAdminUserId: isset($row['functional_admin_user_id']) ? (int) $row['functional_admin_user_id'] : null,
            functionalAdminType:   (string) ($row['functional_admin_type'] ?? 'role'),
            functionalAdminValue:  (string) ($row['functional_admin_value'] ?? ''),
            technicalOwnerType:    (string) ($row['technical_owner_type'] ?? 'role'),
            technicalOwnerValue:   (string) ($row['technical_owner_value'] ?? ''),
            targetCiType:          (string) ($row['target_ci_type'] ?? (((string) ($row['deployment_model'] ?? '')) === 'saas' ? 'cloud_service' : 'software')),
            replacesProcurementId: isset($row['replaces_procurement_id']) ? (int) $row['replaces_procurement_id'] : null,
            blueprintName:         isset($row['blueprint_name']) ? (string) $row['blueprint_name'] : null,
            requesterName:         $reqName !== '' ? $reqName : null,
            businessOwnerName:     $boName !== '' ? $boName : null,
            functionalAdminName:   $faName !== '' ? $faName : null,
            technicalOwnerName:    $toName !== '' ? $toName : null,
            serviceCenterName:     isset($row['service_center_name']) ? (string) $row['service_center_name'] : null,
            replacesRequestNumber: isset($row['replaces_request_number']) && $row['replaces_request_number'] !== '' ? (string) $row['replaces_request_number'] : null,
            vendorContactName:     isset($row['vendor_contact_name']) && $row['vendor_contact_name'] !== '' ? (string) $row['vendor_contact_name'] : null,
            vendorContactEmail:    isset($row['vendor_contact_email']) && $row['vendor_contact_email'] !== '' ? (string) $row['vendor_contact_email'] : null,
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateAttachment(array $row): AppProcurementAttachment
    {
        $uploader = trim(((string) ($row['first_name'] ?? '')) . ' ' . ((string) ($row['last_name'] ?? '')));

        return new AppProcurementAttachment(
            id:               (int) $row['id'],
            procurementId:    (int) $row['procurement_id'],
            gateInstanceId:   isset($row['gate_instance_id']) ? (int) $row['gate_instance_id'] : null,
            uploadedByUserId: (int) $row['uploaded_by_user_id'],
            documentCategory: ProcurementDocumentCategory::tryFrom((string) ($row['document_category'] ?? 'general')) ?? ProcurementDocumentCategory::GENERAL,
            originalFilename: (string) $row['original_filename'],
            storagePath:      (string) $row['storage_path'],
            mimeType:         (string) $row['mime_type'],
            fileSizeBytes:    (int) $row['file_size_bytes'],
            sha256Hash:       (string) $row['sha256_hash'],
            extractedText:    isset($row['extracted_text']) ? (string) $row['extracted_text'] : null,
            extractionStatus: (string) ($row['extraction_status'] ?? 'none'),
            createdAt:        new DateTimeImmutable((string) ($row['created_at'] ?? 'now'), $this->utc),
            uploadedByName:   $uploader !== '' ? $uploader : null,
            gateTitle:          isset($row['gate_title']) ? (string) $row['gate_title'] : null,
            testCaseId:         isset($row['test_case_id']) && $row['test_case_id'] !== null ? (int) $row['test_case_id'] : null,
            procurementEmailId: isset($row['procurement_email_id']) && $row['procurement_email_id'] !== null ? (int) $row['procurement_email_id'] : null,
            isInternal:         ((int) ($row['is_internal'] ?? 0)) === 1,
        );
    }
}

