<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Services\GlobalSearchService;
use Throwable;

final readonly class GlobalSearchController
{
    public function __construct(
        private GlobalSearchService $searchService
    ) {}

    public function search(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::jsonError(Translator::trans('portal.messages.unauthenticated'), 401);
            return;
        }

        $query = (string) ($request->query('q') ?? $request->input('q') ?? '');
        $sessionUser = (array) Session::get('user', []);
        $roleSlug = (string) (Session::get('role_slug') ?: ($sessionUser['role_slug'] ?? 'requester'));
        $permissions = array_values(array_map('strval', (array) Session::get('permissions', [])));
        // Read-Only-Suche: Session-Lock vor mehrfachen DB-Suchabfragen freigeben (F-123)
        Session::releaseLock();

        try {
            $result = $this->searchService->search($query, $userId, $roleSlug, $permissions);
            Response::jsonSuccess($result->toArray());
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('portal.messages.global_search_error', ['message' => $e->getMessage()]), 500);
        }
    }
}

