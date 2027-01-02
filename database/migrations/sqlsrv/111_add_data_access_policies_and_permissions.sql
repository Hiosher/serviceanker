-- ============================================================================
-- Migration 111 (MS SQL Server): Granulare Zielobjekt-Berechtigungen & Domain-RBAC für /data (F-134)
-- ============================================================================

IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='data_access_policies' AND xtype='U')
CREATE TABLE [data_access_policies] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [role_id] INT NOT NULL,
    [domain] NVARCHAR(64) NOT NULL,
    [entity_type] NVARCHAR(64) NOT NULL,
    [can_import] BIT NOT NULL DEFAULT 0,
    [can_export] BIT NOT NULL DEFAULT 0,
    [can_manage_templates] BIT NOT NULL DEFAULT 0,
    [updated_by] INT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    CONSTRAINT [uq_dap_role_domain_entity] UNIQUE ([role_id], [domain], [entity_type]),
    CONSTRAINT [fk_dap_role] FOREIGN KEY ([role_id]) REFERENCES [roles] ([id]) ON DELETE CASCADE,
    CONSTRAINT [fk_dap_updated_by] FOREIGN KEY ([updated_by]) REFERENCES [users] ([id]) ON DELETE NO ACTION
);

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name='idx_dap_domain_entity' AND object_id = OBJECT_ID('data_access_policies'))
CREATE INDEX [idx_dap_domain_entity] ON [data_access_policies] ([domain], [entity_type]);

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'data.policies.manage')
    INSERT INTO [permissions] ([slug], [module], [description], [requires_dual_control])
    VALUES ('data.policies.manage', 'data', N'Granulare Zielobjekt-Berechtigungsmatrix fuer Import, Export und Vorlagen je Rolle verwalten', 1);

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'data.locations.import')
    INSERT INTO [permissions] ([slug], [module], [description], [requires_dual_control])
    VALUES ('data.locations.import', 'data', N'Hierarchische Standorte, Gebaeude, Etagen und Raeume importieren', 0);

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'data.locations.export')
    INSERT INTO [permissions] ([slug], [module], [description], [requires_dual_control])
    VALUES ('data.locations.export', 'data', N'Hierarchische Standorte, Gebaeude, Etagen und Raeume exportieren', 0);

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'data.contracts.import')
    INSERT INTO [permissions] ([slug], [module], [description], [requires_dual_control])
    VALUES ('data.contracts.import', 'data', N'Vertraege und Software-Lizenzen importieren', 0);

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'data.contracts.export')
    INSERT INTO [permissions] ([slug], [module], [description], [requires_dual_control])
    VALUES ('data.contracts.export', 'data', N'Vertraege und Software-Lizenzen exportieren', 0);

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'data.users.import')
    INSERT INTO [permissions] ([slug], [module], [description], [requires_dual_control])
    VALUES ('data.users.import', 'data', N'Benutzer-Stammdaten und benutzerdefinierte Gruppen importieren (ohne 4AP-Eskalation)', 1);

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'data.users.export')
    INSERT INTO [permissions] ([slug], [module], [description], [requires_dual_control])
    VALUES ('data.users.export', 'data', N'Benutzer-Stammdaten und benutzerdefinierte Gruppen exportieren (ohne Zugangsdaten)', 0);

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'data.knowledge.import')
    INSERT INTO [permissions] ([slug], [module], [description], [requires_dual_control])
    VALUES ('data.knowledge.import', 'data', N'Wissensdatenbank-Artikel importieren', 0);

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'data.knowledge.export')
    INSERT INTO [permissions] ([slug], [module], [description], [requires_dual_control])
    VALUES ('data.knowledge.export', 'data', N'Wissensdatenbank-Artikel exportieren', 0);

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'data.service_desk.import')
    INSERT INTO [permissions] ([slug], [module], [description], [requires_dual_control])
    VALUES ('data.service_desk.import', 'data', N'Service-Desk-Stammdaten (Kategorien, Textbausteine, Service-Center) importieren', 0);

IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'data.service_desk.export')
    INSERT INTO [permissions] ([slug], [module], [description], [requires_dual_control])
    VALUES ('data.service_desk.export', 'data', N'Service-Desk-Stammdaten (Kategorien, Textbausteine, Service-Center) exportieren', 0);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
INNER JOIN [permissions] p ON p.[slug] IN (
    'data.policies.manage',
    'data.locations.import', 'data.locations.export',
    'data.contracts.import', 'data.contracts.export',
    'data.users.import', 'data.users.export',
    'data.knowledge.import', 'data.knowledge.export',
    'data.service_desk.import', 'data.service_desk.export'
)
WHERE r.[slug] = 'admin'
  AND NOT EXISTS (
      SELECT 1 FROM [role_permissions] rp
      WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
  );

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
INNER JOIN [permissions] p ON p.[slug] IN (
    'data.locations.export',
    'data.contracts.export',
    'data.knowledge.export'
)
WHERE r.[slug] = 'teamlead'
  AND NOT EXISTS (
      SELECT 1 FROM [role_permissions] rp
      WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
  );

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
INNER JOIN [permissions] p ON p.[slug] IN (
    'data.locations.import', 'data.locations.export',
    'data.contracts.import', 'data.contracts.export'
)
WHERE r.[slug] = 'asset_manager'
  AND NOT EXISTS (
      SELECT 1 FROM [role_permissions] rp
      WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
  );
