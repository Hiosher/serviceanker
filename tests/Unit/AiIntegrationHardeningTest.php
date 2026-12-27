<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\AiReplySuggestionRequestDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SmartSearchRequestDto;
use App\Enums\AiTask;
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
use App\Services\Llm\AiPromptSanitizer;
use App\Services\Llm\OllamaClient;
use App\Services\ModuleManagementService;
use App\Services\SmartSearchService;
use App\Services\TicketAiAssistantService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class AiIntegrationHardeningTest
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
        $this->testPiiSanitizerPreservesBusinessIdsAndMasksRealPii();
        $this->testOutputCleaningAndPromptEchoRejection();
        $this->testOllamaClientThinkingEmptyAndNestedJson();
        $this->testAiConfigurationServiceEndpointInheritanceAndPrompts();
        $this->testTicketAiAssistantSummaryReplyTriageAndKbHardening();
        $this->testSmartSearchPromptInterpolationAndProviderInheritance();

        echo "✅ [OK] AiIntegrationHardeningTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testPiiSanitizerPreservesBusinessIdsAndMasksRealPii(): void
    {
        // 1. Fachkennungen, Daten, KB-Nummern & Versionen dürfen NICHT als Telefonnummer/IP beschädigt werden
        $businessText = 'Rollout & Inbetriebnahme: VLC (APP#2026-12-11-0001), Change CHG#2026-12-11-0901, '
            . 'Incident INC#2026-10-27-001, Anfrage SRQ#2026-12-11-0042, Baseline BASE#20261001-0001, '
            . 'Datum 2026-12-11, 11.12.2026, 01/12/2026, 05-11-2026, 05/2026, Patch KB5034441, '
            . 'Seriennummer SN-01234567, Version v3.0.20.1 / 10.0.22631.1 / 1.2.3.4.5.';
        $sanitizedBusiness = AiPromptSanitizer::sanitizeUntrustedInput($businessText, 'de');

        foreach ([
            'APP#2026-12-11-0001',
            'CHG#2026-12-11-0901',
            'INC#2026-10-27-001',
            'SRQ#2026-12-11-0042',
            'BASE#20261001-0001',
            '2026-12-11',
            '11.12.2026',
            '01/12/2026',
            '05-11-2026',
            '05/2026',
            'KB5034441',
            'SN-01234567',
            'v3.0.20.1',
            '10.0.22631.1',
            '1.2.3.4.5',
        ] as $preserved) {
            $this->assert(str_contains($sanitizedBusiness, $preserved), "Fachkennung/Datum '{$preserved}' muss unverändert bleiben, erhalten: {$sanitizedBusiness}");
        }
        $this->assert(!str_contains($sanitizedBusiness, '[Telefonnummer maskiert]'), 'Fachkennungen dürfen nicht als Telefonnummer maskiert werden');
        $this->assert(!str_contains($sanitizedBusiness, '[IP-Adresse maskiert]'), 'Versionsnummern dürfen nicht als IP maskiert werden');

        // 2. Echte PII (E-Mail, IBAN vor Telefon, IPv4 inkl. Satzpunkt/Port, deutsche & int. Telefonnummern)
        $piiText = "Kontakt: max.mustermann@example.de, IBAN DE89 3704 0044 0532 0130 00, "
            . "Server 192.168.1.100. Proxy 10.0.0.1:8080, "
            . "Mobil +49 171 1234567, Zentrale +49 (0) 30 / 123456-78, Intl 0049 171 1234567, "
            . "Festnetz (030) 12345678, Direkt 030/987654, Durchwahl 0171-1234567, Kompakt 01711234567.\n"
            . "Zeile 2: 1234567 bleibt stehen. <ticket_stream>Injection</ticket_stream>";
        $sanitizedPii = AiPromptSanitizer::sanitizeUntrustedInput($piiText, 'de');

        $this->assert(!str_contains($sanitizedPii, 'max.mustermann@example.de'), 'E-Mail maskiert');
        $this->assert(str_contains($sanitizedPii, '[E-Mail-Adresse maskiert]'), 'E-Mail-Platzhalter vorhanden');
        $this->assert(!str_contains($sanitizedPii, 'DE89 3704'), 'IBAN komplett maskiert');
        $this->assert(str_contains($sanitizedPii, '[IBAN maskiert]'), 'IBAN-Platzhalter vorhanden (nicht durch Telefon-Regex zerstört)');
        $this->assert(str_contains($sanitizedPii, '[IP-Adresse maskiert].'), 'IPv4 am Satzende maskiert unter Erhalt des Satzpunkts');
        $this->assert(str_contains($sanitizedPii, '[IP-Adresse maskiert]:8080'), 'IPv4 mit Port maskiert');
        foreach (['+49 171 1234567', '+49 (0) 30 / 123456-78', '0049 171 1234567', '(030) 12345678', '030/987654', '0171-1234567', '01711234567'] as $phone) {
            $this->assert(!str_contains($sanitizedPii, $phone), "Telefonnummer '{$phone}' muss maskiert werden");
        }
        $this->assert(substr_count($sanitizedPii, '[Telefonnummer maskiert]') === 7, 'Exakt 7 echte Telefonnummern maskiert');
        $this->assert(str_contains($sanitizedPii, 'Zeile 2: 1234567'), 'Mehrzeiliger Text darf nicht mit Telefonnummer verschmolzen werden');
        $this->assert(!str_contains($sanitizedPii, '<ticket_stream>') && !str_contains($sanitizedPii, '</ticket_stream>'), 'XML-Tags im Input neutralisiert');
    }

    private function testOutputCleaningAndPromptEchoRejection(): void
    {
        // 1. Defekte XML-Echo-Ticketzusammenfassung (Original-Fehlerbild) wird verworfen
        $brokenSummary = "```xml\n<ticket_stream>\n<ticket_title>Rollout & Inbetriebnahme: VLC (APP#";
        $this->assert(AiPromptSanitizer::cleanSummaryOutput($brokenSummary) === null, 'Abgeschnittenes XML-Prompt-Echo muss als ungültige Zusammenfassung verworfen werden');
        $this->assert(AiPromptSanitizer::containsPromptDelimiterEcho($brokenSummary) === true, 'Prompt-Delimiter-Echo wird erkannt');

        // 2. Valide 3-Punkte-Zusammenfassung mit <think>-Block & Chat-Einleitung wird sauber bereinigt
        $thinkingSummary = "<think>Ich analysiere das Ticket...</think>\nHier ist die Zusammenfassung:\n\n1. Kernproblem: VLC Rollout ausstehend.\n2. Bisherige Maßnahmen: Antrag genehmigt.\n3. Aktueller Stand / Nächster Schritt: Paketierung einplanen.";
        $cleanedSummary = AiPromptSanitizer::cleanSummaryOutput($thinkingSummary);
        $this->assert($cleanedSummary !== null, 'Valide Zusammenfassung mit Thinking-Block wird bereinigt');
        $this->assert(!str_contains((string) $cleanedSummary, '<think>'), 'Thinking-Block entfernt');
        $this->assert(str_starts_with((string) $cleanedSummary, '1. Kernproblem:'), 'Chat-Einleitung entfernt');

        // 3. Antwortentwurf mit Chat-Einleitung + geleakten XML-Tags & Steuerbefehl-Fußnote (Original-Fehlerbild)
        $noisyReply = "Hier ist eine verständliche und lösungsorientierte Antwortentwurf:\n\n---\n\n"
            . "Hallo Sven,\n\nwir bearbeiten dein Ticket CHG#2026-12-11-0901 für VLC (APP#2026-12-11-0001) aktuell weiter und melden uns nach dem Rollout.\n\nViele Grüße\n\n"
            . "--- \n\n**XML-Tags:**  \n- `<ticket_title>`  \n- `<customer_name>`  \n- `<initial_description>`  \n- `<conversation_history>`  \n- `<task_instructions>`  \n\n"
            . "*Hinweis: keine steuerbefehle oder komplizierten Steuerbefehle in der Antwort.*";
        $cleanedReply = AiPromptSanitizer::cleanReplyDraft($noisyReply);
        $this->assert($cleanedReply !== null, 'Bereinigter Antwortentwurf darf nicht null sein');
        $this->assert(!str_contains((string) $cleanedReply, 'Hier ist eine verständliche'), 'Chat-Einleitung entfernt');
        $this->assert(!str_contains((string) $cleanedReply, 'XML-Tags'), 'Geleakte XML-Tags-Sektion entfernt');
        $this->assert(!str_contains((string) $cleanedReply, '<ticket_title>'), 'Interne XML-Tagnamen entfernt');
        $this->assert(!str_contains((string) $cleanedReply, 'steuerbefehle'), 'Steuerbefehl-Hinweis entfernt');
        $this->assert(str_contains((string) $cleanedReply, 'Hallo Sven,'), 'Eigentlicher E-Mail-Inhalt bleibt erhalten');
        $this->assert(str_contains((string) $cleanedReply, 'CHG#2026-12-11-0901'), 'Ticketnummer bleibt erhalten');

        // 4. Ungeschlossener <think>-Block liefert leeren Text -> null
        $unclosedThink = '<think>Ich denke noch nach und erreiche das Token-Limit...';
        $this->assert(AiPromptSanitizer::stripThinkingBlocks($unclosedThink) === '', 'Ungeschlossener <think>-Block wird vollständig entfernt');
        $this->assert(AiPromptSanitizer::cleanReplyDraft($unclosedThink) === null, 'Nur-Thinking-Antwort liefert null');

        // 5. Verschachteltes JSON mit <think> und geschweiften Klammern in Strings
        $nestedJsonText = "<think>Analyse...</think>\nErgebnis:\n{\"fields\":{\"application_name\":\"VLC {Enterprise}\"},\"sources\":{\"application_name\":\"datasheet.pdf\"},\"summary\":\"OK\"}\nEnde.";
        $parsed = AiPromptSanitizer::extractJsonObject($nestedJsonText);
        $this->assert(is_array($parsed), 'Verschachteltes JSON mit Begleittext und <think> wird geparst');
        $this->assert(($parsed['fields']['application_name'] ?? null) === 'VLC {Enterprise}', 'Verschachtelter String mit } korrekt erhalten');
    }

    private function testOllamaClientThinkingEmptyAndNestedJson(): void
    {
        // 1. Ollama: leere Antwort bei erschöpftem Thinking-Budget -> success=false mit aussagekräftiger Meldung
        $thinkingExhaustedClient = new OllamaClient(static fn(): array => [
            'code'  => 200,
            'body'  => json_encode([
                'message'     => ['content' => '', 'thinking' => 'Langwierige Denkphase...'],
                'done_reason' => 'length',
            ]),
            'error' => null,
        ]);
        $resThinking = $thinkingExhaustedClient->executePrompt('http://localhost:11434', 'qwen3:8b', 'System', 'User', 0.2, 300, 5);
        $this->assert(!$resThinking->success, 'Leere Antwort bei erschöpftem Thinking-Limit muss success=false liefern');
        $this->assert(str_contains((string) $resThinking->error, 'Token-Limit'), 'Fehlermeldung weist auf Token-Limit/Denkphase hin');

        // 2. OpenAI-kompatibel: reasoning_content + finish_reason=length -> success=false
        $openAiReasoningClient = new OllamaClient(static fn(): array => [
            'code'  => 200,
            'body'  => json_encode([
                'choices' => [[
                    'message'       => ['content' => '', 'reasoning_content' => 'Reasoning...'],
                    'finish_reason' => 'length',
                ]],
            ]),
            'error' => null,
        ]);
        $resOpenAiReasoning = $openAiReasoningClient->executePrompt(
            'https://api.example.com', 'deepseek-reasoner', 'System', 'User', 0.2, 300, 5, 'sk-test', LlmProvider::OPENAI_COMPATIBLE
        );
        $this->assert(!$resOpenAiReasoning->success, 'OpenAI-Reasoning-Erschöpfung muss success=false liefern');

        // 3. Ungültiger HTTP-200-Body (z. B. HTML-Fehlerseite eines Proxys) -> success=false
        $htmlErrorClient = new OllamaClient(static fn(): array => [
            'code'  => 200,
            'body'  => '<html><body>502 Bad Gateway</body></html>',
            'error' => null,
        ]);
        $resHtml = $htmlErrorClient->executePrompt('http://localhost:11434', 'llama3.2', 'System', 'User');
        $this->assert(!$resHtml->success, 'Nicht-JSON-Body bei HTTP 200 darf niemals success=true liefern');

        // 4. <think> + verschachteltes JSON wird sauber getrennt und geparst
        $nestedClient = new OllamaClient(static fn(): array => [
            'code'  => 200,
            'body'  => json_encode([
                'message' => [
                    'content' => "<think>Prüfe Schema</think>{\"fields\":{\"vendor_name\":\"VideoLAN\"},\"sources\":{\"vendor_name\":\"doc.pdf\"}}"
                ],
            ]),
            'error' => null,
        ]);
        $resNested = $nestedClient->executePrompt('http://localhost:11434', 'qwen3:8b', 'System', 'User', 0.1, 800, 5, null, LlmProvider::OLLAMA, true);
        $this->assert($resNested->success, 'Antwort mit <think> und JSON muss erfolgreich sein');
        $this->assert(!str_contains((string) $resNested->textResult, '<think>'), 'textResult enthält keinen <think>-Block');
        $this->assert(($resNested->structuredData['fields']['vendor_name'] ?? null) === 'VideoLAN', 'Verschachteltes JSON erfolgreich in structuredData extrahiert');

        // 5. Smart Search PII-Maskierung für externe Provider + max_tokens/response_format
        $capturedSearchPayload = null;
        $externalSearchClient = new OllamaClient(static function (string $m, string $u, array $h, ?string $payload) use (&$capturedSearchPayload): array {
            $capturedSearchPayload = $payload;
            return [
                'code'  => 200,
                'body'  => json_encode(['choices' => [['message' => ['content' => '{"intent":"incident","keywords":["vpn"]}']]]]),
                'error' => null,
            ];
        });
        $extConfig = LlmConfiguration::fromDatabaseRow([
            'id'              => 1,
            'is_enabled'      => 1,
            'provider'        => 'openai_compatible',
            'api_url'         => 'https://api.example.com',
            'model_name'      => 'gpt-4o-mini',
            'timeout_seconds' => 3,
            'temperature'     => 0.1,
        ]);
        $extRes = $externalSearchClient->analyzeIntentAndKeywords('VPN Fehler bei max@firma.de Tel +49 171 1234567', $extConfig, 180);
        $this->assert($extRes['intent'] === 'incident', 'OpenAI-kompatible Smart Search liefert Intent');
        $this->assert($capturedSearchPayload !== null && !str_contains($capturedSearchPayload, 'max@firma.de'), 'E-Mail in Smart Search bei externem Provider maskiert');
        $this->assert(!str_contains((string) $capturedSearchPayload, '+49 171 1234567'), 'Telefon in Smart Search bei externem Provider maskiert');
        $decodedPayload = json_decode((string) $capturedSearchPayload, true);
        $this->assert(($decodedPayload['max_tokens'] ?? 0) === 180, 'max_tokens wird an OpenAI-kompatible Smart Search übergeben');
        $this->assert(($decodedPayload['response_format']['type'] ?? '') === 'json_object', 'response_format json_object gesetzt');
    }

    private function testAiConfigurationServiceEndpointInheritanceAndPrompts(): void
    {
        // 1. Sprachauflösung: 'de' -> 'Deutsch', 'en' -> 'English'
        $this->assert(AiConfigurationService::resolveLanguageName('de') === 'Deutsch', 'resolveLanguageName(de) liefert Deutsch statt German');
        $this->assert(AiConfigurationService::resolveLanguageName('en') === 'English', 'resolveLanguageName(en) liefert English');

        // 2. Vorversions-Standardprompts (v1.1.0 DE/EN) werden als Built-In erkannt und automatisch aktualisiert
        foreach (AiTask::cases() as $task) {
            $this->assert($task->supportedVariables() === ['{{language}}'], "supportedVariables für {$task->value} exponiert nur {{language}}");
            foreach ($task->previousDefaultSystemPrompts() as $oldPrompt) {
                $this->assert(AiConfigurationService::isBuiltInDefaultPrompt($task, $oldPrompt), "Vorversions-Prompt für {$task->value} wird erkannt");
                $upgradedDe = AiConfigurationService::resolveEffectiveSystemPrompt($oldPrompt, $task, 'de');
                $this->assert(!str_contains($upgradedDe, 'Steuerbefehle'), "Aktualisierter DE-Prompt für {$task->value} vermeidet ausgabeverzerrendes Wort Steuerbefehle");
                $this->assert(str_contains($upgradedDe, 'Deutsch'), "Aktualisierter DE-Prompt für {$task->value} nutzt Deutsch");
            }
            $displayPrompt = AiConfigurationService::resolveDisplaySystemPrompt($task->legacyDefaultSystemPrompt(), $task, 'de');
            $this->assert(str_contains($displayPrompt, '{{language}}'), "Admin-Anzeige-Prompt für {$task->value} erhält {{language}}-Platzhalter");
        }

        // 3. Benutzerdefinierter Prompt bleibt unverändert erhalten
        $custom = 'Eigener Admin-Prompt in {{language}}.';
        $this->assert(!AiConfigurationService::isBuiltInDefaultPrompt(AiTask::TICKET_REPLY, $custom), 'Custom-Prompt wird nicht als Built-In erkannt');
        $this->assert(AiConfigurationService::resolveDisplaySystemPrompt($custom, AiTask::TICKET_REPLY, 'de') === $custom, 'Custom-Prompt bleibt in Admin-UI erhalten');
        $this->assert(AiConfigurationService::resolveEffectiveSystemPrompt($custom, AiTask::TICKET_REPLY, 'de') === 'Eigener Admin-Prompt in Deutsch.', 'Custom-Prompt interpoliert {{language}}');

        // 4. Endpoint-Vererbung & Anti-Credential-Rebinding
        $globalOpenAi = LlmConfiguration::fromDatabaseRow([
            'id'         => 1,
            'is_enabled' => 1,
            'provider'   => 'openai_compatible',
            'api_url'    => 'https://api.example.com',
            'model_name' => 'gpt-4o-mini',
            'api_key'    => \App\Core\Crypto::encrypt('sk-secret-key'),
        ]);
        $inheritingTask = AiTaskConfiguration::fromDatabaseRow([
            'id'              => 1,
            'task_key'        => 'ticket_summary',
            'is_enabled'      => 1,
            'provider'        => 'ollama', // Altbestand aus Migration 037
            'api_url'         => null,
            'model_name'      => 'gpt-4o-mini',
            'temperature'     => 0.2,
            'max_tokens'      => 500,
            'timeout_seconds' => 5,
            'system_prompt'   => 'Test',
        ]);
        $resolvedInherit = AiConfigurationService::resolveEndpointForTask($inheritingTask, $globalOpenAi);
        $this->assert($resolvedInherit['provider'] === LlmProvider::OPENAI_COMPATIBLE, 'Task ohne eigene api_url erbt globalen Provider openai_compatible');
        $this->assert($resolvedInherit['apiUrl'] === 'https://api.example.com', 'Task erbt globale URL');
        $this->assert($resolvedInherit['apiKey'] === 'sk-secret-key', 'Task auf globalem Endpunkt erhält globalen API-Key');

        $differentHostTask = AiTaskConfiguration::fromDatabaseRow([
            'id'              => 2,
            'task_key'        => 'ticket_summary',
            'is_enabled'      => 1,
            'provider'        => 'openai_compatible',
            'api_url'         => 'https://other-host.example.org',
            'model_name'      => 'other-model',
            'temperature'     => 0.2,
            'max_tokens'      => 500,
            'timeout_seconds' => 5,
            'system_prompt'   => 'Test',
        ]);
        $resolvedOther = AiConfigurationService::resolveEndpointForTask($differentHostTask, $globalOpenAi);
        $this->assert($resolvedOther['apiUrl'] === 'https://other-host.example.org', 'Custom-Task-URL wird verwendet');
        $this->assert($resolvedOther['apiKey'] === null, 'Anti-Credential-Rebinding: globaler API-Key wird nicht an fremden Host gesendet');

        // 5. Globales is_enabled=false deaktiviert getActiveTaskConfig & testGlobalConnection ruft updateTestStatus
        $pdo = new class extends PDO {
            public function __construct() {}
        };
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable { return new DateTimeImmutable('2026-12-11 09:00:00'); }
        };
        $disabledGlobal = LlmConfiguration::fromDatabaseRow([
            'id'         => 1,
            'is_enabled' => 0,
            'provider'   => 'ollama',
            'api_url'    => 'http://localhost:11434',
            'model_name' => 'llama3.2',
        ]);
        $testStatusSaved = false;
        $globalRepo = new class($disabledGlobal, $testStatusSaved) extends LlmConfigurationRepository {
            public function __construct(private LlmConfiguration $cfg, public bool &$saved) {}
            public function findConfig(): ?LlmConfiguration { return $this->cfg; }
            public function updateTestStatus(int $id, string $status, ?string $message, DateTimeImmutable $testedAt): void {
                $this->saved = ($id === 1 && $status === 'success');
            }
        };
        $taskRepo = new class extends AiTaskConfigurationRepository {
            public function __construct() {}
            public function ensureDefaultTasksExist(): void {}
            public function findByTask(AiTask $task): ?AiTaskConfiguration {
                return AiTaskConfiguration::fromDatabaseRow([
                    'id'              => 1,
                    'task_key'        => $task->value,
                    'is_enabled'      => 1,
                    'provider'        => 'ollama',
                    'model_name'      => 'llama3.2',
                    'temperature'     => 0.2,
                    'max_tokens'      => 500,
                    'timeout_seconds' => 3,
                    'system_prompt'   => 'Test',
                ]);
            }
        };
        $auditLogger = new AuditLoggerService(new class extends AuditLogRepository {
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $now): int { return 1; }
        }, $clock);
        $moduleSvc = new class extends ModuleManagementService {
            public function __construct() {}
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };
        $okClient = new OllamaClient(static fn(): array => [
            'code'  => 200,
            'body'  => json_encode(['models' => [['name' => 'llama3.2:latest']]]),
            'error' => null,
        ]);
        $aiConfigSvc = new AiConfigurationService($pdo, $taskRepo, $globalRepo, $okClient, $auditLogger, $moduleSvc, $clock);

        $this->assert($aiConfigSvc->getActiveTaskConfig(AiTask::TICKET_SUMMARY) === null, 'Globales llm_configurations.is_enabled=0 deaktiviert getActiveTaskConfig');
        $connRes = $aiConfigSvc->testGlobalConnection();
        $this->assert($connRes['success'] === true && $testStatusSaved === true, 'testGlobalConnection ruft existierende Methode updateTestStatus() auf');
    }

    private function testTicketAiAssistantSummaryReplyTriageAndKbHardening(): void
    {
        $pdo = new class extends PDO {
            public function __construct() {}
        };
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable { return new DateTimeImmutable('2026-12-11 10:00:00'); }
        };
        $globalOpenAi = LlmConfiguration::fromDatabaseRow([
            'id'         => 1,
            'is_enabled' => 1,
            'provider'   => 'openai_compatible',
            'api_url'    => 'https://api.example.com',
            'model_name' => 'gpt-4o-mini',
            'api_key'    => \App\Core\Crypto::encrypt('sk-live'),
        ]);
        $globalRepo = new class($globalOpenAi) extends LlmConfigurationRepository {
            public function __construct(private LlmConfiguration $cfg) {}
            public function findConfig(): ?LlmConfiguration { return $this->cfg; }
        };
        $taskRepo = new class extends AiTaskConfigurationRepository {
            public function __construct() {}
            public function ensureDefaultTasksExist(): void {}
            public function findByTask(AiTask $task): ?AiTaskConfiguration {
                return AiTaskConfiguration::fromDatabaseRow([
                    'id'              => 1,
                    'task_key'        => $task->value,
                    'is_enabled'      => 1,
                    'provider'        => 'ollama', // bewusst alt, api_url null -> muss openai_compatible erben!
                    'api_url'         => null,
                    'model_name'      => 'gpt-4o-mini',
                    'temperature'     => 0.2,
                    'max_tokens'      => 600,
                    'timeout_seconds' => 5,
                    'system_prompt'   => $task->legacyDefaultSystemPrompt(),
                ]);
            }
        };
        $auditLogger = new AuditLoggerService(new class extends AuditLogRepository {
            public function __construct() {}
        }, $clock);
        $moduleSvc = new class extends ModuleManagementService {
            public function __construct() {}
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };
        $scRepo = new class extends ServiceCenterRepository {
            public function __construct() {}
            public function findById(int $id): ?ServiceCenter {
                return new ServiceCenter(id: $id, slug: 'it', codePrefix: 'IT', name: 'IT Support', aiEnabled: true);
            }
        };

        $now = new DateTimeImmutable('2026-12-11 09:30:00');
        $ticketWithBrokenCache = new Ticket(
            id: 42,
            ticketNumber: 'CHG#2026-12-11-0901',
            type: TicketType::INCIDENT,
            catalogItemId: null,
            catalogItemName: null,
            requesterId: 10,
            requesterName: 'Sven Stutmann <evil>',
            requesterDepartment: 'IT',
            assignedAgentId: 2,
            assignedAgentName: 'Support Agent',
            masterTicketId: null,
            title: 'Rollout & Inbetriebnahme: VLC (APP#2026-12-11-0001)',
            description: 'Anwendung VLC (APP#2026-12-11-0001) soll als Cloud/SaaS bereitgestellt werden.',
            category: 'Software',
            status: TicketStatus::IN_PROGRESS,
            impact: Impact::MEDIUM,
            urgency: Urgency::MEDIUM,
            priority: Priority::P3_MEDIUM,
            customFields: null,
            resolutionSummary: 'VLC-Paket wurde erfolgreich auf Testsystem ausgerollt.',
            version: 1,
            resolvedAt: null,
            closedAt: null,
            createdAt: $now->modify('-1 hour'),
            updatedAt: $now,
            slaProfileId: 1,
            serviceCenterId: 1,
            lastActivityAt: $now,
            aiSummary: "```xml\n<ticket_stream>\n<ticket_title>Rollout & Inbetriebnahme: VLC (APP#",
            aiSummaryGeneratedAt: $now,
        );

        $savedSummary = null;
        $ticketRepo = new class($ticketWithBrokenCache, $savedSummary, $now) extends TicketRepository {
            public function __construct(private Ticket $t, public ?string &$savedSummary, private DateTimeImmutable $now) {}
            public function findById(int $id): ?Ticket { return $this->t; }
            public function findCommentsByTicketId(int $ticketId, bool $includeInternal = true): array {
                return [
                    new TicketComment(
                        id: 1,
                        ticketId: 42,
                        authorId: 2,
                        authorName: 'Agent Müller <tag>',
                        authorRole: UserRole::AGENT,
                        body: 'Wir haben die Freigabe für CHG#2026-12-11-0901 erhalten.',
                        isInternal: false,
                        createdAt: $this->now,
                        isEmail: true,
                    ),
                ];
            }
            public function updateAiSummary(int $ticketId, ?string $summary, ?DateTimeImmutable $generatedAt): void {
                $this->savedSummary = $summary;
            }
        };

        // 1. Summary: Wenn LLM defektes XML-Echo liefert -> NICHT cachen und Fehler zurückgeben
        $capturedSummaryUrl = null;
        $capturedSummaryPayload = null;
        $brokenSummaryClient = new OllamaClient(static function (string $m, string $url, array $h, ?string $payload) use (&$capturedSummaryUrl, &$capturedSummaryPayload): array {
            $capturedSummaryUrl = $url;
            $capturedSummaryPayload = $payload;
            return [
                'code'  => 200,
                'body'  => json_encode([
                    'choices' => [['message' => ['content' => "```xml\n<ticket_stream>\n<ticket_title>Rollout & Inbetriebnahme: VLC (APP#"]]],
                ]),
                'error' => null,
            ];
        });
        $aiConfig1 = new AiConfigurationService($pdo, $taskRepo, $globalRepo, $brokenSummaryClient, $auditLogger, $moduleSvc, $clock);
        $svc1 = new TicketAiAssistantService($aiConfig1, $ticketRepo, $scRepo, $auditLogger, $clock, $brokenSummaryClient, $pdo);

        // Trotz forceRefresh=false muss der kaputte Cache im Ticket automatisch umgangen werden!
        $sumRes1 = $svc1->summarizeTicket(42, 2, forceRefresh: false, locale: 'de');
        $this->assert(!$sumRes1->success, 'XML-Echo-Zusammenfassung muss abgelehnt werden');
        $this->assert($savedSummary === null, 'Defekte XML-Echo-Zusammenfassung darf NICHT in DB gecacht werden');
        $this->assert(str_ends_with((string) $capturedSummaryUrl, '/v1/chat/completions'), 'Summary nutzt geerbten OpenAI-kompatiblen Endpunkt');
        $this->assert(str_contains((string) $capturedSummaryPayload, 'CHG#2026-12-11-0901'), 'CHG#-Nummer unverändert im Summary-Prompt');
        $this->assert(str_contains((string) $capturedSummaryPayload, 'APP#2026-12-11-0001'), 'APP#-Nummer unverändert im Summary-Prompt');
        $this->assert(!str_contains((string) $capturedSummaryPayload, '<evil>') && !str_contains((string) $capturedSummaryPayload, '<tag>'), 'Autoren- und Meldernamen werden XML-bereinigt');

        // 2. Reply: Task-Instructions außerhalb <ticket_context>, Agenten-E-Mail als Support markiert, Output bereinigt
        $capturedReplyPayload = null;
        $noisyReplyClient = new OllamaClient(static function (string $m, string $url, array $h, ?string $payload) use (&$capturedReplyPayload): array {
            $capturedReplyPayload = $payload;
            return [
                'code'  => 200,
                'body'  => json_encode([
                    'choices' => [[
                        'message' => [
                            'content' => "Hier ist ein Antwortentwurf:\n\n---\n\nHallo Sven,\n\ndas Paket für CHG#2026-12-11-0901 ist bereit.\n\n---\n\n**XML-Tags:**\n- `<ticket_title>`\n*Hinweis: keine Steuerbefehle.*",
                        ],
                    ]],
                ]),
                'error' => null,
            ];
        });
        $aiConfig2 = new AiConfigurationService($pdo, $taskRepo, $globalRepo, $noisyReplyClient, $auditLogger, $moduleSvc, $clock);
        $svc2 = new TicketAiAssistantService($aiConfig2, $ticketRepo, $scRepo, $auditLogger, $clock, $noisyReplyClient, $pdo);

        $replyRes = $svc2->suggestReply(new AiReplySuggestionRequestDto(ticketId: 42, intentPreset: 'solution'), 2, 'de');
        $this->assert($replyRes->success, 'Antwortvorschlag nach Bereinigung erfolgreich');
        $this->assert(!str_contains($replyRes->suggestedText, 'XML-Tags') && !str_contains($replyRes->suggestedText, 'Steuerbefehle'), 'Geleakte Fußnote aus Antwort entfernt');
        $this->assert(str_starts_with($replyRes->suggestedText, 'Hallo Sven,'), 'Chat-Einleitung aus Antwort entfernt');
        $this->assert(!str_contains((string) $capturedReplyPayload, '<task_instructions>'), 'Task-Anweisungen liegen außerhalb von <ticket_context>');
        $this->assert(str_contains((string) $capturedReplyPayload, '[Agent]:'), 'Agenten-E-Mail-Kommentar wird als Support/Agent (nicht Melder) gekennzeichnet');
        $this->assert(!str_contains((string) $capturedReplyPayload, 'Agent Müller') && !str_contains((string) $capturedReplyPayload, 'Sven Muster'), 'Externe Cloud-LLMs erhalten keine Klartext-Personennamen (HIGH-06)');
        $this->assert(str_contains((string) $capturedReplyPayload, '<resolution_summary>'), 'Lösungstext wird bei Antwortentwurf mitgegeben');

        // 3. KB-Draft: Generisches "# Problembeschreibung" überschreibt nicht den Ticket-Titel
        $kbClient = new OllamaClient(static fn(): array => [
            'code'  => 200,
            'body'  => json_encode([
                'choices' => [[
                    'message' => [
                        'content' => "# Problembeschreibung\nVLC fehlte.\n\n## Ursache\nRollout offen.\n\n## Schritt-für-Schritt-Lösung\n1. Installieren.",
                    ],
                ]],
            ]),
            'error' => null,
        ]);
        $aiConfig3 = new AiConfigurationService($pdo, $taskRepo, $globalRepo, $kbClient, $auditLogger, $moduleSvc, $clock);
        $svc3 = new TicketAiAssistantService($aiConfig3, $ticketRepo, $scRepo, $auditLogger, $clock, $kbClient, $pdo);

        $kbRes = $svc3->draftKnowledgeArticle(42, 2, 'de');
        $this->assert($kbRes->success, 'KB-Draft erfolgreich');
        $this->assert($kbRes->title === 'Rollout & Inbetriebnahme: VLC (APP#2026-12-11-0001)', 'Generische H1 "# Problembeschreibung" überschreibt nicht den Artikeltitel');

        // 4. Triage: Leeres JSON {} ohne verwertbare Felder -> success=false
        $emptyTriageClient = new OllamaClient(static fn(): array => [
            'code'  => 200,
            'body'  => json_encode(['choices' => [['message' => ['content' => '{}']]]]),
            'error' => null,
        ]);
        $aiConfig4 = new AiConfigurationService($pdo, $taskRepo, $globalRepo, $emptyTriageClient, $auditLogger, $moduleSvc, $clock);
        $svc4 = new TicketAiAssistantService($aiConfig4, $ticketRepo, $scRepo, $auditLogger, $clock, $emptyTriageClient, $pdo);

        $triageRes = $svc4->suggestTriage(42, 2, 'de');
        $this->assert(!$triageRes->success, 'Leeres Triage-JSON ohne Typ/Priorität/Kategorie muss abgelehnt werden');
    }

    private function testSmartSearchPromptInterpolationAndProviderInheritance(): void
    {
        $kbRepo = new class extends KnowledgeBaseRepository {
            public function __construct() {}
            public function searchWithKeywords(string $query, array $keywords = [], int $limit = 5, bool $onlyPublic = true): array { return []; }
        };
        $catRepo = new class extends ServiceCatalogRepository {
            public function __construct() {}
            public function searchWithKeywords(string $query, array $keywords = [], ?int $serviceCenterId = null, int $limit = 5, bool $onlyPublic = true, ?array $allowedServiceCenterIds = null): array { return []; }
        };
        $globalOpenAi = LlmConfiguration::fromDatabaseRow([
            'id'         => 1,
            'is_enabled' => 1,
            'provider'   => 'openai_compatible',
            'api_url'    => 'https://api.example.com',
            'model_name' => 'gpt-4o-mini',
            'api_key'    => \App\Core\Crypto::encrypt('sk-key'),
        ]);
        $llmRepo = new class($globalOpenAi) extends LlmConfigurationRepository {
            public function __construct(private LlmConfiguration $cfg) {}
            public function findConfig(): ?LlmConfiguration { return $this->cfg; }
        };
        $taskRepo = new class extends AiTaskConfigurationRepository {
            public function __construct() {}
            public function findByTask(AiTask $task): ?AiTaskConfiguration {
                return AiTaskConfiguration::fromDatabaseRow([
                    'id'              => 1,
                    'task_key'        => 'smart_search',
                    'is_enabled'      => 1,
                    'provider'        => 'ollama', // alt, erbt global openai_compatible
                    'api_url'         => null,
                    'model_name'      => 'gpt-4o-mini',
                    'temperature'     => 0.05,
                    'max_tokens'      => 150,
                    'timeout_seconds' => 3,
                    'system_prompt'   => $task->defaultSystemPrompt('de'),
                ]);
            }
        };

        $capturedUrl = null;
        $capturedPayload = null;
        $client = new OllamaClient(static function (string $m, string $url, array $h, ?string $payload) use (&$capturedUrl, &$capturedPayload): array {
            $capturedUrl = $url;
            $capturedPayload = $payload;
            return [
                'code'  => 200,
                'body'  => json_encode(['choices' => [['message' => ['content' => '{"intent":"service_request","keywords":["vlc","software"]}']]]]),
                'error' => null,
            ];
        });

        $searchService = new SmartSearchService($kbRepo, $catRepo, $llmRepo, $client, null, $taskRepo, null);
        $res = $searchService->search(new SmartSearchRequestDto(query: 'VLC installieren'));

        $this->assert($res->llmEnhanced === true && $res->detectedIntent === 'service_request', 'SmartSearch nutzt LLM erfolgreich');
        $this->assert(str_ends_with((string) $capturedUrl, '/v1/chat/completions'), 'SmartSearch erbt globalen OpenAI-kompatiblen Provider');
        $this->assert(!str_contains((string) $capturedPayload, '{{language}}'), 'SmartSearch löst {{language}} im System-Prompt vollständig auf');
        $decoded = json_decode((string) $capturedPayload, true);
        $this->assert(($decoded['max_tokens'] ?? 0) === 150, 'SmartSearch übergibt Task-maxTokens');
    }
}

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    (new AiIntegrationHardeningTest())->runAll();
}
