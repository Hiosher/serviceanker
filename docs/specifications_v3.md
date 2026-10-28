# Projektkonzeption: ServiceAnker (Pflichtenheft V3)

> [!NOTE] Historische Basis-Spezifikation (V3 Baseline)
> Dieses Dokument beschreibt das ursprüngliche V3-Pflichtenheft und die architektonische Ausgangsbasis von ServiceAnker.
> Alle fortlaufenden und modularen Feature-Spezifikationen werden verbindlich unter [`docs/features/`](features/) gepflegt und über die [`docs/roadmap.md`](roadmap.md) gesteuert.

**ServiceAnker** ist ein privat entwickeltes, schlankes und webbasiertes IT Service Management (ITSM) System. Es orientiert sich konsequent an den Best Practices von **ITIL v4** und bietet IT-Organisationen eine strukturierte, revisionssichere Plattform zur Steuerung von Störungen, Service-Anfragen, Infrastruktur-Änderungen und IT-Assets – ohne den administrativen Overhead überladener Enterprise-Suiten.

---

## 1. Kernfunktionen & ITIL-Prozesse

Das System basiert auf einem detaillierten, modularen Pflichtenheft und bildet folgende ITIL-Kernpraktiken und Schutzmechanismen ab:

### Ticketing & Service Fulfillment
* **Strikte Prozesstrennung:** Architektonische und prozessuale Trennung zwischen *Incident Management* (schnelle Wiederherstellung des Normalbetriebs), *Service Request Fulfillment* (standardisierte Bereitstellung über einen Servicekatalog) und *Change Enablement*.
* **Dynamischer Service-Katalog:** Während Incidents schlank erfasst werden, nutzen Service Requests (z. B. *Hardware-Bestellung*, *VPN-Zugang*) typenspezifische Zusatzfelder (Kostenstelle, Zeitraum, Vorgesetzter), die flexibel über JSON-Schemata validiert und gespeichert werden.
* **Self-Service-Portal & Ticket Deflection:** Dedizierte, vereinfachte Oberfläche für Endanwender (Requester). Bereits während der Eingabe eines Betreffs schlägt das System asynchron passende Lösungsartikel aus der Wissensdatenbank (Knowledge Base) vor, um das Ticketaufkommen im First-Level-Support aktiv zu senken.
* **Mehrstufige Genehmigungsprozesse (Approvals):** Integrierte Freigabeworkflows für kosten- oder sicherheitsrelevante Service Requests sowie für Changes (sequenziell oder parallel, z. B. *Fachabteilungsleiter $\rightarrow$ IT-Security / CAB*).

### Zeit-, Prioritäts- & Eskalationsmanagement
* **Dynamische Prioritäts-Matrix:** Automatische Berechnung der Ticket-Priorität aus *Auswirkung (Impact)* und *Dringlichkeit (Urgency)* inklusive direkter Zuweisung des passenden SLA-Profils.
* **Präzises Netto-SLA-Management:** Echtzeit-Berechnung von Reaktions- und Lösungszeiten (*Response & Resolution Time*) unter Berücksichtigung definierter Geschäftszeiten (Service Hours), Zeitzonen und regionaler Feiertagskalender.
* **SLA-Pause-Logik (Pending States):** Automatische Unterbrechung der SLA-Uhr (Stop-Watch-Prinzip), sobald ein Ticket in den Status *„Warten auf Kunde“* oder *„Warten auf Drittanbieter“* wechselt. Gemessen und ausgewertet wird ausschließlich die verstrichene Netto-Bearbeitungszeit der IT.

### Problem Management, CMDB & Automatisierung
* **CMDB & Asset-Verknüpfung:** Erfassung von Configuration Items (CIs) samt Abhängigkeiten. Direkte Verknüpfung von Assets mit Tickets zur schnellen Ursachenanalyse (*Root Cause Analysis*).
* **Master/Child-Ticketbündelung (Major Incidents):** Bei Großstörungen (z. B. Switch- oder Serverausfall) lassen sich dutzende Einzelmeldungen als *Child-Tickets* an ein führendes *Master-Ticket* (oder Problem-Ticket) koppeln. Statusänderungen, Workarounds aus der *Known Error Database (KEDB)* und die finale Lösung des Master-Tickets werden automatisch auf alle verknüpften Child-Tickets vererbt.
* **Event-gesteuerte Workflows:** Regel-Engine auf Basis des *Observer-Patterns* für automatisches Routing nach Kategorien, SLA-Eskalationen, Benachrichtigungen und das dynamische Erzeugen von abhängigen Sub-Tasks (z. B. parallele Teilaufgaben für AD-Konto, Hardware und Schlüsselkarte beim Mitarbeiter-Onboarding).

---

## 2. Governance, Compliance & Betriebssicherheit

Um den Anforderungen an Revision, Datenschutz und stabilen Dauerbetrieb gerecht zu werden, integriert ServiceAnker folgende Sicherheitsmechanismen im Systemkern:

* **Unveränderlicher Audit-Trail (Revisionssicherheit):** Jede relevante Änderung an einem Ticket oder Asset (Statuswechsel, Prioritätsänderung, Zuweisung, SLA-Anpassung, Freigabeentscheidung) wird in einer schreibgeschützten Historientabelle (*Append-Only Audit Log*) mit Zeitstempel, ausführendem Benutzer, altem Wert und neuem Wert dokumentiert. Eine spezielle **Revisor-Rolle** erhält systemweiten Lesezugriff inklusive Prüf- und Exportfunktionen, ohne operativ eingreifen zu können.
* **DSGVO-konforme Pseudonymisierung statt Hard-Delete:** Um nach Ablauf gesetzlicher Aufbewahrungsfristen oder beim Ausscheiden von Mitarbeitern personenbezogene Daten zu entfernen, ohne historische KPI- und SLA-Statistiken zu zerstören, nutzt das System eine automatisierte Pseudonymisierungs-Routine. Namen, E-Mail-Adressen, Kommunikationsinhalte und Dateianhänge werden unwiderruflich bereinigt, während die anonymisierten Prozess-Metadaten (Kategorie, Bearbeitungsdauer, SLA-Erfüllung) für das langfristige Reporting erhalten bleiben.
* **Intelligentes E-Mail-Gateway mit Loop-Protection:** Der automatische IMAP-Import ordnet eingehende E-Mails anhand von Message-IDs und Betreff-Tags bestehenden Tickets zu oder eröffnet neue Vorgänge. Ein mehrstufiger Loop-Schutz (Auswertung von `Auto-Submitted`-, `Precedence`- und `X-Auto-Response-Suppress`-Headern sowie ein Rate-Limiting pro Absenderadresse) verhindert zuverlässig, dass Abwesenheitsnotizen (Out-of-Office) oder fremde Ticketsysteme Endlosschleifen erzeugen.
* **Agent Collision Detection:** Über asynchrone Heartbeats im Frontend erkennen Bearbeiter in Echtzeit, ob ein Kollege dasselbe Ticket gerade betrachtet oder bereits eine Antwort verfasst (*Optimistic Locking* & Live-Indikator), um doppelte Antworten und überschriebene Statusänderungen zu verhindern.

---

## 3. Tech Stack & Systemumgebung

* **Backend:** PHP 8.2+ (Objektorientiert, strikte Typisierung `declare(strict_types=1)`, PSR-Standards, eigenständige MVC-Architektur mit dediziertem Service-Layer).
* **Datenbank:** MySQL 8.4 LTS (InnoDB-Engine, strikte referenzielle Integrität über Foreign Keys, JSON-Spalten für flexible Service-Katalog-Formulare, Fulltext-Indizes für Wissensdatenbank und Ticketsuche).
* **Frontend:** Semantisches HTML5, modernes CSS (Custom Properties, Grid/Flexbox), modulares Vanilla JS (ES6+) und Fetch API für asynchrone Echtzeit-Interaktionen (Collision Detection, Ticket Deflection, dynamische Formularfelder, Inline-Statuswechsel).
* **Infrastruktur & Hintergrundprozesse:** CLI-basierte PHP-Worker (gesteuert über Cronjobs) für:
  1. Zyklische SLA-Überwachung (Berechnung von Vorwarnstufen und SLA-Brüchen).
  2. E-Mail-Ingest (IMAP-Abruf inkl. MIME-Parsing und Loop-Filter).
  3. Asynchronen E-Mail-Versand über eine Datenbank-Warteschlange (SMTP-Queue).
  4. Nächtliche DSGVO-Bereinigungs- und Pseudonymisierungs-Läufe.

---

## 4. Architektur (Erweitertes MVC-Pattern)

ServiceAnker folgt einem erweiterten **Model-View-Controller (MVC)** Pattern, um HTTP-Steuerung, ITIL-Geschäftslogik, asynchrone Nebeneffekte, Datenbankzugriffe und Benutzeroberfläche strikt voneinander zu trennen:

| Architekturschicht | Verantwortung in ServiceAnker |
| :--- | :--- |
| **Controller** | Nimmt HTTP- und Fetch-Requests entgegen, prüft Berechtigungen (RBAC & CSRF), validiert Eingaben und delegiert Aufrufe an den Service-Layer. |
| **Service Layer** | Kapselt die gesamte ITIL-Fachlogik (z. B. `SlaCalculatorService`, `TicketStateMachine`, `ApprovalService`, `GdprAnonymizerService`). |
| **Event Dispatcher** | Entkoppelt Kernprozesse von Folgeaktionen nach dem *Observer-Pattern* (z. B. feuert `TicketStatusChangedEvent` $\rightarrow$ pausiert SLA-Timer, schließt verknüpfte Child-Tickets, schreibt Audit-Log und reiht Kunden-Mail in die Queue ein). |
| **Model / Repository** | Kapselt sämtliche SQL-Zugriffe (PDO mit Prepared Statements) und bildet Entitäten (`Ticket`, `Asset`, `SlaPause`, `AuditLog`) typsicher ab. |
| **View** | Rendert serverseitige HTML-Templates für vollständige Seitenaufrufe sowie strukturierte JSON-Responses für Fetch-API-Aufrufe des Frontends. |

---

## 5. Meilensteine (Roadmap)

### Meilenstein 1: Fundament & Compliance-Basis
* [x] Relationales MySQL-Datenbankschema (3NF) inkl. Audit-Log-Tabellen.
* [x] Authentifizierung, Session-Security, CSRF-Schutz und Rollenmodell (RBAC: *Requester, Agent, Teamlead, Approver/CAB, Revisor, Admin*).
* [x] Zentraler Router, Basis-MVC-Framework und unveränderlicher Audit-Logger.

### Meilenstein 2: Ticketing-Kern & Kollaboration
* [x] Strikte Trennung von Incident und Service Request (inkl. JSON-Schema-Unterstützung für dynamische Request-Felder).
* [x] Rollenbasierte *State Machine* (Definition erlaubter Statusübergänge und Pflichtfelder wie „Lösungstext bei Schließung“).
* [x] Öffentliche Kundenkommunikation vs. interne Agenten-Notizen.
* [x] Sicheres Dateianhang-Management (MIME-Validierung, Ablage außerhalb des Webroots) und *Agent Collision Detection* via Fetch-Heartbeat.

### Meilenstein 3: ITIL-Logik & Automatisierung
* [x] Prioritäts-Matrix ($\text{Impact} \times \text{Urgency}$) und automatische SLA-Profil-Zuweisung.
* [x] SLA-Kalkulations-Engine mit Geschäftszeiten, Feiertagskalendern und **SLA-Pause-Tracking** bei *Pending*-Status.
* [x] Event-Dispatcher (Observer-Pattern) für Regel-Routing und automatische Sub-Task-Generierung.
* [x] IMAP-Import (inkl. **Loop-Protection** & Thread-Matching) sowie asynchrone SMTP-Versand-Queue.

### Meilenstein 4: Service-Katalog, CMDB & Problem Management
* [x] Mehrstufige Approval-Workflows für Service Requests und Changes.
* [x] CMDB-Basis (Assets, Abhängigkeiten, Ticket-Verknüpfung).
* [x] Problem Management: **Master/Child-Ticketbündelung** mit Status-Vererbung und *Known Error Database (KEDB)*.
* [x] Wissensdatenbank (Knowledge Base) inkl. Self-Service-Portal mit Live-Vorschlägen (**Ticket Deflection**).

### Meilenstein 5: Enterprise, Reporting & Datenschutz
* [x] KPI-Dashboards in Echtzeit (MTTR, First Contact Resolution Rate, Netto-SLA-Erfüllungsgrad, offene Backlog-Entwicklung).
* [x] Dedizierte **Revisor-Ansicht** (Read-Only-Prüfmodus mit Vollzugriff auf den Audit-Trail).
* [x] Berichts- und Nachweis-Exporte (PDF/CSV).
* [x] Automatisierte **DSGVO-Pseudonymisierungs-Routinen** zum datenschutzkonformen Bereinigen von Altdaten bei vollem Erhalt der Statistik-Integrität.

---
*Entwickelt nach dem Pflichtenheft ITIL-Ticketsystem V3.*
