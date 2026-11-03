-- ============================================================================
-- Migration: 048_create_user_quick_links.sql (SQL Server)
-- Feature: F-040 - Topbar-Ergonomie: Benutzerdefinierte Schnellzugriffe & Globale Suche
-- ============================================================================

-- 1. Tabelle für benutzerspezifische Schnellzugriffe (Quick-Links / Pins) in der Topbar
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'user_quick_links')
BEGIN
    CREATE TABLE [user_quick_links] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [user_id] INT NOT NULL,
        [title] NVARCHAR(60) NOT NULL,
        [url] NVARCHAR(255) NOT NULL,
        [icon] NVARCHAR(40) NOT NULL DEFAULT 'bookmark',
        [sort_order] INT NOT NULL DEFAULT 0,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_uql_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id]) ON DELETE CASCADE ON UPDATE CASCADE
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_uql_user_sort' AND object_id = OBJECT_ID('user_quick_links'))
BEGIN
    CREATE INDEX [idx_uql_user_sort] ON [user_quick_links] ([user_id], [sort_order]);
END;

-- 2. RBAC-Berechtigungen für Schnellzugriffe und globale Suche registrieren
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'user.quick_links.manage')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES
    ('user.quick_links.manage', 'admin', 'Eigene Topbar-Schnellzugriffe anlegen, sortieren und verwalten');
END;

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'search.global')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description]) VALUES
    ('search.global', 'admin', 'Modulübergreifende Globale Suche in der Topbar nutzen');
END;

-- 3. Berechtigungen allen ITIL-Standardrollen zuweisen
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE p.[slug] IN ('user.quick_links.manage', 'search.global')
  AND r.[slug] IN ('admin', 'teamlead', 'agent', 'approver', 'requester', 'revisor')
  AND NOT EXISTS (
      SELECT 1 FROM [role_permissions] rp
      WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
  );

