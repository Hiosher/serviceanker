<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\Macro\ExecuteMacroDto;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\InvalidStateTransitionException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\CannedResponseService;
use App\Services\MacroExecutionService;
use Throwable;

/**
 * REST-/Fetch-API-Controller für Textbausteine (Typeahead/Slash-Commands) und
 * atomare 1-Klick-Makro-Ausführung (F-032).
 */
final readonly class MacroApiController
{
    public function __construct(
        private CannedResponseService $cannedResponseService,
        private MacroExecutionService $macroExecutionService,
        private TicketRepository $ticketRepository,
        private UserRepository $userRepository,
    ) {}

    /**
     * GET /api/canned-responses?service_center_id=...&ticket_id=...&q=...
     */
    public function listCannedResponses(Request $request): void
    {
        if (!$this->cannedResponseService->isModuleEnabled()) {
            Response::jsonError(
                Translator::trans('admin_templates.api.macros.module_disabled'),
                503
            );
        }

        $userId = (int) Session::get('user_id', 0);
        $role   = $this->resolveActorRole();
        if (!$role->isStaff() && $role !== UserRole::REVISOR) {
            Response::jsonError(Translator::trans('admin_templates.api.macros.forbidden_canned'), 403);
        }

        $scRaw = $request->query('service_center_id') ?? $request->input('service_center_id');
        $serviceCenterId = ($scRaw !== null && is_numeric($scRaw) && (int) $scRaw > 0)
            ? (int) $scRaw
            : null;

        $ticketIdRaw = $request->query('ticket_id') ?? $request->input('ticket_id');
        $ticketId = ($ticketIdRaw !== null && is_numeric($ticketIdRaw) && (int) $ticketIdRaw > 0)
            ? (int) $ticketIdRaw
            : null;

        $searchQuery = trim((string) ($request->query('q') ?? $request->input('q', '')));

        $ticket = null;
        if ($ticketId !== null) {
            $ticket = $this->ticketRepository->findById($ticketId);
            if ($ticket === null) {
                Response::jsonError(Translator::trans('admin_templates.api.macros.ticket_not_found'), 404);
                return;
            }
            if ($serviceCenterId === null) {
                $serviceCenterId = $ticket->serviceCenterId;
            }
        }

        try {
            $this->cannedResponseService->assertUserCanAccessServiceCenterScope(
                $userId,
                $role,
                $ticket?->serviceCenterId ?? $serviceCenterId,
                $ticket?->requesterId,
            );
            if ($ticket !== null && $serviceCenterId !== null && $serviceCenterId !== $ticket->serviceCenterId) {
                $this->cannedResponseService->assertUserCanAccessServiceCenterScope($userId, $role, $serviceCenterId);
            }
        } catch (AuthorizationException $e) {
            Response::jsonError($e->getMessage(), 403);
            return;
        }

        $agent = $userId > 0 ? $this->userRepository->findById($userId) : null;
        $allowedScIds = $serviceCenterId === null ? $this->resolveAllowedServiceCenterIdsForSession($userId) : null;

        $items = $this->cannedResponseService->listActiveForServiceCenter(
            serviceCenterId:         $serviceCenterId,
            searchQuery:             $searchQuery !== '' ? $searchQuery : null,
            allowedServiceCenterIds: $allowedScIds,
        );

        $payload = [];
        foreach ($items as $item) {
            $interpolated = $ticket !== null
                ? $this->cannedResponseService->interpolate($item->content, $ticket, $agent)
                : $this->cannedResponseService->interpolate($item->content, null, $agent);
            $payload[] = $item->toArray($interpolated);
        }

        Response::json([
            'success' => true,
            'status'  => 'ok',
            'data'    => $payload,
            'error'   => null,
        ]);
    }

    /**
     * GET /api/macros?service_center_id=...
     */
    public function listMacros(Request $request): void
    {
        if (!$this->macroExecutionService->isModuleEnabled()) {
            Response::jsonError(
                Translator::trans('admin_templates.api.macros.module_disabled'),
                503
            );
        }

        $userId = (int) Session::get('user_id', 0);
        $role = $this->resolveActorRole();
        if (!$role->isStaff() && $role !== UserRole::REVISOR) {
            Response::jsonError(Translator::trans('admin_templates.api.macros.forbidden_macros'), 403);
        }

        $scRaw = $request->query('service_center_id') ?? $request->input('service_center_id');
        $serviceCenterId = ($scRaw !== null && is_numeric($scRaw) && (int) $scRaw > 0)
            ? (int) $scRaw
            : null;

        try {
            $this->cannedResponseService->assertUserCanAccessServiceCenterScope($userId, $role, $serviceCenterId);
        } catch (AuthorizationException $e) {
            Response::jsonError($e->getMessage(), 403);
            return;
        }

        $allowedScIds = $serviceCenterId === null ? $this->resolveAllowedServiceCenterIdsForSession($userId) : null;
        $macros = $this->macroExecutionService->listActiveForServiceCenter($serviceCenterId, $allowedScIds);

        Response::json([
            'success' => true,
            'status'  => 'ok',
            'data'    => array_map(static fn($m): array => $m->toArray(), $macros),
            'error'   => null,
        ]);
    }

    /**
     * Löst die erlaubten Service-Center-IDs für den aktuellen Session-Benutzer auf,
     * wenn `/api/canned-responses` oder `/api/macros` ohne `service_center_id` aufgerufen wird (SA-H16).
     *
     * @return list<int>|null `null` = alle Center sichtbar (System-Admin / Revisor / service_center.view_all)
     */
    private function resolveAllowedServiceCenterIdsForSession(int $userId): ?array
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if (
            $roleSlug === 'admin'
            || Session::isReadOnlyRevisor()
            || Session::hasPermission('service_center.view_all')
        ) {
            return null;
        }

        if ($userId <= 0) {
            return [];
        }

        try {
            $scopeService = \App\Core\Container::getInstance()->get(\App\Services\ServiceCenterScopeService::class);
            if ($scopeService instanceof \App\Services\ServiceCenterScopeService) {
                return $scopeService->resolveAccessibleCenterIds(
                    userId:            $userId,
                    roleSlug:          $roleSlug,
                    permissions:       array_values(array_map('strval', (array) Session::get('permissions', []))),
                    isReadOnlyRevisor: Session::isReadOnlyRevisor(),
                );
            }
        } catch (Throwable) {
            // Fail-Closed: nur globale Einträge ohne Center-Zuordnung zeigen
        }

        return [];
    }

    /**
     * POST /api/tickets/{id}/apply-macro  (sowie Form-Fallback POST /tickets/{id}/apply-macro)
     */
    public function applyMacro(Request $request, string $id): void
    {
        $ticketId  = (int) $id;
        $wantsJson = $request->wantsJson() || str_starts_with($request->uri(), '/api/');

        if (!$this->macroExecutionService->isModuleEnabled()) {
            if ($wantsJson) {
                Response::jsonError(
                    Translator::trans('admin_templates.api.macros.module_disabled'),
                    503
                );
            }
            Response::abort($request, 403, Translator::trans('admin_templates.api.macros.module_disabled_short'));
        }

        $actorUserId = (int) Session::get('user_id', 0);
        $actorRole   = $this->resolveActorRole();
        $macroId     = (int) $request->input('macro_id', 0);

        $versionRaw = $request->input('expected_version') ?? $request->input('version');
        $expectedVersion = ($versionRaw !== null && is_numeric($versionRaw) && (int) $versionRaw > 0)
            ? (int) $versionRaw
            : null;

        $actorPermissions = array_values(array_map('strval', (array) Session::get('permissions', [])));

        $dto = new ExecuteMacroDto(
            ticketId:         $ticketId,
            macroId:          $macroId,
            actorUserId:      $actorUserId,
            actorRole:        $actorRole,
            expectedVersion:  $expectedVersion,
            ipAddress:        $request->ip(),
            userAgent:        $request->userAgent(),
            actorPermissions: $actorPermissions,
        );

        try {
            $macro = $this->macroExecutionService->requireById($macroId);
            $updatedTicket = $this->macroExecutionService->executeMacro($dto);

            if ($wantsJson) {
                Response::json([
                    'success' => true,
                    'status'  => 'ok',
                    'message' => Translator::trans('admin_templates.api.macros.applied_json', [
                        'name'          => $macro->name,
                        'ticket_number' => $updatedTicket->ticketNumber,
                    ]),
                    'data'    => [
                        'ticket_id'           => $updatedTicket->id,
                        'ticket_number'       => $updatedTicket->ticketNumber,
                        'status'              => $updatedTicket->status->value,
                        'status_label'        => $updatedTicket->status->label(),
                        'priority'            => $updatedTicket->priority->value,
                        'priority_label'      => $updatedTicket->priority->label(),
                        'assigned_agent_id'   => $updatedTicket->assignedAgentId,
                        'assigned_agent_name' => $updatedTicket->assignedAgentName,
                        'service_center_id'   => $updatedTicket->serviceCenterId,
                        'service_center_name' => $updatedTicket->serviceCenterName,
                        'version'             => $updatedTicket->version,
                        'macro_id'            => $macro->id,
                        'macro_name'          => $macro->name,
                    ],
                    'error'   => null,
                ]);
            }

            Session::flash(
                'success',
                Translator::trans('admin_templates.api.macros.applied_flash', [
                    'name'    => $macro->name,
                    'status'  => $updatedTicket->status->label(),
                    'version' => $updatedTicket->version,
                ])
            );
            Response::redirect('/tickets/' . $ticketId);
        } catch (InvalidStateTransitionException|ValidationException $e) {
            if ($wantsJson) {
                Response::jsonError($e->getMessage(), 422);
            }
            Session::flash('error', $e->getMessage());
            Response::redirect('/tickets/' . $ticketId);
        } catch (ConflictException $e) {
            if ($wantsJson) {
                Response::jsonError($e->getMessage(), 409);
            }
            Session::flash('error', $e->getMessage());
            Response::redirect('/tickets/' . $ticketId);
        } catch (AuthorizationException $e) {
            if ($wantsJson) {
                Response::jsonError($e->getMessage(), 403);
            }
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            if ($wantsJson) {
                Response::jsonError($e->getMessage(), 404);
            }
            Response::abort($request, 404, $e->getMessage());
        } catch (Throwable $e) {
            if ($wantsJson) {
                Response::jsonError(Translator::trans('admin_templates.api.macros.internal_error', ['message' => $e->getMessage()]), 500);
            }
            Session::flash('error', Translator::trans('admin_templates.api.macros.error', ['message' => $e->getMessage()]));
            Response::redirect('/tickets/' . $ticketId);
        }
    }

    private function resolveActorRole(): UserRole
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if ($roleSlug === 'admin') {
            return UserRole::ADMIN;
        }
        $baseSlug = (string) Session::get('base_role', $roleSlug);
        if ($baseSlug === 'admin') {
            return UserRole::TEAMLEAD;
        }
        return UserRole::tryFrom($baseSlug) ?? UserRole::REQUESTER;
    }
}

