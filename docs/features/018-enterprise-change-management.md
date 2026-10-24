# [F-017] Vollwertiges Change Management (Change Enablement): Change-Arten, Ausbringungstypen, Individuelle Change-Vorlagen & Change-Kalender

* **Status:** 📝 Konzeption / Geplant
* **ITIL v4 Practice:** Change Enablement, Release Management, Deployment Management, Service Configuration Management (CMDB), Service Desk
* **Verwandte Features:** [`F-001 (Ticket-Vorlagen WebGUI)`](001-ticket-templates-webgui.md), [`F-009 (Wartungsfenster & Status-Page)`](009-maintenance-and-status-page.md), [`F-010 (CMDB & Asset-Tracking)`](010-asset-tracking-and-cmdb-discovery.md), [`F-015 (Dynamische Vorlagen & Bedingte Workflows)`](015-dynamic-templates-cmdb-workflows.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bisher ist der Menüpunkt **„Änderung beantragen“** (`/tickets/create-change`) als statisches Einzelformular mit starren Kategorien, einem einzelnen CMDB-Dropdown und einer fest verdrahteten 2-stufigen Genehmigungskette (`teamlead` $\rightarrow$ `approver`) implementiert.

Für ein revisionssicheres, praxisnahes **ITIL v4 Change Enablement** wird das Modul zu einem vollwertigen **Change Management** ausgebaut:
1. **Unterteilung in Change-Arten (`ChangeCategory`):** Jeder Change wird fachlich präzise als **Release**, **Update**, **Wartung** oder **Notfallpatch** (Emergency Change) klassifiziert.
2. **Flexible Ziel-Zuordnung (CMDB-Assets vs. Ausbringungstyp):** Ein Change bezieht sich in der Praxis entweder auf **1..n konkrete CMDB-Assets** (z. B. Server, Switch, Datenbank) **oder** auf einen **übergreifenden Ausbringungstyp** (z. B. *Softwareverteilung / Intune*, *Gruppenrichtlinie (GPO)*, *Cloud / Microsoft 365 Tenant*, *CI/CD-Pipeline*, *Netzwerk-Rollout*), ohne dass jedes Endgerät einzeln verknüpft werden muss. Die Ausbringungstypen sind im Admin-Bereich frei konfigurierbar.
3. **Individuell gestaltbare Change-Vorlagen & Workflows:** Analog zu Incident- und Service-Request-Vorlagen (`F-001` & `F-015`) können Administratoren und Teamleads unter `/admin/templates` beliebig viele **Change-Vorlagen** inkl. dynamischem Formular-Builder (`form_schema`), Feldabhängigkeiten (`depends_on`), Standard-Textbausteinen für Implementierungs-, Test- und Rollback-Pläne sowie **individuellen mehrstufigen Genehmigungsworkflows** (`workflow_definition`) gestalten.
4. **Sonderlogik für Notfallpatches (Emergency Changes):** Kritische Sicherheitspatches oder Störungsbehebungen unterstützen einen beschleunigten **Fast-Track-Workflow** (Eil-Freigabe oder sofortige Umsetzung mit verpflichtender nachträglicher Dokumentation / Post-Implementation Review).
5. **Zeitplanung, Change-Kalender & Status-Page-Kopplung (`F-009`):** Changes erfassen geplante und tatsächliche Umsetzungsfenster, erwartete Downtime und Risiko-Einstufung, werden in einer dedizierten **Change-Übersicht inkl. Change-Kalender / Zeitstrahl** visualisiert und können bei Freigabe automatisch ein Wartungsfenster auf der Status-Page (`monitored_services` / `service_incidents_broadcasts`) schalten.

```mermaid
flowchart TD
    Start["Change beantragen (/changes/create)"] --> TemplateSelect["Auswahl einer Change-Vorlage (oder Standard-Change)"]
    TemplateSelect --> Classify["Change-Art: Release | Update | Wartung | Notfallpatch"]
    Classify --> TargetSwitch{"Ziel-Zuordnung (Entweder / Oder)"}
    TargetSwitch -->|"CMDB-basiert"| CmdbSelect["1..n CMDB-Assets auswählen (ticket_asset_links)"]
    TargetSwitch -->|"Ausbringungs-basiert"| DeploySelect["Ausbringungstyp wählen (z. B. GPO, Intune, Cloud, CI/CD)"]
    CmdbSelect --> Form["Dynamische Vorlagenfelder + Zeitfenster + Risiko + Rollback-/Testplan"]
    DeploySelect --> Form
    Form --> EmergencyCheck{"Notfallpatch mit Sofort-Umsetzung?"}
    EmergencyCheck -->|"Nein (Regulär)"| Workflow["Individueller Genehmigungsworkflow (Dataowner / Teamlead / CAB)"]
    EmergencyCheck -->|"Ja (Fast-Track)"| Impl["Phase: In Umsetzung (Implementing) + Eil-/Nachtrags-Freigabe"]
    Workflow -->|"Genehmigt"| Scheduled["Phase: Geplant (Scheduled) -> Change-Kalender & optionales Status-Page-Wartungsfenster"]
    Scheduled --> Impl
    Impl --> Outcome["Ergebnis-Dokumentation (PIR): Erfolgreich | Mit Problemen | Rollback durchgeführt"]
```

### User Stories
* **Als Change Requester / Agent** möchte ich beim Erstellen eines Changes eine passende **Change-Vorlage** (z. B. *„Firewall-Regeländerung“*, *„Monatliches Windows-Patchday-Rollout“*, *„ERP Major Release“*, *„Kritischer Zero-Day-Notfallpatch“*) auswählen können, damit alle benötigten Zusatzfelder, Checklisten und Genehmigungsschritte automatisch geladen werden.
* **Als Change Requester / Agent** möchte ich festlegen können, ob der Change **konkrete CMDB-Assets (1..n)** oder einen **Ausbringungstyp** (z. B. *Softwareverteilung / Intune* oder *GPO*) betrifft, damit auch flächendeckende Rollouts sauber erfasst werden.
* **Als Admin oder Teamlead** möchte ich im Admin-Bereich sowohl die **Ausbringungstypen** verwalten als auch im **Vorlagen-Editor (`/admin/templates`)** individuelle Change-Vorlagen mit eigenen Zusatzfeldern, Feldabhängigkeiten und bedingten Freigabeketten (z. B. CI-Owner/Dataowner $\rightarrow$ CAB) konfigurieren können.
* **Als Change Manager / Teamlead** möchte ich in einer **Change-Übersicht mit Change-Kalender** alle geplanten Releases, Updates, Wartungen und Notfallpatches im Zeitverlauf sehen und Terminüberschneidungen (Change-Kollisionen) sofort erkennen.
* **Als Operations-Verantwortlicher** möchte ich bei einem genehmigten Change optional ein **Wartungsfenster auf der Status-Page (F-009)** inkl. SLA-Pausierung aktivieren und den Change mit behobenen **Problems / Known Errors** oder ausgelösten **Incidents** verknüpfen können.
* **Als Revisor** möchte ich den gesamten Lebenszyklus eines Changes (Beantragung, Risikoanalyse, CAB-/Fast-Track-Freigabe, tatsächlicher Umsetzungszeitraum, Rollback-Entscheidung und Post-Implementation Review) lückenlos im Audit-Trail prüfen können.

---

## 2. Rollen & Berechtigungen (RBAC)

Welche Systemrollen (`App\Enums\UserRole`) und feingranularen Berechtigungen (`permissions.slug`) sind betroffen?

| Rolle | Berechtigung / Sichtbarkeit | Neue / Erweiterte Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Konfiguration der Ausbringungstypen, Change-Vorlagen, Workflows, Freigaben und Durchführung. | `change.manage`, `change.create`, `change.approve_emergency`, `template.manage` |
| **Teamlead (Change Manager)** | Verwaltung von Change-Vorlagen & Ausbringungstypen, Planung im Change-Kalender, CAB- & Notfall-Freigaben, Durchführung. | `change.manage`, `change.create`, `change.approve_emergency`, `template.manage` |
| **Agent** | Beantragen und Umsetzen von Changes über Change-Vorlagen, Dokumentation des Umsetzungsergebnisses (PIR / Rollback), Einsicht in den Change-Kalender. | `change.create`, `change.implement`, `change.view` |
| **Approver (CAB / Dataowner)** | Einsicht in zugewiesene Change-Freigaben (inkl. Risiko-, Test- und Rollback-Plan) sowie Erteilen/Ablehnen der Freigabe. | `approval.decide`, `change.view` |
| **Requester** | Kann (sofern eine Change-Vorlage als `is_public = 1` für Fachbereiche freigegeben ist) fachliche Änderungsanträge (RfC) einreichen und eigene Anträge verfolgen. | `ticket.create` *(bei öffentlichen Change-Vorlagen)* |
| **Revisor** | Revisionssicherer Lesezugriff auf alle Changes, Change-Kalender, Vorlagen, Ausbringungstypen, Fast-Track-Begründungen und den Audit-Trail. | `change.view`, `template.view`, `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Geplante Migrationen für alle drei unterstützten Datenbank-Dialekte (`database/migrations/027_create_enterprise_change_management.sql` sowie `mysql/`, `pgsql/`, `sqlsrv/` gemäß **F-016**):

1. **Neue Tabelle `change_deployment_types`:** Frei konfigurierbare Ausbringungstypen inkl. Standard-Seed (z. B. *Softwareverteilung / Intune / SCCM*, *Gruppenrichtlinie (GPO)*, *Cloud / Microsoft 365 Tenant*, *CI/CD-Pipeline & Container*, *Netzwerk- & Infrastruktur-Rollout*, *Manuelles Vor-Ort-Rollout*).
2. **Neue Detailtabelle `change_request_details` (1:1 zu `tickets` für `type = 'change'`):** Speichert die strukturierten Change-Management-Attribute in 3NF ohne Überfrachtung der allgemeinen `tickets`-Tabelle.
3. **Erweiterung von `service_catalog_items`:** Optionale Vorgabefelder für Change-Vorlagen (`template_type = 'change'`), wie voreingestellte Change-Art (`default_change_category`), Zieltyp (`default_target_type`), Standard-Ausbringungstyp (`default_deployment_type_id`), Standard-Risiko (`default_risk_level`) sowie Standard-Vorlagentexte für Rollback- und Testplan (`default_rollback_template`, `default_test_plan_template`).

```sql
-- ============================================================================
-- Migration: 027_create_enterprise_change_management.sql (MySQL / MariaDB)
-- Feature: F-017 – Vollwertiges Change Management (Change Enablement)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: change_deployment_types (Frei konfigurierbare Ausbringungstypen)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `change_deployment_types` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(60) NOT NULL UNIQUE COMMENT 'Technischer Schlüssel, z.B. intune-software, gpo, cicd-pipeline',
    `name` VARCHAR(120) NOT NULL COMMENT 'Anzeigename, z.B. Softwareverteilung (Intune / SCCM)',
    `description` VARCHAR(255) NULL COMMENT 'Erläuterung des Ausbringungswegs',
    `icon` VARCHAR(50) NOT NULL DEFAULT 'layers' COMMENT 'SVG-Icon-Name',
    `default_risk_level` VARCHAR(20) NOT NULL DEFAULT 'medium' COMMENT 'ChangeRiskLevel: low, medium, high, critical',
    `requires_cab_by_default` TINYINT(1) NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` INT UNSIGNED NOT NULL DEFAULT 100,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_cdt_active_sort` (`is_active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: change_request_details (Strukturierte Change-Metadaten zu tickets)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `change_request_details` (
    `ticket_id` INT UNSIGNED PRIMARY KEY COMMENT '1:1 FK zu tickets.id (type = change)',
    `change_category` VARCHAR(30) NOT NULL DEFAULT 'update' COMMENT 'ChangeCategory: release, update, maintenance, emergency_patch',
    `target_type` VARCHAR(30) NOT NULL DEFAULT 'cmdb_assets' COMMENT 'ChangeTargetType: cmdb_assets, deployment_type',
    `deployment_type_id` INT UNSIGNED NULL COMMENT 'Gesetzt wenn target_type = deployment_type',
    `risk_level` VARCHAR(20) NOT NULL DEFAULT 'medium' COMMENT 'ChangeRiskLevel: low, medium, high, critical',
    `change_phase` VARCHAR(30) NOT NULL DEFAULT 'submitted' COMMENT 'ChangePhase: submitted, cab_review, scheduled, implementing, pir_review, completed, rejected, cancelled',
    `outcome` VARCHAR(30) NULL DEFAULT NULL COMMENT 'ChangeOutcome: successful, successful_with_issues, failed_rolled_back, cancelled',
    `is_emergency_fast_track` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Notfallpatch mit sofortiger Umsetzung / Eil-Freigabe',
    `emergency_justification` TEXT NULL COMMENT 'Pflichtbegründung bei Notfallpatch / Fast-Track',
    `planned_start_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Geplanter Umsetzungsbeginn (UTC)',
    `planned_end_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Geplantes Umsetzungsende (UTC)',
    `actual_start_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Tatsächlicher Beginn (UTC)',
    `actual_end_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Tatsächliches Ende (UTC)',
    `expected_downtime_minutes` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Erwartete Ausfallzeit in Minuten (0 = unterbrechungsfrei)',
    `implementation_plan` TEXT NULL COMMENT 'Detaillierte Umsetzungsschritte / Runbook',
    `rollback_plan` TEXT NOT NULL COMMENT 'Verpflichtender Rückfallplan bei Fehlschlag',
    `test_plan` TEXT NULL COMMENT 'Vorab- und Nachweis-Testplan (Pre-/Post-Checks)',
    `pir_summary` TEXT NULL COMMENT 'Post-Implementation Review / Ergebnisprotokoll nach Umsetzung',
    `publish_maintenance_window` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Bei Freigabe auf Status-Page (F-009) veröffentlichen',
    `pause_sla_during_window` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = SLAs im Wartungsfenster pausieren',
    `monitored_service_id` INT UNSIGNED NULL COMMENT 'Optionaler Status-Page-Service (FK monitored_services.id)',
    `broadcast_id` INT UNSIGNED NULL COMMENT 'Erzeugtes Wartungsfenster (FK service_incidents_broadcasts.id)',
    `related_problem_ticket_id` INT UNSIGNED NULL COMMENT 'Behobenes Problem-Ticket (FK tickets.id)',
    `related_kedb_id` INT UNSIGNED NULL COMMENT 'Behobener Known Error (FK known_errors.id)',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_crd_category` (`change_category`),
    INDEX `idx_crd_phase` (`change_phase`),
    INDEX `idx_crd_target` (`target_type`, `deployment_type_id`),
    INDEX `idx_crd_schedule` (`planned_start_at`, `planned_end_at`),
    CONSTRAINT `fk_crd_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_crd_deployment_type` FOREIGN KEY (`deployment_type_id`) REFERENCES `change_deployment_types` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_crd_monitored_service` FOREIGN KEY (`monitored_service_id`) REFERENCES `monitored_services` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_crd_broadcast` FOREIGN KEY (`broadcast_id`) REFERENCES `service_incidents_broadcasts` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_crd_problem_ticket` FOREIGN KEY (`related_problem_ticket_id`) REFERENCES `tickets` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_crd_kedb` FOREIGN KEY (`related_kedb_id`) REFERENCES `known_errors` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung von service_catalog_items für Change-Vorlagen
-- ----------------------------------------------------------------------------
ALTER TABLE `service_catalog_items`
    ADD COLUMN `default_change_category` VARCHAR(30) NULL DEFAULT NULL COMMENT 'release, update, maintenance, emergency_patch' AFTER `template_type`,
    ADD COLUMN `default_target_type` VARCHAR(30) NULL DEFAULT NULL COMMENT 'cmdb_assets, deployment_type' AFTER `default_change_category`,
    ADD COLUMN `default_deployment_type_id` INT UNSIGNED NULL DEFAULT NULL AFTER `default_target_type`,
    ADD COLUMN `default_risk_level` VARCHAR(20) NULL DEFAULT NULL COMMENT 'low, medium, high, critical' AFTER `default_Priority`,
    ADD COLUMN `default_rollback_template` TEXT NULL DEFAULT NULL COMMENT 'Vorlagen-Checkliste für den Rückfallplan' AFTER `default_description_template`,
    ADD COLUMN `default_test_plan_template` TEXT NULL DEFAULT NULL COMMENT 'Vorlagen-Checkliste für den Testplan' AFTER `default_rollback_template`;

SET FOREIGN_KEY_CHECKS = 1;
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, keine losen Arrays, reine Models ohne SQL):

### Backed Enums (`App\Enums\*`)
* **`ChangeCategory: string`**
  * `RELEASE = 'release'` (*Release* – Funktions-/Major-Release, Rollout neuer Anwendungen)
  * `UPDATE = 'update'` (*Update* – Reguläres Software-, Patch- oder Konfigurations-Update)
  * `MAINTENANCE = 'maintenance'` (*Wartung* – Planmäßige Infrastruktur-, Datenbank- oder Hardware-Wartung)
  * `EMERGENCY_PATCH = 'emergency_patch'` (*Notfallpatch* – Kritischer Security-Hotfix / Störungsbehebung)
  * Methoden: `label(): string`, `badgeClass(): string`, `icon(): string`, `allowsFastTrack(): bool` (`true` für `EMERGENCY_PATCH`).
* **`ChangeTargetType: string`**
  * `CMDB_ASSETS = 'cmdb_assets'` (*CMDB-Assets (1..n Geräte/Systeme)*)
  * `DEPLOYMENT_TYPE = 'deployment_type'` (*Ausbringungstyp*)
  * Methoden: `label(): string`.
* **`ChangeRiskLevel: string`**
  * `LOW = 'low'` (*Gering*)
  * `MEDIUM = 'medium'` (*Mittel*)
  * `HIGH = 'high'` (*Hoch*)
  * `CRITICAL = 'critical'` (*Kritisch*)
  * Methoden: `label(): string`, `badgeClass(): string`.
* **`ChangePhase: string`**
  * `SUBMITTED = 'submitted'` (*Beantragt / Entwurf*)
  * `CAB_REVIEW = 'cab_review'` (*In Genehmigung / CAB-Prüfung*)
  * `SCHEDULED = 'scheduled'` (*Freigegeben & Eingeplant*)
  * `IMPLEMENTING = 'implementing'` (*In Umsetzung*)
  * `PIR_REVIEW = 'pir_review'` (*Nachbereitung / Testprüfung (PIR)*)
  * `COMPLETED = 'completed'` (*Abgeschlossen*)
  * `REJECTED = 'rejected'` (*Abgelehnt*)
  * `CANCELLED = 'cancelled'` (*Zurückgezogen / Abgebrochen*)
  * Methoden: `label(): string`, `badgeClass(): string`, ` correspondingTicketStatus(): TicketStatus`.
* **`ChangeOutcome: string`**
  * `SUCCESSFUL = 'successful'` (*Erfolgreich umgesetzt*)
  * `SUCCESSFUL_WITH_ISSUES = 'successful_with_issues'` (*Umgesetzt mit Nacharbeiten*)
  * `FAILED_ROLLED_BACK = 'failed_rolled_back'` (*Fehlgeschlagen – Rollback durchgeführt*)
  * `CANCELLED = 'cancelled'` (*Nicht durchgeführt / Abgebrochen*)

### Models (`App\Models\*`)
* **`ChangeDeploymentType` (`final readonly class`)**:
  * Eigenschaften: `id`, `slug`, `name`, `description`, `icon`, `defaultRiskLevel` (`ChangeRiskLevel`), `requiresCabByDefault`, `isActive`, `sortOrder`, `createdAt`, `updatedAt`.
* **`ChangeRequestDetail` (`final readonly class`)**:
  * Kapselt alle Change-spezifischen Eigenschaften aus `change_request_details` inkl. aufgelöstem `deploymentTypeName`, verknüpften CMDB-Assets (`list<ConfigurationItem>`), geplantem/tatsächlichem Zeitfenster (`DateTimeImmutable`), `ChangeCategory`, `ChangeTargetType`, `ChangeRiskLevel`, `ChangePhase`, `?ChangeOutcome`, Rollback-/Test-/PIR-Dokumentation sowie Referenzen auf Status-Page-Wartungsfenster und Problem/KEDB.
* **`ServiceCatalogItem` (Erweiterung)**:
  * Neue optionale Properties: `?ChangeCategory $defaultChangeCategory`, `?ChangeTargetType $defaultTargetType`, `?int $defaultDeploymentTypeId`, `?ChangeRiskLevel $defaultRiskLevel`, `?string $defaultRollbackTemplate`, `?string $defaultTestPlanTemplate`.

### Data Transfer Objects (`App\DTOs\*`, `readonly class`)
* **`CreateChangeRequestDto`**:
  * `int $creatorId`, `?int $catalogItemId` (gewählte Change-Vorlage), `ChangeCategory $changeCategory`, `ChangeTargetType $targetType`, `list<int> $affectedCiIds`, `?int $deploymentTypeId`, `string $title`, `string $description`, `string $category`, `Impact $impact`, `Urgency $urgency`, `ChangeRiskLevel $riskLevel`, `DateTimeImmutable $plannedStartAt`, `DateTimeImmutable $plannedEndAt`, `int $expectedDowntimeMinutes`, `string $rollbackPlan`, `?string $testPlan`, `?string $implementationPlan`, `bool $isEmergencyFastTrack`, `?string $emergencyJustification`, `bool $publishMaintenanceWindow`, `bool $pauseSlaDuringWindow`, `?int $monitoredServiceId`, `?int $relatedProblemTicketId`, `?int $relatedKedbId`, `array $customFields`, `?UploadedFileDto $attachment`, `?int $serviceCenterId`, `?string $ipAddress`, `?string $userAgent`.
* **`AdvanceChangePhaseDto`**:
  * `int $ticketId`, `ChangePhase $targetPhase`, `?ChangeOutcome $outcome`, `?string $pirSummary`, `?DateTimeImmutable $actualStartAt`, `?DateTimeImmutable $actualEndAt`, `int $actorUserId`, `UserRole $actorRole`, `int $expectedVersion`, `?string $ipAddress`, `?string $userAgent`.
* **`SaveDeploymentTypeDto`**:
  * `string $name`, `string $slug`, `?string $description`, `string $icon`, `ChangeRiskLevel $defaultRiskLevel`, `bool $requiresCabByDefault`, `int $sortOrder`.
* **`SaveTicketTemplateDto` (Erweiterung)**:
  * Ergänzung um `?ChangeCategory $defaultChangeCategory`, `?ChangeTargetType $defaultTargetType`, `?int $defaultDeploymentTypeId`, `?ChangeRiskLevel $defaultRiskLevel`, `?string $defaultRollbackTemplate`, `?string $defaultTestPlanTemplate`.

### Repositories (`App\Repositories\*`)
* **`ChangeManagementRepository`**:
  * `findAllDeploymentTypes(bool $onlyActive = true): list<ChangeDeploymentType>`
  * `findDeploymentTypeById(int $id): ?ChangeDeploymentType`
  * `findDeploymentTypeBySlug(string $slug): ?ChangeDeploymentType`
  * `insertDeploymentType(ChangeDeploymentType $type): int` / `updateDeploymentType(ChangeDeploymentType $type): void` / `toggleDeploymentType(int $id, bool $isActive, DateTimeImmutable $nowUtc): void`
  * `insertChangeDetails(ChangeRequestDetail $detail): void`
  * `updateChangePhaseAndOutcome(...)`: Aktualisiert Phase, Ist-Zeiten, PIR-Ergebnis und Broadcast-Referenz.
  * `findChangeDetailByTicketId(int $ticketId): ?ChangeRequestDetail`
  * `findChangesForCalendar(DateTimeImmutable $fromUtc, DateTimeImmutable $toUtc, ?ChangeCategory $category = null, ?ChangePhase $phase = null): list<array{ticket: Ticket, detail: ChangeRequestDetail}>`
  * `findConflictingChanges(DateTimeImmutable $startUtc, DateTimeImmutable $endUtc, array $ciIds, ?int $deploymentTypeId, ?int $excludeTicketId = null): list<array{ticket: Ticket, detail: ChangeRequestDetail}>`

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

### 1. `ChangeManagementService` (`App\Services\ChangeManagementService`)
* **Validierung der Entweder-Oder-Zielzuordnung (`ChangeTargetType`):**
  * Ist `targetType === ChangeTargetType::CMDB_ASSETS`, muss mindestens ein gültiges, aktives CMDB-Asset (`affectedCiIds`) übergeben werden (`deploymentTypeId` wird auf `null` normiert). Alle gewählten CIs werden atomar über `ticket_asset_links` mit `impact_type = 'change_target'` verknüpft.
  * Ist `targetType === ChangeTargetType::DEPLOYMENT_TYPE`, muss ein aktiver Ausbringungstyp (`deploymentTypeId`) gewählt sein (`affectedCiIds` bleibt für die primäre Zielzuordnung leer, wobei über dynamische `cmdb_ci`-Zusatzfelder der Vorlage weiterhin optionale Referenz-CIs möglich sind).
* **Validierung der Change-Vorlage & Zusatzfelder:**
  * Wurde eine Change-Vorlage (`catalogItemId` mit `templateType === TicketType::CHANGE`) gewählt, validiert `ServiceCatalogValidator::validateAndNormalize()` alle dynamischen Felder (inkl. `depends_on`-Bedingungen aus F-015).
* **Zeitfenster- & Pflichtfeld-Validierung:**
  * `plannedEndAt` muss zwingend nach `plannedStartAt` liegen.
  * `rollbackPlan` ist verpflichtend (mind. 10 Zeichen).
  * Bei `ChangeCategory::EMERGENCY_PATCH` mit aktiviertem `isEmergencyFastTrack` ist `emergencyJustification` ein Pflichtfeld.
* **Kollisionserkennung (Change-Konflikt-Prüfung):**
  * Prüft, ob im selben Zeitraum (`planned_start_at` bis `planned_end_at`) bereits ein anderer eingeplanter Change auf denselben CMDB-Assets oder demselben Ausbringungstyp liegt, und liefert entsprechende Warnhinweise.
* **Integration mit `ApprovalWorkflowService`:**
  * **Individueller Vorlagen-Workflow:** Besitzt die gewählte Change-Vorlage eine `workflow_definition`, wird exakt diese mehrstufige/bedingte Genehmigungskette (z. B. `ci_owner` / Dataowner der betroffenen CMDB-Assets $\rightarrow$ `teamlead` $\rightarrow$ `approver`/CAB inkl. Auto-Approval-Prüfung) initialisiert.
  * **Standard-Change (Vorlage mit `requires_approval = false`):** Vorab genehmigte Standard-Changes (Pre-Authorized Changes, z. B. risikoarme Routine-Wartung nach Checkliste) wechseln direkt in die Phase `ChangePhase::SCHEDULED` ohne manuelle CAB-Blockade.
  * **Notfallpatch (`ChangeCategory::EMERGENCY_PATCH` & `isEmergencyFastTrack = true`):** Startet sofort in `ChangePhase::IMPLEMENTING` (`TicketStatus::IN_PROGRESS`) und erzeugt einen einstufigen Eil-/Nachtrags-Genehmigungsschritt (`roleSlug = 'teamlead'`), damit die Notfallmaßnahme nicht blockiert wird, aber revisionssicher gegengezeichnet werden muss.
  * **Fallback (Ohne spezifische Workflow-Definition bei `requires_approval = true`):** Bewährte 2-stufige Freigabe (Stufe 1: `teamlead`, Stufe 2: `approver`/CAB).
* **Automatische Kopplung an Status-Page & Wartungsfenster (`F-009`):**
  * Sobald ein Change vollständig genehmigt wird (`TicketFullyApprovedEvent` $\rightarrow$ Übergang in `ChangePhase::SCHEDULED`) und `publishMaintenanceWindow = true` gesetzt ist, legt der Service über den `StatusPageService` automatisch einen geplanten Wartungseintrag (`service_incidents_broadcasts` mit `status = 'scheduled'`, `start_time = planned_start_at`, `end_time = planned_end_at`, `pause_sla = pause_sla_during_window`) an.
  * Beim Wechsel in `ChangePhase::IMPLEMENTING` können verknüpfte CMDB-Assets optional auf `CiStatus::MAINTENANCE` und beim Abschluss (`ChangePhase::COMPLETED`) zurück auf `CiStatus::OPERATIONAL` gesetzt werden.

### 2. Atomare Transaktionen & Audit-Log (`AuditLogRepository`)
Alle schreibenden Operationen erfolgen in einer einzigen PDO-Transaktion inkl. `audit_logs`-Eintrag:
* `entity_type = 'ticket'`, `action = 'change_created'` (enthält `change_category`, `target_type`, `deployment_type_id`, `affected_ci_ids`, `risk_level`, `planned_start_at`, `planned_end_at`, `is_emergency_fast_track`).
* `entity_type = 'ticket'`, `action = 'change_phase_changed'` (protokolliert Phasenwechsel, `actual_start_at`, `actual_end_at`, `outcome`, `pir_summary`).
* `entity_type = 'change_deployment_type'`, `action = 'created' | 'updated' | 'status_changed'`.

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4, 8 & 10** (Trennung Web vs. API, einheitliches JSON-Envelope, konsequentes Escaping via `e()`, progressive Offenlegung in der GUI):

### 1. Admin-Verwaltung: Change-Vorlagen & Ausbringungstypen
* **Erweiterung `App\Controllers\Admin\TemplateController` & `views/admin/templates/form.php`:**
  * Im Vorlagen-Editor wird neben *„Anfrage“* (`service_request`) und *„Störung“* (`incident`) die dritte Option **„Änderung (Change)“** (`change`) freigeschaltet.
  * Bei Auswahl von *„Änderung (Change)“* erscheinen spezifische Vorlagen-Vorgaben:
    * Standard-Change-Art (*Release*, *Update*, *Wartung*, *Notfallpatch*)
    * Standard-Ziel-Zuordnung (*CMDB-Assets* vs. *Ausbringungstyp* inkl. Vorbelegung des Ausbringungstyps)
    * Standard-Risikostufe (*Gering*, *Mittel*, *Hoch*, *Kritisch*)
    * Vorlagen-Textbausteine für **Implementierungsplan**, **Rückfallplan (Rollback)** und **Testplan**
    * Voller Zugriff auf den **dynamischen Formular-Builder** (`form_schema` inkl. Feldabhängigkeiten) und den **Genehmigungsworkflow-Editor** (`workflow_definition`).
* **Verwaltung der Ausbringungstypen (`App\Controllers\Admin\DeploymentTypeController`):**
  * `GET /admin/change-deployment-types` – Übersicht und Verwaltung aller Ausbringungstypen (Name, Slug, Standard-Risiko, CAB-Pflicht, Aktiv-Status).
  * `POST /admin/change-deployment-types` – Neuen Ausbringungstyp anlegen.
  * `POST /admin/change-deployment-types/{id}` – Ausbringungstyp bearbeiten.
  * `POST /admin/change-deployment-types/{id}/toggle` – Aktivieren / Deaktivieren.

### 2. Operatives Change Management & Change-Kalender
* **Change-Übersicht & Kalender (`App\Controllers\ChangeController` / `TicketController`):**
  * `GET /changes` – Dedizierte Change-Management-Übersicht mit Filtern nach Change-Art (*Release*, *Update*, *Wartung*, *Notfallpatch*), Phase, Risiko, Zieltyp (CMDB vs. Ausbringungstyp) sowie Schnell-KPIs (*Anstehende Changes diese Woche*, *Offene CAB-Freigaben*, *Aktive Wartungsfenster*, *Notfallpatches*).
  * `GET /changes/calendar` – Visueller **Change-Kalender & Zeitstrahl** (Wochen-/Monatsansicht & Timeline) aller geplanten und laufenden Changes, farblich codiert nach Change-Art (`Release`, `Update`, `Wartung`, `Notfallpatch`) inkl. Hervorhebung von Termin-Kollisionen.
  * `GET /tickets/create-change` (bzw. `/changes/create`) – Neues, zweistufiges bzw. vorlagengetriebenes Erfassungsformular:
    1. **Katalog-/Vorlagen-Auswahl:** Auswahl einer konfigurierten Change-Vorlage (gruppiert nach *Release*, *Update*, *Wartung*, *Notfallpatch*) oder freier Change-Antrag.
    2. **Change-Art & Ziel-Umschalter:** Segmented Control / Radio-Umschalter zwischen **„Betroffene CMDB-Assets (1..n)“** (Mehrfachauswahl mit Suchfunktion) und **„Ausbringungstyp“** (Dropdown der aktiven Ausbringungstypen).
    3. **Zeitplanung & Risiko:** Geplanter Start/Ende, erwartete Downtime, Risiko-Einstufung, optionaler Schalter für Status-Page-Wartungsfenster (`F-009`) und Verknüpfung zu Problem-Tickets / Known Errors.
    4. **Dynamische Vorlagenfelder & Pläne:** Automatisch gerenderte Zusatzfelder der Change-Vorlage sowie strukturierte Eingabebereiche für Implementierungs-, Rollback- und Testplan (vorbefüllt aus der Vorlage).
  * `POST /tickets/change` – Speichern & Workflow-Start.
  * `POST /tickets/{id}/change-phase` – Phasenübergang steuern (z. B. *Umsetzung starten*, *PIR & Ergebnis dokumentieren*, *Rollback protokollieren*).
* **Detailansicht (`views/tickets/show.php`):**
  * Für Tickets vom Typ `TicketType::CHANGE` wird ein spezielles **Change-Management-Panel** angezeigt:
    * Visuelle Phasen-Leiste (`Beantragt` $\rightarrow$ `CAB-Prüfung` $\rightarrow$ `Eingeplant` $\rightarrow$ `In Umsetzung` $\rightarrow$ `PIR / Abgeschlossen`).
    * Badges für Change-Art (*Release*, *Update*, *Wartung*, *Notfallpatch*), Risiko-Level und Ziel-Zuordnung (verknüpfte CMDB-Assets **oder** gewählter Ausbringungstyp).
    * Übersichtliche Tabs/Boxen für *Zeitplan & Downtime*, *Implementierungsplan*, *Rückfallplan (Rollback)*, *Testplan* und *Post-Implementation Review (PIR)*.

### 3. API-Endpunkte (`App\Controllers\Api\*`)
* `GET /api/changes/conflicts?start={iso}&end={iso}&ci_ids={csv}&deployment_type_id={id}`
  * Prüft live beim Ausfüllen des Change-Formulars, ob im gewählten Zeitfenster bereits ein anderer Change für dieselben CMDB-Assets oder denselben Ausbringungstyp geplant ist, und gibt ein JSON-Envelope (`{success, data: {conflicts: [...]}, error}`) zurück.
* `GET /api/templates/{id}` (Erweiterung)
  * Liefert für Change-Vorlagen zusätzlich `default_change_category`, `default_target_type`, `default_deployment_type_id`, `default_risk_level`, `default_rollback_template` und `default_test_plan_template`.

---

## 7. Abnahmekriterien & Testfälle

- [ ] **Change-Unterteilung:** Jeder Change wird eindeutig als `Release`, `Update`, `Wartung` oder `Notfallpatch` (`ChangeCategory`) klassifiziert und mit passendem Badge/Icon dargestellt.
- [ ] **Entweder-Oder-Zielzuordnung:** Ein Change kann wahlweise zu **1..n CMDB-Assets** (`ticket_asset_links`) **oder** zu einem **Ausbringungstyp** (`change_deployment_types`) erfasst werden; die Validierung stellt sicher, dass genau einer der beiden Wege befüllt ist.
- [ ] **Verwaltbare Ausbringungstypen:** Administratoren und Teamleads können Ausbringungstypen in der WebGUI anlegen, bearbeiten, sortieren und deaktivieren; Standard-Ausbringungstypen werden per Migration/Seed bereitgestellt.
- [ ] **Individuelle Change-Vorlagen:** Im Vorlagen-Editor (`/admin/templates`) können Change-Vorlagen inkl. dynamischer Zusatzfelder (`form_schema`), Feldabhängigkeiten (`depends_on`), Standard-Rollback-/Testplänen und mehrstufigen Genehmigungsworkflows (`workflow_definition`) erstellt werden.
- [ ] **Notfallpatch-Fast-Track:** Für `Notfallpatch` (`emergency_patch`) kann eine Sofort-Umsetzung / Eil-Freigabe mit Pflichtbegründung genutzt werden, die im Audit-Trail gesondert gekennzeichnet wird.
- [ ] **Change-Kalender & Status-Page-Integration:** Eingeplante Changes erscheinen im Change-Kalender (`/changes/calendar`), warnen bei Zeitfenster-Kollisionen und können automatisch ein Wartungsfenster auf der Status-Page (`F-009`) erzeugen.
- [ ] **Multi-DB & Architektur-Konformität:** DDL-Migrationen liegen für MySQL, PostgreSQL und MS SQL Server (`F-016`) vor; alle neuen Klassen nutzen `declare(strict_types=1);`, typisierte DTOs/Enums und schreiben atomare `audit_logs`-Einträge.
