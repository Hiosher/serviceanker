# Modul-Handbuch (Benutzer): 06. Berichte, Kennzahlen & CSAT

> **Version:** 1.1.0  
> **Zielgruppe:** Requester (CSAT-Feedback), Teamlead, Revisor, Admin  
> **Gültigkeitsbereich:** Fachliche Nutzung des Systemmoduls `SystemModule::REPORTING_CSAT` (`reporting_csat`)  
> **Verwandte Dokumente:** [Admin-Handbuch: Berichte & CSAT](../admin/06_reporting_csat.md) · [Benutzer-Handbuch](../../USER_MANUAL.md)

---

## 1. Modul-Steckbrief & Routen

Das Modul **Berichte, Kennzahlen & CSAT (`reporting_csat`)** verbindet das operative und strategische **ITSM-Reporting** (Ticketvolumen, MTTR, SLA-Einhaltungsquoten, Deflection-Erfolge, Service-Center-Performance) mit der automatisierten **Kundenzufriedenheitsmessung (Customer Satisfaction – CSAT)** nach ITIL v4 (*Continual Improvement* & *Service Level Management*).

| Funktionsbereich | URL-Pfad | Zuständiger Controller | Primäre Zielgruppe |
| :--- | :--- | :--- | :--- |
| **KPI-Cockpit & Management-Berichte** | `/reports` | `ReportController` | Teamlead, Revisor, Admin |
| **Berichts-Export (CSV / JSON)** | `/reports/export` | `ReportController` | Teamlead, Revisor, Admin |
| **CSAT-Bewertung abgeben (1-Klick-Token)** | `/feedback/{token}` | `FeedbackController` | Requester (Endanwender) |
| **Dashboard-KPI-Daten (API)** | `/api/kpi/summary` | `KpiController` | Agent, Teamlead, Revisor, Admin |

---

## 2. Konzepte, Datenmodell & Status-Lebenszyklus

### 2.1 Kern-KPIs im Service Management
* **MTTR (Mean Time To Resolve):** Durchschnittliche Netto-Lösungszeit abgeschlossener Tickets innerhalb der definierten Geschäftszeiten (exklusive Pausenzeiten wie *Warten auf Kunden*).
* **SLA Compliance Rate (%):** Anteil aller Tickets, deren Reaktions- und Lösungsfristen ohne SLA-Bruch eingehalten wurden (*Hinweis:* Als fristfrei markierte Vorlagen `is_sla_exempt` werden hierbei neutral behandelt und verfälschen die Quote nicht).
* **Ticket Deflection Rate:** Anzahl der Anfragen, die durch Vorschläge der Wissensdatenbank bereits vor der Ticketerstellung durch Selbsthilfe gelöst wurden.
* **CSAT-Score (Ø 1,0 bis 5,0 Sterne):** Durchschnittliche Bewertung der Support-Qualität durch die Melder sowie prozentualer Anteil positiver Bewertungen (4 und 5 Sterne).

### 2.2 Der CSAT-Feedback-Loop
1. Sobald ein Ticket endgültig geschlossen wird (`closed`), prüft ServiceAnker, ob für das betreffende Service-Center die CSAT-Befragung aktiv ist.
2. Der Melder erhält einen kryptografisch gesicherten **Einmal-Token-Link** (`/feedback/{token}`).
3. Über diesen Link kann der Melder **ohne erneuten Login** mit einem Klick eine Sterne-Bewertung (1–5), strukturierte Gründe (z. B. *Schnelle Reaktionszeit*, *Freundlicher Kontakt* oder bei Kritik *Lösung unvollständig*, *Lange Wartezeit*) sowie einen Freitextkommentar abgeben.
4. Nach dem Absenden wird das Token sofort entwertet (*Single-Use*), um Mehrfachabstimmungen auszuschließen.

---

## 3. Schritt-für-Schritt-Workflows je Rolle

### 3.1 Für Endanwender (Requester): Zufriedenheitsbewertung abgeben
1. **Über die Abschluss-E-Mail oder direkt im Ticket (`/feedback/{token}`):**
   * Klicke in der Schließungs-Benachrichtigung auf die gewünschte Sterne-Anzahl oder im geschlossenen Ticket auf **„Support bewerten“**.
2. **Details ergänzen & absenden:**
   * Wähle optional die zutreffenden Feedback-Schlagworte (Optionen passen sich dynamisch an deine Sterne-Wahl an) und ergänze bei Bedarf eine Anmerkung.
   * Klicke auf **Bewertung absenden**.

### 3.2 Für Teamleiter, Prozessverantwortliche & Revisoren: Berichte auswerten (`/reports`)
1. **Zeitraum & Service-Center filtern (`/reports`):**
   * Wähle oben im Reporting-Cockpit den gewünschten **Analysezeitraum** (z. B. *Letzte 30 Tage*, *Aktuelles Quartal* oder benutzerdefiniertes Datum) sowie optional ein spezifisches **Service-Center**.
2. **Kennzahlen-Bereiche analysieren:**
   * **Volumen & Trend:** Gegenüberstellung von neu eingegangenen vs. gelösten Incidents und Service Requests.
   * **SLA-Erfüllung & Engpässe:** Aufschlüsselung von SLA-Verletzungen nach Priorität (`P1`–`P4`) und Kategorie.
   * **CSAT-Auswertung:** Entwicklung des Zufriedenheits-Scores und Verteilung der Rückmeldegründe.
   * **Wissensdatenbank & Deflection:** Top-genutzte Artikel und eingesparte Tickets durch Selbsthilfe.
3. **Management- & Revisions-Export (`/reports/export`):**
   * Klicke rechts oben auf **CSV-Export** oder **JSON-Export**, um die aggregierten Kennzahlen für Management-Reviews oder externe Prüfungen herunterzuladen.

---

## 4. Modul-Integrationen, SLAs & Benachrichtigungen

* **Ticketing (`01_ticketing`):** Liefert die Echtzeit-Datenbasis für Bearbeitungszeiten, Statuswechsel, SLA-Trefferquoten und löst beim Schließen den CSAT-Trigger aus.
* **DSGVO-Pseudonymisierung (`00_base` / `cron_gdpr_cleanup.php`):** Werden personenbezogene Daten alter, abgeschlossener Tickets nach Ablauf der gesetzlichen Aufbewahrungsfrist pseudonymisiert, bleiben sämtliche statistischen Zeitstempel, SLA-Werte und CSAT-Bewertungen für Langzeit-Trendanalysen vollständig erhalten.
* **Anwendungsbeschaffung (`13_app_procurement`):** Ergänzend zum allgemeinen Reporting bietet `/app-procurement/reporting` (`ProcurementReportingController`) ein spezialisiertes Prozess-Dashboard für Beschaffungs-SLAs und Gate-Durchlaufzeiten.

---

## 5. Best Practices & Häufige Fragen (FAQ)

* **Warum weicht die Gesamtzahl der Tickets von der Anzahl der SLA-relevanten Tickets ab?**  
  Serviceanfragen, deren Vorlage als **fristfrei (`is_sla_exempt = 1`)** konfiguriert wurde (z. B. langfristige Hardware-Beschaffungen mit externer Lieferzeit), fließen in das allgemeine Ticketvolumen ein, werden aber bewusst aus der SLA-Quote ausgeklammert.
* **Kann ein abgegebenes CSAT-Feedback nachträglich verändert werden?**  
  Nein. Aus Gründen der Revisionssicherheit ist jedes Feedback-Token nur genau einmal gültig; nach dem Absenden ist der Datensatz unveränderbar gespeichert.
* **Sieht der einzelne Bearbeiter im Standard-Ticket direkt jede Einzelbewertung?**  
  Die detaillierte Auswertung von Einzel-Feedbacks und Freitextkritik liegt gezielt bei den **Teamleitern** und **Administratoren** (`/admin/csat`), um eine konstruktive Qualitätssicherung im Team zu fördern.
