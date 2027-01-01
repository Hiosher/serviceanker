<?php
declare(strict_types=1);

namespace App\Controllers\Irm;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\AccessGovernance\AccessGovernanceContextDto;
use App\DTOs\AssignUserPositionDto;
use App\DTOs\AuditLogFilterDto;
use App\DTOs\CreateOrgPositionDto;
use App\DTOs\EndUserPositionDto;
use App\DTOs\MoveUserPositionDto;
use App\DTOs\PaginationDto;
use App\DTOs\ProcessUserDepartureDto;
use App\DTOs\UpdateOrgPositionDto;
use App\Enums\AccessGovernanceEntityType;
use App\Enums\SystemModule;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\IrmRepository;
use App\Repositories\UserRepository;
use App\Services\AccessGovernanceService;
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
        $activePositions = array_values(array_filter($allPositions, static fn($p): bool => $p->isActive));
        $activeAssignments = $this->irmRepository->findAllActiveUserPositions();
        $allUsers = $this->userRepository->findAll();
        $activeUsers = array_values(array_filter($allUsers, static fn(User $u): bool => $u->isActive && !$u->isAnonymized));

        $listUrl = $this->listUrl($isIrmEnabled);
        $paged = PaginationDto::paginateArray(
            allItems:        $allPositions,
            request:         $request,
            basePath:        $listUrl,
            queryParams:     [],
            autoModeEnabled: true,
            viewportKey:     'irm_positions',
        );

        $inlineImpactMap = [];
        try {
            $actorUid = (int) Session::get('user_id', 0);
            if ($actorUid > 0) {
                $rawPerms = Session::get('permissions', []);
                $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
                $govCtx = new AccessGovernanceContextDto(
                    actorUserId:              $actorUid,
                    actorRoleSlug:            (string) Session::get('role_slug', 'requester'),
                    actorPermissions:         $perms,
                    actorIsRevisor:           Session::isReadOnlyRevisor(),
                    irmModuleEnabled:         $isIrmEnabled,
                    procurementModuleEnabled: $this->moduleService->isEnabled(SystemModule::APP_PROCUREMENT),
                    changeModuleEnabled:      $this->moduleService->isEnabled(SystemModule::CHANGE_MANAGEMENT),
                    cmdbModuleEnabled:        $this->moduleService->isEnabled(SystemModule::CMDB),
                    ticketingModuleEnabled:   $this->moduleService->isEnabled(SystemModule::TICKETING),
                    scimModuleEnabled:        $this->moduleService->isEnabled(SystemModule::SCIM),
                );
                $inlineImpactMap = (new AccessGovernanceService(Database::getConnection()))
                    ->getInlineImpactMap($govCtx, AccessGovernanceEntityType::POSITION);
            }
        } catch (Throwable) {
            $inlineImpactMap = [];
        }

        View::render('irm/positions_index', [
            'positions'             => $paged['items'],
            'allPositions'          => $allPositions,
            'activePositions'       => $activePositions,
            'activeAssignments'     => $activeAssignments,
            'activeUsers'           => $activeUsers,
            'inlineImpactMap'       => $inlineImpactMap,
            'canDeactivateAccounts' => $this->canCurrentActorDeactivateUsers(),
            'currentUserId'         => (int) Session::get('user_id', 0),
            'pagination'            => $paged['pagination'],
            'isIrmEnabled'          => $isIrmEnabled,
            'basePositionPath'      => $this->basePositionPath($isIrmEnabled),
            'listUrl'               => $listUrl,
            'pageTitle'             => Translator::trans('irm.page_titles.positions_index'),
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
        $activePositions = array_values(array_filter($allPositions, static fn($p): bool => $p->isActive));
        $assignedUsers = $this->irmRepository->findUsersByPosition($positionId, onlyActive: false);
        $sollEntitlements = $isIrmEnabled ? $this->irmRepository->findEntitlementsForPosition($positionId) : [];
        $allEntitlements = $isIrmEnabled ? $this->irmRepository->findAllEntitlements(onlyActive: true) : [];
        $allUsers = $this->userRepository->findAll();
        $activeUsers = array_values(array_filter($allUsers, static fn(User $u): bool => $u->isActive && !$u->isAnonymized));
        $supervisor = $this->irmRepository->findSupervisorUserForPosition($positionId);

        // Eindeutige Anwendungen (CIs) für den Sollkonzept-Filter sowie Änderungshistorie aus audit_logs (F-100)
        $blueprintCis = [];
        $privilegedServiceAnkerEntitlementIds = [];
        foreach ($allEntitlements as $ent) {
            if (!isset($blueprintCis[$ent->ciId])) {
                $blueprintCis[$ent->ciId] = $ent->ciName ?? ('#' . $ent->ciId);
            }
            if ($this->irmService->isPrivilegedServiceAnkerEntitlement($ent)) {
                $privilegedServiceAnkerEntitlementIds[] = $ent->id;
            }
        }
        asort($blueprintCis, SORT_NATURAL | SORT_FLAG_CASE);

        $isSystemAdmin = !Session::isReadOnlyRevisor() && $this->isCurrentActorSystemAdmin();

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

        $positionImpact = null;
        try {
            $actorUid = (int) Session::get('user_id', 0);
            if ($actorUid > 0) {
                $rawPerms = Session::get('permissions', []);
                $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
                $govCtx = new AccessGovernanceContextDto(
                    actorUserId:              $actorUid,
                    actorRoleSlug:            (string) Session::get('role_slug', 'requester'),
                    actorPermissions:         $perms,
                    actorIsRevisor:           Session::isReadOnlyRevisor(),
                    irmModuleEnabled:         $isIrmEnabled,
                    procurementModuleEnabled: $this->moduleService->isEnabled(SystemModule::APP_PROCUREMENT),
                    changeModuleEnabled:      $this->moduleService->isEnabled(SystemModule::CHANGE_MANAGEMENT),
                    cmdbModuleEnabled:        $this->moduleService->isEnabled(SystemModule::CMDB),
                    ticketingModuleEnabled:   $this->moduleService->isEnabled(SystemModule::TICKETING),
                    scimModuleEnabled:        $this->moduleService->isEnabled(SystemModule::SCIM),
                );
                $positionImpact = (new AccessGovernanceService(Database::getConnection()))
                    ->buildEntityImpact($govCtx, AccessGovernanceEntityType::POSITION, $positionId);
            }
        } catch (Throwable) {
            $positionImpact = null;
        }

        View::render('irm/positions_show', [
            'position'              => $position,
            'allPositions'          => $allPositions,
            'activePositions'       => $activePositions,
            'assignedUsers'         => $assignedUsers,
            'sollEntitlements'      => $sollEntitlements,
            'allEntitlements'       => $allEntitlements,
            'blueprintCis'                         => $blueprintCis,
            'blueprintHistory'                     => $blueprintHistory,
            'privilegedServiceAnkerEntitlementIds' => $privilegedServiceAnkerEntitlementIds,
            'isSystemAdmin'                        => $isSystemAdmin,
            'positionImpact'                       => $positionImpact,
            'allUsers'              => $allUsers,
            'activeUsers'           => $activeUsers,
            'supervisor'            => $supervisor,
            'canDeactivateAccounts' => $this->canCurrentActorDeactivateUsers(),
            'currentUserId'         => (int) Session::get('user_id', 0),
            'isIrmEnabled'          => $isIrmEnabled,
            'basePositionPath'      => $this->basePositionPath($isIrmEnabled),
            'listUrl'               => $this->listUrl($isIrmEnabled),
            'pageTitle'             => Translator::trans('irm.page_titles.positions_show', [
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

    public function moveUser(Request $request, ?string $id = null): void
    {
        $isIrmEnabled = $this->isIrmEnabled();
        $contextPositionId = $id !== null && (int) $id > 0 ? (int) $id : null;
        $redirectTarget = $contextPositionId !== null
            ? $this->detailUrl($contextPositionId, $isIrmEnabled)
            : $this->listUrl($isIrmEnabled);

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        $userId = (int) $request->input('user_id', 0);
        $oldPositionId = $contextPositionId ?? (int) $request->input('old_position_id', 0);
        $newPositionId = (int) $request->input('new_position_id', 0);
        $isPrimary = (bool) (int) $request->input('is_primary', 0);
        $effectiveDate = trim((string) $request->input('effective_date', ''));
        $comment = trim((string) $request->input('comment', ''));

        if ($userId <= 0 || $oldPositionId <= 0 || $newPositionId <= 0) {
            Session::flash('error', Translator::trans('irm.messages.mover_fields_required'));
            Response::redirect($redirectTarget);
            return;
        }

        $dto = new MoveUserPositionDto(
            userId:        $userId,
            oldPositionId: $oldPositionId,
            newPositionId: $newPositionId,
            isPrimary:     $isPrimary,
            effectiveDate: $effectiveDate,
            comment:       $comment,
        );

        try {
            $delta = $this->irmService->moveUserPosition(
                dto:                      $dto,
                actorUserId:              $actorUserId,
                ipAddress:                $request->ip(),
                userAgent:                $request->userAgent(),
                evaluateSollEntitlements: $isIrmEnabled,
            );

            if ($isIrmEnabled) {
                Session::flash('success', Translator::trans('irm.messages.position_user_moved_irm', [
                    'added'   => count($delta->addedEntitlementIds),
                    'revoked' => count($delta->revokedEntitlementIds),
                ]));
            } else {
                Session::flash('success', Translator::trans('irm.messages.position_user_moved'));
            }
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect($redirectTarget);
    }

    public function endAssignment(Request $request, string $id): void
    {
        $positionId = (int) $id;
        $isIrmEnabled = $this->isIrmEnabled();
        $redirectTarget = $this->detailUrl($positionId, $isIrmEnabled);

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        $userId = (int) $request->input('user_id', 0);
        $effectiveDate = trim((string) $request->input('effective_date', ''));
        $comment = trim((string) $request->input('comment', ''));

        if ($userId <= 0 || $positionId <= 0) {
            Session::flash('error', Translator::trans('irm.messages.end_position_user_required'));
            Response::redirect($redirectTarget);
            return;
        }

        $dto = new EndUserPositionDto(
            userId:        $userId,
            positionId:    $positionId,
            effectiveDate: $effectiveDate,
            comment:       $comment,
        );

        try {
            $delta = $this->irmService->endUserPositionAssignment(
                dto:                      $dto,
                actorUserId:              $actorUserId,
                ipAddress:                $request->ip(),
                userAgent:                $request->userAgent(),
                evaluateSollEntitlements: $isIrmEnabled,
            );

            if ($isIrmEnabled) {
                Session::flash('success', Translator::trans('irm.messages.position_user_ended_irm', [
                    'revoked' => count($delta->revokedEntitlementIds),
                ]));
            } else {
                Session::flash('success', Translator::trans('irm.messages.position_user_ended'));
            }
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect($redirectTarget);
    }

    public function processLeaver(Request $request, ?string $id = null): void
    {
        $isIrmEnabled = $this->isIrmEnabled();
        $contextPositionId = $id !== null && (int) $id > 0 ? (int) $id : null;
        $redirectTarget = $contextPositionId !== null
            ? $this->detailUrl($contextPositionId, $isIrmEnabled)
            : $this->listUrl($isIrmEnabled);

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        $userId = (int) $request->input('user_id', 0);
        $deactivateAccount = (bool) (int) $request->input('deactivate_account', 0);
        $effectiveDate = trim((string) $request->input('effective_date', ''));
        $comment = trim((string) $request->input('comment', ''));

        if ($userId <= 0) {
            Session::flash('error', Translator::trans('irm.messages.leaver_user_required'));
            Response::redirect($redirectTarget);
            return;
        }

        $dto = new ProcessUserDepartureDto(
            userId:            $userId,
            deactivateAccount: $deactivateAccount,
            effectiveDate:     $effectiveDate,
            comment:           $comment,
        );

        try {
            $delta = $this->irmService->processUserDeparture(
                dto:                      $dto,
                actorUserId:              $actorUserId,
                ipAddress:                $request->ip(),
                userAgent:                $request->userAgent(),
                evaluateSollEntitlements: $isIrmEnabled,
                actorIsSystemAdmin:       $this->isCurrentActorSystemAdmin(),
                actorCanManageUsers:      $this->canCurrentActorDeactivateUsers(),
            );

            // F-126: Hinweis / optionale Rücknahme aktiv persönlich zugewiesener CMDB-Geräte beim Austritt
            $unassignPersonalCis = (string) $request->input('unassign_personal_cis', '0') === '1';
            $personalCiSuffix = '';
            try {
                $assignService = new \App\Services\CiAssignmentService(\App\Core\Database::getConnection());
                $assignedDevices = $assignService->getActiveAssignedCisForUser($userId);
                if ($assignedDevices !== []) {
                    $canUnassignCis = !Session::isReadOnlyRevisor() && (
                        Session::hasPermission('cmdb.manage') || (string) Session::get('role_slug', '') === 'admin'
                    );
                    if ($unassignPersonalCis && $canUnassignCis) {
                        $returnedCount = $assignService->unassignAllForUser(
                            userId:      $userId,
                            returnNote:  $comment !== '' ? $comment : Translator::trans('cmdb.assignments.leaver_auto_note'),
                            actorUserId: $actorUserId,
                            ipAddress:   $request->ip(),
                            userAgent:   $request->userAgent(),
                        );
                        if ($returnedCount > 0) {
                            $personalCiSuffix = ' ' . Translator::trans('cmdb.assignments.messages.leaver_unassigned_suffix', [
                                'count' => $returnedCount,
                            ]);
                        }
                    } else {
                        $ciNumbers = array_map(static fn(array $r): string => $r['ci']->ciNumber, $assignedDevices);
                        $personalCiSuffix = ' ' . Translator::trans('cmdb.assignments.messages.leaver_open_devices_suffix', [
                            'count' => count($assignedDevices),
                            'list'  => implode(', ', array_slice($ciNumbers, 0, 5)),
                        ]);
                    }
                }
            } catch (Throwable) {
                // Tolerant falls CMDB/Tabellen nicht aktiv
            }

            if ($isIrmEnabled) {
                $msgKey = $deactivateAccount
                    ? 'irm.messages.position_user_leaver_irm_deactivated'
                    : 'irm.messages.position_user_leaver_irm_kept_active';
                Session::flash('success', Translator::trans($msgKey, [
                    'revoked' => count($delta->revokedEntitlementIds),
                ]) . $personalCiSuffix);
            } else {
                $msgKey = $deactivateAccount
                    ? 'irm.messages.position_user_leaver_deactivated'
                    : 'irm.messages.position_user_leaver_kept_active';
                Session::flash('success', Translator::trans($msgKey) . $personalCiSuffix);
            }
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
            return;
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect($redirectTarget);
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
                positionId:         $positionId,
                entitlementIds:     $entitlementIds,
                actorUserId:        $actorUserId,
                ipAddress:          $request->ip(),
                userAgent:          $request->userAgent(),
                comment:            $comment,
                actorIsSystemAdmin: !Session::isReadOnlyRevisor() && $this->isCurrentActorSystemAdmin(),
            );
            Session::flash('success', Translator::trans('irm.messages.position_blueprint_updated'));
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
            return;
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/positions/' . $positionId);
    }

    private function isCurrentActorSystemAdmin(): bool
    {
        $sessionUser = Session::get('user');
        if ($sessionUser instanceof User) {
            return $sessionUser->isSystemAdmin();
        }

        return strtolower(trim((string) Session::get('role_slug', ''))) === 'admin';
    }

    private function canCurrentActorDeactivateUsers(): bool
    {
        return $this->isCurrentActorSystemAdmin() || Session::hasPermission('user.manage');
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
