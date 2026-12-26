# Module Manual (Administration): 12. IT Contract Management & License Compliance (SAM)

> **Version:** 1.4.0  
> **Target Audience:** System Administrators (`admin`), Asset & License Managers (`asset_manager`), Auditors (`revisor`)  
> **Scope:** Administration of system module `SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT` (`contract_and_license_management`) – Switch: `module.contract_and_license_management.enabled` · `.env`: `MODULE_CONTRACT_AND_LICENSE_MANAGEMENT_ENABLED`  
> **Related Documents:** [User Manual: Contracts & Licenses (SAM)](../user/12_contract_and_license_management.md) · [Administrator Manual](../../ADMIN_MANUAL.md) · [Complete Technical Documentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switch & Dependencies

The **IT Contract Management & License Compliance (`contract_and_license_management`)** module manages IT contracts (`contracts`), categorized contract documents (`contract_attachments` under `storage/contract_attachments/`), linked CMDB Configuration Items (`contract_asset_links`), configurable Contract Health policy rules (`contract_policy_rules`, `contract_policy_violations`), software license pools (`software_licenses`), license assignments (`license_assignments`), and DIN 66399 asset disposal certificates. Through the automated monitor (`cron_contract_monitor.php`), it checks both upcoming cancellation cut-off dates and all active contract policies daily.

| Administration Area | URL Path | Responsible Admin / Domain Controller | Core Services & Tables |
| :--- | :--- | :--- | :--- |
| **Module Activation** | `/admin/settings?tab=modules` | `SystemSettingsController` | `ModuleManagementService` |
| **IT Contract Management, Documents & Deadlines** | `/contracts`, `/contracts/create`, `/contracts/{id}`, `/contracts/{id}/attachments` | `ContractController` | `ContractService`, `ContractAttachmentService` (`contracts`, `contract_asset_links`, `contract_attachments`) |
| **Contract Health & Policies** | `/contracts/health`, `/contracts/health/run`, `/contracts/health/rules` | `ContractController` | `ContractPolicyEvaluationService` (`contract_policy_rules`, `contract_policy_violations`) |
| **Software License Management (SAM)** | `/licenses`, `/licenses/create`, `/licenses/{id}/assign` | `LicenseController` | `LicenseComplianceService` (`software_licenses`, `license_assignments`) |

---

## 2. Admin GUI & Module Configuration

### 2.1 Contract Governance, Documents & Health Policies (`/contracts`, `/contracts/health`)
* **Optional Costs (`has_costs`):** Configurable per contract; cost-free contracts automatically store `cost_amount = NULL` and suppress missing-cost policy findings.
* **Contract Documents (`storage/contract_attachments/`):** Stored outside `public/` (`0750`/`0640`) with `finfo` magic-byte validation, 20 MB size limit, SHA-256 hash, and `Content-Security-Policy: sandbox` downloads. The directory is integrated into System Diagnostics (`/admin/settings/system`) and demo resets.
* **Configurable Policy Engine (`/contracts/health`):** Includes 9 protected default rules (`is_system = 1`, editable and toggleable, protected against deletion) plus custom rule instances (severity, contract-type filter, day threshold or required document category, including an optional orphan-contract rule type).
* **Cancellation Cut-Off & Three-Stage Warning (90 / 60 / 30 Days):** `ContractService` computes the cancellation deadline from `end_date` and `cancellation_period_days` and notifies the assigned contract owner (`responsible_user_id`).

### 2.2 License Compliance Thresholds & DIN 66399 Obligations (`/licenses`, `/cmdb`)
* **SAM Utilization Thresholds:** `LicenseComplianceService` automatically classifies license pools at **90% utilization** or higher as *Warning (Approaching Exhaustion)* and at **> 100%** as *Non-Compliant / Over-Allocated*.
* **DIN 66399 Disposal Proof upon Asset Retirement:** When a storage-bearing Configuration Item (CI) is retired in the CMDB, the system enforces or documents the security level (e.g., `H-3` to `H-5` for hard drives, `E-3` to `E-5` for electronic storage media / SSDs) along with a certificate reference for ISO 27001 audits.

---

## 3. RBAC Permission Matrix

| Permission Slug | Description | Default Roles |
| :--- | :--- | :--- |
| `contract.view` | Read-only access to contracts, document downloads, linked assets/licenses, and `/contracts/health` | `agent`, `asset_manager`, `teamlead`, `revisor`, `admin` |
| `contract.create` / `contract.edit` | Create/edit contracts, link CIs, and upload contract documents | `agent`, `asset_manager`, `teamlead`, `admin` |
| `contract.manage` / `contract.delete` | Full contract administration, delete contract documents (`manage`/`delete`), or delete contracts (`delete`) | `asset_manager`, `teamlead`, `admin` (`delete`: `admin`) |
| `contract.policy_manage` | Manually run Contract Health audits and configure policy rules under `/contracts/health` | `asset_manager`, `teamlead`, `admin` |
| `license.view` | View software license pools, compliance status, and assignments | `agent`, `asset_manager`, `teamlead`, `revisor`, `admin` |
| `license.assign` / `license.manage` | Manage license pools and assign/revoke user and device licenses | `asset_manager`, `teamlead`, `admin` |

---

## 4. CLI Workers, Cron Jobs & Automation

| CLI Script | Recommended Interval | Purpose & Behavior |
| :--- | :--- | :--- |
| `cli/cron_contract_monitor.php` | Daily (morning) | Evaluates all active contracts against the 90-, 60-, and 30-day thresholds prior to the cancellation cut-off date, queues reminder emails in `mail_queue`, and executes the full Contract Health policy audit (`ContractPolicyEvaluationService`). |
| `cli/cron_mail_queue.php` | Every minute | Delivers contract and license warning emails while respecting user notification preferences (`/profile/notifications`). |

---

## 5. Operations, Audit Logging & Troubleshooting

* **Audit Trail:** Every contract creation or update (`contract.created`, `contract.updated`), every license pool creation (`license.created`), every license assignment or revocation (`license.assigned`, `license.revoked`), and every DIN 66399 disposal record is logged in the `audit_logs` stream.
* **Troubleshooting – Contract owner does not receive 90/60/30-day reminder emails:**  
  Verify that a valid `owner_user_id` is assigned to the contract, that the contract status is `active`, and that `cli/cron_contract_monitor.php` is executed daily via the central worker (`bin/worker.php`).
