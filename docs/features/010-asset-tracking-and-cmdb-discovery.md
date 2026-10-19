# [F-010] Automatisches Asset- & CMDB-Lifecycle-Tracking (Barcode/QR & Discovery-API)

* **Status:** ✅ Umgesetzt
* **ITIL v4 Practice:** Service Configuration Management (CMDB), IT Asset Management (ITAM)
* **Verwandte Features:** [`M4 (CMDB & Approvals)`](../../database/migrations/004_create_cmdb_and_approvals.sql), [`F-004 (Rollenverwaltung)`](004-user-role-permission-management.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Die in Meilenstein M4 etablierte CMDB (`configuration_items`) verwaltet IT-Assets und Beziehungen. In der Praxis müssen Assets vor Ort schnell identifiziert und mit externen Scannern synchronisiert werden:
1. **Druckbare Barcode- / QR-Code-Labels:** Direkte Generierung druckfertiger Asset-Tags (SVG/PDF-Format) mit Asset-Tag-Nummer und QR-Link zum CI-Datensatz.
2. **Mobile Schnellerfassung (Kamera-Scan):** Agents scannen das Label mit Smartphone/Tablet und gelangen sofort auf das Ticket-Erstellungsformular oder das Asset-Profil (Historie, verknüpfte Incidents, Besitzer).
3. **Automatisierte Discovery- & Ingest-API:** REST-API-Endpunkte für Netzwerk- und Endpoint-Scanner (Lansweeper, OCS Inventory, Intune), um Hardwaredaten (Seriennummer, IP-Adresse, RAM, OS-Version) periodisch abzugleichen.

```mermaid
flowchart LR
    Asset["Physisches Gerät (Laptop/Server)"] --> QR["QR-Code Label"]
    QR -->|"Scan mit Smartphone"| MobileView["Mobile CI-Schnellansicht<br/>- Besitzer & Standort<br/>- Incident melden<br/>- Status ändern"]
    Scanner["Discovery Tool (Intune/Lansweeper)"] -->|"REST Ingest API"| CmdbSvc["CmdbDiscoveryService"]
    CmdbSvc --> CMDB[(CMDB Database)]
```

### User Stories
* **Als Asset Manager** möchte ich in der WebGUI Barcode- und QR-Code-Etiketten für ein oder mehrere CIs erzeugen und ausdrucken können.
* **Als Vor-Ort-Techniker / Agent** möchte ich den QR-Code eines Laptops scannen und sofort sehen, welchem Benutzer das Gerät zugewiesen ist und welche Tickets dafür offen sind.
* **Als Administrator** möchte ich einen API-Schlüssel für Inventarisierungs-Scanner vergeben, damit gefundene Geräte automatisch in die CMDB importiert oder aktualisiert werden.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin & Asset Manager** | Volle CMDB-Verwaltung, Generierung von QR-Labels, Pflege von Discovery-API-Keys. | `cmdb.manage`, `cmdb.api_ingest` |
| **Agent** | QR-Codes scannen, CIs einsehen und verknüpfen. | `cmdb.view` |
| **Requester** | Sieht eigene zugewiesene Geräte im Profil. | – |
| **Revisor** | Revisionssicherer Lesezugriff auf CMDB-Historie und Lebenszyklus-Änderungen. | `cmdb.view` |

---

## 3. Datenbank-Design & Migrationen

```sql
-- Migration: database/migrations/013_create_cmdb_qr_and_discovery.sql

ALTER TABLE `configuration_items`
    ADD COLUMN `asset_tag` VARCHAR(60) NULL UNIQUE AFTER `ci_number`,
    ADD COLUMN `barcode_data` VARCHAR(100) NULL AFTER `asset_tag`,
    ADD COLUMN `last_discovery_sync_at` TIMESTAMP NULL DEFAULT NULL AFTER `updated_at`,
    ADD COLUMN `discovery_source` VARCHAR(50) NULL DEFAULT NULL AFTER `last_discovery_sync_at`;

CREATE TABLE IF NOT EXISTS `cmdb_api_keys` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `api_key_hash` VARCHAR(64) NOT NULL UNIQUE,
    `allowed_ci_types` JSON NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `last_used_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 4. Domänen-Schicht & Services

* **Services:**
  * `AssetLabelService`: Rendert native QR-Codes als vektorbasiertes SVG (ohne externe Cloud-Dienste / Google Charts API zwecks Datenschutz und Offline-Fähigkeit).
  * `CmdbDiscoveryService`: Verarbeitet eingehende JSON-Payloads von externen Scannern, prüft Änderungen und erzeugt atomar Audit-Logs für jede aktualisierte Komponente.

---

## 5. WebGUI & Controller

* `GET /admin/cmdb/{id}/label` – Druckansicht des QR-Code-Etiketts.
* `GET /cmdb/scan/{assetTag}` – Mobiler Schnellzugriff.
* `POST /api/v1/cmdb/ingest` – Authentifizierte REST-Schnittstelle für Scanner.

---

## 6. Abnahmekriterien

- [x] QR-Codes werden DSGVO-konform rein lokal auf dem Server generiert.
- [x] Änderungen via Discovery-API werden lückenlos im Audit-Trail dokumentiert.
- [x] Schneller Aufruf von Ticket-Erstellung bei mobilem Scan.
