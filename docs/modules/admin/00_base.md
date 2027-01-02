# Modul-Handbuch (Administration): 00. Anwendungs-Basis & Kernfunktionen

> **Version:** 1.8.0  
> **Zielgruppe:** Systemadministratoren (`admin`), Sicherheitsbeauftragte, Revisoren (`revisor`)  
> **Gültigkeitsbereich:** Administration der Anwendungs-Basis & Kernfunktionen (Systemkern, immer aktiv)  
> **Verwandte Dokumente:** [Benutzer-Handbuch: Anwendungs-Basis](../user/00_base.md) · [Administrator-Handbuch](../../ADMIN_MANUAL.md) · [Technische Gesamtdokumentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Die **Anwendungs-Basis** umfasst die zentrale Systemverwaltung, das Rollen- und Berechtigungssystem (RBAC inkl. dynamischem Vier-Augen-Prinzip), die Modul-Steuerung (`SystemModule`), Benutzer- und Service-Center-Verwaltung, Authentifizierungs-Backends (Lokale DB, LDAP/LDAPS, OIDC-SSO, TOTP-MFA), SSL/TLS-Management, den Wartungsmodus, die externe Datenbank-Live-Migration, DSGVO-Bereinigung, Outbound/Inbound Webhooks sowie das Konfigurierbare Import-/Export-Modul.

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-/Kern-Controller | Kern-Services |
| :--- | :--- | :--- | :--- |
| **Plattform & Oberfläche** (Module, Farben & Branding, Sprache, Startseite, Handbuch-Sichtbarkeit) | `/admin/settings/platform` | `SystemSettingsController` | `ModuleManagementService`, `BrandingService`, `ColorSchemeService`, `LocaleService`, `DocumentationVisibilityService` |
| **Systembetrieb & Technik** (Diagnose, Update-Prüfung, Wartungsmodus, SSL/TLS, Datenbank, System-Logs) | `/admin/settings/system` (`?tab=system\|maintenance\|ssl\|database\|logs`) | `SystemSettingsController`, `SystemLogController`, `SystemLogApiController`, `SystemUpdateApiController`, `DatabaseMigrationApiController`, `MaintenanceModeApiController` | `SystemHealthService`, `SystemUpdateCheckService`, `SystemLogService`, `MaintenanceModeService`, `SslCertificateService`, `DatabaseMigrationService`, `DatabaseGrantGeneratorService`, `BareMetalSetupService` |
| **Zugriffs- & Organisations-Übersicht** (Wirkungskette, Konflikt-Diagnose, Benutzer-Inspektor, Impact-Analyse) | `/admin/access-overview` | `AccessGovernanceController` | `AccessGovernanceService`, `ServiceCenterScopeService` |
| **Benutzerverwaltung** | `/admin/users` | `UserController` | `UserService`, `TotpService`, `PasswordResetService`, `UserDeputyService`, `NotificationPreferenceService` |
| **Rollen, RBAC & Vier-Augen-Prinzip (4AP)** | `/admin/roles`, `/admin/roles/dual-control` | `RoleController` | `RoleService`, `NavigationService` |
| **Benutzerdefinierte Gruppen** | `/admin/groups` | `CustomGroupController` | `CustomGroupService`, `AccessGovernanceService` |
| **Service-Center (Mandanten / ESM)** | `/admin/service-centers` | `ServiceCenterController` | `ServiceCenterService`, `ServiceCenterScopeService` |
| **Zentrales Kategorien-Management** | `/admin/categories` | `CategoryController`, `CategoryApiController` | `CategoryService` |
| **LDAP / Active Directory Integration** | `/admin/ldap` | `LdapController`, `LdapApiController` | `LdapService` |
| **OIDC Single Sign-On & MFA-Policy** | `/admin/oidc` | `OidcSecurityController` | `OidcAuthService`, `TotpService` |
| **Webhooks & Event-Automation** | `/admin/webhooks` | `WebhookController`, `MonitoringAlertApiController` | `WebhookQueueService`, `MonitoringIngestService` |
| **DSGVO-Aufbewahrung & Pseudonymisierung** | `/admin/gdpr` | `GdprController` | `GdprService` |
| **Datenverwaltung (Import, Export, Datenpakete & Zielobjekt-Berechtigungen)** | `/data`, `/data/packages`, `/data/permissions`, `/api/data/*` | `DataManagementController`, `DataManagementApiController` | `ImportService`, `ExportService`, `DataPackageService`, `DataAccessPolicyService`, `DataSampleGeneratorService` |
| **Audit-Log & Dokumentations-Center** | `/audit`, `/documentation/admin` | `AuditLogController`, `DocumentationController` | `MarkdownHelper` |

### Wichtige `.env`-Parameter der Anwendungs-Basis
* `APP_ENV`, `APP_DEBUG`, `APP_URL`, `APP_TIMEZONE` – Laufzeitumgebung und Basis-URL.
* `DB_DRIVER` (`mysql`, `pgsql`, `sqlsrv`), `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` – Primäre Datenbankverbindung.
* `DB_MIGRATE_USERNAME` / `DB_REVISOR_USERNAME` – Optionale 3-User-Privilegientrennung.
* `APP_KEY` / `ENCRYPTION_KEY` – AES-256-GCM Schlüssel zur Verschlüsselung von Passwörtern, Tokens und Secrets in der Datenbank.

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 Plattform & Oberfläche (`/admin/settings/platform`) sowie Systembetrieb & Technik (`/admin/settings/system`)
Die globalen Systemeinstellungen sind in zwei fokussierte Arbeitsbereiche unter **System & Betrieb** gegliedert (die historische URL `/admin/settings?tab=...` leitet rückwärtskompatibel weiter):

**Plattform & Oberfläche (`/admin/settings/platform`):**
1. **Tab „Module & Funktionen“:** Aktivieren/Deaktivieren aller 15 Fachmodule (`App\Enums\SystemModule`) über das **technische Vier-Augen-Prinzip** (Antrag mit mind. 10 Zeichen Begründung + Freigabe durch zweiten Administrator ohne Selbstfreigabe; `.env`-Vorrang wie `MODULE_IRM_ENABLED=true` sperrt den Schalter).
2. **Tab „Erscheinungsbild & Farben“:** Zweigeteilt in **Markenidentität & White-Labeling** (schema-unabhängiger App-Titel, Login-Untertitel, Logo Hell/Dunkel, Favicon inkl. eingeklappter Sidebar und Wortmarken-Option bei dauerhaft aktivem *„Powered by ServiceAnker“*-Footer-Hinweis; im öffentlichen Demo-Modus zum Schutz vor Defacing deaktiviert) sowie **Globales Farbschema & Corporate-Design-Studio** mit 6 kuratierten WCAG-2.1-AA-Enterprise-Paletten oder getrennt konfigurierbarem Hell-/Dunkel-Design (7 Kernfarben + 20 optionale Feintuning-Tokens inkl. Topbar, 3 Dunkel-Grundstimmungen, interaktiver Mini-UI- & Seiten-Live-Vorschau, 5-Punkte-WCAG-Prüfung und JSON-Export/-Import).
3. **Tab „Sprache & Region“:** Zentrale Konfiguration von Instanz-Standardsprache, für Benutzer freigegebenen Sprachpaketen (inkl. Abdeckungsanzeige) und automatischer Browser-Spracherkennung (`Accept-Language`) über `POST /admin/settings/localization` (`LocaleService`).
4. **Tab „Startseite & Widgets“:** Ein- und Ausschalten der Dashboard-Widgets (inkl. `navigation_tiles` für Schnellzugriffs-Kacheln).
5. **Tab „Handbuch-Sichtbarkeit“:** Granulare Ein-/Ausblendung der 25 anwenderseitigen Dokumente (inkl. Änderungshistorie `CHANGELOG.md` mit automatischer Steuerung des Versions-Links im App-Footer) mit direktem Link zum Vollbild-Dokumentations-Center (`/documentation/admin`).

**Systembetrieb & Technik (`/admin/settings/system`):**
1. **Tab „Systemzustand & Komponenten“:** Echtzeit-Überwachung der installierten ServiceAnker-Version (zentral aus `VERSION`), integrierte **Versions- & Update-Prüfung** (automatische Erkennung von Docker-Container vs. Bare-Metal, sofortige Offline-Prüfung auf Container-Drift gegen gepinnte `@sha256`-Images in `Dockerfile`/`docker-compose.yml` inkl. kopierbarer `docker compose`-Befehle sowie explizite 1-Klick-Online-Prüfung gegen GitHub Releases, `php.net` und Docker Hub mit Multi-Arch-Digest-Abgleich und `OUTBOUND_HTTP_PROXY`-Unterstützung ohne automatisches Phone-Home), des PHP-Supportstatus, der Dateisystem-Schreibrechte aller 12 Laufzeitverzeichnisse unter `storage/` sowie des Read-Only-Code- und Konfigurationsschutzes (`.`, `public/`, `app/`, `views/`, `cli/`, `bin/`, `database/`, `lang/`, `.env` inkl. Härtungsbefehlen), des Datenbank-Migrationsstands, der OPcache-Hit-Rate und der Worker-Heartbeats.
2. **Tab „Wartungsmodus & Drain“:** Führt einen Pre-Flight-Blocker-Check durch (offene Transaktionen, aktive Ticket-Locks, laufende Worker), erlaubt die optionale Angabe und laufende Aktualisierung eines voraussichtlichen Wartungsendes (manuell oder per Schnellauswahl) und schaltet das System für Nicht-Admins auf `HTTP 503`.
3. **Tab „SSL/TLS & HTTPS“:** Zertifikats-Inspektor, Upload eigener Zertifikatsketten und HSTS-Steuerung (`SslCertificateService`).
4. **Tab „Datenbank & Migration“:** Geführter Live-Migrationsassistent zum unterbrechungsfreien Chunked-ETL-Transfer zwischen MySQL/MariaDB, PostgreSQL 14+ und MS SQL Server 2017+ sowie umgebungsbewusster SQL-Grant- & `.env`-Generator (`docker_local`, `docker_external`, `linux_bare_metal`, `windows_iis`) mit Schritt-für-Schritt-Befehlen und Live-Rechte-Check.

*(Ist das IRM-Modul deaktiviert, steht die Pflege organisatorischer Stellen als eigenständiger Menüpunkt unter **Benutzer & Zugriff → Organisatorische Stellen** unter `/admin/settings/positions` bereit.)*

### 2.2 Rollen, Berechtigungen & Dynamisches Vier-Augen-Prinzip (`/admin/roles`)
* Unter `/admin/roles` werden Systemrollen und benutzerdefinierte Rollen verwaltet. Eigene Rollen lassen sich über **Bearbeiten** nachträglich in Name, Beschreibung und Basistyp anpassen (mit Live-Hinweis auf betroffene Benutzer und bestehende Service-Center-Zuweisungen; Basistyp-Wechsel in oder aus den privilegierten Typen *Administrator* und *Revisor* sind bei zugewiesenen Benutzern aus 4-Augen- und Schreibschutzgründen gesperrt).
* Unter `/admin/roles/dual-control` (auch direkt aus der Berechtigungs-Matrix jeder Rolle unter `/admin/roles/{id}/permissions` erreichbar) legst du für jede Berechtigung fest, ob deren Zuweisung an eine Rolle dem **Vier-Augen-Prinzip (4AP)** unterliegt. Neben `audit.view_ip` sind sicherheitskritische Administrations-, Authentifizierungs- und Integrationsrechte (`user.manage`, `role.manage`, `system.settings`, `auth_security.manage`, `ldap.manage`, `scim.manage`, `admin.database.manage`, `mail_account.manage`, `webhook.manage`, `cmdb.external.manage`, `system.modules.manage`) standardmäßig mit 4AP vorbelegt; das Aufheben einer 4AP-Pflicht erfordert selbst eine Zweitprüfung durch einen zweiten Administrator. Rollen, die mindestens eine 4AP-geschützte Berechtigung besitzen, gelten automatisch als **privilegierte Rollen** – dadurch erfordert auch die Zuweisung eines Benutzers zu dieser Rolle die Bestätigung eines zweiten Administrators.

### 2.3 Authentifizierung: LDAP (`/admin/ldap`) & OIDC/MFA (`/admin/oidc`)
* **LDAP/LDAPS:** Konfiguration von Host, Port (389/636), Bind-DN, Base-DN, Suchfilter und Gruppen-zu-Rollen/Service-Center-Mapping (inkl. Center-Funktion *Bearbeiter* / *Teamleitung*) sowie Live-Verbindungstest.
* **OIDC Single Sign-On:** Hinterlegung von Discovery-URL (`.well-known/openid-configuration`), Client-ID, Client-Secret, Scopes und JIT-Provisioning-Regeln.

### 2.4 Zugriffs- & Organisations-Übersicht (`/admin/access-overview`) & Benutzerdefinierte Gruppen (`/admin/groups`)
* **Zugriffs-Übersicht (`AccessGovernanceController`):** Rein lesende Analyse-Oberfläche (auch für Revisoren nutzbar) unter **Benutzer & Zugriff → Zugriffs-Übersicht** mit automatischer Plausibilitäts- und Konflikt-Diagnose (u. a. *Fähigkeit × Mandat* bei Service-Center-Teamleitungen, vakante referenzierte Stellen, leere Gruppen, 4AP-konflikthafte LDAP-Mappings, wirkungslose Stellvertretungen), effektivem 360°-Benutzer-Inspektor sowie objektbezogener Impact-Analyse für Rollen, Gruppen, Service-Center und organisatorische Stellen – unter strikter Isolation vertraulicher Service-Center.
* **Benutzerdefinierte Gruppen (`CustomGroupController`):** Eigenständige Pflege unter **Benutzer & Zugriff → Gruppen** inkl. Aktiv-Schalter, Dual-List-Mitgliederauswahl und modulübergreifender Verwendungsanzeige (Service-Center, Vorlagen, IRM-Konnektor, aktive Ticket-Zuarbeiten) samt Sprunglink in die Impact-Analyse (`/admin/service-centers?tab=groups` leitet automatisch weiter).

---

## 3. RBAC-Berechtigungsmatrix (Kern-Permissions)

| Permission-Slug | Beschreibung | Standard-Rollen | 4AP-Empfehlung |
| :--- | :--- | :--- | :--- |
| `system.settings` | Vollzugriff auf Systemeinstellungen, Module, SSL, Wartung & DB | `admin` | **Ja (Kritisch, 4AP-Vorbelegung)** |
| `user.manage` | Benutzerkonten anlegen, bearbeiten, deaktivieren & Rollen zuweisen | `admin` | **Ja (Kritisch, 4AP-Vorbelegung)** |
| `role.manage` | Rollen, Berechtigungs-Matrizen und 4AP-Konfiguration verwalten | `admin` | **Ja (Kritisch, 4AP-Vorbelegung)** |
| `system.modules.manage` | Module und Funktionsbereiche im Vier-Augen-Prinzip verwalten | `admin` | **Ja (4AP-Vorbelegung)** |
| `auth_security.manage` / `ldap.manage` / `scim.manage` | OIDC/MFA-Richtlinien, LDAP/LDAPS-Anbindung und SCIM-Provisioning steuern | `admin` | **Ja (4AP-Vorbelegung)** |
| `admin.database.manage` | Externe Datenbank anbinden & chunk-basierte Live-Migration steuern | `admin` | **Ja (4AP-Vorbelegung)** |
| `mail_account.manage` / `webhook.manage` | E-Mail-Postfächer, Outbound-Webhooks & Monitoring-Tokens konfigurieren | `admin` | **Ja (4AP-Vorbelegung)** |
| `service_center.manage` | Service-Center (Mandanten) und Agent-Zuordnungen pflegen | `admin` | Optional |
| `category.manage` | Globale und Center-spezifische Kategorien verwalten | `admin`, `teamlead` | Nein |
| `audit.view` / `audit.view_ip` | Revisionssicheres Audit-Log (inkl. IP-Adressen) einsehen & exportieren | `admin`, `revisor` | **Ja (`audit.view_ip` fixiert)** |
| `data.import` / `data.export` | Geführten Daten-Import (Dry-Run) und Daten-Export ausführen | `admin`, `teamlead`, `asset_manager` | Optional |
| `gdpr.execute` | DSGVO-Pseudonymisierungslauf für Altdaten ausführen | `admin` | **Ja** |

---

## 4. CLI-Worker, Cronjobs & Automatisierung

| CLI-Skript | Empfohlenes Intervall | Aufgabe & Funktionsweise |
| :--- | :--- | :--- |
| `bin/worker.php` | Daemon / 1 Min. | Zentraler Orchestrierungs-Worker (`run-all` / `daemon`) für Linux Systemd & Windows Task Scheduler. |
| `cli/migrate.php` | Bei Deployment | Führt ausstehende SQL-Migrationen (`mysql`, `pgsql`, `sqlsrv`) transaktional aus. |
| `cli/seed.php` | Bei Erstinstallation | Spielt Basis-Rollen/Permissions (`--core-only`) oder vollständige Demo-Daten (`--with-test-data`) ein. |
| `cli/setup_baremetal.php` | Bei Erstinstallation | Interaktiver On-Premises Setup-Assistent inkl. Generierung von Apache/Nginx/IIS/Systemd-Konfigurationen. |
| `cli/ldap_sync.php` | Stündlich / Täglich | Synchronisiert Benutzer und Gruppen aus Active Directory / OpenLDAP. |
| `cli/cron_webhook_queue.php` | Jede Minute | Versendet asynchrone Outbound-Webhooks mit HMAC-SHA256-Signatur und Exponential Backoff. |
| `cli/cron_gdpr_cleanup.php` | Täglich (nachts) | Pseudonymisiert personenbezogene Daten abgelaufener Alt-Vorgänge unter Erhalt der Statistik-KPIs. |
| `cli/generate_db_grants.php` | Bei DB-Härtung | Generiert SQL-Rechteskript, `.env`-Snippet und umgebungsspezifische Schritte für die 3-User-Datenbanktrennung (`--env`, `--env-snippet`, `--instructions`). |

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Audit-Trail-Härtung (`audit_logs`):** Alle schreibenden Operationen in der Anwendungs-Basis erzeugen atomar innerhalb derselben PDO-Transaktion einen `audit_logs`-Eintrag. Bei aktiver DB-Privilegientrennung besitzt der Laufzeit-Datenbankbenutzer auf `audit_logs` ausschließlich `INSERT`- und `SELECT`-Rechte (kein `UPDATE`/`DELETE`).
* **Troubleshooting – Administrator ausgesperrt / Konto gesperrt / MFA verloren:**  
  ServiceAnker schützt das letzte aktive Admin-Konto vor Deaktivierung (*Admin-Lockout-Prevention*). Bei fehlgeschlagenen Anmeldeversuchen oder einer vorübergehenden Brute-Force-Sperre kann ein Administrator unter `/admin/users` (oder `/admin/users/{id}/edit`) über **„Fehlversuche zurücksetzen“** (`POST /admin/users/{id}/reset-failed-logins`) den Fehlbedienungszähler auf `0` zurücksetzen und die Sperre sofort aufheben. Bei verlorenem Zweitfaktor kann ein zweiter Administrator unter `/admin/users` das MFA-Secret des betroffenen Kontos zurücksetzen.
* **Troubleshooting – Worker-Status zeigt „Verzögert“ in `/admin/settings`:**  
  Prüfe, ob der Container `serviceanker_worker` bzw. unter Bare-Metal der Systemd-Service (`serviceanker-worker.service`) oder die Windows-Aufgabenplanung (`serviceanker-windows-worker-tasks.ps1`) aktiv läuft.
