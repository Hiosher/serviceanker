<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class CreateCertificationCampaignDto
{
    public function __construct(
        public string $name,
        public int $ciId,
        public int $reviewerId,
        public string $deadline, // Y-m-d
    ) {}
}
