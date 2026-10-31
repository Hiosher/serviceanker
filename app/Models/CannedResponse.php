<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

/**
 * Reines Domänenmodell für einen wiederverwendbaren Textbaustein (Canned Response, F-032).
 * Frei von SQL- und PDO-Logik gemäß Architekturregel 2.
 */
final readonly class CannedResponse
{
    public function __construct(
        public int $id,
        public ?int $serviceCenterId,
        public string $category,
        public string $title,
        public ?string $shortcut,
        public string $content,
        public bool $isActive,
        public int $createdByUserId,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $serviceCenterName = null,
        public ?string $createdByUserName = null,
    ) {}

    public function isGlobal(): bool
    {
        return $this->serviceCenterId === null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(?string $interpolatedContent = null): array
    {
        return [
            'id'                  => $this->id,
            'service_center_id'   => $this->serviceCenterId,
            'service_center_name' => $this->serviceCenterName ?? 'Global (Alle Center)',
            'is_global'           => $this->isGlobal(),
            'category'            => $this->category,
            'title'               => $this->title,
            'shortcut'             => $this->shortcut,
            'content'              => $interpolatedContent ?? $this->content,
            'interpolated_content' => $interpolatedContent ?? $this->content,
            'raw_content'          => $this->content,
            'is_active'           => $this->isActive,
            'created_by_user_id'  => $this->createdByUserId,
            'created_by_name'     => $this->createdByUserName,
            'created_at'          => $this->createdAt->format('Y-m-d H:i:s'),
            'updated_at'          => $this->updatedAt->format('Y-m-d H:i:s'),
        ];
    }
}

