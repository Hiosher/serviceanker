<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\WebhookPayloadFormat;
use DateTimeImmutable;

final readonly class WebhookSubscription
{
    /**
     * @param list<string> $subscribedEvents
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $targetUrl,
        public string $httpMethod,
        public ?string $secretToken,
        public array $subscribedEvents,
        public ?int $filterServiceCenterId,
        public WebhookPayloadFormat $payloadFormat,
        public bool $isActive,
        public DateTimeImmutable $createdAt,
        public ?string $serviceCenterName = null,
        public bool $hasEncryptedSecret = false,
        public ?string $secretTokenEncrypted = null,
    ) {}

    public function hasStoredSecret(): bool
    {
        return $this->hasEncryptedSecret || ($this->secretToken !== null && $this->secretToken !== '');
    }

    /**
     * Liefert das entschlüsselte Webhook-Secret oder wirft fail-closed eine RuntimeException (SA-M10).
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
            "Webhook-Secret für Abonnement #{$this->id} ({$this->name}) konnte nicht entschlüsselt werden (APP_KEY prüfen). Bitte Secret neu setzen."
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $events = [];
        if (!empty($data['subscribed_events'])) {
            $decoded = is_string($data['subscribed_events'])
                ? json_decode($data['subscribed_events'], true)
                : $data['subscribed_events'];
            if (is_array($decoded)) {
                $events = array_values(array_map('strval', $decoded));
            }
        }

        $format = WebhookPayloadFormat::tryFrom((string) ($data['payload_format'] ?? ''))
            ?? WebhookPayloadFormat::GENERIC_JSON;

        $rawSecret = isset($data['secret_token']) && is_string($data['secret_token']) && $data['secret_token'] !== ''
            ? $data['secret_token']
            : null;
        $decryptedSecret = null;
        if ($rawSecret !== null) {
            $decryptedSecret = \App\Core\Crypto::decrypt($rawSecret);
            if ($decryptedSecret === null) {
                error_log('WebhookSubscription: Entschlüsselung von secret_token fehlgeschlagen (APP_KEY prüfen).');
            }
        }

        return new self(
            id:                    (int) $data['id'],
            name:                  (string) $data['name'],
            targetUrl:             (string) $data['target_url'],
            httpMethod:            (string) ($data['http_method'] ?? 'POST'),
            secretToken:           $decryptedSecret,
            subscribedEvents:      $events,
            filterServiceCenterId: isset($data['filter_service_center_id']) ? (int) $data['filter_service_center_id'] : null,
            payloadFormat:         $format,
            isActive:              (bool) ($data['is_active'] ?? true),
            createdAt:             new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
            serviceCenterName:     isset($data['service_center_name']) ? (string) $data['service_center_name'] : null,
            hasEncryptedSecret:    $rawSecret !== null,
            secretTokenEncrypted:  $rawSecret,
        );
    }

    public function subscribesTo(string $eventName): bool
    {
        if (in_array('*', $this->subscribedEvents, true)) {
            return true;
        }

        return in_array($eventName, $this->subscribedEvents, true);
    }
}
