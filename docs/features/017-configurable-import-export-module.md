# [F-017] Konfigurierbares Import- & Export-Modul (Mapping-Vorlagen, Validierungs-Dry-Run & Integritätsschutz)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Configuration Management (CMDB), Information Security Management (IRM), Continual Improvement, Service Desk
* **Verwandte Features:** F-004 (Rollen & Rechte), F-010 (Asset Tracking & CMDB), F-014 (IRM / IGA)

---
 
## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Aktuell verfügt ServiceAnker über feste Export-Funktionen für Berichte und Audit-Logs, jedoch über keine generische, vorlagenbasierte Schnittstelle für den flexiblen Daten-Im- und -Export über die WebGUI. 
Für den praktischen ITIL- und ESM-Betrieb (insbesondere Migrationen, Massenaktualisierungen in der **CMDB** oder Abgleich von Planstellen und Berechtigungen im **IRM**) ist ein konfigurierbares Modul erforderlich, das folgende Kernanforderungen erfüllt:

1. **Vorlagenbasierte Zuordnung (Mapping):** Administratoren können eigene Im- und Export-Vorlagen je Fachbereich (CMDB, IRM, zukünftig Wissen, Benutzer etc.) anlegen, Dateispalten mit Systemattributen verknüpfen, Identifikatoren (Matching-Keys) bestimmen und Standardwerte definieren.
2. **Integritätsschutz & Best Practices gegen Datenverlust:** 
   * **Geführter 3-Stufen-Assistent:** Upload & Vorlagenauswahl $\rightarrow$ In-Memory Validierungs-Vorschau (Dry-Run mit Fehleranalyse) $\rightarrow$ Bestätigung & Ausführung.
   * **Import-Strategien:** Wahl zwischen *Upsert* (Neu anlegen & Bestehende aktualisieren), *Insert Only* (Nur Neu) und *Update Only* (Nur Bestehende).
   * **Transaktions- & Fehlerstrategie:** Konfigurierbar zwischen **Option A (Strikter Rollback / All-or-Nothing als Standard)** zur Verhinderung von Teilzuständen und **Option B (Best-Effort)** mit bereinigtem Fehler-Download (Error-CSV).
3. **Revisionssicherheit & Archivierung:** Jede Importdatei wird unveränderlich außerhalb des Webroots (`storage/imports/`) archiviert. Jeder Import erzeugt einen übergeordneten Audit-Log-Eintrag (inkl. SHA-256-Prüfsumme, Vorlage, Metadaten) sowie atomare Einzeländerungsprotokolle für alle betroffenen Datensätze.
4. **Erweiterbare Architektur:** Klare Trennung durch fachspezifische Handler (`DomainImportExportHandlerInterface`), sodass nach CMDB und IRM jederzeit weitere Entitäten (Knowledge Base, Benutzer, Katalog etc.) ohne Code-Duplizierung angebunden werden können.

### User Stories
* **Als Administrator / IT-Asset-Manager** möchte ich eine CSV-/JSON-Datei mit Hardware-Assets über eine Vorlage importieren, wobei mir vor dem Speichern in einer Vorschau angezeigt wird, welche CIs neu angelegt oder aktualisiert werden und welche Zeilen Fehler enthalten.
* **Als Berechtigungsmanager / HR-Verantwortlicher** möchte ich Stellenbeschreibungen und Berechtigungen (IRM) als Vorlage exportieren und nach Anpassung per Upsert wieder einspielen.
* **Als Administrator** möchte ich im Fehlerfall die Wahl haben, ob bei einem Validierungsfehler die gesamte Transaktion zurückgerollt wird (Standard) oder fehlerhafte Zeilen als korrigierbare CSV-Datei heruntergeladen werden können.
* **Als Revisor / Auditor** möchte ich im Import-Verlauf exakt einsehen können, wer wann welche Datei importiert hat, die Originaldatei herunterladen und alle Änderungen im Audit-Trail nachvollziehen.

---

## 2. Rollen & Berechtigungen (RBAC)

Der Zugriff auf die Datenverwaltung wird feingranular nach Fachbereichen und Aktionen getrennt:

| Rolle | Berechtigung / Sichtbarkeit | Zugeordnete Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf Vorlagen, alle Fachbereiche (CMDB, IRM), Im-/Export & Verlauf | `data.templates.manage`, `data.history.view`, `data.cmdb.import`, `data.cmdb.export`, `data.irm.import`, `data.irm.export` |
| **Teamlead** | Export von CMDB und IRM; Import nur nach expliziter Rechtevergabe | `data.history.view`, `data.cmdb.export`, `data.irm.export` |
| **Agent** | Berechtigungsabhängig: z. B. CMDB-Export für Inventarlisten | `data.cmdb.export` |
| **Revisor** | Vollständige Einsicht in Import-Historie, Fehlerprotokolle und Prüfdateien (Nur-Lese-Recht) | `data.history.view`, `audit.view` |
| **Requester / Approver** | Kein Zugriff auf die Datenverwaltung | – |

### Neue Permission-Slugs
* `data.templates.manage`: Import- und Export-Vorlagen für alle Bereiche erstellen, bearbeiten und löschen.
* `data.history.view`: Verlauf bisheriger Import-Jobs und Fehlerprotokolle einsehen.
* `data.cmdb.import`: Daten in die CMDB importieren (Assistent nutzen).
* `data.cmdb.export`: CMDB-Daten exportieren.
* `data.irm.import`: IRM-Daten (Stellen, Berechtigungen) importieren.
* `data.irm.export`: IRM-Daten exportieren.

---

## 3. Datenbank-Design & Migrationen

Geplante Migration: `database/migrations/027_create_import_export_module.sql` (sowie die Äquivalente unter `mysql/`, `pgsql/`, `sqlsrv/`).

```sql
-- ----------------------------------------------------------------------------
-- Migration 027: Import- & Export-Modul (Vorlagen, Jobs, Verlauf & Berechtigungen)
-- ----------------------------------------------------------------------------

-- 1. Tabelle für konfigurierbare Im- und Export-Vorlagen
CREATE TABLE IF NOT EXISTS `import_export_templates` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `type` ENUM('import', 'export') NOT NULL,
    `domain` VARCHAR(64) NOT NULL COMMENT 'z. B. cmdb, irm, kb, users',
    `entity_type` VARCHAR(64) NOT NULL COMMENT 'z. B. configuration_item, irm_entitlement, org_position',
    `format` ENUM('csv', 'json') NOT NULL DEFAULT 'csv',
    `matching_key` VARCHAR(64) NULL COMMENT 'Eindeutiger Identifikator fuer Updates, z. B. asset_tag, code, name',
    `field_mappings` JSON NOT NULL COMMENT 'Array: [{source_column, target_field, default_value, is_required, is_identifier}]',
    `filter_criteria` JSON NULL COMMENT 'Optionale Filterkriterien fuer Exporte (z. B. status, ci_type)',
    `description` VARCHAR(255) NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_iet_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    INDEX `idx_iet_domain_type` (`domain`, `type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabelle für Import-Jobs (Historie & Protokollierung)
CREATE TABLE IF NOT EXISTS `import_jobs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `template_id` INT UNSIGNED NULL,
    `domain` VARCHAR(64) NOT NULL,
    `entity_type` VARCHAR(64) NOT NULL,
    `mode` ENUM('upsert', 'insert_only', 'update_only') NOT NULL DEFAULT 'upsert',
    `transaction_mode` ENUM('rollback_on_error', 'skip_errors') NOT NULL DEFAULT 'rollback_on_error',
    `status` ENUM('previewed', 'running', 'completed', 'failed', 'rolled_back') NOT NULL DEFAULT 'previewed',
    `source_filename` VARCHAR(255) NOT NULL,
    `stored_filepath` VARCHAR(255) NOT NULL COMMENT 'Relativer Pfad in storage/imports/',
    `file_hash_sha256` CHAR(64) NOT NULL,
    `total_rows` INT UNSIGNED NOT NULL DEFAULT 0,
    `inserted_rows` INT UNSIGNED NOT NULL DEFAULT 0,
    `updated_rows` INT UNSIGNED NOT NULL DEFAULT 0,
    `skipped_rows` INT UNSIGNED NOT NULL DEFAULT 0,
    `failed_rows` INT UNSIGNED NOT NULL DEFAULT 0,
    `error_summary` JSON NULL COMMENT 'Uebersicht/Details fehlerhafter Zeilen',
    `error_filepath` VARCHAR(255) NULL COMMENT 'Pfad zur generierten Fehler-CSV fuer Download',
    `user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `completed_at` TIMESTAMP NULL,
    CONSTRAINT `fk_ij_template` FOREIGN KEY (`template_id`) REFERENCES `import_export_templates` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_ij_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    INDEX `idx_ij_domain_status` (`domain`, `status`),
    INDEX `idx_ij_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Neue Berechtigungen eintragen
INSERT INTO `permissions` (`slug`, `module`, `description`) VALUES
('data.templates.manage', 'data', 'Import- und Export-Vorlagen fuer alle Bereiche verwalten'),
('data.history.view',     'data', 'Verlauf und Pruefprotokolle aller Datenimporte einsehen'),
('data.cmdb.import',      'data', 'Configuration Items und Inventardaten importieren'),
('data.cmdb.export',      'data', 'Configuration Items und Inventardaten exportieren'),
('data.irm.import',       'data', 'Stellen und Berechtigungen (IRM) importieren'),
('data.irm.export',       'data', 'Stellen und Berechtigungen (IRM) exportieren')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `description` = VALUES(`description`);

-- 4. Rollen initial zuweisen
-- Admin: Alle Rechte
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id` FROM `roles` r CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`module` = 'data';

-- Teamlead: Verlauf einsehen & Exporte
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id` FROM `roles` r CROSS JOIN `permissions` p
WHERE r.`slug` = 'teamlead' AND p.`slug` IN ('data.history.view', 'data.cmdb.export', 'data.irm.export');

-- Revisor: Verlauf einsehen
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id` FROM `roles` r CROSS JOIN `permissions` p
WHERE r.`slug` = 'revisor' AND p.`slug` = 'data.history.view';
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

### Backed Enums (`App\Enums\*`)
* **`ImportExportType: string`**
  * `IMPORT = 'import'`
  * `EXPORT = 'export'`
* **`ImportExportDomain: string`**
  * `CMDB = 'cmdb'` (Configuration Items, Relationen)
  * `IRM = 'irm'` (Stellen, Berechtigungen)
  * `KNOWLEDGE = 'knowledge'` (Zukünftig: Wissensdatenbank)
  * `USERS = 'users'` (Zukünftig: Benutzerverwaltung)
* **`ImportMode: string`**
  * `UPSERT = 'upsert'` (Bestehende via Matching-Key aktualisieren, neue anlegen)
  * `INSERT_ONLY = 'insert_only'` (Nur neue anlegen, Fehler/Skip bei Duplikaten)
  * `UPDATE_ONLY = 'update_only'` (Nur bestehende aktualisieren, Fehler/Skip wenn nicht gefunden)
* **`ImportTransactionMode: string`**
  * `ROLLBACK_ON_ERROR = 'rollback_on_error'` (Option A, Standard: Bei mindestens 1 Fehler vollständiger Rollback)
  * `SKIP_ERRORS = 'skip_errors'` (Option B: Valide Zeilen importieren, Fehler überspringen und Protokoll erzeugen)
* **`ImportJobStatus: string`**
  * `PREVIEWED = 'previewed'`
  * `RUNNING = 'running'`
  * `COMPLETED = 'completed'`
  * `FAILED = 'failed'`
  * `ROLLED_BACK = 'rolled_back'`

### Data Transfer Objects (`App\DTOs\*`, `readonly class`)
* **`FieldMappingItemDto`**:
  * `string $sourceColumn` (Name in Datei-Kopfzeile)
  * `string $targetField` (Attribut/Spaltenname im Model)
  * `?string $defaultValue` (Fallback bei leerem Wert)
  * `bool $isRequired` (Muss vorhanden und nicht-leer sein)
  * `bool $isIdentifier` (Dient als Primär-/Abgleich-Schlüssel)
* **`SaveTemplateDto`**:
  * `?int $id`
  * `string $name`
  * `ImportExportType $type`
  * `ImportExportDomain $domain`
  * `string $entityType`
  * `ExportFormat $format`
  * `?string $matchingKey`
  * `list<FieldMappingItemDto> $fieldMappings`
  * `?array $filterCriteria`
  * `?string $description`
* **`ImportPreviewRequestDto`**:
  * `int $templateId`
  * `string $uploadedTmpPath`
  * `string $originalFilename`
  * `ImportMode $mode`
  * `ImportTransactionMode $transactionMode`
* **`ImportRowPreviewDto`**:
  * `int $rowNumber`
  * `string $action` (`'insert'`, `'update'`, `'skip'`, `'error'`)
  * `?string $identifierValue`
  * `array $mappedData`
  * `list<string> $errors`
* **`ImportPreviewResultDto`**:
  * `string $jobToken` (Referenz auf zwischengespeicherte Datei in `storage/imports/staging/`)
  * `int $totalRows`
  * `int $insertCount`
  * `int $updateCount`
  * `int $errorCount`
  * `list<ImportRowPreviewDto> $sampleRows` (Erste 20–50 Zeilen für die GUI-Vorschau)
  * `bool $canExecute` (True wenn Transaktionsmodus es erlaubt)
* **`ImportExecutionResultDto`**:
  * `int $jobId`
  * `ImportJobStatus $status`
  * `int $insertedCount`
  * `int $updatedCount`
  * `int $failedCount`
  * `?string $errorDownloadUrl`

### Models (`App\Models\*`)
* **`ImportExportTemplate`**: Reines Domänen-Modell ohne SQL, mit `readonly`-Properties für ID, Name, Domain, Type, Format, MatchingKey, FieldMappings (`list<FieldMappingItemDto>`).
* **`ImportJob`**: Repräsentiert den durchgeführten Import mit Zeitstempeln, Hash, Fehlerstatistiken und Status.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit

### Architektur & Erweiterbarkeit: Domain Handler Pattern
Um künftige Fachbereiche ohne Modifikation des Kern-Services anbinden zu können, nutzt das Modul ein **Handler-Interface**:

```php
namespace App\Services\ImportExport;

interface DomainImportExportHandlerInterface
{
    public function getDomain(): ImportExportDomain;
    public function getSupportedEntities(): array; // z. B. ['configuration_item' => 'Configuration Items']
    public function getAvailableFields(string $entityType): array; // Schema mit Typen, Pflichtstatus & Labels
    
    public function validateRow(string $entityType, array $data, ?string $matchingKey, ImportMode $mode): ImportValidationResult;
    public function findExistingIdentifier(string $entityType, string $matchingKey, mixed $value): ?int;
    public function executeInsert(string $entityType, array $data, int $userId): int;
    public function executeUpdate(string $entityType, int $id, array $data, int $userId): void;
    
    public function getExportQuery(string $entityType, ?array $filters, array $fieldMappings): array;
}
```

Implementierungen:
* `CmdbImportExportHandler`: Validiert und persistiert `ConfigurationItem` (inkl. Pflichtfeldprüfungen für `ci_type`, Status-Enums und Zuweisungen).
* `IrmImportExportHandler`: Validiert und persistiert `OrgPosition` sowie `IrmEntitlement`.

### Kern-Services (`App\Services\*`)
1. **`ImportExportTemplateService`**:
   * CRUD für Vorlagen mit Validierung der Feld-Mappings.
   * Bereitstellung von Feldschemata je Bereich für den visuellen Vorlagen-Editor.
2. **`ImportService`**:
   * **Stufe 1 (File Staging & Parse):** Datei prüfen (MIME-Type, Größe), im sicheren Staging-Verzeichnis speichern, SHA-256 generieren.
   * **Stufe 2 (Dry-Run Validierung):** Einlesen via `CsvParser` oder `JsonParser`, Zeilen-Validierung gegen den jeweiligen Domain-Handler, Ermittlung von Neu-/Update-Status anhand des `matching_key`.
   * **Stufe 3 (Ausführung & Transaktionsgrenze):**
     * **Modus A (`rollback_on_error` - Standard):**
       ```php
       $this->db->beginTransaction();
       try {
           foreach ($rows as $row) {
               // Insert/Update via Handler
               // Revisionssicherer AuditLog-Eintrag für Entität
           }
           $job = $this->importJobRepository->recordSuccess(...);
           $this->auditLogRepository->insert(entityType: 'import_job', action: 'executed', ...);
           $this->db->commit();
       } catch (\Throwable $e) {
           $this->db->rollBack();
           // ImportJob als rolled_back markieren
           throw $e;
       }
       ```
     * **Modus B (`skip_errors`):** Transaktion über valide Blöcke; fehlerhafte Zeilen werden erfasst und als separate Fehler-CSV unter `storage/imports/errors/` generiert.
3. **`ExportService`**:
   * Ruft Daten über den Domain-Handler ab.
   * Generiert CSV (inkl. UTF-8-BOM für Excel) oder formatiertes JSON.
   * Protokolliert den Export im `audit_logs` (Wer, Welche Vorlage, Anzahl Datensätze).

---

## 6. Controller, Views & GUI-Design

Die WebGUI wird strikt nach `docs/gui_guidelines.md` umgesetzt (keine Emojis, native SVGs über `svg_icon()`, kurze Titel, CSS Custom Properties).

### Verortung in der Navigation
In `views/partials/sidebar.php` wird ein neuer Menüpunkt **„Datenverwaltung“** (`/data`) unterhalb der Werkzeuge platziert:

```html
<a href="/data" class="nav-link <?= str_starts_with($currentPath, '/data') ? 'active' : '' ?>">
    <span class="nav-icon"><?= svg_icon('database') ?></span>
    <span>Datenverwaltung</span>
</a>
```

### Aufbau der Ansicht `/data` (5 Reiter / Tabs)
1. 📋 **Import-Vorlagen** (`/data/templates/import`):
   * Tabelle aller Import-Vorlagen gruppiert nach Bereich (CMDB, IRM).
   * Button „Neue Vorlage erstellen“ $\rightarrow$ Modaler Editor mit Spaltenzuordnung (Quellspalte $\leftrightarrow$ Systemfeld), Standardwerten und Identifikator-Wahl.
2. 📥 **Import-Assistent** (`/data/import`):
   * **Schritt 1:** Bereich & Vorlage wählen, Datei via Drag&Drop hochladen, Modus (Upsert / Insert / Update) und Fehlerbehandlung (Standard: Abbruch bei Fehler) wählen.
   * **Schritt 2:** Interaktive Dry-Run-Vorschau mit Zählern (🟢 Neu, 🟡 Aktualisierung, 🔴 Fehlerhaft) und filterbarer Detailtabelle.
   * **Schritt 3:** Ausführen-Button (wird gesperrt, wenn Fehler vorliegen und Modus A aktiv ist). Nach Ausführung: Erfolgsmeldung mit Link zum Verlauf.
3. 📋 **Export-Vorlagen** (`/data/templates/export`):
   * Verwaltung von Export-Templates mit wählbaren Ausgabespalten und Headern.
4. 📤 **Export** (`/data/export`):
   * Bereich wählen $\rightarrow$ Vorlage wählen $\rightarrow$ Optionale Filter setzen $\rightarrow$ Download als CSV / JSON.
5. 📜 **Verlauf / Historie** (`/data/history`):
   * Liste aller Import-Läufe mit Zeitstempel, Benutzer, Dateiname, SHA-256, Status-Badge und Zählern.
   * Aktionen: Originaldatei herunterladen, Fehlerprotokoll / Fehler-CSV herunterladen (falls vorhanden).

---

## 7. Abnahmekriterien & Testfälle

- [ ] **Architekturregeln:**
  - `declare(strict_types=1);` in jeder neuen PHP-Datei.
  - Keine Superglobals in Services oder Repositories.
  - Durchgängige Nutzung von `readonly class` DTOs und Backed Enums.
  - Keine Emojis in der GUI, ausschließlich standardisierte SVG-Icons (`svg_icon()`).
- [ ] **Vorlagen-Verwaltung:**
  - Vorlagen für CMDB und IRM können fehlerfrei angelegt, editiert und gelöscht werden.
  - Spaltenzuordnung validiert Pflichtfelder der Zielentität.
- [ ] **Validierungs-Dry-Run:**
  - Testlauf erkennt fehlende Spalten, Typfehler und Duplikate zuverlässig vor dem Schreibzugriff.
  - Fehlerhafte Zeilen werden in der GUI präzise mit Zeilennummer und Begründung markiert.
- [ ] **Transaktionssicherheit:**
  - Im Standard-Modus (`rollback_on_error`) führt eine fehlerhafte Zeile zum vollständigen Rollback; die Datenbank bleibt unverändert.
  - Im Modus `skip_errors` werden valide Zeilen persistiert und fehlerhafte Zeilen als korrigierbare CSV exportiert.
- [ ] **Revisionssicherheit:**
  - Originaldatei wird sicher in `storage/imports/` archiviert.
  - Übergeordneter Import-Lauf und alle betroffenen Entitäten sind im Audit-Log lückenlos nachvollziehbar.
- [ ] **Unit- & Integrationstests:**
  - Tests für CSV-/JSON-Parser unter `tests/Unit/`.
  - Service-Tests für `ImportService` und `CmdbImportExportHandler` mit simulierten Rollbacks unter `tests/Integration/`.