-- ============================================================================
-- Migration: 028_complex_workflows_and_orchestration.sql
-- Feature: 015 Phase 2 - Komplexe, parallele DAG-Workflows & Orchestrierung
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Tabelle für konkrete Workflow-Instanz-Schritte pro Ticket
CREATE TABLE IF NOT EXISTS `ticket_workflow_steps` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL COMMENT 'Zugehöriges Ticket (FK tickets.id)',
    `step_key` VARCHAR(50) NOT NULL COMMENT 'Eindeutiger Schritt-Schlüssel innerhalb des Tickets (z.B. step_1, step_2a)',
    `name` VARCHAR(150) NOT NULL COMMENT 'Anzeigename des Schrittes',
    `step_type` VARCHAR(30) NOT NULL DEFAULT 'approval' COMMENT 'approval, sub_request, subtask, webhook',
    `status` VARCHAR(30) NOT NULL DEFAULT 'waiting' COMMENT 'waiting, in_progress, completed, failed, aborted, skipped',
    `depends_on` JSON NULL COMMENT 'Liste von step_keys, auf deren Abschluss dieser Schritt wartet (DAG)',
    `is_visible_to_requester` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = für Ticketersteller sichtbar, 0 = anonymisiert/ausgeblendet',
    `config` JSON NULL COMMENT 'Schrittspezifische Parameter (Rolle, CI-Feld, Vorlagen-ID, etc.)',
    `linked_entity_type` VARCHAR(50) NULL COMMENT 'ticket_approval, child_ticket, ticket_subtask',
    `linked_entity_id` INT UNSIGNED NULL COMMENT 'ID der verknüpften Entität',
    `error_message` TEXT NULL COMMENT 'Fehlermeldung bei failed / Grund bei Ablehnung',
    `completed_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_wf_step_ticket` (`ticket_id`),
    INDEX `idx_wf_step_status` (`status`),
    INDEX `idx_wf_step_key` (`ticket_id`, `step_key`),
    INDEX `idx_wf_step_linked` (`linked_entity_type`, `linked_entity_id`),
    CONSTRAINT `fk_wf_step_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
