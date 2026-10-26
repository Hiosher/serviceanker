<?php
declare(strict_types=1);

namespace App\DTOs\Module;

use App\Enums\SystemModule;

final readonly class RequestModuleStateChangeDto
{
    public function __construct(
        public SystemModule $module,
        public bool $requestedState,
        public string $reason,
        public int $requestedByUserId,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
