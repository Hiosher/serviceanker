-- ============================================================================
-- Migration: 093_extend_contracts_documents_and_policies.sql (PostgreSQL 14+)
-- Feature: F-110 - Vertragsmanagement-Erweiterung: Optionale Kosten,
--                  Vertragsdokumente & Contract Health & Policies
-- ============================================================================

-- 1. Optionale Kosten-Erfassung pro Vertrag (contracts.has_costs) + einmaliger Backfill
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.columns
        WHERE table_schema = current_schema()
          AND table_name = 'contracts'
          AND column_name = 'has_costs'
    ) THEN
        ALTER TABLE "contracts"
            ADD COLUMN "has_costs" SMALLINT NOT NULL DEFAULT 1;
        UPDATE "contracts"
            SET "has_costs" = 0
            WHERE "cost_amount" IS NULL;
    END IF;
END $$;

-- 2. Kategorisierte Vertragsdokumente (contract_attachments)
CREATE TABLE IF NOT EXISTS "contract_attachments" (
    "id" SERIAL PRIMARY KEY,
    "contract_id" INTEGER NOT NULL,
    "uploaded_by_user_id" INTEGER NOT NULL,
    "document_category" VARCHAR(50) NOT NULL DEFAULT 'other',
    "description" VARCHAR(255) NULL DEFAULT NULL,
    "original_filename" VARCHAR(255) NOT NULL,
    "stored_filename" VARCHAR(255) NOT NULL,
    "mime_type" VARCHAR(120) NOT NULL,
    "file_size_bytes" INTEGER NOT NULL,
    "sha256_hash" CHAR(64) NOT NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "fk_ca_contract" FOREIGN KEY ("contract_id") REFERENCES "contracts" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_ca_user" FOREIGN KEY ("uploaded_by_user_id") REFERENCES "users" ("id") ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS "idx_ca_contract_created" ON "contract_attachments" ("contract_id", "created_at");
CREATE INDEX IF NOT EXISTS "idx_ca_contract_category" ON "contract_attachments" ("contract_id", "document_category");

-- 3. Contract Health & Policy Rules (contract_policy_rules)
CREATE TABLE IF NOT EXISTS "contract_policy_rules" (
    "id" SERIAL PRIMARY KEY,
    "code" VARCHAR(64) NOT NULL UNIQUE,
    "name" VARCHAR(150) NOT NULL,
    "description" TEXT NOT NULL,
    "severity" VARCHAR(20) NOT NULL DEFAULT 'warning',
    "filter_contract_type" VARCHAR(64) NULL DEFAULT NULL,
    "rule_type" VARCHAR(64) NOT NULL,
    "parameters" TEXT NULL DEFAULT NULL,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "is_system" SMALLINT NOT NULL DEFAULT 0,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "idx_cpr_active" ON "contract_policy_rules" ("is_active");
CREATE INDEX IF NOT EXISTS "idx_cpr_rule_type" ON "contract_policy_rules" ("rule_type");

-- 4. Contract Health & Policy Violations (contract_policy_violations)
CREATE TABLE IF NOT EXISTS "contract_policy_violations" (
    "id" SERIAL PRIMARY KEY,
    "rule_id" INTEGER NOT NULL,
    "contract_id" INTEGER NOT NULL,
    "violation_message" VARCHAR(500) NOT NULL,
    "detected_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "resolved_at" TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT "fk_ctrpv_rule" FOREIGN KEY ("rule_id") REFERENCES "contract_policy_rules" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_ctrpv_contract" FOREIGN KEY ("contract_id") REFERENCES "contracts" ("id") ON DELETE CASCADE,
    CONSTRAINT "uk_ctrpv_rule_contract" UNIQUE ("rule_id", "contract_id")
);
CREATE INDEX IF NOT EXISTS "idx_cpv_contract_resolved" ON "contract_policy_violations" ("contract_id", "resolved_at");
CREATE INDEX IF NOT EXISTS "idx_cpv_resolved" ON "contract_policy_violations" ("resolved_at");

-- 5. Standard-Policy-Regeln initial einfügen (9 aktive Systemregeln)
INSERT INTO "contract_policy_rules" (
    "code", "name", "description", "severity", "filter_contract_type", "rule_type", "parameters", "is_active", "is_system"
) VALUES
(
    'CTR_EXPIRED_ACTIVE',
    'Abgelaufener Vertrag noch aktiv',
    'Prüft, ob ein aktiver Vertrag ein Enddatum in der Vergangenheit besitzt.',
    'critical',
    NULL,
    'expired_while_active',
    NULL,
    1,
    1
),
(
    'CTR_DEADLINE_CRITICAL',
    'Kritische oder verpasste Kündigungsfrist (<= 30 Tage)',
    'Prüft, ob der Kündigungsstichtag eines aktiven Vertrags überschritten ist oder in maximal 30 Tagen erreicht wird.',
    'warning',
    NULL,
    'cancellation_deadline_approaching',
    '{"max_days":30}',
    1,
    1
),
(
    'CTR_INACTIVE_OWNER',
    'Verantwortlicher Benutzer inaktiv',
    'Prüft, ob der zugeordnete Vertragsverantwortliche noch ein aktives Benutzerkonto besitzt.',
    'critical',
    NULL,
    'inactive_responsible_user',
    NULL,
    1,
    1
),
(
    'CTR_MISSING_MAIN_DOC',
    'Fehlendes Hauptvertrags-Dokument',
    'Prüft, ob für aktive Verträge mindestens ein Dokument der Kategorie Hauptvertrag hinterlegt ist.',
    'warning',
    NULL,
    'missing_document',
    '{"document_category":"main_contract"}',
    1,
    1
),
(
    'CTR_MISSING_AVV_SAAS',
    'Fehlende AVV / Datenschutzvereinbarung (SaaS)',
    'Prüft, ob für aktive SaaS-Abonnements ein Dokument der Kategorie AVV / Datenschutz hinterlegt ist.',
    'warning',
    'saas',
    'missing_document',
    '{"document_category":"avv_gdpr"}',
    1,
    1
),
(
    'CTR_DECOMMISSIONED_CI',
    'Ausgemustertes CMDB-Asset verknüpft',
    'Prüft, ob ein aktiver Vertrag noch mit einem ausgemusterten oder stillgelegten Configuration Item verknüpft ist.',
    'warning',
    NULL,
    'decommissioned_asset_linked',
    NULL,
    1,
    1
),
(
    'CTR_MISSING_COST_AMOUNT',
    'Fehlender Kostenbetrag bei kostenpflichtigem Vertrag',
    'Prüft, ob bei aktiven Verträgen mit aktivierter Kosten-Erfassung ein Kostenbetrag hinterlegt ist.',
    'info',
    NULL,
    'missing_cost_amount',
    NULL,
    1,
    1
),
(
    'CTR_STALE_REVIEW',
    'Vertrag lange ungeprüft (> 365 Tage)',
    'Prüft, ob ein aktiver Vertrag seit mehr als 365 Tagen nicht mehr aktualisiert oder geprüft wurde.',
    'info',
    NULL,
    'stale_contract_review',
    '{"max_days":365}',
    1,
    1
),
(
    'CTR_LICENSE_NON_COMPLIANT',
    'Verknüpfter Lizenzpool nicht konform',
    'Prüft, ob ein aktiver Vertrag mit einem überbuchten oder abgelaufenen Software-Lizenzpool verknüpft ist.',
    'critical',
    NULL,
    'license_non_compliant',
    NULL,
    1,
    1
)
ON CONFLICT ("code") DO NOTHING;

-- 6. Neue RBAC-Berechtigung: contract.policy_manage
INSERT INTO "permissions" ("slug", "module", "description")
VALUES ('contract.policy_manage', 'contract_and_license_management', 'Vertrags-Health & Policy-Regeln verwalten und Audits manuell ausführen')
ON CONFLICT ("slug") DO UPDATE SET "module" = EXCLUDED."module", "description" = EXCLUDED."description";

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" IN ('admin', 'teamlead', 'asset_manager')
  AND p."slug" = 'contract.policy_manage'
ON CONFLICT DO NOTHING;
