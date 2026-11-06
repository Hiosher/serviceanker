<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI-Worker: Automatische CMDB-Datenqualitätsprüfung (Configuration Policies)
 * Feature: F-043 - Service Configuration Management (SACM)
 *
 * Führt zyklisch alle aktiven Configuration Policy Rules aus und aktualisiert Verstöße.
 */

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Container;
use App\Core\Database;
use App\Core\Env;
use App\Core\SystemClock;
use App\Enums\SystemModule;
use App\Services\CiPolicyEvaluationService;
use App\Services\ModuleManagementService;

require_once __DIR__ . '/bootstrap_cli.php';

$basePath = dirname(__DIR__);
$lockDir  = $basePath . '/storage/logs';
if (!is_dir($lockDir)) {
    mkdir($lockDir, 0775, true);
}

$lockFile   = $lockDir . '/cron_sacm_policy_audit.lock';
$lockHandle = fopen($lockFile, 'c+');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    echo "[SKIP] cron_sacm_policy_audit: Eine andere Instanz läuft bereits (Überlappungsschutz aktiv)." . PHP_EOL;
    exit(0);
}

try {
    require_once $basePath . '/app/Core/Autoloader.php';
    Autoloader::register($basePath);
    Env::load($basePath . '/.env');
    date_default_timezone_set('UTC');

    $container = Container::getInstance();
    $container->singleton(PDO::class, static fn(): PDO => Database::getConnection());
    $container->singleton(ClockInterface::class, static fn(): ClockInterface => new SystemClock());

    /** @var ModuleManagementService $moduleService */
    $moduleService = $container->get(ModuleManagementService::class);
    if (!$moduleService->isEnabled(SystemModule::CMDB)) {
        echo "[SKIP] cron_sacm_policy_audit: Modul 'CMDB' ist derzeit deaktiviert." . PHP_EOL;
        exit(0);
    }

    /** @var CiPolicyEvaluationService $policyService */
    $policyService = $container->get(CiPolicyEvaluationService::class);
    $result = $policyService->evaluateAllRules();

    echo sprintf(
        "[%s UTC] [OK] cron_sacm_policy_audit: %d CIs geprüft | %d Regeln ausgewertet | %d offene Verstöße (Neu: %d, Bereinigt: %d).%s",
        gmdate('Y-m-d H:i:s'),
        $result->evaluatedCisCount,
        $result->activeRulesCount,
        $result->totalViolationsCount,
        $result->newViolationsCount,
        $result->resolvedViolationsCount,
        PHP_EOL
    );
} catch (Throwable $e) {
    fwrite(STDERR, "[FEHLER] cron_sacm_policy_audit: " . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}

