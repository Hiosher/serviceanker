<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Database;
use App\Core\Env;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\DatabaseMigrationService;
use Throwable;

final class DatabaseMigrationApiController
{
    public function __construct(
        private ?DatabaseMigrationService $migrationService = null
    ) {
        $this->migrationService = $migrationService ?? new DatabaseMigrationService();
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
        $reason = (string) ($request->input('reason') ?: 'Live-Datenbankmigration auf externe Unternehmens-Datenbank');

        $this->migrationService->setMaintenanceMode(true, $reason, $userId);

        Response::jsonSuccess([
            'maintenance' => true,
            'tables'      => $this->migrationService->getTableTransferOrder(),
            'message'     => 'Wartungsmodus erfolgreich aktiviert. Schreibzugriffe sind für reguläre Benutzer gesperrt.',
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
            Response::jsonError('Schema-Migration fehlgeschlagen: ' . $e->getMessage(), 500);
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
            Response::jsonError('Tabellenname ist erforderlich.', 400);
        }

        try {
            $res = $this->migrationService->transferChunk($config, $table, $offset, $limit);
            Response::jsonSuccess($res);
        } catch (Throwable $e) {
            Response::jsonError("Fehler beim Übertragen der Tabelle '{$table}': " . $e->getMessage(), 500);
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
            Response::jsonError('Fehler bei der Migration-Finalisierung: ' . $e->getMessage(), 500);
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
            'message'     => 'Wartungsmodus wurde aufgehoben und der Migrationsvorgang abgebrochen.',
        ]);
    }

    /**
     * Ruft den aktuellen Status ab.
     */
    public function status(Request $request): never
    {
        Response::jsonSuccess([
            'active_driver'    => Database::getDriver(),
            'host'             => DatabaseMigrationService::maskHost((string) Env::get('DB_HOST', '127.0.0.1')),
            'database'         => DatabaseMigrationService::maskIdentifier((string) Env::get('DB_DATABASE', 'serviceanker')),
            'maintenance_mode' => $this->migrationService->isMaintenanceMode(),
            'maintenance_info' => $this->migrationService->getMaintenanceDetails(),
            'transfer_tables'  => $this->migrationService->getTableTransferOrder(),
        ]);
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

        return [
            'driver'                   => (string) ($src['driver'] ?? 'mysql'),
            'host'                     => (string) ($src['host'] ?? '127.0.0.1'),
            'port'                     => !empty($src['port']) ? (int) $src['port'] : null,
            'database'                 => (string) ($src['database'] ?? 'serviceanker'),
            'username'                 => (string) ($src['username'] ?? ''),
            'password'                 => (string) ($src['password'] ?? ''),
            'trust_server_certificate' => $src['trust_server_certificate'] ?? true,
            'encrypt'                  => $src['encrypt'] ?? true,
            'ssl_mode'                 => (string) ($src['ssl_mode'] ?? 'prefer'),
        ];
    }
}
