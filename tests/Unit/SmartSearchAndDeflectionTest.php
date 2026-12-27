<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\CreateKbArticleDto;
use App\DTOs\DeflectionSuggestionDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SmartSearchRequestDto;
use App\DTOs\SmartSearchResponseDto;
use App\DTOs\TrackDeflectionEventDto;
use App\DTOs\UpdateLlmConfigDto;
use App\Enums\DeflectionAction;
use App\Enums\DeflectionResultType;
use App\Enums\Impact;
use App\Enums\LlmProvider;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Exceptions\ValidationException;
use App\Models\KbArticle;
use App\Models\LlmConfiguration;
use App\Models\ServiceCatalogItem;
use App\Models\TicketDeflectionLog;
use App\Repositories\AuditLogRepository;
use App\Repositories\KnowledgeBaseRepository;
use App\Repositories\LlmConfigurationRepository;
use App\Repositories\ServiceCatalogRepository;
use App\Repositories\TicketDeflectionLogRepository;
use App\Services\AuditLoggerService;
use App\Services\LlmConfigurationService;
use App\Services\Llm\OllamaClient;
use App\Services\SmartSearchService;
use App\Services\TicketDeflectionService;
use DateTimeImmutable;
use PDO;
use ReflectionClass;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockDeflectionPdo')) {
    final class MockDeflectionPdo extends PDO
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

if (!class_exists('Tests\Unit\DeflectionArrayBox')) {
    final class DeflectionArrayBox
    {
        /** @var array<int|string, mixed> */
        public array $items;

        public function __construct(array $initial = [])
        {
            $this->items = $initial;
        }
    }
}

final class SmartSearchAndDeflectionTest
{
    private int $assertions = 0;
    private MockDeflectionPdo $pdo;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-10-17 12:00:00');
            }
        };
        $this->pdo = new MockDeflectionPdo();
    }

    public function runAll(): void
    {
        echo "⏳ Starte Tests für F-012: Smart Search, Ticket Deflection & Ollama LLM..." . PHP_EOL;

        $this->testEnumsAndDtoIntegrity();
        $this->testOllamaClientSuccessAndJsonParsing();
        $this->testOllamaClientGracefulDegradation();
        $this->testOllamaClientTestConnection();
        $this->testSmartSearchServicePureSql();
        $this->testSmartSearchServiceLlmEnhanced();
        $this->testSmartSearchServiceLlmFailureFallback();
        $this->testTicketDeflectionServiceTrackingAndHelpfulCount();
        $this->testTicketDeflectionStatsCalculation();
        $this->testLlmConfigurationServiceAtomicAuditLog();
        $this->testMigrationFileIntegrity();

        echo "✅ [OK] SmartSearchAndDeflectionTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testEnumsAndDtoIntegrity(): void
    {
        // Enums
        $this->assertSame('ollama', LlmProvider::OLLAMA->value, 'LlmProvider OLLAMA value');
        $this->assertSame('openai_compatible', LlmProvider::OPENAI_COMPATIBLE->value, 'LlmProvider OPENAI value');
        $this->assertStringContains('Ollama', LlmProvider::OLLAMA->label(), 'LlmProvider label');

        $this->assertSame('resolved_by_kb', DeflectionAction::RESOLVED_BY_KB->value, 'DeflectionAction RESOLVED_BY_KB');
        $this->assertSame('service_selected', DeflectionAction::SERVICE_SELECTED->value, 'DeflectionAction SERVICE_SELECTED');
        $this->assertSame('incident_created', DeflectionAction::INCIDENT_CREATED->value, 'DeflectionAction INCIDENT_CREATED');
        $this->assertSame('abandoned', DeflectionAction::ABANDONED->value, 'DeflectionAction ABANDONED');

        $this->assertSame('kb_article', DeflectionResultType::KB_ARTICLE->value, 'DeflectionResultType KB');
        $this->assertSame('service_item', DeflectionResultType::SERVICE_ITEM->value, 'DeflectionResultType SERVICE');
        $this->assertStringContains('<svg', DeflectionResultType::KB_ARTICLE->icon(), 'KB icon is SVG');
        $this->assertStringContains('<svg', DeflectionResultType::SERVICE_ITEM->icon(), 'Service icon is SVG');

        // DTOs
        $reqDto = new SmartSearchRequestDto(query: 'Drucker', serviceCenterId: 1, limitKb: 3, limitServices: 3);
        $this->assertSame('Drucker', $reqDto->query, 'SmartSearchRequestDto query');
        $this->assertSame(3, $reqDto->limitKb, 'SmartSearchRequestDto limitKb');

        $sugDto = new DeflectionSuggestionDto(
            type:            DeflectionResultType::KB_ARTICLE,
            id:              42,
            title:           'Druckkopf reinigen',
            snippet:         'Anleitung zur Reinigung...',
            category:        'Hardware',
            icon:            DeflectionResultType::KB_ARTICLE->icon(),
            actionUrl:       '/kb/druckkopf-reinigen',
            score:           7.5,
            matchedKeywords: ['drucker', 'reinigen']
        );
        $arr = $sugDto->toArray();
        $this->assertSame('kb_article', $arr['type'], 'Suggestion toArray type');
        $this->assertSame(42, $arr['id'], 'Suggestion toArray id');
        $this->assertSame(7.5, $arr['score'], 'Suggestion toArray score');

        $respDto = new SmartSearchResponseDto(
            originalQuery:       'Drucker streift',
            kbArticles:          [$sugDto],
            services:            [],
            llmEnhanced:         true,
            detectedIntent:      'incident',
            extractedKeywords:   ['drucker', 'druckkopf']
        );
        $respArr = $respDto->toArray();
        $this->assertTrue($respArr['llm_enhanced'], 'Response toArray llm_enhanced');
        $this->assertSame('incident', $respArr['detected_intent'], 'Response toArray detected_intent');
        $this->assertStringContains('/tickets/create-incident?title=', $respArr['fallback_incident_url'], 'Fallback incident URL generated');
    }

    private function testOllamaClientSuccessAndJsonParsing(): void
    {
        // 1. Erfolgreiche Antwort von Ollama mit nativem JSON
        $mockTransport = function (string $method, string $url, array $headers, ?string $payload, int $timeout): array {
            $this->assertSame('POST', $method, 'Ollama method');
            $this->assertStringContains('/api/chat', $url, 'Ollama URL');
            return [
                'code'  => 200,
                'body'  => json_encode([
                    'message' => [
                        'content' => '{"intent": "incident", "keywords": ["drucker", "streifen", "patrone"]}'
                    ]
                ], JSON_THROW_ON_ERROR),
                'error' => null,
            ];
        };

        $client = new OllamaClient($mockTransport);
        $config = new LlmConfiguration(
            id:              1,
            isEnabled:       true,
            provider:        LlmProvider::OLLAMA,
            apiUrl:          'http://localhost:11434',
            modelName:       'llama3.2',
            apiKey:          null,
            timeoutSeconds:  2,
            temperature:     0.10,
            systemPrompt:    'Test prompt',
            lastTestedAt:    null,
            lastTestStatus:  null,
            lastTestMessage: null,
            createdAt:       $this->clock->now(),
            updatedAt:       $this->clock->now(),
        );

        $result = $client->analyzeIntentAndKeywords('Mein Drucker druckt nur noch Streifen', $config);
        $this->assertSame('incident', $result['intent'], 'Intent incident erkannt');
        $this->assertSame(3, count($result['keywords']), '3 Keywords extrahiert');
        $this->assertSame(['drucker', 'streifen', 'patrone'], $result['keywords'], 'Keywords Übereinstimmung');

        // 2. Antwort mit Markdown-Fences (```json ... ```)
        $parsed = $client->parseJsonResponse("Hier ist das Ergebnis:\n```json\n{\"intent\":\"service_request\",\"keywords\":[\"headset\",\"bestellen\"]}\n```");
        $this->assertSame('service_request', $parsed['intent'], 'Intent service_request aus Markdown-Block');
        $this->assertSame(['headset', 'bestellen'], $parsed['keywords'], 'Keywords aus Markdown-Block');
    }

    private function testOllamaClientGracefulDegradation(): void
    {
        // Fall 1: Netzwerkfehler / Socket Offline (cURL error)
        $offlineTransport = function (): array {
            return [
                'code'  => 0,
                'body'  => '',
                'error' => "Failed to connect to localhost port 11434: Connection refused",
            ];
        };
        $clientOffline = new OllamaClient($offlineTransport);

        $config = new LlmConfiguration(
            id: 1, isEnabled: true, provider: LlmProvider::OLLAMA,
            apiUrl: 'http://localhost:11434', modelName: 'llama3.2', apiKey: null,
            timeoutSeconds: 2, temperature: 0.1, systemPrompt: null,
            lastTestedAt: null, lastTestStatus: null, lastTestMessage: null,
            createdAt: $this->clock->now(), updatedAt: $this->clock->now()
        );

        $res1 = $clientOffline->analyzeIntentAndKeywords('Fehler beim Drucken', $config);
        $this->assertNull($res1['intent'], 'Offline: Intent ist null');
        $this->assertSame([], $res1['keywords'], 'Offline: Keywords sind leer');

        // Fall 2: Timeout (> 2 Sekunden)
        $timeoutTransport = function (): array {
            return [
                'code'  => 0,
                'body'  => '',
                'error' => "Operation timed out after 2001 milliseconds",
            ];
        };
        $clientTimeout = new OllamaClient($timeoutTransport);
        $res2 = $clientTimeout->analyzeIntentAndKeywords('Sehr langer Text', $config);
        $this->assertNull($res2['intent'], 'Timeout: Intent ist null');
        $this->assertSame([], $res2['keywords'], 'Timeout: Keywords sind leer');

        // Fall 3: Defektes JSON vom Sprachmodell
        $corruptTransport = function (): array {
            return [
                'code'  => 200,
                'body'  => json_encode(['message' => ['content' => 'Entschuldigung, ich verstehe die Frage nicht.']]),
                'error' => null,
            ];
        };
        $clientCorrupt = new OllamaClient($corruptTransport);
        $res3 = $clientCorrupt->analyzeIntentAndKeywords('Unverständlicher Text', $config);
        $this->assertNull($res3['intent'], 'Defektes JSON: Intent ist null');
        $this->assertSame([], $res3['keywords'], 'Defektes JSON: Keywords sind leer');

        // Fall 4: Deaktiviertes LLM -> sendet gar keinen HTTP-Request
        $callCount = 0;
        $counterTransport = function () use (&$callCount): array {
            $callCount++;
            return ['code' => 200, 'body' => '', 'error' => null];
        };
        $clientDisabled = new OllamaClient($counterTransport);
        $disabledConfig = new LlmConfiguration(
            id: 1, isEnabled: false, provider: LlmProvider::OLLAMA,
            apiUrl: 'http://localhost:11434', modelName: 'llama3.2', apiKey: null,
            timeoutSeconds: 2, temperature: 0.1, systemPrompt: null,
            lastTestedAt: null, lastTestStatus: null, lastTestMessage: null,
            createdAt: $this->clock->now(), updatedAt: $this->clock->now()
        );
        $res4 = $clientDisabled->analyzeIntentAndKeywords('Drucker druckt nicht', $disabledConfig);
        $this->assertSame(0, $callCount, 'Deaktiviert: Kein HTTP-Aufruf');
        $this->assertNull($res4['intent'], 'Deaktiviert: Intent ist null');
    }

    private function testOllamaClientTestConnection(): void
    {
        // 1. Erfolgreicher Test: Modell ist vorhanden
        $successTransport = function (string $method, string $url): array {
            $this->assertStringContains('/api/tags', $url, 'Tags URL');
            return [
                'code'  => 200,
                'body'  => json_encode([
                    'models' => [
                        ['name' => 'mistral:latest'],
                        ['name' => 'llama3.2:latest'],
                    ]
                ]),
                'error' => null,
            ];
        };
        $client = new OllamaClient($successTransport);
        $test1 = $client->testConnection('http://localhost:11434', 'llama3.2');
        $this->assertTrue($test1['success'], 'Test 1 success');
        $this->assertSame('success', $test1['status'], 'Test 1 status');

        // 2. Modell nicht gefunden
        $test2 = $client->testConnection('http://localhost:11434', 'phi3');
        $this->assertFalse($test2['success'], 'Test 2 success false');
        $this->assertSame('model_not_found', $test2['status'], 'Test 2 model_not_found');
        $this->assertStringContains('Verfügbare Modelle: mistral:latest, llama3.2:latest', $test2['message'], 'Verfügbare Modelle genannt');

        // 3. Verbindung verweigert / offline
        $offlineTransport = function (): array {
            return ['code' => 0, 'body' => '', 'error' => 'Connection refused'];
        };
        $clientOffline = new OllamaClient($offlineTransport);
        $test3 = $clientOffline->testConnection('http://localhost:11434', 'llama3.2');
        $this->assertFalse($test3['success'], 'Test 3 offline');
        $this->assertSame('connection_failed', $test3['status'], 'Test 3 status connection_failed');

        // 4. Leere URL validiert
        $test4 = $client->testConnection('', 'llama3.2');
        $this->assertFalse($test4['success'], 'Leere URL scheitert');
    }

    private function testSmartSearchServicePureSql(): void
    {
        // Repositories mit In-Memory Mock Daten bestücken
        $kbRepo = $this->createMockKbRepository([
            new KbArticle(
                id: 10, title: 'Drucker Druckkopf reinigen', slug: 'druckkopf-reinigen',
                category: 'Hardware', content: 'Wenn Streifen auf dem Ausdruck erscheinen...',
                solution: '1. Druckerdialog öffnen. 2. Druckkopfreinigung starten.',
                isPublic: true, authorId: 1, authorName: 'Admin', viewCount: 50, helpfulCount: 15,
                createdAt: $this->clock->now(), updatedAt: $this->clock->now(),
                keywords: 'streifen, schmiert, ausdruck, tintenpatrone'
            ),
            new KbArticle(
                id: 11, title: 'VPN Verbindung einrichten', slug: 'vpn-einrichten',
                category: 'Netzwerk', content: 'Anleitung für Homeoffice-VPN...',
                solution: 'OpenVPN Client starten.',
                isPublic: true, authorId: 1, authorName: 'Admin', viewCount: 100, helpfulCount: 40,
                createdAt: $this->clock->now(), updatedAt: $this->clock->now(),
                keywords: 'homeoffice, token, openvpn'
            ),
        ]);

        $catRepo = $this->createMockCatalogRepository([
            new ServiceCatalogItem(
                id: 5, slug: 'toner-bestellen', name: 'Neuen Toner oder Druckerpatrone anfordern',
                category: 'Hardware', description: 'Standard-Verbrauchsmaterial für Arbeitsplatzdrucker bestellen',
                formSchema: [], defaultImpact: Impact::LOW, defaultUrgency: Urgency::LOW,
                defaultPriority: Priority::P4_LOW, requiresApproval: false, isActive: true,
                createdAt: $this->clock->now(), updatedAt: $this->clock->now(),
                templateType: TicketType::SERVICE_REQUEST, keywords: 'patrone, tinte, streifen, papier'
            ),
            new ServiceCatalogItem(
                id: 6, slug: 'headset-bestellen', name: 'Neues USB-Headset anfordern',
                category: 'Hardware', description: 'Kabelgebundenes Headset für Teams',
                formSchema: [], defaultImpact: Impact::LOW, defaultUrgency: Urgency::LOW,
                defaultPriority: Priority::P4_LOW, requiresApproval: false, isActive: true,
                createdAt: $this->clock->now(), updatedAt: $this->clock->now(),
                templateType: TicketType::SERVICE_REQUEST, keywords: 'audio, kopfhörer, mikrofon'
            ),
        ]);

        $configRepo = $this->createMockConfigRepository(false); // LLM deaktiviert
        $client = new OllamaClient();

        $searchService = new SmartSearchService($kbRepo, $catRepo, $configRepo, $client);

        // Suche nach "streifen" -> soll KB-Artikel 10 und Katalog-Item 5 finden
        $res = $searchService->search(new SmartSearchRequestDto(query: 'Drucker Streifen'));

        $this->assertFalse($res->llmEnhanced, 'Pure SQL: llmEnhanced ist false');
        $this->assertSame(1, count($res->kbArticles), '1 passender KB-Artikel gefunden');
        $this->assertSame(10, $res->kbArticles[0]->id, 'KB-Artikel 10 gefunden');
        $this->assertSame('Drucker Druckkopf reinigen', $res->kbArticles[0]->title, 'KB Titel korrekt');

        $this->assertSame(1, count($res->services), '1 passendes Service-Item gefunden');
        $this->assertSame(5, $res->services[0]->id, 'Service-Item 5 gefunden');
        $this->assertStringContains('/tickets/create-request?template_id=5', $res->services[0]->actionUrl, 'Action URL korrekt');

        // Leere Anfrage
        $emptyRes = $searchService->search(new SmartSearchRequestDto(query: '   '));
        $this->assertSame([], $emptyRes->kbArticles, 'Leere Anfrage liefert keine KB');
        $this->assertSame([], $emptyRes->services, 'Leere Anfrage liefert keine Services');
    }

    private function testSmartSearchServiceLlmEnhanced(): void
    {
        $kbRepo = $this->createMockKbRepository([
            new KbArticle(
                id: 20, title: 'WLAN-Verbindung instabil', slug: 'wlan-instabil',
                category: 'Netzwerk', content: 'Probleme mit der Drahtlosverbindung am Laptop...',
                solution: 'Flugmodus aktivieren und deaktivieren.',
                isPublic: true, authorId: 1, authorName: 'Admin', viewCount: 20, helpfulCount: 8,
                createdAt: $this->clock->now(), updatedAt: $this->clock->now(),
                keywords: 'wifi, funknetz, abbruch'
            )
        ]);

        $catRepo = $this->createMockCatalogRepository([
            new ServiceCatalogItem(
                id: 12, slug: 'gast-wlan-beantragen', name: 'Gast-WLAN-Zugang freischalten',
                category: 'Netzwerk', description: 'Befristeter Internetzugang für externe Besucher',
                formSchema: [], defaultImpact: Impact::LOW, defaultUrgency: Urgency::LOW,
                defaultPriority: Priority::P4_LOW, requiresApproval: false, isActive: true,
                createdAt: $this->clock->now(), updatedAt: $this->clock->now(),
                templateType: TicketType::SERVICE_REQUEST, keywords: 'wifi, besucher, voucher'
            )
        ]);

        $configRepo = $this->createMockConfigRepository(true); // LLM aktiviert

        // Mock Transport: LLM extrahiert Synonym "wifi" und erkennt Intent "service_request"
        $mockTransport = function (string $method, string $url, array $headers, ?string $payload): array {
            return [
                'code' => 200,
                'body' => json_encode([
                    'message' => [
                        'content' => '{"intent": "service_request", "keywords": ["wifi", "besucher"]}'
                    ]
                ]),
                'error' => null
            ];
        };
        $client = new OllamaClient($mockTransport);

        $searchService = new SmartSearchService($kbRepo, $catRepo, $configRepo, $client);
        $res = $searchService->search(new SmartSearchRequestDto(query: 'Internetzugang für externe Gäste'));

        $this->assertTrue($res->llmEnhanced, 'LLM Enhanced ist true');
        $this->assertSame('service_request', $res->detectedIntent, 'Intent service_request erkannt');
        $this->assertStringContains('wifi', implode(',', $res->extractedKeywords), 'Extrahierte Keywords enthalten wifi');

        // Da Intent service_request ist, wurde Gast-WLAN gefunden
        $this->assertSame(1, count($res->services), 'Katalog-Leistung gefunden');
        $this->assertSame(12, $res->services[0]->id, 'Service 12 gefunden');
    }

    private function testSmartSearchServiceLlmFailureFallback(): void
    {
        $kbRepo = $this->createMockKbRepository([
            new KbArticle(
                id: 30, title: 'Monitor bleibt schwarz', slug: 'monitor-schwarz',
                category: 'Hardware', content: 'Bildschirm schaltet nicht ein...',
                solution: 'Kabel prüfen.', isPublic: true, authorId: 1, authorName: 'Admin',
                viewCount: 10, helpfulCount: 5, createdAt: $this->clock->now(), updatedAt: $this->clock->now(),
                keywords: 'display, bildschirm, kein bild'
            )
        ]);
        $catRepo = $this->createMockCatalogRepository([]);
        $configRepo = $this->createMockConfigRepository(true); // LLM aktiv aber offline

        $offlineTransport = function (): array {
            return ['code' => 0, 'body' => '', 'error' => 'Timeout 2.0s'];
        };
        $client = new OllamaClient($offlineTransport);

        $searchService = new SmartSearchService($kbRepo, $catRepo, $configRepo, $client);

        // Darf keine Exception werfen, sondern nahtlos über SQL suchen!
        $res = $searchService->search(new SmartSearchRequestDto(query: 'Monitor bleibt schwarz'));

        $this->assertFalse($res->llmEnhanced, 'Nach Timeout fallback auf pure SQL');
        $this->assertSame(1, count($res->kbArticles), 'KB-Artikel trotzdem via SQL gefunden');
        $this->assertSame(30, $res->kbArticles[0]->id, 'Artikel 30 gefunden');
    }

    private function testTicketDeflectionServiceTrackingAndHelpfulCount(): void
    {
        $logRepo = new class extends TicketDeflectionLogRepository {
            public array $logs = [];
            public function __construct() {}
            public function insert(TicketDeflectionLog $log): int {
                $id = count($this->logs) + 1;
                $this->logs[$id] = $log;
                return $id;
            }
            public function getDeflectionStats(?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array {
                return ['total' => count($this->logs), 'resolved_by_kb' => 1, 'service_selected' => 0, 'incident_created' => 0, 'abandoned' => 0, 'llm_boosted' => 0, 'deflection_rate_pct' => 100.0];
            }
        };

        $helpfulIncrements = [];
        $kbRepo = new class($helpfulIncrements) extends KnowledgeBaseRepository {
            public function __construct(private array &$increments) {}
            public function incrementHelpful(int $id): void {
                $this->increments[$id] = ($this->increments[$id] ?? 0) + 1;
            }
        };

        $service = new TicketDeflectionService($logRepo, $kbRepo, $this->clock);

        // 1. Melder klickt "Das hat geholfen" an KB-Artikel 42
        $log1 = $service->trackEvent(new TrackDeflectionEventDto(
            searchQuery:        'Drucker druckt Streifen',
            action:             DeflectionAction::RESOLVED_BY_KB,
            userId:             7,
            matchedKbArticleId: 42,
            llmBoosted:         true
        ));

        $this->assertSame(1, $log1->id, 'Log ID 1 erzeugt');
        $this->assertSame(DeflectionAction::RESOLVED_BY_KB, $log1->resultAction, 'Action RESOLVED_BY_KB');
        $this->assertTrue($log1->llmBoosted, 'LLM Boosted');
        $this->assertSame(1, $helpfulIncrements[42] ?? 0, 'KB Helpful Counter inkrementiert');

        // 2. Melder wählt Katalog-Service 5
        $log2 = $service->trackEvent(new TrackDeflectionEventDto(
            searchQuery:          'Neues Headset',
            action:               DeflectionAction::SERVICE_SELECTED,
            userId:               7,
            matchedCatalogItemId: 5
        ));
        $this->assertSame(2, $log2->id, 'Log ID 2 erzeugt');
        $this->assertSame(DeflectionAction::SERVICE_SELECTED, $log2->resultAction, 'Action SERVICE_SELECTED');
        $this->assertSame(1, $helpfulIncrements[42] ?? 0, 'KB Helpful Counter unverändert für Katalog-Wahl');
    }

    private function testTicketDeflectionStatsCalculation(): void
    {
        $mockPdo = new class extends PDO {
            public function __construct() {}
            public function prepare(string $query, array $options = []): \PDOStatement {
                return new class extends \PDOStatement {
                    public function execute(?array $params = null): bool { return true; }
                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
                        return [
                            'total'            => 100,
                            'resolved_by_kb'   => 45,
                            'service_selected' => 30,
                            'incident_created' => 20,
                            'abandoned'        => 5,
                            'llm_boosted'      => 60,
                        ];
                    }
                };
            }
        };

        $repo = new TicketDeflectionLogRepository($mockPdo);
        $stats = $repo->getDeflectionStats();

        $this->assertSame(100, $stats['total'], 'Total 100 Suchen');
        $this->assertSame(45, $stats['resolved_by_kb'], '45 durch KB gelöst');
        $this->assertSame(30, $stats['service_selected'], '30 Katalog-Vorlagen gewählt');
        $this->assertSame(20, $stats['incident_created'], '20 Incidents erstellt');
        $this->assertSame(75.0, $stats['deflection_rate_pct'], 'Deflection-Rate: (45+30)/100 = 75.0%');
        $this->assertSame(60, $stats['llm_boosted'], '60 KI-unterstützte Suchen');
    }

    private function testLlmConfigurationServiceAtomicAuditLog(): void
    {
        $auditBox = new DeflectionArrayBox();
        $auditLogger = $this->createMockAuditLogger($auditBox);
        $configRepo = new class extends LlmConfigurationRepository {
            public ?LlmConfiguration $config = null;
            public function __construct() {}
            public function findConfig(): ?LlmConfiguration { return $this->config; }
            public function save(UpdateLlmConfigDto $dto, int $id = 1): void {
                $this->config = new LlmConfiguration(
                    id: 1, isEnabled: $dto->isEnabled, provider: $dto->provider,
                    apiUrl: $dto->apiUrl, modelName: $dto->modelName, apiKey: $dto->apiKey,
                    timeoutSeconds: $dto->timeoutSeconds, temperature: $dto->temperature,
                    systemPrompt: $dto->systemPrompt, lastTestedAt: null, lastTestStatus: null,
                    lastTestMessage: null, createdAt: new DateTimeImmutable('2026-10-17 12:00:00'),
                    updatedAt: new DateTimeImmutable('2026-10-17 12:00:00')
                );
            }
        };

        $ollamaClient = new OllamaClient();
        $service = new LlmConfigurationService($this->pdo, $configRepo, $ollamaClient, $auditLogger, $this->clock);

        // 1. Gültige Aktualisierung mit Transaktion & Audit-Log
        $dto = new UpdateLlmConfigDto(
            isEnabled:      true,
            provider:       LlmProvider::OLLAMA,
            apiUrl:         'http://ollama-server:11434',
            modelName:      'mistral',
            apiKey:         'secret123',
            timeoutSeconds: 2,
            temperature:    0.15,
            systemPrompt:   'Klassifiziere ITIL Requests.'
        );

        $saved = $service->updateConfig($dto, actorUserId: 1, ipAddress: '10.0.0.1', userAgent: 'Browser');

        $this->assertTrue($saved->isEnabled, 'Konfiguration ist aktiv');
        $this->assertSame('http://ollama-server:11434', $saved->apiUrl, 'API URL gespeichert');
        $this->assertSame('mistral', $saved->modelName, 'Modellname mistral');
        $this->assertSame(1, $this->pdo->beginTransactionCalls, 'Transaktion gestartet');
        $this->assertSame(1, $this->pdo->commitCalls, 'Transaktion committed');

        // Audit-Log geprüft
        $this->assertSame(1, count($auditBox->items), '1 Audit-Log erzeugt');
        $this->assertSame('llm_config', $auditBox->items[0]->entityType, 'Entity llm_config');
        $this->assertSame('update', $auditBox->items[0]->action, 'Action update');
        $this->assertSame('***', $auditBox->items[0]->newValues['api_key'], 'API-Key maskiert');

        // 2. Validierungsfehler: Leere URL
        try {
            $service->updateConfig(new UpdateLlmConfigDto(
                isEnabled: true, provider: LlmProvider::OLLAMA, apiUrl: '  ', modelName: 'llama3.2'
            ), actorUserId: 1);
            $this->fail('Leere URL hätte abgewiesen werden müssen');
        } catch (ValidationException $e) {
            $this->assertStringContains('API-URL', $e->getMessage(), 'Fehlermeldung URL');
        }

        // 3. Validierungsfehler: Timeout zu hoch (> 30s)
        try {
            $service->updateConfig(new UpdateLlmConfigDto(
                isEnabled: true, provider: LlmProvider::OLLAMA, apiUrl: 'http://localhost', modelName: 'llama3.2', timeoutSeconds: 60
            ), actorUserId: 1);
            $this->fail('Timeout > 30s hätte abgewiesen werden müssen');
        } catch (ValidationException $e) {
            $this->assertStringContains('Timeout', $e->getMessage(), 'Fehlermeldung Timeout');
        }
    }

    private function testMigrationFileIntegrity(): void
    {
        $migrationFile = dirname(__DIR__, 2) . '/database/migrations/015_add_keywords_and_llm_deflection.sql';
        $this->assertTrue(file_exists($migrationFile), 'Migration 015 existiert');

        $sql = (string) file_get_contents($migrationFile);
        $this->assertStringContains('ALTER TABLE `kb_articles` ADD COLUMN `keywords`', $sql, 'kb_articles keywords Migration');
        $this->assertStringContains('ALTER TABLE `service_catalog_items` ADD COLUMN `keywords`', $sql, 'service_catalog_items keywords Migration');
        $this->assertStringContains('CREATE TABLE IF NOT EXISTS `llm_configurations`', $sql, 'llm_configurations Tabelle');
        $this->assertStringContains('CREATE TABLE IF NOT EXISTS `ticket_deflection_logs`', $sql, 'ticket_deflection_logs Tabelle');
        $this->assertStringContains('llm_config.manage', $sql, 'RBAC llm_config.manage');
        $this->assertStringContains('deflection.use', $sql, 'RBAC deflection.use');
        $this->assertStringContains("WHERE p.`slug` = 'deflection.use'", $sql, 'deflection.use fuer alle Rollen');

        $migrationFile018 = dirname(__DIR__, 2) . '/database/migrations/018_assign_deflection_use_to_all_roles.sql';
        $this->assertTrue(file_exists($migrationFile018), 'Migration 018 existiert');
        $sql018 = (string) file_get_contents($migrationFile018);
        $this->assertStringContains("WHERE p.`slug` = 'deflection.use'", $sql018, 'Migration 018 weist allen Rollen deflection.use zu');
    }

    // --- Mock Factories ---

    private function createMockKbRepository(array $articles): KnowledgeBaseRepository
    {
        return new class($articles) extends KnowledgeBaseRepository {
            /** @param list<KbArticle> $articles */
            public function __construct(private array $items) {}

            public function searchWithKeywords(string $query, array $keywords = [], int $limit = 5, bool $onlyPublic = true): array
            {
                $cleanQuery = strtolower(trim($query));
                $allWords = array_filter(explode(' ', $cleanQuery), fn($w) => strlen($w) >= 3);
                foreach ($keywords as $kw) {
                    $allWords[] = strtolower(trim($kw));
                }

                $matches = [];
                foreach ($this->items as $art) {
                    $haystack = strtolower($art->title . ' ' . $art->content . ' ' . ($art->keywords ?? ''));
                    $score = 0.0;
                    $matchedKws = [];
                    foreach ($allWords as $word) {
                        if (str_contains($haystack, $word)) {
                            $score += 3.0;
                            $matchedKws[] = $word;
                        }
                    }
                    if ($score > 0.0) {
                        $matches[] = [
                            'article'          => $art,
                            'score'            => $score,
                            'matched_keywords' => array_unique($matchedKws),
                        ];
                    }
                }

                usort($matches, fn($a, $b) => $b['score'] <=> $a['score']);
                return array_slice($matches, 0, $limit);
            }
        };
    }

    private function createMockCatalogRepository(array $items): ServiceCatalogRepository
    {
        return new class($items) extends ServiceCatalogRepository {
            /** @param list<ServiceCatalogItem> $items */
            public function __construct(private array $items) {}

            public function searchWithKeywords(string $query, array $keywords = [], ?int $serviceCenterId = null, int $limit = 5, bool $onlyPublic = true, ?array $allowedServiceCenterIds = null): array
            {
                $cleanQuery = strtolower(trim($query));
                $allWords = array_filter(explode(' ', $cleanQuery), fn($w) => strlen($w) >= 3);
                foreach ($keywords as $kw) {
                    $allWords[] = strtolower(trim($kw));
                }

                $matches = [];
                foreach ($this->items as $item) {
                    $haystack = strtolower($item->name . ' ' . $item->description . ' ' . ($item->keywords ?? ''));
                    $score = 0.0;
                    $matchedKws = [];
                    foreach ($allWords as $word) {
                        if (str_contains($haystack, $word)) {
                            $score += 3.0;
                            $matchedKws[] = $word;
                        }
                    }
                    if ($score > 0.0) {
                        $matches[] = [
                            'item'             => $item,
                            'score'            => $score,
                            'matched_keywords' => array_unique($matchedKws),
                        ];
                    }
                }

                usort($matches, fn($a, $b) => $b['score'] <=> $a['score']);
                return array_slice($matches, 0, $limit);
            }
        };
    }

    private function createMockConfigRepository(bool $enabled): LlmConfigurationRepository
    {
        return new class($enabled, $this->clock) extends LlmConfigurationRepository {
            public function __construct(private bool $enabled, private ClockInterface $clock) {}
            public function findConfig(): ?LlmConfiguration
            {
                return new LlmConfiguration(
                    id: 1, isEnabled: $this->enabled, provider: LlmProvider::OLLAMA,
                    apiUrl: 'http://localhost:11434', modelName: 'llama3.2', apiKey: null,
                    timeoutSeconds: 2, temperature: 0.1, systemPrompt: null,
                    lastTestedAt: null, lastTestStatus: null, lastTestMessage: null,
                    createdAt: $this->clock->now(), updatedAt: $this->clock->now()
                );
            }
        };
    }

    private function createMockAuditLogger(?DeflectionArrayBox $box = null): AuditLoggerService
    {
        $auditBox = $box ?? new DeflectionArrayBox();
        $repo = new class($this->pdo, $auditBox) extends AuditLogRepository {
            public function __construct(PDO $pdo, private DeflectionArrayBox $box)
            {
                parent::__construct($pdo);
            }
            public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $createdAt = null): int
            {
                $this->box->items[] = $dto;
                return count($this->box->items);
            }
        };

        return new AuditLoggerService($repo, $this->clock);
    }

    // --- Assertions ---

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $eStr = var_export($expected, true);
            $aStr = var_export($actual, true);
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: {$eStr}, Erhalten: {$aStr})");
        }
    }

    private function assertTrue(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual !== true) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: true)");
        }
    }

    private function assertFalse(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual !== false) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: false)");
        }
    }

    private function assertNull(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual !== null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: null)");
        }
    }

    private function assertStringContains(string $needle, string $haystack, string $message): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} ('{$needle}' nicht in '{$haystack}')");
        }
    }

    private function fail(string $message): void
    {
        throw new RuntimeException("Test fehlgeschlagen: {$message}");
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new SmartSearchAndDeflectionTest())->runAll();
}
