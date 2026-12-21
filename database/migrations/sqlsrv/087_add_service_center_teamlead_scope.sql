-- ============================================================================
-- Migration: 087_add_service_center_teamlead_scope.sql (MS SQL Server 2017+)
-- Beschreibung: Service-Center-gebundene Teamlead-Steuerung (member_role)
--               für direkte Zuordnungen, SC-Gruppen und LDAP-Mappings (F-095)
-- ============================================================================

-- 1. service_center_users.member_role ('agent' | 'lead')
IF COL_LENGTH('service_center_users', 'member_role') IS NULL
BEGIN
    ALTER TABLE [service_center_users]
        ADD [member_role] NVARCHAR(20) NOT NULL CONSTRAINT [DF_scu_member_role] DEFAULT 'agent';
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE name = 'idx_scu_center_role' AND object_id = OBJECT_ID(N'[service_center_users]')
)
BEGIN
    CREATE INDEX [idx_scu_center_role] ON [service_center_users] ([service_center_id], [member_role]);
END;

-- 2. service_center_groups.member_role ('agent' | 'lead')
IF COL_LENGTH('service_center_groups', 'member_role') IS NULL
BEGIN
    ALTER TABLE [service_center_groups]
        ADD [member_role] NVARCHAR(20) NOT NULL CONSTRAINT [DF_scg_member_role] DEFAULT 'agent';
END;

IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE name = 'idx_scg_center_role' AND object_id = OBJECT_ID(N'[service_center_groups]')
)
BEGIN
    CREATE INDEX [idx_scg_center_role] ON [service_center_groups] ([service_center_id], [member_role]);
END;

-- 3. ldap_group_mappings.target_member_role ('agent' | 'lead')
IF COL_LENGTH('ldap_group_mappings', 'target_member_role') IS NULL
BEGIN
    ALTER TABLE [ldap_group_mappings]
        ADD [target_member_role] NVARCHAR(20) NOT NULL CONSTRAINT [DF_lgm_target_member_role] DEFAULT 'agent';
END;

-- 4. Idempotente Bestandsdaten-Migration (Zero-Breakage Upgrade)
UPDATE scu
SET scu.[member_role] = 'lead'
FROM [service_center_users] scu
INNER JOIN [users] u ON u.[id] = scu.[user_id]
INNER JOIN [roles] r ON r.[id] = u.[role_id]
WHERE scu.[member_role] = 'agent'
  AND (r.[slug] = 'teamlead' OR r.[base_role] = 'teamlead');

UPDATE lgm
SET lgm.[target_member_role] = 'lead'
FROM [ldap_group_mappings] lgm
INNER JOIN [roles] r ON r.[id] = lgm.[target_role_id]
WHERE lgm.[target_service_center_id] IS NOT NULL
  AND lgm.[target_member_role] = 'agent'
  AND (r.[slug] = 'teamlead' OR r.[base_role] = 'teamlead');
