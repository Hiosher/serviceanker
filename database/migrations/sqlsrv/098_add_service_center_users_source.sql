-- ============================================================================
-- Migration: 098_add_service_center_users_source.sql (MS SQL Server 2017+)
-- Sicherheitshärtung (SA-C01): Herkunftskennzeichnung (`manual` | `ldap` | `scim`)
-- für Service-Center-Mitgliedschaften zur fail-closed Gruppenentzugs-Synchronisation
-- ============================================================================

IF COL_LENGTH('service_center_users', 'source') IS NULL
BEGIN
    ALTER TABLE [service_center_users]
        ADD [source] NVARCHAR(20) NOT NULL CONSTRAINT [DF_service_center_users_source] DEFAULT 'manual';
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE name = 'idx_scu_user_source'
      AND object_id = OBJECT_ID('service_center_users')
)
BEGIN
    CREATE INDEX [idx_scu_user_source]
        ON [service_center_users] ([user_id], [source]);
END;
