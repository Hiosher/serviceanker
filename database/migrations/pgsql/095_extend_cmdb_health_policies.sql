-- ============================================================================
-- Migration: 095_extend_cmdb_health_policies.sql (PostgreSQL 14+)
-- Feature: F-113 - Konfigurierbare CMDB Health & Policies (Regel-Baukasten,
--                  erweiterte Prüftypen, Multi-CI-Typ-/Status-Filter & RBAC)
-- ============================================================================

-- 1. Schema-Erweiterung ci_policy_rules
ALTER TABLE "ci_policy_rules"
    ALTER COLUMN "code" TYPE VARCHAR(64),
    ALTER COLUMN "filter_ci_type" TYPE TEXT,
    ALTER COLUMN "rule_type" TYPE VARCHAR(64);

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema()
          AND table_name = 'ci_policy_rules'
          AND column_name = 'filter_ci_status'
    ) THEN
        ALTER TABLE "ci_policy_rules"
            ADD COLUMN "filter_ci_status" VARCHAR(32) NULL DEFAULT NULL;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema()
          AND table_name = 'ci_policy_rules'
          AND column_name = 'is_system'
    ) THEN
        ALTER TABLE "ci_policy_rules"
            ADD COLUMN "is_system" SMALLINT NOT NULL DEFAULT 0;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema()
          AND table_name = 'ci_policy_rules'
          AND column_name = 'updated_at'
    ) THEN
        ALTER TABLE "ci_policy_rules"
            ADD COLUMN "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS "idx_cpr_cmdb_rule_type" ON "ci_policy_rules" ("rule_type");

-- 2. Schema-Erweiterung ci_policy_violations
ALTER TABLE "ci_policy_violations"
    ALTER COLUMN "violation_message" TYPE VARCHAR(500);

CREATE INDEX IF NOT EXISTS "idx_ci_pv_ci_resolved" ON "ci_policy_violations" ("ci_id", "resolved_at");

-- 3. Bestehende 4 Standardregeln als Systemregeln markieren & RULE_CONTRACT-Alt-Bug beheben
UPDATE "ci_policy_rules"
SET "is_system" = 1
WHERE "code" IN ('RULE_OWNER', 'RULE_RELATION', 'RULE_CONTRACT', 'RULE_STALE');

UPDATE "ci_policy_rules"
SET "filter_ci_type" = '["server","workstation","network"]',
    "filter_ci_status" = COALESCE("filter_ci_status", 'operational'),
    "description" = CASE
        WHEN "description" = 'Prüft, ob für produktive Hardware-Assets ein aktiver Wartungsvertrag verknüpft ist.'
        THEN 'Prüft, ob für produktive Server-, Workstation- oder Netzwerk-Assets ein aktiver Wartungs- oder Supportvertrag verknüpft ist.'
        ELSE "description"
    END
WHERE "code" = 'RULE_CONTRACT'
  AND "filter_ci_type" = 'hardware';

-- 4. 6 neue geschützte Standardregeln (initial deaktiviert: is_active = 0)
INSERT INTO "ci_policy_rules" (
    "code", "name", "description", "severity", "filter_ci_type", "filter_ci_status", "rule_type", "parameters", "is_active", "is_system"
) VALUES
(
    'RULE_INACTIVE_OWNER',
    'Inaktiver Verantwortlicher oder unbesetzte Stelle',
    'Prüft, ob zugeordnete Verantwortliche (Tech-/Business-Owner, Berechtigungsmanager) noch aktiv sind und zugeordnete Stellen mindestens einen aktiven Stelleninhaber besitzen.',
    'critical',
    NULL,
    NULL,
    'inactive_owner',
    NULL,
    0,
    1
),
(
    'RULE_MISSING_ASSET_TAG',
    'Fehlende Inventarnummer (Asset-Tag)',
    'Prüft, ob für Server-, Workstation- oder Netzwerk-Assets eine Inventarnummer (Asset-Tag) hinterlegt ist.',
    'info',
    '["server","workstation","network"]',
    NULL,
    'missing_field',
    '{"field_key":"core:asset_tag"}'::jsonb,
    0,
    1
),
(
    'RULE_MISSING_BASELINE',
    'Fehlende freigegebene Baseline',
    'Prüft, ob ein produktives CI in mindestens einer genehmigten oder aktiven Configuration Baseline erfasst ist.',
    'warning',
    NULL,
    'operational',
    'missing_baseline',
    NULL,
    0,
    1
),
(
    'RULE_OPEN_DRIFT',
    'Offener Configuration Drift',
    'Prüft, ob für das CI unaufgelöste Konfigurationsabweichungen (Drifts) vorliegen.',
    'warning',
    NULL,
    NULL,
    'open_drift',
    '{"max_days":0}'::jsonb,
    0,
    1
),
(
    'RULE_UNKNOWN_ACCESS_CONTROL',
    'Ungeklärter Zugriffskontroll-Status',
    'Prüft, ob am CI bereits geklärt wurde, ob es ein Berechtigungssystem für die Rezertifizierung darstellt.',
    'warning',
    NULL,
    NULL,
    'unknown_access_control',
    NULL,
    0,
    1
),
(
    'RULE_EXPOSED_CRITICAL',
    'Exponiertes / hochkritisches CI ohne Mindest-Absicherung',
    'Prüft, ob exponierte CIs (Internet/DMZ) ab hoher Kritikalität über Verantwortlichen, freigegebene Baseline und geklärte Zugriffskontrolle verfügen.',
    'critical',
    NULL,
    'operational',
    'exposed_critical_ci',
    '{"min_criticality":"high","network_exposures":["internet_exposed","dmz"],"required_safeguards":["owner","baseline","access_control_classified"]}'::jsonb,
    0,
    1
)
ON CONFLICT ("code") DO NOTHING;

-- 5. RBAC: cmdb.policy_manage standardmäßig auch an teamlead & asset_manager vergeben
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" IN ('admin', 'teamlead', 'asset_manager')
  AND p."slug" = 'cmdb.policy_manage'
ON CONFLICT DO NOTHING;
