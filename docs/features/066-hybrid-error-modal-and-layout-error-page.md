# [F-066] Hybrides Fehler-Modal & App-Layout-Fehlerseiten für HTTP-Fehler

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Continual Improvement
* **Verwandte Features:** F-041 (Einheitliches modales Dialog-, Bestätigungs- & Toast-System), F-051 (Deeplink-Erhalt nach Benutzeranmeldung), F-061 (Dark-Mode & Theme-Switcher), F-062 (Globale Farbschemata)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bisher rendert `App\Core\Response::abort()` bei HTTP-Fehlern (401, 403, 404, 419, 500) für Browser-Aufrufe eine vollständig isolierte weiße HTML-Seite ohne ServiceAnker-Navigation, ohne Dark-Mode/Farbschema und mit einer pauschalen technischen Überschrift (`HTTP 403 – Zugriff verweigert / Fehler`). Endanwender verlieren dadurch beim Klick auf einen nicht berechtigten Link sofort ihren Arbeitskontext und müssen sich über „Zurück zur Startseite“ neu orientieren.

### User Stories
* **Als Anwender (Requester, Agent, Teamlead, Admin)** möchte ich beim Klick auf einen gesperrten oder nicht vorhandenen Link innerhalb von ServiceAnker auf meiner bisherigen Seite bleiben und die Fehlermeldung in einem klaren ServiceAnker-Modal sehen, damit ich meinen Arbeitskontext nicht verliere.
* **Als Anwender** möchte ich bei einem direkten Link-Aufruf (z. B. aus einer E-Mail oder einem Lesezeichen) oder bei einem internen Systemfehler (HTTP 500) eine sauber gestaltete Fehler-Karte im gewohnten ServiceAnker-Layout (inkl. Sidebar, globale Suche, Dark-Mode & Farbschema) sehen, damit ich direkt weiter navigieren kann.
* **Als Support-Mitarbeiter** möchte ich zusätzlich zum verständlichen deutschen Fehlertitel ein dezentes HTTP-Statuscode-Badge (z. B. `HTTP 403`) sehen, damit Rückfragen schnell zugeordnet werden können.

---

## 2. Rollen & Berechtigungen (RBAC)

Dieses Feature betrifft die zentrale Fehlerdarstellung für alle Rollen sowie nicht angemeldete Gäste. Es werden keine neuen RBAC-Berechtigungen eingeführt.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Hybrides Fehler-Modal & Fehler-Karte im App-Layout | – |
| **Teamlead** | Hybrides Fehler-Modal & Fehler-Karte im App-Layout | – |
| **Agent** | Hybrides Fehler-Modal & Fehler-Karte im App-Layout | – |
| **Approver** | Hybrides Fehler-Modal & Fehler-Karte im App-Layout | – |
| **Requester** | Hybrides Fehler-Modal & Fehler-Karte im App-Layout | – |
| **Revisor** | Hybrides Fehler-Modal & Fehler-Karte im App-Layout | – |
| **Gast (unauthentifiziert)** | Fehler-Karte im Guest-Layout (inkl. Link zur Anmeldung) | – |

---

## 3. Datenbank-Design & Migrationen

Keine Datenbankänderungen erforderlich. Die Einmal-Übertragung der Fehler-Modal-Daten nach einem sicheren internen Redirect erfolgt über die bestehende PHP-Session (`$_SESSION['_error_modal']`).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* Keine neuen Enums, Models oder Repositories erforderlich.
* **Core-Erweiterungen (`App\Core\*`):**
  * `App\Core\Session`: Neue Methoden `flashErrorModal(int $statusCode, string $title, string $message, string $severity = 'danger'): void` und `pullErrorModal(): ?array`.
  * `App\Core\View`: Erweiterung von `View::render()` um den optionalen Parameter `int $_statusCode = 200` zur unverfälschten Übergabe des HTTP-Statuscodes an `Response::html()`.
  * `App\Core\Response`:
    * `Response::abort(Request $request, int $statusCode, string $message): never` implementiert das Hybrid-Verhalten:
      1. JSON-/API-Requests (`$request->wantsJson()`): unverändertes JSON-Error-Envelope mit echtem HTTP-Statuscode.
      2. Interne Browser-Navigation (Status != 500, aktiver Session-Kontext, sicherer interner Referer ohne Redirect-Schleife): Speicherung via `Session::flashErrorModal()` + Redirect (`302`) zurück zur Ursprungsseite.
      3. Direktaufruf (kein/externer Referer oder identische GET-URL) sowie HTTP 500: Rendering von `views/errors/http_error.php` im passenden Layout (`layouts/app` oder `layouts/guest`) mit echtem HTTP-Statuscode.
      4. Fail-Safe-Fallback: Bei einer Exception während des Layout-Renderings greift eine eigenständige, barrierefreie Notfall-Fehlerseite inkl. Dark-Mode (`prefers-color-scheme`).
    * Open-Redirect-Schutz (`CWE-601`): `resolveSafeInternalReferer()` akzeptiert ausschließlich Referer desselben Hosts (`http`/`https`), prüft auf relative Pfade ohne Header-Injection (`\r\n\0`), schließt `/login`, `/logout` und `/auth/*` aus und verhindert GET-Selbstweiterleitungen.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* Keine schreibenden Datenbankoperationen; bestehende Audit-Logging-Mechanismen der Fach-Services bleiben unverändert.
* Reguläre Formular- und Validierungsfehler via `Session::flash('error', ...)` bleiben unverändert als sichtbare Banner-Meldungen (`views/partials/flash_messages.php`) erhalten.

---

## 6. Controller, Views & API-Endpunkte

* **Views (`views/*`):**
  * Neu: `views/errors/http_error.php` – Zentrierte Fehler-Karte im ServiceAnker-Design (Icon, dezentes HTTP-Badge, verständlicher Titel, Meldung, Aktions-Buttons „Zurück“ / „Zur Startseite“ bzw. „Zur Anmeldung“), strikt ohne Inline-Skripte/-Styles gemäß `docs/gui_guidelines.md`.
  * Geändert: `views/partials/flash_messages.php` – Gibt bei vorhandenem `Session::pullErrorModal()` einen deklarativen, versteckten DOM-Trigger (`[data-error-modal="true"]`) mit `e()`-escapten Attributen aus.
* **Frontend (`public/assets/js/*`, `public/assets/css/*`):**
  * `public/assets/js/modules/modal.js`: Unterstützung für optionales `badge`-Attribut in `alert()` sowie neuer Initialisierer `initServerErrorModal()` (schließbar per „Verstanden“, X-Icon, `Esc` und Backdrop-Klick) und deklarative Unterstützung für `[data-history-back="true"]`.
  * `public/assets/js/app.js`: Registrierung von `initServerErrorModal()` beim `DOMContentLoaded`.
  * `public/assets/css/components.css`: Design-Token-basierte Styles für `.http-error-*` und `.sa-modal-status-badge` (ohne `#hex`-Farbliterale).

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen geänderten PHP-Dateien.
- [x] Open-Redirect-Schutz (`CWE-601`) und Redirect-Loop-Schutz bei `Referer`-Auswertung durch Unit-Tests abgedeckt.
- [x] JSON-Requests erhalten weiterhin exakt das JSON-Envelope mit dem ursprünglichen HTTP-Statuscode.
- [x] Direktaufrufe und HTTP 500 rendern `views/errors/http_error.php` mit echtem HTTP-Statuscode im passenden Layout (inkl. Fail-Safe-Fallback).
- [x] Strikte Einhaltung von `docs/gui_guidelines.md` (`php bin/verify_docs.php` mit Exit-Code 0).
- [x] Alle bestehenden und neuen Unit-Tests (`php bin/test.php`) erfolgreich (`Fehlgeschlagen: 0`).
