# Module Manual (User): 03. CMDB, Inventory Management & SACM

> **Version:** 1.5.0  
> **Target Audience:** Agent, Teamlead, Asset Manager, Approver, Auditor (Revisor)  
> **Scope:** Operational use of system module `SystemModule::CMDB` (`cmdb`)  
> **Related Documents:** [Admin Manual: CMDB & SACM](../admin/03_cmdb.md) · [User Manual](../../USER_MANUAL.md)

---

## 1. Module Overview & Routes

The **CMDB, Inventory Management & Service Configuration Management (`cmdb`)** module manages all Configuration Items (CIs) — such as servers, laptops, network components, databases, business applications, and IT services — across their entire lifecycle. Through integrated **Service Configuration Management (SACM)**, it also delivers frozen target baselines, automated drift detection for unauthorized configuration changes, and interactive topology and impact analysis (*Blast Radius*).

| Functional Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **CMDB Inventory & Asset Search** | `/cmdb` | `CmdbController` | Agent, Teamlead, Asset Manager, Auditor (Revisor) |
| **Create New Configuration Item (CI)** | `/cmdb/create` | `CmdbController` | Agent, Asset Manager |
| **CI Detail View, Attributes & History** | `/cmdb/{id}`, `/cmdb/{id}/edit` | `CmdbController` | Agent, Teamlead, Asset Manager, Auditor (Revisor) |
| **QR Code Label & Mobile Inventory Scan** | `/cmdb/{id}/qr`, `/cmdb/scan` | `CmdbController` | Agent, Asset Manager |
| **SACM: Interactive Topology & Blast Radius** | `/cmdb/{id}/topology` | `SacmController` | Agent, Teamlead, Approver, Asset Manager, Auditor (Revisor) |
| **SACM: Configuration Baselines (Snapshots)** | `/cmdb/baselines` | `SacmController` | Asset Manager, Teamlead, Auditor (Revisor) |
| **SACM: Review Configuration Drifts** | `/cmdb/drifts` | `SacmController` | Asset Manager, Teamlead, Auditor (Revisor) |
| **SACM: Configuration Health & Compliance** | `/cmdb/health` | `SacmController` | Agent, Teamlead, Asset Manager, Approver, Auditor (Revisor), Admin |
| **Topology Graph JSON Endpoint** | `/api/cmdb/{id}/topology` | `CiTopologyApiController` | Agent, Teamlead, Asset Manager |

---

## 2. Concepts, Data Model & Status Lifecycle

### 2.1 Configuration Items (CIs), Numbering Schemes & Type Templates
* **Classification & Automatic Numbering:** Every CI has a unique **CI Number** (e.g., `CI-SRV-260001`), an optional **Asset Tag** (`asset_tag`), an asset type (one of the 6 standard types *Server*, *Workstation*, *Network*, *Software*, *Cloud Service*, *Database* or a custom asset type defined by administrators such as *Printer*, *Smartphone*, or *Monitor*), and accountable roles (technical owner, business owner / organizational position from IRM). When a numbering scheme is configured on the CI type template, ServiceAnker automatically increments and assigns collision-free numbers on creation.
* **Dynamic Type Attributes:** Depending on the selected CI type, the form dynamically displays tailored technical fields (e.g., CPU/RAM/OS version for servers, license model/hosting type for applications).
* **CI Lifecycle Status (`CiStatus`):**
  * `planned` (Planned / Onboarding)
  * `in_stock` (In Stock / Reserve)
  * `active` (Active in Production)
  * `maintenance` (In Maintenance / Repair)
  * `retired` / `decommissioned` (Retired — with optional DIN 66399 data destruction certificate for storage media).

### 2.2 Relationship Model & Blast-Radius Analysis (SACM)
CIs are linked using directed dependency relationship types:
* `runs_on` / `hosted_on` (e.g., business application runs on database and application server)
* `depends_on` (e.g., web store depends on payment gateway)
* `connected_to` (e.g., server connected to core switch)
Using this graph, `SacmController` immediately calculates the **Upstream and Downstream Impact (Blast Radius)** during Incidents or planned Changes: if a core switch or database server fails, you can see at a glance which business processes and departments are indirectly affected.

### 2.3 Configuration Baselines & Drift Detection
* **Baseline:** A cryptographically protected snapshot of a CI's approved target state (attributes + relationships) captured after a successful Change or go-live.
* **Configuration Drift:** If an automated discovery scanner (or an external i-doit sync) reports altered actual values (e.g., changed OS version, open port, or reduced RAM) without an approved Change inside a maintenance window, ServiceAnker automatically creates a **Drift Entry** for review.

---

## 3. Step-by-Step Workflows by Role

### 3.1 For Asset Managers & Agents: Maintaining, Linking & QR-Scanning CIs
1. **Search CIs & Review Asset Dossier (`/cmdb`):**
   * Filter by CI type, status, hierarchical location (including all descendant nodes), assignment status, personally assigned user, or criticality, or press `Ctrl + K` to search directly by hostname, serial number, or IP address.
   * In the detail view (`/cmdb/{id}`), core master data (including the hierarchical location path and active personal assignment) and dynamic type attributes are displayed immediately at the top. All linked detail cards (**Personal Assignment & Handover History**, Relationships, Contracts & Licenses, Tickets, Changes, Security & SBOM, IRM Certification, Connectors) start collapsed with counter badges, can be toggled individually or via **"Expand all / Collapse all"**, and initially load growing tables with the **10 most recent entries** (plus total count and a **"Show all"** link).
   * Use the **Personal Assignment & Handover History** card to assign endpoint devices to a user, reassign them, or record returns with optional notes and return reasons. Decommissioning (including DIN 66399) automatically closes any active personal assignment.
2. **Create a New CI with Live Number Preview & Define Relationships (`/cmdb`):**
   * Click **New CI** and select the **CI Type** first — the live preview immediately displays the next automatic CI number (and optional asset tag). Leave the field empty for automatic assignment on save, or enter a manual value if allowed by the template.
   * Existing CIs keep their numbers when edited (`/cmdb/{id}/edit`); if an asset tag is still empty and the type template defines a scheme, enable *"Assign asset tag automatically on save"* to generate one cleanly on save.
   * Under the **Relationships** tab, connect parent or dependent CIs (`depends_on`, `runs_on`).
3. **Print QR Code Labels & Perform Mobile Inventory Scans (`/cmdb/{id}/qr`, `/cmdb/scan`):**
   * Click **Print QR Label** in the CI detail view to generate a print-ready label for the physical hardware chassis.
   * During on-site inspections, open `/cmdb/scan` on your smartphone or tablet. Scanning the sticker immediately opens the asset dossier so you can confirm an inventory check with one click (`last_verified_at`) or open an Incident ticket directly for that device.

### 3.2 For Specialists, Change Reviewers & Auditors: Using SACM Topology, Baselines & Drifts
1. **Analyze the Interactive Topology Graph (`/cmdb/{id}/topology`):**
   * Click **Topology & Blast Radius** on any CI.
   * The native SVG graph visualizes all multi-tier dependent systems. Active Incidents or scheduled maintenance windows on nodes are highlighted by color.
2. **Freeze a Baseline (`/cmdb/baselines`):**
   * Click **Create New Baseline** inside a CI dossier or under `/cmdb/baselines`, enter a version label (e.g., *"Post-Patchday Q4/2026"*), and freeze the current target state in an audit-proof snapshot.
3. **Resolve Configuration Drifts (`/cmdb/drifts`):**
   * Open the Drift Overview to inspect deviations between the active baseline and the reported actual state (target-vs-actual diff).
   * Decide per drift: **Accept as New Baseline** (retroactive authorization) or **Create Incident / Remediation Ticket** to roll back the unauthorized change.
4. **Check Configuration Health & Manage Policies (`/cmdb/health`):**
   * Monitor the Health Cockpit to identify active CIs violating CMDB quality rules (e.g., missing or inactive owners / vacant positions, missing core or custom fields, orphaned CIs without relationships, missing maintenance contracts, stale records, missing baselines, open drifts, unclassified access control status, or exposed/high-criticality systems lacking safeguards) and filter violations by severity, rule, or device type. Decommissioned CIs are automatically excluded.
   * With policy management permissions (Admin, Teamlead, and Asset Manager by default), you can edit or disable standard rules, create custom rules via **New Policy Rule** (including multi-device-type selection, status filter, and custom attributes), delete custom rules, and trigger full audits on demand.

---

## 4. Module Integrations, SLAs & Notifications

* **Ticketing (`01_ticketing`):** Ticket templates can embed CMDB picker fields (`cmdb_ci`). When an asset is selected in a ticket, ServiceAnker automatically pulls associated metadata (such as routing approval to the application owner).
* **Change Management (`02_change_management`):** Linked Changes (`CHG#`) are listed directly on the CI detail page (`/cmdb/{id}`), honoring permissions and confidential Service Center boundaries. In addition, Changes check scheduling conflicts across CI dependencies and automatically update CI attributes and baselines after a successful rollout.
* **Vulnerability Management (`16_vulnerability_management`):** Creating, editing, or changing the status of a CI (such as decommissioning) immediately re-evaluates the asset against known security advisories and cleans up stale pending matches. Updating security criticality or network exposure immediately recalculates risk scores and remediation SLAs for all active findings on that CI. Directly on `/cmdb/{id}`, you can also open **Generate Linux SBOM** to download the zero-dependency script `serviceanker-linux-sbom.sh`, configure local or API push commands (including optional app lockfiles and container images), optionally sync detected OS/kernel metadata onto the CI, manage imported SBOM documents individually, and search/filter paginated package inventories.
* **Contract & License Management (`12_contract_and_license_management`):** CIs link directly to maintenance/leasing contracts and software license installations. When a storage device is retired (`retired`), the DIN 66399 destruction certificate is attached directly to the CI.
* **Application Procurement (`13_app_procurement`):** As early as the procurement request stage, the system checks for similar CIs in the CMDB (duplicate prevention) and automatically creates the production application CI at go-live via a 1-click transition.

---

## 5. Best Practices & Frequently Asked Questions (FAQ)

* **Why are some CI fields labeled "Externally Managed (i-doit)"?**  
  When the bidirectional external CMDB connector is enabled in your environment, core master data is authoritatively sourced from the external system (e.g., i-doit) and synchronized regularly. Use the deep-link button to jump directly to the record in the source system.
* **When should I create a new SACM baseline?**  
  Creating a new baseline is recommended after every initial go-live and after every completed Normal or Emergency Change on business-critical servers and applications.
* **How do I retroactively link a ticket to an affected device?**  
  Open the ticket (`/tickets/{id}`), click **Add Asset** under **Linked CMDB Assets** in the right-hand sidebar, and select the device by name or asset tag.
