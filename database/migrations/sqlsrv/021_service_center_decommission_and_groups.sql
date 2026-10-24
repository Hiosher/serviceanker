-- ============================================================================
-- Migration: 021_service_center_decommission_and_groups.sql
-- Beschreibung: Außerbetriebnahme von Service-Centern und Unterstützung von
--               LDAP-Gruppen sowie benutzerdefinierten Gruppen als Bearbeiter
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Erweiterung Tabelle service_centers: Felder für Außerbetriebnahme
-- ----------------------------------------------------------------------------
SET @col_decom_at_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_centers'
      AND column_name = 'decommissioned_at'
);
SET @sql_col_decom_at = IF(
    @col_decom_at_exists = 0,
    'ALTER TABLE [service_centers]
        ADD COLUMN [decommissioned_at] DATETIME2 NULL DEFAULT NULL COMMENT \'Zeitpunkt der Außerbetriebnahme\' AFTER [is_active],
        ADD COLUMN [decommissioned_by_user_id] INT NULL DEFAULT NULL COMMENT \'Benutzer, der die Außerbetriebnahme veranlasst hat\' AFTER [decommissioned_at],
        ADD COLUMN [decommission_reason] NVARCHAR(255) NULL DEFAULT NULL COMMENT \'Fachliche Begründung der Außerbetriebnahme\' AFTER [decommissioned_by_user_id],
        ADD INDEX [idx_sc_decommissioned] ([decommissioned_at]),
        ADD CONSTRAINT [fk_sc_decommissioned_by] FOREIGN KEY ([decommissioned_by_user_id]) REFERENCES [users] ([id]) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_decom_at FROM @sql_col_decom_at;
EXECUTE stmt_decom_at;
DEALLOCATE PREPARE stmt_decom_at;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: custom_groups (Benutzerdefinierte Gruppen / Teams)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[custom_groups]', N'U') IS NULL
CREATE TABLE [custom_groups] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [slug] NVARCHAR(50) NOT NULL UNIQUE ,
    [name] NVARCHAR(100) NOT NULL ,
    [description] NVARCHAR(255) NULL,
    [is_active] TINYINT(1) NOT NULL DEFAULT 1,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    INDEX [idx_cg_active] ([is_active])
) ;

-- ----------------------------------------------------------------------------
-- 3. Tabelle: custom_group_members (Mitgliederzuordnung für benutzerdefinierte Gruppen)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[custom_group_members]', N'U') IS NULL
CREATE TABLE [custom_group_members] (
    [group_id] INT NOT NULL,
    [user_id] INT NOT NULL,
    [assigned_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY ([group_id], [user_id]),
    INDEX [idx_cgm_user] ([user_id]),
    CONSTRAINT [fk_cgm_group] FOREIGN KEY ([group_id]) REFERENCES [custom_groups] ([id]) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT [fk_cgm_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id]) ON DELETE CASCADE ON UPDATE CASCADE
) ;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: service_center_groups (Gruppenzuweisungen als Bearbeiter für Service-Center)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[service_center_groups]', N'U') IS NULL
CREATE TABLE [service_center_groups] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [service_center_id] INT NOT NULL,
    [group_type] NVARCHAR(20) NOT NULL ,
    [custom_group_id] INT NULL ,
    [ldap_group_name] NVARCHAR(150) NULL ,
    [ldap_group_dn] NVARCHAR(255) NULL ,
    [assigned_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX [idx_scg_center_type] ([service_center_id], [group_type]),
    INDEX [idx_scg_ldap_name] ([ldap_group_name]),
    UNIQUE KEY [uniq_sc_custom_grp] ([service_center_id], [custom_group_id]),
    UNIQUE KEY [uniq_sc_ldap_grp] ([service_center_id], [ldap_group_name]),
    CONSTRAINT [fk_scg_center] FOREIGN KEY ([service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT [fk_scg_custom_group] FOREIGN KEY ([custom_group_id]) REFERENCES [custom_groups] ([id]) ON DELETE CASCADE ON UPDATE CASCADE
) ;

-- ----------------------------------------------------------------------------
-- 5. Standard-Gruppen anlegen (Initial-Seeding)
-- ----------------------------------------------------------------------------
INSERT INTO [custom_groups] ([id], [slug], [name], [description], [is_active])
VALUES
    (1, '1st-level-support', '1st-Level Support', 'Allgemeine Störungsannahme und Erstanalyse', 1),
    (2, 'workplace-infrastructure', 'Workplace & IT-Betrieb', 'Arbeitsplatzsysteme, Hardware und Plattforminfrastruktur', 1),
    (3, 'hr-operations', 'HR Operations', 'Personalbetreuung, Arbeitsverträge und Gehaltswesen', 1)
ON DUPLICATE KEY UPDATE
    [slug] = VALUES([slug]),
    [name] = VALUES([name]),
    [description] = VALUES([description]),
    [is_active] = VALUES([is_active]);

-- Mitglieder aus bestehenden Agents den Gruppen zuordnen
INSERT IGNORE INTO [custom_group_members] ([group_id], [user_id])
SELECT 1, u.[id]
FROM [users] u
JOIN [roles] r ON r.[id] = u.[role_id]
WHERE r.[slug] IN ('agent', 'teamlead');

-- Standard-Gruppen den Service-Centern zuweisen:
-- IT (1) erhält 1st-Level Support (Custom 1) und Workplace (Custom 2)
-- HR (3) erhält HR Operations (Custom 3)
INSERT IGNORE INTO [service_center_groups] ([service_center_id], [group_type], [custom_group_id], [ldap_group_name])
VALUES
    (1, 'custom', 1, NULL),
    (1, 'custom', 2, NULL),
    (1, 'ldap', NULL, 'SG_IT_Support'),
    (3, 'custom', 3, NULL),
    (3, 'ldap', NULL, 'SG_HR_Specialists');

