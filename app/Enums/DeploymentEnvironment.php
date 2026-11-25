<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Env;

/**
 * Unterstützte Ziel-Installationsumgebungen für Datenbank-Härtung (F-030)
 * und umgebungsspezifische Bereitstellungsanleitungen (F-064).
 */
enum DeploymentEnvironment: string
{
    case DOCKER_LOCAL     = 'docker_local';
    case DOCKER_EXTERNAL  = 'docker_external';
    case LINUX_BARE_METAL = 'linux_bare_metal';
    case WINDOWS_IIS      = 'windows_iis';

    public function label(): string
    {
        return match ($this) {
            self::DOCKER_LOCAL     => 'Docker Compose (Integrierte DB: local-db)',
            self::DOCKER_EXTERNAL  => 'Docker Compose (Externe DB)',
            self::LINUX_BARE_METAL => 'Linux Bare-Metal (Apache / Nginx)',
            self::WINDOWS_IIS      => 'Windows Server (IIS & PHP-FastCGI)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::DOCKER_LOCAL     => 'Docker (Integrierte DB)',
            self::DOCKER_EXTERNAL  => 'Docker (Externe DB)',
            self::LINUX_BARE_METAL => 'Linux Bare-Metal',
            self::WINDOWS_IIS      => 'Windows Server (IIS)',
        };
    }

    public function isDocker(): bool
    {
        return $this === self::DOCKER_LOCAL || $this === self::DOCKER_EXTERNAL;
    }

    /**
     * Standard-Host-Filter für MySQL/MariaDB je nach Netzwerk-Topologie.
     * Container kommunizieren über wechselnde Bridge-IPs ('%'), Bare-Metal lokal über 'localhost'.
     */
    public function defaultMysqlHostFilter(): string
    {
        return $this->isDocker() ? '%' : 'localhost';
    }

    public static function fromString(?string $value): ?self
    {
        if ($value === null) {
            return null;
        }

        $normalized = strtolower(trim($value));
        if ($normalized === '') {
            return null;
        }

        return match ($normalized) {
            'docker_local', 'docker-local', 'docker'                 => self::DOCKER_LOCAL,
            'docker_external', 'docker-external', 'docker-ext'       => self::DOCKER_EXTERNAL,
            'linux_bare_metal', 'linux-bare-metal', 'linux',
            'bare-metal', 'bare_metal'                               => self::LINUX_BARE_METAL,
            'windows_iis', 'windows-iis', 'windows', 'win', 'iis'    => self::WINDOWS_IIS,
            default                                                  => null,
        };
    }

    /**
     * Erkennt die aktuelle Laufzeitumgebung anhand von Container-Markern,
     * aktiver DB-Konfiguration und Betriebssystem.
     */
    public static function detectCurrent(
        ?string $driver = null,
        ?string $dbHost = null,
        ?string $composeProfiles = null,
        ?bool $isDockerOverride = null,
        ?string $osFamilyOverride = null,
        ?string $serverSoftwareOverride = null,
    ): self {
        $isDocker = $isDockerOverride ?? (
            trim((string) Env::get('CONTAINER_ROLE', '')) !== ''
            || self::hasDockerEnvMarker()
        );

        if ($isDocker) {
            $effectiveDriver   = strtolower(trim($driver ?? (string) Env::get('DB_DRIVER', 'mysql')));
            $effectiveHost     = strtolower(trim($dbHost ?? (string) Env::get('DB_HOST', 'db')));
            $effectiveProfiles = strtolower(trim($composeProfiles ?? (string) Env::get('COMPOSE_PROFILES', '')));

            $isMysql = in_array($effectiveDriver, ['mysql', 'mariadb'], true);
            if ($isMysql && ($effectiveHost === 'db' || str_contains($effectiveProfiles, 'local-db'))) {
                return self::DOCKER_LOCAL;
            }

            return self::DOCKER_EXTERNAL;
        }

        $osFamily = $osFamilyOverride ?? PHP_OS_FAMILY;
        $serverSw = $serverSoftwareOverride ?? '';
        if (
            stripos($osFamily, 'Windows') !== false
            || ($osFamilyOverride === null && DIRECTORY_SEPARATOR === '\\')
            || stripos($serverSw, 'IIS') !== false
        ) {
            return self::WINDOWS_IIS;
        }

        return self::LINUX_BARE_METAL;
    }

    /**
     * Vermeidet open_basedir-Warnungen in gehärteten PHP-Umgebungen (docker/php-security.ini).
     */
    private static function hasDockerEnvMarker(): bool
    {
        $openBasedir = trim((string) ini_get('open_basedir'));
        if ($openBasedir !== '') {
            $allowedRoots = explode(PATH_SEPARATOR, $openBasedir);
            $rootAllowed = false;
            foreach ($allowedRoots as $entry) {
                $clean = rtrim(trim($entry), '/\\');
                if ($clean === '' || $clean === '/.dockerenv') {
                    $rootAllowed = true;
                    break;
                }
            }
            if (!$rootAllowed) {
                return false;
            }
        }

        return @file_exists('/.dockerenv');
    }
}
