<?php
declare(strict_types=1);

namespace Database\Seeds;

use PDO;
use Throwable;

/**
 * ServiceAnker Database Seeder
 *
 * Verwaltet das Seeding von:
 * 1. Core- / Basiselementen:
 *    - 6 ITIL-Standardrollen
 *    - Granulare Berechtigungen & Rollen-Matrix
 *    - System-Admin-Konto ('admin')
 *    - Standard-Service-Center ('it', 'orga', 'hr') & Zuordnung des Administrators
 *    - Standard-Service-Katalog- & Incident-Vorlagen
 *    - Standard-SLA-Profile, Kalenderfeiertage & Routing-Regeln
 * 2. Zusätzlichen Testdaten (optional via $withTestData = true):
 *    - Test-Benutzer für alle übrigen Rollen ('revisor', 'teamlead', 'agent', 'approver', 'requester')
 *    - Service-Center-Zuweisung für Agenten & Teamleads
 *    - Hierarchische Standorte & Räume (3 Standorte, 5 Gebäude, 7 Etagen, 18 Räume inkl. Benutzer- & CI-Verknüpfung)
 *    - Beispiel-Tickets (Incident & Service Request) inkl. Notizen, SLA-Pausen & Subtasks
 *    - CMDB-Assets aller 6 Typen (Server, Datenbanken, Netzwerk, Software, Cloud, Workstations), Topologie-Beziehungen, Ticket-/Change-/Vertrags-Links sowie SACM-Baseline & Drifts
 *    - KEDB Known Error Testdaten
 *    - Wissensdatenbank (KB) Test-Artikel
 *    - Identity & Rights Management (IRM) Testdaten via IrmSeeder
 */
final class DatabaseSeeder
{
    /** @var list<string> Berechtigungen mit gehärtetem Vier-Augen-Prinzip-Standard (049, 067, 069, 075) */
    private const DUAL_CONTROL_DEFAULT_PERMISSIONS = [
        'audit.view_ip',
        'approval.override',
        'user.manage',
        'role.manage',
        'system.settings',
        'system.logs.view',
        'auth_security.manage',
        'ldap.manage',
        'scim.manage',
        'admin.database.manage',
        'mail_account.manage',
        'webhook.manage',
        'cmdb.external.manage',
        'system.modules.manage',
        'vulnerability.exception.approve',
        'vulnerability.settings.manage',
        'data.policies.manage',
        'data.users.import',
    ];

    /** @var list<string> Opt-in-4AP-Berechtigungen, die ab Werk keiner Standardrolle (auch nicht admin) zugewiesen werden (F-079) */
    private const OPT_IN_ONLY_PERMISSIONS = [
        'approval.override',
    ];

    /**
     * Führt das Seeding durch.
     *
     * @param PDO $pdo
     * @param bool $withTestData Ob zusätzliche Testdaten bereitgestellt werden sollen
     * @param string|null $adminPassword Optionales Initialpasswort für das Admin-Konto (Standard: zufälliges Einmalpasswort)
     * @param (callable(string): void)|null $logger
     * @param string|null $testUserPassword Optionales Initialpasswort für Test-Accounts (im Demo-Modus stets zufällig)
     * @param string $locale Zielsprache der Core- & Demo-Seed-Daten ('de' oder 'en', Standard: 'de')
     * @return array<string, int>
     */
    public static function run(
        PDO $pdo,
        bool $withTestData = false,
        ?string $adminPassword = null,
        ?callable $logger = null,
        ?string $testUserPassword = null,
        string $locale = 'de',
    ): array {
        $effectiveLocale = self::normalizeLocale($locale);
        if (class_exists(\App\Core\LocaleContext::class)) {
            return \App\Core\LocaleContext::runWithLocale(
                $effectiveLocale,
                static fn(): array => self::executeSeed($pdo, $withTestData, $adminPassword, $logger, $testUserPassword, $effectiveLocale)
            );
        }

        return self::executeSeed($pdo, $withTestData, $adminPassword, $logger, $testUserPassword, $effectiveLocale);
    }

    /**
     * Normalisiert und validiert den Seeder-Sprachcode (Whitelist: 'de', 'en'; Fallback: 'de').
     */
    public static function normalizeLocale(string $locale): string
    {
        $candidate = strtolower(trim($locale));
        $isValid = class_exists(\App\Core\LocaleRegistry::class)
            ? \App\Core\LocaleRegistry::isValidCode($candidate)
            : (preg_match('/^[a-z]{2}(?:-[A-Z]{2})?$/', $candidate) === 1);

        return ($isValid && in_array($candidate, ['de', 'en'], true)) ? $candidate : 'de';
    }

    /**
     * @param (callable(string): void)|null $logger
     * @return array<string, int>
     */
    private static function executeSeed(
        PDO $pdo,
        bool $withTestData,
        ?string $adminPassword,
        ?callable $logger,
        ?string $testUserPassword,
        string $locale,
    ): array {
        $isEn = ($locale === 'en');
        $log = $logger ?? static function (string $msg): void {
            echo $msg . PHP_EOL;
        };

        $modeLabel = $isEn
            ? ($withTestData ? 'Full (Including Demo/Test Data)' : 'Base / Core (Roles, Permissions & Admin Accounts Only)')
            : ($withTestData ? 'Vollständig (Inklusive Testdaten)' : 'Basis / Core (Nur Rollen, Berechtigungen & Admin-Konto)');
        $log("=============================================================");
        $log(" ServiceAnker - Database Seeder");
        $log($isEn ? " Mode:   {$modeLabel}" : " Modus:  {$modeLabel}");
        $log($isEn ? " Locale: {$locale}" : " Sprache: {$locale}");
        $log("=============================================================");

        $stats = [
            'roles'            => 0,
            'permissions'      => 0,
            'role_permissions' => 0,
            'users_created'    => 0,
            'service_centers'  => 0,
            'catalog_items'    => 0,
            'sla_profiles'     => 0,
            'tickets_created'    => 0,
            'locations'          => 0,
            'cmdb_cis'           => 0,
            'cmdb_relationships' => 0,
            'with_test_data'     => $withTestData ? 1 : 0,
        ];

        $inExternalTx = $pdo->inTransaction();
        if (!$inExternalTx) {
            $pdo->beginTransaction();
        }

        try {
            // ------------------------------------------------------------------------
            // 0. Globale Standardsprache (app.default_locale) in system_settings sichern
            // ------------------------------------------------------------------------
            self::seedDefaultLocaleSetting($pdo, $locale);

            // ------------------------------------------------------------------------
            // 1. Die 6 ITIL-Standardrollen synchronisieren
            // ------------------------------------------------------------------------
            $roles = $isEn ? [
                [
                    'slug'        => 'requester',
                    'name'        => 'Requester / End User',
                    'description' => 'Submits incidents and service requests in the self-service portal and tracks own tickets.',
                ],
                [
                    'slug'        => 'agent',
                    'name'        => 'Service Desk Agent',
                    'description' => 'Resolves incidents and service requests, maintains CMDB assets, and writes internal notes.',
                ],
                [
                    'slug'        => 'teamlead',
                    'name'        => 'Team Lead / Service Owner',
                    'description' => 'Manages ticket assignments, monitors team SLAs, coordinates major incidents, and tracks KPIs.',
                ],
                [
                    'slug'        => 'approver',
                    'name'        => 'Approver / CAB Member',
                    'description' => 'Reviews and decides on approval requests for service requests, changes, and procurements.',
                ],
                [
                    'slug'        => 'revisor',
                    'name'        => 'IT Auditor (Read-Only)',
                    'description' => 'Read-only access to audit trails, compliance reports, SLA KPIs, and governance evidence.',
                ],
                [
                    'slug'        => 'admin',
                    'name'        => 'System Administrator',
                    'description' => 'Full access to system configuration, roles, modules, integrations, and governance.',
                ],
            ] : [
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

            $stmtCheckRole = $pdo->prepare("SELECT `id` FROM `roles` WHERE `slug` = :slug LIMIT 1");
            $stmtInsertRole = $pdo->prepare("INSERT INTO `roles` (`slug`, `name`, `description`) VALUES (:slug, :name, :description)");
            $stmtUpdateRole = $pdo->prepare("UPDATE `roles` SET `name` = :name, `description` = :description WHERE `slug` = :slug");

            foreach ($roles as $role) {
                $stmtCheckRole->execute([':slug' => $role['slug']]);
                if ($stmtCheckRole->fetchColumn()) {
                    $stmtUpdateRole->execute($role);
                } else {
                    $stmtInsertRole->execute($role);
                }
                $stats['roles']++;
            }

            // Systemrollen-Flags & ITIL-Basistyp nach Migration 009 explizit synchronisieren,
            // da Migration 009 bei Neuinstallationen / Demo-Resets auf einer noch leeren roles-Tabelle läuft.
            try {
                $stmtSyncSystemRole = $pdo->prepare(
                    "UPDATE `roles` SET `is_system` = 1, `base_role` = :base_role WHERE `slug` = :slug"
                );
                foreach ($roles as $role) {
                    $stmtSyncSystemRole->execute([
                        ':base_role' => $role['slug'],
                        ':slug'      => $role['slug'],
                    ]);
                }
                $pdo->prepare("UPDATE `roles` SET `base_role` = 'asset_manager' WHERE `slug` = 'asset_manager' AND (`base_role` IS NULL OR `base_role` = '' OR `base_role` = 'requester')")
                    ->execute();
            } catch (Throwable) {
                // Tolerieren falls Minimal-/Mock-Schema is_system/base_role noch nicht abbildet
            }

            $log($isEn
                ? "[OK] " . count($roles) . " ITIL standard roles synchronized."
                : "[OK] " . count($roles) . " ITIL-Standardrollen synchronisiert.");

            $roleMap = $pdo->query("SELECT `slug`, `id` FROM `roles`")->fetchAll(PDO::FETCH_KEY_PAIR);

            // ------------------------------------------------------------------------
            // 2. Granulare Berechtigungen synchronisieren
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
                ['slug' => 'approval.override',      'module' => 'approval', 'description' => 'Übergeordnete Freigabe und Entscheidung fremder Genehmigungen, Prüf-Gates und Rezertifizierungen mit Pflichtbegründung (Vier-Augen-Prinzip)'],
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
                ['slug' => 'system.logs.view',       'module' => 'admin',  'description' => 'System-Logdateien unter storage/logs/ in der Web-GUI einsehen, durchsuchen und redaktiert herunterladen'],
                ['slug' => 'gdpr.execute',           'module' => 'admin',  'description' => 'DSGVO-Pseudonymisierung für Altdaten ausführen'],
                ['slug' => 'template.manage',        'module' => 'admin',  'description' => 'Ticket- und Service-Katalog-Vorlagen verwalten'],
                ['slug' => 'template.use',           'module' => 'ticket', 'description' => 'Vorlagen für Incidents und Service Requests anwenden'],
                ['slug' => 'template.view',          'module' => 'audit',  'description' => 'Vorlagen-Konfiguration und Änderungen einsehen'],
                ['slug' => 'service_center.manage',   'module' => 'admin',  'description' => 'Service-Center anlegen, bearbeiten und Agenten zuweisen'],
                ['slug' => 'ticket.transfer_center',  'module' => 'ticket', 'description' => 'Tickets an ein anderes Service-Center verschieben/übertragen'],
                ['slug' => 'ticket.reclassify',       'module' => 'ticket', 'description' => 'Tickets zwischen Störung (Incident) und Service-Anfrage umklassifizieren'],
                ['slug' => 'ticket.collaborate',      'module' => 'ticket', 'description' => 'Andere Benutzer, Gruppen, IRM-Stellen und Service-Center als Zuarbeiter zu Tickets hinzuziehen'],
                ['slug' => 'ticket.approval.request', 'module' => 'ticket', 'description' => 'Ad-hoc-Genehmigungen in der Ticket-Bearbeitung einholen und stornieren'],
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
                // Konfigurierbares Import- & Export-Modul (F-017, F-134)
                ['slug' => 'data.templates.manage',      'module' => 'data',       'description' => 'Import- und Export-Vorlagen für alle Bereiche verwalten'],
                ['slug' => 'data.policies.manage',       'module' => 'data',       'description' => 'Granulare Zielobjekt-Berechtigungsmatrix für Import, Export und Vorlagen je Rolle verwalten'],
                ['slug' => 'data.history.view',          'module' => 'data',       'description' => 'Verlauf und Prüfprotokolle aller Datenimporte einsehen'],
                ['slug' => 'data.cmdb.import',           'module' => 'data',       'description' => 'Configuration Items und Inventardaten importieren'],
                ['slug' => 'data.cmdb.export',           'module' => 'data',       'description' => 'Configuration Items und Inventardaten exportieren'],
                ['slug' => 'data.locations.import',      'module' => 'data',       'description' => 'Hierarchische Standorte, Gebäude, Etagen und Räume importieren'],
                ['slug' => 'data.locations.export',      'module' => 'data',       'description' => 'Hierarchische Standorte, Gebäude, Etagen und Räume exportieren'],
                ['slug' => 'data.irm.import',            'module' => 'data',       'description' => 'Stellen und Berechtigungen (IRM) importieren'],
                ['slug' => 'data.irm.export',            'module' => 'data',       'description' => 'Stellen und Berechtigungen (IRM) exportieren'],
                ['slug' => 'data.contracts.import',      'module' => 'data',       'description' => 'Verträge und Software-Lizenzen importieren'],
                ['slug' => 'data.contracts.export',      'module' => 'data',       'description' => 'Verträge und Software-Lizenzen exportieren'],
                ['slug' => 'data.users.import',          'module' => 'data',       'description' => 'Benutzer-Stammdaten und benutzerdefinierte Gruppen importieren (ohne 4AP-Eskalation)'],
                ['slug' => 'data.users.export',          'module' => 'data',       'description' => 'Benutzer-Stammdaten und benutzerdefinierte Gruppen exportieren (ohne Zugangsdaten)'],
                ['slug' => 'data.knowledge.import',      'module' => 'data',       'description' => 'Wissensdatenbank-Artikel importieren'],
                ['slug' => 'data.knowledge.export',      'module' => 'data',       'description' => 'Wissensdatenbank-Artikel exportieren'],
                ['slug' => 'data.service_desk.import',   'module' => 'data',       'description' => 'Service-Desk-Stammdaten (Kategorien, Textbausteine, Service-Center) importieren'],
                ['slug' => 'data.service_desk.export',   'module' => 'data',       'description' => 'Service-Desk-Stammdaten (Kategorien, Textbausteine, Service-Center) exportieren'],
                // IT-Vertragsmanagement & SAM (F-035)
                ['slug' => 'contract.view',              'module' => 'contract_and_license_management', 'description' => 'Verträge und zugehörige Assets/Lizenzen einsehen'],
                ['slug' => 'contract.create',            'module' => 'contract_and_license_management', 'description' => 'Neue Verträge anlegen'],
                ['slug' => 'contract.edit',              'module' => 'contract_and_license_management', 'description' => 'Bestehende Verträge bearbeiten und verknüpfen'],
                ['slug' => 'contract.delete',            'module' => 'contract_and_license_management', 'description' => 'Verträge löschen'],
                ['slug' => 'contract.manage',            'module' => 'contract_and_license_management', 'description' => 'Vollständige Vertragsverwaltung'],
                ['slug' => 'contract.policy_manage',     'module' => 'contract_and_license_management', 'description' => 'Vertrags-Health & Policy-Regeln verwalten und Audits manuell ausführen'],
                ['slug' => 'license.view',               'module' => 'contract_and_license_management', 'description' => 'Lizenzpools und Compliance-Dashboard einsehen'],
                ['slug' => 'license.assign',             'module' => 'contract_and_license_management', 'description' => 'Lizenzen an Benutzer oder CIs zuweisen oder entziehen'],
                ['slug' => 'license.manage',             'module' => 'contract_and_license_management', 'description' => 'Lizenzpools anlegen, bearbeiten und verwalten'],
                ['slug' => 'asset.dispose',              'module' => 'contract_and_license_management', 'description' => 'DIN 66399 Entsorgungsnachweis erfassen und Assets ausmustern'],
                // OIDC SSO & MFA (F-007)
                ['slug' => 'auth_security.manage',       'module' => 'auth_security', 'description' => 'OIDC Single Sign-On und globale MFA-Richtlinien verwalten sowie MFA für Benutzer zurücksetzen'],
                ['slug' => 'auth_security.view',         'module' => 'auth_security', 'description' => 'Sicherheitskonfigurationen und SSO/MFA-Audit-Logs revisionssicher einsehen'],
                ['slug' => 'user.self_mfa',               'module' => 'auth_security', 'description' => 'Eigenes Benutzerkonto mit TOTP-Zwei-Faktor-Authentifizierung verknüpfen und Recovery-Codes generieren'],
                // SCIM 2.0 Identity Provisioning (F-034)
                ['slug' => 'scim.manage',                 'module' => 'scim',          'description' => 'SCIM 2.0 Identity Provisioning Schnittstelle, Tokens und Gruppen-Mappings verwalten'],
                ['slug' => 'scim.view',                   'module' => 'scim',          'description' => 'SCIM Konfigurationen, Tokens und Bereitstellungs-Logs revisionssicher einsehen'],
                // Modulare Benachrichtigungs-Präferenzen (F-038)
                ['slug' => 'user.notifications.manage',   'module' => 'admin',         'description' => 'Eigene E-Mail-Benachrichtigungs-Präferenzen modular konfigurieren und Presets anwenden'],
                // Topbar-Ergonomie & Globale Suche (F-040)
                ['slug' => 'user.quick_links.manage',     'module' => 'admin',         'description' => 'Eigene Topbar-Schnellzugriffe anlegen, sortieren und verwalten'],
                ['slug' => 'search.global',               'module' => 'admin',         'description' => 'Modulübergreifende Globale Suche in der Topbar nutzen'],
                // Anwendungsbeschaffung & Software-Onboarding (F-046)
                ['slug' => 'procurement.create',           'module' => 'app_procurement', 'description' => 'Neue Anwendungsbeschaffung beantragen und eigene Anträge verfolgen'],
                ['slug' => 'procurement.view.all',         'module' => 'app_procurement', 'description' => 'Alle Beschaffungsdossiers und Prüfstände einsehen'],
                ['slug' => 'procurement.gate.decide',      'module' => 'app_procurement', 'description' => 'Zugewiesene Fachbereichs-Prüf-Gates (Architektur, ISB, DSB, Betriebsrat, Einkauf) bearbeiten und freigeben'],
                ['slug' => 'procurement.manage',           'module' => 'app_procurement', 'description' => 'Beschaffungsprozesse administrativ steuern, Gates neu zuweisen und Verfahren abschließen'],
                ['slug' => 'procurement.blueprint.manage', 'module' => 'app_procurement', 'description' => 'Prozess-Blueprints, Phasen, Prüf-Gates, Checklisten und Bedingungen im WebGUI-Designer konfigurieren'],
                ['slug' => 'procurement.gate.reopen',      'module' => 'app_procurement', 'description' => 'Bereits entschiedene Prüf-Gates begründet wiedereröffnen'],
                ['slug' => 'procurement.gate.adhoc',       'module' => 'app_procurement', 'description' => 'Ad-hoc Prüf-Gates zur Laufzeit in ein Beschaffungsverfahren einfügen'],
                ['slug' => 'procurement.clarification.request', 'module' => 'app_procurement', 'description' => 'Rückfragen und Nachbesserungs-Schleifen an Antragsteller stellen'],
                ['slug' => 'procurement.transition',       'module' => 'app_procurement', 'description' => '1-Klick Go-Live Transition (CMDB-CI, SAM-Vertrag, Lizenzpool & Rollout-Change) auslösen'],
                ['slug' => 'procurement.pdf.export',       'module' => 'app_procurement', 'description' => 'Vollständiges Beschaffungs- und Compliance-Dossier als PDF herunterladen'],
                ['slug' => 'procurement.email.send',       'module' => 'app_procurement', 'description' => 'E-Mails direkt aus Beschaffungsakten versenden, beantworten, weiterleiten und Hersteller-SLA-Pausen verwalten'],
                ['slug' => 'procurement.gate.assign',      'module' => 'app_procurement', 'description' => 'Prüf-Gates in Anwendungsbeschaffungsverfahren beliebigen Stellen, Rollen, Service-Centern oder Benutzern zuweisen oder umhängen'],
                ['slug' => 'procurement.reporting',        'module' => 'app_procurement', 'description' => 'Beschaffungs- & Prozess-Reporting einsehen, SLA-Kennzahlen analysieren und Exporte durchführen'],
                // Verzeichnisdienst (LDAP), Status-Page, Discovery, Webhooks, SSL, DB & Module
                ['slug' => 'ldap.manage',                  'module' => 'admin',           'description' => 'LDAP-Konfiguration und Gruppen-Mappings verwalten'],
                ['slug' => 'ldap.sync',                    'module' => 'admin',           'description' => 'LDAP-Synchronisation manuell starten'],
                ['slug' => 'ldap.view',                    'module' => 'admin',           'description' => 'LDAP-Konfiguration, Gruppen-Mappings und Sync-Historie einsehen'],
                ['slug' => 'service_status.manage',        'module' => 'admin',           'description' => 'Wartungsfenster, Status-Services und Broadcasts verwalten'],
                ['slug' => 'service_status.view',          'module' => 'service_status',  'description' => 'Status-Page, Wartungen und Störungen einsehen'],
                ['slug' => 'cmdb.api_ingest',              'module' => 'cmdb',            'description' => 'CMDB Ingest-API für Discovery-Scanner nutzen'],
                ['slug' => 'webhook.manage',               'module' => 'webhooks',        'description' => 'Webhook-Abonnements pflegen, Inbound-API-Tokens verwalten, Webhook-Queue überwachen'],
                ['slug' => 'webhook.view',                 'module' => 'webhooks',        'description' => 'Webhook-Konfigurationen, Logs und Queue-Status einsehen'],
                ['slug' => 'ssl.manage',                   'module' => 'admin',           'description' => 'SSL/TLS-Zertifikate und HTTPS-Erzwingung verwalten'],
                ['slug' => 'admin.database.manage',        'module' => 'admin',           'description' => 'Externe Unternehmens-Datenbanken anbinden, Verbindungstests durchführen & Live-Migration starten'],
                ['slug' => 'system.modules.manage',        'module' => 'admin',           'description' => 'Module und Funktionsbereiche im Vier-Augen-Prinzip verwalten'],
                ['slug' => 'irm.target_systems.import',    'module' => 'irm',             'description' => 'Zielsystem-Ist-Berechtigungen importieren und Vorlagen verwalten'],
                // Change Management (F-023 / F-071)
                ['slug' => 'change.view',                  'module' => 'change',          'description' => 'Zugriff auf Change-Übersicht, Change-Kalender und Change-Details'],
                ['slug' => 'change.create',                'module' => 'change',          'description' => 'Erstellen und Einreichen von Change Requests (RfC)'],
                ['slug' => 'change.edit',                  'module' => 'change',          'description' => 'Bearbeiten von Change Requests, Zuweisungen, Kommentaren, Anhängen, Teilaufgaben und E-Mails'],
                ['slug' => 'change.approve',               'module' => 'change',          'description' => 'Genehmigen und Ablehnen von Change Requests im CAB- und Workflow-Freigabeprozess'],
                ['slug' => 'change.implement',             'module' => 'change',          'description' => 'Durchführung, Phasenwechsel und Post-Implementation Review (PIR) von Changes'],
                ['slug' => 'change.manage',                'module' => 'change',          'description' => 'Verwaltung von Ausbringungstypen, Change-Vorlagen und Notfall-Eskalationen'],
                ['slug' => 'change.approve_emergency',     'module' => 'change',          'description' => 'Eil- und Nachtrags-Freigabe für Notfallpatches (Emergency Patches)'],
                // Problem Management (F-031) & Major Incidents (F-032)
                ['slug' => 'problem.view',                 'module' => 'problem',         'description' => 'Problem-Tickets und Ursachenanalysen einsehen'],
                ['slug' => 'problem.create',               'module' => 'problem',         'description' => 'Neue Problem-Tickets erstellen'],
                ['slug' => 'problem.edit',                 'module' => 'problem',         'description' => 'Problem-Tickets und RCA bearbeiten'],
                ['slug' => 'problem.broadcast',            'module' => 'problem',         'description' => 'Workaround an verknüpfte Incidents verteilen'],
                ['slug' => 'problem.link_incident',        'module' => 'problem',         'description' => 'Incidents mit Problems verknüpfen und lösen'],
                ['slug' => 'problem.close',                'module' => 'problem',         'description' => 'Problem-Tickets schließen'],
                ['slug' => 'problem.delete',               'module' => 'problem',         'description' => 'Problem-Tickets unwiderruflich löschen'],
                ['slug' => 'problem.manage',               'module' => 'problem',         'description' => 'Problem-Management vollumfänglich verwalten'],
                ['slug' => 'major_incident.view',          'module' => 'major_incidents', 'description' => 'Major Incidents und War-Rooms einsehen'],
                ['slug' => 'major_incident.declare',       'module' => 'major_incidents', 'description' => 'Incidents zu Major Incidents hochstufen'],
                ['slug' => 'major_incident.contribute',    'module' => 'major_incidents', 'description' => 'Im War-Room mitwirken und Timeline-Einträge verfassen'],
                ['slug' => 'major_incident.broadcast',     'module' => 'major_incidents', 'description' => 'Stakeholder-Broadcasts versenden'],
                ['slug' => 'major_incident.manage',        'module' => 'major_incidents', 'description' => 'Major Incident Management und Swarm-Teams koordinieren'],
                ['slug' => 'major_incident.close',         'module' => 'major_incidents', 'description' => 'Major Incidents beenden und PIR freigeben'],
                // Textbausteine, Makros & Stellvertretungen (F-033, F-039)
                ['slug' => 'canned_response.view',         'module' => 'canned_responses_macros', 'description' => 'Textbausteine (Canned Responses) einsehen'],
                ['slug' => 'canned_response.use',          'module' => 'canned_responses_macros', 'description' => 'Textbausteine im Ticket-Editor und E-Mail-Composer verwenden'],
                ['slug' => 'canned_response.manage',       'module' => 'canned_responses_macros', 'description' => 'Textbausteine erstellen, bearbeiten und löschen'],
                ['slug' => 'macro.view',                   'module' => 'canned_responses_macros', 'description' => '1-Klick-Aktions-Makros und deren Aktionsketten einsehen'],
                ['slug' => 'macro.use',                    'module' => 'canned_responses_macros', 'description' => '1-Klick-Aktions-Makros auf Tickets ausführen'],
                ['slug' => 'macro.manage',                 'module' => 'canned_responses_macros', 'description' => '1-Klick-Aktions-Makros erstellen, bearbeiten und löschen'],
                ['slug' => 'user.deputies.manage',         'module' => 'ticketing',       'description' => 'Eigene Stellvertreter für Freigaben und Genehmigungsworkflows verwalten'],
                // SACM, Kategorien & Externe CMDB-Connectoren (F-043, F-044, F-045)
                ['slug' => 'cmdb.baseline_manage',         'module' => 'cmdb',            'description' => 'Konfigurations-Baselines anlegen, einfrieren, freigeben und vergleichen'],
                ['slug' => 'cmdb.drift_view',              'module' => 'cmdb',            'description' => 'Erkannte Configuration Drifts und Abweichungen einsehen'],
                ['slug' => 'cmdb.drift_manage',            'module' => 'cmdb',            'description' => 'Erkannte Configuration Drifts auflösen, akzeptieren oder korrigieren'],
                ['slug' => 'cmdb.policy_manage',           'module' => 'cmdb',            'description' => 'Configuration Health & Policy-Regeln verwalten und manuell ausführen'],
                ['slug' => 'cmdb.topology_view',           'module' => 'cmdb',            'description' => 'Interaktive Topologie- und Blast-Radius-Karten einsehen'],
                ['slug' => 'category.view',                'module' => 'ticket',          'description' => 'Kategorien und Service-Center-Zuordnungen einsehen'],
                ['slug' => 'category.manage',              'module' => 'admin',           'description' => 'Kategorien zentral verwalten, Service-Center zuweisen und sortieren'],
                ['slug' => 'cmdb.external.manage',         'module' => 'cmdb',            'description' => 'Externe CMDB-Connectors verwalten und Credentials pflegen'],
                ['slug' => 'cmdb.external.sync',           'module' => 'cmdb',            'description' => 'Manuelle CMDB-Synchronisation auslösen und Status prüfen'],
                ['slug' => 'cmdb.external.resolve_conflicts', 'module' => 'cmdb',         'description' => 'CMDB-Attributkonflikte einsehen und auflösen'],
                // Schwachstellenmanagement (F-081 bis F-084)
                ['slug' => 'vulnerability.view',           'module' => 'vulnerability',   'description' => 'Schwachstellen-Katalog (Advisories) und Findings der eigenen Service-Center einsehen'],
                ['slug' => 'vulnerability.view_own_assets','module' => 'vulnerability',   'description' => 'Findings an selbst verantworteten CMDB-Assets (Owner / Stelle) einsehen'],
                ['slug' => 'vulnerability.view_all',       'module' => 'vulnerability',   'description' => 'Unternehmensweite Übersicht über alle Schwachstellen-Findings einsehen'],
                ['slug' => 'vulnerability.manage',         'module' => 'vulnerability',   'description' => 'Schwachstellen-Findings anlegen, zuweisen, kommentieren, importieren und beheben'],
                ['slug' => 'vulnerability.triage',         'module' => 'vulnerability',   'description' => 'Advisories bewerten (Betroffen / Nicht betroffen), Shadow-IT zuordnen und Risiko-Überschreibungen dokumentieren'],
                ['slug' => 'vulnerability.exception.request', 'module' => 'vulnerability','description' => 'Risikoakzeptanzen, kompensierende Maßnahmen und False-Positives beantragen'],
                ['slug' => 'vulnerability.exception.approve', 'module' => 'vulnerability','description' => 'Risikoakzeptanzen und Ausnahmen im Vier-Augen-Prinzip freigeben oder ablehnen'],
                ['slug' => 'vulnerability.settings.manage','module' => 'vulnerability',   'description' => 'Remediation-SLAs, öffentliche Feeds, Scanner-Connectoren und Automationsregeln konfigurieren'],
                ['slug' => 'vulnerability.report',         'module' => 'vulnerability',   'description' => 'Schwachstellen-KPIs einsehen sowie Compliance-PDF- und CSV-Berichte exportieren'],
                ['slug' => 'cmdb.sbom.manage',             'module' => 'cmdb',            'description' => 'Software- und SBOM-Komponenten (CycloneDX/SPDX) sowie Schutzbedarf an CMDB-Assets pflegen'],
                // Hierarchische Standorte & Räume (F-126)
                ['slug' => 'location.view',                'module' => 'location',        'description' => 'Standorte, Gebäude, Etagen und Räume einsehen'],
                ['slug' => 'location.manage',              'module' => 'location',        'description' => 'Standorte, Gebäude, Etagen und Räume anlegen, bearbeiten, deaktivieren und löschen'],
            ];

            if ($isEn) {
                $enPermDescriptions = self::englishPermissionDescriptions();
                foreach ($permissions as &$permItem) {
                    if (isset($enPermDescriptions[$permItem['slug']])) {
                        $permItem['description'] = $enPermDescriptions[$permItem['slug']];
                    }
                }
                unset($permItem);
            }

            $stmtCheckPerm = $pdo->prepare("SELECT `id` FROM `permissions` WHERE `slug` = :slug LIMIT 1");
            $stmtInsertPerm = $pdo->prepare("INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES (:slug, :module, :description)");
            $stmtUpdatePerm = $pdo->prepare("UPDATE `permissions` SET `module` = :module, `description` = :description WHERE `slug` = :slug");
            $newlyInsertedPerms = [];

            foreach ($permissions as $perm) {
                $stmtCheckPerm->execute([':slug' => $perm['slug']]);
                if ($stmtCheckPerm->fetchColumn()) {
                    $stmtUpdatePerm->execute($perm);
                } else {
                    $stmtInsertPerm->execute($perm);
                    $newlyInsertedPerms[] = $perm['slug'];
                }
                $stats['permissions']++;
            }

            // 4AP-Standardflags für neu angelegte kritische Rechte setzen sowie unveränderbare
            // Pflicht-4AP-Rechte (`audit.view_ip`, `approval.override`) stets absichern.
            $alwaysDualControl = array_values(array_unique(array_merge(
                array_intersect($newlyInsertedPerms, self::DUAL_CONTROL_DEFAULT_PERMISSIONS),
                ['audit.view_ip', 'approval.override', 'vulnerability.exception.approve']
            )));
            if ($alwaysDualControl !== []) {
                try {
                    $stmtSetDc = $pdo->prepare("UPDATE `permissions` SET `requires_dual_control` = 1 WHERE `slug` = :slug");
                    foreach ($alwaysDualControl as $dcSlug) {
                        $stmtSetDc->execute([':slug' => $dcSlug]);
                    }
                } catch (Throwable) {
                    // Tolerieren falls Minimal-/Mock-Schema requires_dual_control nicht abbildet
                }
            }
            $log($isEn
                ? "[OK] " . count($permissions) . " permissions synchronized."
                : "[OK] " . count($permissions) . " Berechtigungen synchronisiert.");

            $permMap = $pdo->query("SELECT `slug`, `id` FROM `permissions`")->fetchAll(PDO::FETCH_KEY_PAIR);

            // ------------------------------------------------------------------------
            // 3. Rollen <-> Berechtigungen verknüpfen (Matrix)
            // ------------------------------------------------------------------------
            $rolePermissionsMatrix = [
                'requester' => [
                    'ticket.create', 'ticket.view.own', 'kb.view', 'deflection.use',
                    'irm.catalog.request', 'user.self_mfa', 'user.notifications.manage',
                    'user.deputies.manage', 'user.quick_links.manage', 'search.global',
                    'change.create',
                    'procurement.create', 'procurement.pdf.export',
                ],
                'agent' => [
                    'ticket.create', 'ticket.view.own', 'ticket.view.all', 'ticket.work',
                    'ticket.assign', 'ticket.link_master', 'cmdb.view', 'cmdb.manage',
                    'cmdb.drift_view', 'cmdb.topology_view', 'category.view', 'location.view',
                    'kb.view', 'kb.manage', 'template.use', 'template.view',
                    'ticket.transfer_center', 'ticket.reclassify', 'ticket.collaborate', 'ticket.approval.request', 'ticket.email.send', 'deflection.use',
                    'service_status.view',
                    'irm.fulfillment.process', 'irm.catalog.request',
                    'contract.view', 'contract.create', 'contract.edit', 'license.view', 'asset.dispose',
                    'user.self_mfa', 'user.notifications.manage', 'user.deputies.manage',
                    'change.view', 'change.create', 'change.edit', 'change.implement',
                    'problem.view', 'problem.create', 'problem.edit', 'problem.broadcast', 'problem.link_incident',
                    'major_incident.view', 'major_incident.contribute',
                    'canned_response.view', 'canned_response.use', 'macro.view', 'macro.use',
                    'user.quick_links.manage', 'search.global',
                    'procurement.create', 'procurement.view.all', 'procurement.gate.decide', 'procurement.pdf.export',
                    'procurement.clarification.request', 'procurement.email.send',
                    'vulnerability.view', 'vulnerability.view_own_assets', 'vulnerability.manage', 'vulnerability.exception.request',
                ],
                'teamlead' => [
                    'ticket.create', 'ticket.view.own', 'ticket.view.all', 'ticket.work',
                    'ticket.assign', 'ticket.link_master', 'cmdb.view', 'cmdb.manage',
                    'cmdb.baseline_manage', 'cmdb.drift_view', 'cmdb.topology_view',
                    'cmdb.external.sync', 'cmdb.external.resolve_conflicts', 'category.view', 'location.view',
                    'kb.view', 'kb.manage', 'sla.override', 'report.view', 'report.export',
                    'user.view', 'template.manage', 'template.use', 'template.view',
                    'ticket.transfer_center', 'ticket.reclassify', 'ticket.collaborate', 'ticket.approval.request', 'mail_monitor.view', 'ticket.email.send',
                    'service_status.view', 'service_status.manage', 'webhook.view', 'csat.view',
                    'llm_config.view', 'deflection.view', 'deflection.use',
                    'irm.team.view_rights', 'irm.requests.approve_supervisor',
                    'irm.ci.manage_entitlements', 'irm.certification.review', 'irm.catalog.request',
                    'irm.target_systems.import',
                    'data.history.view', 'data.cmdb.export', 'data.irm.export',
                    'data.locations.export', 'data.contracts.export', 'data.knowledge.export',
                    'contract.view', 'contract.create', 'contract.edit', 'contract.manage', 'contract.policy_manage',
                    'license.view', 'license.assign', 'license.manage', 'asset.dispose',
                    'user.self_mfa', 'user.notifications.manage', 'user.deputies.manage',
                    'change.view', 'change.create', 'change.edit', 'change.approve',
                    'change.implement', 'change.manage', 'change.approve_emergency',
                    'problem.view', 'problem.create', 'problem.edit', 'problem.broadcast', 'problem.link_incident', 'problem.close',
                    'major_incident.view', 'major_incident.declare', 'major_incident.contribute',
                    'major_incident.broadcast', 'major_incident.manage', 'major_incident.close',
                    'canned_response.view', 'canned_response.use', 'canned_response.manage',
                    'macro.view', 'macro.use', 'macro.manage',
                    'user.quick_links.manage', 'search.global',
                    'procurement.create', 'procurement.view.all', 'procurement.gate.decide', 'procurement.manage',
                    'procurement.gate.assign', 'procurement.reporting', 'procurement.transition', 'procurement.pdf.export',
                    'procurement.gate.reopen', 'procurement.gate.adhoc', 'procurement.clarification.request', 'procurement.email.send',
                    'vulnerability.view', 'vulnerability.view_own_assets', 'vulnerability.manage',
                    'vulnerability.triage', 'vulnerability.exception.request', 'vulnerability.exception.approve',
                    'vulnerability.report', 'cmdb.sbom.manage',
                ],
                'approver' => [
                    'ticket.create', 'ticket.view.own', 'ticket.view.all', 'approval.decide',
                    'cmdb.view', 'cmdb.baseline_manage', 'cmdb.topology_view', 'category.view',
                    'kb.view', 'deflection.use',
                    'change.view', 'change.approve', 'change.approve_emergency',
                    'irm.requests.approve_supervisor', 'irm.certification.review', 'irm.catalog.request',
                    'user.self_mfa', 'user.notifications.manage', 'user.deputies.manage',
                    'user.quick_links.manage', 'search.global',
                    'procurement.create', 'procurement.view.all', 'procurement.gate.decide', 'procurement.pdf.export',
                    'procurement.clarification.request', 'procurement.email.send',
                    'vulnerability.view', 'vulnerability.exception.approve',
                ],
                'revisor' => [
                    'ticket.create', 'ticket.view.own', 'ticket.view.all',
                    'approval.decide',
                    'cmdb.view', 'cmdb.drift_view', 'cmdb.topology_view', 'category.view', 'location.view',
                    'kb.view', 'report.view',
                    'report.export', 'audit.view', 'user.view', 'template.view',
                    'service_center.view_all', 'ldap.view', 'mail_account.view', 'mail_monitor.view',
                    'service_status.view', 'webhook.view', 'csat.view',
                    'llm_config.view', 'deflection.view', 'deflection.use',
                    'irm.catalog.request', 'irm.requests.approve_supervisor',
                    'irm.audit.view', 'irm.reports.export', 'irm.certification.review',
                    'data.history.view',
                    'contract.view', 'license.view', 'auth_security.view', 'scim.view',
                    'user.self_mfa', 'user.notifications.manage', 'user.deputies.manage',
                    'change.view', 'problem.view', 'major_incident.view',
                    'canned_response.view', 'macro.view',
                    'user.quick_links.manage', 'search.global',
                    'procurement.view.all', 'procurement.gate.decide', 'procurement.pdf.export',
                    'procurement.clarification.request',
                    'vulnerability.view', 'vulnerability.view_all', 'vulnerability.report',
                ],
                'asset_manager' => [
                    'cmdb.view', 'cmdb.manage', 'cmdb.api_ingest', 'cmdb.sbom.manage',
                    'location.view', 'location.manage',
                    'cmdb.topology_view', 'cmdb.baseline_manage', 'cmdb.drift_view', 'cmdb.drift_manage',
                    'cmdb.external.sync', 'cmdb.external.resolve_conflicts',
                    'contract.view', 'contract.create', 'contract.edit', 'contract.manage', 'contract.policy_manage',
                    'license.view', 'license.assign', 'license.manage', 'asset.dispose',
                    'data.cmdb.import', 'data.cmdb.export', 'data.history.view',
                    'data.locations.import', 'data.locations.export',
                    'data.contracts.import', 'data.contracts.export',
                    'procurement.transition',
                    'vulnerability.view', 'vulnerability.view_own_assets',
                    'deflection.use', 'search.global', 'kb.view',
                    'ticket.create', 'ticket.view.own',
                    'user.self_mfa', 'user.notifications.manage', 'user.deputies.manage', 'user.quick_links.manage',
                ],
                'admin' => array_values(array_diff(
                    array_keys($permMap),
                    self::OPT_IN_ONLY_PERMISSIONS,
                    \App\Core\DemoMode::isEnabled() ? \App\Core\DemoMode::forbiddenPermissions() : []
                )),
            ];

            $stmtCheckRp = $pdo->prepare("SELECT 1 FROM `role_permissions` WHERE `role_id` = :role_id AND `permission_id` = :permission_id LIMIT 1");
            $stmtInsertRp = $pdo->prepare("INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES (:role_id, :permission_id)");

            $linkCount = 0;
            foreach ($rolePermissionsMatrix as $roleSlug => $permSlugs) {
                if (!isset($roleMap[$roleSlug])) {
                    continue;
                }
                $rId = (int) $roleMap[$roleSlug];
                foreach ($permSlugs as $pSlug) {
                    if (isset($permMap[$pSlug])) {
                        $pId = (int) $permMap[$pSlug];
                        $stmtCheckRp->execute([':role_id' => $rId, ':permission_id' => $pId]);
                        if (!$stmtCheckRp->fetchColumn()) {
                            $stmtInsertRp->execute([':role_id' => $rId, ':permission_id' => $pId]);
                        }
                        $linkCount++;
                    }
                }
            }
            $stats['role_permissions'] = $linkCount;
            $log($isEn
                ? "[OK] Role-permission matrix linked ({$linkCount} assignments)."
                : "[OK] Rollen-Berechtigungs-Matrix verknüpft ({$linkCount} Zuordnungen).");

            // ------------------------------------------------------------------------
            // 4. Benutzer anlegen
            // Core: Zwei Administratoren ('admin' & 'admin2' für das 4-Augen-Prinzip)
            // Testdaten: Zusätzlich 'revisor', 'teamlead', 'agent', 'approver', 'requester'
            // ------------------------------------------------------------------------
            $isDemoMode = \App\Core\DemoMode::isEnabled();
            $envAdminPassword = getenv('ADMIN_INITIAL_PASSWORD');
            $generatedAdminPassword = null;
            if (!empty($adminPassword)) {
                $defaultPassword = $adminPassword;
            } elseif (!$isDemoMode && $envAdminPassword !== false && $envAdminPassword !== '') {
                $defaultPassword = $envAdminPassword;
            } else {
                $generatedAdminPassword = bin2hex(\random_bytes(12));
                $defaultPassword = $generatedAdminPassword;
            }
            $mustChangeAdminPassword = !$isDemoMode && ($generatedAdminPassword !== null);

            $envAdmin2Password = getenv('ADMIN2_INITIAL_PASSWORD');
            $generatedAdmin2Password = null;
            if (!$isDemoMode && $envAdmin2Password !== false && $envAdmin2Password !== '') {
                $defaultPassword2 = $envAdmin2Password;
            } elseif (!empty($adminPassword)) {
                $defaultPassword2 = $adminPassword;
            } elseif (!$isDemoMode && $envAdminPassword !== false && $envAdminPassword !== '') {
                $defaultPassword2 = $envAdminPassword;
            } else {
                $generatedAdmin2Password = bin2hex(\random_bytes(12));
                $defaultPassword2 = $generatedAdmin2Password;
            }
            $mustChangeAdmin2Password = !$isDemoMode && ($generatedAdmin2Password !== null);

            $seedAppEnv = strtolower(trim((string) (\App\Core\Env::get('APP_ENV', getenv('APP_ENV') ?: 'production'))));
            $isSeedDevOrTest = in_array($seedAppEnv, ['local', 'dev', 'development', 'testing'], true);
            $generatedTestPassword = null;
            if ($testUserPassword !== null && $testUserPassword !== '') {
                $effectiveTestPassword = $testUserPassword;
            } elseif ($isDemoMode) {
                $generatedTestPassword = 'Demo!' . bin2hex(\random_bytes(16));
                $effectiveTestPassword = $generatedTestPassword;
            } elseif ($isSeedDevOrTest) {
                $effectiveTestPassword = 'Password123!';
            } else {
                // Fail-Closed (SEC-10): Außerhalb lokaler Dev-/Test-Umgebungen niemals statische Test-Passwörter seeden
                $generatedTestPassword = 'Init!' . bin2hex(\random_bytes(16));
                $effectiveTestPassword = $generatedTestPassword;
            }
            $mustChangeTestPasswords = !$isDemoMode && ($generatedTestPassword !== null);

            $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
            $adminPasswordHash = password_hash($defaultPassword, $algo);
            $admin2PasswordHash = ($defaultPassword2 === $defaultPassword)
                ? $adminPasswordHash
                : password_hash($defaultPassword2, $algo);
            $testPasswordHash = password_hash($effectiveTestPassword, $algo);

            $adminUser = [
                'role_slug'     => 'admin',
                'username'      => 'admin',
                'email'         => getenv('ADMIN_EMAIL') ?: 'admin@serviceanker.local',
                'first_name'    => 'System',
                'last_name'     => 'Administrator',
                'department'    => $isEn ? 'IT Governance & Platform' : 'IT-Governance & Platform',
                'password_hash' => $adminPasswordHash,
            ];

            $admin2User = [
                'role_slug'     => 'admin',
                'username'      => 'admin2',
                'email'         => getenv('ADMIN2_EMAIL') ?: 'admin2@serviceanker.local',
                'first_name'    => $isEn ? 'Secondary' : 'Zweiter',
                'last_name'     => 'Administrator',
                'department'    => $isEn ? 'IT Governance & Platform' : 'IT-Governance & Platform',
                'password_hash' => $admin2PasswordHash,
            ];

            $usersToSeed = [$adminUser, $admin2User];

            if ($withTestData) {
                $testUsers = [
                    [
                        'role_slug'     => 'revisor',
                        'username'      => 'revisor',
                        'email'         => 'revisor@serviceanker.local',
                        'first_name'    => 'Clara',
                        'last_name'     => $isEn ? 'Auditor' : 'Revision',
                        'department'    => 'Internal Audit & Compliance',
                        'password_hash' => $testPasswordHash,
                    ],
                    [
                        'role_slug'     => 'teamlead',
                        'username'      => 'teamlead',
                        'email'         => 'teamlead@serviceanker.local',
                        'first_name'    => 'Thomas',
                        'last_name'     => $isEn ? 'Lead' : 'Leitner',
                        'department'    => $isEn ? 'IT Service Desk Management' : 'IT Service Desk Leitung',
                        'password_hash' => $testPasswordHash,
                    ],
                    [
                        'role_slug'     => 'agent',
                        'username'      => 'agent',
                        'email'         => 'agent@serviceanker.local',
                        'first_name'    => 'Alex',
                        'last_name'     => 'Support',
                        'department'    => $isEn ? 'IT Service Desk (Tier 1/2)' : 'IT Service Desk (1st/2nd Level)',
                        'password_hash' => $testPasswordHash,
                    ],
                    [
                        'role_slug'     => 'approver',
                        'username'      => 'approver',
                        'email'         => 'approver@serviceanker.local',
                        'first_name'    => $isEn ? 'Dr. Marcus' : 'Dr. Markus',
                        'last_name'     => $isEn ? 'Approver' : 'Freigabe',
                        'department'    => 'Change Advisory Board (CAB)',
                        'password_hash' => $testPasswordHash,
                    ],
                    [
                        'role_slug'     => 'requester',
                        'username'      => 'requester',
                        'email'         => 'requester@serviceanker.local',
                        'first_name'    => 'Sabine',
                        'last_name'     => $isEn ? 'Miller' : 'Musterfrau',
                        'department'    => $isEn ? 'Finance & Accounting' : 'Finanzbuchhaltung',
                        'password_hash' => $testPasswordHash,
                    ],
                ];
                $usersToSeed = array_merge($usersToSeed, $testUsers);
            }

            $stmtCheckUser = $pdo->prepare("SELECT `id` FROM `users` WHERE `username` = :username OR `email` = :email LIMIT 1");
            $stmtInsertUser = $pdo->prepare("
                INSERT INTO `users` (`role_id`, `username`, `email`, `password_hash`, `first_name`, `last_name`, `department`, `is_active`)
                VALUES (:role_id, :username, :email, :password_hash, :first_name, :last_name, :department, 1)
            ");
            $stmtAudit = $pdo->prepare("
                INSERT INTO `audit_logs` (`actor_user_id`, `entity_type`, `entity_id`, `action`, `old_values`, `new_values`, `ip_address`, `user_agent`)
                VALUES (NULL, 'user', :entity_id, 'seeded', NULL, :new_values, '127.0.0.1', 'CLI/Seeder')
            ");

            foreach ($usersToSeed as $u) {
                $stmtCheckUser->execute([':username' => $u['username'], ':email' => $u['email']]);
                $existingId = $stmtCheckUser->fetchColumn();

                if ($existingId) {
                    $log($isEn
                        ? "  [-] User '{$u['username']}' ({$u['email']}) already exists (ID: {$existingId})."
                        : "  [-] Benutzer '{$u['username']}' ({$u['email']}) existiert bereits (ID: {$existingId}).");
                    continue;
                }

                $roleId = $roleMap[$u['role_slug']];
                $stmtInsertUser->execute([
                    ':role_id'       => $roleId,
                    ':username'      => $u['username'],
                    ':email'         => $u['email'],
                    ':password_hash' => $u['password_hash'],
                    ':first_name'    => $u['first_name'],
                    ':last_name'     => $u['last_name'],
                    ':department'    => $u['department'],
                ]);

                $newUserId = (int) $pdo->lastInsertId();
                $stats['users_created']++;

                $stmtAudit->execute([
                    ':entity_id'  => $newUserId,
                    ':new_values' => json_encode([
                        'username'   => $u['username'],
                        'email'      => $u['email'],
                        'role'       => $u['role_slug'],
                        'department' => $u['department'],
                    ], JSON_THROW_ON_ERROR),
                ]);

                $isSeededAdmin = in_array($u['username'], ['admin', 'admin2'], true);
                $mustChangeThisUser = ($u['username'] === 'admin' && $mustChangeAdminPassword)
                    || ($u['username'] === 'admin2' && $mustChangeAdmin2Password)
                    || (!$isSeededAdmin && $mustChangeTestPasswords);
                if ($mustChangeThisUser) {
                    try {
                        $pdo->prepare("UPDATE `users` SET `must_change_password` = 1 WHERE `id` = :id")
                            ->execute([':id' => $newUserId]);
                    } catch (\Throwable) {
                        // Tolerieren falls Minimal-/Mock-Schema must_change_password nicht abbildet
                    }
                }
                $label = $isSeededAdmin
                    ? ($isEn ? '[+] System Administrator' : '[+] System-Administrator')
                    : ($isEn ? '  [+] User' : '  [+] Benutzer');
                $log($isEn
                    ? "{$label} '{$u['username']}' ({$u['role_slug']}) created (ID: {$newUserId})."
                    : "{$label} '{$u['username']}' ({$u['role_slug']}) angelegt (ID: {$newUserId}).");
                if ($u['username'] === 'admin' && $generatedAdminPassword !== null) {
                    $log($isEn
                        ? "[!] One-time initial password for 'admin': {$generatedAdminPassword} (password change enforced on first login)"
                        : "[!] Einmal-Initialpasswort für 'admin': {$generatedAdminPassword} (Passwortwechsel beim ersten Login erzwungen)");
                }
                if ($u['username'] === 'admin2' && $generatedAdmin2Password !== null) {
                    $log($isEn
                        ? "[!] One-time initial password for 'admin2': {$generatedAdmin2Password} (password change enforced on first login)"
                        : "[!] Einmal-Initialpasswort für 'admin2': {$generatedAdmin2Password} (Passwortwechsel beim ersten Login erzwungen)");
                }
            }

            // ------------------------------------------------------------------------
            // 5. Service-Center (IT, Orga, HR)
            // ------------------------------------------------------------------------
            $hasServiceCentersTable = self::tableExists($pdo, 'service_centers');
            if ($hasServiceCentersTable) {
                $serviceCenters = [
                    [
                        'id'              => 1,
                        'slug'            => 'it',
                        'code_prefix'     => 'IT',
                        'name'            => $isEn ? 'IT Service' : 'IT-Service',
                        'description'     => $isEn
                            ? 'IT support, infrastructure, and platform operations'
                            : 'IT Support, Infrastruktur und Plattformbetrieb',
                        'contact_email'   => 'it-service@serviceanker.local',
                        'is_confidential' => 0,
                        'is_active'       => 1,
                    ],
                    [
                        'id'              => 2,
                        'slug'            => 'orga',
                        'code_prefix'     => 'ORGA',
                        'name'            => $isEn ? 'Organization' : 'Organisation',
                        'description'     => $isEn
                            ? 'Internal organization, facilities, and procurement'
                            : 'Interne Organisation, Liegenschaften und Beschaffung',
                        'contact_email'   => 'orga@serviceanker.local',
                        'is_confidential' => 0,
                        'is_active'       => 1,
                    ],
                    [
                        'id'              => 3,
                        'slug'            => 'hr',
                        'code_prefix'     => 'HR',
                        'name'            => $isEn ? 'Human Resources (HR)' : 'Personal (HR)',
                        'description'     => $isEn
                            ? 'Human resources, employment contracts, and confidential employee requests'
                            : 'Personalwesen, Arbeitsverträge und vertrauliche Mitarbeiteranfragen',
                        'contact_email'   => 'hr@serviceanker.local',
                        'is_confidential' => 1,
                        'is_active'       => 1,
                    ],
                ];

                $stmtCheckSc = $pdo->prepare("SELECT `id` FROM `service_centers` WHERE `slug` = :slug LIMIT 1");
                $stmtInsertSc = $pdo->prepare("
                    INSERT INTO `service_centers` (`id`, `slug`, `code_prefix`, `name`, `description`, `contact_email`, `is_confidential`, `is_active`)
                    VALUES (:id, :slug, :code_prefix, :name, :description, :contact_email, :is_confidential, :is_active)
                ");
                $stmtUpdateSc = $pdo->prepare("
                    UPDATE `service_centers`
                    SET `code_prefix` = :code_prefix, `name` = :name, `description` = :description,
                        `contact_email` = :contact_email, `is_confidential` = :is_confidential, `is_active` = :is_active
                    WHERE `slug` = :slug
                ");

                foreach ($serviceCenters as $sc) {
                    $stmtCheckSc->execute([':slug' => $sc['slug']]);
                    if ($stmtCheckSc->fetchColumn()) {
                        $stmtUpdateSc->execute([
                            ':slug'            => $sc['slug'],
                            ':code_prefix'     => $sc['code_prefix'],
                            ':name'            => $sc['name'],
                            ':description'     => $sc['description'],
                            ':contact_email'   => $sc['contact_email'],
                            ':is_confidential' => $sc['is_confidential'],
                            ':is_active'       => $sc['is_active'],
                        ]);
                    } else {
                        $stmtInsertSc->execute($sc);
                    }
                    $stats['service_centers']++;
                }

                // PostgreSQL-Sequenz nach expliziten ID-Inserts (1, 2, 3) nachführen,
                // damit nachfolgende INSERTs keine Unique-Violation erzeugen.
                if (self::detectDriver($pdo) === 'pgsql') {
                    try {
                        $pdo->exec(
                            "SELECT setval(pg_get_serial_sequence('service_centers', 'id'), COALESCE((SELECT MAX(id) FROM service_centers), 1), true)"
                        );
                    } catch (Throwable) {
                        // Nicht-blockierend falls keine Sequenz existiert
                    }
                }

                $log($isEn
                    ? "[OK] " . count($serviceCenters) . " standard service centers synchronized."
                    : "[OK] " . count($serviceCenters) . " Standard-Service-Center synchronisiert.");

                // Service-Center-Benutzerzuweisung
                $hasScUsersTable = self::tableExists($pdo, 'service_center_users');
                if ($hasScUsersTable) {
                    $stmtAssignSc = $pdo->prepare("
                        SELECT 1 FROM `service_center_users` WHERE `service_center_id` = :sc_id AND `user_id` = :user_id LIMIT 1
                    ");
                    $stmtInsertScUser = $pdo->prepare("
                        INSERT INTO `service_center_users` (`service_center_id`, `user_id`, `is_primary`) VALUES (:sc_id, :user_id, 1)
                    ");

                    // Im Core-Modus nur Admin dem IT-Service-Center zuweisen
                    // Im Testdaten-Modus auch Agenten und Teamleads
                    $targetRoles = $withTestData ? ['admin', 'agent', 'teamlead'] : ['admin'];
                    $roleInPlaceholders = implode(',', array_fill(0, count($targetRoles), '?'));
                    $stmtUsersForSc = $pdo->prepare("
                        SELECT u.`id` FROM `users` u
                        JOIN `roles` r ON r.`id` = u.`role_id`
                        WHERE r.`slug` IN ({$roleInPlaceholders})
                    ");
                    $stmtUsersForSc->execute($targetRoles);
                    $scUserIds = $stmtUsersForSc->fetchAll(PDO::FETCH_COLUMN);

                    foreach ($scUserIds as $uId) {
                        $stmtAssignSc->execute([':sc_id' => 1, ':user_id' => (int) $uId]);
                        if (!$stmtAssignSc->fetchColumn()) {
                            $stmtInsertScUser->execute([':sc_id' => 1, ':user_id' => (int) $uId]);
                        }
                    }

                    // F-095: Teamlead im IT-Service-Center (1) als 'lead' setzen und im Testdaten-Modus
                    // zusätzlich als regulären Bearbeiter ('agent') im Organisations-Center (2) demonstrieren
                    if (self::columnExists($pdo, 'service_center_users', 'member_role')) {
                        try {
                            $stmtTeamleads = $pdo->prepare("
                                SELECT u.`id` FROM `users` u
                                JOIN `roles` r ON r.`id` = u.`role_id`
                                WHERE r.`slug` = 'teamlead' OR r.`base_role` = 'teamlead'
                            ");
                            $stmtTeamleads->execute();
                            $teamleadIds = array_map('intval', $stmtTeamleads->fetchAll(PDO::FETCH_COLUMN));

                            if ($teamleadIds !== []) {
                                $stmtPromoteLead = $pdo->prepare("
                                    UPDATE `service_center_users`
                                    SET `member_role` = 'lead'
                                    WHERE `service_center_id` = :sc_id AND `user_id` = :user_id
                                ");
                                $stmtInsertOrgaAgent = $pdo->prepare("
                                    INSERT INTO `service_center_users` (`service_center_id`, `user_id`, `is_primary`, `member_role`)
                                    VALUES (:sc_id, :user_id, 0, 'agent')
                                ");

                                foreach ($teamleadIds as $tlId) {
                                    $stmtPromoteLead->execute([':sc_id' => 1, ':user_id' => $tlId]);
                                    if ($withTestData) {
                                        $stmtAssignSc->execute([':sc_id' => 2, ':user_id' => $tlId]);
                                        if (!$stmtAssignSc->fetchColumn()) {
                                            $stmtInsertOrgaAgent->execute([':sc_id' => 2, ':user_id' => $tlId]);
                                        }
                                    }
                                }
                            }
                        } catch (Throwable) {
                            // Unkritisch bei isolierten Mock-PDO-Umgebungen
                        }
                    }
                }
            }

            // ------------------------------------------------------------------------
            // 5b. Lokalisierung von Migrations-Stammdaten (Kategorien, Gruppen, Change-Typen/Vorlagen, SACM-Regeln)
            // ------------------------------------------------------------------------
            if ($isEn) {
                self::localizeCoreMigrationDefaultsToEnglish($pdo, $log);
            }

            // ------------------------------------------------------------------------
            // 5b. Standard-Störungs-Einstiegsbereiche (F-127, idempotent)
            // ------------------------------------------------------------------------
            if (self::tableExists($pdo, 'incident_intake_areas')) {
                $defaultIntakeAreas = $isEn ? [
                    ['hardware', 'Hardware & Workplace', 'PC, laptop, monitor, printer, phone, or accessories', 'monitor', '["workstation","network"]', 10],
                    ['software', 'Software & Applications', 'Apps, email, business software, access, or cloud services', 'layers', '["software","cloud_service"]', 20],
                    ['other', 'Other', 'General incidents or when no area clearly matches', 'help-circle', null, 90],
                ] : [
                    ['hardware', 'Hardware & Arbeitsplatz', 'PC, Notebook, Monitor, Drucker, Telefon oder Zubehör', 'monitor', '["workstation","network"]', 10],
                    ['software', 'Software & Anwendungen', 'Programme, E-Mail, Fachanwendungen, Zugriffe oder Cloud-Dienste', 'layers', '["software","cloud_service"]', 20],
                    ['other', 'Sonstiges', 'Allgemeine Störungen oder wenn kein Bereich eindeutig passt', 'help-circle', null, 90],
                ];
                $stmtCheckArea = $pdo->prepare("SELECT `id` FROM `incident_intake_areas` WHERE `slug` = :slug LIMIT 1");
                $stmtInsertArea = $pdo->prepare("
                    INSERT INTO `incident_intake_areas` (`slug`, `name`, `description`, `icon`, `ci_types_json`, `sort_order`, `is_active`)
                    VALUES (:slug, :name, :description, :icon, :ci_types_json, :sort_order, 1)
                ");
                foreach ($defaultIntakeAreas as [$aSlug, $aName, $aDesc, $aIcon, $aCiTypes, $aSort]) {
                    $stmtCheckArea->execute([':slug' => $aSlug]);
                    if (!$stmtCheckArea->fetchColumn()) {
                        $stmtInsertArea->execute([
                            ':slug'          => $aSlug,
                            ':name'          => $aName,
                            ':description'   => $aDesc,
                            ':icon'          => $aIcon,
                            ':ci_types_json' => $aCiTypes,
                            ':sort_order'    => $aSort,
                        ]);
                    }
                }
            }

            // ------------------------------------------------------------------------
            // 6. Service-Katalog- & Incident-Vorlagen (System-Definitionen)
            // ------------------------------------------------------------------------
            $hasCatalogTable = self::tableExists($pdo, 'service_catalog_items');
            if ($hasCatalogTable) {
                $catalogItems = self::buildCatalogItems($isEn);

                $stmtCheckCat = $pdo->prepare("SELECT `id` FROM `service_catalog_items` WHERE `slug` = :slug LIMIT 1");
                $stmtInsertCat = $pdo->prepare("
                    INSERT INTO `service_catalog_items` (
                        `slug`, `template_type`, `name`, `category`, `description`, `default_title_prefix`, `default_description_template`,
                        `form_schema`, `default_impact`, `default_urgency`, `default_priority`, `requires_approval`, `is_public`, `sort_order`, `is_active`
                    ) VALUES (
                        :slug, :template_type, :name, :category, :description, :default_title_prefix, :default_description_template,
                        :form_schema, :default_impact, :default_urgency, :default_priority, :requires_approval, :is_public, :sort_order, 1
                    )
                ");
                $stmtUpdateCat = $pdo->prepare("
                    UPDATE `service_catalog_items`
                    SET `template_type` = :template_type, `name` = :name, `category` = :category, `description` = :description,
                        `default_title_prefix` = :default_title_prefix, `default_description_template` = :default_description_template,
                        `form_schema` = :form_schema, `default_impact` = :default_impact, `default_urgency` = :default_urgency,
                        `default_priority` = :default_priority, `requires_approval` = :requires_approval, `is_public` = :is_public,
                        `sort_order` = :sort_order
                    WHERE `slug` = :slug
                ");

                foreach ($catalogItems as $item) {
                    $stmtCheckCat->execute([':slug' => $item['slug']]);
                    if ($stmtCheckCat->fetchColumn()) {
                        $stmtUpdateCat->execute([
                            ':slug'                         => $item['slug'],
                            ':template_type'                => $item['template_type'],
                            ':name'                         => $item['name'],
                            ':category'                     => $item['category'],
                            ':description'                  => $item['description'],
                            ':default_title_prefix'         => $item['default_title_prefix'],
                            ':default_description_template' => $item['default_description_template'],
                            ':form_schema'                  => $item['form_schema'],
                            ':default_impact'               => $item['default_impact'],
                            ':default_urgency'              => $item['default_urgency'],
                            ':default_priority'             => $item['default_priority'],
                            ':requires_approval'            => $item['requires_approval'],
                            ':is_public'                    => $item['is_public'],
                            ':sort_order'                   => $item['sort_order'],
                        ]);
                    } else {
                        $stmtInsertCat->execute($item);
                    }
                    $stats['catalog_items']++;
                }
                // Bestehendes IRM-Katalog-Item aus Migration 025 bei EN-Seeding ebenfalls lokalisieren (reines UPDATE, kein INSERT)
                if ($isEn) {
                    $stmtCheckCat->execute([':slug' => 'irm-access-request']);
                    if ($stmtCheckCat->fetchColumn()) {
                        $stmtUpdateCat->execute([
                            ':slug'                         => 'irm-access-request',
                            ':template_type'                => 'service_request',
                            ':name'                         => 'Request Access Entitlement',
                            ':category'                     => 'Access & Identity',
                            ':description'                  => 'Standardized request for application accounts, roles, or group entitlements with automated target-state verification.',
                            ':default_title_prefix'         => 'Access Request: ',
                            ':default_description_template' => null,
                            ':form_schema'                  => json_encode([
                                ['name' => 'ci_id', 'label' => 'Application / System (CI)', 'type' => 'cmdb_ci', 'required' => true],
                                ['name' => 'entitlement_id', 'label' => 'Requested Entitlement', 'type' => 'number', 'required' => true],
                                ['name' => 'target_user_id', 'label' => 'Entitlement Recipient', 'type' => 'number', 'required' => true],
                                ['name' => 'validity_type', 'label' => 'Validity Period', 'type' => 'select', 'required' => true, 'options' => ['permanent', 'temporary']],
                                ['name' => 'valid_until', 'label' => 'Temporary Until (Date)', 'type' => 'date', 'required' => false],
                                ['name' => 'justification', 'label' => 'Business Justification', 'type' => 'textarea', 'required' => true],
                            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                            ':default_impact'               => 'low',
                            ':default_urgency'              => 'medium',
                            ':default_priority'             => 'p3_medium',
                            ':requires_approval'            => 1,
                            ':is_public'                    => 1,
                            ':sort_order'                   => 20,
                        ]);
                    }
                }

                $log($isEn
                    ? "[OK] " . count($catalogItems) . " service catalog & incident templates synchronized."
                    : "[OK] " . count($catalogItems) . " Service-Katalog- & Incident-Vorlagen synchronisiert.");

                // --------------------------------------------------------------------
                // TESTDATEN: Beispiel-Tickets (nur wenn $withTestData === true)
                // --------------------------------------------------------------------
                if ($withTestData) {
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
                            ':title'             => $isEn
                                ? 'ERP database connection drops in Finance & Accounting'
                                : 'DATEV-/ERP-Datenbankverbindung bricht in der Finanzbuchhaltung ab',
                            ':description'       => $isEn
                                ? 'Since 08:30 AM, posting monthly closings fails with SQLSTATE[08S01] Connection Reset. The entire Finance & Accounting department cannot run posting batches.'
                                : 'Beim Buchen der Monatsabschlüsse erscheint seit 08:30 Uhr der Fehler SQLSTATE[08S01] Connection Reset. Die gesamte Abteilung Finanzbuchhaltung kann keine Buchungsläufe durchführen.',
                            ':category'          => $isEn ? 'ERP & Business Applications' : 'ERP & Fachanwendungen',
                            ':status'            => 'in_progress',
                            ':impact'            => 'high',
                            ':urgency'           => 'high',
                            ':priority'          => 'p2_high',
                            ':custom_fields'     => null,
                        ]);
                        $incId = (int) $pdo->lastInsertId();
                        $stats['tickets_created']++;

                        // 2. Beispiel-Service-Request
                        $stmtInsertTicket->execute([
                            ':ticket_number'     => 'SRQ-2026-00002',
                            ':type'              => 'service_request',
                            ':catalog_item_id'   => isset($catalogMap['vpn-access']) ? (int) $catalogMap['vpn-access'] : null,
                            ':requester_id'      => $requesterId,
                            ':assigned_agent_id' => $agentId,
                            ':title'             => $isEn
                                ? 'VPN remote access for remote work & year-end audit'
                                : 'VPN-Fernzugriff für Homeoffice & Jahresabschlussprüfung',
                            ':description'       => $isEn
                                ? 'Remote VPN access to the accounting subnet is required for the upcoming year-end financial audit while working remotely.'
                                : 'Für die anstehende Jahresabschlussprüfung aus dem Homeoffice wird ein VPN-Zugang auf das Buchhaltungs-Subnetz benötigt.',
                            ':category'          => $isEn ? 'Network & Security' : 'Netzwerk & Sicherheit',
                            ':status'            => 'pending_customer',
                            ':impact'            => 'medium',
                            ':urgency'           => 'medium',
                            ':priority'          => 'p3_medium',
                            ':custom_fields'     => json_encode([
                                'cost_center'     => $isEn ? 'CC-4100 (Finance & Accounting)' : 'KST-4100 (Finanzbuchhaltung)',
                                'valid_from'      => '2026-10-20',
                                'valid_until'     => '2026-12-31',
                                'target_zone'     => $isEn
                                    ? 'Standard Office LAN (Email, ERP, Intranet)'
                                    : 'Standard Office LAN (E-Mail, ERP, Intranet)',
                                'supervisor_name' => $isEn ? 'Dr. Marcus Approver' : 'Dr. Markus Freigabe',
                            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        ]);
                        $srqId = (int) $pdo->lastInsertId();
                        $stats['tickets_created']++;

                        if (self::tableExists($pdo, 'ticket_comments')) {
                            $stmtComment = $pdo->prepare("
                                INSERT INTO `ticket_comments` (`ticket_id`, `author_id`, `body`, `is_internal`)
                                VALUES (:ticket_id, :author_id, :body, :is_internal)
                            ");
                            $stmtComment->execute([
                                ':ticket_id'   => $incId,
                                ':author_id'   => $agentId,
                                ':body'        => $isEn
                                    ? 'We have taken ownership of the incident and are currently inspecting the connection pool on the database cluster.'
                                    : 'Wir haben die Störung übernommen und prüfen aktuell den Connection-Pool auf dem Datenbank-Cluster.',
                                ':is_internal' => 0,
                            ]);
                            $stmtComment->execute([
                                ':ticket_id'   => $incId,
                                ':author_id'   => $agentId,
                                ':body'        => $isEn
                                    ? 'INTERNAL TECHNICAL NOTE: A stuck backup lock is active on node db-prod-02. Restart of the ProxySQL service prepared.'
                                    : 'INTERNE TECHNISCHE NOTIZ: Auf Node db-prod-02 läuft ein hängender Backup-Lock. Neustart des ProxySQL-Dienstes vorbereitet.',
                                ':is_internal' => 1,
                            ]);
                            $stmtComment->execute([
                                ':ticket_id'   => $srqId,
                                ':author_id'   => $agentId,
                                ':body'        => $isEn
                                    ? 'Please provide the serial number of your corporate laptop so we can issue the VPN certificate (status set to Waiting on Customer).'
                                    : 'Bitte teile uns noch die Seriennummer deines Dienst-Notebooks mit, damit wir das VPN-Zertifikat ausstellen können (Status auf Warten auf Kunde gesetzt).',
                                ':is_internal' => 0,
                            ]);
                        }

                        $log($isEn
                            ? "[OK] 2 sample tickets (INC-2026-00001 & SRQ-2026-00002) with comments created."
                            : "[OK] 2 Beispiel-Tickets (INC-2026-00001 & SRQ-2026-00002) inkl. Kommentaren angelegt.");
                    }
                }
            }

            // ------------------------------------------------------------------------
            // 7. SLA-Profile, Feiertage & Routing-Regeln (System-Defaults)
            // ------------------------------------------------------------------------
            $hasSlaProfilesTable = self::tableExists($pdo, 'sla_profiles');
            if ($hasSlaProfilesTable) {
                $slaProfiles = [
                    [
                        'slug'                      => 'sla-p1-24x7',
                        'name'                      => $isEn
                            ? 'Platinum 24/7 Major Incident (P1 Critical)'
                            : 'Platin 24/7 Major Incident (P1 Kritisch)',
                        'priority'                  => 'p1_critical',
                        'response_time_minutes'     => 15,
                        'resolution_time_minutes'   => 240,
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
                        'name'                      => $isEn
                            ? 'Gold Business SLA (P2 High)'
                            : 'Gold Business SLA (P2 Hoch)',
                        'priority'                  => 'p2_high',
                        'response_time_minutes'     => 30,
                        'resolution_time_minutes'   => 480,
                        'warning_threshold_percent' => 75,
                        'timezone'                  => 'Europe/Berlin',
                        'calendar_code'             => 'DE-BUND',
                        'is_24x7'                   => 0,
                        'business_days'             => json_encode([1, 2, 3, 4, 5], JSON_THROW_ON_ERROR),
                        'work_start_time'           => '07:00:00',
                        'work_end_time'             => '18:00:00',
                    ],
                    [
                        'slug'                      => 'sla-p3-standard',
                        'name'                      => $isEn
                            ? 'Silver Standard SLA (P3 Medium)'
                            : 'Silber Standard SLA (P3 Mittel)',
                        'priority'                  => 'p3_medium',
                        'response_time_minutes'     => 120,
                        'resolution_time_minutes'   => 1440,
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
                        'name'                      => $isEn
                            ? 'Bronze Best-Effort SLA (P4 Low)'
                            : 'Bronze Best-Effort SLA (P4 Niedrig)',
                        'priority'                  => 'p4_low',
                        'response_time_minutes'     => 480,
                        'resolution_time_minutes'   => 2880,
                        'warning_threshold_percent' => 90,
                        'timezone'                  => 'Europe/Berlin',
                        'calendar_code'             => 'DE-BUND',
                        'is_24x7'                   => 0,
                        'business_days'             => json_encode([1, 2, 3, 4, 5], JSON_THROW_ON_ERROR),
                        'work_start_time'           => '08:00:00',
                        'work_end_time'             => '17:00:00',
                    ],
                ];

                $stmtCheckSla = $pdo->prepare("SELECT `id` FROM `sla_profiles` WHERE `priority` = :priority OR `slug` = :slug LIMIT 1");
                $stmtInsertSla = $pdo->prepare("
                    INSERT INTO `sla_profiles` (
                        `slug`, `name`, `priority`, `response_time_minutes`, `resolution_time_minutes`,
                        `warning_threshold_percent`, `timezone`, `calendar_code`, `is_24x7`,
                        `business_days`, `work_start_time`, `work_end_time`, `is_active`
                    ) VALUES (
                        :slug, :name, :priority, :response_time_minutes, :resolution_time_minutes,
                        :warning_threshold_percent, :timezone, :calendar_code, :is_24x7,
                        :business_days, :work_start_time, :work_end_time, 1
                    )
                ");
                $stmtUpdateSla = $pdo->prepare("
                    UPDATE `sla_profiles`
                    SET `slug` = :slug, `name` = :name, `priority` = :priority,
                        `response_time_minutes` = :response_time_minutes,
                        `resolution_time_minutes` = :resolution_time_minutes, `warning_threshold_percent` = :warning_threshold_percent,
                        `timezone` = :timezone, `calendar_code` = :calendar_code, `is_24x7` = :is_24x7,
                        `business_days` = :business_days, `work_start_time` = :work_start_time, `work_end_time` = :work_end_time
                    WHERE `id` = :id
                ");

                foreach ($slaProfiles as $profile) {
                    $stmtCheckSla->execute([':priority' => $profile['priority'], ':slug' => $profile['slug']]);
                    $existingSlaId = $stmtCheckSla->fetchColumn();
                    if ($existingSlaId) {
                        $stmtUpdateSla->execute($profile + ['id' => (int) $existingSlaId]);
                    } else {
                        $stmtInsertSla->execute($profile);
                    }
                    $stats['sla_profiles']++;
                }
                $log($isEn
                    ? "[OK] " . count($slaProfiles) . " SLA profiles synchronized."
                    : "[OK] " . count($slaProfiles) . " SLA-Profile synchronisiert.");

                // Feiertage
                if (self::tableExists($pdo, 'holidays')) {
                    $holidays = $isEn ? [
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-01-01', 'name' => "New Year's Day", 'is_half_day' => 0],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-04-03', 'name' => 'Good Friday', 'is_half_day' => 0],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-04-06', 'name' => 'Easter Monday', 'is_half_day' => 0],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-05-01', 'name' => 'Labor Day', 'is_half_day' => 0],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-05-14', 'name' => 'Ascension Day', 'is_half_day' => 0],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-05-25', 'name' => 'Whit Monday', 'is_half_day' => 0],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-10-03', 'name' => 'German Unity Day', 'is_half_day' => 0],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-12-24', 'name' => 'Christmas Eve (Half Business Day)', 'is_half_day' => 1],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-12-25', 'name' => 'Christmas Day', 'is_half_day' => 0],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-12-26', 'name' => 'Boxing Day', 'is_half_day' => 0],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-12-31', 'name' => "New Year's Eve (Half Business Day)", 'is_half_day' => 1],
                    ] : [
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-01-01', 'name' => 'Neujahr', 'is_half_day' => 0],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-04-03', 'name' => 'Karfreitag', 'is_half_day' => 0],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-04-06', 'name' => 'Ostermontag', 'is_half_day' => 0],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-05-01', 'name' => 'Tag der Arbeit', 'is_half_day' => 0],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-05-14', 'name' => 'Christi Himmelfahrt', 'is_half_day' => 0],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-05-25', 'name' => 'Pfingstmontag', 'is_half_day' => 0],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-10-03', 'name' => 'Tag der Deutschen Einheit', 'is_half_day' => 0],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-12-24', 'name' => 'Heiligabend (halber Arbeitstag)', 'is_half_day' => 1],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-12-25', 'name' => '1. Weihnachtsfeiertag', 'is_half_day' => 0],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-12-26', 'name' => '2. Weihnachtsfeiertag', 'is_half_day' => 0],
                        ['calendar_code' => 'DE-BUND', 'holiday_date' => '2026-12-31', 'name' => 'Silvester (halber Arbeitstag)', 'is_half_day' => 1],
                    ];
                    $stmtCheckHol = $pdo->prepare("SELECT 1 FROM `holidays` WHERE `calendar_code` = :calendar_code AND `holiday_date` = :holiday_date LIMIT 1");
                    $stmtInsertHol = $pdo->prepare("INSERT INTO `holidays` (`calendar_code`, `holiday_date`, `name`, `is_half_day`) VALUES (:calendar_code, :holiday_date, :name, :is_half_day)");
                    foreach ($holidays as $h) {
                        $stmtCheckHol->execute([':calendar_code' => $h['calendar_code'], ':holiday_date' => $h['holiday_date']]);
                        if (!$stmtCheckHol->fetchColumn()) {
                            $stmtInsertHol->execute($h);
                        }
                    }
                }

                // Routing-Regeln
                if (self::tableExists($pdo, 'routing_rules')) {
                    $userMap = $pdo->query("SELECT `username`, `id` FROM `users`")->fetchAll(PDO::FETCH_KEY_PAIR);
                    $agentId = isset($userMap['agent']) ? (int) $userMap['agent'] : (int) ($userMap['admin'] ?? 1);

                    $rules = $isEn ? [
                        [
                            'name'               => 'Automated Onboarding Routing & Subtasks',
                            'match_category'     => 'Access & Identity',
                            'match_catalog_slug' => 'employee-onboarding',
                            'target_agent_id'    => $agentId,
                            'priority_order'     => 10,
                            'subtask_templates'  => json_encode([
                                ['title' => 'Create AD user account & assign primary mailbox license', 'assigned_group' => 'Identity & Access Operations'],
                                ['title' => 'Prepare hardware provisioning (laptop & peripherals)', 'assigned_group' => 'Workplace & Hardware Logistics'],
                                ['title' => 'Encode building access badge & physical security', 'assigned_group' => 'Corporate Facility & Safety'],
                            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        ],
                        [
                            'name'               => 'Routing for Critical ERP & Database Incidents',
                            'match_category'     => 'ERP & Business Applications',
                            'match_catalog_slug' => null,
                            'target_agent_id'    => $agentId,
                            'priority_order'     => 20,
                            'subtask_templates'  => json_encode([
                                ['title' => 'Inspect database cluster & connection pool metrics', 'assigned_group' => 'Database & Application Engineering'],
                            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        ],
                    ] : [
                        [
                            'name'               => 'Automatisches Onboarding-Routing & Subtasks',
                            'match_category'     => 'Zugriff & Identität',
                            'match_catalog_slug' => 'employee-onboarding',
                            'target_agent_id'    => $agentId,
                            'priority_order'     => 10,
                            'subtask_templates'  => json_encode([
                                ['title' => 'AD-Benutzerkonto & primäre Postfach-Lizenz anlegen', 'assigned_group' => 'Identity & Access Operations'],
                                ['title' => 'Hardware-Bereitstellung (Notebook & Peripherie)', 'assigned_group' => 'Workplace & Hardware Logistics'],
                                ['title' => 'Zutrittschip & Gebäudesicherheit kodieren', 'assigned_group' => 'Corporate Facility & Safety'],
                            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        ],
                        [
                            'name'               => 'Routing für kritische ERP- und Datenbank-Störungen',
                            'match_category'     => 'ERP & Fachanwendungen',
                            'match_catalog_slug' => null,
                            'target_agent_id'    => $agentId,
                            'priority_order'     => 20,
                            'subtask_templates'  => json_encode([
                                ['title' => 'Datenbank-Cluster & Connection-Pool-Metriken prüfen', 'assigned_group' => 'Database & Application Engineering'],
                            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        ],
                    ];

                    $stmtCheckRule = $pdo->prepare("SELECT 1 FROM `routing_rules` WHERE `name` = :name LIMIT 1");
                    $stmtInsertRule = $pdo->prepare("
                        INSERT INTO `routing_rules` (`name`, `match_category`, `match_catalog_slug`, `target_agent_id`, `subtask_templates`, `priority_order`, `is_active`)
                        VALUES (:name, :match_category, :match_catalog_slug, :target_agent_id, :subtask_templates, :priority_order, 1)
                    ");
                    foreach ($rules as $r) {
                        $stmtCheckRule->execute([':name' => $r['name']]);
                        if (!$stmtCheckRule->fetchColumn()) {
                            $stmtInsertRule->execute($r);
                        }
                    }
                }

                // TESTDATEN: Beispiel-Tickets mit SLA verknüpfen (nur wenn $withTestData === true)
                if ($withTestData) {
                    $slaMap = $pdo->query("SELECT `priority`, `id` FROM `sla_profiles`")->fetchAll(PDO::FETCH_KEY_PAIR);
                    if (isset($slaMap['p2_high'], $slaMap['p3_medium'])) {
                        $nowUtc = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
                        $nowUtcStr = $nowUtc->format('Y-m-d H:i:s');

                        $pdo->prepare("
                            UPDATE `tickets`
                            SET `sla_profile_id`        = :sla_id,
                                `first_response_due_at` = :first_response_due_at,
                                `first_responded_at`    = :first_responded_at,
                                `resolution_due_at`     = :resolution_due_at
                            WHERE `ticket_number` = 'INC-2026-00001' AND `sla_profile_id` IS NULL
                        ")->execute([
                            ':sla_id'                => (int) $slaMap['p2_high'],
                            ':first_response_due_at' => $nowUtc->modify('+30 minutes')->format('Y-m-d H:i:s'),
                            ':first_responded_at'    => $nowUtc->modify('+12 minutes')->format('Y-m-d H:i:s'),
                            ':resolution_due_at'     => $nowUtc->modify('+4 hours')->format('Y-m-d H:i:s'),
                        ]);

                        $pdo->prepare("
                            UPDATE `tickets`
                            SET `sla_profile_id`        = :sla_id,
                                `first_response_due_at` = :first_response_due_at,
                                `first_responded_at`    = :first_responded_at,
                                `resolution_due_at`     = :resolution_due_at
                            WHERE `ticket_number` = 'SRQ-2026-00002' AND `sla_profile_id` IS NULL
                        ")->execute([
                            ':sla_id'                => (int) $slaMap['p3_medium'],
                            ':first_response_due_at' => $nowUtc->modify('+2 hours')->format('Y-m-d H:i:s'),
                            ':first_responded_at'    => $nowUtc->modify('+25 minutes')->format('Y-m-d H:i:s'),
                            ':resolution_due_at'     => $nowUtc->modify('+24 hours')->format('Y-m-d H:i:s'),
                        ]);

                        $srqTicketId = (int) $pdo->query("SELECT `id` FROM `tickets` WHERE `ticket_number` = 'SRQ-2026-00002' LIMIT 1")->fetchColumn();
                        if ($srqTicketId > 0) {
                            if (self::tableExists($pdo, 'sla_pauses')) {
                                $pauseExists = (int) $pdo->query("SELECT COUNT(*) FROM `sla_pauses` WHERE `ticket_id` = {$srqTicketId}")->fetchColumn();
                                if ($pauseExists === 0) {
                                    $userMap = $pdo->query("SELECT `username`, `id` FROM `users`")->fetchAll(PDO::FETCH_KEY_PAIR);
                                    $agentId = isset($userMap['agent']) ? (int) $userMap['agent'] : null;

                                    $pdo->prepare("
                                        INSERT INTO `sla_pauses` (`ticket_id`, `pause_status`, `reason`, `started_at`, `ended_at`, `net_paused_seconds`, `created_by_user_id`)
                                        VALUES (:ticket_id, 'pending_customer', :reason, :started_at, NULL, 0, :user_id)
                                    ")->execute([
                                        ':ticket_id'  => $srqTicketId,
                                        ':reason'     => $isEn
                                            ? 'Follow-up with requester regarding corporate laptop serial number'
                                            : 'Rückfrage an Melderin bezüglich Seriennummer des Dienst-Notebooks',
                                        ':started_at' => $nowUtcStr,
                                        ':user_id'    => $agentId,
                                    ]);
                                }
                            }

                            if (self::tableExists($pdo, 'ticket_subtasks')) {
                                $subtaskExists = (int) $pdo->query("SELECT COUNT(*) FROM `ticket_subtasks` WHERE `ticket_id` = {$srqTicketId}")->fetchColumn();
                                if ($subtaskExists === 0) {
                                    $stmtSub = $pdo->prepare("
                                        INSERT INTO `ticket_subtasks` (`ticket_id`, `title`, `assigned_group`, `is_completed`)
                                        VALUES (:ticket_id, :title, :assigned_group, :is_completed)
                                    ");
                                    $stmtSub->execute([
                                        ':ticket_id'      => $srqTicketId,
                                        ':title'          => $isEn
                                            ? 'Issue X.509 client certificate for corporate device'
                                            : 'X.509 Client-Zertifikat für Dienstgerät ausstellen',
                                        ':assigned_group' => 'Network & Security Operations',
                                        ':is_completed'   => 0,
                                    ]);
                                    $stmtSub->execute([
                                        ':ticket_id'      => $srqTicketId,
                                        ':title'          => $isEn
                                            ? 'Configure and document firewall ACL for target subnet'
                                            : 'Firewall-ACL für Ziel-Subnetz konfigurieren und dokumentieren',
                                        ':assigned_group' => 'Network & Security Operations',
                                        ':is_completed'   => 0,
                                    ]);
                                }
                            }
                        }
                    }
                }
            }

            // ------------------------------------------------------------------------
            // 7b. Core-Presets: Beschaffungs-Blueprints, Textbausteine/Makros & Status-Services
            // ------------------------------------------------------------------------
            self::seedCoreOperationalPresets($pdo, $locale, $log);

            // ------------------------------------------------------------------------
            // 8. Hierarchische Standorte, CMDB Assets, KEDB, Wissensdatenbank & Erweiterte Demo-Daten
            // TESTDATEN: Wird nur ausgeführt, wenn $withTestData === true
            // ------------------------------------------------------------------------
            $locationMap = [];
            if ($withTestData) {
                $seedNowUtc = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');

                $locationMap = self::seedLocationDemoData($pdo, $locale, $log, $stats);
                self::seedCmdbDemoData($pdo, $locale, $log, $stats, $locationMap);

                if (self::tableExists($pdo, 'known_errors')) {
                    $kedbCount = (int) $pdo->query("SELECT COUNT(*) FROM `known_errors`")->fetchColumn();
                    if ($kedbCount === 0) {
                        $userMap = $pdo->query("SELECT `username`, `id` FROM `users`")->fetchAll(PDO::FETCH_KEY_PAIR);
                        $agentId = isset($userMap['agent']) ? (int) $userMap['agent'] : 1;

                        $stmtKedb = $pdo->prepare("
                            INSERT INTO `known_errors` (`kedb_number`, `problem_ticket_id`, `title`, `root_cause`, `workaround`, `status`, `created_by`, `created_at`)
                            VALUES (:num, NULL, :title, :cause, :workaround, :status, :author, :created_at)
                        ");
                        $stmtKedb->execute([
                            ':num'        => 'KEDB-2026-0001',
                            ':title'      => $isEn
                                ? 'VPN client disconnects when MTU size exceeds 1400'
                                : 'VPN-Client Verbindungsabbruch bei MTU-Größe > 1400',
                            ':cause'      => $isEn
                                ? 'Packet fragmentation on upstream dual-stack DSL routers using DS-Lite.'
                                : 'Paketfragmentierung an upstream Dual-Stack DSL-Routern mit DS-Lite.',
                            ':workaround' => $isEn
                                ? 'Set the MTU on the client interface to 1380 bytes via PowerShell / terminal.'
                                : 'MTU auf dem Client-Interface per PowerShell / Terminal fest auf 1380 Bytes konfigurieren.',
                            ':status'     => 'workaround_available',
                            ':author'     => $agentId,
                            ':created_at' => $seedNowUtc,
                        ]);
                        $log($isEn
                            ? "[OK] KEDB known error entry created."
                            : "[OK] KEDB Known-Error-Eintrag angelegt.");
                    }
                }

                if (self::tableExists($pdo, 'kb_articles')) {
                    $kbCount = (int) $pdo->query("SELECT COUNT(*) FROM `kb_articles`")->fetchColumn();
                    if ($kbCount === 0) {
                        $userMap = $pdo->query("SELECT `username`, `id` FROM `users`")->fetchAll(PDO::FETCH_KEY_PAIR);
                        $adminId = isset($userMap['admin']) ? (int) $userMap['admin'] : 1;
                        $agentId = isset($userMap['agent']) ? (int) $userMap['agent'] : 1;

                        $stmtKb = $pdo->prepare("
                            INSERT INTO `kb_articles` (`title`, `slug`, `category`, `content`, `solution`, `is_public`, `author_id`, `view_count`, `helpful_count`, `created_at`)
                            VALUES (:title, :slug, :cat, :content, :sol, :public, :author, :views, :helpful, :created_at)
                        ");
                        $stmtKb->execute([
                            ':title'      => $isEn
                                ? 'VPN connection drops or fails to authenticate'
                                : 'VPN-Verbindung bricht ab oder schlägt fehl',
                            ':slug'       => 'vpn-verbindung-bricht-ab',
                            ':cat'        => $isEn ? 'Network & Remote Access' : 'Netzwerk & Remote Access',
                            ':content'    => $isEn
                                ? 'When connecting to the corporate network via the VPN client, authentication times out or the tunnel drops after a few minutes.'
                                : 'Bei der Einwahl ins Firmennetzwerk über den VPN Client bricht die Authentifizierung mit einem Timeout ab oder die Verbindung wird nach wenigen Minuten getrennt.',
                            ':sol'        => $isEn
                                ? "1. Verify that your internet connection is stable.\n2. Open the VPN client settings and set the MTU to 1380.\n3. Reconnect and approve the MFA prompt within 30 seconds."
                                : "1. Prüfe, ob deine Internetverbindung stabil ist.\n2. Öffne die VPN-Client Einstellungen und stelle die MTU auf 1380 ein.\n3. Führe einen Re-Connect durch und bestätige die MFA-Aufforderung innerhalb von 30 Sekunden.",
                            ':public'     => 1,
                            ':author'     => $agentId,
                            ':views'      => 45,
                            ':helpful'    => 41,
                            ':created_at' => $seedNowUtc,
                        ]);
                        $stmtKb->execute([
                            ':title'      => $isEn
                                ? 'Password reset and self-service account unlock'
                                : 'Passwort-Reset und Self-Service-Entsperrung',
                            ':slug'       => 'passwort-reset-self-service',
                            ':cat'        => $isEn ? 'Account & Access' : 'Benutzerkonto & Zugriff',
                            ':content'    => $isEn
                                ? 'Your domain account is locked after multiple failed login attempts or your password has expired.'
                                : 'Dein Domain-Benutzerkonto ist nach mehrfacher Falscheingabe gesperrt oder das Kennwort ist abgelaufen.',
                            ':sol'        => $isEn
                                ? "1. Open the identity portal at https://idm.serviceanker.local.\n2. Select 'Forgot password / Unlock account'.\n3. Enter the one-time code from your SMS or authenticator app and choose a new policy-compliant password."
                                : "1. Rufe das Identitätsportal https://idm.serviceanker.local auf.\n2. Wähle 'Passwort vergessen / entsperren'.\n3. Gib den per SMS oder Authenticator-App übermittelten Einmalcode ein und vergib ein neues Kennwort nach Richtlinie.",
                            ':public'     => 1,
                            ':author'     => $adminId,
                            ':views'      => 88,
                            ':helpful'    => 82,
                            ':created_at' => $seedNowUtc,
                        ]);
                        $log($isEn
                            ? "[OK] Knowledge base (KB) articles created."
                            : "[OK] Wissensdatenbank-Artikel (KB) angelegt.");
                    }
                }

                // Erweiterte Demo-Daten: Broadcast/Wartung, Problem, Change, Vertrag/Lizenz & Beispiel-Beschaffung
                self::seedExtendedDemoData($pdo, $locale, $log);

                // CMDB Querverknüpfungen (Tickets, Changes, Verträge, Status-Page) & SACM Demo-Daten (Baseline & Drifts)
                self::seedCmdbCrossLinksAndSacmDemoData($pdo, $locale, $log);
            } else {
                $log($isEn
                    ? "[-] Additional test data skipped (Core mode: no demo locations, tickets, CIs, KEDB, or KB test records)."
                    : "[-] Zusätzliche Testdaten übersprungen (Core-Modus: Keine Test-Standorte, keine Test-Tickets, keine Test-CIs, keine KEDB-/KB-Testdaten).");
            }

            // ------------------------------------------------------------------------
            // 9. Identity & Rights Management (IRM / IGA) Seed-Daten (F-014)
            // TESTDATEN: Wird nur ausgeführt, wenn $withTestData === true
            // ------------------------------------------------------------------------
            if ($withTestData) {
                if (self::tableExists($pdo, 'org_positions')) {
                    require_once __DIR__ . '/IrmSeeder.php';
                    \Database\Seeds\IrmSeeder::run($pdo, $log, $locale);
                    $log($isEn
                        ? "[OK] IRM test and target-model data synchronized."
                        : "[OK] IRM Test- und Sollkonzeptdaten synchronisiert.");
                    self::seedCmdbPostIrmRelationships($pdo, $locale, $log, $stats, $locationMap);
                }
            } else {
                $log($isEn
                    ? "[-] IRM test seeding skipped (Core mode active)."
                    : "[-] IRM-Testseeding übersprungen (Core-Modus aktiv).");
            }

            // ------------------------------------------------------------------------
            // 10. Schwachstellenmanagement (Core-Policies/Feeds + optionale Demo-Daten, F-081..F-084)
            // ------------------------------------------------------------------------
            self::seedVulnerabilityManagement($pdo, $withTestData, $locale, $log, $stats);

            if (!$inExternalTx) {
                $pdo->commit();
            }

            $log("-------------------------------------------------------------");
            if ($withTestData) {
                $log($isEn
                    ? "[SUCCESS] Full seeding (including test/demo data) completed!"
                    : "[ERFOLG] Vollständiges Seeding (inkl. Testdaten) abgeschlossen!");
                if ($isDemoMode || ($testUserPassword !== null && $testUserPassword !== '') || $generatedTestPassword !== null) {
                    $log($isEn
                        ? "Demo/custom/non-dev password mode active: test accounts initialized without default password."
                        : "Demo-/Custom-/Nicht-Dev-Passwortmodus aktiv: Test-Accounts wurden ohne Standardpasswort initialisiert.");
                } else {
                    $log($isEn
                        ? "Default password for test accounts (dev/test only): Password123!"
                        : "Standard-Passwort für Test-Accounts (nur Dev/Test): Password123!");
                }
            } else {
                $log($isEn
                    ? "[SUCCESS] Base seeding (Core) completed successfully!"
                    : "[ERFOLG] Basis-Seeding (Core) erfolgreich abgeschlossen!");
                $log($isEn
                    ? "Administrator account: admin ({$adminUser['email']})"
                    : "Administrator-Konto: admin ({$adminUser['email']})");
                $log($isEn
                    ? "No test/sample data was created (production-ready state)."
                    : "Keine Testdaten/Beispieldaten wurden angelegt (Produktionsbereiter Zustand).");
            }
            $log("=============================================================");

            return $stats;

        } catch (Throwable $e) {
            if (!$inExternalTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Speichert `app.default_locale` idempotent in `system_settings`, sofern noch nicht gesetzt.
     * Nutzt portables SELECT/INSERT/UPDATE ohne Dialekt-Lock-in (MySQL, PgSQL, SQLSRV, SQLite).
     */
    private static function seedDefaultLocaleSetting(PDO $pdo, string $locale): void
    {
        if (!self::tableExists($pdo, 'system_settings')) {
            return;
        }

        try {
            $nowUtc = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
            $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM `system_settings` WHERE `setting_key` = :key");
            $stmtCount->execute([':key' => 'app.default_locale']);
            $exists = (int) $stmtCount->fetchColumn() > 0;

            if ($exists) {
                $stmtGet = $pdo->prepare("SELECT `setting_value` FROM `system_settings` WHERE `setting_key` = :key");
                $stmtGet->execute([':key' => 'app.default_locale']);
                $currentVal = $stmtGet->fetchColumn();
                if ($currentVal === false || $currentVal === null || trim((string) $currentVal) === '') {
                    $pdo->prepare(
                        "UPDATE `system_settings` SET `setting_value` = :val, `updated_at` = :updated_at WHERE `setting_key` = :key"
                    )->execute([
                        ':val'        => $locale,
                        ':updated_at' => $nowUtc,
                        ':key'        => 'app.default_locale',
                    ]);
                }
                return;
            }

            $pdo->prepare(
                "INSERT INTO `system_settings` (`setting_key`, `setting_value`, `created_at`, `updated_at`)
                 VALUES (:key, :val, :created_at, :updated_at)"
            )->execute([
                ':key'        => 'app.default_locale',
                ':val'        => $locale,
                ':created_at' => $nowUtc,
                ':updated_at' => $nowUtc,
            ]);
        } catch (Throwable) {
            // Tolerieren falls Minimal-/Mock-Schema system_settings nicht vollständig abbildet
        }
    }

    /**
     * Lokalisiert durch SQL-Migrationen angelegte Standard-Stammdaten (Kategorien, Gruppen,
     * Change-Ausbringungstypen, Change-Vorlagen, SACM-Policy-Regeln) bei `--locale=en` anhand stabiler Slugs.
     *
     * @param callable(string): void $log
     */
    private static function localizeCoreMigrationDefaultsToEnglish(PDO $pdo, callable $log): void
    {
        // 1. Standard-Kategorien (Migration 051)
        if (self::tableExists($pdo, 'ticket_categories')) {
            try {
                $enCategories = [
                    'general'               => ['General Request', 'General inquiries and information requests'],
                    'feedback'              => ['Feedback & Complaints', 'Praise, feedback, and improvement suggestions'],
                    'hardware-clients'      => ['Hardware & Clients', 'Laptops, monitors, printers, peripherals'],
                    'network-vpn'           => ['Network & VPN', 'Wi-Fi, LAN, VPN dial-in, and routing'],
                    'software-cloud'        => ['Software & Cloud', 'Microsoft 365, business applications, cloud tools'],
                    'access-identity'       => ['Access & Identity', 'Password reset, Active Directory, access permissions'],
                    'mail-telephony'        => ['Email & Telephony', 'Mailboxes, Teams, VoIP telephony'],
                    'facilities-workplace'  => ['Facilities & Workplace', 'Rooms, cleaning, building maintenance'],
                    'furniture-relocation'  => ['Furniture & Relocation', 'Desks, office chairs, internal office moves'],
                    'locks-keys'            => ['Access Control & Keys', 'Access badges, keycards, office keys'],
                    'procurement-supplies'  => ['Procurement & Office Supplies', 'Consumables, stationery, advance orders'],
                    'payroll-benefits'      => ['Payroll & Benefits', 'Payroll questions, allowances, commuter benefits'],
                    'leave-absences'        => ['Leave & Absences', 'Paid time off, special leave, overtime compensation'],
                    'contract-certificates' => ['Contracts & Certificates', 'Employment contracts, reference letters, employment verification'],
                    'development-training'  => ['Training & Development', 'Training courses, seminars, certifications'],
                ];
                $stmtUpdCat = $pdo->prepare(
                    "UPDATE `ticket_categories` SET `name` = :name, `description` = :description WHERE `slug` = :slug"
                );
                foreach ($enCategories as $slug => [$name, $desc]) {
                    $stmtUpdCat->execute([':name' => $name, ':description' => $desc, ':slug' => $slug]);
                }
                $log("[OK] " . count($enCategories) . " default ticket categories localized to English.");
            } catch (Throwable) {
                // Nicht-blockierend bei abweichendem Mock-Schema
            }
        }

        // 2. Standard-Gruppen (Migration 021)
        if (self::tableExists($pdo, 'custom_groups')) {
            try {
                $enGroups = [
                    '1st-level-support'        => ['Tier 1 Support', 'General incident intake and initial triage'],
                    'workplace-infrastructure' => ['Workplace & IT Operations', 'Workplace systems, hardware, and platform infrastructure'],
                    'hr-operations'            => ['HR Operations', 'Employee support, employment contracts, and payroll administration'],
                ];
                $stmtUpdGrp = $pdo->prepare(
                    "UPDATE `custom_groups` SET `name` = :name, `description` = :description WHERE `slug` = :slug"
                );
                foreach ($enGroups as $slug => [$name, $desc]) {
                    $stmtUpdGrp->execute([':name' => $name, ':description' => $desc, ':slug' => $slug]);
                }
            } catch (Throwable) {
                // Nicht-blockierend
            }
        }

        // 3. Change-Ausbringungstypen (Migration 030)
        if (self::tableExists($pdo, 'change_deployment_types')) {
            try {
                $enDeploymentTypes = [
                    'intune-software' => ['Software Deployment (Intune / SCCM)', 'Roll out packaged client software, updates, or scripts via endpoint management.'],
                    'gpo'             => ['Group Policy (Active Directory GPO)', 'Modify or create Active Directory Group Policy Objects.'],
                    'cloud-m365'      => ['Cloud / Microsoft 365 Tenant', 'Tenant-wide configuration changes, Conditional Access, or cloud services.'],
                    'cicd-pipeline'   => ['CI/CD Pipeline & Container Deployment', 'Automated application release via Git pipeline or Kubernetes.'],
                    'network-rollout' => ['Network & Infrastructure Rollout', 'Cross-site VLAN, routing, Wi-Fi, or firewall policy changes.'],
                    'manual-onsite'   => ['Manual On-Site Rollout', 'Manual execution at workstations or on-site infrastructure.'],
                ];
                $stmtUpdDt = $pdo->prepare(
                    "UPDATE `change_deployment_types` SET `name` = :name, `description` = :description WHERE `slug` = :slug"
                );
                foreach ($enDeploymentTypes as $slug => [$name, $desc]) {
                    $stmtUpdDt->execute([':name' => $name, ':description' => $desc, ':slug' => $slug]);
                }
            } catch (Throwable) {
                // Nicht-blockierend
            }
        }

        // 4. Standard-Change-Vorlagen (Migration 068)
        if (self::tableExists($pdo, 'change_templates')) {
            try {
                $enChangeTemplates = [
                    'change-routine-wartung' => [
                        'name'        => 'Routine Server Maintenance & Reboot',
                        'category'    => 'Infrastructure & Operations',
                        'description' => 'Pre-authorized standard change for scheduled routine maintenance and system reboots during maintenance windows.',
                        'form_schema' => json_encode([
                            [
                                'name'     => 'maintenance_scope',
                                'label'    => 'Maintenance Scope',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => ['Scheduled system reboot', 'Certificate rotation', 'Database maintenance', 'Storage cleanup'],
                            ],
                        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        'workflow'    => json_encode([], JSON_THROW_ON_ERROR),
                        'rollback'    => 'Restore services from snapshot or previous configuration and verify system health.',
                        'test_plan'   => 'Verify availability of all services (Ping/HTTPS) and inspect system logs after reboot.',
                    ],
                    'change-software-rollout' => [
                        'name'        => 'Software Rollout via Endpoint Management',
                        'category'    => 'Software & Clients',
                        'description' => 'Packaged software release or application update deployed via a centralized deployment type.',
                        'form_schema' => json_encode([
                            ['name' => 'package_name', 'label' => 'Package Name & Version', 'type' => 'text', 'required' => true],
                            ['name' => 'pilot_tested', 'label' => 'Pilot group tested successfully', 'type' => 'checkbox', 'required' => true],
                        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        'workflow'    => json_encode([
                            [
                                'step_key'              => 'step_1',
                                'name'                  => 'Team Lead Approval',
                                'step_type'             => 'approval',
                                'depends_on'            => [],
                                'is_visible_to_requester' => true,
                                'config'                => ['approver_source' => 'role', 'role_slug' => 'teamlead'],
                            ],
                        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        'rollback'    => 'Unassign the package group in endpoint management and re-enable the previous version.',
                        'test_plan'   => 'Spot-check installation on reference clients and review deployment compliance report.',
                    ],
                    'change-security-notfallpatch' => [
                        'name'        => 'Critical Security Emergency Patch',
                        'category'    => 'IT Security',
                        'description' => 'Urgent deployment of security-critical patches (zero-day / active vulnerability) with fast-track option.',
                        'form_schema' => json_encode([
                            ['name' => 'cve_reference', 'label' => 'CVE Reference / Security Bulletin', 'type' => 'text', 'required' => true],
                        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        'workflow'    => json_encode([
                            [
                                'step_key'              => 'step_1',
                                'name'                  => 'Emergency Team Lead Approval',
                                'step_type'             => 'approval',
                                'depends_on'            => [],
                                'is_visible_to_requester' => true,
                                'config'                => ['approver_source' => 'role', 'role_slug' => 'teamlead'],
                            ],
                        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        'rollback'    => 'Restore pre-patch VM snapshot or uninstall the patch package.',
                        'test_plan'   => 'Verify patch level and run functional smoke tests on critical core services.',
                    ],
                ];

                $stmtUpdCt = $pdo->prepare(
                    "UPDATE `change_templates`
                     SET `name` = :name, `category` = :category, `description` = :description,
                         `form_schema` = :form_schema, `workflow_definition` = :workflow,
                         `default_rollback_template` = :rollback, `default_test_plan_template` = :test_plan
                     WHERE `slug` = :slug"
                );
                foreach ($enChangeTemplates as $slug => $tpl) {
                    $stmtUpdCt->execute([
                        ':name'        => $tpl['name'],
                        ':category'    => $tpl['category'],
                        ':description' => $tpl['description'],
                        ':form_schema' => $tpl['form_schema'],
                        ':workflow'    => $tpl['workflow'],
                        ':rollback'    => $tpl['rollback'],
                        ':test_plan'   => $tpl['test_plan'],
                        ':slug'        => $slug,
                    ]);
                }
            } catch (Throwable) {
                // Nicht-blockierend
            }
        }

        // 5. SACM Configuration Health Policy-Regeln (Migration 050 & 095, F-113)
        if (self::tableExists($pdo, 'ci_policy_rules')) {
            try {
                $enPolicyRules = [
                    'RULE_OWNER'                  => ['Missing Owner', 'Checks whether a business or technical owner is assigned to the CI.'],
                    'RULE_RELATION'               => ['Orphaned CI (No Relationships)', 'Checks whether the CI is linked to upstream services or child components.'],
                    'RULE_CONTRACT'               => ['Missing Maintenance Contract (Hardware / Infrastructure)', 'Checks whether production server, workstation, or network assets are linked to an active maintenance or support contract.'],
                    'RULE_STALE'                  => ['Stale Inventory Data (> 180 Days)', 'Checks whether the CI has neither been updated nor synchronized via discovery or external CMDB for more than 180 days.'],
                    'RULE_INACTIVE_OWNER'         => ['Inactive Owner or Vacant Position', 'Checks whether assigned owners (technical/business owner, access manager) are still active and whether assigned organizational positions have at least one active holder.'],
                    'RULE_MISSING_ASSET_TAG'      => ['Missing Asset Tag', 'Checks whether an asset tag is recorded for server, workstation, or network assets.'],
                    'RULE_MISSING_BASELINE'       => ['Missing Approved Baseline', 'Checks whether a production CI is included in at least one approved or active configuration baseline.'],
                    'RULE_OPEN_DRIFT'             => ['Open Configuration Drift', 'Checks whether the CI has unresolved configuration drifts.'],
                    'RULE_UNKNOWN_ACCESS_CONTROL' => ['Unclassified Access Control Status', 'Checks whether it has been classified if the CI is an access-controlled system subject to recertification.'],
                    'RULE_EXPOSED_CRITICAL'       => ['Exposed / High-Criticality CI Missing Safeguards', 'Checks whether internet-exposed or DMZ CIs with high or very high criticality have an owner, an approved baseline, and a classified access-control status.'],
                ];
                $stmtUpdRule = $pdo->prepare(
                    "UPDATE `ci_policy_rules` SET `name` = :name, `description` = :description WHERE `code` = :code"
                );
                foreach ($enPolicyRules as $code => [$name, $desc]) {
                    $stmtUpdRule->execute([':name' => $name, ':description' => $desc, ':code' => $code]);
                }
            } catch (Throwable) {
                // Nicht-blockierend
            }
        }
    }

    /**
     * Erzeugt die 7 Core Service-Katalog- & Incident-Vorlagen in der Zielsprache.
     *
     * @return list<array<string, mixed>>
     */
    private static function buildCatalogItems(bool $isEn): array
    {
        if ($isEn) {
            return [
                [
                    'slug'                         => 'hardware-order',
                    'template_type'                => 'service_request',
                    'name'                         => 'Hardware Order (Laptop / Monitor / Accessories)',
                    'category'                     => 'Workplace & Hardware',
                    'description'                  => 'Standardized request for end-user devices and peripherals via central IT procurement.',
                    'default_title_prefix'         => null,
                    'default_description_template' => null,
                    'default_impact'               => 'low',
                    'default_urgency'              => 'medium',
                    'default_priority'             => 'p3_medium',
                    'requires_approval'            => 1,
                    'is_public'                    => 1,
                    'sort_order'                   => 100,
                    'form_schema'                  => json_encode([
                        [
                            'name'     => 'hardware_model',
                            'label'    => 'Requested Device Model',
                            'type'     => 'select',
                            'required' => true,
                            'options'  => [
                                'Business Laptop 14" (Standard)',
                                'Developer Workstation 16" (32 GB RAM)',
                                '27" 4K USB-C Monitor',
                                'USB-C Docking Station & Headset Bundle',
                            ],
                        ],
                        [
                            'name'        => 'cost_center',
                            'label'       => 'Cost Center',
                            'type'        => 'text',
                            'required'    => true,
                            'placeholder' => 'e.g. CC-4400',
                        ],
                        [
                            'name'        => 'supervisor_name',
                            'label'       => 'Approving Manager',
                            'type'        => 'text',
                            'required'    => true,
                            'placeholder' => 'Full name of your line manager',
                        ],
                        [
                            'name'        => 'delivery_room',
                            'label'       => 'Location / Room Number',
                            'type'        => 'text',
                            'required'    => true,
                            'placeholder' => 'e.g. HQ Building A, Room 3.14',
                        ],
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ],
                [
                    'slug'                         => 'vpn-access',
                    'template_type'                => 'service_request',
                    'name'                         => 'VPN Remote Access & Firewall Approval',
                    'category'                     => 'Network & Security',
                    'description'                  => 'Request temporary or permanent IPsec/WireGuard VPN access to the corporate network.',
                    'default_title_prefix'         => null,
                    'default_description_template' => null,
                    'default_impact'               => 'medium',
                    'default_urgency'              => 'medium',
                    'default_priority'             => 'p3_medium',
                    'requires_approval'            => 1,
                    'is_public'                    => 1,
                    'sort_order'                   => 100,
                    'form_schema'                  => json_encode([
                        [
                            'name'        => 'cost_center',
                            'label'       => 'Cost Center',
                            'type'        => 'text',
                            'required'    => true,
                            'placeholder' => 'e.g. CC-4400',
                        ],
                        [
                            'name'     => 'valid_from',
                            'label'    => 'Valid From Date',
                            'type'     => 'date',
                            'required' => true,
                        ],
                        [
                            'name'     => 'valid_until',
                            'label'    => 'Valid Until Date (optional for temporary access)',
                            'type'     => 'date',
                            'required' => false,
                        ],
                        [
                            'name'     => 'target_zone',
                            'label'    => 'Target Network Segment',
                            'type'     => 'select',
                            'required' => true,
                            'options'  => [
                                'Standard Office LAN (Email, ERP, Intranet)',
                                'Development & Staging Cluster',
                                'Production Database Network (High-Security Zone)',
                            ],
                        ],
                        [
                            'name'        => 'supervisor_name',
                            'label'       => 'Approving Department Lead',
                            'type'        => 'text',
                            'required'    => true,
                            'placeholder' => 'Manager name',
                        ],
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ],
                [
                    'slug'                         => 'software-license',
                    'template_type'                => 'service_request',
                    'name'                         => 'Software License & Application Access',
                    'category'                     => 'Software & Licenses',
                    'description'                  => 'Assignment of licensed business applications and cloud subscriptions.',
                    'default_title_prefix'         => null,
                    'default_description_template' => null,
                    'default_impact'               => 'low',
                    'default_urgency'              => 'low',
                    'default_priority'             => 'p4_low',
                    'requires_approval'            => 0,
                    'is_public'                    => 1,
                    'sort_order'                   => 100,
                    'form_schema'                  => json_encode([
                        [
                            'name'     => 'software_product',
                            'label'    => 'Software Product',
                            'type'     => 'select',
                            'required' => true,
                            'options'  => [
                                'JetBrains PhpStorm Enterprise',
                                'Adobe Acrobat Pro',
                                'Microsoft Visio Plan 2',
                                'SAP GUI / FI-CO Accounting Module',
                            ],
                        ],
                        [
                            'name'        => 'cost_center',
                            'label'       => 'Cost Center',
                            'type'        => 'text',
                            'required'    => true,
                            'placeholder' => 'e.g. CC-4400',
                        ],
                        [
                            'name'        => 'workstation_hostname',
                            'label'       => 'Target PC Asset Name (Hostname)',
                            'type'        => 'text',
                            'required'    => true,
                            'placeholder' => 'e.g. NB-FIN-042',
                        ],
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ],
                [
                    'slug'                         => 'employee-onboarding',
                    'template_type'                => 'service_request',
                    'name'                         => 'Employee Onboarding (IT Workplace, AD Account & Badge Access)',
                    'category'                     => 'Access & Identity',
                    'description'                  => 'Complete provisioning for new employees including automated subtasks for IAM, hardware, and facility security.',
                    'default_title_prefix'         => null,
                    'default_description_template' => null,
                    'default_impact'               => 'medium',
                    'default_urgency'              => 'medium',
                    'default_priority'             => 'p3_medium',
                    'requires_approval'            => 1,
                    'is_public'                    => 1,
                    'sort_order'                   => 100,
                    'form_schema'                  => json_encode([
                        [
                            'name'        => 'employee_fullname',
                            'label'       => 'Full Name of New Employee',
                            'type'        => 'text',
                            'required'    => true,
                            'placeholder' => 'e.g. Jordan Taylor',
                        ],
                        [
                            'name'     => 'start_date',
                            'label'    => 'Start Date',
                            'type'     => 'date',
                            'required' => true,
                        ],
                        [
                            'name'        => 'cost_center',
                            'label'       => 'Cost Center / Department',
                            'type'        => 'text',
                            'required'    => true,
                            'placeholder' => 'e.g. CC-2100 (Engineering)',
                        ],
                        [
                            'name'     => 'workplace_bundle',
                            'label'    => 'Workplace Hardware Bundle',
                            'type'     => 'select',
                            'required' => true,
                            'options'  => [
                                'Standard Office Bundle (14" Laptop + Docking Station)',
                                'Engineering Bundle (16" Workstation + Dual Monitors)',
                                'Remote-First Bundle (14" Laptop + LTE/VPN Token)',
                            ],
                        ],
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ],
                [
                    'slug'                         => 'incident-vpn-issue',
                    'template_type'                => 'incident',
                    'name'                         => 'VPN Disconnect / Dial-In Error',
                    'category'                     => 'Network & VPN',
                    'description'                  => 'Report disruptions or dropped VPN connections to the corporate network.',
                    'default_title_prefix'         => '[Incident] VPN Disconnect: ',
                    'default_description_template' => "Troubleshooting Checklist:\n- Which VPN client are you using (e.g., Cisco AnyConnect, WireGuard)?\n- What exact error message or error code is displayed?\n- Does the issue occur on home Wi-Fi or cellular tethering?\n- Have you already restarted your computer?",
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
                    'name'                         => 'Printer Malfunction / Paper Jam',
                    'category'                     => 'Workplace & Hardware',
                    'description'                  => 'Incident report for network and floor printers.',
                    'default_title_prefix'         => '[Printer] Issue: ',
                    'default_description_template' => "Incident Checklist:\n- Which printer / room / floor is affected?\n- Type of issue (paper jam, toner empty, device offline)?\n- Is an error code blinking on the printer display?",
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
                    'name'                         => 'Report Suspicious Email / Phishing',
                    'category'                     => 'IT Security & Access',
                    'description'                  => 'Immediate report of suspected phishing or social engineering emails to the IT Security team.',
                    'default_title_prefix'         => '[Security] Suspected Phishing: ',
                    'default_description_template' => "Security Checklist:\n- Did you click any link? [ ] Yes [ ] No\n- Did you enter credentials? [ ] Yes [ ] No\n- Sender address of the suspicious email:\n- Email subject line:\n- Please attach the original email as .eml or .msg if possible.",
                    'default_impact'               => 'high',
                    'default_urgency'              => 'high',
                    'default_priority'             => 'p2_high',
                    'requires_approval'            => 0,
                    'is_public'                    => 1,
                    'sort_order'                   => 30,
                    'form_schema'                  => json_encode([], JSON_THROW_ON_ERROR),
                ],
            ];
        }

        return [
            [
                'slug'                         => 'hardware-order',
                'template_type'                => 'service_request',
                'name'                         => 'Hardware-Bestellung (Notebook / Monitor / Zubehör)',
                'category'                     => 'Arbeitsplatz & Hardware',
                'description'                  => 'Standardisierte Anforderung von Endgeräten und Peripherie über den zentralen IT-Einkauf.',
                'default_title_prefix'         => null,
                'default_description_template' => null,
                'default_impact'               => 'low',
                'default_urgency'              => 'medium',
                'default_priority'             => 'p3_medium',
                'requires_approval'            => 1,
                'is_public'                    => 1,
                'sort_order'                   => 100,
                'form_schema'                  => json_encode([
                    [
                        'name'     => 'hardware_model',
                        'label'    => 'Gewünschtes Gerätemodell',
                        'type'     => 'select',
                        'required' => true,
                        'options'  => [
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
                'slug'                         => 'vpn-access',
                'template_type'                => 'service_request',
                'name'                         => 'VPN-Fernzugriff & Firewall-Freischaltung',
                'category'                     => 'Netzwerk & Sicherheit',
                'description'                  => 'Beantragung eines zeitlich befristeten oder dauerhaften IPsec/WireGuard-VPN-Zugangs.',
                'default_title_prefix'         => null,
                'default_description_template' => null,
                'default_impact'               => 'medium',
                'default_urgency'              => 'medium',
                'default_priority'             => 'p3_medium',
                'requires_approval'            => 1,
                'is_public'                    => 1,
                'sort_order'                   => 100,
                'form_schema'                  => json_encode([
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
                'slug'                         => 'software-license',
                'template_type'                => 'service_request',
                'name'                         => 'Software-Lizenz & Anwendungsberechtigung',
                'category'                     => 'Software & Lizenzen',
                'description'                  => 'Zuweisung lizenzpflichtiger Fachanwendungen und Cloud-Subskriptionen.',
                'default_title_prefix'         => null,
                'default_description_template' => null,
                'default_impact'               => 'low',
                'default_urgency'              => 'low',
                'default_priority'             => 'p4_low',
                'requires_approval'            => 0,
                'is_public'                    => 1,
                'sort_order'                   => 100,
                'form_schema'                  => json_encode([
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
                'slug'                         => 'employee-onboarding',
                'template_type'                => 'service_request',
                'name'                         => 'Mitarbeiter-Onboarding (IT-Arbeitsplatz, AD-Konto & Zutritt)',
                'category'                     => 'Zugriff & Identität',
                'description'                  => 'Vollständige Bereitstellung für neue Mitarbeitende inkl. automatischer Sub-Tasks für IAM, Hardware und Gebäudesicherheit.',
                'default_title_prefix'         => null,
                'default_description_template' => null,
                'default_impact'               => 'medium',
                'default_urgency'              => 'medium',
                'default_priority'             => 'p3_medium',
                'requires_approval'            => 1,
                'is_public'                    => 1,
                'sort_order'                   => 100,
                'form_schema'                  => json_encode([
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
                'default_description_template' => "Sicherheits-Checkliste:\n- Wurde auf einen Link geklickt? [ ] Ja [ ] Nein\n- Wurden Zugangsdaten eingegeben? [ ] Ja [ ] Nein\n- Absender-Adresse der verdächtigen E-Mail:\n- Betreffzeile der E-Mail:\n- Bitte hänge die E-Mail idealerweise als .eml oder .msg an.",
                'default_impact'               => 'high',
                'default_urgency'              => 'high',
                'default_priority'             => 'p2_high',
                'requires_approval'            => 0,
                'is_public'                    => 1,
                'sort_order'                   => 30,
                'form_schema'                  => json_encode([], JSON_THROW_ON_ERROR),
            ],
        ];
    }

    /**
     * Legt optionale Core-Betriebspresets (Beschaffungs-Blueprints bei EN, Textbausteine/Makros
     * sowie Status-Page-Dienste) idempotent an, sofern die Tabellen existieren und leer sind.
     *
     * @param callable(string): void $log
     */
    private static function seedCoreOperationalPresets(PDO $pdo, string $locale, callable $log): void
    {
        $isEn = ($locale === 'en');
        $userMap = $pdo->query("SELECT `username`, `id` FROM `users`")->fetchAll(PDO::FETCH_KEY_PAIR);
        $adminId = isset($userMap['admin']) ? (int) $userMap['admin'] : (int) (reset($userMap) ?: 1);
        $nowUtc = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        // 1. Beschaffungs-Blueprints (bei EN englische Standard-Blueprints seeden/aktualisieren,
        // damit ensureDefaultBlueprintsSeeded() keine deutschen Presets anlegt)
        if ($isEn && self::tableExists($pdo, 'app_procurement_blueprints')) {
            try {
                $blueprints = self::buildEnglishProcurementBlueprints();
                $stmtFindBp = $pdo->prepare("SELECT `id` FROM `app_procurement_blueprints` WHERE `slug` = :slug LIMIT 1");
                $stmtInsertBp = $pdo->prepare("
                    INSERT INTO `app_procurement_blueprints` (
                        `name`, `slug`, `description`, `icon`,
                        `intake_form_schema_json`, `stages_definition_json`, `pdf_config_json`,
                        `default_service_center_id`, `is_active`, `created_by_user_id`, `created_at`, `updated_at`
                    ) VALUES (
                        :name, :slug, :description, :icon,
                        :intake_json, :stages_json, :pdf_json,
                        :default_sc_id, 1, :creator_id, :created_at, :updated_at
                    )
                ");
                $stmtUpdateBp = $pdo->prepare("
                    UPDATE `app_procurement_blueprints`
                    SET `name` = :name, `description` = :description, `icon` = :icon,
                        `intake_form_schema_json` = :intake_json, `stages_definition_json` = :stages_json,
                        `pdf_config_json` = :pdf_json, `updated_at` = :updated_at
                    WHERE `id` = :id
                ");

                $hasCiTypeCol = self::columnExists($pdo, 'app_procurement_blueprints', 'default_ci_type');
                $hasGovSchemaCol = self::columnExists($pdo, 'app_procurement_blueprints', 'governance_form_schema_json');
                $hasAllowedScCol = self::columnExists($pdo, 'app_procurement_blueprints', 'allowed_service_center_ids_json');

                foreach ($blueprints as $bp) {
                    $stmtFindBp->execute([':slug' => $bp['slug']]);
                    $bpId = $stmtFindBp->fetchColumn();
                    if ($bpId !== false && $bpId !== null) {
                        $bpId = (int) $bpId;
                        $stmtUpdateBp->execute([
                            ':name'        => $bp['name'],
                            ':description' => $bp['description'],
                            ':icon'        => $bp['icon'],
                            ':intake_json' => $bp['intake_json'],
                            ':stages_json' => $bp['stages_json'],
                            ':pdf_json'    => $bp['pdf_json'],
                            ':updated_at'  => $nowUtc,
                            ':id'          => $bpId,
                        ]);
                    } else {
                        $stmtInsertBp->execute([
                            ':name'          => $bp['name'],
                            ':slug'          => $bp['slug'],
                            ':description'   => $bp['description'],
                            ':icon'          => $bp['icon'],
                            ':intake_json'   => $bp['intake_json'],
                            ':stages_json'   => $bp['stages_json'],
                            ':pdf_json'      => $bp['pdf_json'],
                            ':default_sc_id' => 1,
                            ':creator_id'    => $adminId,
                            ':created_at'    => $nowUtc,
                            ':updated_at'    => $nowUtc,
                        ]);
                        $bpId = (int) $pdo->lastInsertId();
                    }

                    if ($bpId > 0) {
                        if ($hasCiTypeCol) {
                            $pdo->prepare("UPDATE `app_procurement_blueprints` SET `default_ci_type` = :ci_type WHERE `id` = :id")
                                ->execute([':ci_type' => $bp['default_ci_type'], ':id' => $bpId]);
                        }
                        if ($hasGovSchemaCol) {
                            $pdo->prepare("UPDATE `app_procurement_blueprints` SET `governance_form_schema_json` = :gov_json WHERE `id` = :id")
                                ->execute([':gov_json' => $bp['governance_json'], ':id' => $bpId]);
                        }
                        if ($hasAllowedScCol) {
                            $pdo->prepare("UPDATE `app_procurement_blueprints` SET `allowed_service_center_ids_json` = :sc_json WHERE `id` = :id")
                                ->execute([':sc_json' => $bp['allowed_sc_json'], ':id' => $bpId]);
                        }
                    }
                }
                $log("[OK] " . count($blueprints) . " procurement blueprint presets synchronized (en).");
            } catch (Throwable) {
                // Tolerieren bei Minimal-/Mock-Schema
            }
        }

        // 2. Standard-Textbausteine (Canned Responses) – nur wenn Tabelle leer
        if (self::tableExists($pdo, 'canned_responses')) {
            try {
                $crCount = (int) $pdo->query("SELECT COUNT(*) FROM `canned_responses`")->fetchColumn();
                if ($crCount === 0) {
                    $cannedResponses = $isEn ? [
                        [
                            'category' => 'General',
                            'title'    => 'Initial Acknowledgement',
                            'shortcut' => '/ack',
                            'content'  => "Hello {{requester.name}},\n\nThank you for contacting IT Support regarding ticket {{ticket.number}}. We have received your request and are reviewing it now.\n\nBest regards,\n{{agent.name}}",
                        ],
                        [
                            'category' => 'Follow-Up',
                            'title'    => 'Request Additional Information',
                            'shortcut' => '/needinfo',
                            'content'  => "Hello {{requester.name}},\n\nTo continue investigating {{ticket.number}}, could you please share a screenshot of the error message and the approximate time it occurred?\n\nBest regards,\n{{agent.name}}",
                        ],
                        [
                            'category' => 'Resolution',
                            'title'    => 'Resolution Confirmation',
                            'shortcut' => '/resolved',
                            'content'  => "Hello {{requester.name}},\n\nWe have resolved ticket {{ticket.number}}. Please let us know if everything is working as expected.\n\nBest regards,\n{{agent.name}}",
                        ],
                    ] : [
                        [
                            'category' => 'Allgemein',
                            'title'    => 'Eingangsbestätigung',
                            'shortcut' => '/ack',
                            'content'  => "Hallo {{requester.name}},\n\nvielen Dank für deine Meldung zu Ticket {{ticket.number}}. Wir haben dein Anliegen übernommen und prüfen es aktuell.\n\nViele Grüße\n{{agent.name}}",
                        ],
                        [
                            'category' => 'Rückfrage',
                            'title'    => 'Weitere Informationen anfordern',
                            'shortcut' => '/needinfo',
                            'content'  => "Hallo {{requester.name}},\n\nfür die weitere Analyse von {{ticket.number}} benötigen wir bitte noch einen Screenshot der Fehlermeldung sowie den ungefähren Zeitpunkt des Auftretens.\n\nViele Grüße\n{{agent.name}}",
                        ],
                        [
                            'category' => 'Abschluss',
                            'title'    => 'Lösungsbestätigung',
                            'shortcut' => '/resolved',
                            'content'  => "Hallo {{requester.name}},\n\nwir haben Ticket {{ticket.number}} gelöst. Gib uns gerne kurz Bescheid, falls noch etwas offen ist.\n\nViele Grüße\n{{agent.name}}",
                        ],
                    ];

                    $stmtInsertCr = $pdo->prepare("
                        INSERT INTO `canned_responses` (`service_center_id`, `category`, `title`, `shortcut`, `content`, `is_active`, `created_by_user_id`)
                        VALUES (NULL, :category, :title, :shortcut, :content, 1, :creator_id)
                    ");
                    foreach ($cannedResponses as $cr) {
                        $stmtInsertCr->execute([
                            ':category'   => $cr['category'],
                            ':title'      => $cr['title'],
                            ':shortcut'   => $cr['shortcut'],
                            ':content'    => $cr['content'],
                            ':creator_id' => $adminId,
                        ]);
                    }
                    $log($isEn
                        ? "[OK] " . count($cannedResponses) . " standard canned responses seeded."
                        : "[OK] " . count($cannedResponses) . " Standard-Textbausteine angelegt.");
                }
            } catch (Throwable) {
                // Tolerieren bei Minimal-/Mock-Schema
            }
        }

        // 3. Standard-Aktions-Makro (Ticket Macros) – nur wenn Tabelle leer
        if (self::tableExists($pdo, 'ticket_macros') && self::tableExists($pdo, 'ticket_macro_actions')) {
            try {
                $macroCount = (int) $pdo->query("SELECT COUNT(*) FROM `ticket_macros`")->fetchColumn();
                if ($macroCount === 0) {
                    $stmtInsertMacro = $pdo->prepare("
                        INSERT INTO `ticket_macros` (`service_center_id`, `name`, `description`, `is_active`, `created_by_user_id`)
                        VALUES (NULL, :name, :description, 1, :creator_id)
                    ");
                    $stmtInsertMacro->execute([
                        ':name'        => $isEn
                            ? 'Request Info & Pause SLA'
                            : 'Rückfrage an Melder (SLA pausieren)',
                        ':description' => $isEn
                            ? 'Sets ticket status to Waiting on Customer and posts a polite follow-up request.'
                            : 'Setzt das Ticket auf Warten auf Kunde und fügt eine freundliche Rückfrage hinzu.',
                        ':creator_id'  => $adminId,
                    ]);
                    $macroId = (int) $pdo->lastInsertId();
                    if ($macroId > 0) {
                        $stmtInsertAction = $pdo->prepare("
                            INSERT INTO `ticket_macro_actions` (`macro_id`, `action_type`, `action_value`, `sort_order`)
                            VALUES (:macro_id, :action_type, :action_value, :sort_order)
                        ");
                        $stmtInsertAction->execute([
                            ':macro_id'     => $macroId,
                            ':action_type'  => 'set_status',
                            ':action_value' => json_encode([
                                'status' => 'pending_customer',
                                'reason' => $isEn ? 'Waiting for additional details from requester' : 'Warten auf Rückmeldung des Melders',
                            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                            ':sort_order'   => 10,
                        ]);
                        $stmtInsertAction->execute([
                            ':macro_id'     => $macroId,
                            ':action_type'  => 'add_comment',
                            ':action_value' => json_encode([
                                'body'        => $isEn
                                    ? 'Hello {{requester.name}}, please provide the requested details so we can proceed with ticket {{ticket.number}}.'
                                    : 'Hallo {{requester.name}}, bitte ergänze noch die angefragten Details, damit wir Ticket {{ticket.number}} weiterbearbeiten können.',
                                'is_internal' => false,
                            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                            ':sort_order'   => 20,
                        ]);
                    }
                    $log($isEn
                        ? "[OK] 1 standard ticket macro seeded."
                        : "[OK] 1 Standard-Aktions-Makro angelegt.");
                }
            } catch (Throwable) {
                // Tolerieren bei Minimal-/Mock-Schema
            }
        }

        // 4. Status-Page Monitored Services – nur wenn Tabelle leer
        if (self::tableExists($pdo, 'monitored_services')) {
            try {
                $msCount = (int) $pdo->query("SELECT COUNT(*) FROM `monitored_services`")->fetchColumn();
                if ($msCount === 0) {
                    $services = $isEn ? [
                        ['Email & Collaboration', 'Corporate mailboxes, calendar, and messaging platform', 10],
                        ['VPN & Remote Access', 'Encrypted remote access gateway for home office and mobile work', 20],
                        ['ERP & Core Business Applications', 'Central finance, accounting, and enterprise resource planning suite', 30],
                    ] : [
                        ['E-Mail & Collaboration', 'Unternehmens-Postfächer, Kalender und Messaging-Plattform', 10],
                        ['VPN & Fernzugriff', 'Verschlüsseltes Remote-Access-Gateway für Homeoffice und mobiles Arbeiten', 20],
                        ['ERP & Kern-Fachanwendungen', 'Zentrale Finanz-, Buchhaltungs- und ERP-Systemlandschaft', 30],
                    ];
                    $stmtInsertMs = $pdo->prepare("
                        INSERT INTO `monitored_services` (`service_center_id`, `name`, `description`, `current_status`, `ci_id`, `display_order`, `is_visible_public`)
                        VALUES (1, :name, :description, 'operational', NULL, :display_order, 1)
                    ");
                    foreach ($services as [$msName, $msDesc, $msOrder]) {
                        $stmtInsertMs->execute([
                            ':name'          => $msName,
                            ':description'   => $msDesc,
                            ':display_order' => $msOrder,
                        ]);
                    }
                    $log($isEn
                        ? "[OK] " . count($services) . " monitored status-page services seeded."
                        : "[OK] " . count($services) . " Status-Page-Dienste angelegt.");
                }
            } catch (Throwable) {
                // Tolerieren bei Minimal-/Mock-Schema
            }
        }
    }

    /**
     * Legt erweiterte Demo-Daten (Broadcast/Wartung, Problem, Change, Vertrag/Lizenz & Beispiel-Beschaffung)
     * im `--with-test-data`-Modus idempotent in der Zielsprache an.
     *
     * @param callable(string): void $log
     */
    private static function seedExtendedDemoData(PDO $pdo, string $locale, callable $log): void
    {
        $isEn = ($locale === 'en');
        $userMap = $pdo->query("SELECT `username`, `id` FROM `users`")->fetchAll(PDO::FETCH_KEY_PAIR);
        $adminId     = isset($userMap['admin']) ? (int) $userMap['admin'] : (int) (reset($userMap) ?: 1);
        $teamleadId  = isset($userMap['teamlead']) ? (int) $userMap['teamlead'] : $adminId;
        $agentId     = isset($userMap['agent']) ? (int) $userMap['agent'] : $adminId;
        $approverId  = isset($userMap['approver']) ? (int) $userMap['approver'] : $adminId;
        $requesterId = isset($userMap['requester']) ? (int) $userMap['requester'] : $adminId;

        $nowUtc = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $nowUtcStr = $nowUtc->format('Y-m-d H:i:s');

        // 1. Geplantes Wartungsfenster / Broadcast (service_incidents_broadcasts)
        if (self::tableExists($pdo, 'service_incidents_broadcasts')) {
            try {
                $bcCount = (int) $pdo->query("SELECT COUNT(*) FROM `service_incidents_broadcasts`")->fetchColumn();
                if ($bcCount === 0) {
                    $serviceId = null;
                    if (self::tableExists($pdo, 'monitored_services')) {
                        $foundSvc = $pdo->query("SELECT `id` FROM `monitored_services` ORDER BY `display_order` ASC LIMIT 1")->fetchColumn();
                        if ($foundSvc !== false && $foundSvc !== null) {
                            $serviceId = (int) $foundSvc;
                        }
                    }
                    $pdo->prepare("
                        INSERT INTO `service_incidents_broadcasts` (
                            `service_id`, `title`, `message`, `severity`, `status`,
                            `start_time`, `end_time`, `pause_sla`, `show_banner_in_portal`, `created_by_user_id`
                        ) VALUES (
                            :service_id, :title, :message, 'info', 'scheduled',
                            :start_time, :end_time, 0, 1, :creator_id
                        )
                    ")->execute([
                        ':service_id' => $serviceId,
                        ':title'      => $isEn
                            ? 'Scheduled Maintenance: Core Database Security Patch'
                            : 'Geplante Wartung: Sicherheits-Patch Datenbank-Cluster',
                        ':message'    => $isEn
                            ? 'Routine security updates will be applied to the database cluster during the weekend maintenance window. Brief connection interruptions of up to 10 minutes may occur.'
                            : 'Im Wochenend-Wartungsfenster werden reguläre Sicherheits-Updates auf dem Datenbank-Cluster eingespielt. Es kann zu kurzen Verbindungsunterbrechungen von bis zu 10 Minuten kommen.',
                        ':start_time' => $nowUtc->modify('+3 days')->format('Y-m-d 22:00:00'),
                        ':end_time'   => $nowUtc->modify('+4 days')->format('Y-m-d 00:00:00'),
                        ':creator_id' => $teamleadId,
                    ]);
                    $log($isEn
                        ? "[OK] 1 demo maintenance broadcast created."
                        : "[OK] 1 Beispiel-Wartungsankündigung angelegt.");
                }
            } catch (Throwable) {
                // Nicht-blockierend
            }
        }

        // 2. Beispiel-Problem (problems)
        if (self::tableExists($pdo, 'problems')) {
            try {
                $prbCount = (int) $pdo->query("SELECT COUNT(*) FROM `problems`")->fetchColumn();
                if ($prbCount === 0) {
                    $pdo->prepare("
                        INSERT INTO `problems` (
                            `problem_number`, `service_center_id`, `title`, `description`,
                            `status`, `priority`, `assigned_user_id`, `root_cause`, `five_whys`, `workaround`, `created_by_user_id`
                        ) VALUES (
                            :problem_number, 1, :title, :description,
                            'known_error', 'p2_high', :assignee_id, :root_cause, :five_whys, :workaround, :creator_id
                        )
                    ")->execute([
                        ':problem_number' => 'PRB#2026-10-20-0001',
                        ':title'          => $isEn
                            ? 'Recurring ERP connection resets during peak backup window'
                            : 'Wiederkehrende ERP-Verbindungsabbrüche im Backup-Zeitfenster',
                        ':description'    => $isEn
                            ? 'Multiple Finance incidents show SQLSTATE[08S01] connection resets when incremental database backups overlap with month-end posting jobs.'
                            : 'Mehrere Finanz-Incidents zeigen SQLSTATE[08S01]-Verbindungsabbrüche, sobald inkrementelle DB-Backups mit Monatsabschluss-Buchungsläufen kollidieren.',
                        ':assignee_id'    => $teamleadId,
                        ':root_cause'     => $isEn
                            ? 'Backup lock contention on primary node db-prod-02 exhausts ProxySQL connection pool.'
                            : 'Backup-Lock-Konflikt auf Primär-Node db-prod-02 erschöpft den ProxySQL-Connection-Pool.',
                        ':five_whys'      => json_encode($isEn ? [
                            'ERP clients receive SQLSTATE[08S01] connection reset errors.',
                            'ProxySQL drops idle and queued client connections after timeout.',
                            'Primary database node blocks write transactions for 45 seconds.',
                            'Incremental backup job runs synchronously on the primary node instead of the replica.',
                            'Backup schedule was not migrated after adding the read-only replica.',
                        ] : [
                            'ERP-Clients erhalten SQLSTATE[08S01] Connection-Reset-Fehler.',
                            'ProxySQL trennt wartende Client-Verbindungen nach Timeout.',
                            'Primärer Datenbank-Node blockiert Schreibtransaktionen für 45 Sekunden.',
                            'Inkrementeller Backup-Job läuft auf dem Primär-Node statt auf der Replica.',
                            'Backup-Zeitplan wurde nach Aufbau der Read-Replica nicht umgestellt.',
                        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        ':workaround'     => $isEn
                            ? 'Temporarily shift incremental backup execution outside accounting peak hours and recycle ProxySQL pool.'
                            : 'Inkrementelle Backups temporär außerhalb der Buchungs-Kernzeiten ausführen und ProxySQL-Pool neu laden.',
                        ':creator_id'     => $agentId,
                    ]);
                    $log($isEn
                        ? "[OK] 1 demo problem (PRB#2026-10-20-0001) created."
                        : "[OK] 1 Beispiel-Problem (PRB#2026-10-20-0001) angelegt.");
                }
            } catch (Throwable) {
                // Nicht-blockierend
            }
        }

        // 3. Beispiel-Change (changes)
        if (self::tableExists($pdo, 'changes')) {
            try {
                $chgCount = (int) $pdo->query("SELECT COUNT(*) FROM `changes`")->fetchColumn();
                if ($chgCount === 0) {
                    $pdo->prepare("
                        INSERT INTO `changes` (
                            `change_number`, `service_center_id`, `requester_id`, `assigned_user_id`,
                            `title`, `description`, `change_category`, `target_type`, `risk_level`,
                            `impact`, `urgency`, `priority`, `change_phase`, `is_emergency_fast_track`,
                            `planned_start_at`, `planned_end_at`, `requires_downtime`, `estimated_downtime_minutes`,
                            `implementation_plan`, `rollback_plan`, `test_plan`, `communication_plan`
                        ) VALUES (
                            :change_number, 1, :requester_id, :assignee_id,
                            :title, :description, 'maintenance', 'cmdb_assets', 'low',
                            'low', 'medium', 'p3_medium', 'scheduled', 0,
                            :planned_start, :planned_end, 1, 30,
                            :impl_plan, :rollback_plan, :test_plan, :comm_plan
                        )
                    ")->execute([
                        ':change_number' => 'CHG#2026-10-20-0001',
                        ':requester_id'  => $teamleadId,
                        ':assignee_id'   => $agentId,
                        ':title'         => $isEn
                            ? 'Migrate PostgreSQL incremental backups to standby replica'
                            : 'Verlagerung der PostgreSQL-Backups auf Standby-Replica',
                        ':description'   => $isEn
                            ? 'Reconfigure nightly and hourly PostgreSQL base/WAL backups to execute against the dedicated standby replica to eliminate lock contention on the ERP primary.'
                            : 'Umstellung der nächtlichen und stündlichen PostgreSQL-Backups auf die dedizierte Standby-Replica zur Beseitigung von Lock-Konflikten am ERP-Primärsystem.',
                        ':planned_start' => $nowUtc->modify('+5 days')->format('Y-m-d 21:00:00'),
                        ':planned_end'   => $nowUtc->modify('+5 days')->format('Y-m-d 22:30:00'),
                        ':impl_plan'     => $isEn
                            ? "1. Verify replication lag < 1s.\n2. Update pgBackRest repository config to target standby node.\n3. Execute verification backup and confirm checksum."
                            : "1. Replikations-Lag < 1s prüfen.\n2. pgBackRest-Konfiguration auf Standby-Node umstellen.\n3. Verifikations-Backup ausführen und Prüfsumme kontrollieren.",
                        ':rollback_plan' => $isEn
                            ? 'Revert pgBackRest configuration from versioned backup file and re-run primary backup check.'
                            : 'pgBackRest-Konfiguration aus versionierter Sicherung wiederherstellen und Primär-Backup-Check ausführen.',
                        ':test_plan'     => $isEn
                            ? 'Confirm zero lock spikes on primary node during test backup and validate point-in-time recovery catalog.'
                            : 'Kein Lock-Anstieg auf dem Primär-Node während Test-Backup und erfolgreicher PITR-Katalogcheck.',
                        ':comm_plan'     => $isEn
                            ? 'Inform Finance & Operations leads 48 hours prior via status page announcement.'
                            : 'Vorabinformation an Finanz- & Betriebsleitung 48 Stunden vorher über die Status-Page.',
                    ]);
                    $log($isEn
                        ? "[OK] 1 demo change (CHG#2026-10-20-0001) created."
                        : "[OK] 1 Beispiel-Change (CHG#2026-10-20-0001) angelegt.");
                }
            } catch (Throwable) {
                // Nicht-blockierend
            }
        }

        // 4. Beispiel-Vertrag & Software-Lizenzpool (contracts, software_licenses)
        if (self::tableExists($pdo, 'contracts')) {
            try {
                $ctrCount = (int) $pdo->query("SELECT COUNT(*) FROM `contracts`")->fetchColumn();
                if ($ctrCount === 0) {
                    $pdo->prepare("
                        INSERT INTO `contracts` (
                            `contract_number`, `title`, `contract_type`, `vendor_name`, `cost_center`,
                            `cost_amount`, `cost_interval`, `start_date`, `end_date`,
                            `cancellation_period_days`, `auto_renewal_months`, `status`, `responsible_user_id`, `notes`
                        ) VALUES (
                            :contract_number, :title, 'saas', :vendor_name, :cost_center,
                            18000.00, 'yearly', '2026-01-01', '2027-12-31',
                            90, 12, 'active', :responsible_id, :notes
                        )
                    ")->execute([
                        ':contract_number' => 'CTR-2026-0001',
                        ':title'           => $isEn
                            ? 'Enterprise Collaboration & Office Suite Subscription'
                            : 'Enterprise Collaboration & Office-Suite Rahmenvertrag',
                        ':vendor_name'     => 'CloudWorks Enterprise GmbH',
                        ':cost_center'     => $isEn ? 'CC-1000 (IT Operations)' : 'KST-1000 (IT-Betrieb)',
                        ':responsible_id'  => $teamleadId,
                        ':notes'           => $isEn
                            ? 'Annual enterprise SaaS agreement covering 50 named-user seats including 24/7 vendor support and DPA.'
                            : 'Jährlicher Enterprise-SaaS-Vertrag für 50 Named-User-Lizenzen inkl. 24/7-Hersteller-Support und AVV.',
                    ]);
                    $contractId = (int) $pdo->lastInsertId();

                    if (self::tableExists($pdo, 'software_licenses')) {
                        $licCount = (int) $pdo->query("SELECT COUNT(*) FROM `software_licenses`")->fetchColumn();
                        if ($licCount === 0) {
                            $pdo->prepare("
                                INSERT INTO `software_licenses` (
                                    `name`, `publisher`, `license_model`, `total_quantity`, `contract_id`, `expiry_date`
                                ) VALUES (
                                    :name, :publisher, 'named_user', 50, :contract_id, '2027-12-31'
                                )
                            ")->execute([
                                ':name'        => $isEn
                                    ? 'Enterprise Productivity Suite (E3)'
                                    : 'Enterprise Productivity Suite (E3)',
                                ':publisher'   => 'CloudWorks Enterprise GmbH',
                                ':contract_id' => $contractId > 0 ? $contractId : null,
                            ]);
                        }
                    }

                    $log($isEn
                        ? "[OK] 1 demo contract (CTR-2026-0001) & software license pool created."
                        : "[OK] 1 Beispiel-Vertrag (CTR-2026-0001) & Software-Lizenzpool angelegt.");
                }
            } catch (Throwable) {
                // Nicht-blockierend
            }
        }

        // 5. Beispiel-Anwendungsbeschaffung (app_procurement_requests) – falls Blueprint vorhanden
        if (self::tableExists($pdo, 'app_procurement_requests') && self::tableExists($pdo, 'app_procurement_blueprints')) {
            try {
                $procCount = (int) $pdo->query("SELECT COUNT(*) FROM `app_procurement_requests`")->fetchColumn();
                if ($procCount === 0) {
                    $stmtBp = $pdo->prepare("SELECT `id`, `name`, `slug`, `intake_form_schema_json`, `stages_definition_json` FROM `app_procurement_blueprints` WHERE `slug` = :slug LIMIT 1");
                    $stmtBp->execute([':slug' => 'saas-cloud-onboarding']);
                    $bpRow = $stmtBp->fetch(PDO::FETCH_ASSOC);

                    if (is_array($bpRow) && !empty($bpRow['id'])) {
                        $snapshot = [
                            'blueprint_id'       => (int) $bpRow['id'],
                            'blueprint_slug'     => (string) $bpRow['slug'],
                            'blueprint_name'     => (string) $bpRow['name'],
                            'intake_form_schema' => json_decode((string) ($bpRow['intake_form_schema_json'] ?? '[]'), true) ?: [],
                            'stages_definition'  => json_decode((string) ($bpRow['stages_definition_json'] ?? '[]'), true) ?: [],
                        ];
                        $intakeData = $isEn ? [
                            'business_justification' => 'Modernize cross-team project planning and replace legacy spreadsheet tracking.',
                            'personal_data'          => 'yes',
                            'data_categories'        => 'Employee names and corporate email addresses',
                            'uses_ai_features'       => 'no',
                            'works_council_relevant' => 'no',
                            'required_integrations'  => 'OIDC SSO & SCIM 2.0 provisioning',
                        ] : [
                            'business_justification' => 'Modernisierung der abteilungsübergreifenden Projektplanung und Ablösung von Tabellen-Insellösungen.',
                            'personal_data'          => 'yes',
                            'data_categories'        => 'Mitarbeiternamen und dienstliche E-Mail-Adressen',
                            'uses_ai_features'       => 'no',
                            'works_council_relevant' => 'no',
                            'required_integrations'  => 'OIDC SSO & SCIM 2.0 Provisionierung',
                        ];

                        $pdo->prepare("
                            INSERT INTO `app_procurement_requests` (
                                `request_number`, `blueprint_id`, `title`, `application_name`, `vendor_name`,
                                `target_version`, `deployment_model`, `status`, `requester_user_id`,
                                `business_owner_user_id`, `technical_owner_user_id`, `service_center_id`,
                                `cost_center`, `estimated_users_count`, `estimated_one_time_cost`, `estimated_annual_cost`,
                                `currency`, `intake_data_json`, `blueprint_snapshot_json`, `created_at`, `updated_at`
                            ) VALUES (
                                :request_number, :blueprint_id, :title, :app_name, :vendor_name,
                                '2026 Cloud', 'saas', 'draft', :requester_id,
                                :business_owner_id, :tech_owner_id, 1,
                                :cost_center, 50, 1500.00, 9600.00,
                                'EUR', :intake_json, :snapshot_json, :created_at, :updated_at
                            )
                        ")->execute([
                            ':request_number'    => 'APP#2026-10-20-0001',
                            ':blueprint_id'      => (int) $bpRow['id'],
                            ':title'             => $isEn
                                ? 'Onboarding Cloud Project Management Platform'
                                : 'Einführung Cloud-Projektmanagement-Plattform',
                            ':app_name'          => 'PlanFlow Cloud',
                            ':vendor_name'       => 'PlanFlow Software AG',
                            ':requester_id'      => $requesterId,
                            ':business_owner_id' => $approverId,
                            ':tech_owner_id'     => $adminId,
                            ':cost_center'       => $isEn ? 'CC-4200 (Digitalization)' : 'KST-4200 (Digitalisierung)',
                            ':intake_json'       => json_encode($intakeData, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                            ':snapshot_json'     => json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                            ':created_at'        => $nowUtcStr,
                            ':updated_at'        => $nowUtcStr,
                        ]);
                        $log($isEn
                            ? "[OK] 1 sample procurement request (APP#2026-10-20-0001) created."
                            : "[OK] 1 Beispiel-Beschaffungsantrag (APP#2026-10-20-0001) angelegt.");
                    }
                }
            } catch (Throwable) {
                // Nicht-blockierend
            }
        }
    }

    /**
     * Legt eine realistische mehrstufige Standort-Hierarchie (Standort -> Gebäude -> Etage -> Raum, F-126)
     * idempotent an und verknüpft die Demo-Benutzerkonten (`users.location_id`, nur wo noch NULL).
     *
     * @param callable(string): void $log
     * @param array<string, int> $stats
     * @return array<string, array{id: int, full_path: string}>
     */
    private static function seedLocationDemoData(PDO $pdo, string $locale, callable $log, array &$stats): array
    {
        if (!self::tableExists($pdo, 'locations')) {
            return [];
        }

        $isEn = ($locale === 'en');
        $nowUtcStr = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $pathSep = class_exists(\App\Repositories\LocationRepository::class)
            ? \App\Repositories\LocationRepository::PATH_SEPARATOR
            : ' › ';
        $toLower = static fn(string $s): string => function_exists('mb_strtolower')
            ? mb_strtolower($s, 'UTF-8')
            : strtolower($s);

        // Eltern-vor-Kind Reihenfolge (topologisch), deckt alle 4 LocationType-Ebenen,
        // mehrere Standorte/Gebäude, direkte Räume unter Gebäude/Standort sowie 1 inaktiven Raum ab.
        $locationDefinitions = [
            // --- Standort 1: Hauptsitz Frankfurt ---
            [
                'key'         => 'FRA',
                'parent'      => null,
                'type'        => 'site',
                'code'        => 'FRA',
                'name'        => $isEn ? 'Frankfurt HQ' : 'Standort Frankfurt',
                'description' => $isEn
                    ? 'Corporate headquarters with administration, IT operations, and primary data center'
                    : 'Zentraler Unternehmenssitz mit Verwaltung, IT-Betrieb und primärem Rechenzentrum',
                'sort_order'  => 10,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-A',
                'parent'      => 'FRA',
                'type'        => 'building',
                'code'        => 'FRA-A',
                'name'        => $isEn ? 'Building A – Administration' : 'Gebäude A – Verwaltung',
                'description' => $isEn
                    ? 'Main administration building housing IT Service Desk, Finance, and conference area'
                    : 'Hauptverwaltungsgebäude mit IT Service Desk, Finanzen und Konferenzbereich',
                'sort_order'  => 10,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-A-EG',
                'parent'      => 'FRA-A',
                'type'        => 'floor',
                'code'        => 'FRA-A-EG',
                'name'        => $isEn ? 'Ground Floor' : 'Erdgeschoss',
                'description' => $isEn
                    ? 'Reception area, visitor lobby, and central conference rooms'
                    : 'Empfangsbereich, Besucherlobby und zentrale Konferenzräume',
                'sort_order'  => 10,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-A-001',
                'parent'      => 'FRA-A-EG',
                'type'        => 'room',
                'code'        => 'FRA-A-001',
                'name'        => $isEn ? 'Reception & Lobby' : 'Empfang & Besucherlobby',
                'description' => $isEn
                    ? 'Main entrance, visitor badges, and parcel desk'
                    : 'Haupteingang, Besucherausweise und Paketannahme',
                'sort_order'  => 10,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-A-010',
                'parent'      => 'FRA-A-EG',
                'type'        => 'room',
                'code'        => 'FRA-A-010',
                'name'        => $isEn ? 'Conference Room Main' : 'Konferenzraum Main',
                'description' => $isEn
                    ? 'Large meeting room with video conferencing system (up to 16 people)'
                    : 'Großer Besprechungsraum mit Videokonferenzsystem (bis 16 Personen)',
                'sort_order'  => 20,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-A-2OG',
                'parent'      => 'FRA-A',
                'type'        => 'floor',
                'code'        => 'FRA-A-2OG',
                'name'        => $isEn ? '2nd Floor' : '2. OG',
                'description' => $isEn
                    ? 'IT operations, Service Desk, and platform administration'
                    : 'IT-Betrieb, Service Desk und Plattform-Administration',
                'sort_order'  => 20,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-A-201',
                'parent'      => 'FRA-A-2OG',
                'type'        => 'room',
                'code'        => 'FRA-A-201',
                'name'        => $isEn ? 'Office 2.01 (IT Platform)' : 'Büro 2.01 (IT-Plattform)',
                'description' => $isEn
                    ? 'Workstations for system administration and IT governance'
                    : 'Arbeitsplätze der Systemadministration und IT-Governance',
                'sort_order'  => 10,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-A-204',
                'parent'      => 'FRA-A-2OG',
                'type'        => 'room',
                'code'        => 'FRA-A-204',
                'name'        => $isEn ? 'Office 2.04 (IT Service Desk)' : 'Büro 2.04 (IT Service Desk)',
                'description' => $isEn
                    ? 'Central Service Desk (Tier 1/2) and team management'
                    : 'Zentraler Service Desk (1st/2nd Level) und Teamleitung',
                'sort_order'  => 20,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-A-209',
                'parent'      => 'FRA-A-2OG',
                'type'        => 'room',
                'code'        => 'FRA-A-209',
                'name'        => $isEn ? 'IT Print & Supply Room 2.09' : 'IT-Technik- & Druckerraum 2.09',
                'description' => $isEn
                    ? 'Floor printer, spare parts, and hardware staging bench'
                    : 'Etagendrucker, Ersatzteile und Staging-Arbeitsplatz',
                'sort_order'  => 30,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-A-3OG',
                'parent'      => 'FRA-A',
                'type'        => 'floor',
                'code'        => 'FRA-A-3OG',
                'name'        => $isEn ? '3rd Floor' : '3. OG',
                'description' => $isEn
                    ? 'Finance, controlling, and Change Management'
                    : 'Finanzbuchhaltung, Controlling und Change Management',
                'sort_order'  => 30,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-A-301',
                'parent'      => 'FRA-A-3OG',
                'type'        => 'room',
                'code'        => 'FRA-A-301',
                'name'        => $isEn ? 'Office 3.01 (CAB & Management)' : 'Büro 3.01 (CAB & Leitung)',
                'description' => $isEn
                    ? 'Office for Change Advisory Board, approvals, and department management'
                    : 'Büro für Change Advisory Board, Freigaben und Abteilungsleitung',
                'sort_order'  => 10,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-A-312',
                'parent'      => 'FRA-A-3OG',
                'type'        => 'room',
                'code'        => 'FRA-A-312',
                'name'        => $isEn ? 'Office 3.12 (Finance)' : 'Büro 3.12 (Finanzen)',
                'description' => $isEn
                    ? 'Finance, accounting, and invoice processing'
                    : 'Finanzbuchhaltung, Controlling und Rechnungsprüfung',
                'sort_order'  => 20,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-DC1',
                'parent'      => 'FRA',
                'type'        => 'building',
                'code'        => 'FRA-DC1',
                'name'        => $isEn ? 'DC-Frankfurt-1' : 'RZ-Frankfurt-1',
                'description' => $isEn
                    ? 'Primary corporate data center (Tier III, redundant UPS and cooling)'
                    : 'Primäres Unternehmensrechenzentrum (Tier III, redundante USV & Klimatisierung)',
                'sort_order'  => 20,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-DC1-UG',
                'parent'      => 'FRA-DC1',
                'type'        => 'floor',
                'code'        => 'FRA-DC1-UG',
                'name'        => $isEn ? 'Basement (Technical)' : 'Untergeschoss (Technik)',
                'description' => $isEn
                    ? 'Access-controlled data center technical floor with raised flooring'
                    : 'Zutrittsgesicherter Rechenzentrums-Technikbereich mit Doppelboden',
                'sort_order'  => 10,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-DC1-CORE',
                'parent'      => 'FRA-DC1-UG',
                'type'        => 'room',
                'code'        => 'FRA-DC1-CORE',
                'name'        => $isEn ? 'Core Server Room' : 'Serverraum Core',
                'description' => $isEn
                    ? 'Core network, virtualization cluster, and directory services (Racks 02–11)'
                    : 'Core-Netzwerk, Virtualisierungs-Cluster und Verzeichnisdienste (Racks 02–11)',
                'sort_order'  => 10,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-DC1-APP',
                'parent'      => 'FRA-DC1-UG',
                'type'        => 'room',
                'code'        => 'FRA-DC1-APP',
                'name'        => $isEn ? 'App & DB Server Room' : 'Serverraum Applikationen & DB',
                'description' => $isEn
                    ? 'Production applications, ERP middleware, and database clusters (Racks 12–14)'
                    : 'Produktiv-Applikationen, ERP-Middleware und Datenbank-Cluster (Racks 12–14)',
                'sort_order'  => 20,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-DC1-DMZ',
                'parent'      => 'FRA-DC1-UG',
                'type'        => 'room',
                'code'        => 'FRA-DC1-DMZ',
                'name'        => $isEn ? 'DMZ Security Zone' : 'DMZ-Sicherheitszone',
                'description' => $isEn
                    ? 'Physically segregated perimeter zone for firewall, VPN, and reverse proxy'
                    : 'Physisch getrennte Perimetersicherheitszone für Firewall, VPN & Reverse Proxy',
                'sort_order'  => 30,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-B',
                'parent'      => 'FRA',
                'type'        => 'building',
                'code'        => 'FRA-B',
                'name'        => $isEn ? 'Building B – Operations & Storage' : 'Gebäude B – Technik & Lager',
                'description' => $isEn
                    ? 'Annex building for hardware storage, receiving, and decommissioned asset quarantine'
                    : 'Nebengebäude für Hardware-Lagerung, Wareneingang und Altgeräte-Quarantäne',
                'sort_order'  => 30,
                'is_active'   => true,
            ],
            // Praxisbeispiel: Räume direkt unter Gebäude (ohne Zwischengeschoss) inkl. 1 inaktivem Raum
            [
                'key'         => 'FRA-B-LAG',
                'parent'      => 'FRA-B',
                'type'        => 'room',
                'code'        => 'FRA-B-LAG',
                'name'        => $isEn ? 'Hardware & Archive Storage' : 'Hardware- & Altgerätelager',
                'description' => $isEn
                    ? 'Secured IT storage room for spare hardware and decommissioned legacy equipment'
                    : 'Gesichertes IT-Lager für Ersatzhardware und ausgemusterte Altbestände',
                'sort_order'  => 10,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-B-ALT',
                'parent'      => 'FRA-B',
                'type'        => 'room',
                'code'        => 'FRA-B-ALT',
                'name'        => $isEn ? 'Training Room East (Renovation)' : 'Schulungsraum Ost (Umbau)',
                'description' => $isEn
                    ? 'Temporarily deactivated due to renovation'
                    : 'Vorübergehend wegen Umbauarbeiten deaktiviert',
                'sort_order'  => 90,
                'is_active'   => false,
            ],
            // Praxisbeispiel: Raum direkt unter Standort (ohne Gebäude/Etage)
            [
                'key'         => 'FRA-PF',
                'parent'      => 'FRA',
                'type'        => 'room',
                'code'        => 'FRA-PF',
                'name'        => $isEn ? 'Gatehouse & Security' : 'Pforte & Werkschutz',
                'description' => $isEn
                    ? 'Campus gate access control and key management lodge'
                    : 'Zufahrtskontrolle und Schlüsselausgabe direkt am Campus-Eingang',
                'sort_order'  => 90,
                'is_active'   => true,
            ],

            // --- Standort 2: Ausweichrechenzentrum Frankfurt-Ost (DR) ---
            [
                'key'         => 'FRA-DR',
                'parent'      => null,
                'type'        => 'site',
                'code'        => 'FRA-DR',
                'name'        => $isEn ? 'Frankfurt East Site (DR)' : 'Standort Frankfurt-Ost (DR)',
                'description' => $isEn
                    ? 'Geo-redundant failover site for backups, replication, and disaster recovery'
                    : 'Georedundanter Ausweichstandort für Backup, Replikation und Disaster Recovery',
                'sort_order'  => 20,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-DC2',
                'parent'      => 'FRA-DR',
                'type'        => 'building',
                'code'        => 'FRA-DC2',
                'name'        => $isEn ? 'DC-Frankfurt-2' : 'RZ-Frankfurt-2',
                'description' => $isEn
                    ? 'External colocation data center in Frankfurt East'
                    : 'Externes Colocation-Rechenzentrum im Frankfurter Osten',
                'sort_order'  => 10,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-DC2-EG',
                'parent'      => 'FRA-DC2',
                'type'        => 'floor',
                'code'        => 'FRA-DC2-EG',
                'name'        => $isEn ? 'Ground Floor (Colocation)' : 'Erdgeschoss (Colocation)',
                'description' => $isEn
                    ? 'Secured colocation floor with biometric access control'
                    : 'Gesicherter Colocation-Bereich mit biometrischer Zugangskontrolle',
                'sort_order'  => 10,
                'is_active'   => true,
            ],
            [
                'key'         => 'FRA-DC2-R04',
                'parent'      => 'FRA-DC2-EG',
                'type'        => 'room',
                'code'        => 'FRA-DC2-R04',
                'name'        => $isEn ? 'DR Cage / Rack 04' : 'Sicherheitskäfig DR / Rack 04',
                'description' => $isEn
                    ? 'Access-controlled DR cage for backup storage and standby databases'
                    : 'Zutrittsgeschützter DR-Käfig für Backup-Storage und Standby-Datenbanken',
                'sort_order'  => 10,
                'is_active'   => true,
            ],

            // --- Standort 3: Niederlassung München ---
            [
                'key'         => 'MUC',
                'parent'      => null,
                'type'        => 'site',
                'code'        => 'MUC',
                'name'        => $isEn ? 'Munich Branch' : 'Niederlassung München',
                'description' => $isEn
                    ? 'Southern Germany branch office for sales, internal audit, and project teams'
                    : 'Süddeutsche Niederlassung für Vertrieb, Revision und Projektteams',
                'sort_order'  => 30,
                'is_active'   => true,
            ],
            [
                'key'         => 'MUC-S',
                'parent'      => 'MUC',
                'type'        => 'building',
                'code'        => 'MUC-S',
                'name'        => $isEn ? 'South Office Building' : 'Bürogebäude Süd',
                'description' => $isEn
                    ? 'Office building at Munich East campus'
                    : 'Bürogebäude am Standort München-Ost',
                'sort_order'  => 10,
                'is_active'   => true,
            ],
            [
                'key'         => 'MUC-S-1OG',
                'parent'      => 'MUC-S',
                'type'        => 'floor',
                'code'        => 'MUC-S-1OG',
                'name'        => $isEn ? '1st Floor' : '1. OG',
                'description' => $isEn
                    ? 'Internal audit, compliance, and meeting rooms'
                    : 'Interne Revision, Compliance und Besprechungsräume',
                'sort_order'  => 10,
                'is_active'   => true,
            ],
            [
                'key'         => 'MUC-S-105',
                'parent'      => 'MUC-S-1OG',
                'type'        => 'room',
                'code'        => 'MUC-S-105',
                'name'        => $isEn ? 'Office 1.05 (Internal Audit)' : 'Büro 1.05 (Interne Revision)',
                'description' => $isEn
                    ? 'Workstations for internal audit and compliance reviews'
                    : 'Arbeitsplätze für Interne Revision und Compliance-Prüfungen',
                'sort_order'  => 10,
                'is_active'   => true,
            ],
            [
                'key'         => 'MUC-S-110',
                'parent'      => 'MUC-S-1OG',
                'type'        => 'room',
                'code'        => 'MUC-S-110',
                'name'        => $isEn ? 'Meeting Room Isar' : 'Besprechungsraum Isar',
                'description' => $isEn
                    ? 'Client and project meeting room (up to 8 people)'
                    : 'Kunden- und Projektbesprechungsraum (bis 8 Personen)',
                'sort_order'  => 20,
                'is_active'   => true,
            ],
            [
                'key'         => 'MUC-S-2OG',
                'parent'      => 'MUC-S',
                'type'        => 'floor',
                'code'        => 'MUC-S-2OG',
                'name'        => $isEn ? '2nd Floor' : '2. OG',
                'description' => $isEn
                    ? 'Regional sales and local network infrastructure'
                    : 'Regionalvertrieb und lokale Netzwerkinfrastruktur',
                'sort_order'  => 20,
                'is_active'   => true,
            ],
            [
                'key'         => 'MUC-S-201',
                'parent'      => 'MUC-S-2OG',
                'type'        => 'room',
                'code'        => 'MUC-S-201',
                'name'        => $isEn ? 'Open-Plan Sales Office' : 'Großraumbüro Vertrieb',
                'description' => $isEn
                    ? 'Flexible desk-sharing workstations for regional sales'
                    : 'Flexible Desk-Sharing-Arbeitsplätze für den Regionalvertrieb',
                'sort_order'  => 10,
                'is_active'   => true,
            ],
            [
                'key'         => 'MUC-S-NET',
                'parent'      => 'MUC-S-2OG',
                'type'        => 'room',
                'code'        => 'MUC-S-NET',
                'name'        => $isEn ? 'Munich Network Closet' : 'Netzwerkknoten München',
                'description' => $isEn
                    ? 'Floor distribution rack, WAN uplink, and local Wi-Fi controller'
                    : 'Etagenverteiler, WAN-Anbindung und lokaler WLAN-Controller',
                'sort_order'  => 20,
                'is_active'   => true,
            ],
        ];

        $existingById = [];
        $existingByCode = [];
        $existingByParentName = [];

        try {
            $stmtExisting = $pdo->query("SELECT `id`, `parent_id`, `code`, `name` FROM `locations`");
            $rows = $stmtExisting !== false ? $stmtExisting->fetchAll(PDO::FETCH_ASSOC) : [];
            if (is_array($rows)) {
                foreach ($rows as $row) {
                    $id = (int) ($row['id'] ?? 0);
                    if ($id <= 0) {
                        continue;
                    }
                    $pid = isset($row['parent_id']) && $row['parent_id'] !== null && (int) $row['parent_id'] > 0
                        ? (int) $row['parent_id']
                        : 0;
                    $name = trim((string) ($row['name'] ?? ''));
                    $code = isset($row['code']) ? strtoupper(trim((string) $row['code'])) : '';

                    $existingById[$id] = ['id' => $id, 'parent_id' => $pid, 'name' => $name];
                    if ($code !== '') {
                        $existingByCode[$code] = $id;
                    }
                    if ($name !== '') {
                        $existingByParentName[$pid . '|' . $toLower($name)] = $id;
                    }
                }
            }
        } catch (Throwable) {
            // Tolerieren falls Minimal-/Mock-Schema
        }

        $resolveFullPath = static function (int $id) use (&$existingById, $pathSep): string {
            $segments = [];
            $visited = [];
            $cursor = $id;
            while ($cursor > 0 && isset($existingById[$cursor]) && !isset($visited[$cursor])) {
                $visited[$cursor] = true;
                array_unshift($segments, $existingById[$cursor]['name']);
                $cursor = $existingById[$cursor]['parent_id'];
            }
            return implode($pathSep, $segments);
        };

        $stmtInsertLoc = $pdo->prepare("
            INSERT INTO `locations` (
                `parent_id`, `type`, `name`, `code`, `description`, `sort_order`, `is_active`, `created_at`, `updated_at`
            ) VALUES (
                :parent_id, :type, :name, :code, :description, :sort_order, :is_active, :created_at, :updated_at
            )
        ");

        $resolved = [];
        $createdLocations = 0;

        foreach ($locationDefinitions as $def) {
            $parentId = null;
            if ($def['parent'] !== null) {
                if (!isset($resolved[$def['parent']])) {
                    continue;
                }
                $parentId = (int) $resolved[$def['parent']]['id'];
            }
            $parentKey = $parentId ?? 0;
            $codeKey = strtoupper(trim($def['code']));
            $siblingKey = $parentKey . '|' . $toLower(trim($def['name']));

            $existingId = $existingByCode[$codeKey] ?? ($existingByParentName[$siblingKey] ?? null);
            if ($existingId !== null && $existingId > 0) {
                $resolved[$def['key']] = [
                    'id'        => $existingId,
                    'full_path' => $resolveFullPath($existingId),
                ];
                continue;
            }

            $stmtInsertLoc->execute([
                ':parent_id'   => $parentId,
                ':type'        => $def['type'],
                ':name'        => $def['name'],
                ':code'        => $def['code'],
                ':description' => $def['description'],
                ':sort_order'  => $def['sort_order'],
                ':is_active'   => $def['is_active'] ? 1 : 0,
                ':created_at'  => $nowUtcStr,
                ':updated_at'  => $nowUtcStr,
            ]);
            $newId = (int) $pdo->lastInsertId();
            if ($newId <= 0) {
                continue;
            }

            $existingById[$newId] = ['id' => $newId, 'parent_id' => $parentKey, 'name' => $def['name']];
            $existingByCode[$codeKey] = $newId;
            $existingByParentName[$siblingKey] = $newId;

            $resolved[$def['key']] = [
                'id'        => $newId,
                'full_path' => $resolveFullPath($newId),
            ];
            $stats['locations']++;
            $createdLocations++;
        }

        // Demo-Benutzerkonten idempotent mit realistischen Arbeitsplatz-Standorten verknüpfen (nur wo noch NULL)
        if ($resolved !== [] && self::columnExists($pdo, 'users', 'location_id')) {
            $userLocationAssignments = [
                'admin'     => 'FRA-A-201',
                'admin2'    => 'FRA-A-201',
                'teamlead'  => 'FRA-A-204',
                'agent'     => 'FRA-A-204',
                'approver'  => 'FRA-A-301',
                'requester' => 'FRA-A-312',
                'revisor'   => 'MUC-S-105',
            ];
            try {
                $stmtAssignUserLoc = $pdo->prepare("
                    UPDATE `users`
                    SET `location_id` = :location_id
                    WHERE `username` = :username AND `location_id` IS NULL
                ");
                foreach ($userLocationAssignments as $username => $locKey) {
                    if (!isset($resolved[$locKey])) {
                        continue;
                    }
                    $stmtAssignUserLoc->execute([
                        ':location_id' => $resolved[$locKey]['id'],
                        ':username'    => $username,
                    ]);
                }
            } catch (Throwable) {
                // Nicht-blockierend bei Minimal-/Mock-Schema
            }
        }

        if ($createdLocations > 0) {
            $log($isEn
                ? "[OK] {$createdLocations} hierarchical locations (sites, buildings, floors, rooms) created."
                : "[OK] {$createdLocations} hierarchische Standorte (Standorte, Gebäude, Etagen, Räume) angelegt.");
        }

        return $resolved;
    }

    /**
     * Kürzt aufgelöste Standortpfade portabel auf das 150-Zeichen-Limit von `configuration_items.location`.
     */
    private static function truncateSeedLocationPath(string $fullPath): string
    {
        return function_exists('mb_substr')
            ? mb_substr($fullPath, 0, 150, 'UTF-8')
            : substr($fullPath, 0, 150);
    }

    /**
     * Legt ein realitätsnahes CMDB-Inventar über alle 6 CI-Typen und 4 Lebenszyklus-Status
     * sowie eine mehrstufige Abhängigkeits-Topologie (alle 5 Relationstypen) idempotent an.
     *
     * @param callable(string): void $log
     * @param array<string, int> $stats
     * @param array<string, array{id: int, full_path: string}> $locationMap
     */
    private static function seedCmdbDemoData(PDO $pdo, string $locale, callable $log, array &$stats, array $locationMap = []): void
    {
        if (!self::tableExists($pdo, 'configuration_items')) {
            return;
        }

        $isEn = ($locale === 'en');
        $nowUtc = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $nowUtcStr = $nowUtc->format('Y-m-d H:i:s');
        $recentSyncStr = $nowUtc->modify('-2 hours')->format('Y-m-d H:i:s');

        $userMap = $pdo->query("SELECT `username`, `id` FROM `users`")->fetchAll(PDO::FETCH_KEY_PAIR);
        $adminId    = isset($userMap['admin']) ? (int) $userMap['admin'] : 1;
        $teamleadId = isset($userMap['teamlead']) ? (int) $userMap['teamlead'] : $adminId;
        $agentId    = isset($userMap['agent']) ? (int) $userMap['agent'] : $adminId;

        $dc1 = $isEn ? 'DC-Frankfurt-1' : 'RZ-Frankfurt-1';
        $dc2 = $isEn ? 'DC-Frankfurt-2' : 'RZ-Frankfurt-2';
        $hq  = $isEn ? 'Frankfurt HQ' : 'Standort Frankfurt';

        $hasDiscoveryCols = self::columnExists($pdo, 'configuration_items', 'asset_tag')
            && self::columnExists($pdo, 'configuration_items', 'barcode_data')
            && self::columnExists($pdo, 'configuration_items', 'last_discovery_sync_at')
            && self::columnExists($pdo, 'configuration_items', 'discovery_source');
        $hasLocationIdCol = $locationMap !== [] && self::columnExists($pdo, 'configuration_items', 'location_id');

        $ciDefinitions = [
            // --- Netzwerk & Sicherheit (network) ---
            [
                'ci_number'        => 'CI-NET-001',
                'name'             => 'Core Spine Switch A',
                'type'             => 'network',
                'status'           => 'operational',
                'owner_id'         => $adminId,
                'location_key'     => 'FRA-DC1-CORE',
                'location'         => "{$dc1} / Core Rack",
                'ip_address'       => '10.100.0.1',
                'asset_tag'        => 'AST-NET-001',
                'barcode_data'     => 'SA-NET-001',
                'discovery_source' => 'snmp_scanner',
                'last_sync'        => $recentSyncStr,
                'attributes'       => [
                    'device_model'     => 'Cisco Nexus 9300',
                    'port_count'       => 48,
                    'management_vlan'  => 10,
                    'firmware_version' => '10.3.4a',
                ],
            ],
            [
                'ci_number'        => 'CI-NET-002',
                'name'             => $isEn ? 'Core Spine Switch B (Redundancy)' : 'Core Spine Switch B (Redundanz)',
                'type'             => 'network',
                'status'           => 'operational',
                'owner_id'         => $adminId,
                'location_key'     => 'FRA-DC1-CORE',
                'location'         => "{$dc1} / Core Rack",
                'ip_address'       => '10.100.0.2',
                'asset_tag'        => 'AST-NET-002',
                'barcode_data'     => 'SA-NET-002',
                'discovery_source' => 'snmp_scanner',
                'last_sync'        => $recentSyncStr,
                'attributes'       => [
                    'device_model'     => 'Cisco Nexus 9300',
                    'port_count'       => 48,
                    'management_vlan'  => 10,
                    'firmware_version' => '10.3.4a',
                ],
            ],
            [
                'ci_number'        => 'CI-NET-003',
                'name'             => 'Perimeter Firewall Cluster',
                'type'             => 'network',
                'status'           => 'operational',
                'owner_id'         => $teamleadId,
                'location_key'     => 'FRA-DC1-DMZ',
                'location'         => 'DMZ Frankfurt / Rack 01',
                'ip_address'       => '198.51.100.1',
                'asset_tag'        => 'AST-NET-011',
                'barcode_data'     => 'SA-FW-001',
                'discovery_source' => 'snmp_scanner',
                'last_sync'        => $recentSyncStr,
                'attributes'       => [
                    'device_model'     => 'Palo Alto PA-3420 HA',
                    'port_count'       => 16,
                    'management_vlan'  => 99,
                    'firmware_version' => '11.1.4-h2',
                ],
            ],
            [
                'ci_number'        => 'CI-GW-001',
                'name'             => 'Corporate VPN Gateway',
                'type'             => 'network',
                'status'           => 'operational',
                'owner_id'         => $adminId,
                'location_key'     => 'FRA-DC1-DMZ',
                'location'         => 'DMZ Frankfurt',
                'ip_address'       => '203.0.113.10',
                'asset_tag'        => 'AST-NET-010',
                'barcode_data'     => 'SA-GW-001',
                'discovery_source' => 'snmp_scanner',
                'last_sync'        => $recentSyncStr,
                'attributes'       => [
                    'device_model'     => 'FortiGate 600F',
                    'port_count'       => 24,
                    'management_vlan'  => 99,
                    'firmware_version' => 'v9.4.2',
                    'max_tunnels'      => 500,
                ],
            ],

            // --- Server & Virtualisierung (server) ---
            [
                'ci_number'        => 'CI-SRV-002',
                'name'             => 'VMware ESXi Host 01 (Prod)',
                'type'             => 'server',
                'status'           => 'operational',
                'owner_id'         => $adminId,
                'location_key'     => 'FRA-DC1-CORE',
                'location'         => "{$dc1} / Rack 10",
                'ip_address'       => '10.100.1.10',
                'asset_tag'        => 'AST-SRV-010',
                'barcode_data'     => 'SA-ESXI-001',
                'discovery_source' => 'vcenter_sync',
                'last_sync'        => $recentSyncStr,
                'attributes'       => [
                    'os'         => 'VMware ESXi 8.0 U3',
                    'cpu_cores'  => 64,
                    'ram_gb'     => 512,
                    'storage_tb' => 16,
                    'is_virtual' => false,
                ],
            ],
            [
                'ci_number'        => 'CI-SRV-003',
                'name'             => 'VMware ESXi Host 02 (Prod)',
                'type'             => 'server',
                'status'           => 'operational',
                'owner_id'         => $adminId,
                'location_key'     => 'FRA-DC1-CORE',
                'location'         => "{$dc1} / Rack 10",
                'ip_address'       => '10.100.1.11',
                'asset_tag'        => 'AST-SRV-011',
                'barcode_data'     => 'SA-ESXI-002',
                'discovery_source' => 'vcenter_sync',
                'last_sync'        => $recentSyncStr,
                'attributes'       => [
                    'os'         => 'VMware ESXi 8.0 U3',
                    'cpu_cores'  => 64,
                    'ram_gb'     => 512,
                    'storage_tb' => 16,
                    'is_virtual' => false,
                ],
            ],
            [
                'ci_number'        => 'CI-SRV-001',
                'name'             => 'ERP Core Application Server',
                'type'             => 'server',
                'status'           => 'operational',
                'owner_id'         => $adminId,
                'location_key'     => 'FRA-DC1-APP',
                'location'         => "{$dc1} / Rack 12",
                'ip_address'       => '10.100.1.15',
                'asset_tag'        => 'AST-SRV-001',
                'barcode_data'     => 'SA-SRV-001',
                'discovery_source' => 'agent_linux',
                'last_sync'        => $recentSyncStr,
                'attributes'       => [
                    'os'         => 'Ubuntu 24.04 LTS',
                    'cpu_cores'  => 16,
                    'ram_gb'     => 64,
                    'storage_tb' => 2,
                    'is_virtual' => true,
                ],
            ],
            [
                'ci_number'        => 'CI-SRV-004',
                'name'             => 'Web Reverse Proxy & Load Balancer',
                'type'             => 'server',
                'status'           => 'operational',
                'owner_id'         => $adminId,
                'location_key'     => 'FRA-DC1-DMZ',
                'location'         => 'DMZ Frankfurt / Rack 02',
                'ip_address'       => '10.100.1.20',
                'asset_tag'        => 'AST-SRV-020',
                'barcode_data'     => 'SA-WEB-001',
                'discovery_source' => 'agent_linux',
                'last_sync'        => $recentSyncStr,
                'attributes'       => [
                    'os'         => 'Debian 12 Bookworm',
                    'cpu_cores'  => 8,
                    'ram_gb'     => 16,
                    'storage_tb' => 1,
                    'is_virtual' => true,
                ],
            ],
            [
                'ci_number'        => 'CI-SRV-005',
                'name'             => 'Backup & Archive Storage Server',
                'type'             => 'server',
                'status'           => 'maintenance',
                'owner_id'         => $adminId,
                'location_key'     => 'FRA-DC2-R04',
                'location'         => "{$dc2} / Rack 04",
                'ip_address'       => '10.100.3.10',
                'asset_tag'        => 'AST-SRV-030',
                'barcode_data'     => 'SA-BKP-001',
                'discovery_source' => 'agent_linux',
                'last_sync'        => $recentSyncStr,
                'attributes'       => [
                    'os'         => 'Rocky Linux 9.4',
                    'cpu_cores'  => 16,
                    'ram_gb'     => 128,
                    'storage_tb' => 64,
                    'is_virtual' => false,
                ],
            ],
            [
                'ci_number'        => 'CI-SRV-099',
                'name'             => $isEn ? 'Legacy File Server (Decommissioned)' : 'Legacy File Server (Altbestand)',
                'type'             => 'server',
                'status'           => 'decommissioned',
                'owner_id'         => $adminId,
                'location_key'     => 'FRA-B-LAG',
                'location'         => $isEn ? 'Storage Room Frankfurt' : 'Lager Frankfurt',
                'ip_address'       => '10.100.9.99',
                'asset_tag'        => 'AST-SRV-099',
                'barcode_data'     => 'SA-LEG-099',
                'discovery_source' => null,
                'last_sync'        => null,
                'attributes'       => [
                    'os'         => 'Windows Server 2016 Standard',
                    'cpu_cores'  => 8,
                    'ram_gb'     => 32,
                    'storage_tb' => 4,
                    'is_virtual' => false,
                ],
            ],

            // --- Datenbanken & Caching (database) ---
            [
                'ci_number'        => 'CI-DB-001',
                'name'             => 'PostgreSQL Primary Cluster',
                'type'             => 'database',
                'status'           => 'operational',
                'owner_id'         => $adminId,
                'location_key'     => 'FRA-DC1-APP',
                'location'         => "{$dc1} / Rack 14",
                'ip_address'       => '10.100.2.10',
                'asset_tag'        => 'AST-DB-001',
                'barcode_data'     => 'SA-DB-001',
                'discovery_source' => 'db_discovery',
                'last_sync'        => $recentSyncStr,
                'attributes'       => [
                    'engine'                => 'PostgreSQL',
                    'version'               => '16.4',
                    'port'                  => 5432,
                    'backup_retention_days' => 30,
                    'storage_tb'            => 4,
                ],
            ],
            [
                'ci_number'        => 'CI-DB-002',
                'name'             => 'PostgreSQL Standby Replica (DR)',
                'type'             => 'database',
                'status'           => 'degraded',
                'owner_id'         => $adminId,
                'location_key'     => 'FRA-DC2-R04',
                'location'         => "{$dc2} / Rack 04",
                'ip_address'       => '10.100.2.11',
                'asset_tag'        => 'AST-DB-002',
                'barcode_data'     => 'SA-DB-002',
                'discovery_source' => 'db_discovery',
                'last_sync'        => $recentSyncStr,
                'attributes'       => [
                    'engine'                => 'PostgreSQL',
                    'version'               => '16.4',
                    'port'                  => 5432,
                    'backup_retention_days' => 30,
                    'replication_mode'      => 'async-streaming',
                ],
            ],
            [
                'ci_number'        => 'CI-DB-003',
                'name'             => 'Redis Session & Cache Cluster',
                'type'             => 'database',
                'status'           => 'operational',
                'owner_id'         => $teamleadId,
                'location_key'     => 'FRA-DC1-APP',
                'location'         => "{$dc1} / Rack 14",
                'ip_address'       => '10.100.2.20',
                'asset_tag'        => 'AST-DB-003',
                'barcode_data'     => 'SA-REDIS-001',
                'discovery_source' => 'db_discovery',
                'last_sync'        => $recentSyncStr,
                'attributes'       => [
                    'engine'                => 'Redis',
                    'version'               => '7.2.5',
                    'port'                  => 6379,
                    'backup_retention_days' => 7,
                ],
            ],

            // --- Software & Middleware (software) ---
            [
                'ci_number'        => 'CI-SW-001',
                'name'             => 'ProxySQL Connection Pooler',
                'type'             => 'software',
                'status'           => 'operational',
                'owner_id'         => $agentId,
                'location_key'     => 'FRA-DC1-APP',
                'location'         => "{$dc1} / Rack 12",
                'ip_address'       => '10.100.1.16',
                'asset_tag'        => null,
                'barcode_data'     => null,
                'discovery_source' => 'agent_linux',
                'last_sync'        => $recentSyncStr,
                'attributes'       => [
                    'version'         => '2.6.3',
                    'license_type'    => 'Open Source',
                    'license_key'     => 'GPL-3.0',
                    'max_connections' => 2000,
                ],
            ],
            [
                'ci_number'        => 'CI-SW-002',
                'name'             => 'ServiceAnker ITSM Portal',
                'type'             => 'software',
                'status'           => 'operational',
                'owner_id'         => $teamleadId,
                'location_key'     => 'FRA-DC1-APP',
                'location'         => "{$dc1} / Rack 12",
                'ip_address'       => '10.100.1.25',
                'asset_tag'        => null,
                'barcode_data'     => null,
                'discovery_source' => null,
                'last_sync'        => null,
                'attributes'       => [
                    'version'        => '1.1.0',
                    'license_type'   => 'Kauf-Lizenz',
                    'license_key'    => 'SA-ENT-2026-001',
                    'license_expiry' => '2027-12-31',
                ],
            ],
            [
                'ci_number'        => 'CI-SW-003',
                'name'             => 'Prometheus & Grafana Monitoring Stack',
                'type'             => 'software',
                'status'           => 'operational',
                'owner_id'         => $agentId,
                'location_key'     => 'FRA-DC1-CORE',
                'location'         => "{$dc1} / Rack 11",
                'ip_address'       => '10.100.1.30',
                'asset_tag'        => null,
                'barcode_data'     => null,
                'discovery_source' => 'agent_linux',
                'last_sync'        => $recentSyncStr,
                'attributes'       => [
                    'version'             => '2.53.1 / 11.2',
                    'license_type'        => 'Open Source',
                    'scrape_interval_sec' => 15,
                ],
            ],

            // --- Cloud-Dienste (cloud_service, bewusst Freitext-Standort ohne physische location_id) ---
            [
                'ci_number'        => 'CI-CLD-001',
                'name'             => 'Microsoft 365 & Exchange Online',
                'type'             => 'cloud_service',
                'status'           => 'operational',
                'owner_id'         => $teamleadId,
                'location_key'     => null,
                'location'         => 'Microsoft Cloud Germany (Frankfurt)',
                'ip_address'       => null,
                'asset_tag'        => null,
                'barcode_data'     => null,
                'discovery_source' => 'cloud_api',
                'last_sync'        => $recentSyncStr,
                'attributes'       => [
                    'provider'     => 'Microsoft Azure',
                    'region'       => 'germanywestcentral',
                    'tenant_id'    => '7a9c-serviceanker-prod',
                    'service_tier' => 'Enterprise E3',
                ],
            ],
            [
                'ci_number'        => 'CI-CLD-002',
                'name'             => 'Entra ID / OIDC Identity Provider',
                'type'             => 'cloud_service',
                'status'           => 'operational',
                'owner_id'         => $adminId,
                'location_key'     => null,
                'location'         => 'Microsoft Cloud EU',
                'ip_address'       => null,
                'asset_tag'        => null,
                'barcode_data'     => null,
                'discovery_source' => 'cloud_api',
                'last_sync'        => $recentSyncStr,
                'attributes'       => [
                    'provider'     => 'Microsoft Azure',
                    'region'       => 'eu-central',
                    'tenant_id'    => '7a9c-serviceanker-idp',
                    'service_tier' => 'Entra ID P2',
                ],
            ],

            // --- Arbeitsplatzrechner (workstation) ---
            [
                'ci_number'        => 'CI-WKS-001',
                'name'             => $isEn
                    ? 'Corporate Laptop ThinkPad T14s (Finance)'
                    : 'Dienst-Notebook ThinkPad T14s (Finanzen)',
                'type'             => 'workstation',
                'status'           => 'operational',
                'owner_id'         => $agentId,
                'location_key'     => 'FRA-A-312',
                'location'         => $isEn ? "{$hq} / Office 3.12" : "{$hq} / Büro 3.12",
                'ip_address'       => '10.100.50.42',
                'asset_tag'        => 'AST-WKS-101',
                'barcode_data'     => 'SA-NB-0101',
                'discovery_source' => 'intune_mdm',
                'last_sync'        => $recentSyncStr,
                'attributes'       => [
                    'os'            => 'Windows 11 Enterprise 24H2',
                    'serial_number' => 'PF4X9K2L',
                    'ram_gb'        => 32,
                    'primary_user'  => $isEn ? 'Sabine Miller' : 'Sabine Musterfrau',
                ],
            ],
            [
                'ci_number'        => 'CI-WKS-002',
                'name'             => $isEn
                    ? 'Admin Workstation MacBook Pro 16 (IT Ops)'
                    : 'Admin-Workstation MacBook Pro 16 (IT-Betrieb)',
                'type'             => 'workstation',
                'status'           => 'operational',
                'owner_id'         => $adminId,
                'location_key'     => 'FRA-A-204',
                'location'         => $isEn ? "{$hq} / Office 2.04" : "{$hq} / Büro 2.04",
                'ip_address'       => '10.100.50.15',
                'asset_tag'        => 'AST-WKS-102',
                'barcode_data'     => 'SA-NB-0102',
                'discovery_source' => 'jamf_mdm',
                'last_sync'        => $recentSyncStr,
                'attributes'       => [
                    'os'            => 'macOS Sequoia 15.1',
                    'serial_number' => 'C02ZX89QMD6T',
                    'ram_gb'        => 36,
                    'primary_user'  => 'Alex Support',
                ],
            ],
        ];

        $stmtFindCi = $pdo->prepare("SELECT `id` FROM `configuration_items` WHERE `ci_number` = :ci_number LIMIT 1");
        $stmtInsertCi = $hasDiscoveryCols
            ? $pdo->prepare("
                INSERT INTO `configuration_items` (
                    `ci_number`, `asset_tag`, `barcode_data`, `name`, `type`, `status`,
                    `owner_id`, `location`, `ip_address`, `attributes`,
                    `created_at`, `last_discovery_sync_at`, `discovery_source`
                ) VALUES (
                    :ci_number, :asset_tag, :barcode_data, :name, :type, :status,
                    :owner_id, :location, :ip_address, :attributes,
                    :created_at, :last_sync, :discovery_source
                )
            ")
            : $pdo->prepare("
                INSERT INTO `configuration_items` (
                    `ci_number`, `name`, `type`, `status`, `owner_id`, `location`, `ip_address`, `attributes`, `created_at`
                ) VALUES (
                    :ci_number, :name, :type, :status, :owner_id, :location, :ip_address, :attributes, :created_at
                )
            ");

        $stmtCheckTag = $hasDiscoveryCols
            ? $pdo->prepare("SELECT `id` FROM `configuration_items` WHERE `asset_tag` = :asset_tag LIMIT 1")
            : null;
        $stmtBackfillTag = $hasDiscoveryCols
            ? $pdo->prepare("
                UPDATE `configuration_items`
                SET `asset_tag` = :asset_tag, `barcode_data` = :barcode_data,
                    `discovery_source` = :discovery_source, `last_discovery_sync_at` = :last_sync
                WHERE `id` = :id AND `asset_tag` IS NULL
            ")
            : null;
        $stmtLinkCiLocation = $hasLocationIdCol
            ? $pdo->prepare("
                UPDATE `configuration_items`
                SET `location_id` = :location_id, `location` = :location
                WHERE `id` = :id AND `location_id` IS NULL
            ")
            : null;

        $ciIdMap = [];
        $createdCis = 0;

        foreach ($ciDefinitions as $ci) {
            $locKey = $ci['location_key'] ?? null;
            $locEntry = ($hasLocationIdCol && is_string($locKey) && isset($locationMap[$locKey]))
                ? $locationMap[$locKey]
                : null;
            $effectiveLocationText = $locEntry !== null
                ? self::truncateSeedLocationPath((string) $locEntry['full_path'])
                : (string) $ci['location'];

            $stmtFindCi->execute([':ci_number' => $ci['ci_number']]);
            $existingId = $stmtFindCi->fetchColumn();

            if ($existingId !== false && $existingId !== null && (int) $existingId > 0) {
                $ciId = (int) $existingId;
                $ciIdMap[$ci['ci_number']] = $ciId;
                // Bei Upgrade einer bereits geseedeten Dev-DB fehlende Asset-Tags/Barcodes vorsichtig nachziehen
                if ($hasDiscoveryCols && $ci['asset_tag'] !== null && $stmtCheckTag !== null && $stmtBackfillTag !== null) {
                    try {
                        $stmtCheckTag->execute([':asset_tag' => $ci['asset_tag']]);
                        if ($stmtCheckTag->fetchColumn() === false) {
                            $stmtBackfillTag->execute([
                                ':asset_tag'        => $ci['asset_tag'],
                                ':barcode_data'     => $ci['barcode_data'],
                                ':discovery_source' => $ci['discovery_source'],
                                ':last_sync'        => $ci['last_sync'],
                                ':id'               => $ciId,
                            ]);
                        }
                    } catch (Throwable) {
                        // Nicht-blockierend bei Minimal-/Mock-Schema
                    }
                }
                // Ebenso fehlende strukturierte Standort-Verknüpfung vorsichtig nachziehen (überschreibt keine manuellen Werte)
                if ($stmtLinkCiLocation !== null && $locEntry !== null) {
                    try {
                        $stmtLinkCiLocation->execute([
                            ':location_id' => $locEntry['id'],
                            ':location'    => $effectiveLocationText,
                            ':id'          => $ciId,
                        ]);
                    } catch (Throwable) {
                        // Nicht-blockierend bei Minimal-/Mock-Schema
                    }
                }
                continue;
            }

            $params = [
                ':ci_number'  => $ci['ci_number'],
                ':name'       => $ci['name'],
                ':type'       => $ci['type'],
                ':status'     => $ci['status'],
                ':owner_id'   => $ci['owner_id'],
                ':location'   => $effectiveLocationText,
                ':ip_address' => $ci['ip_address'],
                ':attributes' => json_encode($ci['attributes'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ':created_at' => $nowUtcStr,
            ];
            if ($hasDiscoveryCols) {
                $params[':asset_tag']        = $ci['asset_tag'];
                $params[':barcode_data']     = $ci['barcode_data'];
                $params[':last_sync']        = $ci['last_sync'];
                $params[':discovery_source'] = $ci['discovery_source'];
            }

            $stmtInsertCi->execute($params);
            $newCiId = (int) $pdo->lastInsertId();
            $ciIdMap[$ci['ci_number']] = $newCiId;
            if ($stmtLinkCiLocation !== null && $locEntry !== null && $newCiId > 0) {
                try {
                    $stmtLinkCiLocation->execute([
                        ':location_id' => $locEntry['id'],
                        ':location'    => $effectiveLocationText,
                        ':id'          => $newCiId,
                    ]);
                } catch (Throwable) {
                    // Nicht-blockierend bei Minimal-/Mock-Schema
                }
            }
            $stats['cmdb_cis']++;
            $createdCis++;
        }

        // Mehrstufige CMDB-Abhängigkeits-Topologie (alle 5 CiRelationType-Werte, keine überlappenden Knotenpaare)
        $coreRelationships = [
            // ERP & Datenbank-Stack
            ['CI-SRV-001', 'CI-DB-001', 'depends_on'],
            ['CI-SRV-001', 'CI-NET-001', 'connects_to'],
            ['CI-SRV-001', 'CI-SRV-002', 'runs_on'],
            ['CI-SRV-001', 'CI-SW-001', 'depends_on'],
            ['CI-SRV-001', 'CI-DB-003', 'depends_on'],
            ['CI-SW-001',  'CI-SRV-002', 'runs_on'],
            ['CI-SW-001',  'CI-DB-001', 'connects_to'],
            ['CI-SW-001',  'CI-DB-002', 'connects_to'],
            ['CI-DB-002',  'CI-DB-001', 'backup_of'],
            ['CI-DB-001',  'CI-SRV-003', 'runs_on'],
            ['CI-DB-001',  'CI-NET-001', 'connects_to'],
            ['CI-DB-002',  'CI-NET-002', 'connects_to'],
            ['CI-DB-003',  'CI-SRV-002', 'runs_on'],
            // Web-, ITSM- & Monitoring-Stack
            ['CI-SW-002',  'CI-SRV-004', 'installed_on'],
            ['CI-SW-002',  'CI-DB-001', 'depends_on'],
            ['CI-SW-002',  'CI-CLD-002', 'depends_on'],
            ['CI-SRV-004', 'CI-SRV-002', 'runs_on'],
            ['CI-SRV-004', 'CI-NET-003', 'connects_to'],
            ['CI-SRV-004', 'CI-SRV-001', 'connects_to'],
            ['CI-SW-003',  'CI-SRV-003', 'installed_on'],
            ['CI-SW-003',  'CI-SRV-001', 'connects_to'],
            ['CI-SW-003',  'CI-DB-001', 'connects_to'],
            // Virtualisierung, Netzwerk-Backbone, Firewall & Backup
            ['CI-SRV-002', 'CI-NET-001', 'connects_to'],
            ['CI-SRV-002', 'CI-NET-002', 'connects_to'],
            ['CI-SRV-003', 'CI-NET-001', 'connects_to'],
            ['CI-SRV-003', 'CI-NET-002', 'connects_to'],
            ['CI-NET-002', 'CI-NET-001', 'backup_of'],
            ['CI-GW-001',  'CI-NET-003', 'connects_to'],
            ['CI-NET-003', 'CI-NET-001', 'connects_to'],
            ['CI-SRV-005', 'CI-DB-001', 'backup_of'],
            ['CI-SRV-005', 'CI-SRV-002', 'backup_of'],
            ['CI-SRV-005', 'CI-NET-002', 'connects_to'],
            // Cloud & Arbeitsplatz-Clients
            ['CI-CLD-001', 'CI-CLD-002', 'depends_on'],
            ['CI-WKS-001', 'CI-GW-001', 'connects_to'],
            ['CI-WKS-001', 'CI-CLD-001', 'depends_on'],
            ['CI-WKS-002', 'CI-GW-001', 'connects_to'],
            ['CI-WKS-002', 'CI-SW-003', 'connects_to'],
        ];

        $createdRels = self::seedCiRelationships($pdo, $coreRelationships, $ciIdMap, $nowUtcStr, $stats);

        if ($createdCis > 0 || $createdRels > 0) {
            $log($isEn
                ? "[OK] {$createdCis} CMDB assets & {$createdRels} topology relationships created."
                : "[OK] {$createdCis} CMDB-Assets & {$createdRels} Topologie-Beziehungen angelegt.");
        }
    }

    /**
     * Verknüpft die durch IrmSeeder angelegten Fach- und Identitäts-CIs (AD, SAP, Jira, Personio)
     * idempotent mit der Standortstruktur (On-Premise-AD) sowie der Kern-Infrastruktur-Topologie.
     *
     * @param callable(string): void $log
     * @param array<string, int> $stats
     * @param array<string, array{id: int, full_path: string}> $locationMap
     */
    private static function seedCmdbPostIrmRelationships(PDO $pdo, string $locale, callable $log, array &$stats, array $locationMap = []): void
    {
        if (!self::tableExists($pdo, 'configuration_items')) {
            return;
        }

        // On-Premise-IRM-CI (Active Directory) mit strukturiertem Serverraum-Standort verknüpfen (nur wo location_id IS NULL)
        if (isset($locationMap['FRA-DC1-CORE']) && self::columnExists($pdo, 'configuration_items', 'location_id')) {
            try {
                $stmtFindAd = $pdo->prepare("SELECT `id` FROM `configuration_items` WHERE `ci_number` = :ci_number LIMIT 1");
                $stmtFindAd->execute([':ci_number' => 'CI-DIR-AD']);
                $adCiId = $stmtFindAd->fetchColumn();
                if ($adCiId !== false && $adCiId !== null && (int) $adCiId > 0) {
                    $pdo->prepare("
                        UPDATE `configuration_items`
                        SET `location_id` = :location_id, `location` = :location
                        WHERE `id` = :id AND `location_id` IS NULL
                    ")->execute([
                        ':location_id' => $locationMap['FRA-DC1-CORE']['id'],
                        ':location'    => self::truncateSeedLocationPath((string) $locationMap['FRA-DC1-CORE']['full_path']),
                        ':id'          => (int) $adCiId,
                    ]);
                }
            } catch (Throwable) {
                // Nicht-blockierend bei Minimal-/Mock-Schema
            }
        }

        if (!self::tableExists($pdo, 'ci_relationships')) {
            return;
        }

        $isEn = ($locale === 'en');
        $nowUtcStr = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $ciIdMap = [];

        $irmTopologyRelationships = [
            ['CI-DIR-AD',   'CI-SRV-003', 'runs_on'],
            ['CI-DIR-AD',   'CI-NET-001', 'connects_to'],
            ['CI-CLD-002',  'CI-DIR-AD',  'connects_to'],
            ['CI-GW-001',   'CI-DIR-AD',  'depends_on'],
            ['CI-APP-SAP',  'CI-DIR-AD',  'depends_on'],
            ['CI-APP-SAP',  'CI-SRV-001', 'connects_to'],
            ['CI-APP-JIRA', 'CI-CLD-002', 'depends_on'],
            ['CI-APP-HR',   'CI-CLD-002', 'depends_on'],
            ['CI-WKS-001',  'CI-APP-SAP', 'depends_on'],
        ];

        $created = self::seedCiRelationships($pdo, $irmTopologyRelationships, $ciIdMap, $nowUtcStr, $stats);
        if ($created > 0) {
            $log($isEn
                ? "[OK] {$created} cross-domain CMDB/IRM topology relationships created."
                : "[OK] {$created} bereichsübergreifende CMDB/IRM-Topologie-Beziehungen angelegt.");
        }
    }

    /**
     * Legt eine Liste gerichteter CI-Beziehungen `(parent_ci_number, child_ci_number, relation_type)`
     * portabel und idempotent an.
     *
     * @param list<array{0: string, 1: string, 2: string}> $relationships
     * @param array<string, int> $ciIdMap
     * @param array<string, int> $stats
     */
    private static function seedCiRelationships(
        PDO $pdo,
        array $relationships,
        array &$ciIdMap,
        string $nowUtcStr,
        array &$stats,
    ): int {
        if (!self::tableExists($pdo, 'ci_relationships')) {
            return 0;
        }

        $stmtFindCi = $pdo->prepare("SELECT `id` FROM `configuration_items` WHERE `ci_number` = :ci_number LIMIT 1");
        $stmtCheckRel = $pdo->prepare("
            SELECT 1 FROM `ci_relationships`
            WHERE `parent_ci_id` = :parent AND `child_ci_id` = :child AND `relation_type` = :rel
            LIMIT 1
        ");
        $stmtInsertRel = $pdo->prepare("
            INSERT INTO `ci_relationships` (`parent_ci_id`, `child_ci_id`, `relation_type`, `created_at`)
            VALUES (:parent, :child, :rel, :created_at)
        ");

        $resolveCiId = static function (string $ciNumber) use (&$ciIdMap, $stmtFindCi): int {
            if (isset($ciIdMap[$ciNumber])) {
                return $ciIdMap[$ciNumber];
            }
            $stmtFindCi->execute([':ci_number' => $ciNumber]);
            $id = $stmtFindCi->fetchColumn();
            $resolved = ($id !== false && $id !== null) ? (int) $id : 0;
            if ($resolved > 0) {
                $ciIdMap[$ciNumber] = $resolved;
            }
            return $resolved;
        };

        $created = 0;
        foreach ($relationships as [$parentNum, $childNum, $relType]) {
            $parentId = $resolveCiId($parentNum);
            $childId  = $resolveCiId($childNum);
            if ($parentId <= 0 || $childId <= 0 || $parentId === $childId) {
                continue;
            }

            $stmtCheckRel->execute([
                ':parent' => $parentId,
                ':child'  => $childId,
                ':rel'    => $relType,
            ]);
            $relExists = $stmtCheckRel->fetchColumn();
            if ($relExists !== false && $relExists !== null) {
                continue;
            }

            $stmtInsertRel->execute([
                ':parent'     => $parentId,
                ':child'      => $childId,
                ':rel'        => $relType,
                ':created_at' => $nowUtcStr,
            ]);
            $stats['cmdb_relationships']++;
            $created++;
        }

        return $created;
    }

    /**
     * Verknüpft Demo-CMDB-Assets mit Tickets, Changes, Verträgen und Status-Page-Diensten
     * und legt eine freigegebene SACM-Produktions-Baseline sowie zwei realistische Drifts an.
     *
     * @param callable(string): void $log
     */
    private static function seedCmdbCrossLinksAndSacmDemoData(PDO $pdo, string $locale, callable $log): void
    {
        if (!self::tableExists($pdo, 'configuration_items')) {
            return;
        }

        $isEn = ($locale === 'en');
        $nowUtc = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $nowUtcStr = $nowUtc->format('Y-m-d H:i:s');
        $baselineTimeStr = $nowUtc->modify('-7 days')->format('Y-m-d H:i:s');

        $userMap = $pdo->query("SELECT `username`, `id` FROM `users`")->fetchAll(PDO::FETCH_KEY_PAIR);
        $adminId    = isset($userMap['admin']) ? (int) $userMap['admin'] : 1;
        $teamleadId = isset($userMap['teamlead']) ? (int) $userMap['teamlead'] : $adminId;
        $approverId = isset($userMap['approver']) ? (int) $userMap['approver'] : $adminId;

        $ciCache = [];
        $stmtFindCi = $pdo->prepare("SELECT `id` FROM `configuration_items` WHERE `ci_number` = :ci_number LIMIT 1");
        $findCiId = static function (string $ciNumber) use (&$ciCache, $stmtFindCi): int {
            if (array_key_exists($ciNumber, $ciCache)) {
                return $ciCache[$ciNumber];
            }
            $stmtFindCi->execute([':ci_number' => $ciNumber]);
            $val = $stmtFindCi->fetchColumn();
            $ciCache[$ciNumber] = ($val !== false && $val !== null) ? (int) $val : 0;
            return $ciCache[$ciNumber];
        };

        // 1. Ticket <-> Asset Links (ticket_asset_links)
        if (self::tableExists($pdo, 'ticket_asset_links') && self::tableExists($pdo, 'tickets')) {
            try {
                $stmtFindTicket = $pdo->prepare("SELECT `id` FROM `tickets` WHERE `ticket_number` = :num LIMIT 1");
                $stmtCheckTal = $pdo->prepare("SELECT 1 FROM `ticket_asset_links` WHERE `ticket_id` = :tid AND `ci_id` = :cid LIMIT 1");
                $stmtInsTal = $pdo->prepare("
                    INSERT INTO `ticket_asset_links` (`ticket_id`, `ci_id`, `impact_type`, `created_at`)
                    VALUES (:tid, :cid, :impact, :created_at)
                ");

                $ticketLinks = [
                    ['INC-2026-00001', 'CI-SRV-001', 'affected'],
                    ['INC-2026-00001', 'CI-DB-001',  'caused_by'],
                    ['INC-2026-00001', 'CI-SW-001',  'affected'],
                    ['SRQ-2026-00002', 'CI-GW-001',  'affected'],
                    ['SRQ-2026-00002', 'CI-WKS-001', 'affected'],
                ];

                $ticketCache = [];
                foreach ($ticketLinks as [$ticketNum, $ciNum, $impact]) {
                    if (!array_key_exists($ticketNum, $ticketCache)) {
                        $stmtFindTicket->execute([':num' => $ticketNum]);
                        $tVal = $stmtFindTicket->fetchColumn();
                        $ticketCache[$ticketNum] = ($tVal !== false && $tVal !== null) ? (int) $tVal : 0;
                    }
                    $tid = $ticketCache[$ticketNum];
                    $cid = $findCiId($ciNum);
                    if ($tid <= 0 || $cid <= 0) {
                        continue;
                    }
                    $stmtCheckTal->execute([':tid' => $tid, ':cid' => $cid]);
                    $exists = $stmtCheckTal->fetchColumn();
                    if ($exists === false || $exists === null) {
                        $stmtInsTal->execute([
                            ':tid'        => $tid,
                            ':cid'        => $cid,
                            ':impact'     => $impact,
                            ':created_at' => $nowUtcStr,
                        ]);
                    }
                }
            } catch (Throwable) {
                // Nicht-blockierend bei Minimal-/Mock-Schema
            }
        }

        // 2. Change <-> Asset Links (change_asset_links)
        $demoChangeId = 0;
        if (self::tableExists($pdo, 'change_asset_links') && self::tableExists($pdo, 'changes')) {
            try {
                $stmtFindChg = $pdo->prepare("SELECT `id` FROM `changes` WHERE `change_number` = :num LIMIT 1");
                $stmtFindChg->execute([':num' => 'CHG#2026-10-20-0001']);
                $chgVal = $stmtFindChg->fetchColumn();
                $demoChangeId = ($chgVal !== false && $chgVal !== null) ? (int) $chgVal : 0;

                if ($demoChangeId > 0) {
                    $stmtCheckCal = $pdo->prepare("SELECT 1 FROM `change_asset_links` WHERE `change_id` = :chg_id AND `ci_id` = :cid LIMIT 1");
                    $stmtInsCal = $pdo->prepare("
                        INSERT INTO `change_asset_links` (`change_id`, `ci_id`, `created_at`)
                        VALUES (:chg_id, :cid, :created_at)
                    ");
                    foreach (['CI-DB-001', 'CI-DB-002', 'CI-SRV-005'] as $ciNum) {
                        $cid = $findCiId($ciNum);
                        if ($cid <= 0) {
                            continue;
                        }
                        $stmtCheckCal->execute([':chg_id' => $demoChangeId, ':cid' => $cid]);
                        $exists = $stmtCheckCal->fetchColumn();
                        if ($exists === false || $exists === null) {
                            $stmtInsCal->execute([
                                ':chg_id'     => $demoChangeId,
                                ':cid'        => $cid,
                                ':created_at' => $nowUtcStr,
                            ]);
                        }
                    }
                }
            } catch (Throwable) {
                // Nicht-blockierend
            }
        }

        // 3. Vertrag <-> Asset Links (contract_asset_links)
        if (self::tableExists($pdo, 'contract_asset_links') && self::tableExists($pdo, 'contracts')) {
            try {
                $stmtFindCtr = $pdo->prepare("SELECT `id` FROM `contracts` WHERE `contract_number` = :num LIMIT 1");
                $stmtFindCtr->execute([':num' => 'CTR-2026-0001']);
                $ctrVal = $stmtFindCtr->fetchColumn();
                $ctrId = ($ctrVal !== false && $ctrVal !== null) ? (int) $ctrVal : 0;

                if ($ctrId > 0) {
                    $stmtCheckLink = $pdo->prepare("SELECT 1 FROM `contract_asset_links` WHERE `contract_id` = :ctr_id AND `ci_item_id` = :cid LIMIT 1");
                    $stmtInsLink = $pdo->prepare("
                        INSERT INTO `contract_asset_links` (`contract_id`, `ci_item_id`, `created_at`)
                        VALUES (:ctr_id, :cid, :created_at)
                    ");
                    foreach (['CI-CLD-001', 'CI-CLD-002'] as $ciNum) {
                        $cid = $findCiId($ciNum);
                        if ($cid <= 0) {
                            continue;
                        }
                        $stmtCheckLink->execute([':ctr_id' => $ctrId, ':cid' => $cid]);
                        $exists = $stmtCheckLink->fetchColumn();
                        if ($exists === false || $exists === null) {
                            $stmtInsLink->execute([
                                ':ctr_id'     => $ctrId,
                                ':cid'        => $cid,
                                ':created_at' => $nowUtcStr,
                            ]);
                        }
                    }
                }
            } catch (Throwable) {
                // Nicht-blockierend
            }
        }

        // 4. Status-Page Monitored Services mit Kern-CIs verknüpfen (nur wo ci_id IS NULL)
        if (self::tableExists($pdo, 'monitored_services')) {
            try {
                $stmtLinkSvc = $pdo->prepare("
                    UPDATE `monitored_services`
                    SET `ci_id` = :cid
                    WHERE `display_order` = :ord AND `ci_id` IS NULL
                ");
                foreach ([10 => 'CI-CLD-001', 20 => 'CI-GW-001', 30 => 'CI-SRV-001'] as $order => $ciNum) {
                    $cid = $findCiId($ciNum);
                    if ($cid > 0) {
                        $stmtLinkSvc->execute([':cid' => $cid, ':ord' => $order]);
                    }
                }
            } catch (Throwable) {
                // Nicht-blockierend
            }
        }

        // 5. SACM Produktions-Baseline & Configuration Drifts (ci_baselines, ci_baseline_items, ci_drifts)
        if (self::tableExists($pdo, 'ci_baselines') && self::tableExists($pdo, 'ci_baseline_items')) {
            try {
                $baselineNum = 'BASE#20261001-0001';
                $stmtFindBase = $pdo->prepare("SELECT `id` FROM `ci_baselines` WHERE `baseline_number` = :num LIMIT 1");
                $stmtFindBase->execute([':num' => $baselineNum]);
                $baseVal = $stmtFindBase->fetchColumn();
                $baselineId = ($baseVal !== false && $baseVal !== null) ? (int) $baseVal : 0;

                $erpCiId = $findCiId('CI-SRV-001');
                if ($baselineId === 0 && $erpCiId > 0) {
                    $pdo->prepare("
                        INSERT INTO `ci_baselines` (
                            `baseline_number`, `name`, `description`, `service_ci_id`,
                            `status`, `approved_by`, `approved_at`, `created_by`, `created_at`, `updated_at`
                        ) VALUES (
                            :num, :name, :desc, :service_ci_id,
                            'active', :approved_by, :approved_at, :created_by, :created_at, :updated_at
                        )
                    ")->execute([
                        ':num'           => $baselineNum,
                        ':name'          => $isEn
                            ? 'ERP & Core Infrastructure Production Baseline (Q4/2026)'
                            : 'ERP & Kern-Infrastruktur Produktions-Baseline (Q4/2026)',
                        ':desc'          => $isEn
                            ? 'Approved target configuration of the ERP production stack (application server, PostgreSQL primary/replica, ProxySQL pooler, and core switch).'
                            : 'Freigegebener Soll-Konfigurationsstand des ERP-Produktionsstacks (Applikationsserver, PostgreSQL Primary/Replica, ProxySQL-Pooler und Core-Switch).',
                        ':service_ci_id' => $erpCiId,
                        ':approved_by'   => $approverId,
                        ':approved_at'   => $baselineTimeStr,
                        ':created_by'    => $teamleadId,
                        ':created_at'    => $baselineTimeStr,
                        ':updated_at'    => $baselineTimeStr,
                    ]);
                    $baselineId = (int) $pdo->lastInsertId();

                    if ($baselineId > 0) {
                        $stmtLoadCi = $pdo->prepare("SELECT * FROM `configuration_items` WHERE `id` = :id LIMIT 1");
                        $stmtLoadRels = self::tableExists($pdo, 'ci_relationships')
                            ? $pdo->prepare("
                                SELECT `parent_ci_id`, `child_ci_id`, `relation_type`
                                FROM `ci_relationships`
                                WHERE `parent_ci_id` = :p_id OR `child_ci_id` = :c_id
                            ")
                            : null;
                        $stmtCheckItem = $pdo->prepare("SELECT 1 FROM `ci_baseline_items` WHERE `baseline_id` = :bid AND `ci_id` = :cid LIMIT 1");
                        $stmtInsItem = $pdo->prepare("
                            INSERT INTO `ci_baseline_items` (`baseline_id`, `ci_id`, `snapshot_data`, `created_at`)
                            VALUES (:bid, :cid, :snap, :created_at)
                        ");

                        foreach (['CI-SRV-001', 'CI-DB-001', 'CI-DB-002', 'CI-SW-001', 'CI-NET-001'] as $ciNum) {
                            $cid = $findCiId($ciNum);
                            if ($cid <= 0) {
                                continue;
                            }
                            $stmtLoadCi->execute([':id' => $cid]);
                            $row = $stmtLoadCi->fetch(PDO::FETCH_ASSOC);
                            if (!is_array($row)) {
                                continue;
                            }
                            $attrs = !empty($row['attributes']) && is_string($row['attributes'])
                                ? (json_decode($row['attributes'], true) ?: [])
                                : [];

                            // Bewusste Baseline-Sollwerte passend zu den Demo-Drifts (Live-Diff in /cmdb/baselines)
                            $snapStatus = (string) ($row['status'] ?? 'operational');
                            if ($ciNum === 'CI-SRV-001') {
                                $attrs['ram_gb'] = 32;
                            } elseif ($ciNum === 'CI-DB-002') {
                                $snapStatus = 'operational';
                            }

                            $relSnap = [];
                            if ($stmtLoadRels !== null) {
                                $stmtLoadRels->execute([':p_id' => $cid, ':c_id' => $cid]);
                                $relRows = $stmtLoadRels->fetchAll(PDO::FETCH_ASSOC);
                                if (is_array($relRows)) {
                                    foreach ($relRows as $rr) {
                                        if (isset($rr['parent_ci_id'], $rr['child_ci_id'], $rr['relation_type'])) {
                                            $relSnap[] = [
                                                'parent_ci_id'  => (int) $rr['parent_ci_id'],
                                                'child_ci_id'   => (int) $rr['child_ci_id'],
                                                'relation_type' => (string) $rr['relation_type'],
                                            ];
                                        }
                                    }
                                }
                            }

                            $snapshot = [
                                'ci_id'         => $cid,
                                'ci_number'     => (string) ($row['ci_number'] ?? $ciNum),
                                'name'          => (string) ($row['name'] ?? ''),
                                'type'          => (string) ($row['type'] ?? 'server'),
                                'status'        => $snapStatus,
                                'owner_id'      => isset($row['owner_id']) ? (int) $row['owner_id'] : null,
                                'location'      => $row['location'] ?? null,
                                'ip_address'    => $row['ip_address'] ?? null,
                                'asset_tag'     => $row['asset_tag'] ?? null,
                                'attributes'    => $attrs,
                                'relationships' => $relSnap,
                                'snapshot_at'   => $baselineTimeStr,
                            ];

                            $stmtCheckItem->execute([':bid' => $baselineId, ':cid' => $cid]);
                            $itemExists = $stmtCheckItem->fetchColumn();
                            if ($itemExists === false || $itemExists === null) {
                                $stmtInsItem->execute([
                                    ':bid'        => $baselineId,
                                    ':cid'        => $cid,
                                    ':snap'       => json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                                    ':created_at' => $baselineTimeStr,
                                ]);
                            }
                        }

                        $log($isEn
                            ? "[OK] 1 active SACM baseline ({$baselineNum}) with 5 CI snapshots created."
                            : "[OK] 1 aktive SACM-Baseline ({$baselineNum}) mit 5 CI-Snapshots angelegt.");
                    }
                }

                // 2 realistische Demo-Drifts passend zur Baseline
                if (self::tableExists($pdo, 'ci_drifts') && $baselineId > 0) {
                    $stmtCheckDrift = $pdo->prepare("SELECT 1 FROM `ci_drifts` WHERE `ci_id` = :cid AND `field_name` = :field LIMIT 1");
                    $stmtInsDrift = $pdo->prepare("
                        INSERT INTO `ci_drifts` (
                            `ci_id`, `baseline_id`, `change_id`, `drift_type`, `field_name`,
                            `expected_value`, `actual_value`, `status`, `detected_at`, `resolution_notes`
                        ) VALUES (
                            :cid, :bid, :chg_id, :dtype, :field,
                            :expected, :actual, :status, :detected_at, :notes
                        )
                    ");

                    $drifts = [
                        [
                            'ci_number' => 'CI-SRV-001',
                            'change_id' => null,
                            'type'      => 'baseline_divergence',
                            'field'     => 'attributes.ram_gb',
                            'expected'  => '32',
                            'actual'    => '64',
                            'status'    => 'detected',
                            'notes'     => null,
                        ],
                        [
                            'ci_number' => 'CI-DB-002',
                            'change_id' => $demoChangeId > 0 ? $demoChangeId : null,
                            'type'      => 'unauthorized_change',
                            'field'     => 'status',
                            'expected'  => 'operational',
                            'actual'    => 'degraded',
                            'status'    => 'acknowledged',
                            'notes'     => $isEn
                                ? 'Replication lag detected during backup lock investigation; scheduled remediation via CHG#2026-10-20-0001.'
                                : 'Replikations-Lag während Backup-Lock-Analyse festgestellt; Bereinigung über CHG#2026-10-20-0001 eingeplant.',
                        ],
                    ];

                    $createdDrifts = 0;
                    foreach ($drifts as $d) {
                        $cid = $findCiId($d['ci_number']);
                        if ($cid <= 0) {
                            continue;
                        }
                        $stmtCheckDrift->execute([':cid' => $cid, ':field' => $d['field']]);
                        $dExists = $stmtCheckDrift->fetchColumn();
                        if ($dExists === false || $dExists === null) {
                            $stmtInsDrift->execute([
                                ':cid'         => $cid,
                                ':bid'         => $baselineId,
                                ':chg_id'      => $d['change_id'],
                                ':dtype'       => $d['type'],
                                ':field'       => $d['field'],
                                ':expected'    => $d['expected'],
                                ':actual'      => $d['actual'],
                                ':status'      => $d['status'],
                                ':detected_at' => $nowUtcStr,
                                ':notes'       => $d['notes'],
                            ]);
                            $createdDrifts++;
                        }
                    }

                    if ($createdDrifts > 0) {
                        $log($isEn
                            ? "[OK] {$createdDrifts} SACM configuration drifts seeded."
                            : "[OK] {$createdDrifts} SACM-Konfigurations-Drifts angelegt.");
                    }
                }
            } catch (Throwable) {
                // Nicht-blockierend bei Minimal-/Mock-Schema
            }
        }
    }

    /**
     * Liefert englische Beschaffungs-Blueprint-Presets mit identischen technischen Slugs,
     * Stage-/Gate-Keys, Bedingungen und Transition-Konfigurationen wie AppProcurementBlueprintService.
     *
     * @return list<array<string, string>>
     */
    private static function buildEnglishProcurementBlueprints(): array
    {
        $triageStage = [
            'stage_key'   => 'stage_0_triage',
            'stage_title' => 'Phase 0: Triage & Role Acceptance',
            'stage_order' => 0,
            'gates'       => [
                [
                    'gate_key'                     => 'gate_triage_sc',
                    'gate_title'                   => 'Service Center Triage & Process Release',
                    'gate_order'                   => 1,
                    'assignee_type'                => 'service_center',
                    'assignee_value'               => 'selected',
                    'depends_on_gate_keys'         => [],
                    'condition'                    => null,
                    'auto_approve_condition'       => null,
                    'preferred_doc_categories'     => ['product_sheet', 'offer'],
                    'required_document_categories' => [],
                    'form_schema'                  => [
                        [
                            'key'      => 'triage_assessment',
                            'label'    => 'Initial Triage & Completeness Review',
                            'type'     => 'textarea',
                            'required' => true,
                        ],
                    ],
                ],
                [
                    'gate_key'                     => 'gate_acceptance_business_owner',
                    'gate_title'                   => 'Business Owner Acceptance',
                    'gate_order'                   => 2,
                    'assignee_type'                => 'business_owner',
                    'assignee_value'               => 'selected',
                    'depends_on_gate_keys'         => ['gate_triage_sc'],
                    'condition'                    => null,
                    'auto_approve_condition'       => null,
                    'preferred_doc_categories'     => [],
                    'required_document_categories' => [],
                    'form_schema'                  => [
                        [
                            'key'      => 'owner_consent',
                            'label'    => 'Confirmation of application ownership for operations & data',
                            'type'     => 'text',
                            'required' => false,
                        ],
                    ],
                ],
                [
                    'gate_key'                     => 'gate_acceptance_functional_admin',
                    'gate_title'                   => 'Functional Administration Acceptance',
                    'gate_order'                   => 3,
                    'assignee_type'                => 'functional_admin',
                    'assignee_value'               => 'selected',
                    'depends_on_gate_keys'         => ['gate_triage_sc'],
                    'condition'                    => null,
                    'auto_approve_condition'       => null,
                    'preferred_doc_categories'     => [],
                    'required_document_categories' => [],
                    'form_schema'                  => [
                        [
                            'key'      => 'functional_consent',
                            'label'    => 'Confirmation of functional administration ownership',
                            'type'     => 'text',
                            'required' => false,
                        ],
                    ],
                ],
                [
                    'gate_key'                     => 'gate_acceptance_technical_owner',
                    'gate_title'                   => 'Technical Administration Acceptance',
                    'gate_order'                   => 4,
                    'assignee_type'                => 'technical_owner',
                    'assignee_value'               => 'selected',
                    'depends_on_gate_keys'         => ['gate_triage_sc'],
                    'condition'                    => null,
                    'auto_approve_condition'       => null,
                    'preferred_doc_categories'     => [],
                    'required_document_categories' => [],
                    'form_schema'                  => [
                        [
                            'key'      => 'tech_consent',
                            'label'    => 'Confirmation of technical administration ownership',
                            'type'     => 'text',
                            'required' => false,
                        ],
                    ],
                ],
            ],
        ];

        $saasIntakeSchema = [
            [
                'key'         => 'business_justification',
                'label'       => 'Business Need & Expected Value',
                'type'        => 'textarea',
                'required'    => true,
                'placeholder' => 'Which business problem is being solved? Which existing processes or legacy tools are replaced?',
            ],
            [
                'key'      => 'personal_data',
                'label'    => 'Will personal data (GDPR) be processed?',
                'type'     => 'select',
                'required' => true,
                'options'  => ['yes' => 'Yes – Employee or customer data', 'no' => 'No – Purely technical or anonymous data'],
            ],
            [
                'key'         => 'data_categories',
                'label'       => 'Categories of personal data (if Yes)',
                'type'        => 'text',
                'required'    => false,
                'placeholder' => 'e.g., Names, business email addresses, employee IDs, customer records',
                'depends_on'  => ['field' => 'personal_data', 'operator' => 'equals', 'value' => 'yes'],
            ],
            [
                'key'      => 'uses_ai_features',
                'label'    => 'Does the application include AI / LLM capabilities (EU AI Act)?',
                'type'     => 'select',
                'required' => true,
                'options'  => ['no' => 'No', 'yes' => 'Yes – Integrated AI / LLM features'],
            ],
            [
                'key'      => 'works_council_relevant',
                'label'    => 'Can the application monitor employee performance or behavior?',
                'type'     => 'select',
                'required' => true,
                'options'  => ['yes' => 'Yes / Unclear (involve Works Council)', 'no' => 'No'],
            ],
            [
                'key'         => 'required_integrations',
                'label'       => 'Required Interfaces & Single Sign-On',
                'type'        => 'text',
                'required'    => false,
                'placeholder' => 'e.g., Entra ID / OIDC SSO, SCIM provisioning, REST API to SAP',
            ],
        ];

        $governanceSchema = [
            [
                'key'            => 'service_center_id',
                'label'          => 'Lead Service Center',
                'type'           => 'select',
                'options_source' => 'service_centers',
                'required'       => true,
                'is_standard'    => true,
                'help_text'      => 'Responsible service center for triage, initial review, and process coordination (preselected by blueprint).',
            ],
            [
                'key'            => 'business_owner',
                'label'          => 'Business Owner',
                'type'           => 'select',
                'options_source' => 'irm_positions',
                'required'       => true,
                'is_standard'    => true,
                'help_text'      => 'Organizational position (IRM) takes precedence over system roles.',
            ],
            [
                'key'            => 'functional_admin',
                'label'          => 'Functional Administration',
                'type'           => 'select',
                'options_source' => 'irm_positions',
                'required'       => true,
                'is_standard'    => true,
                'help_text'      => 'Organizational position (IRM) takes precedence over system roles.',
            ],
            [
                'key'            => 'technical_owner',
                'label'          => 'Technical Administration',
                'type'           => 'select',
                'options_source' => 'irm_positions',
                'required'       => true,
                'is_standard'    => true,
                'help_text'      => 'Organizational position (IRM) takes precedence over system roles.',
            ],
            [
                'key'         => 'estimated_users_count',
                'label'       => 'Estimated Number of Users / Licenses',
                'type'        => 'number',
                'required'    => false,
                'is_standard' => true,
                'placeholder' => 'e.g. 50',
                'help_text'   => '',
            ],
            [
                'key'         => 'cost_center',
                'label'       => 'Cost Center / Budget Account',
                'type'        => 'text',
                'required'    => false,
                'is_standard' => true,
                'placeholder' => 'e.g. CC-4200 (Digitalization)',
                'help_text'   => '',
            ],
            [
                'key'         => 'estimated_one_time_cost',
                'label'       => 'Estimated One-Time Setup Cost (EUR net)',
                'type'        => 'number',
                'required'    => false,
                'is_standard' => true,
                'placeholder' => '0.00',
                'help_text'   => '',
            ],
            [
                'key'         => 'estimated_annual_cost',
                'label'       => 'Estimated Recurring Annual Cost p.a. (EUR net)',
                'type'        => 'number',
                'required'    => false,
                'is_standard' => true,
                'placeholder' => 'e.g. 9600.00',
                'help_text'   => '',
            ],
        ];

        $saasStages = [
            $triageStage,
            [
                'stage_key'   => 'stage_1_architecture',
                'stage_title' => 'Phase 1: Preliminary Review & IT Architecture',
                'stage_order' => 1,
                'gates'       => [
                    [
                        'gate_key'                 => 'arch_review',
                        'gate_title'               => 'Enterprise Architecture & Technical Feasibility',
                        'gate_order'               => 1,
                        'assignee_type'            => 'role',
                        'assignee_value'           => 'teamlead',
                        'depends_on_gate_keys'     => [
                            'gate_acceptance_business_owner',
                            'gate_acceptance_functional_admin',
                            'gate_acceptance_technical_owner',
                        ],
                        'condition'                => null,
                        'preferred_doc_categories' => ['product_sheet', 'architecture_diagram'],
                        'form_schema'              => [
                            [
                                'key'      => 'redundancy_check',
                                'label'    => 'Portfolio & Redundancy Check Result (CMDB)',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => [
                                    'no_overlap'          => 'No overlap – New use case',
                                    'replaces_legacy'     => 'Replaces existing legacy application',
                                    'justified_exception' => 'Justified exception despite similar existing system',
                                ],
                            ],
                            [
                                'key'      => 'sso_protocol',
                                'label'    => 'Supported Authentication (SSO / MFA)',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => [
                                    'oidc_saml'  => 'OIDC / SAML 2.0 (Single Sign-On supported)',
                                    'ldap'       => 'LDAP / Active Directory integration',
                                    'local_mfa'  => 'Local accounts with mandatory MFA',
                                    'local_only' => 'Local accounts without MFA (operating condition required)',
                                ],
                            ],
                            [
                                'key'      => 'scim_support',
                                'label'    => 'Automated User Provisioning (SCIM 2.0 / IRM)',
                                'type'     => 'select',
                                'required' => false,
                                'options'  => ['yes' => 'Yes (SCIM 2.0 / API)', 'manual' => 'Manual user provisioning (IRM Queue)'],
                            ],
                            [
                                'key'         => 'architecture_notes',
                                'label'       => 'Architecture Assessment & System Integration',
                                'type'        => 'textarea',
                                'required'    => false,
                                'placeholder' => 'Notes on multi-tenancy, APIs, firewall rules, or cloud connectors',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'stage_key'   => 'stage_2_compliance',
                'stage_title' => 'Phase 2: Information Security (ISO), Data Protection (DPO) & Co-Determination',
                'stage_order' => 2,
                'gates'       => [
                    [
                        'gate_key'                 => 'isb_security',
                        'gate_title'               => 'Information Security (ISO) & TOMs Assessment',
                        'gate_order'               => 1,
                        'assignee_type'            => 'role',
                        'assignee_value'           => 'agent',
                        'depends_on_gate_keys'     => ['arch_review'],
                        'condition'                => null,
                        'preferred_doc_categories' => ['toms_security', 'security_certificate', 'product_sheet'],
                        'form_schema'              => [
                            [
                                'key'      => 'protection_level',
                                'label'    => 'Assessed Protection Requirement Level',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => ['normal' => 'Normal', 'high' => 'High', 'very_high' => 'Very High'],
                            ],
                            [
                                'key'      => 'toms_evaluated',
                                'label'    => 'Vendor Technical & Organizational Measures (TOMs) reviewed?',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => ['complete' => 'Yes – Complete & sufficient', 'with_gaps' => 'Yes – With conditions / remediation required', 'missing' => 'Incomplete'],
                            ],
                            [
                                'key'         => 'certifications',
                                'label'       => 'Verified Security Certifications (Vendor / Data Center)',
                                'type'        => 'text',
                                'required'    => false,
                                'placeholder' => 'e.g., ISO/IEC 27001, BSI C5, SOC 2 Type II',
                            ],
                            [
                                'key'         => 'encryption_standard',
                                'label'       => 'Encryption (In-Transit & At-Rest)',
                                'type'        => 'text',
                                'required'    => true,
                                'placeholder' => 'e.g., TLS 1.3 / AES-256 with key management',
                            ],
                        ],
                    ],
                    [
                        'gate_key'                 => 'dsb_gdpr',
                        'gate_title'               => 'Data Protection Officer (DPO) & DPA Review',
                        'gate_order'               => 2,
                        'assignee_type'            => 'role',
                        'assignee_value'           => 'approver',
                        'depends_on_gate_keys'     => ['arch_review'],
                        'condition'                => ['field' => 'personal_data', 'operator' => 'equals', 'value' => 'yes'],
                        'preferred_doc_categories' => ['avv_gdpr', 'toms_security'],
                        'form_schema'              => [
                            [
                                'key'      => 'avv_status',
                                'label'    => 'Data Processing Agreement (DPA per Art. 28 GDPR)',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => [
                                    'signed_ready' => 'DPA available for review / signed',
                                    'negotiation'  => 'DPA must be signed prior to contract execution (condition)',
                                    'not_needed'   => 'No order data processing',
                                ],
                            ],
                            [
                                'key'      => 'hosting_location',
                                'label'    => 'Data Residency / Cross-Border Transfer (Sub-Processors)',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => [
                                    'eu_eea'   => 'EU / EEA exclusively',
                                    'adequacy' => 'Third country with adequacy decision (e.g., EU-US DPF)',
                                    'scc_tia'  => 'Third country with EU Standard Contractual Clauses (SCC) & TIA',
                                ],
                            ],
                            [
                                'key'      => 'deletion_concept',
                                'label'    => 'GDPR Deletion & Export Concept verified?',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => ['yes' => 'Yes – Documented in TOMs / DPA', 'conditional' => 'To be enforced as operating condition'],
                            ],
                        ],
                    ],
                    [
                        'gate_key'                 => 'works_council',
                        'gate_title'               => 'Works Council (Co-Determination)',
                        'gate_order'               => 3,
                        'assignee_type'            => 'role',
                        'assignee_value'           => 'approver',
                        'depends_on_gate_keys'     => ['arch_review'],
                        'condition'                => ['field' => 'works_council_relevant', 'operator' => 'equals', 'value' => 'yes'],
                        'preferred_doc_categories' => ['works_council', 'product_sheet'],
                        'form_schema'              => [
                            [
                                'key'      => 'agreement_type',
                                'label'    => 'Co-Determination Basis',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => [
                                    'framework_agreement'  => 'Covered by existing IT framework works agreement',
                                    'individual_agreement' => 'Individual agreement / approval with conditions (e.g., no performance monitoring)',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'stage_key'   => 'stage_3_testing',
                'stage_title' => 'Phase 3: Testing, Integration & Quality Assurance',
                'stage_order' => 3,
                'gates'       => [
                    [
                        'gate_key'                 => 'test_technical',
                        'gate_title'               => 'Technical Test & Deployment Readiness',
                        'gate_order'               => 1,
                        'assignee_type'            => 'service_center',
                        'assignee_value'           => 'selected',
                        'depends_on_gate_keys'     => ['isb_security', 'dsb_gdpr'],
                        'condition'                => null,
                        'preferred_doc_categories' => ['architecture_diagram', 'product_sheet'],
                        'form_schema'              => [
                            [
                                'key'         => 'tech_test_summary',
                                'label'       => 'Technical Test Summary',
                                'type'        => 'textarea',
                                'required'    => true,
                                'placeholder' => 'Assessment of authentication, SSO, network connectivity, stability, and deployment',
                            ],
                        ],
                        'default_test_cases'       => [
                            ['title' => 'SSO & MFA Authentication', 'expected' => 'Successful sign-in via corporate SSO (OIDC/SAML)'],
                            ['title' => 'Network & Firewall Connectivity', 'expected' => 'Full reachability of all required endpoints and ports'],
                            ['title' => 'Role & Permission Model', 'expected' => 'Least-privilege role model enforced without errors'],
                        ],
                    ],
                    [
                        'gate_key'                 => 'test_functional_integration',
                        'gate_title'               => 'Functional Integration & Interfaces',
                        'gate_order'               => 2,
                        'assignee_type'            => 'requester',
                        'assignee_value'           => 'requester',
                        'depends_on_gate_keys'     => ['isb_security', 'dsb_gdpr'],
                        'condition'                => null,
                        'preferred_doc_categories' => ['product_sheet'],
                        'form_schema'              => [
                            [
                                'key'         => 'integration_test_summary',
                                'label'       => 'Integration Test Summary',
                                'type'        => 'textarea',
                                'required'    => true,
                                'placeholder' => 'Assessment of data flow and interfaces to upstream and downstream systems',
                            ],
                        ],
                        'default_test_cases'       => [
                            ['title' => 'End-to-End Data Flow & APIs', 'expected' => 'Data exchange with connected systems works reliably'],
                            ['title' => 'Import & Export Functions', 'expected' => 'File exports and imports process accurately and completely'],
                        ],
                    ],
                    [
                        'gate_key'                 => 'test_functional_features',
                        'gate_title'               => 'Functional Acceptance & Core Use Cases',
                        'gate_order'               => 3,
                        'assignee_type'            => 'requester',
                        'assignee_value'           => 'requester',
                        'depends_on_gate_keys'     => ['isb_security', 'dsb_gdpr'],
                        'condition'                => null,
                        'preferred_doc_categories' => ['product_sheet'],
                        'form_schema'              => [
                            [
                                'key'         => 'functional_test_summary',
                                'label'       => 'Functional Test Summary',
                                'type'        => 'textarea',
                                'required'    => true,
                                'placeholder' => 'Assessment of business logic, usability, and department readiness',
                            ],
                        ],
                        'default_test_cases'       => [
                            ['title' => 'Core Business Workflows', 'expected' => 'Standard department workflows execute without errors'],
                            ['title' => 'User Interface & Usability', 'expected' => 'UI meets business requirements and accessibility expectations'],
                        ],
                    ],
                ],
            ],
            [
                'stage_key'   => 'stage_4_commercial',
                'stage_title' => 'Phase 4: Purchasing, Licensing & Budget Approval',
                'stage_order' => 4,
                'gates'       => [
                    [
                        'gate_key'                 => 'commercial_procurement',
                        'gate_title'               => 'Purchasing, Contract Review & Budget Approval',
                        'gate_order'               => 1,
                        'assignee_type'            => 'role',
                        'assignee_value'           => 'teamlead',
                        'depends_on_gate_keys'     => ['test_technical', 'test_functional_integration', 'test_functional_features', 'works_council'],
                        'condition'                => null,
                        'preferred_doc_categories' => ['offer'],
                        'form_schema'              => [
                            [
                                'key'      => 'license_metric',
                                'label'    => 'Agreed License Metric',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => [
                                    'named_user'       => 'Named User (per user)',
                                    'concurrent_user'  => 'Concurrent User',
                                    'device_or_server' => 'Per Device / Server / Instance',
                                    'enterprise_flat'  => 'Enterprise Site License / Flat Rate',
                                ],
                            ],
                            [
                                'key'         => 'contract_term_months',
                                'label'       => 'Minimum Contract Term & Notice Period',
                                'type'        => 'text',
                                'required'    => true,
                                'placeholder' => 'e.g., 12-month term, 90-day termination notice',
                            ],
                            [
                                'key'      => 'budget_approved',
                                'label'    => 'Budget coverage on cost center verified?',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => ['yes' => 'Yes – Budget approved', 'reallocated' => 'Yes – Covered via budget reallocation'],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $onPremStages = [
            $triageStage,
            [
                'stage_key'   => 'stage_1_infra',
                'stage_title' => 'Phase 1: System Architecture & Server Infrastructure',
                'stage_order' => 1,
                'gates'       => [
                    [
                        'gate_key'                 => 'infra_sizing',
                        'gate_title'               => 'System Operations, Sizing & Database Requirements',
                        'gate_order'               => 1,
                        'assignee_type'            => 'role',
                        'assignee_value'           => 'agent',
                        'depends_on_gate_keys'     => [
                            'gate_acceptance_business_owner',
                            'gate_acceptance_functional_admin',
                            'gate_acceptance_technical_owner',
                        ],
                        'condition'                => null,
                        'preferred_doc_categories' => ['architecture_diagram', 'product_sheet'],
                        'form_schema'              => [
                            [
                                'key'         => 'server_os_requirements',
                                'label'       => 'OS, VM & Database Requirements',
                                'type'        => 'text',
                                'required'    => true,
                                'placeholder' => 'e.g., Ubuntu 24.04 LTS, 4 vCPU, 16 GB RAM, PostgreSQL 16',
                            ],
                            [
                                'key'      => 'backup_concept',
                                'label'    => 'Integration into Central Backup & Patch Management',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => ['standard_veeam' => 'Standard VM snapshot & DB backup', 'custom_agent' => 'Dedicated backup agent required'],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'stage_key'   => 'stage_2_security',
                'stage_title' => 'Phase 2: Information Security (ISO) & Compliance',
                'stage_order' => 2,
                'gates'       => [
                    [
                        'gate_key'                 => 'onprem_security',
                        'gate_title'               => 'ISO Security Approval & Network Segmentation',
                        'gate_order'               => 1,
                        'assignee_type'            => 'role',
                        'assignee_value'           => 'approver',
                        'depends_on_gate_keys'     => ['infra_sizing'],
                        'condition'                => null,
                        'preferred_doc_categories' => ['toms_security', 'security_certificate'],
                        'form_schema'              => [
                            [
                                'key'      => 'network_zone',
                                'label'    => 'Target Network Zone / VLAN',
                                'type'     => 'select',
                                'required' => true,
                                'options'  => ['internal_app' => 'Internal Application Network', 'dmz' => 'DMZ (Hardening & WAF required)', 'restricted' => 'High-Security Segment'],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'stage_key'   => 'stage_3_testing',
                'stage_title' => 'Phase 3: Testing, Integration & Quality Assurance',
                'stage_order' => 3,
                'gates'       => [
                    [
                        'gate_key'                 => 'test_technical',
                        'gate_title'               => 'Technical Installation & Deployment Test',
                        'gate_order'               => 1,
                        'assignee_type'            => 'service_center',
                        'assignee_value'           => 'selected',
                        'depends_on_gate_keys'     => ['onprem_security'],
                        'condition'                => null,
                        'preferred_doc_categories' => ['architecture_diagram', 'product_sheet'],
                        'form_schema'              => [
                            [
                                'key'         => 'tech_test_summary',
                                'label'       => 'Technical Installation Test Summary',
                                'type'        => 'textarea',
                                'required'    => true,
                                'placeholder' => 'Assessment of installation, service startup, OS packages, and logging',
                            ],
                        ],
                        'default_test_cases'       => [
                            ['title' => 'Service Startup & Port Binding', 'expected' => 'All application services start cleanly'],
                            ['title' => 'Database Connectivity & Migrations', 'expected' => 'Database connection is stable and schema initialized'],
                        ],
                    ],
                    [
                        'gate_key'                 => 'test_functional_integration',
                        'gate_title'               => 'Functional Integration & Data Connectivity',
                        'gate_order'               => 2,
                        'assignee_type'            => 'requester',
                        'assignee_value'           => 'requester',
                        'depends_on_gate_keys'     => ['onprem_security'],
                        'condition'                => null,
                        'preferred_doc_categories' => ['product_sheet'],
                        'form_schema'              => [
                            [
                                'key'         => 'integration_test_summary',
                                'label'       => 'Integration Test Summary',
                                'type'        => 'textarea',
                                'required'    => true,
                                'placeholder' => 'Assessment of interfaces and data exchange',
                            ],
                        ],
                        'default_test_cases'       => [
                            ['title' => 'Interfaces & Data Connectivity', 'expected' => 'Data exchange with partner systems operates without errors'],
                        ],
                    ],
                    [
                        'gate_key'                 => 'test_functional_features',
                        'gate_title'               => 'Functional Verification & User Acceptance Test',
                        'gate_order'               => 3,
                        'assignee_type'            => 'requester',
                        'assignee_value'           => 'requester',
                        'depends_on_gate_keys'     => ['onprem_security'],
                        'condition'                => null,
                        'preferred_doc_categories' => ['product_sheet'],
                        'form_schema'              => [
                            [
                                'key'         => 'functional_test_summary',
                                'label'       => 'Functional Acceptance Summary',
                                'type'        => 'textarea',
                                'required'    => true,
                                'placeholder' => 'Assessment of core business features by the requester',
                            ],
                        ],
                        'default_test_cases'       => [
                            ['title' => 'Core Business Features', 'expected' => 'Core business use cases passed acceptance testing'],
                        ],
                    ],
                ],
            ],
            [
                'stage_key'   => 'stage_4_commercial',
                'stage_title' => 'Phase 4: Purchasing & Maintenance Contract',
                'stage_order' => 4,
                'gates'       => [
                    [
                        'gate_key'                 => 'onprem_commercial',
                        'gate_title'               => 'Purchasing & Maintenance Contract',
                        'gate_order'               => 1,
                        'assignee_type'            => 'role',
                        'assignee_value'           => 'teamlead',
                        'depends_on_gate_keys'     => ['test_technical', 'test_functional_integration', 'test_functional_features'],
                        'condition'                => null,
                        'preferred_doc_categories' => ['offer'],
                        'form_schema'              => [
                            [
                                'key'         => 'support_sla',
                                'label'       => 'Vendor Support & Software Maintenance',
                                'type'        => 'text',
                                'required'    => true,
                                'placeholder' => 'e.g., 8x5 vendor support including security updates',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $pdfConfigJson = json_encode([
            'completion_recipients'        => [],
            'custom_stages_include_triage' => true,
            'transition_config'            => [
                'create_cmdb_ci'          => ['default' => true, 'required' => false],
                'create_sam_contract'     => ['default' => true, 'required' => false],
                'create_sam_license_pool' => ['default' => true, 'required' => false],
                'create_rollout_change'   => ['default' => true, 'required' => false],
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $govSchemaJson = json_encode($governanceSchema, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $allowedScJson = json_encode([1], JSON_THROW_ON_ERROR);

        return [
            [
                'name'            => 'SaaS & Cloud Application Procurement (Standard)',
                'slug'            => 'saas-cloud-onboarding',
                'description'     => 'Multi-stage governance workflow for new cloud/SaaS solutions including architecture review, ISO/TOMs assessment, conditional GDPR/DPA gate, works council, and purchasing.',
                'icon'            => 'cloud',
                'intake_json'     => json_encode($saasIntakeSchema, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'stages_json'     => json_encode($saasStages, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'pdf_json'        => $pdfConfigJson,
                'default_ci_type' => 'cloud_service',
                'governance_json' => $govSchemaJson,
                'allowed_sc_json' => $allowedScJson,
            ],
            [
                'name'            => 'On-Premise Business Application & Server Software',
                'slug'            => 'on-premise-enterprise-app',
                'description'     => 'Procurement and onboarding workflow for locally hosted business applications and server software including sizing, network segmentation, and maintenance contract.',
                'icon'            => 'server',
                'intake_json'     => json_encode(array_slice($saasIntakeSchema, 0, 4), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'stages_json'     => json_encode($onPremStages, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'pdf_json'        => $pdfConfigJson,
                'default_ci_type' => 'software',
                'governance_json' => $govSchemaJson,
                'allowed_sc_json' => $allowedScJson,
            ],
        ];
    }

    /**
     * Englische Beschreibungen für alle 136 granularen RBAC-Berechtigungen (nach technischem Slug).
     *
     * @return array<string, string>
     */
    private static function englishPermissionDescriptions(): array
    {
        return [
            'ticket.create'                     => 'Create new incidents and service requests',
            'ticket.view.own'                   => 'View own submitted tickets',
            'ticket.view.all'                   => 'View all tickets in the system',
            'ticket.work'                       => 'Work on tickets, change status, and write internal notes',
            'ticket.assign'                     => 'Assign tickets to agents or support groups',
            'ticket.link_master'                => 'Bundle incidents into master/child tickets',
            'approval.decide'                   => 'Approve or reject service requests and changes',
            'approval.override'                 => 'Override and decide foreign approvals, procurement gates, and access reviews with mandatory justification (dual control)',
            'cmdb.view'                         => 'View configuration items (assets) and relationships',
            'cmdb.manage'                       => 'Create and edit configuration items',
            'kb.view'                           => 'Read knowledge base articles',
            'kb.manage'                         => 'Author and publish knowledge base articles',
            'sla.override'                      => 'Override SLA profile or priority with mandatory justification',
            'report.view'                       => 'View KPI dashboards and SLA reports',
            'report.export'                     => 'Export reports as CSV or PDF',
            'audit.view'                        => 'Search and review the tamper-evident audit trail',
            'audit.view_ip'                     => 'View unredacted IP addresses in the audit log and auditor cockpit (dual control)',
            'user.view'                         => 'View user and role directory',
            'user.manage'                       => 'Create, edit, lock users, and assign roles',
            'role.manage'                       => 'Manage roles and permission matrix',
            'system.settings'                   => 'Manage system configuration, SLA profiles, holidays, and workflows',
            'system.logs.view'                  => 'View, search, and download redacted system log files under storage/logs/ in the web GUI',
            'gdpr.execute'                      => 'Execute GDPR pseudonymization for aged records',
            'template.manage'                   => 'Manage ticket and service catalog templates',
            'template.use'                      => 'Apply templates for incidents and service requests',
            'template.view'                     => 'View template configuration and history',
            'service_center.manage'             => 'Create, edit service centers, and assign agents',
            'ticket.transfer_center'            => 'Transfer tickets to another service center',
            'ticket.reclassify'                 => 'Reclassify tickets between Incident and Service Request',
            'ticket.collaborate'                => 'Invite users, groups, IRM positions, and service centers to collaborate on tickets',
            'ticket.approval.request'           => 'Request and cancel ad-hoc approvals during ticket processing',
            'service_center.view_all'           => 'System-wide read access to all service centers',
            'mail_account.manage'               => 'Create, edit, and test email accounts',
            'mail_account.view'                 => 'Audit-proof read access to email accounts',
            'mail.manage'                       => 'Manage general mail administration, global limits, and templates',
            'mail_queue.manage'                 => 'Mail monitor: retry or cancel pending queued emails',
            'mail_monitor.view'                 => 'View mail monitor: inspect queue status and ingest logs',
            'llm_config.manage'                 => 'Manage LLM configuration for smart search and intent detection',
            'llm_config.view'                   => 'View LLM configuration and connection test status',
            'deflection.use'                    => 'Use smart search and ticket deflection',
            'deflection.view'                   => 'View ticket deflection statistics and logs',
            'ticket.email.send'                 => 'Compose and send emails from incidents and requests to requesters and third parties',
            'csat.manage'                       => 'Manage CSAT surveys, global settings, and questionnaires',
            'csat.view'                         => 'View CSAT KPIs, feedback results, and satisfaction reports',
            'irm.admin'                         => 'Full IRM access: positions, target models, connector configuration, and queue overview',
            'irm.positions.manage'              => 'Create and maintain organizational positions and assign employees',
            'irm.entitlements.manage'           => 'Manage CI entitlements and target access matrix',
            'irm.ci.manage_entitlements'        => 'Manage target matrix for own CIs and approve exceptions',
            'irm.certification.review'          => 'Conduct periodic recertifications (access reviews)',
            'irm.fulfillment.process'           => 'Process manual provisioning and revocation orders',
            'irm.team.view_rights'              => 'View actual entitlements of direct reports',
            'irm.requests.approve_supervisor'   => 'Line-manager approval of entitlement requests',
            'irm.catalog.request'               => 'Request entitlements via the service catalog',
            'irm.audit.view'                    => 'View audit-proof IRM reports and recertification history',
            'irm.reports.export'                => 'Export IRM reports and target-actual variance lists',
            'data.templates.manage'             => 'Manage import and export templates across all domains',
            'data.policies.manage'              => 'Manage granular target-object import, export, and template policies per role',
            'data.history.view'                 => 'View import job history and audit logs',
            'data.cmdb.import'                  => 'Import configuration items and inventory data',
            'data.cmdb.export'                  => 'Export configuration items and inventory data',
            'data.locations.import'             => 'Import hierarchical locations, buildings, floors, and rooms',
            'data.locations.export'             => 'Export hierarchical locations, buildings, floors, and rooms',
            'data.irm.import'                   => 'Import organizational positions and entitlements (IRM)',
            'data.irm.export'                   => 'Export organizational positions and entitlements (IRM)',
            'data.contracts.import'             => 'Import contracts and software licenses',
            'data.contracts.export'             => 'Export contracts and software licenses',
            'data.users.import'                 => 'Import user master data and custom groups (without 4-eyes privilege escalation)',
            'data.users.export'                 => 'Export user master data and custom groups (without credentials)',
            'data.knowledge.import'             => 'Import knowledge base articles',
            'data.knowledge.export'             => 'Export knowledge base articles',
            'data.service_desk.import'          => 'Import service desk master data (categories, canned responses, service centers)',
            'data.service_desk.export'          => 'Export service desk master data (categories, canned responses, service centers)',
            'contract.view'                     => 'View contracts and linked assets/licenses',
            'contract.create'                   => 'Create new contracts',
            'contract.edit'                     => 'Edit existing contracts and link assets',
            'contract.delete'                   => 'Delete contracts',
            'contract.manage'                   => 'Full contract management',
            'contract.policy_manage'            => 'Manage contract health policy rules and run audits manually',
            'license.view'                      => 'View license pools and compliance dashboard',
            'license.assign'                    => 'Assign or revoke licenses for users or CIs',
            'license.manage'                    => 'Create, edit, and manage license pools',
            'asset.dispose'                     => 'Record DIN 66399 disposal certificates and retire assets',
            'auth_security.manage'              => 'Manage OIDC single sign-on, global MFA policies, and reset user MFA',
            'auth_security.view'                => 'Audit-proof read access to security configurations and SSO/MFA logs',
            'user.self_mfa'                     => 'Enroll own account in TOTP multi-factor authentication and generate recovery codes',
            'scim.manage'                       => 'Manage SCIM 2.0 identity provisioning, bearer tokens, and group mappings',
            'scim.view'                         => 'Audit-proof read access to SCIM configuration, tokens, and provisioning logs',
            'user.notifications.manage'         => 'Configure personal email notification preferences and apply presets',
            'user.quick_links.manage'           => 'Create, reorder, and manage personal topbar quick links',
            'search.global'                     => 'Use cross-module global search in the topbar',
            'procurement.create'                => 'Submit new application procurement requests and track own requests',
            'procurement.view.all'              => 'View all procurement dossiers and review gates',
            'procurement.gate.decide'           => 'Review and decide assigned departmental gates (Architecture, ISO, DPO, Works Council, Purchasing)',
            'procurement.manage'                => 'Administratively manage procurement workflows, reassign gates, and finalize cases',
            'procurement.blueprint.manage'      => 'Configure process blueprints, phases, review gates, checklists, and conditions in the visual designer',
            'procurement.gate.reopen'           => 'Reopen previously decided review gates with justification',
            'procurement.gate.adhoc'            => 'Insert ad-hoc review gates into an active procurement workflow',
            'procurement.clarification.request' => 'Send structured clarification requests to procurement applicants',
            'procurement.transition'            => 'Trigger 1-click go-live transition (CMDB CI, SAM contract, license pool & rollout change)',
            'procurement.pdf.export'            => 'Download complete procurement and compliance dossier as PDF',
            'procurement.email.send'            => 'Send, reply to, and forward emails directly from procurement dossiers and manage vendor SLA pauses',
            'procurement.gate.assign'           => 'Assign or reassign procurement review gates to positions, roles, service centers, or users',
            'procurement.reporting'             => 'View procurement process reporting, analyze SLA KPIs, and export reports',
            'ldap.manage'                       => 'Manage LDAP configuration and group mappings',
            'ldap.sync'                         => 'Trigger manual LDAP synchronization',
            'ldap.view'                         => 'View LDAP configuration, group mappings, and sync history',
            'service_status.manage'             => 'Manage maintenance windows, monitored status services, and broadcasts',
            'service_status.view'               => 'View status page, maintenance windows, and service incidents',
            'cmdb.api_ingest'                   => 'Use CMDB ingest API for automated discovery scanners',
            'webhook.manage'                    => 'Manage webhook subscriptions, inbound API tokens, and monitor webhook queue',
            'webhook.view'                      => 'View webhook configurations, delivery logs, and queue status',
            'ssl.manage'                        => 'Manage SSL/TLS certificates and HTTPS enforcement',
            'admin.database.manage'             => 'Connect external enterprise databases, run connection tests, and execute live migrations',
            'system.modules.manage'             => 'Manage system modules and feature toggles under dual control',
            'irm.target_systems.import'         => 'Import target-system actual entitlements and manage import templates',
            'change.view'                       => 'Access change overview, change calendar, and change details',
            'change.create'                     => 'Create and submit Change Requests (RfC)',
            'change.edit'                       => 'Edit Change Requests, assignments, comments, attachments, subtasks, and emails',
            'change.approve'                    => 'Approve and reject Change Requests in CAB and workflow approvals',
            'change.implement'                  => 'Execute changes, advance phases, and complete Post-Implementation Reviews (PIR)',
            'change.manage'                     => 'Manage deployment types, change templates, and emergency escalations',
            'change.approve_emergency'          => 'Fast-track and retrospective approval for emergency security patches',
            'problem.view'                      => 'View problem records and root cause analyses',
            'problem.create'                    => 'Create new problem records',
            'problem.edit'                      => 'Edit problem records and root cause analyses',
            'problem.broadcast'                 => 'Broadcast workarounds to linked incidents',
            'problem.link_incident'             => 'Link and resolve incidents via problem records',
            'problem.close'                     => 'Close problem records',
            'problem.delete'                    => 'Permanently delete problem records',
            'problem.manage'                    => 'Full problem management administration',
            'major_incident.view'               => 'View major incidents and war rooms',
            'major_incident.declare'            => 'Escalate incidents to major incidents',
            'major_incident.contribute'         => 'Collaborate in the war room and add timeline updates',
            'major_incident.broadcast'          => 'Send stakeholder broadcasts',
            'major_incident.manage'             => 'Coordinate major incident management and swarm teams',
            'major_incident.close'              => 'Close major incidents and approve PIR',
            'canned_response.view'              => 'View canned responses',
            'canned_response.use'               => 'Use canned responses in ticket editor and email composer',
            'canned_response.manage'            => 'Create, edit, and delete canned responses',
            'macro.view'                        => 'View 1-click action macros and their action chains',
            'macro.use'                         => 'Execute 1-click action macros on tickets',
            'macro.manage'                      => 'Create, edit, and delete 1-click action macros',
            'user.deputies.manage'              => 'Manage personal deputies for approvals and authorization workflows',
            'cmdb.baseline_manage'              => 'Create, freeze, approve, and compare configuration baselines',
            'cmdb.drift_view'                   => 'View detected configuration drifts and deviations',
            'cmdb.drift_manage'                 => 'Resolve, accept, or remediate detected configuration drifts',
            'cmdb.policy_manage'                => 'Manage configuration health policy rules and run audits manually',
            'cmdb.topology_view'                => 'View interactive topology and blast-radius maps',
            'category.view'                     => 'View categories and service center mappings',
            'category.manage'                   => 'Manage categories centrally, assign service centers, and sort order',
            'cmdb.external.manage'              => 'Manage external CMDB connectors and credentials',
            'cmdb.external.sync'                => 'Trigger manual CMDB synchronization and inspect sync status',
            'cmdb.external.resolve_conflicts'   => 'View and resolve CMDB attribute conflicts',
            'vulnerability.view'                => 'View vulnerability advisory catalog and findings in assigned service centers',
            'vulnerability.view_own_assets'     => 'View findings for CMDB assets owned by the user or their organizational position',
            'vulnerability.view_all'            => 'View organization-wide overview of all vulnerability findings',
            'vulnerability.manage'              => 'Create, assign, comment on, import, and remediate vulnerability findings',
            'vulnerability.triage'              => 'Triage advisories (affected / not affected), resolve Shadow-IT hosts, and document risk overrides',
            'vulnerability.exception.request'   => 'Request risk acceptances, compensating controls, and false positives',
            'vulnerability.exception.approve'   => 'Approve or reject risk acceptances and exceptions under dual control',
            'vulnerability.settings.manage'     => 'Configure remediation SLAs, public feeds, scanner connectors, and automation rules',
            'vulnerability.report'              => 'Access vulnerability KPIs and export compliance PDF and CSV reports',
            'cmdb.sbom.manage'                  => 'Maintain software/SBOM components (CycloneDX/SPDX) and security criticality on CMDB assets',
            'location.view'                     => 'View sites, buildings, floors, and rooms',
            'location.manage'                   => 'Create, edit, deactivate, and delete sites, buildings, floors, and rooms',
        ];
    }

    /**
     * Initialisiert Basis-Policies & vorkonfigurierte Feeds (Core) sowie realistische Demo-Daten
     * für das Schwachstellenmanagement (`--with-test-data` / Demo-Modus, F-081 bis F-084).
     *
     * @param callable(string): void $log
     * @param array<string, int> $stats
     */
    private static function seedVulnerabilityManagement(PDO $pdo, bool $withTestData, string $locale, callable $log, array &$stats): void
    {
        if (!self::tableExists($pdo, 'vulnerability_sla_policies')) {
            return;
        }
        $isEn = ($locale === 'en');

        // 1. Core: Standard-Remediation-SLA-Policies idempotent sicherstellen
        $policies = [
            ['kev_emergency', 72,   75, 1, 30,  1],
            ['critical',      168,  75, 1, 60,  1],
            ['high',          336,  75, 1, 90,  1],
            ['medium',        720,  75, 0, 180, 1],
            ['low',           2160, 80, 0, 365, 1],
            ['info',          0,    0,  0, 365, 0],
        ];
        $stmtCheckPol = $pdo->prepare("SELECT `id` FROM `vulnerability_sla_policies` WHERE `risk_level` = :rl LIMIT 1");
        $stmtInsPol = $pdo->prepare(
            "INSERT INTO `vulnerability_sla_policies` (`risk_level`, `remediation_hours`, `warning_before_percent`, `require_dual_control_exception`, `max_risk_acceptance_days`, `is_sla_enabled`)
             VALUES (:rl, :hours, :warn, :dc, :maxdays, :enabled)"
        );
        foreach ($policies as [$rl, $hours, $warn, $dc, $maxdays, $enabled]) {
            $stmtCheckPol->execute([':rl' => $rl]);
            if (!$stmtCheckPol->fetchColumn()) {
                $stmtInsPol->execute([
                    ':rl' => $rl, ':hours' => $hours, ':warn' => $warn,
                    ':dc' => $dc, ':maxdays' => $maxdays, ':enabled' => $enabled,
                ]);
            }
        }

        // 2. Core: Vorkonfigurierte öffentliche Feeds (Opt-in: standardmäßig deaktiviert)
        if (self::tableExists($pdo, 'vulnerability_feed_sources')) {
            $feeds = [
                ['CERT-Bund / BSI WID (CSAF 2.0)', 'cert_bund_csaf', 'https://wid.cert-bund.de/.well-known/csaf/provider-metadata.json', 240],
                ['CERT-Bund / BSI WID (RSS-Feed)', 'cert_bund_rss', 'https://wid.cert-bund.de/content/public/securityAdvisory/rss', 120],
                ['CISA Known Exploited Vulnerabilities (KEV)', 'cisa_kev', 'https://www.cisa.gov/sites/default/files/feeds/known_exploited_vulnerabilities.json', 360],
                ['NIST NVD CVE 2.0 Enrichment API', 'nvd_api', 'https://services.nvd.nist.gov/rest/json/cves/2.0', 720],
                ['FIRST.org EPSS Exploit-Wahrscheinlichkeit', 'first_epss', 'https://api.first.org/data/v1/epss', 720],
                ['OSV.dev / GHSA Supply-Chain Batch API', 'osv_api', 'https://api.osv.dev/v1/querybatch', 360],
            ];
            $stmtCheckFeed = $pdo->prepare("SELECT `id` FROM `vulnerability_feed_sources` WHERE `provider_type` = :pt AND `feed_url` = :url LIMIT 1");
            $stmtInsFeed = $pdo->prepare(
                "INSERT INTO `vulnerability_feed_sources` (`name`, `provider_type`, `feed_url`, `sync_interval_minutes`, `use_corporate_proxy`, `verify_tls`, `is_enabled`)
                 VALUES (:name, :pt, :url, :interval, 1, 1, 0)"
            );
            foreach ($feeds as [$name, $pt, $url, $interval]) {
                $stmtCheckFeed->execute([':pt' => $pt, ':url' => $url]);
                if (!$stmtCheckFeed->fetchColumn()) {
                    $stmtInsFeed->execute([':name' => $name, ':pt' => $pt, ':url' => $url, ':interval' => $interval]);
                }
            }
        }

        if (!$withTestData || !self::tableExists($pdo, 'vulnerability_advisories') || !self::tableExists($pdo, 'vulnerability_findings')) {
            return;
        }

        // 3. Test-/Demo-Daten: Realistische Advisories, SBOM-Komponenten, Findings, 4AP-Ausnahme, Kampagne & Shadow-IT
        $scId = (int) ($pdo->query("SELECT `id` FROM `service_centers` ORDER BY `id` ASC LIMIT 1")->fetchColumn() ?: 1);
        $adminId = (int) ($pdo->query("SELECT `id` FROM `users` WHERE `username` = 'admin' LIMIT 1")->fetchColumn() ?: 1);
        $admin2Id = (int) ($pdo->query("SELECT `id` FROM `users` WHERE `username` = 'admin2' LIMIT 1")->fetchColumn() ?: $adminId);
        $agentId = (int) ($pdo->query("SELECT `id` FROM `users` WHERE `username` = 'agent' LIMIT 1")->fetchColumn() ?: $adminId);

        $cis = $pdo->query("SELECT `id`, `name`, `ip_address` FROM `configuration_items` ORDER BY `id` ASC LIMIT 4")->fetchAll(PDO::FETCH_ASSOC);
        $ci1 = isset($cis[0]['id']) ? (int) $cis[0]['id'] : null;
        $ci2 = isset($cis[1]['id']) ? (int) $cis[1]['id'] : $ci1;
        $ci3 = isset($cis[2]['id']) ? (int) $cis[2]['id'] : $ci1;

        if ($ci1 !== null && self::columnExists($pdo, 'configuration_items', 'security_criticality')) {
            $pdo->prepare("UPDATE `configuration_items` SET `security_criticality` = 'very_high', `network_exposure` = 'internet_exposed' WHERE `id` = :id AND `security_criticality` = 'normal' AND `network_exposure` = 'internal'")
                ->execute([':id' => $ci1]);
            if ($ci2 !== null && $ci2 !== $ci1) {
                $pdo->prepare("UPDATE `configuration_items` SET `security_criticality` = 'high', `network_exposure` = 'dmz' WHERE `id` = :id AND `security_criticality` = 'normal' AND `network_exposure` = 'internal'")
                    ->execute([':id' => $ci2]);
            }
        }

        $nowStr = gmdate('Y-m-d H:i:s');
        $dueSoon = gmdate('Y-m-d H:i:s', time() + 36 * 3600);
        $dueMedium = gmdate('Y-m-d H:i:s', time() + 10 * 86400);
        $expFuture = gmdate('Y-m-d H:i:s', time() + 45 * 86400);

        $swCompId1 = null;
        if ($ci1 !== null && self::tableExists($pdo, 'ci_software_components')) {
            $stmtCheckSw = $pdo->prepare("SELECT `id` FROM `ci_software_components` WHERE `ci_id` = :ci AND `product` = :prod LIMIT 1");
            $stmtInsSw = $pdo->prepare(
                "INSERT INTO `ci_software_components` (`ci_id`, `vendor`, `product`, `version`, `cpe23`, `purl`, `ecosystem`, `source_type`, `sbom_document_name`, `first_seen_at`, `last_seen_at`)
                 VALUES (:ci, :vendor, :prod, :ver, :cpe, :purl, :eco, :src, :doc, :now1, :now2)"
            );
            $demoComponents = [
                [$ci1, 'openssl', 'openssl', '3.0.13', 'cpe:2.3:a:openssl:openssl:3.0.13:*:*:*:*:*:*:*', 'pkg:deb/debian/openssl@3.0.13', 'deb', 'sbom_cyclonedx', 'edge-gateway.cdx.json'],
                [$ci1, 'apache', 'http_server', '2.4.58', 'cpe:2.3:a:apache:http_server:2.4.58:*:*:*:*:*:*:*', 'pkg:deb/debian/apache2@2.4.58', 'deb', 'sbom_cyclonedx', 'edge-gateway.cdx.json'],
                [$ci2 ?? $ci1, 'postgresql', 'postgresql', '15.6', 'cpe:2.3:a:postgresql:postgresql:15.6:*:*:*:*:*:*:*', 'pkg:rpm/rhel/postgresql@15.6', 'rpm', 'sbom_spdx', 'db-core.spdx.json'],
            ];
            foreach ($demoComponents as $idx => [$targetCi, $vendor, $prod, $ver, $cpe, $purl, $eco, $src, $doc]) {
                $stmtCheckSw->execute([':ci' => $targetCi, ':prod' => $prod]);
                $existingSwId = $stmtCheckSw->fetchColumn();
                if (!$existingSwId) {
                    $stmtInsSw->execute([
                        ':ci' => $targetCi, ':vendor' => $vendor, ':prod' => $prod, ':ver' => $ver,
                        ':cpe' => $cpe, ':purl' => $purl, ':eco' => $eco, ':src' => $src, ':doc' => $doc,
                        ':now1' => $nowStr, ':now2' => $nowStr,
                    ]);
                    $existingSwId = (int) $pdo->lastInsertId();
                }
                if ($idx === 0) {
                    $swCompId1 = (int) $existingSwId;
                }
            }
        }

        $demoAdvisories = [
            [
                'key' => 'WID-SEC-2026-0412',
                'cve' => 'CVE-2026-21901',
                'src' => 'cert_bund',
                'title' => $isEn
                    ? 'OpenSSL: Remote Code Execution via TLS Handshake Buffer Overflow (CERT-Bund / CISA KEV)'
                    : 'OpenSSL: Remote-Code-Ausführung über TLS-Handshake-Pufferüberlauf (CERT-Bund / CISA KEV)',
                'desc' => $isEn
                    ? 'A critical memory corruption flaw in OpenSSL 3.0.x allows unauthenticated remote attackers to execute arbitrary code during TLS 1.3 handshake parsing. Actively exploited in the wild (CISA KEV).'
                    : 'Eine kritische Speicherfehler-Schwachstelle in OpenSSL 3.0.x ermöglicht unauthentifizierten Angreifern die Remote-Code-Ausführung beim Verarbeiten von TLS-1.3-Handshakes. Aktive Ausnutzung beobachtet (CISA KEV).',
                'rem' => $isEn ? 'Upgrade OpenSSL to 3.0.16+ immediately and restart TLS services.' : 'OpenSSL umgehend auf Version 3.0.16+ aktualisieren und TLS-Dienste neu starten.',
                'cvss' => 9.8,
                'vec' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H',
                'sev' => 'critical',
                'epss' => 0.94210,
                'epss_p' => 0.99810,
                'kev' => 1,
                'ransom' => 1,
                'triage' => 'affected',
                'rationale' => $isEn ? 'Confirmed via SBOM match on internet-exposed gateway.' : 'Bestätigt durch SBOM-Treffer auf internetexponiertem Gateway.',
            ],
            [
                'key' => 'WID-SEC-2026-0418',
                'cve' => 'CVE-2026-22410',
                'src' => 'cert_bund',
                'title' => $isEn
                    ? 'Apache HTTP Server: Request Smuggling & Access Control Bypass (CERT-Bund)'
                    : 'Apache HTTP Server: HTTP Request Smuggling & Zugriffskontroll-Umgehung (CERT-Bund)',
                'desc' => $isEn
                    ? 'Improper parsing of reverse-proxy headers allows bypassing backend path restrictions.'
                    : 'Fehlerhafte Auswertung von Reverse-Proxy-Headern ermöglicht das Umgehen von Pfad-Zugriffskontrollen.',
                'rem' => $isEn ? 'Update Apache HTTP Server to 2.4.62 or apply mod_rewrite mitigation.' : 'Apache HTTP Server auf 2.4.62 aktualisieren oder mod_rewrite-Regel aktivieren.',
                'cvss' => 8.1,
                'vec' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:L/A:N',
                'sev' => 'high',
                'epss' => 0.31200,
                'epss_p' => 0.96100,
                'kev' => 0,
                'ransom' => 0,
                'triage' => 'pending',
                'rationale' => null,
            ],
            [
                'key' => 'WID-SEC-2026-0399',
                'cve' => 'CVE-2026-18842',
                'src' => 'cert_bund',
                'title' => $isEn
                    ? 'Citrix NetScaler ADC: Unauthenticated Session Hijacking'
                    : 'Citrix NetScaler ADC: Unauthentifiziertes Session-Hijacking',
                'desc' => $isEn
                    ? 'Vulnerability in Citrix NetScaler Gateway appliances.'
                    : 'Schwachstelle in Citrix NetScaler Gateway Appliances.',
                'rem' => $isEn ? 'Apply vendor hotfix if deployed.' : 'Hersteller-Hotfix einspielen, falls im Einsatz.',
                'cvss' => 8.8,
                'vec' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:R/S:U/C:H/I:H/A:H',
                'sev' => 'high',
                'epss' => 0.42000,
                'epss_p' => 0.97400,
                'kev' => 0,
                'ransom' => 0,
                'triage' => 'not_affected',
                'rationale' => $isEn
                    ? 'Verified against CMDB & network inventory: No Citrix NetScaler appliances are operated in our environment.'
                    : 'Gegen CMDB und Netzwerkinventar geprüft: Im eigenen Bestand werden keine Citrix NetScaler Appliances betrieben.',
            ],
            [
                'key' => 'GHSA-9x4m-2vqp-7k3r',
                'cve' => 'CVE-2026-20554',
                'src' => 'osv',
                'title' => $isEn
                    ? 'PostgreSQL JDBC / Server Extension: Privilege Escalation in Search Path'
                    : 'PostgreSQL Server-Erweiterung: Privilegieneskalation im Suchpfad',
                'desc' => $isEn
                    ? 'Authenticated low-privilege database users can trigger object shadowing during extension upgrades.'
                    : 'Authentifizierte Datenbankbenutzer mit geringen Rechten können bei Erweiterungs-Updates Objekt-Shadowing auslösen.',
                'rem' => $isEn ? 'Update PostgreSQL to 15.9+ and restrict search_path.' : 'PostgreSQL auf 15.9+ aktualisieren und search_path härten.',
                'cvss' => 6.5,
                'vec' => 'CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:U/C:H/I:N/A:N',
                'sev' => 'medium',
                'epss' => 0.04500,
                'epss_p' => 0.72000,
                'kev' => 0,
                'ransom' => 0,
                'triage' => 'affected',
                'rationale' => $isEn ? 'Applies to internal PostgreSQL cluster; compensated via strict DB roles.' : 'Betrifft internen PostgreSQL-Cluster; kompensiert durch restriktive DB-Rollen.',
            ],
        ];

        $advIds = [];
        $stmtCheckAdv = $pdo->prepare("SELECT `id` FROM `vulnerability_advisories` WHERE `advisory_key` = :key LIMIT 1");
        $stmtInsAdv = $pdo->prepare(
            "INSERT INTO `vulnerability_advisories`
                (`advisory_key`, `cve_id`, `source_type`, `title`, `description`, `remediation_summary`,
                 `cvss_v3_score`, `cvss_v3_vector`, `base_severity`, `epss_score`, `epss_percentile`,
                 `is_kev`, `kev_date_added`, `kev_ransomware_use`, `published_at`, `triage_status`,
                 `triage_rationale`, `triaged_by_user_id`, `triaged_at`, `references_json`)
             VALUES
                (:key, :cve, :src, :title, :desc, :rem, :cvss, :vec, :sev, :epss, :epssp,
                 :kev, :kevd, :ransom, :pub, :triage, :rat, :tby, :tat, :refs)"
        );
        foreach ($demoAdvisories as $adv) {
            $stmtCheckAdv->execute([':key' => $adv['key']]);
            $id = $stmtCheckAdv->fetchColumn();
            if (!$id) {
                $stmtInsAdv->execute([
                    ':key' => $adv['key'], ':cve' => $adv['cve'], ':src' => $adv['src'],
                    ':title' => $adv['title'], ':desc' => $adv['desc'], ':rem' => $adv['rem'],
                    ':cvss' => $adv['cvss'], ':vec' => $adv['vec'], ':sev' => $adv['sev'],
                    ':epss' => $adv['epss'], ':epssp' => $adv['epss_p'],
                    ':kev' => $adv['kev'], ':kevd' => $adv['kev'] ? gmdate('Y-m-d') : null,
                    ':ransom' => $adv['ransom'], ':pub' => $nowStr,
                    ':triage' => $adv['triage'], ':rat' => $adv['rationale'],
                    ':tby' => $adv['triage'] !== 'pending' ? $adminId : null,
                    ':tat' => $adv['triage'] !== 'pending' ? $nowStr : null,
                    ':refs' => json_encode(['https://wid.cert-bund.de/portal/wid/kurzinformationen']),
                ]);
                $id = (int) $pdo->lastInsertId();
            }
            $advIds[$adv['key']] = (int) $id;
        }

        if (self::tableExists($pdo, 'vulnerability_watchlists')) {
            $stmtCheckWl = $pdo->prepare("SELECT `id` FROM `vulnerability_watchlists` WHERE `name` = :name LIMIT 1");
            $wlName = $isEn ? 'Web & Edge Infrastructure (OpenSSL / Apache / Nginx)' : 'Web- & Edge-Infrastruktur (OpenSSL / Apache / Nginx)';
            $stmtCheckWl->execute([':name' => $wlName]);
            if (!$stmtCheckWl->fetchColumn()) {
                $pdo->prepare(
                    "INSERT INTO `vulnerability_watchlists` (`name`, `vendor_pattern`, `product_pattern`, `keywords_json`, `default_service_center_id`, `min_severity`, `is_active`)
                     VALUES (:name, :vp, :pp, :kw, :sc, 'medium', 1)"
                )->execute([
                    ':name' => $wlName, ':vp' => 'apache,openssl,nginx', ':pp' => 'http_server,openssl,nginx',
                    ':kw' => json_encode(['openssl', 'apache', 'nginx', 'tls']), ':sc' => $scId,
                ]);
            }
        }
        if ($ci1 !== null && self::tableExists($pdo, 'vulnerability_advisory_matches') && isset($advIds['WID-SEC-2026-0418'])) {
            $stmtCheckM = $pdo->prepare("SELECT `id` FROM `vulnerability_advisory_matches` WHERE `advisory_id` = :aid AND `ci_id` = :ci LIMIT 1");
            $stmtCheckM->execute([':aid' => $advIds['WID-SEC-2026-0418'], ':ci' => $ci1]);
            if (!$stmtCheckM->fetchColumn()) {
                $pdo->prepare(
                    "INSERT INTO `vulnerability_advisory_matches` (`advisory_id`, `ci_id`, `match_type`, `confidence`, `match_details`, `status`)
                     VALUES (:aid, :ci, 'cpe_exact', 'high', 'cpe:2.3:a:apache:http_server:2.4.58', 'pending')"
                )->execute([':aid' => $advIds['WID-SEC-2026-0418'], ':ci' => $ci1]);
            }
        }

        $todayPrefix = 'VUL#' . gmdate('Y-m-d') . '-';
        $demoFindings = [
            [
                'key' => 'openssl_kev',
                'fp' => hash('sha256', 'demo-finding-openssl-kev-' . (string) ($ci1 ?? 0)),
                'adv_id' => $advIds['WID-SEC-2026-0412'],
                'ci_id' => $ci1,
                'sw_id' => $swCompId1,
                'title' => $isEn ? 'OpenSSL 3.0.13 TLS RCE on Edge Gateway (CISA KEV)' : 'OpenSSL 3.0.13 TLS-RCE auf Edge-Gateway (CISA KEV)',
                'status' => 'open',
                'base' => 'critical',
                'eff' => 'critical',
                'score' => 98.50,
                'due' => $dueSoon,
                'sla' => 'warning',
                'host' => (string) ($cis[0]['name'] ?? 'edge-gw-01.local'),
                'port' => 443,
                'proto' => 'tcp',
                'pkg' => 'openssl',
                'ver' => '3.0.13',
                'fix' => '3.0.16',
                'assignee' => $agentId,
            ],
            [
                'key' => 'apache_smuggling',
                'fp' => hash('sha256', 'demo-finding-apache-smuggling-' . (string) ($ci2 ?? 0)),
                'adv_id' => $advIds['WID-SEC-2026-0418'],
                'ci_id' => $ci2,
                'sw_id' => null,
                'title' => $isEn ? 'Apache HTTP Server 2.4.58 Request Smuggling' : 'Apache HTTP Server 2.4.58 Request Smuggling',
                'status' => 'in_remediation',
                'base' => 'high',
                'eff' => 'high',
                'score' => 79.40,
                'due' => $dueMedium,
                'sla' => 'on_track',
                'host' => (string) ($cis[1]['name'] ?? 'app-srv-01.local'),
                'port' => 8080,
                'proto' => 'tcp',
                'pkg' => 'apache2',
                'ver' => '2.4.58',
                'fix' => '2.4.62',
                'assignee' => $agentId,
            ],
            [
                'key' => 'pg_searchpath',
                'fp' => hash('sha256', 'demo-finding-pg-searchpath-' . (string) ($ci3 ?? 0)),
                'adv_id' => $advIds['GHSA-9x4m-2vqp-7k3r'],
                'ci_id' => $ci3,
                'sw_id' => null,
                'title' => $isEn ? 'PostgreSQL 15.6 Extension Search Path Hardening' : 'PostgreSQL 15.6 Erweiterungs-Suchpfad-Härtung',
                'status' => 'risk_accepted',
                'base' => 'medium',
                'eff' => 'medium',
                'score' => 52.00,
                'due' => $dueMedium,
                'sla' => 'paused',
                'host' => (string) ($cis[2]['name'] ?? 'db-core-01.local'),
                'port' => 5432,
                'proto' => 'tcp',
                'pkg' => 'postgresql',
                'ver' => '15.6',
                'fix' => '15.9',
                'assignee' => $adminId,
            ],
        ];

        $findingIds = [];
        $stmtCheckFind = $pdo->prepare("SELECT `id` FROM `vulnerability_findings` WHERE `finding_fingerprint` = :fp LIMIT 1");
        $stmtCheckFindFallback = $pdo->prepare(
            "SELECT `id` FROM `vulnerability_findings` WHERE `advisory_id` = :adv AND `package_name` = :pkg AND `host_identifier` = :host LIMIT 1"
        );
        $stmtInsFind = $pdo->prepare(
            "INSERT INTO `vulnerability_findings`
                (`finding_number`, `finding_fingerprint`, `advisory_id`, `ci_id`, `software_component_id`,
                 `service_center_id`, `assigned_user_id`, `title`, `status`, `base_severity`, `effective_risk`,
                 `risk_score`, `sla_due_at`, `sla_status`, `host_identifier`, `port`, `protocol`,
                 `package_name`, `package_version`, `fixed_version`, `first_seen_at`, `last_seen_at`)
             VALUES
                (:num, :fp, :adv, :ci, :sw, :sc, :assignee, :title, :status, :base, :eff,
                 :score, :due, :sla, :host, :port, :proto, :pkg, :ver, :fix, :now1, :now2)"
        );
        foreach ($demoFindings as $f) {
            $stmtCheckFind->execute([':fp' => $f['fp']]);
            $fid = $stmtCheckFind->fetchColumn();
            if (!$fid) {
                $stmtCheckFindFallback->execute([':adv' => $f['adv_id'], ':pkg' => $f['pkg'], ':host' => $f['host']]);
                $fid = $stmtCheckFindFallback->fetchColumn();
            }
            if (!$fid) {
                $findingNum = self::nextSequentialSeedNumber($pdo, 'vulnerability_findings', 'finding_number', $todayPrefix);
                $stmtInsFind->execute([
                    ':num' => $findingNum, ':fp' => $f['fp'], ':adv' => $f['adv_id'], ':ci' => $f['ci_id'],
                    ':sw' => $f['sw_id'], ':sc' => $scId, ':assignee' => $f['assignee'], ':title' => $f['title'],
                    ':status' => $f['status'], ':base' => $f['base'], ':eff' => $f['eff'], ':score' => $f['score'],
                    ':due' => $f['due'], ':sla' => $f['sla'], ':host' => $f['host'], ':port' => $f['port'],
                    ':proto' => $f['proto'], ':pkg' => $f['pkg'], ':ver' => $f['ver'], ':fix' => $f['fix'],
                    ':now1' => $nowStr, ':now2' => $nowStr,
                ]);
                $fid = (int) $pdo->lastInsertId();
                $pdo->prepare(
                    "INSERT INTO `vulnerability_finding_sources` (`finding_id`, `source_type`, `external_finding_id`, `scanner_plugin_id`, `confidence`, `source_status`, `first_seen_at`, `last_seen_at`, `evidence_json`)
                     VALUES (:fid, 'feed_cert_bund', :ext, 'SBOM-CPE-MATCH', 'high', 'active', :now1, :now2, :ev)"
                )->execute([
                    ':fid' => $fid, ':ext' => $findingNum, ':now1' => $nowStr, ':now2' => $nowStr,
                    ':ev' => json_encode(['package' => $f['pkg'], 'installed' => $f['ver'], 'fixed' => $f['fix']]),
                ]);
            }
            $findingIds[$f['key']] = (int) $fid;
        }

        $f3Id = $findingIds['pg_searchpath'] ?? null;
        if ($f3Id !== null && self::tableExists($pdo, 'vulnerability_exceptions')) {
            $stmtCheckExc = $pdo->prepare("SELECT `id` FROM `vulnerability_exceptions` WHERE `finding_id` = :fid LIMIT 1");
            $stmtCheckExc->execute([':fid' => $f3Id]);
            if (!$stmtCheckExc->fetchColumn()) {
                $pdo->prepare(
                    "INSERT INTO `vulnerability_exceptions`
                        (`finding_id`, `exception_type`, `status`, `justification`, `compensating_controls`,
                         `expires_at`, `requires_dual_control`, `requested_by_user_id`, `approved_by_user_id`, `decision_note`, `decided_at`)
                     VALUES (:fid, 'risk_acceptance', 'approved', :just, :comp, :exp, 1, :req, :app, :note, :dec)"
                )->execute([
                    ':fid' => $f3Id,
                    ':just' => $isEn ? 'Upgrade scheduled for next quarterly maintenance window.' : 'Update für das nächste reguläre Quartals-Wartungsfenster eingeplant.',
                    ':comp' => $isEn ? 'Database access restricted to private VLAN; CREATE privilege revoked on public schema.' : 'Datenbankzugriff auf privates VLAN beschränkt; CREATE-Recht auf Schema public entzogen.',
                    ':exp' => $expFuture, ':req' => $agentId, ':app' => $admin2Id,
                    ':note' => $isEn ? 'Approved under dual control with compensating network & DB controls.' : 'Im 4-Augen-Prinzip unter Berücksichtigung der kompensierenden Maßnahmen freigegeben.',
                    ':dec' => $nowStr,
                ]);
            }
        }

        if (self::tableExists($pdo, 'vulnerability_scanner_connectors')) {
            $connName = 'Greenbone / OpenVAS (Demo XML Import)';
            $stmtCheckConn = $pdo->prepare("SELECT `id` FROM `vulnerability_scanner_connectors` WHERE `name` = :name LIMIT 1");
            $stmtCheckConn->execute([':name' => $connName]);
            $connId = $stmtCheckConn->fetchColumn();
            if (!$connId) {
                $pdo->prepare(
                    "INSERT INTO `vulnerability_scanner_connectors` (`name`, `provider_type`, `integration_mode`, `default_service_center_id`, `auto_create_ci`, `auto_close_enabled`, `is_active`)
                     VALUES (:name, 'openvas', 'upload_only', :sc, 0, 1, 1)"
                )->execute([':name' => $connName, ':sc' => $scId]);
                $connId = (int) $pdo->lastInsertId();
            }

            if ($connId && self::tableExists($pdo, 'vulnerability_unmatched_hosts')) {
                $shadowFp = hash('sha256', 'demo-shadow-it-10.99.42.17');
                $stmtCheckSh = $pdo->prepare("SELECT `id` FROM `vulnerability_unmatched_hosts` WHERE `host_fingerprint` = :fp LIMIT 1");
                $stmtCheckSh->execute([':fp' => $shadowFp]);
                if (!$stmtCheckSh->fetchColumn()) {
                    $pdo->prepare(
                        "INSERT INTO `vulnerability_unmatched_hosts` (`connector_id`, `external_host_id`, `hostname`, `fqdn`, `ip_address`, `os_detected`, `host_fingerprint`, `resolution_status`, `first_seen_at`, `last_seen_at`)
                         VALUES (:cid, 'ov-host-9942', 'legacy-print-srv', 'legacy-print-srv.corp.local', '10.99.42.17', 'Ubuntu 20.04 LTS', :fp, 'pending', :now1, :now2)"
                    )->execute([':cid' => (int) $connId, ':fp' => $shadowFp, ':now1' => $nowStr, ':now2' => $nowStr]);
                }
            }
        }

        if (self::tableExists($pdo, 'vulnerability_campaigns') && isset($findingIds['openssl_kev'])) {
            $campTitle = $isEn ? 'Emergency TLS / OpenSSL 3.0.16 Rollout' : 'Notfall-Rollout TLS / OpenSSL 3.0.16';
            $stmtCheckCamp = $pdo->prepare("SELECT `id` FROM `vulnerability_campaigns` WHERE `advisory_id` = :adv AND `title` = :title LIMIT 1");
            $stmtCheckCamp->execute([':adv' => $advIds['WID-SEC-2026-0412'], ':title' => $campTitle]);
            if (!$stmtCheckCamp->fetchColumn()) {
                $campNum = self::nextSequentialSeedNumber($pdo, 'vulnerability_campaigns', 'campaign_number', 'VCMP#' . gmdate('Y-m-d') . '-');
                $pdo->prepare(
                    "INSERT INTO `vulnerability_campaigns` (`campaign_number`, `title`, `description`, `advisory_id`, `service_center_id`, `owner_user_id`, `status`, `target_due_at`, `created_by_user_id`)
                     VALUES (:cn, :title, :desc, :adv, :sc, :owner, 'in_progress', :due, :creator)"
                )->execute([
                    ':cn' => $campNum,
                    ':title' => $campTitle,
                    ':desc' => $isEn ? 'Coordinated emergency patching across all internet-facing gateways.' : 'Koordiniertes Notfall-Patching aller internetexponierten Gateways.',
                    ':adv' => $advIds['WID-SEC-2026-0412'], ':sc' => $scId, ':owner' => $adminId, ':due' => $dueSoon, ':creator' => $adminId,
                ]);
                $campId = (int) $pdo->lastInsertId();
                $chkCf = $pdo->prepare("SELECT 1 FROM `vulnerability_campaign_findings` WHERE `campaign_id` = :cid AND `finding_id` = :fid LIMIT 1");
                $chkCf->execute([':cid' => $campId, ':fid' => $findingIds['openssl_kev']]);
                if ($chkCf->fetchColumn() === false) {
                    $pdo->prepare("INSERT INTO `vulnerability_campaign_findings` (`campaign_id`, `finding_id`) VALUES (:cid, :fid)")
                        ->execute([':cid' => $campId, ':fid' => $findingIds['openssl_kev']]);
                }
            }
        }

        $log($isEn
            ? "[OK] Vulnerability management policies, preconfigured feeds, and demo data synchronized."
            : "[OK] Schwachstellenmanagement-Policies, Feed-Profile und Demo-Daten synchronisiert.");
    }

    /**
     * Ermittelt die nächste freie laufende Nummer (`PREFIX0001`, `PREFIX0002`, ...) für kollisionsfreies,
     * idempotentes Seeding bestehender Datenbanken (Multi-DBMS-portabel via `ESCAPE '!'`).
     */
    private static function nextSequentialSeedNumber(PDO $pdo, string $table, string $column, string $prefix): string
    {
        $allowedTables = ['vulnerability_findings', 'vulnerability_campaigns'];
        $allowedColumns = ['finding_number', 'campaign_number'];
        if (!in_array($table, $allowedTables, true) || !in_array($column, $allowedColumns, true)) {
            throw new \InvalidArgumentException("Unzulässige Seeder-Sequenzquelle: {$table}.{$column}");
        }

        $like = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $prefix) . '%';
        $stmt = $pdo->prepare(
            "SELECT `{$column}` FROM `{$table}` WHERE `{$column}` LIKE :pref ESCAPE '!' ORDER BY `{$column}` DESC LIMIT 1"
        );
        $stmt->execute([':pref' => $like]);
        $last = $stmt->fetchColumn();
        $seq = 1;
        if (is_string($last) && str_starts_with($last, $prefix)) {
            $seq = ((int) substr($last, strlen($prefix))) + 1;
        }
        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Ermittelt den PDO-Treiber fehlertolerant (auch für Mock-PDOs ohne parent::__construct()).
     */
    private static function detectDriver(PDO $pdo): string
    {
        try {
            $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            return $driver === 'mariadb' ? 'mysql' : $driver;
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Prüft datenbankunabhängig, ob eine Spalte existiert, ohne PostgreSQL-Transaktionen abzubrechen.
     */
    private static function columnExists(PDO $pdo, string $tableName, string $columnName): bool
    {
        $driver = self::detectDriver($pdo);
        try {
            if ($driver === 'pgsql') {
                $stmt = $pdo->prepare(
                    "SELECT 1 FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = :table_name AND column_name = :column_name LIMIT 1"
                );
                $stmt->execute([':table_name' => $tableName, ':column_name' => $columnName]);
                return $stmt->fetchColumn() !== false;
            }
            if ($driver === 'mysql') {
                $stmt = $pdo->prepare(
                    "SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table_name AND column_name = :column_name LIMIT 1"
                );
                $stmt->execute([':table_name' => $tableName, ':column_name' => $columnName]);
                return $stmt->fetchColumn() !== false;
            }
            if ($driver === 'sqlsrv') {
                $stmt = $pdo->prepare(
                    "SELECT 1 FROM sys.columns WHERE object_id = OBJECT_ID(:table_name) AND name = :column_name"
                );
                $stmt->execute([':table_name' => $tableName, ':column_name' => $columnName]);
                return $stmt->fetchColumn() !== false;
            }

            $stmt = $pdo->query("SELECT `{$columnName}` FROM `{$tableName}` WHERE 1 = 0");
            return $stmt !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Prüft datenbankunabhängig, ob eine Tabelle existiert, ohne PostgreSQL-Transaktionen abzubrechen.
     */
    private static function tableExists(PDO $pdo, string $tableName): bool
    {
        if (self::detectDriver($pdo) === 'pgsql') {
            try {
                $stmt = $pdo->prepare(
                    "SELECT 1 FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = :table_name LIMIT 1"
                );
                $stmt->execute([':table_name' => $tableName]);
                return $stmt->fetchColumn() !== false;
            } catch (Throwable) {
                return false;
            }
        }

        try {
            $stmt = $pdo->query("SELECT 1 FROM `{$tableName}` WHERE 1 = 0");
            return $stmt !== false;
        } catch (Throwable) {
            return false;
        }
    }
}
