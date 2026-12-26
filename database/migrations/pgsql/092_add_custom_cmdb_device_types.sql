-- ============================================================================
-- Migration: 092_add_custom_cmdb_device_types.sql (PostgreSQL 14+)
-- Beschreibung: Benutzerdefinierte CMDB-Gerätetypen (Anzeigename, Symbol,
--               Systemtyp-Kennzeichnung) in cmdb_type_templates (F-109)
-- ============================================================================

-- 1. Erweiterung: cmdb_type_templates um Metadaten für eigene Gerätetypen
ALTER TABLE "cmdb_type_templates"
    ADD COLUMN IF NOT EXISTS "label" VARCHAR(100) NULL DEFAULT NULL;

ALTER TABLE "cmdb_type_templates"
    ADD COLUMN IF NOT EXISTS "icon" VARCHAR(40) NULL DEFAULT NULL;

ALTER TABLE "cmdb_type_templates"
    ADD COLUMN IF NOT EXISTS "is_system" SMALLINT NOT NULL DEFAULT 0;

-- 2. Bestehende 6 Standard-Gerätetypen als geschützte Systemtypen markieren
UPDATE "cmdb_type_templates"
SET "is_system" = 1
WHERE "ci_type" IN ('server', 'workstation', 'network', 'software', 'cloud_service', 'database');
