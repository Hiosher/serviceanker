-- ============================================================================
-- Migration: 002_create_tickets_and_comments.sql
-- Beschreibung: Ticketing-Kern, dynamischer Service-Katalog, Kommentare,
--               Dateianhänge & Agent Collision Detection (Meilenstein 2)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabelle: service_catalog_items (Vorlagen für Service Requests inkl. JSONB-Schema)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "service_catalog_items" (
    "id" SERIAL PRIMARY KEY,
    "slug" VARCHAR(100) NOT NULL UNIQUE ,
    "name" VARCHAR(150) NOT NULL ,
    "category" VARCHAR(100) NOT NULL ,
    "description" TEXT NOT NULL ,
    "form_schema" JSONB NOT NULL ,
    "default_impact" VARCHAR(20) NOT NULL DEFAULT 'low',
    "default_urgency" VARCHAR(20) NOT NULL DEFAULT 'medium',
    "default_priority" VARCHAR(30) NOT NULL DEFAULT 'p3_medium',
    "requires_approval" SMALLINT NOT NULL DEFAULT 0,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "idx_catalog_category" ON "service_catalog_items" ("category");
CREATE INDEX IF NOT EXISTS "idx_catalog_active" ON "service_catalog_items" ("is_active");

-- ----------------------------------------------------------------------------
-- 2. Tabelle: tickets (Strikte Trennung Incident vs. Service Request, Optimistic Locking)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "tickets" (
    "id" SERIAL PRIMARY KEY,
    "ticket_number" VARCHAR(32) NOT NULL UNIQUE ,
    "type" VARCHAR(30) NOT NULL ,
    "catalog_item_id" INTEGER NULL ,
    "requester_id" INTEGER NOT NULL ,
    "assigned_agent_id" INTEGER NULL ,
    "master_ticket_id" INTEGER NULL ,
    "title" VARCHAR(255) NOT NULL,
    "description" TEXT NOT NULL,
    "category" VARCHAR(100) NOT NULL,
    "status" VARCHAR(40) NOT NULL DEFAULT 'new' ,
    "impact" VARCHAR(20) NOT NULL DEFAULT 'medium' ,
    "urgency" VARCHAR(20) NOT NULL DEFAULT 'medium' ,
    "priority" VARCHAR(30) NOT NULL DEFAULT 'p3_medium' ,
    "custom_fields" JSONB NULL ,
    "resolution_summary" TEXT NULL ,
    "version" INTEGER NOT NULL DEFAULT 1 ,
    "resolved_at" TIMESTAMP NULL DEFAULT NULL,
    "closed_at" TIMESTAMP NULL DEFAULT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ,
    CONSTRAINT "fk_tickets_catalog" FOREIGN KEY ("catalog_item_id") REFERENCES "service_catalog_items" ("id") ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT "fk_tickets_requester" FOREIGN KEY ("requester_id") REFERENCES "users" ("id") ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT "fk_tickets_agent" FOREIGN KEY ("assigned_agent_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_tickets_master" FOREIGN KEY ("master_ticket_id") REFERENCES "tickets" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_tickets_type_status" ON "tickets" ("type", "status");
CREATE INDEX IF NOT EXISTS "idx_tickets_priority" ON "tickets" ("priority");
CREATE INDEX IF NOT EXISTS "idx_tickets_requester" ON "tickets" ("requester_id");
CREATE INDEX IF NOT EXISTS "idx_tickets_agent" ON "tickets" ("assigned_agent_id");
CREATE INDEX IF NOT EXISTS "idx_tickets_created" ON "tickets" ("created_at");
CREATE INDEX IF NOT EXISTS "ft_tickets_search" ON "tickets" USING GIN (to_tsvector('simple', COALESCE("title", '') || ' ' || COALESCE("description", '')));

-- ----------------------------------------------------------------------------
-- 3. Tabelle: ticket_comments (Öffentliche Kundenkommunikation vs. interne Agenten-Notizen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "ticket_comments" (
    "id" SERIAL PRIMARY KEY,
    "ticket_id" INTEGER NOT NULL,
    "author_id" INTEGER NOT NULL,
    "body" TEXT NOT NULL,
    "is_internal" SMALLINT NOT NULL DEFAULT 0,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_comments_ticket" FOREIGN KEY ("ticket_id") REFERENCES "tickets" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_comments_author" FOREIGN KEY ("author_id") REFERENCES "users" ("id") ON DELETE RESTRICT ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_comments_ticket" ON "ticket_comments" ("ticket_id", "is_internal", "created_at");
CREATE INDEX IF NOT EXISTS "idx_comments_author" ON "ticket_comments" ("author_id");

-- ----------------------------------------------------------------------------
-- 4. Tabelle: ticket_attachments (Sicheres Dateianhang-Management außerhalb von public/)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "ticket_attachments" (
    "id" SERIAL PRIMARY KEY,
    "ticket_id" INTEGER NOT NULL,
    "comment_id" INTEGER NULL,
    "uploaded_by_user_id" INTEGER NOT NULL,
    "original_filename" VARCHAR(255) NOT NULL ,
    "stored_uuid_filename" VARCHAR(100) NOT NULL UNIQUE ,
    "mime_type" VARCHAR(120) NOT NULL ,
    "size_bytes" INTEGER NOT NULL,
    "sha256_hash" CHAR(64) NOT NULL ,
    "is_internal" SMALLINT NOT NULL DEFAULT 0,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_attachments_ticket" FOREIGN KEY ("ticket_id") REFERENCES "tickets" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_attachments_comment" FOREIGN KEY ("comment_id") REFERENCES "ticket_comments" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_attachments_uploader" FOREIGN KEY ("uploaded_by_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_attachments_ticket" ON "ticket_attachments" ("ticket_id", "is_internal");
CREATE INDEX IF NOT EXISTS "idx_attachments_comment" ON "ticket_attachments" ("comment_id");

-- ----------------------------------------------------------------------------
-- 5. Tabelle: ticket_locks (Agent Collision Detection via Fetch-Heartbeat)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS "ticket_locks" (
    "ticket_id" INTEGER NOT NULL,
    "user_id" INTEGER NOT NULL,
    "mode" VARCHAR(20) NOT NULL DEFAULT 'viewing' ,
    "last_heartbeat_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY ("ticket_id", "user_id"),
    CONSTRAINT "fk_locks_ticket" FOREIGN KEY ("ticket_id") REFERENCES "tickets" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_locks_user" FOREIGN KEY ("user_id") REFERENCES "users" ("id") ON DELETE CASCADE ON UPDATE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_locks_heartbeat" ON "ticket_locks" ("ticket_id", "last_heartbeat_at");

