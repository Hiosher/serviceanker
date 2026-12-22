# [F-102] Viewport-angepasster Tabellenrahmen & dynamische Zeilenanzahl („Auto“-Paginierung als Standard)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Continual Improvement, Service Desk, Incident Management, Problem Management, Change Enablement, Service Configuration Management (SACM / CMDB), Identity & Access Governance (IRM), Information Security Management
* **Verwandte Features:** F-074, F-076, F-101

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Mit `F-101` erhielten alle 29 wachsenden Listen- und Berichtsansichten in ServiceAnker eine einheitliche serverseitige Paginierung (`PaginationDto` + `views/partials/pagination.php`). In den meisten Einzel-Tabellen-Ansichten (z. B. `/tickets`, `/changes`, `/cmdb`, `/problems`, `/contracts`, `/licenses`, `/admin/users`, `/audit`) bleibt die Seitengröße jedoch statisch (`25` oder `50` Einträge pro Seite). Das führt im Arbeitsalltag auf unterschiedlichen Endgeräten zu zwei ergonomischen Schwächen:
1. **Unnötiges Seitenscrollen auf Laptops & Full-HD-Monitoren:** Bei `25` oder `50` Zeilen pro Seite ragt die Tabellen-Card deutlich über den unteren Bildschirmrand hinaus. Beim Scrollen wandern Filterleiste, Tabellenkopf (`<thead>`) und die Paginierungsleiste (`.table-pagination-bar`) aus dem Sichtfeld.
2. **Ungenutzter Platz auf großen Monitoren (1440p / 4K / Hochkant):** Bei festen `25` Zeilen bleibt unterhalb der Tabelle viel Leerraum ungenutzt, obwohl deutlich mehr Einträge ohne Scrollen sichtbar wären.

Dieses Feature erweitert die bestehende Paginierung um einen **Viewport-festen Tabellenrahmen** für Einzel-Tabellen-Views sowie den **dynamischen Modus `Auto` als Standard**: Die Tabelle füllt exakt die verbleibende Fensterhöhe bis zum App-Footer, hält Kopfzeile und Paginierungsleiste permanent sichtbar und passt die dargestellte Zeilenanzahl dynamisch an die tatsächlich verfügbare Bildschirmhöhe an. Manuelle Seitengrößen (`25 / 50 / 100` bzw. `50 / 100 / 250 / 500` im Audit-Log) bleiben jederzeit als explizite Übersteuerung (z. B. für Sammelaktionen) wählbar.

### User Stories
* **Als Bearbeiter / Agent / Change Manager** möchte ich, dass Einzel-Tabellen-Übersichten (`/tickets`, `/changes`, `/cmdb`, `/problems` usw.) meinen aktuellen Bildschirm sauber ausfüllen und die Zeilenanzahl automatisch anpassen, sodass ich Tabellenkopf und Paginierungsleiste jederzeit sehe und im Normalfall nicht scrollen muss.
* **Als Power-User auf wechselnden Endgeräten (Büro-Monitor vs. Laptop)** möchte ich, dass sich ServiceAnker die berechnete Zeilenanzahl gerätelokal merkt, sodass schon beim nächsten Öffnen direkt die passende Zeilenanzahl ohne Flackern gerendert wird und ich beim Verändern der Fenstergröße nicht den Fokus verliere.
* **Als Teamlead / Sicherheitsbeauftragter** möchte ich bei Bedarf weiterhin explizit `25`, `50` oder `100` Einträge pro Seite auswählen können (z. B. für Checkbox-Sammelaktionen), ohne den übersichtlichen Viewport-Tabellenrahmen zu verlieren.
* **Als Revisor (Read-Only)** möchte ich die dynamische Zeilenanpassung im Audit- und Revisor-Hub ohne schreibende Server-Requests uneingeschränkt nutzen können.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden **keine neuen Permission-Slugs** eingeführt. Sämtliche geschützten Listen, Filter, Modul-Guards und Vertraulichkeitsgrenzen (`allowedServiceCenterIds`, `RevisorReadOnlyMiddleware`) gelten unverändert auch für das dynamische Nachladen im `Auto`-Modus.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Viewport-Rahmen & `Auto`-Paginierung in allen freigegebenen Admin- & Fachlisten (u. a. `/admin/users`, `/audit`) | – |
| **Teamlead / Agent / Asset Manager** | Viewport-Rahmen & `Auto`-Paginierung in allen operativen Einzel-Tabellen-Views unter strikter Service-Center-Isolation | – |
| **Approver / Requester** | Viewport-Rahmen & `Auto`-Paginierung in freigegebenen Eigenlisten (z. B. `/tickets`, `/changes`, `/procurement`) | – |
| **Revisor** | Voll nutzbar im Read-Only-Modus (rein lesende `GET`-Requests + gerätelokales UI-Cookie, kein DB-Write) | – |

---

## 3. Datenbank-Design & Migrationen

**Keine Datenbank-Migration erforderlich.**

**Architekturbegründung (Cookie statt `users.ui_preferences`):**
Die optimale Zeilenanzahl ist eine **geräte- und fensterspezifische** Eigenschaft, keine benutzerkontoweite Konstante (derselbe Benutzer hat am 27"-Büromonitor z. B. 20 Zeilen, am 13"-Laptop 9 Zeilen). Die Speicherung erfolgt daher analog zu `serviceanker_sidebar_collapsed` und `serviceanker_theme` in einem kompakten, nicht-sensiblen UI-Cookie (`sa_vp_rows`):
* **Format:** Kommagetrennte Key-Value-Paare pro Tabellen-Typ, z. B. `tickets:16,changes:12,cmdb:18,audit:24`.
* **Harte Begrenzungen:** Maximal `1024` Bytes Gesamtlänge, maximal `32` Einträge, Schlüssel strikt `^[a-z0-9_]{1,32}$`, Werte strikt positive Integer (serverseitig zusätzlich auf `[autoMinPerPage, autoMaxPerPage]` geklemmt).
* **Cookie-Attribute:** `Path=/; SameSite=Lax; Max-Age=2592000` (30 Tage) sowie `; Secure` bei HTTPS (`window.location.protocol === 'https:'`). Kein `HttpOnly`, da die reine Layout-Kennzahl durch das Frontend-ES6-Modul gepflegt wird.
* **Vorteile:** Zero-FOUC ab dem zweiten Aufruf durch direkt passendes Server-Side-Rendering, volle Kompatibilität mit dem schreibgeschützten `Revisor`-Modus und kein unnötiger DB-/Audit-Log-Traffic bei Fenstergrößenänderungen.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, `readonly class` DTOs, keine Superglobals außerhalb von `Request`/Controller):

* **Erweiterung `App\DTOs\PaginationDto` (`readonly class`, 100 % rückwärtskompatibel zu `F-101`):**
  * Zusätzliche optionale Properties mit konservativen Defaults (bestehende Aufrufer ohne Viewport-Modus verhalten sich unverändert):
    * `public bool $autoModeEnabled = false` – aktiviert den `Auto`-Umschalter und die Viewport-Auflösung für diese Liste.
    * `public bool $isAutoActive = false` – zeigt an, ob aktuell der `Auto`-Modus aktiv ist (`true`) oder eine explizite feste Seitengröße gewählt wurde (`false`).
    * `public string $viewportKey = ''` – stabiler, auf `[a-z0-9_]` sanitizierter Tabellenschlüssel für den Cookie-Eintrag (z. B. `tickets`, `changes`, `cmdb`, `audit`).
    * `public int $autoMinPerPage = 5` – untere Sicherheitsgrenze für dynamisch berechnete Zeilenanzahlen.
    * `public int $autoMaxPerPage = 100` – obere Sicherheitsgrenze (bei Audit-/Revisor-Protokollen `250`, um Speicher- und DB-Last strikt zu deckeln).
  * **Auflösungslogik (`resolveSelection()` / `fromRequest()`):**
    1. **Expliziter Query-Parameter `per_page`:**
       * `per_page=auto`: aktiviert `Auto` (`isAutoActive = true`); effektive Zeilenanzahl aus optionalem Query-Parameter `vp_rows` (für unmittelbare Fetch-Synchronisation) oder aus `Request::cookie('sa_vp_rows')` für `$viewportKey`, jeweils strikt geklemmt auf `[autoMinPerPage, autoMaxPerPage]`, sonst `defaultPerPage` als Fallback.
       * `per_page` liegt in `allowedPerPages` (z. B. `25`, `50`, `100`): fester Modus (`isAutoActive = false`), exakter Allowlist-Wert.
    2. **Kein `per_page`-Parameter in der URL (Standardaufruf):**
       * Bei `autoModeEnabled === true`: **`Auto` ist Standard** (`isAutoActive = true`). Die Zeilenanzahl wird direkt aus `Request::cookie('sa_vp_rows')` (für `$viewportKey`, geklemmt) gelesen; liegt noch kein Cookie-Wert vor (Erstaufruf auf diesem Gerät), greift `defaultPerPage` (z. B. `25`), und das Frontend kalibriert nach der ersten Messung einmalig nach.
       * Bei `autoModeEnabled === false`: unverändertes `F-101`-Verhalten (`defaultPerPage`).
  * **URL- & Filter-Erhalt (`urlForPage()`, `urlForPerPage()`, neu `urlForAuto()`, `shouldPersistPerPageInForm()`):**
    * Im Standard-`Auto`-Modus bleibt die URL sauber **ohne** redundantes `per_page=auto` (und `vp_rows` wird niemals dauerhaft in Navigationslinks serialisiert).
    * Bei expliziter manueller Wahl (`25`, `50`, `100`) wird `per_page=<wert>` **immer** explizit in Paginierungslinks und versteckten Filter-Formularfeldern mitgeführt (auch wenn `<wert> === defaultPerPage`), damit eine bewusste Wahl von `25` eindeutig vom Standard `Auto` unterscheidbar bleibt.
    * `urlForAuto()` entfernt `per_page` (und `vp_rows`) aus den Query-Parametern und setzt die Seite auf `1` zurück.
* **Neuer zentraler Cookie-Parser-Helper in `PaginationDto` (oder dedizierte reine Helper-Methode `parseViewportRowsCookie(?string $cookieValue, string $viewportKey)`):**
  * Liest ausschließlich über `Request::cookie('sa_vp_rows')` (keine direkte Nutzung von `$_COOKIE`).
  * Striktes Parsing ohne `unserialize()`/`eval()`, ignoriert ungültige Einträge fail-safe und liefert `?int`.
* **Repositories (`App\Repositories\*`):**
  * Keine Änderungen erforderlich: Sämtliche in `F-101` erweiterten Repositories arbeiten bereits mit beliebigen ganzzahligen `$limit`- und `$offset`-Parametern (`LIMIT {$safeLimit} OFFSET {$safeOffset}` via `QueryNormalizer`).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Betroffene Services:** Keine neuen Services und keine Änderungen an Geschäftslogik oder Transaktionsgrenzen nötig – alle Service-Methoden akzeptieren bereits beliebige, durch `PaginationDto` geklemmte `$limit`-/`$offset`-Werte.
* **Revisionssicherheit & Performance-Schutz:**
  * Reine Leseoperationen; keine Mutationen auf fachlichen Tabellen oder `audit_logs`.
  * Durch striktes Clamping (`autoMinPerPage = 5`, `autoMaxPerPage = 100`, Audit `250`) können manipulierte Cookies oder Query-Parameter niemals überdimensionierte `LIMIT`-Abfragen (DoS) erzwingen.
  * Alle bestehenden `allowedServiceCenterIds`-Filter werden auch bei dynamischen `fetch()`-Nachladeabfragen vollständig serverseitig durchgesetzt, da exakt dieselbe Controller-Route angesprochen wird.

---

## 6. Controller, Views, CSS & Frontend (ES6-Modul)

### 6.1 Klassifikation aller 29 paginierten Views (Geltungsbereich)

#### Gruppe A – Vollständige Einzel-Tabellen-Views (Viewport-Rahmen + `Auto` als Standard, 22 Views)
Diese Ansichten erhalten die Container-Klasse `.table-viewport-card` und `autoModeEnabled: true` mit eindeutigem `viewportKey`:
* `tickets` (`views/tickets/index.php`, `TicketController::index`)
* `problems` (`views/problems/index.php`, `ProblemController::index`)
* `major_incidents` (`views/major_incidents/index.php`, `MajorIncidentController::index`)
* `cmdb` (`views/cmdb/index.php`, `CmdbController::index`)
* `cmdb_baselines` (`views/cmdb/baselines.php`, `SacmController::baselines`)
* `cmdb_drifts` (`views/cmdb/drifts.php`, `SacmController::drifts`)
* `contracts` (`views/contracts/index.php`, `ContractController::index`)
* `licenses` (`views/licenses/index.php`, `LicenseController::index`)
* `procurement` (`views/procurement/index.php`, `AppProcurementController::index`)
* `data_history` (`views/data/history.php`, `DataManagementController::history`)
* `admin_users` (`views/admin/users.php`, `Admin\UserController::index`)
* `audit` (`views/audit/index.php`, `AuditLogController::index`, `autoMinPerPage: 10`, `autoMaxPerPage: 250`)
* `revisor` (`views/revisor/index.php`, `AuditLogController::revisor`, `autoMinPerPage: 10`, `autoMaxPerPage: 250`)
* `irm_queue` (`views/irm/queue_index.php`, `Irm\ProvisioningQueueController::index`)
* `irm_positions` (`views/irm/positions_index.php`, `Irm\PositionController::index`)
* `irm_entitlements` (`views/irm/entitlements_index.php`, `Irm\EntitlementController::index`)
* `irm_actual_entitlements` (`views/irm/actual_entitlements_index.php`, `Irm\TargetSystemImportController::actualEntitlements`)
* `irm_certification` (`views/irm/certification_index.php`, `Irm\CertificationController::index`)
* `vulnerabilities` (`views/vulnerabilities/index.php`, `VulnerabilityController::index`)
* `vuln_campaigns` (`views/vulnerabilities/campaigns.php`, `VulnerabilityController::campaigns`)
* `vuln_exceptions` (`views/vulnerabilities/exceptions.php`, `VulnerabilityController::exceptions`)
* `vuln_shadow_it` (`views/vulnerabilities/shadow_it.php`, `VulnerabilityController::shadowIt`)

#### Gruppe B – Bedingt Viewport-fähige Views (automatischer Normal-Flow bei Zusatzsektionen, 3 Views)
* `changes` (`views/changes/index.php`, `ChangeController::index`): Viewport-Modus aktiv, solange keine zweite Tabelle (*„Ausstehende Genehmigungen“*, `$pendingApprovals`) über der Hauptliste angezeigt wird; ansonsten automatischer Normal-Flow (`.table-viewport-card` entfällt bzw. nutzt Fallback), damit die Haupttabelle nicht zusammengequetscht wird.
* `vuln_triage` (`views/vulnerabilities/triage.php`, `VulnerabilityController::triageInbox`): Viewport-Modus + `Auto` nur im Flat-Listen-Modus (`view === 'list'`), nicht im gruppierten Cluster-Modus (`view === 'grouped'`).
* `vuln_imports` (`views/vulnerabilities/imports.php`, `VulnerabilityController::imports`): Viewport-Modus nur, wenn weder Upload-Formular noch Dry-Run-Vorschau darüber gerendert werden (z. B. reine Leseansicht); mit Upload-Card/Preview verbleibt die Seite im normalen Seitenfluss.

#### Gruppe C – Bewusst ausgenommen (Mehrfach-Tabellen / Karten-Grid / Multi-Widget-Dashboards, 4 Views)
Verbleiben bei klassischer fester Paginierung (`autoModeEnabled: false`) und normalem Seiten-Scrolling:
* `/vulnerabilities/reports` (5 unabhängige Tabellen + Trend-SVG + VEX-Export-Card)
* `/kb` (Karten-Grid statt Datentabelle)
* `/admin/mail` (Multi-Tab-Dashboard mit 5 Tabellen & Konfigurationssektionen)
* `/admin/csat` (KPI-Karten, Verteilungsbalken & Feedback-Tabelle)

### 6.2 Zentrales View-Partial (`views/partials/pagination.php`) & i18n
* Zeigt bei `$pagination->autoModeEnabled` als erste Option vor den festen Seitengrößen den Umschalter **`Auto`** (im aktiven Zustand z. B. `Auto (14)` oder `Auto` mit `aria-current="true"` und lokalisiertem `title`-Tooltip; Bereichsanzeige links zeigt wie gewohnt *„Zeige 1–14 von 342“*).
* Filter-Formulare der Gruppe A/B prüfen statt `$pagination->perPage !== $pagination->defaultPerPage` die neue DTO-Methode `$pagination->shouldPersistPerPageInForm()`, damit eine explizite Wahl von `25` beim Filtern erhalten bleibt und `Auto` beim Filtern `Auto` bleibt.
* Neue synchronisierte DE-/EN-Sprachschlüssel in `lang/de/common.php` und `lang/en/common.php`:
  * `common.pagination.auto` (`Auto` / `Auto`)
  * `common.pagination.auto_active` (`Auto ({count})` / `Auto ({count})`)
  * `common.pagination.auto_title` (`Zeilenanzahl automatisch an die Bildschirmhöhe anpassen` / `Automatically adjust row count to viewport height`)
  * `common.pagination.updating_aria` (`Tabelle wird an die Fenstergröße angepasst` / `Adjusting table to window size`)

### 6.3 CSS-Architektur (`public/assets/css/components.css`)
Konform zu `docs/gui_guidelines.md` (ausschließlich Design-Tokens aus `:root`, keine `#hex`-Werte, keine Inline-Styles, vollständige Dark-Mode- & Color-Scheme-Kompatibilität):
* **Desktop-Media-Query (`@media screen and (min-width: 993px) and (min-height: 700px)`):**
  * `.app-scroll-area:has(.table-viewport-card:not(.is-viewport-fallback))` sperrt das äußere Seiten-Scrolling (`overflow-y: hidden; display: flex; flex-direction: column;`), während `.app-legal-footer` (`flex-shrink: 0`) sauber am unteren Bildschirmrand bleibt.
  * `.app-content:has(.table-viewport-card:not(.is-viewport-fallback))` sowie eventuelle direkte View-Wrapper (`.app-content > div:has(> .table-viewport-card:not(.is-viewport-fallback))`, z. B. `[data-admin-users-rbac]`, `#vulnerability-cockpit-root`) werden als Flex-Spalte (`flex: 1 1 0%; min-height: 0; display: flex; flex-direction: column;`) geführt.
  * `.table-viewport-card:not(.is-viewport-fallback)` füllt den verbleibenden Raum (`flex: 1 1 0%; min-height: 280px; display: flex; flex-direction: column; overflow: hidden;`).
  * Sowohl direkte `.table-responsive`-Kinder als auch `.card-body > .table-responsive` (z. B. `views/changes/index.php`) werden als `flex: 1 1 0%; min-height: 0; overflow: auto;` definiert; `.table-pagination-bar` bleibt mit `flex-shrink: 0` fix am unteren Kartenrand.
  * Sticky Tabellenkopf: `.table-viewport-card:not(.is-viewport-fallback) .table thead th` erhält `position: sticky; top: 0; z-index: 2;` mit undurchsichtigem Token-Hintergrund (`var(--bg-surface-subtle)` bzw. `var(--bg-surface)`) und sauberem unteren Rahmen (`box-shadow: inset 0 -1px 0 var(--border-color)`), sodass schwebende Filter-Popovers (`position: fixed`, hoher `z-index` aus `F-076`) nicht verdeckt werden.
  * Sanfter Ladezustand während eines Auto-Updates: `.table-viewport-card.is-vp-loading tbody` mit dezenter Transparenz (`opacity: 0.65; transition: opacity 0.12s ease;`).
* **Responsive & Druck-Sicherheit:**
  * Unter `993px` Breite oder `700px` Höhe sowie bei `@media print` ist die Viewport-Sperre inaktiv; Tabellen drucken und scrollen normal.
  * Falls eine Seite durch viele aktive Filter-Chips, Flash-Meldungen oder Warnbanner oberhalb der Tabelle zu wenig Restplatz lässt (`clientHeight < 220px` für den Scrollbereich), setzt JS automatisch `.is-viewport-fallback`, sodass der Benutzer sofort wieder normal scrollen kann.

### 6.4 Frontend-Modul (`public/assets/js/modules/table_viewport.js`)
Bedarfsgesteuert über `public/assets/js/app.js` geladen, sobald `[data-table-viewport="true"]` im DOM existiert (strikte CSP ohne Inline-Skripte):
1. **Deklarative Metadaten an `.table-viewport-card`:**
   * `data-table-viewport="true"`, `data-vp-key="<key>"`, `data-vp-auto="1|0"`, `data-vp-page="<n>"`, `data-vp-per-page="<n>"`, `data-vp-total="<n>"`, `data-vp-min="<n>"`, `data-vp-max="<n>"`, `data-vp-page-param="page"`, `data-vp-per-page-param="per_page"`, optional `data-vp-est-row-height="48"`.
2. **Höhenmessung & Zeilenberechnung:**
   * Prüft zunächst Media-Query (`min-width: 993px` & `min-height: 700px`) und verfügbare Mindesthöhe (`scrollBox.clientHeight >= 220`). Bei Unterschreitung: `.is-viewport-fallback` setzen, keine dynamische Reduktion.
   * Berechnet Netto-Verfügbarkeit: `availableBodyHeight = scrollBox.clientHeight - theadHeight - 4`.
   * Ermittelt die repräsentative Zeilenhöhe aus den real gerenderten Datenzeilen (`tbody > tr:not(.empty-row)`): **Median** der gemessenen `getBoundingClientRect().height` (robust gegen einzelne extrem mehrzeilige Ausreißer), mit sinnvollem Default (`data-vp-est-row-height`, Standard `48px`, für zweizeilige Tabellen wie Tickets/Changes `56px`) bei leerer Tabelle.
   * `targetRows = clamp(Math.floor(availableBodyHeight / rowHeight), minRows, maxRows)`.
3. **Cookie-Persistenz & Anti-Thrashing:**
   * Aktualisiert das Cookie `sa_vp_rows` (Merge des eigenen `vpKey`, Längen- und Eintragsbegrenzung) direkt nach stabiler Messung.
   * **Kein unnötiger Request**, wenn:
     * `isAutoActive === false` (Nutzer hat feste Seitengröße `25/50/100` gewählt),
     * `targetRows === currentPerPage`,
     * `totalItems <= Math.min(targetRows, currentPerPage)` (alle Treffer passen ohnehin auf Seite 1),
     * mindestens eine Auswahl-Checkbox innerhalb der Tabelle aktiv angehakt ist (Schutz laufender Sammelaktionen; stattdessen greift das interne Scroll-Sicherheitsnetz).
4. **Sanftes Nachladen (`fetch`) & Offset-Erhalt:**
   * Bei `ResizeObserver`-Änderung (Debounce `300 ms`) oder Erstkalibrierung ohne Cookie:
     * Berechnet stabilen Seitenwechsel: `firstItemOffset = (currentPage - 1) * currentPerPage` → `nextPage = Math.floor(firstItemOffset / targetRows) + 1`.
     * Baut eine strikt Same-Origin-URL auf Basis von `window.location.pathname` + aktuellen Query-Parametern (`page=nextPage`, `vp_rows=targetRows`; ohne `per_page`, da `Auto` Standard ist).
     * Verwendet `AbortController`, um überholte Requests bei kontinuierlichem Fensterziehen sofort abzubrechen.
     * Sendet `fetch(url, { credentials: 'same-origin', headers: { 'X-ServiceAnker-Partial': 'table-viewport' } })`.
     * Prüft `response.ok` und `response.redirected` (bei Session-Ablauf mit Redirect auf `/login` erfolgt ein sauberer Top-Level-Redirect statt HTML-Injection).
     * Parst die Antwort sicher via `new DOMParser().parseFromString(html, 'text/html')`, sucht den passenden `[data-table-viewport="true"][data-vp-key="..."]`-Container und tauscht ausschließlich `<tbody>`, `.table-pagination-bar` sowie die `data-vp-*`-Attribute am Container atomar aus (kein `innerHTML` fremder Fragmente, keine Skriptausführung).
     * Aktualisiert bei geändertem `page` sauber `history.replaceState` (ohne `vp_rows` in der Adresszeile sichtbar zu hinterlassen).
     * Feuert `document.dispatchEvent(new CustomEvent('serviceanker:table-updated', { detail: { container, vpKey, page, perPage } }))`.
5. **Kompatibilität mit bestehenden Tabellen-Interaktionen:**
   * Interaktive Module, die Events an Zeilen/Checkboxen in paginierten Tabellen binden (`tickets.js`, `vulnerability.js`, `irm.js`, `admin_users_rbac.js`, `forms.js`, `modal.js`), werden auf Event-Delegation bzw. das `serviceanker:table-updated`-Event abgestimmt, sodass Zeilenklicks, Bulk-Checkboxen, `data-confirm` und Modals nach jedem Auto-Resize ohne Seiten-Reload zuverlässig funktionieren.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Kein neuer API-Endpunkt; dynamisches Nachladen nutzt ausschließlich die bestehenden, durch `AuthMiddleware::can:*`, `module:*` und `RevisorReadOnlyMiddleware` geschützten `GET`-Routen. Session-Timeout-Redirects führen zum regulären Login-Redirect.
- [x] **Vertrauliche Service-Center:** Serverseitige `allowedServiceCenterIds`-Isolation greift unverändert bei jedem `fetch()`-Aufruf und jeder `count*()`-Abfrage.
- [x] **Input-, Cookie- & DoS-Härtung:** `sa_vp_rows` und `vp_rows` werden serverseitig strikt geparst (Regex-Key-Prüfung, Integer-Cast, hartes Clamping auf `[autoMinPerPage, autoMaxPerPage]`, Längenlimit `1024` Bytes, kein `unserialize()`). Manipulierte Cookies können weder SQL-Injection noch unbegrenzte Abfragen auslösen.
- [x] **XSS-, Open-Redirect- & CSP-Konformität:** Striktes `script-src 'self'` (reines ES6-Modul ohne Inline-Skripte/Inline-Styles), Same-Origin-URL-Konstruktion, sicheres HTML-Parsing via `DOMParser` mit selektivem DOM-Knotentausch (`<tbody>` + `.table-pagination-bar`), `safe_href()` für alle gerenderten Paginierungslinks (`Auto`, `25`, `50`, `100`).
- [x] **Datenschutz:** Das Cookie `sa_vp_rows` speichert ausschließlich technische, nicht-personenbezogene Zeilenanzahlen pro Ansicht (keine PII, keine Filter-Suchbegriffe, keine Session-Daten).

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen erweiterten PHP-Klassen; keine Superglobals außerhalb von `Request`/Controllern.
- [x] `PaginationDto` deckt `autoModeEnabled`, `isAutoActive`, Cookie-Parsing (`sa_vp_rows`), Clamping (`[5..100]` / Audit `[10..250]`), Vorrang expliziter `per_page`-Wahl (`25/50/100`), `urlForAuto()`, `shouldPersistPerPageInForm()` sowie Abwehr manipulierter Cookie-/Query-Werte vollständig ab.
- [x] Alle 22 Gruppe-A-Views und 3 bedingte Gruppe-B-Views binden `.table-viewport-card` mit `data-table-viewport="true"` und `Auto` als Standard ein; Gruppe-C-Views (`/vulnerabilities/reports`, `/kb`, `/admin/mail`, `/admin/csat`) bleiben unverändert im klassischen Fluss.
- [x] `views/partials/pagination.php` rendert den `Auto`-Umschalter barrierefrei (`aria-current`, DE/EN-Keys in `lang/{de,en}/common.php` mit 100 % Parität).
- [x] `public/assets/js/modules/table_viewport.js` berücksichtigt `ResizeObserver`-Debounce, `AbortController`, Median-Zeilenhöhe, Fallback bei geringer Höhe (`.is-viewport-fallback`), Checkbox-Auswahlschutz, Offset-Erhalt und `serviceanker:table-updated`-Rebinding.
- [x] Automatisierte Unit- & Integrations-Tests (`tests/Unit/AdaptiveViewportTablePaginationTest.php` + bestehendes `UnifiedTablePaginationTest.php`) bestehen ohne Fehler.
- [x] Dokumentation (`docs/TECHNICAL_DOCUMENTATION.md`, `docs/en/TECHNICAL_DOCUMENTATION.md`, `docs/USER_MANUAL.md`, `docs/en/USER_MANUAL.md`, `docs/ADMIN_MANUAL.md`, `docs/en/ADMIN_MANUAL.md`, `docs/gui_guidelines.md`, `docs/roadmap.md`, `CHANGELOG.md`) synchronisiert; `php bin/verify_docs.php` (`Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) erfolgreich.
