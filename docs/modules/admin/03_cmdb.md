# Modul-Handbuch (Administration): 03. CMDB, Inventarverwaltung & SACM

> **Systemmodul:** `SystemModule::CMDB` (`cmdb`)  
> **Modul-Schalter:** `module.cmdb.enabled` · `.env`: `MODULE_CMDB_ENABLED`  
> **Zielgruppe:** Systemadministratoren (`admin`), Asset- & Configuration-Manager (`asset_manager`), Revisoren (`revisor`)  
> **Korrespondierendes Benutzer-Handbuch:** [`docs/modules/user/03_cmdb.md`](../user/03_cmdb.md)  
> **Master-Referenzen:** [`docs/ADMIN_MANUAL.md`](../../ADMIN_MANUAL.md) · [`docs/TECHNICAL_DOCUMENTATION.md`](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **CMDB, Inventarverwaltung & SACM (`cmdb`)** bildet die technische Konfigurationsdatenbank von ServiceAnker. Administrativ umfasst es die Verwaltung **dynamischer CI-Typ-Vorlagen**, die **Discovery-Ingest-API** (für Scanner wie Lansweeper, Intune, Ansible), das **Service Configuration Management (SACM)** mit Baselines, Drift-Detection und Compliance-Policies sowie den **bidirektionalen externen CMDB-Connector (i-doit JSON-RPC)**.

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-/Fach-Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **CMDB-Typ-Vorlagen & Attribut-Schemata** | `/admin/cmdb-templates` | `CmdbTemplateController` | `CmdbService` (`cmdb_type_templates`) |
| **Discovery-API-Keys (Scanner-Ingest)** | `/admin/cmdb-api-keys` | `CmdbApiKeyController`, `CmdbDiscoveryApiController` | `CmdbDiscoveryService` (`cmdb_api_keys`) |
| **Externe CMDB-Connectoren (i-doit Sync)** | `/admin/external-cmdb` | `ExternalCmdbController`, `ExternalCmdbApiController` | `ExternalCmdbSyncService`, `IdoitConnectorService` (`external_cmdb_connectors`, `cmdb_sync_queue`) |
| **SACM: Baselines, Drifts & Health-Regeln** | `/cmdb/baselines`, `/cmdb/drifts`, `/cmdb/health` | `SacmController`, `CiTopologyApiController` | `SacmService` (`cmdb_baselines`, `cmdb_drifts`, `sacm_policies`) |

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 Dynamische CI-Typ-Vorlagen konfigurieren (`/admin/cmdb-templates`, `F-015`)
Unter `/admin/cmdb-templates` definierst du für jeden CI-Typ (z. B. *Server*, *Notebook*, *Fachanwendung*, *Datenbank*, *Firewall*), welche spezifischen technischen Attribute erfasst werden:
1. Wähle einen CI-Typ oder lege ein neues Typ-Schema an.
2. Definiere die JSON-gestützten Attributfelder (z. B. `cpu_cores`, `ram_gb`, `os_version`, `ip_address`, `hosting_tier`, `rpo_hours`, `rto_hours`) inklusive Datentyp, Pflichtfeld-Status und Auswahloptionen.
3. Diese Felder stehen sofort in den CMDB-Formularen, im SACM-Baseline-Snapshot und beim CSV/JSON-Import zur Verfügung.

### 2.2 Automatisierte Discovery-Scanner anbinden (`/admin/cmdb-api-keys`, `F-010`)
1. Erstelle unter `/admin/cmdb-api-keys` einen dedizierten API-Schlüssel für deinen Netzwerk- oder Endpoint-Scanner (z. B. *Microsoft Intune*, *Lansweeper*, *OCS Inventory*).
2. Das Klartext-Token wird nur einmalig bei der Erstellung angezeigt und in der Datenbank ausschließlich als **SHA-256-Hash** gespeichert.
3. Der Scanner sendet Inventardaten per `POST /api/cmdb/discovery` mit `Authorization: Bearer <TOKEN>`.
4. **SACM-Drift-Prüfung beim Ingest:** Besitzt ein aktualisiertes CI eine aktive SACM-Baseline und weichen gemeldete Attribute außerhalb eines genehmigten Change-Wartungsfensters vom Soll-Zustand ab, protokolliert der `SacmService` automatisch einen Configuration Drift (`/cmdb/drifts`).

### 2.3 Bidirektionaler externer CMDB-Connector – i-doit (`/admin/external-cmdb`, `F-045`)
1. **Connector einrichten:** Hinterlege die JSON-RPC-API-URL deiner i-doit-Instanz, den API-Key (AES-256-GCM verschlüsselt), optionale Mandanten-Zugangsdaten sowie das Objekt-Typ-Mapping.
2. **Inbound-Delta-Sync:** Synchronisiert externe Objekte als lokalen Shadow-Cache (`external_id`, `external_source = 'idoit'`), damit Tickets, Changes und Beschaffungen verzögerungsfrei verknüpft werden können.
3. **Outbound-Write-Back:** Werden in ServiceAnker durch genehmigte Changes oder Go-Live-Transitionen Attribute oder Lebenszyklus-Status geändert, reiht ServiceAnker einen Write-Back-Job in `cmdb_sync_queue` ein und überträgt die Änderung revisionssicher zurück an i-doit.

---

## 3. RBAC-Berechtigungsmatrix

| Permission-Slug | Beschreibung | Standard-Rollen |
| :--- | :--- | :--- |
| `cmdb.view` | CMDB-Inventar, SACM-Topologie, Baselines und Health-Dashboard einsehen | `agent`, `teamlead`, `approver`, `asset_manager`, `revisor`, `admin` |
| `cmdb.manage` | CIs anlegen, bearbeiten, Beziehungen pflegen und QR-Scans bestätigen | `asset_manager`, `agent`, `teamlead`, `admin` |
| `sacm.manage` | SACM-Baselines einfrieren, Drifts auflösen und Compliance-Policies pflegen | `asset_manager`, `teamlead`, `admin` |
| `cmdb.templates.manage` | Dynamische CI-Typ-Vorlagen unter `/admin/cmdb-templates` verwalten | `admin`, `asset_manager` |
| `cmdb.api.manage` | Discovery-API-Keys und externe CMDB-Connectoren (i-doit) konfigurieren | `admin` |

---

## 4. CLI-Worker, Cronjobs & Automatisierung

| CLI-Skript | Empfohlenes Intervall | Aufgabe & Funktionsweise |
| :--- | :--- | :--- |
| `cli/cron_sacm_policy_audit.php` | Täglich | Prüft den gesamten CMDB-Bestand gegen aktive SACM-Compliance-Regeln (z. B. fehlende Owner, veraltete OS-Stände) und aktualisiert den Health-Score (`/cmdb/health`). |
| `cli/cron_external_cmdb_sync.php` | Alle 15–60 Minuten | Führt den inkrementellen Inbound-Delta-Sync aus externen CMDB-Systemen (i-doit) durch. |
| `cli/worker_cmdb_sync_queue.php` | Alle 2 Minuten | Verarbeitet ausstehende Outbound-Write-Back-Aufträge aus `cmdb_sync_queue` mit Retry-Logik und Konflikterkennung. |

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Troubleshooting – Konflikt beim Outbound-Write-Back nach i-doit (`conflict`):**  
  Wurde ein Attribut im externen System zwischenzeitlich manuell geändert, während ein Write-Back aus ServiceAnker anstand, markiert `ExternalCmdbSyncService` den Queue-Eintrag als Konflikt. Unter `/admin/external-cmdb` kannst du den Diff einsehen und entscheiden, ob der ServiceAnker-Wert erzwungen oder verworfen wird.
* **Troubleshooting – Discovery-API liefert `HTTP 401 Unauthorized`:**  
  Prüfe unter `/admin/cmdb-api-keys`, ob der verwendete API-Schlüssel aktiv (`is_active = 1`) und noch nicht abgelaufen (`expires_at`) ist.
