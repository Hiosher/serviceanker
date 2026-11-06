# [F-045] Bidirektionaler externer CMDB-Connector & i-doit-Integration (Federated ITAM/SACM)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Configuration Management (SACM / CMDB), Change Enablement, IT Asset Management (ITAM), Service Desk
* **Verwandte Features:** [`F-010 (Asset-Tracking & Discovery-API)`](010-asset-tracking-and-cmdb-discovery.md), [`F-015 (Dynamische Vorlagen & CMDB-Workflows)`](015-dynamic-templates-cmdb-workflows.md), [`F-018 (Change Management)`](018-enterprise-change-management.md), [`F-019 (Modulare Architektur & Modulverwaltung)`](019-modular-architecture-and-module-management.md), [`F-043 (Service Configuration Management SACM)`](043-service-configuration-management-sacm.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
In vielen Unternehmen und Behörden ist bereits ein dediziertes System für IT-Dokumentation, Configuration Management und IT Asset Management (ITAM) etabliert – wie beispielsweise **i-doit**, **Snipe-IT**, **Matrix42** oder **Lansweeper**. Dieses System fungiert im Rechenzentrums- und IT-Betrieb als anerkannter **Single Source of Truth (SSOT)**.

Wird ServiceAnker eingeführt, führt dies zu einem typischen Zielkonflikt:
1. **Gefahr der Doppelpflege („Dual-Maintenance-Falle“):** Müssen Konfigurationselemente (CIs) in ServiceAnker und im externen ITAM-System separat gepflegt werden, entstehen Dateninkonsistenzen, Frustration und veraltete Datenbestände.
2. **Funktionsverlust bei vollständiger CMDB-Deaktivierung:** Schaltet ein Unternehmen das CMDB-Modul über `MODULE_CMDB_ENABLED=false` ab, können wichtige Service-Desk-Kernfunktionen (wie CI-Auswahlfelder in Ticket-Vorlagen, automatisierte Asset-Verknüpfung bei Störungen, Incident-Kollisionsprüfungen und die Betroffenheitsanalyse im Change Management) nicht mehr sinnvoll genutzt werden.
3. **Unzureichende Einweg-Synchronisation (Read-Only):** Bei reinen Import-Schnittstellen können operative Änderungen, die im Service Desk stattfinden – z. B. die Umstellung eines CI-Status auf *„in_maintenance“* oder *„decommissioned“* durch einen freigegebenen Change (`F-018` / `F-043`), oder die Neuzuweisung von Endgeräten im Rahmen von Onboarding-/Offboarding-Workflows (`F-014`) –, nicht automatisiert an das Quellsystem zurückgemeldet werden.

Feature **F-045** realisiert eine **föderierte, bidirektionale CMDB-Architektur (Federated SACM)** mit Schwerpunkt auf der Anbindung von **i-doit** via JSON-RPC 2.0 API:

* **Inbound-Synchronisation (Shadow-Cache):** Stammdaten, Spezifikationen und Beziehungen werden periodisch oder ereignisgesteuert aus dem Quellsystem in ServiceAnker repliziert. Dies gewährleistet native Abfragegeschwindigkeiten, vollständige Offline-Resilienz und nahtlose Verknüpfung in allen Ticket- und Change-Masken.
* **Outbound-Write-Back (Rückschreibung):** Autorisierte Zustands- und Attributänderungen (z. B. Change-Abschluss, Statuswechsel, Raum-/Standortänderungen, Eigentümerwechsel) werden transaktionssicher in einer asynchronen Queue gepuffert und an das externe System zurückgemeldet.
* **Zwei-Wege-Konflikterkennung & Deep-Links:** Gleichzeitige Änderungen werden über Zeitstempel und Hash-Vergleiche erkannt und in einer Konflikt-Warteschlange zur Entscheidung vorgelegt. Jeder Datensatz bietet einen direkten Absprung ins Quellsystem (z. B. Direktlink in die i-doit-Objektansicht).

```mermaid
flowchart TD
    subgraph External["Externes Quellsystem (SSOT, z. B. i-doit)"]
        IdoitAPI["i-doit JSON-RPC 2.0 API<br/>(cmdb.objects.read / cmdb.category.save)"]
        IdoitDB[(i-doit CMDB)]
        IdoitAPI <--> IdoitDB
    end

    subgraph ServiceAnker["ServiceAnker Core (Federated CMDB)"]
        subgraph InboundFlow["Inbound-Synchronisation (Quellsystem -> ServiceAnker)"]
            InboundWorker["CLI Cron Sync / Webhook"] -->|"Fetch Deltas"| IdoitAPI
            InboundWorker -->|"Upsert & Map"| CmdbLocal[(cmdb_cis Shadow-Cache)]
        end

        subgraph OutboundFlow["Outbound Write-Back (ServiceAnker -> Quellsystem)"]
            ChangeExec["Change Management (F-018/F-043)<br/>& Asset Reallocation (F-014)"] -->|"Event: CI Changed"| SyncQueue[(cmdb_sync_queue)]
            QueueWorker["Async Queue Worker<br/>(Exponential Backoff)"] -->|"Read Queue"| SyncQueue
            QueueWorker -->|"Push Updates (Write-Back)"| IdoitAPI
            QueueWorker -.->|"Konflikt erkannt"| ConflictQueue[(cmdb_sync_conflicts)]
        end

        CmdbLocal -->|"CI-Verknüpfung"| Ticketing["Incidents, Requests & Dynamic Templates (F-015)"]
        ConflictQueue -->|"WebGUI Resolution"| AssetManager["Asset Manager / Admin WebGUI"]
    end
```

---

### User Stories

* **Als Administrator** möchte ich eine Verbindung zu einer externen i-doit-Instanz per API-URL und API-Key konfigurieren und die Verbindung per Knopfdruck testen können.
* **Als Asset Manager** möchte ich festlegen, welche CI-Objektarten (z. B. Server, Clients, Switches) und Attribute synchronisiert werden, damit nur relevante Assets im Service Desk geladen werden.
* **Als Service-Desk-Agent** möchte ich bei der Ticket-Erstellung oder -Bearbeitung sofort nach extern synchronisierten CIs suchen können und in der Detailansicht einen Button *„In i-doit öffnen ↗“* vorfinden.
* **Als Change Manager** möchte ich, dass bei erfolgreichem Abschluss eines Changes geplante CI-Attributänderungen (z. B. Betriebssystem-Upgrade, IP-Wechsel, Statusänderung) automatisch per API an i-doit zurückgeschrieben werden.
* **Als IT-Betriebsleiter** möchte ich über ein Sync-Monitoring und eine Konflikt-Warteschlange sofort sehen, wenn ein Write-Back aufgrund externer Änderungen kollidiert ist, und den Konflikt mit einem Klick auflösen können.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Konfiguration der Connectors, API-Credentials, Mapping-Regeln, manuelle Syncs, Konfliktlösung. | `cmdb.external.manage`, `cmdb.external.sync`, `cmdb.external.resolve_conflicts` |
| **Teamlead** | Einsicht in Sync-Status, Auslösen manueller Synchronisationen, Beheben von Attribut-Konflikten. | `cmdb.external.sync`, `cmdb.external.resolve_conflicts` |
| **Agent** | Einsicht in synchronisierte CIs, Deep-Link-Nutzung, Verknüpfung mit Tickets & Changes. | `cmdb.view` |
| **Approver** | Einsicht in verknüpfte CIs bei Genehmigungsworkflows. | `cmdb.view` |
| **Requester** | Einsicht in eigene zugewiesene Geräte im Endanwender-Portal. | – |
| **Revisor** | Revisionssichere Einsicht in alle Synchronisationsprotokolle, Write-Back-Ereignisse und Audit-Logs. | `cmdb.view`, `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Geplante Migration unter `database/migrations/052_external_cmdb_connectors_and_sync_queue.sql`:

```sql
-- Erweiterung der bestehenden CMDB-Kerntabelle für Föderierung
ALTER TABLE cmdb_cis
    ADD COLUMN external_source VARCHAR(64) NULL AFTER status,
    ADD COLUMN external_id VARCHAR(128) NULL AFTER external_source,
    ADD COLUMN external_url VARCHAR(512) NULL AFTER external_id,
    ADD COLUMN sync_status ENUM('synced', 'pending_writeback', 'conflict', 'error') NOT NULL DEFAULT 'synced' AFTER external_url,
    ADD COLUMN last_synced_at DATETIME(3) NULL AFTER sync_status,
    ADD COLUMN external_sync_hash VARCHAR(64) NULL AFTER last_synced_at,
    ADD INDEX idx_cmdb_cis_external (external_source, external_id);

-- Konfiguration externer CMDB-Verbindungen
CREATE TABLE cmdb_external_connectors (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(128) NOT NULL,
    provider VARCHAR(64) NOT NULL DEFAULT 'idoit', -- 'idoit', 'snipeit', 'generic_rest'
    api_url VARCHAR(512) NOT NULL,
    api_key_encrypted TEXT NOT NULL,
    tenant_id VARCHAR(64) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sync_mode ENUM('read_only', 'bidirectional') NOT NULL DEFAULT 'bidirectional',
    sync_interval_minutes INT UNSIGNED NOT NULL DEFAULT 30,
    attribute_mapping_json LONGTEXT NULL,
    filter_criteria_json LONGTEXT NULL,
    last_sync_run_at DATETIME(3) NULL,
    last_sync_status VARCHAR(32) NULL,
    last_error_message TEXT NULL,
    created_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    updated_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    INDEX idx_connector_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Asynchrone Outbound-Queue für Write-Backs & State-Pushes
CREATE TABLE cmdb_sync_queue (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    connector_id BIGINT UNSIGNED NOT NULL,
    ci_id BIGINT UNSIGNED NOT NULL,
    direction ENUM('inbound', 'outbound') NOT NULL DEFAULT 'outbound',
    operation VARCHAR(64) NOT NULL, -- 'update_status', 'update_attributes', 'assign_owner', 'decommission'
    payload_json LONGTEXT NOT NULL,
    status ENUM('pending', 'processing', 'completed', 'failed', 'conflict') NOT NULL DEFAULT 'pending',
    retry_count INT UNSIGNED NOT NULL DEFAULT 0,
    max_retries INT UNSIGNED NOT NULL DEFAULT 5,
    last_error TEXT NULL,
    scheduled_at DATETIME(3) NOT NULL,
    processed_at DATETIME(3) NULL,
    created_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    CONSTRAINT fk_sync_queue_connector FOREIGN KEY (connector_id) REFERENCES cmdb_external_connectors(id) ON DELETE CASCADE,
    CONSTRAINT fk_sync_queue_ci FOREIGN KEY (ci_id) REFERENCES cmdb_cis(id) ON DELETE CASCADE,
    INDEX idx_sync_queue_status_schedule (status, scheduled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Konflikttabelle für gleichzeitige Modifikationen
CREATE TABLE cmdb_sync_conflicts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    queue_id BIGINT UNSIGNED NULL,
    ci_id BIGINT UNSIGNED NOT NULL,
    conflict_type VARCHAR(64) NOT NULL DEFAULT 'attribute_mismatch',
    local_payload_json LONGTEXT NOT NULL,
    remote_payload_json LONGTEXT NOT NULL,
    status ENUM('open', 'resolved_local', 'resolved_remote', 'ignored') NOT NULL DEFAULT 'open',
    resolved_by BIGINT UNSIGNED NULL,
    resolution_notes TEXT NULL,
    created_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    resolved_at DATETIME(3) NULL,
    CONSTRAINT fk_conflict_ci FOREIGN KEY (ci_id) REFERENCES cmdb_cis(id) ON DELETE CASCADE,
    CONSTRAINT fk_conflict_queue FOREIGN KEY (queue_id) REFERENCES cmdb_sync_queue(id) ON DELETE SET NULL,
    CONSTRAINT fk_conflict_resolver FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_conflict_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Backed Enums (`App\Enums\*`):**
  * `App\Enums\CmdbSyncMode`: `READ_ONLY = 'read_only'`, `BIDIRECTIONAL = 'bidirectional'`
  * `App\Enums\CmdbSyncStatus`: `SYNCED = 'synced'`, `PENDING_WRITEBACK = 'pending_writeback'`, `CONFLICT = 'conflict'`, `ERROR = 'error'`
  * `App\Enums\CmdbQueueStatus`: `PENDING = 'pending'`, `PROCESSING = 'processing'`, `COMPLETED = 'completed'`, `FAILED = 'failed'`, `CONFLICT = 'conflict'`
  * `App\Enums\CmdbProviderType`: `IDOIT = 'idoit'`, `SNIPEIT = 'snipeit'`, `GENERIC_REST = 'generic_rest'`
  * `App\Enums\CmdbConflictResolution`: `LOCAL_WINS = 'local_wins'`, `REMOTE_WINS = 'remote_wins'`, `IGNORE = 'ignore'`

* **Models (`App\Models\*`):**
  * `App\Models\CmdbExternalConnector`: Entität der Verbindungskonfiguration.
  * `App\Models\CmdbSyncQueueItem`: Datensatz der asynchronen Synchronisationswarteschlange.
  * `App\Models\CmdbSyncConflict`: Entität zur Speicherung und Auflösung von Synchronisationskollisionen.

* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\CmdbExternalConnectorDto`: Transportobjekt für Anlege- und Editiermasken.
  * `App\DTOs\ExternalAssetDto`: Standardisiertes Abstraktionsobjekt für externe CIs unabhängig vom Quellsystem.
  * `App\DTOs\CmdbWriteBackPayloadDto`: Struktur für ausgehende Eigenschafts- und Statusänderungen.
  * `App\DTOs\ConnectionTestResultDto`: Rückgabewert für API-Verbindungstests.

* **Repositories (`App\Repositories\*`):**
  * `App\Repositories\CmdbExternalConnectorRepository`: CRUD für Connectors.
  * `App\Repositories\CmdbSyncQueueRepository`: Queue-Abfragen (`fetchPending`, `markProcessing`, `markCompleted`, `reschedule`).
  * `App\Repositories\CmdbSyncConflictRepository`: Persistenz und Abfragen für offene/gelöste Konflikte.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit

* **Adapter-Architektur (`App\Services\Cmdb\*`):**
  * `App\Services\Cmdb\ExternalCmdbAdapterInterface`:
    * `testConnection(): ConnectionTestResultDto`
    * `fetchAssets(array $criteria = []): array`
    * `fetchAssetDetails(string $externalId): ExternalAssetDto`
    * `pushAttributeChanges(string $externalId, array $attributes): bool`
    * `buildDeepLink(string $externalId): string`
  * `App\Services\Cmdb\IdoitJsonRpcAdapter`: Konkrete Implementierung für i-doit JSON-RPC 2.0 (`cmdb.objects.read`, `cmdb.category.save`, `cmdb.object_type_categories.read`).
  * `App\Services\Cmdb\ExternalCmdbAdapterFactory`: Instanziiert den passenden Adapter basierend auf `provider`.

* **Domain-Services:**
  * `App\Services\ExternalCmdbSyncService`: Steuert Inbound-Synchronisation, Mapping von Fremdkategorien auf ServiceAnker-CIs, Hashing zur Delta-Erkennung und Aktualisierung von `cmdb_cis`.
  * `App\Services\ExternalCmdbWriteBackService`: Nimmt Änderungs-Events aus dem Change Management (`CiChangeExecutionService`) oder Ticket-/IRM-Zuweisungen entgegen, erzeugt Queue-Einträge und führt die asynchrone Übertragung an das Quellsystem aus.
  * `App\Services\ExternalCmdbConflictService`: Erkennt Schreibkollisionen und führt vom Asset Manager gewählte Auflösungsstrategien atomar aus.

* **Revisionssicherheit & Audit-Trail:**
  * Jeder Inbound-Sync-Lauf, jeder Outbound-Write-Back und jede manuelle Konfliktauflösung wird atomar in `audit_logs` erfasst (`entity_type: 'external_cmdb_sync'`, `action: 'sync_inbound' / 'writeback_dispatched' / 'conflict_resolved'`).

* **CLI-Worker:**
  * `cli/cron_external_cmdb_sync.php`: Periodischer Cronjob zur Abholung neuer/geänderter Assets aus i-doit.
  * `cli/worker_cmdb_sync_queue.php`: Hintergrund-Worker zur Abarbeitung der Write-Back-Queue mit automatischem Retry & Exponential Backoff.

---

## 6. Controller, Views & API-Endpunkte

* **Web-Controller (`App\Controllers\Admin\ExternalCmdbController`):**
  * `GET /admin/cmdb/external`: Dashboard der externen Connectors, Status, letzte Sync-Läufe und offene Konflikte.
  * `GET /admin/cmdb/external/create`: Formular zur Neuanbindung eines Quellsystems.
  * `POST /admin/cmdb/external`: Speichern eines Connectors inkl. verschlüsselter Credentials.
  * `GET /admin/cmdb/external/{id}/edit`: Bearbeiten von Mappings und Intervallen.
  * `POST /admin/cmdb/external/{id}/test`: Verbindungstest (AJAX-Ping).
  * `POST /admin/cmdb/external/{id}/sync-now`: Manuelle Auslösung eines Inbound-Syncs.
  * `GET /admin/cmdb/external/conflicts`: Liste offener Attributkollisionen.
  * `POST /admin/cmdb/external/conflicts/{id}/resolve`: Konfliktlösung (Auswahl: Lokal gewinnt vs. Remote gewinnt).

* **API-Controller (`App\Controllers\Api\ExternalCmdbApiController`):**
  * `POST /api/cmdb/external/webhook`: Webhook-Empfänger für Echtzeit-Ereignisse externer Quellsysteme (sofern konfiguriert).

* **Views & GUI:**
  * `views/admin/cmdb_external/index.php`: Übersicht und Tabellen.
  * `views/admin/cmdb_external/form.php`: Konfigurationsmaske mit interaktivem Test-Button.
  * `views/admin/cmdb_external/conflicts.php`: Side-by-Side-Vergleich lokaler vs. externer Werte.
  * Anpassung `views/cmdb/show.php`: Anzeige von `external_source`, Sync-Status und Deep-Link-Button ins Quellsystem.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Dateien.
- [x] DTOs für alle Datenübergaben zwischen Controllern, Services und Adaptern.
- [x] Erfolgreicher Verbindungstest gegen eine i-doit JSON-RPC 2.0 Testinstanz.
- [x] Inbound-Sync überträgt CIs fehlerfrei in `configuration_items` und setzt `external_source` und `external_id`.
- [x] Outbound-Write-Back: Bei Abschluss eines Changes mit Attributänderung wird ein Queue-Eintrag erzeugt und erfolgreich an i-doit übertragen.
- [x] Konflikterkennung: Werden Attribute lokal und extern gleichzeitig modifiziert, wird der Write-Back gestoppt und ein Konflikteintrag erzeugt.
- [x] Deep-Links in der CI-Detailansicht führen direkt zur korrekten Objekt-URL in i-doit.
- [x] Alle Aktionen erzeugen atomare Einträge in `audit_logs`.
- [x] Vollständige Konsistenzprüfung via `php bin/verify_docs.php`.

