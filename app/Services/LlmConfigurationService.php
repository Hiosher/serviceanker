<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateLlmConfigDto;
use App\Exceptions\ValidationException;
use App\Models\LlmConfiguration;
use App\Repositories\LlmConfigurationRepository;
use App\Services\Llm\OllamaClient;
use PDO;
use Throwable;

/**
 * Domänen-Service für die Basis-LLM-Verbindungskonfiguration der Smart Search (F-017).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Initialisiert bei leerer Konfigurationstabelle lazy eine sichere Default-Konfiguration (`http://localhost:11434`, deaktiviert).
 * - Maskiert API-Keys vor der Persistierung im Append-Only Audit-Log (`***MASKED***`, Architekturregel 7).
 */
final readonly class LlmConfigurationService
{
    public function __construct(
        private PDO $pdo,
        private LlmConfigurationRepository $repository,
        private OllamaClient $llmClient,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
    ) {}

    public function getConfig(): LlmConfiguration
    {
        $config = $this->repository->findConfig();
        if ($config !== null) {
            return $config;
        }

        // Standardkonfiguration lazy anlegen falls Tabelle noch leer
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
        $this->repository->save($defaultDto, 1);
        return $this->repository->findConfig() ?? throw new \RuntimeException('Konnte Standard-LLM-Konfiguration nicht initialisieren.');
    }

    public function updateConfig(
        UpdateLlmConfigDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/App'
    ): LlmConfiguration {
        if (trim($dto->apiUrl) === '') {
            throw new ValidationException('Die API-URL darf nicht leer sein.');
        }

        // SSRF-Prüfung: Lokales Ollama erlaubt Private/Loopback (ohne Cloud-Metadaten), externe Provider erzwingen öffentliche Ziele oder explizite Allowlist
        \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl(
            url: trim($dto->apiUrl),
            allowPrivate: $dto->provider === \App\Enums\LlmProvider::OLLAMA,
            resolveDns: true,
            contextLabel: 'LLM API-URL',
        );

        if (trim($dto->modelName) === '') {
            throw new ValidationException('Der Modellname darf nicht leer sein.');
        }

        if ($dto->timeoutSeconds < 1 || $dto->timeoutSeconds > 30) {
            throw new ValidationException('Der Timeout muss zwischen 1 und 30 Sekunden liegen.');
        }

        if ($dto->temperature < 0.0 || $dto->temperature > 2.0) {
            throw new ValidationException('Die Temperatur muss zwischen 0.00 und 2.00 liegen.');
        }

        $existing = $this->repository->findConfig();
        $effectiveApiKey = null;
        if ($dto->apiKey !== null && trim($dto->apiKey) !== '') {
            $effectiveApiKey = trim($dto->apiKey);
        } elseif ($existing !== null && $existing->apiKey !== null && $existing->apiKey !== '') {
            $oldUrl = parse_url($existing->apiUrl);
            $newUrl = parse_url(trim($dto->apiUrl));
            $sameEndpoint = strtolower((string) ($oldUrl['host'] ?? '')) === strtolower((string) ($newUrl['host'] ?? ''))
                && (int) ($oldUrl['port'] ?? 0) === (int) ($newUrl['port'] ?? 0)
                && !(strtolower((string) ($oldUrl['scheme'] ?? '')) === 'https' && strtolower((string) ($newUrl['scheme'] ?? '')) !== 'https');
            if (!$sameEndpoint) {
                throw new ValidationException('Bei Änderung der API-URL (Host/Port/Protokoll) muss ein vorhandener API-Schlüssel aus Sicherheitsgründen neu eingegeben werden.');
            }
            $effectiveApiKey = $existing->apiKey;
        }

        $effectiveDto = new UpdateLlmConfigDto(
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
            $this->repository->save($effectiveDto, 1);

            $newValues = [
                'is_enabled'      => $effectiveDto->isEnabled,
                'provider'        => $effectiveDto->provider->value,
                'api_url'         => $effectiveDto->apiUrl,
                'model_name'      => $effectiveDto->modelName,
                'api_key'         => $effectiveDto->apiKey ? '***' : null,
                'timeout_seconds' => $effectiveDto->timeoutSeconds,
                'temperature'     => $effectiveDto->temperature,
                'system_prompt'   => $effectiveDto->systemPrompt,
            ];

            $oldValues = $existing !== null ? [
                'is_enabled'      => $existing->isEnabled,
                'provider'        => $existing->provider->value,
                'api_url'         => $existing->apiUrl,
                'model_name'      => $existing->modelName,
                'api_key'         => $existing->apiKey ? '***' : null,
                'timeout_seconds' => $existing->timeoutSeconds,
                'temperature'     => $existing->temperature,
                'system_prompt'   => $existing->systemPrompt,
            ] : null;

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'llm_config',
                entityId:    1,
                action:      'update',
                oldValues:   $oldValues,
                newValues:   $newValues,
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();

            return $this->getConfig();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{success: bool, status: string, message: string}
     */
    public function testConnection(int $actorUserId): array
    {
        $config = $this->getConfig();
        $now = $this->clock->now();

        $testResult = $this->llmClient->testConnection(
            apiUrl:         $config->apiUrl,
            modelName:      $config->modelName,
            apiKey:         $config->apiKey,
            timeoutSeconds: $config->timeoutSeconds,
            provider:       $config->provider
        );

        $this->repository->updateTestStatus(
            id:       $config->id,
            status:   $testResult['status'],
            message:  $testResult['message'],
            testedAt: $now
        );

        return $testResult;
    }
}
