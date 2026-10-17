<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\WebhookPayloadFormat;

final readonly class CreateWebhookSubscriptionDto
{
    /**
     * @param list<string> $subscribedEvents
     */
    public function __construct(
        public string $name,
        public string $targetUrl,
        public string $httpMethod = 'POST',
        public ?string $secretToken = null,
        public array $subscribedEvents = ['*'],
        public ?int $filterServiceCenterId = null,
        public WebhookPayloadFormat $payloadFormat = WebhookPayloadFormat::GENERIC_JSON,
        public bool $isActive = true,
    ) {}
}
