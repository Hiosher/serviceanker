<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Enums\AiTask;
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
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('admin_settings.llm.api.test_failed', ['message' => $e->getMessage()]), 500);
        }
    }

    public function listModels(Request $request): void
    {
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
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('admin_settings.llm.api.models_fetch_failed', ['message' => $e->getMessage()]), 500);
        }
    }

    public function testTask(Request $request): void
    {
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
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('admin_settings.llm.api.task_test_failed', ['message' => $e->getMessage()]), 500);
        }
    }
}
