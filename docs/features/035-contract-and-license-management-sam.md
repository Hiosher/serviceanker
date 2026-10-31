# [F-035] IT-Vertragsmanagement & Software-Lizenz-Compliance (SAM)

* **Status:** 📝 Konzeption / Geplant
* **ITIL v4 Practice:** Service Configuration Management (CMDB), IT Asset Management (ITAM), Service Financial Management, Information Security Management
* **Verwandte Features:** [`F-010 (CMDB & Asset-Tracking)`](010-asset-tracking-and-cmdb-discovery.md), [`F-014 (Identity & Rights Management IRM)`](014-identity-and-rights-management-irm.md), [`F-017 (Konfigurierbares Import-/Export-Modul)`](017-configurable-import-export-module.md), [`F-018 (Change Management)`](018-enterprise-change-management.md), [`F-019 (Modulverwaltung)`](019-modular-architecture-and-module-management.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Aktuell verwaltet die CMDB von **ServiceAnker** physische und virtuelle Assets (`configuration_items`) mit Topologiebeziehungen und Barcodes. Im betrieblichen Alltag und bei Revisionsprüfungen (Wirtschaftsprüfer, BSI IT-Grundschutz, Software-Hersteller-Audits) fehlen jedoch essenzielle kaufmännische und rechtliche Komponenten:
1. **Fehlende Vertragsverwaltung:** Wartungsverträge (z. B. Cisco SmartNet, Dell ProSupport), Leasingverträge und SaaS-Abonnements sind oft in isolierten Excel-Listen abgelegt. Kündigungs- oder Verlängerungsfristen werden übersehen, was zu ungewollten automatischen Vertragsverlängerungen führt.
2. **Keine Software-Lizenz-Compliance (SAM):** Es gibt keinen zentralen Soll-Ist-Abgleich über erworbene Lizenzen (z. B. Microsoft 365 E5, Adobe Creative Cloud, VMware vSphere) gegenüber den tatsächlich zugewiesenen Benutzern oder Geräten. Dies birgt erhebliche rechtliche und finanzielle Risiken durch Unterlizenzierung sowie Budgetverschwendung durch Überlizenzierung.
3. **Mangelnder Entsorgungsnachweis (DIN 66399):** Werden ausgemusterte Endgeräte oder Datenträger entsorgt, fehlt ein digitaler, revisionssicherer Nachweis über die vorschriftsmäßige Datenlöschung bzw. Vernichtung gemäß BSI-Standards.
4. **Optionale Modul-Steuerung:** Da kleinere Organisationen oft rein operatives Ticketing betreiben, muss das Vertrags- und Lizenzmanagement als **optionales Modul** in den Systemeinstellungen aktivierbar oder deaktivierbar sein (`SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT`).

```mermaid
flowchart TD
    Vendor["Lieferant / Hersteller"] --> Contract["Wartungs- / Leasingvertrag\n(Laufzeit, Kosten, Kündigungsfrist)"]
    Contract --> Alert["Automatischer Fristen-Monitor (CLI-Worker)\nAlert 90/60/30 Tage vor Verlängerung"]
    
    Contract --> Assets["CMDB-Assets verknüpfen (1..n)"]
    
    LicensePool["Software-Lizenzpool (SAM)\n(z. B. 100x Office 365 Seats)"] --> Assign["Zuweisung an Benutzer oder CIs"]
    Assign --> Compliance["Soll-Ist-Abgleich & Compliance-Cockpit\n(Warnung bei Unter-/Überdeckung)"]

    Assets --> Decom["Asset-Ausmusterung & Entsorgung\n(DIN 66399 Vernichtungszertifikat)"]
```

### User Stories
* **Als IT-Einkäufer / Asset Manager** möchte ich Verträge mit Laufzeiten, Kündigungsfristen, Dokumenten-Anhängen und Kostenstellen erfassen können.
* **Als IT-Leiter** möchte ich 90, 60 und 30 Tage vor Ablauf einer Kündigungsfrist automatisch per E-Mail gewarnt werden, um Verträge rechtzeitig nachzuverhandeln oder zu kündigen.
* **Als Lizenzmanager** möchte ich erworbene Software-Lizenzen erfassen und Mitarbeitern oder Geräten zuweisen, um auf Knopfdruck ein auditfähiges Lizenz-Compliance-Dashboard (Soll vs. Ist) abzurufen.
* **Als Datenschutzbeauftragter / Revisor** möchte ich für jedes ausgesonderte Hardware-Asset einen DIN-66399-Entsorgungsnachweis mit Vernichtungszertifikat und Protokoll im System hinterlegen können.
* **Als Administrator** möchte ich das Modul in den Systemeinstellungen über das Vier-Augen-Prinzip aktivieren oder deaktivieren können.

---

## 2. Modul-Steuerung & Feature-Toggle (Systemeinstellungen)

* **Enum-Erweiterung:** `App\Enums\SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT = 'contract_and_license_management'`
* **Konfigurations-Key (`system_settings`):** `module.contract_and_license_management.enabled` (Standard: `1`)
* **Umgebungsvariable (`.env`):** `MODULE_CONTRACT_AND_LICENSE_MANAGEMENT_ENABLED=true|false`
* **Vier-Augen-Prinzip (Dual Control):** Änderung des Modulstatus erfordert Freigabe durch einen zweiten Administrator.
* **Verhalten bei Deaktivierung (`isEnabled() === false`):**
  * Die Hauptmenüpunkte **„Verträge“** (`/contracts`) und **„Lizenzen (SAM)“** (`/licenses`) werden ausgeblendet.
  * In der CMDB-Detailansicht wird der Tab *„Verträge & Lizenzen“* ausgeblendet.
  * Der nächtliche CLI-Worker zur Fristenprüfung überspringt die Vertragsprüfungen.
  * Direkte Aufrufe von Vertrags- oder Lizenz-Routen werden mit HTTP 403 / Redirect abgefangen.

---

## 3. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Modul-Aktivierung, Stammdaten, Verträge löschen. | `contract.manage`, `contract.delete`, `license.manage`, `module.manage` |
| **Teamlead / Asset Manager** | Anlegen, Bearbeiten von Verträgen, Zuordnung zu CIs, Lizenzzuweisung, Entsorgungsdokumentation. | `contract.view`, `contract.create`, `contract.edit`, `license.view`, `license.assign`, `asset.dispose` |
| **Agent** | Einsehen zugeordneter Verträge und Lizenzen an bearbeiteten CIs; Erfassen von Lizenzbedarfen. | `contract.view`, `license.view` |
| **Requester** | Keine Sichtbarkeit auf Verträge und Lizenzpools. | – |
| **Revisor** | Revisionssicherer Lesezugriff auf das Compliance-Cockpit, Vertragsdokumente, Zertifikate und den Audit-Trail. | `contract.view`, `license.view`, `audit.view` |

---

## 4. Datenbank-Design & Migrationen

Geplante Migration: `database/migrations/043_create_contracts_and_licenses.sql`:

```sql
-- 1. Tabelle für Verträge
CREATE TABLE IF NOT EXISTS `contracts` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `contract_number` VARCHAR(64) NOT NULL UNIQUE,
    `title` VARCHAR(255) NOT NULL,
    `contract_type` VARCHAR(64) NOT NULL COMMENT 'maintenance, leasing, saas, framework, support',
    `vendor_name` VARCHAR(150) NOT NULL,
    `cost_center` VARCHAR(64) NULL,
    `cost_amount` DECIMAL(12, 2) NULL,
    `cost_interval` VARCHAR(32) NOT NULL DEFAULT 'yearly' COMMENT 'monthly, yearly, one_time',
    `start_date` DATE NOT NULL,
    `end_date` DATE NULL,
    `cancellation_period_days` INT UNSIGNED NOT NULL DEFAULT 90,
    `auto_renewal_months` INT UNSIGNED NOT NULL DEFAULT 12,
    `status` VARCHAR(32) NOT NULL DEFAULT 'active' COMMENT 'active, terminating, expired, cancelled',
    `responsible_user_id` INT UNSIGNED NOT NULL,
    `notes` MEDIUMTEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_contract_user` FOREIGN KEY (`responsible_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Verknüpfungstabelle zwischen Verträgen und CMDB-Assets
CREATE TABLE IF NOT EXISTS `contract_asset_links` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `contract_id` INT UNSIGNED NOT NULL,
    `ci_item_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_cal_contract` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cal_asset` FOREIGN KEY (`ci_item_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE,
    UNIQUE KEY `uk_contract_asset` (`contract_id`, `ci_item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabelle für Software-Lizenzen (Pools)
CREATE TABLE IF NOT EXISTS `software_licenses` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(255) NOT NULL,
    `publisher` VARCHAR(150) NOT NULL,
    `license_model` VARCHAR(64) NOT NULL COMMENT 'named_user, device, per_core, site_enterprise',
    `total_quantity` INT UNSIGNED NOT NULL DEFAULT 1,
    `contract_id` INT UNSIGNED NULL,
    `expiry_date` DATE NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_lic_contract` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabelle für Lizenzzuweisungen
CREATE TABLE IF NOT EXISTS `license_assignments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `license_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NULL,
    `ci_item_id` INT UNSIGNED NULL,
    `assigned_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_la_license` FOREIGN KEY (`license_id`) REFERENCES `software_licenses` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_la_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_la_asset` FOREIGN KEY (`ci_item_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabelle für DIN 66399 Entsorgungsnachweise
CREATE TABLE IF NOT EXISTS `asset_disposals` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ci_item_id` INT UNSIGNED NOT NULL UNIQUE,
    `disposal_date` DATE NOT NULL,
    `disposal_company` VARCHAR(150) NOT NULL,
    `security_level` VARCHAR(32) NOT NULL DEFAULT 'H-5' COMMENT 'DIN 66399 Schutzklasse & Sicherheitsstufe',
    `certificate_number` VARCHAR(100) NOT NULL,
    `disposed_by_user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_ad_asset` FOREIGN KEY (`ci_item_id`) REFERENCES `configuration_items` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ad_user` FOREIGN KEY (`disposed_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 5. Domänen-Schicht & Architekturmuster

* **Backed Enums (`App\Enums\*`):**
  * `ContractType: string`: `MAINTENANCE = 'maintenance'`, `LEASING = 'leasing'`, `SAAS = 'saas'`, `FRAMEWORK = 'framework'`, `SUPPORT = 'support'`.
  * `ContractStatus: string`: `ACTIVE = 'active'`, `TERMINATING = 'terminating'`, `EXPIRED = 'expired'`, `CANCELLED = 'cancelled'`.
  * `LicenseModel: string`: `NAMED_USER = 'named_user'`, `DEVICE = 'device'`, `PER_CORE = 'per_core'`, `SITE_ENTERPRISE = 'site_enterprise'`.
* **Models (`App\Models\*`):**
  * `Contract`, `SoftwareLicense`, `LicenseAssignment`, `AssetDisposal`.
* **DTOs (`App\DTOs\Contract\*`, `readonly class`):**
  * `CreateContractDto`, `UpdateContractDto`, `CreateSoftwareLicenseDto`, `AssignLicenseDto`, `RecordAssetDisposalDto`.
* **Repositories (`App\Repositories\*`):**
  * `ContractRepository`, `SoftwareLicenseRepository`, `AssetDisposalRepository`.
* **Services (`App\Services\*`):**
  * `ContractService`: Lifecycle von Verträgen, Fristenberechnung (Kündigungsvorwarnung), Kündigungs-Events.
  * `LicenseComplianceService`: Berechnung des Compliance-Quotienten (Zugewiesen vs. Verfügbar), Über-/Unterlizenzierungs-Berechnung.
  * `AssetDisposalService`: Statuswechsel des CIs auf `decommissioned`, revisionssicheres Hinterlegen des Vernichtungszertifikats.

---

## 6. Controller, Views & Schnittstellen

* **Web-Controller (`App\Controllers\ContractController` & `LicenseController`):**
  * `GET /contracts`: Vertragsliste mit Filter nach Status, Typ und Fristen.
  * `GET /contracts/create`: Anlageformular.
  * `GET /contracts/{id}`: Detailansicht mit Fristen-Ampel, verknüpften CIs und Dokumenten.
  * `GET /licenses`: Lizenz-Compliance-Cockpit mit grafischen Auslastungsbalken.
  * `POST /licenses/{id}/assign`: Zuweisung an Benutzer oder Endgerät.
  * `POST /cmdb/{id}/dispose`: Formular zur Erfassung der DIN-66399-Ausmusterung.
* **CLI-Worker (`cli/cron_contract_monitor.php`):**
  * Tägliche Prüfung aller Verträge auf herannahende Kündigungsfristen; Einstellen von Benachrichtigungen in die `mail_queue`.

---

## 7. Abnahmekriterien & Testfälle

- [ ] Modul kann in den Systemeinstellungen über das Vier-Augen-Prinzip deaktiviert und reaktiviert werden.
- [ ] Bei inaktivem Modul werden Menüs, CMDB-Tabs und CLI-Fristenprüfungen transparent unterdrückt.
- [ ] Kündigungsvorwarnungen (90/60/30 Tage) werden exakt unter Berücksichtigung von `cancellation_period_days` und `end_date` berechnet.
- [ ] Das Lizenz-Cockpit warnt zuverlässig vor Unterlizenzierung (`assigned > total_quantity`).
- [ ] Entsorgungsnachweis nach DIN 66399 setzt den CI-Status irreversibel auf `decommissioned` und dokumentiert die Vernichtung im Audit-Log.
- [ ] Unit- und Integrationstests unter `tests/Unit/ContractAndLicenseManagementTest.php` bestehen fehlerfrei.
