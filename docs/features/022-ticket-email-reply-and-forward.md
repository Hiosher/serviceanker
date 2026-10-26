# [F-022] Antworten und Weiterleiten für in Tickets eingegangene E-Mails (Reply & Forward Threading)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Incident Management, Service Request Management, Service Desk, Information Security Management
* **Verwandte Features:** [`F-005 (Microsoft Graph & Multi-Account E-Mail-Integration)`](005-ms-graph-mail-integration.md), [`F-013 (Ticket-basierte E-Mail-Kommunikation mit Meldern und Dritten)`](013-ticket-email-communication-and-replies.md), [`M2 (Ticketing & Comments)`](../../database/migrations/002_create_tickets_and_comments.sql), [`M3 (Netto-SLA & Mail-Queue)`](../../database/migrations/003_create_sla_and_holidays.sql)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bislang war es in ServiceAnker über Feature `F-013` möglich, allgemeine E-Mails aus Tickets an den Melder oder externe Dritte zu verfassen. Gehen jedoch E-Mails in einem Ticket ein (sowohl als initiale Ticketeröffnung via E-Mail-Import als auch als Antworten im Ticketverlauf), fehlte für Support-Mitarbeiter (*Agents*) eine direkte 1-Klick-Möglichkeit, zielgerichtet **auf diese spezifische E-Mail zu antworten** oder **die eingegangene E-Mail an Dritte (z. B. 2nd-Level-Support, externe Dienstleister, Lieferanten) weiterzuleiten**.

Das manuelle Kopieren des Textes, manuelles Einfügen des Zitats, händisches Umstellen von Empfängern und Abtippen von Betreffzeilen war fehleranfällig und führte zum Verlust von RFC-5322-Threading-Headern (`In-Reply-To`, `References`).

**Kernanforderungen des Features:**
1. **Direkte Schnellaktionen an jeder eingegangenen E-Mail:**
   * Jeder E-Mail-Verlaufseintrag und die Ticket-Beschreibung (bei via E-Mail erstellten Tickets) erhalten für autorisierte Mitarbeiter die Aktionsschaltflächen *„Antworten“* und *„Weiterleiten“*.
2. **Intelligente Vorbelegung bei „Antworten“ (Reply):**
   * Automatischer Wechsel auf das E-Mail-Formular mit weichem Scrollen.
   * Automatische Erkennung des Empfängers: Handelt es sich um den Melder, wird die Option *Melder* aktiv; war der Absender ein externer Dritter, wird *Externer Empfänger* mit dessen E-Mail-Adresse und Namen vorausgewählt.
   * Automatisches Hinzufügen des Betreff-Präfixes `Re:` unter Erhalt des unverzichtbaren Ticket-Tags (z. B. `[INC-2026-00042] Re: Betreff`).
   * Sauberes RFC-Zitieren des ursprünglichen E-Mail-Textes (`> Nachrichtentext`) inkl. Kopfzeile mit Absender und Zeitstempel.
   * Platzieren des Cursors am Anfang des Textfeldes für die sofortige Eingabe der Antwort.
   * RFC-5322-Threading: Setzen des `In-Reply-To`-Headers exakt auf die `Message-ID` der beantworteten E-Mail sowie Fortführen der `References`-Kette.
3. **Intelligente Vorbelegung bei „Weiterleiten“ (Forward):**
   * Automatischer Wechsel auf das E-Mail-Formular.
   * Automatische Auswahl von *Externer Empfänger* mit geleertem und fokussiertem Empfängerfeld für die schnelle Eingabe der Zieladresse.
   * Betreff-Präfix `WG:` (z. B. `[INC-2026-00042] WG: Betreff`).
   * Formatierter Weiterleitungs-Header (*Von, Datum, Betreff, An*) und unveränderter Originalnachrichtentext.
4. **Visueller Aktions-Kontext & Zurücksetzen:**
   * Ein deutlicher Kontext-Banner über dem Formular zeigt an, auf welche E-Mail geantwortet bzw. welche weitergeleitet wird.
   * Über eine *„Zurücksetzen“*-Schaltfläche kann das Formular jederzeit wieder in den neutralen Modus zurückgesetzt werden.
5. **Vollständige Persistenz initialer E-Mails:**
   * Bei Erstellung von Tickets via `ImapIngestService` wird die Erstanfrage ebenfalls in `ticket_emails` (mit `comment_id = null`) hinterlegt, damit auch die initiale E-Mail des Melders technisch adressierbar und zitierfähig bleibt.
6. **Revisionssicheres Audit-Log & Verlauf:**
   * Ausgehende Antworten und Weiterleitungen werden im Verlauf mit `[E-Mail-Antwort an ...]` bzw. `[E-Mail-Weiterleitung an ...]` gekennzeichnet.
   * Das Audit-Log (`ticket_email_sent`) erfasst `reply_to_email_id` und `action_type`.

```mermaid
flowchart TD
    subgraph UI["Ticket-Verlauf / Beschreibung"]
        Inbound["Eingegangene E-Mail"] -->|Klick: 'Antworten'| Reply["prepareEmailReply(emailId)"]
        Inbound -->|Klick: 'Weiterleiten'| Forward["prepareEmailForward(emailId)"]
    end

    subgraph ClientLogic["Vanilla JavaScript Controller"]
        Reply --> FillReply["Formular umschalten & vorbefüllen:<br/>1. Empfänger (Melder/Extern)<br/>2. Betreff: [INC-...] Re: ...<br/>3. Zitat: > Originaltext<br/>4. in_reply_to_email_id setzen<br/>5. Cursor an Anfang fokussieren"]
        Forward --> FillFwd["Formular umschalten & vorbefüllen:<br/>1. Empfänger: Extern (fokussieren)<br/>2. Betreff: [INC-...] WG: ...<br/>3. Weiterleitungs-Header<br/>4. in_reply_to_email_id setzen"]
    end

    subgraph Backend["TicketEmailService & SmtpQueueService"]
        FillReply --> Submit["POST /tickets/{id}/email"]
        FillFwd --> Submit
        Submit --> DTO["SendTicketEmailDto(replyToEmailId, actionType)"]
        DTO --> Threading["RFC 5322 Threading:<br/>In-Reply-To = target.messageId<br/>References = target.references + target.messageId"]
        Threading --> DB["DB-Transaktion:<br/>1. ticket_comments (is_email=1)<br/>2. ticket_emails (OUTBOUND)<br/>3. Audit-Log (action_type, reply_to_email_id)<br/>4. mail_queue (inReplyToHeader)"]
    end
```

### User Stories
* **Als Agent** möchte ich bei einer Kundenrückfrage im Ticket direkt auf *„Antworten“* klicken können, damit der ursprüngliche Text zitiert und der richtige Empfänger automatisch vorausgewählt wird.
* **Als Agent** möchte ich eine eingegangene Fehlermeldung mit einem Klick an einen externen Hardware-Hersteller *„Weiterleiten“* können, ohne Betreffzeilen und Fehlertexte manuell kopieren zu müssen.
* **Als Melder oder Partner** möchte ich, dass die E-Mail-Antworten des Service-Desks als echte Threads in meinem Mail-Client erscheinen (`In-Reply-To`), damit die Konversation übersichtlich bleibt.
* **Als Revisor** möchte ich im Audit-Trail und Ticketverlauf sofort erkennen, ob eine ausgehende E-Mail eine direkte Nachricht, eine Antwort oder eine Weiterleitung war.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Permission-Slug |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Antworten und Weiterleiten aus allen Tickets. | `ticket.email.send` |
| **Teamlead** | Antworten und Weiterleiten für Tickets des eigenen Service-Centers. | `ticket.email.send` |
| **Agent** | Antworten und Weiterleiten für zugewiesene Tickets bzw. Tickets des eigenen Centers. | `ticket.email.send` |
| **Requester** | Sieht im Kundenportal den Verlauf; erhält formatierte E-Mail-Antworten. | – |
| **Revisor** | Revisionssicherer Lesezugriff auf Threading-Header, Audit-Trail und Mail-Queue. | `audit.view` |

---

## 3. Datenbank-Design & Schema-Kompatibilität

Das bestehende 3NF-Datenbankmodell aus `database/migrations/017_ticket_email_communication.sql` deckt alle erforderlichen Felder ab:
* `ticket_emails.in_reply_to`: Speichert die RFC-5322 `Message-ID` der referenzierten E-Mail.
* `ticket_emails.references_header`: Speichert die vollständige Verkettung der Thread-IDs.
* `ticket_emails.comment_id`: Ist `NULL` bei initial importierten E-Mails und verweist auf `ticket_comments.id` bei nachfolgenden Antworten.
* `audit_logs.new_values`: Speichert `reply_to_email_id` und `action_type` ('reply' | 'forward') im JSON-Payload.

---

## 4. Domänen-Schicht & DTOs

* **`App\DTOs\SendTicketEmailDto`:**
  * Erweiterung um optionale Parameter `public ?int $replyToEmailId = null` und `public ?string $actionType = null`.
  * `readonly class`, strikt typisiert, 100% abwärtskompatibel.
* **`App\Repositories\TicketEmailRepository`:**
  * `findLatestInboundByTicketId(int $ticketId): ?TicketEmail`: Findet die jüngste eingehende E-Mail eines Tickets.
  * `findInitialInboundByTicketId(int $ticketId): ?TicketEmail`: Findet die initiale Eingangs-E-Mail (`comment_id IS NULL`, `direction = 'inbound'`).
* **`App\Core\IconHelper`:**
  * Ergänzung der nativen SVG-Vektorgrafiken `reply`, `forward`, `corner-up-left` und `corner-up-right` (keine CDNs, 100% DSGVO- & Offline-konform).

---

## 5. Service-Layer, Threading & Revisionssicherheit

* **`App\Services\TicketEmailService`:**
  * **Threading-Auflösung:** Wenn `$dto->replyToEmailId` gesetzt ist, wird die referenzierte `TicketEmail` geladen, deren `messageId` als `In-Reply-To` gesetzt und der `references_header` fortgeschrieben. Ist keine ID explizit übergeben, erfolgt ein automatischer Fallback auf die jüngste eingehende E-Mail des Tickets.
  * **Verlaufskennzeichnung:** Der automatisch generierte Ticketkommentar erhält abhängig von `actionType` den sprechenden Präfix `[E-Mail-Antwort an ...]` oder `[E-Mail-Weiterleitung an ...]`.
  * **Audit-Log:** Revisionssichere Protokollierung von `reply_to_email_id` und `action_type` im selben Transaktionsblock.
  * **Mail-Queue:** Asynchrones Einreihen in `mail_queue` mit passendem `inReplyToHeader`.
* **`App\Services\ImapIngestService`:**
  * Bei Erstellung eines neuen Tickets aus einer E-Mail (Incident-Creation) wird die Ursprungs-E-Mail sofort als `TicketEmail` (`direction = INBOUND`, `commentId = null`) in der Datenbank abgelegt, sodass auch die Erstanfrage technisch referenzierbar und zitierfähig ist.

---

## 6. Controller & Views

* **`App\Controllers\TicketController`:**
  * `show()`: Übergibt `$initialInboundEmail` und vorbereitete Thread-Metadaten an das View-Template.
  * `sendEmail()`: Verarbeitet `reply_to_email_id` und `action_type` aus dem Request und gibt statusabhängige Flash-Meldungen aus.
* **`views/tickets/show.php`:**
  * Aktions-Schaltflächen *Antworten* und *Weiterleiten* mit nativen SVGs (`svg_icon('reply')`, `svg_icon('forward')`) in jedem E-Mail-Kommentar sowie in der Ticket-Erstanfragebox.
  * Context-Banner zur Signalisierung der aktiven Aktion inkl. Ein-Klick-Zurücksetzen.
  * Komfortable JavaScript-Funktionen zur Zitatgenerierung, Betreffanpassung und Cursor-Fokussierung.

---

## 7. Abnahmekriterien & Testabdeckung

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen betroffenen PHP-Klassen.
- [x] Keine Drittanbieter-Icon-Fonts oder externe CDNs; Verwendung nativer SVG-Vektorgrafiken via `IconHelper`.
- [x] Korrekte RFC-5322 Threading-Header (`In-Reply-To`, `References`) beim Antworten und Weiterleiten.
- [x] Persistierung initialer Inbound-Mails bei Ticketerstellung via `ImapIngestService`.
- [x] Vollständige Erfassung in `audit_logs` und sprechende Verlaufstexte in `ticket_comments`.
- [x] Erfolgreiche Unit-Testabdeckung in `tests/Unit/TicketEmailCommunicationTest.php`.
- [x] Dokumentations-Integritätsprüfung via `php bin/verify_docs.php` erfolgreich (`0` Fehler).
