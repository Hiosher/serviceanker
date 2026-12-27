<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\AiModelDto;
use App\DTOs\AiTaskExecutionResultDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SmartSearchRequestDto;
use App\DTOs\UpdateAiTaskConfigDto;
use App\DTOs\UpdateLlmConfigDto;
use App\Enums\AiTask;
use App\Enums\LlmProvider;
use App\Enums\SystemModule;
use App\Exceptions\ValidationException;
use App\Models\AiTaskConfiguration;
use App\Models\KbArticle;
use App\Models\LlmConfiguration;
use App\Repositories\AiTaskConfigurationRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\KnowledgeBaseRepository;
use App\Repositories\LlmConfigurationRepository;
use App\Repositories\ServiceCatalogRepository;
use App\Services\AiConfigurationService;
use App\Services\AuditLoggerService;
use App\Services\Llm\OllamaClient;
use App\Services\ModuleManagementService;
use App\Services\SmartSearchService;
use DateTimeImmutable;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockAiPdo')) {
    final class MockAiPdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public bool $inTx = false;

        public function __construct() {}

        public function beginTransaction(): bool
        {
            $this->beginTransactionCalls++;
            $this->inTx = true;
            return true;
        }

        public function commit(): bool
        {
            $this->commitCalls++;
            $this->inTx = false;
            return true;
        }

        public function rollBack(): bool
        {
            $this->rollBackCalls++;
            $this->inTx = false;
            return true;
        }

        public function inTransaction(): bool
        {
            return $this->inTx;
        }
    }
}

final class ModularAiCoreAndTaskConfigurationTest
{
    private int $assertions = 0;

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    public function runAll(): void
    {
        $this->testSystemModuleAndAiTaskEnums();
        $this->testAiTaskConfigurationModel();
        $this->testAiTaskConfigurationRepository();
        $this->testAiConfigurationServiceCrudAndAudit();
        $this->testAiConfigurationServiceGracefulDegradation();
        $this->testOllamaClientModelListAndExecutePrompt();
        $this->testSmartSearchRespectsAiModuleAndTask();

        echo "✅ [OK] ModularAiCoreAndTaskConfigurationTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testSystemModuleAndAiTaskEnums(): void
    {
        $module = SystemModule::AI_ASSISTANT;
        $this->assert($module->value === 'ai_assistant', 'SystemModule::AI_ASSISTANT value ist ai_assistant');
        $this->assert($module->settingKey() === 'module.ai_assistant.enabled', 'SettingKey korrekt');
        $this->assert($module->envKey() === 'MODULE_AI_ASSISTANT_ENABLED', 'EnvKey korrekt');
        $this->assert($module->icon() === 'sparkles', 'Icon korrekt');
        $this->assert(str_contains($module->label(), 'Intelligenz'), 'Label enthält Intelligenz');

        $tasks = AiTask::cases();
        $this->assert(count($tasks) === 8, 'Exakt 8 Standard-AiTasks definiert');

        $expectedKeys = ['smart_search', 'ticket_reply', 'ticket_summary', 'ticket_triage', 'kb_draft', 'procurement_doc_analysis', 'vulnerability_advisory_summary', 'vulnerability_triage_draft'];
        foreach ($tasks as $t) {
            $this->assert(in_array($t->value, $expectedKeys, true), "AiTask {$t->value} ist erwartet");
            $this->assert(!empty($t->label()), "Label für {$t->value} nicht leer");
            $this->assert(!empty($t->description()), "Description für {$t->value} nicht leer");
            $this->assert(!empty($t->defaultModel()), "DefaultModel für {$t->value} nicht leer");
            $this->assert($t->defaultTemperature() >= 0.0 && $t->defaultTemperature() <= 1.0, "Temperatur im gültigen Bereich für {$t->value}");
            $this->assert($t->defaultMaxTokens() > 50, "MaxTokens > 50 für {$t->value}");
            $this->assert($t->defaultTimeoutSeconds() >= 1, "Timeout >= 1 für {$t->value}");
            $this->assert(!empty($t->defaultSystemPrompt()), "DefaultSystemPrompt nicht leer für {$t->value}");
            $this->assert(!empty($t->supportedVariables()), "SupportedVariables nicht leer für {$t->value}");
        }
    }

    private function testAiTaskConfigurationModel(): void
    {
        $row = [
            'id'              => 12,
            'task_key'        => 'ticket_reply',
            'is_enabled'      => 1,
            'provider'        => 'ollama',
            'api_url'         => 'http://ollama-host:11434',
            'model_name'      => 'mistral:7b',
            'temperature'     => '0.35',
            'max_tokens'      => 600,
            'timeout_seconds' => 4,
            'system_prompt'   => 'Antworte freundlich.',
            'created_at'      => '2026-10-27 10:00:00',
            'updated_at'      => '2026-10-27 10:00:00',
        ];

        $model = AiTaskConfiguration::fromDatabaseRow($row);
        $this->assert($model->id === 12, 'Model ID 12');
        $this->assert($model->task === AiTask::TICKET_REPLY, 'Model task ist TICKET_REPLY');
        $this->assert($model->isEnabled === true, 'isEnabled true');
        $this->assert($model->provider === LlmProvider::OLLAMA, 'Provider OLLAMA');
        $this->assert($model->apiUrl === 'http://ollama-host:11434', 'apiUrl gesetzt');
        $this->assert($model->modelName === 'mistral:7b', 'modelName mistral:7b');
        $this->assert($model->temperature === 0.35, 'temperature 0.35');
        $this->assert($model->maxTokens === 600, 'maxTokens 600');
        $this->assert($model->timeoutSeconds === 4, 'timeoutSeconds 4');
        $this->assert($model->systemPrompt === 'Antworte freundlich.', 'systemPrompt korrekt');
    }

    private function testAiTaskConfigurationRepository(): void
    {
        $mockStorage = [];
        $pdo = new class($mockStorage) extends PDO {
            /** @var array<string, array<string, mixed>> */
            public array $data = [];

            public function __construct(array &$storage)
            {
                $this->data = &$storage;
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                $rows = array_values($this->data);
                return $this->createMockStatement($rows);
            }

            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                $self = $this;
                $stmt = new class($self, $query) extends PDOStatement {
                    private $parent;
                    private string $sql;
                    private array $lastParams = [];

                    public function __construct($parent, string $sql)
                    {
                        $this->parent = $parent;
                        $this->sql = $sql;
                    }

                    public function execute(?array $params = null): bool
                    {
                        $this->lastParams = $params ?? [];

                        if (str_contains($this->sql, 'INSERT INTO `ai_task_configurations`') || str_contains($this->sql, 'UPDATE `ai_task_configurations`')) {
                            $key = (string) ($this->lastParams[':task_key'] ?? '');
                            $this->parent->data[$key] = [
                                'id'              => count($this->parent->data) + 1,
                                'task_key'        => $key,
                                'is_enabled'      => $this->lastParams[':is_enabled'] ?? 1,
                                'provider'        => $this->lastParams[':provider'] ?? 'ollama',
                                'api_url'         => $this->lastParams[':api_url'] ?? null,
                                'model_name'      => $this->lastParams[':model_name'] ?? 'test-model',
                                'temperature'     => $this->lastParams[':temperature'] ?? 0.2,
                                'max_tokens'      => $this->lastParams[':max_tokens'] ?? 300,
                                'timeout_seconds' => $this->lastParams[':timeout_seconds'] ?? 3,
                                'system_prompt'   => $this->lastParams[':system_prompt'] ?? 'test prompt',
                                'created_at'      => '2026-10-27 12:00:00',
                                'updated_at'      => '2026-10-27 12:00:00',
                            ];
                        }
                        return true;
                    }

                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                    {
                        if (str_contains($this->sql, 'WHERE `task_key` = :task_key')) {
                            $key = (string) ($this->lastParams[':task_key'] ?? '');
                            return $this->parent->data[$key] ?? false;
                        }
                        return false;
                    }

                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
                    {
                        return array_values($this->parent->data);
                    }
                };
                return $stmt;
            }

            private function createMockStatement(array $rows): PDOStatement
            {
                return new class($rows) extends PDOStatement {
                    private array $rows;
                    public function __construct(array $rows) { $this->rows = $rows; }
                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
                };
            }
        };

        $repo = new AiTaskConfigurationRepository($pdo);
        $repo->ensureDefaultTasksExist();

        $all = $repo->findAll();
        $this->assert(count($all) === count(AiTask::cases()), 'Nach ensureDefaultTasksExist alle Standard-Tasks in DB');

        $searchTask = $repo->findByTask(AiTask::SMART_SEARCH);
        $this->assert($searchTask !== null, 'SMART_SEARCH task existiert');
        $this->assert($searchTask->task === AiTask::SMART_SEARCH, 'Task Enum ist SMART_SEARCH');

        // Update task
        $dto = new UpdateAiTaskConfigDto(
            task:           AiTask::SMART_SEARCH,
            isEnabled:      false,
            provider:       LlmProvider::OLLAMA,
            apiUrl:         'http://custom:11434',
            modelName:      'phi-3',
            temperature:    0.01,
            maxTokens:      150,
            timeoutSeconds: 1,
            systemPrompt:   'Custom prompt',
        );
        $repo->save($dto);

        $updated = $repo->findByTask(AiTask::SMART_SEARCH);
        $this->assert($updated !== null, 'Updated Task existiert');
        $this->assert($updated->isEnabled === false, 'isEnabled wurde auf false aktualisiert');
        $this->assert($updated->modelName === 'phi-3', 'Modellname auf phi-3 geändert');
        $this->assert($updated->apiUrl === 'http://custom:11434', 'apiUrl geändert');
    }

    private function testAiConfigurationServiceCrudAndAudit(): void
    {
        $pdo = new MockAiPdo();
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-27 10:00:00');
            }
        };

        $recordedAudits = [];
        $mockAuditRepo = new class($recordedAudits) extends AuditLogRepository {
            private array $auditsRef;
            public function __construct(array &$ref) { $this->auditsRef = &$ref; }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAt): int {
                $this->auditsRef[] = $dto;
                return count($this->auditsRef);
            }
        };
        $auditLogger = new AuditLoggerService($mockAuditRepo, $clock);

        $taskConfigStorage = [];
        $taskRepo = new class($taskConfigStorage) extends AiTaskConfigurationRepository {
            public array $storage;
            public function __construct(array &$storage) { $this->storage = &$storage; }
            public function findAll(): array { return $this->storage; }
            public function findByTask(AiTask $task): ?AiTaskConfiguration {
                return $this->storage[$task->value] ?? null;
            }
            public function save(UpdateAiTaskConfigDto $dto): void {
                $this->storage[$dto->task->value] = new AiTaskConfiguration(
                    id: 1,
                    task: $dto->task,
                    isEnabled: $dto->isEnabled,
                    provider: $dto->provider,
                    apiUrl: $dto->apiUrl,
                    modelName: $dto->modelName,
                    temperature: $dto->temperature,
                    maxTokens: $dto->maxTokens,
                    timeoutSeconds: $dto->timeoutSeconds,
                    systemPrompt: $dto->systemPrompt,
                    createdAt: new DateTimeImmutable('2026-10-27 10:00:00'),
                    updatedAt: new DateTimeImmutable('2026-10-27 10:00:00')
                );
            }
            public function ensureDefaultTasksExist(): void {
                foreach (AiTask::cases() as $t) {
                    if (!isset($this->storage[$t->value])) {
                        $this->save(new UpdateAiTaskConfigDto(
                            task: $t,
                            isEnabled: true,
                            provider: LlmProvider::OLLAMA,
                            apiUrl: null,
                            modelName: $t->defaultModel(),
                            temperature: $t->defaultTemperature(),
                            maxTokens: $t->defaultMaxTokens(),
                            timeoutSeconds: $t->defaultTimeoutSeconds(),
                            systemPrompt: $t->defaultSystemPrompt()
                        ));
                    }
                }
            }
        };

        $globalConfig = new LlmConfiguration(
            id: 1,
            isEnabled: true,
            provider: LlmProvider::OLLAMA,
            apiUrl: 'http://localhost:11434',
            modelName: 'llama3.2',
            apiKey: null,
            timeoutSeconds: 2,
            temperature: 0.1,
            systemPrompt: 'global prompt',
            lastTestedAt: null,
            lastTestStatus: null,
            lastTestMessage: null,
            createdAt: new DateTimeImmutable('2026-10-27 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-10-27 10:00:00')
        );

        $globalRepo = new class($globalConfig) extends LlmConfigurationRepository {
            public LlmConfiguration $config;
            public function __construct(LlmConfiguration &$cfg) { $this->config = &$cfg; }
            public function findConfig(): ?LlmConfiguration { return $this->config; }
            public function save(UpdateLlmConfigDto $dto, int $id = 1): void {
                $this->config = new LlmConfiguration(
                    id: $id,
                    isEnabled: $dto->isEnabled,
                    provider: $dto->provider,
                    apiUrl: $dto->apiUrl,
                    modelName: $dto->modelName,
                    apiKey: $dto->apiKey,
                    timeoutSeconds: $dto->timeoutSeconds,
                    temperature: $dto->temperature,
                    systemPrompt: $dto->systemPrompt,
                    lastTestedAt: null,
                    lastTestStatus: null,
                    lastTestMessage: null,
                    createdAt: new DateTimeImmutable('2026-10-27 10:00:00'),
                    updatedAt: new DateTimeImmutable('2026-10-27 10:00:00')
                );
            }
            public function updateTestResult(int $id, DateTimeImmutable $testedAt, string $status, ?string $message): void {}
        };

        $moduleService = new class extends ModuleManagementService {
            public bool $aiEnabled = true;
            public function __construct() {}
            public function isEnabled(SystemModule|string $module): bool {
                if ($module === SystemModule::AI_ASSISTANT || $module === 'ai_assistant') {
                    return $this->aiEnabled;
                }
                return true;
            }
        };

        $llmClient = new OllamaClient();

        $service = new AiConfigurationService(
            pdo: $pdo,
            taskRepository: $taskRepo,
            globalRepository: $globalRepo,
            llmClient: $llmClient,
            auditLogger: $auditLogger,
            moduleService: $moduleService,
            clock: $clock
        );

        $this->assert($service->isAiModuleEnabled() === true, 'isAiModuleEnabled true');

        // Task Configuration speichern
        $dto = new UpdateAiTaskConfigDto(
            task:           AiTask::TICKET_REPLY,
            isEnabled:      true,
            provider:       LlmProvider::OLLAMA,
            apiUrl:         null,
            modelName:      'mistral:7b',
            temperature:    0.40,
            maxTokens:      800,
            timeoutSeconds: 5,
            systemPrompt:   'Schreibe besonders empathisch.',
        );

        $saved = $service->updateTaskConfig($dto, 1, '10.0.0.1', 'PHPUnit');
        $this->assert($saved->modelName === 'mistral:7b', 'Task-Modell gespeichert');
        $this->assert($saved->temperature === 0.40, 'Task-Temperatur gespeichert');
        $this->assert($pdo->commitCalls === 1, 'Transaktion committed');
        $this->assert(count($recordedAudits) === 1, 'AuditLog geschrieben');
        $this->assert($recordedAudits[0]->entityType === 'ai_task_config', 'AuditLog entityType ist ai_task_config');

        // Validation test
        try {
            $invalidDto = new UpdateAiTaskConfigDto(
                task: AiTask::TICKET_REPLY,
                isEnabled: true,
                provider: LlmProvider::OLLAMA,
                apiUrl: null,
                modelName: '', // Leer!
                temperature: 0.2,
                maxTokens: 500,
                timeoutSeconds: 3,
                systemPrompt: 'prompt'
            );
            $service->updateTaskConfig($invalidDto, 1);
            $this->assert(false, 'ValidationException erwartet bei leerem Modell');
        } catch (ValidationException) {
            $this->assert(true, 'ValidationException geworfen bei leerem Modell');
        }

        // Reset prompt
        $reset = $service->resetTaskPrompt(AiTask::TICKET_REPLY, 1);
        $this->assert($reset->systemPrompt === AiTask::TICKET_REPLY->defaultSystemPrompt(), 'Prompt auf default zurückgesetzt');
    }

    private function testAiConfigurationServiceGracefulDegradation(): void
    {
        $pdo = new MockAiPdo();
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable { return new DateTimeImmutable(); }
        };

        $dummyAuditRepo = new class extends AuditLogRepository {
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAt): int { return 1; }
        };
        $auditLogger = new AuditLoggerService($dummyAuditRepo, $clock);

        $taskStorage = [
            'ticket_reply' => new AiTaskConfiguration(
                id: 1,
                task: AiTask::TICKET_REPLY,
                isEnabled: false, // Task deaktiviert!
                provider: LlmProvider::OLLAMA,
                apiUrl: null,
                modelName: 'mistral',
                temperature: 0.3,
                maxTokens: 500,
                timeoutSeconds: 3,
                systemPrompt: 'prompt',
                createdAt: new DateTimeImmutable(),
                updatedAt: new DateTimeImmutable()
            ),
            'smart_search' => new AiTaskConfiguration(
                id: 2,
                task: AiTask::SMART_SEARCH,
                isEnabled: true,
                provider: LlmProvider::OLLAMA,
                apiUrl: null,
                modelName: 'llama3.2',
                temperature: 0.05,
                maxTokens: 200,
                timeoutSeconds: 2,
                systemPrompt: 'prompt',
                createdAt: new DateTimeImmutable(),
                updatedAt: new DateTimeImmutable()
            )
        ];

        $taskRepo = new class($taskStorage) extends AiTaskConfigurationRepository {
            public array $data;
            public function __construct(array &$data) { $this->data = &$data; }
            public function findByTask(AiTask $task): ?AiTaskConfiguration { return $this->data[$task->value] ?? null; }
            public function ensureDefaultTasksExist(): void {}
            public function findAll(): array { return $this->data; }
        };

        $globalCfg = new LlmConfiguration(
            id: 1, isEnabled: true, provider: LlmProvider::OLLAMA, apiUrl: 'http://localhost', modelName: 'llama3.2',
            apiKey: null, timeoutSeconds: 2, temperature: 0.1, systemPrompt: null, lastTestedAt: null, lastTestStatus: null,
            lastTestMessage: null, createdAt: new DateTimeImmutable(), updatedAt: new DateTimeImmutable()
        );
        $globalRepo = new class($globalCfg) extends LlmConfigurationRepository {
            public LlmConfiguration $cfg;
            public function __construct(LlmConfiguration &$c) { $this->cfg = &$c; }
            public function findConfig(): ?LlmConfiguration { return $this->cfg; }
        };

        $moduleService = new class extends ModuleManagementService {
            public bool $enabled = true;
            public function __construct() {}
            public function isEnabled(SystemModule|string $module): bool { return $this->enabled; }
        };

        $service = new AiConfigurationService(
            $pdo, $taskRepo, $globalRepo, new OllamaClient(), $auditLogger, $moduleService, $clock
        );

        // Fall 1: Modul ist aktiv, aber Task ticket_reply ist deaktiviert -> liefert null
        $activeTask = $service->getActiveTaskConfig(AiTask::TICKET_REPLY);
        $this->assert($activeTask === null, 'Deaktivierter Task liefert getActiveTaskConfig == null');

        // Fall 2: Modul ist aktiv und Task smart_search ist aktiv -> liefert Config
        $activeSearch = $service->getActiveTaskConfig(AiTask::SMART_SEARCH);
        $this->assert($activeSearch !== null, 'Aktiver Task liefert Config');

        // Fall 3: Gesamtes KI-Modul wird deaktiviert -> liefert für ALLE Tasks null (Graceful Degradation)
        $moduleService->enabled = false;
        $this->assert($service->isAiModuleEnabled() === false, 'isAiModuleEnabled ist false');
        $this->assert($service->getActiveTaskConfig(AiTask::SMART_SEARCH) === null, 'Bei inaktivem Modul liefert SMART_SEARCH null');
        $this->assert($service->getActiveTaskConfig(AiTask::TICKET_REPLY) === null, 'Bei inaktivem Modul liefert TICKET_REPLY null');
    }

    private function testOllamaClientModelListAndExecutePrompt(): void
    {
        // 1. Mock Transport für Model-Listing (/api/tags)
        $mockTransport = function(string $method, string $url, array $headers, ?string $payload, int $timeout): array {
            if (str_ends_with($url, '/api/tags')) {
                return [
                    'code'  => 200,
                    'body'  => json_encode([
                        'models' => [
                            ['name' => 'llama3.2:1b', 'size' => 1300000000, 'modified_at' => '2026-10-27T08:00:00Z'],
                            ['name' => 'mistral:7b', 'size' => 4500000000, 'modified_at' => '2026-10-26T12:00:00Z'],
                        ]
                    ]),
                    'error' => null
                ];
            }

            if (str_ends_with($url, '/api/chat')) {
                return [
                    'code'  => 200,
                    'body'  => json_encode([
                        'message' => [
                            'content' => 'Sehr geehrte Damen und Herren, wir prüfen Ihr Anliegen bezüglich des Druckers.'
                        ]
                    ]),
                    'error' => null
                ];
            }

            return ['code' => 404, 'body' => '', 'error' => 'Not Found'];
        };

        $client = new OllamaClient($mockTransport);

        // Model List Test
        $models = $client->listAvailableModels('http://localhost:11434');
        $this->assert(count($models) === 2, '2 Modelle über /api/tags ermittelt');
        $this->assert($models[0]->name === 'llama3.2:1b', 'Modell 1 Name');
        $this->assert(str_contains((string) $models[0]->size, 'GB'), 'Modell 1 Dateigröße formatiert');

        // Prompt Execution Test
        $result = $client->executePrompt(
            apiUrl: 'http://localhost:11434',
            modelName: 'mistral:7b',
            systemPrompt: 'System Prompt',
            userPrompt: 'Drucker reagiert nicht',
            temperature: 0.3,
            maxTokens: 500,
            timeoutSeconds: 3
        );

        $this->assert($result->success === true, 'executePrompt erfolgreich');
        $this->assert(str_contains((string) $result->textResult, 'Sehr geehrte Damen'), 'executePrompt Antwort erhalten');
        $this->assert($result->modelUsed === 'mistral:7b', 'Modellname im Result');
        $this->assert($result->durationMs >= 0, 'durationMs erfasst');
    }

    private function testSmartSearchRespectsAiModuleAndTask(): void
    {
        $kbRepo = new class extends KnowledgeBaseRepository {
            public function __construct() {}
            public function searchWithKeywords(string $query, array $keywords = [], int $limit = 5, bool $onlyPublic = true): array {
                return [];
            }
        };

        $catalogRepo = new class extends ServiceCatalogRepository {
            public function __construct() {}
            public function searchWithKeywords(string $query, array $keywords = [], ?int $serviceCenterId = null, int $limit = 5, bool $onlyPublic = true, ?array $allowedServiceCenterIds = null): array {
                return [];
            }
        };

        $config = new LlmConfiguration(
            id: 1, isEnabled: true, provider: LlmProvider::OLLAMA, apiUrl: 'http://localhost', modelName: 'llama3.2',
            apiKey: null, timeoutSeconds: 2, temperature: 0.1, systemPrompt: null, lastTestedAt: null, lastTestStatus: null,
            lastTestMessage: null, createdAt: new DateTimeImmutable(), updatedAt: new DateTimeImmutable()
        );

        $configRepo = new class($config) extends LlmConfigurationRepository {
            private LlmConfiguration $c;
            public function __construct(LlmConfiguration $c) { $this->c = $c; }
            public function findConfig(): ?LlmConfiguration { return $this->c; }
        };

        $clientCalls = 0;
        $mockTransport = function(string $method, string $url, array $headers, ?string $payload, int $timeout) use (&$clientCalls): array {
            $clientCalls++;
            return [
                'code' => 200,
                'body' => json_encode([
                    'message' => [
                        'content' => json_encode(['intent' => 'incident', 'keywords' => ['drucker', 'papierstau']])
                    ]
                ]),
                'error' => null
            ];
        };
        $mockClient = new OllamaClient($mockTransport);

        $moduleService = new class extends ModuleManagementService {
            public bool $active = false;
            public function __construct() {}
            public function isEnabled(SystemModule|string $module): bool { return $this->active; }
        };

        // Fall 1: AI Module inaktiv -> SmartSearch ruft LLM Client gar nicht auf!
        $searchService = new SmartSearchService(
            kbRepository: $kbRepo,
            catalogRepository: $catalogRepo,
            llmConfigRepository: $configRepo,
            llmClient: $mockClient,
            moduleService: $moduleService
        );

        $res1 = $searchService->search(new SmartSearchRequestDto(query: 'Mein Drucker piept laut'));
        $this->assert($clientCalls === 0, 'Bei inaktivem AI-Modul wird LLM nicht aufgerufen');
        $this->assert($res1->llmEnhanced === false, 'llmEnhanced ist false');

        // Fall 2: AI Module aktiv -> LLM Client wird gerufen
        $moduleService->active = true;
        $res2 = $searchService->search(new SmartSearchRequestDto(query: 'Mein Drucker piept laut'));
        $this->assert($clientCalls === 1, 'Bei aktivem AI-Modul wird LLM aufgerufen');
        $this->assert($res2->llmEnhanced === true, 'llmEnhanced ist true');
        $this->assert($res2->detectedIntent === 'incident', 'Intent erkannt');
    }
}

(new ModularAiCoreAndTaskConfigurationTest())->runAll();
