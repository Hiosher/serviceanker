#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * ServiceAnker Universal Worker CLI
 *
 * Verwendungsbeispiele:
 *   php bin/worker.php irm:provision
 *   php bin/worker.php irm:lifecycle
 *   php bin/worker.php mail:queue
 *   php bin/worker.php mail:ingest
 *   php bin/worker.php webhook:queue
 *   php bin/worker.php sla:check
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Dieses Skript darf ausschließlich über die Kommandozeile ausgeführt werden.');
}

$action = $argv[1] ?? 'help';

$basePath = dirname(__DIR__);

switch ($action) {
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

    case 'gdpr:cleanup':
        require $basePath . '/cli/cron_gdpr_cleanup.php';
        break;

    default:
        echo "ServiceAnker Worker CLI" . PHP_EOL;
        echo "Verfügbare Befehle:" . PHP_EOL;
        echo "  irm:provision     Asynchrone Provisionierung von Berechtigungen (LDAP / Tickets)" . PHP_EOL;
        echo "  irm:lifecycle     Überwachung befristeter Berechtigungen & Stichtags-Deprovisionierung" . PHP_EOL;
        echo "  mail:queue        E-Mail-Warteschlange versenden" . PHP_EOL;
        echo "  mail:ingest       E-Mail-Postfächer abrufen (IMAP / Graph)" . PHP_EOL;
        echo "  webhook:queue     Ausgehende Webhook-Ereignisse zustellen" . PHP_EOL;
        echo "  sla:check         SLA-Fristen prüfen und eskalieren" . PHP_EOL;
        echo "  gdpr:cleanup      DSGVO-Bereinigung und Pseudonymisierung ausführen" . PHP_EOL;
        break;
}
