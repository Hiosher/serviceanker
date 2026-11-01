<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class OidcDiscoveryDto
{
    /**
     * @param list<string> $responseTypesSupported
     * @param list<string> $scopesSupported
     */
    public function __construct(
        public string $issuer,
        public string $authorizationEndpoint,
        public string $tokenEndpoint,
        public ?string $userinfoEndpoint = null,
        public ?string $jwksUri = null,
        public ?string $endSessionEndpoint = null,
        public array $responseTypesSupported = ['code'],
        public array $scopesSupported = ['openid', 'profile', 'email'],
    ) {}
}

