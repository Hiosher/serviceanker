# [F-023] Ticket-Ergonomie: Fixe Schnellaktions-Fußzeile & Einklappbare Seitenleisten-Karten

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Incident Management, Service Request Management, Service Desk
* **Verwandte Features:** F-002 (ESM & Service Center), F-013 (E-Mail-Kommunikation), F-022 (Reply/Forward Threading)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
In der Ticket-Bearbeitung (`/tickets/{id}`) ist die Detailansicht durch die Vielzahl an ITIL-Funktionen (SLA-Netto-Monitor, Teilaufgaben, CI-Klassifizierung, Service-Center-Zuordnung, Großstörungen/Wartungsfenster, Dateianhänge sowie die gesamte Kommunikations-Timeline) vertikal sehr lang.
Bearbeiter mussten bisher für die häufigsten Routine-Aktionen – insbesondere **Statuswechsel** und **Bearbeiterzuweisung** – wiederholt weit nach unten scrollen. Dies verlangsamt den Arbeitsfluss bei der Bearbeitung von Tickets erheblich.

Mit F-023 wird die Ticket-Ergonomie grundlegend optimiert:
1. **Fixe Aktions-Fußzeile (Sticky Action Bar):** Die Kernaktionen (Statuswechsel, Zuweisung inkl. 1-Klick „Mir zuweisen“ sowie Service-Center-Transfer) werden in einer permanent am unteren Bildschirmrand fixierten Fußzeile bereitgestellt.
2. **Kompakter Drawer für Folge-Eingaben:** Benötigt ein Statuswechsel Pflichtangaben (z. B. Lösungstext bei Status *Gelöst* oder Pausierungskommentar) oder wird ein Service-Center-Transfer initiiert, öffnet sich direkt über der Leiste ein eleganter, kompakter Drawer.
3. **Einklappbare Seitenleisten-Karten (Collapsible Cards):** Die verbleibenden Informations- und Metadatenkarten der rechten Seitenleiste (Fristen/SLA, Teilaufgaben, Klassifizierung & CIs, Großstörungen & Wartung, Dateianhänge) werden auf native HTML5-`<details>`-Elemente umgestellt und sind im Standard eingeklappt, um maximale Übersicht zu gewährleisten.

### User Stories
* **Als Agent / Bearbeiter** möchte ich den Ticket-Status und die Zuweisung jederzeit direkt am unteren Bildschirmrand vornehmen können, ohne scrollen zu müssen, um Tickets schneller und ergonomischer zu bearbeiten.
* **Als Agent / Bearbeiter** möchte ich mich mit einem einzigen Klick („Mir zuweisen“) als Bearbeiter eintragen können, um unnötige Dropdown-Auswahlen zu vermeiden.
* **Als Agent / Bearbeiter** möchte ich eine aufgeräumte rechte Seitenleiste mit einklappbaren Karten haben, die mir auf einen Blick die wichtigsten Kennzahlen (z. B. SLA-Verbrauch, Anzahl Teilaufgaben oder Anhänge) im Kartenkopf anzeigt.

---

## 2. Rollen & Berechtigungen (RBAC)

Die Berechtigungsprüfung orientiert sich an den bestehenden Rechten:

| Rolle | Berechtigung / Sichtbarkeit | Berechtigungs-Prüfung |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf alle Aktionen in Fußzeile und Seitenleiste | `ticket.assign`, `ticket.transfer_center` |
| **Teamlead** | Statuswechsel, Zuweisung im Team, Center-Transfer | `ticket.assign`, `ticket.transfer_center` |
| **Agent** | Statuswechsel, Zuweisung, Center-Transfer (gemäß Permissions) | `ticket.assign`, `ticket.transfer_center` |
| **Approver** | Lesezugriff, Genehmigungen | Keine Schreibaktionen in Fußzeile |
| **Requester** | Eingeschränkte Kundenansicht (Standard-Portal) | Keine Fußzeilen-Aktionen |
| **Revisor** | Reiner Prüfmodus (Read-Only) | Fußzeile ausgeblendet / schreibgeschützt |

---

## 3. Datenbank-Design & Migrationen

Keine neuen Datenbanktabellen oder Schema-Änderungen erforderlich. Das Feature nutzt die bestehenden Endpunkte und Datenstrukturen (`/tickets/{id}/status`, `/tickets/{id}/assign`, `/tickets/{id}/transfer-center`).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Bestehende Enums und DTOs bleiben unverändert erhalten:
* `App\Enums\TicketStatus` (inkl. `requiresResolutionSummary()`, `pausesSla()`)
* `App\Enums\UserRole`
* `App\DTOs\TicketStatusUpdateDto`, `App\DTOs\TicketAssignmentDto`, `App\DTOs\TicketTransferCenterDto`

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Die Verarbeitung erfolgt über die bestehenden atomaren Services:
* `App\Services\TicketStateMachine`
* `App\Services\TicketService`
* `App\Services\AuditService` / `AuditLogRepository`

---

## 6. Controller, Views & Frontend-Architektur

* **Views (`views/tickets/show.php`):**
  * Umstellung der Seitenleistenkarten auf `<details class="card card-collapsible">` mit `<summary class="card-header cursor-pointer flex-between">`.
  * Integration der fixen Fußzeile `<div class="ticket-sticky-footer">` mit Schnellzugriffen auf Status, Zuweisung („Mir zuweisen“) und Service-Center-Transfer mit aufklappbarem Drawer.
  * Ergonomische 2-Zeilen-Struktur (`.ticket-sticky-row`): Zeile 1 für Ticket-Lebenszyklus (Status & Center-Wechsel) und Zeile 2 für Zuständigkeit & Schnellaktionen (Zuweisung & Makros), um Layout-Shifts beim Ein-/Ausklappen der Haupt-Sidebar zu eliminieren.
* **Styles (`public/assets/css/components.css`):**
  * `.card-collapsible`: Styling für `<details>` und `<summary>` inklusive rotierendem Chevron und sauberem Border-Handling im geöffneten Zustand.
  * `.ticket-sticky-footer`: Fixierung am unteren Viewport (`position: sticky; bottom: 0;`), Schatten, 2-zeiliges Flex-Spalten-Layout (`.ticket-sticky-row`), Drawer-Panel für Pflichtfelder.
* **JavaScript (`public/assets/js/modules/collision.js` & `public/assets/js/modules/ticket_actions.js`):**
  * Automatisches Aufklappen des Drawers, falls der neu gewählte Status Pflichtfelder (Lösungstext) erfordert.
  * 1-Klick-Handling für „Mir zuweisen“.
  * Beibehaltung der kollaborativen Versionsprüfung (`data-collision-watch="true"`).

---

## 7. Abnahmekriterien & Testfälle

- [x] Die 5 Seitenleisten-Karten (Fristen, Teilaufgaben, Klassifizierung, Großstörungen, Anhänge) sind im Standard eingeklappt und lassen sich per Klick öffnen/schließen.
- [x] Die Fußzeile bleibt beim Scrollen permanent am unteren Bildschirmrand sichtbar.
- [x] Statuswechsel funktioniert inklusive Pflichtfeldvalidierung (Lösungstext bei *Gelöst*).
- [x] Bearbeiterzuweisung funktioniert direkt aus der Fußzeile (inklusive „Mir zuweisen“).
- [x] Service-Center-Wechsel ist über den Footer-Drawer mit Begründungs-Pflichtfeld möglich.
- [x] `php bin/verify_docs.php` läuft ohne Fehler durch.
