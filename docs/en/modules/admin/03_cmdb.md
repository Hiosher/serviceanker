# Module Manual (Administration): 03. CMDB, Asset Inventory & SACM

> **Version:** 1.7.0  
> **Target Audience:** System Administrators (`admin`), Asset & Configuration Managers (`asset_manager`), Auditors (`revisor`)  
> **Scope:** Administration of system module `SystemModule::CMDB` (`cmdb`) – Switch: `module.cmdb.enabled` · `.env`: `MODULE_CMDB_ENABLED`  
> **Related Documents:** [User Manual: CMDB & SACM](../user/03_cmdb.md) · [Administrator Manual](../../ADMIN_MANUAL.md) · [Complete Technical Documentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switches & Dependencies

The **CMDB, Asset Inventory & SACM (`cmdb`)** module forms the technical Configuration Management Database of ServiceAnker. Administratively, it covers managing **dynamic CI Type Templates**, the **Discovery Ingest API** (for scanners such as Lansweeper, Intune, and Ansible), **Service Asset and Configuration Management (SACM)** with baselines, drift detection, and compliance policies, as well as the **bidirectional external CMDB connector (i-doit JSON-RPC)**.

| Administration Area | URL Path | Responsible Admin / Domain Controller | Core Services & Tables |
| :--- | :--- | :--- | :--- |
| **CMDB Type Templates, Numbering Schemes & Attribute Schemas** | `/admin/cmdb/templates` | `CmdbTemplateController` | `CmdbService`, `CmdbNumberingService` (`cmdb_type_templates`, `cmdb_number_sequences`) |
| **Discovery API Keys (Scanner Ingest)** | `/admin/cmdb-api-keys` | `CmdbApiKeyController`, `CmdbDiscoveryApiController` | `CmdbDiscoveryService` (`cmdb_api_keys`) |
| **External CMDB Connectors (i-doit Sync)** | `/admin/external-cmdb` | `ExternalCmdbController`, `ExternalCmdbApiController` | `ExternalCmdbSyncService`, `IdoitConnectorService` (`external_cmdb_connectors`, `cmdb_sync_queue`) |
| **SACM: Baselines, Drifts & Health Policies** | `/cmdb/baselines`, `/cmdb/drifts`, `/cmdb/health` | `SacmController`, `CiTopologyApiController` | `SacmService` (`cmdb_baselines`, `cmdb_drifts`, `sacm_policies`) |

---

## 2. Admin GUI & Module Configuration

### 2.1 Configuring Dynamic CI Type Templates, Custom Asset Types & Numbering Schemes (`/admin/cmdb/templates`)
Under `/admin/cmdb/templates`, you manage the 6 standard CI types (*Server*, *Workstation*, *Network*, *Software*, *Cloud Service*, *Database*) and create any number of **custom asset types** (e.g., *Printer*, *Smartphone*, *Monitor*, *UPS*) via *"+ New Asset Type"* (`/admin/cmdb/templates/create`) with their own display name, technical key, icon, **automatic numbering schemes**, and custom attributes:
1. **Custom Asset Types & Delete Protection:** Each new custom asset type receives a unique technical key (immutable after creation) and a selectable SVG icon, and immediately becomes available across the CMDB inventory, QR labels, discovery API keys, CSV/JSON imports, application procurement, and topology views. Unused custom types can be deleted with full audit logging; standard types and types still referenced by CIs are protected.
2. **CI Number & Asset Tag Schemes:** Configure patterns using date placeholders (`{JJ}`/`{YY}`, `{JJJJ}`/`{YYYY}`, `{MM}`, `{TT}`/`{DD}`) and a single contiguous `#` sequence (e.g., `CI-SRV-{JJ}####`, max. 32 chars for CI number, 60 chars for asset tag). Live preview validates syntax, length, and reset compatibility (*Never*, *Yearly*, *Monthly*).
3. **Persistent Counters, Start Value & Shared Inventory Circle:** Counters are maintained atomically in `cmdb_number_sequences` (automatic collision skipping for manually assigned numbers, audited start-value adjustments). For asset tags, choose between a *Per-Type Counter* and a *Shared Inventory Counter Circle* sharing reset mode and sequence across participating CI types.
4. **Override Lock & Automated Channels:** Control per field whether manual overrides are allowed on creation, and optionally enable automatic asset tag assignment for non-UI channels (Discovery API, CSV Import, Application Procurement, Vulnerability Scanner).
5. **Custom Attributes:** Define JSON-backed attribute fields (e.g., `cpu_cores`, `ram_gb`, `os`, `firmware_version`, `toner_model`) including data type, required status, and selectable options. These fields are immediately available in CMDB forms, SACM baseline snapshots, and CSV/JSON imports.

### 2.2 Connecting Automated Discovery Scanners (`/admin/cmdb-api-keys`)
1. Under `/admin/cmdb-api-keys`, create a dedicated API key for your network or endpoint scanner (e.g., *Microsoft Intune*, *Lansweeper*, *OCS Inventory*).
2. The plaintext token is displayed only once upon creation and stored in the database exclusively as a **SHA-256 hash**.
3. The scanner submits inventory payloads via `POST /api/v1/cmdb/ingest` using `Authorization: Bearer <TOKEN>` or `X-API-Key: <TOKEN>`. The same API keys (enforcing `allowed_ci_types`) also power automated Linux SBOM ingestion (`POST /api/v1/cmdb/cis/{id}/sbom` for fixed CI IDs and `POST /api/v1/cmdb/sbom/ingest` as a fleet-ready endpoint for Cron/Ansible with deterministic host resolution and optional `gzip` compression).
4. **SACM Drift Detection on Ingest:** If an updated CI has an active SACM baseline and reported attributes (including OS/kernel metadata optionally synced from a Linux SBOM) deviate from the target state outside an approved Change maintenance window, `SacmService` automatically logs a Configuration Drift (`/cmdb/drifts`).

### 2.3 Bidirectional External CMDB Connector – i-doit (`/admin/external-cmdb`)
1. **Configure Connector:** Enter the JSON-RPC API URL of your i-doit instance, the API key (encrypted with AES-256-GCM), optional tenant credentials, and the object-type mapping.
2. **Inbound Delta Sync:** Synchronizes external objects into a local shadow cache (`external_id`, `external_source = 'idoit'`) so that tickets, Changes, and Application Procurement dossiers can link to them without latency.
3. **Outbound Write-Back:** When attributes or lifecycle statuses are updated in ServiceAnker via approved Changes or Go-Live transitions, ServiceAnker queues a write-back job in `cmdb_sync_queue` and transfers the update back to i-doit in an audit-compliant manner.

### 2.4 Configurable Configuration Health & Policies (`/cmdb/health`)
1. **Rule Builder & Default Rules:** The Health Cockpit provides 10 rule types (*Missing Owner*, *Inactive Owner / Vacant Position*, *No CI Relationships*, *Missing Maintenance Contract*, *Stale Lifecycle*, *Missing Required Field / Custom Attribute*, *Missing Approved Baseline*, *Open Configuration Drift*, *Unclassified Access Control Status*, and *Exposed / High-Criticality CI Missing Safeguards*). Pre-installed default rules are protected from deletion but can be edited and enabled/disabled at any time (6 extended default rules start disabled by default).
2. **Multi-Device-Type & Status Filters:** Each rule supports selecting multiple standard or custom device types plus an optional active CI status (*Operational*, *Degraded*, *Maintenance*); decommissioned CIs are always excluded. Deleting a custom device type automatically cleans up referencing rules (and disables any rule whose sole type filter was removed).
3. **Immediate Evaluation:** Creating, editing, or toggling rules as well as individual updates to CIs, relationships, contracts, baselines, and drifts trigger immediate re-evaluation; disabling a rule resolves its open violations right away.

---

## 3. RBAC Permission Matrix

| Permission Slug | Description | Default Roles |
| :--- | :--- | :--- |
| `cmdb.view` | View CMDB inventory, SACM topology, baselines, and Health Dashboard (read-only) | `agent`, `teamlead`, `approver`, `asset_manager`, `revisor`, `admin` |
| `cmdb.manage` | Create and edit CIs, maintain relationships, type templates, and discovery API keys | `asset_manager`, `agent`, `teamlead`, `admin` |
| `cmdb.policy_manage` | Create, edit, enable/disable, and delete custom CMDB policy rules at `/cmdb/health` and run audits | `teamlead`, `asset_manager`, `admin` |
| `cmdb.baseline_manage` | Freeze, approve, and compare SACM baselines | `teamlead`, `approver`, `asset_manager`, `admin` |
| `cmdb.drift_manage` | Resolve, accept, or revert detected Configuration Drifts | `asset_manager`, `admin` |
| `cmdb.external.manage` | Configure external CMDB connectors (i-doit) | `admin` |

---

## 4. CLI Workers, Cron Jobs & Automation

| CLI Script | Recommended Interval | Task & Functionality |
| :--- | :--- | :--- |
| `cli/cron_sacm_policy_audit.php` | Daily | Audits the entire CMDB inventory against active SACM compliance policies (e.g., missing owners, outdated OS versions) and updates the Health Score (`/cmdb/health`). |
| `cli/cron_external_cmdb_sync.php` | Every 15–60 minutes | Runs incremental inbound delta syncs from external CMDB systems (i-doit). |
| `cli/worker_cmdb_sync_queue.php` | Every 2 minutes | Processes pending outbound write-back jobs from `cmdb_sync_queue` with retry logic and conflict detection. |

---

## 5. Operations, Audit Logging & Troubleshooting

* **Troubleshooting – Conflict during outbound write-back to i-doit (`conflict`):**  
  If an attribute was manually modified in the external system while a write-back from ServiceAnker was pending, `ExternalCmdbSyncService` flags the queue item as a conflict. Under `/admin/external-cmdb`, you can review the diff and decide whether to force-apply or discard the ServiceAnker value.
* **Troubleshooting – Discovery API returns `HTTP 401 Unauthorized`:**  
  Check under `/admin/cmdb-api-keys` whether the API key in use is active (`is_active = 1`) and has not expired (`expires_at`).
