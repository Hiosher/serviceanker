# Modul-Handbuch (Benutzer): 08. Künstliche Intelligenz & LLM-Assistenz

> **Version:** 1.8.1  
> **Zielgruppe:** Melder (Semantische Suche), Bearbeiter, Teamleitung, Genehmiger (Fachprüfer Beschaffung), Revisor  
> **Gültigkeitsbereich:** Fachliche Nutzung des Systemmoduls `SystemModule::AI_ASSISTANT` (`ai_assistant`)  
> **Verwandte Dokumente:** [Admin-Handbuch: KI & LLM-Assistenz](../admin/08_ai_assistant.md) · [Benutzer-Handbuch](../../USER_MANUAL.md)

---

## 1. Modul-Steckbrief & Routen

Das Modul **Künstliche Intelligenz & LLM-Assistenz (`ai_assistant`)** unterstützt Endanwender, Support-Bearbeiter, Fachprüfer und Sicherheitsanalysten mit acht spezialisierten, aufgabenspezifischen KI-Assistenten. Alle Funktionen folgen strikt den **6 verbindlichen KI-Leitplanken** von ServiceAnker (`docs/ai_guidelines.md`): **Human-in-the-Loop** (keine autonomen Schreibaktionen ohne menschliche Bestätigung), **Assistenz-Doktrin** (ausschließlich bearbeitbare Entwürfe), **On-Premise / Ollama-First** (Datensouveränität), **Prompt-Delimiter-Isolation** sowie vollständige **Revisionssicherheit** im Prüfprotokoll (Audit-Log).

| Funktionsbereich | URL-Pfad | Zuständiger Controller | Primäre Zielgruppe |
| :--- | :--- | :--- | :--- |
| **Semantische Lösungssuche & Deflection** | `/api/smart-search`, `/api/deflection/track` | `SmartSearchApiController`, `DeflectionController` | Melder, Bearbeiter |
| **KI-Ticket-Zusammenfassung (3-Punkte-Digest)** | `/api/tickets/{id}/ai/summarize` | `TicketAiApiController` | Bearbeiter, Teamleitung |
| **KI-Triage & Kategorisierungsvorschlag** | `/api/tickets/{id}/ai/triage`, `/api/tickets/{id}/ai/apply-triage` | `TicketAiApiController` | Bearbeiter, Teamleitung |
| **KI-Antwort- & E-Mail-Entwurf** | `/api/tickets/{id}/ai/suggest-reply` | `TicketAiApiController` | Bearbeiter, Teamleitung |
| **KI-Wissensartikel-Entwurf (KB-Draft)** | `/api/tickets/{id}/ai/generate-kb-draft` | `TicketAiApiController` | Bearbeiter, Teamleitung |
| **KI-Dokumentenanalyse in der Beschaffung** | `/api/app-procurement/ai/prefill-intake`, `/api/app-procurement/{id}/gates/{gateId}/ai-prefill` | `AppProcurementApiController` | Melder, Bearbeiter, Genehmiger |
| **KI-Advisory-Zusammenfassung & Triage-Entwurf** | `/api/vulnerabilities/advisories/{id}/ai/{summary,triage-draft}` | `VulnerabilityApiController` | Bearbeiter, Teamleitung, Informationssicherheit |

---

## 2. Konzepte, Datenmodell & Status-Lebenszyklus

### 2.1 Die 8 KI-Aufgabenprofile (`AiTask`)
1. **Semantische Suche & Deflection (`smart_search`):** Übersetzt umgangssprachliche Problembeschreibungen des Melders in präzise Fachbegriffe und Keywords, um passende Wissensartikel und Servicekatalog-Leistungen vorzuschlagen.
2. **E-Mail- & Antwortvorschlag (`ticket_reply`):** Formuliert einen höflichen, fachlich fundierten Antwortentwurf in der „Du“-Ansprache unter Einbeziehung des Ticketverlaufs.
3. **Ticket-Zusammenfassung (`ticket_summary`):** Verdichtet lange Ticketverläufe auf drei strukturierte Kernaussagen: *1. Ausgangsproblem*, *2. Bisherige Schritte*, *3. Nächster offener Punkt*.
4. **Intelligente Triage (`ticket_triage`):** Schlägt anhand von Titel und Beschreibung den passenden Ticket-Typ (Störung vs. Service-Anfrage), die Priorität sowie die Kategorie vor.
5. **KB-Artikel-Generator (`kb_draft`):** Erstellt aus einem erfolgreich gelösten Ticket einen anonymisierten Entwurf für die Wissensdatenbank (Problem, Ursache, Schritt-für-Schritt-Lösung).
6. **Beschaffungs-Dokumentenanalyse (`procurement_doc_analysis`):** Extrahiert aus hochgeladenen Herstellerdokumenten (TOMs, AVV, Architekturblätter, Angebote) strukturierte Felder für den Intake-Fragebogen oder die Fach-Gates (ISB, Datenschutz, Architektur, Einkauf) inklusive exaktem Quellenbeleg.
7. **Advisory-Zusammenfassung (`vulnerability_advisory_summary`):** Erstellt eine kompakte Management- und Betriebszusammenfassung technischer Schwachstellenmeldungen (Kernrisiko, betroffene Komponenten, empfohlene Abhilfe).
8. **Schwachstellen-Triage-Entwurf (`vulnerability_triage_draft`):** Liefert anhand von Advisory und lokalem Bestandskontext einen unverbindlichen Triage-Entwurf (`Betroffen`, `Nicht betroffen`, `Beobachten`) samt Begründungs- und Workaround-Entwurf.

### 2.2 Verbindliches Human-in-the-Loop-Prinzip
Kein KI-Assistent ändert jemals selbstständig einen Ticketstatus, versendet eine E-Mail oder trifft eine Freigabe- oder Triage-Entscheidung. Jede KI-Ausgabe landet als **editierbarer Entwurf (Draft)** in deinem Formularfeld. Erst wenn du den Vorschlag geprüft, bei Bedarf angepasst und aktiv gespeichert hast, wird die Aktion wirksam.

---

## 3. Schritt-für-Schritt-Workflows je Rolle

### 3.1 Für Support-Bearbeiter & Teamleitung: KI im Ticket-Alltag nutzen
1. **Lange Tickets in Sekunden erfassen (`/tickets/{id}`):**
   * Übernimmst du ein Ticket mit vielen Kommentaren (z. B. bei Schichtübergabe oder Eskalation), klicke im KI-Bereich auf **„KI-Zusammenfassung“**.
   * Das System blendet den kompakten 3-Punkte-Überblick ein, ohne dass du dutzende Nachrichten einzeln lesen musst.
2. **Triage-Vorschlag prüfen & übernehmen:**
   * Klicke in einem neuen, noch unklassifizierten Ticket auf **„KI-Triage vorschlagen“**.
   * Prüfe den vorgeschlagenen Ticket-Typ, die Priorität und die Kategorie und übernimm den Vorschlag bei Bedarf explizit per Bestätigung.
3. **Antwortentwurf generieren lassen:**
   * Klicke im E-Mail-Editor auf **„KI-Antwort vorschlagen“** (optional mit kurzem Leitfaden wie *„Bitte um Neustart und Screenshot“*).
   * Der generierte Text wird direkt in das Textfeld eingefügt. Prüfe den Inhalt vor dem Absenden sorgfältig.
4. **Wissensartikel aus gelöstem Ticket ableiten:**
   * Klicke in einem gelösten Ticket auf **„KI: KB-Entwurf erstellen“**. Der anonymisierte Entwurf öffnet sich im Modal zur Prüfung, bevor du ihn als Entwurf speicherst.

### 3.2 Für Antragsteller & Fachprüfer in der Anwendungsbeschaffung (`/app-procurement/{id}`)
1. Lade im Erstantrag oder im Dossier ein Herstellerdokument (z. B. *Sicherheitskonzept / TOMs*, *AV-Vertrag*, *Leistungsbeschreibung*) hoch.
2. Klicke im Intake-Formular oder in deinem aktiven Prüf-Gate (z. B. *Informationssicherheit* oder *Datenschutz*) auf **„Dokument per KI auswerten“**.
3. Die erkannten Werte werden als Vorschläge mit **Quellenangabe (Fundstelle im Dokument)** angezeigt und können gezielt in die Prüffelder übernommen werden.

### 3.3 Für Informationssicherheit & Schwachstellen-Triage (`/vulnerabilities/advisories/{id}`)
1. Öffne ein eingegangenes Schwachstellen-Advisory und klicke auf **„KI-Zusammenfassung“** oder **„KI-Triage-Entwurf“**.
2. Prüfe den erzeugten Entwurf fachlich gegen dein Inventar, passe Begründung und Workaround an und speichere erst danach deine verbindliche Triage-Entscheidung.

---

## 4. Modul-Integrationen, SLAs & Benachrichtigungen

* **Graceful Degradation (Ausfallsicherheit):** Ist das lokale LLM-Backend (z. B. Ollama) kurzzeitig nicht erreichbar oder ein einzelnes Aufgabenprofil vom Administrator deaktiviert, arbeitet ServiceAnker unterbrechungsfrei weiter – die intelligente Suche fällt beispielsweise nahtlos auf die deterministische Volltext- und Keyword-Suche zurück.
* **Revisionssicherheit (`AuditLogController`):** Jeder KI-gestützte Entwurf, der übernommen wird (KB-Entwurf, Beschaffungs-Prefill, Schwachstellen-Triage), wird im Prüfprotokoll (Audit-Log) transparent mit `ai_assisted` gekennzeichnet.

---

## 5. Best Practices & Häufige Fragen (FAQ)

* **Werden Ticket- oder Beschaffungsdaten an externe Cloud-Anbieter übertragen?**  
  ServiceAnker verfolgt eine strikte **On-Premise / Ollama-First-Architektur**. Für vertrauliche Service-Center sind externe Cloud-LLMs serverseitig vollständig gesperrt. Zusätzlich entfernt die integrierte PII-Bereinigung sensible Muster vor der Modellverarbeitung.
* **Warum sehe ich den Button „KI-Antwort vorschlagen“ in meinem Ticket nicht?**  
  Der Administrator kann jedes der acht KI-Aufgabenprofile unter `/admin/llm` einzeln aktivieren oder deaktivieren, und einzelne Service-Center können KI-Funktionen komplett abschalten. Zudem erfordern die Ticket-Assistenten die jeweilige Fachberechtigung (`ticket.work` bzw. `ticket.email.send`).
