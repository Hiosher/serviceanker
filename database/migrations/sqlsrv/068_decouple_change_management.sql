-- ============================================================================
-- Migration: 068_decouple_change_management.sql (SQL Server)
-- Feature: F-071 - Vollständige Herauslösung des Change Managements aus dem Ticketing
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Eigenständige Change-Vorlagen (change_templates)
-- ----------------------------------------------------------------------------
IF OBJECT_ID('change_templates', 'U') IS NULL
BEGIN
    CREATE TABLE change_templates (
        id INT IDENTITY(1,1) PRIMARY KEY,
        name NVARCHAR(150) NOT NULL,
        slug NVARCHAR(100) NOT NULL UNIQUE,
        category NVARCHAR(100) NOT NULL DEFAULT N'Allgemein',
        description NVARCHAR(MAX) NULL,
        form_schema NVARCHAR(MAX) NULL,
        workflow_definition NVARCHAR(MAX) NULL,
        requires_approval BIT NOT NULL DEFAULT 1,
        default_change_category NVARCHAR(30) NOT NULL DEFAULT N'update',
        default_target_type NVARCHAR(30) NOT NULL DEFAULT N'cmdb_assets',
        default_deployment_type_id INT NULL DEFAULT NULL,
        default_risk_level NVARCHAR(30) NOT NULL DEFAULT N'medium',
        default_impact NVARCHAR(20) NOT NULL DEFAULT N'medium',
        default_urgency NVARCHAR(20) NOT NULL DEFAULT N'medium',
        default_rollback_template NVARCHAR(MAX) NULL,
        default_test_plan_template NVARCHAR(MAX) NULL,
        is_public BIT NOT NULL DEFAULT 0,
        is_active BIT NOT NULL DEFAULT 1,
        created_at DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
        updated_at DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT fk_ct_deployment_type FOREIGN KEY (default_deployment_type_id) REFERENCES change_deployment_types (id) ON DELETE SET NULL
    );
    CREATE INDEX idx_ct_active_public ON change_templates (is_active, is_public);
END;

IF NOT EXISTS (SELECT 1 FROM change_templates WHERE slug = N'change-routine-wartung')
BEGIN
    INSERT INTO change_templates (
        name, slug, category, description, form_schema, workflow_definition,
        requires_approval, default_change_category, default_target_type,
        default_risk_level, default_impact, default_urgency,
        default_rollback_template, default_test_plan_template, is_public, is_active
    ) VALUES (
        N'Routine-Serverwartung & Neustart',
        N'change-routine-wartung',
        N'Infrastruktur & Betrieb',
        N'Vorautorisierter Standard-Change für geplante Routine-Wartungen und Systemneustarts im Wartungsfenster.',
        N'[{"name":"maintenance_scope","label":"Wartungsumfang","type":"select","required":true,"options":["Geplanter Systemneustart","Zertifikatsrotation","Datenbank-Wartung","Speicherbereinigung"]}]',
        N'[]',
        0, N'maintenance', N'cmdb_assets', N'low', N'low', N'low',
        N'Dienste über Snapshot oder vorherige Konfiguration wiederherstellen und Zustand prüfen.',
        N'Erreichbarkeit aller Dienste (Ping/HTTPS) sowie System-Logs nach Neustart prüfen.',
        0, 1
    );
END;

IF NOT EXISTS (SELECT 1 FROM change_templates WHERE slug = N'change-software-rollout')
BEGIN
    INSERT INTO change_templates (
        name, slug, category, description, form_schema, workflow_definition,
        requires_approval, default_change_category, default_target_type,
        default_risk_level, default_impact, default_urgency,
        default_rollback_template, default_test_plan_template, is_public, is_active
    ) VALUES (
        N'Software-Rollout via Endpoint Management',
        N'change-software-rollout',
        N'Software & Clients',
        N'Paketiertes Software-Release oder Anwendungs-Update über einen zentralen Ausbringungstyp.',
        N'[{"name":"package_name","label":"Paketname & Version","type":"text","required":true},{"name":"pilot_tested","label":"Pilotgruppe erfolgreich getestet","type":"checkbox","required":true}]',
        N'[{"step_key":"step_1","name":"Teamleiter-Freigabe","step_type":"approval","depends_on":[],"is_visible_to_requester":true,"config":{"approver_source":"role","role_slug":"teamlead"}}]',
        1, N'release', N'deployment_type', N'medium', N'medium', N'medium',
        N'Zuweisung der Paketgruppe im Endpoint Management aufheben und Vorversion aktivieren.',
        N'Stichprobenprüfung der Installation auf Referenz-Clients und Kontrolle des Deployment-Berichts.',
        1, 1
    );
END;

IF NOT EXISTS (SELECT 1 FROM change_templates WHERE slug = N'change-security-notfallpatch')
BEGIN
    INSERT INTO change_templates (
        name, slug, category, description, form_schema, workflow_definition,
        requires_approval, default_change_category, default_target_type,
        default_risk_level, default_impact, default_urgency,
        default_rollback_template, default_test_plan_template, is_public, is_active
    ) VALUES (
        N'Kritischer Sicherheits-Notfallpatch',
        N'change-security-notfallpatch',
        N'IT-Sicherheit',
        N'Kurzfristiges Einspielen sicherheitskritischer Patches (Zero-Day / aktive Schwachstelle) mit Fast-Track-Option.',
        N'[{"name":"cve_reference","label":"CVE-Referenz / Sicherheitsbulletin","type":"text","required":true}]',
        N'[{"step_key":"step_1","name":"Eil-Freigabe Teamleitung","step_type":"approval","depends_on":[],"is_visible_to_requester":true,"config":{"approver_source":"role","role_slug":"teamlead"}}]',
        1, N'emergency_patch', N'cmdb_assets', N'critical', N'critical', N'critical',
        N'VM-Snapshot vor Patch-Einspielung wiederherstellen bzw. Patch-Paket deinstallieren.',
        N'Verifikation des Patch-Stands sowie Funktionstest der kritischen Kerndienste.',
        0, 1
    );
END;

-- ----------------------------------------------------------------------------
-- 2. Eigenständige Haupttabelle changes (NO ACTION auf FKs vermeidet Msg 1785)
-- ----------------------------------------------------------------------------
IF OBJECT_ID('changes', 'U') IS NULL
BEGIN
    CREATE TABLE changes (
        id INT IDENTITY(1,1) PRIMARY KEY,
        change_number NVARCHAR(40) NOT NULL UNIQUE,
        template_id INT NULL DEFAULT NULL,
        service_center_id INT NULL DEFAULT NULL,
        requester_id INT NOT NULL,
        assigned_user_id INT NULL DEFAULT NULL,
        title NVARCHAR(255) NOT NULL,
        description NVARCHAR(MAX) NOT NULL,
        change_category NVARCHAR(30) NOT NULL DEFAULT N'update',
        target_type NVARCHAR(30) NOT NULL DEFAULT N'cmdb_assets',
        deployment_type_id INT NULL DEFAULT NULL,
        risk_level NVARCHAR(30) NOT NULL DEFAULT N'medium',
        impact NVARCHAR(20) NOT NULL DEFAULT N'medium',
        urgency NVARCHAR(20) NOT NULL DEFAULT N'medium',
        priority NVARCHAR(20) NOT NULL DEFAULT N'p3_medium',
        change_phase NVARCHAR(30) NOT NULL DEFAULT N'submitted',
        is_emergency_fast_track BIT NOT NULL DEFAULT 0,
        emergency_justification NVARCHAR(MAX) NULL DEFAULT NULL,
        planned_start_at DATETIME2(3) NOT NULL,
        planned_end_at DATETIME2(3) NOT NULL,
        actual_start_at DATETIME2(3) NULL DEFAULT NULL,
        actual_end_at DATETIME2(3) NULL DEFAULT NULL,
        requires_downtime BIT NOT NULL DEFAULT 0,
        estimated_downtime_minutes INT NOT NULL DEFAULT 0,
        implementation_plan NVARCHAR(MAX) NOT NULL,
        rollback_plan NVARCHAR(MAX) NOT NULL,
        test_plan NVARCHAR(MAX) NULL DEFAULT NULL,
        communication_plan NVARCHAR(MAX) NULL DEFAULT NULL,
        custom_fields NVARCHAR(MAX) NULL DEFAULT NULL,
        publish_maintenance_window BIT NOT NULL DEFAULT 0,
        monitored_service_id INT NULL DEFAULT NULL,
        broadcast_id INT NULL DEFAULT NULL,
        related_problem_id INT NULL DEFAULT NULL,
        related_known_error_id INT NULL DEFAULT NULL,
        pir_summary NVARCHAR(MAX) NULL DEFAULT NULL,
        outcome NVARCHAR(30) NULL DEFAULT NULL,
        pir_completed_by_user_id INT NULL DEFAULT NULL,
        pir_completed_at DATETIME2(3) NULL DEFAULT NULL,
        created_at DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
        updated_at DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT fk_chg_template FOREIGN KEY (template_id) REFERENCES change_templates (id) ON DELETE NO ACTION,
        CONSTRAINT fk_chg_service_center FOREIGN KEY (service_center_id) REFERENCES service_centers (id) ON DELETE NO ACTION,
        CONSTRAINT fk_chg_requester FOREIGN KEY (requester_id) REFERENCES users (id) ON DELETE NO ACTION,
        CONSTRAINT fk_chg_assignee FOREIGN KEY (assigned_user_id) REFERENCES users (id) ON DELETE NO ACTION,
        CONSTRAINT fk_chg_deployment_type FOREIGN KEY (deployment_type_id) REFERENCES change_deployment_types (id) ON DELETE NO ACTION,
        CONSTRAINT fk_chg_monitored_service FOREIGN KEY (monitored_service_id) REFERENCES monitored_services (id) ON DELETE NO ACTION,
        CONSTRAINT fk_chg_broadcast FOREIGN KEY (broadcast_id) REFERENCES service_incidents_broadcasts (id) ON DELETE NO ACTION,
        CONSTRAINT fk_chg_problem FOREIGN KEY (related_problem_id) REFERENCES problems (id) ON DELETE NO ACTION,
        CONSTRAINT fk_chg_known_error FOREIGN KEY (related_known_error_id) REFERENCES known_errors (id) ON DELETE NO ACTION,
        CONSTRAINT fk_chg_pir_user FOREIGN KEY (pir_completed_by_user_id) REFERENCES users (id) ON DELETE NO ACTION
    );
    CREATE INDEX idx_chg_phase ON changes (change_phase);
    CREATE INDEX idx_chg_category ON changes (change_category);
    CREATE INDEX idx_chg_risk ON changes (risk_level);
    CREATE INDEX idx_chg_window ON changes (planned_start_at, planned_end_at);
    CREATE INDEX idx_chg_requester ON changes (requester_id);
    CREATE INDEX idx_chg_assignee ON changes (assigned_user_id);
    CREATE INDEX idx_chg_service_center ON changes (service_center_id);
    CREATE INDEX idx_chg_deployment ON changes (deployment_type_id);
END;

-- ----------------------------------------------------------------------------
-- 3. Verknüpfungs- & Kollaborationstabellen
-- ----------------------------------------------------------------------------
IF OBJECT_ID('change_asset_links', 'U') IS NULL
BEGIN
    CREATE TABLE change_asset_links (
        change_id INT NOT NULL,
        ci_id INT NOT NULL,
        created_at DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
        PRIMARY KEY (change_id, ci_id),
        CONSTRAINT fk_cal_change FOREIGN KEY (change_id) REFERENCES changes (id) ON DELETE CASCADE,
        CONSTRAINT fk_cal_ci FOREIGN KEY (ci_id) REFERENCES configuration_items (id) ON DELETE NO ACTION
    );
    CREATE INDEX idx_cal_ci ON change_asset_links (ci_id);
END;

IF OBJECT_ID('change_ticket_links', 'U') IS NULL
BEGIN
    CREATE TABLE change_ticket_links (
        change_id INT NOT NULL,
        ticket_id INT NOT NULL,
        linked_by_user_id INT NULL DEFAULT NULL,
        created_at DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
        PRIMARY KEY (change_id, ticket_id),
        CONSTRAINT fk_ctl_change FOREIGN KEY (change_id) REFERENCES changes (id) ON DELETE CASCADE,
        CONSTRAINT fk_ctl_ticket FOREIGN KEY (ticket_id) REFERENCES tickets (id) ON DELETE NO ACTION,
        CONSTRAINT fk_ctl_user FOREIGN KEY (linked_by_user_id) REFERENCES users (id) ON DELETE NO ACTION
    );
    CREATE INDEX idx_ctl_ticket ON change_ticket_links (ticket_id);
END;

IF OBJECT_ID('change_comments', 'U') IS NULL
BEGIN
    CREATE TABLE change_comments (
        id INT IDENTITY(1,1) PRIMARY KEY,
        change_id INT NOT NULL,
        author_id INT NOT NULL,
        body NVARCHAR(MAX) NOT NULL,
        is_internal BIT NOT NULL DEFAULT 0,
        created_at DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT fk_cc_change FOREIGN KEY (change_id) REFERENCES changes (id) ON DELETE CASCADE,
        CONSTRAINT fk_cc_author FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE NO ACTION
    );
    CREATE INDEX idx_cc_change_created ON change_comments (change_id, created_at);
END;

IF OBJECT_ID('change_attachments', 'U') IS NULL
BEGIN
    CREATE TABLE change_attachments (
        id INT IDENTITY(1,1) PRIMARY KEY,
        change_id INT NOT NULL,
        uploaded_by_user_id INT NOT NULL,
        original_filename NVARCHAR(255) NOT NULL,
        stored_filename NVARCHAR(255) NOT NULL,
        mime_type NVARCHAR(120) NOT NULL,
        file_size_bytes BIGINT NOT NULL DEFAULT 0,
        sha256_hash CHAR(64) NOT NULL,
        created_at DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT fk_ca_change FOREIGN KEY (change_id) REFERENCES changes (id) ON DELETE CASCADE,
        CONSTRAINT fk_ca_uploader FOREIGN KEY (uploaded_by_user_id) REFERENCES users (id) ON DELETE NO ACTION
    );
    CREATE INDEX idx_ca_change ON change_attachments (change_id);
END;

IF OBJECT_ID('change_subtasks', 'U') IS NULL
BEGIN
    CREATE TABLE change_subtasks (
        id INT IDENTITY(1,1) PRIMARY KEY,
        change_id INT NOT NULL,
        title NVARCHAR(255) NOT NULL,
        assigned_user_id INT NULL DEFAULT NULL,
        is_completed BIT NOT NULL DEFAULT 0,
        completed_by_user_id INT NULL DEFAULT NULL,
        completed_at DATETIME2(3) NULL DEFAULT NULL,
        sort_order INT NOT NULL DEFAULT 100,
        created_at DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT fk_cs_change FOREIGN KEY (change_id) REFERENCES changes (id) ON DELETE CASCADE,
        CONSTRAINT fk_cs_assignee FOREIGN KEY (assigned_user_id) REFERENCES users (id) ON DELETE NO ACTION,
        CONSTRAINT fk_cs_completer FOREIGN KEY (completed_by_user_id) REFERENCES users (id) ON DELETE NO ACTION
    );
    CREATE INDEX idx_cs_change ON change_subtasks (change_id, sort_order);
END;

-- ----------------------------------------------------------------------------
-- 4. CAB-Genehmigungen & DAG-Workflow-Schritte
-- ----------------------------------------------------------------------------
IF OBJECT_ID('change_approvals', 'U') IS NULL
BEGIN
    CREATE TABLE change_approvals (
        id INT IDENTITY(1,1) PRIMARY KEY,
        change_id INT NOT NULL,
        step_order INT NOT NULL DEFAULT 1,
        step_name NVARCHAR(150) NOT NULL,
        approver_role NVARCHAR(60) NULL DEFAULT NULL,
        approver_id INT NULL DEFAULT NULL,
        approver_source NVARCHAR(40) NULL DEFAULT NULL,
        approver_source_ref NVARCHAR(150) NULL DEFAULT NULL,
        deputy_user_id INT NULL DEFAULT NULL,
        status NVARCHAR(30) NOT NULL DEFAULT N'pending',
        decision_comment NVARCHAR(MAX) NULL DEFAULT NULL,
        decided_by_user_id INT NULL DEFAULT NULL,
        decided_at DATETIME2(3) NULL DEFAULT NULL,
        created_at DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT fk_cap_change FOREIGN KEY (change_id) REFERENCES changes (id) ON DELETE CASCADE,
        CONSTRAINT fk_cap_approver FOREIGN KEY (approver_id) REFERENCES users (id) ON DELETE NO ACTION,
        CONSTRAINT fk_cap_deputy FOREIGN KEY (deputy_user_id) REFERENCES users (id) ON DELETE NO ACTION,
        CONSTRAINT fk_cap_decider FOREIGN KEY (decided_by_user_id) REFERENCES users (id) ON DELETE NO ACTION
    );
    CREATE INDEX idx_cap_change_status ON change_approvals (change_id, status);
    CREATE INDEX idx_cap_approver ON change_approvals (approver_id, status);
END;

IF OBJECT_ID('change_workflow_steps', 'U') IS NULL
BEGIN
    CREATE TABLE change_workflow_steps (
        id INT IDENTITY(1,1) PRIMARY KEY,
        change_id INT NOT NULL,
        step_key NVARCHAR(60) NOT NULL,
        name NVARCHAR(150) NOT NULL,
        step_type NVARCHAR(30) NOT NULL DEFAULT N'approval',
        depends_on NVARCHAR(MAX) NULL,
        status NVARCHAR(30) NOT NULL DEFAULT N'waiting',
        is_visible_to_requester BIT NOT NULL DEFAULT 1,
        config NVARCHAR(MAX) NULL,
        linked_entity_type NVARCHAR(40) NULL DEFAULT NULL,
        linked_entity_id INT NULL DEFAULT NULL,
        started_at DATETIME2(3) NULL DEFAULT NULL,
        completed_at DATETIME2(3) NULL DEFAULT NULL,
        created_at DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT uk_cws_change_key UNIQUE (change_id, step_key),
        CONSTRAINT fk_cws_change FOREIGN KEY (change_id) REFERENCES changes (id) ON DELETE CASCADE
    );
    CREATE INDEX idx_cws_change_status ON change_workflow_steps (change_id, status);
END;

-- ----------------------------------------------------------------------------
-- 5. Bidirektionale E-Mail-Kommunikation für Changes (change_emails)
-- ----------------------------------------------------------------------------
IF OBJECT_ID('change_emails', 'U') IS NULL
BEGIN
    CREATE TABLE change_emails (
        id INT IDENTITY(1,1) PRIMARY KEY,
        change_id INT NOT NULL,
        comment_id INT NULL DEFAULT NULL,
        direction NVARCHAR(20) NOT NULL DEFAULT N'outbound',
        recipient_type NVARCHAR(30) NOT NULL DEFAULT N'third_party',
        from_email NVARCHAR(255) NOT NULL,
        to_email NVARCHAR(255) NOT NULL,
        cc_emails NVARCHAR(MAX) NULL DEFAULT NULL,
        subject NVARCHAR(255) NOT NULL,
        body_text NVARCHAR(MAX) NOT NULL,
        message_id NVARCHAR(255) NULL DEFAULT NULL,
        in_reply_to NVARCHAR(255) NULL DEFAULT NULL,
        references_header NVARCHAR(MAX) NULL DEFAULT NULL,
        sent_by_user_id INT NULL DEFAULT NULL,
        mail_account_id INT NULL DEFAULT NULL,
        created_at DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT fk_ce_change FOREIGN KEY (change_id) REFERENCES changes (id) ON DELETE CASCADE,
        CONSTRAINT fk_ce_comment FOREIGN KEY (comment_id) REFERENCES change_comments (id) ON DELETE NO ACTION,
        CONSTRAINT fk_ce_sender FOREIGN KEY (sent_by_user_id) REFERENCES users (id) ON DELETE NO ACTION,
        CONSTRAINT fk_ce_account FOREIGN KEY (mail_account_id) REFERENCES mail_accounts (id) ON DELETE NO ACTION
    );
    CREATE INDEX idx_ce_change_created ON change_emails (change_id, created_at);
    CREATE INDEX idx_ce_message_id ON change_emails (message_id);
END;

-- ----------------------------------------------------------------------------
-- 6. Modulübergreifende Referenzen auf changes.id umstellen (Clean Cut)
-- ----------------------------------------------------------------------------
IF OBJECT_ID('fk_problem_change', 'F') IS NOT NULL
    ALTER TABLE problems DROP CONSTRAINT fk_problem_change;
IF COL_LENGTH('problems', 'change_ticket_id') IS NOT NULL
    ALTER TABLE problems DROP COLUMN change_ticket_id;
IF COL_LENGTH('problems', 'change_id') IS NULL
BEGIN
    ALTER TABLE problems ADD change_id INT NULL DEFAULT NULL;
    ALTER TABLE problems ADD CONSTRAINT fk_problem_change FOREIGN KEY (change_id) REFERENCES changes (id) ON DELETE NO ACTION;
END;

IF OBJECT_ID('fk_proc_req_change', 'F') IS NOT NULL
    ALTER TABLE app_procurement_requests DROP CONSTRAINT fk_proc_req_change;
IF COL_LENGTH('app_procurement_requests', 'linked_change_ticket_id') IS NOT NULL
    ALTER TABLE app_procurement_requests DROP COLUMN linked_change_ticket_id;
IF COL_LENGTH('app_procurement_requests', 'linked_change_id') IS NULL
BEGIN
    ALTER TABLE app_procurement_requests ADD linked_change_id INT NULL DEFAULT NULL;
    ALTER TABLE app_procurement_requests ADD CONSTRAINT fk_proc_req_change FOREIGN KEY (linked_change_id) REFERENCES changes (id) ON DELETE NO ACTION;
END;

UPDATE ci_drifts SET change_id = NULL WHERE change_id IS NOT NULL;
IF OBJECT_ID('fk_drift_change', 'F') IS NOT NULL
    ALTER TABLE ci_drifts DROP CONSTRAINT fk_drift_change;
ALTER TABLE ci_drifts ADD CONSTRAINT fk_drift_change FOREIGN KEY (change_id) REFERENCES changes (id) ON DELETE NO ACTION;

DELETE FROM ci_change_attributes;
IF OBJECT_ID('fk_cca_change', 'F') IS NOT NULL
    ALTER TABLE ci_change_attributes DROP CONSTRAINT fk_cca_change;
ALTER TABLE ci_change_attributes ADD CONSTRAINT fk_cca_change FOREIGN KEY (change_id) REFERENCES changes (id) ON DELETE CASCADE;

IF OBJECT_ID('change_request_details', 'U') IS NOT NULL
    DROP TABLE change_request_details;

DELETE FROM service_catalog_items WHERE template_type = N'change';

-- ----------------------------------------------------------------------------
-- 7. RBAC-Berechtigungen
-- ----------------------------------------------------------------------------
IF NOT EXISTS (SELECT 1 FROM permissions WHERE slug = N'change.edit')
    INSERT INTO permissions (slug, module, description) VALUES (N'change.edit', N'change', N'Bearbeiten von Change Requests, Zuweisungen, Kommentaren, Anhängen, Teilaufgaben und E-Mails');

IF NOT EXISTS (SELECT 1 FROM permissions WHERE slug = N'change.approve')
    INSERT INTO permissions (slug, module, description) VALUES (N'change.approve', N'change', N'Genehmigen und Ablehnen von Change Requests im CAB- und Workflow-Freigabeprozess');

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug IN (N'admin', N'teamlead') AND p.slug IN (N'change.edit', N'change.approve')
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = N'agent' AND p.slug = N'change.edit'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = N'approver' AND p.slug = N'change.approve'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = N'requester' AND p.slug = N'change.create'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);
