<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Translator;
use App\Services\CategoryService;
use Throwable;

/**
 * REST-API-Endpunkte für Kategorien (F-044).
 * Ermöglicht dynamisches Kaskadieren und Nachladen von Kategorien
 * abhängig von gewähltem Service-Center und Formular-Scope.
 */
final readonly class CategoryApiController
{
    public function __construct(
        private CategoryService $categoryService,
    ) {}

    public function index(Request $request): void
    {
        try {
            $scParam = $request->input('service_center_id');
            $serviceCenterId = ($scParam !== null && $scParam !== '') ? (int) $scParam : null;

            $scopeParam = trim((string) $request->input('scope', ''));
            $scope = in_array($scopeParam, ['tickets', 'kb'], true) ? $scopeParam : null;

            $activeParam = $request->input('active_only');
            $onlyActive = $activeParam === null || $activeParam === '1' || $activeParam === 'true';

            $categories = $this->categoryService->listCategories(
                serviceCenterId: $serviceCenterId,
                scope: $scope,
                search: null,
                onlyActive: $onlyActive
            );

            $data = array_map(static fn($cat): array => $cat->toArray(), $categories);

            Response::jsonSuccess([
                'categories' => $data,
                'count'      => count($data),
            ]);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('admin.categories.api_load_error', ['message' => $e->getMessage()]), 500);
        }
    }
}

