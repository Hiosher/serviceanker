#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * ServiceAnker Universal Worker CLI
 *
 * Verwendungsbeispiele:
 *   php bin/worker.php run-all          (Einmaldurchlauf aller periodischen Jobs – ideal für Windows Task Scheduler / Cron)
 *   php bin/worker.php daemon           (Dauerläufer-Schleife – ideal für Systemd / Windows-Dienst)
 *   php bin/worker.php list-periodic    (Gibt alle periodischen CLI-Skripte zeilenweise aus – Single Source of Truth für Docker-Worker)
 *   php bin/worker.php irm:provision
 *   php bin/worker.php irm:lifecycle
 *   php bin/worker.php mail:queue
 *   php bin/worker.php mail:ingest
 *   php bin/worker.php webhook:queue
 *   php bin/worker.php sla:check
 *   php bin/worker.php ticket:auto-close
 *   php bin/worker.php ticket:follow-up
 *   php bin/worker.php procurement:sla
 *   php bin/worker.php contract:monitor
 *   php bin/worker.php cmdb:sync
 *   php bin/worker.php cmdb:queue
 *   php bin/worker.php sacm:audit
 *   php bin/worker.php vuln:sla
 *   php bin/worker.php vuln:feeds
 *   php bin/worker.php vuln:scanners
 *   php bin/worker.php vuln:recorrelate
 *   php bin/worker.php logs:rotate [--force]
 *   php bin/worker.php locks:check [--prune] [--strict]
 *   php bin/worker.php gdpr:cleanup
 */

$action = $argv[1] ?? 'help';
if ($action === 'locks:check') {
    // Diagnose- & Bereinigungs-Check muss auch während aktivem Wartungsmodus ausführbar sein
    putenv('ALLOW_DURING_MAINTENANCE=1');
}

require_once dirname(__DIR__) . '/cli/bootstrap_cli.php';

$basePath = dirname(__DIR__);

$isMaintenanceActive = static function () use ($basePath): bool {
    $primaryFlag = getenv('SERVICEANKER_MAINTENANCE_FLAG') ?: ($basePath . '/storage/maintenance.flag');
    $altFlag     = $basePath . '/app/storage/maintenance.flag';
    return getenv('ALLOW_DURING_MAINTENANCE') !== '1' && (file_exists($primaryFlag) || file_exists($altFlag));
};

/**
 * Führt eine Liste von CLI-Cron-Skripten sicher in einem Unterprozess aus.
 *
 * @param list<string> $scripts
 */
$runScripts = static function (array $scripts) use ($basePath, $isMaintenanceActive): int {
    if ($isMaintenanceActive()) {
        echo '[ServiceAnker Worker] Wartungsmodus aktiv (storage/maintenance.flag) – Zyklus wird übersprungen.' . PHP_EOL;
        return 0;
    }

    if (!function_exists('exec')) {
        fwrite(
            STDERR,
            '[ERROR] PHP-Funktion exec() ist deaktiviert (z. B. via disable_functions in php-security.ini). '
            . 'Nutze einzelne Subkommandos (z. B. "php bin/worker.php vuln:feeds") oder "php bin/worker.php list-periodic" in einer Shell-Schleife.'
            . PHP_EOL
        );
        return 1;
    }

    $phpBin = PHP_BINARY ?: 'php';
    $failures = 0;

    foreach ($scripts as $script) {
        if ($isMaintenanceActive()) {
            break;
        }
        $scriptPath = $basePath . '/cli/' . $script;
        if (!is_file($scriptPath)) {
            continue;
        }

        $cmd = escapeshellcmd($phpBin) . ' ' . escapeshellarg($scriptPath) . ' 2>&1';
        $output = [];
        $exitCode = 0;
        exec($cmd, $output, $exitCode);

        if (!empty($output)) {
            echo implode(PHP_EOL, $output) . PHP_EOL;
        }
        if ($exitCode !== 0) {
            $failures++;
            fwrite(STDERR, "[WARN] Fehler bei Ausführung von {$script} (Exit-Code: {$exitCode})" . PHP_EOL);
        }
    }

    return $failures > 0 ? 1 : 0;
};

$periodicScripts = [
    'cron_sla_check.php',
    'cron_ticket_auto_close.php',
    'cron_ticket_follow_up.php',
    'cron_procurement_sla_check.php',
    'cron_mail_ingest.php',
    'cron_mail_queue.php',
    'cron_webhook_queue.php',
    'cron_irm_provision.php',
    'cron_irm_lifecycle.php',
    'cron_external_cmdb_sync.php',
    'worker_cmdb_sync_queue.php',
    'cron_contract_monitor.php',
    'cron_sacm_policy_audit.php',
    'cron_vulnerability_sla_check.php',
    'cron_vulnerability_feed_sync.php',
    'cron_vulnerability_scanner_sync.php',
    'cron_vulnerability_recorrelate.php',
    'cron_log_rotation.php',
];

switch ($action) {
    case 'list-periodic':
        echo implode(PHP_EOL, $periodicScripts) . PHP_EOL;
        exit(0);

    case 'run-all':
    case '--run-all':
    case 'once':
        exit($runScripts($periodicScripts));

    case 'daemon':
    case '--daemon':
        $interval = max(10, (int) (\App\Core\Env::get('WORKER_INTERVAL_SECONDS', 60)));
        echo "[ServiceAnker Worker] Starte Hintergrund-Worker-Schleife (Intervall: {$interval}s, UTC)..." . PHP_EOL;
        $lastGdprRun = 0;

        while (true) {
            $runScripts($periodicScripts);

            $now = time();
            if (!$isMaintenanceActive() && ($now - $lastGdprRun) >= 86400) {
                $runScripts(['cron_gdpr_cleanup.php']);
                $lastGdprRun = $now;
            }

            sleep($interval);
        }

    case 'irm:provision':
        require $basePath . '/cli/cron_irm_provision.php';
        break;

    case 'irm:lifecycle':
        require $basePath . '/cli/cron_irm_lifecycle.php';
        break;

    case 'mail:queue':
        require $basePath . '/cli/cron_mail_queue.php';
        break;

    case 'mail:ingest':
        require $basePath . '/cli/cron_mail_ingest.php';
        break;

    case 'webhook:queue':
        require $basePath . '/cli/cron_webhook_queue.php';
        break;

    case 'sla:check':
        require $basePath . '/cli/cron_sla_check.php';
        break;

    case 'ticket:auto-close':
        require $basePath . '/cli/cron_ticket_auto_close.php';
        break;

    case 'ticket:follow-up':
        require $basePath . '/cli/cron_ticket_follow_up.php';
        break;

    case 'procurement:sla':
        require $basePath . '/cli/cron_procurement_sla_check.php';
        break;

    case 'contract:monitor':
        require $basePath . '/cli/cron_contract_monitor.php';
        break;

    case 'cmdb:sync':
        require $basePath . '/cli/cron_external_cmdb_sync.php';
        break;

    case 'cmdb:queue':
        require $basePath . '/cli/worker_cmdb_sync_queue.php';
        break;

    case 'sacm:audit':
        require $basePath . '/cli/cron_sacm_policy_audit.php';
        break;

    case 'vuln:sla':
        require $basePath . '/cli/cron_vulnerability_sla_check.php';
        break;

    case 'vuln:feeds':
        require $basePath . '/cli/cron_vulnerability_feed_sync.php';
        break;

    case 'vuln:scanners':
        require $basePath . '/cli/cron_vulnerability_scanner_sync.php';
        break;

    case 'vuln:recorrelate':
    case 'vulnerability:recorrelate':
        require $basePath . '/cli/cron_vulnerability_recorrelate.php';
        break;

    case 'logs:rotate':
        require $basePath . '/cli/cron_log_rotation.php';
        break;

    case 'locks:check':
        $args   = array_slice($argv ?? [], 2);
        $prune  = in_array('--prune', $args, true);
        $strict = in_array('--strict', $args, true);
        $health = \App\Core\ProcessLock::inspectHealth($basePath, $prune);

        echo sprintf(
            "[ServiceAnker Locks] Backend: %s | Verzeichnis: %s (%s)%s",
            $health['backend'],
            $health['lock_dir'],
            $health['dir_writable'] ? 'beschreibbar' : 'NICHT beschreibbar',
            PHP_EOL
        );

        if ($prune && ($health['pruned']['ephemeral_removed'] > 0 || $health['pruned']['legacy_removed'] > 0)) {
            echo sprintf(
                "[ServiceAnker Locks] Bereinigt: %d veraltete Einmal-Locks (osv_ci_sync_*), %d abgelöste Legacy-Locks (storage/logs/).%s",
                $health['pruned']['ephemeral_removed'],
                $health['pruned']['legacy_removed'],
                PHP_EOL
            );
        }

        if ($health['orphaned_temp_maintenance']['found']) {
            $tag = $health['orphaned_temp_maintenance']['action'] === 'auto_removed' ? '[OK]' : '[WARN]';
            echo "{$tag} {$health['orphaned_temp_maintenance']['message']}" . PHP_EOL;
        }

        if (!$health['dir_writable']) {
            fwrite(STDERR, "[WARN] Lock-Verzeichnis '{$health['lock_dir']}' ist nicht beschreibbar. Bitte Eigentümer/Rechte prüfen (z. B. chown -R www-data:www-data storage/locks)." . PHP_EOL);
        }
        foreach ($health['unwritable_files'] as $brokenFile) {
            fwrite(STDERR, "[WARN] Lock-Datei nicht beschreibbar (Eigentümer-/Rechtekonflikt): {$brokenFile}" . PHP_EOL);
        }
        foreach ($health['pruned']['errors'] as $pruneErr) {
            fwrite(STDERR, "[WARN] {$pruneErr}" . PHP_EOL);
        }

        exit(($strict && !$health['ok']) ? 1 : 0);

    case 'gdpr:cleanup':
        require $basePath . '/cli/cron_gdpr_cleanup.php';
        break;

    default:
        echo "ServiceAnker Worker CLI" . PHP_EOL;
        echo "Verfügbare Befehle:" . PHP_EOL;
        echo "  run-all           Alle periodischen Hintergrund-Jobs einmalig ausführen (Windows Task Scheduler / Cron)" . PHP_EOL;
        echo "  daemon            Kontinuierliche Hintergrund-Schleife starten (Systemd / Windows-Dienst)" . PHP_EOL;
        echo "  list-periodic     Liste aller periodischen CLI-Skripte ausgeben (Single Source of Truth für Docker-Worker)" . PHP_EOL;
        echo "  irm:provision     Asynchrone Provisionierung von Berechtigungen (LDAP / Tickets)" . PHP_EOL;
        echo "  irm:lifecycle     Überwachung befristeter Berechtigungen & Stichtags-Deprovisionierung" . PHP_EOL;
        echo "  mail:queue        E-Mail-Warteschlange versenden" . PHP_EOL;
        echo "  mail:ingest       E-Mail-Postfächer abrufen (IMAP / Graph)" . PHP_EOL;
        echo "  webhook:queue     Ausgehende Webhook-Ereignisse zustellen" . PHP_EOL;
        echo "  sla:check         SLA-Fristen prüfen und eskalieren" . PHP_EOL;
        echo "  ticket:auto-close Gelöste Tickets nach Ablauf der Frist vorwarnen und automatisch schließen" . PHP_EOL;
        echo "  ticket:follow-up  Fällige Ticket-Wiedervorlagen auslösen und Bearbeiter benachrichtigen" . PHP_EOL;
        echo "  procurement:sla   Procurement-Gate-SLAs prüfen und eskalieren" . PHP_EOL;
        echo "  contract:monitor  Vertrags- und Lizenzfristen überwachen" . PHP_EOL;
        echo "  cmdb:sync         Externe CMDB-Connectoren synchronisieren" . PHP_EOL;
        echo "  cmdb:queue        CMDB Write-Back Warteschlange verarbeiten" . PHP_EOL;
        echo "  sacm:audit        SACM-Compliance-Policies und Baselines prüfen" . PHP_EOL;
        echo "  vuln:sla          Schwachstellen-Remediation-SLAs & Risikoakzeptanzen prüfen" . PHP_EOL;
        echo "  vuln:feeds        Öffentliche Schwachstellen-Feeds (CERT-Bund, KEV, NVD, OSV) synchronisieren" . PHP_EOL;
        echo "  vuln:scanners     Externe Schwachstellenscanner (Pull-Connectoren) synchronisieren" . PHP_EOL;
        echo "  vuln:recorrelate  Vollabgleich aller Advisories gegen CMDB, SBOM, SAM & Watchlists ausführen" . PHP_EOL;
        echo "  logs:rotate       Logdateien unter storage/logs/ rotieren & Alt-Archive bereinigen (--force erzwingt Rotation)" . PHP_EOL;
        echo "  locks:check       Lock-Verzeichnis (storage/locks/) prüfen, Rechtefehler erkennen & veraltete Einmal-Locks bereinigen (--prune, --strict)" . PHP_EOL;
        echo "  gdpr:cleanup      DSGVO-Bereinigung und Pseudonymisierung ausführen" . PHP_EOL;
        break;
}
