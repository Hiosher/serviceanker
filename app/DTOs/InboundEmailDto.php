<?php
declare(strict_types=1);

namespace App\DTOs;

use DateTimeImmutable;

final readonly class InboundEmailDto
{
    /**
     * @param array<string, string> $headers Normalisierte Header (lowercase key => value)
     * @param list<InboundEmailAttachmentDto> $attachments
     * @param array<string, list<string>> $headerLines Geordnete Multi-Value-Header (lowercase key => list<value>, F-118)
     */
    public function __construct(
        public string $messageId,
        public ?string $inReplyTo,
        public ?string $references,
        public string $fromEmail,
        public string $fromName,
        public string $subject,
        public string $bodyText,
        public array $headers = [],
        public ?DateTimeImmutable $receivedAt = null,
        public ?int $mailAccountId = null,
        public ?int $targetServiceCenterId = null,
        public string $defaultCategory = 'E-Mail & Kommunikation',
        public array $attachments = [],
        public array $headerLines = [],
    ) {}
}
