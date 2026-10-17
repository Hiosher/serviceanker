<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\Urgency;

final readonly class CreateServiceRequestDto
{
    /**
     * @param array<string, mixed> $customFields
     */
    public function __construct(
        public int $catalogItemId,
        public string $title,
        public string $description,
        public Urgency $urgency,
        public array $customFields,
        public int $requesterId,
        public ?UploadedFileDto $attachment,
        public string $ipAddress,
        public string $userAgent,
        public ?int $serviceCenterId = null,
    ) {}
}
