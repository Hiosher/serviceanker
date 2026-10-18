<?php
declare(strict_types=1);

namespace App\DTOs;

use DateTimeImmutable;

final readonly class SslCertificateDetailsDto
{
    /**
     * @param list<string> $sans
     */
    public function __construct(
        public bool $installed,
        public ?string $commonName = null,
        public ?string $organization = null,
        public ?string $issuerCommonName = null,
        public ?string $issuerOrganization = null,
        public ?DateTimeImmutable $validFrom = null,
        public ?DateTimeImmutable $validUntil = null,
        public int $daysRemaining = 0,
        public bool $isExpired = false,
        public array $sans = [],
        public ?string $serialNumber = null,
        public ?string $signatureAlgorithm = null,
        public ?string $keyType = null,
        public ?int $keyBits = null,
        public ?string $fingerprintSha256 = null,
        public bool $hasChain = false,
    ) {
    }
}
