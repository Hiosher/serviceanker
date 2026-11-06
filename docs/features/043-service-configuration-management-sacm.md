# [F-043] Service Configuration Management (SACM) – Baselines, Drift-Erkennung, Interaktive Topologie & Change-Kopplung

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Configuration Management (SACM / CMDB), Change Enablement, Incident Management, Problem Management, Continual Improvement
* **Verwandte Features:** [`F-010 (Asset-Tracking & Discovery-API)`](010-asset-tracking-and-cmdb-discovery.md), [`F-015 (Dynamische Vorlagen & CMDB-Workflows)`](015-dynamic-templates-cmdb-workflows.md), [`F-018 (Change Management)`](018-enterprise-change-management.md), [`F-031 (Problem Management & RCA)`](031-problem-management-and-rca.md), [`F-035 (Verträge & Lizenzen SAM)`](035-contract-and-license-management-sam.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Die bisherige CMDB in ServiceAnker erfüllt als strukturierte Inventar- und Beziehungstabelle (`configuration_items`, `ci_relationships`) bereits wesentliche Asset-Management-Aufgaben. Nach ITIL v4 erfordert ein echtes **Service Configuration Management (SACM)** jedoch die Beherrschung des gesamten Lebenszyklus und der logischen Integrität von IT-Services:

1. **Kein definierter Soll-Zustand (Baselines):**
   Bislang speichert das System ausschließlich den aktuellen Ist-Zustand (Current State). Es fehlt die Möglichkeit, freigegebene Referenzkonfigurationen (*Configuration Baselines*) einzufrieren – etwa den genehmigten Architekturstand eines ERP-Clusters oder den Stand vor einem Major Release.
2. **Fehlende Drift-Erkennung (Unauthorized Changes):**
   Wenn externe Scanner über die Discovery-API (`/api/v1/cmdb/ingest`) oder manuelle Eingriffe Attribute (RAM, OS-Version, offene Schnittstellen) verändern, wird dies zwar im Audit-Log vermerkt, es erfolgt jedoch kein automatisierter Abgleich gegen genehmigte Changes (RFCs) oder Baselines. Unautorisierte Änderungen und schleichende Fehlkonfigurationen (*Configuration Drift*) bleiben unbemerkt.
3. **Flache Darstellung statt visueller Service-Topologie:**
   Beziehungen zwischen CIs werden tabellarisch aufgelistet. Bei Störungen (Major Incidents) oder geplanten Changes fehlt ein interaktiver Abhängigkeitsgraph (Service Map / Topology Graph), der auf einen Blick den *Blast Radius* (Upstream-/Downstream-Auswirkungen) visualisiert.
4. **Keine automatisierte Change-zu-Attribut-Kopplung:**
   Im Change Management (`F-018`) können CIs zwar verknüpft werden, geplante Attribut-Zielwerte (z. B. Hochstufung von v2.1 auf v2.2) müssen nach dem Rollout jedoch manuell in die CMDB übertragen werden.
5. **Fehlende Configuration Governance (Health & Policies):**
   Es gibt keine automatisierten Prüfregeln auf Vollständigkeit und Datenqualität der CMDB (z. B. CIs im Status *In Betrieb* ohne zugeordneten Business Owner, fehlende Notfall-Wartungsverträge oder verwaiste Beziehungen).

Mit Feature **F-043** wird die CMDB zu einem vollwertigen, auditierbaren **Service Configuration Management System (CMS)** ausgebaut.

```mermaid
flowchart TD
    subgraph SACM["Service Configuration Management (SACM)"]
        Baseline["Configuration Baseline<br/>(Genehmigter Soll-Stand)"]
        Discovery["Discovery Ingest & Scanner<br/>(Ist-Stand)"]
        DriftEngine["Drift Detection Engine"]
        Topology["Interaktiver Topologie-Graph<br/>(Blast Radius & Impact)"]
        HealthPolicies["Configuration Health & Policies"]
    end
    
    Change["Change Management (RFC)<br/>Geplante Attribute"] -->|"Freigabe & Rollout"| Baseline
    Change -->|"Autorisiert Änderungen"| DriftEngine
    Discovery --> DriftEngine
    Baseline --> DriftEngine
    DriftEngine -->|"Drift erkannt"| Incident["Incident / Review Ticket"]
    DriftEngine -->|"Status"| Topology
    HealthPolicies -->|"Prüfung"| CmData[(CMDB Items & Relations)]
    Topology --> CmData
```

---

### User Stories

* **Als Configuration Manager** möchte ich für einen Business Service oder Systemverbund eine freigegebene Configuration Baseline anlegen und einfrieren, um den Soll-Zustand revisionssicher zu dokumentieren und als Referenzpunkt für Audits zu nutzen.
* **Als Revisor / Sicherheitsbeauftragter** möchte ich sofort alarmiert werden, wenn Attribute eines CIs vom freigegebenen Stand abweichen, ohne dass ein autorisierter Change hinterlegt ist (Drift-Erkennung).
* **Als Change Manager** möchte ich bei der Risikobewertung eines RFCs eine grafische Topologie-Karte öffnen, um auf Knopfdruck zu sehen, welche übergeordneten Services (Upstream) und abhängigen Infrastrukturen (Downstream) von einer Wartung betroffen sind.
* **Als Incident Commander (MIM)** möchte ich im Störungsfall den Topologie-Pfad eines ausgefallenen CIs einsehen, um die Ursache (Root Cause) und alle kaskadierend gestörten Business-Dienste sofort zu identifizieren.
* **Als Systemadministrator** möchte ich geplante Attribut-Änderungen direkt im Change erfassen, damit diese nach erfolgreicher Durchführung automatisch in die CMDB übernommen werden.
* **Als IT-Service-Leiter** möchte ich über ein Configuration-Health-Dashboard fehlerhafte oder unvollständige Datensätze (fehlende Owner, verwaiste CIs, ungesicherte Datenbanken) über konfigurierbare Policy-Regeln überwachen.

---

## 2. Rollen & Berechtigungen (RBAC)

Folgende feingranulare Berechtigungen werden für das SACM-Modul eingeführt:

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Baseline-Erstellung, Drift-Anerkennung/Rückabwicklung, Policy-Regeln konfigurieren, Topologie bearbeiten. | `cmdb.manage`, `cmdb.baseline_manage`, `cmdb.drift_manage`, `cmdb.policy_manage`, `cmdb.topology_view` |
| **Teamlead** | Erstellen von Baselines, Einsehen von Drifts, Topologie-Visualisierung, Health-Prüfung. | `cmdb.baseline_manage`, `cmdb.drift_view`, `cmdb.topology_view` |
| **Agent / Change Manager** | Einsehen von Topologie & Baselines, Zuordnen geplanter Attribute im Change, Drift-Meldungen einsehen. | `cmdb.view`, `cmdb.drift_view`, `cmdb.topology_view` |
| **Approver** | Freigabe von Baselines im Rahmen von Release-Gates. | `cmdb.baseline_manage` |
| **Requester** | Eingeschränkte Sicht auf persönliche Assets (keine internen Topologien oder Baselines). | – |
| **Revisor** | Vollständiger Lesezugriff auf Baselines, Drift-Historie, Topologie-Stände und Policy-Berichte inkl. Audit-Trail. | `cmdb.view`, `cmdb.drift_view`, `cmdb.topology_view` |

---

## 3. Datenbank-Design & Migrationen

Geplante SQL-Migration `database/migrations/050_create_service_configuration_management_sacm.sql`:

```sql
-- 1. Configuration Baselines (Soll-Stände)
CREATE TABLE IF NOT EXISTS `ci_baselines` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `baseline_number` VARCHAR(32) NOT NULL UNIQUE,
    `name` VARCHAR(150) NOT NULL,
    `description` TEXT NULL,
    `service_ci_id` INT UNSIGNED NULL COMMENT 'Optionaler Bezugs-Service',
    `status` VARCHAR(30) NOT NULL DEFAULT 'draft' COMMENT 'draft, approved, active, superseded',
    `approved_by` INT UNSIGNED NULL,
    `approved_at` TIMESTAMP NULL DEFAULT NULL,
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_base_service_ci` FOREIGN KEY (`service_ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_base_approver` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_base_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    INDEX `idx_base_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Baseline Items (Eingefrorener CI-Schnappschuss)
CREATE TABLE IF NOT EXISTS `ci_baseline_items` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `baseline_id` INT UNSIGNED NOT NULL,
    `ci_id` INT UNSIGNED NOT NULL,
    `snapshot_data` LONGTEXT NOT NULL COMMENT 'JSON: Alle CI-Felder, Attribute und Relationen zum Einfrierzeitpunkt',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_baseitem_baseline` FOREIGN KEY (`baseline_id`) REFERENCES `ci_baselines` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_baseitem_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE,
    UNIQUE KEY `uk_base_ci` (`baseline_id`, `ci_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Configuration Drift Tracking (Erkannte Abweichungen)
CREATE TABLE IF NOT EXISTS `ci_drifts` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ci_id` INT UNSIGNED NOT NULL,
    `baseline_id` INT UNSIGNED NULL,
    `change_id` INT UNSIGNED NULL COMMENT 'Zugeordneter RFC, falls autorisiert',
    `drift_type` VARCHAR(40) NOT NULL COMMENT 'unauthorized_change, baseline_divergence, missing_ci',
    `field_name` VARCHAR(100) NOT NULL COMMENT 'Betroffenes Feld bzw. Attribut',
    `expected_value` TEXT NULL COMMENT 'Wert gemäß Baseline oder Soll',
    `actual_value` TEXT NULL COMMENT 'Vom Scanner / Anwender gemeldeter Ist-Wert',
    `status` VARCHAR(30) NOT NULL DEFAULT 'detected' COMMENT 'detected, acknowledged, accepted_as_baseline, reverted',
    `detected_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `resolved_by` INT UNSIGNED NULL,
    `resolved_at` TIMESTAMP NULL DEFAULT NULL,
    `resolution_notes` TEXT NULL,
    CONSTRAINT `fk_drift_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_drift_baseline` FOREIGN KEY (`baseline_id`) REFERENCES `ci_baselines` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_drift_change` FOREIGN KEY (`change_id`) REFERENCES `tickets` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_drift_resolver` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    INDEX `idx_drift_status` (`status`),
    INDEX `idx_drift_ci_field` (`ci_id`, `field_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Geplante CI-Attributänderungen im Change Management
CREATE TABLE IF NOT EXISTS `ci_change_attributes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `change_id` INT UNSIGNED NOT NULL,
    `ci_id` INT UNSIGNED NOT NULL,
    `attribute_key` VARCHAR(100) NOT NULL,
    `planned_value` TEXT NOT NULL,
    `previous_value` TEXT NULL,
    `applied_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_cca_change` FOREIGN KEY (`change_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cca_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE,
    INDEX `idx_cca_change_ci` (`change_id`, `ci_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Configuration Health & Policy Rules
CREATE TABLE IF NOT EXISTS `ci_policy_rules` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(50) NOT NULL UNIQUE,
    `name` VARCHAR(150) NOT NULL,
    `description` TEXT NOT NULL,
    `severity` VARCHAR(20) NOT NULL DEFAULT 'warning' COMMENT 'info, warning, critical',
    `filter_ci_type` VARCHAR(50) NULL,
    `rule_type` VARCHAR(50) NOT NULL COMMENT 'missing_owner, missing_relationship, unlinked_contract, lifecycle_stale',
    `parameters` JSON NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_policy_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ci_policy_violations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `rule_id` INT UNSIGNED NOT NULL,
    `ci_id` INT UNSIGNED NOT NULL,
    `violation_message` VARCHAR(255) NOT NULL,
    `detected_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `resolved_at` TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT `fk_cpv_rule` FOREIGN KEY (`rule_id`) REFERENCES `ci_policy_rules` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cpv_ci` FOREIGN KEY (`ci_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE,
    UNIQUE KEY `uk_rule_ci` (`rule_id`, `ci_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß den Architekturregeln (PHP 8.2 `declare(strict_types=1);`, DTOs `readonly class`, Models frei von SQL):

* **Backed Enums (`App\Enums\*`):**
  * `CiBaselineStatus`: `DRAFT = 'draft'`, `APPROVED = 'approved'`, `ACTIVE = 'active'`, `SUPERSEDED = 'superseded'`.
  * `CiDriftStatus`: `DETECTED = 'detected'`, `ACKNOWLEDGED = 'acknowledged'`, `ACCEPTED_AS_BASELINE = 'accepted_as_baseline'`, `REVERTED = 'reverted'`.
  * `CiDriftType`: `UNAUTHORIZED_CHANGE = 'unauthorized_change'`, `BASELINE_DIVERGENCE = 'baseline_divergence'`, `MISSING_CI = 'missing_ci'`.
  * `CiPolicySeverity`: `INFO = 'info'`, `WARNING = 'warning'`, `CRITICAL = 'critical'`.
  * `CiPolicyRuleType`: `MISSING_OWNER = 'missing_owner'`, `MISSING_RELATIONSHIP = 'missing_relationship'`, `UNLINKED_CONTRACT = 'unlinked_contract'`, `LIFECYCLE_STALE = 'lifecycle_stale'`.

* **Models (`App\Models\*`):**
  * `CiBaseline`: Repräsentiert die Baseline mit Status, Genehmiger und Snapshot-Statistiken.
  * `CiBaselineItem`: Repräsentiert den eingefrorenen Zustand eines CI mit typisierten Attributen.
  * `CiDrift`: Repräsentiert eine festgestellte Abweichung mit Soll-/Ist-Werten.
  * `CiChangeAttribute`: Geplante Attributänderung eines CIs in einem Change-Vorgang.
  * `CiPolicyRule`: Validierungsregel für CMDB-Datenqualität.
  * `CiPolicyViolation`: Aktiver Verstoß eines CIs gegen eine Policy.
  * `CiTopologyNode` & `CiTopologyEdge`: Datenstrukturen für den interaktiven Topologie-Graph.

* **DTOs (`App\DTOs\*`, `readonly class`):**
  * `CreateCiBaselineDto`: Name, Beschreibung, Service-CI-ID, Array von CI-IDs.
  * `CompareCiBaselineDto`: Vergleichs-Parameter zwischen zwei Baselines oder Baseline vs. Live-State.
  * `ResolveCiDriftDto`: Drift-ID, Resolution-Status (`acknowledged`, `accepted`, `reverted`), Begründung.
  * `CreateCiChangeAttributeDto`: Change-ID, CI-ID, Attribut-Schlüssel, geplanter Zielwert.
  * `EvaluateCiPolicyResultDto`: Zähler für geprüfte CIs, gefundene Verstöße nach Schweregrad.

* **Repositories (`App\Repositories\*`):**
  * `CiBaselineRepository`: Speicherung, Versionierung und Snapshot-Abfragen von Baselines.
  * `CiDriftRepository`: Verwaltung und Filterung von Abweichungen.
  * `CiChangeAttributeRepository`: Verwaltung geplanter Modifikationen an Changes.
  * `CiPolicyRepository`: CRUD für Regeln und Erfassung/Bereinigung von Verstößen.
  * `CiTopologyRepository`: Rekursive Graph-Queries für Upstream- und Downstream-Traversierung (Blast Radius).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit

* **Services (`App\Services\*`):**
  * `CiBaselineService`: 
    * Erstellt Baselines und serialisiert atomar alle CI-Stände (`ci_baseline_items`).
    * Führt Side-by-Side Snapshot-Diffs durch.
    * Verwaltet Freigaben (Approval durch CAB/Lead).
  * `CiDriftDetectionService`:
    * Hook in `CmdbDiscoveryService` und manuelle CMDB-Updates: Vergleicht eingehende Werte mit aktiven Baselines und offenen Changes.
    * Erzeugt atomar `CiDrift`-Einträge bei nicht autorisierten Änderungen.
    * Löst optional automatische Review-Incidents bei kritischen Abweichungen aus.
  * `CiTopologyService`:
    * Berechnet Upstream- und Downstream-Beziehungen ausgehend von einem Knoten.
    * Berechnet den *Blast Radius* (betroffene übergeordnete Business Services & SLAs bei Ausfall einer Komponente).
    * Liefert formatierte Graph-Payloads (Nodes & Edges) für die native SVG-Ansicht.
  * `CiPolicyEvaluationService`:
    * CLI- und WebGUI-basierter Audit-Runner zur Prüfung von Datenqualitätsregeln.
  * `CiChangeExecutionService`:
    * Lauscht auf Statusübergänge im Change Management (Statuswechsel auf `Implemented` / `Closed`).
    * Schreibt geplante Attribute atomar in die CMDB und aktualisiert die Baseline.

* **Atomare Transaktionen & Revisionssicherheit (`AuditLogRepository`):**
  * Jede Baseline-Erstellung, Freigabe, Drift-Anerkennung und automatisierte Attribut-Änderung wird lückenlos in `audit_logs` historisiert.

---

## 6. Controller, Views & GUI

Gemäß den ServiceAnker-GUI-Richtlinien (Zero-Dependency, semantisches HTML, native SVG-Visualisierung):

* **Web-Controller (`App\Controllers\Admin\SacmController` & `App\Controllers\CmdbController`):**
  * `GET /cmdb/baselines` – Liste aller Baselines und Status.
  * `GET /cmdb/baselines/{id}` – Detailansicht einer Baseline mit CIs.
  * `GET /cmdb/baselines/{id}/diff` – Visueller Diff-Vergleich (Baseline vs. Aktueller Stand / Baseline vs. Baseline).
  * `POST /cmdb/baselines` – Baseline anlegen & Schnappschuss erstellen.
  * `POST /cmdb/baselines/{id}/approve` – Baseline freigeben.
  * `GET /cmdb/drifts` – Drift-Cockpit: Liste aller unautorisierten Änderungen mit Schnellfilter.
  * `POST /cmdb/drifts/{id}/resolve` – Drift anerkennen, als neue Baseline übernehmen oder korrigieren.
  * `GET /cmdb/{id}/topology` – Interaktive Service-Topologie & Blast-Radius-Visualisierung.
  * `GET /cmdb/health` – Configuration Health & Policy-Dashboard.
  * `POST /cmdb/health/run` – Manueller Start der Policy-Prüfung.

* **API-Endpunkte (`App\Controllers\Api\CiTopologyApiController`):**
  * `GET /api/v1/cmdb/{id}/topology` – Liefert JSON-Graph (Nodes, Edges, Health-Status, Blast-Radius) für interaktive Navigation.
  * `POST /api/v1/cmdb/drifts/scan` – Löst eine Drift-Prüfung für ausgewählte CIs aus.

* **GUI-Komponenten:**
  * **Interaktive SVG-Topologie-Karte:** Native SVG-Visualisierung mit Drag/Pan/Zoom, Farbcodierung nach CI-Status (Grün = Gesund, Gelb = Warnung/Drift, Rot = Incident/Ausfall) und Pfad-Hervorhebung für Upstream-Services.
  * **Side-by-Side Diff-Ansicht:** Visueller Abgleich von Attributen (Grün = Hinzugefügt, Gelb = Geändert, Rot = Entfernt).
  * **Drift-Indikatoren in CI-Profilen:** Warn-Badge direkt in der CI-Detailansicht, wenn offene Drifts vorliegen.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen.
- [x] DTOs sind ausnahmslos als `readonly class` implementiert.
- [x] Vollständige Audit-Trail-Protokollierung aller SACM-Aktionen.
- [x] Drift Detection greift bei Ingest über die Discovery-API sowie bei manuellen Änderungen.
- [x] Topologie-Engine berechnet Upstream-/Downstream-Pfade deterministisch ohne Endlosschleifen bei zyklischen Relationen.
- [x] Keine externen JavaScript-Frameworks im Frontend; native SVG/Canvas-Lösung.
- [x] Dokumentation in `docs/TECHNICAL_DOCUMENTATION.md`, Handbüchern und `docs/PERMISSIONS.md` synchronisiert.
- [x] `php bin/verify_docs.php` schließt fehlerfrei mit Exit-Code 0 ab.

