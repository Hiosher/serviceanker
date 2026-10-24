-- ============================================================================
-- Migration: 017_ticket_email_communication.sql
-- Beschreibung: Outbound Ticket-Mailing an Melder & Dritte sowie Inbound Reply-Threading
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: ticket_emails (Protokollierung aller ein- und ausgehenden E-Mails pro Ticket)
-- ----------------------------------------------------------------------------
IF OBJECT_ID(N'[ticket_emails]', N'U') IS NULL
CREATE TABLE [ticket_emails] (
    [id] BIGINT IDENTITY(1,1) PRIMARY KEY,
    [ticket_id] INT NOT NULL ,
    [comment_id] INT NULL ,
    [direction] NVARCHAR(20) NOT NULL ,
    [recipient_type] NVARCHAR(30) NOT NULL DEFAULT 'requester' ,
    [sender_email] NVARCHAR(191) NOT NULL ,
    [sender_name] NVARCHAR(150) NULL ,
    [recipient_email] NVARCHAR(191) NOT NULL ,
    [recipient_name] NVARCHAR(150) NULL ,
    [cc_emails] NVARCHAR(MAX) NULL ,
    [subject] NVARCHAR(255) NOT NULL ,
    [body_text] NVARCHAR(MAX) NOT NULL ,
    [body_html] NVARCHAR(MAX) NULL ,
    [message_id] NVARCHAR(191) NOT NULL UNIQUE ,
    [in_reply_to] NVARCHAR(191) NULL ,
    [references_header] NVARCHAR(MAX) NULL ,
    [mail_account_id] INT NULL ,
    [service_center_id] INT NOT NULL ,
    [created_by_user_id] INT NULL ,
    [created_at] DATETIME2 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX [idx_te_ticket] ([ticket_id]),
    INDEX [idx_te_in_reply_to] ([in_reply_to]),
    INDEX [idx_te_recipient] ([recipient_email]),
    INDEX [idx_te_created_at] ([created_at]),
    CONSTRAINT [fk_te_ticket] FOREIGN KEY ([ticket_id]) REFERENCES [tickets] ([id]) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT [fk_te_comment] FOREIGN KEY ([comment_id]) REFERENCES [ticket_comments] ([id]) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT [fk_te_mail_account] FOREIGN KEY ([mail_account_id]) REFERENCES [mail_accounts] ([id]) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT [fk_te_sc] FOREIGN KEY ([service_center_id]) REFERENCES [service_centers] ([id]) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT [fk_te_user] FOREIGN KEY ([created_by_user_id]) REFERENCES [users] ([id]) ON DELETE SET NULL ON UPDATE CASCADE
) ;

-- ----------------------------------------------------------------------------
-- 2. Erweiterung der Tabelle ticket_comments um E-Mail-Herkunfts-Metadaten
-- ----------------------------------------------------------------------------
SET @col_tc_is_email_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'ticket_comments' AND column_name = 'is_email'
);

SET @sql_tc_is_email = IF(
    @col_tc_is_email_exists = 0,
    'ALTER TABLE [ticket_comments] 
     ADD COLUMN [is_email] TINYINT(1) NOT NULL DEFAULT 0 AFTER [is_internal],
     ADD COLUMN [email_id] BIGINT NULL AFTER [is_email],
     ADD CONSTRAINT [fk_tc_email] FOREIGN KEY ([email_id]) REFERENCES [ticket_emails] ([id]) ON DELETE SET NULL ON UPDATE CASCADE;',
    'SELECT "Spalte is_email existiert bereits";'
);
PREPARE stmt_tc_is_email FROM @sql_tc_is_email;
EXECUTE stmt_tc_is_email;
DEALLOCATE PREPARE stmt_tc_is_email;

-- ----------------------------------------------------------------------------
-- 3. Neue Permission: ticket.email.send
-- ----------------------------------------------------------------------------
INSERT INTO [permissions] ([slug], [module], [description])
VALUES
    ('ticket.email.send', 'ticket', 'Erlaubt das Verfassen und Versenden von E-Mails aus Incidents und Requests an Melder und Dritte.')
;

-- Rollen-Zuweisung für admin, teamlead, agent
INSERT IGNORE INTO [role_permissions] ([role_id], [permission_id])
SELECT r.id, p.id
FROM [roles] r
CROSS JOIN [permissions] p
WHERE r.slug IN ('admin', 'teamlead', 'agent')
  AND p.slug = 'ticket.email.send';

