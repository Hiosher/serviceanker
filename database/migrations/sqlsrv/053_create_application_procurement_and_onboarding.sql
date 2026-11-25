-- ============================================================================
-- Migration: 053_create_application_procurement_and_onboarding.sql (SQL Server)
-- Feature: F-046 - Anwendungsbeschaffung & Software-Onboarding
-- ============================================================================

IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'app_procurement_blueprints')
BEGIN
    CREATE TABLE [app_procurement_blueprints] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [name] NVARCHAR(150) NOT NULL,
        [slug] NVARCHAR(100) NOT NULL UNIQUE,
        [description] NVARCHAR(MAX) NULL,
        [icon] NVARCHAR(50) NOT NULL DEFAULT 'layers',
        [intake_form_schema_json] NVARCHAR(MAX) NOT NULL,
        [stages_definition_json] NVARCHAR(MAX) NOT NULL,
        [pdf_config_json] NVARCHAR(MAX) NULL,
        [default_service_center_id] INT NULL,
        [is_active] TINYINT NOT NULL DEFAULT 1,
        [created_by_user_id] INT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_proc_bp_sc] FOREIGN KEY ([default_service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE SET NULL,
        CONSTRAINT [fk_proc_bp_creator] FOREIGN KEY ([created_by_user_id]) REFERENCES [users] ([id]) ON DELETE SET NULL
    );
END;

IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'idx_proc_bp_active' AND object_id = OBJECT_ID('app_procurement_blueprints'))
BEGIN
    CREATE INDEX [idx_proc_bp_active] ON [app_procurement_blueprints] ([is_active]);
END;

IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'app_procurement_requests')
BEGIN
    CREATE TABLE [app_procurement_requests] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [request_number] NVARCHAR(32) NOT NULL UNIQUE,
        [blueprint_id] INT NOT NULL,
        [title] NVARCHAR(255) NOT NULL,
        [application_name] NVARCHAR(180) NOT NULL,
        [vendor_name] NVARCHAR(180) NOT NULL,
        [target_version] NVARCHAR(64) NULL,
        [deployment_model] NVARCHAR(32) NOT NULL DEFAULT 'saas',
        [status] NVARCHAR(32) NOT NULL DEFAULT 'draft',
        [current_stage_key] NVARCHAR(64) NULL,
        [requester_user_id] INT NOT NULL,
        [business_owner_user_id] INT NULL,
        [technical_owner_user_id] INT NULL,
        [service_center_id] INT NULL,
        [cost_center] NVARCHAR(64) NULL,
        [estimated_users_count] INT NULL,
        [estimated_one_time_cost] DECIMAL(12, 2) NULL,
        [estimated_annual_cost] DECIMAL(12, 2) NULL,
        [currency] NVARCHAR(3) NOT NULL DEFAULT 'EUR',
        [intake_data_json] NVARCHAR(MAX) NOT NULL,
        [blueprint_snapshot_json] NVARCHAR(MAX) NOT NULL,
        [final_decision_summary] NVARCHAR(MAX) NULL,
        [compiled_conditions_text] NVARCHAR(MAX) NULL,
        [linked_cmdb_ci_id] INT NULL,
        [linked_contract_id] INT NULL,
        [linked_license_id] INT NULL,
        [linked_change_ticket_id] INT NULL,
        [completion_recipients_json] NVARCHAR(MAX) NULL,
        [sla_profile_id] INT NULL,
        [sla_paused_at] DATETIME2 NULL,
        [total_sla_pause_minutes] INT NOT NULL DEFAULT 0,
        [final_pdf_storage_path] NVARCHAR(512) NULL,
        [final_pdf_sha256] NVARCHAR(64) NULL,
        [submitted_at] DATETIME2 NULL,
        [completed_at] DATETIME2 NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_proc_req_bp] FOREIGN KEY ([blueprint_id]) REFERENCES [app_procurement_blueprints] ([id]),
        CONSTRAINT [fk_proc_req_requester] FOREIGN KEY ([requester_user_id]) REFERENCES [users] ([id]),
        CONSTRAINT [fk_proc_req_bowner] FOREIGN KEY ([business_owner_user_id]) REFERENCES [users] ([id]),
        CONSTRAINT [fk_proc_req_towner] FOREIGN KEY ([technical_owner_user_id]) REFERENCES [users] ([id]),
        CONSTRAINT [fk_proc_req_sc] FOREIGN KEY ([service_center_id]) REFERENCES [service_centers] ([id]),
        CONSTRAINT [fk_proc_req_ci] FOREIGN KEY ([linked_cmdb_ci_id]) REFERENCES [configuration_items] ([id]),
        CONSTRAINT [fk_proc_req_contract] FOREIGN KEY ([linked_contract_id]) REFERENCES [contracts] ([id]),
        CONSTRAINT [fk_proc_req_license] FOREIGN KEY ([linked_license_id]) REFERENCES [software_licenses] ([id]),
        CONSTRAINT [fk_proc_req_change] FOREIGN KEY ([linked_change_ticket_id]) REFERENCES [tickets] ([id]),
        CONSTRAINT [fk_proc_req_sla] FOREIGN KEY ([sla_profile_id]) REFERENCES [sla_profiles] ([id])
    );
END;

IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'app_procurement_gate_instances')
BEGIN
    CREATE TABLE [app_procurement_gate_instances] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [procurement_id] INT NOT NULL,
        [stage_key] NVARCHAR(64) NOT NULL,
        [stage_title] NVARCHAR(150) NOT NULL,
        [stage_order] INT NOT NULL DEFAULT 1,
        [gate_key] NVARCHAR(64) NOT NULL,
        [gate_title] NVARCHAR(150) NOT NULL,
        [gate_order] INT NOT NULL DEFAULT 1,
        [depends_on_gate_keys_json] NVARCHAR(MAX) NULL,
        [assignee_type] NVARCHAR(32) NOT NULL,
        [assignee_value] NVARCHAR(150) NOT NULL,
        [status] NVARCHAR(32) NOT NULL DEFAULT 'pending',
        [required_approvals_count] INT NOT NULL DEFAULT 1,
        [approvals_received_count] INT NOT NULL DEFAULT 0,
        [sla_target_minutes] INT NULL,
        [sla_due_at] DATETIME2 NULL,
        [is_adhoc] TINYINT NOT NULL DEFAULT 0,
        [reopened_count] INT NOT NULL DEFAULT 0,
        [reopened_at] DATETIME2 NULL,
        [reopened_by_user_id] INT NULL,
        [form_schema_json] NVARCHAR(MAX) NULL,
        [form_data_json] NVARCHAR(MAX) NULL,
        [conditions_text] NVARCHAR(MAX) NULL,
        [decision_comment] NVARCHAR(MAX) NULL,
        [ai_assisted] TINYINT NOT NULL DEFAULT 0,
        [ai_source_attachment_ids_json] NVARCHAR(MAX) NULL,
        [decided_by_user_id] INT NULL,
        [on_behalf_of_user_id] INT NULL,
        [activated_at] DATETIME2 NULL,
        [decided_at] DATETIME2 NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_proc_gate_req] FOREIGN KEY ([procurement_id]) REFERENCES [app_procurement_requests] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_proc_gate_decider] FOREIGN KEY ([decided_by_user_id]) REFERENCES [users] ([id]),
        CONSTRAINT [fk_proc_gate_deputy] FOREIGN KEY ([on_behalf_of_user_id]) REFERENCES [users] ([id]),
        CONSTRAINT [fk_proc_gate_reopener] FOREIGN KEY ([reopened_by_user_id]) REFERENCES [users] ([id]),
        CONSTRAINT [uq_proc_gate_key] UNIQUE ([procurement_id], [gate_key])
    );
END;

IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'app_procurement_gate_votes')
BEGIN
    CREATE TABLE [app_procurement_gate_votes] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [procurement_id] INT NOT NULL,
        [gate_instance_id] INT NOT NULL,
        [user_id] INT NOT NULL,
        [on_behalf_of_user_id] INT NULL,
        [vote_status] NVARCHAR(32) NOT NULL,
        [conditions_text] NVARCHAR(MAX) NULL,
        [decision_comment] NVARCHAR(MAX) NULL,
        [form_data_json] NVARCHAR(MAX) NULL,
        [ai_assisted] TINYINT NOT NULL DEFAULT 0,
        [ai_source_attachment_ids_json] NVARCHAR(MAX) NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_proc_vote_req] FOREIGN KEY ([procurement_id]) REFERENCES [app_procurement_requests] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_proc_vote_gate] FOREIGN KEY ([gate_instance_id]) REFERENCES [app_procurement_gate_instances] ([id]) ON DELETE NO ACTION,
        CONSTRAINT [fk_proc_vote_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id]),
        CONSTRAINT [fk_proc_vote_deputy] FOREIGN KEY ([on_behalf_of_user_id]) REFERENCES [users] ([id]),
        CONSTRAINT [uq_proc_gate_user_vote] UNIQUE ([gate_instance_id], [user_id])
    );
END;

IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'app_procurement_clarifications')
BEGIN
    CREATE TABLE [app_procurement_clarifications] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [procurement_id] INT NOT NULL,
        [gate_instance_id] INT NOT NULL,
        [requested_by_user_id] INT NOT NULL,
        [target_user_id] INT NULL,
        [question] NVARCHAR(MAX) NOT NULL,
        [due_at] DATETIME2 NULL,
        [status] NVARCHAR(32) NOT NULL DEFAULT 'open',
        [answer] NVARCHAR(MAX) NULL,
        [answered_by_user_id] INT NULL,
        [answered_at] DATETIME2 NULL,
        [sla_pause_minutes] INT NOT NULL DEFAULT 0,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_proc_clar_req] FOREIGN KEY ([procurement_id]) REFERENCES [app_procurement_requests] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_proc_clar_gate] FOREIGN KEY ([gate_instance_id]) REFERENCES [app_procurement_gate_instances] ([id]) ON DELETE NO ACTION,
        CONSTRAINT [fk_proc_clar_req_user] FOREIGN KEY ([requested_by_user_id]) REFERENCES [users] ([id]),
        CONSTRAINT [fk_proc_clar_tgt_user] FOREIGN KEY ([target_user_id]) REFERENCES [users] ([id]),
        CONSTRAINT [fk_proc_clar_ans_user] FOREIGN KEY ([answered_by_user_id]) REFERENCES [users] ([id])
    );
END;

IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'app_procurement_comments')
BEGIN
    CREATE TABLE [app_procurement_comments] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [procurement_id] INT NOT NULL,
        [gate_instance_id] INT NULL,
        [user_id] INT NOT NULL,
        [comment_type] NVARCHAR(32) NOT NULL DEFAULT 'note',
        [is_internal] TINYINT NOT NULL DEFAULT 0,
        [body] NVARCHAR(MAX) NOT NULL,
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_proc_comm_req] FOREIGN KEY ([procurement_id]) REFERENCES [app_procurement_requests] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_proc_comm_user] FOREIGN KEY ([user_id]) REFERENCES [users] ([id])
    );
END;

IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'app_procurement_attachments')
BEGIN
    CREATE TABLE [app_procurement_attachments] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [procurement_id] INT NOT NULL,
        [gate_instance_id] INT NULL,
        [uploaded_by_user_id] INT NOT NULL,
        [document_category] NVARCHAR(64) NOT NULL DEFAULT 'general',
        [original_filename] NVARCHAR(255) NOT NULL,
        [storage_path] NVARCHAR(512) NOT NULL,
        [mime_type] NVARCHAR(100) NOT NULL,
        [file_size_bytes] BIGINT NOT NULL,
        [sha256_hash] NVARCHAR(64) NOT NULL,
        [extracted_text] NVARCHAR(MAX) NULL,
        [extraction_status] NVARCHAR(32) NOT NULL DEFAULT 'none',
        [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT [fk_proc_att_req] FOREIGN KEY ([procurement_id]) REFERENCES [app_procurement_requests] ([id]) ON DELETE CASCADE,
        CONSTRAINT [fk_proc_att_user] FOREIGN KEY ([uploaded_by_user_id]) REFERENCES [users] ([id])
    );
END;

MERGE [permissions] AS target
USING (VALUES
    ('procurement.create',           'app_procurement', 'Neue Anträge zur Anwendungsbeschaffung / Software-Einführung stellen'),
    ('procurement.view.all',         'app_procurement', 'Alle laufenden und abgeschlossenen Anwendungsbeschaffungen einsehen'),
    ('procurement.gate.decide',      'app_procurement', 'Zugewiesene Fach- und Sicherheits-Gates prüfen, Checklisten ausfüllen und freigeben'),
    ('procurement.manage',           'app_procurement', 'Anwendungsbeschaffungsverfahren steuern, Phasen verwalten und abschließen'),
    ('procurement.blueprint.manage', 'app_procurement', 'Prozess-Blueprints, Phasen, Prüf-Gates und Formulare im GUI-Designer konfigurieren'),
    ('procurement.gate.reopen',      'app_procurement', 'Bereits entschiedene Prüf-Gates begründet wiedereröffnen'),
    ('procurement.gate.adhoc',       'app_procurement', 'Ad-hoc Prüf-Gates zur Laufzeit in ein Beschaffungsverfahren einfügen'),
    ('procurement.clarification.request', 'app_procurement', 'Rückfragen und Nachbesserungs-Schleifen an Antragsteller stellen'),
    ('procurement.transition',       'app_procurement', '1-Klick Go-Live Transition nach CMDB, Vertrags-/Lizenzmanagement (SAM), IRM und Change Management ausführen'),
    ('procurement.pdf.export',       'app_procurement', 'Revisionssicheres PDF-Freigabe- und Compliance-Dossier generieren und herunterladen')
) AS source ([slug], [module], [description])
ON target.[slug] = source.[slug]
WHEN MATCHED THEN
    UPDATE SET target.[module] = source.[module], target.[description] = source.[description]
WHEN NOT MATCHED THEN
    INSERT ([slug], [module], [description]) VALUES (source.[slug], source.[module], source.[description]);

