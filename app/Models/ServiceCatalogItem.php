<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\Urgency;
use DateTimeImmutable;

final readonly class ServiceCatalogItem
{
    /**
     * @param list<array{
     *     name: string,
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
    ) {}
}
