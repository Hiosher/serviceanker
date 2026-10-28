-- ============================================================================
-- Migration: 039_add_is_sla_enabled_to_service_catalog_items.sql (SQL Server)
-- Feature: F-029 - Optionale Deaktivierung von Fristen (SLA) auf Vorlagen-Ebene
-- ============================================================================

-- 1. Spalte is_sla_enabled in service_catalog_items ergänzen
IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID(N'[service_catalog_items]') AND name = 'is_sla_enabled')
BEGIN
    ALTER TABLE [service_catalog_items] ADD [is_sla_enabled] BIT NOT NULL DEFAULT 1;
END;

-- 2. Spalte is_sla_exempt in tickets ergänzen
IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID(N'[tickets]') AND name = 'is_sla_exempt')
BEGIN
    ALTER TABLE [tickets] ADD [is_sla_exempt] BIT NOT NULL DEFAULT 0;
END;

-- 3. Index für SLA-Monitor & Abfragen
IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_tickets_sla_exempt' AND object_id = OBJECT_ID(N'[tickets]'))
BEGIN
    CREATE INDEX [idx_tickets_sla_exempt] ON [tickets] ([is_sla_exempt], [status]);
END;
