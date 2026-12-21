<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Repositories\ServiceCenterRepository;
use App\Services\ChangeManagementService;
use App\Services\ChangeTemplateService;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * API-Controller für das eigenständige Change Management (F-018 / F-071):
 * Live-Konfliktprüfung sowie Abruf von Change-Vorlagen-Details.
 */
final readonly class ChangeApiController
{
    public function __construct(
        private ChangeManagementService $changeService,
        private ChangeTemplateService $templateService,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
    ) {}

    /**
     * GET /api/changes/conflicts?start=...&end=...&ci_ids=1,2&deployment_type_id=3&exclude_change_id=10
     */
    public function conflicts(Request $request): void
    {
        $startRaw       = trim((string) $request->input('start', ''));
        $endRaw         = trim((string) $request->input('end', ''));
        $ciIdsRaw       = $request->input('ci_ids', '');
        $depTypeId      = (int) $request->input('deployment_type_id', 0);
        $excludeChange  = (int) $request->input('exclude_change_id', (int) $request->input('exclude_ticket_id', 0));

        if ($startRaw === '' || $endRaw === '') {
            Response::jsonSuccess(['conflicts' => [], 'count' => 0]);
        }

        try {
            $utc = new DateTimeZone('UTC');
            $startUtc = (new DateTimeImmutable($startRaw))->setTimezone($utc);
            $endUtc   = (new DateTimeImmutable($endRaw))->setTimezone($utc);

            $ciIds = [];
            if (is_array($ciIdsRaw)) {
                $ciIds = array_values(array_filter(array_map('intval', $ciIdsRaw), static fn(int $id): bool => $id > 0));
            } elseif (is_string($ciIdsRaw) && trim($ciIdsRaw) !== '') {
                $parts = explode(',', $ciIdsRaw);
                $ciIds = array_values(array_filter(array_map('intval', $parts), static fn(int $id): bool => $id > 0));
            }

            $userId = (int) Session::get('user_id', 0);
            $allowedScIds = $this->resolveAllowedServiceCenterIds($userId);

            $conflicts = $this->changeService->detectConflicts(
                plannedStartUtc:         $startUtc,
                plannedEndUtc:           $endUtc,
                affectedCiIds:           $ciIds,
                deploymentTypeId:        $depTypeId > 0 ? $depTypeId : null,
                excludeChangeId:         $excludeChange > 0 ? $excludeChange : null,
                allowedServiceCenterIds: $allowedScIds,
                viewerUserId:            $userId,
            );

            Response::jsonSuccess([
                'conflicts' => $conflicts,
                'count'     => count($conflicts),
            ]);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('changes.api.conflict_check_error', ['message' => $e->getMessage()]), 400);
        }
    }

    /**
     * GET /api/change-templates/{id}
     */
    public function templateDetail(Request $request, string|int $id): void
    {
        $id = (int) $id;
        try {
            $tpl = $this->templateService->getById($id);
            $roleSlug = (string) Session::get('role_slug', 'requester');
            $isManager = $roleSlug === 'admin'
                || Session::isReadOnlyRevisor()
                || Session::hasPermission('change.manage')
                || Session::hasPermission('template.manage');
            if (!$tpl->isActive && !$isManager) {
                Response::jsonError(Translator::trans('changes.api.template_disabled'), 403);
                return;
            }
            // Interne (nicht-öffentliche) Change-Vorlagen dürfen nicht an reine Antragsteller mit change.create ausgegeben werden
            $isStaffViewer = $isManager
                || Session::hasPermission('change.view')
                || Session::hasPermission('change.edit')
                || Session::hasPermission('ticket.work');
            if (!$tpl->isPublic && !$isStaffViewer) {
                Response::jsonError(Translator::trans('changes.api.template_internal_denied'), 403);
                return;
            }
            Response::jsonSuccess([
                'id'                         => $tpl->id,
                'name'                       => $tpl->name,
                'slug'                       => $tpl->slug,
                'category'                   => $tpl->category,
                'description'                => $tpl->description,
                'requires_approval'          => $tpl->requiresApproval,
                'default_change_category'    => $tpl->defaultChangeCategory->value,
                'default_target_type'        => $tpl->defaultTargetType->value,
                'default_deployment_type_id' => $tpl->defaultDeploymentTypeId,
                'default_risk_level'         => $tpl->defaultRiskLevel->value,
                'default_impact'             => $tpl->defaultImpact->value,
                'default_urgency'            => $tpl->defaultUrgency->value,
                'default_rollback_template'  => $tpl->defaultRollbackTemplate,
                'default_test_plan_template' => $tpl->defaultTestPlanTemplate,
                'form_schema'                => $tpl->formSchema,
                'is_public'                  => $tpl->isPublic,
            ]);
        } catch (Throwable $e) {
            Response::jsonError($e->getMessage(), 404);
        }
    }

    /**
     * @return list<int>|null
     */
    private function resolveAllowedServiceCenterIds(int $userId): ?array
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if ($roleSlug === 'admin' || Session::isReadOnlyRevisor() || Session::hasPermission('service_center.view_all')) {
            return null;
        }
        if ($this->serviceCenterRepository === null) {
            return [];
        }
        $visible = [];
        foreach ($this->serviceCenterRepository->findAllActive() as $sc) {
            if (!$sc->isConfidential) {
                $visible[(int) $sc->id] = true;
            }
        }
        if ($userId > 0) {
            foreach ($this->serviceCenterRepository->findCentersForUser($userId) as $sc) {
                $visible[(int) $sc->id] = true;
            }
        }
        return array_values(array_map('intval', array_keys($visible)));
    }
}
