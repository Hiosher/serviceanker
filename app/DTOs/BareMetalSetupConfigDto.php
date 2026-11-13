<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class BareMetalSetupConfigDto
{
    public function __construct(
        public string $appUrl = 'http://localhost',
        public string $appEnv = 'production',
        public int $appPort = 80,
        public string $appTimezone = 'UTC',
        public string $appDisplayTimezone = 'Europe/Berlin',
        public string $dbDriver = 'mysql',
        public string $dbHost = '127.0.0.1',
        public int $dbPort = 3306,
        public string $dbDatabase = 'serviceanker',
        public string $dbUsername = 'serviceanker_user',
        public string $dbPassword = '',
        public bool $dbTrustServerCertificate = true,
        public bool $dbEncrypt = true,
        public string $dbSslMode = 'prefer',
        public string $webServerType = 'apache',
        public string $serverName = 'localhost',
        public string $phpFpmSocket = '/run/php/php8.4-fpm.sock',
        public string $serviceUser = 'www-data',
        public string $basePath = '',
        public string $phpCgiPath = 'C:\Program Files\PHP\v8.4\php-cgi.exe',
        public string $iisSiteName = 'ServiceAnker',
        public string $iisCertThumbprint = '',
    ) {}
}
