-- ----------------------------------------------------------------------------
-- ServiceAnker Migration 058 (PostgreSQL): Neue RBAC-Berechtigung procurement.gate.assign
-- ----------------------------------------------------------------------------

INSERT INTO "permissions" ("slug", "module", "description") VALUES
    ('procurement.gate.assign', 'app_procurement', 'Prüf-Gates in Anwendungsbeschaffungsverfahren beliebigen Stellen, Rollen, Service-Centern oder Benutzern zuweisen oder umhängen')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" IN ('admin', 'teamlead') AND p."slug" = 'procurement.gate.assign'
ON CONFLICT DO NOTHING;
