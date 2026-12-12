-- ============================================================================
-- Migration: 074_add_ticket_collaboration_and_adhoc_approvals.sql (PostgreSQL)
-- Feature: F-077 - Ticket-Kollaboration (Hinzuziehen & Zuarbeiten) und Ad-hoc-Genehmigungen
-- ============================================================================

-- 1. Neue Tabelle: ticket_collaborations
CREATE TABLE IF NOT EXISTS "ticket_collaborations" (
    "id" SERIAL PRIMARY KEY,
    "ticket_id" INTEGER NOT NULL,
    "target_type" VARCHAR(30) NOT NULL,
    "target_user_id" INTEGER NULL,
    "target_custom_group_id" INTEGER NULL,
    "target_ldap_group_name" VARCHAR(150) NULL,
    "target_position_id" INTEGER NULL,
    "target_service_center_id" INTEGER NULL,
    "request_note" TEXT NOT NULL,
    "status" VARCHAR(20) NOT NULL DEFAULT 'open',
    "requested_by_user_id" INTEGER NOT NULL,
    "completed_by_user_id" INTEGER NULL,
    "completion_note" TEXT NULL,
    "completed_at" TIMESTAMP NULL DEFAULT NULL,
    "removed_by_user_id" INTEGER NULL,
    "removal_reason" TEXT NULL,
    "removed_at" TIMESTAMP NULL DEFAULT NULL,
    "confidential_acknowledged" SMALLINT NOT NULL DEFAULT 0,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_tcollab_ticket" FOREIGN KEY ("ticket_id") REFERENCES "tickets" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_tcollab_target_user" FOREIGN KEY ("target_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_tcollab_target_group" FOREIGN KEY ("target_custom_group_id") REFERENCES "custom_groups" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_tcollab_target_pos" FOREIGN KEY ("target_position_id") REFERENCES "org_positions" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_tcollab_target_sc" FOREIGN KEY ("target_service_center_id") REFERENCES "service_centers" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_tcollab_req_by" FOREIGN KEY ("requested_by_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT "fk_tcollab_comp_by" FOREIGN KEY ("completed_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT "fk_tcollab_rem_by" FOREIGN KEY ("removed_by_user_id") REFERENCES "users" ("id") ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS "idx_tcollab_ticket_status" ON "ticket_collaborations" ("ticket_id", "status");
CREATE INDEX IF NOT EXISTS "idx_tcollab_target_user" ON "ticket_collaborations" ("target_user_id", "status");
CREATE INDEX IF NOT EXISTS "idx_tcollab_target_group" ON "ticket_collaborations" ("target_custom_group_id", "status");
CREATE INDEX IF NOT EXISTS "idx_tcollab_target_pos" ON "ticket_collaborations" ("target_position_id", "status");
CREATE INDEX IF NOT EXISTS "idx_tcollab_target_sc" ON "ticket_collaborations" ("target_service_center_id", "status");

-- 2. Erweiterung: ticket_approvals
ALTER TABLE "ticket_approvals" ADD COLUMN IF NOT EXISTS "is_adhoc" SMALLINT NOT NULL DEFAULT 0;
ALTER TABLE "ticket_approvals" ADD COLUMN IF NOT EXISTS "title" VARCHAR(200) NULL;
ALTER TABLE "ticket_approvals" ADD COLUMN IF NOT EXISTS "request_reason" TEXT NULL;
ALTER TABLE "ticket_approvals" ADD COLUMN IF NOT EXISTS "requested_by_user_id" INTEGER NULL;
ALTER TABLE "ticket_approvals" ADD COLUMN IF NOT EXISTS "required_approvals_count" SMALLINT NOT NULL DEFAULT 1;
ALTER TABLE "ticket_approvals" ADD COLUMN IF NOT EXISTS "cancelled_by_user_id" INTEGER NULL;
ALTER TABLE "ticket_approvals" ADD COLUMN IF NOT EXISTS "cancellation_reason" TEXT NULL;
ALTER TABLE "ticket_approvals" ADD COLUMN IF NOT EXISTS "cancelled_at" TIMESTAMP NULL DEFAULT NULL;
ALTER TABLE "ticket_approvals" ADD COLUMN IF NOT EXISTS "confidential_acknowledged" SMALLINT NOT NULL DEFAULT 0;

CREATE INDEX IF NOT EXISTS "idx_appr_requested_by" ON "ticket_approvals" ("requested_by_user_id");

-- 3. Neue Tabelle: ticket_approval_votes
CREATE TABLE IF NOT EXISTS "ticket_approval_votes" (
    "id" SERIAL PRIMARY KEY,
    "approval_id" INTEGER NOT NULL,
    "voter_user_id" INTEGER NOT NULL,
    "decision" VARCHAR(20) NOT NULL,
    "comment" TEXT NULL,
    "is_deputy_decision" SMALLINT NOT NULL DEFAULT 0,
    "deputy_type" VARCHAR(50) NULL,
    "decided_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "uq_ticket_approval_vote_user" UNIQUE ("approval_id", "voter_user_id"),
    CONSTRAINT "fk_tav_approval" FOREIGN KEY ("approval_id") REFERENCES "ticket_approvals" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_tav_voter" FOREIGN KEY ("voter_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS "idx_tav_approval" ON "ticket_approval_votes" ("approval_id");
CREATE INDEX IF NOT EXISTS "idx_tav_voter" ON "ticket_approval_votes" ("voter_user_id");

-- 4. Neue RBAC-Berechtigungen & Standard-Rollenzuordnungen
INSERT INTO "permissions" ("slug", "module", "description") VALUES
    ('ticket.collaborate', 'ticket', 'Andere Benutzer, Gruppen, IRM-Stellen und Service-Center als Zuarbeiter zu Tickets hinzuziehen'),
    ('ticket.approval.request', 'ticket', 'Ad-hoc-Genehmigungen in der Ticket-Bearbeitung einholen und stornieren')
ON CONFLICT ("slug") DO UPDATE SET "module" = EXCLUDED."module", "description" = EXCLUDED."description";

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE p."slug" IN ('ticket.collaborate', 'ticket.approval.request')
  AND r."slug" IN ('admin', 'teamlead', 'agent')
ON CONFLICT DO NOTHING;
