# [F-121] Tabellen-Vollbildmodus (App-interner Fokusmodus mit dynamischem Auto, AJAX-Blättern & aufklappbarer Filterleiste)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Continual Improvement, Service Desk, Incident Management, Problem Management, Change Enablement, Service Configuration Management (SACM / CMDB), Identity & Access Governance (IRM), Information Security Management
* **Verwandte Features:** F-074, F-076, F-101, F-102, F-111

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Mit `F-101` (einheitliche serverseitige Paginierung) und `F-102` (Viewport-Tabellenrahmen & `Auto`-Standardmodus) passen sich Einzel-Tabellen-Views auf Desktop-Monitoren automatisch an die verbleibende Bildschirmhöhe unterhalb von Topbar, Toolbar, KPI-Karten und Filterleiste an. In der täglichen Praxis entstehen dennoch ergonomische Engpässe:
1. **Wahl größerer fester Seitengrößen (`25 / 50 / 100`):** Anwender, die bewusst mehr Zeilen auf einmal überblicken, vergleichen oder per Sammelaktion bearbeiten möchten, sehen innerhalb des regulären Seiten-Layouts oft nur ein schmales Tabellenfenster unterhalb von KPIs und Filtern und müssen häufig innerhalb dieses kleinen Fensters scrollen.
2. **Kleine Displays & Mehr-Tabellen-Ansichten:** Auf 13"-Laptops (`< 700 px` Viewport-Höhe), Tablets sowie in Gruppe-C-Datentabellen (`/admin/mail`, `/admin/csat`, `/vulnerabilities/reports`, CI-SBOM-Tabelle in `/cmdb/{id}`) greift der Desktop-Viewport-Rahmen aus `F-102` nicht – die Tabelle scrollt dort über die gesamte Seite, sodass Tabellenkopf (`<thead>`) und Paginierungsleiste aus dem Sichtfeld wandern.

Dieses Feature ergänzt alle paginierten Datentabellen um einen **app-internen Tabellen-Vollbildmodus (Fokusmodus)** direkt in der Paginierungsleiste (`.table-pagination-bar`), der jede Datentabelle auf ein leicht eingerücktes Vollbild-Overlay (`12 px` Außenabstand, abgerundete Ecken, abgedunkelter Backdrop) maximiert – mit permanent sichtbarem Tabellenkopf, internem Scrollen, kompakter Vollbild-Kopfzeile, ein-/ausklappbarer Filterleiste, flackerfreiem AJAX-Blättern, dynamischer `Auto`-Neuberechnung (ohne Überschreiben des Normalmodus-Cookies) sowie Tab-lokaler Sitzungs-Persistenz.

### User Stories
* **Als Bearbeiter / Agent / Asset- oder Change-Manager** möchte ich jede paginierte Datentabelle direkt über einen Button in der Paginierungsleiste in den Vollbildmodus erweitern, um bei `25`, `50` oder `100` Zeilen (oder vielen Spalten) den gesamten Bildschirm für die Tabelle zu nutzen, ohne dass die Seite statt der Tabelle scrollt.
* **Als Power-User im `Auto`-Modus** möchte ich, dass `Auto` beim Öffnen des Vollbilds die deutlich größere Fläche automatisch ausmisst und mehr Zeilen flackerfrei nachlädt, ohne meine gespeicherte Normalmodus-Zeilenanzahl (`sa_vp_rows`) zu überschreiben.
* **Als Teamlead / Prüfer** möchte ich im Vollbildmodus flackerfrei blättern, Seitengrößen (`Auto / 25 / 50 / 100`) umschalten, bei Bedarf die Filterleiste aufklappen und Einträge öffnen können, sodass ich beim Zurückkehren (Browser-Zurück oder Filter-Submit) nahtlos im Vollbild weiterarbeiten kann.
* **Als Laptop- oder Tablet-Anwender** möchte ich den Tabellen-Vollbildmodus auf allen Bildschirmgrößen (auch `< 700 px` Höhe bzw. `< 993 px` Breite) nutzen und jederzeit sauber per Button oder `Esc` (nach vorrangigem Schließen offener Modals/Popovers) beenden können.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden **keine neuen Permission-Slugs** eingeführt. Der Vollbildmodus arbeitet rein darstellungsseitig auf den bereits autorisierten Tabellen-Views und nutzt für AJAX-Seitenwechsel ausschließlich die bestehenden, durch `AuthMiddleware::can:*`, `module:*` und `RevisorReadOnlyMiddleware` geschützten `GET`-Routen.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Tabellen-Vollbildmodus in allen freigegebenen Admin- & Fachlisten (u. a. `/admin/users`, `/admin/mail`, `/admin/csat`, `/audit`) | – |
| **Teamlead / Agent / Asset Manager** | Tabellen-Vollbildmodus in allen operativen Fach-, CMDB-/SBOM-, IRM- und Schwachstellen-Tabellen unter Wahrung vertraulicher Service-Center | – |
| **Approver / Requester** | Tabellen-Vollbildmodus in freigegebenen Eigenlisten (z. B. `/tickets`, `/changes`, `/app-procurement`) | – |
| **Revisor** | Vollständig nutzbar im Read-Only-Modus (rein lesende `GET`-Requests + Tab-lokales `sessionStorage`, kein DB-Write) | – |

---

## 3. Datenbank-Design & Migrationen

**Keine Datenbank-Migration erforderlich.**

**Architekturbegründung (`sessionStorage` statt Datenbank / Cookie):**
Der aktive Vollbildzustand ist ein temporärer, Tab- und Ansicht-spezifischer Arbeitsmodus. Die Speicherung erfolgt in `window.sessionStorage` unter dem Schlüssel `serviceanker:table_fullscreen` als kompakte JSON-Zuordnung (`pathname → fsKey`, begrenzt auf max. 32 Einträge, strikt sanitizierte Schlüssel `^[a-z0-9_-]{1,64}$`):
* **Überlebt Filter-Submits & Detail-Zurück-Navigation:** Beim Absenden eines Filters im Vollbild oder beim Öffnen eines Datensatzes (z. B. Ticket/CI) mit anschließender Browser-Zurück-Navigation wird der Vollbildmodus für dieselbe Listen-Route automatisch wiederhergestellt.
* **Saubere Isolation:** Beim Wechsel auf andere Listen, beim Schließen des Tabs oder nach explizitem Beenden (Button / `Esc`) ist der Normalmodus aktiv.
* **Cookie-Trennung (`sa_vp_rows`):** Während des Vollbildmodus wird das gerätelokale `Auto`-Cookie `sa_vp_rows` aus `F-102` **nicht** überschrieben, damit der Normalmodus beim Beenden unmittelbar seine ursprüngliche Zeilenanzahl beibehält.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, `readonly class` DTOs, volle Rückwärtskompatibilität zu `F-101` und `F-102`):

* **Erweiterung `App\DTOs\PaginationDto` (`readonly class`):**
  * Neues optionales Property `public bool $fullscreenEnabled = true` (Standard `true`, in `fromRequest()`, `create()` und `paginateArray()` durchgereicht).
  * Neue deterministische Methode `fullscreenKey(): string`:
    * Liefert eine strikt auf `^[a-z0-9_-]{1,64}$` sanitizierte, pro Seite eindeutige Tabellenkennung (Priorität: `viewportKey` → `fragment` → normalisierter `basePath` inkl. `pageParam` bei abweichendem Parameter wie `sbom_page`).
* **Icons (`App\Core\IconHelper`):**
  * Registrierung zweier neuer Lucide-/Feather-kompatibler Vektor-Icons (`24×24`): `maximize-2` (Vollbild öffnen) und `minimize-2` (Vollbild beenden).
* **Repositories (`App\Repositories\*`):**
  * Keine Änderungen erforderlich; alle paginierten Abfragen arbeiten bereits Multi-DBMS-portabel (`QueryNormalizer`) mit beliebigen geklemmten `$limit`/`$offset`-Parametern.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Betroffene Services:** Keine neuen Services und keine Änderungen an Geschäftslogik oder Transaktionsgrenzen.
* **Revisionssicherheit:** Ausschließlich lesende `GET`-Operationen; keine Mutationen auf fachlichen Tabellen oder `audit_logs`. Sämtliche `allowedServiceCenterIds`-Mandantengrenzen greifen identisch bei AJAX-Paginierungsanfragen.

---

## 6. Controller, Views, CSS & Frontend (ES6-Modul)

### 6.1 Geltungsbereich & Controller-Anpassung
* **Aktiviert auf allen paginierten Datentabellen:**
  * Alle 25 `F-102`-Einzeltabellen (Gruppe A & bedingte Gruppe B).
  * Alle Gruppe-C-Datentabellen: `/admin/mail` (Warteschlange & E-Mail-Eingang, sauber gekapselter Tabellen-Container in `views/admin/mail/index.php`), `/admin/csat` (`views/admin/csat/index.php`), alle 5 Tabellen auf `/vulnerabilities/reports` (`views/vulnerabilities/reports.php`) sowie die paginierte SBOM-Komponententabelle auf der CI-Detailseite (`views/cmdb/show.php`).
* **Explizit ausgenommen:**
  * `/kb` (`KnowledgeBaseController::index`, `views/kb/index.php`): setzt `fullscreenEnabled: false`, da dort ein Artikel-Karten-Grid und keine Datentabelle gerendert wird.

### 6.2 Zentrales View-Partial (`views/partials/pagination.php`) & i18n
* `.table-pagination-bar` trägt deklarative Metadaten (`data-table-pagination-bar="true"`, `data-fs-key`, `data-fs-total`).
* Direkt neben der Seitengrößen-Auswahl (`Auto / 25 / 50 / 100`) rendert ein kompakter, barrierefreier Toggle-Button (`[data-table-fullscreen-toggle="true"]`, `aria-pressed="false"`) mit beiden Icon-Varianten (`maximize-2` / `minimize-2`, Umschaltung rein via CSS ohne Roh-SVG-Konstruktion im JS).
* **0-Treffer-Stabilität im Vollbild:** `views/partials/pagination.php` bleibt bei `0` Treffern rückwärtskompatibel leer; sämtliche Vollbild-Tabellen tragen containerseitige Marker (`data-table-viewport="true"` bzw. `data-table-fullscreen-card="true"` + `data-fs-key`), sodass der Vollbildmodus inkl. Kopfzeile, Filter-Toggle und Beenden-Button auch nach einer Filterung mit `0` Treffern erhalten bleibt.
* **Internationalisierung (`F-074`, 100 % DE↔EN-Parität):**
  * Serverseitige Keys in `lang/{de,en}/common.php` unter `pagination.*`: `fullscreen_enter`, `fullscreen_exit`, `fullscreen_enter_title`, `fullscreen_exit_title`, `fullscreen_enter_aria`, `fullscreen_exit_aria`.
  * Clientseitige Keys in `lang/{de,en}/js.php` unter `table_fullscreen.*`: `enter`, `exit`, `enter_title`, `exit_title`, `filter_btn`, `filter_btn_active`, `filter_toggle_aria`, `items_count`, `items_count_one`, `esc_hint`, `dialog_aria`, `loading_failed`.

### 6.3 CSS-Architektur (`public/assets/css/components.css`)
Konform zu `docs/gui_guidelines.md` (keine `#hex`-Literale, ausschließlich Design-Tokens, volle Dark-Mode-, Corporate-Design- & Druck-Kompatibilität):
* **Backdrop (`.table-fullscreen-backdrop`):** `position: fixed; inset: 0; z-index: 790;` mit halbtransparentem abgedunkeltem Hintergrund + subtiler Unschärfe (Klick auf den Backdrop schließt das Vollbild bewusst **nicht**).
* **Vollbild-Overlay (`.is-table-fullscreen`):** `position: fixed; inset: 12px; z-index: 800;` (auf schmalen Bildschirmen `<= 640px`: `inset: 6px`), abgerundete Ecken (`var(--radius-lg)`), Rahmen & Schatten, `display: flex; flex-direction: column; overflow: hidden;` – aktiv auf **allen Bildschirmgrößen** (unabhängig vom `993×700 px`-Breakpoint aus `F-102`).
* **Layering-Garantie:** `z-index: 800` liegt oberhalb von Topbar (`50`), Sidebar (`100`) und Sidebar-Flyout (`250`), aber strikt unterhalb von Modals (`1000+`), Spalten-Filter-Popovers (`1200`), Spotlight-Suche (`1500`) und Toast-Stack (`2000`/`9999`).
* **Interne Struktur im Vollbild:**
  * Kompakte `.table-fullscreen-header`-Leiste (`flex-shrink: 0`) mit Titel, Live-Treffer-Badge, optionalem Filter-Toggle-Button und „Vollbild beenden“-Button inkl. `<kbd>Esc</kbd>`.
  * Einklappbarer `.table-fullscreen-filter-drawer` (`display: none`, geöffnet `.is-open` mit `flex-shrink: 0` und maximaler Scroll-Höhe bei sehr vielen Filterfeldern).
  * Tabellenbereich (`.table-responsive`) als `flex: 1 1 0%; min-height: 0; overflow: auto;` mit Sticky `<thead>` (`position: sticky; top: 0; z-index: 2;`) und fixierter `.table-pagination-bar` am unteren Rand.
  * Bestehende Zeilenhöhen und Typografie bleiben unverändert (kein zusätzlicher Kompaktdichte-Schalter); Page-Toolbar-Aktionen (`+ Neu` etc.) bleiben außerhalb des Vollbilds.
  * Unter `@media print` wird das Vollbild-Overlay neutralisiert, sodass Tabellen normal drucken.

### 6.4 Frontend-Architektur (`public/assets/js/modules/table_viewport.js` & `public/assets/js/app.js`)
Bedarfsgesteuert über `public/assets/js/app.js` geladen, sobald `[data-table-viewport="true"]`, `[data-table-fullscreen-toggle="true"]` oder `[data-table-fullscreen-anchor="true"]` im DOM vorhanden ist:
1. **Vollbild-Lifecycle & Filter-Reparenting:**
   * Aktiviert `.is-table-fullscreen` direkt auf der realen Tabellen-Card (keine DOM-Klone → alle Event-Listener, Bulk-Checkboxen, Spalten-Filter-Popovers und `SearchableSelect`-Instanzen bleiben vollständig erhalten).
   * Ermittelt optional den zugehörigen Filter-Container (vorhergehende `.filter-card` im selben Container bzw. `.ticket-toolbar-search` auf `/tickets`), verschiebt den echten DOM-Knoten über einen Platzhalter in den eingeklappten `.table-fullscreen-filter-drawer`, berechnet live die Anzahl aktiv gesetzter Filterfelder (`Filter (N)`) und setzt den Knoten beim Beenden exakt an seine Ursprungsposition zurück.
2. **Hierarchisches `Esc`-Beenden & Fokus-Rückführung:**
   * `Escape` prüft vorab auf geöffnete höherrangige Overlays (Modals, Dialoge, Spalten-Filter-Popovers, Dropdowns, `SearchableSelect`-Listen, Spotlight-Suche). Nur wenn kein solches Overlay offen ist, wird das Vollbild beendet und der Fokus barrierefrei auf den auslösenden Vollbild-Button zurückgesetzt.
3. **Dynamisches `Auto` ohne Cookie-Überschreibung:**
   * Im Vollbild ignoriert `table_viewport.js` den `993×700 px`-Desktop-Filter sowie `.is-viewport-fallback`, berechnet die optimalen Zeilen für die größere Vollbild-Fläche und lädt sie im aktiven `Auto`-Modus flackerfrei per `vp_rows` nach, **ohne** `sa_vp_rows` im Cookie zu überschreiben.
   * Beim Beenden des Vollbilds kalibriert `Auto` unmittelbar auf die Normalmodus-Höhe zurück (bzw. stellt auf kleinen Bildschirmen `< 993×700 px` die vorherige `Auto`-Zeilenanzahl wieder her).
4. **Flackerfreies AJAX-Blättern & Seitengrößenwechsel im Vollbild:**
   * Klicks auf Paginierungs- und Seitengrößen-Links (`Auto / 25 / 50 / 100`, Seitenzahlen, Zurück/Weiter) innerhalb einer Vollbild-Tabelle (ohne Modifier-Tasten) werden per Same-Origin-`fetch()` + `AbortController` + sicherem `DOMParser`-Knotentausch (`<tbody>`, `.table-pagination-bar`, `[data-vp-sync]`, `data-vp-*`, Treffer-Badge sowie verstecktes `per_page`-Feld im Filterformular) verarbeitet.
   * Aktualisiert die Browser-Historie via `history.pushState` (inkl. `popstate`-Handler für Browser-Zurück/Vorwärts innerhalb der Paginierung) und feuert `serviceanker:table-updated`.
   * Session-Ablauf-Redirects oder HTTP-Fehler fallen sauber auf reguläre Top-Level-Navigation zurück.
5. **Tab-lokale Persistenz (`sessionStorage`):**
   * Speichert `pathname → fsKey` beim Öffnen, löscht den Eintrag beim expliziten Beenden (`Button` / `Esc`) und stellt das Vollbild nach Filter-Submits sowie beim Zurückkehren per Browser-Zurück von Detailseiten (inkl. `pageshow` / bfcache) nahtlos wieder her.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Keine neuen Routen oder API-Endpunkte; AJAX-Blättern nutzt ausschließlich bestehende, geschützte Same-Origin-`GET`-Routen; Session-Timeout-Redirects werden als Top-Level-Navigation zum Login weitergereicht.
- [x] **Vertrauliche Service-Center:** Serverseitige `allowedServiceCenterIds`-Isolation greift unverändert bei jedem `fetch()`-Aufruf und jeder Zählung.
- [x] **XSS-, Open-Redirect- & CSP-Konformität:** Striktes `script-src 'self'` ohne Inline-Skripte/Inline-Styles, keine `innerHTML`-Zuweisung fremder Fragmente (ausschließlich `DOMParser` + `document.importNode` bzw. `textContent`), strikte Same-Origin- & Same-Pathname-Prüfung vor `fetch()`, `safe_href()` auf allen Paginierungslinks.
- [x] **Datenschutz & Storage-Härtung:** `sessionStorage` speichert ausschließlich technische, nicht-personenbezogene Tabellenschlüssel (`^[a-z0-9_-]{1,64}$`, max. 32 Einträge, `try/catch`-geschützt) und wird beim Schließen des Browser-Tabs automatisch verworfen.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen geänderten PHP-Dateien (`PaginationDto`, `IconHelper`, `KnowledgeBaseController`, `views/partials/pagination.php`).
- [x] `PaginationDto` deckt `fullscreenEnabled` (Standard `true`, `false` für `/kb`) und deterministisches, sanitiziertes `fullscreenKey()` vollständig ab.
- [x] `IconHelper` stellt `maximize-2` und `minimize-2` als gültige SVGs bereit; `views/partials/pagination.php` rendert den Vollbild-Button sowie die deklarativen Metadaten barrierefrei und XSS-sicher (bei 0 Treffern rückwärtskompatibel leer, 0-Treffer-Erhalt über Container-Marker `data-table-fullscreen-card`).
- [x] `views/admin/mail/index.php` kapselt die paginierte Queue-/Ingest-Tabelle sauber für den Vollbildmodus inkl. vorgelagerter `.filter-card`; `/kb` rendert keinen Vollbild-Button.
- [x] `public/assets/css/components.css` und `public/assets/js/modules/table_viewport.js` erfüllen sämtliche GUI-, CSP-, Layering- (`z-index: 800`), `Esc`-Hierarchie-, Cookie-Isolations-, AJAX-Swap-, Filter-Drawer- und `sessionStorage`-Anforderungen.
- [x] Neue Testsuite `tests/Unit/TableFullscreenModeTest.php` (105 Assertions) sowie bestehende `UnifiedTablePaginationTest.php` und `AdaptiveViewportTablePaginationTest.php` bestehen ohne Fehler.
- [x] Dokumentation (`TECHNICAL_DOCUMENTATION.md`, `en/TECHNICAL_DOCUMENTATION.md`, `USER_MANUAL.md`, `en/USER_MANUAL.md`, `ADMIN_MANUAL.md`, `en/ADMIN_MANUAL.md`, `gui_guidelines.md`, `roadmap.md`, `FolderTree.md`, `CHANGELOG.md`) synchronisiert; `php bin/verify_docs.php` (`Alle 15 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) erfolgreich.
