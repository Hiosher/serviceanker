# [F-111] Einheitliches Toast-Benachrichtigungssystem & automatische Scroll-Wiederherstellung

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Continual Improvement, Service Desk, Service Design
* **Verwandte Features:** [`F-041 (Modales Dialog- & Toast-System)`](041-unified-modal-and-toast-system.md), [`F-066 (Hybrides Fehler-Modal)`](066-hybrid-error-modal-and-layout-error-page.md), [`F-069 (Einheitliches View-Layout)`](069-unified-view-layout-and-filter-standards.md), [`F-074 (Internationalisierung)`](074-internationalization-and-multilingual-support.md), [`F-093 (ITSM-Kern-UX & Barrierefreiheit)`](093-itsm-core-ux-accessibility-and-css-remediation.md), [`F-102 (Viewport-Tabellenrahmen)`](102-adaptive-viewport-table-pagination.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
In ServiceAnker existierten bislang zwei getrennte visuelle Orte für transiente Aktions-Rückmeldungen (Erfolg, Information, Warnung, Fehler):
1. **Unterhalb der Topbar:** Über 900 serverseitige `Session::flash()`-Meldungen wurden über `views/partials/flash_messages.php` als `.flash-stack`-Banner ganz oben im scrollbaren Arbeitsbereich (`.app-content` innerhalb von `.app-scroll-area`) sowie im Gast-Layout (`views/layouts/guest.php`) gerendert.
2. **Rechts unten:** Clientseitige/asynchrone Meldungen erschienen über `ServiceAnker.toast` (`public/assets/js/modules/modal.js`) als schwebender Toast-Stack (`.sa-toast-container`) mit pauschalem 3,5-Sekunden-Auto-Dismiss – auch für Fehlermeldungen.

Diese Zweiteilung verursachte zwei konkrete Usability-Probleme:
* Anwender mussten Meldungen an zwei unterschiedlichen Stellen der Oberfläche suchen.
* Wer in einer längeren Ansicht (z. B. Ticket-Detail, Anwendungsbeschaffung, CMDB-CI, Admin-Einstellungen oder breiten Tabellen) nach unten oder horizontal gescrollt hatte und eine Aktion per Formular oder `data-confirm` auslöste, wurde beim anschließenden POST→Redirect→GET-Reload wieder an den Seitenanfang (`scrollTop = 0`) zurückgeworfen – und musste manuell zurückscrollen. Zudem wären Meldungen am Seitenanfang bei erhaltener Scroll-Position nicht sichtbar gewesen.
* Zusätzlich bestand im `ExternalCmdbController` ein Altlast-Fehler (Aufruf eines nicht existierenden `Session::setFlash()` sowie ungenutztes Konsumieren über `Session::getFlash()`), wodurch Rückmeldungen dort verschluckt wurden.

### User Stories
* **Als Anwender (Melder, Bearbeiter, Administrator, Revisor)** möchte ich sämtliche Aktions-Rückmeldungen (Erfolg, Info, Warnung, Fehler) – unabhängig davon, ob sie serverseitig oder clientseitig ausgelöst werden und ob ich in der App oder auf einer Anmeldeseite bin – stets an exakt derselben Stelle (unten rechts) sehen.
* **Als Anwender** möchte ich, dass Erfolgsmeldungen und Hinweise nach kurzer Zeit dezent von selbst verschwinden (mit Pause beim Hovern/Fokussieren), während Fehlermeldungen so lange sichtbar bleiben, bis ich sie bewusst schließe.
* **Als Bearbeiter oder Administrator** möchte ich nach dem Ausführen einer Aktion in einer weit nach unten (oder in Tabellen horizontal) gescrollten Ansicht direkt an meiner Arbeitsposition bleiben, statt bei jedem Reload an den Seitenanfang geworfen zu werden.
* **Als Entwickler / Reviewer** möchte ich eine verbindliche Vorgabe in `docs/gui_guidelines.md` sowie automatisierte Prüfungen in `bin/verify_docs.php`, damit zukünftige Features ausnahmslos das einheitliche Toast-Benachrichtigungssystem nutzen.

---

## 2. Rollen & Berechtigungen (RBAC)

Reines Frontend-, Layout- und Architektur-Feature ohne neue oder geänderte Berechtigungen. Es gilt unverändert für alle authentifizierten Rollen sowie Gast-/Anmeldeseiten (`views/layouts/guest.php`).

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Einheitliche Toasts & Scroll-Wiederherstellung in allen Ansichten | – |
| **Teamlead** | Einheitliche Toasts & Scroll-Wiederherstellung in allen Ansichten | – |
| **Agent** | Einheitliche Toasts & Scroll-Wiederherstellung in allen Ansichten | – |
| **Approver** | Einheitliche Toasts & Scroll-Wiederherstellung in allen Ansichten | – |
| **Requester** | Einheitliche Toasts & Scroll-Wiederherstellung im Melder-Portal & Auth | – |
| **Revisor** | Einheitliche Toasts & Scroll-Wiederherstellung im Lesezugriff | – |

---

## 3. Datenbank-Design & Migrationen

Keine Datenbank-Änderungen oder SQL-Migrationen erforderlich. Alle bestehenden Flash-Meldungen laufen weiterhin über `App\Core\Session::flash()` in der PHP-Session; Scroll-Positionen werden kurzlebig und ausschließlich clientseitig in `sessionStorage` gehalten.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Keine neuen Enums, Models, DTOs oder Repositories erforderlich.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Keine Änderungen an Services, Transaktionen oder Audit-Trail-Logik.

---

## 6. Controller, Views & Frontend-Module

### 6.1 Abgrenzung des einheitlichen Toast-Systems
* **Einheitlich im Toast-System (unten rechts):**
  * Sämtliche serverseitigen `Session::flash('success'|'info'|'warning'|'error'|'danger', ...)`-Meldungen (App-Layout `views/layouts/app.php` und Gast-/Login-Layout `views/layouts/guest.php`).
  * Sämtliche clientseitigen `ServiceAnker.toast(...)` / `toast.{success,info,warning,error}`-Aufrufe.
* **Bewusst außerhalb des Toast-Systems (im Fachkontext / Modal):**
  * Dauerhafte oder zustandsgebundene Kontext-Banner (Wartungsmodus, Systemstatus-/Broadcast-Banner, Demo-Read-Only-Hinweis, Ticket-Kollisionserkennung, Change-Konflikte, Major-Incident-Banner, 4AP-Statusbanner).
  * Einmalige Secret-/Token-Anzeigeboxen (`new_api_key`, `new_scim_token`, `new_monitoring_token`, `new_scanner_api_key`).
  * Lokale Inline-AJAX-Diagnose-/Testboxen (z. B. LDAP-, Mail- oder SSO-Verbindungstests).
  * Serverseitige Fehler-Modals (`F-066`, `Session::flashErrorModal()`).

### 6.2 Zero-FOUC-Übergabe, Barrierefreiheit & No-JS-Fallback
* **`views/partials/flash_messages.php`:**
  * Konsumiert `Session::pullFlashes()` und `Session::pullErrorModal()` atomar.
  * Rendert Flash-Meldungen flackerfrei als unsichtbare deklarative DOM-Marker (`data-flash-toast="true"`, `data-flash-type`, `data-flash-message`, `hidden`) mit konsequentem `e()`-Escaping.
  * Liefert zusätzlich einen `<noscript>`-Fallback als klassisches `.flash-stack`-Banner (`role="alert"`/`aria-live="assertive"` für Fehler, `role="status"`/`aria-live="polite"` für übrige Typen).
* **`public/assets/js/modules/modal.js` (`toast`, `initServerFlashToasts`):**
  * **Differenzierte Standard-Lebensdauern** (einheitlich für Server-Flashes und JS-Toasts, sofern kein explizites `options.duration` übergeben wird):
    * `success`: `4500 ms`
    * `info`: `5000 ms`
    * `warning`: `8000 ms`
    * `error` / `danger`: `0 ms` (persistent bis zum manuellen Schließen)
  * **Interaktion & Fortschritt:** Dezenter Ablauf-Fortschrittsbalken bei Auto-Dismiss-Toasts; Hover (`mouseenter`) und Tastaturfokus (`focusin`) pausieren Countdown und Balken, `mouseleave`/`focusout` setzen mit mind. `1500 ms` Schonfrist fort. `Escape` schließt Toasts bewusst **nicht**.
  * **Stack-Steuerung:** Neueste Meldung oben im Stack (`column-reverse`), max. `5` gleichzeitig sichtbar (Verdrängung bevorzugt den ältesten Auto-Dismiss-Toast), Duplikat-Schutz bei identischem Typ + Nachricht (frischt bestehenden Toast auf statt zu verdoppeln), kompakter **„Alle schließen“**-Button (`modal.dismiss_all`, DE/EN) ab `3` offenen Toasts.
  * **WCAG 2.1 AA:** `role="alert"` + `aria-live="assertive"` + `aria-atomic="true"` für Fehler-Toasts, `role="status"` + `aria-live="polite"` für Erfolg/Info/Warnung; Beachtung von `prefers-reduced-motion: reduce`.
  * **Responsive Design (`public/assets/css/components.css`):** Desktop `bottom: 1.5rem; right: 1.5rem; max-width: 420px;`; Mobil (`<= 768px`) volle Breite unten (`left: 0.75rem; right: 0.75rem; bottom: 0.75rem;`). Dezent getönter Rahmen/Hintergrund für Fehler-Toasts ausschließlich über Design-Tokens (`var(--danger-subtle)`, `var(--danger-border)`, `var(--danger)`).

### 6.3 Globale automatische Scroll-Wiederherstellung (`public/assets/js/modules/scroll_preservation.js`)
* Neues ES6-Modul, initialisiert in `public/assets/js/app.js` und exportiert als `window.ServiceAnker.preserveScroll`.
* **Auslöser:**
  * Alle `POST`-Formular-Submissions (sofern nicht `defaultPrevented`, `target="_blank"` oder Opt-out `data-scroll-reset="true"`).
  * Bestätigte `data-confirm`-Aktionen (Links/Buttons/Formulare).
  * Deklarative `[data-reload-page]`-Aktionen sowie alle 10 JS-`window.location.reload()`-Stellen (`forms.js`, `procurement.js`, `admin_mail.js`, `admin_settings.js`, `ticket-ai-assistant.js`).
* **Gespeicherter Zustand (`sessionStorage`, Einmal-Verbrauch, TTL 15 s):**
  * Normalisierte URL (`pathname` + sortierte `searchParams` ohne temporäre Dialog-Parameter `edit`, `modal`).
  * Vertikale Position von `.app-scroll-area` sowie `window.scrollY`.
  * Vertikale & horizontale Positionen aller gescrollten `.table-responsive`-Container (stabil adressiert über `id` / `data-scroll-key` / Index).
* **Wiederherstellung:**
  * Sofort beim Seitenladen ohne Sprung-Animation (`behavior: 'auto'`), wenn normalisierte URL übereinstimmt, kein expliziter `#hash`-Anker in der Ziel-URL steht und der Eintrag innerhalb der TTL liegt.
  * Echte Seiten-, Tab- (`tab=`) oder Paginierungswechsel (`page=`) sowie explizite `#Anker` starten regulär an der Zielposition.
  * Validierungsfehler mit Redirect auf dieselbe URL behalten die Scroll-Position bei.

### 6.4 Altlast-Bereinigung & Durchsetzung
* **`app/Controllers/Admin/ExternalCmdbController.php` & `views/admin/cmdb_external/*.php`:** Ersetzung der ungültigen `Session::setFlash()`-Aufrufe durch `Session::flash()` sowie Entfernung der ungenutzten `Session::getFlash('success'|'error')`-Konsumierungen.
* **Verbindlichkeit & CI-Guardrails:** Aufnahme verbindlicher Regeln in `docs/gui_guidelines.md` (§ 5.6, § 5.9.2, § 7.3), `AGENTS.md`, `GEMINI.md` sowie automatisierte Durchsetzung in `bin/verify_docs.php` (Prüfung #11: Sperre von `Session::setFlash()`, direktem `Session::getFlash('success'|'error'|'warning'|'info')`, manuellen `.flash-stack`-Blöcken in Views und manuellen `.sa-toast`-Erzeugungen außerhalb von `modal.js`).

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Keine Änderungen an Authentifizierung oder Autorisierung; bestehende Guards bleiben unverändert.
- [x] **Vertrauliche Service-Center & 4AP:** Nicht betroffen; `sessionStorage` speichert ausschließlich lokale Scroll-Koordinaten und relative Pfad-/Query-Schlüssel ohne Fachinhalte.
- [x] **SSRF, Secrets & Anti-Credential-Rebinding:** Keine ausgehenden Netzwerkverbindungen; Einmal-Secrets (`new_api_key`, `new_scim_token`, `new_monitoring_token`, `new_scanner_api_key`) werden bewusst nicht über Toasts ausgespielt.
- [x] **Uploads, Downloads & XSS:** Strikte CSP (`script-src 'self'` ohne `'unsafe-inline'`, keine `<script>`/`<style>`/`on*=` in Views); Flash-Texte werden serverseitig via `e()` und clientseitig über `escapeHtml()` (inkl. `'`) bzw. `textContent` maskiert; `ExternalCmdbController` behält sämtliche `UrlSafetyValidator`- und Anti-Credential-Rebinding-Prüfungen bei.

---

## 8. Abnahmekriterien & Testfälle

- [x] Alle serverseitigen `Session::flash()`-Meldungen (App & Gast) erscheinen ohne FOUC unten rechts im einheitlichen Toast-Stack; `<noscript>`-Fallback bleibt barrierefrei erhalten.
- [x] Differenzierte Auto-Dismiss-Zeiten (`success` 4,5 s, `info` 5 s, `warning` 8 s, `error`/`danger` persistent) gelten einheitlich für Server-Flashes und JS-Toasts, inkl. Fortschrittsbalken, Hover-/Fokus-Pause, Stack-Limit (5), Duplikat-Schutz und „Alle schließen“ ab 3 Meldungen.
- [x] Scroll-Wiederherstellung erhält `.app-scroll-area`, `window.scrollY` sowie `.table-responsive`-Scrollpositionen bei Same-Page-POST-Reloads, `data-confirm` und JS-Reloads und respektiert `#Anker`, Seiten-/Tab-/Paginierungswechsel, `edit`/`modal`-Cleanup, `data-scroll-reset="true"` und 15-Sekunden-TTL.
- [x] `ExternalCmdbController` nutzt durchgängig `Session::flash()` ohne Verschlucken von Meldungen.
- [x] `docs/gui_guidelines.md`, `AGENTS.md`, `GEMINI.md` und `bin/verify_docs.php` erzwingen die verbindliche Nutzung des einheitlichen Toast-Systems.
- [x] `php bin/verify_docs.php` (`Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) laufen fehlerfrei.
