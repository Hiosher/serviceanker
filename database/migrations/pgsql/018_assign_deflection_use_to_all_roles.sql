-- ============================================================================
-- Migration: 018_assign_deflection_use_to_all_roles.sql
-- Beschreibung: Weist die Berechtigung deflection.use standardmäßig allen Rollen zu
-- ============================================================================

-- Sicherstellen, dass die Berechtigung deflection.use existiert
INSERT INTO "permissions" ("slug", "module", "description")
VALUES
    ('deflection.use', 'deflection', 'Intelligente Einstiegssuche und Ticket-Deflection nutzen')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

-- Alle existierenden Rollen erhalten standardmäßig die Berechtigung deflection.use
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE p."slug" = 'deflection.use'
ON CONFLICT ("role_id", "permission_id") DO NOTHING;
