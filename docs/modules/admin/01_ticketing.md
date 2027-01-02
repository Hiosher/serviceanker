# Modul-Handbuch (Administration): 01. Incident- & Request-Management (Ticketing)

> **Version:** 1.8.0  
> **Zielgruppe:** Systemadministratoren (`admin`), Service-Desk-Leiter (`teamlead`), Revisoren (`revisor`)  
> **Gültigkeitsbereich:** Administration des Systemmoduls `SystemModule::TICKETING` (`ticketing`) – Schalter: `module.ticketing.enabled` · `.env`: `MODULE_TICKETING_ENABLED`  
> **Verwandte Dokumente:** [Benutzer-Handbuch: Ticketing](../user/01_ticketing.md) · [Administrator-Handbuch](../../ADMIN_MANUAL.md) · [Technische Gesamtdokumentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **Incident- & Request-Management (`ticketing`)** steuert die gesamte Vorlagen-, Formular- und Workflow-Engine, die Netto-SLA-Berechnung (inkl. Geschäftszeiten und Feiertagskalender), die regelbasierte Eingangs-Routing-Engine, die konfigurierbare Ticket-Statusmaschine sowie die Multi-Account-E-Mail-Integration (Microsoft Graph API OAuth 2.0 & IMAP/SMTP).

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **Incident- & Service-Katalog-Vorlagen (DAG-Workflows)** | `/admin/templates` | `TemplateController`, `TemplateApiController` | `TemplateManagementService`, `ServiceCatalogValidator` (`service_catalog_items`) |
| **SLA-Profile, Geschäftszeiten & Feiertage** | `/admin/sla` | `SlaProfileController` | `SlaCalculatorService`, `PriorityMatrixService` (`sla_profiles`, `holidays`) |
| **Automatische Routing-Regeln** | `/admin/routing-rules` | `RoutingRuleController` | `RoutingRuleService` (`routing_rules`) |
| **Ticket-Statusmaschine, Auto-Close & Wiedervorlagen** | `/admin/transitions` | `SystemSettingsController` | `TicketStateMachine`, `TicketAutoCloseService`, `TicketFollowUpService` (`system_settings`) |
| **Störungs-Einstiegsbereiche (Stufe 1)** | `/admin/incident-intake-areas` | `IncidentIntakeAreaController` | `IncidentIntakeAreaService`, `IncidentIntakeService` (`incident_intake_areas`) |
| **Service-Center (1st-/2nd-Level) & Kategorien-Mapping** | `/admin/service-centers`, `/admin/categories` | `ServiceCenterController`, `CategoryController` | `ServiceCenterService`, `CategoryService` |
| **E-Mail-Konten (MS Graph & IMAP/SMTP)** | `/admin/mail-accounts` | `MailAccountController`, `MailAccountApiController` | `MailAccountService`, `MsGraphClientService` (`mail_accounts`) |
| **Zentrale Mail-Administration & Signaturen** | `/admin/mail` | `MailAdministrationController` | `TicketEmailService`, `SmtpQueueService` |
| **Interaktiver Mail-Monitor (Ingest & Queue)** | `/admin/mail-monitor` | `MailMonitorController`, `MailMonitorApiController` | `MailIngestService`, `SmtpQueueService` (`mail_queue`, `mail_ingest_logs`) |

### Verhalten bei Deaktivierung (`MODULE_TICKETING_ENABLED=false`)
Wird `ticketing` deaktiviert, pausieren der automatische und manuelle E-Mail-Ingest (`cron_mail_ingest.php`, Sofort-Abruf) sowie die Ticket-Nachverarbeitung (*„Als Ticket freigeben“*) automatisch. Die E-Mail-Administration (`/admin/mail`, `/admin/mail-accounts`) und der ausgehende E-Mail-Versand (`cron_mail_queue.php`) bleiben als modulunabhängige Kern-Infrastruktur für alle anderen Module vollständig nutzbar. Sofern `self_service_orders` aktiv ist, ersetzt der `NavigationService` das Ticket-Menü nahtlos durch die schlanke Auftragsverwaltung (`/orders`).

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 Dynamische Vorlagen, Störungs-Einstiegsbereiche & Parallele DAG-Workflows (`/admin/templates`, `/admin/incident-intake-areas`)
1. **Störungs-Einstiegsbereiche & Service-Center-Support-Level pflegen:**
   * Klassifiziere Service-Center unter `/admin/service-centers` als **1st-Level** (Erstkontakt) oder **2nd-Level** (Fachteam / Eskalation). Melder dürfen bei manueller Auswahl in der Störungserfassung ausschließlich aktive 1st-Level-Service-Center wählen.
   * Pflege unter **Service-Konfiguration → Störungs-Einstiegsbereiche** (`/admin/incident-intake-areas`, exklusiv für Administratoren mit `system.settings`) die schlanken Einstiegskarten für Stufe 1 (z. B. *Hardware & Arbeitsplatz*, *Software & Anwendungen*, *Sonstiges*, optional weitere Fachbereiche wie *Facilitymanagement*; gegen Wildwuchs auf maximal 8 aktive Bereiche begrenzt).
   * Hinterlege bei Bedarf an **CMDB-Typ-Vorlagen** (`/admin/cmdb/templates`) sowie an einzelnen **Geräten/Systemen** (`/cmdb/{id}`) ein zuständiges **1st-Level-** und **2nd-Level-Service-Center** sowie die Melder-Sichtbarkeit. Beim Routing einer Störung gilt verbindlich: **Gerät (CI) gewinnt vor Vorlage** (am CI zuerst 1st-Level; ist nur 2nd-Level gepflegt, direkt 2nd-Level), erst danach greift das optionale Service-Center der Vorlage bzw. die manuelle 1st-Level-Auswahl.
2. **Vorlagentyp, Bereich & Service-Center festlegen (`/admin/templates`):**
   * Erstelle Vorlagen für **Incidents** (Service-Center und Kategorie sind hier optional; optionaler **Einstiegsbereich** für die Störungserfassung) oder **Service Requests** (mit Service-Center und Kategorie).
   * **Fristfreie Vorlagen (`is_sla_exempt`):** Deaktiviere bei Bedarf den Schalter *„SLA- & Fristenberechnung aktiv“* für Vorlagen ohne feste Durchlaufzeit (z. B. Langzeit-Beschaffungen).
   * **Mitmelder & „Im Auftrag melden“ (`allow_co_requesters`, `allow_on_behalf_of`):** Lege je Vorlage fest, ob Endanwender zusätzliche Mitmelder beteiligen oder die Leistung im Auftrag einer anderen Person anfordern dürfen (ergänzend zur Service-Center-Einstellung `allow_requester_co_requesters`, die bei vertraulichen Centern standardmäßig deaktiviert ist).
2. **Dynamischer Formular-Designer (`form_schema`):**
   * Definiere Eingabefelder (`text`, `textarea`, `select`, `checkbox`, `date`, `number`, `cmdb_ci`).
   * **Bedingte Felder (`depends_on`):** Blende Folgefelder nur ein, wenn ein übergeordnetes Feld einen bestimmten Wert hat.
   * **CMDB-Auto-Fill (`cmdb_ci`):** Verknüpft das ausgewählte Asset automatisch mit dem Ticket und kann Attribute (wie den Data Owner) direkt für Genehmigungsschritte bereitstellen.
3. **Parallele Workflow-Engine (Directed Acyclic Graph – DAG):**
   * Modelliere mehrstufige oder parallele Prozessschritte mit Fork-Join-Synchronisation:
     * `approval` (Genehmigung durch Vorgesetzten, spezifischen User, IRM-Stelle, Custom Group oder LDAP-Gruppe inkl. Stellvertreter-Regelung),
     * `subtask` (Prüf-/Arbeitsaufgabe im Ticket),
     * `sub_request` (Automatisches Child-Ticket in einem anderen Service-Center),
     * `webhook` (Aufruf eines externen Systems).

### 2.2 Konfigurierbare Ticket-Statusübergänge & Automatisches Schließen (`/admin/transitions`)
* **ITIL-Standardmodus (`itil`):** Strikte Einhaltung der ITIL-Phasen (z. B. muss ein neues Ticket erst übernommen werden (`in_progress`), bevor eine Rückfrage (`pending_customer`) gestellt oder das Ticket gelöst werden kann).
* **Individueller Modus (`custom` / KMU-Praxis-Preset):** Erlaubt die freie Konfiguration der Übergangsmatrix per Checkbox-Raster (z. B. direkte Rückfrage oder Sofortlösung aus Status `new`) sowie die Steuerung der Pflichtfeld-Regeln (*Lösungstext bei Gelöst*, *Kommentar bei Rückfrage*, *Begründung bei Wiedereröffnung*).
* **Automatisches Schließen gelöster Tickets (`Gelöst` → `Geschlossen`):** Unabhängige Konfigurationskarte mit eigenem Speichern-Button (`POST /admin/settings/transitions/auto-close`) und aggregierter Live-Vorschau. Steuert Kalendertage (Standard: 7), einbezogene Ticket-Typen (Standard: Incident & Service Request), optionale Vorwarn-E-Mail (Standard: 2 Tage vorher inkl. Altticket-Schonfrist), Abschluss-E-Mail (zwei eigene System-E-Mail-Vorlagen) sowie optionalen Systemkommentar. Offene Genehmigungen, Kollaborationen, Unteraufgaben, offene Child-Tickets sowie Einzel-Ausnahmen am Ticket überspringen das automatische Schließen zuverlässig.
* **Wiedervorlagen für Tickets:** Eigenständige Konfigurationskarte (`POST /admin/settings/transitions/follow-up`) mit aggregierter Vorschau fälliger und geplanter Termine. Steuert Aktivierung, Standard-Uhrzeit (`09:00`), Standard-Optionen für stillen Rückwechsel aus Warten auf In Bearbeitung sowie automatisches Aufheben bei eingehender Antwort und den optionalen Pflicht-Schalter beim Wechsel in einen Warten-Status. Die zugehörige E-Mail-Vorlage (*Ticket: Fällige Wiedervorlage*) ist unter `/admin/mail?tab=templates` anpassbar.

### 2.3 SLA-Matrix (`/admin/sla`) & Routing-Regeln (`/admin/routing-rules`)
* **SLA-Profile:** Definiere Reaktions- und Lösungszeiten für `P1` bis `P4`, Geschäftszeiten pro Wochentag (z. B. Mo–Fr 08:00–17:00 Uhr) und regionale Feiertage.
* **Routing-Regeln:** Automatische Zuweisung eingehender Tickets anhand von Kategorie, Schlagworten, E-Mail-Absenderdomain oder Priorität an das richtige Service-Center bzw. Team.

### 2.4 E-Mail-Integration & Mail-Monitor (`/admin/mail*`)
* **Postfächer (`/admin/mail-accounts`):** Anbindung via **Microsoft Graph API** (Tenant-ID, Client-ID, Client-Secret) oder **IMAP/SMTP** inkl. konfigurierbarer Absenderprüfung (`Authentication-Results` im Modus **Aus**, **Weich** oder **Strikt** sowie optionaler `Authserv-ID`-Allowlist).
* **Mail-Administration (`/admin/mail`):** Zuordnung von Absenderadressen (inkl. Live- und Speicherprüfung, ob für die globale Standard-Absender-Adresse ein aktives Abruf-Postfach eingerichtet ist), HTML-/Text-Signaturen, Auto-Reply-Vorlagen, allen bearbeitbaren System-E-Mail-Vorlagen je Service-Center sowie der Aufbewahrungsfrist für die Ingest-Quarantäne.
* **Mail-Monitor (`/admin/mail-monitor`):** Echtzeit-Überwachung von `mail_queue` (Ausgang) und `mail_ingest_logs` (Eingang inkl. Loop-Detection & Quarantäne-Queue) mit 1-Klick-Aktionen für **Retry**, **Cancel**, **Freigabe** an Ticket/Change/Beschaffung und **Verwerfen**.

---

## 3. RBAC-Berechtigungsmatrix

| Permission-Slug | Beschreibung | Standard-Rollen |
| :--- | :--- | :--- |
| `tickets.create` | Eigene Incidents und Service Requests erstellen | Alle Rollen |
| `tickets.view_all` / `tickets.edit` | Tickets in zugewiesenen Service-Centern einsehen und bearbeiten | `agent`, `teamlead`, `admin` (`revisor` nur View) |
| `tickets.assign` / `tickets.transfer` | Tickets zuweisen und zwischen Service-Centern transferieren | `agent`, `teamlead`, `admin` |
| `ticket.reclassify` | Tickets zwischen Service-Anfrage (`SRQ#`) und Störung (`INC#`) mit Nummern-Alias umklassifizieren | `agent`, `teamlead`, `admin` |
| `tickets.approve` | Genehmigungsschritte in Service Requests entscheiden | `approver`, `teamlead`, `admin` |
| `templates.manage` | Vorlagen, Formular-Schemata und DAG-Workflows verwalten | `admin`, `teamlead` |
| `sla.manage` / `routing.manage` | SLA-Profile, Feiertage und Routing-Regeln konfigurieren | `admin` |
| `mail.manage` | E-Mail-Konten, Signaturen und Mail-Monitor verwalten | `admin` |

---

## 4. CLI-Worker, Cronjobs & Automatisierung

| CLI-Skript | Empfohlenes Intervall | Aufgabe & Funktionsweise |
| :--- | :--- | :--- |
| `cli/cron_mail_ingest.php` | Alle 1–2 Minuten | Ruft neue E-Mails via MS Graph / IMAP ab, prüft Absender-Authentifizierung, Thread-Berechtigungen und Vertraulichkeitsschutz, quarantäniert verdächtige Eingänge und bereinigt abgelaufene Quarantäne-Inhalte. |
| `cli/cron_mail_queue.php` | Jede Minute | Verarbeitet ausgehende E-Mails aus `mail_queue` über das jeweils dem Service-Center zugeordnete Konto. |
| `cli/cron_sla_check.php` | Alle 5 Minuten | Berechnet Netto-SLA-Restzeiten unter Berücksichtigung von Geschäftszeiten/Pausen und versendet Vorwarnungen (80 %) sowie SLA-Breach-Eskalationen. |
| `cli/cron_ticket_auto_close.php` | Zyklisch (`bin/worker.php ticket:auto-close`) | Prüft gelöste Tickets gegen die konfigurierte Auto-Close-Frist, versendet einmalige Vorwarn-E-Mails (inkl. Schonfrist für Alttickets) und schließt fällige Tickets atomar mit Systemkommentar und Audit-Log. |
| `cli/cron_ticket_follow_up.php` | Zyklisch (`bin/worker.php ticket:follow-up`) | Löst fällige interne Ticket-Wiedervorlagen atomar aus, stellt Warten-Tickets optional still auf In Bearbeitung zurück, schreibt einen internen Systemkommentar und versendet einmalig Fälligkeits-E-Mails an berechtigte Bearbeiter (Fallback: Teamleads / Service-Center). |

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Eingehende E-Mail wurde als „Loop / Ignored“ markiert:**  
  Der `MailIngestService` schützt vor Endlosschleifen (Auto-Responder-Loops), indem er Header wie `Auto-Submitted`, `X-Loop` sowie hochfrequente Sendungen derselben Adresse prüft. Im **Mail-Monitor (`/admin/mail-monitor`)** kann eine fälschlich abgewiesene E-Mail per **Reprocess** manuell nachverarbeitet werden.
* **SLA-Fristen laufen nachts weiter:**  
  Prüfe unter `/admin/sla`, ob dem Service-Center ein SLA-Profil mit definierten Geschäftszeiten (statt 24/7) zugewiesen ist.
