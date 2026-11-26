-- ============================================================================
-- Migration: 066_add_email_notification_templates.sql (PostgreSQL)
-- Feature: F-068 - Bearbeitbare System-E-Mail-Vorlagen in der E-Mail-Administration
-- ============================================================================

CREATE TABLE IF NOT EXISTS "email_notification_templates" (
    "id" SERIAL PRIMARY KEY,
    "template_key" VARCHAR(64) NOT NULL,
    "service_center_id" INTEGER NULL DEFAULT NULL,
    "scope_key" VARCHAR(80) NOT NULL,
    "subject_template" VARCHAR(255) NOT NULL,
    "body_template" TEXT NOT NULL,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "updated_by_user_id" INTEGER NULL DEFAULT NULL,
    "created_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP(3) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "uq_email_tpl_scope_key" UNIQUE ("scope_key"),
    CONSTRAINT "fk_email_tpl_sc" FOREIGN KEY ("service_center_id") REFERENCES "service_centers" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_email_tpl_user" FOREIGN KEY ("updated_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS "idx_email_tpl_key_sc" ON "email_notification_templates" ("template_key", "service_center_id");
