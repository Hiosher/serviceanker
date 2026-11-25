-- ============================================================================
-- Migration: 004_create_cmdb_and_approvals.sql
-- Beschreibung: Meilenstein 4 – CMDB, CI-Abhängigkeiten, Ticket-Asset-Verknüpfung,
--               mehrstufige Approvals, Problem Management (KEDB) & Knowledge Base
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: configuration_items (CMDB Basis-Assets)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "configuration_items" (
    "id" SERIAL PRIMARY KEY,
    "ci_number" VARCHAR(32) NOT NULL UNIQUE ,
    "name" VARCHAR(255) NOT NULL ,
    "type" VARCHAR(40) NOT NULL ,
    "status" VARCHAR(40) NOT NULL DEFAULT 'operational' ,
    "owner_id" INTEGER NULL ,
    "location" VARCHAR(150) NULL ,
    "ip_address" VARCHAR(45) NULL ,
    "attributes" JSONB NULL ,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    CONSTRAINT "fk_ci_owner" FOREIGN KEY ("owner_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_ci_type" ON "configuration_items" ("type");
CREATE INDEX IF NOT EXISTS "idx_ci_status" ON "configuration_items" ("status");
CREATE INDEX IF NOT EXISTS "idx_ci_owner" ON "configuration_items" ("owner_id");

-- ----------------------------------------------------------------------------
-- 2. Tabelle: ci_relationships (Topologie & Abhängigkeiten zwischen CIs)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "ci_relationships" (
    "id" SERIAL PRIMARY KEY,
    "parent_ci_id" INTEGER NOT NULL ,
    "child_ci_id" INTEGER NOT NULL ,
    "relation_type" VARCHAR(40) NOT NULL ,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "uq_ci_relationship" UNIQUE ("parent_ci_id", "child_ci_id", "relation_type"),
    CONSTRAINT "fk_rel_parent" FOREIGN KEY ("parent_ci_id") REFERENCES "configuration_items" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_rel_child" FOREIGN KEY ("child_ci_id") REFERENCES "configuration_items" ("id") ON DELETE CASCADE ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_rel_parent" ON "ci_relationships" ("parent_ci_id");
CREATE INDEX IF NOT EXISTS "idx_rel_child" ON "ci_relationships" ("child_ci_id");

-- ----------------------------------------------------------------------------
-- 3. Kreuztabelle: ticket_asset_links (Verknüpfung Ticket <-> CI für Root Cause Analysis)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "ticket_asset_links" (
    "id" SERIAL PRIMARY KEY,
    "ticket_id" INTEGER NOT NULL,
    "ci_id" INTEGER NOT NULL,
    "impact_type" VARCHAR(40) NOT NULL DEFAULT 'affected' ,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "uq_ticket_ci" UNIQUE ("ticket_id", "ci_id"),
    CONSTRAINT "fk_tal_ticket" FOREIGN KEY ("ticket_id") REFERENCES "tickets" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_tal_ci" FOREIGN KEY ("ci_id") REFERENCES "configuration_items" ("id") ON DELETE RESTRICT ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_link_ticket" ON "ticket_asset_links" ("ticket_id");
CREATE INDEX IF NOT EXISTS "idx_link_ci" ON "ticket_asset_links" ("ci_id");

-- ----------------------------------------------------------------------------
-- 4. Tabelle: ticket_approvals (Mehrstufige Genehmigungsworkflows für Requests & Changes)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "ticket_approvals" (
    "id" SERIAL PRIMARY KEY,
    "ticket_id" INTEGER NOT NULL,
    "step_number" SMALLINT NOT NULL DEFAULT 1,
    "approver_id" INTEGER NULL ,
    "role_slug" VARCHAR(50) NOT NULL DEFAULT 'approver' ,
    "status" VARCHAR(30) NOT NULL DEFAULT 'pending' ,
    "comment" TEXT NULL ,
    "decided_at" TIMESTAMP NULL DEFAULT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_appr_ticket" FOREIGN KEY ("ticket_id") REFERENCES "tickets" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_appr_user" FOREIGN KEY ("approver_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_appr_ticket" ON "ticket_approvals" ("ticket_id");
CREATE INDEX IF NOT EXISTS "idx_appr_status" ON "ticket_approvals" ("status");
CREATE INDEX IF NOT EXISTS "idx_appr_step" ON "ticket_approvals" ("step_number");

-- ----------------------------------------------------------------------------
-- 5. Tabelle: known_errors (Problem Management: KEDB - Known Error Database)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "known_errors" (
    "id" SERIAL PRIMARY KEY,
    "kedb_number" VARCHAR(32) NOT NULL UNIQUE ,
    "problem_ticket_id" INTEGER NULL ,
    "title" VARCHAR(255) NOT NULL,
    "root_cause" TEXT NOT NULL ,
    "workaround" TEXT NOT NULL ,
    "status" VARCHAR(40) NOT NULL DEFAULT 'workaround_available' ,
    "created_by" INTEGER NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    CONSTRAINT "fk_kedb_problem" FOREIGN KEY ("problem_ticket_id") REFERENCES "tickets" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_kedb_author" FOREIGN KEY ("created_by") REFERENCES "users" ("id") ON DELETE RESTRICT ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_kedb_problem" ON "known_errors" ("problem_ticket_id");
CREATE INDEX IF NOT EXISTS "idx_kedb_status" ON "known_errors" ("status");

-- ----------------------------------------------------------------------------
-- 6. Tabelle: kb_articles (Wissensdatenbank für Self-Service & Ticket Deflection)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "kb_articles" (
    "id" SERIAL PRIMARY KEY,
    "title" VARCHAR(255) NOT NULL,
    "slug" VARCHAR(255) NOT NULL UNIQUE,
    "category" VARCHAR(100) NOT NULL,
    "content" TEXT NOT NULL ,
    "solution" TEXT NULL ,
    "is_public" SMALLINT NOT NULL DEFAULT 1,
    "author_id" INTEGER NOT NULL,
    "view_count" INTEGER NOT NULL DEFAULT 0,
    "helpful_count" INTEGER NOT NULL DEFAULT 0,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    CONSTRAINT "fk_kb_author" FOREIGN KEY ("author_id") REFERENCES "users" ("id") ON DELETE RESTRICT ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_kb_category" ON "kb_articles" ("category");
CREATE INDEX IF NOT EXISTS "idx_kb_public" ON "kb_articles" ("is_public");
CREATE INDEX IF NOT EXISTS "idx_kb_search" ON "kb_articles" USING GIN (to_tsvector('simple', COALESCE("title", '') || ' ' || COALESCE("content", '')));

