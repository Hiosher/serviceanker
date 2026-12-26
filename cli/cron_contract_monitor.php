<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI-Worker: Automatische Überwachung von Kündigungsfristen
 * Feature: F-035 - IT-Vertragsmanagement & Software-Lizenz-Compliance (SAM)
 *
 * Prüft täglich aktive Verträge auf herannahende Kündigungsfristen (90, 60, 30 Tage)
 * und stellt Benachrichtigungen in die mail_queue ein.
 */

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Container;
use App\Core\Database;
use App\Core\Env;
use App\Core\SystemClock;
use App\Enums\SystemModule;
use App\Services\ContractPolicyEvaluationService;
use App\Services\ContractService;
use App\Services\ModuleManagementService;

require_once __DIR__ . '/bootstrap_cli.php';

$basePath = dirname(__DIR__);
$lockDir  = $basePath . '/storage/logs';
if (!is_dir($lockDir)) {
    mkdir($lockDir, 0775, true);
}

$lockFile   = $lockDir . '/cron_contract_monitor.lock';
$lockHandle = fopen($lockFile, 'c+');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    echo "[SKIP] cron_contract_monitor: Eine andere Instanz läuft bereits (Überlappungsschutz aktiv)." . PHP_EOL;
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
    if (!$moduleService->isEnabled(SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT)) {
        echo "[SKIP] cron_contract_monitor: Modul 'IT-Vertragsmanagement & Lizenz-Compliance' ist derzeit deaktiviert." . PHP_EOL;
        exit(0);
    }

    /** @var ContractService $contractService */
    $contractService = $container->get(ContractService::class);
    $result = $contractService->checkApproachingDeadlines();

    /** @var ContractPolicyEvaluationService $policyService */
    $policyService = $container->get(ContractPolicyEvaluationService::class);
    $policyResult = $policyService->evaluateAllRules();

    echo sprintf(
        "[%s UTC] [OK] cron_contract_monitor: %d Verträge geprüft | %d Fristen-Warnungen versendet | Policy-Audit: %d Regeln, %d offene Verstöße (Neu: %d, Bereinigt: %d).%s",
        gmdate('Y-m-d H:i:s'),
        $result['checked'],
        $result['alertsSent'],
        $policyResult->activeRulesCount,
        $policyResult->totalViolationsCount,
        $policyResult->newViolationsCount,
        $policyResult->resolvedViolationsCount,
        PHP_EOL
    );
} catch (Throwable $e) {
    fwrite(STDERR, "[FEHLER] cron_contract_monitor: " . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}

