<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\SaveChangeTemplateDto;
use App\Enums\ChangeCategory;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\Impact;
use App\Enums\Urgency;
use App\Services\ChangeManagementService;
use App\Services\ChangeTemplateService;
use Throwable;

/**
 * Admin-Controller für eigenständige Change-Vorlagen (/admin/change-templates, F-071).
 */
final readonly class ChangeTemplateController
{
    public function __construct(
        private ChangeTemplateService $templateService,
        private ChangeManagementService $changeService,
    ) {}

    public function index(Request $request): void
    {
        $rawTab = trim((string) $request->input('tab', 'templates'));
        $activeTab = $rawTab === 'deployment-types' ? 'deployment-types' : 'templates';

        $editDeploymentType = null;
        $editId = (int) $request->input('edit', 0);
        if ($activeTab === 'deployment-types' && $editId > 0) {
            try {
                $editDeploymentType = $this->changeService->getDeploymentTypeById($editId);
            } catch (Throwable) {
                $editDeploymentType = null;
            }
        }

        View::render('admin/change_templates/index', [
            'pageTitle'          => Translator::trans('admin_templates.page_titles.change_templates_index'),
            'activeTab'          => $activeTab,
            'templates'          => $this->templateService->listTemplates(onlyActive: false, onlyPublic: false),
            'deploymentTypes'    => $this->changeService->listDeploymentTypes(onlyActive: false),
            'editDeploymentType' => $editDeploymentType,
            'riskLevels'         => ChangeRiskLevel::cases(),
            'availableIcons'     => [
                'package'    => Translator::trans('admin_templates.deployment_types.icons.package'),
                'sliders'    => Translator::trans('admin_templates.deployment_types.icons.sliders'),
                'cloud'      => Translator::trans('admin_templates.deployment_types.icons.cloud'),
                'git-branch' => Translator::trans('admin_templates.deployment_types.icons.git_branch'),
                'network'    => Translator::trans('admin_templates.deployment_types.icons.network'),
                'server'     => Translator::trans('admin_templates.deployment_types.icons.server'),
                'database'   => Translator::trans('admin_templates.deployment_types.icons.database'),
                'shield'     => Translator::trans('admin_templates.deployment_types.icons.shield'),
                'tool'       => Translator::trans('admin_templates.deployment_types.icons.tool'),
                'layers'     => Translator::trans('admin_templates.deployment_types.icons.layers'),
            ],
        ]);
    }

    public function create(): void
    {
        View::render('admin/change_templates/form', [
            'pageTitle'       => Translator::trans('admin_templates.page_titles.change_templates_create'),
            'template'        => null,
            'deploymentTypes' => $this->changeService->listDeploymentTypes(onlyActive: false),
            'categories'      => ChangeCategory::cases(),
            'targetTypes'     => ChangeTargetType::cases(),
            'riskLevels'      => ChangeRiskLevel::cases(),
            'impacts'         => Impact::cases(),
            'urgencies'       => Urgency::cases(),
        ]);
    }

    public function edit(Request $request, string|int $id): void
    {
        $id = (int) $id;
        try {
            $template = $this->templateService->getById($id);
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/change-templates');
            return;
        }

        View::render('admin/change_templates/form', [
            'pageTitle'       => Translator::trans('admin_templates.page_titles.change_templates_edit'),
            'template'        => $template,
            'deploymentTypes' => $this->changeService->listDeploymentTypes(onlyActive: false),
            'categories'      => ChangeCategory::cases(),
            'targetTypes'     => ChangeTargetType::cases(),
            'riskLevels'      => ChangeRiskLevel::cases(),
            'impacts'         => Impact::cases(),
            'urgencies'       => Urgency::cases(),
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $dto = $this->buildDto($request);
            $created = $this->templateService->create($dto, (int) Session::get('user_id', 0), $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('admin_templates.change_templates.messages.created', ['name' => $created->name]));
            Response::redirect('/admin/change-templates');
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/change-templates/create');
        }
    }

    public function update(Request $request, string|int $id): void
    {
        $id = (int) $id;
        try {
            $dto = $this->buildDto($request);
            $updated = $this->templateService->update($id, $dto, (int) Session::get('user_id', 0), $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('admin_templates.change_templates.messages.updated', ['name' => $updated->name]));
            Response::redirect('/admin/change-templates');
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/change-templates/' . $id . '/edit');
        }
    }

    public function toggle(Request $request, string|int $id): void
    {
        $id = (int) $id;
        try {
            $tpl = $this->templateService->toggleActive($id, (int) Session::get('user_id', 0), $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans(
                $tpl->isActive
                    ? 'admin_templates.change_templates.messages.activated'
                    : 'admin_templates.change_templates.messages.deactivated'
            ));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        Response::redirect('/admin/change-templates');
    }

    public function delete(Request $request, string|int $id): void
    {
        $id = (int) $id;
        try {
            $this->templateService->delete($id, (int) Session::get('user_id', 0), $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('admin_templates.change_templates.messages.deleted'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        Response::redirect('/admin/change-templates');
    }

    private function buildDto(Request $request): SaveChangeTemplateDto
    {
        $formSchemaRaw = trim((string) $request->input('form_schema_json', '[]'));
        $workflowRaw   = trim((string) $request->input('workflow_definition_json', '[]'));

        $formSchema = json_decode($formSchemaRaw !== '' ? $formSchemaRaw : '[]', true);
        if (!is_array($formSchema)) {
            $formSchema = [];
        }

        $workflowDef = json_decode($workflowRaw !== '' ? $workflowRaw : '[]', true);
        if (!is_array($workflowDef)) {
            $workflowDef = [];
        }

        $depTypeId = (int) $request->input('default_deployment_type_id', 0);

        return new SaveChangeTemplateDto(
            name:                    (string) $request->input('name', ''),
            slug:                    (string) $request->input('slug', ''),
            category:                (string) $request->input('category', Translator::trans('admin_templates.common.default_category')),
            description:             (string) $request->input('description', ''),
            formSchema:              array_values($formSchema),
            workflowDefinition:      array_values($workflowDef),
            requiresApproval:        !empty($request->input('requires_approval')),
            defaultChangeCategory:   ChangeCategory::tryFrom((string) $request->input('default_change_category', 'update')) ?? ChangeCategory::UPDATE,
            defaultTargetType:       ChangeTargetType::tryFrom((string) $request->input('default_target_type', 'cmdb_assets')) ?? ChangeTargetType::CMDB_ASSETS,
            defaultDeploymentTypeId: $depTypeId > 0 ? $depTypeId : null,
            defaultRiskLevel:        ChangeRiskLevel::tryFrom((string) $request->input('default_risk_level', 'medium')) ?? ChangeRiskLevel::MEDIUM,
            defaultImpact:           Impact::tryFrom((string) $request->input('default_impact', 'medium')) ?? Impact::MEDIUM,
            defaultUrgency:          Urgency::tryFrom((string) $request->input('default_urgency', 'medium')) ?? Urgency::MEDIUM,
            defaultRollbackTemplate: (string) $request->input('default_rollback_template', ''),
            defaultTestPlanTemplate: (string) $request->input('default_test_plan_template', ''),
            isPublic:                !empty($request->input('is_public')),
            isActive:                !empty($request->input('is_active')),
        );
    }
}
