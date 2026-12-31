<?php
declare(strict_types=1);

/**
 * ServiceAnker - CLI Database Seeder Entrypoint
 *
 * Unterstützt zwei Seeding-Modi:
 * 1. Basis / Core (--core-only):
 *    - 6 ITIL-Standardrollen
 *    - Standardberechtigungen & Rollen-Matrix
 *    - Zwei System-Admin-Konten ('admin' & 'admin2' für das 4-Augen-Prinzip)
 *    - Standard-Service-Center (IT) & System-Vorlagen
 * 2. Vollständig mit Testdaten (--with-test-data):
 *    - Alle Core-Daten PLUS
 *    - Test-Benutzer für alle Rollen
 *    - Hierarchische Standorte & Räume (Locations) inkl. Benutzer- & Asset-Verknüpfung
 *    - Beispiel-Tickets (Incident & Request) inkl. Notizen & SLA
 *    - CMDB-Assets & Relationen
 *    - KEDB & Wissensdatenbank-Artikel
 *    - Identity & Rights Management (IRM) Demodaten
 *
 * Aufruf im Container:
 *   docker compose exec app php cli/seed.php --core-only [--locale=de|en]
 *   docker compose exec app php cli/seed.php --with-test-data [--locale=de|en]
 *
 * Aufruf lokal:
 *   php cli/seed.php [--core-only | --with-test-data] [--locale=de|en] [--admin-password=...]
 */

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__, 2));
require_once __DIR__ . '/DatabaseSeeder.php';

// CLI-Streams sicherstellen (auch bei Ausführung via php-cgi auf Shared Webhosting wie Strato/1&1)
if (!defined('STDERR')) {
    call_user_func('define', 'STDERR', fopen('php://stderr', 'w') ?: fopen('php://output', 'w'));
}
if (!defined('STDOUT')) {
    call_user_func('define', 'STDOUT', fopen('php://stdout', 'w') ?: fopen('php://output', 'w'));
}
if (!defined('STDIN')) {
    call_user_func('define', 'STDIN', fopen('php://stdin', 'r'));
}

require_once dirname(__DIR__, 2) . '/app/Core/CliGuard.php';
\App\Core\CliGuard::assertCli();

// 1. .env Datei laden
$baseDir = dirname(__DIR__, 2);
$envFile = $baseDir . '/.env';
$envFound = false;
if (!file_exists($envFile) && file_exists($baseDir . '/.env.serviceanker')) {
    $envFile = $baseDir . '/.env.serviceanker';
}
if (file_exists($envFile)) {
    $envFound = true;
    \App\Core\Env::load($envFile);
}

// 2. CLI-Argumente parsen
$longopts = [
    'core-only',
    'no-test-data',
    'with-test-data',
    'test-data',
    'locale:',
    'admin-password:',
    'help',
    'h',
];
$options = getopt('h', $longopts);

if (isset($options['admin-password']) && is_string($options['admin-password']) && trim($options['admin-password']) !== '') {
    fwrite(STDERR, "⚠️  [SICHERHEIT] --admin-password wurde per CLI-Argument übergeben (sichtbar in Prozesslisten). Nutze bevorzugt die Umgebungsvariable ADMIN_INITIAL_PASSWORD." . PHP_EOL);
}

if (isset($options['help']) || isset($options['h'])) {
    echo "=============================================================" . PHP_EOL;
    echo " ServiceAnker Database Seeder" . PHP_EOL;
    echo "=============================================================" . PHP_EOL;
    echo "Verwendung: php cli/seed.php [Optionen]" . PHP_EOL . PHP_EOL;
    echo "Optionen:" . PHP_EOL;
    echo "  --core-only          Nur 6 ITIL-Standardrollen, Berechtigungen und" . PHP_EOL;
    echo "                       zwei System-Admin-Konten (4AP) einspielen (Produktivbetrieb)." . PHP_EOL;
    echo "  --with-test-data     Zusätzliche Testdaten einspielen (Test-Benutzer," . PHP_EOL;
    echo "                       Standorte & Räume, Beispiel-Tickets, CMDB-Assets, KEDB & IRM)." . PHP_EOL;
    echo "  --locale=de|en       Initialsprache für Core- & Demo-Seed-Daten (Standard: APP_LOCALE / de)." . PHP_EOL;
    echo "  --admin-password=PW  Initialpasswort für den Admin-Account festlegen." . PHP_EOL;
    echo "  --help, -h           Zeigt diese Hilfe an." . PHP_EOL . PHP_EOL;
    echo "Steuerung über Environment / .env:" . PHP_EOL;
    echo "  APP_LOCALE=de|en     Initialsprache (Fallback: de)" . PHP_EOL;
    echo "  SEED_TEST_DATA=false (Core-Only) | true (Inklusive Testdaten)" . PHP_EOL;
    echo "  ADMIN_INITIAL_PASSWORD=... (Admin-Initialpasswort)" . PHP_EOL;
    exit(0);
}

// Sprache ermitteln: --locale hat Vorrang vor APP_LOCALE; strikte Validierung via LocaleRegistry (Fallback: de)
$rawLocale = null;
if (isset($options['locale'])) {
    $optLocale = is_array($options['locale']) ? end($options['locale']) : $options['locale'];
    if (is_string($optLocale) && trim($optLocale) !== '') {
        $rawLocale = $optLocale;
    }
}
if ($rawLocale === null) {
    $rawLocale = (string) \App\Core\Env::get('APP_LOCALE', 'de');
}
$candidateLocale = strtolower(trim($rawLocale));
$locale = (\App\Core\LocaleRegistry::isValidCode($candidateLocale) && in_array($candidateLocale, ['de', 'en'], true))
    ? $candidateLocale
    : 'de';
\App\Core\LocaleContext::set($locale);

// Modus ermitteln: CLI-Flags haben Vorrang vor .env / Umgebungsvariablen
$withTestData = null;

if (isset($options['core-only']) || isset($options['no-test-data'])) {
    $withTestData = false;
} elseif (isset($options['with-test-data']) || isset($options['test-data'])) {
    $withTestData = true;
}

if ($withTestData === null) {
    $envSeed = \App\Core\Env::get('SEED_TEST_DATA');
    if ($envSeed !== null && $envSeed !== '') {
        $envSeedLower = strtolower(trim((string) $envSeed));
        $withTestData = in_array($envSeedLower, ['1', 'true', 'yes', 'on'], true);
    } else {
        // Fail-Closed (SEC-10): Testdaten nur in expliziten Dev-/Test-Umgebungen automatisch anlegen (nicht auf staging/production)
        $appEnv = strtolower(trim((string) \App\Core\Env::get('APP_ENV', 'production')));
        $withTestData = in_array($appEnv, ['local', 'dev', 'development', 'testing'], true);
    }
}

$adminPassword = null;
if (isset($options['admin-password']) && is_string($options['admin-password']) && $options['admin-password'] !== '') {
    $adminPassword = (string) $options['admin-password'];
} else {
    $envPw = \App\Core\Env::get('ADMIN_INITIAL_PASSWORD');
    if ($envPw !== null && $envPw !== '') {
        $adminPassword = (string) $envPw;
    }
}

// 3. Datenbankverbindung herstellen (unterstützt MySQL, MS-SQL & PostgreSQL)
$appEnv = strtolower(trim((string) \App\Core\Env::get('APP_ENV', 'production')));
$isDevOrTest = in_array($appEnv, ['local', 'dev', 'development', 'testing'], true);
$driver = strtolower((string) \App\Core\Env::get('DB_DRIVER', 'mysql'));
if ($driver === 'mariadb') {
    $driver = 'mysql';
}
$host      = (string) \App\Core\Env::get('DB_HOST', '127.0.0.1');
$port      = \App\Core\Env::get('DB_PORT');
$db        = (string) \App\Core\Env::get('DB_DATABASE', 'serviceanker');
$user      = (string) \App\Core\Env::get('DB_USERNAME', 'serviceanker_user');
$pass      = (string) \App\Core\Env::get('DB_PASSWORD', !$isDevOrTest ? '' : 'secret_password');
$socket    = \App\Core\Env::get('DB_SOCKET');
$trustCert = \App\Core\Env::get('DB_TRUST_SERVER_CERTIFICATE', $isDevOrTest ? 'true' : 'false');
$encrypt   = \App\Core\Env::get('DB_ENCRYPT', 'true');
$sslMode   = \App\Core\Env::get('DB_SSL_MODE', $isDevOrTest ? 'prefer' : 'require');
$sslCa     = \App\Core\Env::get('DB_SSL_CA');

if (!$isDevOrTest) {
    if ($pass === 'secret_password' || $pass === 'root_secret' || ($driver !== 'sqlite' && $pass === '')) {
        fwrite(STDERR, "❌ [SICHERHEIT] Standard- oder leeres DB_PASSWORD ist außerhalb expliziter Dev-/Test-Umgebungen unzulässig." . PHP_EOL);
        exit(1);
    }
    $appKey = trim((string) \App\Core\Env::get('APP_KEY', ''));
    if ($appKey === '') {
        fwrite(STDERR, "❌ [SICHERHEIT] APP_KEY darf außerhalb expliziter Dev-/Test-Umgebungen nicht leer sein." . PHP_EOL);
        exit(1);
    }
}

$dbConfig = [
    'driver'                   => $driver,
    'host'                     => $host,
    'port'                     => $port,
    'database'                 => $db,
    'username'                 => $user,
    'password'                 => $pass,
    'socket'                   => $socket,
    'trust_server_certificate' => $trustCert,
    'encrypt'                  => $encrypt,
    'ssl_mode'                 => $sslMode,
    'ssl_ca'                   => $sslCa,
];

try {
    $pdo = \App\Core\Database::createConnection($dbConfig);
} catch (Throwable $e) {
    fwrite(STDERR, "[FEHLER] Datenbankverbindung fehlgeschlagen ({$driver}): " . $e->getMessage() . PHP_EOL);
    $hasRuntimeEnv = $envFound || getenv('DB_HOST') !== false || getenv('DB_USERNAME') !== false || file_exists('/.dockerenv');
    if (!$hasRuntimeEnv) {
        fwrite(STDERR, PHP_EOL . "⚠️  Hinweis: Die Konfigurationsdatei '.env' wurde nicht gefunden ({$envFile})." . PHP_EOL);
    } else {
        fwrite(STDERR, PHP_EOL . "ℹ️  Verwendete Verbindungsdaten:" . PHP_EOL);
        fwrite(STDERR, "   DB_DRIVER:   {$driver}" . PHP_EOL);
        fwrite(STDERR, "   DB_HOST:     {$host}" . PHP_EOL);
        fwrite(STDERR, "   DB_PORT:     " . ($port !== null ? $port : '(Standard)') . PHP_EOL);
        fwrite(STDERR, "   DB_DATABASE: {$db}" . PHP_EOL);
        fwrite(STDERR, "   DB_USERNAME: {$user}" . PHP_EOL);
    }
    exit(1);
}

// 4. Seeder ausführen
try {
    \Database\Seeds\DatabaseSeeder::run(
        pdo:           $pdo,
        withTestData:  $withTestData,
        adminPassword: $adminPassword,
        logger:        static function (string $msg): void {
            echo $msg . PHP_EOL;
        },
        locale:        $locale,
    );
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "[FEHLER] Seeding abgebrochen: " . $e->getMessage() . PHP_EOL);
    exit(1);
}
