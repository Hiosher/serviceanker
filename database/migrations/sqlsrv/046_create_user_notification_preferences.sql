-- ============================================================================
-- Migration: 046_create_user_notification_preferences.sql (SQL Server)
-- Feature: F-038 - Modulare Benachrichtigungs-Präferenzen (Modular Notification Preferences)
-- ============================================================================

-- 1. Tabelle für benutzerspezifische Benachrichtigungs-Präferenzen
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'user_notification_preferences')
BEGIN
    CREATE TABLE [user_notification_preferences] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [user_id] INT NOT NULL,
        [event_key] NVARCHAR(64) NOT NULL,
        [email_enabled] TINYINT NOT NULL DEFAULT 1,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [uniq_user_event] UNIQUE ([user_id], [event_key]),
        CONSTRAINT [fk_unp_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id]) ON DELETE CASCADE ON UPDATE CASCADE
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_unp_user' AND object_id = OBJECT_ID('user_notification_preferences'))
BEGIN
    CREATE INDEX [idx_unp_user] ON [user_notification_preferences] ([user_id]);
END;

-- 2. RBAC-Berechtigung für Benachrichtigungs-Verwaltung registrieren
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'user.notifications.manage')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES
    ('user.notifications.manage', 'admin', 'Eigene E-Mail-Benachrichtigungs-Präferenzen modular konfigurieren und Presets anwenden');
END;

-- 3. Berechtigung allen ITIL-Standardrollen zuweisen
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE p.[slug] = 'user.notifications.manage'
  AND r.[slug] IN ('admin', 'teamlead', 'agent', 'approver', 'requester', 'revisor')
  AND NOT EXISTS (
      SELECT 1 FROM [role_permissions] rp
      WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
  );
