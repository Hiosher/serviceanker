<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\SystemEmailTemplate;

final readonly class SaveEmailNotificationTemplateDto
{
    public function __construct(
        public SystemEmailTemplate $templateKey,
        public ?int $serviceCenterId,
        public string $subjectTemplate,
        public string $bodyTemplate,
        public bool $isActive,
        public string $locale = 'de',
    ) {}
}
