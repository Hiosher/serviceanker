# Modul-Handbuch (Administration): 01. Incident- & Request-Management (Ticketing)

> **Systemmodul:** `SystemModule::TICKETING` (`ticketing`)  
> **Modul-Schalter:** `module.ticketing.enabled` · `.env`: `MODULE_TICKETING_ENABLED`  
> **Zielgruppe:** Systemadministratoren (`admin`), Service-Desk-Leiter (`teamlead`), Revisoren (`revisor`)  
> **Korrespondierendes Benutzer-Handbuch:** [`docs/modules/user/01_ticketing.md`](../user/01_ticketing.md)  
> **Master-Referenzen:** [`docs/ADMIN_MANUAL.md`](../../ADMIN_MANUAL.md) · [`docs/TECHNICAL_DOCUMENTATION.md`](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **Incident- & Request-Management (`ticketing`)** steuert die gesamte Vorlagen-, Formular- und Workflow-Engine, die Netto-SLA-Berechnung (inkl. Geschäftszeiten und Feiertagskalender), die regelbasierte Eingangs-Routing-Engine, die konfigurierbare Ticket-Statusmaschine sowie die Multi-Account-E-Mail-Integration (Microsoft Graph API OAuth 2.0 & IMAP/SMTP).

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **Incident- & Service-Katalog-Vorlagen (DAG-Workflows)** | `/admin/templates` | `TemplateController`, `TemplateApiController` | `TemplateManagementService`, `ServiceCatalogValidator` (`service_catalog_items`) |
| **SLA-Profile, Geschäftszeiten & Feiertage** | `/admin/sla` | `SlaProfileController` | `SlaCalculatorService`, `PriorityMatrixService` (`sla_profiles`, `holidays`) |
| **Automatische Routing-Regeln** | `/admin/routing-rules` | `RoutingRuleController` | `RoutingRuleService` (`routing_rules`) |
| **Ticket-Statusmaschine (ITIL vs. Individuell)** | `/admin/settings?tab=transitions` | `SystemSettingsController` | `TicketStateMachine` (`system_settings`) |
| **Service-Center & Kategorien-Mapping** | `/admin/service-centers`, `/admin/categories` | `ServiceCenterController`, `CategoryController` | `ServiceCenterService`, `CategoryService` |
| **E-Mail-Konten (MS Graph & IMAP/SMTP)** | `/admin/mail-accounts` | `MailAccountController`, `MailAccountApiController` | `MailAccountService`, `MsGraphClientService` (`mail_accounts`) |
| **Zentrale Mail-Administration & Signaturen** | `/admin/mail` | `MailAdministrationController` | `TicketEmailService`, `SmtpQueueService` |
| **Interaktiver Mail-Monitor (Ingest & Queue)** | `/admin/mail-monitor` | `MailMonitorController`, `MailMonitorApiController` | `MailIngestService`, `SmtpQueueService` (`mail_queue`, `mail_ingest_logs`) |

### Verhalten bei Deaktivierung (`MODULE_TICKETING_ENABLED=false`)
Wird `ticketing` deaktiviert, pausieren der automatische und manuelle E-Mail-Ingest (`cron_mail_ingest.php`, Sofort-Abruf) sowie die Ticket-Nachverarbeitung (*„Als Ticket freigeben“*) automatisch (F-065). Die E-Mail-Administration (`/admin/mail`, `/admin/mail-accounts`) und der ausgehende E-Mail-Versand (`cron_mail_queue.php`) bleiben als modulunabhängige Kern-Infrastruktur für alle anderen Module vollständig nutzbar. Sofern `self_service_orders` aktiv ist, ersetzt der `NavigationService` das Ticket-Menü nahtlos durch die schlanke Auftragsverwaltung (`/orders`).

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 Dynamische Vorlagen & Parallele DAG-Workflows (`/admin/templates`, `F-001`, `F-015`, `F-029`)
1. **Vorlagentyp & Service-Center festlegen:**
   * Erstelle Vorlagen für **Incidents** oder **Service Requests** und ordne sie einem Service-Center sowie einer Kategorie zu.
   * **Fristfreie Vorlagen (`is_sla_exempt`, `F-029`):** Deaktiviere bei Bedarf den Schalter *„SLA- & Fristenberechnung aktiv“* für Vorlagen ohne feste Durchlaufzeit (z. B. Langzeit-Beschaffungen).
2. **Dynamischer Formular-Designer (`form_schema`):**
   * Definiere Eingabefelder (`text`, `textarea`, `select`, `checkbox`, `date`, `number`, `cmdb_ci`).
   * **Bedingte Felder (`depends_on`):** Blende Folgefelder nur ein, wenn ein übergeordnetes Feld einen bestimmten Wert hat.
   * **CMDB-Auto-Fill (`cmdb_ci`):** Verknüpft das ausgewählte Asset automatisch mit dem Ticket und kann Attribute (wie den Data Owner) direkt für Genehmigungsschritte bereitstellen.
3. **Parallele Workflow-Engine (Directed Acyclic Graph – DAG):**
   * Modelliere mehrstufige oder parallele Prozessschritte mit Fork-Join-Synchronisation:
     * `approval` (Genehmigung durch Vorgesetzten, spezifischen User, IRM-Stelle, Custom Group oder LDAP-Gruppe inkl. Stellvertreter-Regelung `F-039`),
     * `subtask` (Prüf-/Arbeitsaufgabe im Ticket),
     * `sub_request` (Automatisches Child-Ticket in einem anderen Service-Center),
     * `webhook` (Aufruf eines externen Systems).

### 2.2 Konfigurierbare Ticket-Statusübergänge (`/admin/settings?tab=transitions`, `F-036`)
* **ITIL-Standardmodus (`itil`):** Strikte Einhaltung der ITIL-Phasen (z. B. muss ein neues Ticket erst übernommen werden (`in_progress`), bevor eine Rückfrage (`pending_customer`) gestellt oder das Ticket gelöst werden kann).
* **Individueller Modus (`custom` / KMU-Praxis-Preset):** Erlaubt die freie Konfiguration der Übergangsmatrix per Checkbox-Raster (z. B. direkte Rückfrage oder Sofortlösung aus Status `new`) sowie die Steuerung der Pflichtfeld-Regeln (*Lösungstext bei Gelöst*, *Kommentar bei Rückfrage*, *Begründung bei Wiedereröffnung*).

### 2.3 SLA-Matrix (`/admin/sla`) & Routing-Regeln (`/admin/routing-rules`)
* **SLA-Profile:** Definiere Reaktions- und Lösungszeiten für `P1` bis `P4`, Geschäftszeiten pro Wochentag (z. B. Mo–Fr 08:00–17:00 Uhr) und regionale Feiertage.
* **Routing-Regeln:** Automatische Zuweisung eingehender Tickets anhand von Kategorie, Schlagworten, E-Mail-Absenderdomain oder Priorität an das richtige Service-Center bzw. Team.

### 2.4 E-Mail-Integration & Mail-Monitor (`/admin/mail*`, `F-005`, `F-006`)
* **Postfächer (`/admin/mail-accounts`):** Anbindung via **Microsoft Graph API** (Tenant-ID, Client-ID, Client-Secret) oder **IMAP/SMTP**.
* **Mail-Administration (`/admin/mail`):** Zuordnung von Absenderadressen, HTML-/Text-Signaturen und Auto-Reply-Vorlagen je Service-Center.
* **Mail-Monitor (`/admin/mail-monitor`):** Echtzeit-Überwachung von `mail_queue` (Ausgang) und `mail_ingest_logs` (Eingang inkl. Loop-Detection) mit 1-Klick-Aktionen für **Retry**, **Cancel** und **Reprocess**.

---

## 3. RBAC-Berechtigungsmatrix

| Permission-Slug | Beschreibung | Standard-Rollen |
| :--- | :--- | :--- |
| `tickets.create` | Eigene Incidents und Service Requests erstellen | Alle Rollen |
| `tickets.view_all` / `tickets.edit` | Tickets in zugewiesenen Service-Centern einsehen und bearbeiten | `agent`, `teamlead`, `admin` (`revisor` nur View) |
| `tickets.assign` / `tickets.transfer` | Tickets zuweisen und zwischen Service-Centern transferieren | `agent`, `teamlead`, `admin` |
| `tickets.approve` | Genehmigungsschritte in Service Requests entscheiden | `approver`, `teamlead`, `admin` |
| `templates.manage` | Vorlagen, Formular-Schemata und DAG-Workflows verwalten | `admin`, `teamlead` |
| `sla.manage` / `routing.manage` | SLA-Profile, Feiertage und Routing-Regeln konfigurieren | `admin` |
| `mail.manage` | E-Mail-Konten, Signaturen und Mail-Monitor verwalten | `admin` |

---

## 4. CLI-Worker, Cronjobs & Automatisierung

| CLI-Skript | Empfohlenes Intervall | Aufgabe & Funktionsweise |
| :--- | :--- | :--- |
| `cli/cron_mail_ingest.php` | Alle 1–2 Minuten | Ruft eingehende E-Mails via MS Graph / IMAP ab, prüft Thread-Header (`In-Reply-To`, Ticketnummer im Betreff) und legt neue Tickets oder Kommentare an. |
| `cli/cron_mail_queue.php` | Jede Minute | Verarbeitet ausgehende E-Mails aus `mail_queue` über das jeweils dem Service-Center zugeordnete Konto. |
| `cli/cron_sla_check.php` | Alle 5 Minuten | Berechnet Netto-SLA-Restzeiten unter Berücksichtigung von Geschäftszeiten/Pausen und versendet Vorwarnungen (80 %) sowie SLA-Breach-Eskalationen. |

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Eingehende E-Mail wurde als „Loop / Ignored“ markiert:**  
  Der `MailIngestService` schützt vor Endlosschleifen (Auto-Responder-Loops), indem er Header wie `Auto-Submitted`, `X-Loop` sowie hochfrequente Sendungen derselben Adresse prüft. Im **Mail-Monitor (`/admin/mail-monitor`)** kann eine fälschlich abgewiesene E-Mail per **Reprocess** manuell nachverarbeitet werden.
* **SLA-Fristen laufen nachts weiter:**  
  Prüfe unter `/admin/sla`, ob dem Service-Center ein SLA-Profil mit definierten Geschäftszeiten (statt 24/7) zugewiesen ist.
