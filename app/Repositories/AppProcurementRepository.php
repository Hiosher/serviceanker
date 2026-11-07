<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\ApplicationDeploymentModel;
use App\Enums\ProcurementDocumentCategory;
use App\Enums\ProcurementStatus;
use App\Models\AppProcurementAttachment;
use App\Models\AppProcurementComment;
use App\Models\AppProcurementRequest;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class AppProcurementRepository
{
    private DateTimeZone $utc;

    public function __construct(private readonly PDO $pdo)
    {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @return list<AppProcurementRequest>
     */
    public function findAll(?ProcurementStatus $status = null, ?string $search = null, ?int $requesterUserId = null): array
    {
        $sql = "SELECT r.*,
                       bp.name AS blueprint_name,
                       sc.name AS service_center_name,
                       (u_req.first_name || ' ' || u_req.last_name) AS requester_full_concat,
                       u_req.first_name AS req_fn, u_req.last_name AS req_ln,
                       u_bo.first_name AS bo_fn, u_bo.last_name AS bo_ln,
                       u_to.first_name AS to_fn, u_to.last_name AS to_ln
                FROM app_procurement_requests r
                LEFT JOIN app_procurement_blueprints bp ON bp.id = r.blueprint_id
                LEFT JOIN service_centers sc ON sc.id = r.service_center_id
                LEFT JOIN users u_req ON u_req.id = r.requester_user_id
                LEFT JOIN users u_bo ON u_bo.id = r.business_owner_user_id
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
            $sql .= ' AND (r.request_number LIKE :q OR r.title LIKE :q OR r.application_name LIKE :q OR r.vendor_name LIKE :q)';
            $params[':q'] = '%' . trim($search) . '%';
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

    public function findById(int $id): ?AppProcurementRequest
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.*,
                    bp.name AS blueprint_name,
                    sc.name AS service_center_name,
                    u_req.first_name AS req_fn, u_req.last_name AS req_ln,
                    u_bo.first_name AS bo_fn, u_bo.last_name AS bo_ln,
                    u_to.first_name AS to_fn, u_to.last_name AS to_ln
             FROM app_procurement_requests r
             LEFT JOIN app_procurement_blueprints bp ON bp.id = r.blueprint_id
             LEFT JOIN service_centers sc ON sc.id = r.service_center_id
             LEFT JOIN users u_req ON u_req.id = r.requester_user_id
             LEFT JOIN users u_bo ON u_bo.id = r.business_owner_user_id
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
                    bp.name AS blueprint_name,
                    sc.name AS service_center_name,
                    u_req.first_name AS req_fn, u_req.last_name AS req_ln,
                    u_bo.first_name AS bo_fn, u_bo.last_name AS bo_ln,
                    u_to.first_name AS to_fn, u_to.last_name AS to_ln
             FROM app_procurement_requests r
             LEFT JOIN app_procurement_blueprints bp ON bp.id = r.blueprint_id
             LEFT JOIN service_centers sc ON sc.id = r.service_center_id
             LEFT JOIN users u_req ON u_req.id = r.requester_user_id
             LEFT JOIN users u_bo ON u_bo.id = r.business_owner_user_id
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
     * @param array<string, mixed> $data
     */
    public function insert(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO app_procurement_requests
                (request_number, blueprint_id, title, application_name, vendor_name, target_version, deployment_model,
                 status, current_stage_key, requester_user_id, business_owner_user_id, technical_owner_user_id,
                 service_center_id, cost_center, estimated_users_count, estimated_one_time_cost, estimated_annual_cost,
                 currency, intake_data_json, blueprint_snapshot_json, submitted_at, created_at, updated_at)
             VALUES
                (:request_number, :blueprint_id, :title, :application_name, :vendor_name, :target_version, :deployment_model,
                 :status, :current_stage_key, :requester_user_id, :business_owner_user_id, :technical_owner_user_id,
                 :service_center_id, :cost_center, :estimated_users_count, :estimated_one_time_cost, :estimated_annual_cost,
                 :currency, :intake_data_json, :blueprint_snapshot_json, :submitted_at, :created_at, :updated_at)'
        );
        $stmt->execute($data);

        return (int) $this->pdo->lastInsertId();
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
                 linked_change_ticket_id = COALESCE(:change_id, linked_change_ticket_id),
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
    public function findSimilarApplications(string $query): array
    {
        $q = '%' . trim($query) . '%';
        $cmdbMatches = [];
        try {
            $stmtCi = $this->pdo->prepare(
                'SELECT id, ci_number, name, ci_type, status, criticality
                 FROM configuration_items
                 WHERE name LIKE :q
                 ORDER BY name ASC LIMIT 5'
            );
            $stmtCi->execute([':q' => $q]);
            while ($r = $stmtCi->fetch(PDO::FETCH_ASSOC)) {
                $cmdbMatches[] = $r;
            }
        } catch (\Throwable) {
            // Ignoriere falls Tabelle im Test nicht existiert
        }

        $procMatches = [];
        $stmtProc = $this->pdo->prepare(
            'SELECT id, request_number, title, application_name, vendor_name, status, deployment_model
             FROM app_procurement_requests
             WHERE application_name LIKE :q OR title LIKE :q
             ORDER BY id DESC LIMIT 5'
        );
        $stmtProc->execute([':q' => $q]);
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
        string $createdAt
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO app_procurement_attachments
                (procurement_id, gate_instance_id, uploaded_by_user_id, document_category, original_filename,
                 storage_path, mime_type, file_size_bytes, sha256_hash, extracted_text, extraction_status, created_at)
             VALUES
                (:pid, :gid, :uid, :cat, :orig, :path, :mime, :size, :sha, :text, :status, :created_at)'
        );
        $stmt->execute([
            ':pid'        => $procurementId,
            ':gid'        => $gateInstanceId,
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
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateRequest(array $row): AppProcurementRequest
    {
        $intakeDecoded   = json_decode((string) ($row['intake_data_json'] ?? '{}'), true);
        $snapshotDecoded = json_decode((string) ($row['blueprint_snapshot_json'] ?? '{}'), true);

        $reqName = trim(((string) ($row['req_fn'] ?? '')) . ' ' . ((string) ($row['req_ln'] ?? '')));
        $boName  = trim(((string) ($row['bo_fn'] ?? '')) . ' ' . ((string) ($row['bo_ln'] ?? '')));
        $toName  = trim(((string) ($row['to_fn'] ?? '')) . ' ' . ((string) ($row['to_ln'] ?? '')));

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
            linkedChangeTicketId:  isset($row['linked_change_ticket_id']) ? (int) $row['linked_change_ticket_id'] : null,
            finalPdfStoragePath:   isset($row['final_pdf_storage_path']) ? (string) $row['final_pdf_storage_path'] : null,
            finalPdfSha256:        isset($row['final_pdf_sha256']) ? (string) $row['final_pdf_sha256'] : null,
            submittedAt:           !empty($row['submitted_at']) ? new DateTimeImmutable((string) $row['submitted_at'], $this->utc) : null,
            completedAt:           !empty($row['completed_at']) ? new DateTimeImmutable((string) $row['completed_at'], $this->utc) : null,
            createdAt:             new DateTimeImmutable((string) ($row['created_at'] ?? 'now'), $this->utc),
            updatedAt:             new DateTimeImmutable((string) ($row['updated_at'] ?? 'now'), $this->utc),
            blueprintName:         isset($row['blueprint_name']) ? (string) $row['blueprint_name'] : null,
            requesterName:         $reqName !== '' ? $reqName : null,
            businessOwnerName:     $boName !== '' ? $boName : null,
            technicalOwnerName:    $toName !== '' ? $toName : null,
            serviceCenterName:     isset($row['service_center_name']) ? (string) $row['service_center_name'] : null,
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
            gateTitle:        isset($row['gate_title']) ? (string) $row['gate_title'] : null,
        );
    }
}

