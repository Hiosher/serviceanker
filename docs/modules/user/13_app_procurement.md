# Modul-Handbuch (Benutzer): 13. Anwendungsbeschaffung & Software-Onboarding

> **Version:** 1.2.0  
> **Zielgruppe:** Requester, Agent, Teamlead, Approver (Triage, Architektur, ISB, Datenschutz, Betriebsrat, Einkauf), Asset Manager, Revisor  
> **Gültigkeitsbereich:** Fachliche Nutzung des Systemmoduls `SystemModule::APP_PROCUREMENT` (`app_procurement`)  
> **Verwandte Dokumente:** [Admin-Handbuch: Anwendungsbeschaffung](../admin/13_app_procurement.md) · [Benutzer-Handbuch](../../USER_MANUAL.md)

---

## 1. Modul-Steckbrief & Routen

Das Modul **Anwendungsbeschaffung & Software-Onboarding (`app_procurement`)** orchestriert die rechts-, sicherheits- und architekturkonforme Neueinführung von Fachanwendungen, Cloud-/SaaS-Diensten und Softwareprodukten (`APP#`). Es führt Antragsteller und interdisziplinäre Prüfgremien (Service-Center-Triage, Enterprise-Architektur, Informationssicherheit/ISB, Datenschutz/DSB, Personal-/Betriebsrat, Einkauf sowie Technische & Fachliche QS) durch einen mehrphasigen Governance-Prozess bis hin zur 1-Klick-Go-Live-Transition und einem kryptografisch gesiegelten **PDF-Compliance-Dossier**.

| Funktionsbereich | URL-Pfad | Zuständiger Controller | Primäre Zielgruppe |
| :--- | :--- | :--- | :--- |
| **Beschaffungs-Übersicht & Mein Prüf-Fokus** | `/app-procurement` | `AppProcurementController` | Requester, Agent, Approver, Teamlead, Revisor |
| **Neuen Beschaffungsantrag (`APP#`) stellen** | `/app-procurement/create` | `AppProcurementController` | Requester, Agent, Teamlead |
| **Progressives Beschaffungs-Dossier & Gates** | `/app-procurement/{id}` | `AppProcurementController` | Requester, Agent, Approver, Revisor |
| **Gate-Prüfung, Rückfragen & Abstimmung** | `/app-procurement/{id}/gates/{gateId}/*` | `AppProcurementController` | Approver (Fachprüfer), Teamlead |
| **Test- & QS-Matrix (Screenshots, Delegation)** | `/app-procurement/{id}/tests/*` | `AppProcurementController` | Agent (Technik-Test), Requester (Fach-Test) |
| **Neuantrag aus abgelehntem Vorgang** | `/app-procurement/{id}/restart` | `AppProcurementController` | Requester, Agent |
| **1-Klick Go-Live Transition (CMDB/SAM/IRM)** | `/app-procurement/{id}/transition` | `AppProcurementController` | Agent, Asset Manager, Teamlead |
| **Standardisiertes PDF-Dossier exportieren** | `/app-procurement/{id}/dossier` | `AppProcurementController` | Alle Beteiligten, Revisor, Admin |
| **Prozessmanagement- & SLA-Reporting** | `/app-procurement/reporting` | `ProcurementReportingController` | Teamlead, Prozessmanager, Revisor, Admin |
| **Blueprint-Detailanalyse (Prüfschritt-Drill-Down)** | `/app-procurement/reporting/blueprint/{id}` | `ProcurementReportingController` | Teamlead, Prozessmanager, Revisor, Admin |

---

## 2. Konzepte, Datenmodell & Status-Lebenszyklus

### 2.1 Die 3 verpflichtenden Governance-Rollen
Jede einzuführende Anwendung erfordert spätestens beim Abschluss der Triage die klare Benennung von drei Verantwortlichen:
1. **Business Owner (Fachverantwortlicher / Organisatorische Stelle):** Trägt die fachliche und budgetäre Gesamtverantwortung für den Einsatz der Software.
2. **Functional Admin (Fachlicher Administrator):** Betreut die Anwendung fachlich im Tagesbetrieb (z. B. Benutzeranlage, Stammdatenpflege innerhalb der Applikation).
3. **Technical Owner (Technischer Verantwortlicher):** Verantwortet Betrieb, Hosting, Schnittstellen, Patch-Management und technische Integration im Service-Center.

### 2.2 Mehrphasiger Governance-Lebenszyklus & Progressives Dossier-Layout

```mermaid
stateDiagram-v2
    [*] --> draft : Entwurf angelegt (APP#)
    draft --> stage_0_triage : Antrag eingereicht (Triage & Duplikatcheck)
    stage_0_triage --> in_review : Triage freigegeben (Start der Fach-Gates)
    in_review --> clarification_needed : Prüfer stellt Rückfrage (Gate-SLA pausiert)
    clarification_needed --> in_review : Antragsteller beantwortet Rückfrage
    in_review --> testing : Fach-Gates bestanden (Start QS- & Testphase)
    testing --> approved : Technischer & Fachlicher Test erfolgreich
    in_review --> rejected : Gate-Ablehnung (Veto)
    rejected --> draft : 1-Klick-Neuantrag mit Datenübernahme
    approved --> transitioned : 1-Klick Go-Live Transition (CMDB / SAM / IRM / RFC)
```

* **Progressives Dossier & Rechte Split-Screen-Seitenleiste:**
  * Im Hauptbereich stehen immer dein persönliches Prüfer-Cockpit (**„Mein Prüf-Fokus“**) und die **aktuell aktive Phase** im Mittelpunkt.
  * Über die ausklappbare **rechte Beschaffungsakte (Split-Screen-Seitenleiste)** hast du während des Ausfüllens deiner Prüf-Checkliste jederzeit parallelen Zugriff auf **3 Reiter**: *1. Antrag & Intake*, *2. Abgeschlossene Phasen (inkl. LIFO-Wiedereröffnung)* und *3. Dateianlagen & Betriebsauflagen*.

---

## 3. Schritt-für-Schritt-Workflows je Rolle

### 3.1 Für Antragsteller (Requester): Software beantragen, Rückfragen klären & Fachtest dokumentieren
1. **Antrag erfassen (`/app-procurement/create`):**
   * Wähle den passenden **Prozess-Blueprint** (z. B. *SaaS-/Cloud-Anwendung* oder *On-Premises-Fachanwendung*) sowie das **federführende Service-Center**.
   * Trage Anwendungsname, Hersteller (optional inkl. Hersteller-Ansprechpartner und Hersteller-E-Mail-Adresse) und Einsatzzweck ein. Beachte die **Live-CMDB-Duplikatprüfung**: Zeigt das System an, dass eine gleichartige Software bereits existiert, prüfe zunächst deren Mitnutzung.
   * Fülle den Intake-Fragebogen aus, lade vorhandene Herstellerunterlagen (Angebot, Leistungsbeschreibung, TOMs, AVV) hoch – optional unterstützt durch die **KI-Dokumentenauswertung** – und reiche den Antrag ein.
2. **Prüfer-Rückfragen beantworten (`clarification_needed`):**
   * Stellt ein Fachprüfer (z. B. Datenschutz oder ISB) eine Rückfrage, erhältst du eine E-Mail mit Direktlink (`#gate-{id}`).
   * Während deiner Zuarbeit ist die SLA des betreffenden Gates pausiert. Beantworte die Frage im Kommunikations-Stream und lade ggf. angeforderte Nachweise hoch, um das Gate sofort wieder zu aktivieren.
3. **Fachlichen Integrations- & Funktionstest dokumentieren:**
   * In der Testphase dokumentierst du in der strukturierten **Testfall-Matrix** die geprüften fachlichen Funktionen, fügst Nachweis-Screenshots direkt per Zwischenablage (**`Strg + V`**) oder Drag & Drop ein und erteilst die fachliche Abnahme (*Hinweis:* Du kannst einzelne Test-Gates bei Bedarf auch per Modal an einen Fachkollegen delegieren).
4. **Bei Ablehnung: 1-Klick-Neuantrag starten:**
   * Wurde ein Antrag abgelehnt, kannst du über **„Neuantrag auf dieser Basis erstellen“** sämtliche Intake-Angaben und allgemeinen Anhänge in einen neuen Entwurf übernehmen und dort gezielt die bemängelten Punkte nachbessern.

### 3.2 Für Triage-Bearbeiter & Fachprüfer (Approver: Architektur, ISB, DSB, Betriebsrat, Einkauf)
1. **Stufe 0 – Triage & Governance-Rollen vervollständigen:**
   * Das federführende Service-Center prüft die Vollständigkeit, legt den Ziel-CI-Typ fest und hinterlegt verbindlich *Business Owner*, *Functional Admin* und *Technical Owner*.
2. **Parallele & bedingte Fach-Gates prüfen (`/app-procurement/{id}`):**
   * Klicke oben im Banner **„Mein Prüf-Fokus“** auf dein zugewiesenes Gate.
   * Öffne rechts die **Beschaffungsakte** (Split-Screen), um parallel Herstellerdokumente oder Ergebnisse vorangegangener Phasen einzusehen.
   * Fülle die spezifische **Gate-Checkliste** aus, prüfe das Vorliegen erforderlicher Pflichtdokument-Kategorien (z. B. *AVV* beim Datenschutz-Gate) und hinterlege bei Bedarf verbindliche **Betriebsauflagen (Conditions)**.
   * Entscheide: **Freigeben**, **Freigeben unter Auflagen**, **Rückfrage an Antragsteller stellen** (pausiert die Gate-SLA) oder **Ablehnen**.
   * *Quorum & Vier-Augen-Prinzip:* Erfordert ein Gate mehrere Stimmen (`required_approvals_count > 1`), wird jede Einzelstimme protokolliert, bis das Quorum erreicht ist.
3. **Direkte E-Mail-Kommunikation mit Herstellern (`#procurement-emails`):**
   * Über die Karte **„E-Mail-Kommunikation“** schreibst du direkt aus der Beschaffungsakte heraus den Hersteller, den Antragsteller oder externe Stellen über das Service-Center-Postfach an (inkl. optionaler Zuordnung zu deinem Prüf-Gate und optionaler **Netto-SLA-Pause „Warten auf Hersteller“**).
   * Antworten mit `[APP#YYYY-MM-DD-XXXX]` im Betreff oder per Antworten-Funktion des Mail-Clients landen automatisch im E-Mail-Verlauf der Akte, setzen eine aktive Hersteller-Wartepause fort, importieren mitgesendete PDF-/Herstellerunterlagen automatisch in den Unterlagen-Pool (inkl. Text-Extraktion) und benachrichtigen dich per E-Mail.
   * An jeder Nachricht stehen 1-Klick-Aktionen für **„Antworten“** und **„Weiterleiten“** bereit. Die Korrespondenz ist für alle Aktenbeteiligten transparent einsehbar.
4. **LIFO-Wiedereröffnung abgeschlossener Phasen:**
   * Muss eine bereits abgeschlossene Phase korrigiert werden, kann jeweils die **zuletzt abgeschlossene Phase (Last-In-First-Out)** im Reiter *Abgeschlossene Phasen* mit Pflichtbegründung wiedereröffnet werden.

### 3.3 Für Service-Center & Asset Manager: 1-Klick Go-Live Transition & PDF-Dossier
1. **Go-Live Transition ausführen (`/app-procurement/{id}/transition`):**
   * Sobald alle Fach- und Test-Gates erfolgreich durchlaufen sind (`approved`), klicke auf **„Go-Live Transition durchführen“**.
   * Je nach Blueprint-Konfiguration erzeugt ServiceAnker in einer Transaktion:
     * das produktive **CMDB-CI** (inkl. Übernahme der 3 Governance-Rollen und Betriebsauflagen),
     * den **Vertrags- und SAM-Lizenzpool-Eintrag**,
     * initiale **IRM-Berechtigungen** sowie
     * einen verknüpften **Rollout-Change (RFC)**.
2. **Standardisiertes PDF-Compliance-Dossier abrufen (`/app-procurement/{id}/pdf`):**
   * Erzeugt ein lückenloses, 10-teiliges Prüf- und Revisionsdokument (inkl. aller Gate-Voten, Betriebsauflagen, Test-Screenshots, SLA-Chronologie, kompakter Übersichtstabelle der E-Mail-Korrespondenz und kryptografischem **SHA-256-Integritätssiegel**).

---

## 4. Modul-Integrationen, SLAs & Benachrichtigungen

* **Procurement-SLAs & Eskalations-Engine:** Jedes Gate verfügt über eigene Netto-SLA-Zielzeiten (Gelb-Warnung und Rot-Eskalation via `cron_procurement_sla_check.php`). Antragsteller-Liegezeiten bei Rückfragen werden fair getrennt erfasst.
* **Prozess-Reporting (`/app-procurement/reporting` & `/app-procurement/reporting/blueprint/{id}`):** Bietet Prozessmanagern, Teamleads und Revisoren detaillierte Durchlaufzeit-Analysen je Blueprint (inkl. Drill-Down in die chronologische Prüfschritt-Analyse aller Gates einer Prozessvorlage) sowie eine gezielte Engpass-Auswertung (**„Engpässe nach Prüfschritt“** listet ausschließlich Prüfschritte mit mindestens einer Fristüberschreitung `overdue_count > 0`) inkl. CSV-Export.

---

## 5. Best Practices & Häufige Fragen (FAQ)

* **Warum ist der Freigabe-Button in meinem Prüf-Gate oder Test-Gate gesperrt?**  
  In Fach-Gates prüft das System, ob alle Pflichtfelder des Gate-Fragebogens ausgefüllt und alle für dieses Gate geforderten **Pflichtdokument-Kategorien** (z. B. *Sicherheitskonzept / TOMs*) hochgeladen wurden. In **Test-Gates** greift zudem eine automatische Freigabesperre, solange mindestens ein dokumentierter Testfall noch den Status *Fehlgeschlagen (`failed`)* oder *Offen* aufweist.
* **Sehen Fachprüfer in der Liegezeiten-Übersicht die persönlichen Namen säumiger Prüfer anderer Abteilungen?**  
  Nein. Aus Datenschutz- und Mitbestimmungsgründen zeigt das Transparenz-Banner für Fachprüfer lediglich aggregierte Gate-Laufzeiten auf Funktionsebene (ohne persönliche Namensnennung); die Detailansicht liegt beim federführenden Service-Center und im Prozess-Reporting (`procurement.reporting`).
