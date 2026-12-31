<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\PaginationDto;
use App\DTOs\SaveCategoryDto;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Services\CategoryService;
use App\Services\ServiceCenterService;
use Throwable;

/**
 * Web-Controller zur zentralen Verwaltung von Kategorien und deren n:m-Verknüpfung
 * mit Service-Centern (F-044).
 * Zugriff geschützt durch category.manage (schreibend) und category.view (lesend).
 */
final readonly class CategoryController
{
    public function __construct(
        private CategoryService $categoryService,
        private ServiceCenterService $serviceCenterService,
    ) {}

    public function index(Request $request): void
    {
        $scParam = trim((string) $request->input('service_center_id', ''));
        $serviceCenterId = $scParam !== '' ? (int) $scParam : null;

        $scopeParam = trim((string) $request->input('scope', ''));
        $scope = in_array($scopeParam, ['tickets', 'kb'], true) ? $scopeParam : null;

        $searchQuery = trim((string) $request->input('q', ''));
        $statusParam = trim((string) $request->input('status', ''));

        $onlyActive = $statusParam === 'active';

        $categories = $this->categoryService->listCategories(
            serviceCenterId: $serviceCenterId,
            scope: $scope,
            search: $searchQuery !== '' ? $searchQuery : null,
            onlyActive: $onlyActive
        );

        if ($statusParam === 'inactive') {
            $categories = array_values(array_filter($categories, static fn($c) => !$c->isActive));
        }

        $pagedCategories = PaginationDto::paginateArray(
            allItems:        $categories,
            request:         $request,
            basePath:        '/admin/categories',
            queryParams:     [
                'service_center_id' => $serviceCenterId !== null ? (string) $serviceCenterId : '',
                'scope'             => $scope ?? '',
                'q'                 => $searchQuery,
                'status'            => $statusParam,
            ],
            autoModeEnabled: true,
            viewportKey:     'admin_categories',
        );

        $serviceCenters = $this->serviceCenterService->listAllCenters();

        View::render('admin/categories/index', [
            'pageTitle'        => Translator::trans('admin.categories.page_title'),
            'categories'       => $pagedCategories['items'],
            'pagination'       => $pagedCategories['pagination'],
            'serviceCenters'   => $serviceCenters,
            'selectedCenterId' => $serviceCenterId,
            'selectedScope'    => $scope,
            'selectedStatus'   => $statusParam,
            'searchQuery'      => $searchQuery,
            'title'            => Translator::trans('admin.categories.heading'),
        ]);
    }

    public function create(Request $request): void
    {
        $serviceCenters = $this->serviceCenterService->listAllCenters();

        View::render('admin/categories/form', [
            'pageTitle'      => Translator::trans('admin.categories.create_page_title'),
            'category'       => null,
            'serviceCenters' => $serviceCenters,
            'title'          => Translator::trans('admin.categories.create_heading'),
        ]);
    }

    public function store(Request $request): void
    {
        $this->validateCsrf($request);

        $dto = $this->buildDtoFromRequest($request);

        try {
            $actorId = (int) Session::get('user_id');
            $this->categoryService->createCategory($dto, $actorId > 0 ? $actorId : null);

            Session::flash('success', Translator::trans('admin.categories.flash.created', ['name' => $dto->name]));
            Response::redirect('/admin/categories');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/categories/create');
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin.categories.flash.create_error', ['message' => $e->getMessage()]));
            Response::redirect('/admin/categories/create');
        }
    }

    public function edit(Request $request, string|int|array $params = []): void
    {
        $rawId = is_array($params) ? ($params['id'] ?? $request->input('id', 0)) : $params;
        $id = (int) $rawId;
        $category = $this->categoryService->getCategory($id);

        if ($category === null) {
            Session::flash('error', Translator::trans('admin.categories.flash.not_found'));
            Response::redirect('/admin/categories');
            return;
        }

        $serviceCenters = $this->serviceCenterService->listAllCenters();

        View::render('admin/categories/form', [
            'pageTitle'      => Translator::trans('admin.categories.edit_page_title', ['name' => $category->name]),
            'category'       => $category,
            'serviceCenters' => $serviceCenters,
            'title'          => Translator::trans('admin.categories.edit_heading', ['name' => $category->name]),
        ]);
    }

    public function update(Request $request, string|int|array $params = []): void
    {
        $this->validateCsrf($request);

        $rawId = is_array($params) ? ($params['id'] ?? $request->input('id', 0)) : $params;
        $id = (int) $rawId;
        $dto = $this->buildDtoFromRequest($request);

        try {
            $actorId = (int) Session::get('user_id');
            $this->categoryService->updateCategory($id, $dto, $actorId > 0 ? $actorId : null);

            Session::flash('success', Translator::trans('admin.categories.flash.updated', ['name' => $dto->name]));
            Response::redirect('/admin/categories');
        } catch (ValidationException|NotFoundException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect("/admin/categories/{$id}/edit");
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin.categories.flash.update_error', ['message' => $e->getMessage()]));
            Response::redirect("/admin/categories/{$id}/edit");
        }
    }

    public function toggle(Request $request, string|int|array $params = []): void
    {
        $this->validateCsrf($request);

        $rawId = is_array($params) ? ($params['id'] ?? $request->input('id', 0)) : $params;
        $id = (int) $rawId;

        try {
            $actorId = (int) Session::get('user_id');
            $this->categoryService->toggleActive($id, $actorId > 0 ? $actorId : null);

            Session::flash('success', Translator::trans('admin.categories.flash.toggled'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin.categories.flash.toggle_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/categories');
    }

    public function delete(Request $request, string|int|array $params = []): void
    {
        $this->validateCsrf($request);

        $rawId = is_array($params) ? ($params['id'] ?? $request->input('id', 0)) : $params;
        $id = (int) $rawId;

        try {
            $actorId = (int) Session::get('user_id');
            $this->categoryService->deleteCategory($id, $actorId > 0 ? $actorId : null);

            Session::flash('success', Translator::trans('admin.categories.flash.deleted'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin.categories.flash.delete_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/categories');
    }

    private function buildDtoFromRequest(Request $request): SaveCategoryDto
    {
        $name = trim((string) $request->input('name', ''));
        $slug = trim((string) $request->input('slug', ''));
        $description = trim((string) $request->input('description', ''));
        $icon = trim((string) $request->input('icon', 'folder'));
        $color = trim((string) $request->input('color', 'slate'));
        $isGlobal = !empty($request->input('is_global'));
        $appliesToTickets = !empty($request->input('applies_to_tickets'));
        $appliesToKb = !empty($request->input('applies_to_kb'));
        $isActive = !empty($request->input('is_active'));
        $sortOrder = (int) $request->input('sort_order', 0);

        $rawCenters = $request->input('service_center_ids');
        $serviceCenterIds = [];
        if (is_array($rawCenters)) {
            foreach ($rawCenters as $cId) {
                $cId = (int) $cId;
                if ($cId > 0) {
                    $serviceCenterIds[] = $cId;
                }
            }
        }

        return new SaveCategoryDto(
            name: $name,
            slug: $slug,
            description: $description !== '' ? $description : null,
            icon: $icon !== '' ? $icon : 'folder',
            color: $color !== '' ? $color : 'slate',
            isGlobal: $isGlobal,
            appliesToTickets: $appliesToTickets,
            appliesToKb: $appliesToKb,
            isActive: $isActive,
            sortOrder: $sortOrder,
            serviceCenterIds: $serviceCenterIds,
        );
    }

    private function validateCsrf(Request $request): void
    {
        $token = (string) (
            $request->header('X-CSRF-Token')
            ?? $request->input('_csrf_token')
            ?? $request->input('csrf_token')
            ?? $request->input('_csrf', '')
        );
        if ($token === '' || !Session::validateCsrfToken($token)) {
            Session::flash('error', Translator::trans('admin.common.csrf_invalid'));
            Response::redirect('/admin/categories');
            exit;
        }
    }
}

