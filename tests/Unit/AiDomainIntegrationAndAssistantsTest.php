<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\AiKbDraftResponseDto;
use App\DTOs\AiReplySuggestionRequestDto;
use App\DTOs\AiReplySuggestionResponseDto;
use App\DTOs\AiSummaryResponseDto;
use App\DTOs\AiTaskExecutionResultDto;
use App\DTOs\AiTriageResponseDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SendTicketEmailDto;
use App\DTOs\SmartSearchRequestDto;
use App\DTOs\UpdateAiTaskConfigDto;
use App\Enums\AiTask;
use App\Enums\EmailRecipientType;
use App\Enums\Impact;
use App\Enums\LlmProvider;
use App\Enums\Priority;
use App\Enums\SystemModule;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Models\AiTaskConfiguration;
use App\Models\LlmConfiguration;
use App\Models\ServiceCenter;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Repositories\AiTaskConfigurationRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\KnowledgeBaseRepository;
use App\Repositories\LlmConfigurationRepository;
use App\Repositories\ServiceCatalogRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\TicketRepository;
use App\Services\AiConfigurationService;
use App\Services\AuditLoggerService;
use App\Services\Llm\OllamaClient;
use App\Services\ModuleManagementService;
use App\Services\SmartSearchService;
use App\Services\TicketAiAssistantService;
use App\Services\TicketEmailService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockAiAssistantPdo')) {
    final class MockAiAssistantPdo extends PDO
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

if (!class_exists('Tests\Unit\MockAiClock')) {
    final class MockAiClock implements ClockInterface
    {
        public function __construct(private DateTimeImmutable $now) {}
        public function now(): DateTimeImmutable { return $this->now; }
        public function setNow(DateTimeImmutable $now): void { $this->now = $now; }
    }
}

final class AiDomainIntegrationAndAssistantsTest
{
    private int $assertions = 0;

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    public function run(): void
    {
        $this->testSanitizeContextPiiMasking();
        $this->testIsAiAllowedForTicket();
        $this->testSuggestReplyWorkflow();
        $this->testSummarizeTicketWithCachingAndOutdated();
        $this->testSuggestTriageAndApplyTriage();
        $this->testDraftKnowledgeArticle();
        $this->testSmartSearchServiceWithCenterGovernance();
        $this->testUiAvailabilityForTicketAndProcurement();

        echo "✅ [OK] AiDomainIntegrationAndAssistantsTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function createSampleTicket(int $id = 1, int $serviceCenterId = 1, ?string $resolution = null): Ticket
    {
        $now = new DateTimeImmutable('2026-10-27 12:00:00');
        return new Ticket(
            id:                  $id,
            ticketNumber:        'INC#2026-10-27-001',
            type:                TicketType::INCIDENT,
            catalogItemId:       null,
            catalogItemName:     null,
            requesterId:         10,
            requesterName:       'Max Mustermann',
            requesterDepartment: 'Vertrieb',
            assignedAgentId:     2,
            assignedAgentName:   'Agent Schmidt',
            masterTicketId:      null,
            title:               'VPN-Verbindung bricht ab',
            description:         'Seit heute morgen trennt sich mein VPN alle 5 Minuten. Fehlermeldung: TLS handshake failed.',
            category:            'Netzwerk',
            status:              $resolution !== null ? TicketStatus::RESOLVED : TicketStatus::IN_PROGRESS,
            impact:              Impact::HIGH,
            urgency:             Urgency::HIGH,
            priority:            Priority::P2_HIGH,
            customFields:        null,
            resolutionSummary:   $resolution,
            version:             1,
            resolvedAt:          $resolution !== null ? $now : null,
            closedAt:            null,
            createdAt:           $now->modify('-2 hours'),
            updatedAt:           $now->modify('-1 hour'),
            slaProfileId:        1,
            serviceCenterId:     $serviceCenterId,
            lastActivityAt:      $now->modify('-30 minutes'),
        );
    }

    private function testSanitizeContextPiiMasking(): void
    {
        $pdo = new MockAiAssistantPdo();
        $clock = new MockAiClock(new DateTimeImmutable('2026-10-27 12:00:00'));

        $aiConfigRepo = new class($pdo) extends AiTaskConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
        };
        $globalRepo = new class($pdo) extends LlmConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findConfig(): ?LlmConfiguration {
                return LlmConfiguration::fromDatabaseRow([
                    'id' => 1,
                    'is_enabled' => 1,
                    'provider' => 'ollama',
                    'api_url' => 'http://localhost:11434',
                    'model_name' => 'llama3.2',
                ]);
            }
        };
        $auditRepo = new class($pdo) extends AuditLogRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
        };
        $auditLogger = new AuditLoggerService($auditRepo, $clock);
        $moduleService = new class($pdo) extends ModuleManagementService {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };

        $llmClient = new OllamaClient();
        $aiConfigService = new AiConfigurationService($pdo, $aiConfigRepo, $globalRepo, $llmClient, $auditLogger, $moduleService, $clock);

        $ticketRepo = new class($pdo) extends TicketRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
        };
        $scRepo = new class($pdo) extends ServiceCenterRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
        };

        $service = new TicketAiAssistantService($aiConfigService, $ticketRepo, $scRepo, $auditLogger, $clock, $llmClient, $pdo);

        $input = "Hallo Max (max.mustermann@firma.de). Mein Server hat IP 192.168.1.100 und Telefon +49 171 1234567.";
        $sanitized = $service->sanitizeContext($input);

        $this->assert(!str_contains($sanitized, 'max.mustermann@firma.de'), "E-Mail muss maskiert werden");
        $this->assert(str_contains($sanitized, '[E-Mail-Adresse maskiert]'), "E-Mail-Maskierungsplatzhalter muss vorhanden sein");
        $this->assert(!str_contains($sanitized, '192.168.1.100'), "IP muss maskiert werden");
        $this->assert(str_contains($sanitized, '[IP-Adresse maskiert]'), "IP-Maskierungsplatzhalter muss vorhanden sein");
        $this->assert(!str_contains($sanitized, '+49 171 1234567'), "Telefon muss maskiert werden");
        $this->assert(str_contains($sanitized, '[Telefonnummer maskiert]'), "Telefon-Maskierungsplatzhalter muss vorhanden sein");
    }

    private function testIsAiAllowedForTicket(): void
    {
        $pdo = new MockAiAssistantPdo();
        $clock = new MockAiClock(new DateTimeImmutable('2026-10-27 12:00:00'));

        $globalRepo = new class($pdo) extends LlmConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findConfig(): ?LlmConfiguration {
                return LlmConfiguration::fromDatabaseRow([
                    'id' => 1,
                    'is_enabled' => 1,
                    'provider' => 'ollama',
                    'api_url' => 'http://localhost:11434',
                    'model_name' => 'llama3.2',
                ]);
            }
        };
        $aiConfigRepo = new class($pdo) extends AiTaskConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
        };
        $llmClient = new OllamaClient();

        $auditLogger = new AuditLoggerService(new class($pdo) extends AuditLogRepository { public function __construct(PDO $p) { parent::__construct($p); } }, $clock);

        // Testfall 1: Modulverwaltung sperrt KI global
        $moduleService = new class($pdo) extends ModuleManagementService {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function isEnabled(SystemModule|string $module): bool { return false; }
        };
        $aiConfigService = new AiConfigurationService($pdo, $aiConfigRepo, $globalRepo, $llmClient, $auditLogger, $moduleService, $clock);

        $ticket = $this->createSampleTicket(1, 1);
        $ticketRepo = new class($pdo, $ticket) extends TicketRepository {
            public function __construct(PDO $p, private Ticket $t) { parent::__construct($p); }
            public function findById(int $id): ?Ticket { return $this->t; }
        };
        $scRepo = new class($pdo) extends ServiceCenterRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findById(int $id): ?ServiceCenter {
                return new ServiceCenter(id: $id, slug: 'it', codePrefix: 'IT', name: 'IT Support', aiEnabled: true);
            }
        };

        $svc = new TicketAiAssistantService($aiConfigService, $ticketRepo, $scRepo, $auditLogger, $clock, $llmClient, $pdo);
        $this->assert(!$svc->isAiAllowedForTicket(1), "Darf nicht erlaubt sein, wenn KI-Modul global deaktiviert ist");

        // Testfall 2: Service-Center hat aiEnabled = false (z.B. HR-Datenschutz)
        $moduleServiceActive = new class($pdo) extends ModuleManagementService {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };
        $aiConfigServiceActive = new AiConfigurationService($pdo, $aiConfigRepo, $globalRepo, $llmClient, $auditLogger, $moduleServiceActive, $clock);

        $scRepoHr = new class($pdo) extends ServiceCenterRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findById(int $id): ?ServiceCenter {
                return new ServiceCenter(id: $id, slug: 'hr', codePrefix: 'HR', name: 'Personalabteilung', aiEnabled: false);
            }
        };
        $svcHr = new TicketAiAssistantService($aiConfigServiceActive, $ticketRepo, $scRepoHr, $auditLogger, $clock, $llmClient, $pdo);
        $this->assert(!$svcHr->isAiAllowedForTicket(1), "Darf nicht erlaubt sein, wenn Service-Center ai_enabled = false hat (Leitplanke 6)");

        // Testfall 3: Alles aktiv
        $scRepoIt = new class($pdo) extends ServiceCenterRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findById(int $id): ?ServiceCenter {
                return new ServiceCenter(id: $id, slug: 'it', codePrefix: 'IT', name: 'IT Support', aiEnabled: true);
            }
        };
        $svcOk = new TicketAiAssistantService($aiConfigServiceActive, $ticketRepo, $scRepoIt, $auditLogger, $clock, $llmClient, $pdo);
        $this->assert($svcOk->isAiAllowedForTicket(1), "Muss erlaubt sein, wenn Modul und Service-Center aktiv sind");
    }

    private function testSuggestReplyWorkflow(): void
    {
        $pdo = new MockAiAssistantPdo();
        $clock = new MockAiClock(new DateTimeImmutable('2026-10-27 12:00:00'));

        $globalRepo = new class($pdo) extends LlmConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findConfig(): ?LlmConfiguration {
                return LlmConfiguration::fromDatabaseRow([
                    'id' => 1,
                    'is_enabled' => 1,
                    'provider' => 'ollama',
                    'api_url' => 'http://localhost:11434',
                    'model_name' => 'llama3.2',
                ]);
            }
        };
        $aiConfigRepo = new class($pdo) extends AiTaskConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function ensureDefaultTasksExist(): void {}
            public function findByTask(AiTask $t): ?AiTaskConfiguration {
                return new AiTaskConfiguration(
                    id: 1,
                    task: AiTask::TICKET_REPLY,
                    isEnabled: true,
                    provider: LlmProvider::OLLAMA,
                    apiUrl: null,
                    modelName: 'mistral:latest',
                    temperature: 0.35,
                    maxTokens: 500,
                    timeoutSeconds: 3,
                    systemPrompt: 'Du bist Support-Mitarbeiter. Antworte freundlich.',
                    createdAt: new DateTimeImmutable('2026-10-27 10:00:00'),
                    updatedAt: new DateTimeImmutable('2026-10-27 10:00:00'),
                );
            }
        };

        $capturedPayload = null;
        $mockTransport = function(string $method, string $url, array $headers, ?string $payload, int $timeout) use (&$capturedPayload): array {
            $capturedPayload = $payload;
            return [
                'code' => 200,
                'body' => json_encode([
                    'message' => [
                        'content' => "Guten Tag Herr Mustermann,\n\nwir haben das VPN-Gateway neugestartet. Bitte testen Sie die Verbindung erneut."
                    ]
                ]),
                'error' => null
            ];
        };
        $llmClient = new OllamaClient($mockTransport);

        $auditLogger = new AuditLoggerService(new class($pdo) extends AuditLogRepository { public function __construct(PDO $p) { parent::__construct($p); } }, $clock);
        $moduleService = new class($pdo) extends ModuleManagementService {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };

        $aiConfigService = new AiConfigurationService($pdo, $aiConfigRepo, $globalRepo, $llmClient, $auditLogger, $moduleService, $clock);
        $ticket = $this->createSampleTicket(1, 1);
        $ticketRepo = new class($pdo, $ticket) extends TicketRepository {
            public function __construct(PDO $p, private Ticket $t) { parent::__construct($p); }
            public function findById(int $id): ?Ticket { return $this->t; }
            public function findCommentsByTicketId(int $ticketId, bool $includeInternal = true): array {
                return [
                    new TicketComment(id: 1, ticketId: 1, authorId: 10, authorName: 'Max Mustermann', authorRole: UserRole::REQUESTER, body: 'Fehler tritt erneut auf.', isInternal: false, createdAt: new DateTimeImmutable('2026-10-27 11:30:00')),
                ];
            }
        };
        $scRepo = new class($pdo) extends ServiceCenterRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findById(int $id): ?ServiceCenter {
                return new ServiceCenter(id: $id, slug: 'it', codePrefix: 'IT', name: 'IT Support', aiEnabled: true);
            }
        };
        $auditLogger = new AuditLoggerService(new class($pdo) extends AuditLogRepository { public function __construct(PDO $p) { parent::__construct($p); } }, $clock);

        $service = new TicketAiAssistantService($aiConfigService, $ticketRepo, $scRepo, $auditLogger, $clock, $llmClient, $pdo);

        $dto = new AiReplySuggestionRequestDto(ticketId: 1, intentPreset: 'solution', customNote: 'Gateway-Neustart durchgeführt');
        $res = $service->suggestReply($dto, 2);

        $this->assert($res->success, "Antwortvorschlag muss erfolgreich sein");
        $this->assert(str_contains($res->suggestedText, 'VPN-Gateway neugestartet'), "Generierter Text muss enthalten sein");
        $this->assert($res->modelUsed === 'mistral:latest', "Konfiguriertes Task-Modell muss verwendet werden");
        $this->assert($capturedPayload !== null, "Payload muss gesendet worden sein");
        $this->assert(str_contains($capturedPayload, '<ticket_context>'), "Prompt muss Delimiter-Isolation nutzen (Leitplanke 4)");
        $this->assert(str_contains($capturedPayload, 'Gateway-Neustart durchgeführt'), "Custom-Note muss im Prompt enthalten sein");
    }

    private function testSummarizeTicketWithCachingAndOutdated(): void
    {
        $pdo = new MockAiAssistantPdo();
        $clock = new MockAiClock(new DateTimeImmutable('2026-10-27 12:00:00'));

        $globalRepo = new class($pdo) extends LlmConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findConfig(): ?LlmConfiguration {
                return LlmConfiguration::fromDatabaseRow([
                    'id' => 1,
                    'is_enabled' => 1,
                    'provider' => 'ollama',
                    'api_url' => 'http://localhost:11434',
                    'model_name' => 'llama3.2',
                ]);
            }
        };
        $aiConfigRepo = new class($pdo) extends AiTaskConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function ensureDefaultTasksExist(): void {}
            public function findByTask(AiTask $t): ?AiTaskConfiguration {
                return new AiTaskConfiguration(
                    id: 2,
                    task: AiTask::TICKET_SUMMARY,
                    isEnabled: true,
                    provider: LlmProvider::OLLAMA,
                    apiUrl: null,
                    modelName: 'llama3.2:latest',
                    temperature: 0.20,
                    maxTokens: 300,
                    timeoutSeconds: 3,
                    systemPrompt: 'Fasse in 3 Punkten zusammen.',
                    createdAt: new DateTimeImmutable('2026-10-27 10:00:00'),
                    updatedAt: new DateTimeImmutable('2026-10-27 10:00:00'),
                );
            }
        };

        $callCount = 0;
        $mockTransport = function(string $method, string $url, array $headers, ?string $payload, int $timeout) use (&$callCount): array {
            $callCount++;
            return [
                'code' => 200,
                'body' => json_encode([
                    'message' => [
                        'content' => "1. Kernproblem: VPN bricht ab.\n2. Maßnahme: Zertifikate geprüft.\n3. Stand: Warten auf Kundenreaktion."
                    ]
                ]),
                'error' => null
            ];
        };
        $llmClient = new OllamaClient($mockTransport);

        $auditLogger = new AuditLoggerService(new class($pdo) extends AuditLogRepository { public function __construct(PDO $p) { parent::__construct($p); } }, $clock);
        $moduleService = new class($pdo) extends ModuleManagementService {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };

        $aiConfigService = new AiConfigurationService($pdo, $aiConfigRepo, $globalRepo, $llmClient, $auditLogger, $moduleService, $clock);

        // Ticket mit gecachter Zusammenfassung, die älter ist als lastActivityAt
        $cachedTicket = new Ticket(
            id: 1,
            ticketNumber: 'INC#1',
            type: TicketType::INCIDENT,
            catalogItemId: null,
            catalogItemName: null,
            requesterId: 1,
            requesterName: 'Max',
            requesterDepartment: null,
            assignedAgentId: 2,
            assignedAgentName: 'Agent',
            masterTicketId: null,
            title: 'VPN Abbrüche',
            description: 'Fehlerbeschreibung',
            category: 'Netzwerk',
            status: TicketStatus::IN_PROGRESS,
            impact: Impact::HIGH,
            urgency: Urgency::HIGH,
            priority: Priority::P2_HIGH,
            customFields: null,
            resolutionSummary: null,
            version: 1,
            resolvedAt: null,
            closedAt: null,
            createdAt: new DateTimeImmutable('2026-10-27 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-10-27 11:30:00'),
            serviceCenterId: 1,
            lastActivityAt: new DateTimeImmutable('2026-10-27 11:30:00'),
            aiSummary: 'Alte gecachte Zusammenfassung',
            aiSummaryGeneratedAt: new DateTimeImmutable('2026-10-27 11:00:00'),
        );

        $savedSummary = null;
        $ticketRepo = new class($pdo, $cachedTicket, $savedSummary) extends TicketRepository {
            public function __construct(PDO $p, private Ticket $t, public ?string &$savedSummary) { parent::__construct($p); }
            public function findById(int $id): ?Ticket { return $this->t; }
            public function findCommentsByTicketId(int $ticketId, bool $includeInternal = true): array { return []; }
            public function updateAiSummary(int $ticketId, ?string $summary, ?DateTimeImmutable $generatedAt): void {
                $this->savedSummary = $summary;
            }
        };

        $scRepo = new class($pdo) extends ServiceCenterRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findById(int $id): ?ServiceCenter {
                return new ServiceCenter(id: $id, slug: 'it', codePrefix: 'IT', name: 'IT Support', aiEnabled: true);
            }
        };
        $auditLogger = new AuditLoggerService(new class($pdo) extends AuditLogRepository { public function __construct(PDO $p) { parent::__construct($p); } }, $clock);

        $svc = new TicketAiAssistantService($aiConfigService, $ticketRepo, $scRepo, $auditLogger, $clock, $llmClient, $pdo);

        // 1. Ohne Force-Refresh: Liefert gecachte Zusammenfassung und meldet isOutdated = true
        $cachedRes = $svc->summarizeTicket(1, 2, forceRefresh: false);
        $this->assert($cachedRes->success, "Gecachter Abruf muss erfolgreich sein");
        $this->assert($cachedRes->isCached, "Muss als gecacht markiert sein");
        $this->assert($cachedRes->isOutdated, "Muss als veraltet markiert sein, da Aktivität nach Zusammenfassung stattfand");
        $this->assert($cachedRes->summary === 'Alte gecachte Zusammenfassung', "Muss gecachten Text liefern");
        $this->assert($callCount === 0, "LLM darf bei Cache-Hit nicht aufgerufen werden");

        // 2. Mit Force-Refresh: Ruft LLM auf und speichert neue Zusammenfassung
        $freshRes = $svc->summarizeTicket(1, 2, forceRefresh: true);
        $this->assert($freshRes->success, "Neugenerierung muss erfolgreich sein");
        $this->assert(!$freshRes->isCached, "Darf nicht als gecacht markiert sein");
        $this->assert(str_contains($freshRes->summary, '1. Kernproblem: VPN bricht ab.'), "Muss neue 3-Punkte-Zusammenfassung enthalten");
        $this->assert($callCount === 1, "LLM muss bei Force-Refresh genau einmal aufgerufen worden sein");
        $this->assert($savedSummary !== null && str_contains($savedSummary, 'Kernproblem'), "Neue Zusammenfassung muss in DB persistiert werden");
    }

    private function testSuggestTriageAndApplyTriage(): void
    {
        $pdo = new MockAiAssistantPdo();
        $clock = new MockAiClock(new DateTimeImmutable('2026-10-27 12:00:00'));

        $globalRepo = new class($pdo) extends LlmConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findConfig(): ?LlmConfiguration {
                return LlmConfiguration::fromDatabaseRow([
                    'id' => 1,
                    'is_enabled' => 1,
                    'provider' => 'ollama',
                    'api_url' => 'http://localhost:11434',
                    'model_name' => 'llama3.2',
                ]);
            }
        };
        $aiConfigRepo = new class($pdo) extends AiTaskConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function ensureDefaultTasksExist(): void {}
            public function findByTask(AiTask $t): ?AiTaskConfiguration {
                return new AiTaskConfiguration(
                    id: 3,
                    task: AiTask::TICKET_TRIAGE,
                    isEnabled: true,
                    provider: LlmProvider::OLLAMA,
                    apiUrl: null,
                    modelName: 'llama3.2:latest',
                    temperature: 0.10,
                    maxTokens: 250,
                    timeoutSeconds: 2,
                    systemPrompt: 'Gib JSON zurück.',
                    createdAt: new DateTimeImmutable('2026-10-27 10:00:00'),
                    updatedAt: new DateTimeImmutable('2026-10-27 10:00:00'),
                );
            }
        };

        $mockTransport = function(string $method, string $url, array $headers, ?string $payload, int $timeout): array {
            return [
                'code' => 200,
                'body' => json_encode([
                    'message' => [
                        'content' => '{"ticket_type":"incident","priority":"high","suggested_category":"Netzwerk / VPN","reasoning":"Wiederholte VPN-Abbrüche deuten auf Störung im Gateway hin."}'
                    ]
                ]),
                'error' => null
            ];
        };
        $llmClient = new OllamaClient($mockTransport);

        $auditLogger = new AuditLoggerService(new class($pdo) extends AuditLogRepository { public function __construct(PDO $p) { parent::__construct($p); } }, $clock);
        $moduleService = new class($pdo) extends ModuleManagementService {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };

        $aiConfigService = new AiConfigurationService($pdo, $aiConfigRepo, $globalRepo, $llmClient, $auditLogger, $moduleService, $clock);
        $ticket = $this->createSampleTicket(1, 1);

        $triageApplied = false;
        $ticketRepo = new class($pdo, $ticket, $triageApplied) extends TicketRepository {
            public function __construct(PDO $p, private Ticket $t, public bool &$triageApplied) { parent::__construct($p); }
            public function findById(int $id): ?Ticket { return $this->t; }
            public function updateTriage(int $ticketId, ?TicketType $type, ?Priority $priority, ?string $category, int $expectedVersion, DateTimeImmutable $nowUtc): bool {
                $this->triageApplied = true;
                return true;
            }
        };

        $scRepo = new class($pdo) extends ServiceCenterRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findById(int $id): ?ServiceCenter {
                return new ServiceCenter(id: $id, slug: 'it', codePrefix: 'IT', name: 'IT Support', aiEnabled: true);
            }
        };

        $loggedAudit = null;
        $auditRepo = new class($pdo, $loggedAudit) extends AuditLogRepository {
            public function __construct(PDO $p, public ?RecordAuditLogDto &$loggedAudit) { parent::__construct($p); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int {
                $this->loggedAudit = $dto;
                return 42;
            }
        };
        $auditLogger = new AuditLoggerService($auditRepo, $clock);

        $svc = new TicketAiAssistantService($aiConfigService, $ticketRepo, $scRepo, $auditLogger, $clock, $llmClient, $pdo);

        // 1. Triage vorschlagen
        $triageRes = $svc->suggestTriage(1, 2);
        $this->assert($triageRes->success, "Triage-Vorschlag muss erfolgreich sein");
        $this->assert($triageRes->ticketType === TicketType::INCIDENT, "Ticket-Typ muss auf INCIDENT gemappt werden");
        $this->assert($triageRes->priority === Priority::P2_HIGH, "Priorität high muss auf P2_HIGH gemappt werden");
        $this->assert($triageRes->suggestedCategory === 'Netzwerk / VPN', "Kategorie muss übereinstimmen");

        // 2. Triage anwenden (Human-in-the-Loop & Audit-Log)
        $applySuccess = $svc->applyTriage(1, TicketType::INCIDENT, Priority::P2_HIGH, 'Netzwerk / VPN', 2, 1);
        $this->assert($applySuccess, "Anwenden muss erfolgreich sein");
        $this->assert($triageApplied, "TicketRepository::updateTriage muss aufgerufen worden sein");
        $this->assert($pdo->commitCalls === 1, "Transaktion muss committet werden");
        $this->assert($loggedAudit !== null, "AuditLog muss geschrieben werden");
        $this->assert($loggedAudit->action === 'ai_triage_applied', "AuditLog Action muss ai_triage_applied sein");
        $this->assert(($loggedAudit->newValues['ai_assisted'] ?? false) === true, "AuditLog muss ai_assisted: true dokumentieren (Leitplanke 5)");
    }

    private function testDraftKnowledgeArticle(): void
    {
        $pdo = new MockAiAssistantPdo();
        $clock = new MockAiClock(new DateTimeImmutable('2026-10-27 12:00:00'));

        $globalRepo = new class($pdo) extends LlmConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findConfig(): ?LlmConfiguration {
                return LlmConfiguration::fromDatabaseRow([
                    'id' => 1,
                    'is_enabled' => 1,
                    'provider' => 'ollama',
                    'api_url' => 'http://localhost:11434',
                    'model_name' => 'llama3.2',
                ]);
            }
        };
        $aiConfigRepo = new class($pdo) extends AiTaskConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function ensureDefaultTasksExist(): void {}
            public function findByTask(AiTask $t): ?AiTaskConfiguration {
                return new AiTaskConfiguration(
                    id: 4,
                    task: AiTask::KB_DRAFT,
                    isEnabled: true,
                    provider: LlmProvider::OLLAMA,
                    apiUrl: null,
                    modelName: 'mistral:latest',
                    temperature: 0.30,
                    maxTokens: 800,
                    timeoutSeconds: 5,
                    systemPrompt: 'Erstelle Wissensartikel.',
                    createdAt: new DateTimeImmutable('2026-10-27 10:00:00'),
                    updatedAt: new DateTimeImmutable('2026-10-27 10:00:00'),
                );
            }
        };

        $mockTransport = function(string $method, string $url, array $headers, ?string $payload, int $timeout): array {
            return [
                'code' => 200,
                'body' => json_encode([
                    'message' => [
                        'content' => "# Behebung von VPN-Verbindungsabbrüchen bei TLS-Handshake\n\n## Symptom\nDie VPN-Verbindung bricht regelmäßig ab.\n\n## Ursache\nEin veraltetes TLS-Zertifikat auf dem Gateway.\n\n## Lösung\n1. VPN-Client neustarten.\n2. Profil neu synchronisieren."
                    ]
                ]),
                'error' => null
            ];
        };
        $llmClient = new OllamaClient($mockTransport);

        $auditLogger = new AuditLoggerService(new class($pdo) extends AuditLogRepository { public function __construct(PDO $p) { parent::__construct($p); } }, $clock);
        $moduleService = new class($pdo) extends ModuleManagementService {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };

        $aiConfigService = new AiConfigurationService($pdo, $aiConfigRepo, $globalRepo, $llmClient, $auditLogger, $moduleService, $clock);

        // Ticket mit Lösungstext
        $ticketWithRes = $this->createSampleTicket(1, 1, 'Gateway-Zertifikat aktualisiert und Dienst neu gestartet.');
        $ticketRepo = new class($pdo, $ticketWithRes) extends TicketRepository {
            public function __construct(PDO $p, private Ticket $t) { parent::__construct($p); }
            public function findById(int $id): ?Ticket { return $this->t; }
        };

        $scRepo = new class($pdo) extends ServiceCenterRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findById(int $id): ?ServiceCenter {
                return new ServiceCenter(id: $id, slug: 'it', codePrefix: 'IT', name: 'IT Support', aiEnabled: true);
            }
        };
        $auditLogger = new AuditLoggerService(new class($pdo) extends AuditLogRepository { public function __construct(PDO $p) { parent::__construct($p); } }, $clock);

        $svc = new TicketAiAssistantService($aiConfigService, $ticketRepo, $scRepo, $auditLogger, $clock, $llmClient, $pdo);

        $res = $svc->draftKnowledgeArticle(1, 2);
        $this->assert($res->success, "KB-Draft muss erfolgreich generiert werden");
        $this->assert($res->title === 'Behebung von VPN-Verbindungsabbrüchen bei TLS-Handshake', "Titel muss aus H1 extrahiert werden");
        $this->assert(str_contains($res->markdownContent, '## Symptom'), "Markdown-Gliederung muss vorhanden sein");
        $this->assert(str_contains($res->markdownContent, '## Lösung'), "Lösungsschritte müssen enthalten sein");
    }

    private function testSmartSearchServiceWithCenterGovernance(): void
    {
        $pdo = new MockAiAssistantPdo();
        $kbRepo = new class($pdo) extends KnowledgeBaseRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function searchWithKeywords(string $query, array $keywords = [], int $limit = 5, bool $onlyPublic = true): array {
                return [];
            }
        };
        $catRepo = new class($pdo) extends ServiceCatalogRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function searchWithKeywords(string $query, array $keywords = [], ?int $serviceCenterId = null, int $limit = 5, bool $onlyPublic = true, ?array $allowedServiceCenterIds = null): array {
                return [];
            }
        };
        $llmRepo = new class($pdo) extends LlmConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findConfig(): ?LlmConfiguration {
                return LlmConfiguration::fromDatabaseRow([
                    'id' => 1,
                    'is_enabled' => 1,
                    'provider' => 'ollama',
                    'api_url' => 'http://localhost:11434',
                    'model_name' => 'llama3.2',
                ]);
            }
        };

        $llmClientCalled = false;
        $mockTransport = function(string $method, string $url, array $headers, ?string $payload, int $timeout) use (&$llmClientCalled): array {
            $llmClientCalled = true;
            return [
                'code' => 200,
                'body' => json_encode([
                    'message' => [
                        'content' => '{"intent":"incident","keywords":["vpn","tls"]}'
                    ]
                ]),
                'error' => null
            ];
        };
        $llmClient = new OllamaClient($mockTransport);

        $scRepo = new class($pdo) extends ServiceCenterRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findById(int $id): ?ServiceCenter {
                if ($id === 99) {
                    return new ServiceCenter(id: 99, slug: 'hr', codePrefix: 'HR', name: 'HR', aiEnabled: false);
                }
                return new ServiceCenter(id: 1, slug: 'it', codePrefix: 'IT', name: 'IT', aiEnabled: true);
            }
        };

        $searchSvc = new SmartSearchService(
            kbRepository:            $kbRepo,
            catalogRepository:       $catRepo,
            llmConfigRepository:     $llmRepo,
            llmClient:               $llmClient,
            moduleService:           null,
            taskRepository:          null,
            serviceCenterRepository: $scRepo
        );

        // Suche mit HR-Center (aiEnabled = false) -> LLM darf nicht aufgerufen werden!
        $reqHr = new SmartSearchRequestDto(query: 'Gehaltsabrechnung Fehler', serviceCenterId: 99);
        $resHr = $searchSvc->search($reqHr);

        $this->assert(!$llmClientCalled, "LLM darf nicht aufgerufen werden, wenn Service Center ai_enabled = false hat (Leitplanke 6)");
        $this->assert(!$resHr->llmEnhanced, "Antwort darf nicht als llmEnhanced markiert sein");

        // Suche mit IT-Center (aiEnabled = true) -> LLM wird aufgerufen
        $reqIt = new SmartSearchRequestDto(query: 'VPN Fehler', serviceCenterId: 1);
        $resIt = $searchSvc->search($reqIt);

        $this->assert($llmClientCalled, "LLM muss für IT-Center aufgerufen werden");
        $this->assert($resIt->llmEnhanced, "Antwort muss als llmEnhanced markiert sein");
    }

    private function testUiAvailabilityForTicketAndProcurement(): void
    {
        $pdo = new MockAiAssistantPdo();
        $clock = new MockAiClock(new DateTimeImmutable('2026-10-27 12:00:00'));

        $ticketIt = $this->createSampleTicket(1, 1);
        $ticketHr = $this->createSampleTicket(2, 2);

        $ticketRepo = new class($pdo, $ticketIt, $ticketHr) extends TicketRepository {
            public function __construct(PDO $p, private Ticket $t1, private Ticket $t2) { parent::__construct($p); }
            public function findById(int $id): ?Ticket { return $id === 1 ? $this->t1 : ($id === 2 ? $this->t2 : null); }
        };

        $scRepo = new class($pdo) extends ServiceCenterRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findById(int $id): ?ServiceCenter {
                return new ServiceCenter(
                    id: $id,
                    slug: $id === 1 ? 'it' : 'hr',
                    codePrefix: $id === 1 ? 'IT' : 'HR',
                    name: $id === 1 ? 'IT Support' : 'HR',
                    aiEnabled: $id === 1,
                );
            }
        };

        $llmRepo = new class($pdo) extends LlmConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findConfig(): ?LlmConfiguration {
                return LlmConfiguration::fromDatabaseRow(['id' => 1, 'is_enabled' => 1, 'provider' => 'ollama', 'api_url' => 'http://localhost:11434', 'model_name' => 'llama3.2']);
            }
        };

        $taskRepo = new class($pdo) extends AiTaskConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function ensureDefaultTasksExist(): void {}
            public function findByTask(AiTask $task): ?AiTaskConfiguration {
                return AiTaskConfiguration::fromDatabaseRow([
                    'id'              => 1,
                    'task_key'        => $task->value,
                    'is_enabled'      => $task === AiTask::TICKET_TRIAGE ? 0 : 1,
                    'provider'        => 'ollama',
                    'model_name'      => 'llama3.2',
                    'temperature'     => 0.2,
                    'max_tokens'      => 300,
                    'timeout_seconds' => 3,
                    'system_prompt'   => 'Test',
                ]);
            }
        };

        $auditLogger = new AuditLoggerService(new class($pdo) extends AuditLogRepository { public function __construct(PDO $p) { parent::__construct($p); } }, $clock);
        $llmClient = new OllamaClient(fn() => ['code' => 200, 'body' => '{}', 'error' => null]);

        // 1. KI-Modul aktiviert
        $moduleEnabledSvc = new class($pdo) extends ModuleManagementService {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };
        $aiConfigEnabled = new AiConfigurationService($pdo, $taskRepo, $llmRepo, $llmClient, $auditLogger, $moduleEnabledSvc, $clock);
        $ticketAiEnabled = new TicketAiAssistantService($aiConfigEnabled, $ticketRepo, $scRepo, $auditLogger, $clock, $llmClient, $pdo);

        $itAvail = $ticketAiEnabled->getUiAvailabilityForTicket(1);
        $this->assert($itAvail['allowed'] === true, "IT-Center mit aktivem KI-Modul muss KI-Buttons erlauben");
        $this->assert($itAvail['summary'] === true, "Summary-Button muss verfügbar sein");
        $this->assert($itAvail['reply'] === true, "Reply-Button muss verfügbar sein");
        $this->assert($itAvail['kb_draft'] === true, "KB-Draft-Button muss verfügbar sein");
        $this->assert($itAvail['triage'] === false, "Deaktivierter Triage-Task muss Triage-Button ausblenden");
        $this->assert($ticketAiEnabled->isTaskAvailableForTicket(1, AiTask::TICKET_REPLY) === true, "isTaskAvailableForTicket muss true für aktiven Task liefern");
        $this->assert($ticketAiEnabled->isTaskAvailableForTicket(1, AiTask::TICKET_TRIAGE) === false, "isTaskAvailableForTicket muss false für inaktiven Task liefern");

        $hrAvail = $ticketAiEnabled->getUiAvailabilityForTicket(2);
        $this->assert($hrAvail['allowed'] === false, "HR-Center (ai_enabled=false) darf keine KI-Buttons anzeigen");
        $this->assert($hrAvail['summary'] === false && $hrAvail['reply'] === false && $hrAvail['triage'] === false && $hrAvail['kb_draft'] === false, "Alle KI-Buttons müssen bei gesperrtem Service-Center false sein");

        // 2. KI-Modul deaktiviert
        $moduleDisabledSvc = new class($pdo) extends ModuleManagementService {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function isEnabled(SystemModule|string $module): bool { return false; }
        };
        $aiConfigDisabled = new AiConfigurationService($pdo, $taskRepo, $llmRepo, $llmClient, $auditLogger, $moduleDisabledSvc, $clock);
        $ticketAiDisabled = new TicketAiAssistantService($aiConfigDisabled, $ticketRepo, $scRepo, $auditLogger, $clock, $llmClient, $pdo);

        $itAvailModOff = $ticketAiDisabled->getUiAvailabilityForTicket(1);
        $this->assert($itAvailModOff['allowed'] === false && $itAvailModOff['summary'] === false, "Bei deaktiviertem KI-Modul müssen alle Ticket-KI-Buttons ausgeblendet sein");

        // 3. Anwendungsbeschaffung: Verfügbarkeit & Intake-Prüfung per serviceCenterId
        $procAiEnabled = new \App\Services\AppProcurementAiAssistantService(
            pdo:                     $pdo,
            aiConfigService:         $aiConfigEnabled,
            serviceCenterRepository: $scRepo,
            llmClient:               $llmClient,
        );
        $this->assert($procAiEnabled->isAiAnalysisAvailable(1) === true, "Beschaffungs-KI muss für IT-Center verfügbar sein");
        $this->assert($procAiEnabled->isAiAnalysisAvailable(2) === false, "Beschaffungs-KI muss für HR-Center (ai_enabled=false) gesperrt sein");

        $blockedRes = $procAiEnabled->analyzeDocumentsForSchema(
            new \App\DTOs\Procurement\AnalyzeProcurementDocumentsRequestDto(
                procurementId:      null,
                blueprintId:        1,
                gateInstanceId:     null,
                targetContext:      'intake',
                targetFormSchema:   [],
                attachmentIds:      [],
                inlineDocumentText: 'Produktdatenblatt Test',
                inlineDocumentName: 'test.txt',
                serviceCenterId:    2,
            )
        );
        $this->assert($blockedRes->success === false, "Intake-Analyse für Service-Center mit ai_enabled=false muss abgelehnt werden");

        $procAiDisabled = new \App\Services\AppProcurementAiAssistantService(
            pdo:                     $pdo,
            aiConfigService:         $aiConfigDisabled,
            serviceCenterRepository: $scRepo,
            llmClient:               $llmClient,
        );
        $this->assert($procAiDisabled->isAiAnalysisAvailable(1) === false, "Beschaffungs-KI muss bei deaktiviertem KI-Modul gesperrt sein");
    }
}

(new AiDomainIntegrationAndAssistantsTest())->run();
