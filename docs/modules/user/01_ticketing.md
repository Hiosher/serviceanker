# Modul-Handbuch (Benutzer): 01. Incident- & Request-Management (Ticketing)

> **Version:** 1.6.0  
> **Zielgruppe:** Requester, Agent, Teamlead, Approver, Revisor  
> **Gültigkeitsbereich:** Fachliche Nutzung des Systemmoduls `SystemModule::TICKETING` (`ticketing`)  
> **Verwandte Dokumente:** [Admin-Handbuch: Ticketing](../admin/01_ticketing.md) · [Benutzer-Handbuch](../../USER_MANUAL.md)

---

## 1. Modul-Steckbrief & Routen

Das Modul **Incident- & Request-Management (`ticketing`)** ist das operative Herzstück des IT- und Enterprise-Service-Desks in ServiceAnker. Es trennt strikt zwischen **Störungen (Incidents)** zur schnellstmöglichen Wiederherstellung unterbrochener Services und **Serviceanfragen (Service Requests)** zur standardisierten Bereitstellung neuer Leistungen über den Servicekatalog – inklusive dynamischer Formulare, paralleler DAG-Workflows, Netto-SLA-Überwachung und bidirektionaler E-Mail-Kommunikation.

| Funktionsbereich | URL-Pfad | Zuständiger Controller | Primäre Zielgruppe |
| :--- | :--- | :--- | :--- |
| **Ticket-Übersicht & Warteschlangen** | `/tickets` | `TicketController` | Requester, Agent, Teamlead, Revisor |
| **Störung melden (Incident)** | `/tickets/create-incident` | `TicketController` | Requester, Agent |
| **Serviceanfrage stellen (Katalog)** | `/tickets/create-request` | `TicketController` | Requester, Agent |
| **Ticket-Detailansicht & Bearbeitung** | `/tickets/{id}` | `TicketController` | Requester, Agent, Teamlead, Approver |
| **Statuswechsel, Zuweisung, Umklassifizierung & Transfer** | `/tickets/{id}/status`, `/tickets/{id}/assign`, `/tickets/{id}/reclassify`, `/tickets/{id}/transfer` | `TicketController` | Agent, Teamlead, Requester (Reopen/Close) |
| **Kommentare, E-Mail-Antwort & Anhänge** | `/tickets/{id}/comments`, `/tickets/{id}/email`, `/tickets/attachments/{id}` | `TicketController` | Requester, Agent, Teamlead |
| **Teilaufgaben (Subtasks) & Verknüpfungen** | `/tickets/{id}/subtasks`, `/tickets/{id}/link` | `TicketController` | Agent, Teamlead |
| **Echtzeit-Kollisionsschutz (Locking)** | `/api/tickets/{id}/heartbeat` | `CollisionController` | Agent, Teamlead |

---

## 2. Konzepte, Datenmodell & Status-Lebenszyklus

### 2.1 Vorgangstypen & Nummerierungsschema
* **Störung (`INC#YYYY-MM-DD-lfd.Nummer`):** Ungeplante Unterbrechung oder Qualitätsminderung eines IT-Services. Die Priorität (`P1 Kritisch` bis `P4 Niedrig`) berechnet sich automatisch aus **Auswirkung (Impact)** × **Dringlichkeit (Urgency)**.
* **Service Request (`SRQ#YYYY-MM-DD-lfd.Nummer`):** Standardisierte Bestellung aus dem Servicekatalog (z. B. Hardware, Software, Zutrittsrecht) auf Basis hinterlegter Formular- und Workflow-Vorlagen.

### 2.2 Der ITIL-Ticket-Lebenszyklus (`TicketStatus`)
Je nach Systemkonfiguration (`/admin/settings?tab=transitions`) arbeitet das System im strikten **ITIL-Modus** oder im **Individuellen / Praxis-Modus**:

```mermaid
stateDiagram-v2
    [*] --> new : Ticket erstellt
    new --> in_progress : Übernahme / Zuweisung
    in_progress --> pending_customer : Rückfrage an Melder (SLA pausiert)
    in_progress --> pending_vendor : Warten auf Lieferant (SLA pausiert)
    in_progress --> pending_approval : Genehmigung angefordert (SLA pausiert)
    pending_customer --> in_progress : Melder antwortet (Auto-Resume)
    pending_vendor --> in_progress : Verifizierter Thread-Kontakt antwortet
    pending_approval --> in_progress : Genehmigt
    pending_approval --> rejected : Abgelehnt
    in_progress --> resolved : Lösung dokumentiert
    resolved --> closed : Lösung bestätigt (Melder/Auto)
    resolved --> in_progress : Wiedereröffnet (Reopen durch Melder)
```

### 2.3 Netto-SLA-Zeiten & Fristen-Pausierung
* **Reaktionszeit (First Response)** und **Lösungszeit (Resolution Time)** zählen ausschließlich innerhalb der Geschäftszeiten des zuständigen Service-Centers (abzüglich Wochenenden und regionaler Feiertage).
* **Automatische SLA-Pause:** Sobald ein Ticket im Status `pending_customer`, `pending_vendor`, `pending_approval` steht oder ein verknüpftes CMDB-Asset sich in einem aktiven Wartungsfenster befindet, wird die SLA-Uhr sekundengenau angehalten. Eingehende E-Mails unbekannter Dritter bei nicht-vertraulichen Service-Centern werden ausschließlich als interne Notiz und interner Anhang dokumentiert, ohne Ticketstatus oder Benachrichtigungen auszulösen; im Status `pending_vendor` setzen ausschließlich aktiv angeschriebene Thread-Kontakte oder Melder den Vorgang automatisch fort.
* **Fristfreie Vorlagen (`is_sla_exempt`):** Bestimmte Katalog-Vorlagen können vom Administrator als fristfrei gekennzeichnet sein und zeigen in der Seitenleiste das Badge *„Keine Frist (SLA deaktiviert)“*.

---

## 3. Schritt-für-Schritt-Workflows je Rolle

### 3.1 Für Endanwender (Requester): Störung melden & Service bestellen
1. **Störung melden (`/tickets/create-incident`):**
   * Die Erfassung folgt demselben **2-Spalten-Layout** wie die Ticket-Bearbeitungssicht: links führt der 3-Stufen-Einstieg durch **Stufe 1 (Einstiegsbereich)**, **Stufe 2 (optionale Störungsvorlage, datensparsame Geräte-/Anwendungs-Auswahl & Live-Zuständigkeitsanzeige bzw. bewusste Pflichtauswahl des Service-Centers ab 2 wählbaren Centern ohne Vorbelegung und ohne Kategorie-Zwang)** sowie **Stufe 3 (Betreff inkl. *Smart-Search Ticket Deflection* & Beschreibung mit `Strg+V`-Screenshot-Einfügen)**; rechts in der mitlaufenden Seitenleiste liegen einheitlich die einklappbaren Karten **Melder & Mitmelder**, **Klassifizierung**, **Verknüpfte Geräte / Systeme (CMDB)** und **Dateianhänge**.
   * Hilft ein angezeigter Wissensartikel, klicke auf **„Problem gelöst (kein Ticket nötig)“**. Andernfalls ergänze die Beschreibung, beantworte direkt darunter in Schritt 3 die zwei objektiven Fragen (**„Wer ist betroffen?“** und **„Kannst du weiterarbeiten?“**, bewusst auf den niedrigsten Stufen zum gezielten Hochstufen vorbelegt – die Karte **Klassifizierung** rechts spiegelt Auswirkung, Dringlichkeit und Priorität live), gib optional unter **Melder & Mitmelder** eine andere Person (*Im Namen von*) bzw. bis zu 20 **Mitmelder** an (sofern im zuständigen Service-Center freigegeben), füge unter **Dateianhänge** Dateien hinzu und klicke in der fixen Fußzeile auf **Störung melden**. Im geöffneten Ticket erscheinen deine ursprünglichen Angaben (beide Antworten, Bereich, Vorlage, gewähltes Gerät / Anwendung und dein Standort zum Meldezeitpunkt) unveränderlich unterhalb der Beschreibung im Block **„Angaben bei Erfassung“**; Bearbeiter sehen bei verknüpften Geräten zudem direkt im Ticket und im Transfer-Panel das ggf. hinterlegte **2nd-Level-Service-Center**.
2. **Serviceanfrage stellen (`/tickets/create-request`):**
   * Wähle im Katalog die gewünschte Leistung aus.
   * Im identischen 2-Spalten-Formular füllst du links **Betreff**, **Begründung** (ebenfalls mit `Strg+V`-Screenshot-Paste) sowie – sofern vorhanden – die separate Karte **Zusatzangaben** direkt darunter aus (inkl. eventueller CMDB-Asset-Auswahl und abhängiger Pflichtfelder). Rechts steuerst du an derselben Stelle **Melder & Mitmelder** (sofern Center und Vorlage dies erlauben), **Klassifizierung** und **Dateianhänge**, und reichst die Anfrage über die fixe Fußzeile ein.
3. **Rückfragen beantworten, Mitmelder verwalten & Lösung bestätigen (`/tickets/{id}`):**
   * Steht dein Ticket auf *Warten auf Rückmeldung*, können sowohl Hauptmelder als auch aktive Mitmelder einen Kommentar schreiben oder direkt per E-Mail antworten – das Ticket wechselt dadurch automatisch zurück auf *In Bearbeitung*.
   * In der Ticket-Übersicht findest du mitgemeldete Vorgänge in **„Meine Tickets“** (Badge *Mitmelder* / *Im Auftrag*) sowie über den Schnellfilter **„Mitgemeldet“**. Hauptmelder verwalten Mitmelder offener Tickets in der Seitenleisten-Karte **„Melder & Mitmelder“**; Mitmelder können sich jederzeit selbst über **„Ticket verlassen“** austragen.
   * Ist das Ticket *Gelöst*, klicke auf **„Lösung bestätigen & Schließen“** oder antworte öffentlich im Portal bzw. per E-Mail, um das Ticket automatisch wiederzueröffnen (sofern die Melder-Matrix dies zulässt). Erfolgt bis zum angezeigten automatischen Schließdatum keine Rückmeldung, wird das Ticket (ggf. nach vorheriger Erinnerungs-E-Mail an alle aktiven Melder) automatisch geschlossen; Bearbeiter können das automatische Schließen am Ticket bei Bedarf dauerhaft aussetzen.

### 3.2 Für Bearbeiter & Teamleads (Agents & Teamleads): Effiziente Ticketbearbeitung
1. **Warteschlange, Spaltenkopf-Filter & individuelle Spalten nutzen (`/tickets`):**
   * Suche über das einheitliche Suchfeld links oben (Tastenkürzel `/`), filtere per 1-Klick direkt in den Spaltenköpfen (*Service-Center*, *Typ*, *Priorität*, *Status* inkl. *Alle offenen* / *Frist pausiert*, *Bearbeiter*) und nutze die Ansichts-Tabs **„Aktion erforderlich“** (Badge *Kundenantwort* & fällige Wiedervorlagen; zukünftige Wiedervorlagen werden gezielt gesnoozt), **„Ungelesen“** (blauer Punkt), **„Warten auf Rückmeldung“**, **„Wiedervorlagen“** (*Meine & unzugewiesene* / *Alle im Service-Center* inkl. optionalem *„Geplante ausblenden“*-Schalter), **„Hinzugezogen / Zuarbeiten“** sowie **„Offene Genehmigungen“**.
   * Über **„Spalten“** im Tabellenkopf passt du sichtbare Spalten (inkl. *Wiedervorlage* und *Erstellt am*) und deren Reihenfolge per Drag & Drop oder Hoch-/Runter-Buttons dauerhaft für dein Benutzerkonto an. Die Kennzahlenleiste zählt dabei exakt die für dich sichtbaren Tickets inkl. aktiv gewähltem Service-Center.
2. **Ticket übernehmen, Wiedervorlagen planen, mitlaufende Seitenleiste & Kollisionsschutz beachten (`/tickets/{id}`):**
   * Klicke in der einzeiligen Schnellaktions-Fußzeile (Sticky Action Bar) unten rechts direkt auf **„Mir zuweisen“** oder öffne über **„Wiedervorlage“**, **„Zuweisen“**, **„Hinzuziehen“**, **„Genehmigung“**, **„Center wechseln“** bzw. **„Makro“** das jeweilige Aktions-Panel. Wiedervorlagen (rein intern, für Melder unsichtbar) lassen sich mit Datum/Uhrzeit, 1-Klick-Werktags-Schnellwahl und interner Notiz auch direkt beim Statuswechsel auf *Warten*, beim E-Mail-Versand sowie als Massenaktion oder Makro-Schritt setzen; bei Fälligkeit rücken sie mit Banner, Dashboard-Kachel, Sidebar-Badge und einmaliger E-Mail-Erinnerung wieder in den Fokus (optional mit stillem Rückwechsel auf *In Bearbeitung* und automatischem Aufheben bei vorzeitiger Antwort).
   * Die rechte Seitenleiste (*Fristen* mit Status- & kompaktem SLA-Badge, *Beteiligte & Zuarbeiten*, *Klassifizierung*, konsolidierte Karte *Eskalation & Verknüpfungen*, *Dateianhänge*) läuft beim Herunterscrollen immer mit.
   * Bearbeitet bereits ein Kollege dasselbe Ticket oder wurde es zwischenzeitlich geändert, bleibt das gelbe bzw. rote Warnbanner (*Agent Collision Detection*) beim Scrollen stets oben am Bildschirmrand sichtbar.
3. **Kommunikation: Öffentlich, Intern & E-Mail-Threading:**
   * **Öffentlicher Kommentar:** Sichtbar für den Melder im Portal und per Benachrichtigung.
   * **Interne Notiz:** Nur für Support-Mitarbeiter sichtbar (ideal für technische Übergaben).
   * **E-Mail senden / Antworten / Weiterleiten:** Nutze im Ticketverlauf direkt an einer eingegangenen E-Mail die Buttons **Antworten** (`Re:`) oder **Weiterleiten** (`WG:`), um mit dem Melder oder externen Dritten (z. B. Herstellersupport) über die offizielle Service-Center-Adresse zu korrespondieren. Bei E-Mails an den *Melder* werden aktive Mitmelder automatisch im `CC`-Feld vorbelegt (und beim Wechsel auf *Externer Dritter* zum Datenschutz automatisch geleert).
4. **Mitmelder & Hauptmelder, Beteiligte hinzuziehen, Ad-hoc-Genehmigungen, Teilaufgaben & Service-Center-Transfer:**
   * **Melder & Mitmelder:** In der Seitenleisten-Karte **„Melder & Mitmelder“** verwaltest du bis zu 20 aktive Mitmelder (in vertraulichen Centern nach ausdrücklicher Bestätigung) und kannst bei offenen Tickets den **Hauptmelder wechseln** (optional unter Beibehaltung des bisherigen Hauptmelders als Mitmelder). Hauptmelder, Ersteller und Mitmelder bleiben per Vier-Augen-Prinzip und Anti-Leak-Sperre von Genehmigungen und internen Zuarbeiten am selben Ticket ausgeschlossen.
   * **Beteiligte & Zuarbeiten:** Über **„Hinzuziehen“** bindest du Personen (auch aus dem Fachbereich), Gruppen, organisatorische Stellen oder ein weiteres Service-Center direkt für interne Zuarbeiten ein, ohne das Ticket abzugeben. Hinzugezogene können intern kommentieren und ihre Zuarbeit als erledigt markieren; offene Zuarbeiten sperren den Ticket-Abschluss nicht.
   * **Ad-hoc-Genehmigungen:** Über **„Genehmigung“** forderst du während der Bearbeitung Freigaben bei Personen (inkl. Stellvertreter), dem Vorgesetzten des Melders, Stellen oder Gruppen (inkl. Mehr-Augen-Quorum) an. Solange eine Genehmigung offen ist, ist der Übergang auf *Gelöst* oder *Geschlossen* gesperrt; offene Anfragen können begründet storniert werden.
   * **Teilaufgaben, Umklassifizierung & Transfer:** Lege in der rechten Seitenleiste **Teilaufgaben** an und hake diese schrittweise ab. Wurde eine Störung versehentlich als Service-Anfrage (`SRQ#`) oder eine Anfrage als Störung (`INC#`) erfasst, wandle den Vorgang über **„Umklassifizieren“** (`ticket.reclassify`) verlustfrei um – die alte Nummer bleibt dauerhaft als **Nummern-Alias** aktiv (inkl. E-Mail-Antworten, Suche und `/tickets/ref/{nummer}`), Ursprungs-Zusatzfelder bleiben schreibgeschützt erhalten, und über **„Eskalation & Verknüpfungen“** stehen auch bei Anfragen kombinierte 1-Schritt-Aktionen für Großstörung/Problem sowie die Anzeige und Anlage verknüpfter Change Requests (`CHG#`) bereit. Gehört ein Vorgang dauerhaft in einen anderen Bereich (z. B. von *IT* zu *HR*), nutze in der Fußzeile **„Center wechseln“**, wähle das Ziel-Service-Center und gib eine Übergabenotiz ein. Enthält das Ticket aktive Mitmelder und das Ziel-Center ist vertraulich oder restriktiv, entscheidest du explizit, ob die Mitmelder entfernt (Standard) oder bewusst beibehalten werden.

### 3.3 Für Freigabeberechtigte (Approver): Genehmigungsschritte entscheiden
1. Öffne das Ticket über den E-Mail-Deeplink, die Startseiten-Kachel *Offene Zuarbeiten & Genehmigungen* oder den Ticket-Filter **„Offene Genehmigungen“**.
2. Prüfe über das persönliche Aktions-Banner oben im Ticket und im Genehmigungsbereich die Antragsdaten, das Quorum (`X / Y Stimmen`) sowie eventuelle Stellvertreter-Hinweise.
3. Trage einen optionalen Kommentar (bei Ablehnung Pflichtbegründung) ein und klicke auf **Genehmigen** oder **Ablehnen** (eine Ablehnung wirkt auch im Mehr-Augen-Quorum als sofortiges Veto).

---

## 4. Modul-Integrationen, SLAs & Benachrichtigungen

* **CMDB & SACM (`03_cmdb`):** Tickets können mit 1..n Configuration Items verknüpft werden. Bei aktiven Changes oder Wartungsfenstern am Asset pausiert die Ticket-SLA automatisch.
* **Problem Management (`09_problem_management`):** Wiederkehrende Incidents lassen sich mit einem Problem (`PRB#`) verknüpfen; Workarounds und Problem-Lösungen können per 1-Klick auf alle gekoppelten Incidents übertragen werden.
* **Major Incidents (`10_major_incidents`):** Kritische P1-Störungen können direkt aus dem Ticket heraus zum Major Incident erhoben und im Live-War-Room koordiniert werden.
* **Textbausteine & Makros (`11_canned_responses_macros`):** Im Kommentarfeld stehen per `/`-Taste Textbausteine sowie in der Fußzeile 1-Klick-Aktionsmakros bereit.
* **KI-Assistenz (`08_ai_assistant`):** Unterstützt Bearbeiter auf Knopfdruck mit einer 3-Punkte-Zusammenfassung langer Verläufe, Triage-Vorschlägen, E-Mail-Antwortentwürfen und der Erstellung eines KB-Artikelentwurfs aus gelösten Tickets.

---

## 5. Best Practices & Häufige Fragen (FAQ)

* **Warum ist der Status „Gelöst (Resolved)“ ausgegraut oder wird abgelehnt?**  
  Prüfe zwei Bedingungen: Erstens müssen alle offenen **Teilaufgaben (Subtasks)** und laufenden Workflow-Schritte abgeschlossen sein. Zweitens ist beim Übergang auf *Gelöst* eine aussagekräftige **Lösungsbeschreibung (Resolution Summary)** erforderlich.
* **Warum wechselt ein Ticket von selbst von „Warten auf Rückmeldung“ auf „In Bearbeitung“?**  
  Sobald der Melder einen Kommentar im Portal absendet oder auf eine Ticket-E-Mail antwortet, reaktiviert ServiceAnker das Ticket automatisch, startet die Netto-SLA-Uhr wieder und setzt das Badge **„Kundenantwort“**.
* **Wie klappe ich bei sehr langen Tickets alle älteren Nachrichten auf?**  
  ServiceAnker klappt ältere Verlaufseinträge standardmäßig platzsparend ein und fokussiert die neueste Nachricht. Klicke oberhalb des Verlaufs auf **„Alle aufklappen“**, um die gesamte Historie am Stück zu lesen.
