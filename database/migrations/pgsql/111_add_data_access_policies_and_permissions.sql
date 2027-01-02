-- ============================================================================
-- Migration 111 (PostgreSQL): Granulare Zielobjekt-Berechtigungen & Domain-RBAC für /data (F-134)
-- ============================================================================

CREATE TABLE IF NOT EXISTS "data_access_policies" (
    "id" SERIAL PRIMARY KEY,
    "role_id" INTEGER NOT NULL,
    "domain" VARCHAR(64) NOT NULL,
    "entity_type" VARCHAR(64) NOT NULL,
    "can_import" BOOLEAN NOT NULL DEFAULT FALSE,
    "can_export" BOOLEAN NOT NULL DEFAULT FALSE,
    "can_manage_templates" BOOLEAN NOT NULL DEFAULT FALSE,
    "updated_by" INTEGER NULL,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT "uq_dap_role_domain_entity" UNIQUE ("role_id", "domain", "entity_type"),
    CONSTRAINT "fk_dap_role" FOREIGN KEY ("role_id") REFERENCES "roles" ("id") ON DELETE CASCADE,
    CONSTRAINT "fk_dap_updated_by" FOREIGN KEY ("updated_by") REFERENCES "users" ("id") ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS "idx_dap_domain_entity" ON "data_access_policies" ("domain", "entity_type");

INSERT INTO "permissions" ("slug", "module", "description", "requires_dual_control")
SELECT 'data.policies.manage', 'data', 'Granulare Zielobjekt-Berechtigungsmatrix fuer Import, Export und Vorlagen je Rolle verwalten', 1
WHERE NOT EXISTS (SELECT 1 FROM "permissions" WHERE "slug" = 'data.policies.manage');

INSERT INTO "permissions" ("slug", "module", "description", "requires_dual_control")
SELECT 'data.locations.import', 'data', 'Hierarchische Standorte, Gebaeude, Etagen und Raeume importieren', 0
WHERE NOT EXISTS (SELECT 1 FROM "permissions" WHERE "slug" = 'data.locations.import');

INSERT INTO "permissions" ("slug", "module", "description", "requires_dual_control")
SELECT 'data.locations.export', 'data', 'Hierarchische Standorte, Gebaeude, Etagen und Raeume exportieren', 0
WHERE NOT EXISTS (SELECT 1 FROM "permissions" WHERE "slug" = 'data.locations.export');

INSERT INTO "permissions" ("slug", "module", "description", "requires_dual_control")
SELECT 'data.contracts.import', 'data', 'Vertraege und Software-Lizenzen importieren', 0
WHERE NOT EXISTS (SELECT 1 FROM "permissions" WHERE "slug" = 'data.contracts.import');

INSERT INTO "permissions" ("slug", "module", "description", "requires_dual_control")
SELECT 'data.contracts.export', 'data', 'Vertraege und Software-Lizenzen exportieren', 0
WHERE NOT EXISTS (SELECT 1 FROM "permissions" WHERE "slug" = 'data.contracts.export');

INSERT INTO "permissions" ("slug", "module", "description", "requires_dual_control")
SELECT 'data.users.import', 'data', 'Benutzer-Stammdaten und benutzerdefinierte Gruppen importieren (ohne 4AP-Eskalation)', 1
WHERE NOT EXISTS (SELECT 1 FROM "permissions" WHERE "slug" = 'data.users.import');

INSERT INTO "permissions" ("slug", "module", "description", "requires_dual_control")
SELECT 'data.users.export', 'data', 'Benutzer-Stammdaten und benutzerdefinierte Gruppen exportieren (ohne Zugangsdaten)', 0
WHERE NOT EXISTS (SELECT 1 FROM "permissions" WHERE "slug" = 'data.users.export');

INSERT INTO "permissions" ("slug", "module", "description", "requires_dual_control")
SELECT 'data.knowledge.import', 'data', 'Wissensdatenbank-Artikel importieren', 0
WHERE NOT EXISTS (SELECT 1 FROM "permissions" WHERE "slug" = 'data.knowledge.import');

INSERT INTO "permissions" ("slug", "module", "description", "requires_dual_control")
SELECT 'data.knowledge.export', 'data', 'Wissensdatenbank-Artikel exportieren', 0
WHERE NOT EXISTS (SELECT 1 FROM "permissions" WHERE "slug" = 'data.knowledge.export');

INSERT INTO "permissions" ("slug", "module", "description", "requires_dual_control")
SELECT 'data.service_desk.import', 'data', 'Service-Desk-Stammdaten (Kategorien, Textbausteine, Service-Center) importieren', 0
WHERE NOT EXISTS (SELECT 1 FROM "permissions" WHERE "slug" = 'data.service_desk.import');

INSERT INTO "permissions" ("slug", "module", "description", "requires_dual_control")
SELECT 'data.service_desk.export', 'data', 'Service-Desk-Stammdaten (Kategorien, Textbausteine, Service-Center) exportieren', 0
WHERE NOT EXISTS (SELECT 1 FROM "permissions" WHERE "slug" = 'data.service_desk.export');

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
INNER JOIN "permissions" p ON p."slug" IN (
    'data.policies.manage',
    'data.locations.import', 'data.locations.export',
    'data.contracts.import', 'data.contracts.export',
    'data.users.import', 'data.users.export',
    'data.knowledge.import', 'data.knowledge.export',
    'data.service_desk.import', 'data.service_desk.export'
)
WHERE r."slug" = 'admin'
  AND NOT EXISTS (
      SELECT 1 FROM "role_permissions" rp
      WHERE rp."role_id" = r."id" AND rp."permission_id" = p."id"
  );

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
INNER JOIN "permissions" p ON p."slug" IN (
    'data.locations.export',
    'data.contracts.export',
    'data.knowledge.export'
)
WHERE r."slug" = 'teamlead'
  AND NOT EXISTS (
      SELECT 1 FROM "role_permissions" rp
      WHERE rp."role_id" = r."id" AND rp."permission_id" = p."id"
  );

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
INNER JOIN "permissions" p ON p."slug" IN (
    'data.locations.import', 'data.locations.export',
    'data.contracts.import', 'data.contracts.export'
)
WHERE r."slug" = 'asset_manager'
  AND NOT EXISTS (
      SELECT 1 FROM "role_permissions" rp
      WHERE rp."role_id" = r."id" AND rp."permission_id" = p."id"
  );
