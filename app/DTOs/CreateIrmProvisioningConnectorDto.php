<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\IrmConnectorAuthType;

final readonly class CreateIrmProvisioningConnectorDto
{
    public function __construct(
        public string $name,
        public ?int $ciId,
        public string $targetUrl,
        public string $httpMethod = 'POST',
        public IrmConnectorAuthType $authType = IrmConnectorAuthType::NONE,
        public ?string $authHeaderName = null,
        public ?string $authSecret = null,
        public int $timeoutSeconds = 10,
        public bool $isActive = true,
    ) {}
}
