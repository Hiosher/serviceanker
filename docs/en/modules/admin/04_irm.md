# Module Manual (Administration): 04. Identity & Rights Management (IRM / IGA)

> **Version:** 1.3.0  
> **Target Audience:** System Administrators (`admin`), Access Rights Managers, Security Officers, Auditors (`revisor`)  
> **Scope:** Administration of system module `SystemModule::IRM` (`irm`) – Switch: `module.irm.enabled` · `.env`: `MODULE_IRM_ENABLED`  
> **Related Documents:** [User Manual: IRM](../user/04_irm.md) · [Administrator Manual](../../ADMIN_MANUAL.md) · [Complete Technical Documentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switches & Dependencies

The **Identity & Rights Management (`irm`)** module provides the central Identity Governance & Administration (IGA) framework in ServiceAnker. It manages the organizational structure (**Organizational Positions & Manager Hierarchy**), the **Entitlement Catalog**, **position-based Target Blueprints**, the two-stage approval engine (`AccessRequestService`), the **Provisioning Queue** (including automated LDAP group provisioning), **target-system actual-vs.-target reconciliation**, and **Recertification Campaigns (Access Reviews)**.

| Administration Area | URL Path | Responsible Controller | Core Services & Tables |
| :--- | :--- | :--- | :--- |
| **Organizational Positions & Target Blueprints** | `/irm/positions` (Fallback: `/admin/settings/positions`) | `PositionController` | `PositionService` (`org_positions`, `position_entitlements`, `user_positions`) |
| **Entitlement Catalog & Criticality** | `/irm/entitlements` | `EntitlementController` | `EntitlementService` (`entitlements`, `user_entitlements`) |
| **Request & Approval Control (`IRM#`)** | `/irm/request`, `/irm/team-access`, `/irm/my-access` | `AccessRequestController` | `AccessRequestService` (`access_requests`) |
| **Provisioning Queue & Auto-Provisioning** | `/irm/queue` | `ProvisioningQueueController` | `IrmProvisioningService`, `LdapService` (`irm_provisioning_queue`) |
| **Target System Import & Reconciliation** | `/irm/actual-entitlements` | `TargetSystemImportController` | `TargetSystemReconciliationService` (`irm_target_imports`, `irm_reconciliation_findings`) |
| **Recertification Campaigns (Access Reviews)** | `/irm/certification` | `CertificationController` | `CertificationService` (`irm_certification_campaigns`, `irm_certification_items`) |

### Behavior When Disabled (`MODULE_IRM_ENABLED=false`)
When the IRM module is disabled, ServiceAnker hides all IGA-specific navigation items (catalog, Target Blueprints, recertification). However, because **organizational positions** are also required for approval workflows and Application Procurement, `/admin/settings/positions` under **Users & Access → Organizational Positions** automatically provides a streamlined fallback interface for maintaining positions and their assignments.

---

## 2. Admin GUI & Module Configuration

### 2.1 Maintaining Organizational Positions & Target Blueprints (`/irm/positions`)
1. **Build the Position Hierarchy:**
   * Create a position for each function in the org chart with a unique code (e.g., `FIN-AP-01`), title, department, and **parent supervisor position**.
   * The supervisor position automatically determines the **First Approver (Stage 1)** for access and service requests.
2. **Define Target Blueprints:**
   * Assign each position the standard entitlements that every holder of that role strictly requires.
3. **Assign Users (Joiner / Mover):**
   * Assign employees to their position. `PositionService` immediately computes the delta: missing target entitlements are automatically queued for provisioning, while obsolete entitlements from a previous position are automatically flagged for revocation (`Revoke`).

### 2.2 Configuring the Entitlement Catalog & Auto-Provisioning (`/irm/entitlements`)
1. **Create an Entitlement:**
   * Link the entitlement to a **CMDB Application Configuration Item (CI)** (whose business owner / Data Owner acts as the **Second Approver in Stage 2**).
   * Choose the criticality level (*Low*, *Medium*, *High*, *Critical*) and provisioning mode:
     * **Automatic via LDAP/AD (`ldap_group`):** Specify the Distinguished Name (`DN`) of the target Active Directory group. After approval, `cron_irm_provision.php` adds the user to the group without manual intervention.
     * **Manual / Ticket Queue (`manual`):** Creates a structured provisioning job in `/irm/queue`.

### 2.3 Target System Reconciliation (`/irm/actual-entitlements`) & Recertification (`/irm/certification`)
* **Actual-vs.-Target Reconciliation:** Regularly import CSV permission exports from target systems (or use templates from `/data`). The system flags unauthorized **shadow permissions (Orphaned)** and enables immediate 1-click revocation.
* **Launch Recertification Campaigns:** Under `/irm/certification`, create access review campaigns scoped to specific applications, criticality levels, or departments with a firm deadline. Entitlements that are rejected or not confirmed before the deadline automatically enter the revocation workflow.

---

## 3. RBAC Permission Matrix

| Permission Slug | Description | Default Roles | Dual Control Recommendation |
| :--- | :--- | :--- | :--- |
| `irm.request` | Request and view own entitlements in self-service | All roles | No |
| `irm.approve` | Decide on access requests (supervisor / Data Owner) & recertifications | `approver`, `teamlead`, `admin` | Optional |
| `irm.entitlements.manage` | Maintain entitlement catalog and target-system mappings | `admin`, `teamlead` | **Yes** |
| `irm.positions.manage` | Manage organizational positions, hierarchy, and Target Blueprints | `admin`, `teamlead` | **Yes** |
| `irm.provision` | Process the manual Provisioning Queue (`/irm/queue`) | `agent`, `teamlead`, `admin` | No |
| `irm.reconcile` | Import actual target-system permissions and resolve reconciliation findings | `admin`, `teamlead` | Optional |
| `irm.certification.manage` | Create, monitor, and finalize recertification campaigns | `admin`, `teamlead`, `revisor` (View) | **Yes** |

---

## 4. CLI Workers, Cron Jobs & Automation

| CLI Script | Recommended Interval | Task & Functionality |
| :--- | :--- | :--- |
| `cli/cron_irm_provision.php` | Every 2–5 minutes | Processes automated provisioning and revocation jobs (e.g., LDAP/AD group memberships) from `irm_provisioning_queue`. |
| `cli/cron_irm_lifecycle.php` | Daily (nightly) | Checks expired time-bound entitlements (`valid_until < NOW()`), overdue recertification campaigns, and scheduled position transfers, automatically generating revocation jobs (`Revoke`). |
| `cli/seed_irm.php` | On demand (demo/testing) | Seeds a complete sample org chart with positions, Target Blueprints, and entitlements. |

---

## 5. Operations, Audit Logging & Troubleshooting

* **Complete IGA Audit Trail:** Every change to a position Target Blueprint, every request approval, every automated or manual provisioning step, and every recertification decision is immutably logged in `audit_logs`.
* **Troubleshooting – Automatic LDAP provisioning stays stuck in “Error” in `/irm/queue`:**  
  Check under `/admin/ldap` whether the configured Bind User has write permissions (`write member`) on the Organizational Unit (OU) of the target group in Active Directory.
