<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\UpdateAiTaskConfigDto;
use App\DTOs\UpdateLlmConfigDto;
use App\Enums\AiTask;
use App\Enums\LlmProvider;
use App\Exceptions\ValidationException;
use App\Services\AiConfigurationService;
use App\Services\LlmConfigurationService;
use App\Services\TicketDeflectionService;
use Throwable;

final readonly class LlmController
{
    public function __construct(
        private LlmConfigurationService $configService,
        private TicketDeflectionService $deflectionService,
        private AiConfigurationService $aiConfigService,
    ) {}

    public function index(Request $request): void
    {
        $config = $this->configService->getConfig();
        $stats = $this->deflectionService->getStats();
        $taskConfigs = $this->aiConfigService->getAllTaskConfigs();
        $isAiModuleEnabled = $this->aiConfigService->isAiModuleEnabled();
        $installedModels = $this->aiConfigService->listInstalledModels();
        $taskDisplayPrompts = [];
        foreach (AiTask::cases() as $task) {
            $tc = $taskConfigs[$task->value] ?? null;
            $taskDisplayPrompts[$task->value] = $tc !== null
                ? AiConfigurationService::resolveDisplaySystemPrompt($tc->systemPrompt, $task)
                : AiConfigurationService::getDefaultSystemPrompt($task);
        }

        View::render('admin/llm/index', [
            'pageTitle'          => Translator::trans('admin_settings.llm.page_title'),
            'config'             => $config,
            'stats'              => $stats,
            'providers'          => LlmProvider::cases(),
            'tasks'              => AiTask::cases(),
            'taskConfigs'        => $taskConfigs,
            'taskDisplayPrompts' => $taskDisplayPrompts,
            'isAiModuleEnabled'  => $isAiModuleEnabled,
            'installedModels'    => $installedModels,
        ]);
    }

    public function update(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        try {
            $providerRaw = (string) $request->input('provider', LlmProvider::OLLAMA->value);
            $provider = LlmProvider::tryFrom($providerRaw) ?? LlmProvider::OLLAMA;

            $dto = new UpdateLlmConfigDto(
                isEnabled:      !empty($request->input('is_enabled')),
                provider:       $provider,
                apiUrl:         trim((string) $request->input('api_url', 'http://localhost:11434')),
                modelName:      trim((string) $request->input('model_name', 'llama3.2')),
                apiKey:         trim((string) $request->input('api_key', '')) ?: null,
                timeoutSeconds: max(1, min(AiConfigurationService::MAX_SYNC_TIMEOUT_SECONDS, (int) $request->input('timeout_seconds', 2))),
                temperature:    max(0.0, min(2.0, (float) $request->input('temperature', 0.10))),
                systemPrompt:   trim((string) $request->input('system_prompt', '')) ?: null,
            );

            $this->configService->updateConfig(
                dto:         $dto,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent()
            );

            Session::flash('success', Translator::trans('admin_settings.llm.flash.config_saved'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.llm.flash.config_save_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/llm');
    }

    public function updateTask(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        try {
            $taskRaw = (string) $request->input('task_key', '');
            $task = AiTask::tryFrom($taskRaw);
            if ($task === null) {
                throw new ValidationException(Translator::trans('admin_settings.llm.flash.invalid_task', ['task' => $taskRaw]));
            }

            $globalConfig = $this->aiConfigService->getGlobalConfig();
            $existingTask = $this->aiConfigService->getTaskConfig($task);

            $providerInput = $request->input('provider');
            $apiUrlInput   = $request->input('api_url');

            // Wenn das Formular keinen eigenen Endpunkt sendet, bleiben bestehende Custom-URLs bzw. der globale Provider erhalten
            $apiUrl = $apiUrlInput !== null
                ? (trim((string) $apiUrlInput) !== '' ? trim((string) $apiUrlInput) : null)
                : $existingTask?->apiUrl;

            $provider = $providerInput !== null && trim((string) $providerInput) !== ''
                ? (LlmProvider::tryFrom((string) $providerInput) ?? $globalConfig->provider)
                : ($apiUrl !== null && $existingTask !== null ? $existingTask->provider : $globalConfig->provider);

            $dto = new UpdateAiTaskConfigDto(
                task:           $task,
                isEnabled:      !empty($request->input('is_enabled')),
                provider:       $provider,
                apiUrl:         $apiUrl,
                modelName:      trim((string) $request->input('model_name', $task->defaultModel())),
                temperature:    max(0.0, min(1.0, (float) $request->input('temperature', $task->defaultTemperature()))),
                maxTokens:      max(10, min(4096, (int) $request->input('max_tokens', $task->defaultMaxTokens()))),
                timeoutSeconds: max(1, min(AiConfigurationService::MAX_SYNC_TIMEOUT_SECONDS, (int) $request->input('timeout_seconds', $task->defaultTimeoutSeconds()))),
                systemPrompt:   trim((string) $request->input('system_prompt', $task->defaultSystemPrompt())),
            );

            $this->aiConfigService->updateTaskConfig(
                dto:         $dto,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent()
            );

            Session::flash('success', Translator::trans('admin_settings.llm.flash.task_updated', ['task' => $task->label()]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.llm.flash.task_save_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/llm#task-' . ($taskRaw ?? ''));
    }

    public function resetTaskPrompt(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        try {
            $taskRaw = (string) $request->input('task_key', '');
            $task = AiTask::tryFrom($taskRaw);
            if ($task === null) {
                throw new ValidationException(Translator::trans('admin_settings.llm.flash.invalid_task_short'));
            }

            $this->aiConfigService->resetTaskPrompt(
                task:        $task,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent()
            );

            Session::flash('success', Translator::trans('admin_settings.llm.flash.prompt_reset', ['task' => $task->label()]));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.llm.flash.reset_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/llm#task-' . ($taskRaw ?? ''));
    }
}
