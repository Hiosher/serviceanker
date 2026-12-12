# [F-078] Ticket-Detailansicht Ergonomie: Redundanzabbau, Sticky-Seitenleiste, Sticky Collision-Detection & 1-Zeilen-Aktionsleiste

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Incident Management, Service Request Management, Service Desk, Continual Improvement
* **Verwandte Features:** F-002, F-009, F-023, F-026, F-029, F-031, F-032, F-033, F-074, F-076, F-077

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Die Ticket-Detailansicht (`/tickets/{id}`, `views/tickets/show.php`) zeigte bislang mehrere redundante Informationen und ergonomische Schwachstellen bei längeren Vorgängen:
1. **Redundante Badges im Ticket-Kopf:** Im `.card-header` wurden Typ, Priorität und Versionsnummer (`vX`) zusätzlich zu den bereits in der rechten Seitenleiste vorhandenen Angaben ausgegeben; bei pausierter SLA belegte eine große `.alert-info`-Box zusätzlich Platz im Hauptbereich.
2. **Redundante Prioritätsanzeige im Fristen-Kopf & fehlender Status im Scroll-Blickfeld:** Die Karte *„Fristen“* zeigte im Kopf den SLA-Profilnamen (der meist die Priorität wiederholte), während der aktuelle Ticket-Status (inkl. *Warten auf Kunde / Hersteller*) beim Herunterscrollen aus dem Sichtfeld verschwand.
3. **Zersplitterung selten genutzter Karten:** *„Großstörungen & Wartung“*, *„Problem Management (RCA)“* und *„Großstörung (Major Incident)“* belegten drei separate Karten (mit „Kein Problem“ / „Keine Großstörung“-Badges selbst bei Serviceanfragen).
4. **Statische Seitenleiste & statische Collision-Detection:** Beim Scrollen in langen Ticketverläufen verschwanden sowohl die rechte Seitenleiste (`<aside class="form-stack">`) als auch die Live-Warnungen der Collision-Detection (`#collision-banner`) und der Veraltet-Prüfung (`#outdated-banner`) nach oben aus dem Viewport.
5. **Überladene 2-Zeilen-Fußzeile:** Die Sticky Action Bar belegte dauerhaft zwei volle Zeilen (~110 px) mit drei gleichzeitig offenen Dropdowns (Status, Zuweisung, Makro) und sechs Buttons – ohne strukturierten Platz für künftige Aktionen wie **F-077** (*Hinzuziehen* & *Genehmigung einholen*).

### User Stories
* **Als Bearbeiter (Agent / Teamlead)** möchte ich einen reduzierten, ruhigen Ticket-Kopf (nur Ticketnummer, Status und Titel), sodass ich sofort die Beschreibung und den Kommunikationsverlauf erfassen kann.
* **Als Bearbeiter** möchte ich, dass die rechte Seitenleiste beim Herunterscrollen immer mitläuft und im *„Fristen“*-Kopf direkt den Ticket-Status (inkl. *Warten auf ...*) samt kompaktem SLA-Fortschritt anzeigt, ohne die Priorität zu doppeln.
* **Als Bearbeiter** möchte ich die selten genutzten Funktionen (*Großstörungen & Wartung*, *Problem Management*, *Major Incident*) kompakt in einer einzigen Karte *„Eskalation & Verknüpfungen“* gebündelt sehen, die erst bei aktiven Verknüpfungen hervorsticht.
* **Als Bearbeiter** möchte ich Hinweise der Collision-Detection sowie die Veraltet-Warnung auch ganz unten im Ticketverlauf niemals übersehen, indem sie beim Scrollen am oberen Viewport-Rand mitlaufen.
* **Als Bearbeiter** möchte ich eine aufgeräumte, einzeilige Aktions-Fußzeile mit klarem Primärfokus auf den Status-Wechsel und kompakten Drawer-Buttons für *Zuweisen*, *Center wechseln* und *Makros* (inkl. 1-Klick-*„Mir zuweisen“*).

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Berechtigungen eingeführt. Alle bestehenden Berechtigungs-, Modul- und Sichtbarkeitsprüfungen (`ticket.assign`, `ticket.transfer_center`, `macro.use`, `sla.override`, `problem.create`, `problem.link_incident`, `major_incident.declare`, `SystemModule::*`, `isReadOnly()`) bleiben vollständig erhalten.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin / Teamlead / Agent** | Vollständige Nutzung der sticky Seitenleiste, der zusammengelegten Karte *„Eskalation & Verknüpfungen“*, der sticky Collision-Warnleiste und der einzeiligen Sticky Action Bar inkl. Drawer-Panels | – |
| **Approver / Requester** | Aufgeräumter Ticket-Kopf, mitlaufende Seitenleiste (Status & Fristen ohne Staff-Aktionen) und ggf. erlaubte Status-Aktionen im einzeiligen Footer | – |
| **Revisor** | Schreibgeschützte Ansicht mit aufgeräumtem Kopf, sticky Seitenleiste und sticky Veraltet-Warnung (ohne schreibende Footer-Aktionen) | – |

---

## 3. Datenbank-Design & Migrationen

Keine Datenbank-Änderungen oder SQL-Migrationen erforderlich (reine Frontend-, View-, CSS-, JS- und i18n-Optimierung).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Keine Änderungen an Enums, Models, DTOs oder Repositories erforderlich.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Keine Änderungen an Services, Transaktionen oder Audit-Log-Ereignissen erforderlich; alle Formular-Endpunkte (`POST /tickets/{id}/status`, `/assign`, `/transfer-center`, `/apply-macro`, `/priority`, `/link-problem`, `/unlink-problem`, `/declare-major`) bleiben unverändert funktional und CSRF-/Optimistic-Lock-geschützt.

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** und **GUI-Richtlinien (`docs/gui_guidelines.md`, F-023, F-074)**:

* **View (`views/tickets/show.php`):**
  * **Sticky Live-Warnleiste (`.ticket-live-alerts-sticky`):** Fasst `#collision-banner` und `#outdated-banner` in einem am oberen Scroll-Rand mitlaufenden Container zusammen (nimmt bei inaktiven Warnungen 0 px ein).
  * **Reduzierter Ticket-Kopf (`.card-header`):** Zeigt nur noch Ticketnummer (`text-mono`), Status-Badge (`partials/status_badge.php`) und Titel (sowie Zurück-Button). Typ- und Prioritäts-Badges entfallen; Versionsnummer (`vX`) wandert in die `<dl class="meta-list">` von *„Klassifizierung“*; die redundante blaue `.alert-info`-Box *„SLA pausiert“* unter dem Kopf entfällt.
  * **Mitlaufende rechte Seitenleiste (`<aside class="form-stack ticket-detail-sidebar">`):**
    * **Fristen:** Kopf zeigt links nur *„Fristen“* (ohne Prioritäts-/Profilzusatz) und rechts das **Ticket-Status-Badge** (inkl. *Warten auf Kunde / Hersteller*) plus kompaktes **SLA-Badge** (z. B. `12 %`, `Pausiert`, `Überschritten` bzw. `Fristfrei`). Der SLA-Profilname erscheint übersichtlich innerhalb der aufgeklappten `<dl class="meta-list">`. Standardmäßig kompakt eingeklappt (auch bei fristfreien Tickets).
    * **Teilaufgaben:** Unverändert bedingt sichtbar, wenn Subtasks vorhanden sind.
    * **Klassifizierung:** Zeigt Prioritäts-Badge im Kopf und enthält zusätzlich die Zeile *„Version“* (`vX`).
    * **Eskalation & Verknüpfungen (neu konsolidiert):** Fasst *Großstörungen & Wartung* (Status-Page), *Problem Management (RCA)* und *Großstörung (Major Incident)* in einer einzigen einklappbaren Karte zusammen. Problem & Major Incident werden bei aktiviertem Modul nur für Störungen (`INC#`, oder bei bestehender Verknüpfung) gerendert. Im Ruhezustand eingeklappt und ohne „Keine“-Badges; bei aktiven Verknüpfungen zeigt der Kopf kompakte Status-Badges und klappt bei aktivem Problem/Major Incident automatisch auf.
    * **Dateianhänge:** Unverändert kompakt eingeklappt mit Zähler-Badge.
  * **Aufgeräumte 1-Zeilen-Aktionsleiste (`.ticket-sticky-footer`):**
    * **Links (Primärfokus):** Status-Auswahl (`#next-status`), *„Details“*-Drawer-Toggle (`#btn-toggle-status-details`) und der einzige `.btn-primary` (*„Status ändern“*).
    * **Rechts (kompakte Schnellaktionen):** 1-Klick-Button *„Mir zuweisen“* (`#btn-assign-to-me`, nur wenn noch nicht selbst zugewiesen) sowie Drawer-Toggle-Buttons *„Zuweisen“* (`#btn-toggle-assign-drawer`), *„Center wechseln“* (`#btn-toggle-transfer-sc`) und *„Makro“* (`#btn-toggle-macro-drawer`).
    * **Einheitliche, kontextnah ausgerichtete Drawer-Panels (`#ticket-action-drawer`):** `#drawer-panel-status` linksbündig (`.ticket-drawer-panel-left`) direkt über den Status-Kontrollen; `#drawer-panel-assign`, `#drawer-panel-transfer` und `#drawer-panel-macro` rechtsbündig (`.ticket-drawer-panel-right`) direkt über den zugehörigen Buttons rechts (inkl. einheitlicher Kopfzeile, Schließen-/Abbrechen-Buttons und sauberem Platz für künftige F-077-Panels).
* **CSS (`public/assets/css/components.css`):**
  * `.ticket-live-alerts-sticky` (`position: sticky; top: 0; z-index: 42;`, 0 px wenn leer, dezenter Schatten bei aktiver Warnung).
  * `.ticket-detail-sidebar` (`position: sticky; top: 1rem; max-height: calc(100vh - 150px); overflow-y: auto;` mit dünner Scrollbar; unter `1080px` wieder statisch ohne Höhenbegrenzung).
  * `.ticket-escalation-section` für saubere Abschnittsgliederung innerhalb von *„Eskalation & Verknüpfungen“*.
  * 1-zeiliges `.ticket-sticky-footer`-Layout (`.ticket-sticky-bar`, `.ticket-sticky-bar-primary`, `.ticket-sticky-bar-secondary`, aktiver Toggle-Zustand `.ticket-drawer-toggle.is-active` mit rotierendem Chevron) – ausschließlich über CSS Custom Properties ohne `#hex`-Literale.
* **JavaScript (`public/assets/js/modules/ticket_actions.js` & `public/assets/js/modules/collision.js`):**
  * Verallgemeinerte Panel-Steuerung für alle Drawer-Panels (`status`, `assign`, `transfer`, `macro`) mit `aria-expanded`, aktivem Button-Status (`.is-active`), gegenseitigem Umschalten und `Escape`-Taste zum Schließen.
  * 1-Klick-*„Mir zuweisen“* (`#btn-assign-to-me`) funktioniert weiterhin direkt ohne Öffnen des Zuweisungs-Drawers.
  * `collision.js` steuert neben den einzelnen Bannern den Sichtbarkeitszustand (`.has-active-alert`) des sticky Warn-Containers.
* **i18n (`lang/de/tickets.php` & `lang/en/tickets.php`):**
  * Neue Schlüssel für `sla_profile_label`, `meta_version`, `escalations_heading`, `escalations_active_badge`, `drawer_assign_heading`, `drawer_assign_label`, `drawer_macro_heading`, `drawer_macro_label`, `sticky_assign_toggle_title`, `sticky_macro_toggle_btn` synchron in DE und EN.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Alle Formulare und Aktionen prüfen weiterhin unverändert Rollen-, Permission- (`ticket.assign`, `ticket.transfer_center`, `macro.use`, `sla.override`, `problem.*`, `major_incident.declare`) und `isReadOnly()`-Grenzen.
- [x] **Vertrauliche Service-Center & 4AP:** Unverändert; keine Lockerung von Zugriffs- oder Sichtbarkeitsgrenzen.
- [x] **SSRF, Secrets & Anti-Credential-Rebinding:** Nicht betroffen; externe Bridge-URLs im Major-Incident-Abschnitt nutzen weiterhin `UrlSafetyValidator::isSafeHttpUrl()` und `safe_href()`.
- [x] **Uploads, Downloads & XSS:** Null `<script>`/`<style>`/`on*=` in `views/tickets/show.php`; alle Ausgaben über `e()` / `_e()`; keine `#hex`-Werte in CSS-Änderungen; keine Emojis/Unicode-Pfeile.

---

## 8. Abnahmekriterien & Testfälle

- [x] Ticket-Kopf enthält ausschließlich Ticketnummer, Status-Badge und Titel (keine doppelten Typ-/Prioritäts-/Versions-Badges, keine blaue SLA-Pausen-Infobox).
- [x] *„Fristen“*-Kopf zeigt links nur *„Fristen“* und rechts das Ticket-Status-Badge (inkl. *Warten auf ...*) + kompaktes SLA-Badge; Profilname steht innen; Version (`vX`) steht in *„Klassifizierung“*.
- [x] *„Großstörungen & Wartung“*, *„Problem Management (RCA)“* und *„Großstörung (Major Incident)“* sind in einer Karte *„Eskalation & Verknüpfungen“* konsolidiert (bei Serviceanfragen ohne Problem/Major-Incident-Sektionen).
- [x] Rechte Seitenleiste ist sticky (`.ticket-detail-sidebar`) mit eigenem Scrollbereich bei Überhöhe und sauberem Responsive-Fallback.
- [x] Collision-Detection (`#collision-banner`) und Veraltet-Warnung (`#outdated-banner`) liegen im sticky Container `.ticket-live-alerts-sticky` und bleiben beim Scrollen sichtbar.
- [x] Ticket-Footer ist einzeilig mit Status-Primärgruppe links sowie *„Mir zuweisen“* + Drawer-Buttons (*Zuweisen*, *Center wechseln*, *Makro*) rechts.
- [x] Automatisierte Unit-Tests (`tests/Unit/TicketDetailErgonomicsTest.php`) sowie bestehende Tests (`CannedResponsesAndMacrosTest`, `CollapsibleTicketHistoryTest`) bestehen vollständig.
- [x] `php bin/verify_docs.php` (`Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
