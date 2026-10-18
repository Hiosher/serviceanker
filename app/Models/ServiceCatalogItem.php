<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Enums\Urgency;
use DateTimeImmutable;

final readonly class ServiceCatalogItem
{
    /**
     * @param list<array{
     *     name: string,
     *     key?: string,
     *     label: string,
     *     type: string,
     *     required: bool,
     *     options?: list<string>,
     *     placeholder?: string,
     *     maxLength?: int
     * }> $formSchema
     */
    public function __construct(
        public int $id,
        public string $slug,
        public string $name,
        public string $category,
        public string $description,
        public array $formSchema,
        public Impact $defaultImpact,
        public Urgency $defaultUrgency,
        public Priority $defaultPriority,
        public bool $requiresApproval,
        public bool $isActive,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public TicketType $templateType = TicketType::SERVICE_REQUEST,
        public ?string $defaultTitlePrefix = null,
        public ?string $defaultDescriptionTemplate = null,
        public bool $isPublic = true,
        public int $sortOrder = 100,
        public ?int $defaultServiceCenterId = null,
        public ?string $keywords = null,
        public bool $isCsatEnabled = false,
    ) {}
}
