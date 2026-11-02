<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class NotificationPreferenceItemDto
{
    public function __construct(
        public string $eventKey,
        public bool $emailEnabled,
        public string $label,
        public string $categoryKey,
        public string $categoryLabel,
        public string $description,
        public bool $isMandatory,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'event_key'      => $this->eventKey,
            'email_enabled'  => $this->emailEnabled,
            'label'          => $this->label,
            'category_key'   => $this->categoryKey,
            'category_label' => $this->categoryLabel,
            'description'    => $this->description,
            'is_mandatory'   => $this->isMandatory,
        ];
    }
}

