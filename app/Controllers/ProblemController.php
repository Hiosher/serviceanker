<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\AuditLogFilterDto;
use App\DTOs\PaginationDto;
use App\DTOs\Problem\CreateProblemDto;
use App\DTOs\Problem\LinkIncidentDto;
use App\DTOs\Problem\PublishWorkaroundDto;
use App\DTOs\Problem\ResolveProblemDto;
use App\DTOs\Problem\UnlinkIncidentDto;
use App\DTOs\Problem\UpdateProblemRcaDto;
use App\Enums\Priority;
use App\Enums\ProblemStatus;
use App\Enums\UserRole;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\ProblemLinkRepository;
use App\Repositories\ProblemRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\ProblemService;
use App\Services\ServiceCenterScopeService;
use Throwable;

final readonly class ProblemController
{
    public function __construct(
        private ProblemService $problemService,
        private ProblemRepository $problemRepository,
        private ProblemLinkRepository $problemLinkRepository,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?TicketRepository $ticketRepository = null,
        private ?CmdbRepository $cmdbRepository = null,
        private ?AuditLogRepository $auditLogRepository = null,
        private ?UserRepository $userRepository = null,
        private ?ServiceCenterScopeService $scopeService = null,
    ) {}

    public function index(Request $request): void
    {
        $statusRaw = trim((string) $request->input('status', 'open'));
        $scId = (int) $request->input('service_center_id', 0);
        $prioRaw = trim((string) $request->input('priority', ''));
        $search = trim((string) $request->input('q', ''));

        $filters = [];
        if ($statusRaw !== '') {
            $filters['status'] = $statusRaw;
        }
        if ($scId > 0) {
            $filters['service_center_id'] = $scId;
        }
        if ($prioRaw !== '') {
            $filters['priority'] = $prioRaw;
        }
        if ($search !== '') {
            $filters['search'] = $search;
        }

        $visibleCenters = $this->filterAccessibleServiceCenters($this->serviceCenterRepository?->findAllActive() ?? []);
        if (!$this->hasGlobalConfidentialAccess() && $this->serviceCenterRepository !== null) {
            $filters['allowed_service_center_ids'] = array_map(static fn($sc): int => $sc->id, $visibleCenters);
        }

        $totalCount = $this->problemService->countProblems($filters);
        $pagination = PaginationDto::fromRequest(
            request:         $request,
            totalItems:      $totalCount,
            basePath:        '/problems',
            queryParams:     [
                'status'            => $statusRaw !== 'open' ? $statusRaw : '',
                'service_center_id' => $scId > 0 ? (string) $scId : '',
                'priority'          => $prioRaw,
                'q'                 => $search,
            ],
            autoModeEnabled: true,
            viewportKey:     'problems',
        );

        $problems = $this->problemService->listProblems($filters, $pagination->limit(), $pagination->offset());
        $allowedScIdsForCounts = isset($filters['allowed_service_center_ids']) && is_array($filters['allowed_service_center_ids'])
            ? $filters['allowed_service_center_ids']
            : null;
        $statusCounts = $this->problemService->getStatusCounts($allowedScIdsForCounts);

        $serviceCenters = $visibleCenters;

        View::render('problems/index', [
            'pageTitle'      => Translator::trans('problems.page_titles.index'),
            'problems'       => $problems,
            'totalCount'     => $totalCount,
            'statusCounts'   => $statusCounts,
            'statusFilter'   => $statusRaw,
            'scFilter'       => $scId,
            'prioFilter'     => $prioRaw,
            'searchQuery'    => $search,
            'currentPage'    => $pagination->page,
            'totalPages'     => $pagination->totalPages(),
            'pagination'     => $pagination,
            'serviceCenters' => $serviceCenters,
            'priorities'     => Priority::cases(),
        ]);
    }

    public function create(Request $request): void
    {
        $prefilledIncidentId = (int) $request->input('incident_id', 0);
        $prefilledIncident = null;
        if ($prefilledIncidentId > 0 && $this->ticketRepository !== null) {
            $prefilledIncident = $this->ticketRepository->findById($prefilledIncidentId);
            if ($prefilledIncident !== null && !$this->canAccessServiceCenterId($prefilledIncident->serviceCenterId)) {
                $prefilledIncident = null;
            }
        }

        $serviceCenters = $this->filterAccessibleServiceCenters($this->serviceCenterRepository?->findAllActive() ?? []);
        $assignableStaff = $this->userRepository?->findAssignableStaff() ?? [];
        $assets = $this->cmdbRepository?->findAll() ?? [];

        View::render('problems/create', [
            'pageTitle'         => Translator::trans('problems.page_titles.create'),
            'prefilledIncident' => $prefilledIncident,
            'serviceCenters'    => $serviceCenters,
            'assignableStaff'   => $assignableStaff,
            'assets'            => $assets,
            'priorities'        => Priority::cases(),
        ]);
    }

    public function store(Request $request): void
    {
        $this->verifyCsrf($request);

        $userId = (int) Session::get('user_id', 0);
        $title = trim((string) $request->input('title', ''));
        $description = trim((string) $request->input('description', ''));
        $serviceCenterId = (int) $request->input('service_center_id', 0);
        $assignedUserId = (int) $request->input('assigned_user_id', 0);
        $prioValue = (string) $request->input('priority', Priority::P3_MEDIUM->value);
        $priority = Priority::tryFrom($prioValue) ?? Priority::P3_MEDIUM;
        $incidentId = (int) $request->input('incident_id', 0);
        $rootCause = trim((string) $request->input('root_cause', ''));
        $workaround = trim((string) $request->input('workaround', ''));

        $incidentIds = [];
        if ($incidentId > 0) {
            $incidentIds[] = $incidentId;
        }

        $ciItemIds = [];
        $rawCis = $request->input('ci_item_ids', []);
        if (is_array($rawCis)) {
            foreach ($rawCis as $cid) {
                $cIdInt = (int) $cid;
                if ($cIdInt > 0) {
                    $ciItemIds[] = $cIdInt;
                }
            }
        }

        try {
            if ($serviceCenterId > 0 && !$this->canAccessServiceCenterId($serviceCenterId)) {
                Response::abort($request, 403, Translator::trans('problems.messages.confidential_center_denied'));
            }
            if ($incidentId > 0 && $this->ticketRepository !== null) {
                $linkedIncident = $this->ticketRepository->findById($incidentId);
                if ($linkedIncident !== null && !$this->canAccessServiceCenterId($linkedIncident->serviceCenterId)) {
                    Response::abort($request, 403, Translator::trans('problems.messages.confidential_center_denied'));
                }
            }
            $dto = new CreateProblemDto(
                serviceCenterId:  $serviceCenterId,
                title:            $title,
                description:      $description,
                priority:         $priority,
                assignedUserId:   $assignedUserId > 0 ? $assignedUserId : null,
                createdByUserId:  $userId,
                incidentIds:      $incidentIds,
                ciItemIds:        $ciItemIds,
                rootCause:        $rootCause !== '' ? $rootCause : null,
                workaround:       $workaround !== '' ? $workaround : null,
            );

            $problem = $this->problemService->createProblem($dto, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('problems.messages.created', ['number' => $problem->problemNumber]));
            Response::redirect('/problems/' . $problem->id);
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/problems/create' . ($incidentId > 0 ? '?incident_id=' . $incidentId : ''));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.messages.create_error', ['message' => $e->getMessage()]));
            Response::redirect('/problems/create');
        }
    }

    public function show(Request $request, string $id): void
    {
        $problemId = (int) $id;
        $problem = $this->problemService->getProblemById($problemId);
        if ($problem === null) {
            Response::abort($request, 404, Translator::trans('problems.messages.not_found', ['id' => $problemId]));
        }
        $this->assertCanAccessProblem($request, $problem);

        $activeTab = trim((string) $request->input('tab', 'rca'));
        if (!in_array($activeTab, ['rca', 'incidents', 'assets', 'audit'], true)) {
            $activeTab = 'rca';
        }

        $serviceCenters = $this->filterAccessibleServiceCenters($this->serviceCenterRepository?->findAllActive() ?? []);
        $allowedScIds = $this->hasGlobalConfidentialAccess()
            ? null
            : array_map(static fn(\App\Models\ServiceCenter $sc): int => $sc->id, $serviceCenters);
        $linkedIncidents = $this->problemLinkRepository->getLinkedIncidents($problem->id, $allowedScIds);
        $linkedAssets = $this->problemLinkRepository->getLinkedAssets($problem->id);

        $auditLogs = [];
        if ($this->auditLogRepository !== null) {
            $auditLogs = $this->auditLogRepository->findByFilter(new AuditLogFilterDto(
                entityType: 'problem',
                entityId:   $problem->id,
                limit:      50,
            ));
        }

        $assignableStaff = $this->userRepository?->findAssignableStaff() ?? [];
        $allAssets = $this->cmdbRepository?->findAll() ?? [];
        $knownError = ($problem->kedbArticleId !== null && $problem->kedbArticleId > 0 && $this->cmdbRepository !== null)
            ? $this->cmdbRepository->findKnownErrorById($problem->kedbArticleId)
            : null;

        $currentUserId = (int) Session::get('user_id', 0);
        $currentRoleSlug = (string) Session::get('role_slug', 'requester');
        $canLeadProblemCenter = ($currentRoleSlug === 'admin')
            || (
                !Session::isReadOnlyRevisor()
                && $this->scopeService !== null
                && $this->scopeService->canLeadCenter($currentUserId, $currentRoleSlug, $problem->serviceCenterId, false)
            );

        View::render('problems/show', [
            'pageTitle'        => Translator::trans('problems.page_titles.show', [
                'number' => $problem->problemNumber,
                'title'  => $problem->title,
            ]),
            'problem'              => $problem,
            'canLeadProblemCenter' => $canLeadProblemCenter,
            'knownError'       => $knownError,
            'activeTab'        => $activeTab,
            'linkedIncidents'  => $linkedIncidents,
            'linkedAssets'     => $linkedAssets,
            'auditLogs'        => $auditLogs,
            'serviceCenters'   => $serviceCenters,
            'assignableStaff'  => $assignableStaff,
            'allAssets'        => $allAssets,
            'statuses'         => ProblemStatus::cases(),
            'priorities'       => Priority::cases(),
        ]);
    }

    public function updateRca(Request $request, string $id): void
    {
        $this->verifyCsrf($request);
        $problemId = (int) $id;
        $this->assertCanAccessProblemById($request, $problemId);
        $userId = (int) Session::get('user_id', 0);

        $title = $request->input('title');
        $description = $request->input('description');
        $priorityRaw = $request->input('priority');
        $priority = is_string($priorityRaw) && $priorityRaw !== '' ? Priority::tryFrom($priorityRaw) : null;
        $assignedUserId = $request->input('assigned_user_id') !== null ? (int) $request->input('assigned_user_id') : null;
        $rootCause = $request->input('root_cause');
        $workaround = $request->input('workaround');
        $resolution = $request->input('resolution');

        $fiveWhysInput = $request->input('five_whys');
        $fiveWhys = null;
        if (is_array($fiveWhysInput)) {
            $fiveWhys = [];
            foreach ($fiveWhysInput as $val) {
                $str = trim((string) $val);
                if ($str !== '') {
                    $fiveWhys[] = $str;
                }
            }
        }

        try {
            $dto = new UpdateProblemRcaDto(
                problemId:      $problemId,
                title:          is_string($title) ? trim($title) : null,
                description:    is_string($description) ? trim($description) : null,
                priority:       $priority,
                assignedUserId: $assignedUserId,
                rootCause:      is_string($rootCause) ? trim($rootCause) : null,
                fiveWhys:       $fiveWhys,
                workaround:     is_string($workaround) ? trim($workaround) : null,
                resolution:     is_string($resolution) ? trim($resolution) : null,
            );

            $this->problemService->updateRca($dto, $userId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('problems.messages.rca_updated'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.messages.rca_save_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/problems/' . $problemId . '?tab=rca');
    }

    public function updateStatus(Request $request, string $id): void
    {
        $this->verifyCsrf($request);
        $problemId = (int) $id;
        $this->assertCanAccessProblemById($request, $problemId);
        $userId = (int) Session::get('user_id', 0);
        $statusRaw = (string) $request->input('status', '');
        $status = ProblemStatus::tryFrom($statusRaw);
        $comment = trim((string) $request->input('comment', ''));

        if ($status === null) {
            Session::flash('error', Translator::trans('problems.messages.invalid_status'));
            Response::redirect('/problems/' . $problemId);
            return;
        }

        $roleSlug = (string) Session::get('role_slug', 'requester');
        $problemForClose = $this->problemService->getProblemById($problemId);
        $canLeadForClose = ($roleSlug === 'admin')
            || (
                $problemForClose !== null
                && !Session::isReadOnlyRevisor()
                && ($this->scopeService === null || $this->scopeService->canLeadCenter($userId, $roleSlug, $problemForClose->serviceCenterId, false))
            );
        $canClose = ($roleSlug === 'admin' || (Session::hasPermission('problem.close') && $canLeadForClose));
        if (!$canClose && in_array($status, [ProblemStatus::RESOLVED, ProblemStatus::CLOSED], true)) {
            Session::flash('error', Translator::trans('problems.messages.close_permission_required'));
            Response::redirect('/problems/' . $problemId);
            return;
        }

        try {
            $this->problemService->changeStatus($problemId, $status, $userId, $comment !== '' ? $comment : null, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('problems.messages.status_updated', ['status' => $status->label()]));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.messages.status_change_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/problems/' . $problemId);
    }

    public function broadcastWorkaround(Request $request, string $id): void
    {
        $this->verifyCsrf($request);
        $problemId = (int) $id;
        $this->assertCanAccessProblemById($request, $problemId);
        $userId = (int) Session::get('user_id', 0);
        $workaround = (string) $request->input('workaround', '');
        $notify = (bool) $request->input('notify_incidents', false);

        try {
            $dto = new PublishWorkaroundDto(
                problemId:       $problemId,
                workaround:      $workaround,
                notifyIncidents: $notify,
                actorUserId:     $userId,
                ipAddress:       $request->ip(),
                userAgent:       $request->userAgent(),
            );

            $this->problemService->publishWorkaround($dto);
            Session::flash('success', Translator::trans(
                $notify ? 'problems.messages.workaround_published_notified' : 'problems.messages.workaround_published'
            ));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.messages.workaround_publish_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/problems/' . $problemId . '?tab=rca');
    }

    public function resolve(Request $request, string $id): void
    {
        $this->verifyCsrf($request);
        $problemId = (int) $id;
        $this->assertCanAccessProblemById($request, $problemId);
        $userId = (int) Session::get('user_id', 0);
        $resolution = (string) $request->input('resolution', '');
        $closeIncidents = (bool) $request->input('close_linked_incidents', false);

        try {
            $dto = new ResolveProblemDto(
                problemId:            $problemId,
                resolution:           $resolution,
                closeLinkedIncidents: $closeIncidents,
                actorUserId:          $userId,
                ipAddress:            $request->ip(),
                userAgent:            $request->userAgent(),
            );

            $this->problemService->resolveProblem($dto);
            Session::flash('success', Translator::trans(
                $closeIncidents ? 'problems.messages.resolved_with_incidents' : 'problems.messages.resolved'
            ));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.messages.resolve_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/problems/' . $problemId . '?tab=rca');
    }

    public function close(Request $request, string $id): void
    {
        $this->verifyCsrf($request);
        $problemId = (int) $id;
        $this->assertCanAccessProblemById($request, $problemId);
        $userId = (int) Session::get('user_id', 0);
        $comment = trim((string) $request->input('comment', ''));

        try {
            $this->problemService->closeProblem($problemId, $userId, $comment !== '' ? $comment : null, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('problems.messages.closed'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.messages.close_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/problems/' . $problemId);
    }

    public function linkIncident(Request $request, string $id): void
    {
        $this->verifyCsrf($request);
        $problemId = (int) $id;
        $this->assertCanAccessProblemById($request, $problemId);
        $userId = (int) Session::get('user_id', 0);
        $incidentId = (int) $request->input('incident_id', 0);
        $ticketNumber = trim((string) $request->input('ticket_number', ''));

        if ($incidentId <= 0 && $ticketNumber !== '' && $this->ticketRepository !== null) {
            $ticket = $this->ticketRepository->findByTicketNumber($ticketNumber);
            if ($ticket !== null) {
                $incidentId = $ticket->id;
            }
        }

        if ($incidentId > 0 && $this->ticketRepository !== null) {
            $incTicket = $this->ticketRepository->findById($incidentId);
            if ($incTicket !== null && !$this->canAccessServiceCenterId($incTicket->serviceCenterId)) {
                Response::abort($request, 403, Translator::trans('problems.messages.confidential_incident_denied'));
            }
        }

        if ($incidentId <= 0) {
            Session::flash('error', Translator::trans('problems.messages.select_valid_incident'));
            Response::redirect('/problems/' . $problemId . '?tab=incidents');
        }

        try {
            $this->problemService->linkIncident(new LinkIncidentDto($problemId, $incidentId, $userId), $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('problems.messages.incident_linked'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.messages.link_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/problems/' . $problemId . '?tab=incidents');
    }

    public function unlinkIncident(Request $request, string $id, string $incidentId): void
    {
        $this->verifyCsrf($request);
        $problemId = (int) $id;
        $this->assertCanAccessProblemById($request, $problemId);
        $incId = (int) $incidentId;
        $userId = (int) Session::get('user_id', 0);

        // SA-M14: Vertraulichkeit der verknüpften Ticket-Seite auch beim Entknüpfen prüfen
        if ($this->ticketRepository !== null && $incId > 0) {
            $linkedTicket = $this->ticketRepository->findById($incId);
            if ($linkedTicket !== null && !$this->canAccessServiceCenterId((int) $linkedTicket->serviceCenterId)) {
                Response::abort($request, 403, Translator::trans('problems.messages.confidential_problem_denied'));
                return;
            }
        }

        try {
            $this->problemService->unlinkIncident(new UnlinkIncidentDto($problemId, $incId, $userId), $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('problems.messages.incident_unlinked'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.messages.generic_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/problems/' . $problemId . '?tab=incidents');
    }

    public function linkAsset(Request $request, string $id): void
    {
        $this->verifyCsrf($request);
        $problemId = (int) $id;
        $this->assertCanAccessProblemById($request, $problemId);
        $ciItemId = (int) $request->input('ci_item_id', 0);
        $userId = (int) Session::get('user_id', 0);

        if ($ciItemId <= 0) {
            Session::flash('error', Translator::trans('problems.messages.select_valid_asset'));
            Response::redirect('/problems/' . $problemId . '?tab=assets');
        }

        try {
            $this->problemService->linkAsset($problemId, $ciItemId, $userId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('problems.messages.asset_linked'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.messages.generic_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/problems/' . $problemId . '?tab=assets');
    }

    public function unlinkAsset(Request $request, string $id, string $assetId): void
    {
        $this->verifyCsrf($request);
        $problemId = (int) $id;
        $this->assertCanAccessProblemById($request, $problemId);
        $ciItemId = (int) $assetId;
        $userId = (int) Session::get('user_id', 0);

        try {
            $this->problemService->unlinkAsset($problemId, $ciItemId, $userId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('problems.messages.asset_unlinked'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.messages.generic_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/problems/' . $problemId . '?tab=assets');
    }

    public function publishKedb(Request $request, string $id): void
    {
        $this->verifyCsrf($request);
        $problemId = (int) $id;
        $this->assertCanAccessProblemById($request, $problemId);
        $userId = (int) Session::get('user_id', 0);

        try {
            $kedbId = $this->problemService->publishToKedb($problemId, $userId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('problems.messages.kedb_published', ['id' => $kedbId]));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.messages.kedb_publish_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/problems/' . $problemId . '?tab=rca');
    }

    public function createChange(Request $request, string $id): void
    {
        $problemId = (int) $id;
        Response::redirect('/changes/create?problem_id=' . $problemId);
    }

    public function delete(Request $request, string $id): void
    {
        $this->verifyCsrf($request);
        $problemId = (int) $id;
        $this->assertCanAccessProblemById($request, $problemId);
        $userId = (int) Session::get('user_id', 0);

        try {
            $this->problemService->deleteProblem($problemId, $userId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('problems.messages.deleted'));
            Response::redirect('/problems');
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('problems.messages.delete_error', ['message' => $e->getMessage()]));
            Response::redirect('/problems/' . $problemId);
        }
    }

    private function assertCanAccessProblemById(Request $request, int $problemId): void
    {
        $problem = $this->problemService->getProblemById($problemId);
        if ($problem !== null) {
            $this->assertCanAccessProblem($request, $problem);
        }
    }

    private function assertCanAccessProblem(Request $request, \App\Models\Problem $problem): void
    {
        if (!$this->canAccessServiceCenterId($problem->serviceCenterId)) {
            Response::abort($request, 403, Translator::trans('problems.messages.confidential_problem_denied'));
        }
    }

    private function hasGlobalConfidentialAccess(): bool
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        return $roleSlug === 'admin'
            || Session::isReadOnlyRevisor()
            || Session::hasPermission('service_center.view_all');
    }

    private function canAccessServiceCenterId(int $serviceCenterId): bool
    {
        if ($serviceCenterId <= 0 || $this->serviceCenterRepository === null || $this->hasGlobalConfidentialAccess()) {
            return true;
        }
        $center = $this->serviceCenterRepository->findById($serviceCenterId);
        if ($center === null || !$center->isConfidential) {
            return true;
        }
        $userId = (int) Session::get('user_id', 0);
        return $userId > 0 && $this->serviceCenterRepository->isUserAssignedToCenter($serviceCenterId, $userId);
    }

    /**
     * @param list<\App\Models\ServiceCenter> $centers
     * @return list<\App\Models\ServiceCenter>
     */
    private function filterAccessibleServiceCenters(array $centers): array
    {
        if ($this->hasGlobalConfidentialAccess() || $this->serviceCenterRepository === null) {
            return $centers;
        }
        $userId = (int) Session::get('user_id', 0);
        return array_values(array_filter(
            $centers,
            fn(\App\Models\ServiceCenter $sc): bool => !$sc->isConfidential
                || ($userId > 0 && $this->serviceCenterRepository->isUserAssignedToCenter($sc->id, $userId))
        ));
    }

    private function verifyCsrf(Request $request): void
    {
        $token = (string) $request->input('_csrf_token', '');
        if (!Session::verifyCsrfToken($token)) {
            Session::flash('error', Translator::trans('problems.messages.csrf_invalid'));
            Response::redirect('/problems');
        }
    }
}
