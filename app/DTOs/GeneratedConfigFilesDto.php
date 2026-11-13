<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class GeneratedConfigFilesDto
{
    public function __construct(
        public string $apacheVhost,
        public string $nginxVhost,
        public string $systemdWorkerService,
        public string $cronConfig,
        public string $logrotateConfig,
        public string $iisWebConfig = '',
        public string $iisProvisioningScript = '',
        public string $windowsWorkerTaskScript = '',
        public string $phpWindowsIni = '',
    ) {}
}
