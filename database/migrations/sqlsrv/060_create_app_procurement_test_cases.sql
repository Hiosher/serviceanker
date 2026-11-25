-- ============================================================================
-- Migration: 060_create_app_procurement_test_cases.sql (SQL Server)
-- Feature: F-047 - Anwendungsbeschaffung Test- & Qualitätssicherungs-Dokumentation
-- ============================================================================

IF OBJECT_ID('app_procurement_test_cases', 'U') IS NULL
BEGIN
    CREATE TABLE app_procurement_test_cases (
        id INT IDENTITY(1,1) PRIMARY KEY,
        procurement_id INT NOT NULL,
        gate_instance_id INT NOT NULL,
        sort_order INT NOT NULL DEFAULT 1,
        test_case_title NVARCHAR(255) NOT NULL,
        expected_behavior NVARCHAR(MAX) NULL,
        test_status NVARCHAR(32) NOT NULL DEFAULT 'pending',
        actual_result NVARCHAR(MAX) NULL,
        executed_by_user_id INT NULL,
        executed_at DATETIME2(3) NULL,
        created_by_user_id INT NOT NULL,
        created_at DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
        updated_at DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT fk_proc_tc_proc FOREIGN KEY (procurement_id) REFERENCES app_procurement_requests (id) ON DELETE CASCADE,
        CONSTRAINT fk_proc_tc_gate FOREIGN KEY (gate_instance_id) REFERENCES app_procurement_gate_instances (id) ON DELETE NO ACTION,
        CONSTRAINT fk_proc_tc_exec FOREIGN KEY (executed_by_user_id) REFERENCES users (id) ON DELETE SET NULL,
        CONSTRAINT fk_proc_tc_creator FOREIGN KEY (created_by_user_id) REFERENCES users (id)
    );

    CREATE INDEX idx_proc_tc_gate_status ON app_procurement_test_cases (gate_instance_id, test_status);
    CREATE INDEX idx_proc_tc_proc ON app_procurement_test_cases (procurement_id);
END;

IF COL_LENGTH('app_procurement_attachments', 'test_case_id') IS NULL
BEGIN
    ALTER TABLE app_procurement_attachments ADD test_case_id INT NULL;
    ALTER TABLE app_procurement_attachments ADD CONSTRAINT fk_proc_att_tc FOREIGN KEY (test_case_id) REFERENCES app_procurement_test_cases (id) ON DELETE NO ACTION;
END;
