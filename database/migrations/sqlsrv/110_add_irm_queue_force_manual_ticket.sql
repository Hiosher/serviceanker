-- ============================================================================
-- Migration: 110_add_irm_queue_force_manual_ticket.sql (MS SQL Server 2017+)
-- Beschreibung: Erzwungener manueller Provisionierungs-Auftrag an den
--               Berechtigungsmanager bei zugelassener Fachverantwortlichen-
--               Selbstvergabe (`irm_provisioning_queue.force_manual_ticket`
--               und `manual_ticket_reason`) (F-133)
-- ============================================================================

IF COL_LENGTH('irm_provisioning_queue', 'force_manual_ticket') IS NULL
BEGIN
    ALTER TABLE [irm_provisioning_queue]
        ADD [force_manual_ticket] BIT NOT NULL CONSTRAINT [df_prov_queue_force_manual_ticket] DEFAULT 0;
END;

IF COL_LENGTH('irm_provisioning_queue', 'manual_ticket_reason') IS NULL
BEGIN
    ALTER TABLE [irm_provisioning_queue]
        ADD [manual_ticket_reason] NVARCHAR(100) NULL DEFAULT NULL;
END;
