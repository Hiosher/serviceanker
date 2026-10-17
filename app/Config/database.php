<?php
declare(strict_types=1);

use App\Core\Env;

return [
    'host'     => (string) Env::get('DB_HOST', '127.0.0.1'),
    'port'     => (int) Env::get('DB_PORT', 3306),
    'database' => (string) Env::get('DB_DATABASE', 'serviceanker'),
    'username' => (string) Env::get('DB_USERNAME', 'serviceanker_user'),
    'password' => (string) Env::get('DB_PASSWORD', 'secret_password'),
    'charset'  => 'utf8mb4',
];
