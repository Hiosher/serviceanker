-- ============================================================================
-- Migration: 029_create_audit_view_ip_permission_and_dual_control.sql (PostgreSQL)
-- Feature: Separates Recht für IP-Sichtbarkeit & technisches Vier-Augen-Prinzip
-- ============================================================================

INSERT INTO "permissions" ("slug", "module", "description")
VALUES ('audit.view_ip', 'audit', 'Einsicht in ungekürzte IP-Adressen im Änderungsprotokoll und Revisions-Cockpit (Vier-Augen-Prinzip)')
ON CONFLICT ("slug") DO UPDATE SET "module" = EXCLUDED."module", "description" = EXCLUDED."description";

CREATE TABLE IF NOT EXISTS "permission_grant_requests" (
    "id" SERIAL PRIMARY KEY,
    "permission_slug" VARCHAR(100) NOT NULL,
    "role_id" INTEGER NOT NULL,
    "requested_by_user_id" INTEGER NOT NULL,
    "status" VARCHAR(30) NOT NULL DEFAULT 'pending',
    "reason" TEXT NULL,
    "reviewed_by_user_id" INTEGER NULL,
    "reviewed_at" TIMESTAMP NULL DEFAULT NULL,
    "review_comment" TEXT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_pgr_role" FOREIGN KEY ("role_id") REFERENCES "roles" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_pgr_requester" FOREIGN KEY ("requested_by_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT "fk_pgr_reviewer" FOREIGN KEY ("reviewed_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS "idx_pgr_status" ON "permission_grant_requests" ("status");
CREATE INDEX IF NOT EXISTS "idx_pgr_perm_role" ON "permission_grant_requests" ("permission_slug", "role_id");
CREATE INDEX IF NOT EXISTS "idx_pgr_requester" ON "permission_grant_requests" ("requested_by_user_id");
