# [F-026] Ticket-Ergonomie: Einklappbarer Verlauf & Fokus auf letzte Nachricht (Collapsible History Stream)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Incident Management, Service Request Management, Service Desk
* **Verwandte Features:** F-013 (Ticket-E-Mail-Kommunikation), F-022 (Reply/Forward Threading), F-023 (Ticket-Ergonomie & Collapsible Sidebar)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
In Tickets mit regem Informationsaustausch (z. B. langwierige Störungen, komplexe Service-Anfragen oder Abstimmungen mit externen Dienstleistern) wächst der Kommunikations- und Kommentarverlauf vertikal sehr stark an. 
Bearbeiter und Endanwender mussten bisher stets an vielen älteren Einträgen vorbeiscrollen, um den aktuellen Stand oder das Eingabeformular für neue Nachrichten zu erreichen.

Mit F-026 wird die Ticket-Ergonomie im Verlauf grundlegend optimiert:
1. **Einklappbare Verlaufseinträge (Collapsible Stream):** Alle Verlaufskarten nutzen das native HTML5-Element `<details class="comment-card comment-collapsible">` mit sauberem Akkordeon-Styling.
2. **Standard-Fokus auf den neuesten Eintrag:** Beim Öffnen eines Tickets sind sämtliche älteren Einträge im Standard eingeklappt. Lediglich der letzte (neueste) Eintrag ist standardmäßig geöffnet (`open`), sodass der aktuelle Arbeits- und Kommunikationsstand sofort präsent ist.
3. **Kompakte Vorschau im eingeklappten Zustand:** Jeder eingeklappte Eintrag zeigt im Kartenkopf neben Absender, Rollenbadge, Statusbadge (Öffentlich/Intern/E-Mail) und Zeitstempel einen dezenten Textauszug (Snippet) der Nachricht, sodass Agents den Verlauf auf einen Blick scannen können, ohne jede Nachricht einzeln öffnen zu müssen.
4. **Zentraler Umschalter („Alle aufklappen“ / „Alle einklappen“):** Über eine Schaltfläche im Kopfbereich des Verlaufs (`#btn-toggle-all-comments`) können mit einem Klick alle Einträge auf einmal geöffnet oder geschlossen werden. Der Zustand synchronisiert sich dynamisch mit manuellen Klicks auf einzelne Einträge.
5. **Aktionssicherheit & Deep Linking:** Klicks auf Schnellaktionen wie *Antworten* oder *Weiterleiten* lösen dank `event.stopPropagation()` die gewünschte E-Mail-Funktion aus, ohne den Einklappstatus der Karte ungewollt zu verändern. Wird ein Ticket mit einem Anker-Link (z. B. `#comment-123`) aufgerufen, wird der entsprechende Eintrag automatisch aufgeklappt und in den sichtbaren Bereich gescrollt.

### User Stories
* **Als Agent / Bearbeiter** möchte ich beim Öffnen eines Tickets direkt den aktuellsten Stand sehen und alte Nachrichten kompakt eingeklappt vorfinden, um schneller erfassen zu können, was als Nächstes zu tun ist.
* **Als Agent / Bearbeiter** möchte ich mit einem Klick alle Verlaufseinträge auf- oder zuklappen können, um bei Bedarf die gesamte Historie lückenlos lesen zu können.
* **Als Requester / Kunde** möchte ich eine übersichtliche Ticketansicht, die nicht von dutzenden Zwischennachrichten überfrachtet ist.

---

## 2. Rollen & Berechtigungen (RBAC)

Die Berechtigungsprüfung orientiert sich an den bestehenden Rechten:

| Rolle | Berechtigung / Sichtbarkeit | Berechtigungs-Prüfung |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf alle öffentlichen und internen Verlaufseinträge (Akkordeon) | `ticket.view.all` |
| **Teamlead** | Vollzugriff auf alle öffentlichen und internen Verlaufseinträge (Akkordeon) | `ticket.view.all` |
| **Agent** | Vollzugriff auf alle öffentlichen und internen Verlaufseinträge (Akkordeon) | `ticket.view.all` |
| **Approver** | Lesezugriff auf das Ticket | Portalansicht |
| **Requester** | Sieht nur öffentliche Verlaufseinträge; einklappbar mit Fokus auf letzten Eintrag | Eigene Tickets (`requester_id`) |
| **Revisor** | Reiner Prüfmodus (Read-Only) | `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Keine neuen Datenbanktabellen oder Schema-Änderungen erforderlich. Das Feature nutzt die bestehende Tabelle `ticket_comments` und die Sortierung `ORDER BY created_at ASC, id ASC`.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Bestehende Modelle und DTOs bleiben unverändert erhalten:
* `App\Models\TicketComment`
* `App\Core\IconHelper` (Erweitert um SVG-Icon `chevron-up`)

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Keine Änderungen an der Geschäftslogik im Service-Layer erforderlich (`TicketService::getTicketDetailsForUser`).

---

## 6. Controller, Views & Frontend-Architektur

* **Views (`views/tickets/show.php`):**
  * Umstellung der Verlaufseinträge auf `<details id="comment-{id}" class="comment-card comment-collapsible ...">`.
  * Index-Prüfung: `$isLastComment = ($commentIndex === $totalComments - 1);` setzt das Attribut `open` gezielt nur auf den letzten Eintrag.
  * Integration des Umschalter-Buttons `#btn-toggle-all-comments` im Header des Verlaufs (bei mehr als 1 Eintrag).
  * Bereitstellung von Text-Snippets (`.comment-collapsed-preview`) im Header, die bei geöffnetem Eintrag per CSS ausgeblendet werden.
  * StopPropagation an Schnellaktions-Buttons (*Antworten*, *Weiterleiten*).
* **Styles (`public/assets/css/components.css`):**
  * `details.comment-card.comment-collapsible`: Akkordeon-Styling, Null-Padding auf Kartenebene, Innenabstände für `<summary>` und `.comment-collapsible-content`.
  * `.collapse-chevron`: Animierte Rotation (90 Grad) im geöffneten Zustand (`[open]`).
  * `.comment-collapsed-preview`: Einzeilige, abgeschnittene Textvorschau mit Ellipsis, responsiv ausgeblendet auf schmalen Bildschirmen.
* **JavaScript (`public/assets/js/modules/ticket_actions.js`):**
  * `initCommentCollapsibles()`: Steuerung des Global-Umschalters (`toggleAllTicketComments()`), Zustandsprüfung über `areAllExpanded()`, `toggle`-Event-Listener auf allen `<details>`-Karten und Deep-Link-Handling für `#comment-{id}`.

---

## 7. Abnahmekriterien & Testfälle

- [x] Ältere Verlaufseinträge sind im Standard eingeklappt.
- [x] Der letzte (neueste) Eintrag ist im Standard geöffnet.
- [x] Ist nur ein einzelner Kommentar vorhanden, ist dieser geöffnet und der "Alle aufklappen"-Button wird ausgeblendet.
- [x] Einzelne Einträge lassen sich durch Klick auf die Kopfzeile öffnen und schließen.
- [x] "Alle aufklappen" öffnet sämtliche Einträge und schaltet den Button auf "Alle einklappen" um.
- [x] "Alle einklappen" schließt sämtliche Einträge.
- [x] Klicks auf *Antworten* oder *Weiterleiten* öffnen das E-Mail-Formular ohne den Akkordeonzustand der Karte umzuschalten.
- [x] Automatisierte Unit-Tests in `tests/Unit/CollapsibleTicketHistoryTest.php` laufen fehlerfrei durch.
- [x] `php bin/verify_docs.php` validiert erfolgreich.
