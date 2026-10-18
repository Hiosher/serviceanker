<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class SaveSslCertificateDto
{
    public function __construct(
        public string $certificatePem,
        public string $privateKeyPem,
        public ?string $chainPem = null,
        public ?string $passphrase = null,
    ) {
    }
}
