<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\Macro\CreateCannedResponseDto;
use App\DTOs\Macro\UpdateCannedResponseDto;
use App\DTOs\PaginationDto;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\ServiceCenterRepository;
use App\Services\CannedResponseService;
use Throwable;

/**
 * Administrations-Controller für Textbausteine (Canned Responses, F-032).
 */
final readonly class CannedResponseAdminController
{
    public function __construct(
        private CannedResponseService $cannedResponseService,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?\App\Services\ServiceCenterScopeService $scopeService = null,
    ) {}

    public function index(Request $request): void
    {
        try {
            $this->cannedResponseService->assertModuleEnabled();
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        }

        $scFilterRaw = $request->input('service_center_id');
        $serviceCenterId = ($scFilterRaw !== null && is_numeric($scFilterRaw) && (int) $scFilterRaw > 0)
            ? (int) $scFilterRaw
            : null;
        $categoryFilter = $request->input('category') !== null && trim((string) $request->input('category')) !== ''
            ? trim((string) $request->input('category'))
            : null;
        $searchQuery = $request->input('q') !== null && trim((string) $request->input('q')) !== ''
            ? trim((string) $request->input('q'))
            : null;

        $allServiceCenters = $this->serviceCenterRepository !== null
            ? $this->serviceCenterRepository->findAllActive()
            : [];

        $currentUserId = (int) Session::get('user_id', 0);
        $currentRoleSlug = (string) Session::get('role_slug', 'requester');
        $isSystemAdmin = ($currentRoleSlug === 'admin');
        $isRevisor = Session::isReadOnlyRevisor();
        $hasGlobalCenterView = $isSystemAdmin || $isRevisor || Session::hasPermission('service_center.view_all');

        // SA-AUD-M08: Vertrauliche Service-Center & deren Textbausteine ohne Mitgliedschaft/view_all ausblenden
        $memberCenterIds = [];
        if (!$hasGlobalCenterView && $currentUserId > 0 && $this->serviceCenterRepository !== null) {
            foreach ($this->serviceCenterRepository->findCentersForUser($currentUserId) as $mc) {
                $memberCenterIds[$mc->id] = true;
            }
        }
        $serviceCenters = array_values(array_filter(
            $allServiceCenters,
            static fn(\App\Models\ServiceCenter $sc): bool => !$sc->isConfidential
                || $hasGlobalCenterView
                || isset($memberCenterIds[$sc->id])
        ));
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

        $editItem = null;
        $editIdRaw = $request->input('edit');
        if ($editIdRaw !== null && is_numeric($editIdRaw) && (int) $editIdRaw > 0) {
            $candidate = $this->cannedResponseService->findById((int) $editIdRaw);
            if ($candidate !== null && ($isSystemAdmin || ($candidate->serviceCenterId !== null && in_array($candidate->serviceCenterId, $manageableCenterIds ?? [], true)))) {
                $editItem = $candidate;
            }
        }

        $allCannedResponses = array_values(array_filter(
            $this->cannedResponseService->listAll(
                serviceCenterId: $serviceCenterId,
                category:        $categoryFilter,
                searchQuery:     $searchQuery,
                onlyActive:      false,
            ),
            static fn($cr): bool => $hasGlobalCenterView
                || $cr->serviceCenterId === null
                || isset($visibleCenterIds[$cr->serviceCenterId])
        ));
        $pagedCannedResponses = PaginationDto::paginateArray(
            allItems:        $allCannedResponses,
            request:         $request,
            basePath:        '/admin/canned-responses',
            queryParams:     [
                'service_center_id' => $serviceCenterId !== null ? (string) $serviceCenterId : '',
                'category'          => $categoryFilter ?? '',
                'q'                 => $searchQuery ?? '',
            ],
            autoModeEnabled: true,
            viewportKey:     'admin_canned_responses',
        );

        View::render('admin/canned_responses/index', [
            'pageTitle'           => Translator::trans('admin_templates.page_titles.canned_responses_index'),
            'cannedResponses'     => $pagedCannedResponses['items'],
            'pagination'          => $pagedCannedResponses['pagination'],
            'categories'          => $this->cannedResponseService->listCategories(),
            'serviceCenters'      => $serviceCenters,
            'placeholders'        => $this->cannedResponseService->getSupportedPlaceholders(),
            'editItem'            => $editItem,
            'selectedCenterId'    => $serviceCenterId,
            'selectedCategory'    => $categoryFilter,
            'searchQuery'         => $searchQuery,
            'isSystemAdmin'       => $isSystemAdmin,
            'manageableCenterIds' => $manageableCenterIds,
            'canManage'           => !Session::isReadOnlyRevisor() && (Session::hasPermission('canned_response.manage') || $isSystemAdmin),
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

        $dto = new CreateCannedResponseDto(
            serviceCenterId: $serviceCenterId,
            category:        (string) $request->input('category', Translator::trans('admin_templates.common.default_category')),
            title:           (string) $request->input('title', ''),
            shortcut:        $request->input('shortcut') !== null && trim((string) $request->input('shortcut')) !== ''
                ? trim((string) $request->input('shortcut'))
                : null,
            content:         (string) $request->input('content', ''),
            actorUserId:     $actorUserId,
            actorRole:       $actorRole,
            isActive:        (bool) $request->input('is_active', true),
            ipAddress:       $request->ip(),
            userAgent:       $request->userAgent(),
        );

        try {
            $item = $this->cannedResponseService->createCannedResponse($dto);
            Session::flash('success', Translator::trans('admin_templates.canned_responses.messages.created', ['title' => $item->title]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.canned_responses.messages.create_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/canned-responses');
    }

    public function update(Request $request, string $id): void
    {
        $itemId      = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $actorRole   = $this->resolveActorRole();

        $scRaw = $request->input('service_center_id');
        $serviceCenterId = ($scRaw !== null && is_numeric($scRaw) && (int) $scRaw > 0)
            ? (int) $scRaw
            : null;

        $dto = new UpdateCannedResponseDto(
            id:              $itemId,
            serviceCenterId: $serviceCenterId,
            category:        (string) $request->input('category', Translator::trans('admin_templates.common.default_category')),
            title:           (string) $request->input('title', ''),
            shortcut:        $request->input('shortcut') !== null && trim((string) $request->input('shortcut')) !== ''
                ? trim((string) $request->input('shortcut'))
                : null,
            content:         (string) $request->input('content', ''),
            actorUserId:     $actorUserId,
            actorRole:       $actorRole,
            isActive:        (bool) $request->input('is_active', true),
            ipAddress:       $request->ip(),
            userAgent:       $request->userAgent(),
        );

        try {
            $item = $this->cannedResponseService->updateCannedResponse($dto);
            Session::flash('success', Translator::trans('admin_templates.canned_responses.messages.updated', ['title' => $item->title]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/canned-responses?edit=' . $itemId);
            return;
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.canned_responses.messages.update_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/canned-responses');
    }

    public function toggle(Request $request, string $id): void
    {
        $itemId      = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $actorRole   = $this->resolveActorRole();

        try {
            $existing = $this->cannedResponseService->requireById($itemId);
            $newState = $request->input('is_active') !== null
                ? (bool) $request->input('is_active')
                : !$existing->isActive;

            $updated = $this->cannedResponseService->toggleCannedResponse(
                id:          $itemId,
                isActive:    $newState,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
                actorRole:   $actorRole,
            );

            Session::flash('success', Translator::trans(
                $updated->isActive
                    ? 'admin_templates.canned_responses.messages.activated'
                    : 'admin_templates.canned_responses.messages.deactivated',
                ['title' => $updated->title]
            ));
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/canned-responses');
    }

    public function delete(Request $request, string $id): void
    {
        $itemId      = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $actorRole   = $this->resolveActorRole();

        try {
            $this->cannedResponseService->deleteCannedResponse(
                id:          $itemId,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
                actorRole:   $actorRole,
            );
            Session::flash('success', Translator::trans('admin_templates.canned_responses.messages.deleted'));
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (NotFoundException $e) {
            Response::abort($request, 404, $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/canned-responses');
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

