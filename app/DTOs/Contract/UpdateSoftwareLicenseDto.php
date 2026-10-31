<?php
declare(strict_types=1);

namespace App\DTOs\Contract;

use App\Enums\LicenseModel;
use DateTimeImmutable;

final readonly class UpdateSoftwareLicenseDto
{
    public function __construct(
        public int $id,
        public string $name,
        public string $publisher,
        public LicenseModel $licenseModel,
        public int $totalQuantity,
        public ?int $contractId = null,
        public ?DateTimeImmutable $expiryDate = null,
    ) {}
}

