-- ============================================================================
-- Migration: 054_update_application_procurement_enterprise_governance.sql
-- Feature: F-046 - Enterprise Governance für Anwendungsbeschaffung (SQL Server)
-- ============================================================================

IF COL_LENGTH('app_procurement_requests', 'completion_recipients_json') IS NULL
    ALTER TABLE app_procurement_requests ADD completion_recipients_json NVARCHAR(MAX) NULL;

IF COL_LENGTH('app_procurement_requests', 'sla_profile_id') IS NULL
    ALTER TABLE app_procurement_requests ADD sla_profile_id INT NULL;

IF COL_LENGTH('app_procurement_requests', 'sla_paused_at') IS NULL
    ALTER TABLE app_procurement_requests ADD sla_paused_at DATETIME2 NULL;

IF COL_LENGTH('app_procurement_requests', 'total_sla_pause_minutes') IS NULL
    ALTER TABLE app_procurement_requests ADD total_sla_pause_minutes INT NOT NULL DEFAULT 0;

IF COL_LENGTH('app_procurement_gate_instances', 'required_approvals_count') IS NULL
    ALTER TABLE app_procurement_gate_instances ADD required_approvals_count INT NOT NULL DEFAULT 1;

IF COL_LENGTH('app_procurement_gate_instances', 'approvals_received_count') IS NULL
    ALTER TABLE app_procurement_gate_instances ADD approvals_received_count INT NOT NULL DEFAULT 0;

IF COL_LENGTH('app_procurement_gate_instances', 'sla_target_minutes') IS NULL
    ALTER TABLE app_procurement_gate_instances ADD sla_target_minutes INT NULL;

IF COL_LENGTH('app_procurement_gate_instances', 'sla_due_at') IS NULL
    ALTER TABLE app_procurement_gate_instances ADD sla_due_at DATETIME2 NULL;

IF COL_LENGTH('app_procurement_gate_instances', 'is_adhoc') IS NULL
    ALTER TABLE app_procurement_gate_instances ADD is_adhoc BIT NOT NULL DEFAULT 0;

IF COL_LENGTH('app_procurement_gate_instances', 'reopened_count') IS NULL
    ALTER TABLE app_procurement_gate_instances ADD reopened_count INT NOT NULL DEFAULT 0;

IF COL_LENGTH('app_procurement_gate_instances', 'reopened_at') IS NULL
    ALTER TABLE app_procurement_gate_instances ADD reopened_at DATETIME2 NULL;

IF COL_LENGTH('app_procurement_gate_instances', 'reopened_by_user_id') IS NULL
    ALTER TABLE app_procurement_gate_instances ADD reopened_by_user_id INT NULL;

IF OBJECT_ID(N'app_procurement_gate_votes', N'U') IS NULL
BEGIN
    CREATE TABLE app_procurement_gate_votes (
        id INT IDENTITY(1,1) PRIMARY KEY,
        procurement_id INT NOT NULL,
        gate_instance_id INT NOT NULL,
        user_id INT NOT NULL,
        on_behalf_of_user_id INT NULL,
        vote_status NVARCHAR(32) NOT NULL,
        conditions_text NVARCHAR(MAX) NULL,
        decision_comment NVARCHAR(MAX) NULL,
        form_data_json NVARCHAR(MAX) NULL,
        ai_assisted BIT NOT NULL DEFAULT 0,
        ai_source_attachment_ids_json NVARCHAR(MAX) NULL,
        created_at DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT fk_proc_vote_req FOREIGN KEY (procurement_id) REFERENCES app_procurement_requests (id) ON DELETE CASCADE,
        CONSTRAINT fk_proc_vote_gate FOREIGN KEY (gate_instance_id) REFERENCES app_procurement_gate_instances (id) ON DELETE NO ACTION,
        CONSTRAINT fk_proc_vote_user FOREIGN KEY (user_id) REFERENCES users (id),
        CONSTRAINT fk_proc_vote_deputy FOREIGN KEY (on_behalf_of_user_id) REFERENCES users (id)
    );
END;

IF OBJECT_ID(N'app_procurement_clarifications', N'U') IS NULL
BEGIN
    CREATE TABLE app_procurement_clarifications (
        id INT IDENTITY(1,1) PRIMARY KEY,
        procurement_id INT NOT NULL,
        gate_instance_id INT NOT NULL,
        requested_by_user_id INT NOT NULL,
        target_user_id INT NULL,
        question NVARCHAR(MAX) NOT NULL,
        due_at DATETIME2 NULL,
        status NVARCHAR(32) NOT NULL DEFAULT 'open',
        answer NVARCHAR(MAX) NULL,
        answered_by_user_id INT NULL,
        answered_at DATETIME2 NULL,
        sla_pause_minutes INT NOT NULL DEFAULT 0,
        created_at DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        updated_at DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT fk_proc_clar_req FOREIGN KEY (procurement_id) REFERENCES app_procurement_requests (id) ON DELETE CASCADE,
        CONSTRAINT fk_proc_clar_gate FOREIGN KEY (gate_instance_id) REFERENCES app_procurement_gate_instances (id) ON DELETE NO ACTION,
        CONSTRAINT fk_proc_clar_req_user FOREIGN KEY (requested_by_user_id) REFERENCES users (id),
        CONSTRAINT fk_proc_clar_tgt_user FOREIGN KEY (target_user_id) REFERENCES users (id),
        CONSTRAINT fk_proc_clar_ans_user FOREIGN KEY (answered_by_user_id) REFERENCES users (id)
    );
END;
