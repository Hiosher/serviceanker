# [F-129] Durchgängiger Tabellen-Standard (2-Stufen-Abdeckung, schlanke Tabellen-Fußleiste, Vollbild-Integration & CI-Guard)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Continual Improvement, Service Desk, Incident Management, Problem Management, Change Enablement, Service Configuration Management (SACM / CMDB), Identity & Access Governance (IRM), Information Security Management, Supplier Management
* **Verwandte Features:** F-074, F-076, F-101, F-102, F-111, F-121

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Mit `F-101` (einheitliche Paginierung), `F-102` (Desktop-Viewport-Rahmen & `Auto`-Standard) und `F-121` (app-interner Tabellen-Vollbildmodus) erhielten 31 zentrale Listenansichten in ServiceAnker ein einheitliches Bedien- und Erscheinungsbild. Über alle 91 Views mit `<table>`-Elementen hinweg existierten jedoch weiterhin 60 Views sowie mehrere Sekundärtabellen in bereits teil-paginierten Ansichten ohne einheitlichen unteren Tabellenabschluss und ohne Vollbildmodus – darunter sowohl potenziell wachsende Fach- und Administrationslisten (z. B. `/orders`, `/cmdb/health`, `/contracts/health`, `/irm/team-access`, `/irm/certification/{id}`, `/vulnerabilities/campaigns/{id}`, `/admin/categories`, `/admin/macros`, `/admin/canned-responses`, `/admin/templates`, Webhook-/SCIM-Logs) als auch feste Konfigurations- und Detail-Untertabellen.

Dieses Feature schließt die Lücke über ein **abgestuftes 2-Stufen-Modell** für einen durchgängigen Tabellen-Look in ganz ServiceAnker und verankert diesen Standard dauerhaft per GUI-Richtlinie und automatisierter CI-Prüfung:
1. **Stufe 1 – Volle Paginierung + Vollbild (`PaginationDto` + `views/partials/pagination.php`):** Alle wachsenden Operativ-, Reporting-, Health-, Log- sowie durchsuchbaren Admin-Listen erhalten vollständige Paginierung (`25 / 50 / 100`), Vollbildmodus (`F-121`) und bei Einzeltabellen-Views zusätzlich den Desktop-Viewport-Rahmen mit `Auto` als Standard (`F-102`).
2. **Stufe 2 – Schlanke Tabellen-Fußleiste + Vollbild (`views/partials/table_footer.php`):** Feste Stammdaten, clientseitig gefilterte oder manuell sortierbare (`sort_order`) Konfigurationslisten, kompakte Detail-Untertabellen, Sekundärtabellen sowie `/status` und `/profile/deputies` erhalten exakt dieselbe `.table-pagination-bar`-Optik am Tabellenende (links kompakte Eintragsanzahl bzw. Live-Filter-Zähler `X von Y Einträgen`, rechts der identische `Vollbild`-Button) – sichtbar ab 1 Eintrag, ohne unnötige Seitengrößen-Buttons und im normalen Seitenfluss.
3. **Regressionsschutz (`gui_guidelines.md` + `bin/verify_docs.php`):** Eine explizit dokumentierte Allowlist grenzt Spezial- und Strukturtabellen (Kalender, Matrizen, Import-Mapping/Wizard, Hilfetabelle, Profil-/User-Edit-Minitabellen, Dashboard-Audit-Teaser) klar ab; jede andere Datentabelle wird durch `bin/verify_docs.php` automatisiert auf Einhaltung von Stufe 1 oder Stufe 2 geprüft.

### User Stories
* **Als Bearbeiter, Teamlead oder Administrator** möchte ich in jeder echten Datentabelle von ServiceAnker denselben sauberen Tabellenabschluss mit Eintragsanzahl und Vollbild-Button vorfinden, damit sich Listen, Berichte, Admin-Bereiche und Detail-Untertabellen durchgängig anfühlen.
* **Als Anwender in wachsenden Fach- und Admin-Listen** (`/orders`, Health-Übersichten, IRM-Rezertifizierung, Kampagnen-Findings, Kategorien, Makros, Textbausteine, Vorlagen, Webhook-/SCIM-Logs) möchte ich serverseitige Paginierung mit `Auto`-Modus bzw. `25 / 50 / 100` und Vollbild-AJAX-Blättern nutzen, ohne durch große Datenmengen ausgebremst zu werden.
* **Als Administrator in clientseitig gefilterten Tabellen** (z. B. Rollen, Service-Center, Services, LDAP, 4AP) möchte ich im Vollbildmodus den Filter-Drawer aufklappen können und in der Fußleiste sowie im Vollbild-Header live sehen, wie viele Einträge gefiltert angezeigt werden (`4 von 18 Einträgen`).
* **Als Entwickler / Maintainer** möchte ich durch `php bin/verify_docs.php` automatisch darauf hingewiesen werden, falls eine neue Datentabelle ohne Standard-Fußleiste oder Paginierung angelegt wird.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden **keine neuen Permission-Slugs** eingeführt. Sämtliche neu paginierten und mit Fußleiste/Vollbild versehenen Tabellen nutzen unverändert die bestehenden `AuthMiddleware::can:*`-, `module:*`-, `RevisorReadOnlyMiddleware`- und `allowedServiceCenterIds`-Prüfungen.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Einheitliche Paginierung / Fußleiste & Vollbild in allen Admin-Stammdaten-, Multi-Tab- und Konfigurationslisten | – |
| **Teamlead / Agent / Asset Manager** | Einheitlicher Tabellen-Standard in Operativ-, Reporting-, Health-, IRM-, CMDB-, Change-, Problem- & Schwachstellen-Tabellen unter Wahrung vertraulicher Service-Center | – |
| **Approver / Requester** | Einheitlicher Look in `/orders`, `/irm/my-access`, `/status`, `/profile/deputies` und freigegebenen Detailtabellen | – |
| **Revisor** | Vollständig nutzbar im Read-Only-Modus (rein lesende `GET`-Requests, UI-Cookie `sa_vp_rows` & `sessionStorage`) | – |

---

## 3. Datenbank-Design & Migrationen

**Keine Datenbank-Migration erforderlich.**

Sämtliche neu ergänzten SQL-`COUNT(*)`- und `LIMIT ... OFFSET ...`-Abfragen in Repositories arbeiten auf bestehenden Tabellen und Indizes und bleiben über `App\Core\QueryNormalizer` vollständig Multi-DBMS-portabel (MySQL/MariaDB, PostgreSQL, MS SQL Server, SQLite).

---

## 4. Domänen-Schicht (Enums, Models, DTOs & Repositories)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, `readonly class` DTOs, Multi-DBMS-Portabilität):

* **`App\DTOs\PaginationDto`:**
  * Wird unverändert für alle neuen Stufe-1-Listen eingesetzt (sowohl via `PaginationDto::fromRequest()` mit SQL-`COUNT`/`LIMIT`/`OFFSET` als auch via `PaginationDto::paginateArray()` für mittelgroße Admin-Stammdaten & aggregierte Berichte).
  * Neue statische Sanitizing-Hilfsmethode `PaginationDto::sanitizeFullscreenKey(string $key): string` (zentrale Wiederverwendung zwischen `PaginationDto` und `views/partials/table_footer.php`).
* **Repositories (Hybrid-Strategie – SQL-Paginierung für unbegrenzt wachsende operative Daten & Logs):**
  * Erweiterung von `WebhookRepository` um `$offset` in `findRecentQueueItems()` sowie `countQueueItems()` (über gemeinsame Filter-Hilfsmethode `appendQueueFilters()`) mit identischen `WHERE`- und `allowedServiceCenterIds`-Bedingungen sowie Durchreichung in `WebhookQueueService`.
  * Aktivierung der bestehenden SQL-`COUNT(*)`/`LIMIT`/`OFFSET`-Methoden in `OrderController` für `/orders` (`ChangeManagementService::countChanges()`/`listChanges()` ohne 25er-Deckel sowie `IrmProvisioningService::countQueueItems()`/`findAllQueueItems()` ohne 50er-Deckel).
  * `PaginationDto::paginateArray()` für mittelgroße Admin-Stammdaten, aggregierte Health-/Reporting-Listen sowie wachsende Detailtabellen (`/cmdb/health`, `/contracts/health`, `/irm/certification/{id}`, `/vulnerabilities/campaigns/{id}`, `/irm/actual-entitlements/{id}`).
  * Alle `LIKE`-Suchen nutzen portables `ESCAPE '!'` (Maskierung von `!`, `%`, `_`) und eindeutige benannte PDO-Parameter.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Betroffene Services:** Reine Durchreichung optionaler `$limit`/`$offset`- und `count*()`-Methoden bei den auf SQL-Paginierung umgestellten Wachstumslisten; keine Geschäftslogik- oder Transaktionsänderungen.
* **Revisionssicherheit:** Ausschließlich lesende `GET`-Operationen; keinerlei Schreibvorgänge auf `audit_logs`. Jede `count*()`-Abfrage erzwingt dieselbe Vertraulichkeits-Isolation (`allowedServiceCenterIds`) wie die zugehörige Listenabfrage.

---

## 6. Controller, Views, CSS, Frontend & CI-Guard (3 Wellen)

### 6.1 Basis-Infrastruktur (Stufe-2-Partial, i18n, CSS, `table_viewport.js`)
* **Zentrales Partial `views/partials/table_footer.php`:**
  * Rendert ab `$tableFooterTotal >= 1` (oder bei explizitem `$tableFooterAlwaysShow = true`) die identische `.table-pagination-bar`-Leiste am Tabellenende (`data-table-footer-bar="true"`, `data-fs-key`, `data-fs-total`).
  * Links: kompakte Zähleranzeige via `common.table_footer.count_one` / `common.table_footer.count` (`1 Eintrag` / `{count} Einträge`) bzw. dynamisch bei aktivem Client-Filter (`{visible} von {total} Einträgen`).
  * Rechts: der exakt identische barrierefreie `Vollbild`-Toggle-Button (`[data-table-fullscreen-toggle="true"]`, `maximize-2`/`minimize-2`) – bewusst **ohne** Range-Text (`Zeige 1–…`) und **ohne** Seitengrößen-Buttons.
* **i18n (`lang/{de,en}/common.php` & `lang/{de,en}/js.php`, 100 % Parität):**
  * `common.table_footer.{count_one,count,filtered_count}` (DE/EN)
  * `js.table_fullscreen.items_count_filtered` (`{visible} von {total} Einträgen` / `{visible} of {total} items`)
* **Frontend (`public/assets/js/modules/table_viewport.js`):**
  * Erkennt sowohl `[data-table-pagination-bar="true"]` (Stufe 1) als auch `[data-table-footer-bar="true"]` (Stufe 2) nahtlos.
  * Unterstützt auch bei Stufe 2 das DOM-Reparenting zugehöriger Such-/Filterleisten (`.filter-card`, `[data-table-filter-container]`, eingebettete Admin-Suchleisten) in den Vollbild-Filter-Drawer.
  * Neues leichtgewichtiges Custom Event `serviceanker:table-filtered` (bzw. automatische `MutationObserver`-Erkennung ein-/ausgeblendeter `<tbody> > tr` bei `data-table-live-count="true"`), das sowohl den Fußleisten-Zähler (`[data-table-footer-count]`) als auch das Vollbild-Header-Badge live auf `{visible} von {total} Einträgen` aktualisiert.
* **CSS (`public/assets/css/components.css`):**
  * Konsistente Abstände für `.table-pagination-bar` am Ende von `.card`, `.card-body` und `.table-fs-subpanel` (auch bei Detail- und Multi-Tab-Karten) strikt über Design-Tokens ohne `#hex`.

### 6.2 Umsetzung in 3 Wellen
* **Welle 1 – Basis-Infrastruktur & Operativ-/Reporting-/Health-Listen:**
  * **Stufe 1 (Paginierung + Vollbild; Einzeltabellen inkl. Desktop-Viewport/`Auto`):** `/orders` (Tab-gebundene Paginierung je aktivem Tab + Stufe 2 für kompakte Begleittabellen im selben Tab), `/cmdb/health`, `/contracts/health`, `/cmdb/baselines/{id}`, `/irm/team-access`, `/irm/my-access` (Tab-/Abschnitts-gerecht), `/irm/provisioning-connectors`, `/irm/actual-entitlements/templates`, `/procurement/reporting`, `/procurement/reporting/blueprint`, `/reports`, `/data/templates-export`, `/data/templates-import`.
  * **Stufe 2 (Schlanke Fußleiste + Vollbild, normaler Seitenfluss):** `/cmdb/baselines/diff`, `/status`, `/profile/deputies`.
* **Welle 2 – Admin-Stammdaten-Einzellisten & Multi-Tab-Admin-Bereiche:**
  * **Stufe 1 (Paginierung + Vollbild; Einzeltabellen inkl. Desktop-Viewport/`Auto`):** `/admin/categories`, `/admin/macros`, `/admin/canned-responses`, `/admin/templates`, `/admin/mail-accounts`, `/admin/cmdb-api-keys`, `/admin/cmdb-external`, `/admin/cmdb-templates`, `/admin/procurement-blueprints`, `/admin/gdpr`, Webhook-Delivery-Logs (`/admin/webhooks`), SCIM-Logs (`/admin/scim`).
  * **Stufe 2 (Schlanke Fußleiste + Vollbild + Live-Filter-Sync):** `/admin/change-deployment-types`, `/admin/change-templates`, `/admin/incident-intake-areas`, `/admin/role-dual-control`, `/admin/roles`, `/admin/service-centers`, `/admin/services`, `/admin/sla-profiles`, `/admin/ldap`, `/admin/vulnerabilities`, `/admin/settings/platform`, `/admin/settings/system` (Storage/Extensions/Worker-Tabellen), restliche Konfigurationstabellen in `/admin/webhooks` & `/admin/scim`.
* **Welle 3 – Detailseiten-Untertabellen, Sekundärtabellen & CI-Guard:**
  * **Stufe 1 (Wachsende Detailtabellen):** Rezertifizierungs-Einzelposten in `views/irm/certification_show.php`, Kampagnen-Findings in `views/vulnerabilities/campaign_show.php`.
  * **Stufe 2 (Kompakte Detail- & Sekundärtabellen):** Übrige Tabellen in `views/irm/certification_show.php`, `views/irm/positions_show.php`, `views/irm/actual_entitlements_show.php`, `views/changes/show.php`, `views/problems/show.php`, `views/tickets/show.php`, `views/contracts/show.php`, `views/licenses/show.php`, `views/cmdb/show.php` (9 weitere Tabellen neben SBOM), `views/major_incidents/pir.php`, `views/vulnerabilities/show.php`, `views/vulnerabilities/advisory_show.php` sowie bisher unversorgte Sekundärtabellen in `views/admin/mail/index.php`, `views/changes/index.php`, `views/vulnerabilities/imports.php`, `views/vulnerabilities/triage.php`.
  * **Governance & CI-Guard:** Verbindliche 2-Stufen-Regel in `docs/gui_guidelines.md` + neue automatisierte Prüfung in `bin/verify_docs.php` mit expliziter Allowlist für die 9 bewusst ausgenommenen Spezial-/Minitabellen-Views (`changes/calendar.php`, `admin/transitions/index.php`, `procurement/_test_matrix.php`, `data/template_form.php`, `data/import_wizard.php`, `admin/procurement_blueprints/form.php`, `profile/index.php`, `admin/user_edit.php`, `dashboard/index.php`).

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Keine neuen Routen oder ungeschützten Endpunkte; alle AJAX-Nachlade- und Paginierungsabfragen laufen über bestehende geschützte `GET`-Routen.
- [x] **Vertrauliche Service-Center:** Jede neue `count*()`- und `list*()`-Abfrage erzwingt identische `allowedServiceCenterIds`-Filter wie die zugrunde liegende Listenansicht; keine Datenlecks durch Gesamtzähler.
- [x] **XSS-, Open-Redirect- & CSP-Konformität:** Striktes `script-src 'self'` ohne Inline-Skripte oder Inline-Styles; alle dynamischen Texte via `e()`/`_e()`/`textContent`, alle Paginierungslinks via `safe_href()`, alle Vollbild-Schlüssel strikt sanitiziert (`^[a-z0-9_-]{1,64}$`).
- [x] **Multi-DBMS-Portabilität & DoS-Schutz:** Seitengrößen über `PaginationDto`-Allowlist (`25|50|100`) bzw. geclamptes `Auto` (`[5..100]`); alle `LIKE`-Filter nutzen portables `ESCAPE '!'` und eindeutige PDO-Parameter.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen und geänderten PHP-Dateien (`views/partials/table_footer.php`, `PaginationDto`, Controller, Repositories, Services).
- [x] `views/partials/table_footer.php` rendert barrierefrei ab 1 Eintrag mit DE/EN-i18n-Parität, `maximize-2`/`minimize-2`-Vollbild-Toggle, State-Reset zwischen Folgetabellen und optionalem Live-Filter-Zähler.
- [x] `public/assets/js/modules/table_viewport.js` unterstützt Stufe-2-Fußleisten, Vollbild-Filter-Drawer (inkl. clientseitiger Filterleisten) und Live-Filter-Zähler (`X von Y Einträgen`) via `MutationObserver` & `serviceanker:table-filtered`.
- [x] Alle 3 Wellen (Operativ/Reporting/Health, Admin-Einzellisten & Multi-Tab-Admin, Detail- & Sekundärtabellen; insgesamt 82 abgedeckte Datentabellen-Views neben den 9 expliziten Ausnahmen) sind vollständig umgestellt; neue Stufe-1-Einzeltabellen-Views nutzen den `F-102`-Viewport-Rahmen + `Auto`.
- [x] `docs/gui_guidelines.md` dokumentiert die 2-Stufen-Regel und die explizite 9-Views-Allowlist; `bin/verify_docs.php` und `DocumentationIntegrityTest` prüfen die vollständige Tabellen-Abdeckung automatisiert.
- [x] Neue Unit-/Integrations-Testsuite (`tests/Unit/UnifiedTableCoverageTest.php`, 253 Assertions) sowie alle bestehenden Suites (`php bin/test.php`: `Fehlgeschlagen: 0`) und `php bin/verify_docs.php` bestehen fehlerfrei.
- [x] Gesamtdokumentation (`TECHNICAL_DOCUMENTATION.md`, `en/TECHNICAL_DOCUMENTATION.md`, `USER_MANUAL.md`, `en/USER_MANUAL.md`, `ADMIN_MANUAL.md`, `en/ADMIN_MANUAL.md`, `gui_guidelines.md`, `roadmap.md`, `FolderTree.md`, `CHANGELOG.md`) ist vollständig synchronisiert.
