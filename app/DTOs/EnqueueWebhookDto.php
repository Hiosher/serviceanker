<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class EnqueueWebhookDto
{
    public function __construct(
        public int $subscriptionId,
        public string $eventName,
        public string $payloadJson,
    ) {}
}
