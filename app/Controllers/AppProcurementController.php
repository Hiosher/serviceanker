<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\Procurement\AddProcurementCommentDto;
use App\DTOs\Procurement\AnswerClarificationDto;
use App\DTOs\Procurement\CreateProcurementRequestDto;
use App\DTOs\Procurement\ExecuteProcurementTransitionDto;
use App\DTOs\Procurement\InsertAdhocGateDto;
use App\DTOs\Procurement\ReassignProcurementGateDto;
use App\DTOs\Procurement\ReopenGateDto;
use App\DTOs\Procurement\RequestClarificationDto;
use App\DTOs\Procurement\RestartProcurementFromRejectedDto;
use App\DTOs\Procurement\SendProcurementEmailDto;
use App\DTOs\Procurement\SubmitGateDecisionDto;
use App\DTOs\Procurement\DelegateProcurementTestGateDto;
use App\DTOs\Procurement\SaveProcurementTestCaseDto;
use App\DTOs\Procurement\SubmitGateVoteDto;
use App\DTOs\Procurement\UpdateProcurementRequestDto;
use App\DTOs\Procurement\UploadProcurementAttachmentDto;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\EmailRecipientType;
use App\Enums\ProcurementDocumentCategory;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Enums\ProcurementTestStatus;
use App\Enums\SystemModule;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Repositories\AppProcurementEmailRepository;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\AppProcurementRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\IrmRepository;
use App\Repositories\MailAccountRepository;
use App\Repositories\MailCenterProfileRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\UserRepository;
use App\Services\AppProcurementAccessService;
use App\Services\AppProcurementAiAssistantService;
use App\Services\AppProcurementBlueprintService;
use App\Services\AppProcurementPdfService;
use App\Services\AppProcurementService;
use App\Services\AppProcurementTestService;
use App\Services\ModuleManagementService;
use App\Services\ProcurementEmailService;
use App\Services\SmtpQueueService;
use PDO;
use Throwable;

final readonly class AppProcurementController
{
    private AppProcurementService $procurementService;
    private AppProcurementBlueprintService $blueprintService;
    private AppProcurementAiAssistantService $aiAssistantService;
    private AppProcurementPdfService $pdfService;
    private AppProcurementTestService $testService;
    private AppProcurementRepository $procurementRepository;
    private UserRepository $userRepository;
    private ServiceCenterRepository $serviceCenterRepository;
    private IrmRepository $irmRepository;
    private RoleRepository $roleRepository;
    private ModuleManagementService $moduleManagementService;
    private AppProcurementAccessService $accessService;
    private ProcurementEmailService $emailService;

    public function __construct(
        ?AppProcurementService $procurementService = null,
        ?AppProcurementBlueprintService $blueprintService = null,
        ?AppProcurementAiAssistantService $aiAssistantService = null,
        ?AppProcurementPdfService $pdfService = null,
        ?AppProcurementTestService $testService = null,
        ?AppProcurementRepository $procurementRepository = null,
        ?UserRepository $userRepository = null,
        ?ServiceCenterRepository $serviceCenterRepository = null,
        ?IrmRepository $irmRepository = null,
        ?RoleRepository $roleRepository = null,
        ?ModuleManagementService $moduleManagementService = null,
        ?AppProcurementAccessService $accessService = null,
        ?ProcurementEmailService $emailService = null,
    ) {
        $pdo = null;
        try {
            $pdo = Database::getConnection();
        } catch (Throwable) {
            $pdo = new class extends PDO { public function __construct() {} };
        }

        $this->procurementService      = $procurementService ?? new AppProcurementService($pdo);
        $this->blueprintService        = $blueprintService ?? new AppProcurementBlueprintService($pdo);
        $this->aiAssistantService      = $aiAssistantService ?? new AppProcurementAiAssistantService($pdo);
        $this->pdfService              = $pdfService ?? new AppProcurementPdfService();
        $this->testService             = $testService ?? $this->procurementService->getTestService();
        $this->procurementRepository   = $procurementRepository ?? new AppProcurementRepository($pdo);
        $this->userRepository          = $userRepository ?? new UserRepository($pdo);
        $this->serviceCenterRepository = $serviceCenterRepository ?? new ServiceCenterRepository($pdo);
        $this->irmRepository           = $irmRepository ?? new IrmRepository($pdo);
        $this->roleRepository          = $roleRepository ?? new RoleRepository($pdo);
        $this->moduleManagementService = $moduleManagementService ?? new ModuleManagementService($pdo);
        $this->accessService           = $accessService ?? new AppProcurementAccessService(
            $pdo,
            $this->userRepository,
            $this->roleRepository,
            $this->serviceCenterRepository,
            $this->irmRepository,
        );
        $this->emailService            = $emailService ?? new ProcurementEmailService(
            pdo:                         $pdo,
            procurementRepository:       $this->procurementRepository,
            gateRepository:              new AppProcurementGateRepository($pdo),
            emailRepository:             new AppProcurementEmailRepository($pdo),
            auditLogRepository:          new AuditLogRepository($pdo),
            smtpQueueService:            new SmtpQueueService(new SlaRepository($pdo), new \App\Core\SystemClock(), new MailAccountRepository($pdo)),
            clock:                       new \App\Core\SystemClock(),
            mailCenterProfileRepository: new MailCenterProfileRepository($pdo),
            mailAccountRepository:       new MailAccountRepository($pdo),
            serviceCenterRepository:     $this->serviceCenterRepository,
            userRepository:              $this->userRepository,
            slaService:                  $this->procurementService->getSlaService(),
        );
    }

    public function index(Request $request): void
    {
        $statusRaw = trim((string) $request->input('status', ''));
        $search    = trim((string) $request->input('q', ''));
        $tab       = trim((string) $request->input('tab', 'all'));

        $accessCtx  = $this->accessService->buildContextFromSession();
        $userId     = $accessCtx->userId;
        $roleSlug   = $accessCtx->roleSlug;
        $canViewAll = $accessCtx->hasViewAllPermission || $accessCtx->hasGlobalGateDecidePermission;

        $pendingCount = $this->procurementService->countPendingForUser($accessCtx);

        $statusFilter      = $statusRaw !== '' ? ProcurementStatus::tryFrom($statusRaw) : null;
        $requesterFilter   = null;
        $pendingForUser    = null;
        $accessibleForUser = null;

        if ($tab === 'pending') {
            $pendingForUser = $accessCtx;
        } elseif ($tab === 'mine') {
            $requesterFilter = $userId;
        } elseif (!$canViewAll) {
            $accessibleForUser = $accessCtx;
        }

        $requests = $this->procurementService->getAllRequests(
            $statusFilter,
            $search !== '' ? $search : null,
            $requesterFilter,
            $pendingForUser,
            $accessibleForUser
        );

        View::render('procurement/index', [
            'pageTitle'        => 'Beschaffung – ServiceAnker',
            'requests'         => $requests,
            'selectedStatus'   => $statusRaw,
            'searchQuery'      => $search,
            'activeTab'        => $tab,
            'pendingCount'     => $pendingCount,
            'statuses'         => ProcurementStatus::cases(),
            'canViewAll'       => $canViewAll,
            'canManageBlueprints' => $roleSlug === 'admin' || Session::hasPermission('procurement.blueprint.manage'),
        ]);
    }

    public function create(Request $request): void
    {
        $blueprints = $this->blueprintService->getAllBlueprints(true);
        $selectedBlueprintId = (int) $request->input('blueprint_id', 0);
        $changeSelection = $request->input('change_blueprint') === '1';

        // Requirement 1: Blueprint-Auswahl als eigener Vorgelagerter Screen, falls mehrere Blueprints und noch keiner gewählt
        if ($selectedBlueprintId <= 0 && count($blueprints) > 1 && !$changeSelection) {
            View::render('procurement/select_blueprint', [
                'pageTitle'  => 'Prozess-Blueprint auswählen – ServiceAnker',
                'blueprints' => $blueprints,
            ]);
            return;
        }

        $activeBlueprint = null;
        if ($selectedBlueprintId > 0) {
            foreach ($blueprints as $bp) {
                if ($bp->id === $selectedBlueprintId) {
                    $activeBlueprint = $bp;
                    break;
                }
            }
        }
        if ($activeBlueprint === null && $blueprints !== []) {
            $activeBlueprint = $blueprints[0];
        }

        $isIrmEnabled = $this->moduleManagementService->isEnabled(SystemModule::IRM);
        $positions = $this->irmRepository->findAllPositions(true);
        $roles = $this->roleRepository->findAll();
        $users = $this->userRepository->findAllActive();
        $serviceCenters = $this->serviceCenterRepository->findAllActive();
        $bpAllowedScIds = $activeBlueprint?->allowedServiceCenterIds ?? [];
        $filteredServiceCenters = array_values(array_filter(
            $serviceCenters,
            static fn($sc): bool => $bpAllowedScIds === [] || in_array((int) $sc->id, $bpAllowedScIds, true)
        ));
        if ($filteredServiceCenters === []) {
            $filteredServiceCenters = $serviceCenters;
        }
        $initialScId = $activeBlueprint?->defaultServiceCenterId ?? ($filteredServiceCenters[0]->id ?? null);
        $aiModuleEnabled = $this->moduleManagementService->isEnabled(SystemModule::AI_ASSISTANT);
        $hasAnyAiServiceCenter = false;
        foreach ($filteredServiceCenters as $sc) {
            if ($sc->aiEnabled) {
                $hasAnyAiServiceCenter = true;
                break;
            }
        }
        $aiAvailable = $aiModuleEnabled && $this->aiAssistantService->isAiAnalysisAvailable($initialScId);

        $governanceSchema = AppProcurementBlueprintService::ensurePermanentGovernanceFields(
            $activeBlueprint !== null ? $activeBlueprint->governanceFormSchema : []
        );

        View::render('procurement/create', [
            'pageTitle'             => 'Neue Beschaffung starten – ServiceAnker',
            'blueprints'            => $blueprints,
            'activeBlueprint'       => $activeBlueprint,
            'governanceSchema'      => $governanceSchema,
            'deploymentModels'      => ApplicationDeploymentModel::cases(),
            'ciTypes'               => \App\Enums\CiType::cases(),
            'documentCategories'    => ProcurementDocumentCategory::cases(),
            'users'                 => $users,
            'serviceCenters'        => $serviceCenters,
            'positions'             => $positions,
            'roles'                 => $roles,
            'isIrmEnabled'          => $isIrmEnabled,
            'aiModuleEnabled'       => $aiModuleEnabled && $hasAnyAiServiceCenter,
            'aiAvailable'           => $aiAvailable,
        ]);
    }

    public function store(Request $request): void
    {
        $blueprintId = 0;
        try {
            $blueprintId  = (int) $request->input('blueprint_id', 0);
            $appName      = trim((string) $request->input('application_name', ''));
            $vendorName   = trim((string) $request->input('vendor_name', ''));
            $version      = trim((string) $request->input('target_version', '')) ?: null;
            $title        = trim((string) $request->input('title', ''));
            $deployStr    = (string) $request->input('deployment_model', 'saas');
            $rawCiType    = trim((string) $request->input('target_ci_type', ''));
            $scId         = (int) $request->input('service_center_id', 0);
            $costCenter   = trim((string) $request->input('cost_center', '')) ?: null;
            $usersCountStr= trim((string) $request->input('estimated_users_count', ''));
            $oneTimeStr   = trim((string) $request->input('estimated_one_time_cost', ''));
            $annualStr    = trim((string) $request->input('estimated_annual_cost', ''));

            $blueprint = $this->blueprintService->getBlueprintById($blueprintId);
            $targetCiType = \App\Enums\CiType::tryFrom($rawCiType)?->value ?? ($blueprint->defaultCiType ?? ($deployStr === 'saas' ? 'cloud_service' : 'software'));

            // Verantwortliche (IRM-Stelle oder System-Rolle) verarbeiten & validieren
            $rawBo = trim((string) $request->input('business_owner', ''));
            $rawFa = trim((string) $request->input('functional_admin', ''));
            $rawTo = trim((string) $request->input('technical_owner', ''));

            $action = (string) $request->input('action', 'submit');
            $submitImmediately = $action !== 'draft' && $request->input('save_as_draft') !== '1';

            $govFieldsByKey = [];
            $effectiveGovSchema = \App\Services\AppProcurementBlueprintService::ensurePermanentGovernanceFields($blueprint->governanceFormSchema);
            foreach ($effectiveGovSchema as $gf) {
                if (is_array($gf) && isset($gf['key'])) {
                    $govFieldsByKey[(string)$gf['key']] = $gf;
                }
            }

            $boField = $govFieldsByKey['business_owner'] ?? null;
            $faField = $govFieldsByKey['functional_admin'] ?? null;
            $toField = $govFieldsByKey['technical_owner'] ?? null;
            $scField = $govFieldsByKey['service_center_id'] ?? null;

            $isBoConfigured = $boField !== null && ($boField['is_active'] ?? true) !== false;
            $isFaConfigured = $faField !== null && ($faField['is_active'] ?? true) !== false;
            $isToConfigured = $toField !== null && ($toField['is_active'] ?? true) !== false;
            $isScConfigured = $scField !== null && ($scField['is_active'] ?? true) !== false;

            $isBoRequired = $isBoConfigured && !empty($boField['required']);
            $isFaRequired = $isFaConfigured && !empty($faField['required']);
            $isToRequired = $isToConfigured && !empty($toField['required']);
            $isScRequired = $isScConfigured && !empty($scField['required']);

            if (!$isScConfigured && $scId <= 0) {
                $scId = $blueprint->defaultServiceCenterId ?? 1;
            }

            if ($submitImmediately) {
                if ($isBoRequired && $rawBo === '') {
                    throw new ValidationException('Bitte wähle eine Person, Stelle oder Rolle für die Anwendungsverantwortung aus.', ['business_owner' => 'Pflichtfeld']);
                }
                if ($isFaRequired && $rawFa === '') {
                    throw new ValidationException('Bitte wähle eine fachliche Administration (Stelle oder Rolle) aus.', ['functional_admin' => 'Pflichtfeld']);
                }
                if ($isToRequired && $rawTo === '') {
                    throw new ValidationException('Bitte wähle eine technische Administration (Stelle oder Rolle) aus.', ['technical_owner' => 'Pflichtfeld']);
                }
                if ($scId <= 0) {
                    throw new ValidationException('Bitte wähle das federführende Service-Center aus.', ['service_center_id' => 'Pflichtfeld']);
                }
                if (!$blueprint->isServiceCenterAllowed($scId)) {
                    throw new ValidationException('Das gewählte Service-Center ist für diesen Beschaffungs-Blueprint nicht zulässig.', ['service_center_id' => 'Nicht zulässiges Service-Center']);
                }

                foreach ($effectiveGovSchema as $gf) {
                    $gKey = (string) ($gf['key'] ?? '');
                    if (!empty($gf['required']) && ($gf['is_active'] ?? true) !== false && !in_array($gKey, ['service_center_id', 'business_owner', 'functional_admin', 'technical_owner'], true)) {
                        if (in_array($gKey, ['cost_center', 'estimated_users_count', 'estimated_one_time_cost', 'estimated_annual_cost'], true)) {
                            $stdVal = match ($gKey) {
                                'cost_center'             => $costCenter,
                                'estimated_users_count'   => $usersCountStr !== '' ? $usersCountStr : null,
                                'estimated_one_time_cost' => $oneTimeStr !== '' ? $oneTimeStr : null,
                                'estimated_annual_cost'   => $annualStr !== '' ? $annualStr : null,
                            };
                            if ($stdVal === null || trim((string) $stdVal) === '') {
                                throw new ValidationException('Bitte fülle das Pflichtfeld „' . ($gf['label'] ?? $gKey) . '“ aus.', [$gKey => 'Pflichtfeld']);
                            }
                        } else {
                            $cVal = $request->input('intake_' . $gKey, null);
                            if ($cVal === null || trim((string) $cVal) === '') {
                                throw new ValidationException('Bitte fülle das Pflichtfeld „' . ($gf['label'] ?? $gKey) . '“ aus.', ['intake_' . $gKey => 'Pflichtfeld']);
                            }
                        }
                    }
                }
            }

            $boParts = explode(':', $rawBo, 2);
            $boType  = count($boParts) === 2 ? $boParts[0] : ($rawBo !== '' ? 'role' : 'role');
            $boValue = count($boParts) === 2 ? $boParts[1] : ($rawBo !== '' ? $rawBo : 'agent');

            $faParts = explode(':', $rawFa, 2);
            $faType  = count($faParts) === 2 ? $faParts[0] : ($rawFa !== '' ? 'role' : 'role');
            $faValue = count($faParts) === 2 ? $faParts[1] : ($rawFa !== '' ? $rawFa : 'agent');

            $toParts = explode(':', $rawTo, 2);
            $toType  = count($toParts) === 2 ? $toParts[0] : ($rawTo !== '' ? 'role' : 'role');
            $toValue = count($toParts) === 2 ? $toParts[1] : ($rawTo !== '' ? $rawTo : 'agent');

            $bOwnerUserId = $boType === 'user' ? (int) $boValue : null;
            $fAdminUserId = $faType === 'user' ? (int) $faValue : null;
            $tOwnerUserId = $toType === 'user' ? (int) $toValue : null;

            // Dynamische Governance-Zusatzfelder & Intake-Felder sammeln
            $intakeData = [];
            $allFieldSchemas = array_merge($blueprint->governanceFormSchema, $blueprint->intakeFormSchema);
            foreach ($allFieldSchemas as $field) {
                $fKey = (string) ($field['key'] ?? '');
                if ($fKey !== '' && !in_array($fKey, ['service_center_id', 'business_owner', 'functional_admin', 'technical_owner', 'cost_center', 'estimated_users_count', 'estimated_one_time_cost', 'estimated_annual_cost'], true)) {
                    $val = $request->input('intake_' . $fKey, null);
                    if ($val !== null && $val !== '') {
                        $intakeData[$fKey] = $val;
                    }
                }
            }

            $actorId = (int) Session::get('user_id', 0);
            if ($actorId <= 0) {
                Response::abort(403, 'Nicht authentifiziert.');
                return;
            }

            $dto = new CreateProcurementRequestDto(
                blueprintId:           $blueprint->id,
                title:                 $title,
                applicationName:       $appName,
                vendorName:            $vendorName,
                targetVersion:         $version,
                deploymentModel:       ApplicationDeploymentModel::tryFrom($deployStr) ?? ApplicationDeploymentModel::SAAS,
                requesterUserId:       $actorId,
                businessOwnerUserId:   $bOwnerUserId,
                functionalAdminUserId: $fAdminUserId,
                technicalOwnerUserId:  $tOwnerUserId,
                serviceCenterId:       $scId > 0 ? $scId : $blueprint->defaultServiceCenterId,
                costCenter:            $costCenter,
                estimatedUsersCount:   $usersCountStr !== '' ? (int) $usersCountStr : null,
                estimatedOneTimeCost:  $oneTimeStr !== '' ? (float) str_replace(',', '.', $oneTimeStr) : null,
                estimatedAnnualCost:   $annualStr !== '' ? (float) str_replace(',', '.', $annualStr) : null,
                currency:              'EUR',
                intakeData:            $intakeData,
                submitImmediately:     $submitImmediately,
                businessOwnerType:     $boType,
                businessOwnerValue:    $boValue,
                functionalAdminType:   $faType,
                functionalAdminValue:  $faValue,
                technicalOwnerType:    $toType,
                technicalOwnerValue:  $toValue,
                targetCiType:         $targetCiType,
                vendorContactName:    trim((string) $request->input('vendor_contact_name', '')) ?: null,
                vendorContactEmail:   trim((string) $request->input('vendor_contact_email', '')) ?: null,
            );

            $created = $this->procurementService->createRequest($dto, $request->ip(), $request->userAgent());

            // Optional mitgelieferte Herstellerunterlage beim Erstantrag speichern
            $file = $request->file('initial_vendor_document');
            if ($file !== null && $file->isValidUpload() && is_file($file->tmpPath)) {
                $docCatStr = (string) $request->input('initial_document_category', 'product_sheet');
                $docCat = ProcurementDocumentCategory::tryFrom($docCatStr) ?? ProcurementDocumentCategory::PRODUCT_SHEET;
                $finfo = new \finfo(FILEINFO_MIME_TYPE);
                $detectedMime = (string) ($finfo->file($file->tmpPath) ?: 'application/octet-stream');
                $this->procurementService->uploadAttachment(
                    new UploadProcurementAttachmentDto(
                        procurementId:    $created->id,
                        gateInstanceId:   null,
                        uploadedByUserId: $actorId,
                        documentCategory: $docCat,
                        originalFilename: $file->originalName !== '' ? $file->originalName : 'unterlage.txt',
                        tmpFilePath:      $file->tmpPath,
                        mimeType:         $detectedMime,
                        fileSizeBytes:    $file->sizeBytes,
                    ),
                    $request->ip(),
                    $request->userAgent()
                );
            }

            $flashMsg = $submitImmediately
                ? "Beschaffungsverfahren {$created->requestNumber} wurde gestartet und zur Service-Center-Triage übergeben."
                : "Entwurf {$created->requestNumber} ({$created->applicationName}) wurde erfolgreich gespeichert.";
            Session::flash('success', $flashMsg);
            Response::redirect('/app-procurement/' . $created->id);
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app-procurement/create' . ($blueprintId > 0 ? '?blueprint_id=' . $blueprintId : ''));
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Anlegen der Beschaffungsakte: ' . $e->getMessage());
            Response::redirect('/app-procurement/create');
        }
    }

    public function edit(Request $request, string $id): void
    {
        try {
            $proc = $this->procurementService->getRequestById((int) $id);
            $actorId = (int) Session::get('user_id', 0);
            $roleSlug = (string) Session::get('role_slug', 'requester');
            if ($actorId <= 0 || ($proc->requesterUserId !== $actorId && $roleSlug !== 'admin' && !Session::hasPermission('procurement.manage'))) {
                Response::abort($request, 403, 'Du bist nicht berechtigt, diesen Beschaffungsentwurf zu bearbeiten.');
            }
            if ($proc->status !== ProcurementStatus::DRAFT) {
                Session::flash('error', 'Bereits eingereichte Anträge können nicht mehr über den Entwurfs-Assistenten bearbeitet werden.');
                Response::redirect('/app-procurement/' . $proc->id);
                return;
            }

            $blueprint = $this->blueprintService->getBlueprintById($proc->blueprintId);
            $blueprints = $this->blueprintService->getAllBlueprints(true);

            $isIrmEnabled = $this->moduleManagementService->isEnabled(SystemModule::IRM);
            $positions = $this->irmRepository->findAllPositions(true);
            $roles = $this->roleRepository->findAll();
            $users = $this->userRepository->findAllActive();
            $serviceCenters = $this->serviceCenterRepository->findAllActive();
            $bpAllowedScIds = $blueprint->allowedServiceCenterIds;
            $filteredServiceCenters = array_values(array_filter(
                $serviceCenters,
                static fn($sc): bool => $bpAllowedScIds === [] || in_array((int) $sc->id, $bpAllowedScIds, true)
            ));
            if ($filteredServiceCenters === []) {
                $filteredServiceCenters = $serviceCenters;
            }
            $effectiveScId = $proc->serviceCenterId ?? $blueprint->defaultServiceCenterId ?? ($filteredServiceCenters[0]->id ?? null);
            $aiModuleEnabled = $this->moduleManagementService->isEnabled(SystemModule::AI_ASSISTANT);
            $hasAnyAiServiceCenter = false;
            foreach ($filteredServiceCenters as $sc) {
                if ($sc->aiEnabled) {
                    $hasAnyAiServiceCenter = true;
                    break;
                }
            }
            $aiAvailable = $aiModuleEnabled && $this->aiAssistantService->isAiAnalysisAvailable($effectiveScId);

            $predecessorProc = null;
            $rejectionDetails = null;
            if ($proc->replacesProcurementId !== null) {
                try {
                    $predecessorProc = $this->procurementService->getRequestById($proc->replacesProcurementId);
                    $rejectionDetails = $this->procurementService->getRejectionDetails($proc->replacesProcurementId);
                } catch (\Throwable) {}
            }

            $governanceSchema = AppProcurementBlueprintService::ensurePermanentGovernanceFields($blueprint->governanceFormSchema);

            View::render('procurement/edit', [
                'pageTitle'          => 'Entwurf bearbeiten: ' . $proc->requestNumber . ' – ServiceAnker',
                'procurement'        => $proc,
                'predecessorProc'    => $predecessorProc,
                'rejectionDetails'   => $rejectionDetails,
                'activeBlueprint'    => $blueprint,
                'governanceSchema'   => $governanceSchema,
                'blueprints'         => $blueprints,
                'deploymentModels'   => ApplicationDeploymentModel::cases(),
                'ciTypes'            => \App\Enums\CiType::cases(),
                'documentCategories' => ProcurementDocumentCategory::cases(),
                'users'              => $users,
                'serviceCenters'     => $serviceCenters,
                'positions'          => $positions,
                'roles'              => $roles,
                'isIrmEnabled'       => $isIrmEnabled,
                'aiModuleEnabled'    => $aiModuleEnabled && $hasAnyAiServiceCenter,
                'aiAvailable'        => $aiAvailable,
            ]);
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app-procurement');
        }
    }

    public function update(Request $request, string $id): void
    {
        try {
            $procId       = (int) $id;
            $appName      = trim((string) $request->input('application_name', ''));
            $vendorName   = trim((string) $request->input('vendor_name', ''));
            $version      = trim((string) $request->input('target_version', '')) ?: null;
            $title        = trim((string) $request->input('title', ''));
            $deployStr    = (string) $request->input('deployment_model', 'saas');
            $rawCiType    = trim((string) $request->input('target_ci_type', ''));
            $scId         = (int) $request->input('service_center_id', 0);
            $costCenter   = trim((string) $request->input('cost_center', '')) ?: null;
            $usersCountStr= trim((string) $request->input('estimated_users_count', ''));
            $oneTimeStr   = trim((string) $request->input('estimated_one_time_cost', ''));
            $annualStr    = trim((string) $request->input('estimated_annual_cost', ''));

            $proc = $this->procurementService->getRequestById($procId);
            $actorId = (int) Session::get('user_id', 0);
            $roleSlug = (string) Session::get('role_slug', 'requester');
            if ($actorId <= 0 || ($proc->requesterUserId !== $actorId && $roleSlug !== 'admin' && !Session::hasPermission('procurement.manage'))) {
                Response::abort($request, 403, 'Du bist nicht berechtigt, diesen Beschaffungsentwurf zu ändern.');
            }
            $blueprint = $this->blueprintService->getBlueprintById($proc->blueprintId);
            $targetCiType = \App\Enums\CiType::tryFrom($rawCiType)?->value ?? ($proc->targetCiType ?? $blueprint->defaultCiType ?? 'software');

            $rawBo = trim((string) $request->input('business_owner', ''));
            $rawFa = trim((string) $request->input('functional_admin', ''));
            $rawTo = trim((string) $request->input('technical_owner', ''));

            $action = (string) $request->input('action', 'draft');
            $submitImmediately = $action === 'submit';

            $govFieldsByKey = [];
            $effectiveGovSchema = \App\Services\AppProcurementBlueprintService::ensurePermanentGovernanceFields($blueprint->governanceFormSchema);
            foreach ($effectiveGovSchema as $gf) {
                if (is_array($gf) && isset($gf['key'])) {
                    $govFieldsByKey[(string)$gf['key']] = $gf;
                }
            }

            $boField = $govFieldsByKey['business_owner'] ?? null;
            $faField = $govFieldsByKey['functional_admin'] ?? null;
            $toField = $govFieldsByKey['technical_owner'] ?? null;
            $scField = $govFieldsByKey['service_center_id'] ?? null;

            $isBoConfigured = $boField !== null && ($boField['is_active'] ?? true) !== false;
            $isFaConfigured = $faField !== null && ($faField['is_active'] ?? true) !== false;
            $isToConfigured = $toField !== null && ($toField['is_active'] ?? true) !== false;
            $isScConfigured = $scField !== null && ($scField['is_active'] ?? true) !== false;

            $isBoRequired = $isBoConfigured && !empty($boField['required']);
            $isFaRequired = $isFaConfigured && !empty($faField['required']);
            $isToRequired = $isToConfigured && !empty($toField['required']);
            $isScRequired = $isScConfigured && !empty($scField['required']);

            if (!$isScConfigured && $scId <= 0) {
                $scId = $proc->serviceCenterId ?? $blueprint->defaultServiceCenterId ?? 1;
            }

            if ($submitImmediately) {
                if ($isBoRequired && $rawBo === '') {
                    throw new ValidationException('Bitte wähle eine Person, Stelle oder Rolle für die Anwendungsverantwortung aus.', ['business_owner' => 'Pflichtfeld']);
                }
                if ($isFaRequired && $rawFa === '') {
                    throw new ValidationException('Bitte wähle eine fachliche Administration (Stelle oder Rolle) aus.', ['functional_admin' => 'Pflichtfeld']);
                }
                if ($isToRequired && $rawTo === '') {
                    throw new ValidationException('Bitte wähle eine technische Administration (Stelle oder Rolle) aus.', ['technical_owner' => 'Pflichtfeld']);
                }
                if ($scId <= 0) {
                    throw new ValidationException('Bitte wähle das federführende Service-Center aus.', ['service_center_id' => 'Pflichtfeld']);
                }
                if (!$blueprint->isServiceCenterAllowed($scId)) {
                    throw new ValidationException('Das gewählte Service-Center ist für diesen Beschaffungs-Blueprint nicht zulässig.', ['service_center_id' => 'Nicht zulässiges Service-Center']);
                }

                foreach ($effectiveGovSchema as $gf) {
                    $gKey = (string) ($gf['key'] ?? '');
                    if (!empty($gf['required']) && ($gf['is_active'] ?? true) !== false && !in_array($gKey, ['service_center_id', 'business_owner', 'functional_admin', 'technical_owner'], true)) {
                        if (in_array($gKey, ['cost_center', 'estimated_users_count', 'estimated_one_time_cost', 'estimated_annual_cost'], true)) {
                            $stdVal = match ($gKey) {
                                'cost_center'             => $costCenter,
                                'estimated_users_count'   => $usersCountStr !== '' ? $usersCountStr : null,
                                'estimated_one_time_cost' => $oneTimeStr !== '' ? $oneTimeStr : null,
                                'estimated_annual_cost'   => $annualStr !== '' ? $annualStr : null,
                            };
                            if ($stdVal === null || trim((string) $stdVal) === '') {
                                throw new ValidationException('Bitte fülle das Pflichtfeld „' . ($gf['label'] ?? $gKey) . '“ aus.', [$gKey => 'Pflichtfeld']);
                            }
                        } else {
                            $cVal = $request->input('intake_' . $gKey, null);
                            if ($cVal === null || trim((string) $cVal) === '') {
                                throw new ValidationException('Bitte fülle das Pflichtfeld „' . ($gf['label'] ?? $gKey) . '“ aus.', ['intake_' . $gKey => 'Pflichtfeld']);
                            }
                        }
                    }
                }
            }

            $boParts = explode(':', $rawBo, 2);
            $boType  = count($boParts) === 2 ? $boParts[0] : ($rawBo !== '' ? 'role' : $proc->businessOwnerType);
            $boValue = count($boParts) === 2 ? $boParts[1] : ($rawBo !== '' ? $rawBo : $proc->businessOwnerValue);

            $faParts = explode(':', $rawFa, 2);
            $faType  = count($faParts) === 2 ? $faParts[0] : ($rawFa !== '' ? 'role' : $proc->functionalAdminType);
            $faValue = count($faParts) === 2 ? $faParts[1] : ($rawFa !== '' ? $rawFa : $proc->functionalAdminValue);

            $toParts = explode(':', $rawTo, 2);
            $toType  = count($toParts) === 2 ? $toParts[0] : ($rawTo !== '' ? 'role' : $proc->technicalOwnerType);
            $toValue = count($toParts) === 2 ? $toParts[1] : ($rawTo !== '' ? $rawTo : $proc->technicalOwnerValue);

            $bOwnerUserId = $boType === 'user' ? (int) $boValue : null;
            $fAdminUserId = $faType === 'user' ? (int) $faValue : null;
            $tOwnerUserId = $toType === 'user' ? (int) $toValue : null;

            // Dynamische Governance-Zusatzfelder & Intake-Felder sammeln
            $intakeData = $proc->intakeData;
            $allFieldSchemas = array_merge($blueprint->governanceFormSchema, $blueprint->intakeFormSchema);
            foreach ($allFieldSchemas as $field) {
                $fKey = (string) ($field['key'] ?? '');
                if ($fKey !== '' && !in_array($fKey, ['service_center_id', 'business_owner', 'functional_admin', 'technical_owner', 'cost_center', 'estimated_users_count', 'estimated_one_time_cost', 'estimated_annual_cost'], true)) {
                    $val = $request->input('intake_' . $fKey, null);
                    if ($val !== null) {
                        $intakeData[$fKey] = $val;
                    }
                }
            }

            $actorId = (int) Session::get('user_id', 0);
            if ($actorId <= 0) {
                Response::abort(403, 'Nicht authentifiziert.');
                return;
            }

            $dto = new UpdateProcurementRequestDto(
                id:                    $procId,
                title:                 $title !== '' ? $title : $proc->title,
                applicationName:       $appName !== '' ? $appName : $proc->applicationName,
                vendorName:            $vendorName !== '' ? $vendorName : $proc->vendorName,
                targetVersion:         $version,
                deploymentModel:       ApplicationDeploymentModel::tryFrom($deployStr) ?? $proc->deploymentModel,
                actorUserId:           $actorId,
                businessOwnerUserId:   $bOwnerUserId,
                functionalAdminUserId: $fAdminUserId,
                technicalOwnerUserId:  $tOwnerUserId,
                serviceCenterId:       $scId > 0 ? $scId : $proc->serviceCenterId,
                costCenter:            $costCenter,
                estimatedUsersCount:   $usersCountStr !== '' ? (int) $usersCountStr : null,
                estimatedOneTimeCost:  $oneTimeStr !== '' ? (float) str_replace(',', '.', $oneTimeStr) : null,
                estimatedAnnualCost:   $annualStr !== '' ? (float) str_replace(',', '.', $annualStr) : null,
                currency:              'EUR',
                intakeData:            $intakeData,
                submitImmediately:     $submitImmediately,
                businessOwnerType:     $boType,
                businessOwnerValue:    $boValue,
                functionalAdminType:   $faType,
                functionalAdminValue:  $faValue,
                technicalOwnerType:    $toType,
                technicalOwnerValue:   $toValue,
                targetCiType:          $targetCiType,
                vendorContactName:     trim((string) $request->input('vendor_contact_name', '')) ?: null,
                vendorContactEmail:    trim((string) $request->input('vendor_contact_email', '')) ?: null,
            );

            $updated = $this->procurementService->updateDraft($dto, $request->ip(), $request->userAgent());

            $flashMsg = $submitImmediately
                ? "Beschaffungsverfahren {$updated->requestNumber} wurde verbindlich eingereicht und zur Service-Center-Triage übergeben."
                : "Entwurf {$updated->requestNumber} wurde erfolgreich aktualisiert.";
            Session::flash('success', $flashMsg);
            Response::redirect('/app-procurement/' . $updated->id);
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app-procurement/' . $id . '/edit');
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Aktualisieren des Entwurfs: ' . $e->getMessage());
            Response::redirect('/app-procurement/' . $id . '/edit');
        }
    }

    public function show(Request $request, string $id): void
    {
        try {
            $proc = $this->procurementService->getRequestById((int) $id);
            $gates = $this->procurementService->getGatesForRequest($proc->id);

            $accessCtx      = $this->accessService->buildContextFromSession();
            $currentUserId  = $accessCtx->userId;
            $roleSlug       = $accessCtx->roleSlug;
            if (!$this->accessService->canViewProcurement($proc, $gates, $accessCtx)) {
                Response::abort($request, 403, 'Du hast keine Berechtigung, diese Beschaffungsakte einzusehen.');
            }

            $comments = $this->procurementService->getCommentsForRequest($proc->id);
            $attachments = $this->procurementService->getAttachmentsForRequest($proc->id);
            $votes = $this->procurementService->getVotesForRequest($proc->id);
            $clarifications = $this->procurementService->getClarificationsForRequest($proc->id);
            $canDecideGates = $accessCtx->hasGlobalGateDecidePermission;
            $canVote        = $canDecideGates;
            $canReopen      = $accessCtx->isAdmin || Session::hasPermission('procurement.gate.reopen') || $accessCtx->hasManagePermission;
            $canAssignAnyGate = $accessCtx->isAdmin || Session::hasPermission('procurement.gate.assign') || $accessCtx->hasManagePermission;
            $canAdhoc       = $accessCtx->isAdmin || Session::hasPermission('procurement.gate.adhoc') || $accessCtx->hasManagePermission;
            $canClarify     = $accessCtx->isAdmin || Session::hasPermission('procurement.clarification.request') || $canDecideGates;
            $canTransition  = $accessCtx->isAdmin || Session::hasPermission('procurement.transition') || $accessCtx->hasManagePermission;
            $canExportPdf   = true;
            $aiAvailable    = $this->aiAssistantService->isAiAnalysisAvailable($proc->serviceCenterId);

            $userServiceCenterIds = $accessCtx->serviceCenterIds;
            $userPositionIds      = $accessCtx->positionIds;

            $gateAuthMap = [];
            $myActiveGates = [];
            foreach ($gates as $g) {
                $isAuthorized = $this->accessService->isAuthorizedForGate($g, $proc, $accessCtx);
                $gateAuthMap[$g->id] = $isAuthorized;
                if ($isAuthorized && $g->isActionable() && !$proc->status->isTerminal() && $proc->status !== ProcurementStatus::DRAFT) {
                    $myActiveGates[] = $g;
                }
            }

            $serviceCenters = $this->serviceCenterRepository->findAllActive();
            $positions = $this->irmRepository->findAllPositions(true);
            $roles = $this->roleRepository->findAll();
            $users = $this->userRepository->findAllActive();

            $serviceCenterMap = [];
            foreach ($this->serviceCenterRepository->findAll() as $sc) {
                $serviceCenterMap[(int) $sc->id] = $sc->name;
            }
            $positionMap = [];
            foreach ($this->irmRepository->findAllPositions(false) as $pos) {
                $code = trim($pos->code);
                $dept = trim((string) ($pos->department ?? ''));
                $suffix = '';
                if ($code !== '') {
                    $suffix = ' (' . $code . ($dept !== '' ? ' – ' . $dept : '') . ')';
                } elseif ($dept !== '') {
                    $suffix = ' (' . $dept . ')';
                }
                $positionMap[(int) $pos->id] = $pos->name . $suffix;
            }
            $roleMap = [];
            foreach ($roles as $r) {
                $roleMap[$r->slug] = $r->name;
            }
            $userMap = [];
            foreach ($this->userRepository->findAll() as $u) {
                $userMap[(int) $u->id] = $u->fullName();
            }

            $allTestCases = $this->testService->getTestCasesForProcurement($proc->id);
            $testCasesByGate = [];
            foreach ($allTestCases as $tc) {
                $testCasesByGate[$tc->gateInstanceId][] = $tc;
            }

            $testGateMap = [];
            $testSummariesByGate = [];
            foreach ($gates as $g) {
                $isTest = $this->testService->isTestGate($g->gateKey, $g->id);
                $testGateMap[$g->id] = $isTest;
                if ($isTest) {
                    $testSummariesByGate[$g->id] = $this->testService->getTestSummary($g->id);
                }
            }

            $predecessorProc = null;
            $rejectionDetails = null;
            if ($proc->replacesProcurementId !== null) {
                try {
                    $predecessorProc = $this->procurementService->getRequestById($proc->replacesProcurementId);
                    $rejectionDetails = $this->procurementService->getRejectionDetails($proc->replacesProcurementId);
                } catch (\Throwable) {}
            }
            $successors = $this->procurementService->getSuccessorsForRequest($proc->id);
            $canRestart = ($proc->status === ProcurementStatus::REJECTED) && (
                $roleSlug === 'admin'
                || $proc->requesterUserId === $currentUserId
                || Session::hasPermission('procurement.manage')
            );

            $gateSlaMetrics = [];
            foreach ($gates as $g) {
                $gateSlaMetrics[$g->id] = $this->procurementService->getSlaService()->getMetricsForGate($g, $proc);
            }

            $emails = [];
            try {
                $emails = $this->emailService->listEmailsForProcurement($proc->id);
            } catch (Throwable) {
                $emails = [];
            }

            $emailAttachmentsMap = [];
            foreach ($attachments as $att) {
                if ($att->procurementEmailId !== null) {
                    $emailAttachmentsMap[$att->procurementEmailId][] = $att;
                }
            }

            $openVendorPauses = [];
            try {
                $openVendorPauses = $this->procurementService->getSlaService()->getOpenVendorPauses($proc->id);
            } catch (Throwable) {
                $openVendorPauses = [];
            }

            $requesterUser  = $this->userRepository->findById($proc->requesterUserId);
            $requesterEmail = $requesterUser?->email;
            $senderContext  = $this->emailService->resolveSenderContext($proc);
            $canSendEmail   = $roleSlug !== 'revisor' && ($accessCtx->isAdmin || Session::hasPermission('procurement.email.send'));

            View::render('procurement/show', [
                'pageTitle'          => $proc->requestNumber . ' – ' . $proc->applicationName . ' – ServiceAnker',
                'procurement'        => $proc,
                'predecessorProc'    => $predecessorProc,
                'rejectionDetails'   => $rejectionDetails,
                'successors'         => $successors,
                'canRestart'         => $canRestart,
                'gates'              => $gates,
                'gateAuthMap'        => $gateAuthMap,
                'gateSlaMetrics'     => $gateSlaMetrics,
                'myActiveGates'      => $myActiveGates,
                'comments'           => $comments,
                'attachments'        => $attachments,
                'votes'              => $votes,
                'clarifications'     => $clarifications,
                'emails'             => $emails,
                'emailAttachmentsMap'=> $emailAttachmentsMap,
                'openVendorPauses'   => $openVendorPauses,
                'requesterEmail'     => $requesterEmail,
                'senderContext'      => $senderContext,
                'canSendEmail'       => $canSendEmail,
                'testCasesByGate'    => $testCasesByGate,
                'testGateMap'        => $testGateMap,
                'testSummariesByGate'=> $testSummariesByGate,
                'testService'        => $this->testService,
                'documentCategories' => ProcurementDocumentCategory::cases(),
                'ciTypes'            => \App\Enums\CiType::cases(),
                'serviceCenters'     => $serviceCenters,
                'positions'          => $positions,
                'roles'              => $roles,
                'users'              => $users,
                'serviceCenterMap'     => $serviceCenterMap,
                'positionMap'          => $positionMap,
                'roleMap'              => $roleMap,
                'userMap'              => $userMap,
                'userServiceCenterIds' => $userServiceCenterIds,
                'userPositionIds'      => $userPositionIds,
                'currentUserId'        => $currentUserId,
                'roleSlug'           => $roleSlug,
                'canDecideGates'     => $canDecideGates,
                'canVote'            => $canVote,
                'canReopen'          => $canReopen,
                'canAssignAnyGate'   => $canAssignAnyGate,
                'canAdhoc'           => $canAdhoc,
                'canClarify'         => $canClarify,
                'canTransition'      => $canTransition,
                'canExportPdf'       => $canExportPdf,
                'aiAvailable'        => $aiAvailable,
            ]);
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app-procurement');
        }
    }

    public function submitDraft(Request $request, string $id): void
    {
        try {
            $procId = (int) $id;
            $actorId = (int) Session::get('user_id', 0);
            $proc = $this->procurementService->getRequestById($procId);

            $roleSlug = (string) Session::get('role_slug', 'requester');
            $canSubmit = $roleSlug === 'admin'
                || $proc->requesterUserId === $actorId
                || Session::hasPermission('procurement.manage');

            if (!$canSubmit) {
                throw new ValidationException('Du bist nicht berechtigt, diesen Entwurf einzureichen.');
            }

            $submitted = $this->procurementService->submitDraft(
                $procId,
                $actorId,
                $request->ip(),
                $request->userAgent()
            );

            Session::flash('success', "Beschaffungsverfahren {$submitted->requestNumber} wurde verbindlich zur Fachprüfung eingereicht.");
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Einreichen des Antrags: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . $id);
    }

    public function restart(Request $request, string $id): void
    {
        try {
            $procId  = (int) $id;
            $actorId = (int) Session::get('user_id', 0);
            $proc    = $this->procurementService->getRequestById($procId);

            $roleSlug   = (string) Session::get('role_slug', 'requester');
            $canRestart = ($proc->status === ProcurementStatus::REJECTED) && (
                $roleSlug === 'admin'
                || $proc->requesterUserId === $actorId
                || Session::hasPermission('procurement.manage')
            );

            if (!$canRestart) {
                throw new ValidationException('Du bist nicht berechtigt, aus diesem Vorgang einen neuen Entwurf zu erstellen.');
            }

            $dto = new RestartProcurementFromRejectedDto(
                sourceProcurementId: $procId,
                actorUserId:         $actorId,
            );

            $created = $this->procurementService->restartFromRejected(
                $dto,
                $request->ip(),
                $request->userAgent()
            );

            Session::flash('success', "Neuer Entwurf {$created->requestNumber} auf Basis des abgelehnten Vorgangs {$proc->requestNumber} wurde angelegt. Bitte prüfe und passe deine Angaben an.");
            Response::redirect('/app-procurement/' . $created->id . '/edit');
            return;
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Erstellen des neuen Entwurfs: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . $id);
    }

    public function decideGate(Request $request, string $id, string $gateId): void
    {
        try {
            $procId = (int) $id;
            $gId    = (int) $gateId;
            $gates  = $this->procurementService->getGatesForRequest($procId);
            $targetGate = null;
            foreach ($gates as $g) {
                if ($g->id === $gId) {
                    $targetGate = $g;
                    break;
                }
            }
            if ($targetGate === null) {
                throw new NotFoundException('Prüf-Gate nicht gefunden.');
            }

            $actorId = (int) Session::get('user_id', 0);
            $roleSlug = (string) Session::get('role_slug', 'requester');
            $proc = $this->procurementService->getRequestById($procId);
            if ($actorId <= 0 || ($roleSlug !== 'admin' && !Session::hasPermission('procurement.manage') && !$this->isUserAuthorizedForGate($targetGate, $proc, $actorId, $roleSlug))) {
                throw new ValidationException('Du bist nicht berechtigt, dieses Prüf-Gate zu entscheiden.');
            }

            $formData = [];
            foreach ($targetGate->formSchema as $field) {
                $fKey = (string) ($field['key'] ?? '');
                if ($fKey !== '') {
                    $val = $request->input('gate_field_' . $fKey, null);
                    if ($val !== null) {
                        $formData[$fKey] = $val;
                    }
                }
            }

            $decisionRaw = (string) $request->input('decision_status', 'approved');
            $decisionStatus = ProcurementGateStatus::tryFrom($decisionRaw) ?? ProcurementGateStatus::APPROVED;
            $conditionsText = trim((string) $request->input('conditions_text', '')) ?: null;
            $decisionComment= trim((string) $request->input('decision_comment', '')) ?: null;
            $aiAssisted     = ((string) $request->input('ai_assisted', '0')) === '1';
            $aiSourcesRaw   = trim((string) $request->input('ai_source_attachment_ids', ''));
            $aiSourceIds    = [];
            if ($aiSourcesRaw !== '') {
                foreach (explode(',', $aiSourcesRaw) as $part) {
                    if (is_numeric(trim($part))) {
                        $aiSourceIds[] = (int) trim($part);
                    }
                }
            }

            $dto = new SubmitGateDecisionDto(
                procurementId:         $procId,
                gateInstanceId:        $gId,
                actorUserId:           $actorId,
                decisionStatus:        $decisionStatus,
                formData:              $formData,
                conditionsText:        $conditionsText,
                decisionComment:       $decisionComment,
                aiAssisted:            $aiAssisted,
                aiSourceAttachmentIds: $aiSourceIds,
            );

            $this->procurementService->submitGateDecision($dto, $request->ip(), $request->userAgent());
            Session::flash('success', "Prüf-Gate „{$targetGate->gateTitle}“ wurde mit Status [{$decisionStatus->label()}] gespeichert.");
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Speichern der Gate-Entscheidung: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function voteGate(Request $request, string $id, string $gateId): void
    {
        try {
            $procId = (int) $id;
            $gId    = (int) $gateId;
            $proc   = $this->procurementService->getRequestById($procId);
            $gates  = $this->procurementService->getGatesForRequest($procId);
            $targetGate = null;
            foreach ($gates as $g) {
                if ($g->id === $gId) {
                    $targetGate = $g;
                    break;
                }
            }
            if ($targetGate === null) {
                throw new NotFoundException('Prüf-Gate nicht gefunden.');
            }

            $actorId  = (int) Session::get('user_id', 0);
            $roleSlug = (string) Session::get('role_slug', 'requester');
            $proc     = $this->procurementService->getRequestById($procId);
            if ($actorId <= 0 || ($roleSlug !== 'admin' && !Session::hasPermission('procurement.manage') && !$this->isUserAuthorizedForGate($targetGate, $proc, $actorId, $roleSlug))) {
                throw new ValidationException('Du bist nicht berechtigt, für dieses Prüf-Gate abzustimmen.');
            }

            $voteRaw  = (string) $request->input('vote', 'approved');
            $reason   = trim((string) $request->input('reason', '')) ?: null;
            $conds    = trim((string) $request->input('conditions_text', '')) ?: null;
            $onBehalf = (int) $request->input('on_behalf_of_user_id', 0);

            $voteStatus = match ($voteRaw) {
                'approved_with_conditions' => ProcurementGateStatus::APPROVED_WITH_CONDITIONS,
                'rejected'                 => ProcurementGateStatus::REJECTED,
                default                    => ProcurementGateStatus::APPROVED,
            };

            $dto = new SubmitGateVoteDto(
                procurementId:    $procId,
                gateInstanceId:   $gId,
                actorUserId:      $actorId,
                voteStatus:       $voteStatus,
                formData:         [],
                conditionsText:   $conds,
                decisionComment:  $reason,
                aiAssisted:       false,
                aiSourceAttachmentIds: [],
                onBehalfOfUserId: $onBehalf > 0 ? $onBehalf : null,
            );

            $this->procurementService->submitGateVote($dto, $request->ip(), $request->userAgent());
            Session::flash('success', 'Deine Stimme zum Prüf-Gate wurde erfolgreich verbucht.');
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler bei der Stimmabgabe: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function requestClarification(Request $request, string $id, string $gateId): void
    {
        try {
            $procId   = (int) $id;
            $gId      = (int) $gateId;
            $actorId  = (int) Session::get('user_id', 0);
            $roleSlug = (string) Session::get('role_slug', 'requester');
            $proc     = $this->procurementService->getRequestById($procId);
            $targetGate = $this->procurementService->getGateById($gId);
            if ($targetGate === null || $targetGate->procurementId !== $proc->id) {
                throw new NotFoundException('Prüf-Gate wurde nicht gefunden.');
            }
            if ($actorId <= 0 || ($roleSlug !== 'admin' && !Session::hasPermission('procurement.manage') && !$this->isUserAuthorizedForGate($targetGate, $proc, $actorId, $roleSlug))) {
                throw new ValidationException('Du bist nicht berechtigt, für dieses Prüf-Gate eine Rückfrage zu stellen.');
            }
            $question = trim((string) $request->input('question', ''));

            $dto = new RequestClarificationDto(
                procurementId:  $procId,
                gateInstanceId: $gId,
                actorUserId:    $actorId,
                question:       $question,
            );

            $this->procurementService->requestClarification($dto, $request->ip(), $request->userAgent());
            Session::flash('success', 'Rückfrage wurde gestellt und an den Antragsteller übermittelt (Bearbeitungsfrist pausiert).');
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Senden der Rückfrage: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function answerClarification(Request $request, string $id, string $clarId): void
    {
        try {
            $procId   = (int) $id;
            $cId      = (int) $clarId;
            $actorId  = (int) Session::get('user_id', 0);
            $roleSlug = (string) Session::get('role_slug', 'requester');
            $proc     = $this->procurementService->getRequestById($procId);
            if ($actorId <= 0 || ($proc->requesterUserId !== $actorId && $roleSlug !== 'admin' && !Session::hasPermission('procurement.manage'))) {
                throw new ValidationException('Du bist nicht berechtigt, Rückfragen zu diesem Antrag zu beantworten.');
            }
            $clarOwned = false;
            foreach ($this->procurementService->getClarificationsForRequest($procId) as $clar) {
                if ($clar->id === $cId && $clar->procurementId === $procId) {
                    $clarOwned = true;
                    break;
                }
            }
            if (!$clarOwned) {
                throw new NotFoundException("Rückfrage #{$cId} wurde in dieser Beschaffungsakte nicht gefunden.");
            }
            $answer = trim((string) $request->input('answer', ''));

            $dto = new AnswerClarificationDto(
                clarificationId: $cId,
                actorUserId:     $actorId,
                answer:          $answer,
            );

            $this->procurementService->answerClarification($dto, $request->ip(), $request->userAgent());
            Session::flash('success', 'Antwort auf die Rückfrage wurde gespeichert (Bearbeitungsfrist wieder aktiv).');
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Beantworten der Rückfrage: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function reopenGate(Request $request, string $id, string $gateId): void
    {
        try {
            $procId   = (int) $id;
            $gId      = (int) $gateId;
            $actorId  = (int) Session::get('user_id', 0);
            $roleSlug = (string) Session::get('role_slug', 'requester');
            if ($actorId <= 0 || ($roleSlug !== 'admin' && !Session::hasPermission('procurement.gate.reopen') && !Session::hasPermission('procurement.manage'))) {
                throw new ValidationException('Du bist nicht berechtigt, dieses Prüf-Gate wiederzueröffnen.');
            }
            $reason = trim((string) $request->input('reason', ''));

            $dto = new ReopenGateDto(
                procurementId:  $procId,
                gateInstanceId: $gId,
                actorUserId:    $actorId,
                reason:         $reason,
            );

            $this->procurementService->reopenGate($dto, $request->ip(), $request->userAgent());
            Session::flash('success', 'Prüf-Gate wurde erfolgreich wiedereröffnet.');
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler bei der Wiedereröffnung des Prüf-Gates: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function reassignGate(Request $request, string $id, string $gateId): void
    {
        try {
            $procId   = (int) $id;
            $gId      = (int) $gateId;
            $proc     = $this->procurementService->getRequestById($procId);
            $gates    = $this->procurementService->getGatesForRequest($procId);
            $targetGate = null;
            foreach ($gates as $g) {
                if ($g->id === $gId) {
                    $targetGate = $g;
                    break;
                }
            }
            if ($targetGate === null) {
                throw new NotFoundException('Prüf-Gate nicht gefunden.');
            }

            $actorId  = (int) Session::get('user_id', 0);
            $roleSlug = (string) Session::get('role_slug', 'requester');

            $canAssignAny = $roleSlug === 'admin'
                || Session::hasPermission('procurement.gate.assign')
                || Session::hasPermission('procurement.manage');

            $isAssigned = $this->isUserAuthorizedForGate($targetGate, $proc, $actorId, $roleSlug);

            if ($actorId <= 0 || (!$canAssignAny && !$isAssigned)) {
                throw new ValidationException('Du bist nicht berechtigt, dieses Prüf-Gate zuzuweisen oder zu delegieren.');
            }

            $assigneeType  = trim((string) $request->input('assignee_type', ''));
            $assigneeValue = trim((string) $request->input('assignee_value', ''));
            $reason        = trim((string) $request->input('reason', '')) ?: null;

            if ($assigneeType === 'requester') {
                $assigneeValue = (string) $proc->requesterUserId;
            }

            $dto = new ReassignProcurementGateDto(
                procurementId:  $procId,
                gateInstanceId: $gId,
                actorUserId:    $actorId,
                assigneeType:   $assigneeType,
                assigneeValue:  $assigneeValue,
                reason:         $reason,
            );

            $this->procurementService->reassignGate($dto, $request->ip(), $request->userAgent());
            Session::flash('success', "Zuständigkeit für Prüf-Gate „{$targetGate->gateTitle}“ wurde erfolgreich aktualisiert.");
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Zuweisen des Prüf-Gates: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function insertAdhocGate(Request $request, string $id): void
    {
        try {
            $procId    = (int) $id;
            $title     = trim((string) $request->input('gate_title', ''));
            $stageKey  = trim((string) $request->input('stage_key', 'stage_adhoc'));
            $afterKey  = trim((string) $request->input('insert_after_gate_key', '')) ?: null;
            $assignType= trim((string) $request->input('assignee_type', 'role'));
            $assignVal = trim((string) $request->input('assignee_value', 'agent'));
            if ($assignType === 'requester') {
                $proc = $this->procurementService->getRequestById($procId);
                $assignVal = (string) $proc->requesterUserId;
            }
            $quorum    = (int) $request->input('required_approvals_count', 1);
            $slaMin    = (int) $request->input('sla_target_minutes', 0);

            $dto = new InsertAdhocGateDto(
                procurementId:          $procId,
                actorUserId:            (int) Session::get('user_id', 0),
                gateTitle:              $title,
                stageKey:               $stageKey,
                insertAfterGateKey:     $afterKey,
                assigneeType:           $assignType !== '' ? $assignType : 'role',
                assigneeValue:          $assignVal !== '' ? $assignVal : 'agent',
                requiredApprovalsCount: max(1, $quorum),
                slaTargetMinutes:       $slaMin > 0 ? $slaMin : null,
            );

            $this->procurementService->insertAdhocGate($dto, $request->ip(), $request->userAgent());
            Session::flash('success', "Ad-hoc Prüf-Gate „{$title}“ wurde erfolgreich eingefügt.");
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Einfügen des Ad-hoc Gates: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function sendEmail(Request $request, string $id): void
    {
        $procId = (int) $id;
        try {
            $accessCtx = $this->accessService->buildContextFromSession();
            if ($accessCtx->userId <= 0) {
                Response::abort($request, 403, 'Nicht authentifiziert.');
                return;
            }
            if ($accessCtx->roleSlug === 'revisor' || (!$accessCtx->isAdmin && !Session::hasPermission('procurement.email.send'))) {
                Response::abort($request, 403, 'Du besitzt keine Berechtigung, E-Mails aus Beschaffungsakten zu versenden.');
                return;
            }

            $proc  = $this->procurementService->getRequestById($procId);
            $gates = $this->procurementService->getGatesForRequest($proc->id);
            if (!$this->accessService->canViewProcurement($proc, $gates, $accessCtx)) {
                Response::abort($request, 403, 'Du hast keinen Zugriff auf diese Beschaffungsakte.');
                return;
            }

            $recipientTypeRaw = trim((string) $request->input('recipient_type', 'third_party'));
            $recipientType    = EmailRecipientType::tryFrom($recipientTypeRaw) ?? EmailRecipientType::THIRD_PARTY;
            $gateRaw          = trim((string) $request->input('gate_instance_id', ''));
            $gateId           = $gateRaw !== '' && (int) $gateRaw > 0 ? (int) $gateRaw : null;
            $replyToRaw       = trim((string) $request->input('reply_to_email_id', ''));
            $replyToId        = $replyToRaw !== '' && (int) $replyToRaw > 0 ? (int) $replyToRaw : null;
            $actionType       = trim((string) $request->input('action_type', 'compose'));
            $pauseSla         = (string) $request->input('pause_sla_for_vendor', '0') === '1';

            $sent = $this->emailService->sendEmail(new SendProcurementEmailDto(
                procurementId:     $proc->id,
                actorUserId:       $accessCtx->userId,
                toEmail:           (string) $request->input('to_email', ''),
                subject:           (string) $request->input('subject', ''),
                bodyText:          (string) $request->input('body_text', ''),
                toName:            trim((string) $request->input('to_name', '')) ?: null,
                ccEmails:          trim((string) $request->input('cc_emails', '')) ?: null,
                recipientType:     $recipientType,
                gateInstanceId:    $gateId,
                replyToEmailId:    $replyToId,
                actionType:        $actionType,
                pauseSlaForVendor: $pauseSla,
                ipAddress:         $request->ip(),
                userAgent:         $request->userAgent(),
            ));

            $msg = sprintf('E-Mail an %s wurde in die Versandwarteschlange eingereiht.', $sent->toEmail);
            if ($pauseSla) {
                $msg .= ' Die Bearbeitungsfrist (Netto-SLA) wurde bis zur Antwort pausiert.';
            }
            Session::flash('success', $msg);
        } catch (ValidationException|NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'E-Mail konnte nicht versendet werden: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . $procId . '#procurement-emails');
    }

    public function resumeVendorPause(Request $request, string $id): void
    {
        $procId = (int) $id;
        try {
            $accessCtx = $this->accessService->buildContextFromSession();
            if ($accessCtx->userId <= 0) {
                Response::abort($request, 403, 'Nicht authentifiziert.');
                return;
            }
            if ($accessCtx->roleSlug === 'revisor' || (!$accessCtx->isAdmin && !Session::hasPermission('procurement.email.send'))) {
                Response::abort($request, 403, 'Du besitzt keine Berechtigung, Hersteller-SLA-Pausen zu beenden.');
                return;
            }

            $proc  = $this->procurementService->getRequestById($procId);
            $gates = $this->procurementService->getGatesForRequest($proc->id);
            if (!$this->accessService->canViewProcurement($proc, $gates, $accessCtx)) {
                Response::abort($request, 403, 'Du hast keinen Zugriff auf diese Beschaffungsakte.');
                return;
            }

            $closed = $this->procurementService->getSlaService()->resumeVendorWaitPauses(
                procurementId:  $proc->id,
                gateInstanceId: null,
                actorUserId:    $accessCtx->userId,
                reason:         'manual_resume',
                ip:             $request->ip(),
                ua:             $request->userAgent(),
            );

            if ($closed > 0) {
                Session::flash('success', 'Die Hersteller-Wartepause wurde beendet und die Bearbeitungsfrist (Netto-SLA) läuft wieder weiter.');
            } else {
                Session::flash('info', 'Es war keine aktive Hersteller-Wartepause vorhanden.');
            }
        } catch (Throwable $e) {
            Session::flash('error', 'SLA-Pause konnte nicht beendet werden: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . $procId . '#procurement-emails');
    }

    public function updateVendorContact(Request $request, string $id): void
    {
        $procId = (int) $id;
        try {
            $accessCtx = $this->accessService->buildContextFromSession();
            if ($accessCtx->userId <= 0) {
                Response::abort($request, 403, 'Nicht authentifiziert.');
                return;
            }
            if ($accessCtx->roleSlug === 'revisor' || (!$accessCtx->isAdmin && !Session::hasPermission('procurement.email.send'))) {
                Response::abort($request, 403, 'Du besitzt keine Berechtigung, die Hersteller-Kontaktdaten zu bearbeiten.');
                return;
            }

            $proc  = $this->procurementService->getRequestById($procId);
            $gates = $this->procurementService->getGatesForRequest($proc->id);
            if (!$this->accessService->canViewProcurement($proc, $gates, $accessCtx)) {
                Response::abort($request, 403, 'Du hast keinen Zugriff auf diese Beschaffungsakte.');
                return;
            }

            $this->procurementService->updateVendorContact(
                procurementId:      $proc->id,
                vendorContactName:  trim((string) $request->input('vendor_contact_name', '')) ?: null,
                vendorContactEmail: trim((string) $request->input('vendor_contact_email', '')) ?: null,
                actorUserId:        $accessCtx->userId,
                ip:                 $request->ip(),
                ua:                 $request->userAgent(),
            );

            Session::flash('success', 'Hersteller-Kontaktdaten wurden gespeichert.');
        } catch (ValidationException|NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Hersteller-Kontaktdaten konnten nicht gespeichert werden: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . $procId . '#procurement-emails');
    }

    public function addComment(Request $request, string $id): void
    {
        try {
            $procId   = (int) $id;
            $actorId  = (int) Session::get('user_id', 0);
            $roleSlug = (string) Session::get('role_slug', 'requester');
            $proc     = $this->procurementService->getRequestById($procId);
            $gates    = $this->procurementService->getGatesForRequest($proc->id);
            if (!$this->canViewProcurement($proc, $gates, $actorId, $roleSlug)) {
                throw new ValidationException('Du bist nicht berechtigt, diese Beschaffungsakte zu kommentieren.');
            }
            $body   = trim((string) $request->input('body', ''));
            $type   = (string) $request->input('comment_type', 'note');
            $internal = ((string) $request->input('is_internal', '0')) === '1';

            $this->procurementService->addComment(
                new AddProcurementCommentDto(
                    procurementId:  $procId,
                    gateInstanceId: null,
                    userId:         $actorId,
                    commentType:    $type,
                    isInternal:     $internal,
                    body:           $body,
                ),
                $request->ip(),
                $request->userAgent()
            );
            Session::flash('success', 'Nachricht / Stellungnahme wurde zur Beschaffungsakte hinzugefügt.');
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function uploadAttachment(Request $request, string $id): void
    {
        try {
            $procId   = (int) $id;
            $actorId  = (int) Session::get('user_id', 0);
            $roleSlug = (string) Session::get('role_slug', 'requester');
            $proc     = $this->procurementService->getRequestById($procId);
            $gates    = $this->procurementService->getGatesForRequest($proc->id);
            if (!$this->canViewProcurement($proc, $gates, $actorId, $roleSlug)) {
                throw new ValidationException('Du bist nicht berechtigt, Dateien an diese Beschaffungsakte anzuhängen.');
            }
            $file   = $request->file('document');
            if ($file === null || !$file->isValidUpload() || !is_file($file->tmpPath)) {
                throw new ValidationException('Bitte wähle eine gültige Datei zum Hochladen aus.');
            }

            $originalName = $file->originalName !== '' ? $file->originalName : 'dokument.txt';
            $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            $allowedExtensions = ['pdf', 'txt', 'csv', 'md', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'png', 'jpg', 'jpeg', 'gif', 'webp'];
            if ($ext === '' || !in_array($ext, $allowedExtensions, true)) {
                throw new ValidationException('Dateityp nicht erlaubt. Zulässig sind gängige Dokumente (PDF, Office, TXT/CSV/MD) sowie Rasterbilder (PNG/JPG/WEBP/GIF).');
            }

            $catStr = (string) $request->input('document_category', 'general');
            $cat    = ProcurementDocumentCategory::tryFrom($catStr) ?? ProcurementDocumentCategory::GENERAL;
            $gateId = (int) $request->input('gate_instance_id', 0);
            $finfo  = new \finfo(FILEINFO_MIME_TYPE);
            $detectedMime = (string) ($finfo->file($file->tmpPath) ?: 'application/octet-stream');

            $att = $this->procurementService->uploadAttachment(
                new UploadProcurementAttachmentDto(
                    procurementId:    $procId,
                    gateInstanceId:   $gateId > 0 ? $gateId : null,
                    uploadedByUserId: $actorId,
                    documentCategory: $cat,
                    originalFilename: $originalName,
                    tmpFilePath:      $file->tmpPath,
                    mimeType:         $detectedMime,
                    fileSizeBytes:    $file->sizeBytes,
                ),
                $request->ip(),
                $request->userAgent()
            );

            $extractHint = $att->hasExtractedText()
                ? ' (Dokumententext wurde lokal extrahiert und steht für die KI-Gate-Vorbefüllung bereit.)'
                : '';
            Session::flash('success', "Unterlage „{$att->originalFilename}“ [{$cat->label()}] hochgeladen{$extractHint}");
        } catch (Throwable $e) {
            Session::flash('error', 'Upload fehlgeschlagen: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function downloadAttachment(Request $request, string $id, string $attachmentId): void
    {
        try {
            $proc = $this->procurementService->getRequestById((int) $id);
        } catch (NotFoundException) {
            Response::abort($request, 404, 'Beschaffungsakte nicht gefunden.');
        }

        $gates = $this->procurementService->getGatesForRequest($proc->id);
        $actorId = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if (!$this->canViewProcurement($proc, $gates, $actorId, $roleSlug)) {
            Response::abort($request, 403, 'Du bist nicht berechtigt, Anhänge dieser Beschaffungsakte herunterzuladen.');
        }

        $att = $this->procurementRepository->findAttachmentById((int) $attachmentId);
        if ($att === null || $att->procurementId !== $proc->id || !is_file($att->storagePath)) {
            Session::flash('error', 'Angeforderte Unterlage wurde nicht gefunden.');
            Response::redirect('/app-procurement/' . $proc->id);
            return;
        }

        $baseReal = realpath($this->procurementService->getStorageBaseDir());
        $fileReal = realpath($att->storagePath);
        if ($baseReal === false || $fileReal === false || !str_starts_with($fileReal, $baseReal . DIRECTORY_SEPARATOR)) {
            Response::abort($request, 403, 'Ungültiger Speicherpfad für Dateianhang.');
            return;
        }

        // Aktive Inhalte wie SVG/HTML niemals inline ausliefern (Stored-XSS-Schutz)
        $mimeLower = strtolower($att->mimeType);
        $safeInlineMimes = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'application/pdf'];
        $isInline = ($request->input('inline') === '1' || str_starts_with($mimeLower, 'image/'))
            && in_array($mimeLower, $safeInlineMimes, true);
        $disposition = $isInline ? 'inline' : 'attachment';
        $safeFilename = str_replace(["\r", "\n", '"', '/', '\\'], '', basename($att->originalFilename)) ?: 'download';

        header('Content-Type: ' . ($isInline ? $att->mimeType : 'application/octet-stream'));
        header('Content-Disposition: ' . $disposition . '; filename="' . $safeFilename . '"');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: sandbox");
        header('Cache-Control: no-store, no-cache, must-revalidate, private');
        header('Content-Length: ' . (string) filesize($fileReal));
        readfile($fileReal);
        exit;
    }

    public function executeTransition(Request $request, string $id): void
    {
        try {
            $procId = (int) $id;
            $rawCiType = trim((string) $request->input('cmdb_ci_type', ''));
            $dto = new ExecuteProcurementTransitionDto(
                procurementId:            $procId,
                actorUserId:              (int) Session::get('user_id', 0),
                createCmdbCi:             ((string) $request->input('create_cmdb_ci', '0')) === '1',
                cmdbCriticality:          (string) $request->input('cmdb_criticality', 'medium'),
                createSamContract:        ((string) $request->input('create_sam_contract', '0')) === '1',
                contractCancellationDays: (int) $request->input('contract_cancellation_days', 90),
                contractRenewalMonths:    (int) $request->input('contract_renewal_months', 12),
                createSamLicensePool:     ((string) $request->input('create_sam_license_pool', '0')) === '1',
                licenseMetric:            (string) $request->input('license_metric', 'named_user'),
                createRolloutChange:      ((string) $request->input('create_rollout_change', '0')) === '1',
                transitionNotes:          trim((string) $request->input('transition_notes', '')) ?: null,
                cmdbCiType:               $rawCiType !== '' ? $rawCiType : null,
            );

            $updated = $this->procurementService->executeTransition($dto, $request->ip(), $request->userAgent());
            Session::flash('success', "1-Klick Go-Live Transition für {$updated->requestNumber} erfolgreich abgeschlossen und Abschluss-PDF archiviert.");
        } catch (Throwable $e) {
            Session::flash('error', 'Transition fehlgeschlagen: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function exportPdf(Request $request, string $id): void
    {
        try {
            $proc           = $this->procurementService->getRequestById((int) $id);
            $gates          = $this->procurementService->getGatesForRequest($proc->id);
            $actorId        = (int) Session::get('user_id', 0);
            $roleSlug       = (string) Session::get('role_slug', 'requester');
            if (!$this->canViewProcurement($proc, $gates, $actorId, $roleSlug)) {
                Response::abort($request, 403, 'Du bist nicht berechtigt, das PDF dieser Beschaffungsakte zu exportieren.');
            }
            $attachments    = $this->procurementService->getAttachmentsForRequest($proc->id);
            $votes          = $this->procurementService->getVotesForRequest($proc->id);
            $clarifications = $this->procurementService->getClarificationsForRequest($proc->id);

            $serviceCenterMap = [];
            foreach ($this->serviceCenterRepository->findAll() as $sc) {
                $serviceCenterMap[(int) $sc->id] = $sc->name;
            }
            $positionMap = [];
            foreach ($this->irmRepository->findAllPositions(false) as $pos) {
                $code = trim($pos->code);
                $dept = trim((string) ($pos->department ?? ''));
                $suffix = '';
                if ($code !== '') {
                    $suffix = ' (' . $code . ($dept !== '' ? ' – ' . $dept : '') . ')';
                } elseif ($dept !== '') {
                    $suffix = ' (' . $dept . ')';
                }
                $positionMap[(int) $pos->id] = $pos->name . $suffix;
            }
            $roleMap = [];
            foreach ($this->roleRepository->findAll() as $r) {
                $roleMap[$r->slug] = $r->name;
            }
            $userMap = [];
            foreach ($this->userRepository->findAll() as $u) {
                $userMap[(int) $u->id] = $u->fullName();
            }

            $assigneeLookups = [
                'service_centers' => $serviceCenterMap,
                'positions'       => $positionMap,
                'roles'           => $roleMap,
                'users'           => $userMap,
            ];

            $testCases = $this->testService->getTestCasesForProcurement($proc->id);
            $emails    = [];
            try {
                $emails = $this->emailService->listEmailsForProcurement($proc->id);
            } catch (Throwable) {
                $emails = [];
            }
            $pdfBytes  = $this->pdfService->generateDossierPdf($proc, $gates, $attachments, $votes, $clarifications, $assigneeLookups, $testCases, [], $emails);
            $safeNum   = preg_replace('/[^A-Za-z0-9\-_]/', '_', $proc->requestNumber) ?: 'Dossier';
            $filename  = "Beschaffungsdossier_{$safeNum}.pdf";

            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('X-Content-Type-Options: nosniff');
            header('Content-Length: ' . (string) strlen($pdfBytes));
            echo $pdfBytes;
            exit;
        } catch (Throwable $e) {
            Session::flash('error', 'PDF-Generierung fehlgeschlagen: ' . $e->getMessage());
            Response::redirect('/app-procurement/' . (int) $id);
        }
    }

    public function saveTestCase(Request $request, string $id, string $gateId): void
    {
        $procId   = (int) $id;
        $gId      = (int) $gateId;
        $actorId  = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');

        try {
            $proc = $this->procurementService->getRequestById($procId);
            $gate = $this->procurementService->getGateById($gId);
            if ($gate === null || $gate->procurementId !== $proc->id) {
                throw new NotFoundException('Prüf-Gate wurde nicht gefunden.');
            }
            if ($actorId <= 0 || ($roleSlug !== 'admin' && !Session::hasPermission('procurement.manage') && !$this->isUserAuthorizedForGate($gate, $proc, $actorId, $roleSlug))) {
                throw new ValidationException('Du bist nicht berechtigt, Testfälle in diesem Prüf-Gate zu bearbeiten.');
            }

            $tcId      = (int) $request->input('test_case_id', 0);
            $title     = trim((string) $request->input('test_case_title', ''));
            $expected  = trim((string) $request->input('expected_behavior', '')) ?: null;
            $statusStr = (string) $request->input('test_status', 'pending');
            $status    = ProcurementTestStatus::tryFrom($statusStr) ?? ProcurementTestStatus::PENDING;
            $actual    = trim((string) $request->input('actual_result', '')) ?: null;
            $sort      = (int) $request->input('sort_order', 0);

            $dto = new SaveProcurementTestCaseDto(
                id:               $tcId > 0 ? $tcId : null,
                procurementId:    $procId,
                gateInstanceId:   $gId,
                sortOrder:        $sort,
                testCaseTitle:    $title,
                expectedBehavior: $expected,
                testStatus:       $status,
                actualResult:     $actual,
                actorUserId:      $actorId,
            );

            $saved = $this->testService->saveTestCase($dto, $request->ip(), $request->userAgent());

            if ($request->isAjax() || str_contains((string) $request->header('Accept'), 'application/json')) {
                Response::json(['success' => true, 'test_case' => $saved]);
                return;
            }

            Session::flash('success', "Testfall „{$saved->testCaseTitle}“ wurde erfolgreich gespeichert.");
        } catch (ValidationException | NotFoundException $e) {
            if ($request->isAjax() || str_contains((string) $request->header('Accept'), 'application/json')) {
                Response::json(['success' => false, 'error' => $e->getMessage()], 422);
                return;
            }
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            if ($request->isAjax() || str_contains((string) $request->header('Accept'), 'application/json')) {
                Response::json(['success' => false, 'error' => $e->getMessage()], 500);
                return;
            }
            Session::flash('error', 'Fehler beim Speichern des Testfalls: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . $procId . '#gate-card-' . $gId);
    }

    public function deleteTestCase(Request $request, string $id, string $caseId): void
    {
        $procId   = (int) $id;
        $cId      = (int) $caseId;
        $actorId  = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');

        try {
            $proc = $this->procurementService->getRequestById($procId);
            $tc   = $this->testService->getTestCaseById($cId);
            if ($tc === null || $tc->procurementId !== $proc->id) {
                throw new NotFoundException("Testfall #{$cId} wurde in dieser Beschaffungsakte nicht gefunden.");
            }
            $gate = $this->procurementService->getGateById($tc->gateInstanceId);
            if ($gate === null || $actorId <= 0 || ($roleSlug !== 'admin' && !Session::hasPermission('procurement.manage') && !$this->isUserAuthorizedForGate($gate, $proc, $actorId, $roleSlug))) {
                throw new ValidationException('Du bist nicht berechtigt, diesen Testfall zu löschen.');
            }
            $this->testService->deleteTestCase($cId, $actorId, $request->ip(), $request->userAgent(), $procId);

            if ($request->isAjax() || str_contains((string) $request->header('Accept'), 'application/json')) {
                Response::json(['success' => true]);
                return;
            }

            Session::flash('success', 'Testfall wurde gelöscht.');
        } catch (Throwable $e) {
            if ($request->isAjax() || str_contains((string) $request->header('Accept'), 'application/json')) {
                Response::json(['success' => false, 'error' => $e->getMessage()], 400);
                return;
            }
            Session::flash('error', 'Fehler beim Löschen des Testfalls: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . $procId);
    }

    public function uploadTestScreenshot(Request $request, string $id, string $caseId): void
    {
        $procId   = (int) $id;
        $cId      = (int) $caseId;
        $actorId  = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');

        $tmpPasteFile = null;
        try {
            $proc = $this->procurementService->getRequestById($procId);
            $tc   = $this->testService->getTestCaseById($cId);
            if ($tc === null || $tc->procurementId !== $proc->id) {
                throw new NotFoundException("Testfall #{$cId} wurde in dieser Beschaffungsakte nicht gefunden.");
            }
            $gate = $this->procurementService->getGateById($tc->gateInstanceId);
            if ($gate === null || $actorId <= 0 || ($roleSlug !== 'admin' && !Session::hasPermission('procurement.manage') && !$this->isUserAuthorizedForGate($gate, $proc, $actorId, $roleSlug))) {
                throw new ValidationException('Du bist nicht berechtigt, Screenshots zu diesem Testfall hochzuladen.');
            }
            $dataUri = $request->input('data_uri');
            $tmpFile = null;
            $origFilename = 'screenshot_' . date('Ymd_His') . '.png';

            if (is_string($dataUri) && str_starts_with($dataUri, 'data:')) {
                if (preg_match('/^data:([^;]+);base64,(.*)$/', $dataUri, $matches)) {
                    $declaredMime = strtolower(trim($matches[1]));
                    $data = base64_decode($matches[2], true);
                    if ($data === false || $data === '') {
                        throw new ValidationException('Ungültige Bilddaten aus der Zwischenablage.');
                    }
                    $tmpPasteFile = tempnam(sys_get_temp_dir(), 'test_paste_');
                    if ($tmpPasteFile === false) {
                        throw new \RuntimeException('Temporäre Datei für Screenshot konnte nicht erstellt werden.');
                    }
                    file_put_contents($tmpPasteFile, $data);
                    $tmpFile = $tmpPasteFile;
                    $inputFilename = trim((string) $request->input('filename', ''));
                    if ($inputFilename !== '') {
                        $origFilename = $inputFilename;
                    } else {
                        $ext = match ($declaredMime) {
                            'image/jpeg' => 'jpg',
                            'image/webp' => 'webp',
                            'image/gif'  => 'gif',
                            default      => 'png',
                        };
                        $origFilename = 'screenshot_' . date('Ymd_His') . '.' . $ext;
                    }
                } else {
                    throw new ValidationException('Ungültiges Data-URI Format.');
                }
            } else {
                $uploaded = $request->file('screenshot');
                if ($uploaded !== null && $uploaded->isValidUpload() && is_file($uploaded->tmpPath)) {
                    $tmpFile = $uploaded->tmpPath;
                    $origFilename = $uploaded->originalName !== '' ? $uploaded->originalName : 'screenshot.png';
                } else {
                    throw new ValidationException('Keine Datei oder Bilddaten übermittelt.');
                }
            }

            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mimeType = (string) ($finfo->file($tmpFile) ?: 'application/octet-stream');

            $att = $this->testService->attachScreenshot(
                testCaseId:            $cId,
                actorUserId:           $actorId,
                originalFilename:      $origFilename,
                tmpFilePath:           $tmpFile,
                mimeType:              $mimeType,
                ip:                    $request->ip(),
                ua:                    $request->userAgent(),
                expectedProcurementId: $procId,
            );

            if ($request->isAjax() || str_contains((string) $request->header('Accept'), 'application/json')) {
                Response::json([
                    'success'    => true,
                    'attachment' => [
                        'id'                => $att->id,
                        'original_filename' => $att->originalFilename,
                        'sha256_hash'       => $att->sha256Hash,
                        'file_size_bytes'   => $att->fileSizeBytes,
                        'download_url'      => '/app-procurement/' . $procId . '/attachments/' . $att->id . '/download?inline=1',
                    ],
                ]);
                return;
            }

            Session::flash('success', "Screenshot „{$att->originalFilename}“ wurde erfolgreich angehängt.");
        } catch (Throwable $e) {
            if ($request->isAjax() || str_contains((string) $request->header('Accept'), 'application/json')) {
                Response::json(['success' => false, 'error' => $e->getMessage()], 400);
                return;
            }
            Session::flash('error', 'Fehler beim Hochladen des Screenshots: ' . $e->getMessage());
        } finally {
            if ($tmpPasteFile !== null && is_file($tmpPasteFile)) {
                @unlink($tmpPasteFile);
            }
        }

        Response::redirect('/app-procurement/' . $procId);
    }

    public function delegateGate(Request $request, string $id, string $gateId): void
    {
        $procId   = (int) $id;
        $gId      = (int) $gateId;
        $actorId  = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');

        try {
            $proc = $this->procurementService->getRequestById($procId);
            $targetGate = $this->procurementService->getGateById($gId);
            if ($targetGate === null || $targetGate->procurementId !== $proc->id) {
                throw new NotFoundException('Prüf-Gate wurde nicht gefunden.');
            }

            $canAssign = $roleSlug === 'admin'
                || Session::hasPermission('procurement.gate.assign')
                || Session::hasPermission('procurement.manage')
                || $this->isUserAuthorizedForGate($targetGate, $proc, $actorId, $roleSlug);
            if ($actorId <= 0 || !$canAssign) {
                throw new ValidationException('Du bist nicht berechtigt, dieses Test-Gate zu delegieren.');
            }

            $assigneeType  = trim((string) $request->input('assignee_type', ''));
            $assigneeValue = trim((string) $request->input('assignee_value', ''));
            $reason        = trim((string) $request->input('reason', '')) ?: null;

            if ($assigneeType === 'requester') {
                $assigneeValue = (string) $proc->requesterUserId;
            }

            $dto = new DelegateProcurementTestGateDto(
                procurementId:  $procId,
                gateInstanceId: $gId,
                assigneeType:   $assigneeType,
                assigneeValue:  $assigneeValue,
                reason:         $reason,
                actorUserId:    $actorId,
            );

            $this->procurementService->delegateTestGate($dto, $request->ip(), $request->userAgent());
            Session::flash('success', "Test-Gate „{$targetGate->gateTitle}“ wurde erfolgreich delegiert.");
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Delegieren des Test-Gates: ' . $e->getMessage());
        }

        Response::redirect('/app-procurement/' . $procId . '#gate-card-' . $gId);
    }

    /**
     * @param list<\App\Models\AppProcurementGateInstance> $gates
     */
    private function canViewProcurement(
        \App\Models\AppProcurementRequest $proc,
        array $gates,
        int $userId,
        string $roleSlug,
    ): bool {
        $ctx = $this->accessService->buildContextFromSession();
        if ($ctx->userId !== $userId) {
            $rawPerms = Session::get('permissions', []);
            $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
            $ctx = $this->accessService->buildContext($userId, $roleSlug, $perms);
        }
        return $this->accessService->canViewProcurement($proc, $gates, $ctx);
    }

    private function isUserAuthorizedForGate(
        \App\Models\AppProcurementGateInstance $gate,
        \App\Models\AppProcurementRequest $proc,
        int $userId,
        string $roleSlug
    ): bool {
        $ctx = $this->accessService->buildContextFromSession();
        if ($ctx->userId !== $userId) {
            $rawPerms = Session::get('permissions', []);
            $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
            $ctx = $this->accessService->buildContext($userId, $roleSlug, $perms);
        }
        return $this->accessService->isAuthorizedForGate($gate, $proc, $ctx);
    }
}
