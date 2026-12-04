-- ============================================================================
-- Migration: 070_cleanup_legacy_change_tickets.sql (SQL Server)
-- Feature: F-071 - Clean-Cut-Bereinigung verwaister Legacy-Change-Tickets
-- Hinweis: audit_logs (Append-Only) bleibt vollständig unangetastet.
-- ============================================================================

-- 1. Querverweise und optionale Fremdschlüssel auf Legacy-Change-Tickets lösen (inkl. NO-ACTION-FKs)
UPDATE [tickets]
SET [master_ticket_id] = NULL
WHERE [master_ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

UPDATE [ticket_comments]
SET [email_id] = NULL
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

UPDATE [ticket_emails]
SET [comment_id] = NULL
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

UPDATE [ticket_attachments]
SET [comment_id] = NULL
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

UPDATE [mail_queue]
SET [ticket_id] = NULL
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

UPDATE [mail_ingest_logs]
SET [ticket_id] = NULL
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

UPDATE [known_errors]
SET [problem_ticket_id] = NULL
WHERE [problem_ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

UPDATE [irm_user_entitlements]
SET [ticket_id] = NULL
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

-- 2. Abhängige Detail- und Verknüpfungszeilen bereinigen
DELETE FROM [major_incident_responders]
WHERE [major_incident_id] IN (
    SELECT [id] FROM [major_incidents]
    WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change')
);

DELETE FROM [major_incident_timeline]
WHERE [major_incident_id] IN (
    SELECT [id] FROM [major_incidents]
    WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change')
);

DELETE FROM [major_incidents]
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

DELETE FROM [ticket_attachments]
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

DELETE FROM [ticket_emails]
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

DELETE FROM [ticket_comments]
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

DELETE FROM [ticket_locks]
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

DELETE FROM [sla_pauses]
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

DELETE FROM [ticket_subtasks]
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

DELETE FROM [ticket_asset_links]
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

DELETE FROM [ticket_approvals]
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

DELETE FROM [service_broadcast_tickets]
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

DELETE FROM [ticket_feedback]
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

DELETE FROM [ticket_workflow_steps]
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

DELETE FROM [ticket_user_reads]
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

DELETE FROM [problem_incident_links]
WHERE [incident_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

DELETE FROM [change_ticket_links]
WHERE [ticket_id] IN (SELECT [id] FROM [tickets] WHERE [type] = N'change');

-- 3. Verwaiste Legacy-Change-Datensätze aus tickets entfernen (F-071 Clean Cut)
DELETE FROM [tickets]
WHERE [type] = N'change';
