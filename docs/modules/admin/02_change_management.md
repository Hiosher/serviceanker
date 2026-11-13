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
| **Ausbringungstypen (Deployment Types)** | `/admin/deployment-types` | `DeploymentTypeController` | `ChangeService` (`change_deployment_types`) |
| **Change-Vorlagen & Workflows** | `/admin/templates` | `TemplateController` | `TemplateManagementService` (`service_catalog_items`) |
| **Operatives Change-Management & Kalender** | `/changes`, `/changes/calendar` | `ChangeController`, `ChangeApiController` | `ChangeService` (`changes`, `change_approvals`, `change_cis`) |

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 Ausbringungstypen verwalten (`/admin/deployment-types`, `F-018`)
Nicht jede Änderung betrifft nur ein einzelnes physisches Server-CI; oft werden Änderungen über zentrale Verteilmechanismen ausgerollt. Unter `/admin/deployment-types` pflegst du diese standardisierten **Ausbringungstypen**:
1. Klicke auf **Neuer Ausbringungstyp**.
2. Vergib Name (z. B. *Microsoft Intune Client-Rollout*, *Active Directory Gruppenrichtlinie (GPO)*, *Kubernetes / Helm Pipeline*, *Firewall-Regelwerk*), ein passendes Icon sowie die Standard-Risikoklasse.
3. Lege fest, ob für diesen Ausbringungstyp ein Pflicht-Wartungsfenster oder eine Mindestvorlaufzeit (*Lead Time*) gilt.

### 2.2 Change-Vorlagen & Standard-Changes definieren (`/admin/templates`)
1. Erstelle unter `/admin/templates` eine Vorlage mit dem Typ **Change Request (`change`)**.
2. **Standard Changes (Vorab genehmigt):** Für risikoarme Routine-Änderungen (z. B. *Standard-Firewall-Freischaltung Testnetz* oder *Zertifikatsrotation*) kannst du die Vorlage als **Standard Change** markieren. Changes auf Basis dieser Vorlage überspringen die manuelle CAB-Phase (`cab_approval`) und wechseln nach der technischen Prüfung direkt auf `scheduled`.
3. **Normal Changes mit CAB-Workflow:** Hinterlege im Workflow-Designer die erforderlichen CAB-Prüfer (Einzelpersonen, organisatorische Stellen wie *Leitung IT-Betrieb*, *Informationssicherheitsbeauftragter* oder Custom Groups).

### 2.3 Automatische Kopplung an Status-Page & SACM
* **Status-Page-Wartungsfenster (`F-009`):** Ist das Modul `status_page` aktiv, können eingeplante Changes automatisch ein angekündigtes Wartungsfenster auf `/status` erzeugen, das für die Dauer des Changes auch die Ticket-SLAs der verknüpften Assets pausiert.
* **SACM Attribut-Write-Back (`F-043`, `F-045`):** Im Change hinterlegte Ziel-Attributänderungen werden bei Abschluss der Implementierung automatisch in das lokale CMDB-CI, eine neue SACM-Baseline und (falls konfiguriert) in die Outbound-Sync-Queue für externe CMDBs (i-doit) übernommen.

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
* **`cli/worker_cmdb_sync_queue.php`:** Überträgt durch Changes ausgelöste CI-Attribut- und Statusänderungen asynchron an angebundene externe CMDB-Systeme (`F-045`).
* **`cli/cron_mail_queue.php`:** Versendet CAB-Einladungen, Abstimmungsbenachrichtigungen (inkl. Stellvertreter-Auflösung) und Wartungsankündigungen.

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Revisionssicheres CAB-Protokoll:** Jede Stimmabgabe im CAB (`change.vote.cast`), jeder Phasenübergang (`change.phase.advanced`) und jedes abgeschlossene Post-Implementation Review (`change.pir.completed`) wird mit Akteur (inkl. `decided_by_user_id` bei Stellvertretern) im `audit_logs`-Stream protokolliert.
* **Troubleshooting – Kollisionsprüfung meldet Konflikte bei unabhängigen Servern:**  
  Prüfe im SACM-Topologie-Graphen (`/cmdb/{id}/topology`), ob beide Server über eine gemeinsame übergeordnete Applikation oder Datenbank (`depends_on` / `runs_on`) miteinander verknüpft sind – die Kollisionsprüfung berücksichtigt bewusst auch indirekte Downstream-Abhängigkeiten.
