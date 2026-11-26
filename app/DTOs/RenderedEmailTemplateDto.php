<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class RenderedEmailTemplateDto
{
    public function __construct(
        public bool $shouldSend,
        public string $subject,
        public string $bodyText,
        public bool $isCustomized,
        public ?int $resolvedServiceCenterId,
    ) {}
}
