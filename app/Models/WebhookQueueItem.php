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
        public bool $hasEncryptedSecret = false,
        public ?string $secretTokenEncrypted = null,
    ) {}

    public function hasStoredSecret(): bool
    {
        return $this->hasEncryptedSecret || ($this->secretToken !== null && $this->secretToken !== '');
    }

    /**
     * Liefert das entschlüsselte Webhook-Secret oder wirft fail-closed eine RuntimeException,
     * falls ein verschlüsseltes Secret hinterlegt ist, aber nicht entschlüsselt werden kann (SA-M10).
     */
    public function resolveSecretTokenOrFail(): ?string
    {
        if (!$this->hasStoredSecret()) {
            return null;
        }
        if ($this->secretToken !== null && $this->secretToken !== '') {
            return $this->secretToken;
        }
        if ($this->secretTokenEncrypted !== null && $this->secretTokenEncrypted !== '') {
            $decrypted = \App\Core\Crypto::decrypt($this->secretTokenEncrypted);
            if ($decrypted !== null && $decrypted !== '') {
                return $decrypted;
            }
        }
        throw new \RuntimeException(
            "Webhook-Secret für Queue-Eintrag #{$this->id} konnte nicht entschlüsselt werden (APP_KEY prüfen). Versand fail-closed abgebrochen."
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $status = WebhookStatus::tryFrom((string) ($data['status'] ?? '')) ?? WebhookStatus::QUEUED;
        $rawSecret = isset($data['secret_token']) && is_string($data['secret_token']) && $data['secret_token'] !== ''
            ? $data['secret_token']
            : null;
        $decryptedSecret = null;
        if ($rawSecret !== null) {
            $decryptedSecret = \App\Core\Crypto::decrypt($rawSecret);
            if ($decryptedSecret === null) {
                error_log('WebhookQueueItem: Entschlüsselung von secret_token fehlgeschlagen (APP_KEY prüfen).');
            }
        }

        return new self(
            id:                   (int) $data['id'],
            subscriptionId:       (int) $data['subscription_id'],
            eventName:            (string) $data['event_name'],
            payloadJson:          (string) $data['payload_json'],
            status:               $status,
            attempts:             (int) ($data['attempts'] ?? 0),
            lastHttpCode:         isset($data['last_http_code']) ? (int) $data['last_http_code'] : null,
            lastError:            isset($data['last_error']) ? (string) $data['last_error'] : null,
            scheduledAt:          new DateTimeImmutable((string) ($data['scheduled_at'] ?? 'now')),
            deliveredAt:          !empty($data['delivered_at']) ? new DateTimeImmutable((string) $data['delivered_at']) : null,
            createdAt:            new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
            subscriptionName:     isset($data['subscription_name']) ? (string) $data['subscription_name'] : null,
            targetUrl:            isset($data['target_url']) ? (string) $data['target_url'] : null,
            secretToken:          $decryptedSecret,
            httpMethod:           isset($data['http_method']) && $data['http_method'] !== '' ? strtoupper((string) $data['http_method']) : 'POST',
            hasEncryptedSecret:   $rawSecret !== null,
            secretTokenEncrypted: $rawSecret,
        );
    }
}
