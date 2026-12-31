<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\PaginationDto;
use App\DTOs\Procurement\SaveProcurementBlueprintDto;
use App\Enums\ProcurementDocumentCategory;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\IrmRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use App\Services\AppProcurementBlueprintService;
use App\Services\AppProcurementPdfService;
use PDO;
use Throwable;

final readonly class AppProcurementBlueprintController
{
    private AppProcurementBlueprintService $blueprintService;
    private AppProcurementPdfService $procurementPdfService;
    private ServiceCenterRepository $serviceCenterRepository;
    private RoleRepository $roleRepository;
    private UserRepository $userRepository;
    private IrmRepository $irmRepository;
    private \App\Repositories\SlaRepository $slaRepository;
    private \App\Repositories\CmdbTypeTemplateRepository $cmdbTypeTemplateRepository;

    public function __construct(
        ?AppProcurementBlueprintService $blueprintService = null,
        ?ServiceCenterRepository $serviceCenterRepository = null,
        ?RoleRepository $roleRepository = null,
        ?UserRepository $userRepository = null,
        ?IrmRepository $irmRepository = null,
        ?\App\Repositories\SlaRepository $slaRepository = null,
        ?AppProcurementPdfService $procurementPdfService = null,
        ?\App\Repositories\CmdbTypeTemplateRepository $cmdbTypeTemplateRepository = null,
    ) {
        $pdo = null;
        try {
            $pdo = Database::getConnection();
        } catch (Throwable) {
            $pdo = new class extends PDO { public function __construct() {} };
        }

        $this->blueprintService        = $blueprintService ?? new AppProcurementBlueprintService($pdo);
        $this->procurementPdfService   = $procurementPdfService ?? new AppProcurementPdfService();
        $this->serviceCenterRepository = $serviceCenterRepository ?? new ServiceCenterRepository($pdo);
        $this->roleRepository          = $roleRepository ?? new RoleRepository($pdo);
        $this->userRepository          = $userRepository ?? new UserRepository($pdo);
        $this->cmdbTypeTemplateRepository = $cmdbTypeTemplateRepository ?? new \App\Repositories\CmdbTypeTemplateRepository($pdo);
        $this->irmRepository           = $irmRepository ?? new IrmRepository($pdo);
        $this->slaRepository           = $slaRepository ?? new \App\Repositories\SlaRepository($pdo);
    }

    public function index(Request $request): void
    {
        $allBlueprints = $this->blueprintService->getAllBlueprints(false);
        $canManagePdf = !Session::isReadOnlyRevisor() && Session::hasPermission('system.settings');
        $requestedTab = (string) $request->query('tab', 'blueprints');
        $activeTab = ($requestedTab === 'pdf' && $canManagePdf) ? 'pdf' : 'blueprints';
        $procurementPdfSettings = $canManagePdf ? $this->procurementPdfService->getPdfSettings() : null;

        $pagedBlueprints = PaginationDto::paginateArray(
            allItems:        $allBlueprints,
            request:         $request,
            basePath:        '/admin/app-procurement/blueprints',
            queryParams:     ['tab' => 'blueprints'],
            autoModeEnabled: $activeTab === 'blueprints',
            viewportKey:     'admin_procurement_blueprints',
        );

        View::render('admin/procurement_blueprints/index', [
            'pageTitle'              => Translator::trans('procurement.titles.blueprints_index'),
            'blueprints'             => $pagedBlueprints['items'],
            'pagination'             => $pagedBlueprints['pagination'],
            'totalBlueprints'        => count($allBlueprints),
            'activeTab'              => $activeTab,
            'canManagePdf'           => $canManagePdf,
            'procurementPdfSettings' => $procurementPdfSettings,
        ]);
    }

    public function create(Request $request): void
    {
        $serviceCenters = $this->serviceCenterRepository->findAllActive();
        $roles          = $this->roleRepository->findAll();
        $users          = $this->userRepository->findAllActive();
        $positions      = $this->irmRepository->findAllPositions(true);
        $cloneFromId = (int) $request->query('clone_from', '0');
        $sourceBlueprint = null;

        if ($cloneFromId > 0) {
            try {
                $src = $this->blueprintService->getBlueprintById($cloneFromId);
                $sourceBlueprint = new \App\Models\AppProcurementBlueprint(
                    id:                     0,
                    name:                   Translator::trans('procurement.common.copy_suffix', ['name' => $src->name]),
                    slug:                   $src->slug . '-copy',
                    description:            $src->description,
                    icon:                   $src->icon,
                    intakeFormSchema:       $src->intakeFormSchema,
                    stagesDefinition:       $src->stagesDefinition,
                    pdfConfig:              $src->pdfConfig,
                    defaultServiceCenterId: $src->defaultServiceCenterId,
                    isActive:               true,
                    createdByUserId:        null,
                    createdAt:              $src->createdAt,
                    updatedAt:              $src->updatedAt,
                    serviceCenterName:      null,
                    defaultCiType:          $src->defaultCiType,
                );
            } catch (NotFoundException) {
                $sourceBlueprint = null;
            }
        }

        View::render('admin/procurement_blueprints/form', [
            'pageTitle'               => $sourceBlueprint !== null
                ? Translator::trans('procurement.titles.blueprints_clone', ['name' => $sourceBlueprint->name])
                : Translator::trans('procurement.titles.blueprints_create'),
            'isEdit'                  => false,
            'blueprint'               => $sourceBlueprint,
            'defaultGovernanceSchema' => AppProcurementBlueprintService::getDefaultGovernanceFormSchema(),
            'normalizedGovernance'    => AppProcurementBlueprintService::ensurePermanentGovernanceFields(
                $sourceBlueprint !== null ? $sourceBlueprint->governanceFormSchema : AppProcurementBlueprintService::getDefaultGovernanceFormSchema()
            ),
            'normalizedStages'        => $sourceBlueprint !== null
                ? AppProcurementBlueprintService::normalizeStagesWithTriage($sourceBlueprint->stagesDefinition, $sourceBlueprint->pdfConfig)
                : null,
            'defaultTriageStage'      => AppProcurementBlueprintService::getDefaultTriageStageDefinition(),
            'defaultTransitionConfig' => AppProcurementBlueprintService::getDefaultTransitionConfig(),
            'serviceCenters'          => $serviceCenters,
            'roles'                   => $roles,
            'users'                   => $users,
            'positions'               => $positions,
            'documentCategories'      => ProcurementDocumentCategory::cases(),
            'ciTypes'                 => $this->cmdbTypeTemplateRepository->getAvailableTypes(),
            'slaProfiles'             => $this->slaRepository->findAllProfiles(),
        ]);
    }

    public function clone(Request $request, string $id): void
    {
        try {
            $actorId = (int) Session::get('user_id', 0);
            $cloned = $this->blueprintService->cloneBlueprint(
                (int) $id,
                $actorId > 0 ? $actorId : null,
                $request->ip(),
                $request->userAgent()
            );

            Session::flash('success', Translator::trans('procurement.messages.blueprint_cloned', [
                'name' => $cloned->name,
                'slug' => $cloned->slug,
            ]));
            Response::redirect('/admin/app-procurement/blueprints/' . $cloned->id . '/edit');
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/app-procurement/blueprints');
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.blueprint_clone_error', ['error' => $e->getMessage()]));
            Response::redirect('/admin/app-procurement/blueprints');
        }
    }

    public function edit(Request $request, string $id): void
    {
        try {
            $blueprint = $this->blueprintService->getBlueprintById((int) $id);
            $serviceCenters = $this->serviceCenterRepository->findAllActive();
            $roles          = $this->roleRepository->findAll();
            $users          = $this->userRepository->findAllActive();
            $positions      = $this->irmRepository->findAllPositions(true);

            View::render('admin/procurement_blueprints/form', [
                'pageTitle'               => Translator::trans('procurement.titles.blueprints_edit', ['name' => $blueprint->name]),
                'isEdit'                  => true,
                'blueprint'               => $blueprint,
                'defaultGovernanceSchema' => AppProcurementBlueprintService::getDefaultGovernanceFormSchema(),
                'normalizedGovernance'    => AppProcurementBlueprintService::ensurePermanentGovernanceFields($blueprint->governanceFormSchema),
                'normalizedStages'        => AppProcurementBlueprintService::normalizeStagesWithTriage($blueprint->stagesDefinition, $blueprint->pdfConfig),
                'defaultTriageStage'      => AppProcurementBlueprintService::getDefaultTriageStageDefinition(),
                'defaultTransitionConfig' => AppProcurementBlueprintService::getDefaultTransitionConfig(),
                'serviceCenters'          => $serviceCenters,
                'roles'                   => $roles,
                'users'                   => $users,
                'positions'               => $positions,
                'documentCategories'      => ProcurementDocumentCategory::cases(),
                'ciTypes'                 => $this->cmdbTypeTemplateRepository->getAvailableTypes(),
                'slaProfiles'             => $this->slaRepository->findAllProfiles(),
            ]);
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/app-procurement/blueprints');
        }
    }

    public function store(Request $request): void
    {
        $this->handleSave($request, null);
    }

    public function update(Request $request, string $id): void
    {
        $this->handleSave($request, (int) $id);
    }

    private function handleSave(Request $request, ?int $id): void
    {
        try {
            $name        = trim((string) $request->input('name', ''));
            $slug        = strtolower(trim((string) $request->input('slug', '')));
            $description = trim((string) $request->input('description', '')) ?: null;
            $icon        = trim((string) $request->input('icon', 'layers')) ?: 'layers';
            $scIdRaw     = (int) $request->input('default_service_center_id', 0);
            $rawAllowedSc = $request->input('allowed_service_center_ids', []);
            $allowedScIds = [];
            if (is_array($rawAllowedSc)) {
                $allowedScIds = array_values(array_unique(array_filter(array_map('intval', $rawAllowedSc), fn(int $sid) => $sid > 0)));
            } elseif (is_string($rawAllowedSc) && $rawAllowedSc !== '') {
                $allowedScIds = array_values(array_unique(array_filter(array_map('intval', explode(',', $rawAllowedSc)), fn(int $sid) => $sid > 0)));
            }
            $isActive    = ((string) $request->input('is_active', '1')) === '1';
            $rawCiType   = trim((string) $request->input('default_ci_type', 'software'));
            $defaultCiType = $this->cmdbTypeTemplateRepository->resolveType($rawCiType)?->value ?? 'software';

            $intakeJson = (string) $request->input('intake_form_schema_json', '[]');
            $govJson    = (string) $request->input('governance_form_schema_json', '[]');
            $stagesJson = (string) $request->input('stages_definition_json', '[]');
            $pdfJson    = (string) $request->input('pdf_config_json', '{}');

            $intakeSchema     = json_decode($intakeJson, true);
            $governanceSchema = json_decode($govJson, true);
            $stagesDef        = json_decode($stagesJson, true);
            $pdfConfig        = json_decode($pdfJson, true);

            $rawNotif = $request->input('notification_recipients');
            $notifRecipients = [];
            if (is_array($rawNotif)) {
                $notifRecipients = array_values(array_filter(array_map('trim', $rawNotif), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL) !== false));
            } elseif (is_string($rawNotif)) {
                $parts = explode(',', $rawNotif);
                $notifRecipients = array_values(array_filter(array_map('trim', $parts), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL) !== false));
            }

            $targetDaysRaw = $request->input('target_completion_days');
            $targetCompletionDays = is_numeric($targetDaysRaw) && (int) $targetDaysRaw > 0 ? (int) $targetDaysRaw : null;
            $slaProfileIdRaw = (int) $request->input('sla_profile_id', 0);
            $slaProfileId = $slaProfileIdRaw > 0 ? $slaProfileIdRaw : null;

            $normalizedPdfConfig = is_array($pdfConfig) ? $pdfConfig : [];
            $normalizedPdfConfig['custom_stages_include_triage'] = true;

            $dto = new SaveProcurementBlueprintDto(
                id:                     $id,
                name:                   $name,
                slug:                   $slug,
                description:            $description,
                icon:                   $icon,
                intakeFormSchema:       is_array($intakeSchema) ? array_values($intakeSchema) : [],
                stagesDefinition:       is_array($stagesDef) ? array_values($stagesDef) : [],
                pdfConfig:              $normalizedPdfConfig,
                defaultServiceCenterId: $scIdRaw > 0 ? $scIdRaw : null,
                isActive:               $isActive,
                completionRecipients:   $notifRecipients,
                defaultCiType:          $defaultCiType,
                governanceFormSchema:   AppProcurementBlueprintService::ensurePermanentGovernanceFields(is_array($governanceSchema) ? array_values($governanceSchema) : []),
                notificationRecipients: $notifRecipients,
                allowedServiceCenterIds: $allowedScIds,
                targetCompletionDays:   $targetCompletionDays,
                slaProfileId:           $slaProfileId,
            );

            $actorId = (int) Session::get('user_id', 0);
            $saved = $this->blueprintService->saveBlueprint(
                $dto,
                $actorId > 0 ? $actorId : null,
                $request->ip(),
                $request->userAgent()
            );

            Session::flash('success', Translator::trans('procurement.messages.blueprint_saved', ['name' => $saved->name]));
            Response::redirect('/admin/app-procurement/blueprints');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect($id !== null ? "/admin/app-procurement/blueprints/{$id}/edit" : '/admin/app-procurement/blueprints/create');
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('procurement.messages.blueprint_save_error', ['error' => $e->getMessage()]));
            Response::redirect('/admin/app-procurement/blueprints');
        }
    }
}
