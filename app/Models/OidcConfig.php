<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Crypto;
use DateTimeImmutable;

final readonly class OidcConfig
{
    /**
     * @param array<string, string> $claimMapping
     * @param list<string> $enforceMfaRoles
     */
    public function __construct(
        public int $id,
        public string $providerName,
        public bool $isEnabled,
        public string $discoveryUrl,
        public string $clientId,
        public string $clientSecretEncrypted,
        public string $scopes,
        public array $claimMapping,
        public int $defaultRoleId,
        public ?string $defaultRoleName,
        public array $enforceMfaRoles,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    public function getClientSecret(): ?string
    {
        return Crypto::decrypt($this->clientSecretEncrypted);
    }
}

