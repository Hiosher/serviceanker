<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class InboundEmailAttachmentDto
{
    public function __construct(
        public string $fileName,
        public string $mimeType,
        public string $contentBytes,
        public int $sizeBytes,
        public bool $isInline = false,
    ) {}
}
