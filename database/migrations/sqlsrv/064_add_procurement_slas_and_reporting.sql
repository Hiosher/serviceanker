-- ============================================================================
-- Migration: 064_add_procurement_slas_and_reporting.sql (SQL Server)
-- Feature: F-053 - Procurement-SLAs, Stakeholder-Zeittracking & Reporting
-- ============================================================================

-- 1. app_procurement_blueprints
IF COL_LENGTH('app_procurement_blueprints', 'target_completion_days') IS NULL
    ALTER TABLE app_procurement_blueprints ADD target_completion_days INT NULL;

IF COL_LENGTH('app_procurement_blueprints', 'sla_profile_id') IS NULL
    ALTER TABLE app_procurement_blueprints ADD sla_profile_id INT NULL;

IF COL_LENGTH('app_procurement_blueprints', 'escalation_config') IS NULL
    ALTER TABLE app_procurement_blueprints ADD escalation_config NVARCHAR(MAX) NULL;

-- 2. app_procurement_requests
IF COL_LENGTH('app_procurement_requests', 'sla_target_days') IS NULL
    ALTER TABLE app_procurement_requests ADD sla_target_days INT NULL;

IF COL_LENGTH('app_procurement_requests', 'sla_due_at') IS NULL
    ALTER TABLE app_procurement_requests ADD sla_due_at DATETIME2 NULL;

IF COL_LENGTH('app_procurement_requests', 'total_applicant_wait_minutes') IS NULL
    ALTER TABLE app_procurement_requests ADD total_applicant_wait_minutes INT NOT NULL DEFAULT 0;

IF COL_LENGTH('app_procurement_requests', 'sla_escalation_level') IS NULL
    ALTER TABLE app_procurement_requests ADD sla_escalation_level INT NOT NULL DEFAULT 0;

IF COL_LENGTH('app_procurement_requests', 'last_sla_escalated_at') IS NULL
    ALTER TABLE app_procurement_requests ADD last_sla_escalated_at DATETIME2 NULL;

-- 3. app_procurement_gate_instances
IF COL_LENGTH('app_procurement_gate_instances', 'target_duration_days') IS NULL
    ALTER TABLE app_procurement_gate_instances ADD target_duration_days INT NULL;

IF COL_LENGTH('app_procurement_gate_instances', 'net_processing_minutes') IS NULL
    ALTER TABLE app_procurement_gate_instances ADD net_processing_minutes INT NOT NULL DEFAULT 0;

IF COL_LENGTH('app_procurement_gate_instances', 'escalation_level') IS NULL
    ALTER TABLE app_procurement_gate_instances ADD escalation_level INT NOT NULL DEFAULT 0;

IF COL_LENGTH('app_procurement_gate_instances', 'last_escalated_at') IS NULL
    ALTER TABLE app_procurement_gate_instances ADD last_escalated_at DATETIME2 NULL;

-- 4. app_procurement_sla_pauses
IF OBJECT_ID('app_procurement_sla_pauses', 'U') IS NULL
BEGIN
    CREATE TABLE app_procurement_sla_pauses (
        id INT IDENTITY(1,1) PRIMARY KEY,
        procurement_id INT NOT NULL,
        gate_instance_id INT NULL,
        pause_reason NVARCHAR(50) NOT NULL,
        clarification_id INT NULL,
        started_at DATETIME2 NOT NULL,
        ended_at DATETIME2 NULL,
        net_paused_minutes INT NOT NULL DEFAULT 0,
        created_at DATETIME2 NOT NULL,
        updated_at DATETIME2 NOT NULL,
        CONSTRAINT fk_proc_pause_req FOREIGN KEY (procurement_id) REFERENCES app_procurement_requests (id) ON DELETE CASCADE,
        CONSTRAINT fk_proc_pause_gate FOREIGN KEY (gate_instance_id) REFERENCES app_procurement_gate_instances (id) ON DELETE NO ACTION
    );
    CREATE INDEX idx_proc_sla_pause ON app_procurement_sla_pauses (procurement_id, gate_instance_id);
END;

-- 5. RBAC Permission procurement.reporting
MERGE [permissions] AS target
USING (VALUES
    ('procurement.reporting', 'app_procurement', 'Beschaffungs- & Prozess-Reporting einsehen, SLA-Kennzahlen analysieren und Exporte durchführen')
) AS source ([slug], [module], [description])
ON target.[slug] = source.[slug]
WHEN MATCHED THEN
    UPDATE SET target.[module] = source.[module], target.[description] = source.[description]
WHEN NOT MATCHED THEN
    INSERT ([slug], [module], [description]) VALUES (source.[slug], source.[module], source.[description]);

INSERT INTO [role_permissions] ([role_id], [permission_id])
SELECT r.[id], p.[id]
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.[slug] IN ('admin', 'teamlead') AND p.[slug] = 'procurement.reporting'
  AND NOT EXISTS (
      SELECT 1 FROM [role_permissions] rp WHERE rp.[role_id] = r.[id] AND rp.[permission_id] = p.[id]
  );
