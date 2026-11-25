-- ============================================================================
-- Migration: 015_add_keywords_and_llm_deflection.sql
-- Feature: F-012 – Intelligenter Melder-Einstieg, Ticket-Deflection & Optionale LLM-Anbindung (Ollama)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Schlagwörter (Keywords) an kb_articles erweitern
-- ----------------------------------------------------------------------------
ALTER TABLE "kb_articles"
    ADD COLUMN IF NOT EXISTS "keywords" VARCHAR(500) NULL;

CREATE INDEX IF NOT EXISTS "idx_kb_search_v2"
    ON "kb_articles"
    USING GIN (to_tsvector('simple', COALESCE("title", '') || ' ' || COALESCE("content", '') || ' ' || COALESCE("keywords", '')));

-- ----------------------------------------------------------------------------
-- 2. Schlagwörter (Keywords) an service_catalog_items erweitern
-- ----------------------------------------------------------------------------
ALTER TABLE "service_catalog_items"
    ADD COLUMN IF NOT EXISTS "keywords" VARCHAR(500) NULL;

CREATE INDEX IF NOT EXISTS "idx_sci_search"
    ON "service_catalog_items"
    USING GIN (to_tsvector('simple', COALESCE("name", '') || ' ' || COALESCE("description", '') || ' ' || COALESCE("keywords", '')));

-- ----------------------------------------------------------------------------
-- 3. LLM-Konfiguration für optionale KI-Unterstützung (Ollama / OpenAI-kompatibel)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "llm_configurations" (
    "id" SERIAL PRIMARY KEY,
    "is_enabled" SMALLINT NOT NULL DEFAULT 0,
    "provider" VARCHAR(50) NOT NULL DEFAULT 'ollama',
    "api_url" VARCHAR(255) NOT NULL DEFAULT 'http://localhost:11434',
    "model_name" VARCHAR(100) NOT NULL DEFAULT 'llama3.2',
    "api_key" VARCHAR(255) NULL,
    "timeout_seconds" SMALLINT NOT NULL DEFAULT 2,
    "temperature" DECIMAL(3,2) NOT NULL DEFAULT 0.10,
    "system_prompt" TEXT NULL,
    "last_tested_at" TIMESTAMP NULL DEFAULT NULL,
    "last_test_status" VARCHAR(50) NULL,
    "last_test_message" VARCHAR(255) NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Standard-Konfiguration vorbereiten (inaktiv)
INSERT INTO "llm_configurations"
    ("id", "is_enabled", "provider", "api_url", "model_name", "timeout_seconds", "temperature", "system_prompt")
VALUES
    (1, 0, 'ollama', 'http://localhost:11434', 'llama3.2', 2, 0.10,
     'Du bist ein ITIL-Klassifikationsassistent. Analysiere das Anliegen des Anwenders und gib prägnante Suchbegriffe und den ITIL-Typ (incident oder service_request) als kompaktes JSON im Format {"intent":"incident|service_request","keywords":["wort1","wort2"]} zurück.')
ON CONFLICT ("id") DO NOTHING;

SELECT setval(pg_get_serial_sequence('"llm_configurations"', 'id'), COALESCE((SELECT MAX("id") FROM "llm_configurations"), 1));

-- ----------------------------------------------------------------------------
-- 4. Tracking für Ticket-Deflection (Erfolgsmessung nach ITIL Continual Improvement)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "ticket_deflection_logs" (
    "id" SERIAL PRIMARY KEY,
    "user_id" INTEGER NULL,
    "search_query" VARCHAR(255) NOT NULL,
    "matched_kb_article_id" INTEGER NULL,
    "matched_catalog_item_id" INTEGER NULL,
    "result_action" VARCHAR(40) NOT NULL,
    "llm_boosted" SMALLINT NOT NULL DEFAULT 0,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_tdl_user" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_tdl_kb" FOREIGN KEY ("matched_kb_article_id") REFERENCES "kb_articles" ("id") ON DELETE SET NULL,
    CONSTRAINT "fk_tdl_item" FOREIGN KEY ("matched_catalog_item_id") REFERENCES "service_catalog_items" ("id") ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS "idx_tdl_action" ON "ticket_deflection_logs" ("result_action");
CREATE INDEX IF NOT EXISTS "idx_tdl_created" ON "ticket_deflection_logs" ("created_at");

-- ----------------------------------------------------------------------------
-- 5. Berechtigungen (RBAC) & Rollenzuweisungen
-- ----------------------------------------------------------------------------
INSERT INTO "permissions" ("slug", "module", "description")
VALUES
    ('llm_config.manage', 'llm', 'LLM-Konfiguration für Smart Search und Intent Detection verwalten'),
    ('llm_config.view',   'llm', 'LLM-Konfiguration und Test-Status einsehen'),
    ('deflection.use',    'deflection', 'Intelligente Einstiegssuche und Ticket-Deflection nutzen'),
    ('deflection.view',   'deflection', 'Statistiken und Logs zur Ticket-Deflection einsehen')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

-- Admin erhält vollen Zugriff
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" IN ('llm_config.manage', 'llm_config.view', 'deflection.use', 'deflection.view')
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- Teamlead erhält Lese- und Nutzungszugriff
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'teamlead' AND p."slug" IN ('llm_config.view', 'deflection.use', 'deflection.view')
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- Revisor erhält Lesezugriff auf LLM-Config und Deflection-Logs
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'revisor' AND p."slug" IN ('llm_config.view', 'deflection.view')
ON CONFLICT ("role_id", "permission_id") DO NOTHING;

-- Alle Rollen erhalten standardmäßig die Nutzungsberechtigung für Deflection (deflection.use)
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE p."slug" = 'deflection.use'
ON CONFLICT ("role_id", "permission_id") DO NOTHING;
