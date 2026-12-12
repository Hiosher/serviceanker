<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\WebhookStatus;
use DateTimeImmutable;

final readonly class WebhookQueueItem
{
    public function __construct(
        public int $id,
        public int $subscriptionId,
        public string $eventName,
        public string $payloadJson,
        public WebhookStatus $status,
        public int $attempts,
        public ?int $lastHttpCode,
        public ?string $lastError,
        public DateTimeImmutable $scheduledAt,
        public ?DateTimeImmutable $deliveredAt,
        public DateTimeImmutable $createdAt,
        public ?string $subscriptionName = null,
        public ?string $targetUrl = null,
        public ?string $secretToken = null,
        public string $httpMethod = 'POST',
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $status = WebhookStatus::tryFrom((string) ($data['status'] ?? '')) ?? WebhookStatus::QUEUED;

        return new self(
            id:               (int) $data['id'],
            subscriptionId:   (int) $data['subscription_id'],
            eventName:        (string) $data['event_name'],
            payloadJson:      (string) $data['payload_json'],
            status:           $status,
            attempts:         (int) ($data['attempts'] ?? 0),
            lastHttpCode:     isset($data['last_http_code']) ? (int) $data['last_http_code'] : null,
            lastError:        isset($data['last_error']) ? (string) $data['last_error'] : null,
            scheduledAt:      new DateTimeImmutable((string) ($data['scheduled_at'] ?? 'now')),
            deliveredAt:      !empty($data['delivered_at']) ? new DateTimeImmutable((string) $data['delivered_at']) : null,
            createdAt:        new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
            subscriptionName: isset($data['subscription_name']) ? (string) $data['subscription_name'] : null,
            targetUrl:        isset($data['target_url']) ? (string) $data['target_url'] : null,
            secretToken:      (static function (mixed $raw): ?string {
                if (!is_string($raw) || $raw === '') {
                    return null;
                }
                $decrypted = \App\Core\Crypto::decrypt($raw);
                if ($decrypted === null) {
                    error_log('WebhookQueueItem: Entschlüsselung von secret_token fehlgeschlagen (APP_KEY prüfen).');
                    return null;
                }
                return $decrypted;
            })($data['secret_token'] ?? null),
            httpMethod:       isset($data['http_method']) && $data['http_method'] !== '' ? strtoupper((string) $data['http_method']) : 'POST',
        );
    }
}
