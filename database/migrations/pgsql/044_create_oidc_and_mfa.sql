-- ============================================================================
-- Migration: 044_create_oidc_and_mfa.sql (PostgreSQL)
-- Feature: F-007 - OIDC / OAuth2 Single Sign-On (SSO) & Multi-Faktor-Authentifizierung (MFA)
-- ============================================================================

CREATE TABLE IF NOT EXISTS "oidc_configs" (
    "id" SERIAL PRIMARY KEY,
    "provider_name" VARCHAR(100) NOT NULL DEFAULT 'Enterprise SSO',
    "is_enabled" SMALLINT NOT NULL DEFAULT 0,
    "discovery_url" VARCHAR(255) NOT NULL,
    "client_id" VARCHAR(150) NOT NULL,
    "client_secret_encrypted" TEXT NOT NULL,
    "scopes" VARCHAR(255) NOT NULL DEFAULT 'openid profile email',
    "claim_mapping" JSONB NOT NULL,
    "default_role_id" INTEGER NOT NULL,
    "enforce_mfa_roles" JSONB NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_oidc_role" FOREIGN KEY ("default_role_id") REFERENCES "roles" ("id") ON DELETE RESTRICT
);

ALTER TABLE "users"
    ADD COLUMN IF NOT EXISTS "oidc_sub" VARCHAR(191) NULL UNIQUE,
    ADD COLUMN IF NOT EXISTS "totp_secret_encrypted" TEXT NULL,
    ADD COLUMN IF NOT EXISTS "totp_enabled" SMALLINT NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS "totp_recovery_codes_hash" JSONB NULL;

INSERT INTO "permissions" ("slug", "module", "description") VALUES
('auth_security.manage', 'auth_security', 'OIDC Single Sign-On und globale MFA-Richtlinien verwalten sowie MFA für Benutzer zurücksetzen'),
('auth_security.view', 'auth_security', 'Sicherheitskonfigurationen und SSO/MFA-Audit-Logs revisionssicher einsehen'),
('user.self_mfa', 'auth_security', 'Eigenes Benutzerkonto mit TOTP-Zwei-Faktor-Authentifizierung verknüpfen und Recovery-Codes generieren')
ON CONFLICT ("slug") DO UPDATE SET "module" = EXCLUDED."module", "description" = EXCLUDED."description";

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" IN (
    'auth_security.manage', 'auth_security.view', 'user.self_mfa'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'revisor' AND p."slug" IN (
    'auth_security.view', 'user.self_mfa'
)
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" IN ('teamlead', 'agent', 'approver', 'requester') AND p."slug" IN (
    'user.self_mfa'
)
ON CONFLICT DO NOTHING;

