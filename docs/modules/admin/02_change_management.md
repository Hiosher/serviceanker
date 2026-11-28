# Modul-Handbuch (Administration): 02. Enterprise Change Management (ECM)

> **Systemmodul:** `SystemModule::CHANGE_MANAGEMENT` (`change_management`)  
> **Modul-Schalter:** `module.change_management.enabled` · `.env`: `MODULE_CHANGE_MANAGEMENT_ENABLED`  
> **Zielgruppe:** Systemadministratoren (`admin`), Change Manager (`teamlead`), Revisoren (`revisor`)  
> **Korrespondierendes Benutzer-Handbuch:** [`docs/modules/user/02_change_management.md`](../user/02_change_management.md)  
> **Master-Referenzen:** [`docs/ADMIN_MANUAL.md`](../../ADMIN_MANUAL.md) · [`docs/TECHNICAL_DOCUMENTATION.md`](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **Enterprise Change Management (`change_management`)** stellt die Infrastruktur für den 7-stufigen Change-Lebenszyklus (`CHG#`), CAB-Quorumsentscheidungen, Ausbringungstypen (*Deployment Types*), Change-spezifische Vorlagen und die automatische Wartungsfenster-Synchronisation mit der Status-Page bereit.

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-/Fach-Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **Ausbringungstypen (Deployment Types)** | `/admin/change-deployment-types` | `DeploymentTypeController` | `ChangeManagementService` (`change_deployment_types`) |
| **Eigenständige Change-Vorlagen & Workflows** | `/admin/change-templates` | `ChangeTemplateController` | `ChangeTemplateService` (`change_templates`) |
| **Operatives Change-Management & Kalender** | `/changes`, `/changes/calendar`, `/changes/{id}` | `ChangeController`, `ChangeApiController` | `ChangeManagementService`, `ChangeWorkflowService`, `ChangeEmailService` (`changes`, `change_approvals`, `change_workflow_steps`, `change_asset_links`, `change_comments`, `change_attachments`, `change_subtasks`, `change_emails`, `change_ticket_links`) |

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 Gemeinsame Change-Konfiguration (`/admin/change-templates`)
Change-Vorlagen und Ausbringungstypen werden zentral unter **Service-Konfiguration → Change-Konfiguration** (`/admin/change-templates`) über zwei Reiter gepflegt:
1. **Reiter „Change-Vorlagen“ (`?tab=templates`, `ChangeTemplateController`):** Hier definierst du wiederverwendbare Change-Vorlagen mit Standard-Änderungsart, Risikostufe, optionalem Ausbringungstyp, vorbefüllten Rückfall-/Testplänen, Zusatzfeldern (JSON-Schema), mehrstufigen DAG-Workflows sowie der Option **„Für Endanwender (Requester) freigegeben“**.
2. **Reiter „Ausbringungstypen“ (`?tab=deployment-types`, `DeploymentTypeController`, automatische Weiterleitung von `/admin/change-deployment-types`):** Hier pflegst du technische Verteilkanäle (z. B. *Microsoft Intune*, *Active Directory GPO*, *Cloud / M365*, *CI/CD Pipeline*) als Ziel- und Konflikt-Ressource für den Change-Kalender.
3. **Vorrangregel bei Risiko & CAB-Pflicht:** Wird ein Change über eine Vorlage angelegt, gelten ausschließlich Risiko, Genehmigungspflicht und Workflow der Vorlage (vorautorisierte Standard-Changes bleiben genehmigungsfrei). Die Fallback-Werte des Ausbringungstyps greifen gezielt bei freien Changes ohne Vorlage.

### 2.3 Automatische Kopplung an Status-Page & SACM
* **Status-Page-Wartungsfenster:** Ist das Modul `status_page` aktiv, können eingeplante Changes automatisch ein angekündigtes Wartungsfenster auf `/status` erzeugen, das für die Dauer des Changes auch die Ticket-SLAs der verknüpften Assets pausiert.
* **SACM Attribut-Write-Back:** Im Change hinterlegte Ziel-Attributänderungen werden bei Abschluss der Implementierung automatisch in das lokale CMDB-CI, eine neue SACM-Baseline und (falls konfiguriert) in die Outbound-Sync-Queue für externe CMDBs (i-doit) übernommen.

---

## 3. RBAC-Berechtigungsmatrix

| Permission-Slug | Beschreibung | Standard-Rollen |
| :--- | :--- | :--- |
| `changes.view` | Change-Liste, Details und Change-Kalender einsehen | `agent`, `teamlead`, `approver`, `asset_manager`, `revisor`, `admin` |
| `changes.create` / `changes.manage` | RFCs anlegen, Phasen steuern, Implementierung & PIR dokumentieren | `agent`, `teamlead`, `admin` |
| `changes.approve` | Als CAB-Mitglied über Normal- und Emergency-Changes abstimmen | `approver`, `teamlead`, `admin` |
| `deployment_types.manage` | Ausbringungstypen unter `/admin/deployment-types` konfigurieren | `admin` |

---

## 4. CLI-Worker, Cronjobs & Automatisierung

* **`cli/cron_sla_check.php`:** Prüft aktive Wartungsfenster aus eingeplanten Changes (`scheduled` / `implementation`) und pausiert währenddessen die SLA-Zeitmessung betroffener Incidents.
* **`cli/worker_cmdb_sync_queue.php`:** Überträgt durch Changes ausgelöste CI-Attribut- und Statusänderungen asynchron an angebundene externe CMDB-Systeme.
* **`cli/cron_mail_queue.php`:** Versendet CAB-Einladungen, Abstimmungsbenachrichtigungen (inkl. Stellvertreter-Auflösung) und Wartungsankündigungen.

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Revisionssicheres CAB-Protokoll:** Jede Stimmabgabe im CAB (`change.vote.cast`), jeder Phasenübergang (`change.phase.advanced`) und jedes abgeschlossene Post-Implementation Review (`change.pir.completed`) wird mit Akteur (inkl. `decided_by_user_id` bei Stellvertretern) im `audit_logs`-Stream protokolliert.
* **Troubleshooting – Kollisionsprüfung meldet Konflikte bei unabhängigen Servern:**  
  Prüfe im SACM-Topologie-Graphen (`/cmdb/{id}/topology`), ob beide Server über eine gemeinsame übergeordnete Applikation oder Datenbank (`depends_on` / `runs_on`) miteinander verknüpft sind – die Kollisionsprüfung berücksichtigt bewusst auch indirekte Downstream-Abhängigkeiten.
