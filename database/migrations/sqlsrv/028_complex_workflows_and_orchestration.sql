-- ============================================================================
-- Migration: 028_complex_workflows_and_orchestration.sql (SQL Server)
-- Feature: 015 Phase 2 - Komplexe, parallele DAG-Workflows & Orchestrierung
-- ============================================================================

IF OBJECT_ID(N'ticket_workflow_steps', N'U') IS NULL
BEGIN
    CREATE TABLE [ticket_workflow_steps] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [ticket_id] INT NOT NULL,
        [step_key] NVARCHAR(50) NOT NULL,
        [name] NVARCHAR(150) NOT NULL,
        [step_type] NVARCHAR(30) NOT NULL DEFAULT 'approval',
        [status] NVARCHAR(30) NOT NULL DEFAULT 'waiting',
        [depends_on] NVARCHAR(MAX) NULL,
        [is_visible_to_requester] BIT NOT NULL DEFAULT 1,
        [config] NVARCHAR(MAX) NULL,
        [linked_entity_type] NVARCHAR(50) NULL,
        [linked_entity_id] INT NULL,
        [error_message] NVARCHAR(MAX) NULL,
        [completed_at] DATETIME2 NULL DEFAULT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
        [updated_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX [idx_wf_step_ticket] ([ticket_id]),
        INDEX [idx_wf_step_status] ([status]),
        INDEX [idx_wf_step_key] ([ticket_id], [step_key]),
        INDEX [idx_wf_step_linked] ([linked_entity_type], [linked_entity_id]),
        CONSTRAINT [fk_wf_step_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE CASCADE ON UPDATE CASCADE
    );
END
