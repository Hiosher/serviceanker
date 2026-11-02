-- ============================================================================
-- Migration: 046_create_user_notification_preferences.sql (PostgreSQL)
-- Feature: F-038 - Modulare Benachrichtigungs-Präferenzen (Modular Notification Preferences)
-- ============================================================================

-- 1. Tabelle für benutzerspezifische Benachrichtigungs-Präferenzen
CREATE TABLE IF NOT EXISTS "user_notification_preferences" (
    "id" SERIAL PRIMARY KEY,
    "user_id" INTEGER NOT NULL,
    "event_key" VARCHAR(64) NOT NULL,
    "email_enabled" SMALLINT NOT NULL DEFAULT 1,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "uniq_user_event" UNIQUE ("user_id", "event_key"),
    CONSTRAINT "fk_unp_user" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS "idx_unp_user" ON "user_notification_preferences" ("user_id");

-- 2. RBAC-Berechtigung für Benachrichtigungs-Verwaltung registrieren
INSERT INTO "permissions" ("slug", "module", "description") VALUES
('user.notifications.manage', 'admin', 'Eigene E-Mail-Benachrichtigungs-Präferenzen modular konfigurieren und Presets anwenden')
ON CONFLICT ("slug") DO UPDATE SET "module" = EXCLUDED."module", "description" = EXCLUDED."description";

-- 3. Berechtigung allen ITIL-Standardrollen zuweisen
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE p."slug" = 'user.notifications.manage'
  AND r."slug" IN ('admin', 'teamlead', 'agent', 'approver', 'requester', 'revisor')
ON CONFLICT DO NOTHING;
