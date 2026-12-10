# Modul-Handbuch (Benutzer): 07. Systemstatus & Dienstüberwachung (Status-Page)

> **Version:** 1.1.0  
> **Zielgruppe:** Alle Rollen (Requester, Agent, Teamlead, Approver, Asset Manager, Revisor, Admin)  
> **Gültigkeitsbereich:** Fachliche Nutzung des Systemmoduls `SystemModule::STATUS_PAGE` (`status_page`)  
> **Verwandte Dokumente:** [Admin-Handbuch: Status-Page](../admin/07_status_page.md) · [Benutzer-Handbuch](../../USER_MANUAL.md)

---

## 1. Modul-Steckbrief & Routen

Das Modul **Systemstatus & Dienstüberwachung (`status_page`)** informiert Endanwender und Support-Teams in Echtzeit über die aktuelle Verfügbarkeit zentraler IT- und Unternehmensdienste (z. B. E-Mail/Exchange, ERP-System, VPN-Zugang, Telefonie, Dateiablage) sowie über angekündigte Wartungsfenster. Durch prominente **Incident-Broadcast-Banner** im Portal und beim Erstellen von Tickets verhindert es bei Großstörungen eine Flut redundanter Einzelmeldungen (*Proaktive Ticket Deflection*).

| Funktionsbereich | URL-Pfad | Zuständiger Controller | Primäre Zielgruppe |
| :--- | :--- | :--- | :--- |
| **Service-Statusseite & Wartungskalender** | `/status` | `StatusPageController` | Alle Benutzer / Kunden |
| **Echtzeit-Status-Abfrage (JSON-API)** | `/api/status/current` | `StatusApiController` | Alle Benutzer / Monitoring-Widgets |

---

## 2. Konzepte, Datenmodell & Status-Lebenszyklus

### 2.1 Die 5 Verfügbarkeitszustände eines IT-Dienstes (`ServiceStatus`)
Jeder überwachte Dienst auf `/status` wird durch einen eindeutigen Farb- und Statusindikator dargestellt:
* **Betriebsbereit (`operational` – Grün):** Der Dienst arbeitet regulär ohne Einschränkungen.
* **Geplante Wartung (`maintenance` – Blau):** Am Dienst finden aktuell planmäßige Wartungs- oder Release-Arbeiten statt; temporäre Unterbrechungen sind angekündigt.
* **Leistungsminderung (`degraded` – Gelb):** Der Dienst ist erreichbar, reagiert jedoch verlangsamt oder mit eingeschränktem Funktionsumfang.
* **Teilausfall (`partial_outage` – Orange):** Einzelne Standorte, Benutzergruppen oder Teilfunktionen des Dienstes sind gestört.
* **Totalausfall (`major_outage` – Rot):** Der Dienst steht unternehmensweit nicht zur Verfügung; die Behebung hat höchste Priorität.

### 2.2 Globale Broadcast-Banner & SLA-Kopplung
* **Portal-Warnbanner:** Sobald ein Dienst auf Teil-/Totalausfall steht oder ein Administrator/Incident Commander ein globales Broadcast-Banner schaltet, erscheint am oberen Bildschirmrand ein deutlicher Hinweis mit der voraussichtlichen Entstörungszeit (ETA).
* **Automatische SLA-Pausierung bei Wartungsfenstern:** Befindet sich ein Dienst oder ein verknüpftes CMDB-Asset in einem aktiven, genehmigten Wartungsfenster, pausiert ServiceAnker automatisch die SLA-Fristen zugehöriger Tickets.

---

## 3. Schritt-für-Schritt-Workflows je Rolle

### 3.1 Für Endanwender (Requester): Bei Störungen den Systemstatus prüfen
1. **Statusseite aufrufen (`/status`):**
   * Klicke in der linken Seitenleiste auf **Systemstatus** (`/status`).
   * Prüfe die Gesamt-Ampel oben (*„Alle Systeme betriebsbereit“* vs. *„Aktuelle Beeinträchtigungen liegen vor“*).
2. **Details zu bekannten Störungen & Wartungsfenstern lesen:**
   * Ist der von dir genutzte Dienst bereits als **Teilausfall** oder **Totalausfall** markiert, arbeitet das IT-Team bereits mit Hochdruck an der Entstörung. Du musst in diesem Fall **kein zusätzliches Einzelticket** eröffnen.
   * Im unteren Bereich **Geplante Wartungsfenster** siehst du frühzeitig, wann Dienste wegen Updates kurzzeitig nicht zur Verfügung stehen.

### 3.2 Für Bearbeiter & Service-Desk-Teams (Agents & Teamleads): Kunden informieren & Tickets bündeln
1. **Schnellprüfung im Support-Alltag:**
   * Bevor du eine individuelle Fehleranalyse beim Anwender startest, wirf einen Blick auf ein eventuell eingeblendetes **Broadcast-Banner** oder `/status`, ob eine übergeordnete Infrastrukturstörung vorliegt.
2. **Einzeltickets an Master-Incident / Problem koppeln:**
   * Gehen trotz Statusmeldung noch Anwendertickets zur selben Großstörung ein, verknüpfe diese als **Child-Tickets** mit dem führenden Master-Incident (`/tickets/{id}/link`) oder dem zugehörigen Problem (`PRB#`). Sobald die Großstörung behoben ist, lassen sich alle verknüpften Tickets gemeinsam lösen.

---

## 4. Modul-Integrationen, SLAs & Benachrichtigungen

* **Enterprise Change Management (`02_change_management`):** Wird ein Change mit Wartungsfenster eingeplant (`scheduled`) und die Status-Page-Kopplung aktiviert, erscheint das Wartungsfenster automatisch unter `/status` und schaltet den Dienst zum Startzeitpunkt auf `maintenance`.
* **Major Incident Management (`10_major_incidents`):** Bei Deklaration eines Major Incidents im War-Room kann der Incident Commander den betroffenen Dienst direkt auf `major_outage` setzen und regelmäßige Stakeholder-Updates auf die Statusseite publizieren.
* **Ticketing (`01_ticketing`):** Blendet aktive Störungs-Banner direkt auf der Maske `/tickets/create-incident` ein, um Doppelmeldungen zu vermeiden.

---

## 5. Best Practices & Häufige Fragen (FAQ)

* **Sollte ich trotzdem ein Ticket eröffnen, wenn mein Problem bereits auf der Statusseite steht?**  
  Nein, sofern dein Fehlerbild genau der beschriebenen Großstörung entspricht. Sobald der zentrale Dienst wieder auf *Betriebsbereit (Grün)* wechselt, steht dir die Funktion automatisch wieder zur Verfügung.
* **Wer darf den Status eines Dienstes auf `/status` ändern oder Wartungsfenster anlegen?**  
  Die manuelle Pflege der Dienste, Statuswechsel und Broadcast-Banner erfolgt durch berechtigte Administratoren und Service-Verantwortliche unter `/admin/services` (siehe [Admin-Handbuch Status-Page](../admin/07_status_page.md)).
