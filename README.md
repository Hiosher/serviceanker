# ServiceAnker ⚓

ServiceAnker ist ein privat entwickeltes, webbasiertes IT Service Management (ITSM) System. Es orientiert sich an den Best Practices von ITIL und bietet eine strukturierte Lösung zur Verwaltung von IT-Störungen und Service-Anfragen.

## Kernfunktionen

Das System basiert auf einem detaillierten Pflichtenheft und umfasst folgende ITIL-Kernprozesse:
*   **Strikte Trennung:** Unterscheidung zwischen Incidents (Störungen) und Service Requests (Anfragen).
*   **Prioritäts-Matrix:** Automatische Priorisierung von Incidents durch Auswirkung (Impact) und Dringlichkeit (Urgency).
*   **Genehmigungsprozesse:** Integrierte Approvals für Service Requests und Changes.
*   **Automatisierung (Workflows):** Event-gesteuerte Regel-Engine (Observer-Pattern) für Zuweisungen und Sub-Tasks.
*   **SLA-Management:** Zielzeitenberechnung unter Berücksichtigung definierter Geschäftszeiten und Feiertage.
*   **CMDB & Problem Management:** Verknüpfung von Assets mit Tickets und Bündelung von Incidents.

## Tech Stack

*   **Backend:** PHP 8.x (Objektorientiert, MVC-Architektur)
*   **Datenbank:** MySQL 8.x (InnoDB, relationales Schema)
*   **Frontend:** HTML5, CSS, Vanilla JS / Fetch API für asynchrone Interaktionen (z.B. Agent Collision Detection)
*   **Infrastruktur:** Cronjobs für SLA-Überwachung und E-Mail-Import (IMAP)

## Architektur (MVC)

Das Projekt folgt dem Model-View-Controller (MVC) Pattern, um Geschäftslogik, Datenbankzugriffe und Benutzeroberfläche strikt zu trennen.

## Meilensteine (Roadmap)

1.  **Fundament:** Datenbank-Schema, Authentifizierung und Rollen (inkl. Revisor).
2.  **Ticketing-Kern:** Incident/Request-Unterscheidung, State Machine und Dateianhänge.
3.  **ITIL-Logik:** SLA-Berechnung, Prioritäts-Matrix und Event-Dispatcher.
4.  **Erweiterungen:** Approvals, CMDB-Basis und Wissensdatenbank.
5.  **Enterprise:** KPI-Dashboards, Exporte (PDF/CSV) und DSGVO-Löschroutinen.

---
*Entwickelt nach dem Pflichtenheft ITIL-Ticketsystem V3.*
