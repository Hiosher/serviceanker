# ServiceAnker – Handbuch für ITIL-Spezialisten & Revisoren (ECM, MIM, Problem, CMDB, SAM & Revision)

> **Version:** 1.6.1  
> **Zielgruppe:** Change Manager, Problem Manager, Incident Commander, Asset- & Lizenzmanager, Auditoren & Revisoren  
> **Gültigkeitsbereich:** Enterprise Change Management (ECM), Major Incident Management (MIM), Root Cause Analysis (RCA), CMDB, Software Asset Management (SAM) & Revisionsprüfungen  
> **Verwandte Dokumente:** [Benutzer-Handbuch (Gesamtreferenz)](../USER_MANUAL.md) · [Modul-Handbuch: Change Management](../modules/user/02_change_management.md) · [Modul-Handbuch: CMDB & SACM](../modules/user/03_cmdb.md) · [Modul-Handbuch: Problem Management](../modules/user/09_problem_management.md) · [Administrator-Handbuch](../ADMIN_MANUAL.md)

---

## Inhaltsverzeichnis

1. [Enterprise Change Management (ECM)](#1-enterprise-change-management-ecm)
    - 1.1 [Änderungsantrag erstellen (RFC)](#11-änderungsantrag-erstellen-rfc)
    - 1.2 [Der 8-Phasen-Lebenszyklus eines Changes](#12-der-8-phasen-lebenszyklus-eines-changes)
    - 1.3 [Change-Kalender & Kollisionsprüfung](#13-change-kalender--kollisionsprüfung)
    - 1.4 [Post-Implementation Review (PIR) abschließen](#14-post-implementation-review-pir-abschließen)
2. [Problem Management & Ursachenanalyse (RCA / KEDB)](#2-problem-management--ursachenanalyse-rca--kedb)
    - 2.1 [Übersicht & Lebenszyklus eines Problems](#21-übersicht--lebenszyklus-eines-problems)
    - 2.2 [Problem erfassen & Störungen (Incidents) verknüpfen](#22-problem-erfassen--störungen-incidents-verknüpfen)
    - 2.3 [Ursachenanalyse (RCA) & 5-Why-Methodik](#23-ursachenanalyse-rca--5-why-methodik)
    - 2.4 [Workaround broadcasten & Störungen aktualisieren](#24-workaround-broadcasten--störungen-aktualisieren)
    - 2.5 [Problem lösen & Auto-Closing verknüpfter Incidents](#25-problem-lösen--auto-closing-verknüpfter-incidents)
    - 2.6 [Known Error Database (KEDB) & Change Request (RFC) erstellen](#26-known-error-database-kedb--change-request-rfc-erstellen)
3. [Major Incident Management (MIM) & Live-War-Room](#3-major-incident-management-mim--live-war-room)
    - 3.1 [Krisen-Cockpit (/major-incidents)](#31-krisen-cockpit-major-incidents)
    - 3.2 [Major Incident deklarieren](#32-major-incident-deklarieren)
    - 3.3 [Der Live-War-Room (/major-incidents/{id}/war-room)](#33-der-live-war-room-major-incidentsidwar-room)
    - 3.4 [Post-Incident Review (PIR) & Lessons Learned (`/major-incidents/{id}/pir`)](#34-post-incident-review-pir--lessons-learned-major-incidentsidpir)
4. [CMDB & Asset-Verwaltung im Alltag](#4-cmdb--asset-verwaltung-im-alltag)
    - 4.1 [Assets suchen & Detailansicht verstehen](#41-assets-suchen--detailansicht-verstehen)
    - 4.2 [Assets mit Tickets verknüpfen](#42-assets-mit-tickets-verknüpfen)
    - 4.3 [Beziehungen & Auswirkungsanalyse visualisieren](#43-beziehungen--auswirkungsanalyse-visualisieren)
    - 4.4 [Mobiler Inventur-Scan via QR-Code](#44-mobiler-inventur-scan-via-qr-code)
    - 4.5 [Revisionssicherer DIN 66399 Entsorgungsnachweis](#45-revisionssicherer-din-66399-entsorgungsnachweis)
5. [IT-Vertragsmanagement & Software-Lizenz-Compliance (SAM)](#5-it-vertragsmanagement--software-lizenz-compliance-sam)
    - 5.1 [Vertragsverwaltung & Fristen-Monitor (ContractController, /contracts)](#51-vertragsverwaltung--fristen-monitor-contractcontroller-contracts)
    - 5.2 [Software-Lizenz-Compliance (SAM) (LicenseController, /licenses)](#52-software-lizenz-compliance-sam-licensecontroller-licenses)
6. [Für Revisoren & Auditoren (Revisor)](#6-für-revisoren--auditoren-revisor)
    - 6.1 [Das Read-Only- und Self-Service-Verhalten des Systems](#61-das-read-only--und-self-service-verhalten-des-systems)
    - 6.2 [Revisionssicheres Audit-Log durchsuchen & filtern](#62-revisionssicheres-audit-log-durchsuchen--filtern)
    - 6.3 [Export von Revisionsberichten](#63-export-von-revisionsberichten)
7. [Datenverwaltung (Import & Export)](#7-datenverwaltung-import--export)
    - 7.1 [Daten exportieren (CSV & JSON)](#71-daten-exportieren-csv--json)
    - 7.2 [Geführter Import-Assistent](#72-geführter-import-assistent)
8. [Reporting & ITIL-Kennzahlen (ReportController, /reports)](#8-reporting--itil-kennzahlen-reportcontroller-reports)

---

## 1. Enterprise Change Management (ECM)

Das Enterprise Change Management (`ChangeController`, `/changes`) steuert die kontrollierte und risikominimierte Durchführung aller Modifikationen an der IT-Infrastruktur.

### 1.1 Änderungsantrag erstellen (RFC)
Klicke auf **Changes → Change erstellen** (`/tickets/create-change`, `TicketController` / `ChangeController`):
* **Change-Typ & Kategorie:** Wähle *Standard* (vorab genehmigt, risikoarm), *Normal* (erfordert detailliertes CAB-Assessment) oder *Emergency* (akuter Notfall-Fix zur Wiederherstellung kritischer Dienste) sowie die Kategorie (`ChangeCategory`: *Release*, *Update*, *Wartung*, *Notfall-Patch*).
* **Begründung (Business Justification):** Welcher geschäftliche Bedarf erfordert diese Maßnahme?
* **Risiko & Kritikalität:** Einstufung nach Ausfallwahrscheinlichkeit und Schadenspotenzial.
* **Geplanter Zeitraum:** Wartungsfenster mit Start- und Endzeitpunkt.
* **Rollout-Plan & Fallback-Plan:** Schritt-für-Schritt-Ablauf der Implementierung sowie konkreter Plan zur Rückabwicklung bei unvorhergesehenen Fehlern.

### 1.2 Der 8-Phasen-Lebenszyklus eines Changes
Ein Change durchläuft acht definierte Phasen ([`App\Enums\ChangePhase`](../../app/Enums/ChangePhase.php)):
1. **Eingereicht (`submitted`):** Erfassung, Risikoanalyse und Ausarbeitung aller technischen Details durch den Change-Owner.
2. **CAB-Prüfung (`cab_review`):** Bewertung und Abstimmung durch das Change Advisory Board (`/changes/{id}/approve`).
3. **Eingeplant (`scheduled`):** Festlegung des verbindlichen Wartungsfensters im Change-Kalender (`/changes/{id}/schedule`).
4. **In Umsetzung (`implementing`):** Praktische Ausführung der Arbeiten während des genehmigten Zeitfensters (`/changes/{id}/start-implementation`).
5. **Nachbetrachtung / PIR (`pir_review`):** Überprüfung der Zielerreichung und Lessons Learned (`/changes/{id}/pir`).
6. **Abgeschlossen (`completed`):** Erfolgreicher revisionssicherer Abschluss des Vorgangs inkl. Übernahme geplanter CI-Attribute in die CMDB.
7. **Abgelehnt (`rejected`):** Durch das CAB abgelehnter Änderungsantrag.
8. **Abgebrochen (`cancelled`):** Vor oder während der Umsetzung abgebrochener bzw. per Rollback zurückgesetzter Change.

### 1.3 Change-Kalender & Kollisionsprüfung
Unter `/changes/calendar`:
* Grafische Kalenderübersicht aller anstehenden und abgeschlossenen Änderungen.
* **Automatische Kollisionserkennung:** Das System schlägt automatisch Alarm, wenn zwei Änderungen zur selben Zeit an denselben Configuration Items (CIs) oder in überschneidenden Systembereichen (Freeze-Phasen) geplant sind.

### 1.4 Post-Implementation Review (PIR) abschließen
Vor dem endgültigen Schließen erfasst der Change-Owner eine standardisierte Nachbetrachtung:
* Wurde die Änderung im Zeitfenster erfolgreich implementiert?
* Gab es unvorhergesehene Ausfälle oder Servicebeeinträchtigungen?
* Müssen nachgelagerte Anpassungen an Dokumentation oder Monitoring erfolgen?

---

## 2. Problem Management & Ursachenanalyse (RCA / KEDB)

Das Problem-Management (`ProblemController`, `/problems`) dient der nachhaltigen Ursachenanalyse (Root Cause Analysis, RCA) und dauerhaften Behebung wiederkehrender Störungen gemäß ITIL v4.

### 2.1 Übersicht & Lebenszyklus eines Problems
In der Problem-Übersicht (`/problems`) finden Problem Manager und Support-Teams:
* **KPI-Karten:** Schneller Überblick über *Offene Probleme*, *In Untersuchung*, *Workaround gefunden*, *Known Error (KEDB)* und *Gelöst*.
* **Filterleiste:** Filter nach Status, Priorität (P1–P4), Service-Center und Volltextsuche über Titel, PRB-Nummer und Root-Cause-Inhalte.
* **Lebenszyklus:**
  1. **Entwurf (Draft):** Initiales Anlegen des Problem-Vorgangs.
  2. **In Untersuchung (Under Investigation):** Aktive Ursachenforschung und Auswertung von Log-Dateien.
  3. **Workaround gefunden (Workaround Found):** Eine temporäre Umgehungslösung ist dokumentiert und einsatzbereit.
  4. **Bekannter Fehler (Known Error):** Die Grundursache ist identifiziert und im Known Error Record (KEDB) festgehalten.
  5. **Gelöst (Resolved):** Die nachhaltige Lösung wurde erarbeitet und implementiert (z. B. via Change).
  6. **Geschlossen (Closed):** Finaler Abschluss des Problem-Vorgangs nach erfolgreicher Verifikation.

### 2.2 Problem erfassen & Störungen (Incidents) verknüpfen
Ein neues Problem kann auf zwei Wegen angelegt werden:
1. **Über das Problem-Menü:** Klick auf **Probleme → Problem anlegen** (`/problems/create`).
2. **Direkt aus einem Störungsticket (Incident):** In der Ticket-Detailansicht (`/tickets/{id}`) befindet sich in der rechten Seitenleiste die Karte **„Eskalation & Verknüpfungen“** mit dem Abschnitt **„Problem Management (RCA)“**. Über den Button *„Problem aus Störung erstellen“* wird das Problem-Formular aufgerufen und die Störung direkt vorausgewählt; bestehende offene (nicht gelöste) Probleme lassen sich dort direkt über ein durchsuchbares Dropdown verknüpfen (eigenes Service-Center oben, weitere zugängliche Service-Center gekennzeichnet darunter).
* Nach dem Anlegen können in der Tab-Ansicht **„Verknüpfte Störungen“** weitere Incidents über ein Inline-Suchfeld mit 1 Klick hinzugefügt oder getrennt werden.
* In der Tab-Ansicht **„Betroffene CIs“** lassen sich Configuration Items aus der CMDB direkt zuweisen.

### 2.3 Ursachenanalyse (RCA) & 5-Why-Methodik
Im Tab **„Ursachenanalyse (RCA)“** erfassen Bearbeiter:
* **Ursachenkategorie (Root Cause Category):** Softwarefehler, Hardwaredefekt, Konfigurationsfehler, Netzwerk/Infrastruktur, Menschlicher Fehler oder Drittanbieter/Lieferant.
* **Detaillierte Ursachenanalyse:** Ausführliche technische Beschreibung der festgestellten Schwachstelle.
* **5-Why-Kausalkette:** Bis zu fünf aufeinander aufbauende Kausalfragen (*„Warum ist der Vorfall eingetreten?“* bis *„Warum hat der Sicherheitsmechanismus nicht gegriffen?“*), um von der primären Auswirkung bis zur organisatorischen oder technischen Wurzelursache vorzudringen.

### 2.4 Workaround broadcasten & Störungen aktualisieren
Wird während der Untersuchung eine funktionierende Umgehungslösung gefunden:
1. Erfasse den Workaround im Tab **„Workaround & Lösung“**.
2. Klicke auf **„Workaround an verknüpfte Störungen verteilen (Broadcast)“**.
3. Wähle im Dialog:
   - **Sichtbarkeit:** Als *Öffentlicher Kommentar* (für Endanwender im Portal sichtbar) oder als *Interne Notiz* (nur für Bearbeiter).
   - **Statuswechsel:** Optional können alle noch offenen verknüpften Störungen automatisch auf den Status *„Warten auf Kunde“ (Pending Customer)* gesetzt werden.
4. Alle verknüpften Incidents erhalten sofort den Workaround-Text im Verlauf und verweisen transparent auf die PRB-Nummer.

### 2.5 Problem lösen & Auto-Closing verknüpfter Incidents
Sobald eine permanente Lösung implementiert wurde:
1. Trage im Lösungs-Drawer die **Dauerhafte Lösung (Resolution Summary)** ein.
2. Aktiviere bei Bedarf die Checkbox **„Alle verknüpften offenen Störungen automatisch auf Gelöst setzen“**.
3. Das System schließt in einer atomaren Datenbanktransaktion alle verbundenen Incidents ab, hinterlegt die Lösungsbeschreibung und benachrichtigt die betroffenen Melder.

### 2.6 Known Error Database (KEDB) & Change Request (RFC) erstellen
* **In KEDB publizieren:** Über die Aktion **„In KEDB publizieren“** wird aus Problembeschreibung, Ursache und Workaround automatisch ein veröffentlichungsreifer Wissensartikel im Service-Center erstellt.
* **Change Request (RFC) erstellen:** Über **„Change Request erstellen“** wechselt der Bearbeiter in das Change-Formular (`/tickets/create-change?problem_id={id}`). Die Problem-Referenz wird automatisch übergeben und nach dem Speichern bidirektional im Problem hinterlegt.

---

## 3. Major Incident Management (MIM) & Live-War-Room

Das Modul Major Incident Management (`MajorIncidentController`, `/major-incidents`) unterstützt Support- und IT-Krisenteams bei der strukturierten Bewältigung kritischer Betriebsstörungen (P1) mit schwerwiegenden Auswirkungen auf Geschäftsprozesse.

### 3.1 Krisen-Cockpit (`/major-incidents`)
Über den Hauptmenüpunkt **Major Incidents** im Bereich Betrieb & ITIL gelangen Bearbeiter und Teamleads zum Krisen-Cockpit:
* **KPI-Kennzahlen:** Überblick über offene Krisen, aktive Incident Commander, überfällige Stakeholder-Updates und die durchschnittliche Entstörzeit (MTTR).
* **Krisen-Tabelle:** Auflistung aller deklarierten Großstörungen mit aktuellem Status (`Aktiv`, `Monitoring`, `Eingedämmt`, `Gelöst`, `Geschlossen`), Ticket-Referenz, Business Impact, nächstem geplanten Broadcast und Schnellzugriff auf den War-Room.
* **Filterung:** Schnelles Umschalten zwischen offenen (`status=open`) und geschlossenen Major Incidents.

### 3.2 Major Incident deklarieren
Ein berechtigter Bearbeiter (`major_incident.declare`) kann reguläre Incidents direkt aus der Ticket-Detailansicht zu einem Major Incident erheben:
1. In der Ticket-Detailansicht (`/tickets/{id}`) in der rechten Seitenleiste oder Fußzeile die Aktion **„Als Major Incident deklarieren“** wählen.
2. Das Ausklappformular ausfüllen:
   - **Business Impact & Schadensausmaß:** Beschreibung der betroffenen Standorte, Kunden oder Kernprozesse.
   - **Konferenz-Bridge:** Link zum virtuellen Krisenraum (MS Teams, Webex, Zoom).
   - **Broadcast-Fälligkeitstakt:** Update-Zyklus für Management- und Stakeholder-Meldungen (z. B. 15, 30 oder 60 Minuten).
3. Nach Absenden wird das Ticket automatisch auf Priorität `P1 (Critical)` gesetzt, ein Initial-Broadcast auf der Status-Seite veröffentlicht, der Live-War-Room initialisiert und das Incident-Swarm-Team alarmiert.

### 3.3 Der Live-War-Room (`/major-incidents/{id}/war-room`)
Der Live-War-Room ist die zentrale Kollaborations-Zentrale für das Krisenteam während des aktiven Vorfalls:
* **Realtime-Lageticker:** Chronologische, millisekundengenaue Dokumentation aller Aktivitäten, getroffenen Entscheidungen, Erkenntnisse und Statusänderungen. Der Ticker aktualisiert sich automatisch im Hintergrund (Polling via API).
* **Incident-Swarming & Rollen:**
  - **Incident Commander:** Führt den Krisenstab, trifft Leitentscheidungen und moderiert die Bridge.
  - **Tech Lead:** Koordiniert technische Analyse, Tracing, Logs und Fehlerbehebung.
  - **Communications Lead:** Verantwortlich für Stakeholder-Updates, Status-Page-Broadcasts und Kundeninformation.
  - **Scribe:** Protokolliert technische Details, Testergebnisse und Zeitstempel im Lagemelder.
* **Stakeholder-Broadcast auslösen:** Das Kommunikationsteam kann direkt aus dem War-Room heraus zeitgesteuerte Lagemeldungen erfassen, die optional auf der öffentlichen Status-Seite publiziert und als Portal-Banner für alle Endanwender eingeblendet werden.
* **Status-Fortschritt:** Umschalten des Lebenszyklus von `Aktiv` über `Monitoring` und `Eingedämmt` bis hin zu `Gelöst`.

### 3.4 Post-Incident Review (PIR) & Lessons Learned (`/major-incidents/{id}/pir`)
Nach erfolgreicher Lösung der Störung schließt der Incident Commander den Major Incident ab (`POST /major-incidents/{id}/status`) und dokumentiert:
* **Ursachenanalyse & Root Cause:** Detaillierte technische Feststellung des Primärauslösers.
* **Präventivmaßnahmen (Action Items):** Geplante Korrekturen (z. B. Monitoring-Schwellenwerte, Redundanzen, Code-Fixes) inklusive Verknüpfung zu Change Requests (RFC) oder Problem-Tickets.
* **Automatisierter PIR-Bericht:** Unter `/major-incidents/{id}/pir` steht ein druckoptimierter ITIL-Post-Incident-Review mit exakter Zeitachse, MTTR-Metrik, Respondern und Lessons Learned zur Verfügung.

---

## 4. CMDB & Asset-Verwaltung im Alltag

Die Configuration Management Database (`CmdbController`, `/cmdb`) bildet sämtliche IT-Assets und deren Abhängigkeiten ab.

### 4.1 Assets suchen & Detailansicht verstehen
Unter **CMDB** (`/cmdb`):
* Durchsuche die gesamte IT-Infrastruktur nach Name, Seriennummer, IP, Asset-Tag, hierarchischem Standort (inkl. aller untergeordneten Gebäude, Etagen und Räume) sowie nach dem persönlichen Zuweisungsstatus bzw. persönlich zugewiesenen Benutzern.
* Die Detailansicht (`/cmdb/{id}`) zeigt oben direkt die Stammdaten inkl. hierarchischem Standort und aktiver persönlicher Zuordnung. Alle verknüpften Detail-Karten (Persönliche Zuordnung & Ausgabehistorie, Beziehungen, Verträge & Lizenzen, Verknüpfte Tickets, Verknüpfte Changes, Sicherheit & SBOM, IRM-Zertifizierung, Konnektoren) starten eingeklappt mit Zähler-Badges und lassen sich gezielt oder über **„Alle aufklappen / Alle einklappen“** öffnen. Wachsende Tabellen laden initial die 10 aktuellsten Datensätze mit Gesamtanzahl und **„Alle anzeigen“**-Schalter.

### 4.2 Assets mit Tickets verknüpfen
* Beim Erstellen oder Bearbeiten eines Tickets kannst du betroffene CIs im Feld **Asset / CI** auswählen.
* Dadurch sehen Techniker sofort die Historie aller vergangenen Störungen an diesem Gerät.

### 4.3 Beziehungen & Auswirkungsanalyse visualisieren
* In der CI-Detailansicht visualisiert der Beziehungs-Graph alle Abhängigkeiten:
  * Welcher Server betreibt welche Datenbank?
  * Welche Anwendung hängt von diesem Switch ab?
* Ideal zur Abschätzung von Ausfallrisiken vor Wartungsarbeiten.

### 4.4 Mobiler Inventur-Scan via QR-Code
1. Scanne den QR-Code auf dem Geräte-Etikett mit deinem Smartphone oder Tablet.
2. Du wirst direkt auf die mobile Asset-Seite (`/cmdb/scan/{assetTag}`) weitergeleitet.
3. Du kannst vor Ort den Standort aktualisieren, den Status auf *„In Wartung“* setzen oder ein Störungsticket öffnen.

### 4.5 Revisionssicherer DIN 66399 Entsorgungsnachweis
* **Asset-Ausmusterung:** In der CMDB-Detailansicht eines CIs (`/cmdb/{id}`) steht autorisierten Bearbeitern die Aktion **„DIN 66399 Ausmusterung“** zur Verfügung.
* **Zertifikatshinterlegung:** Unter Angabe von Entsorgungsfachbetrieb, Vernichtungszertifikatsnummer und Sicherheitsstufe (z. B. `H-5` für Festplatten/Elektronik) wird das Asset unwiderruflich auf `decommissioned` (Außer Betrieb) gesetzt und im Audit-Trail dokumentiert.

### 4.6 Service Configuration Management (SACM, `SacmController`)
* **Configuration Baselines (`/cmdb/baselines`):** Revisionssicheres Einfrieren freigegebener Soll-Zustände für IT-Services oder Systemverbünde mit Versionierung (`Entwurf` &rarr; `Aktiv` &rarr; `Abgelöst`) und Snapshot-Speicherung.
* **Side-by-Side Diff (`/cmdb/baselines/{id}/diff`):** Visueller Abgleich zwischen Baseline-Soll und Live-Ist-Stand zur schnellen Erkennung modifizierter oder gelöschter CIs.
* **Drift Cockpit (`/cmdb/drifts`):** Überwachung unautorisierter Änderungen mit 1-Klick-Behebung (Übernahme in die Baseline oder Rücksetzen auf den Soll-Wert).
* **Interaktive Topologie & Blast-Radius (`/cmdb/{id}/topology`):** Native SVG-Kaskadenanalyse zur Erkennung gefährdeter Services und SLAs im Störungs- oder Wartungsfall.
* **Health & Policies (`/cmdb/health`):** Zentrale Übersicht über konfigurierbare Prüfregeln zur CMDB-Datenqualität (inkl. Filter nach Schweregrad, Regel und Gerätetyp, Regel-Verwaltung für berechtigte Rollen sowie manuellem Audit-Start).

### 4.7 Standorte & Räume (`LocationController`) & Persönliche Geräte-Zuordnung
* **Hierarchische Standortverwaltung (`/locations`):** Unabhängig vom CMDB-Modul steht berechtigten Rollen (z. B. Admins, Asset Manager oder Facility Management) eine 4-stufige Standort-Hierarchie (*Standort → Gebäude → Etage → Raum*) mit Baumansicht, **Standort- & Gebäude-Vorfilter** für große Bestände, einheitlicher Paginierung (`Auto / 25 / 50 / 100`), **Tabellen-Vollbildmodus**, Kurzcode, Aktiv-/Inaktiv-Status und Löschschutz bei bestehenden Unterknoten, CIs oder Benutzern zur Verfügung.
* **Persönliche Geräte-Zuordnung & Ausgabehistorie (`/cmdb/{id}`):** Endgeräte wie Notebooks, Smartphones oder Monitore können einem einzelnen Benutzer persönlich zugewiesen werden. Ausgabe, Weitergabe und Rücknahme werden mit Zeitstempel, Notiz und optionalem Rückgabegrund lückenlos in der sichtbaren Ausgabehistorie protokolliert; beim Ausmustern (inkl. DIN 66399) schließt das System offene Zuordnungen automatisch.
* **Arbeitsplatz-Standort & „Meine zugewiesenen Geräte“ (`/profile`):** Jeder Benutzer kann seinen Arbeitsplatz-Standort freiwillig im eigenen Profil pflegen (mit Hinweis auf den Zweck für schnelle Vor-Ort-Hilfe) und sieht dort seine aktuell zugewiesenen Geräte inkl. 1-Klick-Störungsmeldung.

---

## 5. IT-Vertragsmanagement & Software-Lizenz-Compliance (SAM)

### 5.1 Vertragsverwaltung & Fristen-Monitor (`ContractController`, `/contracts`)
* **Vertragsliste & Ampel-Monitor:** Unter `/contracts` sehen Einkäufer und IT-Leiter alle Wartungs-, Leasing-, SaaS- und Dienstleistungsverträge mit Status, Kündigungsstichtag und Farb-Ampel (rot/gelb/grün).
* **Vertrag anlegen:** Über `/contracts/create` erfasst du Verträge mit Vertragsnummer, Partner/Lieferant, Kostenbetrag, Zahlungsintervall, Laufzeit und Kündigungsfrist (`cancellation_period_days`, Standard: 90 Tage).
* **Asset- & Lizenzverknüpfung:** In der Vertrags-Detailansicht (`/contracts/{id}`) können Configuration Items (CIs) aus der CMDB direkt mit dem Vertrag verknüpft werden.
* **Automatischer Fristen-Monitor:** Der tägliche Hintergrunddienst warnt 90, 60 und 30 Tage vor Erreichen des Kündigungsstichtags automatisch per E-Mail, um ungewollte Verlängerungen zu vermeiden.

### 5.2 Software-Lizenz-Compliance (SAM) (`LicenseController`, `/licenses`)
* **Compliance-Cockpit:** Unter `/licenses` visualisiert das Dashboard Kennzahlen wie erfasste Lizenzen, zugewiesene Seats, die Gesamt-Compliance-Rate und warnt rot hervorgehoben vor Unterlizenzierung (`assigned > total_quantity`).
* **Lizenzpool anlegen:** Unter `/licenses/create` erfasst du Lizenzpools mit Software-Name, Hersteller, Lizenzmodell (`named_user`, `device`, `per_core`, `site_enterprise`) und Sitzanzahl.
* **Zuweisungen:** In der Detailansicht (`/licenses/{id}`) weist du Lizenzen flexibel benannten Benutzern oder Endgeräten (CIs) zu.

### 5.3 Anwendungsbeschaffung & Software-Onboarding (`AppProcurementController`, `/app-procurement`)
* **Strukturierte Software-Einführung (`APP#`):** Unter `/app-procurement` steuern IT-Architekten, ISB, DSB, Betriebsrat und Einkauf die Neueinführung von Anwendungen und Cloud-/SaaS-Lösungen entlang frei definierbarer Prozess-Blueprints (`/admin/app-procurement/blueprints`).
* **Phase 0 Triage & Rollen-Zustimmung:** Vor dem Start der fachlichen Prüfphasen prüft das federführende Service-Center die Vollständigkeit des Antrags (`gate_triage_sc`) und erteilt die Freigabe. Anschließend stimmen die benannten Fachverantwortlichen (`gate_acceptance_business_owner`) und technischen Betreuer (`gate_acceptance_technical_owner`) ihrer Verantwortungsübernahme zu, bevor Phase 1 freigeschaltet wird.
* **Prüfer-Fokus, Inbox & Ausklappbare rechte Beschaffungsakte:** Über den Tab *„Meine offenen Prüfungen“* filtert die Übersicht alle Vorgänge, bei denen für den angemeldeten Benutzer oder seine Rolle eine ausstehende Prüfung ansteht. In der Aktenansicht hebt das *„Fachprüfer-Cockpit (Mein Prüf-Fokus)“* anstehende Aufgaben prioritär ganz oben noch vor der Dossier-Kopfkarte hervor. Im Hauptbereich folgen direkt unter den Basis-Stammdaten die aktiven Prüfphasen, während sämtliche Referenzinformationen (**Antragsangaben & Intake**, **Abgeschlossene Phasen inkl. LIFO-Wiedereröffnung** sowie **Dateianlagen inkl. Upload & Betriebsauflagen**) in einer rechten ausklappbaren Split-Screen-Seitenleiste mit 3 Reitern gebündelt sind (jederzeit einblendbar über den oben rechts mitscrollenden Button, den Dossier-Kopf oder direkt im Gate-Header).
* **KI-gestützte Auswertung von Herstellerunterlagen (`AiTask::PROCUREMENT_DOC_ANALYSIS`):** Hochgeladene **TOMs**, **AVVs**, **Zertifikate (ISO 27001 / BSI C5)** und **Angebote** können sowohl beim Erstantrag als auch in den nachgelagerten Prüfschritten per Knopfdruck ausgewertet werden, um Prüffelder inklusive Quellenbeleg (Zitat & Fundstelle) und Auflagen-Entwurf vorzubefüllen.
* **Strikte Zuständigkeit, Quorum-Fokus & Delegation:** Prüfentscheidungen und Stimmen sind strikt auf die zugewiesene IRM-Stelle, Rolle, Service-Center oder Person beschränkt. Bei Einzelprüfungen entfällt die Quorum-Stimmbox zugunsten des direkten Entscheidungsformulars. Zugewiesene Prüfer können ihren Prüfschritt bei Bedarf über **„Zuweisen / Delegieren“** an Kollegen oder andere Fachstellen übertragen; Prozessverantwortliche mit `procurement.gate.assign` können alle offenen Prüfschritte zentral neu zuweisen.
* **Technischer Test & Qualitätssicherung (Service-Center):** Als Service-Center-Spezialist bist du nach den Fachprüfungen für den **Technischen Test** (`test_technical`) verantwortlich. In der Akte dokumentierst du Infrastruktur-, SSO/MFA- und Stabilitätstests in einer tabellarischen Matrix, fügst Screenshots direkt per `Ctrl+V` oder Drag & Drop hinzu und kannst den Test bei Bedarf über *„Test delegieren“* an andere Spezialisten weitergeben. Eine Freigabe ist erst möglich, wenn mindestens ein Testfall dokumentiert wurde und alle Fehler behoben sind (Freigabesperre).
* **1-Klick Go-Live Transition & PDF-Dossier:** Nach Abschluss aller Prüf-Gates erzeugt `POST /app-procurement/{id}/transition` atomar das CMDB-CI (`CI#`) mit dem im Antrag gewählten (oder im Transition-Cockpit anpassbaren) CMDB-Gerätetyp (`CiType`), den SAM-Vertrag (`CTR#`), den Lizenzpool und den Rollout-Change (`CHG#`), während `GET /app-procurement/{id}/pdf` das mehrseitige Prüf- und Freigabedossier mit SHA-256-Siegel generiert.
* **Prozess- & SLA-Reporting (`ProcurementReportingController`, `/app-procurement/reporting`):** Prozessmanager, Teamleads und Revisoren werten unter `/app-procurement/reporting` KPI-Zusammenfassungen, SLA-Einhaltungsquoten, kumulierte Liegezeiten beim Antragsteller sowie Gate-Engpässe aus und exportieren detaillierte CSV-Analysen (`procurement.reporting`).

### 5.4 Identity & Rights Management (IRM) für Spezialisten & Berechtigungsmanager
* **Berechtigungskatalog, Provisionierungs-Schnittstellen & Stellenmatrix inkl. JML (`EntitlementController` `/irm/entitlements`, `ProvisioningConnectorController` `/irm/entitlements/connectors`, `PositionController` `/irm/positions` bzw. `/admin/settings/positions`):** Pflege und Bearbeitung von Zielsystem-Rollen, Anwendungs-Provisionierungs-Webhooks (inkl. verschlüsselter Secrets, Verbindungstest und Direktanzeige in der CMDB-CI-Detailansicht) sowie anwendungsfilterbaren stellenbasierten Soll-Berechtigungsprofilen (`/irm/positions/{id}`, Synchronisation via `POST /irm/positions/{id}/sync-entitlements` mit Pflichtkommentar und Änderungshistorie). Direkt über `/irm/positions` und `/irm/positions/{id}` werden neben Eintritten (*Joiner*) auch Stellenwechsel (*Mover*), das Beenden einzelner Stellenbesetzungen sowie Austritte (*Leaver*, optional inkl. Konto-Deaktivierung) erfasst und sofort als Soll-Delta in `/irm/queue` eingereiht. Ist das IRM-Modul deaktiviert, erfolgt die Pflege der organisatorischen Stellen und deren Besetzung modulunabhängig unter **Benutzer & Zugriff → Organisatorische Stellen** (`/admin/settings/positions` und `/admin/settings/positions/{id}`).
* **Zielsystem-Snapshots & Soll-Ist-Abgleich (`TargetSystemImportController` `/irm/actual-entitlements`, `/irm/actual-entitlements/templates`):** Import realer Berechtigungsexporte (CSV) aus Zielsystemen (AD, SAP, Entra ID) über anleg- und bearbeitbare Spalten-Mapping-Vorlagen mit automatischer Erkennung von unberechtigtem Wildwuchs, verwaisten Konten und fehlenden Bereitstellungen.
* **Rezertifizierung & Provisioning-Queue (`CertificationController` `/irm/certification`, `ProvisioningQueueController` `/irm/queue`):** Durchführung periodischer Soll-Soll- und Soll-Ist-Überprüfungen inkl. gebündelter Sammelentscheidung sowie Bearbeitung ausstehender Bereitstellungs- und Entzugsaufträge mit direkter Ticket-Verlinkung und manuellem Fallback für fehlgeschlagene automatische Jobs (`POST /irm/queue/{id}/convert-manual`).

### 5.5 Schwachstellenmanagement (`VulnerabilityController`, `/vulnerabilities`)
* **Security-Cockpit & Advisory-Triage (`/vulnerabilities`, `/vulnerabilities/triage`):** Zentrale Verwaltung von Sicherheitsmeldungen (CERT-Bund, CSAF 2.0, CISA KEV, NVD, EPSS, OSV) mit automatischer Korrelation gegen CMDB-Assets, SBOM-Komponenten (`/cmdb/{id}`), SAM-Lizenzen und Produkt-Watchlists sowie BSI-/NIS2-konformem „Nicht betroffen“-Nachweis.
* **Scanner-Import, Shadow-IT & Lebenszyklus (`/vulnerabilities/imports`, `/vulnerabilities/shadow-it`):** Dry-Run-Import externer Scanner-Berichte (OpenVAS, Tenable/Nessus, SARIF, CSV, JSON), 1-Klick-Auflösung unbekannter Hosts, Multi-Scanner-Deduplizierung, Vollscan-Auto-Close und Regressions-Wiedereröffnung.
* **Patch-Kampagnen, 4AP-Ausnahmen & Compliance-Berichte (`/vulnerabilities/campaigns`, `/vulnerabilities/exceptions`, `/vulnerabilities/reports`):** 1-Klick-Erzeugung von Changes, Incidents und Problems, befristete Risikoakzeptanzen im Vier-Augen-Prinzip sowie revisionssichere PDF- und CSV-Berichte (Details siehe [Modul-Handbuch: Schwachstellenmanagement](../modules/user/16_vulnerability_management.md)).

---

## 6. Für Revisoren & Auditoren (Revisor)

Benutzer mit der Rolle `revisor` unterliegen strikten Kontrollen:

### 6.1 Das Read-Only- und Self-Service-Verhalten des Systems
* Revisoren besitzen systemweiten Lesezugriff auf alle Tickets, Changes, Assets, Verträge, Lizenzen, IRM-Strukturen und Audit-Logs.
* Als Mitarbeiter können Revisoren eigene Störungen melden (`ticket.create`), eigene Anträge verfolgen (`ticket.view.own`) sowie als disziplinarische Vorgesetzte Genehmigungen erteilen (`approval.decide`).
* Operative Bearbeiterfunktionen (z. B. Statuswechsel an fremden Tickets, Zuweisungen, Change-Umsetzungen, Stammdatenänderungen) sind ausgeblendet und werden auf HTTP-Ebene durch die [`RevisorReadOnlyMiddleware`](../../app/Middleware/RevisorReadOnlyMiddleware.php) mit `HTTP 403 Forbidden` abgewiesen.

### 6.2 Revisionssicheres Audit-Log durchsuchen & filtern
Unter **Änderungsprotokoll / Audit-Log** (`AuditLogController`, `/audit`):
* Vollständiges, manipulationssicheres Verzeichnis aller Aktionen im System (Append-Only).
* Filterbar nach Benutzer, Aktion (`status_change`, `assignment`, `approval_granted`), Entität und Zeitraum.
* **Detail-Vergleich:** Klick auf einen Eintrag zeigt exakt alte Werte (`old_values`) und neue Werte (`new_values`). Passwörter und kryptografische Schlüssel werden automatisch maskiert (`[GEÄNDERT]`).

### 6.3 Export von Revisionsberichten
Audit-Logs und Ticket-Listen können für externe Wirtschaftsprüfer oder BSI-Audits als CSV- oder PDF-Berichte exportiert werden.

---

## 7. Datenverwaltung (Import & Export)

Unter **Datenverwaltung** (`DataManagementController`, `/data`):

### 7.1 Daten exportieren (CSV & JSON)
Unter `/data/export`:
* Exportiere Tickets, CMDB-Assets oder IRM-Rollen.
* Alle Exporte sind durch Neutralisierung führender Sonderzeichen (`=`, `+`, `-`, `@`) vor CSV Formula Injection geschützt.

### 7.2 Geführter Import-Assistent
Unter `/data/import`:
1. **Datei hochladen:** Wähle eine CSV- oder JSON-Datei.
2. **Vorschau & Feld-Mapping:** Weise die Spalten der Quell-Datei den Feldern in ServiceAnker zu.
3. **Validierung:** Das System prüft Datentypen und zeigt eventuelle Fehler vorab an.
4. **Ausführung:** Der Import wird ausgeführt; fehlerhafte Zeilen können in einer separaten Fehlerdatei heruntergeladen werden.

---

## 8. Reporting & ITIL-Kennzahlen (`ReportController`, `/reports`)

Über den Bereich **Reporting** (`ReportController`, `/reports`):
* Analyse zentraler ITIL-Service-Desk-Metriken:
  * First Contact Resolution (FCR) Rate
  * Durchschnittliche Reaktions- und Lösungszeiten (MTTA / MTTR)
  * SLA-Erfüllungsquoten und Trendkurven
  * Incident-Verteilung nach Kategorien, Service-Centern und Prioritäten
* Exportierbar für Management-Präsentationen und kontinuierliche Serviceverbesserung (CSI).

