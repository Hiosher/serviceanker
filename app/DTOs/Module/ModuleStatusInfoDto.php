<?php
declare(strict_types=1);

namespace App\DTOs\Module;

use App\Enums\SystemModule;

final readonly class ModuleStatusInfoDto
{
    public function __construct(
        public SystemModule $module,
        public bool $isEnabled,
        public bool $isEnvOverridden,
        public ?bool $envValue,
        public bool $dbValue,
        public bool $hasPendingRequest = false,
        public ?int $pendingRequestId = null,
        public ?bool $pendingRequestedState = null,
        public ?string $pendingRequestedByName = null,
    ) {}
}
