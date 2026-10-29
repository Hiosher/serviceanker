<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Repositories\ProblemLinkRepository;
use App\Repositories\ProblemRepository;

final readonly class ProblemApiController
{
    public function __construct(
        private ProblemRepository $problemRepository,
        private ProblemLinkRepository $problemLinkRepository,
    ) {}

    public function search(Request $request): void
    {
        $query = trim((string) $request->input('q', ''));
        $limit = max(1, min(50, (int) $request->input('limit', 10)));

        $results = $this->problemLinkRepository->searchProblems($query, $limit);
        Response::json([
            'success' => true,
            'count'   => count($results),
            'data'    => $results,
        ]);
    }

    public function searchIncidents(Request $request): void
    {
        $query = trim((string) $request->input('q', ''));
        $limit = max(1, min(50, (int) $request->input('limit', 10)));

        $results = $this->problemLinkRepository->searchIncidentsForProblem($query, $limit);
        Response::json([
            'success' => true,
            'count'   => count($results),
            'data'    => $results,
        ]);
    }
}
