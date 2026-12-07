<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\Core\Translator;
use App\DTOs\AiModelDto;
use App\DTOs\AiTaskExecutionResultDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateAiTaskConfigDto;
use App\DTOs\UpdateLlmConfigDto;
use App\Enums\AiTask;
use App\Enums\SystemModule;
use App\Exceptions\ValidationException;
use App\Models\AiTaskConfiguration;
use App\Models\LlmConfiguration;
use App\Repositories\AiTaskConfigurationRepository;
use App\Repositories\LlmConfigurationRepository;
use App\Services\Llm\OllamaClient;
use PDO;
use Throwable;

/**
 * Zentraler Konfigurations- und Orchestrierungs-Service für globale LLM-Provider
 * und aufgabenspezifische KI-Profile (AiTask, F-025 / F-046).
 *
 * Setzt die KI-Leitplanken aus docs/ai_guidelines.md technisch durch:
 * - Leitplanke 3 (Resilienz & Graceful Degradation): Strikte Timeout-Begrenzung (1–30s) und
 *   sofortiger Null-Rückfall bei deaktiviertem SystemModule::AI_ASSISTANT.
 * - Leitplanke 5 (Revisionssicherheit): Alle Konfigurations- und System-Prompt-Änderungen
 *   werden atomar im Audit-Log protokolliert (ohne API-Keys im Klartext zu exponieren).
 * - Leitplanke 6 (Granulare Governance): Jeder AiTask ist einzeln schalt- und konfigurierbar.
 */
final readonly class AiConfigurationService
{
    public function __construct(
        private PDO $pdo,
        private AiTaskConfigurationRepository $taskRepository,
        private LlmConfigurationRepository $globalRepository,
        private OllamaClient $llmClient,
        private AuditLoggerService $auditLogger,
        private ModuleManagementService $moduleService,
        private ClockInterface $clock,
    ) {}

    public function isAiModuleEnabled(): bool
    {
        return $this->moduleService->isEnabled(SystemModule::AI_ASSISTANT);
    }

    public function getGlobalConfig(): LlmConfiguration
    {
        $config = $this->globalRepository->findConfig();
        if ($config !== null) {
            return $config;
        }

        $defaultDto = new UpdateLlmConfigDto(
            isEnabled:      false,
            provider:       \App\Enums\LlmProvider::OLLAMA,
            apiUrl:         'http://localhost:11434',
            modelName:      'llama3.2',
            apiKey:         null,
            timeoutSeconds: 2,
            temperature:    0.10,
            systemPrompt:   self::getDefaultSystemPrompt(AiTask::SMART_SEARCH)
        );
        $this->globalRepository->save($defaultDto, 1);
        return $this->globalRepository->findConfig() ?? throw new \RuntimeException(Translator::trans('ai.errors.global_config_init_failed'));
    }

    /**
     * Liefert den sprachabhängigen Standard-System-Prompt für einen KI-Task aus `lang/{locale}/ai.php` (F-074).
     */
    public static function getDefaultSystemPrompt(AiTask $task, ?string $locale = null): string
    {
        $key = 'ai.prompts.' . $task->value;
        $translated = Translator::trans($key, [], $locale);
        if ($translated !== $key && trim($translated) !== '') {
            return $translated;
        }

        return $task->defaultSystemPrompt();
    }

    /**
     * Löst den Sprachnamen für den Prompt-Platzhalter `{{language}}` aus `LocaleRegistry` auf (z. B. `German` / `English`).
     */
    public static function resolveLanguageName(?string $locale = null): string
    {
        $manifest = LocaleContext::manifest($locale);
        $english  = trim($manifest->englishName);
        if ($english !== '') {
            return $english;
        }

        $native = trim($manifest->nativeName);
        return $native !== '' ? $native : 'German';
    }

    /**
     * Ersetzt den Platzhalter `{{language}}` in einem System-Prompt durch den aufgelösten Sprachnamen.
     */
    public static function interpolateLanguagePlaceholder(string $prompt, ?string $locale = null): string
    {
        if (!str_contains($prompt, '{{language}}')) {
            return $prompt;
        }

        return str_replace('{{language}}', self::resolveLanguageName($locale), $prompt);
    }

    /**
     * Berechnet den effektiven System-Prompt für die Ausführung eines KI-Tasks in der Zielsprache (F-074 §5.2).
     *
     * - Entspricht der gespeicherte Prompt noch einem unveränderten System-Standard (inkl. Legacy-Migration),
     *   wird automatisch der lokalisierte Standard-Prompt aus `lang/{locale}/ai.php` verwendet.
     * - Benutzerdefinierte Admin-Prompts bleiben erhalten und lösen `{{language}}` dynamisch auf.
     */
    public static function resolveEffectiveSystemPrompt(
        string $configuredPrompt,
        ?AiTask $task = null,
        ?string $locale = null
    ): string {
        $prompt = trim($configuredPrompt);
        if ($task !== null && ($prompt === '' || self::isBuiltInDefaultPrompt($task, $prompt))) {
            $prompt = self::getDefaultSystemPrompt($task, $locale);
        }

        return self::interpolateLanguagePlaceholder($prompt, $locale);
    }

    private static function isBuiltInDefaultPrompt(AiTask $task, string $prompt): bool
    {
        $normalize = static fn(string $value): string => str_replace(["\r\n", "\r"], "\n", trim($value));
        $normalizedPrompt = $normalize($prompt);

        if (
            $normalizedPrompt === $normalize($task->legacyDefaultSystemPrompt())
            || $normalizedPrompt === $normalize($task->defaultSystemPrompt())
        ) {
            return true;
        }

        $key = 'ai.prompts.' . $task->value;
        foreach (array_keys(LocaleRegistry::all()) as $code) {
            $candidate = Translator::trans($key, [], $code);
            if ($candidate !== $key && $normalizedPrompt === $normalize($candidate)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, AiTaskConfiguration>
     */
    public function getAllTaskConfigs(): array
    {
        $this->taskRepository->ensureDefaultTasksExist();
        return $this->taskRepository->findAll();
    }

    public function getTaskConfig(AiTask $task): ?AiTaskConfiguration
    {
        $this->taskRepository->ensureDefaultTasksExist();
        return $this->taskRepository->findByTask($task);
    }

    /**
     * Gibt die aktive Konfiguration für eine Aufgabe zurück.
     * Liefert NULL, wenn das KI-Modul global deaktiviert oder der spezifische Task inaktiv ist (Graceful Degradation).
     */
    public function getActiveTaskConfig(AiTask $task): ?AiTaskConfiguration
    {
        if (!$this->isAiModuleEnabled()) {
            return null;
        }

        $config = $this->getTaskConfig($task);
        if ($config === null || !$config->isEnabled) {
            return null;
        }

        return $config;
    }

    public function updateGlobalConfig(
        UpdateLlmConfigDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/App'
    ): LlmConfiguration {
        if (trim($dto->apiUrl) === '') {
            throw new ValidationException(Translator::trans('ai.validation.api_url_required'));
        }

        if (trim($dto->modelName) === '') {
            throw new ValidationException(Translator::trans('ai.validation.model_name_required'));
        }

        if ($dto->timeoutSeconds < 1 || $dto->timeoutSeconds > 30) {
            throw new ValidationException(Translator::trans('ai.validation.timeout_range'));
        }

        if ($dto->temperature < 0.0 || $dto->temperature > 2.0) {
            throw new ValidationException(Translator::trans('ai.validation.temperature_range_global'));
        }

        $existing = $this->globalRepository->findConfig();

        \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl(
            url: trim($dto->apiUrl),
            allowPrivate: $dto->provider === \App\Enums\LlmProvider::OLLAMA,
            resolveDns: true,
            contextLabel: Translator::trans('ai.validation.api_url_context'),
        );

        $effectiveApiKey = ($dto->apiKey !== null && trim($dto->apiKey) !== '') ? trim($dto->apiKey) : null;
        if ($effectiveApiKey === null && $existing !== null && $existing->apiKey !== null && $existing->apiKey !== '') {
            $oldUrl = parse_url($existing->apiUrl);
            $newUrl = parse_url(trim($dto->apiUrl));
            $sameEndpoint = strtolower((string) ($oldUrl['host'] ?? '')) === strtolower((string) ($newUrl['host'] ?? ''))
                && (int) ($oldUrl['port'] ?? 0) === (int) ($newUrl['port'] ?? 0)
                && !(strtolower((string) ($oldUrl['scheme'] ?? '')) === 'https' && strtolower((string) ($newUrl['scheme'] ?? '')) !== 'https');
            if (!$sameEndpoint) {
                throw new ValidationException(Translator::trans('ai.validation.api_key_reentry_required'));
            }
            $effectiveApiKey = $existing->apiKey;
        }
        $saveDto = new UpdateLlmConfigDto(
            isEnabled:      $dto->isEnabled,
            provider:       $dto->provider,
            apiUrl:         trim($dto->apiUrl),
            modelName:      trim($dto->modelName),
            apiKey:         $effectiveApiKey,
            timeoutSeconds: $dto->timeoutSeconds,
            temperature:    $dto->temperature,
            systemPrompt:   $dto->systemPrompt,
        );

        $this->pdo->beginTransaction();
        try {
            $this->globalRepository->save($saveDto, 1);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'llm_config',
                entityId:    1,
                action:      'updated',
                oldValues:   $existing !== null ? [
                    'is_enabled'      => $existing->isEnabled,
                    'provider'        => $existing->provider->value,
                    'api_url'         => $existing->apiUrl,
                    'model_name'      => $existing->modelName,
                    'timeout_seconds' => $existing->timeoutSeconds,
                    'temperature'     => $existing->temperature,
                ] : null,
                newValues:   [
                    'is_enabled'      => $dto->isEnabled,
                    'provider'        => $dto->provider->value,
                    'api_url'         => $dto->apiUrl,
                    'model_name'      => $dto->modelName,
                    'timeout_seconds' => $dto->timeoutSeconds,
                    'temperature'     => $dto->temperature,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent
            ));

            $this->pdo->commit();
            return $this->getGlobalConfig();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateTaskConfig(
        UpdateAiTaskConfigDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/App'
    ): AiTaskConfiguration {
        if (trim($dto->modelName) === '') {
            throw new ValidationException(Translator::trans('ai.validation.task_model_name_required'));
        }

        if ($dto->temperature < 0.0 || $dto->temperature > 1.0) {
            throw new ValidationException(Translator::trans('ai.validation.temperature_range_task'));
        }

        if ($dto->maxTokens < 10 || $dto->maxTokens > 4096) {
            throw new ValidationException(Translator::trans('ai.validation.max_tokens_range'));
        }

        if ($dto->timeoutSeconds < 1 || $dto->timeoutSeconds > 30) {
            throw new ValidationException(Translator::trans('ai.validation.timeout_range'));
        }

        if (trim($dto->systemPrompt) === '') {
            throw new ValidationException(Translator::trans('ai.validation.system_prompt_required'));
        }

        $existing = $this->taskRepository->findByTask($dto->task);

        $this->pdo->beginTransaction();
        try {
            $this->taskRepository->save($dto);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'ai_task_config',
                entityId:    $existing?->id ?? 0,
                action:      'updated',
                oldValues:   $existing !== null ? [
                    'task'            => $existing->task->value,
                    'is_enabled'      => $existing->isEnabled,
                    'model_name'      => $existing->modelName,
                    'temperature'     => $existing->temperature,
                    'max_tokens'      => $existing->maxTokens,
                    'timeout_seconds' => $existing->timeoutSeconds,
                    'system_prompt'   => $existing->systemPrompt,
                ] : null,
                newValues:   [
                    'task'            => $dto->task->value,
                    'is_enabled'      => $dto->isEnabled,
                    'model_name'      => $dto->modelName,
                    'temperature'     => $dto->temperature,
                    'max_tokens'      => $dto->maxTokens,
                    'timeout_seconds' => $dto->timeoutSeconds,
                    'system_prompt'   => $dto->systemPrompt,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent
            ));

            $this->pdo->commit();
            return $this->getTaskConfig($dto->task) ?? throw new \RuntimeException(Translator::trans('ai.errors.task_config_load_failed'));
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function resetTaskPrompt(
        AiTask $task,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/App',
        ?string $locale = null
    ): AiTaskConfiguration {
        $existing = $this->getTaskConfig($task);
        if ($existing === null) {
            throw new ValidationException(Translator::trans('ai.errors.task_not_found', [], $locale));
        }

        $dto = new UpdateAiTaskConfigDto(
            task:           $task,
            isEnabled:      $existing->isEnabled,
            provider:       $existing->provider,
            apiUrl:         $existing->apiUrl,
            modelName:      $existing->modelName,
            temperature:    $existing->temperature,
            maxTokens:      $existing->maxTokens,
            timeoutSeconds: $existing->timeoutSeconds,
            systemPrompt:   self::getDefaultSystemPrompt($task, $locale),
        );

        return $this->updateTaskConfig($dto, $actorUserId, $ipAddress, $userAgent);
    }

    /**
     * @return list<AiModelDto>
     */
    public function listInstalledModels(): array
    {
        $global = $this->getGlobalConfig();
        return $this->llmClient->listAvailableModels(
            apiUrl:         $global->apiUrl,
            apiKey:         $global->apiKey,
            timeoutSeconds: min(3, $global->timeoutSeconds),
            provider:       $global->provider
        );
    }

    /**
     * @return array{success: bool, status: string, message: string}
     */
    public function testGlobalConnection(): array
    {
        $config = $this->getGlobalConfig();
        $res = $this->llmClient->testConnection(
            apiUrl:         $config->apiUrl,
            modelName:      $config->modelName,
            apiKey:         $config->apiKey,
            timeoutSeconds: $config->timeoutSeconds,
            provider:       $config->provider
        );

        $now = $this->clock->now();
        $this->globalRepository->updateTestResult(1, $now, $res['status'], $res['message']);

        return $res;
    }

    /**
     * Führt einen Testlauf für einen spezifischen Task aus.
     */
    public function testTask(AiTask $task, string $sampleInput, ?string $locale = null): AiTaskExecutionResultDto
    {
        $effectiveLocale = $locale ?? LocaleContext::current();
        $global = $this->getGlobalConfig();
        $taskConfig = $this->getTaskConfig($task);

        if ($taskConfig === null) {
            return new AiTaskExecutionResultDto(
                success:        false,
                textResult:     null,
                structuredData: null,
                modelUsed:      'none',
                durationMs:     0,
                error:          Translator::trans('ai.errors.task_config_missing', [], $effectiveLocale)
            );
        }

        $apiUrl = $taskConfig->apiUrl ?? $global->apiUrl;
        $apiKey = $global->apiKey;
        $isJson = ($task === AiTask::SMART_SEARCH || $task === AiTask::TICKET_TRIAGE || $task === AiTask::PROCUREMENT_DOC_ANALYSIS);
        $effectiveSystemPrompt = self::resolveEffectiveSystemPrompt($taskConfig->systemPrompt, $task, $effectiveLocale);

        return $this->llmClient->executePrompt(
            apiUrl:         $apiUrl,
            modelName:      $taskConfig->modelName,
            systemPrompt:   $effectiveSystemPrompt,
            userPrompt:     $sampleInput,
            temperature:    $taskConfig->temperature,
            maxTokens:      $taskConfig->maxTokens,
            timeoutSeconds: $taskConfig->timeoutSeconds,
            apiKey:         $apiKey,
            provider:       $taskConfig->provider,
            jsonFormat:     $isJson
        );
    }
}
