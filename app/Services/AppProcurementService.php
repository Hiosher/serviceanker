<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\SystemClock;
use App\DTOs\Procurement\AddProcurementCommentDto;
use App\DTOs\Procurement\CreateProcurementRequestDto;
use App\DTOs\Procurement\ExecuteProcurementTransitionDto;
use App\DTOs\Procurement\SubmitGateDecisionDto;
use App\DTOs\Procurement\UploadProcurementAttachmentDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ProcurementDocumentCategory;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\AppProcurementAttachment;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Repositories\AppProcurementBlueprintRepository;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\AppProcurementRepository;
use App\Repositories\AuditLogRepository;
use PDO;
use Throwable;

class AppProcurementService
{
    private PDO $pdo;
    private AppProcurementRepository $procurementRepository;
    private AppProcurementGateRepository $gateRepository;
    private AppProcurementBlueprintRepository $blueprintRepository;
    private AuditLogRepository $auditLogRepository;
    private ProcurementDocumentExtractorService $extractorService;
    private AppProcurementPdfService $pdfService;
    private ClockInterface $clock;
    private string $storageBaseDir;

    public function __construct(
        ?PDO $pdo = null,
        ?AppProcurementRepository $procurementRepository = null,
        ?AppProcurementGateRepository $gateRepository = null,
        ?AppProcurementBlueprintRepository $blueprintRepository = null,
        ?AuditLogRepository $auditLogRepository = null,
        ?ProcurementDocumentExtractorService $extractorService = null,
        ?AppProcurementPdfService $pdfService = null,
        ?ClockInterface $clock = null,
        ?string $storageBaseDir = null,
    ) {
        $resolvedPdo = $pdo;
        if ($resolvedPdo === null) {
            try {
                $resolvedPdo = Database::getConnection();
            } catch (Throwable) {
                $resolvedPdo = null;
            }
        }
        $this->pdo                   = $resolvedPdo ?? new class extends PDO { public function __construct() {} };
        $this->clock                 = $clock ?? new SystemClock();
        $this->procurementRepository = $procurementRepository ?? new AppProcurementRepository($this->pdo);
        $this->gateRepository        = $gateRepository ?? new AppProcurementGateRepository($this->pdo);
        $this->blueprintRepository   = $blueprintRepository ?? new AppProcurementBlueprintRepository($this->pdo);
        $this->auditLogRepository    = $auditLogRepository ?? new AuditLogRepository($this->pdo);
        $this->extractorService      = $extractorService ?? new ProcurementDocumentExtractorService();
        $this->pdfService            = $pdfService ?? new AppProcurementPdfService($this->clock);
        $this->storageBaseDir        = $storageBaseDir ?? dirname(__DIR__, 2) . '/storage/attachments/procurement';
    }

    /**
     * @return list<AppProcurementRequest>
     */
    public function getAllRequests(?ProcurementStatus $status = null, ?string $search = null, ?int $requesterUserId = null): array
    {
        return $this->procurementRepository->findAll($status, $search, $requesterUserId);
    }

    public function getRequestById(int $id): AppProcurementRequest
    {
        $req = $this->procurementRepository->findById($id);
        if ($req === null) {
            throw new NotFoundException("Beschaffungsakte #{$id} wurde nicht gefunden.");
        }
        return $req;
    }

    /**
     * @return list<AppProcurementGateInstance>
     */
    public function getGatesForRequest(int $procurementId): array
    {
        return $this->gateRepository->findByProcurementId($procurementId);
    }

    /**
     * @return list<\App\Models\AppProcurementComment>
     */
    public function getCommentsForRequest(int $procurementId): array
    {
        return $this->procurementRepository->findCommentsByProcurementId($procurementId);
    }

    /**
     * @return list<AppProcurementAttachment>
     */
    public function getAttachmentsForRequest(int $procurementId): array
    {
        return $this->procurementRepository->findAttachmentsByProcurementId($procurementId);
    }

    public function generateNextRequestNumber(): string
    {
        $datePrefix = 'APP#' . $this->clock->now()->format('Y-m-d') . '-';
        $count = $this->procurementRepository->countForDatePrefix($datePrefix);
        $seq = $count + 1;

        while (true) {
            $candidate = $datePrefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            if ($this->procurementRepository->findByRequestNumber($candidate) === null) {
                return $candidate;
            }
            $seq++;
        }
    }

    /**
     * Legt ein neues Anwendungsbeschaffungsverfahren an, instanziiert alle Phasen & Prüf-Gates
     * aus dem Blueprint und evaluiert bedingte Gate-Regeln sowie DAG-Abhängigkeiten.
     */
    public function createRequest(
        CreateProcurementRequestDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): AppProcurementRequest {
        $title      = trim($dto->title);
        $appName    = trim($dto->applicationName);
        $vendorName = trim($dto->vendorName);

        if ($appName === '' || strlen($appName) < 2) {
            throw new ValidationException('Bitte geben Sie den Namen der zu beschaffenden Anwendung an.', ['application_name' => 'Pflichtfeld']);
        }
        if ($vendorName === '' || strlen($vendorName) < 2) {
            throw new ValidationException('Bitte geben Sie den Hersteller / Anbieter an.', ['vendor_name' => 'Pflichtfeld']);
        }
        if ($title === '') {
            $title = 'Einführung / Beschaffung: ' . $appName . ' (' . $vendorName . ')';
        }

        $blueprint = $this->blueprintRepository->findById($dto->blueprintId);
        if ($blueprint === null) {
            throw new NotFoundException("Gewählter Beschaffungs-Blueprint #{$dto->blueprintId} existiert nicht.");
        }

        $nowStr = $this->clock->now()->format('Y-m-d H:i:s.v');
        $requestNumber = $this->generateNextRequestNumber();

        $snapshot = [
            'blueprint_id'       => $blueprint->id,
            'blueprint_name'     => $blueprint->name,
            'blueprint_slug'     => $blueprint->slug,
            'intake_form_schema' => $blueprint->intakeFormSchema,
            'stages_definition'  => $blueprint->stagesDefinition,
            'pdf_config'         => $blueprint->pdfConfig,
        ];

        $firstStageKey = isset($blueprint->stagesDefinition[0]['stage_key'])
            ? (string) $blueprint->stagesDefinition[0]['stage_key']
            : 'stage_1';

        $initialStatus = $dto->submitImmediately ? ProcurementStatus::IN_REVIEW : ProcurementStatus::DRAFT;

        // Kontext für Bedingungsprüfung (Stammdaten + Intake-Formularfelder)
        $evalContext = array_merge($dto->intakeData, [
            'application_name'        => $appName,
            'vendor_name'             => $vendorName,
            'deployment_model'        => $dto->deploymentModel->value,
            'estimated_users_count'   => $dto->estimatedUsersCount ?? 0,
            'estimated_one_time_cost' => $dto->estimatedOneTimeCost ?? 0.0,
            'estimated_annual_cost'   => $dto->estimatedAnnualCost ?? 0.0,
        ]);

        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $procurementId = $this->procurementRepository->insert([
                ':request_number'          => $requestNumber,
                ':blueprint_id'            => $blueprint->id,
                ':title'                   => $title,
                ':application_name'        => $appName,
                ':vendor_name'             => $vendorName,
                ':target_version'          => $dto->targetVersion,
                ':deployment_model'        => $dto->deploymentModel->value,
                ':status'                  => $initialStatus->value,
                ':current_stage_key'       => $firstStageKey,
                ':requester_user_id'       => $dto->requesterUserId,
                ':business_owner_user_id'  => $dto->businessOwnerUserId,
                ':technical_owner_user_id' => $dto->technicalOwnerUserId,
                ':service_center_id'       => $dto->serviceCenterId ?? $blueprint->defaultServiceCenterId,
                ':cost_center'             => $dto->costCenter,
                ':estimated_users_count'   => $dto->estimatedUsersCount,
                ':estimated_one_time_cost' => $dto->estimatedOneTimeCost,
                ':estimated_annual_cost'   => $dto->estimatedAnnualCost,
                ':currency'                => $dto->currency !== '' ? $dto->currency : 'EUR',
                ':intake_data_json'        => json_encode($dto->intakeData, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ':blueprint_snapshot_json' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ':submitted_at'            => $dto->submitImmediately ? $nowStr : null,
                ':created_at'              => $nowStr,
                ':updated_at'              => $nowStr,
            ]);

            // Instanziiere alle Phasen & Prüf-Gates
            foreach ($blueprint->stagesDefinition as $sIdx => $stageDef) {
                $stageKey   = (string) ($stageDef['stage_key'] ?? ('stage_' . ($sIdx + 1)));
                $stageTitle = (string) ($stageDef['stage_title'] ?? $stageDef['title'] ?? ('Phase ' . ($sIdx + 1)));
                $stageOrder = (int) ($stageDef['stage_order'] ?? ($sIdx + 1));
                $gatesDef   = isset($stageDef['gates']) && is_array($stageDef['gates']) ? $stageDef['gates'] : [];

                foreach ($gatesDef as $gIdx => $gateDef) {
                    $gateKey    = (string) ($gateDef['gate_key'] ?? ('gate_' . ($sIdx + 1) . '_' . ($gIdx + 1)));
                    $gateTitle  = (string) ($gateDef['gate_title'] ?? $gateDef['title'] ?? 'Prüf-Gate');
                    $gateOrder  = (int) ($gateDef['gate_order'] ?? ($gIdx + 1));
                    $deps       = isset($gateDef['depends_on_gate_keys']) && is_array($gateDef['depends_on_gate_keys'])
                        ? array_values(array_map('strval', $gateDef['depends_on_gate_keys']))
                        : [];
                    $condition  = isset($gateDef['condition']) && is_array($gateDef['condition']) ? $gateDef['condition'] : null;
                    $formSchema = isset($gateDef['form_schema']) && is_array($gateDef['form_schema']) ? $gateDef['form_schema'] : [];

                    $conditionMet = $this->evaluateGateCondition($condition, $evalContext);
                    if (!$conditionMet) {
                        $gateStatus = ProcurementGateStatus::SKIPPED_BY_CONDITION;
                    } elseif ($deps === []) {
                        $gateStatus = ProcurementGateStatus::PENDING;
                    } else {
                        $gateStatus = ProcurementGateStatus::LOCKED;
                    }

                    $this->gateRepository->insert([
                        ':procurement_id'               => $procurementId,
                        ':stage_key'                    => $stageKey,
                        ':stage_title'                  => $stageTitle,
                        ':stage_order'                  => $stageOrder,
                        ':gate_key'                     => $gateKey,
                        ':gate_title'                   => $gateTitle,
                        ':gate_order'                   => $gateOrder,
                        ':depends_on_gate_keys_json'    => json_encode($deps, JSON_THROW_ON_ERROR),
                        ':assignee_type'                => (string) ($gateDef['assignee_type'] ?? 'role'),
                        ':assignee_value'               => (string) ($gateDef['assignee_value'] ?? 'agent'),
                        ':status'                       => $gateStatus->value,
                        ':form_schema_json'             => json_encode($formSchema, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        ':form_data_json'               => '{}',
                        ':conditions_text'              => null,
                        ':decision_comment'             => !$conditionMet ? 'Automatisch übersprungen (Bedingung gemäß Antragsdaten nicht einschlägig).' : null,
                        ':ai_assisted'                  => 0,
                        ':ai_source_attachment_ids_json'=> '[]',
                        ':activated_at'                 => $gateStatus === ProcurementGateStatus::PENDING ? $nowStr : null,
                        ':decided_at'                   => $gateStatus === ProcurementGateStatus::SKIPPED_BY_CONDITION ? $nowStr : null,
                        ':created_at'                   => $nowStr,
                        ':updated_at'                   => $nowStr,
                    ]);
                }
            }

            // Falls Vorgänger-Gates durch Bedingung übersprungen wurden, Folge-Gates im DAG direkt freischalten
            $this->reconcileDagAndRequestStatus($procurementId, $nowStr);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->requesterUserId,
                entityType:  'app_procurement_request',
                entityId:    $procurementId,
                action:      'procurement.submitted',
                oldValues:   null,
                newValues:   [
                    'request_number'   => $requestNumber,
                    'application_name' => $appName,
                    'vendor_name'      => $vendorName,
                    'blueprint_id'     => $blueprint->id,
                    'deployment_model' => $dto->deploymentModel->value,
                    'status'           => $initialStatus->value,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx) {
                $this->pdo->commit();
            }

            return $this->getRequestById($procurementId);
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Speichert das Prüfergebnis und die Entscheidung eines Fach-Gates (z. B. ISB, Datenschutz, Architektur, Einkauf),
     * schaltet abhängige Folge-Gates im DAG frei und aktualisiert den Gesamtstatus.
     */
    public function submitGateDecision(
        SubmitGateDecisionDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): AppProcurementRequest {
        $req = $this->getRequestById($dto->procurementId);
        $gate = $this->gateRepository->findById($dto->gateInstanceId);
        if ($gate === null || $gate->procurementId !== $req->id) {
            throw new NotFoundException("Prüf-Gate #{$dto->gateInstanceId} wurde in dieser Beschaffungsakte nicht gefunden.");
        }

        if ($gate->status === ProcurementGateStatus::LOCKED) {
            throw new ValidationException('Dieses Prüf-Gate wartet noch auf den Abschluss vorgeschalteter Gates.');
        }

        // Bei Freigabe (mit oder ohne Auflagen) Pflichtfelder des Gate-Formulars prüfen
        if (in_array($dto->decisionStatus, [ProcurementGateStatus::APPROVED, ProcurementGateStatus::APPROVED_WITH_CONDITIONS], true)) {
            foreach ($gate->formSchema as $fieldDef) {
                $isReq = (bool) ($fieldDef['required'] ?? false);
                $fKey  = (string) ($fieldDef['key'] ?? '');
                $fLbl  = (string) ($fieldDef['label'] ?? $fKey);
                if ($isReq && $fKey !== '') {
                    $val = $dto->formData[$fKey] ?? null;
                    if ($val === null || trim((string) $val) === '') {
                        throw new ValidationException("Bitte füllen Sie das Prüffeld „{$fLbl}“ im Gate „{$gate->gateTitle}“ aus.", [$fKey => 'Pflichtfeld']);
                    }
                }
            }
        }

        if ($dto->decisionStatus === ProcurementGateStatus::APPROVED_WITH_CONDITIONS
            && ($dto->conditionsText === null || trim($dto->conditionsText) === '')
        ) {
            throw new ValidationException('Bei einer „Freigabe unter Auflagen“ müssen die verbindlichen Auflagen im Auflagen-Feld formuliert werden.', ['conditions_text' => 'Auflagen erforderlich']);
        }

        if (in_array($dto->decisionStatus, [ProcurementGateStatus::REJECTED, ProcurementGateStatus::CLARIFICATION_REQUESTED], true)
            && ($dto->decisionComment === null || trim($dto->decisionComment) === '')
        ) {
            throw new ValidationException('Bitte geben Sie bei Ablehnung oder Rückfrage eine Begründung an.', ['decision_comment' => 'Begründung erforderlich']);
        }

        $nowStr = $this->clock->now()->format('Y-m-d H:i:s.v');
        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $oldStatus = $gate->status->value;
            $decidedAt = in_array($dto->decisionStatus, [
                ProcurementGateStatus::APPROVED,
                ProcurementGateStatus::APPROVED_WITH_CONDITIONS,
                ProcurementGateStatus::REJECTED,
            ], true) ? $nowStr : null;

            $this->gateRepository->updateDecision(
                id:                    $gate->id,
                status:                $dto->decisionStatus,
                formData:              $dto->formData,
                conditionsText:        $dto->conditionsText !== null && trim($dto->conditionsText) !== '' ? trim($dto->conditionsText) : null,
                decisionComment:       $dto->decisionComment !== null && trim($dto->decisionComment) !== '' ? trim($dto->decisionComment) : null,
                aiAssisted:            $dto->aiAssisted,
                aiSourceAttachmentIds: $dto->aiSourceAttachmentIds,
                decidedByUserId:       $dto->actorUserId,
                onBehalfOfUserId:      $dto->onBehalfOfUserId,
                decidedAt:             $decidedAt,
                updatedAt:             $nowStr
            );

            // Dokumentiere die Gate-Entscheidung im Verlauf der Beschaffungsakte
            $summaryComment = sprintf(
                'Gate „%s“: Status geändert auf [%s].%s%s',
                $gate->gateTitle,
                $dto->decisionStatus->label(),
                $dto->conditionsText !== null && trim($dto->conditionsText) !== '' ? "\nAuflagen: " . trim($dto->conditionsText) : '',
                $dto->decisionComment !== null && trim($dto->decisionComment) !== '' ? "\nKommentar: " . trim($dto->decisionComment) : ''
            );

            $this->procurementRepository->insertComment(
                procurementId:  $req->id,
                gateInstanceId: $gate->id,
                userId:         $dto->actorUserId,
                commentType:    $dto->decisionStatus === ProcurementGateStatus::CLARIFICATION_REQUESTED ? 'clarification_question' : 'system_event',
                isInternal:     false,
                body:           $summaryComment,
                createdAt:      $nowStr
            );

            // DAG-Folge-Gates und Gesamtstatus aktualisieren
            $this->reconcileDagAndRequestStatus($req->id, $nowStr);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'app_procurement_gate',
                entityId:    $gate->id,
                action:      'procurement.gate.decided',
                oldValues:   ['status' => $oldStatus],
                newValues:   [
                    'procurement_id'          => $req->id,
                    'request_number'          => $req->requestNumber,
                    'gate_key'                => $gate->gateKey,
                    'gate_title'              => $gate->gateTitle,
                    'status'                  => $dto->decisionStatus->value,
                    'has_conditions'          => $dto->conditionsText !== null && trim($dto->conditionsText) !== '',
                    'ai_assisted'             => $dto->aiAssisted,
                    'ai_source_attachment_ids'=> $dto->aiSourceAttachmentIds,
                    'on_behalf_of_user_id'    => $dto->onBehalfOfUserId,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx) {
                $this->pdo->commit();
            }

            return $this->getRequestById($req->id);
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Fügt einen Kommentar oder eine Rückfrage-Antwort zur Beschaffungsakte hinzu.
     */
    public function addComment(
        AddProcurementCommentDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): void {
        $req = $this->getRequestById($dto->procurementId);
        $body = trim($dto->body);
        if ($body === '') {
            throw new ValidationException('Der Kommentartext darf nicht leer sein.', ['body' => 'Pflichtfeld']);
        }

        $nowStr = $this->clock->now()->format('Y-m-d H:i:s.v');
        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $commentId = $this->procurementRepository->insertComment(
                procurementId:  $req->id,
                gateInstanceId: $dto->gateInstanceId,
                userId:         $dto->userId,
                commentType:    $dto->commentType,
                isInternal:     $dto->isInternal,
                body:           $body,
                createdAt:      $nowStr
            );

            // Wenn eine Rückfrage beantwortet wurde, Gates im Status clarification_requested wieder auf pending setzen
            if ($req->status === ProcurementStatus::CLARIFICATION_NEEDED && !$dto->isInternal) {
                $gates = $this->gateRepository->findByProcurementId($req->id);
                foreach ($gates as $g) {
                    if ($g->status === ProcurementGateStatus::CLARIFICATION_REQUESTED) {
                        $this->gateRepository->updateStatus($g->id, ProcurementGateStatus::PENDING, $nowStr, $nowStr);
                    }
                }
                $this->reconcileDagAndRequestStatus($req->id, $nowStr);
            }

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType:  'app_procurement_request',
                entityId:    $req->id,
                action:      'procurement.comment.added',
                oldValues:   null,
                newValues:   [
                    'comment_id'   => $commentId,
                    'comment_type' => $dto->commentType,
                    'is_internal'  => $dto->isInternal,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Speichert eine hochgeladene Herstellerunterlage (z. B. Produktblatt, Angebot, TOMs, AVV, Zertifikat),
     * berechnet den SHA-256-Hash und extrahiert lokal den Text für die KI- und Gate-Prüfung.
     */
    public function uploadAttachment(
        UploadProcurementAttachmentDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): AppProcurementAttachment {
        $req = $this->getRequestById($dto->procurementId);
        if (!is_file($dto->tmpFilePath)) {
            throw new ValidationException('Hochgeladene Datei konnte nicht gelesen werden.');
        }

        if (!is_dir($this->storageBaseDir)) {
            @mkdir($this->storageBaseDir, 0775, true);
        }

        $safeExt = preg_replace('/[^a-z0-9]/', '', strtolower(pathinfo($dto->originalFilename, PATHINFO_EXTENSION))) ?: 'bin';
        $storedFilename = sprintf('proc_%d_%s.%s', $req->id, bin2hex(random_bytes(8)), $safeExt);
        $targetPath = $this->storageBaseDir . '/' . $storedFilename;

        if (!@copy($dto->tmpFilePath, $targetPath)) {
            throw new \RuntimeException('Datei konnte nicht im Attachment-Storage gespeichert werden.');
        }

        $sha256 = (string) hash_file('sha256', $targetPath);
        $extracted = $this->extractorService->extractFromFile($targetPath, $dto->mimeType, $dto->originalFilename);
        $nowStr = $this->clock->now()->format('Y-m-d H:i:s.v');

        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $attId = $this->procurementRepository->insertAttachment(
                procurementId:    $req->id,
                gateInstanceId:   $dto->gateInstanceId,
                uploadedByUserId: $dto->uploadedByUserId,
                category:         $dto->documentCategory,
                originalFilename: $dto->originalFilename,
                storagePath:      $targetPath,
                mimeType:         $dto->mimeType,
                fileSizeBytes:    $dto->fileSizeBytes,
                sha256Hash:       $sha256,
                extractedText:    $extracted['text'] !== '' ? $extracted['text'] : null,
                extractionStatus: $extracted['status'],
                createdAt:        $nowStr
            );

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->uploadedByUserId,
                entityType:  'app_procurement_attachment',
                entityId:    $attId,
                action:      'procurement.attachment.uploaded',
                oldValues:   null,
                newValues:   [
                    'procurement_id'    => $req->id,
                    'original_filename' => $dto->originalFilename,
                    'document_category' => $dto->documentCategory->value,
                    'sha256_hash'       => $sha256,
                    'extraction_status' => $extracted['status'],
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx) {
                $this->pdo->commit();
            }

            $att = $this->procurementRepository->findAttachmentById($attId);
            if ($att === null) {
                throw new \RuntimeException('Anhang konnte nach dem Speichern nicht geladen werden.');
            }
            return $att;
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Führt die 1-Klick Go-Live Transition aus:
     * Erzeugt optional das CMDB-CI, den SAM-Vertrag, den SAM-Lizenzpool, einen Rollout-Change (CHG#)
     * und archiviert das finale PDF-Dossier.
     */
    public function executeTransition(
        ExecuteProcurementTransitionDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): AppProcurementRequest {
        $req = $this->getRequestById($dto->procurementId);
        if (!$req->status->allowsTransition()) {
            throw new ValidationException('Die Go-Live-Transition ist erst möglich, wenn alle erforderlichen Prüf-Gates freigegeben wurden.');
        }

        $now = $this->clock->now();
        $nowStr = $now->format('Y-m-d H:i:s.v');
        $dateStr = $now->format('Y-m-d');

        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $cmdbCiId       = $req->linkedCmdbCiId;
            $contractId     = $req->linkedContractId;
            $licenseId      = $req->linkedLicenseId;
            $changeTicketId = $req->linkedChangeTicketId;

            // 1. CMDB Configuration Item (Typ: software / cloud_service) anlegen
            if ($dto->createCmdbCi && $cmdbCiId === null) {
                $ciNumber = 'CI-APP-' . $now->format('Ymd') . '-' . str_pad((string) $req->id, 4, '0', STR_PAD_LEFT);
                $criticality = in_array($dto->cmdbCriticality, ['low', 'medium', 'high', 'critical'], true) ? $dto->cmdbCriticality : 'medium';
                $attributes = json_encode([
                    'vendor'                => $req->vendorName,
                    'version'               => $req->targetVersion ?? '1.0',
                    'criticality'           => $criticality,
                    'deployment_model'      => $req->deploymentModel->value,
                    'procurement_reference' => $req->requestNumber,
                    'conditions'            => $req->compiledConditionsText,
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

                $ciType = $req->deploymentModel->value === 'saas' ? 'cloud_service' : 'software';

                $stmtCi = $this->pdo->prepare(
                    'INSERT INTO configuration_items
                        (ci_number, name, type, status, owner_id, attributes, created_at, updated_at)
                     VALUES
                        (:ci_num, :name, :type, :status, :owner, :attrs, :created, :updated)'
                );
                $stmtCi->execute([
                    ':ci_num'  => $ciNumber,
                    ':name'    => $req->applicationName . ($req->targetVersion ? ' ' . $req->targetVersion : ''),
                    ':type'    => $ciType,
                    ':status'  => 'operational',
                    ':owner'   => $req->businessOwnerUserId ?? $req->requesterUserId,
                    ':attrs'   => $attributes,
                    ':created' => $nowStr,
                    ':updated' => $nowStr,
                ]);
                $cmdbCiId = (int) $this->pdo->lastInsertId();
            }

            // 2. SAM-Vertrag (contracts) anlegen
            if ($dto->createSamContract && $contractId === null) {
                $contractNumber = 'CTR-' . $now->format('Y') . '-APP' . str_pad((string) $req->id, 4, '0', STR_PAD_LEFT);
                $contractType = $req->deploymentModel->value === 'saas' ? 'saas' : 'maintenance';
                $stmtCtr = $this->pdo->prepare(
                    'INSERT INTO contracts
                        (contract_number, title, contract_type, vendor_name, cost_center, cost_amount, cost_interval,
                         start_date, end_date, cancellation_period_days, auto_renewal_months, status, responsible_user_id, notes, created_at, updated_at)
                     VALUES
                        (:cnum, :title, :ctype, :vendor, :cc, :amount, :interval, :sdate, :edate, :cdays, :rmonths, :status, :resp, :notes, :created, :updated)'
                );
                $stmtCtr->execute([
                    ':cnum'     => $contractNumber,
                    ':title'    => $req->applicationName . ' (' . $req->vendorName . ')',
                    ':ctype'    => $contractType,
                    ':vendor'   => $req->vendorName,
                    ':cc'       => $req->costCenter,
                    ':amount'   => $req->estimatedAnnualCost ?? $req->estimatedOneTimeCost ?? 0.0,
                    ':interval' => 'yearly',
                    ':sdate'    => $dateStr,
                    ':edate'    => $now->modify('+1 year')->format('Y-m-d'),
                    ':cdays'    => max(0, $dto->contractCancellationDays),
                    ':rmonths'  => max(0, $dto->contractRenewalMonths),
                    ':status'   => 'active',
                    ':resp'     => $req->businessOwnerUserId ?? $req->requesterUserId,
                    ':notes'    => 'Automatisch überführt aus Anwendungsbeschaffung ' . $req->requestNumber . ($req->compiledConditionsText ? "\nAuflagen:\n" . $req->compiledConditionsText : ''),
                    ':created'  => $nowStr,
                    ':updated'  => $nowStr,
                ]);
                $contractId = (int) $this->pdo->lastInsertId();

                if ($cmdbCiId !== null && $contractId > 0) {
                    try {
                        $stmtLinkCtr = $this->pdo->prepare(
                            'INSERT INTO contract_asset_links (contract_id, ci_item_id, created_at) VALUES (:cid, :ciid, :created)'
                        );
                        $stmtLinkCtr->execute([
                            ':cid'     => $contractId,
                            ':ciid'    => $cmdbCiId,
                            ':created' => $nowStr,
                        ]);
                    } catch (Throwable) {
                        // Optionaler Link
                    }
                }
            }

            // 3. SAM-Lizenzpool (software_licenses) anlegen
            if ($dto->createSamLicensePool && $licenseId === null) {
                $stmtLic = $this->pdo->prepare(
                    'INSERT INTO software_licenses
                        (name, publisher, license_model, total_quantity, contract_id, expiry_date, created_at, updated_at)
                     VALUES
                        (:name, :publisher, :model, :qty, :cid, :exp, :created, :updated)'
                );
                $seats = max(1, $req->estimatedUsersCount ?? 10);
                $licenseModel = in_array($dto->licenseMetric, ['named_user', 'device', 'per_core', 'site_enterprise'], true)
                    ? $dto->licenseMetric
                    : 'named_user';
                $stmtLic->execute([
                    ':name'      => $req->applicationName . ($req->targetVersion ? ' ' . $req->targetVersion : ''),
                    ':publisher' => $req->vendorName,
                    ':model'     => $licenseModel,
                    ':qty'       => $seats,
                    ':cid'       => $contractId,
                    ':exp'       => $now->modify('+1 year')->format('Y-m-d'),
                    ':created'   => $nowStr,
                    ':updated'   => $nowStr,
                ]);
                $licenseId = (int) $this->pdo->lastInsertId();
            }

            // 4. Technischen Rollout-Change (CHG#) in tickets anlegen
            if ($dto->createRolloutChange && $changeTicketId === null) {
                $chgNum = 'CHG#' . $dateStr . '-' . str_pad((string) (900 + $req->id), 4, '0', STR_PAD_LEFT);
                $stmtChg = $this->pdo->prepare(
                    'INSERT INTO tickets
                        (ticket_number, type, status, title, description, category, impact, urgency, priority,
                         requester_id, assigned_agent_id, service_center_id, created_at, updated_at)
                     VALUES
                        (:tnum, :type, :status, :title, :desc, :cat, :imp, :urg, :prio, :req_uid, :agent_uid, :sc_id, :created, :updated)'
                );
                $chgDesc = "Technische Bereitstellung und Produktivsetzung aus freigegebener Anwendungsbeschaffung {$req->requestNumber}:\n"
                    . "- Anwendung: {$req->applicationName} ({$req->vendorName})\n"
                    . "- Betriebsmodell: {$req->deploymentModel->label()}\n"
                    . ($req->compiledConditionsText ? "\nEinzuhaltende Betriebsauflagen:\n" . $req->compiledConditionsText : '')
                    . ($dto->transitionNotes ? "\nTransition-Hinweise:\n" . $dto->transitionNotes : '');

                $stmtChg->execute([
                    ':tnum'      => $chgNum,
                    ':type'      => 'change',
                    ':status'    => 'new',
                    ':title'     => 'Rollout & Inbetriebnahme: ' . $req->applicationName . ' (' . $req->requestNumber . ')',
                    ':desc'      => $chgDesc,
                    ':cat'       => 'Application Onboarding',
                    ':imp'       => 'medium',
                    ':urg'       => 'medium',
                    ':prio'      => 'p3_medium',
                    ':req_uid'   => $req->requesterUserId,
                    ':agent_uid' => $req->technicalOwnerUserId ?? $dto->actorUserId,
                    ':sc_id'     => $req->serviceCenterId ?? 1,
                    ':created'   => $nowStr,
                    ':updated'   => $nowStr,
                ]);
                $changeTicketId = (int) $this->pdo->lastInsertId();

                if ($changeTicketId > 0) {
                    if ($cmdbCiId !== null && $cmdbCiId > 0) {
                        try {
                            $stmtTal = $this->pdo->prepare(
                                'INSERT INTO ticket_asset_links (ticket_id, ci_id, impact_type, created_at) VALUES (:tid, :ciid, :impact, :created)'
                            );
                            $stmtTal->execute([
                                ':tid'     => $changeTicketId,
                                ':ciid'    => $cmdbCiId,
                                ':impact'  => 'affected',
                                ':created' => $nowStr,
                            ]);
                        } catch (Throwable) {
                            // Optionaler Link
                        }
                    }

                    try {
                        $stmtChgDet = $this->pdo->prepare(
                            'INSERT INTO change_request_details
                                (ticket_id, change_category, target_type, risk_level, change_phase,
                                 planned_start_at, planned_end_at, implementation_plan, rollback_plan, test_plan, created_at, updated_at)
                             VALUES
                                (:tid, :cat, :ttype, :risk, :phase, :pstart, :pend, :impl, :rb, :test, :created, :updated)'
                        );
                        $stmtChgDet->execute([
                            ':tid'     => $changeTicketId,
                            ':cat'     => 'release',
                            ':ttype'   => 'cmdb_ci',
                            ':risk'    => 'medium',
                            ':phase'   => 'scheduled',
                            ':pstart'  => $now->modify('+1 day')->format('Y-m-d H:i:s'),
                            ':pend'    => $now->modify('+2 days')->format('Y-m-d H:i:s'),
                            ':impl'    => $chgDesc,
                            ':rb'      => 'Deaktivierung des Zugangs / Rücknahme der Bereitstellung vor Produktivfreigabe.',
                            ':test'    => 'Prüfung aller freigegebenen Betriebsauflagen aus Beschaffungsakte ' . $req->requestNumber . '.',
                            ':created' => $nowStr,
                            ':updated' => $nowStr,
                        ]);
                    } catch (Throwable) {
                        // Optional falls Change-Modul-Detailtabelle abweicht
                    }
                }
            }

            $this->procurementRepository->updateTransitionLinks(
                id:             $req->id,
                cmdbCiId:       $cmdbCiId,
                contractId:     $contractId,
                licenseId:      $licenseId,
                changeTicketId: $changeTicketId,
                newStatus:      ProcurementStatus::COMPLETED,
                completedAt:    $nowStr,
                updatedAt:      $nowStr
            );

            // 5. Finales PDF-Dossier erzeugen & revisionssicher im Storage archivieren
            $updatedReq = $this->getRequestById($req->id);
            $gates      = $this->gateRepository->findByProcurementId($req->id);
            $atts       = $this->procurementRepository->findAttachmentsByProcurementId($req->id);
            $pdfBytes   = $this->pdfService->generateDossierPdf($updatedReq, $gates, $atts);
            $pdfSha256  = hash('sha256', $pdfBytes);

            if (!is_dir($this->storageBaseDir)) {
                @mkdir($this->storageBaseDir, 0775, true);
            }
            $dossierFilename = sprintf('Dossier_%s.pdf', preg_replace('/[^A-Za-z0-9\-_]/', '_', $req->requestNumber));
            $dossierPath     = $this->storageBaseDir . '/' . $dossierFilename;
            @file_put_contents($dossierPath, $pdfBytes);

            $this->procurementRepository->updateFinalPdfArchive($req->id, $dossierPath, $pdfSha256, $nowStr);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'app_procurement_request',
                entityId:    $req->id,
                action:      'procurement.transition.executed',
                oldValues:   ['status' => $req->status->value],
                newValues:   [
                    'status'                  => ProcurementStatus::COMPLETED->value,
                    'linked_cmdb_ci_id'       => $cmdbCiId,
                    'linked_contract_id'      => $contractId,
                    'linked_license_id'       => $licenseId,
                    'linked_change_ticket_id' => $changeTicketId,
                    'final_pdf_sha256'        => $pdfSha256,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx) {
                $this->pdo->commit();
            }

            return $this->getRequestById($req->id);
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Evaluiert eine bedingte Gate-Regel gegen die Antrags- und Formulardaten.
     *
     * @param array<string, mixed>|null $condition
     * @param array<string, mixed> $context
     */
    public function evaluateGateCondition(?array $condition, array $context): bool
    {
        if ($condition === null || $condition === []) {
            return true;
        }
        $field = trim((string) ($condition['field'] ?? ''));
        if ($field === '') {
            return true;
        }
        if (str_starts_with($field, 'intake.')) {
            $field = substr($field, 7);
        }
        $operator = (string) ($condition['operator'] ?? 'equals');
        $expected = $condition['value'] ?? null;
        $actual   = $context[$field] ?? null;

        return match ($operator) {
            'equals', 'eq'         => (string) $actual === (string) $expected,
            'not_equals', 'neq'    => (string) $actual !== (string) $expected,
            'greater_than', 'gte'  => is_numeric($actual) && is_numeric($expected) && (float) $actual >= (float) $expected,
            'is_not_empty'         => $actual !== null && trim((string) $actual) !== '',
            default                => true,
        };
    }

    /**
     * Prüft den Gate-DAG: Schaltet gesperrte Gates frei, sobald alle Vorgänger erfüllt sind,
     * konsolidiert Betriebsauflagen und bestimmt den Gesamtstatus des Beschaffungsverfahrens.
     */
    private function reconcileDagAndRequestStatus(int $procurementId, string $nowStr): void
    {
        // Mehrere Durchläufe, falls kaskadierende Gates freigeschaltet werden
        for ($pass = 0; $pass < 5; $pass++) {
            $gates = $this->gateRepository->findByProcurementId($procurementId);
            $byKey = [];
            foreach ($gates as $g) {
                $byKey[$g->gateKey] = $g;
            }

            $changed = false;
            foreach ($gates as $g) {
                if ($g->status !== ProcurementGateStatus::LOCKED) {
                    continue;
                }
                $allDepsSatisfied = true;
                foreach ($g->dependsOnGateKeys as $depKey) {
                    if (!isset($byKey[$depKey]) || !$byKey[$depKey]->status->isSatisfied()) {
                        $allDepsSatisfied = false;
                        break;
                    }
                }
                if ($allDepsSatisfied) {
                    $this->gateRepository->updateStatus($g->id, ProcurementGateStatus::PENDING, $nowStr, $nowStr);
                    $changed = true;
                }
            }
            if (!$changed) {
                break;
            }
        }

        $gates = $this->gateRepository->findByProcurementId($procurementId);
        $hasRejected      = false;
        $hasClarification = false;
        $allSatisfied     = true;
        $hasConditions    = false;
        $activeStageKey   = null;
        $compiledConditions = [];

        foreach ($gates as $g) {
            if ($g->conditionsText !== null && trim($g->conditionsText) !== '') {
                $compiledConditions[] = '[' . $g->gateTitle . '] ' . trim($g->conditionsText);
                $hasConditions = true;
            }
            if ($g->status === ProcurementGateStatus::APPROVED_WITH_CONDITIONS) {
                $hasConditions = true;
            }
            if ($g->status === ProcurementGateStatus::REJECTED) {
                $hasRejected = true;
            }
            if ($g->status === ProcurementGateStatus::CLARIFICATION_REQUESTED) {
                $hasClarification = true;
            }
            if (!$g->status->isSatisfied()) {
                $allSatisfied = false;
                if ($activeStageKey === null && in_array($g->status, [ProcurementGateStatus::PENDING, ProcurementGateStatus::IN_PROGRESS, ProcurementGateStatus::CLARIFICATION_REQUESTED], true)) {
                    $activeStageKey = $g->stageKey;
                }
            }
        }

        if ($hasRejected) {
            $newStatus = ProcurementStatus::REJECTED;
            $completedAt = $nowStr;
        } elseif ($hasClarification) {
            $newStatus = ProcurementStatus::CLARIFICATION_NEEDED;
            $completedAt = null;
        } elseif ($allSatisfied && $gates !== []) {
            $newStatus = $hasConditions ? ProcurementStatus::APPROVED_WITH_CONDITIONS : ProcurementStatus::APPROVED;
            $completedAt = null;
        } else {
            $newStatus = ProcurementStatus::IN_REVIEW;
            $completedAt = null;
        }

        $compiledText = $compiledConditions !== [] ? implode("\n\n", $compiledConditions) : null;

        $this->procurementRepository->updateStatusAndStage(
            id:                     $procurementId,
            status:                 $newStatus,
            currentStageKey:        $activeStageKey,
            compiledConditionsText: $compiledText,
            completedAt:            $completedAt,
            updatedAt:              $nowStr
        );
    }
}
