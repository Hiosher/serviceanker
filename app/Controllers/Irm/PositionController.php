<?php
declare(strict_types=1);

namespace App\Controllers\Irm;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\AssignUserPositionDto;
use App\DTOs\AuditLogFilterDto;
use App\DTOs\CreateOrgPositionDto;
use App\DTOs\PaginationDto;
use App\DTOs\UpdateOrgPositionDto;
use App\Enums\SystemModule;
use App\Exceptions\ValidationException;
use App\Repositories\AuditLogRepository;
use App\Repositories\IrmRepository;
use App\Repositories\UserRepository;
use App\Services\IrmService;
use App\Services\ModuleManagementService;
use Throwable;

final readonly class PositionController
{
    private ModuleManagementService $moduleService;

    public function __construct(
        private IrmService $irmService,
        private IrmRepository $irmRepository,
        private UserRepository $userRepository,
        ?ModuleManagementService $moduleService = null,
        private ?AuditLogRepository $auditLogRepository = null,
    ) {
        $this->moduleService = $moduleService ?? new ModuleManagementService();
    }

    public function index(Request $request): void
    {
        $isIrmEnabled = $this->isIrmEnabled();
        $path = $request->path();

        if (!$isIrmEnabled && str_starts_with($path, '/irm/positions')) {
            Response::redirect('/admin/settings/positions');
            return;
        }

        if ($isIrmEnabled && str_starts_with($path, '/admin/settings/positions')) {
            Response::redirect('/irm/positions');
            return;
        }

        $allPositions = $this->irmRepository->findAllPositions();
        $listUrl = $this->listUrl($isIrmEnabled);
        $paged = PaginationDto::paginateArray(
            allItems:        $allPositions,
            request:         $request,
            basePath:        $listUrl,
            queryParams:     [],
            autoModeEnabled: true,
            viewportKey:     'irm_positions',
        );

        View::render('irm/positions_index', [
            'positions'        => $paged['items'],
            'allPositions'     => $allPositions,
            'pagination'       => $paged['pagination'],
            'isIrmEnabled'     => $isIrmEnabled,
            'basePositionPath' => $this->basePositionPath($isIrmEnabled),
            'listUrl'          => $listUrl,
            'pageTitle'        => Translator::trans('irm.page_titles.positions_index'),
        ]);
    }

    public function show(Request $request, string $id): void
    {
        $positionId = (int) $id;
        $isIrmEnabled = $this->isIrmEnabled();
        $path = $request->path();

        if (!$isIrmEnabled && str_starts_with($path, '/irm/positions')) {
            Response::redirect('/admin/settings/positions/' . $positionId);
            return;
        }
        if ($isIrmEnabled && str_starts_with($path, '/admin/settings/positions')) {
            Response::redirect('/irm/positions/' . $positionId);
            return;
        }

        $position = $this->irmRepository->findPositionById($positionId);
        if ($position === null) {
            Session::flash('error', Translator::trans('irm.messages.position_not_found', ['id' => $positionId]));
            Response::redirect($this->listUrl($isIrmEnabled));
            return;
        }

        $allPositions = $this->irmRepository->findAllPositions();
        $assignedUsers = $this->irmRepository->findUsersByPosition($positionId, onlyActive: false);
        $sollEntitlements = $isIrmEnabled ? $this->irmRepository->findEntitlementsForPosition($positionId) : [];
        $allEntitlements = $isIrmEnabled ? $this->irmRepository->findAllEntitlements(onlyActive: true) : [];
        $allUsers = $this->userRepository->findAll();
        $supervisor = $this->irmRepository->findSupervisorUserForPosition($positionId);

        // Eindeutige Anwendungen (CIs) für den Sollkonzept-Filter sowie Änderungshistorie aus audit_logs (F-100)
        $blueprintCis = [];
        foreach ($allEntitlements as $ent) {
            if (!isset($blueprintCis[$ent->ciId])) {
                $blueprintCis[$ent->ciId] = $ent->ciName ?? ('#' . $ent->ciId);
            }
        }
        asort($blueprintCis, SORT_NATURAL | SORT_FLAG_CASE);

        $blueprintHistory = [];
        if ($isIrmEnabled) {
            try {
                $auditRepo = $this->auditLogRepository ?? new AuditLogRepository(Database::getConnection());
                $blueprintHistory = $auditRepo->findByFilter(new AuditLogFilterDto(
                    entityType: 'irm_position_entitlements',
                    entityId:   $positionId,
                    action:     'irm_sollkonzept_updated',
                    limit:      25,
                ));
            } catch (Throwable) {
                $blueprintHistory = [];
            }
        }

        View::render('irm/positions_show', [
            'position'         => $position,
            'allPositions'     => $allPositions,
            'assignedUsers'    => $assignedUsers,
            'sollEntitlements' => $sollEntitlements,
            'allEntitlements'  => $allEntitlements,
            'blueprintCis'     => $blueprintCis,
            'blueprintHistory' => $blueprintHistory,
            'allUsers'         => $allUsers,
            'supervisor'       => $supervisor,
            'isIrmEnabled'     => $isIrmEnabled,
            'basePositionPath' => $this->basePositionPath($isIrmEnabled),
            'listUrl'          => $this->listUrl($isIrmEnabled),
            'pageTitle'        => Translator::trans('irm.page_titles.positions_show', [
                'name' => $position->name,
                'code' => $position->code,
            ]),
        ]);
    }

    public function store(Request $request): void
    {
        $isIrmEnabled = $this->isIrmEnabled();
        $supervisorIdRaw = trim((string) $request->input('supervisor_position_id', ''));
        $supervisorId = $supervisorIdRaw !== '' ? (int) $supervisorIdRaw : null;

        $dto = new CreateOrgPositionDto(
            name:                 (string) $request->input('name', ''),
            code:                 (string) $request->input('code', ''),
            description:          $request->input('description') ? (string) $request->input('description') : null,
            department:           $request->input('department') ? (string) $request->input('department') : null,
            supervisorPositionId: $supervisorId,
            isActive:             (bool) $request->input('is_active', true),
        );

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        try {
            $created = $this->irmService->createPosition(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('irm.messages.position_created', ['name' => $created->name]));
            Response::redirect($this->detailUrl($created->id, $isIrmEnabled));
            return;
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('irm.messages.position_create_error', ['message' => $e->getMessage()]));
        }

        Response::redirect($this->listUrl($isIrmEnabled));
    }

    public function update(Request $request, string $id): void
    {
        $positionId = (int) $id;
        $isIrmEnabled = $this->isIrmEnabled();
        $supervisorIdRaw = trim((string) $request->input('supervisor_position_id', ''));
        $supervisorId = $supervisorIdRaw !== '' ? (int) $supervisorIdRaw : null;

        $dto = new UpdateOrgPositionDto(
            id:                   $positionId,
            name:                 (string) $request->input('name', ''),
            code:                 (string) $request->input('code', ''),
            description:          $request->input('description') ? (string) $request->input('description') : null,
            department:           $request->input('department') ? (string) $request->input('department') : null,
            supervisorPositionId: $supervisorId,
            isActive:             (bool) $request->input('is_active', 0),
        );

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        try {
            $updated = $this->irmService->updatePosition(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('irm.messages.position_updated', ['name' => $updated->name]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect($this->detailUrl($positionId, $isIrmEnabled));
    }

    public function delete(Request $request, string $id): void
    {
        $positionId = (int) $id;
        $isIrmEnabled = $this->isIrmEnabled();
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        try {
            $this->irmService->deletePosition($positionId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('irm.messages.position_deleted'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect($this->detailUrl($positionId, $isIrmEnabled));
            return;
        }

        Response::redirect($this->listUrl($isIrmEnabled));
    }

    public function assignUser(Request $request, string $id): void
    {
        $positionId = (int) $id;
        $isIrmEnabled = $this->isIrmEnabled();
        $userId = (int) $request->input('user_id', 0);
        $isPrimary = (bool) $request->input('is_primary', 1);
        $validFrom = (string) $request->input('valid_from', '');
        $validUntil = $request->input('valid_until') ? (string) $request->input('valid_until') : null;

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        $dto = new AssignUserPositionDto(
            userId:     $userId,
            positionId: $positionId,
            isPrimary:  $isPrimary,
            validFrom:  $validFrom,
            validUntil: $validUntil,
        );

        try {
            $delta = $this->irmService->assignUserToPosition(
                dto:                      $dto,
                actorUserId:              $actorUserId,
                ipAddress:                $request->ip(),
                userAgent:                $request->userAgent(),
                evaluateSollEntitlements: $isIrmEnabled,
            );
            if ($isIrmEnabled) {
                Session::flash('success', Translator::trans('irm.messages.position_user_assigned_irm', [
                    'count' => count($delta->addedEntitlementIds),
                ]));
            } else {
                Session::flash('success', Translator::trans('irm.messages.position_user_assigned'));
            }
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect($this->detailUrl($positionId, $isIrmEnabled));
    }

    public function syncEntitlements(Request $request, string $id): void
    {
        $positionId = (int) $id;
        $entitlementIdsRaw = (array) $request->input('entitlement_ids', []);
        $entitlementIds = array_map('intval', $entitlementIdsRaw);
        $comment = trim((string) $request->input('comment', ''));
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        try {
            $this->irmService->syncPositionEntitlements(
                positionId:     $positionId,
                entitlementIds: $entitlementIds,
                actorUserId:    $actorUserId,
                ipAddress:      $request->ip(),
                userAgent:      $request->userAgent(),
                comment:        $comment,
            );
            Session::flash('success', Translator::trans('irm.messages.position_blueprint_updated'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/positions/' . $positionId);
    }

    private function isIrmEnabled(): bool
    {
        return $this->moduleService->isEnabled(SystemModule::IRM);
    }

    private function basePositionPath(bool $isIrmEnabled): string
    {
        return $isIrmEnabled ? '/irm/positions' : '/admin/settings/positions';
    }

    private function listUrl(bool $isIrmEnabled): string
    {
        return $isIrmEnabled ? '/irm/positions' : '/admin/settings/positions';
    }

    private function detailUrl(int $positionId, bool $isIrmEnabled): string
    {
        return $this->basePositionPath($isIrmEnabled) . '/' . $positionId;
    }
}
