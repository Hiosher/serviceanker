# [F-101] Einheitliche serverseitige Tabellen-Paginierung (`PaginationDto`, zentrales Partial & skalierbare Listenansichten)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Continual Improvement, Service Desk, Change Enablement, Service Configuration Management (SACM / CMDB), Incident Management, Problem Management, Identity & Access Governance (IRM), Information Security Management
* **Verwandte Features:** F-006, F-008, F-014, F-017, F-018, F-031, F-033, F-035, F-043, F-046, F-069, F-071, F-074, F-076, F-081, F-085, F-087, F-094

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im produktiven Dauerbetrieb wachsen zahlreiche Tabellen in ServiceAnker stetig an (z. B. Änderungsanträge `/changes`, CMDB-Inventar `/cmdb`, Benutzerverwaltung `/admin/users`, Anwendungsbeschaffungen `/procurement`, Verträge `/contracts`, Lizenzen `/licenses`, IRM-Listen, Datenimport-Historie `/data/history`, Wissensdatenbank `/kb` sowie Unterlisten im Schwachstellenmanagement). Bislang bestanden zwei strukturelle Defizite:
1. **Unlimitierte oder hart abgeschnittene Tabellen:** Listen wie `/changes` luden hart begrenzt (`LIMIT 150` ohne `OFFSET`), sodass ältere Vorgänge ab dem 151. Eintrag ohne gezielte Filterung nicht mehr erreichbar waren und der Zähler-Badge maximal `150` anzeigte; andere Listen (`/cmdb`, `/admin/users`, `/procurement`, `/contracts`, `/licenses`, `/irm/*`) luden sämtliche Datensätze unbegrenzt in Speicher und DOM.
2. **Fragmentierte Paginierungs-UI:** Bereits paginierte Listen (`/tickets`, `/problems`, `/major-incidents`, `/audit`, `/revisor`, `/vulnerabilities`, `/vulnerabilities/triage`, `/admin/mail`, `/admin/csat`) nutzten uneinheitliche Markup- und CSS-Varianten (`.adm-mail-pagination`, `.adm-csat-pagination`, Legacy-Inline-Styles) und boten zumeist weder eine Seitengrößen-Auswahl (`25 / 50 / 100`) noch direkte Seitensprünge oder eine konsistente Bereichsanzeige.

### User Stories
* **Als Change Manager / Bearbeiter** möchte ich unter `/changes` durch sämtliche Änderungsanträge blättern, die Seitengröße (`25 / 50 / 100`) wählen und die echte Gesamtanzahl im Badge sehen, statt ab 150 Einträgen abgeschnitten zu werden.
* **Als Asset-, Vertrags-, IRM- oder Systemadministrator** möchte ich in wachsenden Bestands- und Benutzerlisten (`/cmdb`, `/admin/users`, `/contracts`, `/licenses`, `/procurement`, `/irm/*`, `/data/history`, `/kb`, Schwachstellen-Unterlisten) schnelle, serverseitig paginierte Tabellen mit Filter- und Sucherhalt nutzen.
* **Als Anwender aller Rollen** möchte ich in jeder paginierten Tabelle von ServiceAnker eine identische, barrierefreie Paginierungsleiste (Bereichsanzeige, Seitengröße `25 / 50 / 100`, Seitenzahlen inkl. Ellipsis, Zurück/Weiter) vorfinden.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Permission-Slugs eingeführt. Alle paginierten Ansichten nutzen unverändert die bestehenden RBAC-, Modul- und Service-Center-Vertraulichkeitsprüfungen (`allowedServiceCenterIds`, `Session::isReadOnlyRevisor()`):

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Alle freigegebenen Admin- & Fachlisten inkl. `/admin/users`, `/admin/mail`, `/admin/csat` | – |
| **Teamlead / Agent / Asset Manager** | Alle zugewiesenen Fachlisten (Tickets, Changes, CMDB/SACM, Problems, MIM, Verträge, Lizenzen, Beschaffung, IRM, Schwachstellen, KB) unter Wahrung vertraulicher Service-Center | – |
| **Approver / Requester** | Eigene bzw. freigegebene Listen (z. B. eigene Changes, Beschaffungen, KB-Artikel, Tickets) | – |
| **Revisor** | Schreibgeschützte Ansicht aller Audit-, Evidence- und Fachlisten inkl. Paginierung | – |

---

## 3. Datenbank-Design & Migrationen

Keine Schema-Änderungen oder neue SQL-Migrationen erforderlich. Alle neuen `COUNT(*)`- und `LIMIT ... OFFSET ...`-Abfragen nutzen bestehende Indizes sowie die transparente Multi-DBMS-Normalisierung über `App\Core\QueryNormalizer` (MySQL/MariaDB, PostgreSQL, MS SQL Server, SQLite).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, `readonly class` DTOs, keine Geschäftslogik in Repositories):

* **Neues zentrales DTO (`App\DTOs\PaginationDto`, `readonly class`):**
  * Kapselt `page` (automatisch geklemmt auf `[1, totalPages]`), `perPage` (Allowlist `[25, 50, 100]`), `totalItems`, `basePath` (relativer Pfad, gegen Open-Redirect gehärtet), `queryParams` (Filter-/Suchparameter), `defaultPerPage`, `allowedPerPages`, `pageParam`, `perPageParam` sowie optionales `fragment`.
  * Stellt Factory-Methoden (`fromRequest()`, `create()`, `paginateArray()`, `resolvePage()`, `resolvePerPage()`), Bereichs- und Seitenberechnungen (`totalPages()`, `offset()`, `limit()`, `rangeStart()`, `rangeEnd()`, `pageNumbers()`) sowie URL-Generatoren (`urlForPage()`, `urlForPerPage()` mit automatischem Page-Reset bei `per_page`-Wechsel) bereit.
* **Erweiterte Repositories (`App\Repositories\*`):**
  * `ChangeManagementRepository`: `listChanges()` um `int $offset = 0` erweitert + neues `countChanges()` mit identischen Filter-, `ESCAPE '!'`-Such- und Vertraulichkeitsbedingungen (`allowedServiceCenterIds`).
  * `CmdbRepository`: `findAll()` um optionale `?int $limit = null, int $offset = 0` + neues `countAll()` mit portabler `LIKE ... ESCAPE '!'`-Suche.
  * `UserRepository`: `findByFilters()` um optionale `?int $limit = null, int $offset = 0` + neues `countByFilters()` mit portabler `LIKE ... ESCAPE '!'`-Suche.
  * `ContractRepository`: `findAll()` um optionale `?int $limit = null, int $offset = 0` + neues `countAll()`.
  * `SoftwareLicenseRepository`: `findAll()` um optionale `?int $limit = null, int $offset = 0` + neues `countAll()`.
  * `KnowledgeBaseRepository`: `findAll()` / `search()` um `offset` + `countAll()` / `countSearch()`.
  * `ImportJobRepository`: neues `countAll(?string $domain = null)` ergänzend zum bestehenden `findAll($domain, $limit, $offset)`.
  * `IrmRepository`: `findAllQueueItems()` um `int $offset = 0` + `countQueueItems()`; `findAllPositions()` / `findAllEntitlements()` / `findEntitlementsByCiId()` mit optionalem `limit`/`offset` + zugehörigen `count*()`-Methoden.
  * `CiBaselineRepository` & `CiDriftRepository`: optionale Paginierungsparameter bzw. saubere Count-/List-Abfragen.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Erweiterte Services (`App\Services\*`):**
  * `ChangeManagementService`: `listChanges(..., int $offset = 0)` und `countChanges(...)` mit konsistenter `allowedServiceCenterIds`-Isolation.
  * `CmdbService`: `getAllCis(..., ?int $limit = null, int $offset = 0)` und `countCis(...)`.
  * `ContractService`: `getAllContracts(..., ?int $limit = null, int $offset = 0)` und `countContracts(...)`.
  * `LicenseComplianceService`: `getAllLicenses(..., ?int $limit = null, int $offset = 0)` und `countLicenses(...)`.
  * `KnowledgeBaseService`: `getAllArticles(..., ?int $limit = null, int $offset = 0)`, `countArticles(...)`, `searchArticles(..., int $offset = 0)`, `countSearchArticles(...)`.
* **Revisionssicherheit:** Rein lesende Listen- und Zähloperationen; keine Schreibvorgänge oder Audit-Log-Mutationen.

---

## 6. Controller, Views & Frontend (CSS / i18n)

* **Zentrale View-Komponente (`views/partials/pagination.php`):**
  * Einheitliche, barrierefreie `.table-pagination-bar` mit Bereichsanzeige (`format_number()`), Seitengrößen-Umschalter (`25 / 50 / 100`), kompakter Seitenzahlen-Leiste inkl. Ellipsis (`…`), `aria-current="page"`, Zurück-/Weiter-Buttons (`svg_icon('chevron-left')` / `svg_icon('chevron-right')`) sowie `safe_href()`-Absicherung aller Links.
  * Zentrale DE-/EN-Sprachschlüssel unter `common.pagination.*` in `lang/de/common.php` und `lang/en/common.php`.
* **Neu paginierte Listen (Phase 1):**
  * `/changes` (`ChangeController::index`, `views/changes/index.php`)
  * `/cmdb` (`CmdbController::index`, `views/cmdb/index.php`)
  * `/admin/users` (`Admin\UserController::index`, `views/admin/users.php`)
  * `/procurement` (`AppProcurementController::index`, `views/procurement/index.php`)
  * `/contracts` (`ContractController::index`, `views/contracts/index.php`)
  * `/licenses` (`LicenseController::index`, `views/licenses/index.php`)
  * `/data/history` (`DataManagementController::history`, `views/data/history.php`)
  * `/kb` (`KnowledgeBaseController::index`, `views/kb/index.php`)
  * `/irm/queue`, `/irm/positions`, `/irm/entitlements`, `/irm/actual-entitlements`, `/irm/certification` (IRM-Controller & Views)
  * `/cmdb/baselines`, `/cmdb/drifts` (`SacmController`, `views/cmdb/{baselines,drifts}.php`)
  * `/vulnerabilities/campaigns`, `/vulnerabilities/exceptions`, `/vulnerabilities/shadow-it`, `/vulnerabilities/imports`, `/vulnerabilities/reports` (alle 5 Report-Tabellen unabhängig paginiert mit eigenen `*_page`/`*_per_page`-Parametern & `#report-*`-Sprungankern) (`VulnerabilityController`)
* **Vereinheitlichte bestehende Paginierungen (Phase 2):**
  * `/tickets`, `/problems`, `/major-incidents` (inkl. Fix der Total-Count-Berechnung bei Seiten > 1), `/audit`, `/revisor`, `/vulnerabilities`, `/vulnerabilities/triage`, `/admin/mail` (Queue & Ingest), `/admin/csat` auf `PaginationDto` + `views/partials/pagination.php` umgestellt; modul-spezifische Duplikat-Klassen (`.adm-mail-pagination`, `.adm-csat-pagination`) und Legacy-Inline-Styles bereinigt.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Keine neuen ungeschützten Routen; bestehende Berechtigungs- und Modul-Guards bleiben unverändert.
- [x] **Vertrauliche Service-Center:** Jede `count*()`-Abfrage wendet identische `allowedServiceCenterIds`- bzw. Vertraulichkeitsbedingungen an wie die zugehörige `list*()`-Abfrage, damit keine Gesamtzahlen aus vertraulichen Centern durchsickern.
- [x] **Multi-DBMS-Portabilität & SQL-Sicherheit:** `per_page` gegen strikte Integer-Allowlist (`25|50|100`), `page` als positiver Integer geklemmt, `LIKE`-Suchen mit `ESCAPE '!'` (Maskierung von `!`, `%`, `_`) und eindeutigen benannten PDO-Parametern; `LIMIT ... OFFSET ...` via `QueryNormalizer` portabel auf MySQL, PostgreSQL, MS SQL Server und SQLite.
- [x] **XSS-, Open-Redirect- & CSP-Sicherheit:** `PaginationDto` akzeptiert ausschließlich relative Pfade beginnend mit `/` (blockiert `//`, `/\`, Protokolle und Steuerzeichen); alle gerenderten Links nutzen `safe_href(...)`, keine Inline-Skripte, keine Inline-Styles, keine Unicode-Pfeile.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen und geänderten PHP-Dateien.
- [x] `PaginationDto` & `views/partials/pagination.php` decken Seitengrößen (`25/50/100`), Clamping, Filtererhalt, Ellipsis-Seitenzahlen und Open-Redirect-Abwehr ab.
- [x] Neue Unit-Test-Suite `tests/Unit/UnifiedTablePaginationTest.php` prüft `PaginationDto`, Repository-`COUNT(*)`/`LIMIT`/`OFFSET`/`ESCAPE '!'`-Queries, Partial-Rendering sowie Integration in alle Ziel-Controller und -Views.
- [x] `php bin/verify_docs.php` (`[ERFOLG] Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
