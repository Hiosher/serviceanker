-- ============================================================================
-- Migration: 075_harden_approval_authorization_and_override.sql (SQL Server)
-- Feature: F-079 - Härtung der Genehmigungsautorisierung & 4AP-Sonderrecht approval.override
-- ============================================================================

-- 1. Neue 4AP-Berechtigung `approval.override` (ab Werk keiner Rolle zugewiesen!)
IF NOT EXISTS (SELECT 1 FROM [permissions] WHERE [slug] = 'approval.override')
BEGIN
    INSERT INTO [permissions] ([slug], [module], [description], [requires_dual_control]) VALUES
        ('approval.override', 'approval', N'Übergeordnete Freigabe und Entscheidung fremder Genehmigungen, Prüf-Gates und Rezertifizierungen mit Pflichtbegründung (Vier-Augen-Prinzip)', 1);
END
ELSE
BEGIN
    UPDATE [permissions]
    SET [module] = 'approval',
        [description] = N'Übergeordnete Freigabe und Entscheidung fremder Genehmigungen, Prüf-Gates und Rezertifizierungen mit Pflichtbegründung (Vier-Augen-Prinzip)',
        [requires_dual_control] = 1
    WHERE [slug] = 'approval.override';
END;

-- 2. Revisionssichere Kennzeichnung von Override-Entscheidungen (`is_override`)
IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('ticket_approvals') AND name = 'is_override')
BEGIN
    ALTER TABLE [ticket_approvals] ADD [is_override] TINYINT NOT NULL DEFAULT 0;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('ticket_approval_votes') AND name = 'is_override')
BEGIN
    ALTER TABLE [ticket_approval_votes] ADD [is_override] TINYINT NOT NULL DEFAULT 0;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('change_approvals') AND name = 'is_override')
BEGIN
    ALTER TABLE [change_approvals] ADD [is_override] TINYINT NOT NULL DEFAULT 0;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('app_procurement_gate_instances') AND name = 'is_override')
BEGIN
    ALTER TABLE [app_procurement_gate_instances] ADD [is_override] TINYINT NOT NULL DEFAULT 0;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('app_procurement_gate_votes') AND name = 'is_override')
BEGIN
    ALTER TABLE [app_procurement_gate_votes] ADD [is_override] TINYINT NOT NULL DEFAULT 0;
END;

IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('irm_certification_items') AND name = 'is_override')
BEGIN
    ALTER TABLE [irm_certification_items] ADD [is_override] TINYINT NOT NULL DEFAULT 0;
END;
