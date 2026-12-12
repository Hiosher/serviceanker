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
    ) {}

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

        return new self(
            id:                    (int) $data['id'],
            name:                  (string) $data['name'],
            targetUrl:             (string) $data['target_url'],
            httpMethod:            (string) ($data['http_method'] ?? 'POST'),
            secretToken:           (static function (mixed $raw): ?string {
                if (!is_string($raw) || $raw === '') {
                    return null;
                }
                $decrypted = \App\Core\Crypto::decrypt($raw);
                if ($decrypted === null) {
                    error_log('WebhookSubscription: Entschlüsselung von secret_token fehlgeschlagen (APP_KEY prüfen).');
                    return null;
                }
                return $decrypted;
            })($data['secret_token'] ?? null),
            subscribedEvents:      $events,
            filterServiceCenterId: isset($data['filter_service_center_id']) ? (int) $data['filter_service_center_id'] : null,
            payloadFormat:         $format,
            isActive:              (bool) ($data['is_active'] ?? true),
            createdAt:             new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
            serviceCenterName:     isset($data['service_center_name']) ? (string) $data['service_center_name'] : null,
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
