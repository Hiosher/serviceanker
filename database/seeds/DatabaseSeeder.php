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
 *    - Beispiel-Tickets (Incident & Service Request) inkl. Notizen, SLA-Pausen & Subtasks
 *    - CMDB-Assets (Server, DB, Switch, Gateway) & Topologie-Beziehungen
 *    - KEDB Known Error Testdaten
 *    - Wissensdatenbank (KB) Test-Artikel
 *    - Identity & Rights Management (IRM) Testdaten via IrmSeeder
 */
final class DatabaseSeeder
{
    /** @var list<string> Berechtigungen mit gehärtetem Vier-Augen-Prinzip-Standard (049, 067, 069) */
    private const DUAL_CONTROL_DEFAULT_PERMISSIONS = [
        'audit.view_ip',
        'user.manage',
        'role.manage',
        'system.settings',
        'auth_security.manage',
        'ldap.manage',
        'scim.manage',
        'admin.database.manage',
        'mail_account.manage',
        'webhook.manage',
        'cmdb.external.manage',
        'system.modules.manage',
    ];

    /**
     * Führt das Seeding durch.
     *
     * @param PDO $pdo
     * @param bool $withTestData Ob zusätzliche Testdaten bereitgestellt werden sollen
     * @param string|null $adminPassword Optionales Initialpasswort für das Admin-Konto (Standard: zufälliges Einmalpasswort)
     * @param (callable(string): void)|null $logger
     * @param string|null $testUserPassword Optionales Initialpasswort für Test-Accounts (im Demo-Modus stets zufällig)
     * @return array<string, int>
     */
    public static function run(
        PDO $pdo,
        bool $withTestData = false,
        ?string $adminPassword = null,
        ?callable $logger = null,
        ?string $testUserPassword = null
    ): array {
        $log = $logger ?? static function (string $msg): void {
            echo $msg . PHP_EOL;
        };

        $modeLabel = $withTestData ? 'Vollständig (Inklusive Testdaten)' : 'Basis / Core (Nur Rollen, Berechtigungen & Admin-Konto)';
        $log("=============================================================");
        $log(" ServiceAnker - Database Seeder");
        $log(" Modus: {$modeLabel}");
        $log("=============================================================");

        $stats = [
            'roles'            => 0,
            'permissions'      => 0,
            'role_permissions' => 0,
            'users_created'    => 0,
            'service_centers'  => 0,
            'catalog_items'    => 0,
            'sla_profiles'     => 0,
            'tickets_created'  => 0,
            'cmdb_cis'         => 0,
            'with_test_data'   => $withTestData ? 1 : 0,
        ];

        $inExternalTx = $pdo->inTransaction();
        if (!$inExternalTx) {
            $pdo->beginTransaction();
        }

        try {
            // ------------------------------------------------------------------------
            // 1. Die 6 ITIL-Standardrollen synchronisieren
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

            $log("[OK] " . count($roles) . " ITIL-Standardrollen synchronisiert.");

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
                // IT-Vertragsmanagement & SAM (F-035)
                ['slug' => 'contract.view',              'module' => 'contract_and_license_management', 'description' => 'Verträge und zugehörige Assets/Lizenzen einsehen'],
                ['slug' => 'contract.create',            'module' => 'contract_and_license_management', 'description' => 'Neue Verträge anlegen'],
                ['slug' => 'contract.edit',              'module' => 'contract_and_license_management', 'description' => 'Bestehende Verträge bearbeiten und verknüpfen'],
                ['slug' => 'contract.delete',            'module' => 'contract_and_license_management', 'description' => 'Verträge löschen'],
                ['slug' => 'contract.manage',            'module' => 'contract_and_license_management', 'description' => 'Vollständige Vertragsverwaltung'],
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
            ];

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

            // 4AP-Standardflags für neu angelegte kritische Rechte (z. B. user.manage, system.settings) setzen,
            // ohne bewusste spätere 4AP-Aufhebungen auf Bestandsinstanzen zu überschreiben.
            $newlyInsertedDualControl = array_values(array_intersect($newlyInsertedPerms, self::DUAL_CONTROL_DEFAULT_PERMISSIONS));
            if ($newlyInsertedDualControl !== []) {
                try {
                    $stmtSetDc = $pdo->prepare("UPDATE `permissions` SET `requires_dual_control` = 1 WHERE `slug` = :slug");
                    foreach ($newlyInsertedDualControl as $dcSlug) {
                        $stmtSetDc->execute([':slug' => $dcSlug]);
                    }
                } catch (Throwable) {
                    // Tolerieren falls Minimal-/Mock-Schema requires_dual_control nicht abbildet
                }
            }
            $log("[OK] " . count($permissions) . " Berechtigungen synchronisiert.");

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
                    'cmdb.drift_view', 'cmdb.topology_view', 'category.view',
                    'kb.view', 'kb.manage', 'template.use', 'template.view',
                    'ticket.transfer_center', 'ticket.email.send', 'deflection.use',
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
                ],
                'teamlead' => [
                    'ticket.create', 'ticket.view.own', 'ticket.view.all', 'ticket.work',
                    'ticket.assign', 'ticket.link_master', 'cmdb.view', 'cmdb.manage',
                    'cmdb.baseline_manage', 'cmdb.drift_view', 'cmdb.topology_view',
                    'cmdb.external.sync', 'cmdb.external.resolve_conflicts', 'category.view',
                    'kb.view', 'kb.manage', 'sla.override', 'report.view', 'report.export',
                    'user.view', 'template.manage', 'template.use', 'template.view',
                    'ticket.transfer_center', 'mail_monitor.view', 'ticket.email.send',
                    'service_status.view', 'service_status.manage', 'webhook.view', 'csat.view',
                    'llm_config.view', 'deflection.view', 'deflection.use',
                    'irm.team.view_rights', 'irm.requests.approve_supervisor',
                    'irm.ci.manage_entitlements', 'irm.certification.review', 'irm.catalog.request',
                    'irm.target_systems.import',
                    'data.history.view', 'data.cmdb.export', 'data.irm.export',
                    'contract.view', 'contract.create', 'contract.edit', 'contract.manage',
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
                ],
                'revisor' => [
                    'ticket.create', 'ticket.view.own', 'ticket.view.all',
                    'approval.decide',
                    'cmdb.view', 'cmdb.drift_view', 'cmdb.topology_view', 'category.view',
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
                ],
                'asset_manager' => [
                    'cmdb.view', 'cmdb.manage', 'cmdb.api_ingest', 'deflection.use',
                ],
                'admin' => \App\Core\DemoMode::isEnabled()
                    ? array_values(array_diff(array_keys($permMap), \App\Core\DemoMode::forbiddenPermissions()))
                    : array_keys($permMap),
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
            $log("[OK] Rollen-Berechtigungs-Matrix verknüpft ({$linkCount} Zuordnungen).");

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

            $effectiveTestPassword = ($testUserPassword !== null && $testUserPassword !== '')
                ? $testUserPassword
                : ($isDemoMode ? 'Demo!' . bin2hex(\random_bytes(16)) : 'Password123!');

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
                'department'    => 'IT-Governance & Platform',
                'password_hash' => $adminPasswordHash,
            ];

            $admin2User = [
                'role_slug'     => 'admin',
                'username'      => 'admin2',
                'email'         => getenv('ADMIN2_EMAIL') ?: 'admin2@serviceanker.local',
                'first_name'    => 'Zweiter',
                'last_name'     => 'Administrator',
                'department'    => 'IT-Governance & Platform',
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
                        'last_name'     => 'Revision',
                        'department'    => 'Internal Audit & Compliance',
                        'password_hash' => $testPasswordHash,
                    ],
                    [
                        'role_slug'     => 'teamlead',
                        'username'      => 'teamlead',
                        'email'         => 'teamlead@serviceanker.local',
                        'first_name'    => 'Thomas',
                        'last_name'     => 'Leitner',
                        'department'    => 'IT Service Desk Leitung',
                        'password_hash' => $testPasswordHash,
                    ],
                    [
                        'role_slug'     => 'agent',
                        'username'      => 'agent',
                        'email'         => 'agent@serviceanker.local',
                        'first_name'    => 'Alex',
                        'last_name'     => 'Support',
                        'department'    => 'IT Service Desk (1st/2nd Level)',
                        'password_hash' => $testPasswordHash,
                    ],
                    [
                        'role_slug'     => 'approver',
                        'username'      => 'approver',
                        'email'         => 'approver@serviceanker.local',
                        'first_name'    => 'Dr. Markus',
                        'last_name'     => 'Freigabe',
                        'department'    => 'Change Advisory Board (CAB)',
                        'password_hash' => $testPasswordHash,
                    ],
                    [
                        'role_slug'     => 'requester',
                        'username'      => 'requester',
                        'email'         => 'requester@serviceanker.local',
                        'first_name'    => 'Sabine',
                        'last_name'     => 'Musterfrau',
                        'department'    => 'Finanzbuchhaltung',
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
                    $log("  [-] Benutzer '{$u['username']}' ({$u['email']}) existiert bereits (ID: {$existingId}).");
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
                $mustChangeThisAdmin = ($u['username'] === 'admin' && $mustChangeAdminPassword)
                    || ($u['username'] === 'admin2' && $mustChangeAdmin2Password);
                if ($mustChangeThisAdmin) {
                    try {
                        $pdo->prepare("UPDATE `users` SET `must_change_password` = 1 WHERE `id` = :id")
                            ->execute([':id' => $newUserId]);
                    } catch (\Throwable) {
                        // Tolerieren falls Minimal-/Mock-Schema must_change_password nicht abbildet
                    }
                }
                $label = $isSeededAdmin ? '[+] System-Administrator' : '  [+] Benutzer';
                $log("{$label} '{$u['username']}' ({$u['role_slug']}) angelegt (ID: {$newUserId}).");
                if ($u['username'] === 'admin' && $generatedAdminPassword !== null) {
                    $log("[!] Einmal-Initialpasswort für 'admin': {$generatedAdminPassword} (Passwortwechsel beim ersten Login erzwungen)");
                }
                if ($u['username'] === 'admin2' && $generatedAdmin2Password !== null) {
                    $log("[!] Einmal-Initialpasswort für 'admin2': {$generatedAdmin2Password} (Passwortwechsel beim ersten Login erzwungen)");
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

                $log("[OK] " . count($serviceCenters) . " Standard-Service-Center synchronisiert.");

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
                }
            }

            // ------------------------------------------------------------------------
            // 6. Service-Katalog- & Incident-Vorlagen (System-Definitionen)
            // ------------------------------------------------------------------------
            $hasCatalogTable = self::tableExists($pdo, 'service_catalog_items');
            if ($hasCatalogTable) {
                $catalogItems = [
                    [
                        'slug'              => 'hardware-order',
                        'template_type'     => 'service_request',
                        'name'              => 'Hardware-Bestellung (Notebook / Monitor / Zubehör)',
                        'category'          => 'Arbeitsplatz & Hardware',
                        'description'       => 'Standardisierte Anforderung von Endgeräten und Peripherie über den zentralen IT-Einkauf.',
                        'default_title_prefix' => null,
                        'default_description_template' => null,
                        'default_impact'    => 'low',
                        'default_urgency'   => 'medium',
                        'default_priority'  => 'p3_medium',
                        'requires_approval' => 1,
                        'is_public'         => 1,
                        'sort_order'        => 100,
                        'form_schema'       => json_encode([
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
                        'slug'              => 'vpn-access',
                        'template_type'     => 'service_request',
                        'name'              => 'VPN-Fernzugriff & Firewall-Freischaltung',
                        'category'          => 'Netzwerk & Sicherheit',
                        'description'       => 'Beantragung eines zeitlich befristeten oder dauerhaften IPsec/WireGuard-VPN-Zugangs.',
                        'default_title_prefix' => null,
                        'default_description_template' => null,
                        'default_impact'    => 'medium',
                        'default_urgency'   => 'medium',
                        'default_priority'  => 'p3_medium',
                        'requires_approval' => 1,
                        'is_public'         => 1,
                        'sort_order'        => 100,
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
                        'template_type'     => 'service_request',
                        'name'              => 'Software-Lizenz & Anwendungsberechtigung',
                        'category'          => 'Software & Lizenzen',
                        'description'       => 'Zuweisung lizenzpflichtiger Fachanwendungen und Cloud-Subskriptionen.',
                        'default_title_prefix' => null,
                        'default_description_template' => null,
                        'default_impact'    => 'low',
                        'default_urgency'   => 'low',
                        'default_priority'  => 'p4_low',
                        'requires_approval' => 0,
                        'is_public'         => 1,
                        'sort_order'        => 100,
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
                        'template_type'     => 'service_request',
                        'name'              => 'Mitarbeiter-Onboarding (IT-Arbeitsplatz, AD-Konto & Zutritt)',
                        'category'          => 'Zugriff & Identität',
                        'description'       => 'Vollständige Bereitstellung für neue Mitarbeitende inkl. automatischer Sub-Tasks für IAM, Hardware und Gebäudesicherheit.',
                        'default_title_prefix' => null,
                        'default_description_template' => null,
                        'default_impact'    => 'medium',
                        'default_urgency'   => 'medium',
                        'default_priority'  => 'p3_medium',
                        'requires_approval' => 1,
                        'is_public'         => 1,
                        'sort_order'        => 100,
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
                $log("[OK] " . count($catalogItems) . " Service-Katalog- & Incident-Vorlagen synchronisiert.");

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
                        $stats['tickets_created']++;

                        // 2. Beispiel-Service-Request
                        $stmtInsertTicket->execute([
                            ':ticket_number'     => 'SRQ-2026-00002',
                            ':type'              => 'service_request',
                            ':catalog_item_id'   => isset($catalogMap['vpn-access']) ? (int) $catalogMap['vpn-access'] : null,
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
                        $stats['tickets_created']++;

                        if (self::tableExists($pdo, 'ticket_comments')) {
                            $stmtComment = $pdo->prepare("
                                INSERT INTO `ticket_comments` (`ticket_id`, `author_id`, `body`, `is_internal`)
                                VALUES (:ticket_id, :author_id, :body, :is_internal)
                            ");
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
                            $stmtComment->execute([
                                ':ticket_id'   => $srqId,
                                ':author_id'   => $agentId,
                                ':body'        => 'Bitte teile uns noch die Seriennummer deines Dienst-Notebooks mit, damit wir das VPN-Zertifikat ausstellen können (Status auf Warten auf Kunde gesetzt).',
                                ':is_internal' => 0,
                            ]);
                        }

                        $log("[OK] 2 Beispiel-Tickets (INC-2026-00001 & SRQ-2026-00002) inkl. Kommentaren angelegt.");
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
                        'name'                      => 'Platin 24/7 Major Incident (P1 Kritisch)',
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
                        'name'                      => 'Gold Business SLA (P2 Hoch)',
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
                        'name'                      => 'Silber Standard SLA (P3 Mittel)',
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
                        'name'                      => 'Bronze Best-Effort SLA (P4 Niedrig)',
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
                $log("[OK] " . count($slaProfiles) . " SLA-Profile synchronisiert.");

                // Feiertage
                if (self::tableExists($pdo, 'holidays')) {
                    $holidays = [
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

                    $rules = [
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
                                        VALUES (:ticket_id, 'pending_customer', 'Rückfrage an Melderin bezüglich Seriennummer des Dienst-Notebooks', :started_at, NULL, 0, :user_id)
                                    ")->execute([
                                        ':ticket_id'  => $srqTicketId,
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
                }
            }

            // ------------------------------------------------------------------------
            // 8. CMDB Assets, KEDB & Wissensdatenbank
            // TESTDATEN: Wird nur ausgeführt, wenn $withTestData === true
            // ------------------------------------------------------------------------
            if ($withTestData) {
                $seedNowUtc = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');

                if (self::tableExists($pdo, 'configuration_items')) {
                    $ciCount = (int) $pdo->query("SELECT COUNT(*) FROM `configuration_items`")->fetchColumn();
                    if ($ciCount === 0) {
                        $userMap = $pdo->query("SELECT `username`, `id` FROM `users`")->fetchAll(PDO::FETCH_KEY_PAIR);
                        $adminId = isset($userMap['admin']) ? (int) $userMap['admin'] : 1;
                        $agentId = isset($userMap['agent']) ? (int) $userMap['agent'] : 1;

                        $stmtCi = $pdo->prepare("
                            INSERT INTO `configuration_items` (`ci_number`, `name`, `type`, `status`, `owner_id`, `location`, `ip_address`, `attributes`, `created_at`)
                            VALUES (:ci_number, :name, :type, :status, :owner_id, :location, :ip_address, :attributes, :created_at)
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
                            ':created_at' => $seedNowUtc,
                        ]);
                        $srvId = (int) $pdo->lastInsertId();
                        $stats['cmdb_cis']++;

                        $stmtCi->execute([
                            ':ci_number'  => 'CI-DB-001',
                            ':name'       => 'PostgreSQL Primary Cluster',
                            ':type'       => 'database',
                            ':status'     => 'operational',
                            ':owner_id'   => $adminId,
                            ':location'   => 'RZ-Frankfurt-1 / Rack 14',
                            ':ip_address' => '10.100.2.10',
                            ':attributes' => json_encode(['engine' => 'PostgreSQL 16', 'storage_tb' => 4]),
                            ':created_at' => $seedNowUtc,
                        ]);
                        $dbId = (int) $pdo->lastInsertId();
                        $stats['cmdb_cis']++;

                        $stmtCi->execute([
                            ':ci_number'  => 'CI-NET-001',
                            ':name'       => 'Core Spine Switch A',
                            ':type'       => 'network',
                            ':status'     => 'operational',
                            ':owner_id'   => $adminId,
                            ':location'   => 'RZ-Frankfurt-1 / Core Rack',
                            ':ip_address' => '10.100.0.1',
                            ':attributes' => json_encode(['model' => 'Cisco Nexus 9300', 'ports' => 48]),
                            ':created_at' => $seedNowUtc,
                        ]);
                        $netId = (int) $pdo->lastInsertId();
                        $stats['cmdb_cis']++;

                        $stmtCi->execute([
                            ':ci_number'  => 'CI-GW-001',
                            ':name'       => 'Corporate VPN Gateway',
                            ':type'       => 'network',
                            ':status'     => 'operational',
                            ':owner_id'   => $adminId,
                            ':location'   => 'DMZ Frankfurt',
                            ':ip_address' => '203.0.113.10',
                            ':attributes' => json_encode(['firmware' => 'v9.4.2', 'max_tunnels' => 500]),
                            ':created_at' => $seedNowUtc,
                        ]);
                        $stats['cmdb_cis']++;

                        if (self::tableExists($pdo, 'ci_relationships')) {
                            $stmtRel = $pdo->prepare("
                                INSERT INTO `ci_relationships` (`parent_ci_id`, `child_ci_id`, `relation_type`, `created_at`)
                                VALUES (:parent, :child, :rel, :created_at)
                            ");
                            $stmtRel->execute([':parent' => $srvId, ':child' => $dbId, ':rel' => 'depends_on', ':created_at' => $seedNowUtc]);
                            $stmtRel->execute([':parent' => $srvId, ':child' => $netId, ':rel' => 'connects_to', ':created_at' => $seedNowUtc]);
                        }

                        $log("[OK] 4 CMDB-Assets & Topologie-Beziehungen angelegt.");
                    }
                }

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
                            ':title'      => 'VPN-Client Verbindungsabbruch bei MTU-Größe > 1400',
                            ':cause'      => 'Paketfragmentierung an upstream Dual-Stack DSL-Routern mit DS-Lite.',
                            ':workaround' => 'MTU auf dem Client-Interface per PowerShell / Terminal fest auf 1380 Bytes konfigurieren.',
                            ':status'     => 'workaround_available',
                            ':author'     => $agentId,
                            ':created_at' => $seedNowUtc,
                        ]);
                        $log("[OK] KEDB Known-Error-Eintrag angelegt.");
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
                            ':title'      => 'VPN-Verbindung bricht ab oder schlägt fehl',
                            ':slug'       => 'vpn-verbindung-bricht-ab',
                            ':cat'        => 'Netzwerk & Remote Access',
                            ':content'    => 'Bei der Einwahl ins Firmennetzwerk über den VPN Client bricht die Authentifizierung mit einem Timeout ab oder die Verbindung wird nach wenigen Minuten getrennt.',
                            ':sol'        => "1. Prüfe, ob deine Internetverbindung stabil ist.\n2. Öffne die VPN-Client Einstellungen und stelle die MTU auf 1380 ein.\n3. Führe einen Re-Connect durch und bestätige die MFA-Aufforderung innerhalb von 30 Sekunden.",
                            ':public'     => 1,
                            ':author'     => $agentId,
                            ':views'      => 45,
                            ':helpful'    => 41,
                            ':created_at' => $seedNowUtc,
                        ]);
                        $stmtKb->execute([
                            ':title'      => 'Passwort-Reset und Self-Service-Entsperrung',
                            ':slug'       => 'passwort-reset-self-service',
                            ':cat'        => 'Benutzerkonto & Zugriff',
                            ':content'    => 'Dein Domain-Benutzerkonto ist nach mehrfacher Falscheingabe gesperrt oder das Kennwort ist abgelaufen.',
                            ':sol'        => "1. Rufe das Identitätsportal https://idm.serviceanker.local auf.\n2. Wähle 'Passwort vergessen / entsperren'.\n3. Gib den per SMS oder Authenticator-App übermittelten Einmalcode ein und vergib ein neues Kennwort nach Richtlinie.",
                            ':public'     => 1,
                            ':author'     => $adminId,
                            ':views'      => 88,
                            ':helpful'    => 82,
                            ':created_at' => $seedNowUtc,
                        ]);
                        $log("[OK] Wissensdatenbank-Artikel (KB) angelegt.");
                    }
                }
            } else {
                $log("[-] Zusätzliche Testdaten übersprungen (Core-Modus: Keine Test-Tickets, keine Test-CIs, keine KEDB-/KB-Testdaten).");
            }

            // ------------------------------------------------------------------------
            // 9. Identity & Rights Management (IRM / IGA) Seed-Daten (F-014)
            // TESTDATEN: Wird nur ausgeführt, wenn $withTestData === true
            // ------------------------------------------------------------------------
            if ($withTestData) {
                if (self::tableExists($pdo, 'org_positions')) {
                    require_once __DIR__ . '/IrmSeeder.php';
                    \Database\Seeds\IrmSeeder::run($pdo, $log);
                    $log("[OK] IRM Test- und Sollkonzeptdaten synchronisiert.");
                }
            } else {
                $log("[-] IRM-Testseeding übersprungen (Core-Modus aktiv).");
            }

            if (!$inExternalTx) {
                $pdo->commit();
            }

            $log("-------------------------------------------------------------");
            if ($withTestData) {
                $log("[ERFOLG] Vollständiges Seeding (inkl. Testdaten) abgeschlossen!");
                if ($isDemoMode || ($testUserPassword !== null && $testUserPassword !== '')) {
                    $log("Demo-/Custom-Passwortmodus aktiv: Test-Accounts wurden ohne Standardpasswort initialisiert.");
                } else {
                    $log("Standard-Passwort für Test-Accounts: Password123!");
                }
            } else {
                $log("[ERFOLG] Basis-Seeding (Core) erfolgreich abgeschlossen!");
                $log("Administrator-Konto: admin ({$adminUser['email']})");
                $log("Keine Testdaten/Beispieldaten wurden angelegt (Produktionsbereiter Zustand).");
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
