<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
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
            systemPrompt:   'Du bist ein ITIL-Klassifikationsassistent. Analysiere das Anliegen des Anwenders und gib prägnante Suchbegriffe und den ITIL-Typ (incident oder service_request) als kompaktes JSON im Format {"intent":"incident|service_request","keywords":["wort1","wort2"]} zurück.'
        );
        $this->globalRepository->save($defaultDto, 1);
        return $this->globalRepository->findConfig() ?? throw new \RuntimeException('Konnte Standard-LLM-Konfiguration nicht initialisieren.');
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
            throw new ValidationException('Die API-Adresse darf nicht leer sein.');
        }

        if (trim($dto->modelName) === '') {
            throw new ValidationException('Der Modellname darf nicht leer sein.');
        }

        if ($dto->timeoutSeconds < 1 || $dto->timeoutSeconds > 30) {
            throw new ValidationException('Der Timeout muss zwischen 1 und 30 Sekunden liegen.');
        }

        if ($dto->temperature < 0.0 || $dto->temperature > 2.0) {
            throw new ValidationException('Die Temperatur muss zwischen 0.00 und 2.00 liegen.');
        }

        $existing = $this->globalRepository->findConfig();

        \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl(
            url: trim($dto->apiUrl),
            allowPrivate: $dto->provider === \App\Enums\LlmProvider::OLLAMA,
            resolveDns: true,
            contextLabel: 'KI API-URL',
        );

        $effectiveApiKey = ($dto->apiKey !== null && trim($dto->apiKey) !== '') ? trim($dto->apiKey) : null;
        if ($effectiveApiKey === null && $existing !== null && $existing->apiKey !== null && $existing->apiKey !== '') {
            $oldUrl = parse_url($existing->apiUrl);
            $newUrl = parse_url(trim($dto->apiUrl));
            $sameEndpoint = strtolower((string) ($oldUrl['host'] ?? '')) === strtolower((string) ($newUrl['host'] ?? ''))
                && (int) ($oldUrl['port'] ?? 0) === (int) ($newUrl['port'] ?? 0)
                && !(strtolower((string) ($oldUrl['scheme'] ?? '')) === 'https' && strtolower((string) ($newUrl['scheme'] ?? '')) !== 'https');
            if (!$sameEndpoint) {
                throw new ValidationException('Bei Änderung der API-Adresse (Host/Port/Protokoll) muss ein API-Schlüssel aus Sicherheitsgründen neu eingegeben werden.');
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
            throw new ValidationException('Der Modellname für die Aufgabe darf nicht leer sein.');
        }

        if ($dto->temperature < 0.0 || $dto->temperature > 1.0) {
            throw new ValidationException('Die Temperatur muss zwischen 0.00 und 1.00 liegen.');
        }

        if ($dto->maxTokens < 10 || $dto->maxTokens > 4096) {
            throw new ValidationException('Das Token-Limit muss zwischen 10 und 4096 liegen.');
        }

        if ($dto->timeoutSeconds < 1 || $dto->timeoutSeconds > 30) {
            throw new ValidationException('Der Timeout muss zwischen 1 und 30 Sekunden liegen.');
        }

        if (trim($dto->systemPrompt) === '') {
            throw new ValidationException('Der System-Prompt darf nicht leer sein.');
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
            return $this->getTaskConfig($dto->task) ?? throw new \RuntimeException('Konnte Task-Konfiguration nicht laden.');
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
        string $userAgent = 'CLI/App'
    ): AiTaskConfiguration {
        $existing = $this->getTaskConfig($task);
        if ($existing === null) {
            throw new ValidationException('Aufgabe nicht gefunden.');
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
            systemPrompt:   $task->defaultSystemPrompt(),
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
    public function testTask(AiTask $task, string $sampleInput): AiTaskExecutionResultDto
    {
        $global = $this->getGlobalConfig();
        $taskConfig = $this->getTaskConfig($task);

        if ($taskConfig === null) {
            return new AiTaskExecutionResultDto(
                success:        false,
                textResult:     null,
                structuredData: null,
                modelUsed:      'none',
                durationMs:     0,
                error:          'Aufgaben-Konfiguration existiert nicht.'
            );
        }

        $apiUrl = $taskConfig->apiUrl ?? $global->apiUrl;
        $apiKey = $global->apiKey;
        $isJson = ($task === AiTask::SMART_SEARCH || $task === AiTask::TICKET_TRIAGE);

        return $this->llmClient->executePrompt(
            apiUrl:         $apiUrl,
            modelName:      $taskConfig->modelName,
            systemPrompt:   $taskConfig->systemPrompt,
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
