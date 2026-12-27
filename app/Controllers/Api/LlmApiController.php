<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Enums\AiTask;
use App\Exceptions\ValidationException;
use App\Services\AiConfigurationService;
use App\Services\LlmConfigurationService;
use Throwable;

final readonly class LlmApiController
{
    public function __construct(
        private LlmConfigurationService $configService,
        private AiConfigurationService $aiConfigService,
    ) {}

    public function testConnection(Request $request): void
    {
        if (!$this->enforceRateLimit($request, 'ai_llm_test_connection', 15, 300)) {
            return;
        }

        $userId = (int) Session::get('user_id', 0);

        try {
            $result = $this->configService->testConnection($userId);

            if ($result['success']) {
                Response::jsonSuccess([
                    'status'  => $result['status'],
                    'message' => $result['message'],
                ]);
            } else {
                Response::jsonError($result['message'], 400, [
                    'status' => $result['status'],
                ]);
            }
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            error_log('[ServiceAnker][LLM API] testConnection failed: ' . $e->getMessage());
            Response::jsonError(Translator::trans('admin_settings.llm.api.internal_error'), 500);
        }
    }

    public function listModels(Request $request): void
    {
        if (!$this->enforceRateLimit($request, 'ai_llm_list_models', 20, 300)) {
            return;
        }

        try {
            $models = $this->aiConfigService->listInstalledModels();
            $data = [];
            foreach ($models as $m) {
                $data[] = [
                    'name'        => $m->name,
                    'size'        => $m->size,
                    'modified_at' => $m->modifiedAt,
                ];
            }

            Response::jsonSuccess([
                'models' => $data,
                'count'  => count($data),
            ]);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            error_log('[ServiceAnker][LLM API] listModels failed: ' . $e->getMessage());
            Response::jsonError(Translator::trans('admin_settings.llm.api.internal_error'), 500);
        }
    }

    public function testTask(Request $request): void
    {
        if (!$this->enforceRateLimit($request, 'ai_llm_test_task', 15, 300)) {
            return;
        }

        try {
            $taskRaw = (string) $request->input('task_key', '');
            $sampleInput = trim((string) $request->input('sample_input', ''));

            $task = AiTask::tryFrom($taskRaw);
            if ($task === null) {
                Response::jsonError(Translator::trans('admin_settings.llm.flash.invalid_task', ['task' => $taskRaw]), 400);
                return;
            }

            if ($sampleInput === '') {
                Response::jsonError(Translator::trans('admin_settings.llm.api.sample_input_required'), 422);
                return;
            }

            $result = $this->aiConfigService->testTask($task, $sampleInput);

            Response::jsonSuccess([
                'success'         => $result->success,
                'text_result'     => $result->textResult,
                'structured_data' => $result->structuredData,
                'model_used'      => $result->modelUsed,
                'duration_ms'     => $result->durationMs,
                'error'           => $result->error,
            ]);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            error_log('[ServiceAnker][LLM API] testTask failed: ' . $e->getMessage());
            Response::jsonError(Translator::trans('admin_settings.llm.api.internal_error'), 500);
        }
    }

    private function enforceRateLimit(Request $request, string $bucket, int $maxAttempts, int $windowSeconds): bool
    {
        $userId = (int) Session::get('user_id', 0);
        $key = ($userId > 0 ? 'u:' . $userId : 'ip:' . $request->ip());
        $limit = RateLimiter::attempt($bucket, $key, maxAttempts: $maxAttempts, windowSeconds: $windowSeconds);
        if (!$limit['allowed']) {
            if (!headers_sent()) {
                header('Retry-After: ' . $limit['retry_after']);
            }
            Response::jsonError(Translator::trans('ai.errors.rate_limited'), 429);
            return false;
        }
        return true;
    }
}
