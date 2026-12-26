# User Module Manual: 12. IT Contract Management & License Compliance (SAM)

> **Version:** 1.4.0  
> **Target Audience:** Asset Manager, Teamlead, License Manager, Approver, Auditor  
> **Scope:** Operational use of system module `SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT` (`contract_and_license_management`)  
> **Related Documents:** [Admin Manual: Contracts & Licenses (SAM)](../admin/12_contract_and_license_management.md) · [User Manual](../../USER_MANUAL.md)

---

## 1. Module Overview & Routes

The **IT Contract Management & Software License Compliance (`contract_and_license_management`)** module combines the commercial and technical management of maintenance, leasing, support, and SaaS contracts (including 90/60/30-day cancellation notice deadline monitoring) with full-featured **Software Asset Management (SAM)** for continuous target-vs.-actual tracking of license pools, as well as audit-proof documentation of **data carrier destruction in accordance with DIN 66399**.

| Feature Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **Contract Overview & Deadline Cockpit** | `/contracts` | `ContractController` | Asset Manager, Teamlead, Auditor |
| **Create New IT Contract** | `/contracts/create` | `ContractController` | Asset Manager, Teamlead |
| **Contract Details, Documents, CIs & Findings** | `/contracts/{id}`, `/contracts/{id}/edit` | `ContractController` | Asset Manager, Teamlead, Auditor |
| **Contract Health & Policies** | `/contracts/health` | `ContractController` | Asset Manager, Teamlead, Auditor |
| **Software License Pools & SAM Compliance** | `/licenses` | `LicenseController` | Asset Manager, License Manager, Teamlead, Auditor |
| **Create New License Pool** | `/licenses/create` | `LicenseController` | Asset Manager, License Manager |
| **License Details & Assignments (User / CI)** | `/licenses/{id}`, `/licenses/{id}/assign` | `LicenseController` | Asset Manager, License Manager, Auditor |

---

## 2. Concepts, Data Model & Status Lifecycle

### 2.1 Contract Types & Three-Stage Deadline Monitor
* **Contract Types (`ContractType`):** *Hardware Maintenance*, *Software Maintenance / Subscription*, *SaaS Master Agreement*, *Leasing Agreement*, *Service / SLA Agreement*.
* **Cancellation & Renewal Logic:** Each contract stores the contract end date (`end_date`), notice period in days (`notice_period_days`), and the resulting **latest cancellation deadline (`notice_deadline`)**.
* **Automated Alert Stages:** The background monitor (`cron_contract_monitor.php`) checks all active contracts daily and triggers alerts to the contract owner at exactly **90 days**, **60 days**, and **30 days** before the cancellation notice deadline to prevent unintended automatic contract renewals. At the same time, it runs the daily Contract Health policy audit.
* **Optional Costs per Contract:** Use the *"This contract includes costs"* toggle on each contract to control whether amount and billing interval are recorded. For framework or cost-free agreements these fields remain hidden (while the cost center stays independently optional); `/contracts` also provides a dedicated *Costs* filter (*With Costs* / *Cost-Free*).
* **Categorized Contract Documents:** Attach files up to 20 MB directly to any contract across 8 categories (*Main Contract*, *Addendum*, *SLA*, *DPA / Data Privacy*, *TOMs / Security*, *Termination Confirmation*, *Offer / Price List*, *Other*) with SHA-256 integrity hashes and secure downloads.
* **Contract Health & Policies (`/contracts/health`):** Continuously evaluates active contracts (both immediately upon contract/document/asset changes and daily via cron) against 9 built-in default rules (expired end date while active, critical/missed cancellation deadline, inactive owner, missing main contract, missing SaaS DPA, linked decommissioned CI, missing cost amount on cost-bearing contracts, stale review, non-compliant license pool) plus customizable user-defined rules.

### 2.2 Software Asset Management (SAM) & License Metrics
* **License Metrics (`LicenseMetric`):**
  * `per_user` (Named User – assigned to active user accounts)
  * `per_device` (Device-based – assigned to CMDB assets such as PCs/laptops)
  * `per_core` / `concurrent` (Server cores or concurrent sessions).
* **Compliance Status (Target-vs.-Actual Reconciliation):**
  * **Compliant (Green):** Consumed licenses are within purchased entitlements (< 90% utilization).
  * **Warning / Approaching Exhaustion (Yellow):** License pool is >= 90% to 100% utilized.
  * **Over-Allocated / Under-Licensed (Red):** More installations or users are assigned than licenses have been purchased — acute vendor audit risk!

### 2.3 DIN 66399 Decommissioning Certificate
When a storage-bearing hardware asset (server, laptop, SAN storage) in the CMDB is set to *Retired / Decommissioned (`retired` / `decommissioned`)*, the module enforces recording the **DIN 66399** security level (e.g., `H-4`, `E-4`), the serial number of the destroyed data carrier, and the certificate number issued by the certified disposal vendor.

---

## 3. Step-by-Step Workflows by Role

### 3.1 For Asset & Contract Managers: Recording Contracts & Managing Deadlines (`/contracts`)
1. **Create a contract (`/contracts/create`):**
   * Assign a contract number, title, vendor/supplier, contract type, and optional cost center.
   * Enable or disable *"This contract includes costs"* so cost amount and billing interval are only shown for cost-bearing contracts.
   * Enter the start date, term end date, and **cancellation notice period in days** (e.g., `90` days prior to term end), and assign the **Contract Owner**.
2. **Attach documents and link CMDB assets & licenses (`/contracts/{id}`):**
   * Click *"Upload Document"* to store signed main agreements, DPAs, SLAs, or addenda in the appropriate category.
   * Inside the contract record, link all covered hardware CIs (e.g., for warranty maintenance) or software license pools.
3. **Act on deadline alerts & policy findings (`/contracts/health`):**
   * Review open policy findings directly on the contract detail view or centrally under `/contracts/health`, customize default rules or add custom policy rules (e.g., mandatory SLA for maintenance contracts), and document your renewal/cancellation decisions.

### 3.2 For License Managers: Managing License Pools & Assignments (`/licenses`)
1. **Create a license pool (`/licenses/create`):**
   * Select the corresponding software product (CMDB Application CI), the license metric (`per_user`, `per_device`, `per_core`), the purchased quantity (`total_seats`), and the expiration date, and optionally link the purchase or maintenance contract.
2. **Assign & reclaim licenses (`/licenses/{id}/assign`):**
   * Assign available licenses either to specific **users** or to **CMDB devices**.
   * When an employee leaves the organization or a device is retired, click **Revoke Assignment** to immediately return the license to the available pool.

---

## 4. Module Integrations, SLAs & Notifications

* **CMDB (`03_cmdb`):** Every Configuration Item (CI) detail view directly displays linked maintenance contracts and assigned software licenses.
* **Application Procurement (`13_app_procurement`):** Upon completing the Go-Live Transition of a new application procurement request, ServiceAnker can optionally create the initial contract record (including accurate cost flag and automatic carry-over of DPA, Offer, and TOMs attachments) and software license pool from the procurement data in a single click.
* **Notification Center (`00_base`):** Contract owners can configure their 90/60/30-day reminder emails in their profile under `/profile/notifications`.

---

## 5. Best Practices & Frequently Asked Questions (FAQ)

* **How do I prevent under-licensing (over-allocation) ahead of vendor audits?**  
  Regularly review the **"Under-Licensed / Warning"** filter in the SAM dashboard (`/licenses`) and reconcile automated CMDB discovery findings against your commercially recorded license pools.
* **What happens when a laptop with assigned device licenses is retired?**  
  When changing a CI's status to *Retired*, ServiceAnker prompts you for the DIN 66399 destruction record and lets you immediately release all bound software licenses back into the available pool.
