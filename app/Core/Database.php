<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private static ?PDO $instance = null;

    private function __construct() {}

    public static function getConnection(): PDO
    {
        if (self::$instance === null) {
            $host   = (string) Env::get('DB_HOST', '127.0.0.1');
            $port   = Env::get('DB_PORT');
            $name   = (string) Env::get('DB_DATABASE', 'serviceanker');
            $user   = (string) Env::get('DB_USERNAME', 'serviceanker_user');
            $pass   = (string) Env::get('DB_PASSWORD', 'secret_password');
            $socket = Env::get('DB_SOCKET');

            if (!empty($socket)) {
                $dsn = "mysql:unix_socket={$socket};dbname={$name};charset=utf8mb4";
            } else {
                $dsn = "mysql:host={$host};dbname={$name};charset=utf8mb4";
                if (!empty($port) && (string) $port !== '0') {
                    $dsn .= ";port={$port}";
                }
            }

            try {
                self::$instance = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]);
            } catch (PDOException $e) {
                error_log('Database Connection Error: ' . $e->getMessage());
                throw new RuntimeException('Datenbankverbindung konnte nicht hergestellt werden.');
            }
        }

        return self::$instance;
    }
}