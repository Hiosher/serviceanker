<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CreateLocationDto;
use App\DTOs\PaginationDto;
use App\DTOs\UpdateLocationDto;
use App\Enums\LocationType;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Services\LocationService;

/**
 * Eigenständiger, modulunabhängiger Controller für die hierarchische Standortverwaltung (`/locations`, F-126).
 *
 * Geschützt über granulare Rechte (`location.view`, `location.manage`), sodass auch Fachbereiche wie das
 * Facility Management Standorte, Gebäude, Etagen und Räume ohne volle System- oder CMDB-Adminrechte pflegen können.
 */
final readonly class LocationController
{
    public function __construct(
        private LocationService $locationService,
    ) {}

    public function index(Request $request): void
    {
        if (!Session::hasPermission('location.view') && !Session::hasPermission('location.manage')) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }

        $search = trim((string) $request->input('q', ''));
        $siteRaw = trim((string) $request->input('site_id', ''));
        $buildingRaw = trim((string) $request->input('building_id', ''));
        $typeRaw = trim((string) $request->input('type', ''));
        $statusRaw = trim((string) $request->input('status', ''));

        $selectedType = $typeRaw !== '' ? LocationType::tryFrom($typeRaw) : null;
        $allLocations = $this->locationService->listTree(onlyActive: false, includeUsageCounts: true);
        $activeLocations = array_values(array_filter($allLocations, static fn($l): bool => $l->isActive));

        // Hierarchische Auswahloptionen für Standort- & Gebäude-Vorfilter (F-126)
        $siteOptions = array_values(array_filter($allLocations, static fn($l): bool => $l->type === LocationType::SITE));
        $siteIdSet = [];
        foreach ($siteOptions as $sLoc) {
            $siteIdSet[$sLoc->id] = true;
        }
        $selectedSiteId = ($siteRaw !== '' && ctype_digit($siteRaw) && isset($siteIdSet[(int) $siteRaw]))
            ? (int) $siteRaw
            : null;

        $buildingOptions = array_values(array_filter(
            $allLocations,
            static fn($l): bool => $l->type === LocationType::BUILDING
                && ($selectedSiteId === null || $l->parentId === $selectedSiteId)
        ));
        $buildingIdSet = [];
        foreach ($buildingOptions as $bLoc) {
            $buildingIdSet[$bLoc->id] = true;
        }
        // Veraltete Gebäude-ID beim Wechsel auf einen anderen Standort automatisch verwerfen
        $selectedBuildingId = ($buildingRaw !== '' && ctype_digit($buildingRaw) && isset($buildingIdSet[(int) $buildingRaw]))
            ? (int) $buildingRaw
            : null;

        $subtreeIdSet = null;
        $scopeRootId = $selectedBuildingId ?? $selectedSiteId;
        if ($scopeRootId !== null) {
            $subtreeIdSet = array_fill_keys($this->locationService->getSubtreeIds($scopeRootId), true);
        }

        $filtered = $allLocations;
        if ($subtreeIdSet !== null || $search !== '' || $selectedType !== null || $statusRaw !== '') {
            $toLower = static fn(string $s): string => function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
            $needle = $toLower($search);
            $filtered = array_values(array_filter($allLocations, static function ($loc) use ($subtreeIdSet, $needle, $selectedType, $statusRaw, $toLower): bool {
                if ($subtreeIdSet !== null && !isset($subtreeIdSet[$loc->id])) {
                    return false;
                }
                if ($selectedType !== null && $loc->type !== $selectedType) {
                    return false;
                }
                if ($statusRaw === 'active' && !$loc->isActive) {
                    return false;
                }
                if ($statusRaw === 'inactive' && $loc->isActive) {
                    return false;
                }
                if ($needle !== '') {
                    $haystack = $toLower(
                        $loc->name . ' ' . $loc->fullPath . ' ' . ($loc->code ?? '') . ' ' . ($loc->description ?? '')
                    );
                    if (!str_contains($haystack, $needle)) {
                        return false;
                    }
                }
                return true;
            }));
        }

        // Einheitliche Viewport-Paginierung (F-102) & Tabellen-Vollbildmodus (F-121)
        $paged = PaginationDto::paginateArray(
            request:           $request,
            allItems:          $filtered,
            basePath:          '/locations',
            queryParams:       [
                'q'           => $search !== '' ? $search : null,
                'site_id'     => $selectedSiteId !== null ? (string) $selectedSiteId : null,
                'building_id' => $selectedBuildingId !== null ? (string) $selectedBuildingId : null,
                'type'        => $selectedType !== null ? $selectedType->value : null,
                'status'      => $statusRaw !== '' ? $statusRaw : null,
            ],
            autoModeEnabled:   true,
            viewportKey:       'locations',
            fullscreenEnabled: true,
        );

        $canManage = !Session::isReadOnlyRevisor() && Session::hasPermission('location.manage');

        $stats = [
            'total'     => count($allLocations),
            'active'    => count($activeLocations),
            'sites'     => 0,
            'buildings' => 0,
            'floors'    => 0,
            'rooms'     => 0,
        ];
        foreach ($allLocations as $loc) {
            match ($loc->type) {
                LocationType::SITE     => $stats['sites']++,
                LocationType::BUILDING => $stats['buildings']++,
                LocationType::FLOOR    => $stats['floors']++,
                LocationType::ROOM     => $stats['rooms']++,
            };
        }

        View::render('locations/index', [
            'pageTitle'       => Translator::trans('locations.page_title'),
            'locations'       => $paged['items'],
            'pagination'      => $paged['pagination'],
            'allLocations'    => $allLocations,
            'activeLocations' => $activeLocations,
            'siteOptions'     => $siteOptions,
            'buildingOptions' => $buildingOptions,
            'locationTypes'   => LocationType::cases(),
            'canManage'       => $canManage,
            'stats'           => $stats,
            'filters'         => [
                'q'           => $search,
                'site_id'     => $selectedSiteId,
                'building_id' => $selectedBuildingId,
                'type'        => $typeRaw,
                'status'      => $statusRaw,
            ],
        ]);
    }

    public function store(Request $request): void
    {
        if (Session::isReadOnlyRevisor() || !Session::hasPermission('location.manage')) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }

        $type = LocationType::tryFrom(trim((string) $request->input('type', ''))) ?? LocationType::SITE;
        $parentRaw = $request->input('parent_id');
        $parentId = ($parentRaw !== null && $parentRaw !== '' && is_numeric($parentRaw) && (int) $parentRaw > 0)
            ? (int) $parentRaw
            : null;

        $dto = new CreateLocationDto(
            parentId:    $parentId,
            type:        $type,
            name:        (string) $request->input('name', ''),
            code:        trim((string) $request->input('code', '')) ?: null,
            description: trim((string) $request->input('description', '')) ?: null,
            sortOrder:   is_numeric($request->input('sort_order', 100)) ? (int) $request->input('sort_order', 100) : 100,
            isActive:    (string) $request->input('is_active', '1') !== '0',
            actorUserId: (int) Session::get('user_id', 0),
            ipAddress:   $request->ip(),
            userAgent:   $request->userAgent(),
        );

        try {
            $created = $this->locationService->createLocation($dto);
            Session::flash('success', Translator::trans('locations.messages.created', [
                'name' => $created->fullPath,
            ]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (\Throwable $e) {
            Session::flash('error', Translator::trans('locations.messages.save_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/locations');
    }

    public function update(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor() || !Session::hasPermission('location.manage')) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }

        $locId = (int) $id;
        $type = LocationType::tryFrom(trim((string) $request->input('type', ''))) ?? LocationType::SITE;
        $parentRaw = $request->input('parent_id');
        $parentId = ($parentRaw !== null && $parentRaw !== '' && is_numeric($parentRaw) && (int) $parentRaw > 0)
            ? (int) $parentRaw
            : null;

        $dto = new UpdateLocationDto(
            id:          $locId,
            parentId:    $parentId,
            type:        $type,
            name:        (string) $request->input('name', ''),
            code:        trim((string) $request->input('code', '')) ?: null,
            description: trim((string) $request->input('description', '')) ?: null,
            sortOrder:   is_numeric($request->input('sort_order', 100)) ? (int) $request->input('sort_order', 100) : 100,
            isActive:    (string) $request->input('is_active', '1') !== '0',
            actorUserId: (int) Session::get('user_id', 0),
            ipAddress:   $request->ip(),
            userAgent:   $request->userAgent(),
        );

        try {
            $updated = $this->locationService->updateLocation($dto);
            Session::flash('success', Translator::trans('locations.messages.updated', [
                'name' => $updated->fullPath,
            ]));
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (\Throwable $e) {
            Session::flash('error', Translator::trans('locations.messages.save_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/locations');
    }

    public function toggle(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor() || !Session::hasPermission('location.manage')) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }

        try {
            $updated = $this->locationService->toggleActive(
                id:          (int) $id,
                actorUserId: (int) Session::get('user_id', 0),
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans(
                $updated->isActive ? 'locations.messages.activated' : 'locations.messages.deactivated',
                ['name' => $updated->fullPath],
            ));
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/locations');
    }

    public function delete(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor() || !Session::hasPermission('location.manage')) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }

        try {
            $this->locationService->deleteLocation(
                id:          (int) $id,
                actorUserId: (int) Session::get('user_id', 0),
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('locations.messages.deleted'));
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/locations');
    }
}
