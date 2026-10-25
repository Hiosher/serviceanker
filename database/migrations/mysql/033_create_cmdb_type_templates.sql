-- ============================================================================
-- Migration: 033_create_cmdb_type_templates.sql (MySQL)
-- CMDB Erweiterung: Attribut-Vorlagen je CI-Typ (editierbar & visuell darstellbar)
-- ============================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `cmdb_type_templates` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ci_type` VARCHAR(40) NOT NULL UNIQUE COMMENT 'CiType: server, workstation, network, software, cloud_service, database',
    `schema_definition` JSON NOT NULL COMMENT 'JSON-Array der Felddefinitionen (key, label, type, required, options, placeholder)',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_cmdb_type_templates_type` (`ci_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Standard-Vorlagendefinitionen für alle 6 CI-Typen initial anlegen
INSERT INTO `cmdb_type_templates` (`ci_type`, `schema_definition`)
VALUES
    (
        'server',
        '[{"key":"os","label":"Betriebssystem","type":"text","required":true,"placeholder":"z.B. Ubuntu 24.04 LTS / Windows Server 2022"},{"key":"cpu_cores","label":"CPU-Kerne","type":"number","required":false,"placeholder":"16"},{"key":"ram_gb","label":"RAM (GB)","type":"number","required":false,"placeholder":"64"},{"key":"storage_tb","label":"Speicher (TB)","type":"number","required":false,"placeholder":"2"},{"key":"is_virtual","label":"Virtuelle Maschine (VM)","type":"checkbox","required":false}]'
    ),
    (
        'workstation',
        '[{"key":"os","label":"Betriebssystem","type":"text","required":true,"placeholder":"z.B. Windows 11 Pro / macOS Sequoia"},{"key":"serial_number","label":"Seriennummer","type":"text","required":false,"placeholder":"z.B. SN-98765432"},{"key":"ram_gb","label":"RAM (GB)","type":"number","required":false,"placeholder":"16"},{"key":"primary_user","label":"Hauptnutzer / Arbeitsplatz","type":"text","required":false,"placeholder":"z.B. Vorname Nachname"}]'
    ),
    (
        'network',
        '[{"key":"device_model","label":"Modell / Serie","type":"text","required":false,"placeholder":"z.B. Cisco Catalyst 9300"},{"key":"port_count","label":"Anzahl Ports","type":"number","required":false,"placeholder":"48"},{"key":"management_vlan","label":"Management-VLAN","type":"number","required":false,"placeholder":"10"},{"key":"firmware_version","label":"Firmware-Version","type":"text","required":false,"placeholder":"z.B. 17.9.4a"}]'
    ),
    (
        'software',
        '[{"key":"version","label":"Version / Release","type":"text","required":true,"placeholder":"z.B. 2.4.1"},{"key":"license_type","label":"Lizenzmodell","type":"select","required":false,"options":["Kauf-Lizenz","Abonnement / SaaS","Open Source","Freeware"]},{"key":"license_key","label":"Lizenzschlüssel / Vertrags-ID","type":"text","required":false,"placeholder":"z.B. LIC-XXXX-YYYY"},{"key":"license_expiry","label":"Lizenz-Ablaufdatum","type":"date","required":false}]'
    ),
    (
        'cloud_service',
        '[{"key":"provider","label":"Cloud-Provider","type":"select","required":true,"options":["AWS","Microsoft Azure","Google Cloud","Hetzner","Sonstige"]},{"key":"region","label":"Region / Datacenter","type":"text","required":false,"placeholder":"z.B. eu-central-1"},{"key":"tenant_id","label":"Tenant / Account-ID","type":"text","required":false,"placeholder":"z.B. 1234-5678-9012"},{"key":"service_tier","label":"Service-Plan / Tier","type":"text","required":false,"placeholder":"z.B. Business Standard"}]'
    ),
    (
        'database',
        '[{"key":"engine","label":"DB-Engine","type":"select","required":true,"options":["MySQL","PostgreSQL","Microsoft SQL Server","Oracle","MongoDB","Redis"]},{"key":"version","label":"Engine-Version","type":"text","required":false,"placeholder":"z.B. 8.0.35"},{"key":"port","label":"Port","type":"number","required":false,"placeholder":"3306"},{"key":"backup_retention_days","label":"Backup-Vorhaltezeit (Tage)","type":"number","required":false,"placeholder":"30"}]'
    )
ON DUPLICATE KEY UPDATE
    `updated_at` = CURRENT_TIMESTAMP;
