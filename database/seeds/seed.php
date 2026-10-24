<?php
declare(strict_types=1);

/**
 * ServiceAnker - CLI Database Seeder (Meilenstein 1)
 *
 * Spielt die 6 ITIL-Standardrollen, granulare Berechtigungen (RBAC)
 * sowie je einen Test-Benutzer pro Rolle idempotent in die Datenbank ein.
 *
 * Aufruf im Container: docker compose exec app php cli/seed.php
 * Aufruf lokal:        php cli/seed.php
 */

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

if (PHP_SAPI !== 'cli' && isset($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    exit('Dieses Skript darf nur über die Kommandozeile (CLI) ausgeführt werden.' . PHP_EOL);
}

// 1. .env Datei laden (falls vorhanden)
$envFile = dirname(__DIR__, 2) . '/.env';
$envFound = false;
if (!file_exists($envFile) && file_exists(dirname(__DIR__, 2) . '/.env.serviceanker')) {
    $envFile = dirname(__DIR__, 2) . '/.env.serviceanker';
}
if (file_exists($envFile)) {
    $envFound = true;
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key);
        $val = trim($val);
        if (strlen($val) >= 2 && (($val[0] === '"' && $val[-1] === '"') || ($val[0] === "'" && $val[-1] === "'"))) {
            $val = substr($val, 1, -1);
        }
        if (!getenv($key)) {
            putenv("{$key}={$val}");
            $_ENV[$key] = $val;
        }
    }
}

$dbHost = getenv('DB_HOST') ?: '127.0.0.1';
$dbPort = getenv('DB_PORT');
if ($dbPort === false || trim((string) $dbPort) === '') {
    $dbPort = null;
}
$dbName = getenv('DB_DATABASE') ?: 'serviceanker';
$dbUser = getenv('DB_USERNAME') ?: 'serviceanker_user';
$dbPass = getenv('DB_PASSWORD') ?: 'secret_password';
$dbSocket = getenv('DB_SOCKET');

if (!empty($dbSocket)) {
    $dsn = "mysql:unix_socket={$dbSocket};dbname={$dbName};charset=utf8mb4";
} else {
    $dsn = "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4";
    if (!empty($dbPort) && (string) $dbPort !== '0') {
        $dsn .= ";port={$dbPort}";
    }
}

try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    fwrite(STDERR, "[FEHLER] Datenbankverbindung fehlgeschlagen: " . $e->getMessage() . PHP_EOL);
    if (!$envFound) {
        fwrite(STDERR, PHP_EOL . "⚠️  Hinweis: Die Konfigurationsdatei '.env' (oder '.env.serviceanker') wurde nicht gefunden ({$envFile})." . PHP_EOL);
    } else {
        fwrite(STDERR, PHP_EOL . "ℹ️  Verwendete Verbindungsdaten (aus " . basename($envFile) . "):" . PHP_EOL);
        fwrite(STDERR, "   DB_HOST:     {$dbHost}" . PHP_EOL);
        fwrite(STDERR, "   DB_PORT:     " . ($dbPort !== null ? $dbPort : '(kein Port / Standard)') . PHP_EOL);
        fwrite(STDERR, "   DB_DATABASE: {$dbName}" . PHP_EOL);
        fwrite(STDERR, "   DB_USERNAME: {$dbUser}" . PHP_EOL);
    }
    exit(1);
}

echo "=============================================================" . PHP_EOL;
echo " ServiceAnker - Database Seeder (Meilenstein 1: Core & RBAC)" . PHP_EOL;
echo "=============================================================" . PHP_EOL;

try {
    $pdo->beginTransaction();

    // ------------------------------------------------------------------------
    // 1. Rollen definieren & einspielen
    // ------------------------------------------------------------------------
    $roles = [
        [
            'slug'        => 'requester',
            'name'        => 'Melder / Endanwender (Requester)',
            'description' => 'Erstellt Incidents und Service Requests im Self-Service-Portal und verfolgt eigene Tickets.',
        ],
        [
            'slug'        => 'agent',
            'name'        => 'Service Desk Agent',
            'description' => 'Bearbeitet Incidents und Service Requests, pflegt Assets (CMDB) und verfasst interne Notizen.',
        ],
        [
            'slug'        => 'teamlead',
            'name'        => 'Teamleiter / Service Owner',
            'description' => 'Steuert Ticket-Zuweisungen, überwacht Team-SLAs, koordiniert Major Incidents und sieht KPIs.',
        ],
        [
            'slug'        => 'approver',
            'name'        => 'Genehmiger / CAB-Mitglied (Approver)',
            'description' => 'Prüft und entscheidet über Freigabeanträge bei Service Requests und Infrastruktur-Changes.',
        ],
        [
            'slug'        => 'revisor',
            'name'        => 'IT-Revisor / Auditor (Read-Only)',
            'description' => 'Systemweiter Lesezugriff auf Tickets, SLAs, Benutzer und Audit-Logs zur Compliance-Prüfung.',
        ],
        [
            'slug'        => 'admin',
            'name'        => 'Systemadministrator',
            'description' => 'Verwaltet Benutzer, Rollen, SLA-Profile, Geschäftszeiten, Feiertagskalender und Workflows.',
        ],
    ];

    $stmtRole = $pdo->prepare("
    INSERT INTO `roles` (`slug`, `name`, `description`)
    VALUES (:slug, :name, :description)
    ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
                              `description` = VALUES(`description`)
    ");

    foreach ($roles as $role) {
        $stmtRole->execute($role);
    }
    echo "[OK] 6 ITIL-Rollen synchronisiert." . PHP_EOL;

    // Rollen-IDs in Map laden (slug => id)
    $roleMap = $pdo->query("SELECT `slug`, `id` FROM `roles`")->fetchAll(PDO::FETCH_KEY_PAIR);

    // ------------------------------------------------------------------------
    // 2. Granulare Berechtigungen definieren & einspielen
    // ------------------------------------------------------------------------
    $permissions = [
        // Ticket-Modul
        ['slug' => 'ticket.create',          'module' => 'ticket', 'description' => 'Neue Incidents und Service Requests erstellen'],
        ['slug' => 'ticket.view.own',        'module' => 'ticket', 'description' => 'Eigene gemeldete Tickets einsehen'],
        ['slug' => 'ticket.view.all',        'module' => 'ticket', 'description' => 'Alle Tickets im System einsehen'],
        ['slug' => 'ticket.work',            'module' => 'ticket', 'description' => 'Tickets bearbeiten, Status ändern und interne Notizen verfassen'],
        ['slug' => 'ticket.assign',          'module' => 'ticket', 'description' => 'Tickets Agenten oder Gruppen zuweisen'],
        ['slug' => 'ticket.link_master',     'module' => 'ticket', 'description' => 'Incidents zu Master/Child-Tickets bündeln'],
        // Approval-Modul
        ['slug' => 'approval.decide',        'module' => 'approval', 'description' => 'Service Requests und Changes genehmigen oder ablehnen'],
        // CMDB & Knowledge Base
        ['slug' => 'cmdb.view',              'module' => 'cmdb',   'description' => 'Configuration Items (Assets) und Abhängigkeiten einsehen'],
        ['slug' => 'cmdb.manage',            'module' => 'cmdb',   'description' => 'Configuration Items anlegen und bearbeiten'],
        ['slug' => 'kb.view',                'module' => 'kb',     'description' => 'Wissensdatenbank-Artikel lesen'],
        ['slug' => 'kb.manage',              'module' => 'kb',     'description' => 'Wissensdatenbank-Artikel verfassen und veröffentlichen'],
        // SLA & Reporting
        ['slug' => 'sla.override',           'module' => 'sla',    'description' => 'SLA-Profil oder Priorität mit Pflichtbegründung übersteuern'],
        ['slug' => 'report.view',            'module' => 'report', 'description' => 'KPI-Dashboards und SLA-Auswertungen einsehen'],
        ['slug' => 'report.export',          'module' => 'report', 'description' => 'Berichte als CSV oder PDF exportieren'],
        // Governance, Audit & Admin
        ['slug' => 'audit.view',             'module' => 'audit',  'description' => 'Revisionssicheren Audit-Trail durchsuchen und prüfen'],
        ['slug' => 'audit.view_ip',          'module' => 'audit',  'description' => 'Einsicht in ungekürzte IP-Adressen im Änderungsprotokoll und Revisions-Cockpit (Vier-Augen-Prinzip)'],
        ['slug' => 'user.view',              'module' => 'admin',  'description' => 'Benutzer- und Rollenverzeichnis einsehen'],
        ['slug' => 'user.manage',            'module' => 'admin',  'description' => 'Benutzer anlegen, bearbeiten, sperren und Rollen zuweisen'],
        ['slug' => 'role.manage',            'module' => 'admin',  'description' => 'Rollen und Berechtigungs-Matrix verwalten'],
        ['slug' => 'system.settings',        'module' => 'admin',  'description' => 'Systemkonfiguration, SLA-Profile, Feiertage und Workflows verwalten'],
        ['slug' => 'gdpr.execute',           'module' => 'admin',  'description' => 'DSGVO-Pseudonymisierung für Altdaten ausführen'],
        ['slug' => 'template.manage',        'module' => 'admin',  'description' => 'Ticket- und Service-Katalog-Vorlagen verwalten'],
        ['slug' => 'template.use',           'module' => 'ticket', 'description' => 'Vorlagen für Incidents und Service Requests anwenden'],
        ['slug' => 'template.view',          'module' => 'audit',  'description' => 'Vorlagen-Konfiguration und Änderungen einsehen'],
        ['slug' => 'service_center.manage',   'module' => 'admin',  'description' => 'Service-Center anlegen, bearbeiten und Agenten zuweisen'],
        ['slug' => 'ticket.transfer_center',  'module' => 'ticket', 'description' => 'Tickets an ein anderes Service-Center verschieben/übertragen'],
        ['slug' => 'service_center.view_all', 'module' => 'audit',  'description' => 'Systemweiter Lesezugriff auf alle Service-Center'],
        // E-Mail & MS Graph Integration (F-005) & Mail-Administration / Monitor (F-006)
        ['slug' => 'mail_account.manage',     'module' => 'admin',  'description' => 'E-Mail-Postfächer anlegen, bearbeiten und testen'],
        ['slug' => 'mail_account.view',       'module' => 'audit',  'description' => 'Revisionssicherer Lesezugriff auf E-Mail-Postfächer'],
        ['slug' => 'mail.manage',              'module' => 'admin',  'description' => 'Allgemeine Mailing-Administration, globale Limits & Templates verwalten'],
        ['slug' => 'mail_queue.manage',        'module' => 'admin',  'description' => 'Mail-Monitor: Ausstehende Queue-Mails erneut senden (Retry) oder abbrechen'],
        ['slug' => 'mail_monitor.view',        'module' => 'admin',  'description' => 'Mail-Monitor einsehen: Queue-Status und Ingest-Logs analysieren'],
        // Intelligente Suche & Ticket-Deflection (F-012)
        ['slug' => 'llm_config.manage',        'module' => 'llm',        'description' => 'LLM-Konfiguration für Smart Search und Intent Detection verwalten'],
        ['slug' => 'llm_config.view',          'module' => 'llm',        'description' => 'LLM-Konfiguration und Test-Status einsehen'],
        ['slug' => 'deflection.use',           'module' => 'deflection', 'description' => 'Intelligente Einstiegssuche und Ticket-Deflection nutzen'],
        ['slug' => 'deflection.view',          'module' => 'deflection', 'description' => 'Statistiken und Logs zur Ticket-Deflection einsehen'],
        ['slug' => 'ticket.email.send',        'module' => 'ticket',     'description' => 'Erlaubt das Verfassen und Versenden von E-Mails aus Incidents und Requests an Melder und Dritte.'],
        ['slug' => 'csat.manage',              'module' => 'admin',      'description' => 'CSAT-Umfragen, globale Einstellungen und Fragebögen verwalten'],
        ['slug' => 'csat.view',                'module' => 'audit',      'description' => 'CSAT-KPIs, Feedback-Ergebnisse und Zufriedenheitsberichte einsehen'],
        // Identity & Rights Management (F-014 IRM)
        ['slug' => 'irm.admin',                'module' => 'irm',        'description' => 'Vollzugriff: Stellenverwaltung, Sollkonzepte, Connector-Konfiguration, Queue-Einsicht'],
        ['slug' => 'irm.positions.manage',      'module' => 'irm',        'description' => 'Organisatorische Stellen anlegen, pflegen und Mitarbeiter zuordnen'],
        ['slug' => 'irm.entitlements.manage',    'module' => 'irm',        'description' => 'Berechtigungen an CIs und Soll-Matrix verwalten'],
        ['slug' => 'irm.ci.manage_entitlements', 'module' => 'irm',        'description' => 'Soll-Matrix eigener CIs verwalten und Ausnahmen freigeben'],
        ['slug' => 'irm.certification.review',   'module' => 'irm',        'description' => 'Periodische Rezertifizierungen (Access Reviews) durchführen'],
        ['slug' => 'irm.fulfillment.process',    'module' => 'irm',        'description' => 'Manuelle Zuweisungs- und Entzugs-Aufträge bearbeiten'],
        ['slug' => 'irm.team.view_rights',       'module' => 'irm',        'description' => 'Ist-Berechtigungen unterstellter Mitarbeiter einsehen'],
        ['slug' => 'irm.requests.approve_supervisor', 'module' => 'irm',   'description' => 'Disziplinarische Freigabe von Berechtigungsanträgen'],
        ['slug' => 'irm.catalog.request',        'module' => 'irm',        'description' => 'Berechtigungen über den Service-Katalog anfordern'],
        ['slug' => 'irm.audit.view',             'module' => 'irm',        'description' => 'Revisionssichere IRM-Auswertungen und Rezertifizierungs-Historie einsehen'],
        ['slug' => 'irm.reports.export',         'module' => 'irm',        'description' => 'IRM-Berichte und Soll-Ist-Abweichungen exportieren'],
        // Konfigurierbares Import- & Export-Modul (F-017)
        ['slug' => 'data.templates.manage',      'module' => 'data',       'description' => 'Import- und Export-Vorlagen für alle Bereiche verwalten'],
        ['slug' => 'data.history.view',          'module' => 'data',       'description' => 'Verlauf und Prüfprotokolle aller Datenimporte einsehen'],
        ['slug' => 'data.cmdb.import',           'module' => 'data',       'description' => 'Configuration Items und Inventardaten importieren'],
        ['slug' => 'data.cmdb.export',           'module' => 'data',       'description' => 'Configuration Items und Inventardaten exportieren'],
        ['slug' => 'data.irm.import',            'module' => 'data',       'description' => 'Stellen und Berechtigungen (IRM) importieren'],
        ['slug' => 'data.irm.export',            'module' => 'data',       'description' => 'Stellen und Berechtigungen (IRM) exportieren'],
    ];

    $stmtPerm = $pdo->prepare("
    INSERT INTO `permissions` (`slug`, `module`, `description`)
    VALUES (:slug, :module, :description)
    ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
                              `description` = VALUES(`description`)
    ");

    foreach ($permissions as $perm) {
        $stmtPerm->execute($perm);
    }
    echo "[OK] " . count($permissions) . " Berechtigungen synchronisiert." . PHP_EOL;

    // Permission-IDs in Map laden (slug => id)
    $permMap = $pdo->query("SELECT `slug`, `id` FROM `permissions`")->fetchAll(PDO::FETCH_KEY_PAIR);

    // ------------------------------------------------------------------------
    // 3. Rollen <-> Berechtigungen verknüpfen (Matrix)
    // ------------------------------------------------------------------------
    $rolePermissionsMatrix = [
        'requester' => [
            'ticket.create', 'ticket.view.own', 'kb.view', 'deflection.use',
            'irm.catalog.request',
        ],
        'agent' => [
            'ticket.create', 'ticket.view.own', 'ticket.view.all', 'ticket.work',
            'ticket.assign', 'ticket.link_master', 'cmdb.view', 'cmdb.manage',
            'kb.view', 'kb.manage', 'template.use', 'template.view',
            'ticket.transfer_center', 'ticket.email.send', 'deflection.use',
            'irm.fulfillment.process', 'irm.catalog.request',
        ],
        'teamlead' => [
            'ticket.create', 'ticket.view.own', 'ticket.view.all', 'ticket.work',
            'ticket.assign', 'ticket.link_master', 'cmdb.view', 'cmdb.manage',
            'kb.view', 'kb.manage', 'sla.override', 'report.view', 'report.export',
            'user.view', 'template.manage', 'template.use', 'template.view',
            'ticket.transfer_center', 'mail_monitor.view', 'ticket.email.send',
            'llm_config.view', 'deflection.view', 'deflection.use',
            'irm.team.view_rights', 'irm.requests.approve_supervisor',
            'irm.ci.manage_entitlements', 'irm.certification.review', 'irm.catalog.request',
            'data.history.view', 'data.cmdb.export', 'data.irm.export',
        ],
        'approver' => [
            'ticket.create', 'ticket.view.own', 'ticket.view.all', 'approval.decide',
            'cmdb.view', 'kb.view', 'deflection.use',
            'irm.requests.approve_supervisor', 'irm.certification.review', 'irm.catalog.request',
        ],
        'revisor' => [
            // Revisor erhält Lesezugriff auf alle relevanten Prüfbereiche + Export
            'ticket.view.all', 'cmdb.view', 'kb.view', 'report.view',
            'report.export', 'audit.view', 'user.view', 'template.view',
            'service_center.view_all', 'mail_account.view', 'mail_monitor.view',
            'llm_config.view', 'deflection.view', 'deflection.use',
            'irm.audit.view', 'irm.reports.export', 'data.history.view',
        ],
        'admin' => array_keys($permMap), // Admin erhält alle Berechtigungen
    ];

    $stmtLink = $pdo->prepare("
    INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
    VALUES (:role_id, :permission_id)
    ");

    $linkCount = 0;
    foreach ($rolePermissionsMatrix as $roleSlug => $permSlugs) {
        $rId = $roleMap[$roleSlug];
        foreach ($permSlugs as $pSlug) {
            if (isset($permMap[$pSlug])) {
                $stmtLink->execute([
                    ':role_id'       => $rId,
                    ':permission_id' => $permMap[$pSlug],
                ]);
                $linkCount++;
            }
        }
    }
    echo "[OK] Rollen-Berechtigungs-Matrix verknüpft ({$linkCount} Zuordnungen)." . PHP_EOL;

    // ------------------------------------------------------------------------
    // 4. Test-Benutzer für jede Rolle anlegen (Idempotent)
    // Standard-Passwort für lokale Entwicklung: Password123!
    // ------------------------------------------------------------------------
    $defaultPassword = 'Password123!';
    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    $passwordHash = password_hash($defaultPassword, $algo);

    $seedUsers = [
        [
            'role_slug'  => 'admin',
            'username'   => 'admin',
            'email'      => 'admin@serviceanker.local',
            'first_name' => 'System',
            'last_name'  => 'Administrator',
            'department' => 'IT-Governance & Platform',
        ],
        [
            'role_slug'  => 'revisor',
            'username'   => 'revisor',
            'email'      => 'revisor@serviceanker.local',
            'first_name' => 'Clara',
            'last_name'  => 'Revision',
            'department' => 'Internal Audit & Compliance',
        ],
        [
            'role_slug'  => 'teamlead',
            'username'   => 'teamlead',
            'email'      => 'teamlead@serviceanker.local',
            'first_name' => 'Thomas',
            'last_name'  => 'Leitner',
            'department' => 'IT Service Desk Leitung',
        ],
        [
            'role_slug'  => 'agent',
            'username'   => 'agent',
            'email'      => 'agent@serviceanker.local',
            'first_name' => 'Alex',
            'last_name'  => 'Support',
            'department' => 'IT Service Desk (1st/2nd Level)',
        ],
        [
            'role_slug'  => 'approver',
            'username'   => 'approver',
            'email'      => 'approver@serviceanker.local',
            'first_name' => 'Dr. Markus',
            'last_name'  => 'Freigabe',
            'department' => 'Change Advisory Board (CAB)',
        ],
        [
            'role_slug'  => 'requester',
            'username'   => 'requester',
            'email'      => 'requester@serviceanker.local',
            'first_name' => 'Sabine',
            'last_name'  => 'Musterfrau',
            'department' => 'Finanzbuchhaltung',
        ],
    ];

    $stmtCheckUser = $pdo->prepare("SELECT `id` FROM `users` WHERE `username` = :username LIMIT 1");
    $stmtInsertUser = $pdo->prepare("
    INSERT INTO `users` (`role_id`, `username`, `email`, `password_hash`, `first_name`, `last_name`, `department`, `is_active`)
    VALUES (:role_id, :username, :email, :password_hash, :first_name, :last_name, :department, 1)
    ");

    $stmtAudit = $pdo->prepare("
    INSERT INTO `audit_logs` (`actor_user_id`, `entity_type`, `entity_id`, `action`, `old_values`, `new_values`, `ip_address`, `user_agent`)
    VALUES (NULL, 'user', :entity_id, 'seeded', NULL, :new_values, '127.0.0.1', 'CLI/Seeder')
    ");

    foreach ($seedUsers as $u) {
        $stmtCheckUser->execute([':username' => $u['username']]);
        $existingId = $stmtCheckUser->fetchColumn();

        if ($existingId) {
            echo "  [-] Benutzer '{$u['username']}' ({$u['email']}) existiert bereits (ID: {$existingId})." . PHP_EOL;
            continue;
        }

        $roleId = $roleMap[$u['role_slug']];
        $stmtInsertUser->execute([
            ':role_id'       => $roleId,
            ':username'      => $u['username'],
            ':email'         => $u['email'],
            ':password_hash' => $passwordHash,
            ':first_name'    => $u['first_name'],
            ':last_name'     => $u['last_name'],
            ':department'    => $u['department'],
        ]);

        $newUserId = (int)$pdo->lastInsertId();

        // Ersten Audit-Log-Eintrag für die Erstellung dokumentieren
        $stmtAudit->execute([
            ':entity_id'  => $newUserId,
            ':new_values' => json_encode([
                'username'   => $u['username'],
                'email'      => $u['email'],
                'role'       => $u['role_slug'],
                'department' => $u['department'],
            ], JSON_THROW_ON_ERROR),
        ]);

        echo "  [+] Benutzer '{$u['username']}' ({$u['role_slug']}) angelegt (ID: {$newUserId})." . PHP_EOL;
    }

    // ------------------------------------------------------------------------
    // F-002: Service-Center (IT, Orga, HR) & Agent-Zuweisung
    // ------------------------------------------------------------------------
    $hasServiceCentersTable = (bool) $pdo->query("SHOW TABLES LIKE 'service_centers'")->fetchColumn();
    if ($hasServiceCentersTable) {
        $serviceCenters = [
            [
                'id'              => 1,
                'slug'            => 'it',
                'code_prefix'     => 'IT',
                'name'            => 'IT-Service',
                'description'     => 'IT Support, Infrastruktur und Plattformbetrieb',
                'contact_email'   => 'it-service@serviceanker.local',
                'is_confidential' => 0,
                'is_active'       => 1,
            ],
            [
                'id'              => 2,
                'slug'            => 'orga',
                'code_prefix'     => 'ORGA',
                'name'            => 'Organisation',
                'description'     => 'Interne Organisation, Liegenschaften und Beschaffung',
                'contact_email'   => 'orga@serviceanker.local',
                'is_confidential' => 0,
                'is_active'       => 1,
            ],
            [
                'id'              => 3,
                'slug'            => 'hr',
                'code_prefix'     => 'HR',
                'name'            => 'Personal (HR)',
                'description'     => 'Personalwesen, Arbeitsverträge und vertrauliche Mitarbeiteranfragen',
                'contact_email'   => 'hr@serviceanker.local',
                'is_confidential' => 1,
                'is_active'       => 1,
            ],
        ];

        $stmtSc = $pdo->prepare("
            INSERT INTO `service_centers` (`id`, `slug`, `code_prefix`, `name`, `description`, `contact_email`, `is_confidential`, `is_active`)
            VALUES (:id, :slug, :code_prefix, :name, :description, :contact_email, :is_confidential, :is_active)
            ON DUPLICATE KEY UPDATE
                `slug` = VALUES(`slug`),
                `code_prefix` = VALUES(`code_prefix`),
                `name` = VALUES(`name`),
                `description` = VALUES(`description`),
                `contact_email` = VALUES(`contact_email`),
                `is_confidential` = VALUES(`is_confidential`),
                `is_active` = VALUES(`is_active`)
        ");

        foreach ($serviceCenters as $sc) {
            $stmtSc->execute($sc);
        }
        echo "[OK] " . count($serviceCenters) . " Standard-Service-Center synchronisiert." . PHP_EOL;

        // Agents & Teamleads zu IT zuweisen
        $hasScUsersTable = (bool) $pdo->query("SHOW TABLES LIKE 'service_center_users'")->fetchColumn();
        if ($hasScUsersTable) {
            $pdo->exec("
                INSERT IGNORE INTO `service_center_users` (`service_center_id`, `user_id`, `is_primary`)
                SELECT 1, u.`id`, 1
                FROM `users` u
                JOIN `roles` r ON r.`id` = u.`role_id`
                WHERE r.`slug` IN ('agent', 'teamlead', 'admin')
            ");
        }
    }

    // ------------------------------------------------------------------------
    // 5. Meilenstein 2: Service-Katalog-Einträge (inkl. JSON-Schema) & Beispiel-Tickets
    // ------------------------------------------------------------------------
    $hasCatalogTable = (bool) $pdo->query("SHOW TABLES LIKE 'service_catalog_items'")->fetchColumn();
    if ($hasCatalogTable) {
        $catalogItems = [
            [
                'slug'              => 'hardware-order',
                'name'              => 'Hardware-Bestellung (Notebook / Monitor / Zubehör)',
                'category'          => 'Arbeitsplatz & Hardware',
                'description'       => 'Standardisierte Anforderung von Endgeräten und Peripherie über den zentralen IT-Einkauf.',
                'default_impact'    => 'low',
                'default_urgency'   => 'medium',
                'default_priority'  => 'p3_medium',
                'requires_approval' => 1,
                'form_schema'       => json_encode([
                    [
                        'name'        => 'hardware_model',
                        'label'       => 'Gewünschtes Gerätemodell',
                        'type'        => 'select',
                        'required'    => true,
                        'options'     => [
                            'Business Notebook 14" (Standard)',
                            'Developer Workstation 16" (32 GB RAM)',
                            '27" 4K USB-C Monitor',
                            'USB-C Dockingstation & Headset-Bundle',
                        ],
                    ],
                    [
                        'name'        => 'cost_center',
                        'label'       => 'Kostenstelle',
                        'type'        => 'text',
                        'required'    => true,
                        'placeholder' => 'z.B. KST-4400',
                    ],
                    [
                        'name'        => 'supervisor_name',
                        'label'       => 'Freigebender Vorgesetzter',
                        'type'        => 'text',
                        'required'    => true,
                        'placeholder' => 'Vor- und Nachname der Führungskraft',
                    ],
                    [
                        'name'        => 'delivery_room',
                        'label'       => 'Standort / Raumnummer',
                        'type'        => 'text',
                        'required'    => true,
                        'placeholder' => 'z.B. HQ Berlin, Raum 3.14',
                    ],
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ],
            [
                'slug'              => 'vpn-access',
                'name'              => 'VPN-Fernzugriff & Firewall-Freischaltung',
                'category'          => 'Netzwerk & Sicherheit',
                'description'       => 'Beantragung eines zeitlich befristeten oder dauerhaften IPsec/WireGuard-VPN-Zugangs.',
                'default_impact'    => 'medium',
                'default_urgency'   => 'medium',
                'default_priority'  => 'p3_medium',
                'requires_approval' => 1,
                'form_schema'       => json_encode([
                    [
                        'name'        => 'cost_center',
                        'label'       => 'Kostenstelle',
                        'type'        => 'text',
                        'required'    => true,
                        'placeholder' => 'z.B. KST-4400',
                    ],
                    [
                        'name'     => 'valid_from',
                        'label'    => 'Gültig ab Datum',
                        'type'     => 'date',
                        'required' => true,
                    ],
                    [
                        'name'     => 'valid_until',
                        'label'    => 'Gültig bis Datum (optional bei Befristung)',
                        'type'     => 'date',
                        'required' => false,
                    ],
                    [
                        'name'     => 'target_zone',
                        'label'    => 'Ziel-Netzwerksegment',
                        'type'     => 'select',
                        'required' => true,
                        'options'  => [
                            'Standard Office LAN (E-Mail, ERP, Intranet)',
                            'Entwicklungs- & Staging-Cluster',
                            'Produktiv-Datenbanknetz (Hochsicherheitszone)',
                        ],
                    ],
                    [
                        'name'        => 'supervisor_name',
                        'label'       => 'Genehmigender Abteilungsleiter',
                        'type'        => 'text',
                        'required'    => true,
                        'placeholder' => 'Name der Führungskraft',
                    ],
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ],
            [
                'slug'              => 'software-license',
                'name'              => 'Software-Lizenz & Anwendungsberechtigung',
                'category'          => 'Software & Lizenzen',
                'description'       => 'Zuweisung lizenzpflichtiger Fachanwendungen und Cloud-Subskriptionen.',
                'default_impact'    => 'low',
                'default_urgency'   => 'low',
                'default_priority'  => 'p4_low',
                'requires_approval' => 0,
                'form_schema'       => json_encode([
                    [
                        'name'     => 'software_product',
                        'label'    => 'Software-Produkt',
                        'type'     => 'select',
                        'required' => true,
                        'options'  => [
                            'JetBrains PhpStorm Enterprise',
                            'Adobe Acrobat Pro',
                            'Microsoft Visio Plan 2',
                            'SAP GUI / FI-CO Buchhaltungsmodul',
                        ],
                    ],
                    [
                        'name'        => 'cost_center',
                        'label'       => 'Kostenstelle',
                        'type'        => 'text',
                        'required'    => true,
                        'placeholder' => 'z.B. KST-4400',
                    ],
                    [
                        'name'        => 'workstation_hostname',
                        'label'       => 'Inventarname des Ziel-PCs (Hostname)',
                        'type'        => 'text',
                        'required'    => true,
                        'placeholder' => 'z.B. NB-FIN-042',
                    ],
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ],
            [
                'slug'              => 'employee-onboarding',
                'name'              => 'Mitarbeiter-Onboarding (IT-Arbeitsplatz, AD-Konto & Zutritt)',
                'category'          => 'Zugriff & Identität',
                'description'       => 'Vollständige Bereitstellung für neue Mitarbeitende inkl. automatischer Sub-Tasks für IAM, Hardware und Gebäudesicherheit.',
                'default_impact'    => 'medium',
                'default_urgency'   => 'medium',
                'default_priority'  => 'p3_medium',
                'requires_approval' => 1,
                'form_schema'       => json_encode([
                    [
                        'name'        => 'employee_fullname',
                        'label'       => 'Vor- und Nachname des neuen Mitarbeitenden',
                        'type'        => 'text',
                        'required'    => true,
                        'placeholder' => 'z.B. Jonas Neuzugang',
                    ],
                    [
                        'name'     => 'start_date',
                        'label'    => 'Eintrittsdatum',
                        'type'     => 'date',
                        'required' => true,
                    ],
                    [
                        'name'        => 'cost_center',
                        'label'       => 'Kostenstelle / Abteilung',
                        'type'        => 'text',
                        'required'    => true,
                        'placeholder' => 'z.B. KST-2100 (Engineering)',
                    ],
                    [
                        'name'     => 'workplace_bundle',
                        'label'    => 'Arbeitsplatz-Ausstattung',
                        'type'     => 'select',
                        'required' => true,
                        'options'  => [
                            'Standard Office Bundle (Notebook 14" + Docking)',
                            'Engineering Bundle (Workstation 16" + Dual-Monitor)',
                            'Remote-First Bundle (Notebook 14" + LTE/VPN-Token)',
                        ],
                    ],
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ],
            [
                'slug'                         => 'incident-vpn-issue',
                'template_type'                => 'incident',
                'name'                         => 'VPN-Verbindungsabbruch / Einwahlfehler',
                'category'                     => 'Netzwerk & VPN',
                'description'                  => 'Meldung von Störungen und Abbrüchen der VPN-Verbindung ins Firmennetzwerk.',
                'default_title_prefix'         => '[Störung] VPN-Verbindungsabbruch: ',
                'default_description_template' => "Checkliste zur Fehleranalyse:\n- Welcher VPN-Client wird genutzt (z. B. Cisco AnyConnect, WireGuard)?\n- Welche Fehlermeldung oder welcher Fehlercode erscheint genau?\n- Tritt der Fehler im Home-Office oder über Mobilfunk auf?\n- Wurde der Rechner bereits neu gestartet?",
                'default_impact'               => 'medium',
                'default_urgency'              => 'medium',
                'default_priority'             => 'p3_medium',
                'requires_approval'            => 0,
                'is_public'                    => 1,
                'sort_order'                   => 10,
                'form_schema'                  => json_encode([], JSON_THROW_ON_ERROR),
            ],
            [
                'slug'                         => 'incident-printer-failure',
                'template_type'                => 'incident',
                'name'                         => 'Druckerstörung / Papierstau',
                'category'                     => 'Arbeitsplatz & Hardware',
                'description'                  => 'Störungsmeldung für Netzwerk- und Etagen-Drucker.',
                'default_title_prefix'         => '[Drucker] Störung: ',
                'default_description_template' => "Checkliste Störungsmeldung:\n- Welcher Drucker / Raum / Etage ist betroffen?\n- Art des Fehlers (Papierstau, Toner leer, Gerät offline)?\n- Blinkt eine Fehleranzeige am Druckerdisplay?",
                'default_impact'               => 'low',
                'default_urgency'              => 'medium',
                'default_priority'             => 'p3_medium',
                'requires_approval'            => 0,
                'is_public'                    => 1,
                'sort_order'                   => 20,
                'form_schema'                  => json_encode([], JSON_THROW_ON_ERROR),
            ],
            [
                'slug'                         => 'incident-phishing-report',
                'template_type'                => 'incident',
                'name'                         => 'Verdächtige E-Mail / Phishing melden',
                'category'                     => 'IT-Sicherheit & Zugriff',
                'description'                  => 'Sofortige Meldung potentieller Phishing- und Social-Engineering-Angriffe an das IT-Sicherheitsteam.',
                'default_title_prefix'         => '[Security] Phishing-Verdacht: ',
                'default_description_template' => "Sicherheits-Checkliste:\n- Wurde auf einen Link geklickt? [ ] Ja [ ] Nein\n- Wurden Zugangsdaten eingegeben? [ ] Ja [ ] Nein\n- Absender-Adresse der verdächtigen E-Mail:\n- Betreffzeile der E-Mail:\n- Bitte hängen Sie die E-Mail idealerweise als .eml oder .msg an.",
                'default_impact'               => 'high',
                'default_urgency'              => 'high',
                'default_priority'             => 'p2_high',
                'requires_approval'            => 0,
                'is_public'                    => 1,
                'sort_order'                   => 30,
                'form_schema'                  => json_encode([], JSON_THROW_ON_ERROR),
            ],
        ];

        $stmtCatalog = $pdo->prepare("
            INSERT INTO `service_catalog_items` (
                `slug`, `template_type`, `name`, `category`, `description`, `default_title_prefix`, `default_description_template`,
                `form_schema`, `default_impact`, `default_urgency`, `default_priority`, `requires_approval`, `is_public`, `sort_order`, `is_active`
            ) VALUES (
                :slug, :template_type, :name, :category, :description, :default_title_prefix, :default_description_template,
                :form_schema, :default_impact, :default_urgency, :default_priority, :requires_approval, :is_public, :sort_order, 1
            )
            ON DUPLICATE KEY UPDATE
                `template_type`                = VALUES(`template_type`),
                `name`                         = VALUES(`name`),
                `category`                     = VALUES(`category`),
                `description`                  = VALUES(`description`),
                `default_title_prefix`         = VALUES(`default_title_prefix`),
                `default_description_template` = VALUES(`default_description_template`),
                `form_schema`                  = VALUES(`form_schema`),
                `default_impact`               = VALUES(`default_impact`),
                `default_urgency`              = VALUES(`default_urgency`),
                `default_priority`             = VALUES(`default_priority`),
                `requires_approval`            = VALUES(`requires_approval`),
                `is_public`                    = VALUES(`is_public`),
                `sort_order`                   = VALUES(`sort_order`)
        ");

        foreach ($catalogItems as $item) {
            $item['template_type'] ??= 'service_request';
            $item['default_title_prefix'] ??= null;
            $item['default_description_template'] ??= null;
            $item['is_public'] ??= 1;
            $item['sort_order'] ??= 100;
            $stmtCatalog->execute($item);
        }
        echo "[OK] " . count($catalogItems) . " Service-Katalog- & Incident-Vorlagen synchronisiert." . PHP_EOL;

        // Beispiel-Tickets anlegen, falls noch keine Tickets existieren
        $ticketCount = (int) $pdo->query("SELECT COUNT(*) FROM `tickets`")->fetchColumn();
        if ($ticketCount === 0) {
            $userMap = $pdo->query("SELECT `username`, `id` FROM `users`")->fetchAll(PDO::FETCH_KEY_PAIR);
            $catalogMap = $pdo->query("SELECT `slug`, `id` FROM `service_catalog_items`")->fetchAll(PDO::FETCH_KEY_PAIR);

            $requesterId = (int) ($userMap['requester'] ?? 1);
            $agentId     = (int) ($userMap['agent'] ?? 1);

            $stmtInsertTicket = $pdo->prepare("
                INSERT INTO `tickets` (
                    `ticket_number`, `type`, `catalog_item_id`, `requester_id`, `assigned_agent_id`,
                    `title`, `description`, `category`, `status`, `impact`, `urgency`, `priority`, `custom_fields`, `version`
                ) VALUES (
                    :ticket_number, :type, :catalog_item_id, :requester_id, :assigned_agent_id,
                    :title, :description, :category, :status, :impact, :urgency, :priority, :custom_fields, 1
                )
            ");

            // 1. Beispiel-Incident
            $stmtInsertTicket->execute([
                ':ticket_number'     => 'INC-2026-00001',
                ':type'              => 'incident',
                ':catalog_item_id'   => null,
                ':requester_id'      => $requesterId,
                ':assigned_agent_id' => $agentId,
                ':title'             => 'DATEV-/ERP-Datenbankverbindung bricht in der Finanzbuchhaltung ab',
                ':description'       => 'Beim Buchen der Monatsabschlüsse erscheint seit 08:30 Uhr der Fehler SQLSTATE[08S01] Connection Reset. Die gesamte Abteilung Finanzbuchhaltung kann keine Buchungsläufe durchführen.',
                ':category'          => 'ERP & Fachanwendungen',
                ':status'            => 'in_progress',
                ':impact'            => 'high',
                ':urgency'           => 'high',
                ':priority'          => 'p2_high',
                ':custom_fields'     => null,
            ]);
            $incId = (int) $pdo->lastInsertId();

            // 2. Beispiel-Service-Request
            $stmtInsertTicket->execute([
                ':ticket_number'     => 'SRQ-2026-00002',
                ':type'              => 'service_request',
                ':catalog_item_id'   => (int) $catalogMap['vpn-access'],
                ':requester_id'      => $requesterId,
                ':assigned_agent_id' => $agentId,
                ':title'             => 'VPN-Fernzugriff für Homeoffice & Jahresabschlussprüfung',
                ':description'       => 'Für die anstehende Jahresabschlussprüfung aus dem Homeoffice wird ein VPN-Zugang auf das Buchhaltungs-Subnetz benötigt.',
                ':category'          => 'Netzwerk & Sicherheit',
                ':status'            => 'pending_customer',
                ':impact'            => 'medium',
                ':urgency'           => 'medium',
                ':priority'          => 'p3_medium',
                ':custom_fields'     => json_encode([
                    'cost_center'     => 'KST-4100 (Finanzbuchhaltung)',
                    'valid_from'      => '2026-10-20',
                    'valid_until'     => '2026-12-31',
                    'target_zone'     => 'Standard Office LAN (E-Mail, ERP, Intranet)',
                    'supervisor_name' => 'Dr. Markus Freigabe',
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
            $srqId = (int) $pdo->lastInsertId();

            $stmtComment = $pdo->prepare("
                INSERT INTO `ticket_comments` (`ticket_id`, `author_id`, `body`, `is_internal`)
                VALUES (:ticket_id, :author_id, :body, :is_internal)
            ");

            // Öffentliche + Interne Notiz zu Incident #1
            $stmtComment->execute([
                ':ticket_id'   => $incId,
                ':author_id'   => $agentId,
                ':body'        => 'Wir haben die Störung übernommen und prüfen aktuell den Connection-Pool auf dem Datenbank-Cluster.',
                ':is_internal' => 0,
            ]);
            $stmtComment->execute([
                ':ticket_id'   => $incId,
                ':author_id'   => $agentId,
                ':body'        => 'INTERNE TECHNISCHE NOTIZ: Auf Node db-prod-02 läuft ein hängender Backup-Lock. Neustart des ProxySQL-Dienstes vorbereitet.',
                ':is_internal' => 1,
            ]);

            // Rückfrage zu Service Request #2
            $stmtComment->execute([
                ':ticket_id'   => $srqId,
                ':author_id'   => $agentId,
                ':body'        => 'Bitte teilen Sie uns noch die Seriennummer Ihres Dienst-Notebooks mit, damit wir das VPN-Zertifikat ausstellen können (Status auf Warten auf Kunde gesetzt).',
                ':is_internal' => 0,
            ]);

            echo "[OK] 2 Beispiel-Tickets (INC-2026-00001 & SRQ-2026-00002) inkl. Kommentaren angelegt." . PHP_EOL;
        }
    }

    // ------------------------------------------------------------------------
    // 6. Meilenstein 3: SLA-Profile, Feiertagskalender, Regel-Routing & Sub-Tasks
    // ------------------------------------------------------------------------
    $hasSlaProfilesTable = (bool) $pdo->query("SHOW TABLES LIKE 'sla_profiles'")->fetchColumn();
    if ($hasSlaProfilesTable) {
        $slaProfiles = [
            [
                'slug'                      => 'sla-p1-24x7',
                'name'                      => 'Platin 24/7 Major Incident (P1 Kritisch)',
                'priority'                  => 'p1_critical',
                'response_time_minutes'     => 15,
                'resolution_time_minutes'   => 240, // 4 Netto-Stunden (24/7)
                'warning_threshold_percent' => 75,
                'timezone'                  => 'Europe/Berlin',
                'calendar_code'             => 'DE-BUND',
                'is_24x7'                   => 1,
                'business_days'             => json_encode([1, 2, 3, 4, 5, 6, 7], JSON_THROW_ON_ERROR),
                'work_start_time'           => '00:00:00',
                'work_end_time'             => '23:59:59',
            ],
            [
                'slug'                      => 'sla-p2-business',
                'name'                      => 'Gold Business Hours (P2 Hoch)',
                'priority'                  => 'p2_high',
                'response_time_minutes'     => 30,
                'resolution_time_minutes'   => 240, // 4 Netto-Geschäftsstunden (Mo-Fr 08:00-17:00)
                'warning_threshold_percent' => 80,
                'timezone'                  => 'Europe/Berlin',
                'calendar_code'             => 'DE-BUND',
                'is_24x7'                   => 0,
                'business_days'             => json_encode([1, 2, 3, 4, 5], JSON_THROW_ON_ERROR),
                'work_start_time'           => '08:00:00',
                'work_end_time'             => '17:00:00',
            ],
            [
                'slug'                      => 'sla-p3-standard',
                'name'                      => 'Silber Standard Service (P3 Mittel)',
                'priority'                  => 'p3_medium',
                'response_time_minutes'     => 120,
                'resolution_time_minutes'   => 540, // 9 Netto-Geschäftsstunden (1 Arbeitstag Mo-Fr 08:00-17:00)
                'warning_threshold_percent' => 80,
                'timezone'                  => 'Europe/Berlin',
                'calendar_code'             => 'DE-BUND',
                'is_24x7'                   => 0,
                'business_days'             => json_encode([1, 2, 3, 4, 5], JSON_THROW_ON_ERROR),
                'work_start_time'           => '08:00:00',
                'work_end_time'             => '17:00:00',
            ],
            [
                'slug'                      => 'sla-p4-low',
                'name'                      => 'Bronze Standard (P4 Niedrig)',
                'priority'                  => 'p4_low',
                'response_time_minutes'     => 240,
                'resolution_time_minutes'   => 1620, // 27 Netto-Geschäftsstunden (3 Arbeitstage Mo-Fr 08:00-17:00)
                'warning_threshold_percent' => 85,
                'timezone'                  => 'Europe/Berlin',
                'calendar_code'             => 'DE-BUND',
                'is_24x7'                   => 0,
                'business_days'             => json_encode([1, 2, 3, 4, 5], JSON_THROW_ON_ERROR),
                'work_start_time'           => '08:00:00',
                'work_end_time'             => '17:00:00',
            ],
        ];

        $stmtSlaProfile = $pdo->prepare("
            INSERT INTO `sla_profiles` (
                `slug`, `name`, `priority`, `response_time_minutes`, `resolution_time_minutes`,
                `warning_threshold_percent`, `timezone`, `calendar_code`, `is_24x7`,
                `business_days`, `work_start_time`, `work_end_time`, `is_active`
            ) VALUES (
                :slug, :name, :priority, :response_time_minutes, :resolution_time_minutes,
                :warning_threshold_percent, :timezone, :calendar_code, :is_24x7,
                :business_days, :work_start_time, :work_end_time, 1
            )
            ON DUPLICATE KEY UPDATE
                `name`                      = VALUES(`name`),
                `response_time_minutes`     = VALUES(`response_time_minutes`),
                `resolution_time_minutes`   = VALUES(`resolution_time_minutes`),
                `warning_threshold_percent` = VALUES(`warning_threshold_percent`)
        ");

        foreach ($slaProfiles as $sp) {
            $stmtSlaProfile->execute($sp);
        }
        echo "[OK] " . count($slaProfiles) . " ITIL-SLA-Profile (P1 bis P4 inkl. Geschäftszeiten) synchronisiert." . PHP_EOL;

        // Feiertagskalender (DE-BUND) einspielen
        $holidays = [
            ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-01-01', 'name' => 'Neujahr', 'is_half_day' => 0],
            ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-04-03', 'name' => 'Karfreitag', 'is_half_day' => 0],
            ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-04-06', 'name' => 'Ostermontag', 'is_half_day' => 0],
            ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-05-01', 'name' => 'Tag der Arbeit', 'is_half_day' => 0],
            ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-05-14', 'name' => 'Christi Himmelfahrt', 'is_half_day' => 0],
            ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-05-25', 'name' => 'Pfingstmontag', 'is_half_day' => 0],
            ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-10-03', 'name' => 'Tag der Deutschen Einheit', 'is_half_day' => 0],
            ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-12-24', 'name' => 'Heiligabend (Halber Arbeitstag bis 12:30)', 'is_half_day' => 1],
            ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-12-25', 'name' => '1. Weihnachtsfeiertag', 'is_half_day' => 0],
            ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-12-26', 'name' => '2. Weihnachtsfeiertag', 'is_half_day' => 0],
            ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-12-31', 'name' => 'Silvester (Halber Arbeitstag bis 12:30)', 'is_half_day' => 1],
            ['calendar_code' => 'DE-BUND', 'holiday_date' => '2027-01-01', 'name' => 'Neujahr 2027', 'is_half_day' => 0],
        ];

        $stmtHoliday = $pdo->prepare("
            INSERT INTO `holidays` (`calendar_code`, `holiday_date`, `name`, `is_half_day`)
            VALUES (:calendar_code, :holiday_date, :name, :is_half_day)
            ON DUPLICATE KEY UPDATE
                `name`        = VALUES(`name`),
                `is_half_day` = VALUES(`is_half_day`)
        ");

        foreach ($holidays as $h) {
            $stmtHoliday->execute($h);
        }
        echo "[OK] " . count($holidays) . " Feiertage im Kalender 'DE-BUND' synchronisiert." . PHP_EOL;

        // Regel-Engine (routing_rules) für automatisches Kategorie-Routing & Sub-Task-Generierung
        $ruleCount = (int) $pdo->query("SELECT COUNT(*) FROM `routing_rules`")->fetchColumn();
        if ($ruleCount === 0) {
            $userMap = $pdo->query("SELECT `username`, `id` FROM `users`")->fetchAll(PDO::FETCH_KEY_PAIR);
            $agentId = isset($userMap['agent']) ? (int) $userMap['agent'] : null;
            $leadId  = isset($userMap['teamlead']) ? (int) $userMap['teamlead'] : null;

            $rules = [
                [
                    'name'               => 'Mitarbeiter-Onboarding Workflow (Parallele Teilaufgaben)',
                    'match_category'     => 'Zugriff & Identität',
                    'match_catalog_slug' => 'employee-onboarding',
                    'target_agent_id'    => $agentId,
                    'priority_order'     => 1,
                    'subtask_templates'  => json_encode([
                        ['title' => 'Active-Directory-Konto, E-Mail-Postfach & MFA-Token einrichten', 'assigned_group' => 'Identity & Access Management (IAM)'],
                        ['title' => 'Endgerät (Notebook/Workstation) betanken und im CMDB-Bestand zuweisen', 'assigned_group' => 'Workplace & Field Service'],
                        ['title' => 'Transponder / Schlüsselkarte für Zutrittskontrolle codieren', 'assigned_group' => 'Facility & Corporate Security'],
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ],
                [
                    'name'               => 'VPN & Firewall-Freischaltung (Netzwerksicherheit)',
                    'match_category'     => 'Netzwerk & Sicherheit',
                    'match_catalog_slug' => 'vpn-access',
                    'target_agent_id'    => $agentId,
                    'priority_order'     => 2,
                    'subtask_templates'  => json_encode([
                        ['title' => 'X.509 Client-Zertifikat für Dienstgerät ausstellen', 'assigned_group' => 'Network & Security Operations'],
                        ['title' => 'Firewall-ACL für Ziel-Subnetz konfigurieren und dokumentieren', 'assigned_group' => 'Network & Security Operations'],
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ],
                [
                    'name'               => 'Hardware-Bereitstellung & Asset-Inventarisierung',
                    'match_category'     => 'Arbeitsplatz & Hardware',
                    'match_catalog_slug' => 'hardware-order',
                    'target_agent_id'    => $agentId,
                    'priority_order'     => 3,
                    'subtask_templates'  => json_encode([
                        ['title' => 'Lagerbestand prüfen bzw. Bestellung über IT-Einkauf auslösen', 'assigned_group' => 'IT Asset Management'],
                        ['title' => 'Gerät inventarisieren und Übergabeprotokoll erstellen', 'assigned_group' => 'Workplace & Field Service'],
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ],
                [
                    'name'               => 'Kritische ERP- & Datenbank-Störungen (2nd Level Eskalation)',
                    'match_category'     => 'ERP & Fachanwendungen',
                    'match_catalog_slug' => null,
                    'target_agent_id'    => $leadId ?? $agentId,
                    'priority_order'     => 5,
                    'subtask_templates'  => json_encode([
                        ['title' => 'Datenbank-Cluster & Connection-Pool-Metriken prüfen', 'assigned_group' => 'Database & Application Engineering'],
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ],
            ];

            $stmtRule = $pdo->prepare("
                INSERT INTO `routing_rules` (
                    `name`, `match_category`, `match_catalog_slug`, `target_agent_id`,
                    `subtask_templates`, `priority_order`, `is_active`
                ) VALUES (
                    :name, :match_category, :match_catalog_slug, :target_agent_id,
                    :subtask_templates, :priority_order, 1
                )
            ");

            foreach ($rules as $rule) {
                $stmtRule->execute($rule);
            }
            echo "[OK] " . count($rules) . " Event-Routing-Regeln & Sub-Task-Vorlagen angelegt." . PHP_EOL;
        }

        // Bestehende Beispiel-Tickets mit SLA-Profilen, Fristen, SLA-Pause und Sub-Tasks verknüpfen
        $slaMap = $pdo->query("SELECT `priority`, `id` FROM `sla_profiles`")->fetchAll(PDO::FETCH_KEY_PAIR);
        if (isset($slaMap['p2_high'], $slaMap['p3_medium'])) {
            $pdo->prepare("
                UPDATE `tickets`
                SET `sla_profile_id`        = :sla_id,
                    `first_response_due_at` = DATE_ADD(`created_at`, INTERVAL 30 MINUTE),
                    `first_responded_at`    = DATE_ADD(`created_at`, INTERVAL 12 MINUTE),
                    `resolution_due_at`     = DATE_ADD(`created_at`, INTERVAL 4 HOUR)
                WHERE `ticket_number` = 'INC-2026-00001'
                  AND `sla_profile_id` IS NULL
            ")->execute([':sla_id' => (int) $slaMap['p2_high']]);

            $pdo->prepare("
                UPDATE `tickets`
                SET `sla_profile_id`        = :sla_id,
                    `first_response_due_at` = DATE_ADD(`created_at`, INTERVAL 2 HOUR),
                    `first_responded_at`    = DATE_ADD(`created_at`, INTERVAL 25 MINUTE),
                    `resolution_due_at`     = DATE_ADD(`created_at`, INTERVAL 24 HOUR)
                WHERE `ticket_number` = 'SRQ-2026-00002'
                  AND `sla_profile_id` IS NULL
            ")->execute([':sla_id' => (int) $slaMap['p3_medium']]);

            $srqTicketId = (int) $pdo->query("SELECT `id` FROM `tickets` WHERE `ticket_number` = 'SRQ-2026-00002' LIMIT 1")->fetchColumn();
            if ($srqTicketId > 0) {
                $pauseExists = (int) $pdo->query("SELECT COUNT(*) FROM `sla_pauses` WHERE `ticket_id` = {$srqTicketId}")->fetchColumn();
                if ($pauseExists === 0) {
                    $userMap = $pdo->query("SELECT `username`, `id` FROM `users`")->fetchAll(PDO::FETCH_KEY_PAIR);
                    $agentId = isset($userMap['agent']) ? (int) $userMap['agent'] : null;

                    $pdo->prepare("
                        INSERT INTO `sla_pauses` (`ticket_id`, `pause_status`, `reason`, `started_at`, `ended_at`, `net_paused_seconds`, `created_by_user_id`)
                        VALUES (:ticket_id, 'pending_customer', 'Rückfrage an Melderin bezüglich Seriennummer des Dienst-Notebooks', UTC_TIMESTAMP(), NULL, 0, :user_id)
                    ")->execute([
                        ':ticket_id' => $srqTicketId,
                        ':user_id'   => $agentId,
                    ]);
                }

                $subtaskExists = (int) $pdo->query("SELECT COUNT(*) FROM `ticket_subtasks` WHERE `ticket_id` = {$srqTicketId}")->fetchColumn();
                if ($subtaskExists === 0) {
                    $stmtSub = $pdo->prepare("
                        INSERT INTO `ticket_subtasks` (`ticket_id`, `title`, `assigned_group`, `is_completed`)
                        VALUES (:ticket_id, :title, :assigned_group, :is_completed)
                    ");
                    $stmtSub->execute([
                        ':ticket_id'      => $srqTicketId,
                        ':title'          => 'X.509 Client-Zertifikat für Dienstgerät ausstellen',
                        ':assigned_group' => 'Network & Security Operations',
                        ':is_completed'   => 0,
                    ]);
                    $stmtSub->execute([
                        ':ticket_id'      => $srqTicketId,
                        ':title'          => 'Firewall-ACL für Ziel-Subnetz konfigurieren und dokumentieren',
                        ':assigned_group' => 'Network & Security Operations',
                        ':is_completed'   => 0,
                    ]);
                }
            }
        }
    }

    // ------------------------------------------------------------------------
    // Meilenstein 4 & 5: CMDB Assets, KEDB & Wissensdatenbank (idempotent)
    // ------------------------------------------------------------------------
    $hasCmdb = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'configuration_items'")->fetchColumn();
    if ($hasCmdb > 0) {
        $userMap = $pdo->query("SELECT `username`, `id` FROM `users`")->fetchAll(PDO::FETCH_KEY_PAIR);
        $adminId = isset($userMap['admin']) ? (int) $userMap['admin'] : 1;
        $agentId = isset($userMap['agent']) ? (int) $userMap['agent'] : 1;

        // CIs einspielen
        $ciCount = (int) $pdo->query("SELECT COUNT(*) FROM `configuration_items`")->fetchColumn();
        if ($ciCount === 0) {
            $stmtCi = $pdo->prepare("
                INSERT INTO `configuration_items` (`ci_number`, `name`, `type`, `status`, `owner_id`, `location`, `ip_address`, `attributes`, `created_at`)
                VALUES (:ci_number, :name, :type, :status, :owner_id, :location, :ip_address, :attributes, UTC_TIMESTAMP())
            ");

            $stmtCi->execute([
                ':ci_number'  => 'CI-SRV-001',
                ':name'       => 'ERP Core Application Server',
                ':type'       => 'server',
                ':status'     => 'operational',
                ':owner_id'   => $adminId,
                ':location'   => 'RZ-Frankfurt-1 / Rack 12',
                ':ip_address' => '10.100.1.15',
                ':attributes' => json_encode(['os' => 'Ubuntu 24.04 LTS', 'cores' => 16, 'ram_gb' => 64]),
            ]);
            $srvId = (int) $pdo->lastInsertId();

            $stmtCi->execute([
                ':ci_number'  => 'CI-DB-001',
                ':name'       => 'PostgreSQL Primary Cluster',
                ':type'       => 'database',
                ':status'     => 'operational',
                ':owner_id'   => $adminId,
                ':location'   => 'RZ-Frankfurt-1 / Rack 14',
                ':ip_address' => '10.100.2.10',
                ':attributes' => json_encode(['engine' => 'PostgreSQL 16', 'storage_tb' => 4]),
            ]);
            $dbId = (int) $pdo->lastInsertId();

            $stmtCi->execute([
                ':ci_number'  => 'CI-NET-001',
                ':name'       => 'Core Spine Switch A',
                ':type'       => 'network',
                ':status'     => 'operational',
                ':owner_id'   => $adminId,
                ':location'   => 'RZ-Frankfurt-1 / Core Rack',
                ':ip_address' => '10.100.0.1',
                ':attributes' => json_encode(['model' => 'Cisco Nexus 9300', 'ports' => 48]),
            ]);
            $netId = (int) $pdo->lastInsertId();

            $stmtCi->execute([
                ':ci_number'  => 'CI-GW-001',
                ':name'       => 'Corporate VPN Gateway',
                ':type'       => 'network',
                ':status'     => 'operational',
                ':owner_id'   => $adminId,
                ':location'   => 'DMZ Frankfurt',
                ':ip_address' => '203.0.113.10',
                ':attributes' => json_encode(['firmware' => 'v9.4.2', 'max_tunnels' => 500]),
            ]);

            // Topologie / Abhängigkeiten
            $stmtRel = $pdo->prepare("
                INSERT INTO `ci_relationships` (`parent_ci_id`, `child_ci_id`, `relation_type`, `created_at`)
                VALUES (:parent, :child, :rel, UTC_TIMESTAMP())
            ");
            $stmtRel->execute([':parent' => $srvId, ':child' => $dbId, ':rel' => 'depends_on']);
            $stmtRel->execute([':parent' => $srvId, ':child' => $netId, ':rel' => 'connects_to']);
        }

        // KEDB
        $hasKedb = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'known_errors'")->fetchColumn();
        if ($hasKedb > 0) {
            $kedbCount = (int) $pdo->query("SELECT COUNT(*) FROM `known_errors`")->fetchColumn();
            if ($kedbCount === 0) {
                $stmtKedb = $pdo->prepare("
                    INSERT INTO `known_errors` (`kedb_number`, `problem_ticket_id`, `title`, `root_cause`, `workaround`, `status`, `created_by`, `created_at`)
                    VALUES (:num, NULL, :title, :cause, :workaround, :status, :author, UTC_TIMESTAMP())
                ");
                $stmtKedb->execute([
                    ':num'        => 'KEDB-2026-0001',
                    ':title'      => 'VPN-Client Verbindungsabbruch bei MTU-Größe > 1400',
                    ':cause'      => 'Paketfragmentierung an upstream Dual-Stack DSL-Routern mit DS-Lite.',
                    ':workaround' => 'MTU auf dem Client-Interface per PowerShell / Terminal fest auf 1380 Bytes konfigurieren.',
                    ':status'     => 'workaround_available',
                    ':author'     => $agentId,
                ]);
            }
        }

        // Wissensdatenbank (KB Articles)
        $hasKb = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'kb_articles'")->fetchColumn();
        if ($hasKb > 0) {
            $kbCount = (int) $pdo->query("SELECT COUNT(*) FROM `kb_articles`")->fetchColumn();
            if ($kbCount === 0) {
                $stmtKb = $pdo->prepare("
                    INSERT INTO `kb_articles` (`title`, `slug`, `category`, `content`, `solution`, `is_public`, `author_id`, `view_count`, `helpful_count`, `created_at`)
                    VALUES (:title, :slug, :cat, :content, :sol, :public, :author, :views, :helpful, UTC_TIMESTAMP())
                ");
                $stmtKb->execute([
                    ':title'   => 'VPN-Verbindung bricht ab oder schlägt fehl',
                    ':slug'    => 'vpn-verbindung-bricht-ab',
                    ':cat'     => 'Netzwerk & Remote Access',
                    ':content' => 'Bei der Einwahl ins Firmennetzwerk über den VPN Client bricht die Authentifizierung mit einem Timeout ab oder die Verbindung wird nach wenigen Minuten getrennt.',
                    ':sol'     => '1. Prüfen Sie, ob Ihre Internetverbindung stabil ist.\n2. Öffnen Sie die VPN-Client Einstellungen und stellen Sie die MTU auf 1380 ein.\n3. Führen Sie einen Re-Connect durch und bestätigen Sie die MFA-Aufforderung innerhalb von 30 Sekunden.',
                    ':public'  => 1,
                    ':author'  => $agentId,
                    ':views'   => 45,
                    ':helpful' => 41,
                ]);
                $stmtKb->execute([
                    ':title'   => 'Passwort-Reset und Self-Service-Entsperrung',
                    ':slug'    => 'passwort-reset-self-service',
                    ':cat'     => 'Benutzerkonto & Zugriff',
                    ':content' => 'Ihr Domain-Benutzerkonto ist nach mehrfacher Falscheingabe gesperrt oder das Kennwort ist abgelaufen.',
                    ':sol'     => '1. Rufen Sie das Identitätsportal https://idm.serviceanker.local auf.\n2. Wählen Sie \'Passwort vergessen / entsperren\'.\n3. Geben Sie den per SMS oder Authenticator-App übermittelten Einmalcode ein und vergeben Sie ein neues Kennwort nach Richtlinie.',
                    ':public'  => 1,
                    ':author'  => $adminId,
                    ':views'   => 88,
                    ':helpful' => 82,
                ]);
            }
        }
    }

    // ------------------------------------------------------------------------
    // Feature 014: Identity & Rights Management (IRM / IGA) Seed-Daten
    // ------------------------------------------------------------------------
    $hasIrm = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'org_positions'")->fetchColumn();
    if ($hasIrm > 0) {
        require_once __DIR__ . '/IrmSeeder.php';
        \Database\Seeds\IrmSeeder::run($pdo);
    }

    $pdo->commit();

    echo "-------------------------------------------------------------" . PHP_EOL;
    echo "[ERFOLG] Seeding abgeschlossen!" . PHP_EOL;
    echo "Alle Test-Accounts nutzen das Passwort: {$defaultPassword}" . PHP_EOL;
    echo "=============================================================" . PHP_EOL;

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "[FEHLER] Seeding abgebrochen: " . $e->getMessage() . PHP_EOL);
    exit(1);
}
