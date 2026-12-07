<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SystemEmailTemplate;
use DateTimeImmutable;

final readonly class EmailNotificationTemplate
{
    public function __construct(
        public int $id,
        public SystemEmailTemplate $templateKey,
        public ?int $serviceCenterId,
        public string $scopeKey,
        public string $subjectTemplate,
        public string $bodyTemplate,
        public bool $isActive,
        public ?int $updatedByUserId,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $updatedByUserName = null,
        public string $locale = 'de',
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'                 => $this->id,
            'template_key'       => $this->templateKey->value,
            'service_center_id'  => $this->serviceCenterId,
            'locale'             => $this->locale,
            'scope_key'          => $this->scopeKey,
            'subject_template'   => $this->subjectTemplate,
            'body_template'      => $this->bodyTemplate,
            'is_active'          => $this->isActive,
            'updated_by_user_id' => $this->updatedByUserId,
            'updated_at'         => $this->updatedAt->format('Y-m-d H:i:s'),
        ];
    }
}
