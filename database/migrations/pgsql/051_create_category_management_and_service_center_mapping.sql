-- ============================================================================
-- Migration: 051_create_category_management_and_service_center_mapping.sql (PostgreSQL)
-- Feature: F-044 - Zentrales Kategorien-Management & n:m Service-Center-Zuordnung
-- ============================================================================

-- 1. Tabelle: ticket_categories
CREATE TABLE IF NOT EXISTS "ticket_categories" (
    "id" SERIAL PRIMARY KEY,
    "name" VARCHAR(100) NOT NULL,
    "slug" VARCHAR(100) NOT NULL UNIQUE,
    "description" VARCHAR(255) NULL,
    "icon" VARCHAR(50) NOT NULL DEFAULT 'folder',
    "color" VARCHAR(20) NOT NULL DEFAULT 'slate',
    "is_global" SMALLINT NOT NULL DEFAULT 0,
    "applies_to_tickets" SMALLINT NOT NULL DEFAULT 1,
    "applies_to_kb" SMALLINT NOT NULL DEFAULT 1,
    "is_active" SMALLINT NOT NULL DEFAULT 1,
    "sort_order" INTEGER NOT NULL DEFAULT 0,
    "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS "idx_cat_active_sort" ON "ticket_categories" ("is_active", "sort_order", "name");
CREATE INDEX IF NOT EXISTS "idx_cat_global" ON "ticket_categories" ("is_global");
CREATE INDEX IF NOT EXISTS "idx_cat_scopes" ON "ticket_categories" ("applies_to_tickets", "applies_to_kb");

-- 2. Tabelle: category_service_centers
CREATE TABLE IF NOT EXISTS "category_service_centers" (
    "category_id" INTEGER NOT NULL,
    "service_center_id" INTEGER NOT NULL,
    "assigned_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY ("category_id", "service_center_id"),
    CONSTRAINT "fk_csc_cat" FOREIGN KEY ("category_id") REFERENCES "ticket_categories" ("id") ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT "fk_csc_sc" FOREIGN KEY ("service_center_id") REFERENCES "service_centers" ("id") ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS "idx_csc_sc" ON "category_service_centers" ("service_center_id");

-- 3. Standard-Kategorien initial anlegen
INSERT INTO "ticket_categories" ("id", "name", "slug", "description", "icon", "color", "is_global", "applies_to_tickets", "applies_to_kb", "is_active", "sort_order")
VALUES
    (1,  'Allgemeine Anfrage',            'general',                'Allgemeine Rückfragen und Auskünfte',                       'help-circle',    'slate',  1, 1, 1, 1, 10),
    (2,  'Feedback & Beschwerde',         'feedback',               'Lob, Kritik und Verbesserungsvorschläge',                   'message-circle', 'slate',  1, 1, 0, 1, 20),
    (3,  'Hardware & Clients',            'hardware-clients',       'Laptops, Monitore, Drucker, Peripherie',                    'device-laptop',  'blue',   0, 1, 1, 1, 30),
    (4,  'Netzwerk & VPN',                'network-vpn',            'WLAN, LAN, VPN-Einwahl und Routing',                        'wifi',           'cyan',   0, 1, 1, 1, 40),
    (5,  'Software & Cloud',              'software-cloud',         'Office 365, Fachanwendungen, Cloud-Tools',                 'cloud',          'indigo', 0, 1, 1, 1, 50),
    (6,  'Zugriff & Identität',           'access-identity',        'Passwort-Reset, Active Directory, Berechtigungen',          'key',            'purple', 0, 1, 1, 1, 60),
    (7,  'E-Mail & Telefonie',            'mail-telephony',         'Postfächer, Teams, VoIP-Telefonie',                         'mail',           'blue',   0, 1, 1, 1, 70),
    (8,  'Liegenschaften & Arbeitsplatz', 'facilities-workplace',   'Räume, Reinigung, Gebäudeinstandhaltung',                   'building',       'amber',  0, 1, 1, 1, 80),
    (9,  'Möblierung & Umzug',            'furniture-relocation',   'Schreibtische, Bürostühle, interne Büroumzüge',             'truck',          'orange', 0, 1, 0, 1, 90),
    (10, 'Schließanlage & Schlüssel',     'locks-keys',             'Transponder, Schlüsselkarten, Büroschlüssel',               'lock',           'amber',  0, 1, 1, 1, 100),
    (11, 'Beschaffung & Büromaterial',    'procurement-supplies',   'Verbrauchsmaterial, Büromaterial, Vorbestellungen',         'shopping-cart',  'yellow', 0, 1, 0, 1, 110),
    (12, 'Gehaltsabrechnung & Benefits',  'payroll-benefits',       'Fragen zur Entgeltabrechnung, Zuschüsse, Jobticket',        'credit-card',    'emerald',0, 1, 1, 1, 120),
    (13, 'Urlaub & Abwesenheiten',        'leave-absences',         'Erholungsurlaub, Sonderurlaub, Zeitausgleich',              'calendar',       'green',  0, 1, 1, 1, 130),
    (14, 'Vertrag & Bescheinigungen',     'contract-certificates',  'Arbeitsverträge, Arbeitszeugnisse, Mitarbeiterbescheinigung','file-text',     'teal',   0, 1, 1, 1, 140),
    (15, 'Personalentwicklung & Schulung','development-training',   'Weiterbildungen, Seminare, Zertifizierungen',               'school',         'emerald',0, 1, 1, 1, 150)
ON CONFLICT ("id") DO UPDATE SET
    "name" = EXCLUDED."name",
    "description" = EXCLUDED."description",
    "icon" = EXCLUDED."icon",
    "color" = EXCLUDED."color",
    "is_global" = EXCLUDED."is_global",
    "applies_to_tickets" = EXCLUDED."applies_to_tickets",
    "applies_to_kb" = EXCLUDED."applies_to_kb",
    "sort_order" = EXCLUDED."sort_order";

-- Sequence auf maximalen Wert anpassen (PostgreSQL)
SELECT setval(pg_get_serial_sequence('ticket_categories', 'id'), COALESCE(MAX(id), 1)) FROM "ticket_categories";

-- 4. Standard-Zuordnungen zu Service-Centern (1 = IT, 2 = ORGA, 3 = HR)
INSERT INTO "category_service_centers" ("category_id", "service_center_id")
VALUES
    (3, 1), (4, 1), (5, 1), (6, 1), (7, 1),
    (8, 2), (9, 2), (10, 2), (11, 2),
    (12, 3), (13, 3), (14, 3), (15, 3)
ON CONFLICT ("category_id", "service_center_id") DO NOTHING;

-- 5. RBAC-Berechtigungen registrieren
INSERT INTO "permissions" ("slug", "module", "description") VALUES
    ('category.manage', 'admin', 'Kategorien zentral verwalten, Service-Center zuweisen und sortieren'),
    ('category.view',   'ticket', 'Kategorien und Service-Center-Zuordnungen einsehen')
ON CONFLICT ("slug") DO UPDATE SET
    "module" = EXCLUDED."module",
    "description" = EXCLUDED."description";

-- 6. Berechtigungen den Rollen zuweisen
INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" = 'admin' AND p."slug" IN ('category.manage', 'category.view')
ON CONFLICT DO NOTHING;

INSERT INTO "role_permissions" ("role_id", "permission_id")
SELECT r."id", p."id"
FROM "roles" r
CROSS JOIN "permissions" p
WHERE r."slug" IN ('teamlead', 'agent', 'approver', 'revisor') AND p."slug" = 'category.view'
ON CONFLICT DO NOTHING;

