-- ============================================================================
-- Migration: 033_create_cmdb_type_templates.sql (SQL Server)
-- CMDB Erweiterung: Attribut-Vorlagen je CI-Typ (editierbar & visuell darstellbar)
-- ============================================================================

IF OBJECT_ID(N'cmdb_type_templates', N'U') IS NULL
BEGIN
    CREATE TABLE [cmdb_type_templates] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [ci_type] VARCHAR(40) NOT NULL UNIQUE,
        [schema_definition] NVARCHAR(MAX) NOT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
        [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP
    );

    CREATE NONCLUSTERED INDEX [idx_cmdb_type_templates_type] ON [cmdb_type_templates] ([ci_type]);
END;

-- Standard-Vorlagendefinitionen für alle 6 CI-Typen initial anlegen
IF NOT EXISTS (SELECT 1 FROM [cmdb_type_templates] WHERE [ci_type] = 'server')
    INSERT INTO [cmdb_type_templates] ([ci_type], [schema_definition])
    VALUES ('server', N'[{"key":"os","label":"Betriebssystem","type":"text","required":true,"placeholder":"z.B. Ubuntu 24.04 LTS / Windows Server 2022"},{"key":"cpu_cores","label":"CPU-Kerne","type":"number","required":false,"placeholder":"16"},{"key":"ram_gb","label":"RAM (GB)","type":"number","required":false,"placeholder":"64"},{"key":"storage_tb","label":"Speicher (TB)","type":"number","required":false,"placeholder":"2"},{"key":"is_virtual","label":"Virtuelle Maschine (VM)","type":"checkbox","required":false}]');

IF NOT EXISTS (SELECT 1 FROM [cmdb_type_templates] WHERE [ci_type] = 'workstation')
    INSERT INTO [cmdb_type_templates] ([ci_type], [schema_definition])
    VALUES ('workstation', N'[{"key":"os","label":"Betriebssystem","type":"text","required":true,"placeholder":"z.B. Windows 11 Pro / macOS Sequoia"},{"key":"serial_number","label":"Seriennummer","type":"text","required":false,"placeholder":"z.B. SN-98765432"},{"key":"ram_gb","label":"RAM (GB)","type":"number","required":false,"placeholder":"16"},{"key":"primary_user","label":"Hauptnutzer / Arbeitsplatz","type":"text","required":false,"placeholder":"z.B. Vorname Nachname"}]');

IF NOT EXISTS (SELECT 1 FROM [cmdb_type_templates] WHERE [ci_type] = 'network')
    INSERT INTO [cmdb_type_templates] ([ci_type], [schema_definition])
    VALUES ('network', N'[{"key":"device_model","label":"Modell / Serie","type":"text","required":false,"placeholder":"z.B. Cisco Catalyst 9300"},{"key":"port_count","label":"Anzahl Ports","type":"number","required":false,"placeholder":"48"},{"key":"management_vlan","label":"Management-VLAN","type":"number","required":false,"placeholder":"10"},{"key":"firmware_version","label":"Firmware-Version","type":"text","required":false,"placeholder":"z.B. 17.9.4a"}]');

IF NOT EXISTS (SELECT 1 FROM [cmdb_type_templates] WHERE [ci_type] = 'software')
    INSERT INTO [cmdb_type_templates] ([ci_type], [schema_definition])
    VALUES ('software', N'[{"key":"version","label":"Version / Release","type":"text","required":true,"placeholder":"z.B. 2.4.1"},{"key":"license_type","label":"Lizenzmodell","type":"select","required":false,"options":["Kauf-Lizenz","Abonnement / SaaS","Open Source","Freeware"]},{"key":"license_key","label":"Lizenzschlüssel / Vertrags-ID","type":"text","required":false,"placeholder":"z.B. LIC-XXXX-YYYY"},{"key":"license_expiry","label":"Lizenz-Ablaufdatum","type":"date","required":false}]');

IF NOT EXISTS (SELECT 1 FROM [cmdb_type_templates] WHERE [ci_type] = 'cloud_service')
    INSERT INTO [cmdb_type_templates] ([ci_type], [schema_definition])
    VALUES ('cloud_service', N'[{"key":"provider","label":"Cloud-Provider","type":"select","required":true,"options":["AWS","Microsoft Azure","Google Cloud","Hetzner","Sonstige"]},{"key":"region","label":"Region / Datacenter","type":"text","required":false,"placeholder":"z.B. eu-central-1"},{"key":"tenant_id","label":"Tenant / Account-ID","type":"text","required":false,"placeholder":"z.B. 1234-5678-9012"},{"key":"service_tier","label":"Service-Plan / Tier","type":"text","required":false,"placeholder":"z.B. Business Standard"}]');

IF NOT EXISTS (SELECT 1 FROM [cmdb_type_templates] WHERE [ci_type] = 'database')
    INSERT INTO [cmdb_type_templates] ([ci_type], [schema_definition])
    VALUES ('database', N'[{"key":"engine","label":"DB-Engine","type":"select","required":true,"options":["MySQL","PostgreSQL","Microsoft SQL Server","Oracle","MongoDB","Redis"]},{"key":"version","label":"Engine-Version","type":"text","required":false,"placeholder":"z.B. 8.0.35"},{"key":"port","label":"Port","type":"number","required":false,"placeholder":"3306"},{"key":"backup_retention_days","label":"Backup-Vorhaltezeit (Tage)","type":"number","required":false,"placeholder":"30"}]');
