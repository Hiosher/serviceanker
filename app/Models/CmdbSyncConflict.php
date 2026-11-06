<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\CmdbConflictStatus;
use DateTimeImmutable;

final readonly class CmdbSyncConflict
{
    /**
     * @param array<string, mixed> $localPayload
     * @param array<string, mixed> $remotePayload
     */
    public function __construct(
        public int $id,
        public ?int $queueId,
        public int $ciId,
        public string $conflictType,
        public array $localPayload,
        public array $remotePayload,
        public CmdbConflictStatus $status,
        public ?int $resolvedBy,
        public ?string $resolutionNotes,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $resolvedAt,
        public ?string $ciName = null,
        public ?string $ciNumber = null,
        public ?string $resolverName = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $local = [];
        if (!empty($data['local_payload_json'])) {
            $local = is_string($data['local_payload_json'])
                ? (array) json_decode($data['local_payload_json'], true)
                : (array) $data['local_payload_json'];
        }

        $remote = [];
        if (!empty($data['remote_payload_json'])) {
            $remote = is_string($data['remote_payload_json'])
                ? (array) json_decode($data['remote_payload_json'], true)
                : (array) $data['remote_payload_json'];
        }

        $resolvedAt = null;
        if (!empty($data['resolved_at'])) {
            $resolvedAt = new DateTimeImmutable((string) $data['resolved_at']);
        }

        return new self(
            id: (int) $data['id'],
            queueId: isset($data['queue_id']) && $data['queue_id'] !== null ? (int) $data['queue_id'] : null,
            ciId: (int) $data['ci_id'],
            conflictType: (string) ($data['conflict_type'] ?? 'attribute_mismatch'),
            localPayload: $local,
            remotePayload: $remote,
            status: CmdbConflictStatus::tryFrom((string) ($data['status'] ?? 'open')) ?? CmdbConflictStatus::OPEN,
            resolvedBy: isset($data['resolved_by']) && $data['resolved_by'] !== null ? (int) $data['resolved_by'] : null,
            resolutionNotes: isset($data['resolution_notes']) ? (string) $data['resolution_notes'] : null,
            createdAt: new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
            resolvedAt: $resolvedAt,
            ciName: isset($data['ci_name']) ? (string) $data['ci_name'] : null,
            ciNumber: isset($data['ci_number']) ? (string) $data['ci_number'] : null,
            resolverName: isset($data['resolver_name']) ? (string) $data['resolver_name'] : null,
        );
    }
}

