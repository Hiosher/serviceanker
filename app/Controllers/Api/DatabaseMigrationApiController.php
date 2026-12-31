<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Database;
use App\Core\Env;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\Database\GenerateDatabaseGrantsDto;
use App\Services\DatabaseGrantGeneratorService;
use App\Services\DatabaseMigrationService;
use Throwable;

final class DatabaseMigrationApiController
{
    public function __construct(
        private ?DatabaseMigrationService $migrationService = null,
        private ?DatabaseGrantGeneratorService $grantGeneratorService = null,
    ) {
        $this->migrationService      = $migrationService ?? new DatabaseMigrationService();
        $this->grantGeneratorService = $grantGeneratorService ?? new DatabaseGrantGeneratorService();
    }

    /**
     * Schritt 1: DSN-Verbindungstest und DDL-Prüfung.
     */
    public function testConnection(Request $request): never
    {
        $config = $this->extractConfig($request);

        $res = $this->migrationService->testConnection($config);
        if ($res['success']) {
            Response::jsonSuccess($res);
        }

        Response::jsonError($res['message'], 400, $res);
    }

    /**
     * Schritt 2: Wartungsmodus aktivieren und Tabellenliste zurückgeben.
     */
    public function startMigration(Request $request): never
    {
        $userId = (int) Session::get('user_id', 0);
        $reason = (string) ($request->input('reason') ?: Translator::trans('admin_settings.database.api.default_reason'));

        $this->migrationService->setMaintenanceMode(true, $reason, $userId);

        Response::jsonSuccess([
            'maintenance' => true,
            'tables'      => $this->migrationService->getTableTransferOrder(),
            'message'     => Translator::trans('admin_settings.database.api.maintenance_started'),
        ]);
    }

    /**
     * Schritt 3: Schema-Erstellung auf Ziel-DB (Ausführen der Ziel-DDLs).
     */
    public function migrateSchema(Request $request): never
    {
        $config = $this->extractConfig($request);

        try {
            $res = $this->migrationService->migrateSchema($config);
            Response::jsonSuccess($res);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('admin_settings.database.api.schema_failed', ['message' => $e->getMessage()]), 500);
        }
    }

    /**
     * Schritt 4: Einzelnen Daten-Chunk (z. B. 500 Zeilen) übertragen.
     */
    public function transferChunk(Request $request): never
    {
        $config = $this->extractConfig($request);
        $table  = (string) $request->input('table', '');
        $offset = max(0, (int) $request->input('offset', 0));
        $limit  = max(1, min(2000, (int) $request->input('limit', 500)));

        if ($table === '') {
            Response::jsonError(Translator::trans('admin_settings.database.api.table_required'), 400);
        }

        try {
            $res = $this->migrationService->transferChunk($config, $table, $offset, $limit);
            Response::jsonSuccess($res);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('admin_settings.database.api.chunk_error', ['table' => $table, 'message' => $e->getMessage()]), 500);
        }
    }

    /**
     * Schritt 5: Validierung (COUNT), .env-Umschaltung, Wartungsmodus aus & Audit-Log.
     */
    public function finalize(Request $request): never
    {
        $config    = $this->extractConfig($request);
        $userId    = (int) Session::get('user_id', 0);
        $ip        = $request->ip();
        $userAgent = $request->userAgent();

        try {
            $res = $this->migrationService->validateAndFinalize($config, $userId, $ip, $userAgent);
            if ($res['success']) {
                Response::jsonSuccess($res);
            }

            Response::jsonError($res['message'], 422, ['discrepancies' => $res['discrepancies']]);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('admin_settings.database.api.finalize_error', ['message' => $e->getMessage()]), 500);
        }
    }

    /**
     * Bricht den Vorgang ab und beendet den Wartungsmodus.
     */
    public function cancel(Request $request): never
    {
        $this->migrationService->setMaintenanceMode(false);
        Response::jsonSuccess([
            'maintenance' => false,
            'message'     => Translator::trans('admin_settings.database.api.cancelled'),
        ]);
    }

    /**
     * Ruft den aktuellen Status ab.
     */
    public function status(Request $request): never
    {
        $isDemo = \App\Core\DemoMode::isEnabled();

        Response::jsonSuccess([
            'active_driver'    => Database::getDriver(),
            'host'             => $isDemo ? 'demo-db.internal' : DatabaseMigrationService::maskHost((string) Env::get('DB_HOST', '127.0.0.1')),
            'database'         => $isDemo ? 'serviceanker_demo' : DatabaseMigrationService::maskIdentifier((string) Env::get('DB_DATABASE', 'serviceanker')),
            'maintenance_mode' => $this->migrationService->isMaintenanceMode(),
            'maintenance_info' => $this->migrationService->getMaintenanceDetails(),
            'transfer_tables'  => $this->migrationService->getTableTransferOrder(),
        ]);
    }

    /**
     * Erzeugt RDBMS-Berechtigungsskripte und .env-Snippets für das gewählte Rollenmodell (F-030).
     */
    public function generateGrants(Request $request): never
    {
        $isDemo      = \App\Core\DemoMode::isEnabled();
        $tier        = (string) $request->input('tier', 'b');
        $driver      = (string) $request->input('driver', Database::getDriver());
        $defaultDb   = $isDemo ? 'serviceanker_demo' : (string) Env::get('DB_DATABASE', 'serviceanker');
        $defaultApp  = $isDemo ? 'serviceanker_app' : (string) Env::get('DB_USERNAME', 'serviceanker_app');
        $defaultMig  = $isDemo ? 'serviceanker_migrator' : (string) (Env::get('DB_MIGRATION_USERNAME') ?: 'serviceanker_migrator');
        $defaultAud  = $isDemo ? 'serviceanker_auditor' : (string) (Env::get('DB_AUDIT_READONLY_USERNAME') ?: 'serviceanker_auditor');
        $database    = (string) $request->input('database', $defaultDb);
        $appUser     = (string) $request->input('app_user', $defaultApp);
        $appPass     = (string) $request->input('app_pass', '');
        $migUser     = (string) $request->input('migrator_user', $defaultMig);
        $migPass     = (string) $request->input('migrator_pass', '');
        $audUser     = (string) $request->input('auditor_user', $defaultAud);
        $audPass     = (string) $request->input('auditor_pass', '');
        $host        = (string) $request->input('host', '%');
        $schema      = (string) $request->input('schema', $driver === 'sqlsrv' ? 'dbo' : 'public');
        $environment = $request->input('environment');

        $dto = new GenerateDatabaseGrantsDto(
            tier:             $tier,
            driver:           $driver,
            database:         $database,
            appUser:          $appUser,
            appPassword:      $appPass !== '' ? $appPass : null,
            migratorUser:     $migUser !== '' ? $migUser : null,
            migratorPassword: $migPass !== '' ? $migPass : null,
            auditorUser:      $audUser !== '' ? $audUser : null,
            auditorPassword:  $audPass !== '' ? $audPass : null,
            host:             $host !== '' ? $host : '%',
            schema:           $schema !== '' ? $schema : 'public',
            environment:      is_string($environment) && trim($environment) !== '' ? trim($environment) : null,
        );

        try {
            $serverSoftware = (string) $request->server('SERVER_SOFTWARE', '');
            $result = $this->grantGeneratorService->generateFromDto($dto, $serverSoftware);
            Response::jsonSuccess($result);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('admin_settings.database.api.grants_error', ['message' => $e->getMessage()]), 400);
        }
    }

    /**
     * Führt eine Live-Diagnoseprüfung der RDBMS-Härtung und Berechtigungen durch (F-030).
     */
    public function verifyHardening(Request $request): never
    {
        try {
            $status = $this->grantGeneratorService->verifyHardening();

            $checks = array_map(static fn($c) => [
                'key'     => $c->key,
                'title'   => $c->title,
                'status'  => $c->status,
                'message' => $c->message,
                'details' => $c->details,
            ], $status->checks);

            Response::jsonSuccess([
                'active_tier'        => $status->activeTier,
                'active_tier_label'  => $status->activeTierLabel,
                'driver'             => $status->driver,
                'database'           => $status->database,
                'runtime_user'       => $status->runtimeUser,
                'migration_user'     => $status->migrationUser,
                'auditor_user'       => $status->auditorUser,
                'has_migration_user' => $status->hasMigrationUser,
                'has_auditor_user'   => $status->hasAuditorUser,
                'is_hardened'        => $status->isHardened,
                'checks'             => $checks,
            ]);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('admin_settings.database.api.verify_error', ['message' => $e->getMessage()]), 500);
        }
    }

    /**
     * Extrahiert die Ziel-Konfiguration aus dem Request.
     *
     * @return array<string, mixed>
     */
    private function extractConfig(Request $request): array
    {
        // Unterstützung für verschachteltes `target` Objekt oder flache Parameter
        $target = $request->input('target');
        if (is_array($target)) {
            $src = $target;
        } else {
            $src = $request->all();
        }

        $driver = strtolower(trim((string) ($src['driver'] ?? 'mysql')));
        if (!in_array($driver, ['mysql', 'pgsql', 'sqlsrv'], true)) {
            Response::jsonError(Translator::trans('admin_settings.database.api.unsupported_driver'), 400);
        }

        $host = trim((string) ($src['host'] ?? ''));
        if ($host === '') {
            Response::jsonError('Datenbank-Host darf nicht leer sein.', 400);
        }

        $allowedSslModes = ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'];
        $rawSslMode = strtolower(trim((string) ($src['ssl_mode'] ?? 'require')));
        $sslMode = in_array($rawSslMode, $allowedSslModes, true) ? $rawSslMode : 'require';

        // SA-AUD-M03: Sichere Produktions-TLS-Defaults (trust_server_certificate = false, encrypt = true, ssl_mode = require)
        return [
            'driver'                   => $driver,
            'host'                     => $host,
            'port'                     => !empty($src['port']) ? (int) $src['port'] : null,
            'database'                 => (string) ($src['database'] ?? 'serviceanker'),
            'username'                 => (string) ($src['username'] ?? ''),
            'password'                 => (string) ($src['password'] ?? ''),
            'trust_server_certificate' => isset($src['trust_server_certificate'])
                ? filter_var($src['trust_server_certificate'], FILTER_VALIDATE_BOOL)
                : false,
            'encrypt'                  => isset($src['encrypt'])
                ? filter_var($src['encrypt'], FILTER_VALIDATE_BOOL)
                : true,
            'ssl_mode'                 => $sslMode,
        ];
    }
}
