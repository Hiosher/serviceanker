# User Module Manual: 12. IT Contract Management & License Compliance (SAM)

> **System Module:** `SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT` (`contract_and_license_management`)  
> **Target Audience:** Asset Manager, Teamlead, License Manager, Approver, Auditor  
> **Corresponding Admin Manual:** [`docs/en/modules/admin/12_contract_and_license_management.md`](../admin/12_contract_and_license_management.md)  
> **Complete Reference:** [`docs/en/USER_MANUAL.md`](../../USER_MANUAL.md)

---

## 1. Module Overview & Routes

The **IT Contract Management & Software License Compliance (`contract_and_license_management`)** module combines the commercial and technical management of maintenance, leasing, support, and SaaS contracts (including 90/60/30-day cancellation notice deadline monitoring) with full-featured **Software Asset Management (SAM)** for continuous target-vs.-actual tracking of license pools, as well as audit-proof documentation of **data carrier destruction in accordance with DIN 66399**.

| Feature Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **Contract Overview & Deadline Cockpit** | `/contracts` | `ContractController` | Asset Manager, Teamlead, Auditor |
| **Create New IT Contract** | `/contracts/create` | `ContractController` | Asset Manager, Teamlead |
| **Contract Details, CIs & Notice Alert** | `/contracts/{id}`, `/contracts/{id}/edit` | `ContractController` | Asset Manager, Teamlead, Auditor |
| **Software License Pools & SAM Compliance** | `/licenses` | `LicenseController` | Asset Manager, License Manager, Teamlead, Auditor |
| **Create New License Pool** | `/licenses/create` | `LicenseController` | Asset Manager, License Manager |
| **License Details & Assignments (User / CI)** | `/licenses/{id}`, `/licenses/{id}/assign` | `LicenseController` | Asset Manager, License Manager, Auditor |

---

## 2. Concepts, Data Model & Status Lifecycle

### 2.1 Contract Types & Three-Stage Deadline Monitor
* **Contract Types (`ContractType`):** *Hardware Maintenance*, *Software Maintenance / Subscription*, *SaaS Master Agreement*, *Leasing Agreement*, *Service / SLA Agreement*.
* **Cancellation & Renewal Logic:** Each contract stores the contract end date (`end_date`), notice period in days (`notice_period_days`), and the resulting **latest cancellation deadline (`notice_deadline`)**.
* **Automated Alert Stages:** The background monitor (`cron_contract_monitor.php`) checks all active contracts daily and triggers alerts to the contract owner at exactly **90 days**, **60 days**, and **30 days** before the cancellation notice deadline to prevent unintended automatic contract renewals.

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
   * Assign a contract number, title, vendor/supplier, contract type, annual/monthly costs, and cost center.
   * Enter the start date, term end date, and **cancellation notice period in days** (e.g., `90` days prior to term end), and assign the **Contract Owner**.
2. **Link CMDB assets & licenses to the contract (`/contracts/{id}`):**
   * Inside the contract record, link all covered hardware CIs (e.g., for warranty maintenance) or software license pools.
3. **Act on deadline alerts:**
   * On the *Upcoming Notice Deadlines* tab, view all contracts with approaching cutoff dates color-coded by stage (90/60/30 days). Document your decision (*Renew*, *Renegotiate*, or *Canceled on Time*).

### 3.2 For License Managers: Managing License Pools & Assignments (`/licenses`)
1. **Create a license pool (`/licenses/create`):**
   * Select the corresponding software product (CMDB Application CI), the license metric (`per_user`, `per_device`, `per_core`), the purchased quantity (`total_seats`), and the expiration date, and optionally link the purchase or maintenance contract.
2. **Assign & reclaim licenses (`/licenses/{id}/assign`):**
   * Assign available licenses either to specific **users** or to **CMDB devices**.
   * When an employee leaves the organization or a device is retired, click **Revoke Assignment** to immediately return the license to the available pool.

---

## 4. Module Integrations, SLAs & Notifications

* **CMDB (`03_cmdb`):** Every Configuration Item (CI) detail view directly displays linked maintenance contracts and assigned software licenses.
* **Application Procurement (`13_app_procurement`):** Upon completing the Go-Live Transition of a new application procurement request, ServiceAnker can optionally create the initial contract record and software license pool from the procurement data in a single click.
* **Notification Center (`00_base`):** Contract owners can configure their 90/60/30-day reminder emails in their profile under `/profile/notifications`.

---

## 5. Best Practices & Frequently Asked Questions (FAQ)

* **How do I prevent under-licensing (over-allocation) ahead of vendor audits?**  
  Regularly review the **"Under-Licensed / Warning"** filter in the SAM dashboard (`/licenses`) and reconcile automated CMDB discovery findings against your commercially recorded license pools.
* **What happens when a laptop with assigned device licenses is retired?**  
  When changing a CI's status to *Retired*, ServiceAnker prompts you for the DIN 66399 destruction record and lets you immediately release all bound software licenses back into the available pool.
