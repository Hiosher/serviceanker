-- ============================================================================
-- Migration: 051_create_category_management_and_service_center_mapping.sql (MySQL)
-- Feature: F-044 - Zentrales Kategorien-Management & n:m Service-Center-Zuordnung
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: ticket_categories (Zentraler Kategorien-Stamm)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ticket_categories` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL COMMENT 'Anzeigename der Kategorie, z.B. Netzwerk & VPN',
    `slug` VARCHAR(100) NOT NULL UNIQUE COMMENT 'Technischer Schlüssel für Filter & APIs',
    `description` VARCHAR(255) NULL COMMENT 'Optionale Beschreibung / Ausfüllhinweis',
    `icon` VARCHAR(50) NOT NULL DEFAULT 'folder' COMMENT 'Icon-Bezeichnung (Tabler/Lucide)',
    `color` VARCHAR(20) NOT NULL DEFAULT 'slate' COMMENT 'Farb-Badge (z.B. blue, green, amber, red, purple, slate)',
    `is_global` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = In allen Service-Centern verfügbar',
    `applies_to_tickets` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = In Incidents & Service Requests auswählbar',
    `applies_to_kb` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = In der Wissensdatenbank (KB) auswählbar',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Aktiv, 0 = Archiviert/Deaktiviert',
    `sort_order` INT NOT NULL DEFAULT 0 COMMENT 'Reihenfolge in Dropdowns',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_cat_active_sort` (`is_active`, `sort_order`, `name`),
    INDEX `idx_cat_global` (`is_global`),
    INDEX `idx_cat_scopes` (`applies_to_tickets`, `applies_to_kb`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: category_service_centers (n:m Zuordnung)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `category_service_centers` (
    `category_id` INT UNSIGNED NOT NULL,
    `service_center_id` INT UNSIGNED NOT NULL,
    `assigned_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`category_id`, `service_center_id`),
    INDEX `idx_csc_sc` (`service_center_id`),
    CONSTRAINT `fk_csc_cat` FOREIGN KEY (`category_id`) REFERENCES `ticket_categories` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_csc_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Standard-Kategorien initial anlegen
-- ----------------------------------------------------------------------------
INSERT INTO `ticket_categories` (`id`, `name`, `slug`, `description`, `icon`, `color`, `is_global`, `applies_to_tickets`, `applies_to_kb`, `is_active`, `sort_order`)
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
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `description` = VALUES(`description`),
    `icon` = VALUES(`icon`),
    `color` = VALUES(`color`),
    `is_global` = VALUES(`is_global`),
    `applies_to_tickets` = VALUES(`applies_to_tickets`),
    `applies_to_kb` = VALUES(`applies_to_kb`),
    `sort_order` = VALUES(`sort_order`);

-- ----------------------------------------------------------------------------
-- 4. Standard-Zuordnungen zu Service-Centern (1 = IT, 2 = ORGA, 3 = HR)
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `category_service_centers` (`category_id`, `service_center_id`)
VALUES
    -- IT-Kategorien (Service-Center 1)
    (3, 1),
    (4, 1),
    (5, 1),
    (6, 1),
    (7, 1),
    -- ORGA-Kategorien (Service-Center 2)
    (8, 2),
    (9, 2),
    (10, 2),
    (11, 2),
    -- HR-Kategorien (Service-Center 3)
    (12, 3),
    (13, 3),
    (14, 3),
    (15, 3);

-- ----------------------------------------------------------------------------
-- 5. RBAC-Berechtigungen registrieren
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
    ('category.manage', 'admin', 'Kategorien zentral verwalten, Service-Center zuweisen und sortieren'),
    ('category.view',   'ticket', 'Kategorien und Service-Center-Zuordnungen einsehen')
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
    `description` = VALUES(`description`);

-- 6. Berechtigungen den Rollen zuweisen
-- Admin: Vollzugriff
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` IN ('category.manage', 'category.view');

-- Teamlead, Agent, Approver, Revisor: Lesezugriff
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` IN ('teamlead', 'agent', 'approver', 'revisor') AND p.`slug` = 'category.view';

SET FOREIGN_KEY_CHECKS = 1;

