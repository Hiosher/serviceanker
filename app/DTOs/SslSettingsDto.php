<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class SslSettingsDto
{
    public function __construct(
        public bool $forceHttps,
        public bool $hstsEnabled,
        public int $hstsMaxAge,
        public bool $hstsIncludeSubdomains,
        public bool $hstsPreload,
        public ?SslCertificateDetailsDto $certificateDetails = null,
    ) {
    }
}
