<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;

/**
 * Erweiterte PDO-Verbindungsklasse mit transparenter Dialekt-Normalisierung (MySQL, MS-SQL, PostgreSQL).
 */
class DatabaseConnection extends PDO
{
    private string $driverName = 'mysql';

    public function __construct(string $dsn, ?string $username = null, ?string $password = null, ?array $options = null, string $driver = 'mysql')
    {
        parent::__construct($dsn, $username, $password, $options ?? []);
        $this->driverName = strtolower($driver);
    }

    public function getDriverName(): string
    {
        return $this->driverName;
    }

    /**
     * Erkennt reale Datenbankverbindungen (`DatabaseConnection` in Produktion sowie direktes `PDO` z. B. in SQLite-Tests),
     * während uninitialisierte Mock-PDO-Subklassen in Legacy-Unit-Tests sauber abgegrenzt bleiben.
     */
    public static function isRealConnection(PDO $pdo): bool
    {
        return $pdo instanceof self || get_class($pdo) === PDO::class;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $normalized = QueryNormalizer::normalize($query, $this->driverName);
        return parent::prepare($normalized, $options);
    }

    public function exec(string $statement): int|false
    {
        $normalized = QueryNormalizer::normalize($statement, $this->driverName);
        return parent::exec($normalized);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $normalized = QueryNormalizer::normalize($query, $this->driverName);
        if ($fetchMode === null) {
            return parent::query($normalized);
        }
        return parent::query($normalized, $fetchMode, ...$fetchModeArgs);
    }
}
