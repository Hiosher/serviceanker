<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Exceptions\NotFoundException;
use App\Repositories\ServiceCenterRepository;
use App\Services\TemplateManagementService;
use Throwable;

/**
 * API-Endpunkte für Vorlagen (F-001).
 * Ermöglicht asynchrones Nachladen von Vorlagendaten bei Auswahl in Ticket-Erstellungsformularen.
 */
final readonly class TemplateApiController
{
    public function __construct(
        private TemplateManagementService $templateService,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
    ) {}

    public function show(Request $request, string|int $id): void
    {
        $templateId = (int) $id;
        if ($templateId <= 0) {
            Response::jsonError(Translator::trans('admin_templates.api.templates.invalid_id'), 400);
        }

        try {
            $template = $this->templateService->getTemplateById($templateId);

            $roleSlug = (string) Session::get('role_slug', 'requester');
            $isSystemAdminOrRevisor = $roleSlug === 'admin' || Session::isReadOnlyRevisor();
            $isAdminOrTemplateMgr = $isSystemAdminOrRevisor
                || Session::hasPermission('template.view')
                || Session::hasPermission('template.manage');

            if (!$template->isActive && !$isAdminOrTemplateMgr) {
                Response::jsonError(Translator::trans('admin_templates.api.templates.unavailable'), 403);
                return;
            }

            if (!$template->isPublic && !Session::hasPermission('ticket.work') && !$isAdminOrTemplateMgr) {
                Response::jsonError(Translator::trans('admin_templates.api.templates.forbidden_internal'), 403);
                return;
            }

            if (
                $template->defaultServiceCenterId !== null
                && $template->defaultServiceCenterId > 0
                && $this->serviceCenterRepository !== null
                && !$isSystemAdminOrRevisor
                && !Session::hasPermission('service_center.view_all')
            ) {
                $sc = $this->serviceCenterRepository->findById($template->defaultServiceCenterId);
                if ($sc !== null && $sc->isConfidential) {
                    $userId = (int) Session::get('user_id', 0);
                    if ($userId <= 0 || !$this->serviceCenterRepository->isUserAssignedToCenter($sc->id, $userId)) {
                        Response::jsonError(Translator::trans('admin_templates.api.templates.forbidden_confidential_sc'), 403);
                        return;
                    }
                }
            }

            Response::jsonSuccess([
                'id'                           => $template->id,
                'slug'                         => $template->slug,
                'template_type'                => $template->templateType->value,
                'name'                         => $template->name,
                'category'                     => $template->category,
                'description'                  => $template->description,
                'default_title_prefix'         => $template->defaultTitlePrefix,
                'default_description_template' => $template->defaultDescriptionTemplate,
                'form_schema'                  => $template->formSchema,
                'default_impact'               => $template->defaultImpact->value,
                'default_urgency'              => $template->defaultUrgency->value,
                'default_priority'             => $template->defaultPriority->value,
                'requires_approval'            => $template->requiresApproval,
                'is_public'                    => $template->isPublic,
                'is_active'                    => $template->isActive,
                'sort_order'                   => $template->sortOrder,
                'default_service_center_id'    => $template->defaultServiceCenterId,
                'workflow_definition'          => $template->workflowDefinition,
                'default_change_category'      => $template->defaultChangeCategory?->value,
                'default_target_type'          => $template->defaultTargetType?->value,
                'default_deployment_type_id'   => $template->defaultDeploymentTypeId,
                'default_risk_level'           => $template->defaultRiskLevel?->value,
                'default_rollback_template'    => $template->defaultRollbackTemplate,
                'default_test_plan_template'   => $template->defaultTestPlanTemplate,
            ]);
        } catch (NotFoundException $e) {
            Response::jsonError($e->getMessage(), 404);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('admin_templates.api.templates.internal_error', ['message' => $e->getMessage()]), 500);
        }
    }
}
