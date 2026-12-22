<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\IrmConnectorAuthType;

final readonly class UpdateIrmProvisioningConnectorDto
{
    public function __construct(
        public int $id,
        public string $name,
        public ?int $ciId,
        public string $targetUrl,
        public string $httpMethod = 'POST',
        public IrmConnectorAuthType $authType = IrmConnectorAuthType::NONE,
        public ?string $authHeaderName = null,
        public ?string $authSecret = null,
        public bool $clearSecret = false,
        public int $timeoutSeconds = 10,
        public bool $isActive = true,
    ) {}
}
