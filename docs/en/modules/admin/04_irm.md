# Module Manual (Administration): 04. Identity & Rights Management (IRM / IGA)

> **Version:** 1.8.1  
> **Target Audience:** System Administrators (`admin`), Access Rights Managers, Security Officers, Auditors (`revisor`)  
> **Scope:** Administration of system module `SystemModule::IRM` (`irm`) – Switch: `module.irm.enabled` · `.env`: `MODULE_IRM_ENABLED`  
> **Related Documents:** [User Manual: IRM](../user/04_irm.md) · [Administrator Manual](../../ADMIN_MANUAL.md) · [Complete Technical Documentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switches & Dependencies

The **Identity & Rights Management (`irm`)** module provides the central Identity Governance & Administration (IGA) framework in ServiceAnker. It manages the organizational structure (**Organizational Positions & Manager Hierarchy**), the **Entitlement Catalog**, **position-based Target Blueprints**, the two-stage approval engine (`AccessRequestService`), the **Provisioning Queue** (including automated LDAP group provisioning), **target-system actual-vs.-target reconciliation**, and **Recertification Campaigns (Access Reviews)**.

| Administration Area | URL Path | Responsible Controller | Core Services & Tables |
| :--- | :--- | :--- | :--- |
| **Organizational Positions & Target Blueprints** | `/irm/positions` (Fallback: `/admin/settings/positions`) | `PositionController` | `PositionService` (`org_positions`, `position_entitlements`, `user_positions`) |
| **Entitlement Catalog & Criticality** | `/irm/entitlements` | `EntitlementController` | `IrmService` (`irm_entitlements`, `irm_user_entitlements`) |
| **Provisioning Connectors (Webhooks & ServiceAnker)** | `/irm/entitlements/connectors` | `ProvisioningConnectorController` | `IrmProvisioningConnectorService`, `IrmServiceAnkerConnectorService` (`irm_provisioning_connectors`) |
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
   * Use the built-in **application filter** to focus on individual systems in large catalogs (selections in hidden applications remain preserved when saving).
   * Every change to the Target Blueprint requires a **mandatory comment** (at least 5 characters) and is recorded directly in the inline **change history**. Dual-control ServiceAnker roles in a position's Target Blueprint may only be added or removed by system administrators.
3. **Record Workforce Changes (Joiner / Mover / Position End / Leaver):**
   * **Onboarding (Joiner):** Assign employees to their position inside the detail view (`/irm/positions/{id}`). Missing target entitlements are automatically queued for provisioning (`Grant`).
   * **Position Change (Mover):** Launch a position change directly from the `/irm/positions` toolbar (*Position Change (Mover)*) or inline on any active holder under `/irm/positions/{id}` (*Move*) with an effective date and optional note. The previous position ends on the prior day, the new position takes effect on the chosen date, and the target delta is queued immediately (new baseline rights `Grant`, obsolete position-based rights `Revoke`; direct exceptions remain intact).
   * **End Single Position:** Clicking *End* on an active holder under `/irm/positions/{id}` terminates only that single assignment (e.g., secondary role or temporary deputy) and revokes only position-based entitlements no longer covered by remaining active positions, without affecting direct exceptions or the user account.
   * **Departure (Leaver):** Via *Departure (Leaver)* in the `/irm/positions` toolbar or *Offboard* on a holder under `/irm/positions/{id}`, all active positions are terminated, all active and pending entitlements (including direct exceptions) are queued for revocation (`Revoke`), and — if you hold `user.manage` (exclusively System Administrators for privileged Admin/Auditor/dual-control accounts, while protecting the minimum of 2 active admins) — the user account can be deactivated in the same step.

### 2.2 Configuring the Entitlement Catalog, Provisioning Connectors & Auto-Provisioning (`/irm/entitlements`, `/irm/entitlements/connectors`)
1. **Create & Edit an Entitlement:**
   * Link the entitlement to a **CMDB Application Configuration Item (CI)** (whose business owner / Data Owner acts as the **Second Approver in Stage 2**).
   * Choose the criticality level (*Low*, *Medium*, *High*, *Critical*) and provisioning mode:
     * **Automatic via LDAP/AD (`ldap_group`):** Specify the Distinguished Name (`DN`) of the target Active Directory group. After approval, `cron_irm_provision.php` adds the user to the group without manual intervention.
     * **REST Webhook / External Interface (`webhook`):** Points to an SSRF-/TLS-hardened application connector maintained under `/irm/entitlements/connectors` (bound to a specific CI or global middleware gateway, with optional *Bearer*, *API Key Header*, or *HMAC-SHA256* secret and live connection tests). Bound connectors are shown read-only with a direct link on the CMDB CI detail page (`/cmdb/{id}`).
     * **ServiceAnker (Built-in) (`internal_serviceanker`):** Uses the pre-configured, non-deletable in-process system connector under `/irm/entitlements/connectors` (configuration, structured target selection, 1-click catalog sync for missing ServiceAnker entitlements, and live snapshot capture exclusively for system administrators). It starts inactive, requires a concrete CMDB CI binding before activation, and covers all RBAC roles (`role:<slug>`, including dual-control roles routed automatically to `/admin/roles` in *Awaiting 4-Eyes Approval* status with idempotency for existing holders, immediate `REVOKE` enforcing the minimum of two active administrators and auto-cancelling open approval requests, 1:1 conflict protection & `'requester'` fallback), Service Center memberships (`service_center:<slug>:agent|lead` with dedicated `source = 'irm'` provenance), and custom groups (`group:<slug>`). Note: When LDAP/SCIM role mapping is active, directory sync may overwrite roles on its next run.
     * **Manual / Ticket Queue (`manual_ticket`):** Creates a structured service request ticket for the access manager and links it directly on the job entry under `/irm/queue`.
2. **Dual-Control Approvals, Manual Fallback & Recovery of Stuck Jobs in `/irm/queue`:**
   * When a ServiceAnker role job awaits second-eye approval (*Awaiting 4-Eyes Approval*), the row links directly to `/admin/roles`; approving or rejecting there atomically completes or revokes both the queue job and the user entitlement.
   * If a regular automatic LDAP, webhook, or non-dual-control ServiceAnker job permanently fails (`FAILED`), staff can click **"Convert to Manual"** in `/irm/queue` to create a linked manual service request ticket containing the failure context for the access manager (blocked for dual-control role jobs).
   * If a job remains stuck in *Processing* (`processing`) for more than 15 minutes after an unclean worker termination, the provisioning worker recovers it automatically; when the worker is idle (e.g. during maintenance mode), staff can also release the job safely via **"Reset"** in `/irm/queue`.

### 2.3 Target System Reconciliation (`/irm/actual-entitlements`) & Recertification (`/irm/certification`)
* **Actual-vs.-Target Reconciliation, Editable Import Templates & ServiceAnker Live Snapshot:** Regularly import CSV permission exports from target systems; under `/irm/actual-entitlements/templates`, existing column mapping templates can be created, edited, and deleted at any time. For ServiceAnker itself, system administrators can capture a **Live Actual Snapshot** directly at `/irm/actual-entitlements` without CSV export/import (configurable scope for RBAC roles including dual-control roles, Service Centers including confidential centers, custom groups, and optionally inactive users). The system flags unauthorized **shadow permissions** and orphaned accounts for immediate cleanup.
* **Recertification Campaigns, Combined Phases, CI Classification & Schedule Planning:** Under `/irm/certification`, create manual campaigns (*Target-Target*, *Target-Actual*, or two-phase *Combined: Target-Target + Target-Actual*) or configure the CI classification *Has Access Control System* (*Unchecked*, *Yes*, *No* — blocking *Yes → No* while active IRM records exist and enforcing a justification) as well as fixed review intervals (*Quarterly*, *Semi-Annual*, *Annual*), campaign type, anchor due date, default reviewer, and review deadline in the **Recertification Schedules** tab (`/irm/certification?tab=schedules`, default filter *Relevant: Yes & Unchecked*) or directly on each CI detail page (`/cmdb/{id}`). During Phase 1 (*Target-Target*), reviewers can capture missing target entitlements (position/individual, document-only or queued `GRANT`) and new CI catalog entitlements directly (document-only target captures are also permitted for themselves or their own active positions to maintain a complete target concept; queued provisioning self-captures require the central self-grant toggle and a distinct access manager) or confirm *Zero-Target* with justification; advancing Combined campaigns to Phase 2 (*Target-Actual*) automatically adopts confirmed compliant rights and evaluates Phase-1 revocations by snapshot timestamp. IRM administrators maintain global defaults (default review deadline, Target-Actual / Combined advance reminder, snapshot freshness window, deadline warning, and the central governance toggle *Allow business owner self-grant* enforcing a manual ticket to the distinct access manager) via **IRM Defaults** in the `/irm/certification` toolbar; disabling an active schedule or postponing a due date requires an audited justification. Reviewers can confirm or revoke pending items individually or in bulk via the bulk selection toolbar.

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
| `cli/cron_irm_lifecycle.php` | Daily (nightly) | Checks expired time-bound entitlements (`valid_until`), launches due scheduled recertification campaigns (Target-Target automatically, Target-Actual via snapshot reminder or auto-start on fresh snapshot), and queues deduplicated launch, deadline, escalation, and blocker alerts via `mail_queue`. |
| `cli/seed_irm.php` | On demand (demo/testing) | Seeds a complete sample org chart with positions, Target Blueprints, and entitlements. |

---

## 5. Operations, Audit Logging & Troubleshooting

* **Complete IGA Audit Trail:** Every change to a position Target Blueprint, every request approval, every automated or manual provisioning step, and every recertification decision is immutably logged in `audit_logs`.
* **Troubleshooting – Automatic LDAP provisioning stays stuck in “Error” in `/irm/queue`:**  
  Check under `/admin/ldap` whether the configured Bind User has write permissions (`write member`) on the Organizational Unit (OU) of the target group in Active Directory.
