<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class SaveOidcConfigDto
{
    /**
     * @param array<string, string> $claimMapping
     * @param list<string> $enforceMfaRoles
     */
    public function __construct(
        public string $providerName,
        public bool $isEnabled,
        public string $discoveryUrl,
        public string $clientId,
        public ?string $clientSecret,
        public string $scopes,
        public array $claimMapping,
        public int $defaultRoleId,
        public array $enforceMfaRoles,
        public int $actorUserId,
        public string $ipAddress,
        public string $userAgent,
    ) {}
}

