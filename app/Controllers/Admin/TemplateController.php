<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CustomFieldDefinitionDto;
use App\DTOs\PaginationDto;
use App\DTOs\SaveTicketTemplateDto;
use App\Enums\ChangeCategory;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\CustomFieldType;
use App\Enums\Impact;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\CustomGroupRepository;
use App\Repositories\IncidentIntakeAreaRepository;
use App\Repositories\IrmRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use App\Services\CategoryService;
use App\Services\ServiceCenterScopeService;
use App\Services\TemplateManagementService;

/**
 * Web-Controller zur Verwaltung von Incident-, Service-Request- und Change-Vorlagen (F-001, F-018, F-039, F-095).
 * Zugriff für Admin und SC-Teamlead (template.manage), Lesezugriff für Revisor (template.view).
 */
final readonly class TemplateController
{
    public function __construct(
        private TemplateManagementService $templateService,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?ChangeManagementRepository $changeRepository = null,
        private ?UserRepository $userRepository = null,
        private ?IrmRepository $irmRepository = null,
        private ?CustomGroupRepository $customGroupRepository = null,
        private ?LdapGroupMappingRepository $ldapGroupMappingRepository = null,
        private ?CategoryService $categoryService = null,
        private ?ServiceCenterScopeService $scopeService = null,
        private ?\App\Repositories\CmdbTypeTemplateRepository $cmdbTypeTemplateRepository = null,
        private ?IncidentIntakeAreaRepository $intakeAreaRepository = null,
    ) {}

    public function index(Request $request): void
    {
        $typeParam = trim((string) $request->input('type', ''));
        $statusParam = trim((string) $request->input('status', ''));
        $categoryParam = trim((string) $request->input('category', ''));

        $selectedType = $typeParam !== '' ? TicketType::tryFrom($typeParam) : null;
        $allTemplates = $this->templateService->listTemplatesForAdmin($selectedType);

        // Nach Status & Kategorie filtern
        $filtered = array_values(array_filter($allTemplates, function ($item) use ($statusParam, $categoryParam): bool {
            if ($statusParam === 'active' && !$item->isActive) {
                return false;
            }
            if ($statusParam === 'inactive' && $item->isActive) {
                return false;
            }
            if ($categoryParam !== '' && $item->category !== $categoryParam) {
                return false;
            }
            return true;
        }));

        $pagedTemplates = PaginationDto::paginateArray(
            allItems:        $filtered,
            request:         $request,
            basePath:        '/admin/templates',
            queryParams:     [
                'type'     => $selectedType?->value ?? '',
                'status'   => $statusParam,
                'category' => $categoryParam,
            ],
            autoModeEnabled: true,
            viewportKey:     'admin_templates',
        );

        $serviceCenters = $this->serviceCenterRepository?->findAllActive() ?? [];
        $isSystemAdmin  = ((string) Session::get('role_slug', '') === 'admin');
        $manageableCenterIds = $this->resolveManageableCenterIds();

        View::render('admin/templates/index', [
            'pageTitle'           => Translator::trans('admin_templates.page_titles.templates_index'),
            'templates'           => $pagedTemplates['items'],
            'pagination'          => $pagedTemplates['pagination'],
            'categories'          => $this->templateService->listCategories(),
            'selectedType'        => $selectedType,
            'selectedStatus'      => $statusParam,
            'selectedCategory'    => $categoryParam,
            'serviceCenters'      => $serviceCenters,
            'isSystemAdmin'       => $isSystemAdmin,
            'manageableCenterIds' => $manageableCenterIds,
        ]);
    }

    public function create(Request $request): void
    {
        $defaultTypeRaw = (string) $request->input('type', TicketType::SERVICE_REQUEST->value);
        $defaultType = TicketType::tryFrom($defaultTypeRaw) ?? TicketType::SERVICE_REQUEST;
        $serviceCenters = $this->resolveSelectableCentersForWrite();
        if ($serviceCenters === [] && (string) Session::get('role_slug', '') !== 'admin') {
            Session::flash('error', Translator::trans('admin_templates.templates.messages.no_lead_center'));
            Response::redirect('/admin/templates');
            return;
        }
        $allTemplates = $this->templateService->listTemplatesForAdmin();

        $allPositions = $this->irmRepository?->findAllPositions(onlyActive: true) ?? [];
        $allCustomGroups = $this->customGroupRepository?->findAll(onlyActive: true) ?? [];
        $allLdapGroups = $this->ldapGroupMappingRepository?->findAll() ?? [];
        $allUsers = $this->userRepository?->findAllActive() ?? [];
        $catService = $this->categoryService ?? \App\Core\Container::getInstance()->get(CategoryService::class);
        $structuredCategories = $catService->listCategories(scope: 'tickets', onlyActive: true);
        $intakeAreas = $this->intakeAreaRepository?->findAll(onlyActive: false) ?? [];

        View::render('admin/templates/form', [
            'pageTitle'            => Translator::trans('admin_templates.page_titles.templates_create'),
            'isEdit'               => false,
            'item'                 => null,
            'defaultType'          => $defaultType,
            'impacts'              => Impact::cases(),
            'urgencies'            => Urgency::cases(),
            'categories'           => $this->templateService->listCategories(),
            'structuredCategories' => $structuredCategories,
            'intakeAreas'          => $intakeAreas,
            'customFieldTypes' => CustomFieldType::cases(),
            'serviceCenters'   => $serviceCenters,
            'allTemplates'     => $allTemplates,
            'deploymentTypes'  => $this->changeRepository?->findAllDeploymentTypes(onlyActive: true) ?? [],
            'allPositions'     => $allPositions,
            'allCustomGroups'  => $allCustomGroups,
            'allLdapGroups'    => $allLdapGroups,
            'allUsers'         => $allUsers,
            'ciTypes'          => $this->cmdbTypeTemplateRepository?->getAvailableTypes() ?? \App\Enums\CiType::cases(),
        ]);
    }

    public function store(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        try {
            $dto = $this->parseDtoFromRequest($request);
            $created = $this->templateService->createTemplate(
                dto:         $dto,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent()
            );

            Session::flash('success', Translator::trans('admin_templates.templates.messages.created', [
                'name' => $created->name,
                'type' => $created->templateType->shortLabel(),
            ]));
            Response::redirect('/admin/templates');
        } catch (AuthorizationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/templates');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/templates/create');
        } catch (ConflictException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/templates/create');
        }
    }

    public function edit(Request $request, string|int $id): void
    {
        $templateId = (int) $id;
        try {
            $item = $this->templateService->getTemplateById($templateId);
            $manageableCenterIds = $this->resolveManageableCenterIds();
            if (
                $manageableCenterIds !== null
                && !Session::isReadOnlyRevisor()
                && !in_array($item->defaultServiceCenterId, $manageableCenterIds, true)
            ) {
                Session::flash('error', Translator::trans('admin_templates.templates.messages.not_center_lead'));
                Response::redirect('/admin/templates');
                return;
            }
            $serviceCenters = Session::isReadOnlyRevisor()
                ? ($this->serviceCenterRepository?->findAllActive() ?? [])
                : $this->resolveSelectableCentersForWrite();
            $allTemplates = $this->templateService->listTemplatesForAdmin();

            $allPositions = $this->irmRepository?->findAllPositions(onlyActive: true) ?? [];
            $allCustomGroups = $this->customGroupRepository?->findAll(onlyActive: true) ?? [];
            $allLdapGroups = $this->ldapGroupMappingRepository?->findAll() ?? [];
            $allUsers = $this->userRepository?->findAllActive() ?? [];
            $catService = $this->categoryService ?? \App\Core\Container::getInstance()->get(CategoryService::class);
            $structuredCategories = $catService->listCategories(scope: 'tickets', onlyActive: true);
            $intakeAreas = $this->intakeAreaRepository?->findAll(onlyActive: false) ?? [];

            View::render('admin/templates/form', [
                'pageTitle'            => Translator::trans('admin_templates.page_titles.templates_edit', ['name' => $item->name]),
                'isEdit'               => true,
                'item'                 => $item,
                'defaultType'          => $item->templateType,
                'impacts'              => Impact::cases(),
                'urgencies'            => Urgency::cases(),
                'categories'           => $this->templateService->listCategories(),
                'structuredCategories' => $structuredCategories,
                'intakeAreas'          => $intakeAreas,
                'customFieldTypes' => CustomFieldType::cases(),
                'serviceCenters'   => $serviceCenters,
                'allTemplates'     => $allTemplates,
                'deploymentTypes'  => $this->changeRepository?->findAllDeploymentTypes(onlyActive: true) ?? [],
                'allPositions'     => $allPositions,
                'allCustomGroups'  => $allCustomGroups,
                'allLdapGroups'    => $allLdapGroups,
                'allUsers'         => $allUsers,
                'ciTypes'          => $this->cmdbTypeTemplateRepository?->getAvailableTypes() ?? \App\Enums\CiType::cases(),
            ]);
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/templates');
        }
    }

    public function update(Request $request, string|int $id): void
    {
        $templateId = (int) $id;
        $userId = (int) Session::get('user_id', 0);

        try {
            $dto = $this->parseDtoFromRequest($request);
            $updated = $this->templateService->updateTemplate(
                id:          $templateId,
                dto:         $dto,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent()
            );

            Session::flash('success', Translator::trans('admin_templates.templates.messages.updated', ['name' => $updated->name]));
            Response::redirect('/admin/templates');
        } catch (AuthorizationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/templates');
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/templates');
        } catch (ValidationException | ConflictException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect("/admin/templates/{$templateId}/edit");
        }
    }

    public function toggle(Request $request, string|int $id): void
    {
        $templateId = (int) $id;
        $userId = (int) Session::get('user_id', 0);

        try {
            $updated = $this->templateService->toggleActive(
                id:          $templateId,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent()
            );

            Session::flash('success', Translator::trans(
                $updated->isActive
                    ? 'admin_templates.templates.messages.activated'
                    : 'admin_templates.templates.messages.deactivated',
                ['name' => $updated->name]
            ));
        } catch (AuthorizationException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/templates');
    }

    public function delete(Request $request, string|int $id): void
    {
        $templateId = (int) $id;
        $userId = (int) Session::get('user_id', 0);

        try {
            $this->templateService->deleteTemplate(
                id:          $templateId,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent()
            );

            Session::flash('success', Translator::trans('admin_templates.templates.messages.deleted'));
        } catch (AuthorizationException | ConflictException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/templates');
    }

    /**
     * @return list<int>|null null = alle Service-Center (System-Admin)
     */
    private function resolveManageableCenterIds(): ?array
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if ($roleSlug === 'admin') {
            return null;
        }
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0 || Session::isReadOnlyRevisor()) {
            return [];
        }
        if ($this->scopeService !== null) {
            return $this->scopeService->resolveLeadCenterIds($userId, $roleSlug, false) ?? [];
        }
        if ($this->serviceCenterRepository !== null) {
            return array_map(static fn($c): int => $c->id, $this->serviceCenterRepository->findLeadCentersForUser($userId));
        }
        return [];
    }

    /**
     * @return list<\App\Models\ServiceCenter>
     */
    private function resolveSelectableCentersForWrite(): array
    {
        $allActive = $this->serviceCenterRepository?->findAllActive() ?? [];
        $manageable = $this->resolveManageableCenterIds();
        if ($manageable === null) {
            return $allActive;
        }
        return array_values(array_filter(
            $allActive,
            static fn($sc): bool => in_array($sc->id, $manageable, true)
        ));
    }

    private function parseDtoFromRequest(Request $request): SaveTicketTemplateDto
    {
        $rawType = (string) $request->input('template_type', TicketType::SERVICE_REQUEST->value);
        $templateType = TicketType::tryFrom($rawType) ?? TicketType::SERVICE_REQUEST;

        $rawImpact = (string) $request->input('default_impact', Impact::LOW->value);
        $impact = Impact::tryFrom($rawImpact) ?? Impact::LOW;

        $rawUrgency = (string) $request->input('default_urgency', Urgency::MEDIUM->value);
        $urgency = Urgency::tryFrom($rawUrgency) ?? Urgency::MEDIUM;

        // Dynamische Zusatzfelder aus dem visuellen Formular-Builder
        $fields = [];
        $rawFieldsJson = $request->input('form_schema_json');
        if (is_string($rawFieldsJson) && trim($rawFieldsJson) !== '') {
            $decoded = json_decode($rawFieldsJson, true);
            if (is_array($decoded)) {
                foreach ($decoded as $f) {
                    if (is_array($f)) {
                        $fields[] = CustomFieldDefinitionDto::fromArray($f);
                    }
                }
            }
        } elseif (is_array($request->input('fields'))) {
            /** @var array<int|string, mixed> $rawList */
            $rawList = $request->input('fields');
            foreach ($rawList as $f) {
                if (is_array($f)) {
                    $fields[] = CustomFieldDefinitionDto::fromArray($f);
                }
            }
        }

        $defaultTitlePrefix = $request->input('default_title_prefix');
        $defaultDesc = $request->input('default_description_template');

        $workflowDefinition = null;
        $rawWorkflowJson = $request->input('workflow_definition_json');
        if (is_string($rawWorkflowJson) && trim($rawWorkflowJson) !== '') {
            $decodedWf = json_decode($rawWorkflowJson, true);
            if (is_array($decodedWf)) {
                $workflowDefinition = $decodedWf;
            }
        } elseif (is_array($request->input('workflow_definition'))) {
            $workflowDefinition = $request->input('workflow_definition');
        }

        $defaultChangeCategoryRaw = (string) $request->input('default_change_category', '');
        $defaultTargetTypeRaw     = (string) $request->input('default_target_type', '');
        $defaultRiskLevelRaw      = (string) $request->input('default_risk_level', '');
        $defaultDepTypeIdRaw      = (int) $request->input('default_deployment_type_id', 0);
        $defaultRollbackRaw       = $request->input('default_rollback_template');
        $defaultTestPlanRaw       = $request->input('default_test_plan_template');

        // Automatische Vorlagen-Teilaufgaben (Sub-Tasks)
        $subtaskTemplates = [];
        $rawSubtasksJson = $request->input('subtask_templates_json');
        if (is_string($rawSubtasksJson) && trim($rawSubtasksJson) !== '') {
            $decodedSubtasks = json_decode($rawSubtasksJson, true);
            if (is_array($decodedSubtasks)) {
                foreach ($decodedSubtasks as $st) {
                    if (is_array($st) && !empty($st['title'])) {
                        $subtaskTemplates[] = [
                            'title'          => trim((string) $st['title']),
                            'assigned_group' => trim((string) ($st['assigned_group'] ?? '1st-Level Support')),
                        ];
                    }
                }
            }
        } elseif (is_array($request->input('subtask_templates'))) {
            foreach ($request->input('subtask_templates') as $st) {
                if (is_array($st) && !empty($st['title'])) {
                    $subtaskTemplates[] = [
                        'title'          => trim((string) $st['title']),
                        'assigned_group' => trim((string) ($st['assigned_group'] ?? '1st-Level Support')),
                    ];
                }
            }
        }

        $isSlaEnabled = $request->input('is_sla_enabled_present') !== null
            ? !empty($request->input('is_sla_enabled'))
            : ($request->input('is_sla_enabled') !== null ? !empty($request->input('is_sla_enabled')) : true);

        $allowCoRequesters = $request->input('allow_co_requesters_present') !== null
            ? !empty($request->input('allow_co_requesters'))
            : ($request->input('allow_co_requesters') !== null ? !empty($request->input('allow_co_requesters')) : true);

        $allowOnBehalfOf = $request->input('allow_on_behalf_of_present') !== null
            ? !empty($request->input('allow_on_behalf_of'))
            : ($request->input('allow_on_behalf_of') !== null ? !empty($request->input('allow_on_behalf_of')) : true);

        $rawIntakeArea = $request->input('intake_area_id');
        $intakeAreaId = ($rawIntakeArea !== null && is_numeric($rawIntakeArea) && (int) $rawIntakeArea > 0)
            ? (int) $rawIntakeArea
            : null;

        return new SaveTicketTemplateDto(
            name:                       (string) $request->input('name', ''),
            slug:                       (string) $request->input('slug', ''),
            templateType:               $templateType,
            category:                   (string) $request->input('category', ''),
            description:                (string) $request->input('description', ''),
            defaultTitlePrefix:         is_string($defaultTitlePrefix) && trim($defaultTitlePrefix) !== '' ? $defaultTitlePrefix : null,
            defaultDescriptionTemplate: is_string($defaultDesc) && trim($defaultDesc) !== '' ? $defaultDesc : null,
            fields:                     $fields,
            defaultImpact:              $impact,
            defaultUrgency:             $urgency,
            requiresApproval:           !empty($request->input('requires_approval')),
            isPublic:                   $request->input('is_public') !== null ? !empty($request->input('is_public')) : true,
            sortOrder:                  (int) $request->input('sort_order', 100),
            defaultServiceCenterId:     $request->input('default_service_center_id') ? (int) $request->input('default_service_center_id') : null,
            keywords:                   is_string($request->input('keywords')) && trim((string) $request->input('keywords')) !== '' ? trim((string) $request->input('keywords')) : null,
            isCsatEnabled:              !empty($request->input('is_csat_enabled')),
            workflowDefinition:         $workflowDefinition,
            defaultChangeCategory:      null,
            defaultTargetType:          null,
            defaultDeploymentTypeId:    null,
            defaultRiskLevel:           null,
            defaultRollbackTemplate:    null,
            defaultTestPlanTemplate:    null,
            subtaskTemplates:           $subtaskTemplates,
            isSlaEnabled:               $isSlaEnabled,
            allowCoRequesters:          $allowCoRequesters,
            allowOnBehalfOf:            $allowOnBehalfOf,
            intakeAreaId:               $intakeAreaId,
        );
    }
}
