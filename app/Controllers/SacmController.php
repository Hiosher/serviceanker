<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CreateCiBaselineDto;
use App\DTOs\CreateCiChangeAttributeDto;
use App\DTOs\PaginationDto;
use App\DTOs\ResolveCiDriftDto;
use App\DTOs\SaveCiPolicyRuleDto;
use App\Enums\CiBaselineStatus;
use App\Enums\CiDriftStatus;
use App\Enums\CiNetworkExposure;
use App\Enums\CiPolicyRuleType;
use App\Enums\CiPolicySeverity;
use App\Enums\CiSecurityCriticality;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\CustomCiType;
use App\Repositories\AuditLogRepository;
use App\Repositories\CiBaselineRepository;
use App\Repositories\CiChangeAttributeRepository;
use App\Repositories\CiDriftRepository;
use App\Repositories\CiPolicyRepository;
use App\Repositories\CiTopologyRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CmdbTypeTemplateRepository;
use App\Services\CiBaselineService;
use App\Services\CiChangeExecutionService;
use App\Services\CiDriftDetectionService;
use App\Services\CiPolicyEvaluationService;
use App\Services\CiTopologyService;
use PDO;
use Throwable;

final readonly class SacmController
{
    private CiBaselineService $baselineService;
    private CiDriftDetectionService $driftService;
    private CiTopologyService $topologyService;
    private CiPolicyEvaluationService $policyService;
    private CiChangeExecutionService $changeExecutionService;
    private CmdbRepository $cmdbRepository;

    public function __construct(
        ?CiBaselineService $baselineService = null,
        ?CiDriftDetectionService $driftService = null,
        ?CiTopologyService $topologyService = null,
        ?CiPolicyEvaluationService $policyService = null,
        ?CiChangeExecutionService $changeExecutionService = null,
        ?CmdbRepository $cmdbRepository = null,
    ) {
        $pdo = null;
        try {
            $pdo = Database::getConnection();
        } catch (Throwable) {
            $pdo = new PDO('sqlite::memory:');
        }

        $cmdbRepo = $cmdbRepository ?? new CmdbRepository($pdo);
        $baseRepo = new CiBaselineRepository($pdo);
        $driftRepo = new CiDriftRepository($pdo);
        $changeAttrRepo = new CiChangeAttributeRepository($pdo);
        $policyRepo = new CiPolicyRepository($pdo);
        $topologyRepo = new CiTopologyRepository($pdo);
        $auditRepo = new AuditLogRepository($pdo);

        $this->cmdbRepository = $cmdbRepo;
        $this->baselineService = $baselineService ?? new CiBaselineService($baseRepo, $cmdbRepo, $auditRepo, $pdo);
        $this->driftService = $driftService ?? new CiDriftDetectionService($driftRepo, $baseRepo, $cmdbRepo, $auditRepo, $pdo);
        $this->topologyService = $topologyService ?? new CiTopologyService($topologyRepo, $cmdbRepo);
        $this->policyService = $policyService ?? new CiPolicyEvaluationService(
            policyRepository:   $policyRepo,
            cmdbRepository:     $cmdbRepo,
            auditLogger:        $auditRepo,
            pdo:                $pdo,
            templateRepository: new CmdbTypeTemplateRepository($pdo),
        );
        $this->changeExecutionService = $changeExecutionService ?? new CiChangeExecutionService($changeAttrRepo, $cmdbRepo, $auditRepo, $pdo);
    }

    // =========================================================================
    // 1. Baselines
    // =========================================================================

    public function baselines(Request $request): void
    {
        $statusRaw = trim((string) $request->input('status', ''));
        $allBaselines = $this->baselineService->getAllBaselines($statusRaw !== '' ? $statusRaw : null);
        $pagedBaselines = PaginationDto::paginateArray(
            allItems:        $allBaselines,
            request:         $request,
            basePath:        '/cmdb/baselines',
            queryParams:     ['status' => $statusRaw],
            autoModeEnabled: true,
            viewportKey:     'cmdb_baselines',
        );
        $services = $this->cmdbRepository->findAll();

        View::render('cmdb/baselines', [
            'pageTitle'      => Translator::trans('cmdb.page_titles.baselines'),
            'baselines'      => $pagedBaselines['items'],
            'pagination'     => $pagedBaselines['pagination'],
            'selectedStatus' => $statusRaw,
            'services'       => $services,
            'openDriftsCount'=> $this->driftService->getOpenDriftCount(),
        ]);
    }

    public function createBaseline(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
        }

        $name = trim((string) $request->input('name', ''));
        $desc = trim((string) $request->input('description', ''));
        $serviceCiIdRaw = $request->input('service_ci_id');
        $serviceCiId = !empty($serviceCiIdRaw) ? (int) $serviceCiIdRaw : null;
        $ciIdsRaw = $request->input('ci_ids', []);

        $ciIds = is_array($ciIdsRaw) ? array_map('intval', $ciIdsRaw) : [];

        try {
            $dto = new CreateCiBaselineDto(
                name:        $name,
                description: $desc !== '' ? $desc : null,
                serviceCiId: $serviceCiId,
                ciIds:       $ciIds,
            );

            $baseline = $this->baselineService->createBaseline($dto, $userId);
            Session::flash('success', Translator::trans('cmdb.messages.baseline_created', ['number' => $baseline->baselineNumber]));
            Response::redirect("/cmdb/baselines/{$baseline->id}");
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/cmdb/baselines');
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.baseline_create_error', ['message' => $e->getMessage()]));
            Response::redirect('/cmdb/baselines');
        }
    }

    public function showBaseline(Request $request, string|int|array $params): void
    {
        $id = is_array($params) ? (int) ($params['id'] ?? 0) : (int) $params;
        $baseline = $this->baselineService->getBaseline($id);
        if (!$baseline) {
            Session::flash('error', Translator::trans('cmdb.messages.baseline_not_found'));
            Response::redirect('/cmdb/baselines');
            return;
        }

        $allItems = $this->baselineService->getBaselineItems($id);
        $pagedItems = PaginationDto::paginateArray(
            allItems: $allItems,
            request:  $request,
            basePath: "/cmdb/baselines/{$baseline->id}",
        );
        $allBaselines = $this->baselineService->getAllBaselines();
        $ciTypeLabels = [];
        foreach ($this->loadAvailableCiTypes() as $t) {
            $ciTypeLabels[$t->value] = $t->label();
        }

        View::render('cmdb/baseline_detail', [
            'pageTitle'    => Translator::trans('cmdb.page_titles.baseline_detail', ['number' => $baseline->baselineNumber]),
            'baseline'     => $baseline,
            'items'        => $pagedItems['items'],
            'pagination'   => $pagedItems['pagination'],
            'allBaselines' => $allBaselines,
            'ciTypeLabels' => $ciTypeLabels,
        ]);
    }

    public function diffBaseline(Request $request, string|int|array $params): void
    {
        $id = is_array($params) ? (int) ($params['id'] ?? 0) : (int) $params;
        $compareWithRaw = $request->input('compare_with');
        $compareBaselineId = !empty($compareWithRaw) ? (int) $compareWithRaw : null;

        try {
            $diffResult = $this->baselineService->compareBaseline($id, $compareBaselineId);
            $allBaselines = $this->baselineService->getAllBaselines();

            View::render('cmdb/baseline_diff', [
                'pageTitle'         => Translator::trans('cmdb.page_titles.baseline_diff', ['number' => $diffResult['baseline_a']->baselineNumber]),
                'diffResult'        => $diffResult,
                'baseline'          => $diffResult['baseline_a'],
                'compareBaselineId' => $compareBaselineId,
                'allBaselines'      => $allBaselines,
            ]);
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.baseline_diff_error', ['message' => $e->getMessage()]));
            Response::redirect("/cmdb/baselines/{$id}");
        }
    }

    public function approveBaseline(Request $request, string|int|array $params): void
    {
        $id = is_array($params) ? (int) ($params['id'] ?? 0) : (int) $params;
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
        }

        try {
            $this->baselineService->approveBaseline($id, $userId);
            Session::flash('success', Translator::trans('cmdb.messages.baseline_approved'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.baseline_approve_error', ['message' => $e->getMessage()]));
        }

        Response::redirect("/cmdb/baselines/{$id}");
    }

    // =========================================================================
    // 2. Drift Cockpit
    // =========================================================================

    public function drifts(Request $request): void
    {
        $ciIdRaw = $request->input('ci_id');
        $ciId = !empty($ciIdRaw) ? (int) $ciIdRaw : null;
        $statusRaw = trim((string) $request->input('status', 'open'));
        $selectedStatus = in_array($statusRaw, ['open', 'resolved', 'all'], true) ? $statusRaw : 'open';

        $allDrifts = $this->driftService->getDrifts($ciId, $selectedStatus);
        $pagedDrifts = PaginationDto::paginateArray(
            allItems:        $allDrifts,
            request:         $request,
            basePath:        '/cmdb/drifts',
            queryParams:     [
                'ci_id'  => $ciId !== null ? (string) $ciId : '',
                'status' => $selectedStatus !== 'open' ? $selectedStatus : '',
            ],
            autoModeEnabled: true,
            viewportKey:     'cmdb_drifts',
        );
        $allCis = $this->cmdbRepository->findAll();

        View::render('cmdb/drifts', [
            'pageTitle'      => Translator::trans('cmdb.page_titles.drifts'),
            'drifts'         => $pagedDrifts['items'],
            'pagination'     => $pagedDrifts['pagination'],
            'selectedCiId'   => $ciId,
            'selectedStatus' => $selectedStatus,
            'allCis'         => $allCis,
        ]);
    }

    public function resolveDrift(Request $request, string|int|array $params): void
    {
        $id = is_array($params) ? (int) ($params['id'] ?? 0) : (int) $params;
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
        }

        $actionRaw = (string) $request->input('action', 'acknowledged');
        $notes = trim((string) $request->input('notes', ''));

        $status = match ($actionRaw) {
            'accepted'     => CiDriftStatus::ACCEPTED_AS_BASELINE,
            'reverted'     => CiDriftStatus::REVERTED,
            'acknowledged' => CiDriftStatus::ACKNOWLEDGED,
            default        => CiDriftStatus::ACKNOWLEDGED,
        };

        try {
            $this->driftService->resolveDrift(new ResolveCiDriftDto(
                driftId:         $id,
                status:          $status,
                resolutionNotes: $notes !== '' ? $notes : null,
            ), $userId);

            Session::flash('success', Translator::trans('cmdb.messages.drift_resolved', ['status' => $status->label()]));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.drift_resolve_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/cmdb/drifts');
    }

    // =========================================================================
    // 3. Configuration Health & Policies (F-043 & F-113)
    // =========================================================================

    public function health(Request $request): void
    {
        $severityRaw = trim((string) $request->input('severity', ''));
        $ruleIdRaw   = (int) $request->input('rule_id', 0);
        $ciTypeRaw   = strtolower(trim((string) $request->input('ci_type', '')));

        $ciTypes = $this->loadAvailableCiTypes();
        $ciTypeLabels = [];
        foreach ($ciTypes as $t) {
            $ciTypeLabels[$t->value] = $t->label();
        }

        $severityFilter = CiPolicySeverity::tryFrom($severityRaw)?->value;
        $ruleIdFilter = $ruleIdRaw > 0 ? $ruleIdRaw : null;
        $ciTypeFilter = ($ciTypeRaw !== '' && isset($ciTypeLabels[$ciTypeRaw])) ? $ciTypeRaw : null;

        $data = $this->policyService->getHealthDashboardStats($severityFilter, $ruleIdFilter, $ciTypeFilter);
        $pagedViolations = PaginationDto::paginateArray(
            allItems:    $data['violations'],
            request:     $request,
            basePath:    '/cmdb/health',
            queryParams: [
                'severity' => $severityFilter ?? '',
                'rule_id'  => $ruleIdFilter !== null ? (string) $ruleIdFilter : '',
                'ci_type'  => $ciTypeFilter ?? '',
            ],
        );

        View::render('cmdb/health', [
            'pageTitle'        => Translator::trans('cmdb.page_titles.health'),
            'rules'            => $data['rules'],
            'violations'       => $pagedViolations['items'],
            'pagination'       => $pagedViolations['pagination'],
            'stats'            => $data['stats'],
            'totalOpen'        => $data['total_violations'],
            'selectedSeverity' => $severityFilter ?? '',
            'selectedRuleId'   => $ruleIdFilter ?? 0,
            'selectedCiType'   => $ciTypeFilter ?? '',
            'ruleTypes'        => CiPolicyRuleType::cases(),
            'severities'       => CiPolicySeverity::cases(),
            'ciTypes'          => $ciTypes,
            'ciTypeLabels'     => $ciTypeLabels,
            'activeStatuses'   => [CiStatus::OPERATIONAL, CiStatus::DEGRADED, CiStatus::MAINTENANCE],
            'coreFields'       => CiPolicyEvaluationService::CORE_FIELDS,
            'templateFields'   => $this->policyService->getTemplateFieldLabels(),
            'criticalities'    => CiSecurityCriticality::cases(),
            'networkExposures' => CiNetworkExposure::cases(),
            'safeguards'       => CiPolicyEvaluationService::ALLOWED_SAFEGUARDS,
        ]);
    }

    public function runHealthAudit(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
            return;
        }

        try {
            $result = $this->policyService->evaluateAllRules($actorUserId, $request->ip(), $request->userAgent());
            Session::flash(
                'success',
                Translator::trans('cmdb.messages.health_audit_done', [
                    'cis'        => $result->evaluatedCisCount,
                    'rules'      => $result->activeRulesCount,
                    'violations' => $result->totalViolationsCount,
                ])
            );
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.health_audit_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/cmdb/health');
    }

    public function storePolicyRule(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
            return;
        }

        try {
            $dto = $this->buildPolicyRuleDtoFromRequest($request, null);
            $rule = $this->policyService->createRule($dto, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('cmdb.messages.ci_policy_rule_created', ['name' => $rule->name]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.ci_policy_rule_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/cmdb/health');
    }

    public function updatePolicyRule(Request $request, string|int|array $params): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
            return;
        }

        $ruleId = is_array($params) ? (int) ($params['ruleId'] ?? 0) : (int) $params;

        try {
            $dto = $this->buildPolicyRuleDtoFromRequest($request, $ruleId);
            $rule = $this->policyService->updateRule($dto, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('cmdb.messages.ci_policy_rule_updated', ['name' => $rule->name]));
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.ci_policy_rule_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/cmdb/health');
    }

    public function togglePolicyRule(Request $request, string|int|array $params): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
            return;
        }

        $ruleId = is_array($params) ? (int) ($params['ruleId'] ?? 0) : (int) $params;
        $isActive = $request->input('is_active', '0') === '1';

        try {
            $rule = $this->policyService->toggleRule($ruleId, $isActive, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans(
                $rule->isActive ? 'cmdb.messages.ci_policy_rule_enabled' : 'cmdb.messages.ci_policy_rule_disabled',
                ['name' => $rule->name]
            ));
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.ci_policy_rule_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/cmdb/health');
    }

    public function deletePolicyRule(Request $request, string|int|array $params): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
            return;
        }

        $ruleId = is_array($params) ? (int) ($params['ruleId'] ?? 0) : (int) $params;

        try {
            $this->policyService->deleteRule($ruleId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('cmdb.messages.ci_policy_rule_deleted'));
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.ci_policy_rule_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/cmdb/health');
    }

    private function buildPolicyRuleDtoFromRequest(Request $request, ?int $ruleId): SaveCiPolicyRuleDto
    {
        $code        = trim((string) $request->input('code', ''));
        $name        = trim((string) $request->input('name', ''));
        $description = trim((string) $request->input('description', ''));
        $severityRaw = trim((string) $request->input('severity', 'warning'));
        $ruleTypeRaw = trim((string) $request->input('rule_type', ''));
        $statusRaw   = trim((string) $request->input('filter_ci_status', ''));
        $typesRaw    = $request->input('filter_ci_types', []);
        $isActive    = $request->input('is_active', '0') === '1';

        $severity = CiPolicySeverity::tryFrom($severityRaw);
        if ($severity === null) {
            throw new ValidationException(Translator::trans('cmdb.health.errors.severity_invalid'));
        }

        $ruleType = CiPolicyRuleType::tryFrom($ruleTypeRaw);
        if ($ruleType === null) {
            throw new ValidationException(Translator::trans('cmdb.health.errors.rule_type_invalid'));
        }

        $filterStatus = null;
        if ($statusRaw !== '') {
            $filterStatus = CiStatus::tryFrom($statusRaw);
            if ($filterStatus === null || $filterStatus === CiStatus::DECOMMISSIONED) {
                throw new ValidationException(Translator::trans('cmdb.health.errors.status_invalid'));
            }
        }

        $filterTypes = [];
        if (is_array($typesRaw)) {
            foreach ($typesRaw as $item) {
                $slug = strtolower(trim((string) $item));
                if ($slug !== '' && !in_array($slug, $filterTypes, true)) {
                    $filterTypes[] = $slug;
                }
            }
        }

        $parameters = null;
        $mode = $ruleType->parameterMode();
        if ($mode === 'days') {
            $defaultDays = $ruleType->defaultDays() ?? 0;
            $parameters = [
                'max_days' => (int) $request->input('param_max_days', (string) $defaultDays),
            ];
        } elseif ($mode === 'field') {
            $fieldKeyRaw = trim((string) $request->input('param_field_key', ''));
            if ($fieldKeyRaw === '__custom__') {
                $customAttrKey = trim((string) $request->input('param_custom_attr_key', ''));
                $fieldKeyRaw = $customAttrKey !== '' ? 'attr:' . $customAttrKey : '';
            }
            $parameters = ['field_key' => $fieldKeyRaw];
        } elseif ($mode === 'exposure_safeguards') {
            $minCrit = trim((string) $request->input('param_min_criticality', CiSecurityCriticality::HIGH->value));
            $exposuresRaw = $request->input('param_network_exposures', []);
            $safeguardsRaw = $request->input('param_required_safeguards', []);
            $parameters = [
                'min_criticality'     => $minCrit,
                'network_exposures'   => is_array($exposuresRaw) ? array_values(array_map('strval', $exposuresRaw)) : [],
                'required_safeguards' => is_array($safeguardsRaw) ? array_values(array_map('strval', $safeguardsRaw)) : [],
            ];
        }

        return new SaveCiPolicyRuleDto(
            id:             $ruleId,
            code:           $code,
            name:           $name,
            description:    $description,
            severity:       $severity,
            filterCiTypes:  $filterTypes,
            filterCiStatus: $filterStatus,
            ruleType:       $ruleType,
            parameters:     $parameters,
            isActive:       $isActive,
        );
    }

    // =========================================================================
    // 4. Interaktive Topologie
    // =========================================================================

    public function topology(Request $request, string|int|array $params): void
    {
        $ciId = is_array($params) ? (int) ($params['id'] ?? 0) : (int) $params;
        $ci = $this->cmdbRepository->findById($ciId);
        if (!$ci) {
            Session::flash('error', Translator::trans('cmdb.messages.ci_not_found'));
            Response::redirect('/cmdb');
            return;
        }

        $graph = $this->topologyService->getTopologyGraph($ciId, depth: 3);
        $blastRadius = $this->topologyService->calculateBlastRadius($ciId);

        View::render('cmdb/topology', [
            'pageTitle'   => Translator::trans('cmdb.page_titles.topology', ['name' => $ci->name]),
            'ci'          => $ci,
            'graph'       => $graph,
            'blastRadius' => $blastRadius,
            'ciTypes'     => $this->loadAvailableCiTypes(),
        ]);
    }

    /**
     * @return list<CiType|CustomCiType>
     */
    private function loadAvailableCiTypes(): array
    {
        $types = CiType::cases();
        $custom = [];
        try {
            $repo = new CmdbTypeTemplateRepository(Database::getConnection());
            foreach ($repo->findAll() as $tpl) {
                if (!$tpl->isSystemType() && $tpl->ciType instanceof CustomCiType) {
                    $custom[$tpl->ciType->value] = $tpl->ciType;
                }
            }
        } catch (Throwable) {
            return $types;
        }
        usort($custom, static fn(CustomCiType $a, CustomCiType $b): int => strcasecmp($a->label(), $b->label()));
        return array_merge($types, array_values($custom));
    }

    // =========================================================================
    // 5. Change Control: Planned Attributes
    // =========================================================================

    public function applyChangeAttributes(Request $request, string|int|array $params): void
    {
        $changeId = is_array($params) ? (int) ($params['id'] ?? 0) : (int) $params;
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0 || $changeId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.invalid_request_or_auth'));
            return;
        }

        try {
            $pdo = Database::getConnection();
            $changeRepo = new \App\Repositories\ChangeManagementRepository($pdo);
            $change = $changeRepo->findById($changeId);
            if ($change !== null && $change->serviceCenterId !== null && $change->serviceCenterId > 0) {
                $roleSlug = (string) Session::get('role_slug', 'requester');
                if ($roleSlug !== 'admin' && !Session::isReadOnlyRevisor() && !Session::hasPermission('service_center.view_all')) {
                    $scRepo = new \App\Repositories\ServiceCenterRepository($pdo);
                    $sc = $scRepo->findById($change->serviceCenterId);
                    if ($sc !== null && $sc->isConfidential && !$scRepo->isUserAssignedToCenter($sc->id, $userId)) {
                        Response::abort($request, 403, Translator::trans('changes.messages.confidential_center_denied'));
                        return;
                    }
                }
            }
            $count = $this->changeExecutionService->applyPlannedChangeAttributes($changeId, $userId);
            Session::flash('success', Translator::trans('cmdb.messages.change_attributes_applied', ['count' => $count]));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.change_attributes_error', ['message' => $e->getMessage()]));
        }

        Response::redirect("/changes/{$changeId}");
    }
}

