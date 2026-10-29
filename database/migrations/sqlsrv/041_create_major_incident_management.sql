-- ============================================================================
-- Migration: 041_create_major_incident_management.sql (SQL Server)
-- Feature: F-033 - Major Incident Management (MIM) & Live-War-Room
-- ============================================================================

-- 1. Tabelle für Major Incidents
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'major_incidents')
BEGIN
    CREATE TABLE [major_incidents] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [ticket_id] INT NOT NULL UNIQUE,
        [commander_user_id] INT NOT NULL,
        [bridge_url] NVARCHAR(255) NULL,
        [business_impact] NVARCHAR(MAX) NOT NULL,
        [current_status] NVARCHAR(32) NOT NULL DEFAULT 'active',
        [started_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [mitigated_at] DATETIME2 NULL,
        [resolved_at] DATETIME2 NULL,
        [next_broadcast_due_at] DATETIME2 NULL,
        [pir_summary] NVARCHAR(MAX) NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_mi_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]),
        CONSTRAINT [fk_mi_commander] FOREIGN KEY ([commander_user_id]) REFERENCES [users] ([id])
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_mi_status' AND object_id = OBJECT_ID(N'[major_incidents]'))
BEGIN
    CREATE INDEX [idx_mi_status] ON [major_incidents] ([current_status]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_mi_started_at' AND object_id = OBJECT_ID(N'[major_incidents]'))
BEGIN
    CREATE INDEX [idx_mi_started_at] ON [major_incidents] ([started_at]);
END;

-- 2. Tabelle für beteiligte Swarm-Mitglieder
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'major_incident_responders')
BEGIN
    CREATE TABLE [major_incident_responders] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [major_incident_id] INT NOT NULL,
        [user_id] INT NOT NULL,
        [role_in_incident] NVARCHAR(64) NOT NULL DEFAULT 'tech_lead',
        [joined_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_mir_mi] FOREIGN KEY ([major_incident_id]) REFERENCES [major_incidents] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_mir_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id]) ON DELETE CASCADE,
        CONSTRAINT [uk_mi_responder] UNIQUE ([major_incident_id], [user_id])
    );
END;

-- 3. Tabelle für die Krisen-Timeline
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'major_incident_timeline')
BEGIN
    CREATE TABLE [major_incident_timeline] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [major_incident_id] INT NOT NULL,
        [user_id] INT NOT NULL,
        [event_type] NVARCHAR(32) NOT NULL DEFAULT 'status_update',
        [message] NVARCHAR(MAX) NOT NULL,
        [is_pinned] TINYINT NOT NULL DEFAULT 0,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_mit_mi] FOREIGN KEY ([major_incident_id]) REFERENCES [major_incidents] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_mit_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id])
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_mit_mi' AND object_id = OBJECT_ID(N'[major_incident_timeline]'))
BEGIN
    CREATE INDEX [idx_mit_mi] ON [major_incident_timeline] ([major_incident_id]);
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_mit_created_at' AND object_id = OBJECT_ID(N'[major_incident_timeline]'))
BEGIN
    CREATE INDEX [idx_mit_created_at] ON [major_incident_timeline] ([created_at]);
END;

-- 4. Modul-Setting
IF NOT EXISTS (SELECT 1 FROM [system_settings] WHERE [setting_key] = 'module.major_incidents.enabled')
BEGIN
    INSERT INTO [system_settings] ([setting_key], [setting_value], [description])
    VALUES ('module.major_incidents.enabled', '1', 'Major Incident Management & Live-War-Room');
END;

-- 5. Berechtigungen registrieren
MERGE [permissions] AS target
USING (VALUES
    ('major_incident.view', 'major_incidents', 'Major Incidents und War-Rooms einsehen'),
    ('major_incident.declare', 'major_incidents', 'Incidents zu Major Incidents hochstufen'),
    ('major_incident.contribute', 'major_incidents', 'Im War-Room mitwirken und Timeline-Einträge verfassen'),
    ('major_incident.broadcast', 'major_incidents', 'Stakeholder-Broadcasts versenden'),
    ('major_incident.manage', 'major_incidents', 'Major Incident Management und Swarm-Teams koordinieren'),
    ('major_incident.close', 'major_incidents', 'Major Incidents beenden und PIR freigeben')
) AS source ([slug], [module], [description])
ON (target.[slug] = source.[slug])
WHEN MATCHED THEN
    UPDATE SET target.[module] = source.[module], target.[description] = source.[description]
WHEN NOT MATCHED THEN
    INSERT ([slug], [module], [description])
    VALUES (source.[slug], source.[module], source.[description]);

-- 6. Berechtigungen den Rollen zuweisen
-- Admin: Vollzugriff
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'admin' AND p.[slug] IN (
    'major_incident.view', 'major_incident.declare', 'major_incident.contribute',
    'major_incident.broadcast', 'major_incident.manage', 'major_incident.close'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

-- Teamlead: Alle Arbeitsfunktionen
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'teamlead' AND p.[slug] IN (
    'major_incident.view', 'major_incident.declare', 'major_incident.contribute',
    'major_incident.broadcast', 'major_incident.manage', 'major_incident.close'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

-- Agent: War-Room-Teilnahme und Timeline-Beiträge
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'agent' AND p.[slug] IN (
    'major_incident.view', 'major_incident.contribute'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);

-- Revisor: Revisionssicherer Lesezugriff
INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] = 'revisor' AND p.[slug] IN (
    'major_incident.view'
)
AND NOT EXISTS (
    SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
);
