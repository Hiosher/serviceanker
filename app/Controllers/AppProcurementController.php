<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\PaginationDto;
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
use App\Exceptions\AuthorizationException;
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
    private \App\Repositories\CmdbTypeTemplateRepository $cmdbTypeTemplateRepository;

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
        ?\App\Repositories\CmdbTypeTemplateRepository $cmdbTypeTemplateRepository = null,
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
        $this->cmdbTypeTemplateRepository = $cmdbTypeTemplateRepository ?? new \App\Repositories\CmdbTypeTemplateRepository($pdo);
    }

    public function index(Request $request): void
    {
        $statusRaw = trim((string) $request->input('status', ''));
        $search    = trim((string) $request->input('q', ''));
        $tab       = trim((string) $request->input('tab', 'all'));

        $accessCtx  = $this->accessService->buildContextFromSession();
        $userId     = $accessCtx->userId;
        $roleSlug   = $accessCtx->roleSlug;
        $canViewAll = $accessCtx->hasViewAllPermission;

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

        $confidentialScope = (!$accessCtx->isAdmin && !$accessCtx->hasServiceCenterViewAll)
            ? $accessCtx
            : null;

        $allRequests = $this->procurementService->getAllRequests(
            $statusFilter,
            $search !== '' ? $search : null,
            $requesterFilter,
            $pendingForUser,
            $accessibleForUser,
            $confidentialScope
        );

        $paged = PaginationDto::paginateArray(
            allItems:        $allRequests,
            request:         $request,
            basePath:        '/app-procurement',
            queryParams:     [
                'tab'    => $tab !== '' && $tab !== 'all' ? $tab : '',
                'status' => $statusRaw,
                'q'      => $search,
            ],
            autoModeEnabled: true,
            viewportKey:     'procurement',
        );

        View::render('procurement/index', [
            'pageTitle'        => Translator::trans('procurement.titles.index'),
            'requests'         => $paged['items'],
            'pagination'       => $paged['pagination'],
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
                'pageTitle'  => Translator::trans('procurement.titles.select_blueprint'),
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

        $accessCtx = $this->accessService->buildContextFromSession();
        $isIrmEnabled = $this->moduleManagementService->isEnabled(SystemModule::IRM);
        $positions = $this->irmRepository->findAllPositions(true);
        $roles = $this->roleRepository->findAll();
        $users = $this->userRepository->findAllActive();
        // SA-AUD-H02: Vertrauliche Service-Center ohne Mitgliedschaft/view_all aus der Auswahl ausblenden
        $serviceCenters = array_values(array_filter(
            $this->serviceCenterRepository->findAllActive(),
            fn($sc): bool => $this->accessService->canSelectServiceCenterForRequest((int) $sc->id, $accessCtx)
        ));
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
            'pageTitle'             => Translator::trans('procurement.titles.create'),
            'blueprints'            => $blueprints,
            'activeBlueprint'       => $activeBlueprint,
            'governanceSchema'      => $governanceSchema,
            'deploymentModels'      => ApplicationDeploymentModel::cases(),
            'ciTypes'               => $this->cmdbTypeTemplateRepository->getAvailableTypes(),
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
            $targetCiType = $this->cmdbTypeTemplateRepository->resolveType($rawCiType)?->value ?? ($blueprint->defaultCiType ?? ($deployStr === 'saas' ? 'cloud_service' : 'software'));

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
                $scId = (int) ($blueprint->defaultServiceCenterId ?? 0);
            }

            // SA-AUD-H02: Zuordnung zu einem vertraulichen Service-Center ohne Zugriff strikt blockieren (auch für Entwürfe)
            $accessCtx = $this->accessService->buildContextFromSession();
            if ($scId > 0 && !$this->accessService->canSelectServiceCenterForRequest($scId, $accessCtx)) {
                throw new AuthorizationException(Translator::trans('procurement.messages.service_center_not_allowed'));
            }

            if ($submitImmediately) {
                $reqFieldErr = Translator::trans('procurement.messages.required_field_error');
                if ($isBoRequired && $rawBo === '') {
                    throw new ValidationException(Translator::trans('procurement.messages.business_owner_required'), ['business_owner' => $reqFieldErr]);
                }
                if ($isFaRequired && $rawFa === '') {
                    throw new ValidationException(Translator::trans('procurement.messages.functional_admin_required'), ['functional_admin' => $reqFieldErr]);
                }
                if ($isToRequired && $rawTo === '') {
                    throw new ValidationException(Translator::trans('procurement.messages.technical_owner_required'), ['technical_owner' => $reqFieldErr]);
                }
                if ($scId <= 0) {
                    throw new ValidationException(Translator::trans('procurement.messages.service_center_required'), ['service_center_id' => $reqFieldErr]);
                }
                if (!$blueprint->isServiceCenterAllowed($scId)) {
                    throw new ValidationException(
                        Translator::trans('procurement.messages.service_center_not_allowed'),
                        ['service_center_id' => Translator::trans('procurement.messages.service_center_not_allowed_field')]
                    );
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
                                throw new ValidationException(Translator::trans('procurement.messages.gov_field_required', ['label' => (string) ($gf['label'] ?? $gKey)]), [$gKey => $reqFieldErr]);
                            }
                        } else {
                            $cVal = $request->input('intake_' . $gKey, null);
                            if ($cVal === null || trim((string) $cVal) === '') {
                                throw new ValidationException(Translator::trans('procurement.messages.gov_field_required', ['label' => (string) ($gf['label'] ?? $gKey)]), ['intake_' . $gKey => $reqFieldErr]);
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
                Response::abort($request, 403, Translator::trans('procurement.messages.not_authenticated'));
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
                aiAssisted:           filter_var($request->input('ai_assisted', false), FILTER_VALIDATE_BOOL),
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
                ? Translator::trans('procurement.messages.created_submitted', ['number' => $created->requestNumber])
                : Translator::trans('procurement.messages.created_draft', ['number' => $created->requestNumber, 'app' => $created->applicationName]);
            Session::flash('success', $flashMsg);
            Response::redirect('/app-procurement/' . $created->id);
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app-procurement/create' . ($blueprintId > 0 ? '?blueprint_id=' . $blueprintId : ''));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.create_error', ['error' => $e->getMessage()]));
            Response::redirect('/app-procurement/create');
        }
    }

    public function edit(Request $request, string $id): void
    {
        try {
            $proc = $this->procurementService->getRequestById((int) $id);
            $actorId = (int) Session::get('user_id', 0);
            $ctx = $this->accessService->buildContextFromSession();
            if ($actorId <= 0 || ($proc->requesterUserId !== $actorId && !$this->accessService->canManageProcurement($proc, $ctx))) {
                Response::abort($request, 403, Translator::trans('procurement.messages.edit_draft_forbidden'));
            }
            if ($proc->status !== ProcurementStatus::DRAFT) {
                Session::flash('error', Translator::trans('procurement.messages.submitted_not_editable'));
                Response::redirect('/app-procurement/' . $proc->id);
                return;
            }

            $blueprint = $this->blueprintService->getBlueprintById($proc->blueprintId);
            $blueprints = $this->blueprintService->getAllBlueprints(true);

            $accessCtx = $this->accessService->buildContextFromSession();
            $isIrmEnabled = $this->moduleManagementService->isEnabled(SystemModule::IRM);
            $positions = $this->irmRepository->findAllPositions(true);
            $roles = $this->roleRepository->findAll();
            $users = $this->userRepository->findAllActive();
            // SA-AUD-H02: Vertrauliche Service-Center ohne Berechtigung ausblenden (bereits zugewiesenes SC beibehalten)
            $serviceCenters = array_values(array_filter(
                $this->serviceCenterRepository->findAllActive(),
                fn($sc): bool => (int) $sc->id === (int) ($proc->serviceCenterId ?? 0)
                    || $this->accessService->canSelectServiceCenterForRequest((int) $sc->id, $accessCtx)
            ));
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
                'pageTitle'          => Translator::trans('procurement.titles.edit', ['number' => $proc->requestNumber]),
                'procurement'        => $proc,
                'predecessorProc'    => $predecessorProc,
                'rejectionDetails'   => $rejectionDetails,
                'activeBlueprint'    => $blueprint,
                'governanceSchema'   => $governanceSchema,
                'blueprints'         => $blueprints,
                'deploymentModels'   => ApplicationDeploymentModel::cases(),
                'ciTypes'            => $this->cmdbTypeTemplateRepository->getAvailableTypes(),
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
            $ctx = $this->accessService->buildContextFromSession();
            if ($actorId <= 0 || ($proc->requesterUserId !== $actorId && !$this->accessService->canManageProcurement($proc, $ctx))) {
                Response::abort($request, 403, Translator::trans('procurement.messages.update_draft_forbidden'));
            }
            $blueprint = $this->blueprintService->getBlueprintById($proc->blueprintId);
            $targetCiType = $this->cmdbTypeTemplateRepository->resolveType($rawCiType)?->value ?? ($proc->targetCiType ?? $blueprint->defaultCiType ?? 'software');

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
                $scId = (int) ($proc->serviceCenterId ?? $blueprint->defaultServiceCenterId ?? 0);
            }

            // SA-AUD-H02: Wechsel auf ein vertrauliches Service-Center ohne Zugriff strikt blockieren (auch für Entwürfe)
            if (
                $scId > 0
                && $scId !== (int) ($proc->serviceCenterId ?? 0)
                && !$this->accessService->canSelectServiceCenterForRequest($scId, $ctx)
            ) {
                throw new AuthorizationException(Translator::trans('procurement.messages.service_center_not_allowed'));
            }

            if ($submitImmediately) {
                $reqFieldErr = Translator::trans('procurement.messages.required_field_error');
                if ($isBoRequired && $rawBo === '') {
                    throw new ValidationException(Translator::trans('procurement.messages.business_owner_required'), ['business_owner' => $reqFieldErr]);
                }
                if ($isFaRequired && $rawFa === '') {
                    throw new ValidationException(Translator::trans('procurement.messages.functional_admin_required'), ['functional_admin' => $reqFieldErr]);
                }
                if ($isToRequired && $rawTo === '') {
                    throw new ValidationException(Translator::trans('procurement.messages.technical_owner_required'), ['technical_owner' => $reqFieldErr]);
                }
                if ($scId <= 0) {
                    throw new ValidationException(Translator::trans('procurement.messages.service_center_required'), ['service_center_id' => $reqFieldErr]);
                }
                if (!$blueprint->isServiceCenterAllowed($scId)) {
                    throw new ValidationException(
                        Translator::trans('procurement.messages.service_center_not_allowed'),
                        ['service_center_id' => Translator::trans('procurement.messages.service_center_not_allowed_field')]
                    );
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
                                throw new ValidationException(Translator::trans('procurement.messages.gov_field_required', ['label' => (string) ($gf['label'] ?? $gKey)]), [$gKey => $reqFieldErr]);
                            }
                        } else {
                            $cVal = $request->input('intake_' . $gKey, null);
                            if ($cVal === null || trim((string) $cVal) === '') {
                                throw new ValidationException(Translator::trans('procurement.messages.gov_field_required', ['label' => (string) ($gf['label'] ?? $gKey)]), ['intake_' . $gKey => $reqFieldErr]);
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
                Response::abort($request, 403, Translator::trans('procurement.messages.not_authenticated'));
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
                ? Translator::trans('procurement.messages.updated_submitted', ['number' => $updated->requestNumber])
                : Translator::trans('procurement.messages.updated_draft', ['number' => $updated->requestNumber]);
            Session::flash('success', $flashMsg);
            Response::redirect('/app-procurement/' . $updated->id);
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app-procurement/' . $id . '/edit');
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.update_error', ['error' => $e->getMessage()]));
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
                Response::abort($request, 403, Translator::trans('procurement.messages.view_forbidden'));
            }

            $allComments = $this->procurementService->getCommentsForRequest($proc->id);
            $attachments = $this->procurementService->getAttachmentsForRequest($proc->id);
            $votes = $this->procurementService->getVotesForRequest($proc->id);
            $clarifications = $this->procurementService->getClarificationsForRequest($proc->id);
            $isReadOnlyRevisor = Session::isReadOnlyRevisor();
            $canDecideGates = false;
            $canVote        = false;
            $isCenterLead   = $this->accessService->canLeadProcurementCenter($proc, $accessCtx);
            $canReopen      = !$isReadOnlyRevisor && ($accessCtx->isAdmin || ($isCenterLead && (Session::hasPermission('procurement.gate.reopen') || $accessCtx->hasManagePermission)));
            $canAssignAnyGate = !$isReadOnlyRevisor && ($accessCtx->isAdmin || ($isCenterLead && (Session::hasPermission('procurement.gate.assign') || $accessCtx->hasManagePermission)));
            $canAdhoc       = !$isReadOnlyRevisor && ($accessCtx->isAdmin || ($isCenterLead && (Session::hasPermission('procurement.gate.adhoc') || $accessCtx->hasManagePermission)));
            $canClarify     = false;
            $canTransition  = !$isReadOnlyRevisor && ($accessCtx->isAdmin || Session::hasPermission('procurement.transition') || $accessCtx->hasManagePermission);
            $canExportPdf   = true;
            $aiAvailable    = $this->aiAssistantService->isAiAnalysisAvailable($proc->serviceCenterId);

            $userServiceCenterIds     = $accessCtx->serviceCenterIds;
            $userLeadServiceCenterIds = $accessCtx->leadServiceCenterIds;
            $userPositionIds          = $accessCtx->positionIds;

            $gateAuthMap = [];
            $gateOverrideMap = [];
            $myActiveGates = [];
            foreach ($gates as $g) {
                $isAuthorized = !$isReadOnlyRevisor && $this->accessService->isAuthorizedForGate($g, $proc, $accessCtx);
                $isOverride   = !$isReadOnlyRevisor && !$isAuthorized && $this->accessService->canOverrideGate($g, $proc, $accessCtx);
                $gateAuthMap[$g->id] = $isAuthorized;
                $gateOverrideMap[$g->id] = $isOverride;
                // „Mein Prüf-Fokus“ bleibt strikt auf reguläre Zuweisungen + Vertretungen begrenzt (F-079)
                if ($isAuthorized && $g->isActionable() && !$proc->status->isTerminal() && $proc->status !== ProcurementStatus::DRAFT) {
                    $myActiveGates[] = $g;
                }
            }

            // SA-M15 / SA-AUD-H02: Interne Beschaffungskommentare (is_internal = 1) vor reinen Antragstellern
            // (inkl. requester-Gates) und unberechtigten Nicht-Mitgliedern vertraulicher SCs verbergen
            $canSeeInternalComments = $this->accessService->canSeeInternalEntries($proc, $gates, $accessCtx);
            $comments = $canSeeInternalComments
                ? $allComments
                : array_values(array_filter($allComments, static fn($c): bool => !$c->isInternal));

            $serviceCenters = array_values(array_filter(
                $this->serviceCenterRepository->findAllActive(),
                fn($sc): bool => (int) $sc->id === (int) ($proc->serviceCenterId ?? 0)
                    || $this->accessService->canSelectServiceCenterForRequest((int) $sc->id, $accessCtx)
            ));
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
            $canRestart = !$isReadOnlyRevisor && ($proc->status === ProcurementStatus::REJECTED) && (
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

            if (!$canSeeInternalComments) {
                $attachments = array_values(array_filter($attachments, static fn($a): bool => !$a->isInternal));
                $emails      = array_values(array_filter($emails, static fn($e): bool => !$e->isInternal));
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
            $canSendEmail   = !$isReadOnlyRevisor && ($accessCtx->isAdmin || Session::hasPermission('procurement.email.send'));

            View::render('procurement/show', [
                'pageTitle'          => Translator::trans('procurement.titles.show', [
                    'number' => $proc->requestNumber,
                    'app'    => $proc->applicationName,
                ]),
                'procurement'        => $proc,
                'predecessorProc'    => $predecessorProc,
                'rejectionDetails'   => $rejectionDetails,
                'successors'         => $successors,
                'canRestart'         => $canRestart,
                'gates'              => $gates,
                'gateAuthMap'        => $gateAuthMap,
                'gateOverrideMap'    => $gateOverrideMap,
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
                'ciTypes'            => $this->cmdbTypeTemplateRepository->getAvailableTypes(),
                'serviceCenters'     => $serviceCenters,
                'positions'          => $positions,
                'roles'              => $roles,
                'users'              => $users,
                'serviceCenterMap'     => $serviceCenterMap,
                'positionMap'          => $positionMap,
                'roleMap'              => $roleMap,
                'userMap'              => $userMap,
                'userServiceCenterIds'     => $userServiceCenterIds,
                'userLeadServiceCenterIds' => $userLeadServiceCenterIds,
                'userPositionIds'          => $userPositionIds,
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
            $ctx = $this->accessService->buildContextFromSession();
            $canSubmit = $actorId > 0 && (
                $proc->requesterUserId === $actorId
                || $this->accessService->canManageProcurement($proc, $ctx)
            );

            if (!$canSubmit) {
                throw new ValidationException(Translator::trans('procurement.messages.submit_draft_forbidden'));
            }

            $submitted = $this->procurementService->submitDraft(
                $procId,
                $actorId,
                $request->ip(),
                $request->userAgent()
            );

            Session::flash('success', Translator::trans('procurement.messages.draft_submitted', ['number' => $submitted->requestNumber]));
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.submit_error', ['error' => $e->getMessage()]));
        }

        Response::redirect('/app-procurement/' . $id);
    }

    public function restart(Request $request, string $id): void
    {
        try {
            $procId  = (int) $id;
            $actorId = (int) Session::get('user_id', 0);
            $proc    = $this->procurementService->getRequestById($procId);
            $ctx     = $this->accessService->buildContextFromSession();
            $canRestart = ($proc->status === ProcurementStatus::REJECTED) && $actorId > 0 && (
                $proc->requesterUserId === $actorId
                || $this->accessService->canManageProcurement($proc, $ctx)
            );

            if (!$canRestart) {
                throw new ValidationException(Translator::trans('procurement.messages.restart_forbidden'));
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

            Session::flash('success', Translator::trans('procurement.messages.restarted_success', [
                'new_number' => $created->requestNumber,
                'old_number' => $proc->requestNumber,
            ]));
            Response::redirect('/app-procurement/' . $created->id . '/edit');
            return;
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.restart_error', ['error' => $e->getMessage()]));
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
                throw new NotFoundException(Translator::trans('procurement.messages.gate_not_found'));
            }

            $actorId = (int) Session::get('user_id', 0);
            $proc = $this->procurementService->getRequestById($procId);
            $gateAuth = $this->resolveGateDecisionAuthorization($targetGate, $proc);
            if ($actorId <= 0 || !$gateAuth['authorized']) {
                throw new ValidationException(Translator::trans('procurement.messages.gate_decide_forbidden'));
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
                isOverride:            $gateAuth['is_override'],
            );

            $this->procurementService->submitGateDecision($dto, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('procurement.messages.gate_decided_success', [
                'title'  => $targetGate->gateTitle,
                'status' => $decisionStatus->label(),
            ]));
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.gate_decide_error', ['error' => $e->getMessage()]));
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
                throw new NotFoundException(Translator::trans('procurement.messages.gate_not_found'));
            }

            $actorId  = (int) Session::get('user_id', 0);
            $gateAuth = $this->resolveGateDecisionAuthorization($targetGate, $proc);
            if ($actorId <= 0 || !$gateAuth['authorized']) {
                throw new ValidationException(Translator::trans('procurement.messages.gate_vote_forbidden'));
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
                onBehalfOfUserId: (!$gateAuth['is_override'] && $onBehalf > 0) ? $onBehalf : null,
                isOverride:       $gateAuth['is_override'],
            );

            $this->procurementService->submitGateVote($dto, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('procurement.messages.gate_vote_success'));
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.gate_vote_error', ['error' => $e->getMessage()]));
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function requestClarification(Request $request, string $id, string $gateId): void
    {
        try {
            $procId   = (int) $id;
            $gId      = (int) $gateId;
            $actorId  = (int) Session::get('user_id', 0);
            $proc     = $this->procurementService->getRequestById($procId);
            $targetGate = $this->procurementService->getGateById($gId);
            if ($targetGate === null || $targetGate->procurementId !== $proc->id) {
                throw new NotFoundException(Translator::trans('procurement.messages.gate_not_found_full'));
            }
            $gateAuth = $this->resolveGateDecisionAuthorization($targetGate, $proc);
            if ($actorId <= 0 || !$gateAuth['authorized']) {
                throw new ValidationException(Translator::trans('procurement.messages.clarify_forbidden'));
            }
            $question = trim((string) $request->input('question', ''));

            $dto = new RequestClarificationDto(
                procurementId:  $procId,
                gateInstanceId: $gId,
                actorUserId:    $actorId,
                question:       $question,
            );

            $this->procurementService->requestClarification($dto, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('procurement.messages.clarify_sent'));
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.clarify_error', ['error' => $e->getMessage()]));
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
            $ctx      = $this->accessService->buildContextFromSession();
            if ($actorId <= 0 || ($proc->requesterUserId !== $actorId && !$this->accessService->canManageProcurement($proc, $ctx))) {
                throw new ValidationException(Translator::trans('procurement.messages.clarify_answer_forbidden'));
            }
            $clarOwned = false;
            foreach ($this->procurementService->getClarificationsForRequest($procId) as $clar) {
                if ($clar->id === $cId && $clar->procurementId === $procId) {
                    $clarOwned = true;
                    break;
                }
            }
            if (!$clarOwned) {
                throw new NotFoundException(Translator::trans('procurement.messages.clarify_not_found', ['id' => $cId]));
            }
            $answer = trim((string) $request->input('answer', ''));

            $dto = new AnswerClarificationDto(
                clarificationId: $cId,
                actorUserId:     $actorId,
                answer:          $answer,
            );

            $this->procurementService->answerClarification($dto, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('procurement.messages.clarify_answered'));
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.clarify_answer_error', ['error' => $e->getMessage()]));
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
            $proc     = $this->procurementService->getRequestById($procId);
            $accessCtx = $this->accessService->buildContextFromSession();
            $isCenterLead = $this->accessService->canLeadProcurementCenter($proc, $accessCtx);
            if (
                $actorId <= 0
                || (!$accessCtx->isAdmin && (!$isCenterLead || (!Session::hasPermission('procurement.gate.reopen') && !Session::hasPermission('procurement.manage'))))
            ) {
                throw new ValidationException(Translator::trans('procurement.messages.gate_reopen_forbidden'));
            }
            $reason = trim((string) $request->input('reason', ''));

            $dto = new ReopenGateDto(
                procurementId:  $procId,
                gateInstanceId: $gId,
                actorUserId:    $actorId,
                reason:         $reason,
            );

            $this->procurementService->reopenGate($dto, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('procurement.messages.gate_reopened'));
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.gate_reopen_error', ['error' => $e->getMessage()]));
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
                throw new NotFoundException(Translator::trans('procurement.messages.gate_not_found'));
            }

            $actorId  = (int) Session::get('user_id', 0);
            $roleSlug = (string) Session::get('role_slug', 'requester');

            $accessCtx    = $this->accessService->buildContextFromSession();
            $isCenterLead = $this->accessService->canLeadProcurementCenter($proc, $accessCtx);
            $canAssignAny = $accessCtx->isAdmin
                || ($isCenterLead && (Session::hasPermission('procurement.gate.assign') || Session::hasPermission('procurement.manage')));

            $isAssigned = $this->isUserAuthorizedForGate($targetGate, $proc, $actorId, $roleSlug);

            if ($actorId <= 0 || (!$canAssignAny && !$isAssigned)) {
                throw new ValidationException(Translator::trans('procurement.messages.gate_reassign_forbidden'));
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
            Session::flash('success', Translator::trans('procurement.messages.gate_reassigned', ['title' => $targetGate->gateTitle]));
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.gate_reassign_error', ['error' => $e->getMessage()]));
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function insertAdhocGate(Request $request, string $id): void
    {
        try {
            $procId    = (int) $id;
            $actorId   = (int) Session::get('user_id', 0);
            $proc      = $this->procurementService->getRequestById($procId);
            $ctx       = $this->accessService->buildContextFromSession();
            if ($actorId <= 0 || !$this->accessService->canManageOrLeadProcurement($proc, $ctx, requireLead: true)) {
                Response::abort($request, 403, Translator::trans('procurement.messages.access_denied'));
                return;
            }
            $title     = trim((string) $request->input('gate_title', ''));
            $stageKey  = trim((string) $request->input('stage_key', 'stage_adhoc'));
            $afterKey  = trim((string) $request->input('insert_after_gate_key', '')) ?: null;
            $assignType= trim((string) $request->input('assignee_type', 'role'));
            $assignVal = trim((string) $request->input('assignee_value', 'agent'));
            if ($assignType === 'requester') {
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
            Session::flash('success', Translator::trans('procurement.messages.adhoc_inserted', ['title' => $title]));
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.adhoc_error', ['error' => $e->getMessage()]));
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function sendEmail(Request $request, string $id): void
    {
        $procId = (int) $id;
        try {
            $accessCtx = $this->accessService->buildContextFromSession();
            if ($accessCtx->userId <= 0) {
                Response::abort($request, 403, Translator::trans('procurement.messages.not_authenticated'));
                return;
            }
            if (Session::isReadOnlyRevisor() || (!$accessCtx->isAdmin && !Session::hasPermission('procurement.email.send'))) {
                Response::abort($request, 403, Translator::trans('procurement.messages.email_send_forbidden'));
                return;
            }

            $proc  = $this->procurementService->getRequestById($procId);
            $gates = $this->procurementService->getGatesForRequest($proc->id);
            if (!$this->accessService->canViewProcurement($proc, $gates, $accessCtx)) {
                Response::abort($request, 403, Translator::trans('procurement.messages.dossier_access_forbidden'));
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

            $msg = $pauseSla
                ? Translator::trans('procurement.messages.email_queued_with_pause', ['recipient' => $sent->toEmail])
                : Translator::trans('procurement.messages.email_queued', ['recipient' => $sent->toEmail]);
            Session::flash('success', $msg);
        } catch (ValidationException|NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.email_send_error', ['error' => $e->getMessage()]));
        }

        Response::redirect('/app-procurement/' . $procId . '#procurement-emails');
    }

    public function resumeVendorPause(Request $request, string $id): void
    {
        $procId = (int) $id;
        try {
            $accessCtx = $this->accessService->buildContextFromSession();
            if ($accessCtx->userId <= 0) {
                Response::abort($request, 403, Translator::trans('procurement.messages.not_authenticated'));
                return;
            }
            if (Session::isReadOnlyRevisor() || (!$accessCtx->isAdmin && !Session::hasPermission('procurement.email.send'))) {
                Response::abort($request, 403, Translator::trans('procurement.messages.vendor_pause_resume_forbidden'));
                return;
            }

            $proc  = $this->procurementService->getRequestById($procId);
            $gates = $this->procurementService->getGatesForRequest($proc->id);
            if (!$this->accessService->canViewProcurement($proc, $gates, $accessCtx)) {
                Response::abort($request, 403, Translator::trans('procurement.messages.dossier_access_forbidden'));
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
                Session::flash('success', Translator::trans('procurement.messages.vendor_pause_resumed'));
            } else {
                Session::flash('info', Translator::trans('procurement.messages.vendor_pause_none_active'));
            }
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.vendor_pause_resume_error', ['error' => $e->getMessage()]));
        }

        Response::redirect('/app-procurement/' . $procId . '#procurement-emails');
    }

    public function updateVendorContact(Request $request, string $id): void
    {
        $procId = (int) $id;
        try {
            $accessCtx = $this->accessService->buildContextFromSession();
            if ($accessCtx->userId <= 0) {
                Response::abort($request, 403, Translator::trans('procurement.messages.not_authenticated'));
                return;
            }
            if (Session::isReadOnlyRevisor() || (!$accessCtx->isAdmin && !Session::hasPermission('procurement.email.send'))) {
                Response::abort($request, 403, Translator::trans('procurement.messages.vendor_contact_forbidden'));
                return;
            }

            $proc  = $this->procurementService->getRequestById($procId);
            $gates = $this->procurementService->getGatesForRequest($proc->id);
            if (!$this->accessService->canViewProcurement($proc, $gates, $accessCtx)) {
                Response::abort($request, 403, Translator::trans('procurement.messages.dossier_access_forbidden'));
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

            Session::flash('success', Translator::trans('procurement.messages.vendor_contact_saved'));
        } catch (ValidationException|NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.vendor_contact_error', ['error' => $e->getMessage()]));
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
                throw new ValidationException(Translator::trans('procurement.messages.comment_forbidden'));
            }
            $accessCtx = $this->accessService->buildContextFromSession();
            // SA-M15 / SA-AUD-H02: Nur berechtigte Prüfer/Bearbeiter (niemals requester-Gates oder Revisoren)
            // dürfen interne Kommentare erstellen
            $isRevisor = Session::isReadOnlyRevisor()
                || $accessCtx->roleSlug === 'revisor'
                || in_array('revisor', $accessCtx->matchedRoleSlugs, true);
            $canPostInternal = !$isRevisor
                && $this->accessService->canSeeInternalEntries($proc, $gates, $accessCtx);

            $body   = trim((string) $request->input('body', ''));
            $type   = (string) $request->input('comment_type', 'note');
            // SA-M15: Nur berechtigte Prüfer/Bearbeiter dürfen interne Kommentare erstellen
            $internal = $canPostInternal && (((string) $request->input('is_internal', '0')) === '1');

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
            Session::flash('success', Translator::trans('procurement.messages.comment_added'));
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
                throw new ValidationException(Translator::trans('procurement.messages.upload_forbidden'));
            }
            $file   = $request->file('document');
            if ($file === null || !$file->isValidUpload() || !is_file($file->tmpPath)) {
                throw new ValidationException(Translator::trans('procurement.messages.upload_invalid_file'));
            }

            $originalName = $file->originalName !== '' ? $file->originalName : 'dokument.txt';
            $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            $allowedExtensions = ['pdf', 'txt', 'csv', 'md', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'png', 'jpg', 'jpeg', 'gif', 'webp'];
            if ($ext === '' || !in_array($ext, $allowedExtensions, true)) {
                throw new ValidationException(Translator::trans('procurement.messages.upload_invalid_type'));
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

            $uploadMsgKey = $att->hasExtractedText()
                ? 'procurement.messages.upload_success_extracted'
                : 'procurement.messages.upload_success';
            Session::flash('success', Translator::trans($uploadMsgKey, [
                'filename' => $att->originalFilename,
                'category' => $cat->label(),
            ]));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.upload_error', ['error' => $e->getMessage()]));
        }

        Response::redirect('/app-procurement/' . (int) $id);
    }

    public function downloadAttachment(Request $request, string $id, string $attachmentId): void
    {
        try {
            $proc = $this->procurementService->getRequestById((int) $id);
        } catch (NotFoundException) {
            Response::abort($request, 404, Translator::trans('procurement.messages.dossier_not_found'));
        }

        $gates = $this->procurementService->getGatesForRequest($proc->id);
        $actorId = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if (!$this->canViewProcurement($proc, $gates, $actorId, $roleSlug)) {
            Response::abort($request, 403, Translator::trans('procurement.messages.download_forbidden'));
        }

        $att = $this->procurementRepository->findAttachmentById((int) $attachmentId);
        if ($att === null || $att->procurementId !== $proc->id || !is_file($att->storagePath)) {
            Session::flash('error', Translator::trans('procurement.messages.attachment_not_found'));
            Response::redirect('/app-procurement/' . $proc->id);
            return;
        }

        if ($att->isInternal && !$this->canSeeInternalProcurementEntries($proc, $gates)) {
            Response::abort($request, 403, Translator::trans('procurement.messages.download_forbidden'));
            return;
        }

        $baseReal = realpath($this->procurementService->getStorageBaseDir());
        $fileReal = realpath($att->storagePath);
        if ($baseReal === false || $fileReal === false || !str_starts_with($fileReal, $baseReal . DIRECTORY_SEPARATOR)) {
            Response::abort($request, 403, Translator::trans('procurement.messages.invalid_storage_path'));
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
            $actorId = (int) Session::get('user_id', 0);
            $proc = $this->procurementService->getRequestById($procId);
            $ctx = $this->accessService->buildContextFromSession();
            if ($actorId <= 0 || !$this->accessService->canManageOrLeadProcurement($proc, $ctx, requireLead: true)) {
                Response::abort($request, 403, Translator::trans('procurement.messages.access_denied'));
                return;
            }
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
            Session::flash('success', Translator::trans('procurement.messages.transition_success', ['number' => $updated->requestNumber]));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.transition_error', ['error' => $e->getMessage()]));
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
                Response::abort($request, 403, Translator::trans('procurement.messages.pdf_export_forbidden'));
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
            $canSeeInternal = $this->canSeeInternalProcurementEntries($proc, $gates);
            if (!$canSeeInternal) {
                $attachments = array_values(array_filter($attachments, static fn($a): bool => !$a->isInternal));
                $emails      = array_values(array_filter($emails, static fn($e): bool => !$e->isInternal));
            }
            $pdfBytes = $this->pdfService->generateDossierPdf(
                $proc,
                $gates,
                $attachments,
                $votes,
                $clarifications,
                $assigneeLookups,
                $testCases,
                [],
                $emails,
                null,
                !$canSeeInternal
            );
            $safeNum   = preg_replace('/[^A-Za-z0-9\-_]/', '_', $proc->requestNumber) ?: 'Dossier';
            $filename  = str_replace(["\r", "\n", "\0", '"', '/', '\\'], '_', Translator::trans('procurement.common.pdf_filename_prefix') . "_{$safeNum}.pdf");

            Response::sendSecurityHeaders();
            header("Content-Security-Policy: sandbox; default-src 'none'; frame-ancestors 'none'");
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, no-transform, no-store, must-revalidate');
            header('Content-Length: ' . (string) strlen($pdfBytes));
            echo $pdfBytes;
            exit;
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.pdf_export_error', ['error' => $e->getMessage()]));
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
                throw new NotFoundException(Translator::trans('procurement.messages.gate_not_found_full'));
            }
            $gateAuth = $this->resolveGateDecisionAuthorization($gate, $proc);
            if ($actorId <= 0 || !$gateAuth['authorized']) {
                throw new ValidationException(Translator::trans('procurement.messages.test_case_edit_forbidden'));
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

            Session::flash('success', Translator::trans('procurement.messages.test_case_saved', ['title' => $saved->testCaseTitle]));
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
            Session::flash('error', Translator::trans('procurement.messages.test_case_save_error', ['error' => $e->getMessage()]));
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
                throw new NotFoundException(Translator::trans('procurement.messages.test_case_not_found', ['id' => $cId]));
            }
            $gate = $this->procurementService->getGateById($tc->gateInstanceId);
            $gateAuth = $gate !== null ? $this->resolveGateDecisionAuthorization($gate, $proc) : ['authorized' => false, 'is_override' => false];
            if ($gate === null || $actorId <= 0 || !$gateAuth['authorized']) {
                throw new ValidationException(Translator::trans('procurement.messages.test_case_delete_forbidden'));
            }
            $this->testService->deleteTestCase($cId, $actorId, $request->ip(), $request->userAgent(), $procId);

            if ($request->isAjax() || str_contains((string) $request->header('Accept'), 'application/json')) {
                Response::json(['success' => true]);
                return;
            }

            Session::flash('success', Translator::trans('procurement.messages.test_case_deleted'));
        } catch (Throwable $e) {
            if ($request->isAjax() || str_contains((string) $request->header('Accept'), 'application/json')) {
                Response::json(['success' => false, 'error' => $e->getMessage()], 400);
                return;
            }
            Session::flash('error', Translator::trans('procurement.messages.test_case_delete_error', ['error' => $e->getMessage()]));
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
                throw new NotFoundException(Translator::trans('procurement.messages.test_case_not_found', ['id' => $cId]));
            }
            $gate = $this->procurementService->getGateById($tc->gateInstanceId);
            $gateAuth = $gate !== null ? $this->resolveGateDecisionAuthorization($gate, $proc) : ['authorized' => false, 'is_override' => false];
            if ($gate === null || $actorId <= 0 || !$gateAuth['authorized']) {
                throw new ValidationException(Translator::trans('procurement.messages.screenshot_upload_forbidden'));
            }
            $dataUri = $request->input('data_uri');
            $tmpFile = null;
            $origFilename = 'screenshot_' . date('Ymd_His') . '.png';

            if (is_string($dataUri) && str_starts_with($dataUri, 'data:')) {
                if (preg_match('/^data:([^;]+);base64,(.*)$/', $dataUri, $matches)) {
                    $declaredMime = strtolower(trim($matches[1]));
                    // Base64-Größenlimit VOR Dekodierung/Temp-Write (10 MB Rohdaten ≈ 14 MB Base64, MED-09)
                    if (strlen($matches[2]) > 14 * 1024 * 1024) {
                        throw new ValidationException('Der Screenshot überschreitet das maximale Größenlimit von 10 MB.');
                    }
                    $data = base64_decode($matches[2], true);
                    if ($data === false || $data === '' || strlen($data) > 10 * 1024 * 1024) {
                        throw new ValidationException(Translator::trans('procurement.messages.screenshot_invalid_clipboard'));
                    }
                    $tmpPasteFile = tempnam(sys_get_temp_dir(), 'test_paste_');
                    if ($tmpPasteFile === false) {
                        throw new \RuntimeException(Translator::trans('procurement.messages.screenshot_temp_file_failed'));
                    }
                    @chmod($tmpPasteFile, 0600);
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
                    throw new ValidationException(Translator::trans('procurement.messages.screenshot_invalid_data_uri'));
                }
            } else {
                $uploaded = $request->file('screenshot');
                if ($uploaded !== null && $uploaded->isValidUpload() && is_file($uploaded->tmpPath)) {
                    $tmpFile = $uploaded->tmpPath;
                    $origFilename = $uploaded->originalName !== '' ? $uploaded->originalName : 'screenshot.png';
                } else {
                    throw new ValidationException(Translator::trans('procurement.messages.screenshot_no_data'));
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

            Session::flash('success', Translator::trans('procurement.messages.screenshot_attached', ['filename' => $att->originalFilename]));
        } catch (Throwable $e) {
            if ($request->isAjax() || str_contains((string) $request->header('Accept'), 'application/json')) {
                Response::json(['success' => false, 'error' => $e->getMessage()], 400);
                return;
            }
            Session::flash('error', Translator::trans('procurement.messages.screenshot_upload_error', ['error' => $e->getMessage()]));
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
                throw new NotFoundException(Translator::trans('procurement.messages.gate_not_found_full'));
            }

            $ctx = $this->accessService->buildContextFromSession();
            $isConfidentialBlocked = $this->accessService->isConfidentialCenterRestrictedForContext($proc->serviceCenterId, $ctx)
                && !in_array((int) $proc->serviceCenterId, $ctx->serviceCenterIds, true);
            $canAssign = !$isConfidentialBlocked && (
                $this->accessService->canManageOrLeadProcurement($proc, $ctx, requireLead: true)
                || $this->isUserAuthorizedForGate($targetGate, $proc, $actorId, $roleSlug)
            );
            if ($actorId <= 0 || !$canAssign) {
                throw new ValidationException(Translator::trans('procurement.messages.test_gate_delegate_forbidden'));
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
            Session::flash('success', Translator::trans('procurement.messages.test_gate_delegated', ['title' => $targetGate->gateTitle]));
        } catch (ValidationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.test_gate_delegate_error', ['error' => $e->getMessage()]));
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

    /**
     * @param list<\App\Models\AppProcurementGateInstance> $gates
     */
    private function canSeeInternalProcurementEntries(
        \App\Models\AppProcurementRequest $proc,
        array $gates,
    ): bool {
        $ctx = $this->accessService->buildContextFromSession();
        return $this->accessService->canSeeInternalEntries($proc, $gates, $ctx);
    }

    /**
     * Ermittelt zentral, ob der angemeldete Benutzer für ein Prüf-Gate regulär zugewiesen
     * oder über das 4AP-Sonderrecht `approval.override` zur Entscheidung berechtigt ist (F-079).
     *
     * @return array{authorized: bool, is_override: bool}
     */
    private function resolveGateDecisionAuthorization(
        \App\Models\AppProcurementGateInstance $gate,
        \App\Models\AppProcurementRequest $proc,
    ): array {
        $ctx = $this->accessService->buildContextFromSession();
        if ($this->accessService->isAuthorizedForGate($gate, $proc, $ctx)) {
            return ['authorized' => true, 'is_override' => false];
        }
        if ($this->accessService->canOverrideGate($gate, $proc, $ctx)) {
            return ['authorized' => true, 'is_override' => true];
        }
        return ['authorized' => false, 'is_override' => false];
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
