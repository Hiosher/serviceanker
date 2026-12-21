<?php
declare(strict_types=1);

namespace App\Core;

final class Env
{
    public static function load(string $filePath): void
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            $candidate = dirname($filePath) . '/.env.serviceanker';
            if (is_file($candidate) && is_readable($candidate)) {
                $filePath = $candidate;
            } else {
                return;
            }
        }

        // In gehärteten Docker-/Bare-Metal-Setups (chmod 600 .env für Host-User/root) liegen
        // Umgebungsvariablen bereits über env_file/EnvironmentFile im Prozess vor; nicht lesbare
        // Dateien dürfen daher keine PHP-Warnung pro Request auslösen.
        $lines = @file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }

            [$key, $val] = explode('=', $line, 2);
            $key = trim($key);
            $val = trim($val);
            if (strlen($val) >= 2 && (($val[0] === '"' && $val[-1] === '"') || ($val[0] === "'" && $val[-1] === "'"))) {
                $val = substr($val, 1, -1);
            }

            if (getenv($key) === false) {
                putenv("{$key}={$val}");
                $_ENV[$key] = $val;
            }
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $val = $_ENV[$key] ?? getenv($key);
        return ($val !== false && $val !== null) ? $val : $default;
    }
}