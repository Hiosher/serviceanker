<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\CmdbQueueStatus;
use DateTimeImmutable;

final readonly class CmdbSyncQueueItem
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public int $id,
        public int $connectorId,
        public int $ciId,
        public string $direction,
        public string $operation,
        public array $payload,
        public CmdbQueueStatus $status,
        public int $retryCount,
        public int $maxRetries,
        public ?string $lastError,
        public DateTimeImmutable $scheduledAt,
        public ?DateTimeImmutable $processedAt,
        public DateTimeImmutable $createdAt,
        public ?string $connectorName = null,
        public ?string $ciName = null,
        public ?string $ciNumber = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $payload = [];
        if (!empty($data['payload_json'])) {
            $payload = is_string($data['payload_json'])
                ? (array) json_decode($data['payload_json'], true)
                : (array) $data['payload_json'];
        }

        $processedAt = null;
        if (!empty($data['processed_at'])) {
            $processedAt = new DateTimeImmutable((string) $data['processed_at']);
        }

        return new self(
            id: (int) $data['id'],
            connectorId: (int) $data['connector_id'],
            ciId: (int) $data['ci_id'],
            direction: (string) ($data['direction'] ?? 'outbound'),
            operation: (string) $data['operation'],
            payload: $payload,
            status: CmdbQueueStatus::tryFrom((string) ($data['status'] ?? 'pending')) ?? CmdbQueueStatus::PENDING,
            retryCount: (int) ($data['retry_count'] ?? 0),
            maxRetries: (int) ($data['max_retries'] ?? 5),
            lastError: isset($data['last_error']) ? (string) $data['last_error'] : null,
            scheduledAt: new DateTimeImmutable((string) ($data['scheduled_at'] ?? 'now')),
            processedAt: $processedAt,
            createdAt: new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
            connectorName: isset($data['connector_name']) ? (string) $data['connector_name'] : null,
            ciName: isset($data['ci_name']) ? (string) $data['ci_name'] : null,
            ciNumber: isset($data['ci_number']) ? (string) $data['ci_number'] : null,
        );
    }
}

