<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CreateCmdbApiKeyDto;
use App\DTOs\PaginationDto;
use App\DTOs\UpdateCmdbApiKeyDto;
use App\Enums\CiType;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\CmdbApiKey;
use App\Services\CmdbDiscoveryService;
use App\Services\CmdbService;

final readonly class CmdbApiKeyController
{
    public function __construct(
        private CmdbDiscoveryService $discoveryService,
        private ?CmdbService $cmdbService = null,
    ) {}

    public function index(Request $request): void
    {
        $allKeys = $this->discoveryService->getAllApiKeys();
        $pagedKeys = PaginationDto::paginateArray(
            allItems:        $allKeys,
            request:         $request,
            basePath:        '/admin/cmdb/api-keys',
            autoModeEnabled: true,
            viewportKey:     'admin_cmdb_api_keys',
        );
        $ciTypes = $this->cmdbService !== null ? $this->cmdbService->getAvailableCiTypes() : CiType::cases();
        $ciTypeLabels = [];
        foreach ($ciTypes as $ct) {
            $ciTypeLabels[$ct->value] = $ct->label();
        }

        View::render('admin/cmdb_api_keys', [
            'pageTitle'    => Translator::trans('admin.cmdb_api_keys.page_title'),
            'keys'         => $pagedKeys['items'],
            'pagination'   => $pagedKeys['pagination'],
            'ciTypes'      => $ciTypes,
            'ciTypeLabels' => $ciTypeLabels,
        ]);
    }

    public function store(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $name = trim((string) $request->input('name', ''));
        $allowedTypesRaw = $request->input('allowed_ci_types', []);

        $validTypeKeys = [];
        $available = $this->cmdbService !== null ? $this->cmdbService->getAvailableCiTypes() : CiType::cases();
        foreach ($available as $ct) {
            $validTypeKeys[$ct->value] = true;
        }

        $allowedTypes = null;
        if (is_array($allowedTypesRaw) && !empty($allowedTypesRaw)) {
            $allowedTypes = array_values(array_filter(
                array_map(static fn(mixed $t): string => strtolower(trim((string) $t)), $allowedTypesRaw),
                static fn(string $t): bool => isset($validTypeKeys[$t])
            ));
        }

        $allowedEndpointsRaw = $request->input('allowed_endpoints', []);
        $allowedEndpoints = null;
        if (is_array($allowedEndpointsRaw) && !empty($allowedEndpointsRaw)) {
            $allowedEndpoints = array_values(array_filter(
                array_map(static fn(mixed $ep): string => strtolower(trim((string) $ep)), $allowedEndpointsRaw),
                static fn(string $ep): bool => in_array($ep, CmdbApiKey::VALID_ENDPOINTS, true)
            ));
        }

        $allowedLocations = $this->parseCommaSeparatedList((string) $request->input('allowed_locations', ''));
        $allowedPrefixes  = $this->parseCommaSeparatedList((string) $request->input('allowed_ci_number_prefixes', ''));

        try {
            $result = $this->discoveryService->createApiKey(
                new CreateCmdbApiKeyDto(
                    name:                    $name,
                    allowedCiTypes:          !empty($allowedTypes) ? $allowedTypes : null,
                    isActive:                true,
                    allowedEndpoints:        !empty($allowedEndpoints) ? $allowedEndpoints : null,
                    allowedLocations:        $allowedLocations,
                    allowedCiNumberPrefixes: $allowedPrefixes,
                ),
                actorUserId: $userId
            );

            Session::flash('success', Translator::trans('admin.cmdb_api_keys.flash.created', ['name' => $name]));
            Session::flash('new_api_key', $result['key']);
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/cmdb/api-keys');
    }

    public function toggle(Request $request, string $id): void
    {
        $id = (int) $id;
        $userId = (int) Session::get('user_id', 0);

        $keys = $this->discoveryService->getAllApiKeys();
        $target = null;
        foreach ($keys as $k) {
            if ($k->id === $id) {
                $target = $k;
                break;
            }
        }

        if ($target === null) {
            Session::flash('error', Translator::trans('admin.cmdb_api_keys.flash.not_found'));
            Response::redirect('/admin/cmdb/api-keys');
            return;
        }

        try {
            $this->discoveryService->updateApiKey(
                new UpdateCmdbApiKeyDto(
                    id:                      $id,
                    name:                    $target->name,
                    allowedCiTypes:          $target->allowedCiTypes,
                    isActive:                !$target->isActive,
                    allowedEndpoints:        $target->allowedEndpoints,
                    allowedLocations:        $target->allowedLocations,
                    allowedCiNumberPrefixes: $target->allowedCiNumberPrefixes,
                ),
                actorUserId: $userId
            );

            $flashKey = !$target->isActive
                ? 'admin.cmdb_api_keys.flash.activated'
                : 'admin.cmdb_api_keys.flash.deactivated';
            Session::flash('success', Translator::trans($flashKey, ['name' => $target->name]));
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/cmdb/api-keys');
    }

    public function delete(Request $request, string $id): void
    {
        $id = (int) $id;
        $userId = (int) Session::get('user_id', 0);

        try {
            $this->discoveryService->deleteApiKey($id, $userId);
            Session::flash('success', Translator::trans('admin.cmdb_api_keys.flash.deleted'));
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/cmdb/api-keys');
    }

    /**
     * @return list<string>|null
     */
    private function parseCommaSeparatedList(string $raw): ?array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }
        $items = array_values(array_unique(array_filter(
            array_map('trim', explode(',', $trimmed)),
            static fn(string $v): bool => $v !== ''
        )));
        return $items !== [] ? $items : null;
    }
}
