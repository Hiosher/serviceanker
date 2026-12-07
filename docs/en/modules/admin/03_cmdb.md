# Module Manual (Administration): 03. CMDB, Asset Inventory & SACM

> **System Module:** `SystemModule::CMDB` (`cmdb`)  
> **Module Switch:** `module.cmdb.enabled` · `.env`: `MODULE_CMDB_ENABLED`  
> **Target Audience:** System Administrators (`admin`), Asset & Configuration Managers (`asset_manager`), Auditors (`revisor`)  
> **Corresponding User Manual:** [`docs/en/modules/user/03_cmdb.md`](../user/03_cmdb.md)  
> **Master References:** [`docs/en/ADMIN_MANUAL.md`](../../ADMIN_MANUAL.md) · [`docs/en/TECHNICAL_DOCUMENTATION.md`](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switches & Dependencies

The **CMDB, Asset Inventory & SACM (`cmdb`)** module forms the technical Configuration Management Database of ServiceAnker. Administratively, it covers managing **dynamic CI Type Templates**, the **Discovery Ingest API** (for scanners such as Lansweeper, Intune, and Ansible), **Service Asset and Configuration Management (SACM)** with baselines, drift detection, and compliance policies, as well as the **bidirectional external CMDB connector (i-doit JSON-RPC)**.

| Administration Area | URL Path | Responsible Admin / Domain Controller | Core Services & Tables |
| :--- | :--- | :--- | :--- |
| **CMDB Type Templates & Attribute Schemas** | `/admin/cmdb-templates` | `CmdbTemplateController` | `CmdbService` (`cmdb_type_templates`) |
| **Discovery API Keys (Scanner Ingest)** | `/admin/cmdb-api-keys` | `CmdbApiKeyController`, `CmdbDiscoveryApiController` | `CmdbDiscoveryService` (`cmdb_api_keys`) |
| **External CMDB Connectors (i-doit Sync)** | `/admin/external-cmdb` | `ExternalCmdbController`, `ExternalCmdbApiController` | `ExternalCmdbSyncService`, `IdoitConnectorService` (`external_cmdb_connectors`, `cmdb_sync_queue`) |
| **SACM: Baselines, Drifts & Health Policies** | `/cmdb/baselines`, `/cmdb/drifts`, `/cmdb/health` | `SacmController`, `CiTopologyApiController` | `SacmService` (`cmdb_baselines`, `cmdb_drifts`, `sacm_policies`) |

---

## 2. Admin GUI & Module Configuration

### 2.1 Configuring Dynamic CI Type Templates (`/admin/cmdb-templates`)
Under `/admin/cmdb-templates`, you define which specific technical attributes are captured for each Configuration Item (CI) type (e.g., *Server*, *Laptop*, *Business Application*, *Database*, *Firewall*):
1. Select an existing CI type or create a new type schema.
2. Define the JSON-backed attribute fields (e.g., `cpu_cores`, `ram_gb`, `os_version`, `ip_address`, `hosting_tier`, `rpo_hours`, `rto_hours`) including data type, required status, and selectable options.
3. These fields become immediately available in CMDB forms, SACM baseline snapshots, and CSV/JSON imports.

### 2.2 Connecting Automated Discovery Scanners (`/admin/cmdb-api-keys`)
1. Under `/admin/cmdb-api-keys`, create a dedicated API key for your network or endpoint scanner (e.g., *Microsoft Intune*, *Lansweeper*, *OCS Inventory*).
2. The plaintext token is displayed only once upon creation and stored in the database exclusively as a **SHA-256 hash**.
3. The scanner submits inventory payloads via `POST /api/cmdb/discovery` with `Authorization: Bearer <TOKEN>`.
4. **SACM Drift Detection on Ingest:** If an updated CI has an active SACM baseline and reported attributes deviate from the target state outside an approved Change maintenance window, `SacmService` automatically logs a Configuration Drift (`/cmdb/drifts`).

### 2.3 Bidirectional External CMDB Connector – i-doit (`/admin/external-cmdb`)
1. **Configure Connector:** Enter the JSON-RPC API URL of your i-doit instance, the API key (encrypted with AES-256-GCM), optional tenant credentials, and the object-type mapping.
2. **Inbound Delta Sync:** Synchronizes external objects into a local shadow cache (`external_id`, `external_source = 'idoit'`) so that tickets, Changes, and Application Procurement dossiers can link to them without latency.
3. **Outbound Write-Back:** When attributes or lifecycle statuses are updated in ServiceAnker via approved Changes or Go-Live transitions, ServiceAnker queues a write-back job in `cmdb_sync_queue` and transfers the update back to i-doit in an audit-compliant manner.

---

## 3. RBAC Permission Matrix

| Permission Slug | Description | Default Roles |
| :--- | :--- | :--- |
| `cmdb.view` | View CMDB inventory, SACM topology, baselines, and Health Dashboard | `agent`, `teamlead`, `approver`, `asset_manager`, `revisor`, `admin` |
| `cmdb.manage` | Create and edit CIs, maintain relationships, and confirm QR scans | `asset_manager`, `agent`, `teamlead`, `admin` |
| `sacm.manage` | Freeze SACM baselines, resolve drifts, and maintain compliance policies | `asset_manager`, `teamlead`, `admin` |
| `cmdb.templates.manage` | Manage dynamic CI type templates under `/admin/cmdb-templates` | `admin`, `asset_manager` |
| `cmdb.api.manage` | Configure Discovery API keys and external CMDB connectors (i-doit) | `admin` |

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
