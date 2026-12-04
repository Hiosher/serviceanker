-- ============================================================================
-- Migration 071: Bidirektionale E-Mail-Kommunikation in der Anwendungsbeschaffung (F-072)
-- Ziel-DBMS: Microsoft SQL Server 2017+ (UTC, ohne Multiple-Cascade-Paths / Msg 1785)
-- ============================================================================

-- 1. Optionale Hersteller-Kontaktdaten an app_procurement_requests
IF COL_LENGTH('app_procurement_requests', 'vendor_contact_name') IS NULL
    ALTER TABLE app_procurement_requests ADD vendor_contact_name NVARCHAR(255) NULL DEFAULT NULL;

IF COL_LENGTH('app_procurement_requests', 'vendor_contact_email') IS NULL
    ALTER TABLE app_procurement_requests ADD vendor_contact_email NVARCHAR(255) NULL DEFAULT NULL;

-- 2. E-Mail-Korrespondenz-Tabelle für Beschaffungsakten (APP#)
IF OBJECT_ID('app_procurement_emails', 'U') IS NULL
BEGIN
    CREATE TABLE app_procurement_emails (
        id INT IDENTITY(1,1) PRIMARY KEY,
        procurement_id INT NOT NULL,
        gate_instance_id INT NULL DEFAULT NULL,
        direction NVARCHAR(20) NOT NULL DEFAULT N'outbound',
        recipient_type NVARCHAR(30) NOT NULL DEFAULT N'third_party',
        action_type NVARCHAR(20) NOT NULL DEFAULT N'compose',
        from_email NVARCHAR(255) NOT NULL,
        from_name NVARCHAR(255) NULL DEFAULT NULL,
        to_email NVARCHAR(255) NOT NULL,
        to_name NVARCHAR(255) NULL DEFAULT NULL,
        cc_emails NVARCHAR(MAX) NULL DEFAULT NULL,
        subject NVARCHAR(255) NOT NULL,
        body_text NVARCHAR(MAX) NOT NULL,
        message_id NVARCHAR(255) NULL DEFAULT NULL,
        in_reply_to NVARCHAR(255) NULL DEFAULT NULL,
        references_header NVARCHAR(MAX) NULL DEFAULT NULL,
        reply_to_email_id INT NULL DEFAULT NULL,
        sent_by_user_id INT NULL DEFAULT NULL,
        mail_account_id INT NULL DEFAULT NULL,
        created_at DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
        CONSTRAINT fk_pe_procurement FOREIGN KEY (procurement_id) REFERENCES app_procurement_requests (id) ON DELETE CASCADE,
        CONSTRAINT fk_pe_gate FOREIGN KEY (gate_instance_id) REFERENCES app_procurement_gate_instances (id) ON DELETE NO ACTION,
        CONSTRAINT fk_pe_sender FOREIGN KEY (sent_by_user_id) REFERENCES users (id) ON DELETE NO ACTION,
        CONSTRAINT fk_pe_account FOREIGN KEY (mail_account_id) REFERENCES mail_accounts (id) ON DELETE NO ACTION
    );
    CREATE INDEX idx_pe_proc_created ON app_procurement_emails (procurement_id, created_at);
    CREATE INDEX idx_pe_message_id ON app_procurement_emails (message_id);
    CREATE INDEX idx_pe_gate ON app_procurement_emails (gate_instance_id);
END;

-- 3. Verknüpfung importierter E-Mail-Anhänge in app_procurement_attachments (NO ACTION wegen Msg 1785)
IF COL_LENGTH('app_procurement_attachments', 'procurement_email_id') IS NULL
BEGIN
    ALTER TABLE app_procurement_attachments ADD procurement_email_id INT NULL DEFAULT NULL;
    ALTER TABLE app_procurement_attachments
        ADD CONSTRAINT fk_proc_att_email FOREIGN KEY (procurement_email_id) REFERENCES app_procurement_emails (id) ON DELETE NO ACTION;
    CREATE INDEX idx_proc_att_email ON app_procurement_attachments (procurement_email_id);
END;

-- 4. RBAC-Berechtigung procurement.email.send anlegen & Rollen zuweisen
IF NOT EXISTS (SELECT 1 FROM permissions WHERE slug = N'procurement.email.send')
    INSERT INTO permissions (slug, module, description)
    VALUES (
        N'procurement.email.send',
        N'app_procurement',
        N'E-Mails direkt aus Beschaffungsakten versenden, beantworten, weiterleiten und Hersteller-SLA-Pausen verwalten'
    );
ELSE
    UPDATE permissions
    SET module = N'app_procurement',
        description = N'E-Mails direkt aus Beschaffungsakten versenden, beantworten, weiterleiten und Hersteller-SLA-Pausen verwalten'
    WHERE slug = N'procurement.email.send';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
CROSS JOIN permissions p
WHERE r.slug IN (N'admin', N'teamlead', N'agent', N'approver')
  AND p.slug = N'procurement.email.send'
  AND NOT EXISTS (
      SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id
  );
