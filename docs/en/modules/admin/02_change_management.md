# Module Manual (Administration): 02. Enterprise Change Management (ECM)

> **System Module:** `SystemModule::CHANGE_MANAGEMENT` (`change_management`)  
> **Module Switch:** `module.change_management.enabled` · `.env`: `MODULE_CHANGE_MANAGEMENT_ENABLED`  
> **Target Audience:** System Administrators (`admin`), Change Managers (`teamlead`), Auditors (`revisor`)  
> **Corresponding User Manual:** [`docs/en/modules/user/02_change_management.md`](../user/02_change_management.md)  
> **Master References:** [`docs/en/ADMIN_MANUAL.md`](../../ADMIN_MANUAL.md) · [`docs/en/TECHNICAL_DOCUMENTATION.md`](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switches & Dependencies

The **Enterprise Change Management (`change_management`)** module provides the infrastructure for the 7-stage Change lifecycle (`CHG#`), CAB quorum decisions, Deployment Types, Change-specific templates, and automatic maintenance window synchronization with the Status Page.

| Administration Area | URL Path | Responsible Admin / Domain Controller | Core Services & Tables |
| :--- | :--- | :--- | :--- |
| **Deployment Types** | `/admin/change-deployment-types` | `DeploymentTypeController` | `ChangeManagementService` (`change_deployment_types`) |
| **Standalone Change Templates & Workflows** | `/admin/change-templates` | `ChangeTemplateController` | `ChangeTemplateService` (`change_templates`) |
| **Operational Change Management & Calendar** | `/changes`, `/changes/calendar`, `/changes/{id}` | `ChangeController`, `ChangeApiController` | `ChangeManagementService`, `ChangeWorkflowService`, `ChangeEmailService` (`changes`, `change_approvals`, `change_workflow_steps`, `change_asset_links`, `change_comments`, `change_attachments`, `change_subtasks`, `change_emails`, `change_ticket_links`) |

---

## 2. Admin GUI & Module Configuration

### 2.1 Unified Change Configuration (`/admin/change-templates`)
Change templates and Deployment Types are maintained centrally under **Service Configuration → Change Configuration** (`/admin/change-templates`) across two tabs:
1. **“Change Templates” Tab (`?tab=templates`, `ChangeTemplateController`):** Define reusable Change templates with default change category, risk level, optional Deployment Type, pre-filled rollback/test plans, custom fields (JSON schema), multi-stage DAG workflows, and the **“Enabled for End Users (Requesters)”** option.
2. **“Deployment Types” Tab (`?tab=deployment-types`, `DeploymentTypeController`, automatic redirect from `/admin/change-deployment-types`):** Maintain technical distribution channels (e.g., *Microsoft Intune*, *Active Directory GPO*, *Cloud / M365*, *CI/CD Pipeline*) as target and collision resources for the Change Calendar.
3. **Precedence Rule for Risk & CAB Requirement:** When a Change is created from a template, only the template's risk level, approval requirement, and workflow apply (pre-authorized Standard Changes remain approval-free). The Deployment Type's fallback values apply specifically to ad-hoc Changes created without a template.

### 2.2 Automatic Integration with Status Page & SACM
* **Status Page Maintenance Windows:** When the `status_page` module is enabled, scheduled Changes can automatically generate an announced maintenance window on `/status`, which also pauses ticket SLAs on linked assets for the duration of the Change.
* **SACM Attribute Write-Back:** Target attribute changes specified in the Change are automatically written back upon completion of implementation to the local CMDB Configuration Item (CI), a new SACM baseline, and—if configured—the outbound sync queue for external CMDBs (i-doit).

---

## 3. RBAC Permission Matrix

| Permission Slug | Description | Default Roles |
| :--- | :--- | :--- |
| `changes.view` | View Change list, details, and Change Calendar | `agent`, `teamlead`, `approver`, `asset_manager`, `revisor`, `admin` |
| `changes.create` / `changes.manage` | Create RFCs, advance phases, and document implementation & PIR | `agent`, `teamlead`, `admin` |
| `changes.approve` | Vote as a CAB member on Normal and Emergency Changes | `approver`, `teamlead`, `admin` |
| `deployment_types.manage` | Configure Deployment Types under `/admin/deployment-types` | `admin` |

---

## 4. CLI Workers, Cron Jobs & Automation

* **`cli/cron_sla_check.php`:** Evaluates active maintenance windows generated from scheduled Changes (`scheduled` / `implementation`) and pauses SLA clocks for affected Incidents during those windows.
* **`cli/worker_cmdb_sync_queue.php`:** Asynchronously transfers CI attribute and status changes triggered by Changes to connected external CMDB systems.
* **`cli/cron_mail_queue.php`:** Sends CAB invitations, voting notifications (including deputy resolution), and maintenance announcements.

---

## 5. Operations, Audit Logging & Troubleshooting

* **Tamper-Evident CAB Log:** Every CAB vote (`change.vote.cast`), every phase transition (`change.phase.advanced`), and every completed Post-Implementation Review (`change.pir.completed`) is recorded with the acting user (including `decided_by_user_id` for deputies) in the `audit_logs` stream.
* **Troubleshooting – Collision check reports conflicts for seemingly independent servers:**  
  Inspect the SACM topology graph (`/cmdb/{id}/topology`) to verify whether both servers are linked via a shared parent application or database (`depends_on` / `runs_on`)—the collision check intentionally evaluates indirect downstream dependencies as well.
