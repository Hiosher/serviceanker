<?php
declare(strict_types=1);

use App\Core\Autoloader;
use App\Core\Env;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\RevisorReadOnlyMiddleware;

define('BASE_PATH', dirname(__DIR__));

// 1. Autoloader & Umgebungsvariablen initialisieren
require_once BASE_PATH . '/app/Core/Autoloader.php';
Autoloader::register(BASE_PATH);

Env::load(BASE_PATH . '/.env');

// 2. Zeitzone & Fehlerbehandlung setzen
date_default_timezone_set(Env::get('APP_TIMEZONE', 'Europe/Berlin'));
$isDebug = Env::get('APP_DEBUG', 'false') === 'true';
ini_set('display_errors', $isDebug ? '1' : '0');
error_reporting(E_ALL);

// 3. Gehärtete Session starten & initiales CSRF-Token sicherstellen
Session::start();
if (!Session::has('csrf_token')) {
    Session::set('csrf_token', bin2hex(random_bytes(32)));
}

// 4. Request erfassen & Router mit globalen Schutz-Middlewares bestücken
$request = Request::capture();
$router  = new Router();

// Globale Sicherheits-Pipeline (greift bei JEDEM Request)
$router->addGlobalMiddleware(CsrfMiddleware::class);
$router->addGlobalMiddleware(RevisorReadOnlyMiddleware::class);

// 5. Routen registrieren (oder aus app/Config/routes.php laden)
$routesFile = BASE_PATH . '/app/Config/routes.php';
if (file_exists($routesFile)) {
    require_once $routesFile;
} else {
    // Minimaler Health-Check für den Erststart von Meilenstein 1
    $router->get('/', static function (Request $req) {
        Response::json([
            'app'         => 'ServiceAnker ITSM',
            'milestone'   => 1,
            'status'      => 'online',
            'role'        => Session::get('role_slug', 'guest'),
            'csrf_ready'  => Session::has('csrf_token'),
        ]);
    });
}

// 6. Request durch die Pipeline schicken
try {
    $router->dispatch($request);
} catch (Throwable $e) {
    $msg = $isDebug ? $e->getMessage() : 'Ein interner Systemfehler ist aufgetreten.';
    Response::abort($request, 500, $msg);
}