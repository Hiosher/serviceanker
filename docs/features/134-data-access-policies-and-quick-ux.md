# [F-134] Datenverwaltung: Granulare Zielobjekt-Berechtigungen (Hybrid-RBAC), Sicherheits-Fundament & Quick-UX

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Configuration Management (CMDB), Information Security Management (IRM), Continual Improvement, Service Desk
* **Verwandte Features:** F-004 (Rollen & Rechte), F-017 (Konfigurierbares Import- & Export-Modul), F-019 (Modulverwaltung), F-126 (Hierarchische Standorte), F-132 (Zugriffs-Governance-Übersicht)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Das bestehende Import- & Export-Modul (`F-017`, `/data`) bietet seit Version 1.0 lediglich 6 grobe Fachbereichs-Rechte (`data.cmdb.*`, `data.irm.*`, `data.templates.manage`, `data.history.view`), unterstützt nur 2 Handler (`CMDB`, `IRM`), listet in der Vorlagenmaske unregistrierte Domänen (`knowledge`, `users`) mit Laufzeitfehlern und erzwingt vor jedem noch so einfachen Import oder Export das manuelle Anlegen einer Vorlage ohne Musterdatei, ohne Spalten-Auto-Mapping und ohne Export-Filter.

**F-134** legt als **PR 1 einer 3-stufigen Ausbauserie** (gefolgt von **F-135** *Ausbau & Vertiefung aller 7 Fachbereiche inkl. Inline-Referenzen* und **F-136** *Multi-Fachbereich-Datenpakete / Verbund-Bundles*) das verbindliche Berechtigungs-, Architektur- und Bedienungsfundament:

1. **Hybride, feingranulare Berechtigungs- & Zielobjekt-Steuerung:**
   * **Ebene 1 (Domain-RBAC):** Schlanke Fachbereichs-Rechte (`data.<domain>.import` / `data.<domain>.export` für `cmdb`, `locations`, `irm`, `contracts`, `users`, `knowledge`, `service_desk`) sowie `data.policies.manage` (4AP-geschützt) und bereichsgebundenes `data.templates.manage`.
   * **Ebene 2 (Granulare Zielobjekt-Matrix, `data_access_policies`):** Administratoren können pro Rolle und Zielobjekt (z. B. `org_position` vs. `irm_entitlement` innerhalb von IRM oder `configuration_item` vs. `ci_relationship` innerhalb von CMDB) exakt steuern, ob **Import**, **Export** und **Vorlagenverwaltung** erlaubt sind. Ohne explizite Override-Zeilen für eine `(Rolle, Fachbereich)`-Kombination gilt voll abwärtskompatibel der Domain-RBAC-Standard; sobald mindestens eine Override-Regel für eine `(Rolle, Fachbereich)`-Kombination existiert, wird strikt fail-closed auf Zielobjekt-Ebene geprüft.
2. **Schnelle, barrierearme Bedienung (Quick-UX) bei voller Prüftiefe:**
   * **1-Klick-Musterdatei (`GET /data/sample`):** Für jedes erlaubte Zielobjekt und jede bestehende Vorlage lässt sich eine sofort nutzbare CSV- oder JSON-Beispieldatei herunterladen.
   * **Schnell-Import (Ad-hoc mit Spalten-Auto-Mapping):** Datei hochladen ohne vorherige Vorlage → sicheres Staging + automatischer Abgleich der Kopfzeilen gegen System-Attribute (`ImportFieldAutoMapper` via Key, Label & DE/EN-Synonyme) → optionale Korrektur + optionales Speichern als Vorlage → regulärer validierter Dry-Run & atomare Ausführung inkl. Archivierung & Audit-Trail.
   * **Schnell-Export & dynamische Export-Filter:** Direktes Exportieren erlaubter Zielobjekte mit wählbaren Spalten, interaktiven Filtern (z. B. CI-Typ, Status, Risikostufe, Aktiv-Flag) und optionalem Speichern als Export-Vorlage; zudem werden `filter_criteria` in Export-Vorlagen erstmals im Formular pflegbar und bei der Export-Ausführung ausgewertet.
3. **Erweiterbare Handler-Fähigkeiten (`DomainImportExportCapabilitiesInterface`):**
   * Rückwärtskompatible Erweiterungsschnittstelle für Filterschemata, Musterdatensätze, Feld-Aliase und Standard-Identifikatoren, auf der alle bestehenden und künftigen Fachbereichs-Handler (`F-135`) sowie Verbund-Bundles (`F-136`) aufbauen.

### User Stories
* **Als Administrator** möchte ich einer Fachrolle (z. B. *HR-Stellenpflege*) den Import und Export von organisatorischen Stellen erlauben, den Import von Anwendungsberechtigungen im selben Modul aber gesperrt lassen.
* **Als Administrator / Teamlead** möchte ich für ein Zielobjekt oder eine Vorlage eine Muster-CSV mit gültigen Spaltenköpfen und Beispieldaten per 1 Klick herunterladen.
* **Als berechtigter Fachanwender** möchte ich eine CSV- oder JSON-Datei im Schnell-Import hochladen, automatisch zuordnen lassen, im Dry-Run prüfen und optional direkt als wiederverwendbare Vorlage speichern.
* **Als Teamlead / Asset-Manager** möchte ich im Export-Center schnell gefilterte Exporte (z. B. nur aktive Server-CIs oder nur kritische Berechtigungen) erstellen, ohne jedes Mal eine neue Vorlage anlegen zu müssen.
* **Als Revisor** möchte ich die geltende Zielobjekt-Berechtigungsmatrix (`/data/permissions`) und die Import-Historie (`/data/history`) revisionssicher einsehen können, ohne schreibende Rechte zu erhalten.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf alle aktiven Fachbereiche, Zielobjekte, Vorlagen, Verlauf und Berechtigungsmatrix (`role_slug === 'admin'`) | `data.policies.manage` (4AP), `data.locations.{import,export}`, `data.contracts.{import,export}`, `data.users.{import,export}` (`import` = 4AP), `data.knowledge.{import,export}`, `data.service_desk.{import,export}` |
| **Teamlead** | Export gemäß zugewiesenen Domain-Rechten (`cmdb`, `irm`, `locations`, `contracts`, `knowledge`), Verlauf einsehen; Zielobjekte optional über Matrix einschränkbar | `data.locations.export`, `data.contracts.export`, `data.knowledge.export` |
| **Asset Manager** | CMDB-, Standort-, Vertrags-/Lizenz-Im- und Export (sofern Modul aktiv) sowie Verlauf; Zielobjekte über Matrix feinsteuerbar | `data.locations.import`, `data.locations.export`, `data.contracts.import`, `data.contracts.export` |
| **Agent** | Standardmäßig kein Datenzugriff (frei delegierbar via Custom-Rollen + Zielobjekt-Matrix) | – |
| **Approver / Requester** | Kein Zugriff auf die Datenverwaltung | – |
| **Revisor** | Strikter Nur-Lese-Zugriff auf `/data/history` und `/data/permissions` (Verlauf + Berechtigungsmatrix einsehen; Import & Vorlagenbearbeitung stets gesperrt) | – *(nutzt `data.history.view` & Revisor-Leseansicht)* |

### Neue Permission-Slugs (11 Slugs, Modul `data`)
* `data.policies.manage` *(4AP-Standard)*: Granulare Zielobjekt-Berechtigungsmatrix für die Datenverwaltung je Rolle pflegen (`/data/permissions`).
* `data.locations.import` / `data.locations.export`: Hierarchische Standorte importieren / exportieren.
* `data.contracts.import` / `data.contracts.export`: Verträge & Software-Lizenzen importieren / exportieren.
* `data.users.import` *(4AP-Standard)* / `data.users.export`: Benutzer-Stammdaten & benutzerdefinierte Gruppen importieren / exportieren.
* `data.knowledge.import` / `data.knowledge.export`: Wissensdatenbank-Artikel importieren / exportieren.
* `data.service_desk.import` / `data.service_desk.export`: Service-Desk-Stammdaten (Kategorien, Textbausteine, Service-Center) importieren / exportieren.

---

## 3. Datenbank-Design & Migrationen

Neue Multi-DBMS-Migration `111_add_data_access_policies_and_permissions.sql` (synchron in `database/migrations/`, `mysql/`, `pgsql/`, `sqlsrv/` sowie Eintrag `'data_access_policies'` in `DatabaseMigrationService::TRANSFER_ORDER` und Synchronisation in `DatabaseSeeder`):

```sql
CREATE TABLE IF NOT EXISTS `data_access_policies` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `role_id` INT UNSIGNED NOT NULL,
    `domain` VARCHAR(64) NOT NULL,
    `entity_type` VARCHAR(64) NOT NULL,
    `can_import` TINYINT(1) NOT NULL DEFAULT 0,
    `can_export` TINYINT(1) NOT NULL DEFAULT 0,
    `can_manage_templates` TINYINT(1) NOT NULL DEFAULT 0,
    `updated_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_dap_role_domain_entity` (`role_id`, `domain`, `entity_type`),
    KEY `idx_dap_domain_entity` (`domain`, `entity_type`),
    CONSTRAINT `fk_dap_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_dap_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

*(MS SQL Server verwendet `BIT`, `DATETIME2`, `SYSUTCDATETIME()` sowie `ON DELETE NO ACTION` auf `updated_by` zur Vermeidung von Multiple-Cascade-Paths / Msg 1785).*

---

## 4. Domänen-Schicht (Enums, Models, DTOs, Repositories)

* **Backed Enums (`App\Enums\*`):**
  * `ImportExportDomain` (erweitert um `LOCATIONS = 'locations'`, `CONTRACTS = 'contracts'`, `SERVICE_DESK = 'service_desk'` sowie Hilfsmethoden `requiredModule()`, `importPermission()`, `exportPermission()`).
  * `DataAccessAction` (`IMPORT = 'import'`, `EXPORT = 'export'`, `MANAGE_TEMPLATES = 'manage_templates'`).
* **Models (`App\Models\*`):**
  * `DataAccessPolicy`: Reines `readonly`-Domänenmodell für eine Zielobjekt-Berechtigungsregel (`id`, `roleId`, `domain`, `entityType`, `canImport`, `canExport`, `canManageTemplates`, `updatedBy`, `createdAt`, `updatedAt`).
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `DataAccessPolicyEntryDto`: Einzelner Matrix-Eintrag (`domain`, `entityType`, `canImport`, `canExport`, `canManageTemplates`).
  * `SaveRoleDataAccessPoliciesDto`: Typisierte Übergabe beim Speichern der Zielobjekt-Matrix einer Rolle (`roleId`, `entries`, `actorUserId`).
  * `QuickInspectResultDto`: Ergebnis der Header-Analyse im Schnell-Import (`stagingToken`, `domain`, `entityType`, `format`, `filename`, `headers`, `totalRows`, `sampleValues`, `suggestedMappings`, `suggestedMatchingKey`, `availableFields`).
  * `AutoMappingSuggestionDto`: Einzelner Auto-Mapping-Vorschlag (`sourceColumn`, `targetField`, `confidence`: `exact`|`alias`|`fuzzy`|`none`, `sampleValues`).
  * `AdHocImportPreviewRequestDto`: Typisierte Anfrage für den Schnell-Import-Dry-Run auf bestehendem Staging-Token (`stagingToken`, `domain`, `entityType`, `format`, `matchingKey`, `fieldMappings`, `mode`, `transactionMode`, `userId`, `saveAsTemplate`, `templateName`, `templateDescription`).
  * `AdHocExportRequestDto`: Typisierte Anfrage für den Schnell-Export (`domain`, `entityType`, `format`, `selectedFields`, `filters`, `userId`, `saveAsTemplate`, `templateName`, `templateDescription`).
* **Repositories (`App\Repositories\*`):**
  * `DataAccessPolicyRepository`: Multi-DBMS-fähige Persistenz (`findByRoleId`, `findByRoleAndDomain`, `replaceForRoleAndDomain`, `deleteByRoleAndDomain`, `findAllGroupedByRole`).
  * `ImportJobRepository`: Erweitert um zielobjekt-feine Filterung (`allowedEntityKeys` neben `allowedDomains`).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit

* **Neue / erweiterte Services:**
  * `DomainImportExportCapabilitiesInterface` (optionales Erweiterungs-Interface für `getExportFilterDefinitions()`, `getSampleRows()`, `getFieldAliases()`, `getDefaultMatchingKey()` – implementiert durch `CmdbImportExportHandler` und `IrmImportExportHandler`).
  * `ImportExportRegistry`: Erweitert um `getRegisteredDomains()` (damit ausschließlich registrierte Domänen angeboten werden).
  * `DataAccessPolicyService`: Zentrale Fail-Closed-Autorisierungsinstanz für den gesamten `/data`- und `/api/data`-Bereich (`canAccessEntity()`, `canAccessAnyInDomain()`, `hasAnyDataAccess()`, `getAllowedDomains()`, `getAllowedEntitiesForDomain()`, `getRolePolicyMatrix()`, `saveRolePolicies()`, `resetRoleDomainPolicies()`). Atomare Transaktionen + Audit-Logs (`data_access_policy_updated`, `data_access_policy_reset`).
  * `ImportFieldAutoMapper`: Deterministischer, zero-dependency Spalten-Auto-Mapper (exakter Key → Label → Handler-Aliase → normalisierte Ähnlichkeit).
  * `DataSampleGeneratorService`: Erzeugt schema-konforme CSV- (UTF-8-BOM, Semikolon, `CsvSafetyHelper`) und JSON-Musterdateien für Zielobjekte oder bestehende Import-Vorlagen.
  * `ImportService`: Erweitert um `inspectForQuickImport()`, `previewAdHoc()` und `executeAdHoc()` (nutzt identisches atomares Staging-Locking, SHA-256-Archivierung, Fehler-CSV-Generierung & Audit-Trail; für Ad-hoc-Ausführungen werden `domain`, `entity_type`, `format`, `matching_key` und `field_mappings` signiert/gebunden im Staging-Metadaten-JSON abgelegt, sodass die Ausführung serverseitig nicht manipuliert werden kann).
  * `ExportService`: Erweitert um `generateAdHocExport()`, Zusammenführung gespeicherter `template->filterCriteria` mit validierten Laufzeit-Filtern sowie optionales Speichern einer Schnell-Export-Definition als Vorlage.
  * `CmdbImportExportHandler` & `IrmImportExportHandler`: Implementieren `DomainImportExportCapabilitiesInterface` und erweitern `getExportData()` um sichere Filterauswertung (CI-Typ, Status, Suche; IRM Aktiv-Status, Abteilung, Risikostufe, Bereitstellungsweg).

---

## 6. Controller, Views & API-Endpunkte

* **Web-Controller (`DataManagementController`):**
  * Bestehende Routen `/data`, `/data/templates/*`, `/data/import*`, `/data/export*`, `/data/history*` umgestellt auf `DataAccessPolicyService` (Domain + Zielobjekt + Modul-Status).
  * `GET /data/sample` — 1-Klick-Musterdatei herunterladen (`domain`+`entity_type`+`format` oder `template_id`, `CSP: sandbox`).
  * `POST /data/import/quick-inspect` — Datei-Upload für Schnell-Import + Auto-Mapping-Ansicht.
  * `POST /data/import/quick-preview` — Dry-Run-Vorschau für Schnell-Import (inkl. optionalem Vorlagen-Speichern).
  * `POST /data/export/quick-download` — Direkt-Export mit Spaltenauswahl & Filtern (inkl. optionalem Vorlagen-Speichern).
  * `GET /data/permissions` — Zielobjekt-Berechtigungsmatrix (`data.policies.manage`, `admin` oder Revisor read-only).
  * `POST /data/permissions` — Speichern der Zielobjekt-Matrix für eine Rolle (`data.policies.manage`, `!isRevisor`).
  * `POST /data/permissions/reset` — Zurücksetzen einer `(Rolle, Fachbereich)`-Kombination auf den Domain-RBAC-Standard.
* **API-Controller (`DataManagementApiController`):**
  * `GET /api/data/entities`, `GET /api/data/fields` (erweitert um `filters`, `default_matching_key` und Zielobjekt-Rechteprüfung) sowie `GET /api/data/template-meta` (Filter-Metadaten für bestehende Export-Vorlagen).
* **Views & ES6-Modul:**
  * Neu: `views/data/permissions.php`, `public/assets/js/modules/data_management.js` (einheitliches ES6-Modul für Quick-Import, Quick-Export, dynamische Filter, Template-Formular & Matrix-Checkbox-Helfer; abgelöst von `cmdb_assets.js` oder sauber über `app.js` eingebunden).
  * Aktualisiert: `views/data/partials/tabs.php`, `views/data/import_wizard.php`, `views/data/export_index.php`, `views/data/template_form.php`, `views/data/templates_import.php`, `views/data/templates_export.php`, `views/data/history.php`.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

- [x] **Fail-Closed Auth, RBAC & Zielobjekt-Matrix:** Sämtliche Endpunkte prüfen Modul-Aktivstatus, Revisor-Schreibsperre, Domain-RBAC **und** Zielobjekt-Matrix zentral über `DataAccessPolicyService`. System-Admin-Wildcard strikt nur für `role_slug === 'admin'`.
- [x] **4-Augen-Prinzip:** `data.policies.manage` und `data.users.import` sind als 4AP-pflichtige Berechtigungen (`requires_dual_control = 1`) klassifiziert; die Systemrolle `admin` kann in der Matrix nicht gesperrt/überschrieben werden und Revisor-Rollen akzeptieren serverseitig niemals `can_import = 1` oder `can_manage_templates = 1`.
- [x] **Tamper-Proof Staging & Uploads:** Ad-hoc-Staging-Tokens bleiben streng an `user_id`, `domain`, `entity_type` und `format` gebunden, nutzen atomares `.lock`-Renaming gegen paralleles Replay, prüfen Dateigröße (10 MB / `CsvParser` / `JsonParser`) und räumen Artefakte nach Ausführung oder Fehler sofort auf.
- [x] **CSV-Formelschutz, Sandbox-CSP & XSS:** Alle Musterdateien und Exporte nutzen `CsvSafetyHelper::sanitizeRow(..., escape: '')`, `Content-Security-Policy: sandbox` und `X-Content-Type-Options: nosniff`; alle Views halten `docs/gui_guidelines.md` (kein Inline-JS/CSS, kein Bootstrap, kein `#hex`, `e()` & `safe_href()`).

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`), `readonly`-DTOs, Backed Enums und Multi-DBMS-Portabilität (MySQL/MariaDB, PostgreSQL, MS SQL Server, `TRANSFER_ORDER`).
- [x] Alle Änderungen an `data_access_policies` und alle Ad-hoc-Imports/Exporte erzeugen atomare `audit_logs`-Einträge.
- [x] Neue Unit-Test-Suite `tests/Unit/DataAccessPoliciesAndQuickUxTest.php` deckt Hybrid-RBAC + Zielobjekt-Matrix (Default vs. Granular-Override, Revisor, System-Admin, Modul-Deaktivierung, Audit), Auto-Mapper, Musterdatei-Generator, Ad-hoc-Quick-Import (`inspect` → `preview` → `execute` + optionales Vorlagen-Speichern), Ad-hoc-Quick-Export inkl. Filtern & Vorlagen-Filter sowie alle View-/JS-/i18n-/Migration-Invarianten ab.
- [x] `php bin/verify_docs.php` (`Alle 15 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
