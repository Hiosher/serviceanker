# [F-073] Öffentlicher Demo-Modus, rechtliche Footer-Links & Projektportal (`serviceanker.org`)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Continual Improvement, Information Security Management, Release & Deployment Management
* **Verwandte Features:** F-004, F-007, F-021, F-061, F-062, F-070

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Nach der Veröffentlichung von ServiceAnker als Freie Software unter der **GNU AGPL-3.0-or-later** soll die Projektdomain `serviceanker.org` als zentrale Projekt-Website mit durchsuchbarer Online-Dokumentation dienen, während unter `demo.serviceanker.org` eine öffentlich zugängliche, realistische Live-Demo betrieben wird.

Ohne dedizierten Demo-Modus birgt eine öffentliche Instanz zwei Risiken:
1. **Hohe Einstiegshürde:** Interessierte müssen Zugangsdaten manuell nachschlagen und sich für jeden Rollenwechsel (z. B. Melder → Bearbeiter → Genehmiger → Revisor) neu anmelden.
2. **Sabotage- & Missbrauchsrisiko:** Anonyme Besucher mit Admin-Rechten könnten Demo-Passwörter ändern, MFA aktivieren, andere Besucher aussperren, den Wartungsmodus setzen, Live-DB-Migrationen starten oder den Server über SMTP/Webhooks/LDAP/OIDC/i-doit/LLM als Spam- oder SSRF-Relay missbrauchen.

Zusätzlich benötigen öffentlich betriebene Instanzen im DACH-Raum (einschließlich `demo.serviceanker.org`) konfigurierbare Links zu **Impressum** und **Datenschutzerklärung** direkt neben dem AGPL-3.0-Quellcode-Hinweis (`APP_SOURCE_URL`).

### User Stories
* **Als Interessent/Evaluator** möchte ich auf der Login-Seite per 1-Klick eine ITIL-Rolle wählen und im Demo-Banner jederzeit zwischen den Rollen wechseln können, damit ich End-to-End-Prozesse (z. B. Ticket melden, bearbeiten, genehmigen, prüfen) in Sekunden erleben kann.
* **Als Betreiber einer öffentlichen Demo (inkl. Shared Webhosting ohne Hintergrundworker)** möchte ich den Demo-Modus per `APP_DEMO_MODE=true` aktivieren, schädliche System-/Konto-/Outbound-Aktionen zuverlässig unterbinden und die Instanz täglich automatisiert zurücksetzen können.
* **Als Administrator einer DACH-Instanz** möchte ich über `.env` (`APP_IMPRINT_URL`, `APP_PRIVACY_URL`, `APP_HOMEPAGE_URL`) rechtliche Pflichtlinks im App- und Login-Footer einblenden können.
* **Als Community-Mitglied** möchte ich unter `serviceanker.org` eine zweisprachige (DE/EN) Projekt-Startseite sowie die vollständigen Handbücher mit lokaler Volltextsuche ohne externe CDNs/Tracker finden.

---

## 2. Rollen & Berechtigungen (RBAC)

Für den Demo-Modus werden keine neuen RBAC-Permissions eingeführt. Die bestehenden 6 ITIL-Standardrollen (`admin`, `teamlead`, `agent`, `approver`, `requester`, `revisor`) bleiben unverändert.

| Rolle | Berechtigung / Sichtbarkeit im Demo-Modus (`APP_DEMO_MODE=true`) | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Per 1-Klick erreichbar; Fachfunktionen testbar; geschützte Seed-Konten, Wartungsmodus, DB-Migration und Outbound-Verbindungen sind gesperrt | – |
| **Teamlead** | Per 1-Klick erreichbar; volle Fachfunktionen (Queues, Eskalationen, SLA) | – |
| **Agent** | Per 1-Klick erreichbar; volle Bearbeiterfunktionen (Tickets, CMDB, Changes, KB) | – |
| **Approver** | Per 1-Klick erreichbar; Freigaben (CAB, Beschaffungs-Gates, Workflows) | – |
| **Requester** | Per 1-Klick erreichbar; Self-Service-Portal, Katalog, Aufträge | – |
| **Revisor** | Per 1-Klick erreichbar; schreibgeschützter Prüfmodus (Ausnahme: Rollenwechsel über `/demo/switch-role` nur bei aktivem Demo-Modus) | – |

---

## 3. Datenbank-Design & Migrationen

Es sind **keine** neuen Datenbanktabellen oder Schema-Migrationen erforderlich. Der Demo-Modus wird strikt über Umgebungsvariablen (`.env`) gesteuert und nutzt beim Reset den bestehenden Multi-DBMS-Migrations- und Seeding-Mechanismus (`database/migrations/` + `DatabaseSeeder` im Modus `--with-test-data`).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, keine losen Arrays, reine Models ohne SQL):

* **Core-Konfigurationshelper (`App\Core\DemoMode`):**
  * Zentrale, zustandslose Prüfung von `APP_DEMO_MODE`, geschützten Seed-Konten (`admin`, `admin2`, `teamlead`, `agent`, `approver`, `requester`, `revisor`), Outbound-Sperren, Reset-Token-Validierung (`>= 32` Zeichen, `hash_equals()`) sowie Footer-/Portal-URLs (`APP_HOMEPAGE_URL`, `APP_IMPRINT_URL`, `APP_PRIVACY_URL`).
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\DemoLoginRequestDto` (Ziel-Rollen-Slug, optionaler Actor-User-ID bei Rollenwechsel, IP-Adresse, User-Agent).
  * `App\DTOs\DemoResetResultDto` (Treibername, Anzahl bereinigter Tabellen/Dateien, ausgeführte Migrationen, Dauer in Millisekunden, Zeitstempel UTC).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

* **Neue Services (`App\Services\*`):**
  * `App\Services\DemoModeService`:
    * `authenticateDemoRole(DemoLoginRequestDto $dto)`: Fail-Closed-Prüfung (`DemoMode::isEnabled()`), Auswahl des zugehörigen Demo-Seed-Benutzers, Laden der Berechtigungen und Revisionsprotokollierung (`demo.login` / `demo.role_switch`) in `audit_logs`.
    * `resetDemoInstance(string $triggerSource, string $ipAddress, string $userAgent)`: Fail-Closed-Prüfung (`DemoMode::isEnabled()`), exklusiver `flock`-Lock (`storage/locks/demo_reset.lock`), temporäres Wartungs-Flag während des DDL-Fensters, Bereinigung aller Demo-Tabellen und Views (MySQL/MariaDB via `Database::executeMigrationSql()` mit lexikalischem Statement-Splitting, temporärem `COM_QUERY`-Textprotokoll trotz `ATTR_EMULATE_PREPARES=false` und Resultset-Draining, PostgreSQL, MS SQL Server, SQLite unter Erhalt von Migrations-Stammdaten), Bereinigung temporärer Demo-Uploads/Anhänge unter `storage/` (inkl. `procurement_attachments/` und `appearance.json`) sowie Rücksetzen von `storage/appearance/custom-scheme.css`, erneute Ausführung aller Migrationen sowie Seeding mit `--with-test-data`, vollständiger RBAC-/Systemrollen-/4AP-Synchronisation und ephemeren Zufallspasswörtern auf allen 7 geschützten Demo-Konten (ohne Kennwortwechsel-Zwang).
* **Demo-Schutzsperren in bestehenden Kern- & Fachservices (nur aktiv bei `APP_DEMO_MODE=true`):**
  * `App\Core\UrlSafetyValidator`: `assertSafeOutgoingUrl()`, `assertSafeHost()`, `applyCurlOptions()` blockieren ausgehende Verbindungen im Demo-Modus.
  * `App\Services\SmtpQueueService`, `App\Services\WebhookQueueService`, `App\Services\ImapIngestService`, `App\Services\LdapClientService`, `App\Services\MsGraphClientService`, `App\Services\OidcAuthService`, `App\Services\ExternalCmdbSyncService`: Blockieren Outbound-Versand/Verbindungen im Demo-Modus.
  * `App\Services\UserService`, `App\Services\TotpService`, `App\Services\PasswordResetService`, `App\Controllers\Admin\UserController`: Schützen alle Seed-Demo-Konten gegen Bearbeitung, Passwortänderung, MFA-Aktivierung/-Deaktivierung, Rollenänderung, Umbenennung und Deaktivierung (inkl. Schreibschutz in `views/admin/users.php`).
  * `App\Services\RoleService`, `App\Core\Session`, `Database\Seeds\DatabaseSeeder`: Sperren die Bearbeitung und Berechtigungsänderung aller Standard-/Systemrollen im Demo-Modus (inkl. Leseansicht in `views/admin/roles.php` und `views/admin/role_permissions.php`) und verhindern die Vergabe sowie Laufzeit-Auswertung von `audit.view_ip` für alle Rollen (inkl. Bereinigung bei Reset & Seeding zum Datenschutz fremder Besucher-IPs).
  * `App\Middleware\DemoModeRestrictionMiddleware`: Globale Schutz-Middleware bei `APP_DEMO_MODE=true`, die sämtliche schreibenden oder extern verbindenden Anfragen auf Schnittstellen, Webhooks, Verzeichnisdienste (LDAP/SSO/SCIM), E-Mail-Postfächer, externe CMDB-Connectoren, Discovery-/Monitoring-Ingest, KI-/LLM-Backends, Markenidentität/White-Labeling (`POST /admin/settings/branding`, Defacing-Schutz), SSL/HTTPS, Wartungsmodus, DSGVO-Bereinigung und Live-DB-Migration serverseitig mit HTTP 403 sperrt, während die zugehörigen GET-Seiten mit Demo-Schreibschutz-Hinweis als Leseansicht (Showcase) zugänglich bleiben.
  * `App\Services\BrandingService` & `App\Controllers\Admin\SystemSettingsController`: Sperren Änderungen an Markenidentität & White-Labeling (Portalname, Login-Untertitel, Logos, Favicon, Logo-Darstellung) im Demo-Modus zusätzlich im Service-/Controller-Layer sowie im UI-Formular (`views/admin/settings/platform.php`, `public/assets/js/modules/admin_settings.js`), um Defacing zu verhindern (das Corporate-Design-Studio bleibt testbar).
  * `App\Services\MaintenanceModeService`, `App\Services\DatabaseMigrationService`, `App\Services\DatabaseGrantGeneratorService` & `App\Controllers\Api\DatabaseMigrationApiController`: Sperren Wartungsmodus, Live-Datenbank-Migration sowie Live-DDL-Härtungsproben im Demo-Modus und ersetzen reale DB-Hosts, -Namen und -Benutzer durch neutrale Demo-Platzhalter (`demo-db.internal`, `serviceanker_demo`, `serviceanker_demo_user`).

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** (Trennung Web vs. API, einheitliches JSON-Envelope, konsequentes Escaping via `e()`, `safe_href()`):

* **Web-Controller (`App\Controllers\AuthController`) & Views:**
  * `POST /demo/login` – 1-Klick-Demo-Anmeldung für eine der 6 Demo-Rollen (CSRF-geschützt, Fail-Closed 403/404 wenn `APP_DEMO_MODE=false`).
  * `POST /demo/switch-role` – Direkter Rollenwechsel aus dem Demo-Banner (CSRF-geschützt, authentifiziert; auch aus der Rolle `revisor` erlaubt, wenn `APP_DEMO_MODE=true`).
  * `views/auth/login.php`: Interaktive 1-Klick-Rollenkarten bei `APP_DEMO_MODE=true`; bisheriger Hinweisblock `.auth-demo-hint` erscheint im Nicht-Demo-Betrieb nur noch bei `APP_ENV=local|dev|development`.
  * `views/layouts/app.php`: Kompakter Demo-Banner unterhalb der Topbar (Rollenwechsel-Formular mit `data-submit-on-change="true"`, Reset-Hinweis, Links zu Projekt-Website & GitHub) sowie optionale Footer-Links (`APP_IMPRINT_URL`, `APP_PRIVACY_URL`).
  * `views/layouts/guest.php`: Optionale Footer-Links (`APP_IMPRINT_URL`, `APP_PRIVACY_URL`) neben dem AGPL-3.0- und Quellcode-Link.
* **API-Controller (`App\Controllers\Api\DemoApiController`):**
  * `POST /api/demo/reset` – Optionaler, per Bearer-/`X-Demo-Reset-Token` (`DEMO_RESET_TOKEN`, mind. 32 Zeichen, `hash_equals()`) geschützter Reset-Endpunkt für automatisierte Resets auf Shared Webhosting (Fail-Closed: 404/403 ohne DB-Verbindung, 409 bei aktivem Lock, `ignore_user_abort(true)`, DDL-Ausführung via `Database::getMigrationConnection()`, Self-Healing-Ausnahme in `MaintenanceModeMiddleware` & `RevisorReadOnlyMiddleware`).
* **CLI-Skript (`cli/reset_demo.php`):**
  * `php cli/reset_demo.php` – Führt `DemoModeService::resetDemoInstance()` via CLI (Cronjob / SSH) aus; geschützt über `CliGuard::assertCli()` und striktes `APP_DEMO_MODE=true`.
* **Projekt-Website & Automatisierung:**
  * `mkdocs.yml`, `website/` (zweisprachige DE/EN-Landingpage, Impressum-/Datenschutz-Vorlagen, ServiceAnker-CSS-Design-Tokens ohne externe CDNs) sowie `.github/workflows/pages.yml` (GitHub Pages auf `serviceanker.org`) und `.github/workflows/demo-reset.yml` (täglicher Demo-Reset ca. 03:00 Uhr MEZ/MESZ über `timezone: 'Europe/Berlin'`, `cron: '17 3 * * *'`).

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** `APP_DEMO_MODE` ist standardmäßig `false`. Ist er deaktiviert, lehnen `/demo/login`, `/demo/switch-role`, `/api/demo/reset` und `cli/reset_demo.php` jede Ausführung strikt ab. Kein Einfluss auf reguläre Produktion.
- [x] **Vertrauliche Service-Center & 4AP:** Alle regulären RBAC- und Service-Center-Isolationen bleiben auch im Demo-Modus vollständig aktiv.
- [x] **SSRF, Secrets & Anti-Credential-Rebinding:** Im Demo-Modus blockiert `UrlSafetyValidator` sämtliche ausgehenden Verbindungen (kein Missbrauch als SSRF-/Spam-Proxy). `DEMO_RESET_TOKEN` erfordert mind. 32 Zeichen und konstanten Zeitvergleich (`hash_equals()`).
- [x] **Uploads, Downloads & XSS:** Alle dynamischen Links (`APP_HOMEPAGE_URL`, `APP_IMPRINT_URL`, `APP_PRIVACY_URL`, `APP_SOURCE_URL`) nutzen `safe_href()`; alle Ausgaben nutzen `e()`; strikte CSP ohne `'unsafe-inline'` bleibt unangetastet.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen.
- [x] Keine Superglobals außerhalb der Controller-Schicht.
- [x] Demo-Login und Rollenwechsel erzeugen einen `audit_logs`-Eintrag.
- [x] Unit-/Security-Tests unter `tests/Unit/DemoModeTest.php` prüfen Fail-Closed-Verhalten bei `APP_DEMO_MODE=false`, alle Schutzsperren (Outbound, Seed-Konten, MFA, Wartungsmodus, DB-Migration), Rollenwechsel inkl. Revisor-/Wartungs-Ausnahmen, Token-Validierung, kompletten Demo-Reset (Storage/`procurement_attachments`/`custom-scheme.css`, `flock`, temporäres Wartungs-Flag, vollständige RBAC-/4AP-Wiederherstellung, ephemere Passwörter, SQLite-Stammdatenerhalt) sowie `DemoApiController` (404/403/409/200).
- [x] `php bin/verify_docs.php` (alle 13 Prüfungen) und `php bin/test.php` (0 Fehler) bestanden.
