<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\CiStatus;
use App\Enums\CiType;

final readonly class CreateConfigurationItemDto
{
    /**
     * @param array<string, mixed>|null $attributes
     */
    public function __construct(
        public string $ciNumber,
        public string $name,
        public CiType $type,
        public CiStatus $status,
        public ?int $ownerId,
        public ?string $location,
        public ?string $ipAddress,
        public ?array $attributes,
        public ?string $assetTag = null,
        public ?string $barcodeData = null,
    ) {}
}
