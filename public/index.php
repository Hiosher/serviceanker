<?php
declare(strict_types=1);

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Container;
use App\Core\Database;
use App\Core\Env;
use App\Core\EventDispatcher;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Core\SystemClock;
use App\Middleware\CsrfMiddleware;
use App\Middleware\HttpsEnforcementMiddleware;
use App\Middleware\RevisorReadOnlyMiddleware;

define('BASE_PATH', dirname(__DIR__));

// 1. Autoloader, View-Helper & Umgebungsvariablen initialisieren
require_once BASE_PATH . '/app/Core/Autoloader.php';
Autoloader::register(BASE_PATH);
require_once BASE_PATH . '/app/Core/View.php';

Env::load(BASE_PATH . '/.env');

// 2. Zeitzone (UTC gemäß Architekturregel 6) & Fehlerbehandlung setzen
date_default_timezone_set((string) Env::get('APP_TIMEZONE', 'UTC'));
$isDebug = Env::get('APP_DEBUG', 'false') === 'true';
ini_set('display_errors', $isDebug ? '1' : '0');
error_reporting(E_ALL);

// 3. Dependency-Injection-Container mit Basis-Singletons registrieren
$container = Container::getInstance();
$container->singleton(PDO::class, static fn(): PDO => Database::getConnection());
$container->singleton(ClockInterface::class, static fn(): ClockInterface => new SystemClock());
$container->singleton(
    EventDispatcher::class,
    static fn(Container $c): EventDispatcher => EventDispatcher::createWithDefaultListeners($c)
);
$container->singleton(
    \App\Services\Contracts\LdapClientInterface::class,
    static fn(Container $c): \App\Services\Contracts\LdapClientInterface => $c->get(\App\Services\LdapClientService::class)
);
$container->singleton(
    \App\Services\MsGraphClientService::class,
    static fn(Container $c): \App\Services\MsGraphClientService => new \App\Services\MsGraphClientService(
        $c->get(ClockInterface::class)
    )
);
$container->singleton(
    \App\Services\Contracts\MsGraphClientInterface::class,
    static fn(Container $c): \App\Services\Contracts\MsGraphClientInterface => $c->get(\App\Services\MsGraphClientService::class)
);
$container->singleton(
    \App\Services\ImportExport\ImportExportRegistry::class,
    static function (Container $c): \App\Services\ImportExport\ImportExportRegistry {
        return new \App\Services\ImportExport\ImportExportRegistry([
            $c->get(\App\Services\ImportExport\CmdbImportExportHandler::class),
            $c->get(\App\Services\ImportExport\LocationImportExportHandler::class),
            $c->get(\App\Services\ImportExport\IrmImportExportHandler::class),
            $c->get(\App\Services\ImportExport\ContractImportExportHandler::class),
            $c->get(\App\Services\ImportExport\UserImportExportHandler::class),
            $c->get(\App\Services\ImportExport\KnowledgeImportExportHandler::class),
            $c->get(\App\Services\ImportExport\ServiceDeskImportExportHandler::class),
        ]);
    }
);
// DemoApiController öffnet erst nach Token-Prüfung die Migrations-DB-Verbindung (DDL-Rechte, F-030/F-073)
$container->bind(
    \App\Controllers\Api\DemoApiController::class,
    static fn(): \App\Controllers\Api\DemoApiController => new \App\Controllers\Api\DemoApiController()
);

// 4. Request erfassen & Router mit globalen Schutz-Middlewares bestücken
$request = Request::capture();
$router  = new Router();

// Globale Sicherheits-Pipeline (greift bei JEDEM Request)
$router->addGlobalMiddleware(HttpsEnforcementMiddleware::class);
$router->addGlobalMiddleware(\App\Middleware\LocaleMiddleware::class);
$router->addGlobalMiddleware(\App\Middleware\MaintenanceModeMiddleware::class);
$router->addGlobalMiddleware(CsrfMiddleware::class);
$router->addGlobalMiddleware(RevisorReadOnlyMiddleware::class);
$router->addGlobalMiddleware(\App\Middleware\DemoModeRestrictionMiddleware::class);

// 5. Routen aus app/Config/routes.php laden
$routesFile = BASE_PATH . '/app/Config/routes.php';
if (file_exists($routesFile)) {
    require_once $routesFile;
}

// 6. Gehärtete Session nur bei bestehender, gültiger Sitzung starten (H-02 / F-119)
// Verhindert Session-Datei-Floods (Disk-/Inode-DoS) durch zustandslose Maschinen-APIs, statische Assets,
// 404-Scanner oder unauthentifizierte GET-Aufrufe (/login, /status, /i18n/*, /appearance/*).
// Schreibzugriffe (Login, Flash-Meldungen, MFA, OIDC) starten die Session bei Bedarf automatisch (Lazy Start);
// anonyme HTML-Formulare nutzen das signierte zustandslose Gast-CSRF-Cookie (SERVICEANKER_GCSRF).
$requestPath = $request->path();
$isSessionBrowserV1Api = preg_match('#^/api/v1/cmdb/\d+/(?:topology|blast-radius)$#', $requestPath) === 1;
$isStatelessMachineApi = (str_starts_with($requestPath, '/api/v1/') && !$isSessionBrowserV1Api)
    || str_starts_with($requestPath, '/api/scim/')
    || $requestPath === '/api/cmdb/external/webhook'
    || $requestPath === '/api/demo/reset';
$isStatelessPublicAsset = str_starts_with($requestPath, '/i18n/')
    || str_starts_with($requestPath, '/appearance/')
    || $requestPath === '/assets/css/custom-scheme.css';
$cookieSid = isset($_COOKIE['SERVICEANKER_SID']) ? trim((string) $_COOKIE['SERVICEANKER_SID']) : '';
$hasExistingSessionCookie = $cookieSid !== '' && Session::hasResumableSessionCookie($cookieSid);

if (!$isStatelessMachineApi && !$isStatelessPublicAsset && $hasExistingSessionCookie && $router->matches($request)) {
    Session::start();
    if (!Session::has('csrf_token')) {
        Session::set('csrf_token', bin2hex(random_bytes(32)));
    }
}

// 7. Request durch die Pipeline schicken
try {
    $router->dispatch($request);
} catch (Throwable $e) {
    $errorRef = \App\Services\SystemLogService::generateErrorReferenceId();
    error_log('[500 Internal Error][Ref: ' . $errorRef . '] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString());
    $fallbackMsg = \App\Core\Translator::trans('errors.http.500_message');
    $msg = $isDebug ? $e->getMessage() : ($fallbackMsg === 'errors.http.500_message' ? 'Ein interner Systemfehler ist aufgetreten.' : $fallbackMsg);
    Response::abort($request, 500, $msg, $errorRef);
}
