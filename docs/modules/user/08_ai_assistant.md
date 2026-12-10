# Modul-Handbuch (Benutzer): 08. Künstliche Intelligenz & LLM-Assistenz

> **Version:** 1.1.0  
> **Zielgruppe:** Requester (Semantische Suche), Agent, Teamlead, Approver (Fachprüfer Beschaffung), Revisor  
> **Gültigkeitsbereich:** Fachliche Nutzung des Systemmoduls `SystemModule::AI_ASSISTANT` (`ai_assistant`)  
> **Verwandte Dokumente:** [Admin-Handbuch: KI & LLM-Assistenz](../admin/08_ai_assistant.md) · [Benutzer-Handbuch](../../USER_MANUAL.md)

---

## 1. Modul-Steckbrief & Routen

Das Modul **Künstliche Intelligenz & LLM-Assistenz (`ai_assistant`)** unterstützt Endanwender, Support-Bearbeiter und Fachprüfer mit sechs spezialisierten, aufgabenspezifischen KI-Assistenten. Alle Funktionen folgen strikt den **6 verbindlichen KI-Leitplanken** von ServiceAnker (`docs/ai_guidelines.md`): **Human-in-the-Loop** (keine autonomen Schreibaktionen ohne menschliche Bestätigung), **Assistenz-Doktrin** (ausschließlich bearbeitbare Entwürfe), **On-Premise / Ollama-First** (Datensouveränität), **Prompt-Delimiter-Isolation** sowie vollständige **Revisionssicherheit** im Audit-Log.

| Funktionsbereich | URL-Pfad | Zuständiger Controller | Primäre Zielgruppe |
| :--- | :--- | :--- | :--- |
| **Semantische Lösungssuche & Deflection** | `/api/deflection/suggest`, `/api/search/smart` | `DeflectionController`, `SmartSearchApiController` | Requester, Agent |
| **KI-Ticket-Zusammenfassung (3-Punkte-Digest)** | `/api/tickets/{id}/ai/summary` | `TicketAiApiController` | Agent, Teamlead, Approver |
| **KI-Triage & Kategorisierungsvorschlag** | `/api/tickets/{id}/ai/triage` | `TicketAiApiController` | Agent, Teamlead |
| **KI-Antwort- & E-Mail-Entwurf** | `/api/tickets/{id}/ai/reply` | `TicketAiApiController` | Agent, Teamlead |
| **KI-Wissensartikel-Entwurf (KB-Draft)** | `/api/tickets/{id}/ai/kb-draft` | `TicketAiApiController` | Agent, Teamlead |
| **KI-Dokumentenanalyse in der Beschaffung** | `/api/app-procurement/{id}/analyze-doc` | `AppProcurementApiController` | Requester, Agent, Approver |

---

## 2. Konzepte, Datenmodell & Status-Lebenszyklus

### 2.1 Die 6 KI-Aufgabenprofile (`AiTask`)
1. **Semantische Suche & Deflection (`search_deflection`):** Übersetzt umgangssprachliche Problembeschreibungen des Melders in präzise Fachbegriffe und Keywords, um passende Wissensartikel und Servicekatalog-Leistungen vorzuschlagen.
2. **Ticket-Zusammenfassung (`ticket_summary`):** Verdichtet lange Ticketverläufe auf drei strukturierte Kernaussagen: *1. Ausgangsproblem*, *2. Bisherige Schritte*, *3. Nächster offener Punkt*.
3. **Intelligente Triage (`ticket_triage`):** Schlägt anhand von Titel und Beschreibung die passende Kategorie, Dringlichkeit, Auswirkung sowie das zuständige Service-Center inklusive Begründung vor.
4. **E-Mail- & Kommentar-Antwortvorschlag (`reply_suggestion`):** Formuliert einen höflichen, fachlich fundierten Antwortentwurf in der „Du“-Ansprache unter Einbeziehung verknüpfter Wissensartikel.
5. **KB-Artikel-Generator (`kb_draft`):** Erstellt aus einem erfolgreich gelösten Ticket einen anonymisierten Entwurf für die Wissensdatenbank (Problem, Ursache, Schritt-für-Schritt-Lösung).
6. **Beschaffungs-Dokumentenanalyse (`procurement_doc_analysis`):** Extrahiert aus hochgeladenen Herstellerdokumenten (TOMs, AVV, Architekturblätter, Angebote) strukturierte Felder für den Intake-Fragebogen oder die Fach-Gates (ISB, Datenschutz, Architektur, Einkauf) inklusive exaktem Quellenbeleg.

### 2.2 Verbindliches Human-in-the-Loop-Prinzip
Kein KI-Assistent ändert jemals selbstständig einen Ticketstatus, versendet eine E-Mail oder trifft eine Freigabeentscheidung. Jede KI-Ausgabe landet als **editierbarer Entwurf (Draft)** in deinem Formularfeld. Erst wenn du den Vorschlag geprüft, bei Bedarf angepasst und aktiv gespeichert hast, wird die Aktion wirksam.

---

## 3. Schritt-für-Schritt-Workflows je Rolle

### 3.1 Für Support-Bearbeiter & Teamleads (Agents & Teamleads): KI im Ticket-Alltag nutzen
1. **Lange Tickets in Sekunden erfassen (`/tickets/{id}`):**
   * Übernimmst du ein Ticket mit vielen Kommentaren (z. B. bei Schichtübergabe oder Eskalation), klicke oben im Ticket-Kopfbereich auf **„KI-Zusammenfassung“**.
   * Das System blendet den kompakten 3-Punkte-Überblick ein, ohne dass du dutzende Nachrichten einzeln lesen musst.
2. **Triage-Vorschlag prüfen & übernehmen:**
   * Klicke in einem neuen, noch unklassifizierten Ticket auf **„KI-Triage vorschlagen“**.
   * Prüfe die vorgeschlagene Kategorie, Priorität und das Ziel-Service-Center. Mit einem Klick auf **„Vorschlag in Formular übernehmen“** werden die Dropdown-Felder vorbefüllt.
3. **Antwortentwurf generieren lassen:**
   * Klicke oberhalb des Kommentar- oder E-Mail-Editors auf **„KI-Antwort vorschlagen“** (optional mit kurzem Stichworthinweis wie *„Bitte um Neustart und Screenshot“*).
   * Der generierte Text wird direkt in das Textfeld eingefügt. Prüfe den Inhalt vor dem Absenden sorgfältig.
4. **Wissensartikel aus gelöstem Ticket ableiten:**
   * Klicke in einem gelösten Ticket auf **„KI: KB-Entwurf erstellen“**. Du wirst mit den vorbefüllten, bereinigten Feldern auf die Erstellungsseite der Wissensdatenbank (`/kb/create`) geleitet.

### 3.2 Für Antragsteller & Fachprüfer in der Anwendungsbeschaffung (`/app-procurement/{id}`)
1. Lade im Dossier ein Herstellerdokument (z. B. *Sicherheitskonzept / TOMs*, *AV-Vertrag*, *Leistungsbeschreibung*) als PDF oder Textdatei hoch.
2. Klicke im Intake-Formular oder in deinem aktiven Prüf-Gate (z. B. *Informationssicherheit* oder *Datenschutz*) auf **„Dokument per KI auswerten“**.
3. Die erkannten Werte werden als Vorschläge mit **Quellenangabe (Fundstelle im Dokument)** angezeigt und können per Klick in die Prüffelder übernommen werden.

---

## 4. Modul-Integrationen, SLAs & Benachrichtigungen

* **Graceful Degradation (Ausfallsicherheit):** Ist das lokale LLM-Backend (z. B. Ollama) kurzzeitig nicht erreichbar oder ein einzelnes Aufgabenprofil vom Administrator deaktiviert, arbeitet ServiceAnker unterbrechungsfrei weiter – die intelligente Suche fällt beispielsweise nahtlos auf die deterministische Volltext- und Keyword-Suche zurück.
* **Revisionssicherheit (`AuditLogController`):** Jeder Aufruf eines KI-Assistenten protokolliert im Audit-Log transparent den verwendeten Task-Typ, das Modell, die Antwortzeit sowie den Hinweis, ob ein Vorschlag generiert wurde.

---

## 5. Best Practices & Häufige Fragen (FAQ)

* **Werden Ticketdaten bei der KI-Nutzung an externe Cloud-Anbieter übertragen?**  
  ServiceAnker verfolgt eine strikte **On-Premise / Ollama-First-Architektur**. Standardmäßig erfolgt die Verarbeitung lokal auf eurer eigenen Infrastruktur. Zusätzlich entfernt die integrierte PII-Bereinigung sensible Muster vor der Modellverarbeitung.
* **Warum sehe ich den Button „KI-Antwort vorschlagen“ in meinem Ticket nicht?**  
  Der Administrator kann jedes der sechs KI-Aufgabenprofile unter `/admin/llm` einzeln aktivieren oder deaktivieren. Zudem steht die Funktion nur Benutzern mit der Berechtigung `ai.assistant.use` zur Verfügung.
