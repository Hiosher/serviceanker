# [F-130] Flächendeckende automatische Scroll-Wiederherstellung (Haupt-Sidebar, Dokumentations-Explorer, Fach-Seitenleisten, History/Reload & Regressions-Guard)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Continual Improvement, Service Desk, Service Design, Knowledge Management
* **Verwandte Features:** [`F-023 (Ticket-Ergonomie & Seitenleiste)`](023-ticket-ergonomics-sticky-actions-and-collapsible-sidebar.md), [`F-037 (Dokumentations-Center)`](037-unified-role-based-documentation-center.md), [`F-057 (Beschaffungsakte-Seitenleiste)`](057-procurement-dossier-sidebar.md), [`F-063 (Blueprint-Designer Strukturübersicht)`](063-blueprint-designer-navigation-and-color-coding.md), [`F-078 (Ticket-Detail-Ergonomie)`](078-ticket-detail-ergonomics-sticky-sidebar-and-footer.md), [`F-111 (Einheitliches Toast-System & Scroll-Erhalt)`](111-unified-toast-notifications-and-scroll-preservation.md), [`F-115 (Einheitliches Ticket-Erfassungs-Layout)`](115-unified-ticket-create-layout.md), [`F-121 (Tabellen-Vollbildmodus)`](121-table-fullscreen-focus-mode.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Mit [`F-111`](111-unified-toast-notifications-and-scroll-preservation.md) wurde bereits eine erste automatische Scroll-Wiederherstellung für `.app-scroll-area`, `window` und `.table-responsive` bei Same-Page-`POST`-Formularen, `data-confirm` und JS-Reloads eingeführt. Im produktiven Betrieb bestanden jedoch fünf spürbare Lücken:

1. **Hauptnavigation (`.sidebar-nav`):** Wer tief in die linke Navigationsleiste scrollt (z. B. in die Bereiche CMDB, IRM oder Administration) und einen Menüpunkt anklickt, verliert beim Seitenwechsel die Scroll-Position – die Sidebar springt jedes Mal zurück an den Anfang (`scrollTop = 0`). Zudem lief `initSidebar()` bisher erst nach dem asynchronen Laden des Sprachkatalogs (`await initI18n()`), sodass Aufklappzustände und Scroll-Werte verzögert angewendet wurden.
2. **Dokumentations-Explorer (`#doc-catalog-list`):** Die Dokumentations-Seitenleiste in `/documentation` und `/documentation/admin` merkte sich bisher nur die aufgeklappten Kategorien, nicht aber die exakte Scroll-Position. Außerdem wurde sie erst nach dem dynamischen Nachladen von `admin_settings.js` initialisiert und zentrierte das aktive Dokument jedes Mal neu, statt die gewohnte Klickposition ruhig stehen zu lassen.
3. **Scrollbare Fach-Seitenleisten & Arbeitsbereiche:** Neben `.app-scroll-area` und `.table-responsive` nutzt ServiceAnker eigene `overflow-y: auto`-Scroll-Container wie `.ticket-detail-sidebar` (Ticket-Detail & -Erfassung), `.doc-viewer-scroll` (Dokumentations-Leser), `.proc-dossier-body` (Beschaffungsakte), `.bp-outline-body` (Blueprint-Strukturübersicht), `.cmdb-snapshot-list`, `.import-preview-scroll` und `.syslog-viewport`. Bei Aktionen in diesen Seitenleisten oder nach asynchronem Layout-Aufbau sprangen diese Container zurück nach oben.
4. **Browser-Reload (`F5`) & Zurück-/Vor-Navigation (`back_forward` / `data-history-back`):** Da ServiceAnker sicherheitsbedingt `Cache-Control: no-store` sendet (kein Browser-bfcache) und innerhalb von `<main class="app-scroll-area">` statt im `window` scrollt, ging bei jedem `F5`-Refresh sowie beim Zurückspringen aus einer Detailansicht in eine lange Liste die Scroll-Position verloren. Ebenso fehlte der Scroll-Erhalt beim Öffnen/Schließen serverseitiger Edit-Modals (`?edit=`/`?modal=` sowie `data-modal-close-url`).
5. **Dauerhafte Verbindlichkeit & Regressionsschutz:** Künftige Module und scrollbare Seitenbereiche benötigen eine standardisierte, deklarative Schnittstelle (`data-scroll-container`, `data-scroll-persist`, `ServiceAnker.reapplyPreservedScroll()`) sowie eine automatisierte CI-Prüfung gegen vergessene Scroll-Wiederherstellung bei `window.location.reload()` oder fehlerhafte Initialisierungsreihenfolge.

### User Stories
* **Als Administrator, Bearbeiter oder Revisor** möchte ich, dass die linke Hauptnavigation beim Klick auf einen weit unten liegenden Menüpunkt ruhig an genau meiner Scroll-Position bleibt, ohne bei jedem Seitenwechsel nach oben zu springen – und dass bei Sprüngen von außen (z. B. Schnellsuche, Quick-Link, Startseiten-Kachel) der neue aktive Menüpunkt automatisch ins Blickfeld gerückt wird.
* **Als Nutzer des Dokumentations-Centers** möchte ich beim Blättern zwischen Dokumenten meine exakte Scroll-Position im Dokumentations-Explorer behalten, ohne dass das Einklappen der Sidebar oder eine aktive Suche den gespeicherten Stand überschreibt.
* **Als Bearbeiter in Ticket-, Beschaffungs-, Blueprint- und Tabellenansichten** möchte ich, dass auch scrollbare Seitenleisten (`.ticket-detail-sidebar`, `.proc-dossier-body`, `.bp-outline-body`, `.doc-viewer-scroll` usw.), serverseitige Edit-Modals (`?edit=`/`data-modal-close-url`), Browser-Reloads (`F5`) sowie Browser-Zurück (`back_forward` / `data-history-back`) meine Arbeitsposition automatisch erhalten.
* **Als Entwickler / Reviewer** möchte ich eine verbindliche Architektur- und GUI-Regel („wo sinnvoll und möglich immer automatische Scroll-Wiederherstellung einsetzen“) samt deklarativen Attributen und automatisiertem CI-Guard in `bin/verify_docs.php`.

---

## 2. Rollen & Berechtigungen (RBAC)

Reines Frontend-, Layout- und Architektur-Feature ohne neue oder geänderte RBAC-Berechtigungen. Es wirkt einheitlich für alle authentifizierten Rollen sowie Gastseiten (soweit entsprechende Container vorhanden sind).

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Automatische Scroll-Wiederherstellung in Haupt-Sidebar, Dokumentations-Explorer, Admin-Modals & allen Fach-Seitenleisten | – |
| **Teamlead / Agent / Asset Manager** | Automatische Scroll-Wiederherstellung in Haupt-Sidebar, Ticket-/Beschaffungs-/CMDB-Seitenleisten, Listen & History/Reload | – |
| **Approver / Requester** | Automatische Scroll-Wiederherstellung in Haupt-Sidebar, Dokumentations-Explorer, Formularen & Listen | – |
| **Revisor** | Vollständig nutzbar im Read-Only-Modus (rein clientseitiges `sessionStorage`/`localStorage`) | – |

---

## 3. Datenbank-Design & Migrationen

**Keine Datenbank-Migration erforderlich.** Sämtliche Scroll-Zustände verbleiben kurzlebig und lokal im Browser (`sessionStorage`, ohne Server-Persistenz und ohne Fachinhalte).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Keine Änderungen an PHP-Enums, Models, DTOs oder Repositories erforderlich.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Keine Änderungen an PHP-Services, Transaktionen oder Audit-Logs erforderlich.

---

## 6. Controller, Views & Frontend-Module

### 6.1 Dreistufige Scroll-Architektur (`public/assets/js/modules/scroll_restoration.js` + Fassade `scroll_preservation.js`)
Um Browser-Cache-Konflikte mit bereits gecachten älteren ES6-Submodulen (`sidebar.js`, `scroll_preservation.js`) bei Bestands-Installationen zuverlässig auszuschließen, liegt die gesamte F-130-Engine im eigenständigen Modul `public/assets/js/modules/scroll_restoration.js`, während `scroll_preservation.js` rückwärtskompatibel re-exportiert und `public/.htaccess`, `docker/apache-security.conf` sowie `public/web.config` statische `.js`/`.mjs`/`.css`-Dateien per `Cache-Control: no-cache` (`If-Modified-Since` / `304 Not Modified`) stets aktuell halten.
1. **Stufe 1 – Expliziter Same-Page-Aktions-Erhalt (`serviceanker:scroll-restore:v1`, Einmal-Verbrauch, TTL 15 s):**
   * Erfasst neben `.app-scroll-area`, `window` und `.table-responsive` nun durchgängig alle fachlichen Scroll-Bereiche über `SAME_PAGE_SCROLL_REGION_SELECTOR`: `.ticket-detail-sidebar`, `.doc-viewer-scroll`, `.proc-dossier-body`, `.bp-outline-body`, `.cmdb-snapshot-list`, `.import-preview-scroll`, `.adm-set-techdoc-viewer`, `.syslog-viewport` sowie generisch `[data-scroll-container]` (Opt-out via `data-scroll-ignore="true"`).
   * Auslöser: `POST`-Formulare, `[data-scroll-preserve="true"]`, bestätigte `data-confirm`-Aktionen, `[data-reload-page]`, alle programmatischen `window.location.reload()`-Stellen, serverseitiges Modal-Schließen (`data-modal-close-url` in `forms.js`) sowie Links auf dieselbe normalisierte URL mit geänderten temporären Dialog-Parametern (`?edit=` / `?modal=`).
   * **Dynamische Nach-Wiederherstellung (`reapplyPreservedScroll(targetEl = null)` / `ServiceAnker.reapplyPreservedScroll`):** Hält den zuletzt wiederhergestellten Zustand für 4 s im Speicher, sodass asynchron geladene Module (`tickets.js`, `procurement.js`, `procurement_blueprint_designer.js`, `table_viewport.js`) nach dem Berechnen dynamischer Höhen, Einblenden der Beschaffungsakte, Rendern der Blueprint-Outline oder Wiederherstellen des Tabellen-Vollbildmodus die exakte Position verlustfrei nachziehen können – ohne jemals gegen bereits erfolgte manuelle Nutzer-Scrollbewegungen anzukämpfen (`userScrolledContainers`-Schutz).
2. **Stufe 2 – History- & Browser-Reload-Speicher (`serviceanker:scroll-history:v1`, LRU max. 25 URLs, TTL 30 Min.):**
   * Sichert beim Verlassen der Seite (`pagehide`, sofern kein `data-scroll-reset="true"` aktiv war) den Scroll-Zustand je normalisiertem `urlKey`.
   * Stellt automatisch **ausschließlich** bei `reload` (`F5` / Browser-Aktualisieren) sowie `back_forward` (Browser-Zurück/-Vor & `data-history-back`) wieder her, sofern kein höherpriorer Aktions-Eintrag und kein `#hash`-Anker vorliegen. Normale Link-Navigation (`navigate`) startet weiterhin regulär am Seitenanfang.
3. **Stufe 3 – Seitenübergreifende Navigations-Sidebars (Zero-Jump, synchron vor `await initI18n()`):**
   * **Hauptnavigation (`public/assets/js/modules/sidebar.js`):** Neue synchrone Früh-Initialisierung `restoreSidebarStateEarly()` läuft in `app.js` unmittelbar neben `initScrollPreservation()` **vor** `await initI18n()`. Stellt Desktop-Collapsed-Zustand, `<details class="nav-group">`-Zustände und `.sidebar-nav`-`scrollTop` getrennt nach Modus (`expanded` vs. `collapsed` Icon-Rail) aus `sessionStorage` (`serviceanker:sidebar-scroll:v1`) wieder her. Ein Active-Link-Sichtbarkeitsschutz rückt `.nav-link.active` (bzw. das aktive Gruppen-Icon im Collapsed-Modus) nur dann ins Sichtfeld, wenn die Sidebar neu initialisiert wird oder das Ziel von außerhalb gewechselt wurde und außerhalb des sichtbaren Ausschnitts liegt. Beim Wechsel zwischen eingeklappter und ausgeklappter Sidebar bleibt der jeweils andere Scroll-Stand erhalten.
   * **Dokumentations-Explorer (`scroll_preservation.js` + `admin_settings.js`):** `restoreDocExplorerSidebarEarly()` läuft synchron innerhalb von `initScrollPreservation()` **vor** `await initI18n()` (und vor dem dynamischen Nachladen von `admin_settings.js`). Stellt Collapse-Zustand (`sa_doc_sidebar_collapsed_v1`), Kategorie-Zustände (`sa_doc_cats_v1_${catalogMode}`) und `#doc-catalog-list`-`scrollTop` (`serviceanker:doc-sidebar-scroll:v1:${scope}:${catalogMode}`) flackerfrei wieder her. Aktive Live-Suche (`#doc-filter-input`) und eingeklappte Sidebar überschreiben den gespeicherten Scroll-Stand nicht; bei Sprüngen über In-Dokument-Links, Rollen-Gegenstück-Wechsel oder Footer-Changelog wird das aktive Dokument nur dann ins Blickfeld gerückt, wenn es außerhalb des sichtbaren Bereichs liegt.
   * **Generische deklarative Seitenleisten (`[data-scroll-persist]`):** Künftige dauerhafte Navigations-Sidebars können per `data-scroll-persist="<key>"` (optional `data-scroll-active-selector`) ohne eigenen JS-Code in denselben Zero-Jump-Mechanismus eingebunden werden.

### 6.2 Verbindliche Richtlinie & Automatisierter Regressions-Guard
* **Dokumentations- & Regel-Verankerung:** Erweiterung von `docs/gui_guidelines.md` (§ 5.9.3 & § 7.3), `AGENTS.md`, `GEMINI.md`, `docs/TECHNICAL_DOCUMENTATION.md`, `docs/en/TECHNICAL_DOCUMENTATION.md`, `docs/USER_MANUAL.md` und `docs/en/USER_MANUAL.md`.
* **Automatisierte CI-Prüfung (`bin/verify_docs.php` & `DocumentationIntegrityTest`):**
  * Prüft über **alle** JS-Dateien unter `public/assets/js/`, dass jeder `window.location.reload()`-Aufruf von `preserveScroll` abgesichert ist.
  * Prüft, dass `app.js` sowohl `initScrollPreservation()` als auch `restoreSidebarStateEarly()` synchron **vor** `await initI18n()` aufruft.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Keine Änderungen an Authentifizierung, Autorisierung, Middleware oder Session-Sicherheit; `Cache-Control: no-store` bleibt unverändert aktiv.
- [x] **Vertrauliche Service-Center & 4AP:** Nicht betroffen; `sessionStorage` speichert ausschließlich numerische Pixel-Koordinaten sowie relative URL-Pfad-/Query-Schlüssel im jeweiligen Browser-Tab (werden beim Schließen des Tabs automatisch verworfen; keinerlei Ticket-/Fachinhalte oder Secrets).
- [x] **SSRF, Secrets & Anti-Credential-Rebinding:** Keine Netzwerk- oder Backend-Änderungen.
- [x] **Uploads, Downloads & XSS:** Strikte CSP (`script-src 'self'`, keine `<script>`/`<style>`/`on*=` in Views), keinerlei `innerHTML`-Verwendung im Scroll-Modul; Same-Origin-URL-Validierung bei transienten Link-Prüfungen und `data-modal-close-url`.

---

## 8. Abnahmekriterien & Testfälle

- [x] Haupt-Sidebar (`.sidebar-nav`) erhält Scroll-Position über Seitenwechsel, Reloads und Modus-Wechsel (ausgeklappt ↔ Icon-Rail) synchron vor `await initI18n()` ohne sichtbares Springen; bei Sprüngen von außen wird ein außerhalb liegender aktiver Menüpunkt ins Sichtfeld gerückt.
- [x] Dokumentations-Explorer (`#doc-catalog-list`) erhält Scroll-Position über Dokumentwechsel und Reloads synchron vor `await initI18n()` ohne Springen; Filterung und Einklappen überschreiben die Position nicht; von außen geöffnete Dokumente werden bei Bedarf sichtbar gescrollt.
- [x] Alle relevanten seiteninternen Scroll-Container (`.app-scroll-area`, `window`, `.table-responsive`, `.ticket-detail-sidebar`, `.doc-viewer-scroll`, `.proc-dossier-body`, `.bp-outline-body`, `.cmdb-snapshot-list`, `.import-preview-scroll`, `.adm-set-techdoc-viewer`, `.syslog-viewport`, `[data-scroll-container]`) werden bei Same-Page-Aktionen, `data-modal-close-url`, `?edit=`/`?modal=`-Links, `F5`-Reload und Browser-Zurück (`back_forward`) erhalten und nach asynchronem Layout-Aufbau (`reapplyPreservedScroll()`) sauber nachgezogen.
- [x] `bin/verify_docs.php` und `DocumentationIntegrityTest` erzwingen regressionsfrei `preserveScroll` für alle `window.location.reload()`-Aufrufe in `public/assets/js/` sowie die synchrone Zero-Jump-Startreihenfolge in `app.js`.
- [x] Neue Unit-Test-Suite `tests/Unit/UniversalScrollPreservationTest.php` sowie bestehende `UnifiedToastAndScrollPreservationTest.php`, `php bin/verify_docs.php` (`Alle 15 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) laufen fehlerfrei durch.
