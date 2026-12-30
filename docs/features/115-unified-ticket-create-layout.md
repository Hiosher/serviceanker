# [F-115] Einheitliches 2-Spalten-Layout für die Ticket-Erfassung (Störungen & Anfragen analog Bearbeitungssicht)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Incident Management, Service Request Management, Service Desk, Continual Improvement
* **Verwandte Features:** F-015, F-023, F-044, F-069, F-074, F-078, F-093, F-114

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
In der Ticket-Bearbeitungssicht (`views/tickets/show.php`, `F-023` / `F-078` / `F-114`) folgen Seitenaufbau und Metadaten einer klaren, ergonomischen 2-Spalten-Architektur: links liegen der fachliche Vorgangsinhalt (Betreff, Beschreibung, validierte Zusatzfelder, Verlauf), rechts in einer sticky 360px-Seitenleiste die einklappbaren Kontext-Karten **Melder & Mitmelder**, **Klassifizierung**, **Verknüpfte Geräte / Systeme (CMDB)** und **Dateianhänge**, abgeschlossen durch eine schlanke Sticky-Aktionsleiste am unteren Viewport-Rand.

Die beiden Erfassungsmasken wichen bisher stark davon ab:
- **Störungsmeldung (`views/tickets/create_incident.php`):** Einspaltiges Formular über volle Breite, in dem Melder/Mitmelder, CMDB-Auswahl, Vorlage, Betreff, Service-Center, Kategorie, Anhang, Priorität und Beschreibung gemischt untereinander lagen.
- **Service-Anfrage (`views/tickets/create_request.php`, Schritt 2):** Zwar zweispaltig über `.grid-admin-users`, jedoch war die rechte Spalte mit einer Liste *„Weitere Leistungen“* belegt, während alle Erfassungs- und Metadatenfelder links untereinander lagen; außerdem fehlten dort `.page-toolbar` sowie `Strg+V`-Screenshot-Paste.

Durch die vollständige Layout-Angleichung beider Erfassungsmasken an die Bearbeitungssicht finden sowohl Melder als auch Bearbeiter wiederkehrende Themen wie **Melder & Mitmelder**, **Klassifizierung**, **Verknüpfte Geräte / Systeme (CMDB)** und **Dateianhänge** in jeder Phase des Ticket-Lebenszyklus an exakt derselben Stelle.

### User Stories
* **Als Melder oder Bearbeiter** möchte ich beim Erfassen von Störungen und Service-Anfragen dasselbe 2-Spalten-Layout wie in der Bearbeitungssicht nutzen, damit ich mich ohne Umdenken sofort orientieren kann.
* **Als Melder oder Bearbeiter** möchte ich in der rechten Seitenleiste live den aktuellen Hauptmelder, die Anzahl der Melder, die berechnete Priorität bzw. Dringlichkeit sowie verknüpfte Geräte und Dateianhänge als kompakte Badges sehen.
* **Als Antragsteller einer Service-Anfrage** möchte ich Screenshots per `Strg+V` genauso komfortabel in die Begründung einfügen können wie bei einer Störungsmeldung und direkt eine Vorschau in der Karte *Dateianhänge* erhalten.
* **Als Nutzer auf Mobilgeräten oder bei manuell zugeklappten Karten** möchte ich, dass Pflichtfeld-Validierungen betroffene einklappbare Karten automatisch öffnen, statt unsichtbar blockiert zu werden.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden **keine neuen RBAC-Berechtigungen** eingeführt. Das einheitliche 2-Spalten-Layout gilt für alle Rollen, die Tickets erfassen dürfen, unter strikter Wahrung aller bestehenden Berechtigungs-, Vertraulichkeits- und Revisor-Schranken:

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Einheitliches 2-Spalten-Layout inkl. Staff-Klassifizierung (Auswirkung × Dringlichkeit), CMDB-Auswahl & Melder-/Mitmelder-Steuerung | – |
| **Teamlead** | Wie Admin (innerhalb bestehender Ticket-/CMDB-Rechte) | – |
| **Agent** | Wie Admin (innerhalb bestehender Ticket-/CMDB-Rechte) | – |
| **Approver** | Einheitliches 2-Spalten-Layout in Melder-Perspektive (sofern ohne `ticket.work`) | – |
| **Requester** | Einheitliches 2-Spalten-Layout inkl. persönlicher Dringlichkeitseinschätzung, Service-Center-/Vorlagen-gesteuerter Melder-&-Mitmelder-Karte und Dateianhang-Karte | – |
| **Revisor** | Weiterhin strikt Read-Only (keine Ticket-Erfassung) | – |

---

## 3. Datenbank-Design & Migrationen

**Keine Datenbank- oder Schemaänderungen erforderlich.** Alle bestehenden Tabellen, Spalten, Multi-DBMS-Migrationen und DTO-Verträge bleiben unverändert.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3**:
* Keine Änderungen an `App\Enums\*`, `App\Models\*`, `App\DTOs\*` oder `App\Repositories\*`.
* `CreateIncidentDto` und `CreateServiceRequestDto` behalten ihre bestehende Signatur (inkl. 1 Dateianhang beim Erstellen, `on_behalf_of_user_id`, `co_requester_user_ids`, `service_center_id`).
* Die Live-Prioritätsberechnung im Frontend spiegelt deterministisch `App\Enums\Priority::fromImpactAndUrgency(Impact, Urgency)` (`Impact::weight() + Urgency::weight() >= 7 → P1`, `>= 5 → P2`, `>= 3 → P3`, sonst `P4`).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* Keine Änderungen an `TicketService`, `TicketCoRequesterService` oder `CmdbService`.
* Alle bestehenden Transaktionen, Audit-Log-Einträge (`AuditLogRepository`), Vertraulichkeits- und Service-Center-Prüfungen sowie `on_behalf_of_user_id`- und `co_requester_user_ids`-Validierungen greifen unverändert beim Absenden von `POST /tickets/incident` und `POST /tickets/request`.

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** sowie [`docs/gui_guidelines.md`](../gui_guidelines.md):

* **Web-Controller (`App\Controllers\TicketController`):**
  * `GET /tickets/create-incident` (`createIncident`): Übergibt zusätzlich `$currentUser` (aufgelöst aus `$activeUsers` bzw. `UserRepository::findById()`, Fallback auf Session-Daten) sowie `$isCmdbModuleEnabled` an die View, sodass die Karte *Melder & Mitmelder* den angemeldeten Hauptmelder analog `show.php` (Name, Abteilung, E-Mail) anzeigen kann.
  * `GET /tickets/create-request` (`createRequest`): Übergibt ebenfalls `$currentUser` an die View.
* **Views (`views/tickets/`):**
  * `views/tickets/create_incident.php`: Umstellung auf `.page-toolbar`, `.broadcast-banner` (außerhalb des `<form>`), `.grid-ticket-detail` (`minmax(0, 1fr) 360px`), linke Hauptkarte (Vorlage wählen, Betreff + Deflection, Service-Center & Kategorie in `.grid-two-col`, Beschreibung + `Strg+V`-Hinweis), sticky `.ticket-detail-sidebar` mit einklappbaren `<details class="card card-collapsible">`-Karten in exakter `show.php`-Reihenfolge (**Melder & Mitmelder** [initial `open`, bei Endanwender-Sperre zugeklappt], **Klassifizierung** [initial `open`, Auswirkung/Dringlichkeit bzw. Melder-Priorität mit Live-Prioritäts-Badge], **Verknüpfte Geräte / Systeme (CMDB)** [initial zugeklappt, bei `?ci_id=`/`?asset_tag=` automatisch `open` ohne separaten Banner oben links], **Dateianhänge** [initial zugeklappt, klappt bei Dateiauswahl/`Strg+V` automatisch auf]) sowie `.ticket-sticky-footer-wrap` (links Typ- & Live-Prioritäts-Badge, rechts *Abbrechen* + `.btn-primary` *Störung melden*).
  * `views/tickets/create_request.php`: Schritt 1 (Katalog-Übersicht) bleibt schlank ohne Genehmigungs-/Workflow-Pille auf den Leistungskarten. Schritt 2 (Erfassungsformular) erhält eine einheitliche `.page-toolbar` (`← Zurück zum Katalog`), entfernt die bisherige rechte Seitenleiste *„Weitere Leistungen“*, verwendet identisch `.grid-ticket-detail` + `.ticket-detail-sidebar` + `.ticket-sticky-footer-wrap`: links die Hauptkarte (Leistungs-Kopf inkl. *Andere Leistung* und ggf. neutralem `Workflow`-Badge, Betreff, Begründung + `Strg+V`-Hinweis) sowie bei vorhandenen Katalog-Zusatzfeldern eine eigene Karte *„Zusatzangaben“* direkt darunter; rechts **Melder & Mitmelder** → **Klassifizierung** (Service-Center, feste Kategorie aus Leistung, Dringlichkeit inkl. Live-Badge, ggf. `Ablauf` / `Workflow`-Hinweis) → **Dateianhänge**; unten Sticky-Fußzeile (links Typ-Badge, Leistungsname & ggf. `Workflow`-Badge, rechts *Abbrechen* + `.btn-primary` *Anfrage absenden*).
  * `views/tickets/partials/create_attachments_card.php`: Wiederverwendbares Partial für die konsistente Seitenleisten-Karte *Dateianhänge* (Upload-Feld, Live-Dateivorschau inkl. Thumbnail & Entfernen-Button, dynamischer Zähler-Badge `0`/`1`).
* **Vanilla JS (`public/assets/js/modules/`):**
  * `tickets.js`: Erweiterung von `enableScreenshotPaste()` (unterstützt beliebige gewählte Dateien + Bilder, aktualisiert Zähler-Badge, klappt `<details>` automatisch auf und blendet Vorschau sauber zurück), Live-Prioritäts-Badge (`P1–P4`) bei Störungen (Staff-Matrix & Melder-Einschätzung) inkl. Sync in Sticky-Fußzeile, Live-Dringlichkeits-Badge bei Anfragen, Live-CMDB-Badge (`0`/`1`), `Strg+V`-Screenshot-Paste auch bei Service-Anfragen (`initCreateRequest`), sowie zentraler `invalid`-Capture-Handler (`initCollapsibleFormValidation()`), der bei fehlenden Pflichtfeldern zugeklappte `<details.card-collapsible>`-Karten automatisch öffnet und das Feld fokussiert.
  * `ticket_co_requesters.js`: Synchronisiert Live-Hauptmelder-Anzeige (Name, Abteilung, E-Mail bei Wechsel von `on_behalf_of_user_id`), Live-Zähler-Badge (`1 + Mitmelder-Anzahl`, Wechsel zwischen `badge-neutral` und `badge-info`) sowie automatisches Zuklappen/Sperren bei restriktiven Service-Centern für Endanwender.
* **CSS (`public/assets/css/components.css`):**
  * Token-basierte Layout-Klassen für Erfassungs-Header, Katalog-Infobox, Anhangs-Vorschaukarte in der schmalen 360px-Seitenleiste, CMDB-Vorauswahlkarte, Sticky-Kontext-Badge-Zeile und sauberes Responsive-Verhalten (`<= 1080px`) ohne Inline-Styles oder `#hex`-Literale.
* **i18n (`lang/{de,en}/tickets.php`, `lang/{de,en}/js.php`):**
  * 100 % synchrone DE/EN-Keys für neue Labels, Live-Badges und Anhangs-Hinweise.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Keine neuen Routen oder Berechtigungs-Bypasses; bestehende Rollen-, Service-Center- und Revisor-Prüfungen in `TicketController` bleiben unverändert.
- [x] **Vertrauliche Service-Center & 4AP:** Endanwender-Restriktionen für vertrauliche Service-Center (`allow_requester_co_requesters = 0`) und Katalog-Optionen (`allow_on_behalf_of`, `allow_co_requesters`) bleiben server- und clientseitig unverändert wirksam; die Hauptmelder-Anzeige zeigt ausschließlich ohnehin zugängliche Benutzer-Auswahldaten.
- [x] **Uploads, Downloads & XSS:** Sämtliche dynamischen Ausgaben nutzen `e()` / `_e()`, JS-Interpolation maskiert alle fünf HTML-Zeichen (`&`, `<`, `>`, `"`, `'`), null `<script>`/`<style>`/`on*=`/Inline-Styles in Views; Upload-Validierung (`finfo`-Allowlist, 10-MB-Limit) im Backend bleibt unverändert.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen geänderten PHP-Klassen.
- [x] Einheitliches `.grid-ticket-detail`-Layout, identische Seitenleisten-Reihenfolge (`Melder & Mitmelder` → `Klassifizierung` → optional `CMDB` → `Dateianhänge`) und `.ticket-sticky-footer-wrap` in `create_incident.php` und `create_request.php` (Schritt 2).
- [x] Keine alten Seitenleisten-Reste (*„Weitere Leistungen“*) und kein separater `.linked-ci-banner` oben links bei vorausgewähltem CMDB-Gerät.
- [x] Neue Unit-/View-Regressionstests unter `tests/Unit/UnifiedTicketCreateLayoutTest.php` sowie alle bestehenden Tests (`php bin/test.php`: `Fehlgeschlagen: 0`).
- [x] `php bin/verify_docs.php` terminiert mit Exit-Code 0 (`[ERFOLG] Alle 15 Prüfungen bestanden!`).
