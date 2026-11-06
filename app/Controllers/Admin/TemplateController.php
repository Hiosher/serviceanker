<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\CustomFieldDefinitionDto;
use App\DTOs\SaveTicketTemplateDto;
use App\Enums\ChangeCategory;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\CustomFieldType;
use App\Enums\Impact;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\CustomGroupRepository;
use App\Repositories\IrmRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use App\Services\CategoryService;
use App\Services\TemplateManagementService;

/**
 * Web-Controller zur Verwaltung von Incident-, Service-Request- und Change-Vorlagen (F-001, F-018, F-039).
 * Zugriff für Admin und Teamlead (template.manage), Lesezugriff für Revisor (template.view).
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

        $serviceCenters = $this->serviceCenterRepository?->findAllActive() ?? [];

        View::render('admin/templates/index', [
            'pageTitle'        => 'Vorlagen & Service-Katalog verwalten – ServiceAnker ITSM',
            'templates'        => $filtered,
            'categories'       => $this->templateService->listCategories(),
            'selectedType'     => $selectedType,
            'selectedStatus'   => $statusParam,
            'selectedCategory' => $categoryParam,
            'serviceCenters'   => $serviceCenters,
        ]);
    }

    public function create(Request $request): void
    {
        $defaultTypeRaw = (string) $request->input('type', TicketType::SERVICE_REQUEST->value);
        $defaultType = TicketType::tryFrom($defaultTypeRaw) ?? TicketType::SERVICE_REQUEST;
        $serviceCenters = $this->serviceCenterRepository?->findAllActive() ?? [];
        $allTemplates = $this->templateService->listTemplatesForAdmin();

        $allPositions = $this->irmRepository?->findAllPositions(onlyActive: true) ?? [];
        $allCustomGroups = $this->customGroupRepository?->findAll(onlyActive: true) ?? [];
        $allLdapGroups = $this->ldapGroupMappingRepository?->findAll() ?? [];
        $allUsers = $this->userRepository?->findAllActive() ?? [];
        $catService = $this->categoryService ?? \App\Core\Container::getInstance()->get(CategoryService::class);
        $structuredCategories = $catService->listCategories(scope: 'tickets', onlyActive: true);

        View::render('admin/templates/form', [
            'pageTitle'            => 'Neue Ticket-Vorlage anlegen – ServiceAnker ITSM',
            'isEdit'               => false,
            'item'                 => null,
            'defaultType'          => $defaultType,
            'impacts'              => Impact::cases(),
            'urgencies'            => Urgency::cases(),
            'categories'           => $this->templateService->listCategories(),
            'structuredCategories' => $structuredCategories,
            'customFieldTypes' => CustomFieldType::cases(),
            'serviceCenters'   => $serviceCenters,
            'allTemplates'     => $allTemplates,
            'deploymentTypes'  => $this->changeRepository?->findAllDeploymentTypes(onlyActive: true) ?? [],
            'allPositions'     => $allPositions,
            'allCustomGroups'  => $allCustomGroups,
            'allLdapGroups'    => $allLdapGroups,
            'allUsers'         => $allUsers,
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

            Session::flash('success', "Vorlage '{$created->name}' ({$created->templateType->shortLabel()}) wurde erfolgreich angelegt.");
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
            $serviceCenters = $this->serviceCenterRepository?->findAllActive() ?? [];
            $allTemplates = $this->templateService->listTemplatesForAdmin();

            $allPositions = $this->irmRepository?->findAllPositions(onlyActive: true) ?? [];
            $allCustomGroups = $this->customGroupRepository?->findAll(onlyActive: true) ?? [];
            $allLdapGroups = $this->ldapGroupMappingRepository?->findAll() ?? [];
            $allUsers = $this->userRepository?->findAllActive() ?? [];
            $catService = $this->categoryService ?? \App\Core\Container::getInstance()->get(CategoryService::class);
            $structuredCategories = $catService->listCategories(scope: 'tickets', onlyActive: true);

            View::render('admin/templates/form', [
                'pageTitle'            => "Vorlage bearbeiten: {$item->name} – ServiceAnker ITSM",
                'isEdit'               => true,
                'item'                 => $item,
                'defaultType'          => $item->templateType,
                'impacts'              => Impact::cases(),
                'urgencies'            => Urgency::cases(),
                'categories'           => $this->templateService->listCategories(),
                'structuredCategories' => $structuredCategories,
                'customFieldTypes' => CustomFieldType::cases(),
                'serviceCenters'   => $serviceCenters,
                'allTemplates'     => $allTemplates,
                'deploymentTypes'  => $this->changeRepository?->findAllDeploymentTypes(onlyActive: true) ?? [],
                'allPositions'     => $allPositions,
                'allCustomGroups'  => $allCustomGroups,
                'allLdapGroups'    => $allLdapGroups,
                'allUsers'         => $allUsers,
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

            Session::flash('success', "Vorlage '{$updated->name}' wurde erfolgreich aktualisiert.");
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

            $statusText = $updated->isActive ? 'aktiviert' : 'deaktiviert';
            Session::flash('success', "Vorlage '{$updated->name}' wurde {$statusText}.");
        } catch (NotFoundException $e) {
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

            Session::flash('success', 'Vorlage wurde erfolgreich gelöscht.');
        } catch (ConflictException $e) {
            Session::flash('error', $e->getMessage());
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/templates');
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
            defaultChangeCategory:      $templateType === TicketType::CHANGE ? ChangeCategory::tryFrom($defaultChangeCategoryRaw) : null,
            defaultTargetType:          $templateType === TicketType::CHANGE ? ChangeTargetType::tryFrom($defaultTargetTypeRaw) : null,
            defaultDeploymentTypeId:    $templateType === TicketType::CHANGE && $defaultDepTypeIdRaw > 0 ? $defaultDepTypeIdRaw : null,
            defaultRiskLevel:           $templateType === TicketType::CHANGE ? ChangeRiskLevel::tryFrom($defaultRiskLevelRaw) : null,
            defaultRollbackTemplate:    $templateType === TicketType::CHANGE && is_string($defaultRollbackRaw) && trim($defaultRollbackRaw) !== '' ? trim($defaultRollbackRaw) : null,
            defaultTestPlanTemplate:    $templateType === TicketType::CHANGE && is_string($defaultTestPlanRaw) && trim($defaultTestPlanRaw) !== '' ? trim($defaultTestPlanRaw) : null,
            subtaskTemplates:           $subtaskTemplates,
            isSlaEnabled:               $isSlaEnabled,
        );
    }
}
