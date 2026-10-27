# [F-025] Einheitliches ITIL-Ticketnummern-Schema (SRQ#, INC#, CHG#, IRM# mit Datum & lfd. Nummer)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Incident Management, Service Request Management, Change Enablement, Information Security Management (IRM), Service Desk
* **Verwandte Features:** F-002 (ESM), F-005 (Graph/E-Mail), F-013 (Ticket-E-Mail), F-014 (IRM), F-018 (Change Management)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bislang wurden Ticketnummern in ServiceAnker je nach Modul in unterschiedlichen Formaten vergeben (z. B. `INC-2026-00001`, `SRQ-2026-00002`, `CHG-2026-00001` bzw. `REQ-2026-0001`). Für eine einheitliche betriebliche Handhabung, klare Zuordnung im Service Desk und präzise E-Mail-Referenzierung wird ein standardisiertes Format mit Typkürzel, Doppelkreuz (`#`), Tagesdatum im ISO-Format (`YYYY-MM-DD`) und einer fortlaufenden Nummer (`lfd.Nummer`, z. B. `0001`, `0002`) eingeführt:
* **Service Requests:** `SRQ#YYYY-MM-DD-lfd.Nummer`
* **Incidents:** `INC#YYYY-MM-DD-lfd.Nummer`
* **Changes:** `CHG#YYYY-MM-DD-lfd.Nummer`
* **IRM-Aufträge:** `IRM#YYYY-MM-DD-lfd.Nummer`
* *(Problems analog: `PRB#YYYY-MM-DD-lfd.Nummer`)*

### User Stories
* **Als Melder / Anforderer** möchte ich anhand der Ticketnummer (`SRQ#...`, `INC#...`, `CHG#...`, `IRM#...`) sofort erkennen, an welchem Tag mein Vorgang eröffnet wurde und welche Vorgangsart vorliegt.
* **Als Service-Desk-Agent** möchte ich eindeutige, tagesaktuelle Nummernfolgen im Format `PREFIX#YYYY-MM-DD-0001` verwenden, um Tickets in Telefonaten und Ticketsuchen sofort identifizieren zu können.
* **Als IRM- / IT-Sicherheitsverantwortlicher** möchte ich Berechtigungs- und Rezertifizierungsaufträge mit dem dedizierten Präfix `IRM#YYYY-MM-DD-lfd.Nummer` führen, um IRM-Workflows klar von Standard-IT-Anfragen zu unterscheiden.
* **Als System** möchte ich in eingehenden E-Mails und Threading-Headern sowohl das neue Format `PREFIX#YYYY-MM-DD-0001` als auch bestehende Altreferenzen transparent erkennen und dem richtigen Vorgang zuordnen.

---

## 2. Rollen & Berechtigungen (RBAC)

Das Ticketnummern-Format ist ein zentrales Architektur- und Datenmerkmal. Alle Benutzerrollen nutzen die standardisierten Nummern in der Anzeige, Suche und E-Mail-Kommunikation.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff, Einsicht in alle Ticketarten (`INC#`, `SRQ#`, `CHG#`, `IRM#`, `PRB#`) | – *(bestehende Rechte)* |
| **Teamlead** | Vorgangsübersicht, Eskalationsüberwachung je Service-Center | – |
| **Agent** | Bearbeitung von Incidents, Requests, Changes und IRM-Aufträgen | – |
| **Approver** | Einsicht und Genehmigung referenzierter Vorgänge | – |
| **Requester** | Erstellung von Incidents, Requests, Changes und IRM-Berechtigungsanträgen | – |
| **Revisor** | Vollständige Audit-Trail-Einsicht aller generierten Ticketnummern | – |

---

## 3. Datenbank-Design & Schema

Die Spalte `ticket_number VARCHAR(32) NOT NULL UNIQUE` in der Tabelle `tickets` nimmt die formatierten Kennungen (z. B. `INC#2026-10-27-0001`, Länge: 19 Zeichen) vollständig auf. Ein Schema-Umbau ist nicht erforderlich, da die Spaltenbreite von 32 Zeichen ausreichend dimensioniert ist.

---

## 4. Domänen-Schicht & Repositories

* **`App\Repositories\TicketRepository`:**
  * Methode `nextTicketNumber(string $prefix, DateTimeImmutable $date): string`
  * Ermittelt atomar die höchste vergebene laufende Nummer für das gegebene Präfix am jeweiligen Kalendertag (`PREFIX#YYYY-MM-DD-%`) und gibt die nächsthöhere laufende Nummer formatiert als 4-stellige Zahl (z. B. `0001`, `0002`, bei Bedarf dynamisch erweiterbar) zurück.
* **`App\Enums\TicketType`:**
  * Beibehaltung der Präfixe: `INC` (Incident), `SRQ` (Service Request), `CHG` (Change), `PRB` (Problem).
  * Dediziertes Präfix `IRM` für Identitäts- & Berechtigungsaufträge.

---

## 5. Service-Layer & Integration

Folgende Services binden die standardisierte Nummerngenerierung ein:
1. **`App\Services\TicketService`:**
   * `createIncident(...)`: `INC#YYYY-MM-DD-0001`
   * `createServiceRequest(...)`: `SRQ#YYYY-MM-DD-0001`
   * `createTicketDirect(...)`: Dynamisch nach TicketType (`INC#`, `SRQ#`, `CHG#`, `PRB#`)
2. **`App\Services\ChangeManagementService`:**
   * `createChange(...)`: `CHG#YYYY-MM-DD-0001`
3. **`App\Services\ApprovalWorkflowService`:**
   * Abgespaltene Child-Tickets: `SRQ#YYYY-MM-DD-0001`
4. **`App\Services\IrmService`:**
   * `requestPositionEntitlement(...)`: `IRM#YYYY-MM-DD-0001`
   * `createAccessRequest(...)`: `IRM#YYYY-MM-DD-0001`
   * `executeReconciliation(...)`: `IRM#YYYY-MM-DD-0001`
5. **`App\Services\IrmProvisioningService`:**
   * `dispatchProvisioningTask(...)`: `IRM#YYYY-MM-DD-0001`
6. **`App\Services\MonitoringIngestService`:**
   * Automatischer Incident aus Alarminformation: `INC#YYYY-MM-DD-0001`
7. **`App\Services\ImapIngestService`:**
   * `extractTicketNumberFromSubject(...)`: Aktualisierung des Regex-Musters zur Unterstützung von `#` und `YYYY-MM-DD` inklusive Abwärtskompatibilität für Alttickets.

---

## 6. Abnahmekriterien & Testabdeckung

- [x] `SRQ#YYYY-MM-DD-0001` wird bei Service Requests korrekt vergeben.
- [x] `INC#YYYY-MM-DD-0001` wird bei Incidents korrekt vergeben.
- [x] `CHG#YYYY-MM-DD-0001` wird bei Changes korrekt vergeben.
- [x] `IRM#YYYY-MM-DD-0001` wird bei allen IRM-Aufträgen korrekt vergeben.
- [x] Die laufende Nummerierung zählt pro Präfix und Tag sequentiell hoch (`0001`, `0002`, ...).
- [x] E-Mail-Betreff-Erkennung unterstützt das neue Nummernformat mit `#` und Datum.
- [x] Alle Unit- und Regressionstests unter `tests/` laufen fehlerfrei durch.
