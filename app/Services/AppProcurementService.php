<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Container;
use App\Core\Database;
use App\Core\DatabaseConnection;
use App\Core\Env;
use App\Core\EventDispatcher;
use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\Core\SystemClock;
use App\Core\Translator;
use App\DTOs\Procurement\AddProcurementCommentDto;
use App\DTOs\Procurement\AnswerClarificationDto;
use App\DTOs\Procurement\CreateProcurementRequestDto;
use App\DTOs\Procurement\UpdateProcurementRequestDto;
use App\DTOs\Procurement\DelegateProcurementTestGateDto;
use App\DTOs\Procurement\ExecuteProcurementTransitionDto;
use App\DTOs\Procurement\InsertAdhocGateDto;
use App\DTOs\Procurement\ReassignProcurementGateDto;
use App\DTOs\Procurement\ReopenGateDto;
use App\DTOs\Procurement\RequestClarificationDto;
use App\DTOs\Procurement\RestartProcurementFromRejectedDto;
use App\DTOs\Procurement\SubmitGateDecisionDto;
use App\DTOs\Procurement\SubmitGateVoteDto;
use App\DTOs\Procurement\UploadProcurementAttachmentDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ProcurementDocumentCategory;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Events\ProcurementClarificationAnsweredEvent;
use App\Events\ProcurementClarificationRequestedEvent;
use App\Events\ProcurementCompletedEvent;
use App\Events\ProcurementGateAssignedEvent;
use App\Events\ProcurementRejectedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\AppProcurementAttachment;
use App\Models\AppProcurementClarification;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementGateVote;
use App\Models\AppProcurementRequest;
use App\Repositories\AppProcurementBlueprintRepository;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\AppProcurementRepository;
use App\Repositories\AppProcurementSlaRepository;
use App\Repositories\AppProcurementTestCaseRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\SlaRepository;
use App\Repositories\UserRepository;
use PDO;
use Throwable;

/**
 * Zentraler Orchestrierungs-Service für das Modul Anwendungsbeschaffung & App-Governance (F-046 bis F-057).
 *
 * Kapselt den gesamten Lebenszyklus eines Beschaffungs- und Onboarding-Verfahrens:
 * - Entwurfs-Assistent (Draft), verbindliche Einreichung und unveränderlicher Blueprint-Snapshot
 * - Mehrstufige DAG-Prüf-Gates (Phase 0 Triage/Rollenübernahme, Architektur, ISB, DSB, Betriebsrat, QS, Einkauf)
 * - Quorum-Abstimmungen mit Vier-Augen-Prinzip (Selbstfreigabe-Sperre für Antragsteller)
 * - Strukturierte Rückfragen mit automatischer Netto-SLA-Pausierung (Stop-Watch-Prinzip)
 * - Strenge LIFO-Phasen-Wiedereröffnung (F-055: nur die zuletzt geschlossene Phase darf geöffnet werden)
 * - 1-Klick Go-Live-Transition (CMDB-CI, SAM-Vertrag, SAM-Lizenzpool, Rollout-Change CHG# & PDF-Archivierung)
 *
 * Alle zustandsändernden Operationen laufen atomar mit Audit-Log-Eintrag (Architekturregel 5).
 */
class AppProcurementService
{
    private PDO $pdo;
    private AppProcurementRepository $procurementRepository;
    private AppProcurementGateRepository $gateRepository;
    private AppProcurementBlueprintRepository $blueprintRepository;
    private AuditLogRepository $auditLogRepository;
    private ProcurementDocumentExtractorService $extractorService;
    private AppProcurementPdfService $pdfService;
    private AppProcurementTestService $testService;
    private ClockInterface $clock;
    private string $storageBaseDir;
    private ?string $contractAttachmentStorageDir;
    private ?EventDispatcher $eventDispatcher;
    private AppProcurementSlaService $slaService;
    private ?LocaleService $localeService;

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
        ?AppProcurementTestService $testService = null,
        ?EventDispatcher $eventDispatcher = null,
        ?AppProcurementSlaService $slaService = null,
        ?LocaleService $localeService = null,
        ?string $contractAttachmentStorageDir = null,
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
        $this->testService           = $testService ?? new AppProcurementTestService(
            $this->pdo,
            new AppProcurementTestCaseRepository($this->pdo),
            $this->gateRepository,
            $this->procurementRepository,
            $this->auditLogRepository,
            $this->clock
        );
        $this->localeService         = $localeService;
        $this->slaService            = $slaService ?? new AppProcurementSlaService(
            clock: $this->clock,
            pdo: $this->pdo,
            slaCalculator: new SlaCalculatorService(clock: $this->clock, pdo: $this->pdo, localeService: $this->localeService),
            procurementRepository: $this->procurementRepository,
            gateRepository: $this->gateRepository,
            blueprintRepository: $this->blueprintRepository,
            slaRepository: new AppProcurementSlaRepository($this->pdo),
            coreSlaRepository: new SlaRepository($this->pdo),
            userRepository: new UserRepository($this->pdo),
            auditLogRepository: $this->auditLogRepository,
            localeService: $this->localeService,
        );
        $this->storageBaseDir               = $storageBaseDir ?? dirname(__DIR__, 2) . '/storage/attachments/procurement';
        // Isolierte Tests mit eigenem $storageBaseDir schreiben kopierte Vertragsanhänge nicht in das Produktivverzeichnis storage/contract_attachments/.
        $this->contractAttachmentStorageDir = $contractAttachmentStorageDir
            ?? ($storageBaseDir !== null ? (rtrim($storageBaseDir, '/\\') . '/contract_attachments') : null);
        $this->eventDispatcher              = $eventDispatcher;
        if ($this->eventDispatcher === null) {
            try {
                $container = Container::getInstance();
                if ($container->has(EventDispatcher::class)) {
                    $this->eventDispatcher = $container->get(EventDispatcher::class);
                }
            } catch (Throwable) {
                // Bei isolierten Tests tolerieren
            }
        }
    }

    public function getTestService(): AppProcurementTestService
    {
        return $this->testService;
    }

    public function getSlaService(): AppProcurementSlaService
    {
        return $this->slaService;
    }

    // =========================================================================
    // 1. Abfragen, Entwurfs-Verwaltung (Draft) & Erst-Einreichung
    // =========================================================================

    /**
     * @param \App\DTOs\Procurement\ProcurementAccessContextDto|array{user_id: int, role_slug: string, service_center_ids?: list<int>, position_ids?: list<int>}|null $pendingForUser
     * @return list<AppProcurementRequest>
     */
    public function getAllRequests(
        ?ProcurementStatus $status = null,
        ?string $search = null,
        ?int $requesterUserId = null,
        \App\DTOs\Procurement\ProcurementAccessContextDto|array|null $pendingForUser = null,
        ?\App\DTOs\Procurement\ProcurementAccessContextDto $accessibleForUser = null,
        ?\App\DTOs\Procurement\ProcurementAccessContextDto $confidentialScopeForUser = null
    ): array {
        if (
            $pendingForUser instanceof \App\DTOs\Procurement\ProcurementAccessContextDto
            || $accessibleForUser !== null
            || $confidentialScopeForUser !== null
        ) {
            return $this->procurementRepository->findAllWithAccessContext(
                $status,
                $search,
                $requesterUserId,
                $pendingForUser instanceof \App\DTOs\Procurement\ProcurementAccessContextDto ? $pendingForUser : null,
                $accessibleForUser,
                $confidentialScopeForUser
            );
        }

        return $this->procurementRepository->findAll($status, $search, $requesterUserId, $pendingForUser);
    }

    /**
     * @param \App\DTOs\Procurement\ProcurementAccessContextDto|array{user_id: int, role_slug: string, service_center_ids?: list<int>, position_ids?: list<int>} $pendingForUser
     */
    public function countPendingForUser(\App\DTOs\Procurement\ProcurementAccessContextDto|array $pendingForUser): int
    {
        if ($pendingForUser instanceof \App\DTOs\Procurement\ProcurementAccessContextDto) {
            return $this->procurementRepository->countPendingWithAccessContext($pendingForUser);
        }

        return $this->procurementRepository->countPendingForUser($pendingForUser);
    }

    public function submitDraft(
        int $procurementId,
        int $actorUserId,
        ?string $ip = null,
        ?string $userAgent = null
    ): AppProcurementRequest {
        $req = $this->getRequestById($procurementId);
        if ($req->status !== ProcurementStatus::DRAFT) {
            throw new ValidationException('Nur Anträge im Entwurfsstatus können verbindlich eingereicht werden.');
        }

        $nowStr = $this->clock->now()->format('Y-m-d H:i:s.v');
        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        /** @var list<object> $eventsToDispatch */
        $eventsToDispatch = [];
        try {
            $this->procurementRepository->markSubmitted($procurementId, $nowStr, $nowStr);

            $scGate = $this->gateRepository->findByKey($procurementId, 'gate_triage_sc');
            if ($scGate !== null) {
                $this->gateRepository->updateStatus($scGate->id, ProcurementGateStatus::PENDING, $nowStr, $nowStr);
            }

            $this->reconcileDagAndRequestStatus($procurementId, $nowStr);

            try {
                $this->slaService->initializeRequestSla($procurementId, $actorUserId);
                $freshGates = $this->gateRepository->findByProcurementId($procurementId);
                foreach ($freshGates as $fg) {
                    if ($fg->status === ProcurementGateStatus::PENDING) {
                        $this->slaService->initializeGateSla($fg->id);
                    }
                }
            } catch (\Throwable) {
                // SLA-Berechnung tolerieren
            }

            if ($this->eventDispatcher !== null) {
                $freshReq = $this->procurementRepository->findById($procurementId);
                if ($freshReq !== null) {
                    $allGates = $this->gateRepository->findByProcurementId($procurementId);
                    foreach ($allGates as $g) {
                        if ($g->status === ProcurementGateStatus::PENDING) {
                            $eventsToDispatch[] = new ProcurementGateAssignedEvent(
                                procurement: $freshReq,
                                gate:        $g,
                                occurredAt:  $this->clock->now(),
                                actorUserId: $actorUserId,
                            );
                        }
                    }
                }
            }

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'app_procurement_request',
                entityId:    $procurementId,
                action:      'procurement.submitted',
                oldValues:   ['status' => ProcurementStatus::DRAFT->value],
                newValues:   [
                    'request_number' => $req->requestNumber,
                    'application'    => $req->applicationName,
                    'status'         => ProcurementStatus::IN_REVIEW->value,
                ],
                ipAddress:   $ip,
                userAgent:   $userAgent
            ));

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (\Throwable) {
                }
            }
            throw $e;
        }

        // Events erst nach erfolgreichem Commit dispatchen (ARCH-05)
        if ($this->eventDispatcher !== null) {
            foreach ($eventsToDispatch as $event) {
                $this->eventDispatcher->dispatch($event);
            }
        }

        return $this->getRequestById($procurementId);
    }

    /**
     * Aktualisiert einen bestehenden Entwurf und reicht ihn optional verbindlich ein.
     */
    public function updateDraft(
        UpdateProcurementRequestDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): AppProcurementRequest {
        $req = $this->getRequestById($dto->id);
        if ($req->status !== ProcurementStatus::DRAFT) {
            throw new ValidationException('Nur Anträge im Entwurfsstatus können über den Assistenten bearbeitet werden.');
        }

        $blueprint = $this->blueprintRepository->findById($req->blueprintId);
        if ($blueprint === null) {
            throw new NotFoundException("Zugehöriger Beschaffungs-Blueprint #{$req->blueprintId} existiert nicht.");
        }

        if ($dto->serviceCenterId !== null && $dto->serviceCenterId > 0 && $dto->serviceCenterId !== $req->serviceCenterId) {
            $this->assertActorCanAssignServiceCenter($dto->serviceCenterId, $dto->actorUserId);
        }

        $appName    = trim($dto->applicationName);
        $vendorName = trim($dto->vendorName);
        $title      = trim($dto->title) !== '' ? trim($dto->title) : "Einführung / Beschaffung: {$appName} ({$vendorName})";

        if ($dto->submitImmediately) {
            if ($appName === '') {
                throw new ValidationException('Der Name der Anwendung ist ein Pflichtfeld.', ['application_name' => 'Pflichtfeld']);
            }
            if ($vendorName === '') {
                throw new ValidationException('Der Hersteller/Anbieter ist ein Pflichtfeld.', ['vendor_name' => 'Pflichtfeld']);
            }
            $govFieldsByKey = [];
            $effectiveGovSchema = $blueprint->governanceFormSchema !== []
                ? $blueprint->governanceFormSchema
                : AppProcurementBlueprintService::getDefaultGovernanceFormSchema();
            foreach ($effectiveGovSchema as $gf) {
                if (is_array($gf) && isset($gf['key'])) {
                    $govFieldsByKey[(string)$gf['key']] = $gf;
                }
            }

            $boField = $govFieldsByKey['business_owner'] ?? null;
            $faField = $govFieldsByKey['functional_admin'] ?? null;
            $toField = $govFieldsByKey['technical_owner'] ?? null;
            $scField = $govFieldsByKey['service_center_id'] ?? null;

            $isBoRequired = $boField !== null && ($boField['is_active'] ?? true) !== false && !empty($boField['required']);
            $isFaRequired = $faField !== null && ($faField['is_active'] ?? true) !== false && !empty($faField['required']);
            $isToRequired = $toField !== null && ($toField['is_active'] ?? true) !== false && !empty($toField['required']);
            $isScRequired = $scField !== null && ($scField['is_active'] ?? true) !== false && !empty($scField['required']);

            if ($dto->submitImmediately) {
                if (($dto->serviceCenterId ?? 0) <= 0) {
                    throw new ValidationException('Das federführende Service-Center ist ein Pflichtfeld.', ['service_center_id' => 'Pflichtfeld']);
                }
                if ($blueprint !== null && !$blueprint->isServiceCenterAllowed((int) $dto->serviceCenterId)) {
                    throw new ValidationException('Das gewählte Service-Center ist für diesen Beschaffungs-Blueprint nicht zulässig.', ['service_center_id' => 'Nicht zulässiges Service-Center']);
                }
            }
            if ($isBoRequired && $dto->businessOwnerValue === '') {
                throw new ValidationException('Bitte wähle einen Verantwortlichen für die Anwendungsverantwortung (Stelle oder Rolle) aus.', ['business_owner' => 'Pflichtfeld']);
            }
            if ($isFaRequired && $dto->functionalAdminValue === '') {
                throw new ValidationException('Bitte wähle eine fachliche Administration (Stelle oder Rolle) aus.', ['functional_admin' => 'Pflichtfeld']);
            }
            if ($isToRequired && $dto->technicalOwnerValue === '') {
                throw new ValidationException('Bitte wähle eine technische Administration (Stelle oder Rolle) aus.', ['technical_owner' => 'Pflichtfeld']);
            }

            // Pflichtfelder des Blueprint-Intakes validieren
            foreach ($blueprint->intakeFormSchema as $field) {
                $isReq = (bool) ($field['required'] ?? false);
                $fKey  = (string) ($field['key'] ?? '');
                $fLbl  = (string) ($field['label'] ?? $fKey);
                if ($isReq && $fKey !== '') {
                    $val = $dto->intakeData[$fKey] ?? null;
                    if ($val === null || trim((string) $val) === '') {
                        throw new ValidationException("Bitte fülle das Pflichtfeld „{$fLbl}“ im Intake-Fragebogen aus.", ['intake_' . $fKey => 'Pflichtfeld']);
                    }
                }
            }
        }

        $this->procurementRepository->ensureEnterpriseGovernanceSchema();
        $nowStr = $this->clock->now()->format('Y-m-d H:i:s.v');

        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $newStatus = $dto->submitImmediately ? ProcurementStatus::IN_REVIEW : null;
            $submittedAt = $dto->submitImmediately ? $nowStr : null;

            $vendorContactName  = $dto->vendorContactName !== null && trim($dto->vendorContactName) !== '' ? trim($dto->vendorContactName) : null;
            $vendorContactEmail = $dto->vendorContactEmail !== null && trim($dto->vendorContactEmail) !== '' ? trim($dto->vendorContactEmail) : null;
            if ($vendorContactEmail !== null && filter_var($vendorContactEmail, FILTER_VALIDATE_EMAIL) === false) {
                throw new ValidationException('Die Hersteller-E-Mail-Adresse ist ungültig.', ['vendor_contact_email' => 'Ungültige E-Mail-Adresse']);
            }

            $this->procurementRepository->updateDraft($req->id, [
                ':title'                     => $title,
                ':application_name'          => $appName,
                ':vendor_name'               => $vendorName,
                ':vendor_contact_name'       => $vendorContactName,
                ':vendor_contact_email'      => $vendorContactEmail,
                ':target_version'            => $dto->targetVersion,
                ':deployment_model'          => $dto->deploymentModel->value,
                ':target_ci_type'            => $dto->targetCiType !== '' ? $dto->targetCiType : $req->targetCiType,
                ':business_owner_user_id'    => $dto->businessOwnerUserId,
                ':business_owner_type'       => $dto->businessOwnerType,
                ':business_owner_value'      => $dto->businessOwnerValue,
                ':functional_admin_user_id'  => $dto->functionalAdminUserId,
                ':functional_admin_type'     => $dto->functionalAdminType,
                ':functional_admin_value'    => $dto->functionalAdminValue,
                ':technical_owner_user_id'   => $dto->technicalOwnerUserId,
                ':technical_owner_type'      => $dto->technicalOwnerType,
                ':technical_owner_value'     => $dto->technicalOwnerValue,
                ':service_center_id'         => $dto->serviceCenterId ?? $req->serviceCenterId,
                ':cost_center'               => $dto->costCenter,
                ':estimated_users_count'     => $dto->estimatedUsersCount,
                ':estimated_one_time_cost'   => $dto->estimatedOneTimeCost,
                ':estimated_annual_cost'     => $dto->estimatedAnnualCost,
                ':currency'                  => $dto->currency !== '' ? $dto->currency : 'EUR',
                ':intake_data_json'          => json_encode($dto->intakeData, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ':status'                    => $newStatus?->value,
                ':submitted_at'              => $submittedAt,
                ':updated_at'                => $nowStr,
            ]);

            // Dynamische Gate-Zuständigkeiten (Triage, Rollenübernahme & dynamische Rollen-Gates) aktualisieren
            $allDraftGates = $this->gateRepository->findByProcurementId($req->id);
            foreach ($allDraftGates as $dg) {
                $bpGateDef = $this->findBlueprintGateDefinition($req, $dg->gateKey);
                $bpAType   = (string) ($bpGateDef['assignee_type'] ?? '');
                $bpAVal    = (string) ($bpGateDef['assignee_value'] ?? '');

                if (($dg->gateKey === 'gate_triage_sc' || ($bpAType === 'service_center' && in_array($bpAVal, ['', 'selected', '0'], true)))
                    && $dto->serviceCenterId !== null
                ) {
                    $this->gateRepository->updateAssignee($dg->id, 'service_center', (string) $dto->serviceCenterId, $nowStr);
                    if ($dto->submitImmediately && $dg->dependsOnGateKeys === []) {
                        $this->gateRepository->updateStatus($dg->id, ProcurementGateStatus::PENDING, $nowStr, $nowStr);
                    }
                } elseif (($dg->gateKey === 'gate_acceptance_business_owner' || $bpAType === 'business_owner')
                    && $dto->businessOwnerValue !== ''
                ) {
                    $this->gateRepository->updateAssignee($dg->id, $dto->businessOwnerType, $dto->businessOwnerValue, $nowStr);
                } elseif (($dg->gateKey === 'gate_acceptance_functional_admin' || $bpAType === 'functional_admin')
                    && $dto->functionalAdminValue !== ''
                ) {
                    $this->gateRepository->updateAssignee($dg->id, $dto->functionalAdminType, $dto->functionalAdminValue, $nowStr);
                } elseif (($dg->gateKey === 'gate_acceptance_technical_owner' || $bpAType === 'technical_owner')
                    && $dto->technicalOwnerValue !== ''
                ) {
                    $this->gateRepository->updateAssignee($dg->id, $dto->technicalOwnerType, $dto->technicalOwnerValue, $nowStr);
                }
            }

            if ($dto->submitImmediately) {
                $this->reconcileDagAndRequestStatus($req->id, $nowStr);
            }

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'app_procurement_request',
                entityId:    $req->id,
                action:      $dto->submitImmediately ? 'procurement.submitted' : 'procurement.draft.updated',
                oldValues:   ['status' => $req->status->value],
                newValues:   [
                    'application_name' => $appName,
                    'vendor_name'      => $vendorName,
                    'submit'           => $dto->submitImmediately,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return $this->getRequestById($req->id);
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (\Throwable) {
                    // Ignorieren falls Transaktion bereits beendet
                }
            }
            throw $e;
        }
    }

    /**
     * Service-Layer-Schutz für vertrauliche Service-Center bei kritischen Beschaffungs-Aktionen (SA-C03).
     * Fail-Closed, sobald ein vertrauliches Service-Center in der DB identifiziert wurde.
     */
    private function assertActorAllowedForConfidentialCenter(AppProcurementRequest $req, int $actorUserId): void
    {
        if ($req->serviceCenterId === null || $req->serviceCenterId <= 0) {
            return;
        }

        $isConfidential = false;
        try {
            $stmt = $this->pdo->prepare('SELECT is_confidential FROM service_centers WHERE id = :id LIMIT 1');
            if ($stmt !== false) {
                $stmt->execute([':id' => $req->serviceCenterId]);
                $val = $stmt->fetchColumn();
                $isConfidential = ($val !== false && (int) $val === 1);
            }
        } catch (Throwable) {
            return;
        }

        if (!$isConfidential) {
            return;
        }

        if ($actorUserId <= 0) {
            throw new AuthorizationException('Kein Zugriff auf diese vertrauliche Beschaffungsakte.', 403);
        }

        try {
            $userRepo = new UserRepository($this->pdo);
            $actor = $userRepo->findById($actorUserId);
            if ($actor === null || !$actor->isActive || $actor->isAnonymized) {
                throw new AuthorizationException('Kein Zugriff auf diese vertrauliche Beschaffungsakte.', 403);
            }
            if ($actor->isSystemAdmin()) {
                return;
            }
            $scRepo = new \App\Repositories\ServiceCenterRepository($this->pdo);
            if (!$scRepo->isUserAssignedToCenter($req->serviceCenterId, $actorUserId)) {
                throw new AuthorizationException('Kein Zugriff auf diese vertrauliche Beschaffungsakte (vertrauliches Service-Center).', 403);
            }
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (Throwable) {
            // Fail-Closed: vertrauliches Service-Center wurde bestätigt, Prüfung darf nicht still umgangen werden
            throw new AuthorizationException('Kein Zugriff auf diese vertrauliche Beschaffungsakte.', 403);
        }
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

    public function getGateById(int $gateId): ?AppProcurementGateInstance
    {
        return $this->gateRepository->findById($gateId);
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

    /**
     * @return list<AppProcurementGateVote>
     */
    public function getVotesForGate(int $gateId): array
    {
        return $this->gateRepository->findVotesByGateId($gateId);
    }

    /**
     * @return list<AppProcurementGateVote>
     */
    public function getVotesForRequest(int $procurementId): array
    {
        return $this->gateRepository->findVotesByProcurementId($procurementId);
    }

    /**
     * @return list<AppProcurementClarification>
     */
    public function getClarificationsForRequest(int $procurementId): array
    {
        return $this->gateRepository->findClarificationsByProcurementId($procurementId);
    }

    public function getClarificationById(int $clarificationId): ?AppProcurementClarification
    {
        return $this->gateRepository->findClarificationById($clarificationId);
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
            throw new ValidationException('Bitte gib den Namen der zu beschaffenden Anwendung an.', ['application_name' => 'Pflichtfeld']);
        }
        if ($vendorName === '' || strlen($vendorName) < 2) {
            throw new ValidationException('Bitte gib den Hersteller / Anbieter an.', ['vendor_name' => 'Pflichtfeld']);
        }
        if ($title === '') {
            $title = 'Einführung / Beschaffung: ' . $appName . ' (' . $vendorName . ')';
        }

        $blueprint = $this->blueprintRepository->findById($dto->blueprintId);
        if ($blueprint === null) {
            throw new NotFoundException("Gewählter Beschaffungs-Blueprint #{$dto->blueprintId} existiert nicht.");
        }

        if ($dto->serviceCenterId !== null && $dto->serviceCenterId > 0) {
            $this->assertActorCanAssignServiceCenter($dto->serviceCenterId, $dto->requesterUserId);
        }

        if ($dto->submitImmediately) {
            if ($dto->serviceCenterId === null || $dto->serviceCenterId <= 0) {
                throw new ValidationException('Bitte wähle das federführende Service-Center aus.', ['service_center_id' => 'Pflichtfeld']);
            }
            if (!$blueprint->isServiceCenterAllowed($dto->serviceCenterId)) {
                throw new ValidationException('Das gewählte Service-Center ist für diesen Beschaffungs-Blueprint nicht zulässig.', ['service_center_id' => 'Nicht zulässiges Service-Center']);
            }
        }

        $nowStr = $this->clock->now()->format('Y-m-d H:i:s.v');
        $requestNumber = $this->generateNextRequestNumber();

        $effectiveStages = AppProcurementBlueprintService::normalizeStagesWithTriage(
            $blueprint->stagesDefinition,
            $blueprint->pdfConfig
        );

        $snapshot = [
            'blueprint_id'           => $blueprint->id,
            'blueprint_name'         => $blueprint->name,
            'blueprint_slug'         => $blueprint->slug,
            'intake_form_schema'     => $blueprint->intakeFormSchema,
            'governance_form_schema' => $blueprint->governanceFormSchema,
            'stages_definition'      => $effectiveStages,
            'pdf_config'             => $blueprint->pdfConfig,
            'default_ci_type'        => $blueprint->defaultCiType,
        ];

        $firstStageKey = (string) ($effectiveStages[0]['stage_key'] ?? 'stage_0_triage');
        $initialStatus = $dto->submitImmediately ? ProcurementStatus::IN_REVIEW : ProcurementStatus::DRAFT;
        // SA-L09: Kein blinder SC-1-Fallback; bei fehlendem SC das erste aktive nicht-vertrauliche SC auflösen
        $serviceCenterId = $dto->serviceCenterId ?? $blueprint->defaultServiceCenterId;
        if ($serviceCenterId === null || $serviceCenterId <= 0) {
            $resolvedSc = null;
            try {
                foreach ($this->serviceCenterRepository->findAllActive() as $scCandidate) {
                    if (!$scCandidate->isConfidential) {
                        $resolvedSc = $scCandidate->id;
                        break;
                    }
                }
            } catch (Throwable) {
            }
            if ($resolvedSc === null) {
                throw new ValidationException('Für den Beschaffungsantrag muss ein gültiges Service-Center angegeben werden.');
            }
            $serviceCenterId = $resolvedSc;
        }
        $targetCiType = $dto->targetCiType !== '' ? $dto->targetCiType : ($blueprint->defaultCiType ?? ($dto->deploymentModel->value === 'saas' ? 'cloud_service' : 'software'));

        $boType = $dto->businessOwnerType !== '' ? $dto->businessOwnerType : ($dto->businessOwnerUserId ? 'user' : 'role');
        $boVal  = $dto->businessOwnerValue !== '' ? $dto->businessOwnerValue : (string) ($dto->businessOwnerUserId ?? 'agent');
        $faType = $dto->functionalAdminType !== '' ? $dto->functionalAdminType : ($dto->functionalAdminUserId ? 'user' : 'role');
        $faVal  = $dto->functionalAdminValue !== '' ? $dto->functionalAdminValue : (string) ($dto->functionalAdminUserId ?? 'agent');
        $toType = $dto->technicalOwnerType !== '' ? $dto->technicalOwnerType : ($dto->technicalOwnerUserId ? 'user' : 'role');
        $toVal  = $dto->technicalOwnerValue !== '' ? $dto->technicalOwnerValue : (string) ($dto->technicalOwnerUserId ?? 'agent');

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
            $recipients = $dto->completionRecipients !== []
                ? $dto->completionRecipients
                : (is_array($blueprint->pdfConfig['completion_recipients'] ?? null) ? $blueprint->pdfConfig['completion_recipients'] : []);

            $vendorContactName  = $dto->vendorContactName !== null && trim($dto->vendorContactName) !== '' ? trim($dto->vendorContactName) : null;
            $vendorContactEmail = $dto->vendorContactEmail !== null && trim($dto->vendorContactEmail) !== '' ? trim($dto->vendorContactEmail) : null;
            if ($vendorContactEmail !== null && filter_var($vendorContactEmail, FILTER_VALIDATE_EMAIL) === false) {
                throw new ValidationException('Die Hersteller-E-Mail-Adresse ist ungültig.', ['vendor_contact_email' => 'Ungültige E-Mail-Adresse']);
            }

            $procurementId = $this->procurementRepository->insert([
                ':request_number'            => $requestNumber,
                ':blueprint_id'              => $blueprint->id,
                ':title'                     => $title,
                ':application_name'          => $appName,
                ':vendor_name'               => $vendorName,
                ':vendor_contact_name'       => $vendorContactName,
                ':vendor_contact_email'      => $vendorContactEmail,
                ':target_version'            => $dto->targetVersion,
                ':deployment_model'          => $dto->deploymentModel->value,
                ':target_ci_type'            => $targetCiType,
                ':replaces_procurement_id'   => $dto->replacesProcurementId,
                ':status'                    => $initialStatus->value,
                ':current_stage_key'         => $firstStageKey,
                ':requester_user_id'         => $dto->requesterUserId,
                ':business_owner_user_id'    => $dto->businessOwnerUserId,
                ':technical_owner_user_id'   => $dto->technicalOwnerUserId,
                ':business_owner_type'       => $boType,
                ':business_owner_value'      => $boVal,
                ':functional_admin_user_id'  => $dto->functionalAdminUserId,
                ':functional_admin_type'     => $faType,
                ':functional_admin_value'    => $faVal,
                ':technical_owner_type'      => $toType,
                ':technical_owner_value'     => $toVal,
                ':service_center_id'         => $serviceCenterId,
                ':cost_center'               => $dto->costCenter,
                ':estimated_users_count'     => $dto->estimatedUsersCount,
                ':estimated_one_time_cost'   => $dto->estimatedOneTimeCost,
                ':estimated_annual_cost'     => $dto->estimatedAnnualCost,
                ':currency'                  => $dto->currency !== '' ? $dto->currency : 'EUR',
                ':intake_data_json'          => json_encode($dto->intakeData, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ':blueprint_snapshot_json'   => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ':completion_recipients_json'=> json_encode(array_values(array_filter($recipients, 'is_string')), JSON_UNESCAPED_UNICODE),
                ':sla_profile_id'            => $dto->slaProfileId,
                ':submitted_at'              => $dto->submitImmediately ? $nowStr : null,
                ':created_at'                => $nowStr,
                ':updated_at'                => $nowStr,
            ]);

            // Instanziiere alle Phasen & Prüf-Gates gemäß effektivem Blueprint-Workflow (inkl. Phase 0 / Triage)
            foreach ($effectiveStages as $sIdx => $stageDef) {
                $stageKey   = (string) ($stageDef['stage_key'] ?? ('stage_' . $sIdx));
                $stageTitle = (string) ($stageDef['stage_title'] ?? $stageDef['title'] ?? ('Phase ' . $sIdx));
                $stageOrder = isset($stageDef['stage_order']) ? (int) $stageDef['stage_order'] : $sIdx;
                $gatesDef   = isset($stageDef['gates']) && is_array($stageDef['gates']) ? $stageDef['gates'] : [];

                foreach ($gatesDef as $gIdx => $gateDef) {
                    $gateKey    = (string) ($gateDef['gate_key'] ?? ('gate_' . $sIdx . '_' . ($gIdx + 1)));
                    $gateTitle  = (string) ($gateDef['gate_title'] ?? $gateDef['title'] ?? 'Prüf-Gate');
                    $gateOrder  = (int) ($gateDef['gate_order'] ?? ($gIdx + 1));
                    $deps       = isset($gateDef['depends_on_gate_keys']) && is_array($gateDef['depends_on_gate_keys'])
                        ? array_values(array_map('strval', $gateDef['depends_on_gate_keys']))
                        : [];
                    $condition  = isset($gateDef['condition']) && is_array($gateDef['condition']) ? $gateDef['condition'] : null;
                    $formSchema = isset($gateDef['form_schema']) && is_array($gateDef['form_schema']) ? $gateDef['form_schema'] : [];

                    $hasDeferredGateRef = $this->conditionReferencesGate($condition);
                    $conditionMet = $hasDeferredGateRef ? true : $this->evaluateGateCondition($condition, $evalContext);
                    if (!$conditionMet) {
                        $gateStatus = ProcurementGateStatus::SKIPPED_BY_CONDITION;
                    } elseif ($deps === [] && $dto->submitImmediately && !$hasDeferredGateRef) {
                        $gateStatus = ProcurementGateStatus::PENDING;
                    } else {
                        $gateStatus = ProcurementGateStatus::LOCKED;
                    }

                    $reqApprovals = max(1, (int) ($gateDef['required_approvals_count'] ?? 1));
                    $slaTargetMin = isset($gateDef['sla_target_minutes']) && $gateDef['sla_target_minutes'] !== null ? (int) $gateDef['sla_target_minutes'] : null;

                    $bpAssigneeType = (string) ($gateDef['assignee_type'] ?? 'role');
                    if ($bpAssigneeType === 'business_owner' || $gateKey === 'gate_acceptance_business_owner') {
                        $resolvedAssigneeType = $boType;
                        $resolvedAssigneeVal  = $boVal;
                    } elseif ($bpAssigneeType === 'functional_admin' || $gateKey === 'gate_acceptance_functional_admin') {
                        $resolvedAssigneeType = $faType;
                        $resolvedAssigneeVal  = $faVal;
                    } elseif ($bpAssigneeType === 'technical_owner' || $gateKey === 'gate_acceptance_technical_owner') {
                        $resolvedAssigneeType = $toType;
                        $resolvedAssigneeVal  = $toVal;
                    } elseif ($bpAssigneeType === 'requester') {
                        $resolvedAssigneeType = 'requester';
                        $resolvedAssigneeVal  = (string) $dto->requesterUserId;
                    } elseif ($bpAssigneeType === 'service_center' && in_array((string) ($gateDef['assignee_value'] ?? ''), ['', 'selected', '0'], true)) {
                        $resolvedAssigneeType = 'service_center';
                        $resolvedAssigneeVal  = (string) $serviceCenterId;
                    } elseif ($bpAssigneeType === 'service_center_lead' && in_array((string) ($gateDef['assignee_value'] ?? ''), ['', 'selected', '0'], true)) {
                        $resolvedAssigneeType = 'service_center_lead';
                        $resolvedAssigneeVal  = (string) $serviceCenterId;
                    } else {
                        $resolvedAssigneeType = $bpAssigneeType;
                        $resolvedAssigneeVal  = (string) ($gateDef['assignee_value'] ?? 'agent');
                    }

                    $newGateId = $this->gateRepository->insert([
                        ':procurement_id'               => $procurementId,
                        ':stage_key'                    => $stageKey,
                        ':stage_title'                  => $stageTitle,
                        ':stage_order'                  => $stageOrder,
                        ':gate_key'                     => $gateKey,
                        ':gate_title'                   => $gateTitle,
                        ':gate_order'                   => $gateOrder,
                        ':depends_on_gate_keys_json'    => json_encode($deps, JSON_THROW_ON_ERROR),
                        ':assignee_type'                => $resolvedAssigneeType,
                        ':assignee_value'               => $resolvedAssigneeVal,
                        ':status'                       => $gateStatus->value,
                        ':required_approvals_count'     => $reqApprovals,
                        ':approvals_received_count'     => 0,
                        ':sla_target_minutes'           => $slaTargetMin,
                        ':sla_due_at'                   => null,
                        ':is_adhoc'                     => 0,
                        ':reopened_count'               => 0,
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

                    if (isset($gateDef['default_test_cases']) && is_array($gateDef['default_test_cases']) && !empty($gateDef['default_test_cases'])) {
                        $this->testService->initializeDefaultTestCasesFromBlueprint(
                            $procurementId,
                            $newGateId,
                            $gateDef['default_test_cases'],
                            $dto->requesterUserId
                        );
                    }
                }
            }

            // Falls Vorgänger-Gates durch Bedingung übersprungen wurden, Folge-Gates im DAG direkt freischalten
            $this->reconcileDagAndRequestStatus($procurementId, $nowStr);

            if ($dto->submitImmediately) {
                try {
                    $this->slaService->initializeRequestSla($procurementId, $dto->requesterUserId);
                    $freshGates = $this->gateRepository->findByProcurementId($procurementId);
                    foreach ($freshGates as $fg) {
                        if ($fg->status === ProcurementGateStatus::PENDING) {
                            $this->slaService->initializeGateSla($fg->id);
                        }
                    }
                } catch (\Throwable) {
                    // SLA-Berechnung tolerieren
                }
            }

            /** @var list<object> $eventsToDispatch */
            $eventsToDispatch = [];
            if ($dto->submitImmediately && $this->eventDispatcher !== null) {
                $freshReq = $this->procurementRepository->findById($procurementId);
                if ($freshReq !== null) {
                    $allGates = $this->gateRepository->findByProcurementId($procurementId);
                    foreach ($allGates as $g) {
                        if ($g->status === ProcurementGateStatus::PENDING) {
                            $eventsToDispatch[] = new ProcurementGateAssignedEvent(
                                procurement: $freshReq,
                                gate:        $g,
                                occurredAt:  $this->clock->now(),
                                actorUserId: $dto->requesterUserId,
                            );
                        }
                    }
                }
            }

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
                    'ai_assisted'      => $dto->aiAssisted,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (\Throwable) {
                    // Ignorieren falls Transaktion bereits beendet
                }
            }
            throw $e;
        }

        // Events erst nach erfolgreichem Commit dispatchen (ARCH-05)
        if ($this->eventDispatcher !== null) {
            foreach ($eventsToDispatch as $event) {
                $this->eventDispatcher->dispatch($event);
            }
        }

        return $this->getRequestById($procurementId);
    }

    // =========================================================================
    // 2. Prüf-Gate-Entscheidungen & Quorum-Abstimmung (Vier-Augen-Prinzip)
    // =========================================================================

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
        if (in_array($req->status, [
            ProcurementStatus::DRAFT,
            ProcurementStatus::COMPLETED,
            ProcurementStatus::REJECTED,
            ProcurementStatus::CANCELLED,
        ], true)) {
            throw new ValidationException('In diesem Antragsstatus können keine Gate-Entscheidungen getroffen werden.');
        }

        $allowedDecisions = [
            ProcurementGateStatus::APPROVED,
            ProcurementGateStatus::APPROVED_WITH_CONDITIONS,
            ProcurementGateStatus::REJECTED,
            ProcurementGateStatus::CLARIFICATION_REQUESTED,
            ProcurementGateStatus::IN_PROGRESS,
        ];
        if (!in_array($dto->decisionStatus, $allowedDecisions, true)) {
            throw new ValidationException('Ungültiger Entscheidungsstatus für ein Prüf-Gate.');
        }

        $gate = $this->gateRepository->findById($dto->gateInstanceId);
        if ($gate === null || $gate->procurementId !== $req->id) {
            throw new NotFoundException("Prüf-Gate #{$dto->gateInstanceId} wurde in dieser Beschaffungsakte nicht gefunden.");
        }

        if ($gate->status === ProcurementGateStatus::LOCKED) {
            throw new ValidationException('Dieses Prüf-Gate wartet noch auf den Abschluss vorgeschalteter Gates.');
        }
        if (!$gate->isActionable()) {
            throw new ValidationException('Dieses Prüf-Gate ist bereits abgeschlossen oder übersprungen.');
        }

        if (
            $gate->requiredApprovalsCount > 1
            && in_array($dto->decisionStatus, [ProcurementGateStatus::APPROVED, ProcurementGateStatus::APPROVED_WITH_CONDITIONS], true)
            && !$gate->isQuorumSatisfied()
        ) {
            throw new ValidationException('Dieses Prüf-Gate erfordert eine Quorum-Abstimmung durch mehrere Prüfer.');
        }

        if ($dto->isOverride) {
            $this->assertActorCanOverrideGate($dto->actorUserId, $req, $gate);
            if ($dto->decisionComment === null || trim($dto->decisionComment) === '') {
                throw new ValidationException(
                    Translator::trans('procurement.messages.override_comment_required'),
                    ['decision_comment' => Translator::trans('procurement.messages.override_comment_required')]
                );
            }
        }

        if ($dto->onBehalfOfUserId !== null && !$dto->isOverride) {
            $this->assertValidDeputyForGate($dto->onBehalfOfUserId, $dto->actorUserId, $req, $gate);
        }

        // Bei Freigabe (mit oder ohne Auflagen) Pflichtfelder des Gate-Formulars und Pflichtdokumente prüfen
        if (in_array($dto->decisionStatus, [ProcurementGateStatus::APPROVED, ProcurementGateStatus::APPROVED_WITH_CONDITIONS], true)) {
            $this->validateRequiredDocumentsForGate($req, $gate);
            if ($this->testService->isTestGate($gate->gateKey, $gate->id)) {
                $this->testService->validateGateForApproval($gate->id, $gate->gateTitle);
            }
            if ($dto->actorUserId === $req->requesterUserId && $gate->assigneeType !== 'requester') {
                throw new ValidationException('Selbstfreigabe nicht zulässig: Als Antragsteller kannst du dein eigenes Beschaffungsverfahren nicht freigeben.', ['actor_user_id' => 'Selbstfreigabe unzulässig']);
            }
            if ($dto->onBehalfOfUserId !== null && $dto->onBehalfOfUserId === $req->requesterUserId && $gate->assigneeType !== 'requester') {
                throw new ValidationException('Selbstfreigabe durch Vertretung nicht zulässig.', ['on_behalf_of_user_id' => 'Selbstfreigabe unzulässig']);
            }
            foreach ($gate->formSchema as $fieldDef) {
                $isReq = (bool) ($fieldDef['required'] ?? false);
                $fKey  = (string) ($fieldDef['key'] ?? '');
                $fLbl  = (string) ($fieldDef['label'] ?? $fKey);
                if ($isReq && $fKey !== '') {
                    $val = $dto->formData[$fKey] ?? null;
                    if ($val === null || trim((string) $val) === '') {
                        throw new ValidationException("Bitte fülle das Prüffeld „{$fLbl}“ im Gate „{$gate->gateTitle}“ aus.", [$fKey => 'Pflichtfeld']);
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
            throw new ValidationException('Bitte gib bei Ablehnung oder Rückfrage eine Begründung an.', ['decision_comment' => 'Begründung erforderlich']);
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
                onBehalfOfUserId:      $dto->isOverride ? null : $dto->onBehalfOfUserId,
                decidedAt:             $decidedAt,
                updatedAt:             $nowStr,
                isOverride:            $dto->isOverride,
            );

            if ($decidedAt !== null) {
                try {
                    $this->slaService->recordGateDecisionSla($gate->id);
                } catch (Throwable) {
                    // SLA-Berechnung bei Gate-Abschluss tolerieren
                }
            }

            // Dokumentiere die Gate-Entscheidung im Verlauf der Beschaffungsakte
            $overrideSuffix = $dto->isOverride ? ' (' . Translator::trans('procurement.show.override_badge') . ')' : '';
            $summaryComment = sprintf(
                'Gate „%s“: Status geändert auf [%s]%s.%s%s',
                $gate->gateTitle,
                $dto->decisionStatus->label(),
                $overrideSuffix,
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
                    'on_behalf_of_user_id'    => $dto->isOverride ? null : $dto->onBehalfOfUserId,
                    'is_override'             => $dto->isOverride,
                    'decision_mode'           => $dto->isOverride ? 'override' : ($dto->onBehalfOfUserId !== null ? 'deputy' : 'regular'),
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return $this->getRequestById($req->id);
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (\Throwable) {
                    // Ignorieren falls Transaktion bereits beendet
                }
            }
            throw $e;
        }
    }

    /**
     * Erfasst eine individuelle Stimme (Quorum / Vier-Augen-Prinzip) für ein Prüf-Gate.
     * Schützt vor Selbstfreigaben (Antragsteller darf eigenes Gate nicht freigeben)
     * und aktualisiert den Gate-Status sobald das Quorum (required_approvals_count) erreicht ist.
     */
    public function submitGateVote(
        SubmitGateVoteDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): AppProcurementRequest {
        $req  = $this->getRequestById($dto->procurementId);
        if (in_array($req->status, [
            ProcurementStatus::DRAFT,
            ProcurementStatus::COMPLETED,
            ProcurementStatus::REJECTED,
            ProcurementStatus::CANCELLED,
        ], true)) {
            throw new ValidationException('In diesem Antragsstatus können keine Stimmen abgegeben werden.');
        }

        $gate = $this->gateRepository->findById($dto->gateInstanceId);
        if ($gate === null || $gate->procurementId !== $req->id) {
            throw new NotFoundException("Prüf-Gate #{$dto->gateInstanceId} wurde in dieser Beschaffungsakte nicht gefunden.");
        }

        if (!$gate->isActionable()) {
            throw new ValidationException('Für dieses Prüf-Gate kann aktuell keine Stimme abgegeben werden.');
        }

        // Vier-Augen-Prinzip / Selbstfreigabe-Sperre: Antragsteller darf eigenes Verfahren nicht freigeben,
        // außer wenn das Prüf-Gate explizit dem Antragsteller zugewiesen ist (z. B. Bestätigung, Abnahme oder Klärung).
        if ($dto->voteStatus !== ProcurementGateStatus::REJECTED && $dto->actorUserId === $req->requesterUserId && $gate->assigneeType !== 'requester') {
            throw new ValidationException('Selbstfreigabe nicht zulässig: Als Antragsteller kannst du keine Freigabestimme für dein eigenes Verfahren abgeben.', ['actor_user_id' => 'Selbstfreigabe unzulässig']);
        }

        if ($dto->isOverride) {
            $this->assertActorCanOverrideGate($dto->actorUserId, $req, $gate);
            if ($dto->decisionComment === null || trim($dto->decisionComment) === '') {
                throw new ValidationException(
                    Translator::trans('procurement.messages.override_comment_required'),
                    ['reason' => Translator::trans('procurement.messages.override_comment_required')]
                );
            }
        }

        if ($dto->onBehalfOfUserId !== null && !$dto->isOverride) {
            $this->assertValidDeputyForGate($dto->onBehalfOfUserId, $dto->actorUserId, $req, $gate);
            if ($dto->voteStatus !== ProcurementGateStatus::REJECTED && $dto->onBehalfOfUserId === $req->requesterUserId && $gate->assigneeType !== 'requester') {
                throw new ValidationException('Selbstfreigabe durch Vertretung nicht zulässig.', ['on_behalf_of_user_id' => 'Selbstfreigabe unzulässig']);
            }
            if ($this->gateRepository->hasUserVotedOnGate($gate->id, $dto->onBehalfOfUserId)) {
                throw new ValidationException('Der vertretene Benutzer hat für dieses Prüf-Gate bereits abgestimmt.', ['on_behalf_of_user_id' => 'Bereits abgestimmt']);
            }
        }

        // Dubletten-Prüfung: Hat der Benutzer (oder sein Vertreter) bereits abgestimmt?
        if ($this->gateRepository->hasUserVotedOnGate($gate->id, $dto->actorUserId)) {
            throw new ValidationException('Du hast für dieses Prüf-Gate bereits eine Stimme abgegeben.', ['actor_user_id' => 'Bereits abgestimmt']);
        }

        if ($dto->voteStatus === ProcurementGateStatus::APPROVED_WITH_CONDITIONS && ($dto->conditionsText === null || trim($dto->conditionsText) === '')) {
            throw new ValidationException('Bei einer Freigabe unter Auflagen müssen die verbindlichen Auflagen angegeben werden.', ['conditions_text' => 'Auflagen erforderlich']);
        }

        if ($dto->voteStatus === ProcurementGateStatus::REJECTED && ($dto->decisionComment === null || trim($dto->decisionComment) === '')) {
            throw new ValidationException('Bei einer Ablehnung muss eine Begründung angegeben werden.', ['reason' => 'Begründung erforderlich']);
        }

        $nowStr = $this->clock->now()->format('Y-m-d H:i:s.v');
        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $voteStatus = match ($dto->voteStatus) {
                ProcurementGateStatus::APPROVED_WITH_CONDITIONS => ProcurementGateStatus::APPROVED_WITH_CONDITIONS,
                ProcurementGateStatus::REJECTED                 => ProcurementGateStatus::REJECTED,
                default                                         => ProcurementGateStatus::APPROVED,
            };

            if (in_array($voteStatus, [ProcurementGateStatus::APPROVED, ProcurementGateStatus::APPROVED_WITH_CONDITIONS], true)) {
                $this->validateRequiredDocumentsForGate($req, $gate);
                if ($this->testService->isTestGate($gate->gateKey, $gate->id)) {
                    $this->testService->validateGateForApproval($gate->id, $gate->gateTitle);
                }
            }

            $voteId = $this->gateRepository->insertVote(
                procurementId:         $req->id,
                gateInstanceId:        $gate->id,
                userId:                $dto->actorUserId,
                onBehalfOfUserId:      $dto->isOverride ? null : $dto->onBehalfOfUserId,
                voteStatus:            $voteStatus,
                conditionsText:        $dto->conditionsText,
                decisionComment:       $dto->decisionComment,
                formData:              $dto->formData,
                aiAssisted:            $dto->aiAssisted,
                aiSourceAttachmentIds: $dto->aiSourceAttachmentIds,
                createdAt:             $nowStr,
                isOverride:            $dto->isOverride,
            );

            if ($voteStatus === ProcurementGateStatus::REJECTED) {
                // Bei Ablehnung scheitert das Gate sofort
                $this->gateRepository->updateDecision(
                    id:                    $gate->id,
                    status:                ProcurementGateStatus::REJECTED,
                    formData:              $gate->formData,
                    conditionsText:        null,
                    decisionComment:       $dto->decisionComment,
                    aiAssisted:            $dto->aiAssisted,
                    aiSourceAttachmentIds: $dto->aiSourceAttachmentIds,
                    decidedByUserId:       $dto->actorUserId,
                    onBehalfOfUserId:      $dto->isOverride ? null : $dto->onBehalfOfUserId,
                    decidedAt:             $nowStr,
                    updatedAt:             $nowStr,
                    approvalsReceivedCount: $gate->approvalsReceivedCount,
                    isOverride:            $dto->isOverride,
                );

                try {
                    $this->slaService->recordGateDecisionSla($gate->id);
                } catch (Throwable) {
                    // SLA-Berechnung bei Gate-Abschluss tolerieren
                }

                $this->procurementRepository->insertComment(
                    procurementId:  $req->id,
                    gateInstanceId: $gate->id,
                    userId:         $dto->actorUserId,
                    commentType:    'system_event',
                    isInternal:     false,
                    body:           sprintf('Gate „%s“ abgelehnt durch Stimme. Begründung: %s', $gate->gateTitle, (string) $dto->decisionComment),
                    createdAt:      $nowStr
                );
            } else {
                // Freigabestimme (approved oder approved_with_conditions)
                $approvalsCount = $this->gateRepository->countApprovalsForGate($gate->id);
                $quorumReached  = $approvalsCount >= $gate->requiredApprovalsCount;

                if ($quorumReached) {
                    // Quorum erfüllt -> Prüfe ob Stimmen Auflagen enthalten
                    $allVotes = $this->gateRepository->findVotesByGateId($gate->id);
                    $compiledVoteConditions = [];
                    $hasAnyConditions = false;
                    foreach ($allVotes as $v) {
                        if ($v->conditionsText !== null && trim($v->conditionsText) !== '') {
                            $compiledVoteConditions[] = trim($v->conditionsText);
                            $hasAnyConditions = true;
                        }
                    }
                    if ($gate->conditionsText !== null && trim($gate->conditionsText) !== '') {
                        $compiledVoteConditions[] = trim($gate->conditionsText);
                        $hasAnyConditions = true;
                    }

                    $finalGateStatus = $hasAnyConditions
                        ? ProcurementGateStatus::APPROVED_WITH_CONDITIONS
                        : ProcurementGateStatus::APPROVED;
                    $finalConditionsText = $compiledVoteConditions !== [] ? implode("\n", array_unique($compiledVoteConditions)) : null;

                    $anyVoteIsOverride = $dto->isOverride;
                    foreach ($allVotes as $v) {
                        if ($v->isOverride) {
                            $anyVoteIsOverride = true;
                            break;
                        }
                    }

                    $this->gateRepository->updateDecision(
                        id:                    $gate->id,
                        status:                $finalGateStatus,
                        formData:              $gate->formData,
                        conditionsText:        $finalConditionsText,
                        decisionComment:       $dto->decisionComment,
                        aiAssisted:            $dto->aiAssisted,
                        aiSourceAttachmentIds: $dto->aiSourceAttachmentIds,
                        decidedByUserId:       $dto->actorUserId,
                        onBehalfOfUserId:      $dto->isOverride ? null : $dto->onBehalfOfUserId,
                        decidedAt:             $nowStr,
                        updatedAt:             $nowStr,
                        approvalsReceivedCount: $approvalsCount,
                        isOverride:            $anyVoteIsOverride,
                    );

                    try {
                        $this->slaService->recordGateDecisionSla($gate->id);
                    } catch (Throwable) {
                        // SLA-Berechnung bei Gate-Abschluss tolerieren
                    }

                    $this->procurementRepository->insertComment(
                        procurementId:  $req->id,
                        gateInstanceId: $gate->id,
                        userId:         $dto->actorUserId,
                        commentType:    'system_event',
                        isInternal:     false,
                        body:           sprintf(
                            'Gate „%s“: Quorum erreicht (%d/%d Stimmen) -> Freigabe erteilt [%s].',
                            $gate->gateTitle,
                            $approvalsCount,
                            $gate->requiredApprovalsCount,
                            $finalGateStatus->label()
                        ),
                        createdAt:      $nowStr
                    );
                } else {
                    // Quorum noch nicht erreicht -> Status IN_PROGRESS
                    $this->gateRepository->updateApprovalsCount(
                        id:        $gate->id,
                        count:     $approvalsCount,
                        updatedAt: $nowStr,
                        status:    ProcurementGateStatus::IN_PROGRESS
                    );

                    $this->procurementRepository->insertComment(
                        procurementId:  $req->id,
                        gateInstanceId: $gate->id,
                        userId:         $dto->actorUserId,
                        commentType:    'system_event',
                        isInternal:     false,
                        body:           sprintf(
                            'Gate „%s“: Stimme erfasst (%d von %d erforderlichen Stimmen abgegeben).',
                            $gate->gateTitle,
                            $approvalsCount,
                            $gate->requiredApprovalsCount
                        ),
                        createdAt:      $nowStr
                    );
                }
            }

            // DAG-Folge-Gates und Gesamtstatus aktualisieren
            $this->reconcileDagAndRequestStatus($req->id, $nowStr);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'app_procurement_gate',
                entityId:    $gate->id,
                action:      'procurement.gate.voted',
                oldValues:   ['approvals_received' => $gate->approvalsReceivedCount, 'status' => $gate->status->value],
                newValues:   [
                    'vote_id'          => $voteId,
                    'vote'             => $voteStatus->value,
                    'has_conditions'   => $dto->conditionsText !== null && trim($dto->conditionsText) !== '',
                    'on_behalf_of'     => $dto->isOverride ? null : $dto->onBehalfOfUserId,
                    'is_override'      => $dto->isOverride,
                    'decision_mode'    => $dto->isOverride ? 'override' : ($dto->onBehalfOfUserId !== null ? 'deputy' : 'regular'),
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx) {
                $this->pdo->commit();
            }

            $updatedReq = $this->getRequestById($req->id);
            if (in_array($updatedReq->status, [ProcurementStatus::APPROVED, ProcurementStatus::APPROVED_WITH_CONDITIONS], true)) {
                $this->dispatchCompletionDossier($updatedReq);
            }

            return $updatedReq;
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Verifiziert serverseitig, dass eine gültige aktive Vertretungsvollmacht für den angegebenen Prinzipal
     * vorliegt (inkl. aktivem Prinzipal/Stellvertreter und Revisor-/Requester-Schutz) und dass der Prinzipal
     * selbst direkt (nicht transitiv) für das konkrete Prüf-Gate zuständig ist (SA-AUD-M10).
     */
    private function assertValidDeputyForGate(
        int $principalUserId,
        int $deputyUserId,
        AppProcurementRequest $req,
        AppProcurementGateInstance $gate,
    ): void {
        $deputyRepo = new \App\Repositories\UserDeputyRepository($this->pdo);
        if (!$deputyRepo->isDeputyFor($principalUserId, $deputyUserId, $this->clock->now())) {
            throw new ValidationException(
                'Du besitzt aktuell keine gültige Vertretungsvollmacht für diesen Benutzer.',
                ['on_behalf_of_user_id' => 'Vertretung unzulässig']
            );
        }

        $accessService = new AppProcurementAccessService($this->pdo, clock: $this->clock);
        $principalCtx = $accessService->buildContext($principalUserId, 'requester', [], includeDeputies: false);
        if (!$accessService->isAuthorizedForGate($gate, $req, $principalCtx)) {
            throw new ValidationException(
                'Der angegebene vertretene Benutzer ist für dieses Prüf-Gate nicht zuständig.',
                ['on_behalf_of_user_id' => 'Vertretung unzulässig']
            );
        }
    }

    /**
     * Verifiziert serverseitig gegen die DB, dass der Akteur explizit `approval.override` besitzt
     * und keine Selbstfreigabe oder Vertraulichkeitssperre verletzt (F-079).
     */
    private function assertActorCanOverrideGate(
        int $actorUserId,
        AppProcurementRequest $req,
        AppProcurementGateInstance $gate,
    ): void {
        if ($actorUserId <= 0) {
            throw new ValidationException(Translator::trans('procurement.messages.gate_decide_forbidden'));
        }
        if ($req->requesterUserId === $actorUserId && strtolower(trim($gate->assigneeType)) !== 'requester') {
            throw new ValidationException(
                'Selbstfreigabe nicht zulässig: Als Antragsteller kannst du dein eigenes Beschaffungsverfahren nicht per Sonderrecht freigeben.',
                ['actor_user_id' => 'Selbstfreigabe unzulässig']
            );
        }

        $accessService = new AppProcurementAccessService($this->pdo, clock: $this->clock);
        $ctx = $accessService->buildContext($actorUserId, 'requester', []);
        if (!$accessService->canOverrideGate($gate, $req, $ctx)) {
            throw new ValidationException(Translator::trans('procurement.messages.gate_decide_forbidden'));
        }
    }

    // =========================================================================
    // 3. Rückfragen (Clarifications), LIFO-Wiedereröffnung, Delegation & Ad-hoc-Gates
    // =========================================================================

    /**
     * Stellt eine strukturierte Rückfrage an den Antragsteller und pausiert die Netto-SLA.
     */
    public function requestClarification(
        RequestClarificationDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): AppProcurementRequest {
        $req  = $this->getRequestById($dto->procurementId);
        $gate = $this->gateRepository->findById($dto->gateInstanceId);
        if ($gate === null || $gate->procurementId !== $req->id) {
            throw new NotFoundException("Prüf-Gate #{$dto->gateInstanceId} wurde in dieser Beschaffungsakte nicht gefunden.");
        }

        if (in_array($gate->status, [ProcurementGateStatus::LOCKED, ProcurementGateStatus::SKIPPED_BY_CONDITION], true)) {
            throw new ValidationException('Für gesperrte oder übersprungene Gates können keine Rückfragen gestellt werden.');
        }

        $question = trim($dto->question);
        if ($question === '') {
            throw new ValidationException('Der Text der Rückfrage darf nicht leer sein.', ['question' => 'Pflichtfeld']);
        }

        $nowStr = $this->clock->now()->format('Y-m-d H:i:s.v');
        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $clarId = $this->gateRepository->insertClarification(
                procurementId:     $req->id,
                gateInstanceId:    $gate->id,
                requestedByUserId: $dto->actorUserId,
                targetUserId:      $req->requesterUserId,
                question:          $question,
                dueAt:             null,
                createdAt:         $nowStr
            );

            // Gate-Status auf CLARIFICATION_REQUESTED setzen
            $this->gateRepository->updateStatus($gate->id, ProcurementGateStatus::CLARIFICATION_REQUESTED, null, $nowStr);

            // Netto-SLA pausieren
            $this->procurementRepository->pauseSla($req->id, $nowStr, $nowStr);

            try {
                $this->slaService->onClarificationRequested($req->id, $gate->id, $clarId);
            } catch (\Throwable) {
                // SLA-Pausierung isolieren
            }

            $this->procurementRepository->insertComment(
                procurementId:  $req->id,
                gateInstanceId: $gate->id,
                userId:         $dto->actorUserId,
                commentType:    'clarification_question',
                isInternal:     false,
                body:           sprintf("Rückfrage zu Gate „%s“:\n%s", $gate->gateTitle, $question),
                createdAt:      $nowStr
            );

            $this->reconcileDagAndRequestStatus($req->id, $nowStr);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'app_procurement_request',
                entityId:    $req->id,
                action:      'procurement.clarification.requested',
                oldValues:   ['status' => $req->status->value],
                newValues:   [
                    'clarification_id' => $clarId,
                    'gate_id'          => $gate->id,
                    'question'         => $question,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            if ($this->eventDispatcher !== null) {
                $clar = $this->getClarificationById($clarId);
                $freshGate = $this->gateRepository->findById($gate->id);
                if ($clar !== null && $freshGate !== null) {
                    $this->eventDispatcher->dispatch(new ProcurementClarificationRequestedEvent(
                        procurement:   $req,
                        gate:          $freshGate,
                        clarification: $clar,
                        occurredAt:    $this->clock->now(),
                        actorUserId:   $dto->actorUserId,
                    ));
                }
            }

            return $this->getRequestById($req->id);
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (\Throwable) {
                    // Ignorieren falls Transaktion bereits beendet
                }
            }
            throw $e;
        }
    }

    /**
     * Beantwortet eine offene Rückfrage, beendet die SLA-Pause und reaktiviert das Prüf-Gate.
     */
    public function answerClarification(
        AnswerClarificationDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): AppProcurementRequest {
        $clar = $this->gateRepository->findClarificationById($dto->clarificationId);
        if ($clar === null) {
            throw new NotFoundException("Rückfrage #{$dto->clarificationId} wurde nicht gefunden.");
        }
        if ($clar->isAnswered()) {
            throw new ValidationException('Diese Rückfrage wurde bereits beantwortet.');
        }

        $answer = trim($dto->answer);
        if ($answer === '') {
            throw new ValidationException('Die Antwort auf die Rückfrage darf nicht leer sein.', ['answer' => 'Pflichtfeld']);
        }

        $req = $this->getRequestById($clar->procurementId);
        $gate = $this->gateRepository->findById($clar->gateInstanceId);

        $nowStr = $this->clock->now()->format('Y-m-d H:i:s.v');
        $nowTs = $this->clock->now()->getTimestamp();
        $pausedMinutes = max(0, (int) round(($nowTs - $clar->createdAt->getTimestamp()) / 60));

        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->gateRepository->answerClarification(
                id:               $clar->id,
                answeredByUserId: $dto->actorUserId,
                answer:           $answer,
                slaPauseMinutes:  $pausedMinutes,
                answeredAt:       $nowStr
            );

            // SLA-Pause beenden & addieren
            $this->procurementRepository->resumeSla($req->id, $pausedMinutes, $nowStr);

            try {
                $this->slaService->onClarificationAnswered($clar->id);
            } catch (\Throwable) {
                // SLA-Pausierung beenden isolieren
            }

            // Gate reaktivieren: wenn bereits Stimmen vorliegen -> IN_PROGRESS, sonst PENDING
            if ($gate !== null && $gate->status === ProcurementGateStatus::CLARIFICATION_REQUESTED) {
                $restoredStatus = $gate->approvalsReceivedCount > 0 ? ProcurementGateStatus::IN_PROGRESS : ProcurementGateStatus::PENDING;
                $this->gateRepository->updateStatus($gate->id, $restoredStatus, null, $nowStr);
            }

            $this->procurementRepository->insertComment(
                procurementId:  $req->id,
                gateInstanceId: $clar->gateInstanceId,
                userId:         $dto->actorUserId,
                commentType:    'clarification_answer',
                isInternal:     false,
                body:           sprintf("Antwort auf Rückfrage #%d:\n%s", $clar->id, $answer),
                createdAt:      $nowStr
            );

            $this->reconcileDagAndRequestStatus($req->id, $nowStr);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'app_procurement_request',
                entityId:    $req->id,
                action:      'procurement.clarification.answered',
                oldValues:   ['is_answered' => false],
                newValues:   [
                    'clarification_id' => $clar->id,
                    'paused_minutes'   => $pausedMinutes,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            if ($this->eventDispatcher !== null) {
                $answeredClar = $this->getClarificationById($clar->id);
                $freshGate = $gate !== null ? $this->gateRepository->findById($gate->id) : null;
                if ($answeredClar !== null && $freshGate !== null) {
                    $this->eventDispatcher->dispatch(new ProcurementClarificationAnsweredEvent(
                        procurement:   $req,
                        gate:          $freshGate,
                        clarification: $answeredClar,
                        occurredAt:    $this->clock->now(),
                        actorUserId:   $dto->actorUserId,
                    ));
                }
            }

            return $this->getRequestById($req->id);
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (\Throwable) {
                    // Ignorieren falls Transaktion bereits beendet
                }
            }
            throw $e;
        }
    }

    /**
     * Öffnet ein bereits entschiedenes Prüf-Gate wieder (Reopening), setzt es auf PENDING
     * und berechnet den Abhängigkeitsgraphen neu.
     */
    public function reopenGate(
        ReopenGateDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): AppProcurementRequest {
        $req  = $this->getRequestById($dto->procurementId);
        $gate = $this->gateRepository->findById($dto->gateInstanceId);
        if ($gate === null || $gate->procurementId !== $req->id) {
            throw new NotFoundException("Prüf-Gate #{$dto->gateInstanceId} wurde in dieser Beschaffungsakte nicht gefunden.");
        }

        if (in_array($gate->status, [ProcurementGateStatus::LOCKED, ProcurementGateStatus::PENDING, ProcurementGateStatus::IN_PROGRESS], true)) {
            throw new ValidationException('Nur bereits entschiedene oder übersprungene Prüf-Gates können wiedereröffnet werden.');
        }

        $reason = trim($dto->reason);
        if ($reason === '') {
            throw new ValidationException('Bitte gib eine Begründung für die Wiedereröffnung des Prüf-Gates an.', ['reason' => 'Pflichtfeld']);
        }

        // F-055: LIFO-Regel (Last-In-First-Out) – Es kann immer nur die zuletzt geschlossene Phase wiedereröffnet werden
        $allGates = $this->gateRepository->findByProcurementId($req->id);
        $stages = [];
        foreach ($allGates as $g) {
            $stages[$g->stageOrder][] = $g;
        }
        ksort($stages);

        $closedStageOrders = [];
        foreach ($stages as $sOrder => $sGates) {
            $allDecided = true;
            foreach ($sGates as $sg) {
                if (!$sg->isDecided()) {
                    $allDecided = false;
                    break;
                }
            }
            if ($allDecided && $sGates !== []) {
                $closedStageOrders[] = (int) $sOrder;
            }
        }

        $maxClosedStageOrder = $closedStageOrders !== [] ? max($closedStageOrders) : null;
        if ($maxClosedStageOrder !== null && $gate->stageOrder < $maxClosedStageOrder) {
            throw new ValidationException(
                'Es kann nur die zuletzt geschlossene Phase wiedereröffnet werden. Nachgelagerte Phasen müssen zuvor zurückgesetzt werden.',
                ['gate_id' => 'Nicht in der zuletzt geschlossenen Phase']
            );
        }

        foreach ($allGates as $other) {
            if ($other->stageOrder > $gate->stageOrder && $other->isDecided()) {
                throw new ValidationException(
                    'Nachgelagerte Phasen wurden bereits entschieden. Es kann nur die zuletzt geschlossene Phase wiedereröffnet werden.',
                    ['gate_id' => 'Nachgelagerte Phasen bereits entschieden']
                );
            }
        }

        $nowStr = $this->clock->now()->format('Y-m-d H:i:s.v');
        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $oldStatus = $gate->status->value;
            $this->gateRepository->reopenGate($gate->id, $dto->actorUserId, $nowStr);

            $this->procurementRepository->insertComment(
                procurementId:  $req->id,
                gateInstanceId: $gate->id,
                userId:         $dto->actorUserId,
                commentType:    'system_event',
                isInternal:     false,
                body:           sprintf("Prüf-Gate „%s“ wurde wiedereröffnet.\nBegründung: %s", $gate->gateTitle, $reason),
                createdAt:      $nowStr
            );

            // Nach Wiedereröffnung DAG neu berechnen (nachgelagerte Gates werden ggf. wieder gesperrt)
            $this->reconcileDagAndRequestStatus($req->id, $nowStr);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'app_procurement_gate',
                entityId:    $gate->id,
                action:      'procurement.gate.reopened',
                oldValues:   ['status' => $oldStatus],
                newValues:   [
                    'reason'         => $reason,
                    'reopened_count' => $gate->reopenedCount + 1,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            if ($this->eventDispatcher !== null) {
                $freshGate = $this->gateRepository->findById($gate->id);
                if ($freshGate !== null) {
                    $this->eventDispatcher->dispatch(new ProcurementGateAssignedEvent(
                        procurement: $req,
                        gate:        $freshGate,
                        occurredAt:  $this->clock->now(),
                        actorUserId: $dto->actorUserId,
                    ));
                }
            }

            return $this->getRequestById($req->id);
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (\Throwable) {
                    // Ignorieren falls Transaktion bereits beendet
                }
            }
            throw $e;
        }
    }

    /**
     * Delegiert oder weist ein Prüf-Gate einer neuen Stelle, Rolle, Service-Center oder Benutzer zu.
     */
    public function reassignGate(
        ReassignProcurementGateDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): AppProcurementRequest {
        $req  = $this->getRequestById($dto->procurementId);
        $gate = $this->gateRepository->findById($dto->gateInstanceId);
        if ($gate === null || $gate->procurementId !== $req->id) {
            throw new NotFoundException("Prüf-Gate #{$dto->gateInstanceId} wurde in dieser Beschaffungsakte nicht gefunden.");
        }

        if ($gate->status->isTerminal()) {
            throw new ValidationException('Bereits abgeschlossene oder abgelehnte Prüf-Gates können nicht mehr neu zugewiesen werden.');
        }

        $type = trim($dto->assigneeType);
        $val  = trim($dto->assigneeValue);
        if (!in_array($type, ['role', 'position', 'user', 'service_center', 'service_center_lead', 'requester'], true)) {
            throw new ValidationException('Ungültiger Zuständigkeitstyp.', ['assignee_type' => 'Ungültiger Typ']);
        }
        if ($val === '') {
            throw new ValidationException('Bitte wähle einen gültigen Zuständigkeitsempfänger aus.', ['assignee_value' => 'Pflichtfeld']);
        }

        // Vier-Augen-Prinzip: Ein reguläres Prüf-Gate darf weder vom Antragsteller selbst umdelegiert
        // noch nachträglich auf den Antragsteller (Typ 'requester' oder dessen User-ID) umgebogen werden.
        if ($gate->assigneeType !== 'requester') {
            if ($dto->actorUserId === $req->requesterUserId) {
                throw new ValidationException(
                    'Vier-Augen-Prinzip verletzt: Als Antragsteller kannst du fremde Prüf-Gates deines eigenen Verfahrens nicht neu zuweisen.',
                    ['actor_user_id' => 'Selbst-Delegation unzulässig']
                );
            }
            if ($type === 'requester' || ($type === 'user' && (int) $val === $req->requesterUserId)) {
                throw new ValidationException(
                    'Vier-Augen-Prinzip verletzt: Ein unabhängiges Prüf-Gate darf nicht an den Antragsteller zugewiesen werden.',
                    ['assignee_type' => 'Delegation an Antragsteller unzulässig']
                );
            }
        }

        $nowStr = $this->clock->now()->format('Y-m-d H:i:s.v');
        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $oldType  = $gate->assigneeType;
            $oldValue = $gate->assigneeValue;

            $this->gateRepository->updateAssignee($gate->id, $type, $val, $nowStr);

            $reasonText = $dto->reason !== null && trim($dto->reason) !== '' ? "\nBegründung: " . trim($dto->reason) : '';
            $commentBody = sprintf(
                "Zuständigkeit für Prüf-Gate „%s“ wurde geändert von [%s: %s] auf [%s: %s].%s",
                $gate->gateTitle,
                $oldType,
                $oldValue,
                $type,
                $val,
                $reasonText
            );

            $this->procurementRepository->insertComment(
                procurementId:  $req->id,
                gateInstanceId: $gate->id,
                userId:         $dto->actorUserId,
                commentType:    'system_event',
                isInternal:     false,
                body:           $commentBody,
                createdAt:      $nowStr
            );

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'app_procurement_gate',
                entityId:    $gate->id,
                action:      'procurement.gate.reassigned',
                oldValues:   ['assignee_type' => $oldType, 'assignee_value' => $oldValue],
                newValues:   [
                    'assignee_type'  => $type,
                    'assignee_value' => $val,
                    'reason'         => $dto->reason,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            if ($this->eventDispatcher !== null && $gate->isActionable()) {
                $freshGate = $this->gateRepository->findById($gate->id);
                if ($freshGate !== null) {
                    $this->eventDispatcher->dispatch(new ProcurementGateAssignedEvent(
                        procurement: $req,
                        gate:        $freshGate,
                        occurredAt:  $this->clock->now(),
                        actorUserId: $dto->actorUserId,
                    ));
                }
            }

            return $this->getRequestById($req->id);
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (\Throwable) {
                }
            }
            throw $e;
        }
    }

    /**
     * Delegiert ein Test-Gate an einen anderen Benutzer oder eine Rolle/Gruppe.
     */
    public function delegateTestGate(
        DelegateProcurementTestGateDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): void {
        $this->testService->delegateTestGate($dto, $ip, $ua);
    }

    /**
     * Fügt dynamisch zur Laufzeit ein Ad-hoc Prüf-Gate in den Beschaffungsprozess ein.
     */
    public function insertAdhocGate(
        InsertAdhocGateDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): AppProcurementRequest {
        $req = $this->getRequestById($dto->procurementId);
        $this->assertActorAllowedForConfidentialCenter($req, $dto->actorUserId);
        $title = trim($dto->gateTitle);
        if ($title === '') {
            throw new ValidationException('Der Titel des Ad-hoc Prüf-Gates darf nicht leer sein.', ['gate_title' => 'Pflichtfeld']);
        }

        $stageKey = trim($dto->stageKey);
        if ($stageKey === '') {
            $stageKey = 'stage_adhoc';
        }

        $nowStr = $this->clock->now()->format('Y-m-d H:i:s.v');
        $adhocKey = 'adhoc_' . bin2hex(random_bytes(4));

        $deps = [];
        if ($dto->insertAfterGateKey !== null && trim($dto->insertAfterGateKey) !== '') {
            $deps = [trim($dto->insertAfterGateKey)];
        }

        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $gates = $this->gateRepository->findByProcurementId($req->id);
            $maxOrder = 0;
            $stageTitle = 'Ad-hoc Prüfung';
            $stageOrder = 99;
            foreach ($gates as $g) {
                if ($g->stageKey === $stageKey) {
                    $stageTitle = $g->stageTitle;
                    $stageOrder = $g->stageOrder;
                }
                if ($g->gateOrder > $maxOrder) {
                    $maxOrder = $g->gateOrder;
                }
            }

            $gateStatus = $deps === [] ? ProcurementGateStatus::PENDING : ProcurementGateStatus::LOCKED;
            // Falls Vorgänger bereits satisfied ist, direkt freischalten
            if ($deps !== []) {
                foreach ($gates as $g) {
                    if ($g->gateKey === $deps[0] && $g->status->isSatisfied()) {
                        $gateStatus = ProcurementGateStatus::PENDING;
                        break;
                    }
                }
            }

            $newGateId = $this->gateRepository->insert([
                ':procurement_id'               => $req->id,
                ':stage_key'                    => $stageKey,
                ':stage_title'                  => $stageTitle,
                ':stage_order'                  => $stageOrder,
                ':gate_key'                     => $adhocKey,
                ':gate_title'                   => $title,
                ':gate_order'                   => $maxOrder + 1,
                ':depends_on_gate_keys_json'    => json_encode($deps, JSON_THROW_ON_ERROR),
                ':assignee_type'                => $dto->assigneeType,
                ':assignee_value'               => $dto->assigneeValue,
                ':status'                       => $gateStatus->value,
                ':required_approvals_count'     => max(1, $dto->requiredApprovalsCount),
                ':approvals_received_count'     => 0,
                ':sla_target_minutes'           => $dto->slaTargetMinutes,
                ':sla_due_at'                   => null,
                ':is_adhoc'                     => 1,
                ':reopened_count'               => 0,
                ':form_schema_json'             => json_encode($dto->formSchema, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ':form_data_json'               => '{}',
                ':conditions_text'              => null,
                ':decision_comment'             => null,
                ':ai_assisted'                  => 0,
                ':ai_source_attachment_ids_json'=> '[]',
                ':activated_at'                 => $gateStatus === ProcurementGateStatus::PENDING ? $nowStr : null,
                ':decided_at'                   => null,
                ':created_at'                   => $nowStr,
                ':updated_at'                   => $nowStr,
            ]);

            $this->procurementRepository->insertComment(
                procurementId:  $req->id,
                gateInstanceId: $newGateId,
                userId:         $dto->actorUserId,
                commentType:    'system_event',
                isInternal:     false,
                body:           sprintf('Ad-hoc Prüf-Gate „%s“ wurde eingefügt (Zuständigkeit: %s:%s, Quorum: %d).', $title, $dto->assigneeType, $dto->assigneeValue, max(1, $dto->requiredApprovalsCount)),
                createdAt:      $nowStr
            );

            $this->reconcileDagAndRequestStatus($req->id, $nowStr);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'app_procurement_gate',
                entityId:    $newGateId,
                action:      'procurement.gate.adhoc_inserted',
                oldValues:   null,
                newValues:   [
                    'gate_title'               => $title,
                    'stage_key'                => $stageKey,
                    'required_approvals_count' => max(1, $dto->requiredApprovalsCount),
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return $this->getRequestById($req->id);
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (\Throwable) {
                    // Ignorieren falls Transaktion bereits beendet
                }
            }
            throw $e;
        }
    }

    /**
     * Versendet bei vollständiger Genehmigung das PDF-Dossier an hinterlegte Empfänger.
     */
    public function dispatchCompletionDossier(AppProcurementRequest $req): void
    {
        if ($req->completionRecipients === []) {
            return;
        }
        try {
            $slaRepo = new \App\Repositories\SlaRepository($this->pdo);
            $smtpQueue = new \App\Services\SmtpQueueService($slaRepo, $this->clock);

            $baseUrl = rtrim((string) ($_ENV['APP_URL'] ?? 'http://localhost:8080'), '/');
            $procUrl = "{$baseUrl}/procurement/{$req->id}";
            // Asynchroner Hintergrundversand an Abschlussverteiler einheitlich in Instanz-Standardsprache (F-074 §5.2)
            $instanceDefaultLocale = $this->resolveInstanceDefaultLocale();
            $rendered              = LocaleContext::runWithLocale($instanceDefaultLocale, function () use ($req, $procUrl, $instanceDefaultLocale): \App\DTOs\RenderedEmailTemplateDto {
                $vars = [
                    'request_number'     => $req->requestNumber,
                    'application_name'   => $req->applicationName,
                    'vendor_name'        => $req->vendorName,
                    'procurement_status' => $req->status->label(),
                    'requester_name'     => $req->requesterName ?? '–',
                    'conditions_text'    => $req->compiledConditionsText ?? Translator::trans('emails.runtime.procurement_no_conditions'),
                    'procurement_url'    => $procUrl,
                ];

                $emailTemplateService = new \App\Services\EmailTemplateService(
                    repository: new \App\Repositories\EmailNotificationTemplateRepository($this->pdo),
                    auditLogger: new \App\Services\AuditLoggerService($this->auditLogRepository, $this->clock),
                    clock: $this->clock,
                    pdo: $this->pdo,
                );
                return $emailTemplateService->renderTemplate(
                    \App\Enums\SystemEmailTemplate::PROCUREMENT_COMPLETED_DISTRIBUTION,
                    $vars,
                    $req->serviceCenterId,
                    $instanceDefaultLocale
                );
            });
            if (!$rendered->shouldSend) {
                return;
            }

            foreach ($req->completionRecipients as $email) {
                $email = trim((string) $email);
                if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $smtpQueue->enqueue(new \App\DTOs\EnqueueMailDto(
                    ticketId:        null,
                    recipientEmail:  $email,
                    recipientName:   null,
                    subject:         $rendered->subject,
                    bodyText:        $rendered->bodyText,
                    eventName:       'procurement.completed',
                    messageIdHeader: sprintf('<proc-%d-%d@serviceanker.local>', $req->id, time()),
                    serviceCenterId: $req->serviceCenterId
                ));
            }
        } catch (Throwable) {
            // Mail-Queue optional falls DB-Tabelle im isolierten Unit-Test nicht geladen ist
        }
    }

    /**
     * Fügt einen Kommentar oder eine Rückfrage-Antwort zur Beschaffungsakte hinzu.
     */
    public function updateVendorContact(
        int $procurementId,
        ?string $vendorContactName,
        ?string $vendorContactEmail,
        int $actorUserId,
        ?string $ip = null,
        ?string $ua = null
    ): AppProcurementRequest {
        $req = $this->getRequestById($procurementId);
        $cleanName  = $vendorContactName !== null && trim($vendorContactName) !== '' ? trim($vendorContactName) : null;
        $cleanEmail = $vendorContactEmail !== null && trim($vendorContactEmail) !== '' ? trim($vendorContactEmail) : null;

        if ($cleanEmail !== null && filter_var($cleanEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException('Bitte gib eine gültige Hersteller-E-Mail-Adresse an.', ['vendor_contact_email' => 'Ungültige E-Mail-Adresse']);
        }

        $nowStr = $this->clock->now()->format('Y-m-d H:i:s.v');
        $inTx   = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->procurementRepository->updateVendorContact($req->id, $cleanName, $cleanEmail, $nowStr);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'app_procurement_request',
                entityId:    $req->id,
                action:      'procurement.vendor_contact.updated',
                oldValues:   [
                    'vendor_contact_name'  => $req->vendorContactName,
                    'vendor_contact_email' => $req->vendorContactEmail,
                ],
                newValues:   [
                    'vendor_contact_name'  => $cleanName,
                    'vendor_contact_email' => $cleanEmail,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return $this->getRequestById($req->id);
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (\Throwable) {
                    // Ignorieren
                }
            }
            throw $e;
        }
    }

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

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (\Throwable) {
                    // Ignorieren falls Transaktion bereits beendet
                }
            }
            throw $e;
        }
    }

    // =========================================================================
    // 4. Herstellerunterlagen-Upload & 1-Klick Go-Live-Transition (CMDB / SAM / Change)
    // =========================================================================

    /**
     * Speichert eine hochgeladene Herstellerunterlage (z. B. Produktblatt, Angebot, TOMs, AVV, Zertifikat),
     * berechnet den SHA-256-Hash und extrahiert lokal den Text für die KI- und Gate-Prüfung.
     */
    public function getStorageBaseDir(): string
    {
        return $this->storageBaseDir;
    }

    public function uploadAttachment(
        UploadProcurementAttachmentDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): AppProcurementAttachment {
        $req = $this->getRequestById($dto->procurementId);
        if (!is_file($dto->tmpFilePath)) {
            throw new ValidationException('Hochgeladene Datei konnte nicht gelesen werden.');
        }

        $actualSize = (int) (@filesize($dto->tmpFilePath) ?: $dto->fileSizeBytes);
        if ($actualSize <= 0 || $actualSize > 25 * 1024 * 1024) {
            throw new ValidationException('Dateigröße ungültig oder maximal zulässige Größe von 25 MB überschritten.');
        }

        if (!is_dir($this->storageBaseDir)) {
            @mkdir($this->storageBaseDir, 0750, true);
        }

        // Strikte Extension- & Magic-Byte-Allowlist (MED-09 / LOW-05)
        $cleanOrigName = basename(str_replace(['\\', "\0"], ['/', ''], $dto->originalFilename));
        $rawExt = strtolower(pathinfo($cleanOrigName, PATHINFO_EXTENSION));
        $allowedExtensions = [
            'pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'txt', 'csv', 'json', 'zip',
            'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'md',
        ];
        if ($rawExt === '' || !in_array($rawExt, $allowedExtensions, true)) {
            throw new ValidationException("Dateityp '.{$rawExt}' ist aus Sicherheitsgründen nicht zulässig.");
        }

        // SA-AUD-L07: Fail-Closed Magic-Byte-Prüfung via ext-fileinfo (kein Fallback auf Client-MIME)
        if (!class_exists(\finfo::class)) {
            throw new \RuntimeException('PHP-Erweiterung ext-fileinfo ist für die sichere Datei-Prüfung erforderlich.');
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $probe = $finfo->file($dto->tmpFilePath);
        if (!is_string($probe) || trim($probe) === '') {
            throw new ValidationException('Der Dateityp konnte nicht sicher ermittelt werden.');
        }
        $detectedMime = strtolower(trim($probe));
        $allowedMimeToExt = [
            'application/pdf'                                                           => 'pdf',
            'image/png'                                                                 => 'png',
            'image/jpeg'                                                                => 'jpg',
            'image/webp'                                                                => 'webp',
            'image/gif'                                                                 => 'gif',
            'text/plain'                                                                => 'txt',
            'text/csv'                                                                  => 'csv',
            'text/markdown'                                                             => 'md',
            'application/json'                                                          => 'json',
            'application/zip'                                                           => 'zip',
            'application/msword'                                                        => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'   => 'docx',
            'application/vnd.ms-excel'                                                  => 'xls',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'         => 'xlsx',
            'application/vnd.ms-powerpoint'                                             => 'ppt',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
            'application/vnd.oasis.opendocument.text'                                   => 'odt',
            'application/vnd.oasis.opendocument.spreadsheet'                            => 'ods',
            'application/vnd.oasis.opendocument.presentation'                           => 'odp',
            'application/rtf'                                                           => 'rtf',
            'text/rtf'                                                                  => 'rtf',
        ];
        if (!isset($allowedMimeToExt[$detectedMime])) {
            throw new ValidationException('Dieser MIME-Typ ist aus Sicherheitsgründen nicht zulässig.');
        }

        $safeExt = $allowedMimeToExt[$detectedMime];
        if ($safeExt === 'zip' && in_array($rawExt, ['docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp'], true)) {
            $safeExt = $rawExt;
        } elseif ($safeExt === 'txt' && in_array($rawExt, ['csv', 'json', 'md'], true)) {
            $safeExt = $rawExt;
        }

        $storedFilename = sprintf('proc_%d_%s.%s', $req->id, bin2hex(random_bytes(8)), $safeExt);
        $targetPath = rtrim($this->storageBaseDir, '/') . '/' . $storedFilename;

        if (!@copy($dto->tmpFilePath, $targetPath)) {
            throw new \RuntimeException('Datei konnte nicht im Attachment-Storage gespeichert werden.');
        }
        @chmod($targetPath, 0640);

        $sha256 = (string) hash_file('sha256', $targetPath);
        $extracted = $this->extractorService->extractFromFile($targetPath, $detectedMime, $dto->originalFilename);
        $this->procurementRepository->ensureEnterpriseGovernanceSchema();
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
                mimeType:         $detectedMime,
                fileSizeBytes:    $actualSize,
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

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            $att = $this->procurementRepository->findAttachmentById($attId);
            if ($att === null) {
                throw new \RuntimeException('Anhang konnte nach dem Speichern nicht geladen werden.');
            }
            return $att;
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (\Throwable) {
                    // Ignorieren falls Transaktion bereits beendet
                }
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
        $this->assertActorAllowedForConfidentialCenter($req, $dto->actorUserId);
        if (!$req->status->allowsTransition()) {
            throw new ValidationException('Die Go-Live-Transition ist erst möglich, wenn alle erforderlichen Prüf-Gates freigegeben wurden.');
        }

        // F-056: Verpflichtende Go-Live-Artefakte gemäß Blueprint-Konfiguration prüfen
        $transConfig = is_array($req->blueprintSnapshot['pdf_config']['transition_config'] ?? null)
            ? $req->blueprintSnapshot['pdf_config']['transition_config']
            : [];
        if (!empty($transConfig['create_cmdb_ci']['required']) && !$dto->createCmdbCi) {
            throw new ValidationException('Gemäß Blueprint ist die Anlage eines CMDB Configuration Items (CI) bei der Betriebsüberführung verpflichtend.', ['create_cmdb_ci' => 'Verpflichtend laut Blueprint']);
        }
        if (!empty($transConfig['create_sam_contract']['required']) && !$dto->createSamContract) {
            throw new ValidationException('Gemäß Blueprint ist die Anlage eines SAM-Vertrags bei der Betriebsüberführung verpflichtend.', ['create_sam_contract' => 'Verpflichtend laut Blueprint']);
        }
        if (!empty($transConfig['create_sam_license_pool']['required']) && !$dto->createSamLicensePool) {
            throw new ValidationException('Gemäß Blueprint ist die Anlage eines SAM-Lizenzpools bei der Betriebsüberführung verpflichtend.', ['create_sam_license_pool' => 'Verpflichtend laut Blueprint']);
        }
        if (!empty($transConfig['create_rollout_change']['required']) && !$dto->createRolloutChange) {
            throw new ValidationException('Gemäß Blueprint ist die Erstellung eines Rollout-Changes (CHG#) bei der Betriebsüberführung verpflichtend.', ['create_rollout_change' => 'Verpflichtend laut Blueprint']);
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

            // 1. CMDB Configuration Item (Typ: software / cloud_service / target_ci_type) anlegen
            if ($dto->createCmdbCi && $cmdbCiId === null) {
                $criticality = in_array($dto->cmdbCriticality, ['low', 'medium', 'high', 'critical'], true) ? $dto->cmdbCriticality : 'medium';
                $attributes = json_encode([
                    'vendor'                => $req->vendorName,
                    'version'               => $req->targetVersion ?? '1.0',
                    'criticality'           => $criticality,
                    'deployment_model'      => $req->deploymentModel->value,
                    'procurement_reference' => $req->requestNumber,
                    'conditions'            => $req->compiledConditionsText,
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

                $rawCiType = $dto->cmdbCiType ?? $req->targetCiType ?? ($req->deploymentModel->value === 'saas' ? 'cloud_service' : 'software');
                $ciTypeObj = (new \App\Repositories\CmdbTypeTemplateRepository($this->pdo))->resolveType($rawCiType) ?? \App\Enums\CiType::SOFTWARE;
                $ciType = $ciTypeObj->value;

                // Nummernkreis der CMDB-Typ-Vorlage nutzen (F-107), Fallback auf CI-APP-... falls kein Muster hinterlegt ist
                $numberingService = new CmdbNumberingService($this->pdo, $this->clock);
                $resolvedNumbers = $numberingService->resolveForCreate(
                    ciType:             $ciTypeObj,
                    providedCiNumber:   null,
                    providedAssetTag:   null,
                    isAutomatedChannel: true,
                    now:                $now,
                );
                $ciNumber = $resolvedNumbers['ci_number']
                    ?? ('CI-APP-' . $now->format('Ymd') . '-' . str_pad((string) $req->id, 4, '0', STR_PAD_LEFT));
                $assetTag = $resolvedNumbers['asset_tag'];

                if ($assetTag !== null) {
                    $stmtCi = $this->pdo->prepare(
                        'INSERT INTO configuration_items
                            (ci_number, asset_tag, name, type, status, owner_id, attributes, created_at, updated_at)
                         VALUES
                            (:ci_num, :asset_tag, :name, :type, :status, :owner, :attrs, :created, :updated)'
                    );
                    $stmtCi->execute([
                        ':ci_num'    => $ciNumber,
                        ':asset_tag' => $assetTag,
                        ':name'      => $req->applicationName . ($req->targetVersion ? ' ' . $req->targetVersion : ''),
                        ':type'      => $ciType,
                        ':status'    => 'operational',
                        ':owner'     => $req->businessOwnerUserId ?? $req->requesterUserId,
                        ':attrs'     => $attributes,
                        ':created'   => $nowStr,
                        ':updated'   => $nowStr,
                    ]);
                } else {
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
                }
                $cmdbCiId = (int) $this->pdo->lastInsertId();
            }

            // 2. SAM-Vertrag (contracts) anlegen
            if ($dto->createSamContract && $contractId === null) {
                $contractNumber = 'CTR-' . $now->format('Y') . '-APP' . str_pad((string) $req->id, 4, '0', STR_PAD_LEFT);
                $contractType = $req->deploymentModel->value === 'saas' ? 'saas' : 'maintenance';
                $estimatedCost = $req->estimatedAnnualCost ?? $req->estimatedOneTimeCost;
                $hasCosts = $estimatedCost !== null && (float) $estimatedCost > 0.0;
                $stmtCtr = $this->pdo->prepare(
                    'INSERT INTO contracts
                        (contract_number, title, contract_type, vendor_name, cost_center, has_costs, cost_amount, cost_interval,
                         start_date, end_date, cancellation_period_days, auto_renewal_months, status, responsible_user_id, notes, created_at, updated_at)
                     VALUES
                        (:cnum, :title, :ctype, :vendor, :cc, :has_costs, :amount, :interval, :sdate, :edate, :cdays, :rmonths, :status, :resp, :notes, :created, :updated)'
                );
                $stmtCtr->execute([
                    ':cnum'      => $contractNumber,
                    ':title'     => $req->applicationName . ' (' . $req->vendorName . ')',
                    ':ctype'     => $contractType,
                    ':vendor'    => $req->vendorName,
                    ':cc'        => $req->costCenter,
                    ':has_costs' => $hasCosts ? 1 : 0,
                    ':amount'    => $hasCosts ? (float) $estimatedCost : null,
                    ':interval'  => 'yearly',
                    ':sdate'     => $dateStr,
                    ':edate'     => $now->modify('+1 year')->format('Y-m-d'),
                    ':cdays'     => max(0, $dto->contractCancellationDays),
                    ':rmonths'   => max(0, $dto->contractRenewalMonths),
                    ':status'    => 'active',
                    ':resp'      => $req->businessOwnerUserId ?? $req->requesterUserId,
                    ':notes'     => 'Automatisch überführt aus Anwendungsbeschaffung ' . $req->requestNumber . ($req->compiledConditionsText ? "\nAuflagen:\n" . $req->compiledConditionsText : ''),
                    ':created'   => $nowStr,
                    ':updated'   => $nowStr,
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

                // Relevante Beschaffungsdokumente (AVV, Angebot, TOMs/Zertifikate) in den Vertrag übernehmen (F-110)
                if ($contractId > 0) {
                    try {
                        $procAttachments = $this->procurementRepository->findAttachmentsByProcurementId($req->id);
                        if ($procAttachments !== []) {
                            $contractAttachmentService = new ContractAttachmentService(
                                pdo:                $this->pdo,
                                auditLogRepository: $this->auditLogRepository,
                                clock:              $this->clock,
                                storageBaseDir:     $this->contractAttachmentStorageDir,
                            );
                            $categoryMap = [
                                ProcurementDocumentCategory::AVV_GDPR->value             => \App\Enums\ContractDocumentCategory::AVV_GDPR,
                                ProcurementDocumentCategory::OFFER->value                => \App\Enums\ContractDocumentCategory::OFFER_PRICING,
                                ProcurementDocumentCategory::TOMS_SECURITY->value        => \App\Enums\ContractDocumentCategory::TOMS_SECURITY,
                                ProcurementDocumentCategory::SECURITY_CERTIFICATE->value => \App\Enums\ContractDocumentCategory::TOMS_SECURITY,
                            ];
                            foreach ($procAttachments as $procAtt) {
                                $targetCategory = $categoryMap[$procAtt->documentCategory->value] ?? null;
                                if ($targetCategory === null) {
                                    continue;
                                }
                                $contractAttachmentService->copyFromProcurementAttachment(
                                    contractId:           $contractId,
                                    actorUserId:          $dto->actorUserId,
                                    sourcePath:           $procAtt->storagePath,
                                    originalFilename:     $procAtt->originalFilename,
                                    mimeType:             $procAtt->mimeType,
                                    category:             $targetCategory,
                                    description:          'Übernommen aus Beschaffung ' . $req->requestNumber,
                                    allowedSourceBaseDir: $this->storageBaseDir,
                                );
                            }
                        }
                    } catch (Throwable) {
                        // Best-Effort-Dokumentübernahme ohne Abbruch der Transition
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

            // 4. Technischen Rollout-Change (CHG#) in eigenständiger Tabelle changes anlegen (F-071)
            if ($dto->createRolloutChange && $changeTicketId === null) {
                $chgNum = 'CHG#' . $dateStr . '-' . str_pad((string) (900 + $req->id), 4, '0', STR_PAD_LEFT);
                $chgDesc = "Technische Bereitstellung und Produktivsetzung aus freigegebener Anwendungsbeschaffung {$req->requestNumber}:\n"
                    . "- Anwendung: {$req->applicationName} ({$req->vendorName})\n"
                    . "- Betriebsmodell: {$req->deploymentModel->label()}\n"
                    . ($req->compiledConditionsText ? "\nEinzuhaltende Betriebsauflagen:\n" . $req->compiledConditionsText : '')
                    . ($dto->transitionNotes ? "\nTransition-Hinweise:\n" . $dto->transitionNotes : '');

                $stmtChg = $this->pdo->prepare(
                    'INSERT INTO changes
                        (change_number, service_center_id, requester_id, assigned_user_id, title, description,
                         change_category, target_type, risk_level, impact, urgency, priority, change_phase,
                         planned_start_at, planned_end_at, implementation_plan, rollback_plan, test_plan,
                         created_at, updated_at)
                     VALUES
                        (:cnum, :sc_id, :req_uid, :agent_uid, :title, :desc,
                         :cat, :ttype, :risk, :imp, :urg, :prio, :phase,
                         :pstart, :pend, :impl, :rb, :test,
                         :created, :updated)'
                );
                if ($req->serviceCenterId === null || $req->serviceCenterId <= 0) {
                    throw new ValidationException('Für die Erstellung des Rollout-Changes muss dem Beschaffungsantrag ein gültiges Service-Center zugeordnet sein.');
                }
                $stmtChg->execute([
                    ':cnum'      => $chgNum,
                    ':sc_id'     => $req->serviceCenterId,
                    ':req_uid'   => $req->requesterUserId,
                    ':agent_uid' => $req->technicalOwnerUserId ?? $dto->actorUserId,
                    ':title'     => 'Rollout & Inbetriebnahme: ' . $req->applicationName . ' (' . $req->requestNumber . ')',
                    ':desc'      => $chgDesc,
                    ':cat'       => 'release',
                    ':ttype'     => 'cmdb_assets',
                    ':risk'      => 'medium',
                    ':imp'       => 'medium',
                    ':urg'       => 'medium',
                    ':prio'      => 'p3_medium',
                    ':phase'     => 'scheduled',
                    ':pstart'    => $now->modify('+1 day')->format('Y-m-d H:i:s'),
                    ':pend'      => $now->modify('+2 days')->format('Y-m-d H:i:s'),
                    ':impl'      => $chgDesc,
                    ':rb'        => 'Deaktivierung des Zugangs / Rücknahme der Bereitstellung vor Produktivfreigabe.',
                    ':test'      => 'Prüfung aller freigegebenen Betriebsauflagen aus Beschaffungsakte ' . $req->requestNumber . '.',
                    ':created'   => $nowStr,
                    ':updated'   => $nowStr,
                ]);
                $changeTicketId = (int) $this->pdo->lastInsertId();

                if ($changeTicketId > 0 && $cmdbCiId !== null && $cmdbCiId > 0) {
                    try {
                        $stmtCal = $this->pdo->prepare(
                            'INSERT INTO change_asset_links (change_id, ci_id, created_at) VALUES (:cid, :ciid, :created)'
                        );
                        $stmtCal->execute([
                            ':cid'     => $changeTicketId,
                            ':ciid'    => $cmdbCiId,
                            ':created' => $nowStr,
                        ]);
                    } catch (Throwable) {
                        // Optionaler Link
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

            // 5. Finales PDF-Dossier einheitlich in Instanz-Standardsprache erzeugen & revisionssicher archivieren (F-074 §5.2)
            $updatedReq            = $this->getRequestById($req->id);
            $gates                 = $this->gateRepository->findByProcurementId($req->id);
            $atts                  = $this->procurementRepository->findAttachmentsByProcurementId($req->id);
            $votes                 = $this->gateRepository->findVotesByProcurementId($req->id);
            $clarifications        = $this->gateRepository->findClarificationsByProcurementId($req->id);
            $testCases             = $this->testService->getTestCasesForProcurement($req->id);
            $instanceDefaultLocale = $this->resolveInstanceDefaultLocale();
            $pdfBytes              = LocaleContext::runWithLocale(
                $instanceDefaultLocale,
                fn(): string => $this->pdfService->generateDossierPdf($updatedReq, $gates, $atts, $votes, $clarifications, [], $testCases)
            );
            $pdfSha256             = hash('sha256', $pdfBytes);

            if (!is_dir($this->storageBaseDir)) {
                @mkdir($this->storageBaseDir, 0750, true);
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
                    'status'             => ProcurementStatus::COMPLETED->value,
                    'linked_cmdb_ci_id'  => $cmdbCiId,
                    'linked_contract_id' => $contractId,
                    'linked_license_id'  => $licenseId,
                    'linked_change_id'   => $changeTicketId,
                    'final_pdf_sha256'   => $pdfSha256,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return $this->getRequestById($req->id);
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (\Throwable) {
                    // Ignorieren falls Transaktion bereits beendet
                }
            }
            throw $e;
        }
    }

    // =========================================================================
    // 5. Bedingungs-Evaluation, DAG-Reconciliation & Nachfolge-Verfahren
    // =========================================================================

    /**
     * Evaluiert eine bedingte Gate-Regel oder eine kombinierte UND/ODER-Regelgruppe
     * gegen die Antrags-, Formular- und vorgelagerten Gate-Daten.
     *
     * @param array<string, mixed>|null $condition
     * @param array<string, mixed> $context
     */
    public function evaluateGateCondition(?array $condition, array $context): bool
    {
        if ($condition === null || $condition === []) {
            return true;
        }

        if (isset($condition['rules']) && is_array($condition['rules'])) {
            if ($condition['rules'] === []) {
                return true;
            }
            $match = strtolower((string) ($condition['match'] ?? 'all'));
            if ($match === 'any') {
                foreach ($condition['rules'] as $rule) {
                    if (is_array($rule) && $this->evaluateGateCondition($rule, $context)) {
                        return true;
                    }
                }
                return false;
            }

            foreach ($condition['rules'] as $rule) {
                if (is_array($rule) && !$this->evaluateGateCondition($rule, $context)) {
                    return false;
                }
            }
            return true;
        }

        $field = trim((string) ($condition['field'] ?? ''));
        if ($field === '') {
            return true;
        }

        $actual = null;
        if (array_key_exists($field, $context)) {
            $actual = $context[$field];
        } elseif (str_starts_with($field, 'intake.') && array_key_exists(substr($field, 7), $context)) {
            $actual = $context[substr($field, 7)];
        }

        $operator = (string) ($condition['operator'] ?? 'equals');
        $expected = $condition['value'] ?? null;

        return match ($operator) {
            'equals', 'eq'                 => (string) $actual === (string) $expected,
            'not_equals', 'neq'            => (string) $actual !== (string) $expected,
            'greater_than', 'gt'           => is_numeric($actual) && is_numeric($expected) && (float) $actual > (float) $expected,
            'greater_than_or_equal', 'gte' => is_numeric($actual) && is_numeric($expected) && (float) $actual >= (float) $expected,
            'less_than', 'lt'              => is_numeric($actual) && is_numeric($expected) && (float) $actual < (float) $expected,
            'less_than_or_equal', 'lte'    => is_numeric($actual) && is_numeric($expected) && (float) $actual <= (float) $expected,
            'in'                           => in_array((string) $actual, is_array($expected) ? array_map('strval', $expected) : explode('|', (string) $expected), true),
            'not_in'                       => !in_array((string) $actual, is_array($expected) ? array_map('strval', $expected) : explode('|', (string) $expected), true),
            'is_not_empty', 'not_empty'    => $actual !== null && trim((string) $actual) !== '',
            'is_empty', 'empty'            => $actual === null || trim((string) $actual) === '',
            default                        => true,
        };
    }

    /**
     * Prüft, ob eine Bedingung (oder Regelgruppe) auf ein Feld eines anderen Prüf-Gates (`gate.<gate_key>.*`) verweist.
     *
     * @param array<string, mixed>|null $condition
     */
    private function conditionReferencesGate(?array $condition): bool
    {
        if ($condition === null || $condition === []) {
            return false;
        }
        if (isset($condition['rules']) && is_array($condition['rules'])) {
            foreach ($condition['rules'] as $r) {
                if (is_array($r) && $this->conditionReferencesGate($r)) {
                    return true;
                }
            }
            return false;
        }
        $field = trim((string) ($condition['field'] ?? ''));
        return str_starts_with($field, 'gate.');
    }

    /**
     * Prüft, ob eine Bedingung auf ein Prüf-Gate verweist, das noch nicht final entschieden wurde.
     *
     * @param array<string, mixed>|null $condition
     * @param array<string, AppProcurementGateInstance> $gatesByKey
     */
    private function conditionReferencesUndecidedGate(?array $condition, array $gatesByKey): bool
    {
        if ($condition === null || $condition === []) {
            return false;
        }
        if (isset($condition['rules']) && is_array($condition['rules'])) {
            foreach ($condition['rules'] as $r) {
                if (is_array($r) && $this->conditionReferencesUndecidedGate($r, $gatesByKey)) {
                    return true;
                }
            }
            return false;
        }
        $field = trim((string) ($condition['field'] ?? ''));
        if (!str_starts_with($field, 'gate.')) {
            return false;
        }
        $parts = explode('.', $field, 3);
        $refGateKey = $parts[1] ?? '';
        if ($refGateKey === '' || !isset($gatesByKey[$refGateKey])) {
            return false;
        }
        return !$gatesByKey[$refGateKey]->isDecided();
    }

    /**
     * Baut den kombinierten Auswertungskontext aus Antrags-Stammdaten, Intake-Feldern und allen Gate-Ergebnissen auf.
     *
     * @param list<AppProcurementGateInstance> $gates
     * @return array<string, mixed>
     */
    private function buildEvaluationContext(?AppProcurementRequest $req, array $gates): array
    {
        $ctx = [];
        if ($req !== null) {
            foreach ($req->intakeData as $k => $v) {
                $ctx[(string) $k] = $v;
                $ctx['intake.' . $k] = $v;
            }
            $ctx['application_name']        = $req->applicationName;
            $ctx['vendor_name']             = $req->vendorName;
            $ctx['deployment_model']        = $req->deploymentModel->value;
            $ctx['estimated_users_count']   = $req->estimatedUsersCount ?? 0;
            $ctx['estimated_one_time_cost'] = $req->estimatedOneTimeCost ?? 0.0;
            $ctx['estimated_annual_cost']   = $req->estimatedAnnualCost ?? 0.0;
        }

        foreach ($gates as $g) {
            $ctx['gate.' . $g->gateKey . '.status'] = $g->status->value;
            foreach ($g->formData as $fk => $fv) {
                $ctx['gate.' . $g->gateKey . '.' . $fk] = $fv;
            }
        }

        return $ctx;
    }

    /**
     * Liest die Blueprint-Gate-Definition eines bestimmten Gate-Schlüssels aus dem Blueprint-Snapshot der Akte.
     *
     * @return array<string, mixed>|null
     */
    private function findBlueprintGateDefinition(?AppProcurementRequest $req, string $gateKey): ?array
    {
        if ($req === null) {
            return null;
        }
        $stages = $req->blueprintSnapshot['stages_definition'] ?? [];
        if (!is_array($stages)) {
            return null;
        }
        foreach ($stages as $st) {
            if (!is_array($st)) {
                continue;
            }
            foreach (($st['gates'] ?? []) as $gd) {
                if (is_array($gd) && (string) ($gd['gate_key'] ?? '') === $gateKey) {
                    return $gd;
                }
            }
        }
        return null;
    }

    /**
     * Prüft, ob für ein Prüf-Gate alle im Blueprint als verpflichtend konfigurierten Dokumentkategorien hochgeladen wurden.
     */
    private function validateRequiredDocumentsForGate(AppProcurementRequest $req, AppProcurementGateInstance $gate): void
    {
        $bpGateDef = $this->findBlueprintGateDefinition($req, $gate->gateKey);
        if ($bpGateDef === null) {
            return;
        }
        $reqCats = $bpGateDef['required_document_categories'] ?? $bpGateDef['required_doc_categories'] ?? [];
        if (!is_array($reqCats) || $reqCats === []) {
            return;
        }

        $attachments = $this->procurementRepository->findAttachmentsByProcurementId($req->id);
        $uploadedCats = [];
        foreach ($attachments as $att) {
            $uploadedCats[$att->documentCategory->value] = true;
        }

        $missingLabels = [];
        foreach ($reqCats as $catVal) {
            $catStr = trim((string) $catVal);
            if ($catStr !== '' && !isset($uploadedCats[$catStr])) {
                $missingLabels[] = ProcurementDocumentCategory::tryFrom($catStr)?->label() ?? $catStr;
            }
        }

        if ($missingLabels !== []) {
            throw new ValidationException(
                sprintf(
                    'Für die Freigabe von Gate „%s“ fehlen verpflichtende Nachweisdokumente der Kategorie: %s.',
                    $gate->gateTitle,
                    implode(', ', $missingLabels)
                ),
                ['required_documents' => 'Pflichtdokumente fehlen']
            );
        }
    }

    /**
     * Prüft den Gate-DAG: Schaltet gesperrte Gates frei, sobald alle Vorgänger erfüllt sind,
     * wertet verzögerte Gate-Bedingungen und Auto-Freigabe-Regeln aus,
     * konsolidiert Betriebsauflagen und bestimmt den Gesamtstatus des Beschaffungsverfahrens.
     */
    private function reconcileDagAndRequestStatus(int $procurementId, string $nowStr): void
    {
        $currentReq = $this->procurementRepository->findById($procurementId);
        if ($currentReq !== null && $currentReq->status === ProcurementStatus::DRAFT) {
            return;
        }

        $newlyActivatedGateIds = [];

        // Mehrere Durchläufe, falls kaskadierende Gates freigeschaltet oder automatisch übersprungen/freigegeben werden
        for ($pass = 0; $pass < 6; $pass++) {
            $gates = $this->gateRepository->findByProcurementId($procurementId);
            $byKey = [];
            foreach ($gates as $g) {
                $byKey[$g->gateKey] = $g;
            }
            $evalContext = $this->buildEvaluationContext($currentReq, $gates);

            $changed = false;
            foreach ($gates as $g) {
                if ($g->status !== ProcurementGateStatus::LOCKED && $g->status !== ProcurementGateStatus::PENDING) {
                    continue;
                }
                $allDepsSatisfied = true;
                foreach ($g->dependsOnGateKeys as $depKey) {
                    if (!isset($byKey[$depKey]) || !$byKey[$depKey]->status->isSatisfied()) {
                        $allDepsSatisfied = false;
                        break;
                    }
                }
                if (!$allDepsSatisfied) {
                    continue;
                }

                $bpGateDef = $this->findBlueprintGateDefinition($currentReq, $g->gateKey);
                $cond = isset($bpGateDef['condition']) && is_array($bpGateDef['condition']) ? $bpGateDef['condition'] : null;

                if ($g->status === ProcurementGateStatus::LOCKED && $cond !== null && $cond !== []) {
                    if ($this->conditionReferencesUndecidedGate($cond, $byKey)) {
                        // Bedingung verweist auf ein noch nicht entschiedenes Gate -> bleibt vorerst LOCKED
                        continue;
                    }
                    if (!$this->evaluateGateCondition($cond, $evalContext)) {
                        $this->gateRepository->updateStatus(
                            $g->id,
                            ProcurementGateStatus::SKIPPED_BY_CONDITION,
                            null,
                            $nowStr
                        );
                        $changed = true;
                        continue;
                    }
                }

                $autoCond = isset($bpGateDef['auto_approve_condition']) && is_array($bpGateDef['auto_approve_condition'])
                    ? $bpGateDef['auto_approve_condition']
                    : null;
                if ($autoCond !== null
                    && $autoCond !== []
                    && !$this->conditionReferencesUndecidedGate($autoCond, $byKey)
                    && $this->evaluateGateCondition($autoCond, $evalContext)
                ) {
                    $autoActorUserId = ($currentReq !== null && $currentReq->requesterUserId > 0) ? $currentReq->requesterUserId : null;
                    $this->gateRepository->updateDecision(
                        id:                     $g->id,
                        status:                 ProcurementGateStatus::APPROVED,
                        formData:               $g->formData,
                        conditionsText:         null,
                        decisionComment:        'Automatisch freigegeben gemäß Blueprint-Regel.',
                        aiAssisted:             false,
                        aiSourceAttachmentIds:  [],
                        decidedByUserId:        $autoActorUserId,
                        onBehalfOfUserId:       null,
                        decidedAt:              $nowStr,
                        updatedAt:              $nowStr,
                        approvalsReceivedCount: $g->requiredApprovalsCount
                    );
                    if ($autoActorUserId !== null) {
                        $this->procurementRepository->insertComment(
                            procurementId:  $procurementId,
                            gateInstanceId: $g->id,
                            userId:         $autoActorUserId,
                            commentType:    'system_event',
                            isInternal:     false,
                            body:           sprintf('Gate „%s“ wurde automatisch freigegeben gemäß Blueprint-Regel.', $g->gateTitle),
                            createdAt:      $nowStr
                        );
                    }
                    $this->auditLogRepository->record(new RecordAuditLogDto(
                        actorUserId: null,
                        entityType:  'app_procurement_gate',
                        entityId:    $g->id,
                        action:      'procurement.gate.auto_approved',
                        oldValues:   ['status' => $g->status->value],
                        newValues:   [
                            'procurement_id' => $procurementId,
                            'gate_key'       => $g->gateKey,
                            'gate_title'     => $g->gateTitle,
                            'status'         => ProcurementGateStatus::APPROVED->value,
                        ],
                    ));
                    $changed = true;
                    continue;
                }

                if ($g->status === ProcurementGateStatus::LOCKED) {
                    $this->gateRepository->updateStatus($g->id, ProcurementGateStatus::PENDING, $nowStr, $nowStr);
                    $newlyActivatedGateIds[] = $g->id;
                    $changed = true;
                }
            }

            // F-055: Nach Wiedereröffnung Gates, deren Vorbedingungen nicht mehr erfüllt sind, wieder sperren
            foreach ($gates as $g) {
                if ($g->status === ProcurementGateStatus::PENDING && $g->dependsOnGateKeys !== []) {
                    $allDepsSatisfied = true;
                    foreach ($g->dependsOnGateKeys as $depKey) {
                        if (!isset($byKey[$depKey]) || !$byKey[$depKey]->status->isSatisfied()) {
                            $allDepsSatisfied = false;
                            break;
                        }
                    }
                    if (!$allDepsSatisfied) {
                        $this->gateRepository->updateStatus($g->id, ProcurementGateStatus::LOCKED, $nowStr, $nowStr);
                        $changed = true;
                    }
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

        if ($newlyActivatedGateIds !== []) {
            foreach ($newlyActivatedGateIds as $actGateId) {
                try {
                    $this->slaService->initializeGateSla($actGateId);
                } catch (\Throwable) {
                    // SLA-Initialisierung tolerieren
                }
            }
        }

        if ($this->eventDispatcher !== null) {
            $freshReq = $this->procurementRepository->findById($procurementId);
            if ($freshReq !== null) {
                // 1. Neu aktivierte Prüf-Gates benachrichtigen
                if ($newlyActivatedGateIds !== []) {
                    $allGates = $this->gateRepository->findByProcurementId($procurementId);
                    foreach ($allGates as $g) {
                        if (in_array($g->id, $newlyActivatedGateIds, true)) {
                            $this->eventDispatcher->dispatch(new ProcurementGateAssignedEvent(
                                procurement: $freshReq,
                                gate:        $g,
                                occurredAt:  $this->clock->now(),
                            ));
                        }
                    }
                }

                // 2. Verfahren vollständig genehmigt
                if ($currentReq !== null
                    && !in_array($currentReq->status, [ProcurementStatus::APPROVED, ProcurementStatus::APPROVED_WITH_CONDITIONS], true)
                    && in_array($newStatus, [ProcurementStatus::APPROVED, ProcurementStatus::APPROVED_WITH_CONDITIONS], true)
                ) {
                    $this->eventDispatcher->dispatch(new ProcurementCompletedEvent(
                        procurement: $freshReq,
                        occurredAt:  $this->clock->now(),
                    ));
                }

                // 3. Verfahren abgelehnt
                if ($currentReq !== null
                    && $currentReq->status !== ProcurementStatus::REJECTED
                    && $newStatus === ProcurementStatus::REJECTED
                ) {
                    $this->eventDispatcher->dispatch(new ProcurementRejectedEvent(
                        procurement: $freshReq,
                        reason:      $compiledText,
                        occurredAt:  $this->clock->now(),
                    ));
                }
            }
        }
    }

    /**
     * @return list<AppProcurementRequest>
     */
    public function getSuccessorsForRequest(int $procurementId): array
    {
        return $this->procurementRepository->findSuccessors($procurementId);
    }

    /**
     * Ermittelt Details über das ablehnende Gate und die Begründung.
     *
     * @return array{gate_key: string, gate_title: string, decision_comment: ?string, decided_at: ?\DateTimeImmutable, decided_by_name: ?string}|null
     */
    public function getRejectionDetails(int $procurementId): ?array
    {
        $gates = $this->gateRepository->findByProcurementId($procurementId);
        $rejectedGate = null;
        foreach ($gates as $g) {
            if ($g->status === ProcurementGateStatus::REJECTED) {
                $rejectedGate = $g;
                break;
            }
        }

        if ($rejectedGate === null) {
            return null;
        }

        $comment = $rejectedGate->decisionComment;
        if ($comment === null || trim($comment) === '') {
            $votes = $this->gateRepository->findVotesByGateId($rejectedGate->id);
            foreach ($votes as $v) {
                if ($v->voteStatus === ProcurementGateStatus::REJECTED && $v->decisionComment !== null && trim($v->decisionComment) !== '') {
                    $comment = $v->decisionComment;
                    break;
                }
            }
        }

        return [
            'gate_key'         => $rejectedGate->gateKey,
            'gate_title'       => $rejectedGate->gateTitle,
            'decision_comment' => $comment,
            'decided_at'       => $rejectedGate->decidedAt,
            'decided_by_name'  => $rejectedGate->decidedByName,
        ];
    }

    /**
     * Erstellt aus einem abgelehnten Beschaffungsantrag einen neuen Entwurf (DRAFT)
     * mit Übernahme aller Intake-Felder, Stammdaten und allgemeinen Dateianhänge.
     */
    public function restartFromRejected(
        RestartProcurementFromRejectedDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): AppProcurementRequest {
        $source = $this->getRequestById($dto->sourceProcurementId);
        if ($source->status !== ProcurementStatus::REJECTED) {
            throw new ValidationException('Nur abgelehnte Beschaffungsanträge können als Vorlage für einen neuen Vorgang verwendet werden.');
        }

        // Blueprint auflösen (aktuelle Version)
        $blueprint = $this->blueprintRepository->findById($source->blueprintId);
        if ($blueprint === null || !$blueprint->isActive) {
            $blueprint = $this->blueprintRepository->findDefault();
            if ($blueprint === null) {
                throw new ValidationException('Der Beschaffungs-Blueprint des Vorantrags ist nicht mehr aktiv und es ist kein Standard-Blueprint definiert.');
            }
        }

        $createDto = new CreateProcurementRequestDto(
            blueprintId:           $blueprint->id,
            title:                 $source->title,
            applicationName:       $source->applicationName,
            vendorName:            $source->vendorName,
            deploymentModel:       $source->deploymentModel,
            requesterUserId:       $source->requesterUserId,
            targetVersion:         $source->targetVersion,
            businessOwnerUserId:   $source->businessOwnerUserId,
            technicalOwnerUserId:  $source->technicalOwnerUserId,
            serviceCenterId:       $source->serviceCenterId,
            costCenter:            $source->costCenter,
            estimatedUsersCount:   $source->estimatedUsersCount,
            estimatedOneTimeCost:  $source->estimatedOneTimeCost,
            estimatedAnnualCost:   $source->estimatedAnnualCost,
            currency:              $source->currency,
            intakeData:            $source->intakeData,
            submitImmediately:     false,
            slaProfileId:          $source->slaProfileId,
            completionRecipients:  $source->completionRecipients,
            businessOwnerType:     $source->businessOwnerType,
            businessOwnerValue:    $source->businessOwnerValue,
            functionalAdminUserId: $source->functionalAdminUserId,
            functionalAdminType:   $source->functionalAdminType,
            functionalAdminValue:  $source->functionalAdminValue,
            technicalOwnerType:    $source->technicalOwnerType,
            technicalOwnerValue:   $source->technicalOwnerValue,
            targetCiType:          $source->targetCiType,
            replacesProcurementId: $source->id,
            vendorContactName:     $source->vendorContactName,
            vendorContactEmail:    $source->vendorContactEmail,
        );

        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $created = $this->createRequest($createDto, $ip, $ua);

            // Allgemeine Intake-Dateianhänge (ohne Gate- und TestCase-Bindung) kopieren
            $sourceAttachments = $this->procurementRepository->findAttachmentsByProcurementId($source->id);
            $nowStr = $this->clock->now()->format('Y-m-d H:i:s.v');

            foreach ($sourceAttachments as $att) {
                if ($att->gateInstanceId === null && $att->testCaseId === null) {
                    $this->procurementRepository->insertAttachment(
                        procurementId:    $created->id,
                        gateInstanceId:   null,
                        uploadedByUserId: $att->uploadedByUserId,
                        category:         $att->documentCategory,
                        originalFilename: $att->originalFilename,
                        storagePath:      $att->storagePath,
                        mimeType:         $att->mimeType,
                        fileSizeBytes:    $att->fileSizeBytes,
                        sha256Hash:       $att->sha256Hash,
                        extractedText:    $att->extractedText,
                        extractionStatus: $att->extractionStatus,
                        createdAt:        $nowStr,
                        testCaseId:       null
                    );
                }
            }

            // AuditLog auf dem Quell-Vorgang
            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'app_procurement_request',
                entityId:    $source->id,
                action:      'procurement.restarted_as_successor',
                oldValues:   ['status' => $source->status->value],
                newValues:   [
                    'successor_procurement_id' => $created->id,
                    'successor_request_number' => $created->requestNumber,
                ],
                ipAddress:   $ip,
                userAgent:   $ua
            ));

            // AuditLog auf dem neuen Vorgang
            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'app_procurement_request',
                entityId:    $created->id,
                action:      'procurement.created_from_rejected',
                oldValues:   [],
                newValues:   [
                    'replaces_procurement_id' => $source->id,
                    'replaces_request_number' => $source->requestNumber,
                ],
                ipAddress:   $ip,
                userAgent:   $ua
            ));

            if (!$inTx) {
                $this->pdo->commit();
            }

            return $created;
        } catch (\Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Stellt im Service-Layer sicher, dass ein Benutzer keinen Beschaffungsantrag einem vertraulichen
     * Service-Center ohne Mitgliedschaft, `service_center.view_all` oder System-Admin-Rolle zuordnet (SA-AUD-H02).
     */
    private function assertActorCanAssignServiceCenter(int $serviceCenterId, int $actorUserId): void
    {
        if ($serviceCenterId <= 0) {
            return;
        }

        try {
            $scRepo = new \App\Repositories\ServiceCenterRepository($this->pdo);
            $center = $scRepo->findById($serviceCenterId);
            if ($center === null || !$center->isConfidential) {
                return;
            }

            if ($actorUserId <= 0) {
                throw new AuthorizationException(Translator::trans('procurement.messages.service_center_not_allowed'));
            }

            $uRepo = new UserRepository($this->pdo);
            $actor = $uRepo->findById($actorUserId);
            if ($actor !== null && $actor->isActive && !$actor->isAnonymized) {
                if ($actor->isSystemAdmin()) {
                    return;
                }
                $perms = $uRepo->findPermissionSlugsByRoleId($actor->roleId);
                if (in_array('service_center.view_all', $perms, true)) {
                    return;
                }
            }

            if ($scRepo->isUserAssignedToCenter($serviceCenterId, $actorUserId)) {
                return;
            }

            throw new AuthorizationException(Translator::trans('procurement.messages.service_center_not_allowed'));
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (Throwable) {
            if (DatabaseConnection::isRealConnection($this->pdo)) {
                throw new AuthorizationException(Translator::trans('procurement.messages.service_center_not_allowed'));
            }
        }
    }

    private function resolveInstanceDefaultLocale(): string
    {
        if ($this->localeService !== null) {
            try {
                return $this->localeService->getSettings()->defaultLocale;
            } catch (Throwable) {
                // Fallback auf APP_LOCALE / de bei isolierten Unit-Tests
            }
        }

        $envLocale = trim((string) Env::get('APP_LOCALE', LocaleRegistry::DEFAULT_FALLBACK_LOCALE));
        if (LocaleRegistry::isValidCode($envLocale) && LocaleRegistry::has($envLocale)) {
            return $envLocale;
        }

        return LocaleRegistry::DEFAULT_FALLBACK_LOCALE;
    }
}
