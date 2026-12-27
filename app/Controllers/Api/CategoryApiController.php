<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Container;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Repositories\ServiceCenterRepository;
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
        private ?ServiceCenterRepository $serviceCenterRepository = null,
    ) {}

    public function index(Request $request): void
    {
        try {
            $userId = (int) Session::get('user_id', 0);
            $roleSlug = (string) Session::get('role_slug', 'requester');
            $hasGlobalCenterView = $roleSlug === 'admin'
                || Session::isReadOnlyRevisor()
                || Session::hasPermission('service_center.view_all');
            $canSeeInactive = $roleSlug === 'admin'
                || Session::isReadOnlyRevisor()
                || Session::hasPermission('category.manage')
                || Session::hasPermission('ticket.work');

            $scParam = $request->input('service_center_id');
            $serviceCenterId = ($scParam !== null && $scParam !== '') ? (int) $scParam : null;

            $scopeParam = trim((string) $request->input('scope', ''));
            $scope = in_array($scopeParam, ['tickets', 'kb'], true) ? $scopeParam : null;

            // SA-M13: Inaktive Kategorien dürfen nicht von regulären Meldern abgefragt werden
            $activeParam = $request->input('active_only');
            $onlyActive = !$canSeeInactive || $activeParam === null || $activeParam === '1' || $activeParam === 'true';

            // SA-M13: Vertrauliche Service-Center gegen Zugriffsberechtigung des Nutzers prüfen
            $allowedCenterIds = null;
            if (!$hasGlobalCenterView) {
                $scRepo = $this->serviceCenterRepository;
                if ($scRepo === null) {
                    try {
                        $resolved = Container::getInstance()->get(ServiceCenterRepository::class);
                        if ($resolved instanceof ServiceCenterRepository) {
                            $scRepo = $resolved;
                        }
                    } catch (Throwable) {
                    }
                }
                if ($scRepo !== null) {
                    $allowedCenterIds = [];
                    foreach ($scRepo->findAllActive() as $sc) {
                        if (!$sc->isConfidential || ($userId > 0 && $scRepo->isUserAssignedToCenter($sc->id, $userId))) {
                            $allowedCenterIds[] = $sc->id;
                        }
                    }
                }
            }

            if ($serviceCenterId !== null && $allowedCenterIds !== null && !in_array($serviceCenterId, $allowedCenterIds, true)) {
                Response::jsonError(Translator::trans('errors.http.403_message'), 403);
                return;
            }

            $categories = $this->categoryService->listCategories(
                serviceCenterId: $serviceCenterId,
                scope: $scope,
                search: null,
                onlyActive: $onlyActive
            );

            if ($allowedCenterIds !== null) {
                $categories = array_values(array_filter(
                    $categories,
                    static fn($cat): bool => $cat->serviceCenterId === null || in_array($cat->serviceCenterId, $allowedCenterIds, true)
                ));
            }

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

