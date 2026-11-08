<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

final readonly class ExecuteProcurementTransitionDto
{
    public function __construct(
        public int $procurementId,
        public int $actorUserId,
        public bool $createCmdbCi = true,
        public string $cmdbCriticality = 'medium',
        public bool $createSamContract = true,
        public int $contractCancellationDays = 90,
        public int $contractRenewalMonths = 12,
        public bool $createSamLicensePool = true,
        public string $licenseMetric = 'named_user',
        public bool $createRolloutChange = true,
        public ?string $transitionNotes = null,
        public ?string $cmdbCiType = null,
    ) {}
}

