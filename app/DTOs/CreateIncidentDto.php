<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\Impact;
use App\Enums\Urgency;

final readonly class CreateIncidentDto
{
    /**
     * @param list<int> $coRequesterUserIds
     */
    public function __construct(
        public string $title,
        public string $description,
        public string $category,
        public Impact $impact,
        public Urgency $urgency,
        public int $requesterId,
        public ?UploadedFileDto $attachment,
        public string $ipAddress,
        public string $userAgent,
        public ?int $serviceCenterId = null,
        public ?int $createdByUserId = null,
        public array $coRequesterUserIds = [],
        public ?int $ciId = null,
        public ?int $catalogItemId = null,
        public ?int $intakeAreaId = null,
        public bool $captureIntakeSnapshot = false,
        public bool $requireExplicitServiceCenter = false,
    ) {}
}
