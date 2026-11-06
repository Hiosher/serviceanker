-- ============================================================================
-- Migration: 051_create_category_management_and_service_center_mapping.sql (SQL Server)
-- Feature: F-044 - Zentrales Kategorien-Management & n:m Service-Center-Zuordnung
-- ============================================================================

-- 1. Tabelle: ticket_categories
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'ticket_categories')
BEGIN
    CREATE TABLE [ticket_categories] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [name] NVARCHAR(100) NOT NULL,
        [slug] NVARCHAR(100) NOT NULL UNIQUE,
        [description] NVARCHAR(255) NULL,
        [icon] NVARCHAR(50) NOT NULL DEFAULT 'folder',
        [color] NVARCHAR(20) NOT NULL DEFAULT 'slate',
        [is_global] TINYINT NOT NULL DEFAULT 0,
        [applies_to_tickets] TINYINT NOT NULL DEFAULT 1,
        [applies_to_kb] TINYINT NOT NULL DEFAULT 1,
        [is_active] TINYINT NOT NULL DEFAULT 1,
        [sort_order] INT NOT NULL DEFAULT 0,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME()
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_cat_active_sort' AND object_id = OBJECT_ID('ticket_categories'))
BEGIN
    CREATE INDEX [idx_cat_active_sort] ON [ticket_categories] ([is_active], [sort_order], [name]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_cat_global' AND object_id = OBJECT_ID('ticket_categories'))
BEGIN
    CREATE INDEX [idx_cat_global] ON [ticket_categories] ([is_global]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_cat_scopes' AND object_id = OBJECT_ID('ticket_categories'))
BEGIN
    CREATE INDEX [idx_cat_scopes] ON [ticket_categories] ([applies_to_tickets], [applies_to_kb]);
END;

-- 2. Tabelle: category_service_centers
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'category_service_centers')
BEGIN
    CREATE TABLE [category_service_centers] (
        [category_id] INT NOT NULL,
        [service_center_id] INT NOT NULL,
        [assigned_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        PRIMARY KEY ([category_id], [service_center_id]),
        CONSTRAINT [fk_csc_cat] FOREIGN KEY ([category_id]) REFERENCES [ticket_categories] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_csc_sc] FOREIGN KEY ([service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE CASCADE
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_csc_sc' AND object_id = OBJECT_ID('category_service_centers'))
BEGIN
    CREATE INDEX [idx_csc_sc] ON [category_service_centers] ([service_center_id]);
END;

-- 3. Standard-Kategorien initial anlegen
SET IDENTITY_INSERT [ticket_categories] ON;

MERGE [ticket_categories] AS target
USING (VALUES
    (1,  N'Allgemeine Anfrage',            N'general',                N'Allgemeine Rückfragen und Auskünfte',                       N'help-circle',    N'slate',  1, 1, 1, 1, 10),
    (2,  N'Feedback & Beschwerde',         N'feedback',               N'Lob, Kritik und Verbesserungsvorschläge',                   N'message-circle', N'slate',  1, 1, 0, 1, 20),
    (3,  N'Hardware & Clients',            N'hardware-clients',       N'Laptops, Monitore, Drucker, Peripherie',                    N'device-laptop',  N'blue',   0, 1, 1, 1, 30),
    (4,  N'Netzwerk & VPN',                N'network-vpn',            N'WLAN, LAN, VPN-Einwahl und Routing',                        N'wifi',           N'cyan',   0, 1, 1, 1, 40),
    (5,  N'Software & Cloud',              N'software-cloud',         N'Office 365, Fachanwendungen, Cloud-Tools',                 N'cloud',          N'indigo', 0, 1, 1, 1, 50),
    (6,  N'Zugriff & Identität',           N'access-identity',        N'Passwort-Reset, Active Directory, Berechtigungen',          N'key',            N'purple', 0, 1, 1, 1, 60),
    (7,  N'E-Mail & Telefonie',            N'mail-telephony',         N'Postfächer, Teams, VoIP-Telefonie',                         N'mail',           N'blue',   0, 1, 1, 1, 70),
    (8,  N'Liegenschaften & Arbeitsplatz', N'facilities-workplace',   N'Räume, Reinigung, Gebäudeinstandhaltung',                   N'building',       N'amber',  0, 1, 1, 1, 80),
    (9,  N'Möblierung & Umzug',            N'furniture-relocation',   N'Schreibtische, Bürostühle, interne Büroumzüge',             N'truck',          N'orange', 0, 1, 0, 1, 90),
    (10, N'Schließanlage & Schlüssel',     N'locks-keys',             N'Transponder, Schlüsselkarten, Büroschlüssel',               N'lock',           N'amber',  0, 1, 1, 1, 100),
    (11, N'Beschaffung & Büromaterial',    N'procurement-supplies',   N'Verbrauchsmaterial, Büromaterial, Vorbestellungen',         N'shopping-cart',  N'yellow', 0, 1, 0, 1, 110),
    (12, N'Gehaltsabrechnung & Benefits',  N'payroll-benefits',       N'Fragen zur Entgeltabrechnung, Zuschüsse, Jobticket',        N'credit-card',    N'emerald',0, 1, 1, 1, 120),
    (13, N'Urlaub & Abwesenheiten',        N'leave-absences',         N'Erholungsurlaub, Sonderurlaub, Zeitausgleich',              N'calendar',       N'green',  0, 1, 1, 1, 130),
    (14, N'Vertrag & Bescheinigungen',     N'contract-certificates',  N'Arbeitsverträge, Arbeitszeugnisse, Mitarbeiterbescheinigung',N'file-text',     N'teal',   0, 1, 1, 1, 140),
    (15, N'Personalentwicklung & Schulung',N'development-training',   N'Weiterbildungen, Seminare, Zertifizierungen',               N'school',         N'emerald',0, 1, 1, 1, 150)
) AS source ([id], [name], [slug], [description], [icon], [color], [is_global], [applies_to_tickets], [applies_to_kb], [is_active], [sort_order])
ON target.[id] = source.[id]
WHEN MATCHED THEN
    UPDATE SET
        target.[name] = source.[name],
        target.[description] = source.[description],
        target.[icon] = source.[icon],
        target.[color] = source.[color],
        target.[is_global] = source.[is_global],
        target.[applies_to_tickets] = source.[applies_to_tickets],
        target.[applies_to_kb] = source.[applies_to_kb],
        target.[sort_order] = source.[sort_order]
WHEN NOT MATCHED THEN
    INSERT ([id], [name], [slug], [description], [icon], [color], [is_global], [applies_to_tickets], [applies_to_kb], [is_active], [sort_order])
    VALUES (source.[id], source.[name], source.[slug], source.[description], source.[icon], source.[color], source.[is_global], source.[applies_to_tickets], source.[applies_to_kb], source.[is_active], source.[sort_order]);

SET IDENTITY_INSERT [ticket_categories] OFF;

-- 4. Standard-Zuordnungen zu Service-Centern (1 = IT, 2 = ORGA, 3 = HR)
MERGE [category_service_centers] AS target
USING (VALUES
    (3, 1), (4, 1), (5, 1), (6, 1), (7, 1),
    (8, 2), (9, 2), (10, 2), (11, 2),
    (12, 3), (13, 3), (14, 3), (15, 3)
) AS source ([category_id], [service_center_id])
ON target.[category_id] = source.[category_id] AND target.[service_center_id] = source.[service_center_id]
WHEN NOT MATCHED THEN
    INSERT ([category_id], [service_center_id]) VALUES (source.[category_id], source.[service_center_id]);

-- 5. RBAC-Berechtigungen registrieren
MERGE [permissions] AS target
USING (VALUES
    ('category.manage', 'admin', 'Kategorien zentral verwalten, Service-Center zuweisen und sortieren'),
    ('category.view',   'ticket', 'Kategorien und Service-Center-Zuordnungen einsehen')
) AS source ([slug], [module], [description])
ON target.[slug] = source.[slug]
WHEN MATCHED THEN
    UPDATE SET target.[module] = source.[module], target.[description] = source.[description]
WHEN NOT MATCHED THEN
    INSERT ([slug], [module], [description]) VALUES (source.[slug], source.[module], source.[description]);

-- 6. Berechtigungen den Rollen zuweisen
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] IN ('category.manage', 'category.view')
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] IN ('teamlead', 'agent', 'approver', 'revisor') AND p.[slug] = 'category.view'
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

