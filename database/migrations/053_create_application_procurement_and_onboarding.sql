-- ============================================================================
-- Migration: 053_create_application_procurement_and_onboarding.sql
-- Feature: F-046 - Anwendungsbeschaffung & Software-Onboarding
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: app_procurement_blueprints (Frei konfigurierbare Prozess-Blueprints)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `app_procurement_blueprints` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL COMMENT 'z. B. Standard SaaS-/Cloud-Beschaffung, On-Premise Applikation, KI-System',
    `slug` VARCHAR(100) NOT NULL UNIQUE,
    `description` TEXT NULL,
    `icon` VARCHAR(50) NOT NULL DEFAULT 'layers',
    `intake_form_schema_json` LONGTEXT NOT NULL COMMENT 'Dynamisches Eingangsformular für den Antragsteller (JSON)',
    `stages_definition_json` LONGTEXT NOT NULL COMMENT 'Frei konfigurierbare Phasen, Prüf-Gates, DAG-Abhängigkeiten, Bedingungen & Gate-Formulare (JSON)',
    `pdf_config_json` LONGTEXT NULL COMMENT 'Layout- & Kapitel-Optionen für das Abschluss-PDF',
    `default_service_center_id` INT UNSIGNED NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by_user_id` INT UNSIGNED NULL,
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    CONSTRAINT `fk_proc_bp_sc` FOREIGN KEY (`default_service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_bp_creator` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    INDEX `idx_proc_bp_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: app_procurement_requests (Konkrete Beschaffungs- & Onboarding-Akten)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `app_procurement_requests` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `request_number` VARCHAR(32) NOT NULL UNIQUE COMMENT 'Format: APP#YYYY-MM-DD-XXXX',
    `blueprint_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(255) NOT NULL COMMENT 'Bezeichnung des Vorhabens',
    `application_name` VARCHAR(180) NOT NULL COMMENT 'Name der zu beschaffenden Software / SaaS-Lösung',
    `vendor_name` VARCHAR(180) NOT NULL COMMENT 'Hersteller / Anbieter',
    `target_version` VARCHAR(64) NULL,
    `deployment_model` VARCHAR(32) NOT NULL DEFAULT 'saas' COMMENT 'saas, on_premise, hybrid, desktop_client, mobile_app',
    `status` VARCHAR(32) NOT NULL DEFAULT 'draft' COMMENT 'draft, submitted, in_review, clarification_needed, approved, approved_with_conditions, purchasing, rollout, completed, rejected, cancelled',
    `current_stage_key` VARCHAR(64) NULL,
    `requester_user_id` INT UNSIGNED NOT NULL,
    `business_owner_user_id` INT UNSIGNED NULL COMMENT 'Geplanter Fachverantwortlicher / Dataowner',
    `technical_owner_user_id` INT UNSIGNED NULL COMMENT 'Geplanter technischer Applikationsverantwortlicher',
    `service_center_id` INT UNSIGNED NULL,
    `cost_center` VARCHAR(64) NULL,
    `estimated_users_count` INT UNSIGNED NULL,
    `estimated_one_time_cost` DECIMAL(12, 2) NULL,
    `estimated_annual_cost` DECIMAL(12, 2) NULL,
    `currency` VARCHAR(3) NOT NULL DEFAULT 'EUR',
    `intake_data_json` LONGTEXT NOT NULL COMMENT 'Antworten des Antragstellers aus dem Eingangsformular',
    `blueprint_snapshot_json` LONGTEXT NOT NULL COMMENT 'Unveränderlicher Snapshot der Blueprint-Definition zum Zeitpunkt der Einreichung',
    `final_decision_summary` MEDIUMTEXT NULL,
    `compiled_conditions_text` MEDIUMTEXT NULL COMMENT 'Zusammengefasste verbindliche Auflagen aus allen Prüf-Gates',
    `linked_cmdb_ci_id` INT UNSIGNED NULL COMMENT 'Erzeugtes CMDB-Asset bei Go-Live',
    `linked_contract_id` INT UNSIGNED NULL COMMENT 'Erzeugter Vertrag in SAM (F-035)',
    `linked_license_id` INT UNSIGNED NULL COMMENT 'Erzeugter Lizenzpool in SAM (F-035)',
    `linked_change_ticket_id` INT UNSIGNED NULL COMMENT 'Erzeugter Rollout-Change (CHG#)',
    `completion_recipients_json` TEXT NULL COMMENT 'JSON-Array von E-Mail-Adressen für den automatischen PDF-Dossierversand bei Freigabe',
    `sla_profile_id` INT UNSIGNED NULL COMMENT 'Optionales SLA-Profil für Durchlaufzeiten',
    `sla_paused_at` DATETIME(3) NULL COMMENT 'Startzeitpunkt der aktuellen SLA-Pause durch Klärungsbedarf',
    `total_sla_pause_minutes` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Akkumulierte Netto-SLA-Pausenzeit in Minuten',
    `final_pdf_storage_path` VARCHAR(512) NULL COMMENT 'Pfad zum revisionssicher archivierten Abschluss-PDF',
    `final_pdf_sha256` VARCHAR(64) NULL COMMENT 'Kryptografischer SHA-256 Hash des Abschluss-PDFs',
    `submitted_at` DATETIME(3) NULL,
    `completed_at` DATETIME(3) NULL,
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    CONSTRAINT `fk_proc_req_bp` FOREIGN KEY (`blueprint_id`) REFERENCES `app_procurement_blueprints` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_proc_req_requester` FOREIGN KEY (`requester_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_proc_req_bowner` FOREIGN KEY (`business_owner_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_req_towner` FOREIGN KEY (`technical_owner_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_req_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_req_ci` FOREIGN KEY (`linked_cmdb_ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_req_contract` FOREIGN KEY (`linked_contract_id`) REFERENCES `contracts` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_req_license` FOREIGN KEY (`linked_license_id`) REFERENCES `software_licenses` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_req_change` FOREIGN KEY (`linked_change_ticket_id`) REFERENCES `tickets` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_req_sla` FOREIGN KEY (`sla_profile_id`) REFERENCES `sla_profiles` (`id`) ON DELETE SET NULL,
    INDEX `idx_proc_req_status` (`status`, `current_stage_key`),
    INDEX `idx_proc_req_app_name` (`application_name`),
    INDEX `idx_proc_req_requester` (`requester_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Tabelle: app_procurement_gate_instances (Laufzeit-Instanzen der Prüf-Gates)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `app_procurement_gate_instances` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `procurement_id` INT UNSIGNED NOT NULL,
    `stage_key` VARCHAR(64) NOT NULL COMMENT 'Referenz auf die Phase im Blueprint',
    `stage_title` VARCHAR(150) NOT NULL,
    `stage_order` INT UNSIGNED NOT NULL DEFAULT 1,
    `gate_key` VARCHAR(64) NOT NULL COMMENT 'Eindeutiger Schlüssel des Gates (z. B. arch_review, isb_security, dsb_gdpr, procurement_commercial)',
    `gate_title` VARCHAR(150) NOT NULL,
    `gate_order` INT UNSIGNED NOT NULL DEFAULT 1,
    `depends_on_gate_keys_json` JSON NULL COMMENT 'DAG-Vorgänger-Gates für parallele/sequenzielle Steuerung',
    `assignee_type` VARCHAR(32) NOT NULL COMMENT 'role, user, position, custom_group, ldap_group, service_center, business_owner',
    `assignee_value` VARCHAR(150) NOT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'pending' COMMENT 'locked, pending, in_progress, clarification_requested, approved, approved_with_conditions, rejected, skipped_by_condition',
    `required_approvals_count` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Quorum / Vier-Augen-Prinzip: Anzahl erforderlicher Freigabestimmen',
    `approvals_received_count` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Anzahl bisher erteilter Freigabestimmen',
    `sla_target_minutes` INT UNSIGNED NULL COMMENT 'Soll-Durchlaufzeit für dieses Gate in Minuten',
    `sla_due_at` DATETIME(3) NULL COMMENT 'Fristzeitpunkt unter Berücksichtigung von Geschäftszeiten und Pausen',
    `is_adhoc` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Zur Laufzeit dynamisch eingefügtes Gate',
    `reopened_count` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Wie oft wurde dieses Gate wiedereröffnet?',
    `reopened_at` DATETIME(3) NULL,
    `reopened_by_user_id` INT UNSIGNED NULL,
    `form_schema_json` LONGTEXT NULL COMMENT 'Spezifische Checklisten- & Prüffelder dieses Gates',
    `form_data_json` LONGTEXT NULL COMMENT 'Vom Fachprüfer ausgefüllte strukturierte Prüfdaten',
    `conditions_text` MEDIUMTEXT NULL COMMENT 'Verbindliche Auflagen dieses Fachbereichs (z. B. Nur mit aktivem SSO & AVV)',
    `decision_comment` MEDIUMTEXT NULL COMMENT 'Begründung / Votum des Prüfers',
    `ai_assisted` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Revisionsnachweis: Wurde die KI-Dokumentenvorbefüllung genutzt?',
    `ai_source_attachment_ids_json` JSON NULL COMMENT 'Referenzierte Herstellerdokumente (z. B. TOMs, AVV) bei KI-Vorbefüllung',
    `decided_by_user_id` INT UNSIGNED NULL,
    `on_behalf_of_user_id` INT UNSIGNED NULL COMMENT 'Stellvertreter-Nachweis (F-039)',
    `activated_at` DATETIME(3) NULL,
    `decided_at` DATETIME(3) NULL,
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    CONSTRAINT `fk_proc_gate_req` FOREIGN KEY (`procurement_id`) REFERENCES `app_procurement_requests` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_gate_decider` FOREIGN KEY (`decided_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_gate_deputy` FOREIGN KEY (`on_behalf_of_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_gate_reopener` FOREIGN KEY (`reopened_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    UNIQUE KEY `uq_proc_gate_key` (`procurement_id`, `gate_key`),
    INDEX `idx_proc_gate_status` (`procurement_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3b. Tabelle: app_procurement_gate_votes (Quorum / Vier-Augen-Stimmen je Gate)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `app_procurement_gate_votes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `procurement_id` INT UNSIGNED NOT NULL,
    `gate_instance_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `on_behalf_of_user_id` INT UNSIGNED NULL COMMENT 'Stellvertreter-Nachweis (i. V.)',
    `vote_status` VARCHAR(32) NOT NULL COMMENT 'approved, approved_with_conditions, rejected, clarification_requested',
    `conditions_text` MEDIUMTEXT NULL,
    `decision_comment` MEDIUMTEXT NULL,
    `form_data_json` LONGTEXT NULL,
    `ai_assisted` TINYINT(1) NOT NULL DEFAULT 0,
    `ai_source_attachment_ids_json` JSON NULL,
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    CONSTRAINT `fk_proc_vote_req` FOREIGN KEY (`procurement_id`) REFERENCES `app_procurement_requests` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_vote_gate` FOREIGN KEY (`gate_instance_id`) REFERENCES `app_procurement_gate_instances` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_vote_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_proc_vote_deputy` FOREIGN KEY (`on_behalf_of_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    UNIQUE KEY `uq_proc_gate_user_vote` (`gate_instance_id`, `user_id`),
    INDEX `idx_proc_gate_vote_gate` (`gate_instance_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3c. Tabelle: app_procurement_clarifications (Strukturierte Rückfragen & SLA-Pausen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `app_procurement_clarifications` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `procurement_id` INT UNSIGNED NOT NULL,
    `gate_instance_id` INT UNSIGNED NOT NULL,
    `requested_by_user_id` INT UNSIGNED NOT NULL,
    `target_user_id` INT UNSIGNED NULL,
    `question` MEDIUMTEXT NOT NULL,
    `due_at` DATETIME(3) NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'open' COMMENT 'open, answered, cancelled',
    `answer` MEDIUMTEXT NULL,
    `answered_by_user_id` INT UNSIGNED NULL,
    `answered_at` DATETIME(3) NULL,
    `sla_pause_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    CONSTRAINT `fk_proc_clar_req` FOREIGN KEY (`procurement_id`) REFERENCES `app_procurement_requests` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_clar_gate` FOREIGN KEY (`gate_instance_id`) REFERENCES `app_procurement_gate_instances` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_clar_req_user` FOREIGN KEY (`requested_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_proc_clar_tgt_user` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_clar_ans_user` FOREIGN KEY (`answered_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    INDEX `idx_proc_clar_status` (`procurement_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Tabelle: app_procurement_comments (Kommunikation & Rückfragen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `app_procurement_comments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `procurement_id` INT UNSIGNED NOT NULL,
    `gate_instance_id` INT UNSIGNED NULL COMMENT 'Optionaler Bezug auf ein konkretes Prüf-Gate',
    `user_id` INT UNSIGNED NOT NULL,
    `comment_type` VARCHAR(32) NOT NULL DEFAULT 'note' COMMENT 'note, clarification_question, clarification_answer, condition_fulfilled, system_event',
    `is_internal` TINYINT(1) NOT NULL DEFAULT 0,
    `body` MEDIUMTEXT NOT NULL,
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    CONSTRAINT `fk_proc_comm_req` FOREIGN KEY (`procurement_id`) REFERENCES `app_procurement_requests` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_comm_gate` FOREIGN KEY (`gate_instance_id`) REFERENCES `app_procurement_gate_instances` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_comm_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabelle: app_procurement_attachments (Herstellerunterlagen, TOMs, AVV, Dossiers)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `app_procurement_attachments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `procurement_id` INT UNSIGNED NOT NULL,
    `gate_instance_id` INT UNSIGNED NULL COMMENT 'Zugeordnetes Gate (z. B. TOMs beim ISB-Gate, AVV beim DSB-Gate, Angebot beim Einkaufs-Gate)',
    `uploaded_by_user_id` INT UNSIGNED NOT NULL,
    `document_category` VARCHAR(64) NOT NULL DEFAULT 'general' COMMENT 'product_sheet, offer, toms_security, avv_gdpr, security_certificate, architecture_diagram, works_council, dossier_pdf, general',
    `original_filename` VARCHAR(255) NOT NULL,
    `storage_path` VARCHAR(512) NOT NULL,
    `mime_type` VARCHAR(100) NOT NULL,
    `file_size_bytes` BIGINT UNSIGNED NOT NULL,
    `sha256_hash` VARCHAR(64) NOT NULL COMMENT 'Integritätsnachweis für das Abschluss-PDF',
    `extracted_text` LONGTEXT NULL COMMENT 'Lokal extrahierter Dokumententext für Volltext- & optionale KI-Analyse (TOMs, AVV, Datenblätter)',
    `extraction_status` VARCHAR(32) NOT NULL DEFAULT 'none' COMMENT 'none, extracted, unsupported, failed',
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    CONSTRAINT `fk_proc_att_req` FOREIGN KEY (`procurement_id`) REFERENCES `app_procurement_requests` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_att_gate` FOREIGN KEY (`gate_instance_id`) REFERENCES `app_procurement_gate_instances` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_att_user` FOREIGN KEY (`uploaded_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Neues KI-Task-Profil für Dokumenten- & Herstelleranalyse registrieren
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `ai_task_configurations`
    (`task_key`, `is_enabled`, `provider`, `model_name`, `temperature`, `max_tokens`, `timeout_seconds`, `system_prompt`)
VALUES
    ('procurement_doc_analysis', 1, 'ollama', 'mistral', 0.10, 1200, 8,
     'Du bist ein präziser IT-Governance-, Informationssicherheits- (ISB) und Datenschutz-Analyst. Analysiere die bereitgestellten Herstellerunterlagen (z. B. Produktdatenblätter, Angebote, TOMs, AVV, Zertifikate) ausschließlich anhand des übergebenen Formular-Schemas. Extrahiere nachweisbare Fakten für jedes angefragte Formularfeld inklusive kurzem Quellenbeleg (Zitat/Abschnitt) und weise auf fehlende oder kritische Angaben als Vorschlag für Betriebsauflagen hin. Antworte ausschließlich als valides JSON.');

-- ----------------------------------------------------------------------------
-- 7. Modul-Einstellung initialisieren
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`) VALUES
    ('module.app_procurement.enabled', '1');

-- ----------------------------------------------------------------------------
-- 8. RBAC-Berechtigungen registrieren
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
    ('procurement.create',           'app_procurement', 'Neue Anträge zur Anwendungsbeschaffung / Software-Einführung stellen'),
    ('procurement.view.all',         'app_procurement', 'Alle laufenden und abgeschlossenen Anwendungsbeschaffungen einsehen'),
    ('procurement.gate.decide',      'app_procurement', 'Zugewiesene Fach- und Sicherheits-Gates prüfen, Checklisten ausfüllen und freigeben'),
    ('procurement.manage',           'app_procurement', 'Anwendungsbeschaffungsverfahren steuern, Phasen verwalten und abschließen'),
    ('procurement.blueprint.manage', 'app_procurement', 'Prozess-Blueprints, Phasen, Prüf-Gates und Formulare im GUI-Designer konfigurieren'),
    ('procurement.gate.reopen',      'app_procurement', 'Bereits entschiedene Prüf-Gates begründet wiedereröffnen'),
    ('procurement.gate.adhoc',       'app_procurement', 'Ad-hoc Prüf-Gates zur Laufzeit in ein Beschaffungsverfahren einfügen'),
    ('procurement.clarification.request', 'app_procurement', 'Rückfragen und Nachbesserungs-Schleifen an Antragsteller stellen'),
    ('procurement.transition',       'app_procurement', '1-Klick Go-Live Transition nach CMDB, Vertrags-/Lizenzmanagement (SAM), IRM und Change Management ausführen'),
    ('procurement.pdf.export',       'app_procurement', 'Revisionssicheres PDF-Freigabe- und Compliance-Dossier generieren und herunterladen')
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
    `description` = VALUES(`description`);

-- 9. Berechtigungen den Standardrollen zuweisen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` IN (
    'procurement.create', 'procurement.view.all', 'procurement.gate.decide',
    'procurement.manage', 'procurement.blueprint.manage', 'procurement.transition', 'procurement.pdf.export',
    'procurement.gate.reopen', 'procurement.gate.adhoc', 'procurement.clarification.request'
);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'teamlead' AND p.`slug` IN (
    'procurement.create', 'procurement.view.all', 'procurement.gate.decide',
    'procurement.manage', 'procurement.transition', 'procurement.pdf.export',
    'procurement.gate.reopen', 'procurement.gate.adhoc', 'procurement.clarification.request'
);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'agent' AND p.`slug` IN (
    'procurement.create', 'procurement.view.all', 'procurement.gate.decide', 'procurement.pdf.export',
    'procurement.clarification.request'
);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'approver' AND p.`slug` IN (
    'procurement.create', 'procurement.gate.decide', 'procurement.pdf.export',
    'procurement.clarification.request'
);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'requester' AND p.`slug` IN ('procurement.create');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'revisor' AND p.`slug` IN ('procurement.view.all', 'procurement.pdf.export');

SET FOREIGN_KEY_CHECKS = 1;

