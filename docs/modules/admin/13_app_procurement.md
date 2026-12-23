# Modul-Handbuch (Administration): 13. Anwendungsbeschaffung & Software-Onboarding

> **Version:** 1.4.0  
> **Zielgruppe:** Systemadministratoren (`admin`), Prozess- & Enterprise-Architekten, Revisoren (`revisor`)  
> **Gültigkeitsbereich:** Administration des Systemmoduls `SystemModule::APP_PROCUREMENT` (`app_procurement`) – Schalter: `module.app_procurement.enabled` · `.env`: `MODULE_APP_PROCUREMENT_ENABLED`  
> **Verwandte Dokumente:** [Benutzer-Handbuch: Anwendungsbeschaffung](../user/13_app_procurement.md) · [Administrator-Handbuch](../../ADMIN_MANUAL.md) · [Technische Gesamtdokumentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **Anwendungsbeschaffung & Software-Onboarding (`app_procurement`)** bietet einen hochflexiblen **WebGUI-Blueprint- & Prozess-Designer**, mit dem Administratoren mehrphasige Prüf-, Governance- und Test-Workflows für neue Software und Cloud-Services ohne Programmieraufwand modellieren können. Es integriert eine **erweiterte Bedingungs-Engine (UND/ODER & Gate-Ergebnis-Abhängigkeiten)**, **Gate-spezifische Netto-SLAs**, die **KI-gestützte Dokumentenauswertung (`AiTask::PROCUREMENT_DOC_ANALYSIS`)**, die **1-Klick Go-Live Transition** sowie das standardisierte **10-teilige PDF-Compliance-Dossier**.

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-/Fach-Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **Visueller Blueprint- & Prozess-Designer** | `/admin/app-procurement/blueprints` (`?tab=blueprints`) | `AppProcurementBlueprintController`, `AppProcurementApiController` | `AppProcurementService` (`app_procurement_blueprints`) |
| **Globale PDF-Dossier-Governance** | `/admin/app-procurement/blueprints?tab=pdf` | `AppProcurementBlueprintController`, `SystemSettingsController` | `AppProcurementPdfService` (`system_settings`) |
| **Prozessmanagement- & SLA-Reporting** | `/app-procurement/reporting` | `ProcurementReportingController` | `AppProcurementService` (`app_procurements`, `app_procurement_gates`) |
| **Operative Beschaffungsakten & Transition** | `/app-procurement/*` | `AppProcurementController` | `AppProcurementService`, `ProcurementDocumentExtractorService` |

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 Visueller Prozess- & Blueprint-Designer (`/admin/procurement-blueprints`)
Unter `/admin/procurement-blueprints` verwaltest du beliebig viele Prozess-Blueprints (z. B. *SaaS / Cloud-Anwendung*, *On-Premises Enterprise Software*, *Low-Risk Desktop-Tool*):
* **Ergonomische Orientierung & Strukturübersicht:** Umfangreiche Phasen und Gates lassen sich über zyklisch farbkodierte linke Phasenränder (4 Design-Token-Akzente) und zweifarbig abwechselnde linke Gate-Ränder sofort visuell trennen; Schritt 2, Schritt 3 sowie alle Phasen und Gates lassen sich einzeln oder gesammelt ein-/ausklappen und über die rechts angeheftete Strukturübersicht (mit Live-Synchronisation, kombiniertem Scrollspy-/Fokus-Tracking, Direktsprung inkl. automatischem Aufklappen und schnellem *„Speichern“*-Button) gezielt ansteuern.
1. **Grunddaten & Service-Center-Einschränkung:**
   * Vergib Titel, Beschreibung, Ziel-CI-Typ (z. B. `application`) und wähle per Checkbox-Matrix die **zulässigen federführenden Service-Center** (*Ist genau 1 Center gewählt, wird dieses beim Antrag fest vorbelegt*).
   * Hinterlege einen **Abschluss-Verteiler** (User, Rollen, Gruppen, Stellen), der bei finaler Freigabe automatisch benachrichtigt wird.
2. **Intake-Fragebogen & Governance-Schema:**
   * Konfiguriere die Antragsfelder sowie das **Governance-Formular-Schema** für die 3 Pflichtrollen (*Business Owner*, *Functional Admin*, *Technical Owner*).
3. **Sichtbare Triage-Phase (`stage_0_triage`) & Mehrphasige Prüf-Gates:**
   * Die **Stufe 0 (Triage)** ist direkt im Designer sichtbar und frei anpassbar (inkl. 1-Klick-Wiederherstellung des Standard-Triage-Schemas).
   * Lege beliebig viele **Prüf-Phasen (Stages)** mit parallelen **Fach-Gates** an (z. B. *Enterprise Architektur*, *Informationssicherheit / ISB*, *Datenschutz / DSB*, *Personal-/Betriebsrat*, *Einkauf & Lizenzrecht*, *Technischer Test*, *Fachlicher Integrationstest*).
4. **Erweiterte Gate-Konfiguration:**
   * **Zuständigkeit (Assignee):** Feste Rolle/Gruppe/Stelle/User oder dynamisch aus den Governance-Rollen (`governance:business_owner`, `governance:functional_admin`, `governance:technical_owner`, `lead_service_center`).
   * **Quorum & Vier-Augen-Prinzip:** Anzahl erforderlicher Zustimmungen (`required_approvals_count`, z. B. `2` für Vier-Augen-Freigabe bei Selbstfreigabe-Sperre).
   * **Kombinierte Aktivierungs- & Auto-Approve-Bedingungen:** UND/ODER-Regelgruppen (`match: all` / `any`) auf Basis von Intake-Feldern (`intake.cloud_hosting == 'ja'`) **oder Ergebnissen vorangegangener Gates** (`gate.architecture.risk_level == 'high'` mit automatischer *Deferred Evaluation*).
   * **Pflichtdokument-Kategorien (`required_document_categories`):** Erzwingt vor der Gate-Freigabe das Vorliegen bestimmter Dokumenttypen (z. B. `avv`, `toms`).
   * **Gate-Netto-SLA:** Ziel-Durchlaufzeit in Geschäftsstunden (`sla_target_hours`) und Vorwarnschwelle (`sla_warning_hours`).
5. **Go-Live-Transition-Konfiguration (`transition_config`):**
   * Steuere pro Blueprint, welche Zielobjekte beim Go-Live erzeugt werden dürfen bzw. standardmäßig angehakt sind (*CMDB-CI anlegen*, *Vertrag/SAM-Pool anlegen*, *IRM-Berechtigungen anlegen*, *Change Request erstellen*).

### 2.2 Zentralisierte PDF-Dossier-Governance (`/admin/app-procurement/blueprints?tab=pdf`)
Unter **Service-Konfiguration → Beschaffungs-Konfiguration → Compliance-PDF** (`/admin/app-procurement/blueprints?tab=pdf`, Alias `/admin/settings?tab=procurement`) legst du systemweit einheitlich den **Dokumenttitel**, **Untertitel / Organisationseinheit** und **Fußzeilentext** für das generierte PDF-Compliance-Dossier fest. Das Dossier enthält stets lückenlos alle 10 Prüf-, QS- und Korrespondenz-Kapitel (inkl. kompakter E-Mail-Übersicht und SHA-256-Integritätssiegel).

### 2.3 E-Mail-Integration & Vorlage für Hersteller-Antworten (`/admin/mail`)
Ausgehende E-Mails aus Beschaffungsakten nutzen automatisch das konfigurierte Service-Center-Postfach (`MailCenterProfile` / `MailAccount`). Eingehende Antworten auf `[APP#YYYY-MM-DD-XXXX]` (oder per `In-Reply-To`/`References`) werden über `cli/cron_mail_ingest.php` (Microsoft Graph und IMAP) automatisch zugeordnet – auch bei deaktiviertem Ticketing-Modul. Im Reiter **Vorlagen** unter `/admin/mail` lässt sich zudem die Benachrichtigungs-E-Mail bei eingehenden Beschaffungs-E-Mails (`procurement.email_received`) global oder je Service-Center anpassen. Bei vertraulichen Service-Centern greift eine zusätzliche Absender- und Thread-Prüfung gegen Fremdzugriffe.

---

## 3. RBAC-Berechtigungsmatrix

| Permission-Slug | Beschreibung | Standard-Rollen |
| :--- | :--- | :--- |
| `procurement.create` / `procurement.view` | Beschaffungsanträge (`APP#`) stellen und eigene/beteiligte Akten einsehen | Alle Rollen |
| `procurement.triage` | Stufe-0-Triage durchführen und Governance-Rollen festlegen | `agent`, `teamlead`, `admin` |
| `procurement.gate.review` | Zugewiesene Fach- und Test-Gates prüfen, Rückfragen stellen & abstimmen | `approver`, `agent`, `teamlead`, `admin` |
| `procurement.gate.assign` | Prüfer in Gates zuweisen oder Ad-hoc-Gates zur Laufzeit ergänzen | `teamlead`, `admin` |
| `procurement.email.send` | E-Mails direkt aus Beschaffungsakten versenden, beantworten, weiterleiten, Herstellerkontakt pflegen und Hersteller-SLA-Pausen steuern | `agent`, `approver`, `teamlead`, `admin` |
| `procurement.transition` | 1-Klick Go-Live Transition (CMDB, SAM, IRM, Change) ausführen | `asset_manager`, `teamlead`, `admin` |
| `procurement.reporting` | Prozessmanagement- & SLA-Dashboard (`/app-procurement/reporting`) inkl. Prüfer-Detailzeiten und CSV-Export nutzen | `teamlead`, `revisor`, `admin` |
| `procurement.blueprints.manage` | Prozess-Blueprints unter `/admin/procurement-blueprints` gestalten | `admin` |

---

## 4. CLI-Worker, Cronjobs & Automatisierung

| CLI-Skript | Empfohlenes Intervall | Aufgabe & Funktionsweise |
| :--- | :--- | :--- |
| `cli/cron_procurement_sla_check.php` | Alle 15 Minuten | Berechnet die Netto-Geschäftszeiten-SLAs aller aktiven Prüf-Gates (exklusive pausierter Klärungszeiten `clarification_needed`) und versendet zweistufige Eskalationsmails (Vorwarnung & SLA-Überschreitung). |
| `cli/cron_mail_queue.php` | Jede Minute | Versendet Gate-Aktivierungen, Rückfrage-Benachrichtigungen, direkte Hersteller-E-Mails, Freigabe-/Ablehnungsbescheide und Abschluss-Verteilermails. |
| `cli/cron_mail_ingest.php` | Alle 1–5 Minuten | Ruft konfigurierte Postfächer (Microsoft Graph & IMAP) ab, ordnet Antworten mit `[APP#YYYY-MM-DD-XXXX]` oder Thread-Headern der Beschaffungsakte zu, importiert Anhänge als Herstellerunterlagen und beendet aktive Hersteller-SLA-Pausen automatisch. |

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Lückenloser Governance-Audit-Trail:** Jede Blueprint-Änderung, jeder Phasenwechsel, jede Einzelstimme in einem Quorum-Gate, jede Klärungsschleife, jede LIFO-Wiedereröffnung, jeder hochgeladene Test-Screenshot (mit SHA-256-Hash) und jede Go-Live-Transition wird unveränderbar in `audit_logs` protokolliert.
* **Troubleshooting – Ein bedingtes Gate in Phase 2 wird nicht aktiviert:**  
  Prüfe im Blueprint-Designer die Bedingungs-Regelgruppe des Gates. Bezieht sich die Bedingung auf ein Feld eines Gates aus Phase 1 (`gate.<key>.<field>`), wird das Gate durch die *Deferred Evaluation* exakt in dem Moment ausgewertet und gestartet, in dem Phase 1 vollständig abgeschlossen wird.
