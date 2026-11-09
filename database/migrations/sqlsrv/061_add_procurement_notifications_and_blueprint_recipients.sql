-- ============================================================================
-- Migration: 061_add_procurement_notifications_and_blueprint_recipients.sql
-- Feature: F-048 - Anwendungsbeschaffung E-Mail-Benachrichtigungsworkflow (SQL Server)
-- ============================================================================

IF COL_LENGTH('app_procurement_blueprints', 'notification_recipients_json') IS NULL
    ALTER TABLE app_procurement_blueprints ADD notification_recipients_json NVARCHAR(MAX) NULL;
