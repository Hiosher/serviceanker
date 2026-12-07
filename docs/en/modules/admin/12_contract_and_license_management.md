# Module Manual (Administration): 12. IT Contract Management & License Compliance (SAM)

> **System Module:** `SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT` (`contract_and_license_management`)  
> **Module Switch:** `module.contract_and_license_management.enabled` · `.env`: `MODULE_CONTRACT_AND_LICENSE_MANAGEMENT_ENABLED`  
> **Target Audience:** System Administrators (`admin`), Asset & License Managers (`asset_manager`), Auditors (`revisor`)  
> **Corresponding User Manual:** [`docs/en/modules/user/12_contract_and_license_management.md`](../user/12_contract_and_license_management.md)  
> **Master References:** [`docs/en/ADMIN_MANUAL.md`](../../ADMIN_MANUAL.md) · [`docs/en/TECHNICAL_DOCUMENTATION.md`](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switch & Dependencies

The **IT Contract Management & License Compliance (`contract_and_license_management`)** module manages IT contracts (`it_contracts`), linked CMDB Configuration Items (`contract_cis`), software license pools (`software_licenses`), license assignments (`license_assignments`), and DIN 66399 asset disposal certificates. Through the automated deadline monitor (`cron_contract_monitor.php`), it tracks upcoming cancellation and renewal cut-off dates.

| Administration Area | URL Path | Responsible Admin / Domain Controller | Core Services & Tables |
| :--- | :--- | :--- | :--- |
| **Module Activation** | `/admin/settings?tab=modules` | `SystemSettingsController` | `ModuleManagementService` |
| **IT Contract Management & Deadlines** | `/contracts`, `/contracts/create`, `/contracts/{id}/edit` | `ContractController` | `ContractManagementService` (`it_contracts`, `contract_cis`) |
| **Software License Management (SAM)** | `/licenses`, `/licenses/create`, `/licenses/{id}/assign` | `LicenseController` | `LicenseComplianceService` (`software_licenses`, `license_assignments`) |

---

## 2. Admin GUI & Module Configuration

### 2.1 Contract Governance & Cancellation Deadline Monitoring (`/contracts`)
* **Cancellation Cut-Off Date Calculation:** From `end_date` and `notice_period_days`, `ContractManagementService` automatically computes the latest permissible cancellation date.
* **Three-Stage Escalation Thresholds (90 / 60 / 30 Days):** To prevent annual or multi-year contracts from inadvertently entering auto-renewal (`auto_renew = 1`), the system persists already triggered alert stages (`last_reminder_stage`) and notifies the designated contract owner (`owner_user_id`).

### 2.2 License Compliance Thresholds & DIN 66399 Obligations (`/licenses`, `/cmdb`)
* **SAM Utilization Thresholds:** `LicenseComplianceService` automatically classifies license pools at **90% utilization** or higher as *Warning (Approaching Exhaustion)* and at **> 100%** as *Non-Compliant / Over-Allocated*.
* **DIN 66399 Disposal Proof upon Asset Retirement:** When a storage-bearing Configuration Item (CI) is retired in the CMDB, the system enforces or documents the security level (e.g., `H-3` to `H-5` for hard drives, `E-3` to `E-5` for electronic storage media / SSDs) along with a certificate reference for ISO 27001 audits.

---

## 3. RBAC Permission Matrix

| Permission Slug | Description | Default Roles |
| :--- | :--- | :--- |
| `contracts.view` | View IT contracts, terms, costs, and linked assets | `asset_manager`, `teamlead`, `revisor`, `admin` |
| `contracts.manage` | Create, edit, and terminate IT contracts and link CIs | `asset_manager`, `teamlead`, `admin` |
| `licenses.view` | View software license pools, compliance status, and assignments | `asset_manager`, `teamlead`, `revisor`, `admin` |
| `licenses.manage` | Create license pools and assign/revoke user and device licenses | `asset_manager`, `teamlead`, `admin` |

---

## 4. CLI Workers, Cron Jobs & Automation

| CLI Script | Recommended Interval | Purpose & Behavior |
| :--- | :--- | :--- |
| `cli/cron_contract_monitor.php` | Daily (morning) | Evaluates all active contracts against the 90-, 60-, and 30-day thresholds prior to the cancellation cut-off date, updates deadline status, and queues reminder emails in `mail_queue`. |
| `cli/cron_mail_queue.php` | Every minute | Delivers contract and license warning emails while respecting user notification preferences (`/profile/notifications`). |

---

## 5. Operations, Audit Logging & Troubleshooting

* **Audit Trail:** Every contract creation or update (`contract.created`, `contract.updated`), every license pool creation (`license.created`), every license assignment or revocation (`license.assigned`, `license.revoked`), and every DIN 66399 disposal record is logged in the `audit_logs` stream.
* **Troubleshooting – Contract owner does not receive 90/60/30-day reminder emails:**  
  Verify that a valid `owner_user_id` is assigned to the contract, that the contract status is `active`, and that `cli/cron_contract_monitor.php` is executed daily via the central worker (`bin/worker.php`).
