<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class SslSettingsDto
{
    public bool $hstsIncludeSubdomains;

    public function __construct(
        public bool $forceHttps,
        public bool $hstsEnabled,
        public int $hstsMaxAge,
        bool $hstsIncludeSubdomains = false,
        public bool $hstsPreload = false,
        public ?SslCertificateDetailsDto $certificateDetails = null,
        ?bool $hstsSubdomains = null,
    ) {
        $this->hstsIncludeSubdomains = $hstsSubdomains ?? $hstsIncludeSubdomains;
    }
}
