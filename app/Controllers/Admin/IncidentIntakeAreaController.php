<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\SaveIncidentIntakeAreaDto;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\IncidentIntakeArea;
use App\Repositories\CmdbTypeTemplateRepository;
use App\Services\IncidentIntakeAreaService;
use App\Services\ServiceCenterService;
use Throwable;

/**
 * Admin-Controller für schlanke Störungs-Einstiegsbereiche (Stufe 1, `/admin/incident-intake-areas`, F-127).
 *
 * Ausschließlich für Administratoren (`system.settings`, Read-Only für Revisor).
 */
final readonly class IncidentIntakeAreaController
{
    public function __construct(
        private IncidentIntakeAreaService $areaService,
        private ServiceCenterService $serviceCenterService,
        private ?CmdbTypeTemplateRepository $cmdbTypeTemplateRepository = null,
    ) {}

    public function index(Request $request): void
    {
        $areas = $this->areaService->listAll();
        $activeCount = count(array_filter($areas, static fn(IncidentIntakeArea $a): bool => $a->isActive));
        $firstLevelCenters = $this->serviceCenterService->listActiveFirstLevelCenters();
        if ($firstLevelCenters === []) {
            $firstLevelCenters = $this->serviceCenterService->listActiveCenters();
        }
        $ciTypes = $this->cmdbTypeTemplateRepository?->getAvailableTypes() ?? \App\Enums\CiType::cases();
        $canManage = !Session::isReadOnlyRevisor() && Session::hasPermission('system.settings');

        $areasPayload = [];
        foreach ($areas as $a) {
            $areasPayload[(string) $a->id] = [
                'id'                     => $a->id,
                'slug'                   => $a->slug,
                'name'                   => $a->name,
                'description'            => $a->description ?? '',
                'icon'                   => $a->icon,
                'ciTypes'                => $a->ciTypes,
                'defaultServiceCenterId' => $a->defaultServiceCenterId,
                'sortOrder'              => $a->sortOrder,
                'isActive'               => $a->isActive,
            ];
        }

        View::render('admin/incident_intake_areas/index', [
            'pageTitle'         => Translator::trans('admin.intake_areas.page_title'),
            'areas'             => $areas,
            'activeCount'       => $activeCount,
            'maxActiveAreas'    => IncidentIntakeAreaService::MAX_ACTIVE_AREAS,
            'firstLevelCenters' => $firstLevelCenters,
            'ciTypes'           => $ciTypes,
            'allowedIcons'      => IncidentIntakeArea::ALLOWED_ICONS,
            'canManage'         => $canManage,
            'areasPayload'      => $areasPayload,
        ]);
    }

    public function store(Request $request): void
    {
        if (Session::isReadOnlyRevisor() || !Session::hasPermission('system.settings')) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }

        try {
            $saved = $this->areaService->saveArea($this->parseDto($request, null));
            Session::flash('success', Translator::trans('admin.intake_areas.flash.created', ['name' => $saved->name]));
        } catch (ValidationException|ConflictException|NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin.intake_areas.flash.save_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/incident-intake-areas');
    }

    public function update(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor() || !Session::hasPermission('system.settings')) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }

        try {
            $saved = $this->areaService->saveArea($this->parseDto($request, (int) $id));
            Session::flash('success', Translator::trans('admin.intake_areas.flash.updated', ['name' => $saved->name]));
        } catch (ValidationException|ConflictException|NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin.intake_areas.flash.save_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/incident-intake-areas');
    }

    public function toggle(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor() || !Session::hasPermission('system.settings')) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }

        try {
            $updated = $this->areaService->toggleActive(
                id:          (int) $id,
                actorUserId: (int) Session::get('user_id', 0),
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans(
                $updated->isActive ? 'admin.intake_areas.flash.activated' : 'admin.intake_areas.flash.deactivated',
                ['name' => $updated->name],
            ));
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/incident-intake-areas');
    }

    public function delete(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor() || !Session::hasPermission('system.settings')) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }

        try {
            $this->areaService->deleteArea(
                id:          (int) $id,
                actorUserId: (int) Session::get('user_id', 0),
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('admin.intake_areas.flash.deleted'));
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/incident-intake-areas');
    }

    private function parseDto(Request $request, ?int $id): SaveIncidentIntakeAreaDto
    {
        $rawTypes = $request->input('ci_types', []);
        $ciTypes = [];
        if (is_array($rawTypes)) {
            foreach ($rawTypes as $t) {
                $clean = strtolower(trim((string) $t));
                if ($clean !== '') {
                    $ciTypes[] = $clean;
                }
            }
        }

        $scRaw = $request->input('default_service_center_id');
        $defaultScId = ($scRaw !== null && $scRaw !== '' && is_numeric($scRaw) && (int) $scRaw > 0)
            ? (int) $scRaw
            : null;

        return new SaveIncidentIntakeAreaDto(
            id:                     $id,
            name:                   (string) $request->input('name', ''),
            slug:                   (string) $request->input('slug', ''),
            description:            trim((string) $request->input('description', '')) ?: null,
            icon:                   trim((string) $request->input('icon', IncidentIntakeArea::DEFAULT_ICON)),
            ciTypes:                $ciTypes,
            defaultServiceCenterId: $defaultScId,
            sortOrder:              is_numeric($request->input('sort_order', 100)) ? (int) $request->input('sort_order', 100) : 100,
            isActive:               (string) $request->input('is_active', '1') !== '0',
            actorUserId:            (int) Session::get('user_id', 0),
            ipAddress:              $request->ip(),
            userAgent:              $request->userAgent(),
        );
    }
}
