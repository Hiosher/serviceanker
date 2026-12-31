<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\Macro\CreateTicketMacroDto;
use App\DTOs\Macro\MacroActionDefinitionDto;
use App\DTOs\Macro\UpdateTicketMacroDto;
use App\DTOs\PaginationDto;
use App\Enums\Impact;
use App\Enums\MacroActionType;
use App\Enums\TicketStatus;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use App\Services\CannedResponseService;
use App\Services\MacroExecutionService;
use App\Services\TicketFollowUpService;
use Throwable;

/**
 * Administrations-Controller für 1-Klick-Aktions-Makros und deren Aktionsketten (F-032).
 */
final readonly class MacroAdminController
{
    public function __construct(
        private MacroExecutionService $macroExecutionService,
        private CannedResponseService $cannedResponseService,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?UserRepository $userRepository = null,
        private ?\App\Services\ServiceCenterScopeService $scopeService = null,
        private ?TicketFollowUpService $followUpService = null,
    ) {}

    public function index(Request $request): void
    {
        try {
            $this->macroExecutionService->assertModuleEnabled();
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        }

        $scFilterRaw = $request->input('service_center_id');
        $serviceCenterId = ($scFilterRaw !== null && is_numeric($scFilterRaw) && (int) $scFilterRaw > 0)
            ? (int) $scFilterRaw
            : null;

        $allServiceCenters = $this->serviceCenterRepository !== null
            ? $this->serviceCenterRepository->findAllActive()
            : [];
        $assignableStaff = $this->userRepository !== null
            ? $this->userRepository->findAssignableStaff()
            : [];

        $currentUserId = (int) Session::get('user_id', 0);
        $currentRoleSlug = (string) Session::get('role_slug', 'requester');
        $isSystemAdmin = ($currentRoleSlug === 'admin');
        $isRevisor = Session::isReadOnlyRevisor();
        $hasGlobalCenterView = $isSystemAdmin || $isRevisor || Session::hasPermission('service_center.view_all');

        // SA-AUD-M08: Vertrauliche Service-Center ohne Mitgliedschaft/view_all aus Listen & Vorlagen ausblenden
        $memberCenterIds = [];
        if (!$hasGlobalCenterView && $currentUserId > 0 && $this->serviceCenterRepository !== null) {
            foreach ($this->serviceCenterRepository->findCentersForUser($currentUserId) as $mc) {
                $memberCenterIds[$mc->id] = true;
            }
        }
        $isCenterVisible = static fn(\App\Models\ServiceCenter $sc): bool => !$sc->isConfidential
            || $hasGlobalCenterView
            || isset($memberCenterIds[$sc->id]);
        $serviceCenters = array_values(array_filter($allServiceCenters, $isCenterVisible));
        $visibleCenterIds = [];
        foreach ($serviceCenters as $sc) {
            $visibleCenterIds[$sc->id] = true;
        }
        if ($serviceCenterId !== null && !$hasGlobalCenterView && !isset($visibleCenterIds[$serviceCenterId])) {
            $serviceCenterId = null;
        }

        $manageableCenterIds = null;
        if (!$isSystemAdmin && $currentUserId > 0) {
            if ($this->scopeService !== null) {
                $manageableCenterIds = $this->scopeService->resolveLeadCenterIds($currentUserId, $currentRoleSlug, $isRevisor) ?? [];
            } elseif ($this->serviceCenterRepository !== null) {
                $manageableCenterIds = [];
                foreach ($serviceCenters as $sc) {
                    if ($this->serviceCenterRepository->isUserLeadOfCenter($sc->id, $currentUserId)) {
                        $manageableCenterIds[] = $sc->id;
                    }
                }
            }
        }

        $editMacro = null;
        $editIdRaw = $request->input('edit');
        if ($editIdRaw !== null && is_numeric($editIdRaw) && (int) $editIdRaw > 0) {
            $candidate = $this->macroExecutionService->findById((int) $editIdRaw);
            if ($candidate !== null && ($isSystemAdmin || ($candidate->serviceCenterId !== null && in_array($candidate->serviceCenterId, $manageableCenterIds ?? [], true)))) {
                $editMacro = $candidate;
            }
        }

        $followUpConfig = $this->followUpService !== null
            ? $this->followUpService->getConfiguration()
            : TicketFollowUpService::createDefaultConfig();

        $allMacros = array_values(array_filter(
            $this->macroExecutionService->listAll($serviceCenterId, false),
            static fn($m): bool => $hasGlobalCenterView
                || $m->serviceCenterId === null
                || isset($visibleCenterIds[$m->serviceCenterId])
        ));
        $visibleCannedResponses = array_values(array_filter(
            $this->cannedResponseService->listAll(null, null, null, true),
            static fn($cr): bool => $hasGlobalCenterView
                || $cr->serviceCenterId === null
                || isset($visibleCenterIds[$cr->serviceCenterId])
        ));
        $pagedMacros = PaginationDto::paginateArray(
            allItems:        $allMacros,
            request:         $request,
            basePath:        '/admin/macros',
            queryParams:     ['service_center_id' => $serviceCenterId !== null ? (string) $serviceCenterId : ''],
            autoModeEnabled: true,
            viewportKey:     'admin_macros',
        );

        View::render('admin/macros/index', [
            'pageTitle'           => Translator::trans('admin_templates.page_titles.macros_index'),
            'macros'              => $pagedMacros['items'],
            'pagination'          => $pagedMacros['pagination'],
            'cannedResponses'     => $visibleCannedResponses,
            'serviceCenters'      => $serviceCenters,
            'assignableStaff'     => $assignableStaff,
            'actionTypes'         => MacroActionType::cases(),
            'statuses'            => TicketStatus::cases(),
            'impacts'             => Impact::cases(),
            'urgencies'           => Urgency::cases(),
            'placeholders'        => $this->cannedResponseService->getSupportedPlaceholders(),
            'editMacro'           => $editMacro,
            'selectedCenterId'    => $serviceCenterId,
            'isSystemAdmin'       => $isSystemAdmin,
            'manageableCenterIds' => $manageableCenterIds,
            'canManage'           => !Session::isReadOnlyRevisor() && (Session::hasPermission('macro.manage') || $isSystemAdmin),
            'followUpConfig'      => $followUpConfig,
        ]);
    }

    public function store(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        $actorRole   = $this->resolveActorRole();

        $scRaw = $request->input('service_center_id');
        $serviceCenterId = ($scRaw !== null && is_numeric($scRaw) && (int) $scRaw > 0)
            ? (int) $scRaw
            : null;

        try {
            $actions = $this->parseActionDefinitionsFromRequest($request);
            $dto = new CreateTicketMacroDto(
                serviceCenterId: $serviceCenterId,
                name:            (string) $request->input('name', ''),
                description:     $request->input('description') !== null ? (string) $request->input('description') : null,
                actions:         $actions,
                actorUserId:     $actorUserId,
                actorRole:       $actorRole,
                isActive:        (bool) $request->input('is_active', true),
                ipAddress:       $request->ip(),
                userAgent:       $request->userAgent(),
            );

            $macro = $this->macroExecutionService->createMacro($dto);
            Session::flash('success', Translator::trans('admin_templates.macros.messages.created', [
                'name'  => $macro->name,
                'count' => count($macro->actions),
            ]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.macros.messages.create_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/macros');
    }

    public function update(Request $request, string $id): void
    {
        $macroId     = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $actorRole   = $this->resolveActorRole();

        $scRaw = $request->input('service_center_id');
        $serviceCenterId = ($scRaw !== null && is_numeric($scRaw) && (int) $scRaw > 0)
            ? (int) $scRaw
            : null;

        try {
            $actions = $this->parseActionDefinitionsFromRequest($request);
            $dto = new UpdateTicketMacroDto(
                id:              $macroId,
                serviceCenterId: $serviceCenterId,
                name:            (string) $request->input('name', ''),
                description:     $request->input('description') !== null ? (string) $request->input('description') : null,
                actions:         $actions,
                actorUserId:     $actorUserId,
                actorRole:       $actorRole,
                isActive:        (bool) $request->input('is_active', true),
                ipAddress:       $request->ip(),
                userAgent:       $request->userAgent(),
            );

            $macro = $this->macroExecutionService->updateMacro($dto);
            Session::flash('success', Translator::trans('admin_templates.macros.messages.updated', ['name' => $macro->name]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/macros?edit=' . $macroId);
            return;
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.macros.messages.update_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/macros');
    }

    public function toggle(Request $request, string $id): void
    {
        $macroId     = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $actorRole   = $this->resolveActorRole();

        try {
            $existing = $this->macroExecutionService->requireById($macroId);
            $newState = $request->input('is_active') !== null
                ? (bool) $request->input('is_active')
                : !$existing->isActive;

            $updated = $this->macroExecutionService->toggleMacro(
                id:          $macroId,
                isActive:    $newState,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
                actorRole:   $actorRole,
            );

            Session::flash('success', Translator::trans(
                $updated->isActive
                    ? 'admin_templates.macros.messages.activated'
                    : 'admin_templates.macros.messages.deactivated',
                ['name' => $updated->name]
            ));
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/macros');
    }

    public function delete(Request $request, string $id): void
    {
        $macroId     = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $actorRole   = $this->resolveActorRole();

        try {
            $this->macroExecutionService->deleteMacro(
                id:          $macroId,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
                actorRole:   $actorRole,
            );
            Session::flash('success', Translator::trans('admin_templates.macros.messages.deleted'));
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/macros');
    }

    /**
     * Parst die vom Formular gesendeten Aktionsschritte (JSON oder Array-Felder).
     *
     * @return list<MacroActionDefinitionDto>
     */
    private function parseActionDefinitionsFromRequest(Request $request): array
    {
        $actionsJson = $request->input('actions_json');
        if (is_string($actionsJson) && trim($actionsJson) !== '') {
            $decoded = json_decode($actionsJson, true);
            if (is_array($decoded)) {
                $list = [];
                foreach ($decoded as $idx => $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $type = MacroActionType::tryFrom((string) ($item['action_type'] ?? $item['type'] ?? ''));
                    if ($type === null) {
                        continue;
                    }
                    $val = is_array($item['action_value'] ?? null) ? $item['action_value'] : $item;
                    unset($val['action_type'], $val['type'], $val['sort_order']);
                    $list[] = new MacroActionDefinitionDto(
                        actionType:  $type,
                        actionValue: $val,
                        sortOrder:   isset($item['sort_order']) ? (int) $item['sort_order'] : (int) $idx,
                    );
                }
                if ($list !== []) {
                    return $list;
                }
            }
        }

        $rawActions = $request->input('actions', []);
        if (!is_array($rawActions)) {
            return [];
        }

        $definitions = [];
        foreach (array_values($rawActions) as $idx => $row) {
            if (!is_array($row)) {
                continue;
            }
            $type = MacroActionType::tryFrom((string) ($row['action_type'] ?? $row['type'] ?? ''));
            if ($type === null) {
                continue;
            }

            $value = is_array($row['action_value'] ?? null) ? $row['action_value'] : $row;
            unset($value['action_type'], $value['type'], $value['sort_order']);

            if (isset($value['is_internal'])) {
                $value['is_internal'] = (bool) $value['is_internal'];
            }
            if (isset($value['canned_response_id']) && $value['canned_response_id'] !== '') {
                $value['canned_response_id'] = (int) $value['canned_response_id'];
            }
            if (isset($value['service_center_id']) && $value['service_center_id'] !== '') {
                $value['service_center_id'] = (int) $value['service_center_id'];
            }
            if (isset($value['offset_amount']) && $value['offset_amount'] !== '') {
                $value['offset_amount'] = (int) $value['offset_amount'];
            }
            if (array_key_exists('auto_resume_on_due', $value)) {
                $value['auto_resume_on_due'] = !empty($value['auto_resume_on_due']);
            }
            if (array_key_exists('cancel_on_reply', $value)) {
                $value['cancel_on_reply'] = !empty($value['cancel_on_reply']);
            }

            $definitions[] = new MacroActionDefinitionDto(
                actionType:  $type,
                actionValue: $value,
                sortOrder:   isset($row['sort_order']) ? (int) $row['sort_order'] : $idx,
            );
        }

        return $definitions;
    }

    private function resolveActorRole(): UserRole
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $baseSlug = (string) Session::get('base_role', $roleSlug);
        if ($baseSlug === 'admin' && $roleSlug !== 'admin') {
            return UserRole::TEAMLEAD;
        }
        return UserRole::tryFrom($baseSlug) ?? UserRole::REQUESTER;
    }
}

