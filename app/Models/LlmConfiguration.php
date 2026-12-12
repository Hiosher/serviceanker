<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\LlmProvider;
use DateTimeImmutable;
use DateTimeZone;

final readonly class LlmConfiguration
{
    public function __construct(
        public int $id,
        public bool $isEnabled,
        public LlmProvider $provider,
        public string $apiUrl,
        public string $modelName,
        public ?string $apiKey,
        public int $timeoutSeconds,
        public float $temperature,
        public ?string $systemPrompt,
        public ?DateTimeImmutable $lastTestedAt,
        public ?string $lastTestStatus,
        public ?string $lastTestMessage,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $utc = new DateTimeZone('UTC');

        $provider = is_string($data['provider'] ?? null)
            ? LlmProvider::tryFrom($data['provider']) ?? LlmProvider::OLLAMA
            : LlmProvider::OLLAMA;

        $lastTestedAt = null;
        if (!empty($data['last_tested_at'])) {
            $lastTestedAt = new DateTimeImmutable((string) $data['last_tested_at'], $utc);
        }

        return new self(
            id:                (int) ($data['id'] ?? 1),
            isEnabled:         (bool) ($data['is_enabled'] ?? false),
            provider:          $provider,
            apiUrl:            (string) ($data['api_url'] ?? 'http://localhost:11434'),
            modelName:         (string) ($data['model_name'] ?? 'llama3.2'),
            apiKey:            (static function (mixed $raw): ?string {
                if (!is_string($raw) || $raw === '') {
                    return null;
                }
                $decrypted = \App\Core\Crypto::decrypt($raw);
                if ($decrypted === null) {
                    error_log('LlmConfiguration: Entschlüsselung von api_key fehlgeschlagen (APP_KEY prüfen).');
                    return null;
                }
                return $decrypted;
            })($data['api_key'] ?? null),
            timeoutSeconds:    (int) ($data['timeout_seconds'] ?? 2),
            temperature:       (float) ($data['temperature'] ?? 0.10),
            systemPrompt:      isset($data['system_prompt']) ? (string) $data['system_prompt'] : null,
            lastTestedAt:      $lastTestedAt,
            lastTestStatus:    isset($data['last_test_status']) ? (string) $data['last_test_status'] : null,
            lastTestMessage:   isset($data['last_test_message']) ? (string) $data['last_test_message'] : null,
            createdAt:         new DateTimeImmutable((string) ($data['created_at'] ?? 'now'), $utc),
            updatedAt:         new DateTimeImmutable((string) ($data['updated_at'] ?? 'now'), $utc),
        );
    }
}
