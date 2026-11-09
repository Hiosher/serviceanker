-- ============================================================================
-- Migration: 061_add_procurement_notifications_and_blueprint_recipients.sql
-- Feature: F-048 - Anwendungsbeschaffung E-Mail-Benachrichtigungsworkflow (PostgreSQL)
-- ============================================================================

ALTER TABLE "app_procurement_blueprints"
    ADD COLUMN IF NOT EXISTS "notification_recipients_json" TEXT NULL;
