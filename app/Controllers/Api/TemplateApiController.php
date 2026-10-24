<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Exceptions\NotFoundException;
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
    ) {}

    public function show(Request $request, string|int $id): void
    {
        $templateId = (int) $id;
        if ($templateId <= 0) {
            Response::jsonError('Ungültige Vorlagen-ID.', 400);
        }

        try {
            $template = $this->templateService->getTemplateById($templateId);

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
            Response::jsonError('Interner Fehler beim Laden der Vorlage: ' . $e->getMessage(), 500);
        }
    }
}
