# [F-046] Anwendungsbeschaffung & Software-Onboarding (Flexibler GUI-Workflow-Designer, Multi-Stakeholder-Gates & PDF-Dossier)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Request Management, Portfolio Management, Architecture Management, Information Security Management, Supplier Management, Service Configuration Management (CMDB), IT Asset Management (SAM)
* **Verwandte Features:** [`F-014 (Identity & Rights Management IRM)`](014-identity-and-rights-management-irm.md), [`F-015 (Dynamische Vorlagen & DAG-Workflows)`](015-dynamic-templates-cmdb-workflows.md), [`F-018 (Enterprise Change Management)`](018-enterprise-change-management.md), [`F-019 (Modulare Architektur & Modulverwaltung)`](019-modular-architecture-and-module-management.md), [`F-025 (ITIL-Ticketnummern-Schema)`](025-ticket-numbering-scheme.md), [`F-027 (Modularer KI-Core)`](027-modular-ai-core-and-task-configuration.md), [`F-028 (KI-Fachbereichs-Assistenten)`](028-ai-domain-integration-and-assistants.md), [`F-035 (IT-Vertragsmanagement & SAM)`](035-contract-and-license-management-sam.md), [`F-039 (Erweiterte Genehmiger-Quellen & Stellvertreter)`](039-extended-approvals-positions-groups-deputies.md), [`KI-Leitplanken`](../ai_guidelines.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Während die Bestellung einer einzelnen Lizenz für eine bereits im Unternehmen etablierte Standard-Software problemlos über einen klassischen Service Request (`SRQ#`) abgewickelt werden kann, stellt die **Neueinführung und Beschaffung einer komplett neuen Anwendung oder Cloud-/SaaS-Lösung (Software-Onboarding)** einen hochgradig arbeitsteiligen, mehrphasigen Governance-Prozess dar:

1. **Unzureichende Abbildung in klassischen Tickets:** Bei Antragstellung kennt der anfordernde Fachbereich meist nur den fachlichen Bedarf und den gewünschten Hersteller, jedoch keine technischen Architekturparameter (SSO/OIDC, SCIM, Schnittstellen), keine Informationssicherheits-Kennzahlen (Schutzbedarf, ISO 27001 / BSI C5), keine datenschutzrechtlichen Details (AVV, Drittlandtransfer, DSFA) und keine finalen Vertragskonditionen.
2. **Kollaborative Prüfakte statt starrer Einzelformulare:** Im Verlauf einer Anwendungsbeschaffung müssen unterschiedliche Spezialisten (**IT-Architektur**, **Informationssicherheitsbeauftragter / ISB**, **Datenschutzbeauftragter / DSB**, **Personal-/Betriebsrat**, **Einkauf / Lizenzmanagement**, **Systembetrieb**) jeweils eigene strukturierte Prüfabschnitte ausfüllen, Auflagen formulieren, Rückfragen stellen und ihr Votum abgeben.
3. **Hoher Bedarf an Prozess-Flexibilität über die WebGUI:** Jede Organisation – und selbst jede Software-Kategorie innerhalb einer Organisation (z. B. *SaaS-Cloud-Anwendung* vs. *On-Premise-Fachverfahren* vs. *KI-Tool nach EU AI Act* vs. *kostenfreie Open-Source-Bibliothek*) – benötigt unterschiedliche Phasen, Prüfschritte (Gates), Bedingungen und Checklisten-Felder. Der gesamte Prozess- und Formularaufbau muss daher **ohne Programmieraufwand vollständig über die WebGUI** gestaltbar sein.
4. **Revisionssicheres Abschluss-PDF (Prüf- & Freigabe-Dossier):** Am Ende des Beschaffungsprozesses verlangen Geschäftsführung, Einkauf, Datenschutz, Innenrevision und externe Prüfer (BSI IT-Grundschutz, ISO 27001, Wirtschaftsprüfer) ein vollständiges, zusammengefasstes **PDF-Dokument (Anwendungs- & Freigabedossier)**, das sämtliche Fachangaben, ausgefüllten Prüf-Checklisten, erteilten Auflagen, Zeitstempel und Freigabe-Signaturen dokumentiert.
5. **Medienbruchfreie Überführung in den Regelbetrieb (1-Klick Go-Live Transition):** Nach erfolgreicher Beschaffung darf der Prozess nicht in einer Sackgasse enden, sondern muss per Knopfdruck das neue **CMDB-Configuration-Item (`CI#`)**, den **Vertrag & Lizenzpool in SAM (`F-035`)**, das **IRM-Berechtigungskonzept (`F-014`)** sowie einen **Rollout-Change (`CHG#`, `F-018`)** initialisieren.
6. **Optionale KI-gestützte Dokumentenauswertung & Intelligentes Vorbefüllen (Intake & Fach-Gates):** Hersteller liefern umfangreiche Unterlagen (Produktdatenblätter, Angebote, **TOMs – Technische und Organisatorische Maßnahmen**, AVV-Entwürfe, ISO-27001-/SOC2-/BSI-C5-Zertifikate, Architektur-Whitepaper). Anstatt diese Dokumente manuell Seite für Seite abzutippen, soll eine **optionale KI-Assistenz** (`AiTask::PROCUREMENT_DOC_ANALYSIS`) hochgeladene Herstellerunterlagen auswerten und sowohl dem **Antragsteller** beim Erstantrag als auch den **nachgelagerten Fachbereichen** (z. B. dem **ISB** bei der Analyse hochgeladener TOMs oder dem **DSB** bei der AVV-Prüfung) die benötigten Formular- und Checklisten-Felder inklusive Quellenbeleg (Fundstelle/Zitat) und Auflagen-Vorschlägen vorbefüllen.

```mermaid
flowchart TD
    subgraph GUI_Builder["WebGUI Prozess- & Blueprint-Designer (/admin/app-procurement/blueprints)"]
        Blueprint["Beschaffungs-Blueprint\n(z. B. SaaS-Onboarding, On-Premise, KI-System)"]
        Stages["Frei definierbare Phasen (Stages)\n& Parallele/Bedingte Prüf-Gates"]
        GateForms["Individueller Formular- & Checklisten-Baukasten\nje Prüf-Gate (ISB, DSB, Architektur, Einkauf)"]
        Blueprint --> Stages --> GateForms
    end

    subgraph AI_Assist["Optionale KI-Dokumentenanalyse (Human-in-the-Loop, F-027/F-028)"]
        Docs["Hochgeladene Herstellerunterlagen\n(Produktblatt, Angebot, TOMs, AVV, Zertifikate)"]
        Extractor["Lokale Text-Extraktion & KI-Analyse\n(AiTask::PROCUREMENT_DOC_ANALYSIS)"]
        Docs --> Extractor
    end

    subgraph Runtime["Operativer Beschaffungsprozess (APP#YYYY-MM-DD-XXXX)"]
        Intake["1. Bedarfsantrag & Live-Duplikat-Check\n(Abgleich gegen CMDB & laufende Anträge)"]
        GateExec["2. Multi-Stakeholder Prüf-Gates (DAG)\n• Bedingte Aktivierung (z. B. DSGVO nur bei Personenbezug)\n• Eigene Fachformulare, Auflagen & Rücksprünge"]
        Decision["3. Finale Beschaffungs- & Budgetfreigabe"]
        Intake --> GateExec --> Decision
    end

    subgraph Output["Abschluss, Transition & Revisions-Nachweis"]
        PDF["Ausführliches PDF-Freigabedossier\n(Alle Fachdaten, Checklisten, Auflagen, Signaturen & SHA-256 Hash)"]
        Transition["1-Klick Go-Live Transition:\n• CMDB-Applikation (CI#) anlegen\n• SAM-Vertrag & Lizenzpool (F-035)\n• IRM-Sollkonzept (F-014)\n• Technischer Rollout-Change (CHG#)"]
        Decision --> PDF
        Decision --> Transition
    end

    GUI_Builder -.->|"Steuert zur Laufzeit"| Runtime
    Extractor -.->|"Vorbefüllung Antragsdaten (Draft)"| Intake
    Extractor -.->|"Vorbefüllung Gate-Checklisten aus TOMs/AVV (Draft)"| GateExec
```

---

### User Stories

* **Als Administrator / Prozessverantwortlicher** möchte ich im WebGUI-Designer beliebig viele Beschaffungs-Blueprints mit frei konfigurierbaren Phasen, parallelen oder sequenziellen Prüf-Gates, bedingten Aktivierungsregeln (`depends_on`) und individuellen Checklisten-Formularen je Gate zusammenstellen können, ohne Code anfassen zu müssen.
* **Als Antragsteller (Fachbereich / Key-User)** möchte ich beim Start einer Neubeschaffung sofort sehen, ob in der CMDB bereits eine ähnliche Software existiert oder ein Antrag dafür läuft (Schatten-IT- und Duplikat-Vermeidung), und optional ein **Hersteller-Datenblatt oder Angebot hochladen** können, damit mir die KI die bekannten Antragsfelder (Hersteller, Version, Betriebsmodell, Lizenzkosten, Funktionsumfang) automatisch als überprüfbaren Entwurf vorbefüllt.
* **Als Fachprüfer (z. B. ISB, Datenschutzbeauftragter, IT-Architekt, Einkauf)** möchte ich in meinem zugewiesenen Prüf-Gate auf alle im Verfahren hochgeladenen Herstellerunterlagen (z. B. **TOMs**, **AVV**, **Sicherheits-Whitepaper**, **ISO-27001/BSI-C5-Zertifikate**, **Angebote**) zugreifen und per Klick **„✨ Gate-Felder aus Dokumenten (z. B. TOMs) per KI vorbefüllen“** meine spezifische Fach-Checkliste samt Quellenbelegen (Fundstellen im Dokument) und Vorschlägen für **verbindliche Betriebsauflagen** vorbefüllen lassen.
* **Als Einkäufer / Lizenzmanager** möchte ich nach positivem Abschluss aller Prüf-Gates mit einem Klick das **ausführliche PDF-Beschaffungsdossier** für die Vergabeakte herunterladen und die Daten direkt als neuen Vertrag, Lizenzpool und CMDB-Eintrag übernehmen können.
* **Als Revisor / Auditor** möchte ich jederzeit – insbesondere nach Abschluss des Verfahrens – das generierte PDF-Dossier inklusive aller historischen Prüfschritte, Auflagen, Genehmiger-Identitäten, Kennzeichnung KI-gestützter Vorbefüllungen (`ai_assisted`) und kryptografischer Prüfsumme (`SHA-256`) einsehen können.

---

## 2. Modul-Steuerung & Rollen / Berechtigungen (RBAC)

### Optionale Modul-Steuerung (`SystemModule`)
* **Enum-Erweiterung:** `App\Enums\SystemModule::APP_PROCUREMENT = 'app_procurement'`
* **Konfigurations-Key (`system_settings`):** `module.app_procurement.enabled` (Standard: `1`)
* **Umgebungsvariable (`.env`):** `MODULE_APP_PROCUREMENT_ENABLED=true|false`
* **Vier-Augen-Prinzip (Dual Control):** Aktivierung und Deaktivierung des Moduls in `/admin/modules` unterliegt dem technischen Vier-Augen-Prinzip (`F-019`).

### Rollen & Berechtigungen (`permissions.slug`)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Konfiguration der Prozess-Blueprints, Phasen, Gate-Formulare und PDF-Templates sowie Verwaltung aller Verfahren, Reopening und Ad-hoc Gates. | `procurement.blueprint.manage`, `procurement.manage`, `procurement.view.all`, `procurement.gate.decide`, `procurement.transition`, `procurement.pdf.export`, `procurement.gate.reopen`, `procurement.gate.adhoc`, `procurement.clarification.request` |
| **Teamlead / Portfolio Manager** | Übersicht über alle laufenden Beschaffungsverfahren, Steuerung von Phasen, Wiedereröffnung von Gates, Einfügen von Ad-hoc Gates, Auslösen der 1-Klick-Transition (CMDB/SAM/IRM/Change) und PDF-Export. | `procurement.manage`, `procurement.view.all`, `procurement.gate.decide`, `procurement.transition`, `procurement.pdf.export`, `procurement.gate.reopen`, `procurement.gate.adhoc`, `procurement.clarification.request` |
| **Agent / Fachprüfer (ISB, DSB, Einkauf, Architektur)** | Bearbeitung und Abstimmung zugewiesener Prüf-Gates (Quorum/Vier-Augen-Prinzip), Ausfüllen der Gate-Fachformulare, Erteilen von Auflagen, Stellen von Klärungsfragen, PDF-Export. | `procurement.view.all`, `procurement.gate.decide`, `procurement.pdf.export`, `procurement.clarification.request` |
| **Approver** | Entscheidung/Stimmabgabe über zugewiesene Management-/Budget-Gates, Stellen von Klärungsfragen und Einsicht in das PDF-Dossier der zu genehmigenden Beschaffung. | `procurement.gate.decide`, `procurement.pdf.export`, `procurement.clarification.request` |
| **Requester** | Einreichen neuer Beschaffungsanträge (`procurement.create`), Beantworten von Rückfragen (Fortsetzen des Netto-SLA) und Einsicht in eigene Anträge. | `procurement.create` |
| **Revisor** | Revisionssicherer Lesezugriff auf alle Beschaffungsakten, Gate-Protokolle, Einzelstimmen, Klärungsthreads, PDF-Dossiers und den Audit-Trail. | `procurement.view.all`, `procurement.gate.decide`, `procurement.pdf.export`, `procurement.clarification.request`, `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Geplante Migration unter `database/migrations/053_create_application_procurement_and_onboarding.sql` (sowie synchron unter `mysql/`, `pgsql/`, `sqlsrv/`):

```sql
-- ----------------------------------------------------------------------------
-- Migration 053: Anwendungsbeschaffung & Software-Onboarding (F-046)
-- ----------------------------------------------------------------------------

-- 1. Frei konfigurierbare Prozess-Blueprints (Vorlagen für Beschaffungsverfahren)
CREATE TABLE IF NOT EXISTS `app_procurement_blueprints` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL COMMENT 'z. B. Standard SaaS-/Cloud-Beschaffung, On-Premise Applikation, KI-System',
    `slug` VARCHAR(100) NOT NULL UNIQUE,
    `description` TEXT NULL,
    `icon` VARCHAR(50) NOT NULL DEFAULT 'layers',
    `intake_form_schema_json` LONGTEXT NOT NULL COMMENT 'Dynamisches Eingangsformular für den Antragsteller (JSON)',
    `stages_definition_json` LONGTEXT NOT NULL COMMENT 'Frei konfigurierbare Phasen, Prüf-Gates, DAG-Abhängigkeiten, Bedingungen & Gate-Formulare (JSON)',
    `pdf_config_json` LONGTEXT NULL COMMENT 'Layout- & Kapitel-Optionen für das Abschluss-PDF (Deckblatt, Signaturblock, Hinweistexte)',
    `default_service_center_id` INT UNSIGNED NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by_user_id` INT UNSIGNED NULL,
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    CONSTRAINT `fk_proc_bp_sc` FOREIGN KEY (`default_service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_bp_creator` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    INDEX `idx_proc_bp_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Konkrete Beschaffungs- & Onboarding-Vorgänge (Akten)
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
    CONSTRAINT `fk_proc_req_sc` FOREIGN KEY (`service_centers_id_ref` /* service_center_id */) REFERENCES `service_centers` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_req_ci` FOREIGN KEY (`linked_cmdb_ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_req_contract` FOREIGN KEY (`linked_contract_id`) REFERENCES `contracts` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_req_license` FOREIGN KEY (`linked_license_id`) REFERENCES `software_licenses` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_req_change` FOREIGN KEY (`linked_change_ticket_id`) REFERENCES `tickets` (`id`) ON DELETE SET NULL,
    INDEX `idx_proc_req_status` (`status`, `current_stage_key`),
    INDEX `idx_proc_req_app_name` (`application_name`),
    INDEX `idx_proc_req_requester` (`requester_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Laufzeit-Instanzen der Prüf-Gates je Beschaffungsverfahren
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
    UNIQUE KEY `uq_proc_gate_key` (`procurement_id`, `gate_key`),
    INDEX `idx_proc_gate_status` (`procurement_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Kommunikations-, Rückfragen- & Dokumenten-Anhänge zur Beschaffungsakte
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

-- 5. Stimmabgaben & Vier-Augen-Prinzip / Quorum je Prüf-Gate
CREATE TABLE IF NOT EXISTS `app_procurement_gate_votes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `procurement_id` INT UNSIGNED NOT NULL,
    `gate_instance_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `on_behalf_of_user_id` INT UNSIGNED NULL COMMENT 'Im Vertretungsfall (F-039)',
    `vote_status` VARCHAR(32) NOT NULL COMMENT 'approved, approved_with_conditions, rejected',
    `conditions_text` TEXT NULL COMMENT 'Optionale verbindliche Auflagen dieser Einzelstimme',
    `decision_comment` TEXT NULL COMMENT 'Begründung oder Auflagenkommentar',
    `form_data_json` LONGTEXT NULL,
    `ai_assisted` TINYINT(1) NOT NULL DEFAULT 0,
    `ai_source_attachment_ids_json` LONGTEXT NULL,
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    CONSTRAINT `fk_proc_vote_req` FOREIGN KEY (`procurement_id`) REFERENCES `app_procurement_requests` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_vote_gate` FOREIGN KEY (`gate_instance_id`) REFERENCES `app_procurement_gate_instances` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_vote_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_proc_vote_deputy` FOREIGN KEY (`on_behalf_of_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `uk_proc_gate_user_vote` UNIQUE (`gate_instance_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Rückfragen & Nachbesserungs-Schleifen (Netto-SLA-Pausierung)
CREATE TABLE IF NOT EXISTS `app_procurement_clarifications` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `procurement_id` INT UNSIGNED NOT NULL,
    `gate_instance_id` INT UNSIGNED NOT NULL,
    `requested_by_user_id` INT UNSIGNED NOT NULL,
    `target_user_id` INT UNSIGNED NULL COMMENT 'Empfänger (z. B. Antragsteller)',
    `question` TEXT NOT NULL,
    `answer` TEXT NULL,
    `answered_by_user_id` INT UNSIGNED NULL,
    `due_at` TIMESTAMP(3) NULL,
    `sla_pause_minutes` INT NOT NULL DEFAULT 0 COMMENT 'Dauer der SLA-Pause durch diese Klärung',
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `answered_at` TIMESTAMP(3) NULL,
    CONSTRAINT `fk_proc_clar_req` FOREIGN KEY (`procurement_id`) REFERENCES `app_procurement_requests` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_clar_gate` FOREIGN KEY (`gate_instance_id`) REFERENCES `app_procurement_gate_instances` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proc_clar_by` FOREIGN KEY (`requested_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_proc_clar_target` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_proc_clar_ans` FOREIGN KEY (`answered_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Neues KI-Task-Profil für Dokumenten- & Herstelleranalyse in ai_task_configurations (F-027)
INSERT IGNORE INTO `ai_task_configurations`
    (`task_key`, `is_enabled`, `provider`, `model_name`, `temperature`, `max_tokens`, `timeout_seconds`, `system_prompt`)
VALUES
    ('procurement_doc_analysis', 1, 'ollama', 'mistral', 0.10, 1200, 8,
     'Du bist ein präziser IT-Governance-, Informationssicherheits- (ISB) und Datenschutz-Analyst. Analysiere die bereitgestellten Herstellerunterlagen (z. B. Produktdatenblätter, Angebote, TOMs, AVV, Zertifikate) ausschließlich anhand des übergebenen Formular-Schemas. Extrahiere nachweisbare Fakten für jedes angefragte Formularfeld inklusive kurzem Quellenbeleg (Zitat/Abschnitt) und weise auf fehlende oder kritische Angaben als Vorschlag für Betriebsauflagen hin. Antworte ausschließlich als valides JSON.');
```

---

## 4. Hochflexibler WebGUI-Prozess- & Formular-Designer

Ein Kernmerkmal von **F-046** ist, dass Administratoren und Prozessverantwortliche den gesamten Beschaffungsablauf unter `/admin/app-procurement/blueprints` **visuell im Browser** zusammenstellen und jederzeit an veränderte Unternehmensrichtlinien anpassen können:

### 4.1 Dreistufige Flexibilität im Blueprint-Editor
1. **Teil A – Dynamisches Antragsformular (`intake_form_schema_json`):**
   * Nutzt den etablierten visuellen Formular-Baukasten (Text, Textarea, Select, Checkbox, Zahl/Budget, Datum, CMDB-Referenz, bedingte Anzeige via `depends_on`).
   * Definiert, welche Basisfragen der Antragsteller beim Start beantworten muss (z. B. *„Werden personenbezogene Daten verarbeitet?“*, *„Werden Cloud-/KI-Funktionen genutzt?“*, *„Geschätzte Nutzerzahl“*).
2. **Teil B – Frei konfigurierbare Phasen (`Stages`) & Prüf-Gates (`Gates`):**
   * **Beliebige Phasen:** Phasen lassen sich frei anlegen, umbenennen, umsortieren und löschen (z. B. *Phase 1: Vorprüfung & Architektur*, *Phase 2: Compliance & Sicherheit*, *Phase 3: Kaufmännische Prüfung & Einkauf*, *Phase 4: Bereitstellung & Go-Live*).
   * **Parallele & Sequenzielle Prüf-Gates (DAG):** Innerhalb einer Phase können beliebig viele Gates angelegt werden, die entweder **parallel** (z. B. *ISB*, *Datenschutz* und *Betriebsrat* prüfen gleichzeitig) oder **sequenziell** (`depends_on_gate_keys`, z. B. *Budgetfreigabe erst nach positivem Architektur- & Sicherheits-Votum*) ablaufen. Im Blueprint-Designer werden Abhängigkeiten über eine ergonomische DAG-Leiste mit Chips, Direkt-Entfernen (`×`), phasengruppiertem Such- und Auswahldialog sowie interaktiver Flowchart-Graphvorschau visualisiert.
   * **Bedingte Gate-Aktivierung (Conditional Rules):** Für jedes Gate kann im GUI-Editor eine Aktivierungsregel hinterlegt werden, die sich auf Felder des Antragsformulars oder vorheriger Gates bezieht:
     * *Beispiel 1:* Gate **„Datenschutz & AVV-Prüfung (DSB)“** wird nur aktiv, wenn `intake.personal_data != 'no'`. Andernfalls erhält das Gate automatisch den Status `skipped_by_condition` (*„Nicht erforderlich gemäß Antragsdaten“*) und wird im PDF-Dossier entsprechend ausgewiesen.
     * *Beispiel 2:* Gate **„Vorstandsfreigabe“** wird nur aktiv, wenn `estimated_annual_cost >= 25000`.
   * **Individueller Checklisten-Baukasten je Prüf-Gate (`form_schema_json`):** Jedes Gate besitzt im Blueprint-Editor seinen eigenen Formular-Designer. So definiert der ISB seine Prüffelder (z. B. Dropdown *Schutzbedarfsklasse*, Checkbox *Zwei-Faktor-Authentifizierung möglich*, Textfeld *Technische Restrisiken*) selbst über die GUI.
   * **Bevorzugte Dokumentenkategorien je Gate (`preferred_doc_categories`):** Im Gate-Editor kann festgelegt werden, welche Herstellerdokumente (z. B. `toms_security` und `security_certificate` beim ISB-Gate; `avv_gdpr` und `toms_security` beim Datenschutz-Gate; `offer` beim Einkaufs-Gate) für die KI-Auswertung dieses Gates standardmäßig herangezogen werden.
3. **Teil C – Konfigurierbares PDF-Dossier-Layout (`pdf_config_json`):**
   * Im Blueprint lässt sich steuern, welchen Titel/Untertitel das generierte PDF trägt, welche Kapitel enthalten sind, ob übersprungene Gates (`skipped_by_condition`) kompakt oder ausführlich dargestellt werden und welche Unterschrifts-/Signaturzeilen am Dokumentende erscheinen.

---

### 4.2 Optionale KI-gestützte Dokumentenauswertung & Intelligentes Vorbefüllen (Intake & Fach-Gates)

Um sowohl den **Antragsteller** als auch alle **nachgelagerten Fachprüfer (ISB, Datenschutz, Architektur, Einkauf)** von mühsamer Such- und Tipparbeit in umfangreichen Herstellerdokumenten zu entlasten, integriert F-046 eine zweistufige, strikt an die **6 KI-Leitplanken (`docs/ai_guidelines.md`)** gebundene Dokumenten-Assistenz (`AppProcurementAiAssistantService`):

```mermaid
sequenceDiagram
    autonumber
    actor User as Antragsteller / Fachprüfer (z. B. ISB)
    participant UI as Beschaffungsakte WebGUI
    participant Ext as ProcurementDocumentExtractorService
    participant AI as AppProcurementAiAssistantService
    participant LLM as Ollama / LlmProvider (AiTask::PROCUREMENT_DOC_ANALYSIS)

    User->>UI: Lädt Hersteller-Unterlagen hoch (z. B. Produktblatt, Angebot, TOMs.pdf, AVV.pdf)
    UI->>Ext: Lokale Textextraktion (PDF/DOCX/TXT/MD -> extracted_text)
    Ext-->>UI: Dokument im Akten-Pool indiziert (Kategorie: z. B. "TOMs / Sicherheit")

    Note over User,UI: Anwendungsfall A (Intake) oder Anwendungsfall B (Fach-Gate, z. B. ISB)
    User->>UI: Klick auf "✨ Felder aus Herstellerunterlagen (z. B. TOMs) per KI vorbefüllen"
    UI->>AI: analyzeDocumentsForSchema(procurementId, targetGateKey, selectedAttachmentIds, formSchema)
    AI->>AI: Prüfe SystemModule::AI_ASSISTANT, Task-Toggle & Service-Center-Policy
    AI->>AI: Isoliere Dokumententexte in <vendor_document> Tags & maskiere PII (falls externer Provider)
    AI->>LLM: Sende Ziel-Feldschema (JSON) + extrahierte Dokumentenabschnitte
    LLM-->>AI: Strukturierte Feldvorschläge + Quellenbelege (Fundstelle) + Auflagen-Entwurf
    AI->>AI: Strikte JSON-Schema- & Auswahloptions-Validierung
    AI-->>UI: Typisiertes ProcurementAiPrefillResultDto
    UI-->>User: Füllt Formularfelder als editierbaren Entwurf vor (Badge: "✨ KI-Vorschlag + Zitat")
    User->>User: Prüft Werte, korrigiert bei Bedarf & speichert/entscheidet aktiv (Human-in-the-Loop)
```

#### Stufe 1: Unterstützung für den Antragsteller beim Erstantrag (`Intake Pre-Fill`)
1. Direkt im Erstellungsformular (`/app-procurement/create`) kann der Antragsteller vorhandene Hersteller-Unterlagen (z. B. **Produktdatenblatt**, **Leistungsbeschreibung**, **Angebot / Kostenvoranschlag** oder **Security Fact Sheet**) hochladen oder Textabschnitte einfügen.
2. Per Klick auf **„✨ Hersteller-Unterlagen auswerten & Formular vorbefüllen“** analysiert die KI die Dokumente und schlägt Werte vor für:
   * **Basis-Stammdaten:** Anwendungsname (`application_name`), Hersteller (`vendor_name`), Version (`target_version`), Betriebsmodell (`deployment_model`: SaaS / On-Premise / Hybrid), geschätzte Einmal- und Jahreskosten (`estimated_one_time_cost`, `estimated_annual_cost`).
   * **Dynamische Antragsfelder (`intake_form_schema_json`):** z. B. Fachlicher Verwendungszweck, Verarbeitung personenbezogener Daten (Ja/Nein), Cloud-Hosting-Region oder Schnittstellenbedarf.
3. Jedes vorbefüllte Feld zeigt ein dezentes Info-Badge **„✨ KI-Vorschlag (Quelle: Produktblatt.pdf)“** mit dem gefundenen Textzitat als Tooltip.

#### Stufe 2: Unterstützung für die späteren Fachbereiche / Prüf-Gates (ISB, Datenschutz, Architektur, Einkauf)
1. **Gemeinsamer Dokumenten-Pool mit Fach-Kategorisierung:** Alle im Verfahrensverlauf (vom Antragsteller oder von Prüfern) hochgeladenen Dokumente stehen in der Beschaffungsakte typisiert bereit:
   * `product_sheet` (Produktdatenblatt / Leistungsbeschreibung)
   * `offer` (Angebot / Lizenz- & Preisblatt → relevant für **Einkauf / SAM**)
   * `toms_security` (**TOMs – Technische & Organisatorische Maßnahmen** → relevant für **ISB** & **Datenschutz**)
   * `avv_gdpr` (Auftragsverarbeitungsvertrag / Subunternehmerliste → relevant für **Datenschutz / DSB**)
   * `security_certificate` (ISO 27001, BSI C5, SOC 2, Pentest-Bericht → relevant für **ISB**)
   * `architecture_diagram` (Architektur-, Netzwerk- & SSO/SCIM-Spezifikation → relevant für **IT-Architektur**)
2. **Gezielte KI-Auswertung im jeweiligen Fach-Gate:**
   * Öffnet beispielsweise der **ISB (Informationssicherheitsbeauftragte)** sein Gate *„Informationssicherheit & Schutzbedarf“*, sieht er die hochgeladenen **TOMs** und Sicherheitszertifikate.
   * Mit einem Klick auf **„✨ Gate-Checkliste aus Dokumenten (TOMs / Zertifikate) vorbefüllen“** wertet die KI gezielt den extrahierten Text der ausgewählten Dokumente gegen das **spezifische Formularschema dieses Gates (`gate.form_schema_json`)** aus:
     * *Beispiele für ISB-Felder aus TOMs:* Verschlüsselung at-rest/in-transit (z. B. AES-256 / TLS 1.3), Unterstützung von SSO (SAML 2.0 / OIDC) und MFA, Backup- & Recovery-Konzept, Rechenzentrumsstandort (z. B. EU / Frankfurt), vorhandene ISO-27001-Zertifizierung.
     * *Beispiele für DSB-Felder aus AVV & TOMs:* Standort von Sub-Auftragsverarbeitern, Drittlandtransfer (SCC/Angemessenheitsbeschluss), Löschfristen-Konzept, Pseudonymisierungsmöglichkeiten.
     * *Beispiele für Einkaufs-Felder aus Angeboten:* Lizenzmetrik (Named User / Concurrent / Server), Mindestvertragslaufzeit, Kündigungsfrist, Jährliche Wartungskosten.
3. **Automatischer Entwurf für Betriebsauflagen (`suggested_conditions`) & Lücken-Analyse:**
   * Stellt die KI bei der Analyse der TOMs oder des AVV fest, dass geforderte Sicherheitsmerkmale im Herstellerdokument **nicht erwähnt** sind oder **Einschränkungen** unterliegen (z. B. *„Single Sign-On laut Preisblatt nur im Enterprise-Tarif verfügbar“* oder *„Sub-Prozessor in den USA genannt“*), generiert sie zusätzlich einen **editierbaren Entwurf für das Feld „Verbindliche Auflagen (`conditions_text`)“** sowie offene Rückfragen für den Prüfer.

#### Einhaltung der 6 verbindlichen KI-Leitplanken (`docs/ai_guidelines.md`)

| Leitplanke | Technische Umsetzung in F-046 |
| :--- | :--- |
| **1. Human-in-the-Loop** | **Reine Vorbefüllung im Browser (Draft):** Die KI speichert niemals eigenmächtig Daten in der Datenbank und gibt niemals ein Prüf-Gate frei. Sie trägt Vorschläge lediglich in die Formularfelder der geöffneten Maske ein. Erst der menschliche Antragsteller bzw. Fachprüfer (ISB/DSB) prüft die Angaben und klickt aktiv auf *Speichern* bzw. *Freigabe erteilen*. |
| **2. Datenschutz & On-Premise-First** | **Lokale Textextraktion & Ollama-First:** Die Textextraktion aus PDF/DOCX/TXT erfolgt rein lokal in PHP ohne Cloud-Dienste. Das Standard-Sprachmodell läuft lokal über Ollama (`AiTask::PROCUREMENT_DOC_ANALYSIS`). Bei optionalen externen APIs greift vorab der `PiiSanitizer`. |
| **3. Resilienz & Graceful Degradation** | **100 % Funktion ohne KI:** Ist `SystemModule::AI_ASSISTANT` oder der Task `procurement_doc_analysis` deaktiviert oder der LLM-Server nicht erreichbar, werden die Vorbefüllungs-Buttons ausgeblendet bzw. ein freundlicher Fallback-Hinweis angezeigt; alle Formulare bleiben uneingeschränkt manuell bedienbar. |
| **4. Schutz vor Prompt Injection** | **Delimiter-Isolation & Schema-Enforcement:** Extrahierte Texte aus Herstellerdokumenten gelten als `Untrusted Input` und werden strikt in `<vendor_document id="..." category="...">...</vendor_document>` gekapselt. Die KI-Antwort wird strikt gegen die erlaubten Feld-Keys und Select-Optionen des jeweiligen `form_schema_json` validiert. |
| **5. Revisionssicherheit & Transparenz** | **Quellenbeleg & Audit-Trail:** Jedes vorbefüllte Feld zeigt die genaue Fundstelle (`source_quote`) aus dem Dokument an. Beim Speichern eines KI-unterstützten Gates werden `ai_assisted = 1`, die herangezogenen `attachment_ids` sowie das verwendete Sprachmodell im `AuditLogRepository` und im PDF-Dossier dokumentiert. |
| **6. Mandanten-Governance** | **Granulare Abschaltbarkeit:** Steuerbar global über `SystemModule::AI_ASSISTANT`, auf Task-Ebene über `ai_task_configurations` (`procurement_doc_analysis`) sowie pro Service-Center über `service_centers.ai_enabled`. |

---

### 4.3 Quorum & Vier-Augen-Prinzip je Prüf-Gate (`required_approvals_count`)

Zur Abbildung regulatorischer Vorgaben (z. B. MaRisk, BAIT, ISO 27001, BSI IT-Grundschutz) unterstützt jedes Prüf-Gate ein konfigurierbares Quorum:
1. **Konfiguration im Blueprint-Designer:** Jedes Gate definiert über `required_approvals_count` (Standard: 1), wie viele voneinander unabhängige Freigabestimmen erforderlich sind, bevor das Gate als freigegeben gilt.
2. **Revisionssichere Einzelstimm-Erfassung (`app_procurement_gate_votes`):** Jede Stimmabgabe wird mit Zeitstempel, Benutzer-ID, Vertretungsvermerk (`on_behalf_of_user_id`), Stimmvotum (`approved`, `approved_with_conditions`, `rejected`), individuellem Begründungstext und Auflagen erfasst.
3. **Selbstfreigabe-Sperre (Strict Self-Approval Prevention):** Der Antragsteller (`requester_user_id`) kann niemals eine Freigabestimme für sein eigenes Beschaffungsverfahren abgeben. Versuche führen zur Abweisung mit `ValidationException`.
4. **Sofort-Abbruch bei Ablehnung:** Sobald ein berechtigter Prüfer gegen das Gate stimmt (`rejected`), scheitert das Gate unmittelbar, um unnötige Folgearbeiten zu vermeiden.
5. **Auflagen-Aggregation:** Bei Erreichen des Quorums aggregiert das System sämtliche von den Einzelprüfern erteilten Auflagen verbindlich in das Gate und das Gesamtdossier.

---

### 4.4 Klärungsschleifen & Netto-SLA-Pausierung (`app_procurement_clarifications`)

Fehlen Fachprüfern Informationen (z. B. unvollständige AVV, unklare Schnittstellendokumentation), kann direkt aus dem Gate heraus eine strukturierte Klärungsschleife gestartet werden:
1. **Rückfrage stellen (`POST /app-procurement/{id}/gates/{gateId}/clarify`):** Der Prüfer formuliert seine Frage. Das Gate wechselt in `clarification_requested`, das Verfahren in `clarification_needed`.
2. **Netto-SLA-Stoppuhr (`isSlaPaused()`, `sla_paused_at`):** Die Netto-Bearbeitungszeit (SLA) wird automatisch angehalten. Die Wartezeit auf den Antragsteller wird ihm nicht als Durchlaufzeit des Prüfers angerechnet.
3. **Beantwortung & Fortsetzung (`POST /app-procurement/{id}/clarifications/{clarId}/answer`):** Beantwortet der Antragsteller die Rückfrage, wird die pausierte Dauer in `total_sla_pause_minutes` aufaddiert, `sla_paused_at` zurückgesetzt und das Gate kehrt in den Prüfstatus zurück.
4. **Transparenz:** Der vollständige Klärungsthread erscheint in der Aktenansicht und als eigenes Kapitel im PDF-Freigabedossier.

---

### 4.5 Gate-Dynamik: Wiedereröffnung (Reopening) & Ad-hoc Gates zur Laufzeit

Reale Beschaffungsprozesse erfordern Flexibilität bei neuen Risiken oder Sonderkonstellationen:
1. **Wiedereröffnung entschiedener Gates (`POST /app-procurement/{id}/gates/{gateId}/reopen`):** Werden nachträglich kritische Sicherheitslücken (z. B. CVE im Hersteller-Produkt) oder geänderte Vertragsbedingungen bekannt, können autorisierte Rollen (`procurement.gate.reopen`) ein bereits freigegebenes Gate begründet wieder in `pending` versetzen. Das Verfahren wechselt zurück in `in_review`, und der Reopening-Zähler wird inkrementiert.
2. **Ad-hoc Gates zur Laufzeit (`POST /app-procurement/{id}/adhoc-gate`):** Zeigt sich während der Prüfung, dass eine zusätzliche Instanz beteiligt werden muss (z. B. Exportkontrolle, Spezial-Betriebsrat, erweiterte IT-Revision), kann ein Ad-hoc-Gate dynamisch in die Phasen- und DAG-Struktur eingefügt werden (`procurement.gate.adhoc`).

---

### 4.6 Enterprise-Routing & Stellvertreter-Regelung (`i. V.`)

Die Zuweisung von Prüf-Gates (`assignee_type` / `assignee_value`) integriert sich nahtlos in das ServiceAnker-Rechtesystem:
* **Unterstützte Zuweisungstypen:** ITIL-Rolle (`role`), konkreter Benutzer (`user`), Benutzergruppe (`group`), IRM-Stelle (`position`), Service-Center (`service_center`), Antragsteller (`requester` für dynamische Zuweisung an den einreichenden User) und dynamische Rollen (`business_owner`, `technical_owner`).
* **Unterstützte Formularfeldtypen in Blueprints & Gates:** Einzeiliger Text (`text`), Mehrzeiliger Textbereich (`textarea`), Numerische Werte (`number`), Datumsangaben (`date` mit Datepicker) sowie statische oder dynamische Auswahllisten (`select`).
* **Stellvertreter-Regelung (`F-039`):** Ist ein Prüfer abwesend, können hinterlegte Stellvertreter die Stimme im Namen des Prüfers abgeben. Das System dokumentiert dies revisionssicher mit `on_behalf_of_user_id` und weist im PDF-Dossier den Vermerk `i. V. Vorname Nachname` aus.

---

### 4.7 Automatisierter Dossier-Versand bei Freigabe (`completion_recipients_json`)

Sobald alle Phasen und Prüf-Gates erfolgreich durchlaufen sind (`approved` bzw. `approved_with_conditions`), generiert das System das finale PDF-Dossier und versendet es auf Wunsch vollautomatisch per E-Mail an die im Blueprint oder Antrag konfigurierten Empfänger (z. B. Einkauf, Geschäftsführung, Datenschutzarchiv).

---

## 5. Ausführliches PDF-Freigabe- & Compliance-Dossier (`AppProcurementPdfService`)

Am Ende des Beschaffungsprozesses (sowie jederzeit als Vorab-Abzug mit Wasserzeichen *„ENTWURF / IN PRÜFUNG“*) erzeugt ServiceAnker per Knopfdruck (`GET /app-procurement/{id}/pdf`) ein mehrseitiges, nativ generiertes **PDF-Dokument (Zero-Dependency Native PDF Generator)** ohne Abhängigkeit von externen Cloud-Diensten oder unsicheren Shell-Aufrufen:

### Aufbau des generierten PDF-Dokuments
1. **Deckblatt / Kopfblock & Executive Summary:**
   * Organisations-Header, Dokumenttitel (*„Prüf-, Compliance- & Freigabedossier zur Anwendungsbeschaffung“*), Vorgangsnummer (`APP#YYYY-MM-DD-XXXX`), Ausstellungsdatum und aktueller Gesamtstatus.
   * **Steckbrief der Anwendung:** Name, Hersteller, Version, Bereitstellungsmodell (SaaS / On-Premise / Hybrid), Antragsteller, künftiger Fachverantwortlicher (Dataowner), technischer Verantwortlicher, Kostenstelle sowie geschätzte Einmal- und Jahreskosten (TCO).
2. **Kapitel 1 – Fachliche Bedarfsbegründung & Redundanzprüfung:**
   * Strukturierte Darstellung aller Antworten aus dem Eingangsformular (`intake_data_json`).
   * Dokumentation des durchgeführten CMDB-Bestands- und Duplikat-Checks.
3. **Kapitel 2 – Ergebnisse der Fachprüfungen (Phasen & Gates im Detail):**
   * Für jede Phase und jedes Prüf-Gate (z. B. *IT-Architektur*, *Informationssicherheit / ISB*, *Datenschutz / DSGVO*, *Personal-/Betriebsrat*, *Einkauf*):
     * Status-Badge (*Freigegeben*, *Freigegeben unter Auflagen*, *Abgelehnt*, *Bedingt übersprungen*).
     * Vollständige Tabelle aller vom jeweiligen Fachprüfer ausgefüllten Gate-Prüffelder (`form_data_json`) inkl. Vermerk, welche Herstellerdokumente (z. B. TOMs, AVV) geprüft wurden.
     * Hervorgehobener Kasten für **verbindliche Auflagen (`conditions_text`)** und fachliche Stellungnahme (`decision_comment`).
4. **Kapitel 3 – Zusammenfassung aller verbindlichen Betriebsauflagen:**
   * Konsolidierte Checkliste sämtlicher Auflagen aus allen Gates, die vor oder während des Betriebs einzuhalten sind.
5. **Kapitel 4 – Revisionssichere Freigabe- & Signaturtabelle:**
   * Lückenloser Nachweis aller Entscheider: Gate-Name, Quorum-Anforderung und erhaltene Stimmen, zuständige Stelle/Rolle, Name des unterzeichnenden Prüfers (inkl. `i. V.`-Vermerk bei Stellvertretern gemäß `F-039`), Einzelstimmenprotokoll, exakter Zeitstempel und Entscheidung.
   * Optionaler visueller Unterschriftsblock für physische/digitale Gegenzeichnung durch Geschäftsführung oder Einkauf.
6. **Kapitel 5 – Verknüpfte Betriebs-Artefakte & Nachweisdokumente (Anlagenverzeichnis):**
   * Referenzen auf die per 1-Klick-Transition erzeugten Datensätze: CMDB-CI-Nummer (`CI#`), SAM-Vertragsnummer (`CTR#`), Lizenzpool und Change-Nummer (`CHG#`).
   * Liste aller der Akte beigefügten Dateien (Produktblätter, Angebote, TOMs, AVV, Zertifikate) inkl. Dokumentenkategorie, Dateigröße, Upload-Datum und **SHA-256-Prüfsumme** jeder Anlage.
7. **Kapitel 6 – Netto-SLA Klärungsschleifen & Rückfragen-Historie:**
   * Lückenloser Nachweis sämtlicher Klärungsfragen, Antworten des Antragstellers, beteiligter Personen und der minutengenauen Dauer der Netto-SLA-Pausierung.
8. **Fußzeile & Kryptografisches Integritätssiegel:**
   * Durchgehende Seitennummerierung (`Seite X von Y`), Vorgangsnummer auf jeder Seite sowie ein abschließender Revisionsblock mit dem **SHA-256-Hash** des Dossiers.

---

## 6. Domänen-Schicht (Enums, Models, DTOs, Repositories)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, keine losen Arrays, reine Models ohne SQL):

* **Backed Enums (`App\Enums\*`):**
  * `App\Enums\SystemModule::APP_PROCUREMENT = 'app_procurement'`
  * `App\Enums\AiTask::PROCUREMENT_DOC_ANALYSIS = 'procurement_doc_analysis'`
  * `App\Enums\ProcurementStatus: string`:
    * `DRAFT = 'draft'`
    * `SUBMITTED = 'submitted'`
    * `IN_REVIEW = 'in_review'`
    * `CLARIFICATION_NEEDED = 'clarification_needed'`
    * `APPROVED = 'approved'`
    * `APPROVED_WITH_CONDITIONS = 'approved_with_conditions'`
    * `PURCHASING = 'purchasing'`
    * `ROLLOUT = 'rollout'`
    * `COMPLETED = 'completed'`
    * `REJECTED = 'rejected'`
    * `CANCELLED = 'cancelled'`
  * `App\Enums\ProcurementGateStatus: string`:
    * `LOCKED = 'locked'` (wartet auf Vorgänger-Gates im DAG)
    * `PENDING = 'pending'` (bereit zur Prüfung)
    * `IN_PROGRESS = 'in_progress'`
    * `CLARIFICATION_REQUESTED = 'clarification_requested'`
    * `APPROVED = 'approved'`
    * `APPROVED_WITH_CONDITIONS = 'approved_with_conditions'`
    * `REJECTED = 'rejected'`
    * `SKIPPED_BY_CONDITION = 'skipped_by_condition'`
  * `App\Enums\ApplicationDeploymentModel: string`:
    * `SAAS = 'saas'`, `ON_PREMISE = 'on_premise'`, `HYBRID = 'hybrid'`, `DESKTOP_CLIENT = 'desktop_client'`, `MOBILE_APP = 'mobile_app'`
  * `App\Enums\ProcurementDocumentCategory: string`:
    * `PRODUCT_SHEET = 'product_sheet'` (Produktdatenblatt / Leistungsbeschreibung)
    * `OFFER = 'offer'` (Angebot / Preis- & Lizenzblatt)
    * `TOMS_SECURITY = 'toms_security'` (TOMs – Technische & Organisatorische Maßnahmen)
    * `AVV_GDPR = 'avv_gdpr'` (AVV / Datenschutz-Unterlagen)
    * `SECURITY_CERTIFICATE = 'security_certificate'` (ISO 27001, BSI C5, SOC 2, Pentest)
    * `ARCHITECTURE_DIAGRAM = 'architecture_diagram'` (Architektur & Schnittstellen)
    * `WORKS_COUNCIL = 'works_council'` (Betriebs-/Personalratsunterlagen)
    * `DOSSIER_PDF = 'dossier_pdf'` (Archiviertes Freigabedossier)
    * `GENERAL = 'general'`
* **Models (`App\Models\*`):**
  * `AppProcurementBlueprint`, `AppProcurementRequest`, `AppProcurementGateInstance`, `AppProcurementGateVote`, `AppProcurementClarification`, `AppProcurementComment`, `AppProcurementAttachment`
* **Data Transfer Objects (`App\DTOs\Procurement\*`, `readonly class`):**
  * `SaveProcurementBlueprintDto`: Kapselt Stammdaten, `intakeFormSchema`, `stagesDefinition` (inkl. Quorum `required_approvals_count`, SLA Zielzeiten), `pdfConfig`, `defaultCiType` (`CiType`) und `completionRecipients`.
  * `CreateProcurementRequestDto` & `UpdateProcurementRequestDto`: Kapselt die Ersteinreichung und Entwurfsaktualisierung durch den Antragsteller inkl. `targetCiType` (`CiType`), Rollen-/Stellen-Verantwortlichen, SLA-Profil und Dossier-Empfängern.
  * `SubmitGateDecisionDto`: Kapselt Gate-ID, Prüfer-ID, ausgefüllte Gate-Formulardaten (`array $formData`), Votum (`ProcurementGateStatus`), verbindliche Auflagen (`?string $conditionsText`), Begründung sowie `bool $aiAssisted` und `list<int> $aiSourceAttachmentIds`.
  * `SubmitGateVoteDto`: Kapselt Einzelstimmabgaben im Quorum-Verfahren inkl. `voteStatus`, `conditionsText`, `decisionComment`, Stellvertreterbezug (`onBehalfOfUserId`) und Formular-Teildaten.
  * `RequestClarificationDto` & `AnswerClarificationDto`: Kapseln das Stellen und Beantworten von Klärungsfragen inkl. Netto-SLA Pausierung und Berechnung der Unterbrechungsminuten.
  * `ReopenGateDto`: Kapselt das begründete Wiedereröffnen bereits entschiedener Gates.
  * `InsertAdhocGateDto`: Kapselt das dynamische Einfügen von Ad-hoc Gates zur Laufzeit inkl. Phase, Nachfolger-Bindung und Quorum.
  * `AnalyzeProcurementDocumentsRequestDto` & `ProcurementAiPrefillResultDto`: Typisierte Ein- und Ausgabe für die KI-Dokumentenauswertung.
  * `ExecuteProcurementTransitionDto`: Steuert die 1-Klick-Übernahme nach CMDB, SAM, IRM und Change Management am Prozessende inkl. flexibler `cmdbCiType`-Auswahl.
* **Repositories (`App\Repositories\*`):**
  * `AppProcurementBlueprintRepository`
  * `AppProcurementRepository` (inkl. SLA-Pausensteuerung `pauseSla`, `resumeSla`, Dossier-Empfängerverwaltung)
  * `AppProcurementGateRepository` (inkl. Quorum-Voting `insertVote`, `countApprovalsForGate`, Klärungsschleifen, Reopening und Ad-hoc Gates)

---

## 7. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6, 7 & 14**:

* **Neue Services (`App\Services\*`):**
  * `AppProcurementBlueprintService`: Validiert und speichert die im GUI-Designer erstellten Prozess-Blueprints (inkl. Zykluserkennung im Gate-DAG, Validierung der Feld- und Bedingungsschemata) und liefert vorkonfigurierte Best-Practice-Blueprints beim Seeding mit.
  * `AppProcurementService`: Steuert den gesamten Lebenszyklus eines Beschaffungsverfahrens (`APP#`), evaluiert bei Einreichung und nach jedem Gate-Abschluss die bedingten Gate-Regeln (`Conditional Gates`) sowie die DAG-Freischaltung nachfolgender Gates, verarbeitet Rückfragen und führt beim Go-Live die **atomare 1-Klick-Transition** (Anlage von CMDB-CI, SAM-Vertrag/Lizenzpool, IRM-Rollen und Rollout-Change) durch.
  * `ProcurementDocumentExtractorService`: Extrahiert beim Upload von Herstellerunterlagen (PDF, DOCX, TXT, Markdown, CSV, JSON) rein lokal und ohne externe Abhängigkeiten den durchsuchbaren Klartext (`extracted_text`), sodass sowohl Volltextsuche als auch die KI-gestützte Gate-Auswertung unmittelbar auf Inhalte wie **TOMs**, **AVVs** oder **Angebote** zugreifen können.
  * `AppProcurementAiAssistantService`: Führt die optionale KI-Auswertung (`AiTask::PROCUREMENT_DOC_ANALYSIS`) unter Einhaltung aller 6 KI-Leitplanken durch. Analysiert ausgewählte Herstellerunterlagen sowohl für das **Antragsformular (Intake)** als auch für **jedes nachgelagerte Fach-Gate** (z. B. ISB-Checkliste anhand hochgeladener TOMs), liefert Feldvorschläge mit Quellenbelegen (`source_quote`) und generiert Vorschläge für verbindliche Betriebsauflagen (`suggested_conditions`).
  * `AppProcurementPdfService`: Erzeugt das strukturierte, mehrseitige PDF-Dossier inkl. Tabellen-Rendering, Seitenumbruch-Berechnung, SHA-256-Signaturblock und Archivierung im Storage.
* **Atomare Transaktionen & Audit-Log (`AuditLogRepository`):**
  * Jede Änderung an Blueprints (`procurement_blueprint.created`, `procurement_blueprint.updated`), jede Einreichung (`procurement.submitted`), jede Gate-Entscheidung (`procurement.gate.decided`, inkl. `ai_assisted`-Flag und genutzter Dokumenten-IDs), jede Rückfrage sowie die Go-Live-Transition (`procurement.transition.executed`) und PDF-Archivierung (`procurement.dossier.archived`) werden **in derselben Datenbank-Transaktion** im `AuditLogRepository` protokolliert.
* **Asynchrone Benachrichtigungen (`mail_queue`):**
  * Wird ein Prüf-Gate freigeschaltet (`PENDING`), erhalten die zuständigen Fachprüfer bzw. Gruppenmitglieder (unter Berücksichtigung von Stellvertretern und Notification-Center-Präferenzen aus `F-038`) eine Benachrichtigung.
  * Bei Rückfragen (`clarification_requested`) sowie bei Abschluss/Freigabe wird der Antragsteller informiert.

---

## 8. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4, 8 & 10** (`docs/gui_guidelines.md`):

* **Admin-Controller (`App\Controllers\Admin\AppProcurementBlueprintController`) & Views (`views/admin/procurement_blueprints/*`):**
  * `GET /admin/app-procurement/blueprints` – Übersicht aller Prozess-Blueprints (SaaS, On-Premise, KI-Tool etc.) inkl. Klonen-Funktion.
  * `GET /admin/app-procurement/blueprints/create` & `GET /admin/app-procurement/blueprints/{id}/edit` – Interaktiver **GUI-Prozess- & Formular-Designer** (Drag-&-Drop-Phasen, Gate-Konfigurator, Bedingungs-Builder, integrierter Feld-Generator je Gate, Zuordnung bevorzugter Dokumentenkategorien und PDF-Vorschau-Konfiguration).
  * `POST /admin/app-procurement/blueprints` & `POST /admin/app-procurement/blueprints/{id}` – Speichern des Blueprints.
* **Fach-Controller (`App\Controllers\AppProcurementController`) & Views (`views/procurement/*`):**
  * `GET /app-procurement` – Dashboard & Filter-Übersicht aller Beschaffungsverfahren (mit Tabs: *„Alle Verfahren“*, *„Meine offenen Prüf-Gates“*, *„Meine Anträge“*, Phasen-Fortschrittsbalken und TCO-Kennzahlen).
  * `GET /app-procurement/create` – Blueprint-Auswahl und Antragsformular mit **Echtzeit-Duplikat- & Bestandsprüfung** sowie **„✨ Hersteller-Unterlagen hochladen & per KI vorbefüllen“**.
  * `POST /app-procurement` – Anlegen / Einreichen eines neuen Beschaffungsantrags (inkl. kategorisierter Erst-Unterlagen wie Produktblatt, Angebot, TOMs).
  * `POST /app-procurement/{id}/submit` – Verbindliches Einreichen eines vorab als Entwurf (`status = draft`) gespeicherten Beschaffungsantrags.
  * `GET /app-procurement/{id}` – **Strukturierte digitale Beschaffungsakte**:
    * Visuelle Phasen- & Gate-Stepper-Leiste (zeigt auf einen Blick, welche Gates abgeschlossen, aktiv, bedingt übersprungen oder noch gesperrt sind).
    * **Zentraler Herstellerdokumenten-Pool:** Kategorisierte Übersicht aller Unterlagen (`TOMs`, `AVV`, `Zertifikate`, `Angebote`, `Datenblätter`) mit Upload-Möglichkeit für Antragsteller und Fachprüfer.
    * Dedizierte Reiter je Prüf-Gate mit den jeweiligen strukturierten Fachformularen, Button **„✨ Aus Dokumenten (z. B. TOMs / AVV) per KI vorbefüllen“**, Quellenbeleg-Anzeige je Feld, Auflagen-Boxen und Entscheidungs-Aktionen (*Freigeben*, *Mit Auflagen freigeben*, *Rückfrage stellen*, *Ablehnen*).
    * **Transition-Cockpit (ab Status `approved` / `approved_with_conditions`):** 1-Klick-Assistent zur Erzeugung von CMDB-CI, SAM-Vertrag, Lizenzpool und Rollout-Change (`CHG#`).
  * `POST /app-procurement/{id}/gates/{gateId}/decide` – Speichern der Fachprüfung und Gate-Entscheidung.
  * `POST /app-procurement/{id}/gates/{gateId}/vote` – Abgabe einer Einzelstimme im Quorum-Verfahren (`approved`, `approved_with_conditions`, `rejected`) mit Selbstfreigabe-Sperre.
  * `POST /app-procurement/{id}/gates/{gateId}/clarify` – Stellen einer strukturierten Klärungsfrage an den Antragsteller (pausiert Netto-SLA).
  * `POST /app-procurement/{id}/clarifications/{clarId}/answer` – Beantwortung einer Klärungsfrage durch den Antragsteller (setzt Netto-SLA fort).
  * `POST /app-procurement/{id}/gates/{gateId}/reopen` – Begründete Wiedereröffnung eines bereits entschiedenen Gates.
  * `POST /app-procurement/{id}/gates/{gateId}/reassign` – Neuzuweisung oder fachliche Delegation eines aktiven Prüf-Gates an eine andere IRM-Stelle, Rolle, Service-Center oder Benutzer (`ReassignProcurementGateDto`).
  * `POST /app-procurement/{id}/adhoc-gate` – Dynamisches Einfügen eines Ad-hoc Prüf-Gates zur Laufzeit.
  * `POST /app-procurement/{id}/attachments` – Hochladen und Kategorisieren weiterer Herstellerunterlagen (z. B. nachgereichte TOMs oder AVV) inkl. automatischer lokaler Textextraktion.
  * `POST /app-procurement/{id}/transition` – Ausführen der 1-Klick-Überführung in CMDB, SAM, IRM und Change Management.
  * `GET /app-procurement/{id}/pdf` – Generierung und Download des ausführlichen **PDF-Freigabe- & Compliance-Dossiers** (wahlweise als Live-Download oder revisionssichere Final-Archivierung).
* **API-Controller (`App\Controllers\Api\AppProcurementApiController`):**
  * `GET /api/app-procurement/duplicate-check` – Echtzeit-Abgleich des eingetippten Anwendungsnamens gegen CMDB-CIs, SAM-Lizenzen und bestehende `APP#`-Verfahren.
  * `POST /api/app-procurement/ai/prefill-intake` – Wertet beim Erstantrag hochgeladene Herstellerdokumente per KI aus und liefert ein `ProcurementAiPrefillResultDto` zum Vorbefüllen der Antragsfelder.
  * `POST /api/app-procurement/{id}/gates/{gateId}/ai-prefill` – Wertet für ein spezifisches Fach-Gate (z. B. ISB, Datenschutz, Architektur, Einkauf) die im Verfahren hinterlegten Herstellerdokumente (z. B. **TOMs**, **AVV**, **Angebot**) aus und liefert Vorbefüllungswerte, Fundstellen-Zitate und Auflagen-Vorschläge.

---

## 9. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen, Enums, DTOs, Repositories, Services und Controllern.
- [x] Vollständige GUI-Konfigurierbarkeit: Phasen, Prüf-Gates, Zuständigkeiten, bedingte Aktivierungsregeln (`Conditional Gates`) und Gate-spezifische Checklisten-Formulare sind ohne Code-Änderung im Admin-Bereich editierbar.
- [x] Live-Duplikat-Check warnt bereits bei der Antragserfassung vor identischen oder ähnlichen Anwendungen in der CMDB und in laufenden Beschaffungen.
- [x] **Optionale KI-Dokumentenauswertung (Intake & Fach-Gates):** Hochgeladene Herstellerdokumente (z. B. Produktblätter, Angebote, **TOMs**, **AVV**, Zertifikate) werden lokal extrahiert und können unter strikter Einhaltung der 6 KI-Leitplanken (`Human-in-the-Loop`, Delimiter-Isolation, Graceful Degradation, Audit-Kennzeichnung) sowohl das Antragsformular als auch die späteren Fach-Checklisten (z. B. für den ISB oder DSB) inkl. Quellenbeleg und Auflagen-Entwurf vorbefüllen.
- [x] Jedes Prüf-Gate speichert strukturierte Fachdaten, optionale verbindliche Auflagen und unterstützt Stellvertreter-Freigaben (`F-039`).
- [x] Der `AppProcurementPdfService` generiert ohne externe Drittanbieter-Bibliotheken ein vollständiges, mehrseitiges PDF-Dokument mit allen Formulardaten, Gate-Checklisten, Auflagen, Zeitstempeln, Anlagen-Hashes und SHA-256-Prüfsumme.
- [x] Die 1-Klick Go-Live Transition legt atomar das CMDB-CI, den SAM-Vertrag/Lizenzpool und optional den Rollout-Change an und verknüpft diese in der Beschaffungsakte.
- [x] Vollständige Synchronisation der Dokumentation (`docs/TECHNICAL_DOCUMENTATION.md`, `docs/ADMIN_MANUAL.md`, `docs/USER_MANUAL.md`, `docs/user_manual/*.md`, `docs/PERMISSIONS.md`, `docs/roadmap.md`, `docs/FolderTree.md`) sowie erfolgreicher Lauf von `php bin/verify_docs.php`.

