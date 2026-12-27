<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\ProblemLinkRepository;
use App\Repositories\ProblemRepository;
use App\Repositories\ServiceCenterRepository;

final readonly class ProblemApiController
{
    public function __construct(
        private ProblemRepository $problemRepository,
        private ProblemLinkRepository $problemLinkRepository,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
    ) {}

    public function search(Request $request): void
    {
        $query = trim((string) $request->input('q', ''));
        $limit = max(1, min(50, (int) $request->input('limit', 10)));

        $results = $this->problemLinkRepository->searchProblems($query, $limit, $this->resolveAllowedCenterIds());
        Response::json([
            'success' => true,
            'count'   => count($results),
            'data'    => $results,
            'error'   => null,
        ]);
    }

    public function searchIncidents(Request $request): void
    {
        $query = trim((string) $request->input('q', ''));
        $limit = max(1, min(50, (int) $request->input('limit', 10)));

        $results = $this->problemLinkRepository->searchIncidentsForProblem($query, $limit, $this->resolveAllowedCenterIds());
        Response::json([
            'success' => true,
            'count'   => count($results),
            'data'    => $results,
            'error'   => null,
        ]);
    }

    /**
     * @return list<int>|null
     */
    private function resolveAllowedCenterIds(): ?array
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if ($roleSlug === 'admin' || Session::isReadOnlyRevisor() || Session::hasPermission('service_center.view_all')) {
            return null;
        }
        if ($this->serviceCenterRepository === null) {
            return []; // Fail-Closed (SEC-08)
        }

        try {
            $userId = (int) Session::get('user_id', 0);
            $allowed = [];
            foreach ($this->serviceCenterRepository->findAllActive() as $sc) {
                if (!$sc->isConfidential || ($userId > 0 && $this->serviceCenterRepository->isUserAssignedToCenter($sc->id, $userId))) {
                    $allowed[] = $sc->id;
                }
            }
            return $allowed;
        } catch (\Throwable) {
            return [];
        }
    }
}
