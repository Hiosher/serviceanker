<?php
declare(strict_types=1);

use App\Core\Env;

return [
    'name'             => (string) Env::get('APP_NAME', 'ServiceAnker ITSM'),
    'env'              => (string) Env::get('APP_ENV', 'local'),
    'debug'            => Env::get('APP_DEBUG', 'false') === 'true',
    'url'              => (string) Env::get('APP_URL', 'http://localhost:8080'),
    'timezone'         => 'UTC',
    'display_timezone' => (string) Env::get('APP_DISPLAY_TIMEZONE', 'Europe/Berlin'),
];
