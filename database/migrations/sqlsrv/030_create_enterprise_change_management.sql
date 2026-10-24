-- ============================================================================
-- Migration: 030_create_enterprise_change_management.sql (SQL Server)
-- Feature: 018 - Vollwertiges Change Management (Change Enablement):
--          Change-Arten, Ausbringungstypen, Individuelle Change-Vorlagen & Change-Kalender
-- ============================================================================

IF OBJECT_ID(N'change_deployment_types', N'U') IS NULL
BEGIN
    CREATE TABLE [change_deployment_types] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [slug] NVARCHAR(60) NOT NULL UNIQUE,
        [name] NVARCHAR(120) NOT NULL,
        [description] NVARCHAR(MAX) NULL,
        [icon] NVARCHAR(50) NOT NULL DEFAULT 'layers',
        [default_risk_level] NVARCHAR(30) NOT NULL DEFAULT 'medium',
        [requires_cab_by_default] TINYINT NOT NULL DEFAULT 0,
        [sort_order] INT NOT NULL DEFAULT 100,
        [is_active] TINYINT NOT NULL DEFAULT 1,
        [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
        [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX [idx_cdt_active_sort] ([is_active], [sort_order])
    );
END

IF COL_LENGTH('service_catalog_items', 'default_change_category') IS NULL
BEGIN
    ALTER TABLE [service_catalog_items] ADD [default_change_category] NVARCHAR(30) NULL DEFAULT NULL;
    ALTER TABLE [service_catalog_items] ADD [default_target_type] NVARCHAR(30) NULL DEFAULT NULL;
    ALTER TABLE [service_catalog_items] ADD [default_deployment_type_id] INT NULL DEFAULT NULL;
    ALTER TABLE [service_catalog_items] ADD [default_risk_level] NVARCHAR(30) NULL DEFAULT NULL;
    ALTER TABLE [service_catalog_items] ADD [default_rollback_template] NVARCHAR(MAX) NULL DEFAULT NULL;
    ALTER TABLE [service_catalog_items] ADD [default_test_plan_template] NVARCHAR(MAX) NULL DEFAULT NULL;
END

IF OBJECT_ID(N'change_request_details', N'U') IS NULL
BEGIN
    CREATE TABLE [change_request_details] (
        [ticket_id] INT NOT NULL PRIMARY KEY,
        [change_category] NVARCHAR(30) NOT NULL DEFAULT 'update',
        [target_type] NVARCHAR(30) NOT NULL DEFAULT 'cmdb_assets',
        [deployment_type_id] INT NULL DEFAULT NULL,
        [risk_level] NVARCHAR(30) NOT NULL DEFAULT 'medium',
        [change_phase] NVARCHAR(30) NOT NULL DEFAULT 'submitted',
        [is_emergency_fast_track] TINYINT NOT NULL DEFAULT 0,
        [emergency_justification] NVARCHAR(MAX) NULL DEFAULT NULL,
        [planned_start_at] DATETIME2 NOT NULL,
        [planned_end_at] DATETIME2 NOT NULL,
        [actual_start_at] DATETIME2 NULL DEFAULT NULL,
        [actual_end_at] DATETIME2 NULL DEFAULT NULL,
        [requires_downtime] TINYINT NOT NULL DEFAULT 0,
        [estimated_downtime_minutes] INT NOT NULL DEFAULT 0,
        [implementation_plan] NVARCHAR(MAX) NOT NULL,
        [rollback_plan] NVARCHAR(MAX) NOT NULL,
        [test_plan] NVARCHAR(MAX) NULL DEFAULT NULL,
        [communication_plan] NVARCHAR(MAX) NULL DEFAULT NULL,
        [publish_maintenance_window] TINYINT NOT NULL DEFAULT 0,
        [monitored_service_id] INT NULL DEFAULT NULL,
        [broadcast_id] INT NULL DEFAULT NULL,
        [related_problem_ticket_id] INT NULL DEFAULT NULL,
        [related_known_error_id] INT NULL DEFAULT NULL,
        [pir_summary] NVARCHAR(MAX) NULL DEFAULT NULL,
        [outcome] NVARCHAR(30) NULL DEFAULT NULL,
        [pir_completed_by_user_id] INT NULL DEFAULT NULL,
        [pir_completed_at] DATETIME2 NULL DEFAULT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
        [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX [idx_crd_category] ([change_category]),
        INDEX [idx_crd_phase] ([change_phase]),
        INDEX [idx_crd_window] ([planned_start_at], [planned_end_at]),
        INDEX [idx_crd_deployment] ([deployment_type_id]),
        CONSTRAINT [fk_crd_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT [fk_crd_deployment_type] FOREIGN KEY ([deployment_type_id]) REFERENCES [change_deployment_types] ([id]) ON DELETE SET NULL,
        CONSTRAINT [fk_crd_monitored_service] FOREIGN KEY ([monitored_service_id]) REFERENCES [monitored_services] ([id]) ON DELETE SET NULL,
        CONSTRAINT [fk_crd_broadcast] FOREIGN KEY ([broadcast_id]) REFERENCES [service_incidents_broadcasts] ([id]) ON DELETE SET NULL,
        CONSTRAINT [fk_crd_problem_ticket] FOREIGN KEY ([related_problem_ticket_id]) REFERENCES [tickets] ([id]) ON DELETE NO ACTION,
        CONSTRAINT [fk_crd_known_error] FOREIGN KEY ([related_known_error_id]) REFERENCES [known_errors] ([id]) ON DELETE SET NULL,
        CONSTRAINT [fk_crd_pir_user] FOREIGN KEY ([pir_completed_by_user_id]) REFERENCES [users] ([id]) ON DELETE SET NULL
    );
END
