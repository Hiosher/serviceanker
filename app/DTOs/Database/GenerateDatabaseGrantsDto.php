<?php
declare(strict_types=1);

namespace App\DTOs\Database;

/**
 * Parameter-DTO zur Generierung von RDBMS-Grant-Skripten und .env-Snippets.
 */
final readonly class GenerateDatabaseGrantsDto
{
    /**
     * @param string      $tier              Ziel-Stufe ('a' = Single-User, 'b' = Least Privilege 2-User, 'c' = Compliance 3-User)
     * @param string      $driver            RDBMS-Treiber (mysql, pgsql, sqlsrv)
     * @param string      $database          Datenbankname
     * @param string      $appUser           Runtime-Benutzername
     * @param string|null $appPassword       Passwort für Runtime-User (oder Platzhalter)
     * @param string|null $migratorUser      Migrations-Benutzername (für Stufe b/c)
     * @param string|null $migratorPassword  Passwort für Migrations-User
     * @param string|null $auditorUser       Auditor-Benutzername (für Stufe c)
     * @param string|null $auditorPassword   Passwort für Auditor-User
     * @param string      $host              Host-Maske (MySQL, z. B. '%')
     * @param string      $schema            Schema (PostgreSQL/MSSQL, z. B. 'public' oder 'dbo')
     * @param string|null $environment       Ziel-Installationsumgebung (docker_local, docker_external, linux_bare_metal, windows_iis)
     */
    public function __construct(
        public string $tier,
        public string $driver,
        public string $database,
        public string $appUser,
        public ?string $appPassword = null,
        public ?string $migratorUser = null,
        public ?string $migratorPassword = null,
        public ?string $auditorUser = null,
        public ?string $auditorPassword = null,
        public string $host = '%',
        public string $schema = 'public',
        public ?string $environment = null,
    ) {}
}

