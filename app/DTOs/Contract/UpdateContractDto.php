<?php
declare(strict_types=1);

namespace App\DTOs\Contract;

use App\Enums\ContractStatus;
use App\Enums\ContractType;
use DateTimeImmutable;

final readonly class UpdateContractDto
{
    public function __construct(
        public int $id,
        public string $contractNumber,
        public string $title,
        public ContractType $contractType,
        public string $vendorName,
        public ?string $costCenter,
        public ?float $costAmount,
        public string $costInterval,
        public DateTimeImmutable $startDate,
        public ?DateTimeImmutable $endDate,
        public int $cancellationPeriodDays,
        public int $autoRenewalMonths,
        public ContractStatus $status,
        public int $responsibleUserId,
        public ?string $notes = null,
        public bool $hasCosts = true,
    ) {}
}

