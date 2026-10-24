-- ============================================================================
-- Migration: 027_create_import_export_module.sql (SQL Server)
-- Feature: 017 - Konfigurierbares Import- & Export-Modul (F-017)
-- ============================================================================

IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='import_export_templates' AND xtype='U')
CREATE TABLE [import_export_templates] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [name] NVARCHAR(150) NOT NULL,
    [type] NVARCHAR(10) NOT NULL,
    [domain] NVARCHAR(64) NOT NULL,
    [entity_type] NVARCHAR(64) NOT NULL,
    [format] NVARCHAR(10) NOT NULL DEFAULT 'csv',
    [matching_key] NVARCHAR(64) NULL,
    [field_mappings] NVARCHAR(MAX) NOT NULL,
    [filter_criteria] NVARCHAR(MAX) NULL,
    [description] NVARCHAR(255) NULL,
    [created_by] INT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    CONSTRAINT [fk_iet_created_by] FOREIGN KEY ([created_by]) REFERENCES [users] ([id]) ON DELETE SET NULL
);

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name='idx_iet_domain_type' AND object_id = OBJECT_ID('import_export_templates'))
CREATE INDEX [idx_iet_domain_type] ON [import_export_templates] ([domain], [type]);

IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='import_jobs' AND xtype='U')
CREATE TABLE [import_jobs] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [template_id] INT NULL,
    [domain] NVARCHAR(64) NOT NULL,
    [entity_type] NVARCHAR(64) NOT NULL,
    [mode] NVARCHAR(20) NOT NULL DEFAULT 'upsert',
    [transaction_mode] NVARCHAR(30) NOT NULL DEFAULT 'rollback_on_error',
    [status] NVARCHAR(20) NOT NULL DEFAULT 'previewed',
    [source_filename] NVARCHAR(255) NOT NULL,
    [stored_filepath] NVARCHAR(255) NOT NULL,
    [file_hash_sha256] CHAR(64) NOT NULL,
    [total_rows] INT NOT NULL DEFAULT 0,
    [inserted_rows] INT NOT NULL DEFAULT 0,
    [updated_rows] INT NOT NULL DEFAULT 0,
    [skipped_rows] INT NOT NULL DEFAULT 0,
    [failed_rows] INT NOT NULL DEFAULT 0,
    [error_summary] NVARCHAR(MAX) NULL,
    [error_filepath] NVARCHAR(255) NULL,
    [user_id] INT NOT NULL,
    [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
    [completed_at] DATETIME2 NULL,
    CONSTRAINT [fk_ij_template] FOREIGN KEY ([template_id]) REFERENCES [import_export_templates] ([id]) ON DELETE SET NULL,
    CONSTRAINT [fk_ij_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id]) ON DELETE NO ACTION
);

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name='idx_ij_domain_status' AND object_id = OBJECT_ID('import_jobs'))
CREATE INDEX [idx_ij_domain_status] ON [import_jobs] ([domain], [status]);

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name='idx_ij_created_at' AND object_id = OBJECT_ID('import_jobs'))
CREATE INDEX [idx_ij_created_at] ON [import_jobs] ([created_at]);
