<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\SmartSearchRequestDto;
use App\Services\SmartSearchService;
use Throwable;

final readonly class SmartSearchApiController
{
    public function __construct(
        private SmartSearchService $searchService,
    ) {}

    public function search(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0) ?: null;
        $subjectKey = $userId !== null ? 'u:' . $userId : 'ip:' . $request->ip();
        $limit = RateLimiter::attempt('ai_smart_search', $subjectKey, maxAttempts: 30, windowSeconds: 300);
        if (!$limit['allowed']) {
            if (!headers_sent()) {
                header('Retry-After: ' . $limit['retry_after']);
            }
            Response::jsonError(Translator::trans('ai.errors.rate_limited'), 429);
        }

        // Session-Dateilock vor potenziell synchronem LLM-Netzwerkaufruf freigeben (F-123)
        Session::releaseLock();

        $rawQuery = (string) ($request->query('q') ?? $request->input('q') ?? $request->query('query') ?? $request->input('query', ''));
        $rawQuery = \App\Services\Llm\AiPromptSanitizer::truncateBudget(trim($rawQuery), 300);
        $centerId = $request->query('center_id') !== null ? (int) $request->query('center_id') : null;
        if ($centerId === 0) {
            $centerId = null;
        }

        $limitKb = max(1, min(20, (int) ($request->query('limit_kb') ?? 4)));
        $limitServices = max(1, min(20, (int) ($request->query('limit_services') ?? 4)));

        try {
            $dto = new SmartSearchRequestDto(
                query:           $rawQuery,
                serviceCenterId: $centerId,
                userId:          $userId,
                limitKb:         $limitKb,
                limitServices:   $limitServices,
            );

            $response = $this->searchService->search($dto);

            Response::jsonSuccess($response->toArray());
        } catch (Throwable $e) {
            error_log('[SmartSearchApiController::search] ' . $e->getMessage());
            Response::jsonError(Translator::trans('errors.http.500_message'), 500);
        }
    }
}
