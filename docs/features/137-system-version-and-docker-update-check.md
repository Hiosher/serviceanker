# [F-137] Versions- & Update-Prüfung (Docker-Container-Drift & Online-Abgleich)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Infrastructure and Platform Management, Release Management, Monitoring and Event Management, Information Security Management
* **Verwandte Features:** F-096, F-098, F-099, F-128

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Unter `/admin/settings/system` zeigt ServiceAnker bereits die lokal laufende Anwendungsversion (`VERSION`), die aktive PHP-Runtime samt EOL-Lifecycle sowie die Datenbankversion an. In der Praxis – insbesondere bei Docker-Deployments mit gepinnten `@sha256`-Basis-Images – fehlte bisher jedoch eine integrierte Prüfung auf Aktualisierungen in zwei zentralen Dimensionen:
1. **Lokaler Container-Drift (Offline, sofort beim Laden):** Nach einem Code-Update (z. B. `git pull`) enthält `Dockerfile` oder `docker-compose.yml` bereits neuere gepinnte Basis-Images (z. B. `php:8.4.29-apache-bookworm` oder `mysql:8.4.13.1`), während der laufende Container ohne `--build` / `docker compose pull` noch mit einer älteren Runtime (z. B. PHP `8.4.4` oder MySQL `8.4.4`) weiterläuft.
2. **Upstream-Aktualisierungen (Online per Klick):** Administratoren möchten ohne manuelles Nachschlagen auf GitHub, php.net und Docker Hub direkt in der Systemdiagnose prüfen können, ob ein neueres ServiceAnker-Release, ein neueres PHP-Patch-Release, ein neu gebautes Docker-Basis-Image (neuer Multi-Arch-`@sha256`-Digest bei Sicherheits-Rebuilds trotz identischem Tag) oder eine neuere MySQL-/MariaDB-/PostgreSQL-/Mailpit-Version vorliegt.

Gleichzeitig bleibt ServiceAnker strikt **On-Premise- und Privacy-First**: Beim regulären Aufruf von `/admin/settings/system` finden **keinerlei** ungefragte ausgehende Internetverbindungen statt; die Online-Prüfung erfolgt ausschließlich explizit auf Klick durch berechtigte Administratoren, nutzt `UrlSafetyValidator` (inkl. optionalem `OUTBOUND_HTTP_PROXY`) und degradiert in Air-Gapped-Umgebungen sauber.

### User Stories
* **Als Administrator im Docker-Betrieb** möchte ich sofort erkennen, wenn mein laufender App- oder Datenbank-Container hinter den in `Dockerfile` bzw. `docker-compose.yml` gepinnten Image-Versionen zurückliegt, und direkt die passenden `docker compose`-Aktualisierungsbefehle kopieren können.
* **Als Administrator** möchte ich per Klick unter `/admin/settings/system` eine abgesicherte Online-Prüfung auf neuere Versionen von ServiceAnker, PHP (inkl. Docker-Multi-Arch-Digest), der genutzten Datenbank sowie (im Dev-Kontext) Mailpit anstoßen können, ohne die Seite zu blockieren.
* **Als Administrator einer abgeschotteten On-Premise-Instanz** möchte ich sicher sein, dass kein automatischer externer Netzwerkverkehr stattfindet und eine Offline-Prüfung bzw. Nutzung über den konfigurierten `OUTBOUND_HTTP_PROXY` transparent funktioniert.
* **Als Revisor** möchte ich den aktuellen Versions- und (sofern vorhanden) gecachten Prüfstand unter `/admin/settings/system` lesend einsehen können, ohne selbst externe Abfragen oder Cache-Schreibvorgänge auslösen zu können.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen RBAC-Berechtigungen eingeführt; die bestehende Berechtigung `system.settings` steuert den Zugriff konsistent zur übrigen Systemdiagnose.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Anzeige der Versions- & Docker-Drift-Übersicht sowie Auslösen der Online-Prüfung (`POST /api/admin/system/update-check`) | – (`system.settings`) |
| **Teamlead** | Kein Zugriff (außer bei delegierter `system.settings`) | – |
| **Agent** | Kein Zugriff | – |
| **Approver** | Kein Zugriff | – |
| **Requester** | Kein Zugriff | – |
| **Revisor** | Nur Lesezugriff auf lokale Laufzeit-, Pin- und gecachte Prüfstände; `POST /api/admin/system/update-check` wird fail-closed mit HTTP 403 blockiert | – |

---

## 3. Datenbank-Design & Migrationen

Für dieses Feature ist **keine Datenbank-Migration** erforderlich. Das letzte Online-Prüfergebnis (rein öffentliche Upstream-Metadaten wie Versionsnummern, Tags, Multi-Arch-Digests und Release-Zeitstempel ohne personenbezogene Daten oder Secrets) wird atomar und symlink-geschützt als JSON-Cache unter `storage/cache/system_update_check.json` abgelegt. Bei jedem Seitenaufruf werden die lokalen Laufzeit- und Pin-Werte frisch gegen den gecachten Upstream-Stand neu bewertet, sodass der Status nach einem Container-Rebuild sofort ohne erneuten Online-Abruf auf „Aktuell“ wechselt.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, typisierte `readonly`-DTOs, Backed Enums):

* **Backed Enum (`App\Enums\*`):**
  * `App\Enums\SystemUpdateStatus`: `UP_TO_DATE` (`up_to_date`), `REBUILD_REQUIRED` (`rebuild_required`), `UPDATE_AVAILABLE` (`update_available`), `IMAGE_REBUILD_AVAILABLE` (`image_rebuild_available`), `UNCHECKED` (`unchecked`), `UNREACHABLE` (`unreachable`), `MANUAL` (`manual`)
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\SystemUpdateComponentDto`: Vollständiger Versions-, Pin-, Digest-, Upstream-, Status-, Hinweis- und Update-Befehlsstand für eine Einzelkomponente (`serviceanker`, `php`, `database`, `mailpit`).
  * `App\DTOs\SystemUpdateReportDto`: Aggregierter Gesamtreport (Laufzeitmodus `docker` vs. `bare_metal`, Cache- & Zeitstempel-Metadaten, Zähler für lokale Container-Drifts, verfügbare Updates, optionale Dev-Updates, unerreichbare Quellen, Proxy-Hinweis, Komponentenliste).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Neue / erweiterte Services (`App\Services\*`):**
  * `App\Services\SystemUpdateCheckService`:
    * Erkennt Container-Laufzeiten (`/.dockerenv`, `/run/.containerenv`, `CONTAINER_ROLE`, `/proc/1/cgroup`).
    * Parst lokale Docker-Pins aus `Dockerfile` (`ARG PHP_BASE_IMAGE=...` / `FROM ...`) und `docker-compose.yml` (`mysql:...`, `axllent/mailpit:...`) inkl. Tag, SemVer, Branch, Floating-Tag und `@sha256`-Digest.
    * Vergleicht laufende PHP- und MySQL-Versionen im Docker-Modus lokal gegen gepinnte Soll-Stände (inkl. 3-Segment-Normalisierung für 4-stellige MySQL-Hotfixes wie `8.4.13.1` vs. `SELECT VERSION() = 8.4.13` ohne Fehlalarme; auf Bare-Metal kein falscher `Dockerfile`-Drift-Alarm).
    * Führt per explizitem Aufruf (`checkForUpdates()`) SSRF- und TLS-gehärtete HTTPS-Abrufe gegen feste Allowlist-Endpunkte aus:
      * ServiceAnker: `https://api.github.com/repos/Hiosher/serviceanker/releases/latest`
      * PHP: `https://www.php.net/releases/index.php?json&version=<branch>` sowie (bei gepinntem Docker-Image) `https://hub.docker.com/v2/repositories/library/php/tags/<floating-tag>`
      * Datenbank: `https://hub.docker.com/v2/repositories/library/{mysql,mariadb,postgres}/tags?...` (passend zur aktiven Engine; MS SQL Server / SQLite als `MANUAL`)
      * Mailpit (nur wenn in `docker-compose.yml` vorhanden, als optionales Dev-Tool markiert): `https://hub.docker.com/v2/repositories/axllent/mailpit/tags?page_size=15`
    * Schreibt und liest `storage/cache/system_update_check.json` symlink-frei (`!is_link`) und atomar (`tempnam` + `chmod 0640` + `rename`).
  * `App\Services\SystemHealthService`:
    * Integriert `SystemUpdateCheckService::getStatusSnapshot()` in `getSystemHealth()` (`updates`-Schlüssel).
    * Meldet lokal erkannte Docker-Container-Drifts (`REBUILD_REQUIRED`) automatisch in `buildActionItems()` (inkl. kopierbarer Docker-Befehle für Standard- und Produktions-Compose) sowie im Gesamtstatus-Banner.
* **Transaktionen & Audit-Trail:**
  * Reine Diagnose- und Leseoperation ohne Datenbank-Mutation.

---

## 6. Controller, Views & API-Endpunkte

* **Web-Controller & View:**
  * `GET /admin/settings/system` (`SystemSettingsController::system`, `views/admin/settings/system.php`): Neue Karte **„Versionen & Update-Prüfung“** direkt im Tab *Systemzustand & Komponenten* mit Laufzeit-Badge (`Docker-Container` / `Bare-Metal`), Gesamtstatus-Badge, 1-Klick-Button *„Jetzt auf Updates prüfen“* (einziger `.btn-primary` im Tab), voll-standardisierter Datentabelle (`data-table-fullscreen-card="true"` + `views/partials/table_footer.php`), kopierbaren Update-Befehlen und Proxy-/Cache-Fußzeile.
* **API-Controller & Vanilla JS:**
  * `POST /api/admin/system/update-check` (`App\Controllers\Api\SystemUpdateApiController::check`, Middleware `[AuthMiddleware::class, 'can:system.settings']`).
  * `public/assets/js/modules/admin_settings.js`: Deklarative `initSystemUpdateCheck()`-Logik mit CSRF-Header, Spinner-Status, Live-Rendering der Komponenten-Tabelle & Update-Befehle (strikt escaped + externe HTTPS-URL-Allowlist) und Toast-Feedback über `modal.js`.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth, RBAC, Revisor- & Demo-Schutz:** `POST /api/admin/system/update-check` prüft fail-closed `user_id > 0`, `can:system.settings`, blockiert Revisoren (`Session::isReadOnlyRevisor()`) sowie den öffentlichen Demo-Modus (`DemoMode::isEnabled()`) mit HTTP 403, schützt per `RateLimiter` (10 Abrufe / 10 Minuten je Benutzer) und gibt `Session::releaseLock()` vor den ausgehenden HTTP-Aufrufen frei.
- [x] **Kein automatisches Phone-Home:** `GET /admin/settings/system` löst keinerlei ausgehende Netzwerkverbindungen aus.
- [x] **SSRF-, TLS-, Proxy- & Größen-Schutz:** Ausschließlich feste, nicht benutzersteuerbare HTTPS-Allowlist-Endpunkte (`api.github.com`, `www.php.net`, `hub.docker.com`); jeder Request durchläuft `UrlSafetyValidator::assertSafeOutgoingUrl()`, `applyCurlOptions()`, `applyOptionalCorporateProxy()`, `assertSafeHttpHeaders()` und `execCurlBounded()` (max. 256 KiB, Connect-Timeout 4 s, Gesamt-Timeout 6 s).
- [x] **Symlink-, XSS- & Link-Sicherheit:** Cache-Dateizugriffe prüfen `!is_link()` und `realpath()`-Containment innerhalb von `storage/cache/`; externe Release-Links werden gegen eine strikte Host-Allowlist (`https://github.com/Hiosher/serviceanker/`, `https://www.php.net/`, `https://hub.docker.com/`) validiert und in PHP per `safe_href()` sowie im JS über `escapeHtmlText()` + URL-Prüfung gerendert; keine rohen Exception-Meldungen nach außen.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen (`SystemUpdateStatus`, `SystemUpdateComponentDto`, `SystemUpdateReportDto`, `SystemUpdateCheckService`, `SystemUpdateApiController`).
- [x] Keine Superglobals außerhalb der Controller-Schicht; kein automatischer externer HTTP-Traffic beim Seitenaufruf.
- [x] 100 % DE↔EN-i18n-Parität (`lang/{de,en}/admin_settings.php`, `lang/{de,en}/js.php`) und Einhaltung aller GUI- & Security-Richtlinien.
- [x] Dedizierte Unit-Test-Suite `tests/Unit/SystemUpdateCheckTest.php` sowie `php bin/verify_docs.php` (`Alle 16 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) erfolgreich.
