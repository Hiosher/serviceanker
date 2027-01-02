# [F-135] Datenverwaltung (PR 2/3): Ausbau & Vertiefung aller 6 Fachbereichs-Gruppen inkl. Inline-Referenzen

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Configuration Management (CMDB), IT Asset Management (ITAM / SAM), Information Security Management (IRM), Knowledge Management, Service Desk, Continual Improvement
* **Verwandte Features:** F-017, F-035, F-044, F-106, F-109, F-110, F-124, F-126, F-127, F-134, F-136

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Nach der Einführung granularer Zielobjekt-Berechtigungen und der Quick-Import-/Export-UX (`F-134`) waren in der `ImportExportRegistry` bislang nur zwei Basis-Handler (`cmdb` mit 10 Grundfeldern für `configuration_item` sowie `irm` mit `org_position` und `irm_entitlement`) aktiv. Die übrigen fünf Fachbereiche (`locations`, `contracts`, `users`, `knowledge`, `service_desk`) sowie vertiefte CMDB- und IRM-Beziehungen ließen sich nicht über `/data` austauschen. Administratoren und Fachbereichs-Verantwortliche benötigen eine vollständige, referenzfähige Import-/Export-Abdeckung über alle Kernbereiche — inklusive hierarchischer Standortpfade, dynamischer CMDB-Typ-Attribute, Topologie-Kanten, IRM-Ist-/Soll-Zuweisungen, Verträgen & Lizenzen, Benutzer-/Gruppen-Stammdaten (ohne Rechte-Eskalation), Wissensartikeln sowie Service-Desk-Stammdaten.

### User Stories
* **Als Asset Manager** möchte ich CIs inkl. hierarchischem Standortpfad (`location_path`), persönlicher Gerätezuweisung (`assigned_user_email`), Verantwortlichkeiten (Person & Stelle), Schutzbedarf/Exposition, 1st/2nd-Level-Service-Center, Vertrags-Verknüpfungen (`contract_numbers`), benutzerdefinierter Typ-Felder (`attr:<key>`) sowie `ci_relationship`-Topologiekanten importieren und exportieren können.
* **Als Standort-Verantwortlicher** möchte ich die 4-stufige Standort-Hierarchie (`site → building → floor → room`) in Baumreihenfolge exportieren und per `parent_path` / `parent_code` validiert importieren.
* **Als IRM-Administrator** möchte ich neben Stellen und Berechtigungen auch Mitarbeiter-Stellenzuweisungen (`user_position`), Sollkonzept-Zuordnungen (`position_entitlement`) und Ist-Berechtigungen (`irm_user_entitlement`) im- und exportieren.
* **Als Lizenz- & Vertragsmanager** möchte ich Verträge (`contract`, inkl. `has_costs` und `linked_ci_numbers`) sowie Software-Lizenzen (`software_license`, inkl. Vertrags-, Benutzer- und CI-Zuweisungen) strukturiert verwalten.
* **Als Systemadministrator** möchte ich Benutzer-Stammdaten (`user`, streng ohne Passwort-/MFA-Export und ohne 4AP-Rechteeskalation), Gruppen (`custom_group` inkl. `member_emails`), KB-Artikel (`kb_article`) sowie Service-Desk-Stammdaten (`ticket_category`, `canned_response`, `service_center`) im- und exportieren.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen RBAC-Slugs benötigt — sämtliche 11 neuen `data.*`-Berechtigungen für alle 7 Fachbereiche sowie die granulare Zielobjekt-Matrix (`data_access_policies`) wurden bereits mit `F-134` (Migration `111`) eingeführt. Durch die Registrierung aller 7 Handler werden die 16 Zielobjekte unmittelbar in `/data/permissions`, `/data/import`, `/data/export`, `/data/templates` und `GET /data/sample` steuerbar:

| Fachbereich (`ImportExportDomain`) | Zielobjekte (`entity_type`) | Import-Slug | Export-Slug | Modul-Bindung |
| :--- | :--- | :--- | :--- | :--- |
| **CMDB (`cmdb`)** | `configuration_item`, `ci_relationship` | `data.cmdb.import` | `data.cmdb.export` | `cmdb` |
| **Standorte (`locations`)** | `location` | `data.locations.import` | `data.locations.export` | – (Core) |
| **IRM (`irm`)** | `org_position`, `irm_entitlement`, `user_position`, `position_entitlement`, `irm_user_entitlement` | `data.irm.import` | `data.irm.export` | `irm` |
| **Verträge & Lizenzen (`contracts`)** | `contract`, `software_license` | `data.contracts.import` | `data.contracts.export` | `contract_and_license_management` |
| **Benutzer & Gruppen (`users`)** | `user`, `custom_group` | `data.users.import` *(4AP)* | `data.users.export` | – (Core) |
| **Wissensdatenbank (`knowledge`)** | `kb_article` | `data.knowledge.import` | `data.knowledge.export` | `knowledge_base` |
| **Service Desk (`service_desk`)** | `ticket_category`, `canned_response`, `service_center` | `data.service_desk.import` | `data.service_desk.export` | – (Core) |

---

## 3. Datenbank-Design & Migrationen

*Keine neue SQL-Migration erforderlich.* Alle Fachbereichs-Tabellen (`configuration_items`, `ci_relationships`, `ci_user_assignments`, `locations`, `org_positions`, `user_positions`, `irm_entitlements`, `irm_position_entitlements`, `irm_user_entitlements`, `contracts`, `contract_asset_links`, `software_licenses`, `license_assignments`, `users`, `custom_groups`, `custom_group_members`, `kb_articles`, `ticket_categories`, `category_service_centers`, `canned_responses`, `service_centers`, `service_center_groups`) sowie `data_access_policies` und alle `data.*`-Berechtigungen existieren bereits vollständig in den Migrationen `001`–`111`.

Alle neuen und erweiterten SQL-Abfragen halten strikt Multi-DBMS-Portabilität ein (MySQL/MariaDB, PostgreSQL, MS SQL Server, SQLite: keine Dialekt-Lock-ins, eindeutige benannte PDO-Parameter, `ESCAPE '!'` bei `LIKE`-Suchen).

---

## 4. Domänen-Schicht (Enums, Models, DTOs, Interfaces)

Gemäß **Architekturregel 1, 2 & 3**:

* **Neues optionales Handler-Interface (`App\Services\ImportExport\*`):**
  * `ActorScopedImportExportHandlerInterface`: Optionales Interface (100 % abwärtskompatibel zu `DomainImportExportHandlerInterface`), über das `ImportService` und `ExportService` den Akteur-Kontext (`actorUserId`, `isSystemAdmin`, `canViewAllServiceCenters`) an Handler übergeben (z. B. zur Isolation vertraulicher Service-Center).
* **Bestehende Backed Enums genutzt:**
  * `CiType`, `CiStatus`, `CiRelationType`, `CiSecurityCriticality`, `CiNetworkExposure`, `CiAccessControlStatus`, `LocationType`, `IrmRiskLevel`, `IrmProvisioningType`, `IrmAssignmentType`, `IrmEntitlementStatus`, `ContractType`, `ContractStatus`, `LicenseModel`, `ServiceCenterSupportLevel`, `UserRole`.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Erweiterte Domänen-Handler (`App\Services\ImportExport\*`):**
  * `CmdbImportExportHandler`: Vertiefung von `configuration_item` (hierarchisches `location_path`, persönliche Zuweisung `assigned_user_email` inkl. Ausgabehistorie `ci_user_assignments`, Verantwortlichkeiten Person/Stelle, Schutzbedarf/Exposition/Access-Control, 1st/2nd-Level-Service-Center, `incident_selectable`, Inline-Referenz `contract_numbers`, dynamische Typ-Vorlagen-Felder `attr:<key>`) sowie neues Zielobjekt `ci_relationship` (Topologie-Kanten ohne Selbstreferenz).
  * `IrmImportExportHandler`: Ergänzung um `user_position` (Stellenbesetzung mit Zeitraum-Validierung), `position_entitlement` (Soll-Matrix) und `irm_user_entitlement` (Ist-Berechtigungen inkl. striktem Schutz für `internal_serviceanker` und technische Provisionierung).
* **Neue Domänen-Handler (`App\Services\ImportExport\*`):**
  * `LocationImportExportHandler`: 4-stufige Hierarchie (`site → building → floor → room`), Pfad-/Code-Auflösung (`parent_path`, `parent_code`, `full_path`), Typ-Hierarchie- und Zyklenprüfung, Baumreihenfolge beim Export.
  * `ContractImportExportHandler`: `contract` (inkl. optionaler Kosten `has_costs`, Fristen, Verantwortlicher, Inline-Referenz `linked_ci_numbers` auf `contract_asset_links`) und `software_license` (inkl. `contract_number`, Inline-Referenzen `assigned_user_emails` & `assigned_ci_numbers` auf `license_assignments`).
  * `UserImportExportHandler`: `user` (Stammdaten, `location_path`, `group_slugs`, niemals Passwort-/MFA-Export, niemals 4AP-/Admin-/Revisor-Rollenzuweisung oder Überschreibung privilegierter Konten) und `custom_group` (inkl. `member_emails` auf `custom_group_members`).
  * `KnowledgeImportExportHandler`: `kb_article` (Slug-Generierung, Kategorie, Schlagwörter, Inhalt, Lösung, Sichtbarkeit `is_public`, Autor-Auflösung mit Fallback auf ausführenden Benutzer — niemals `user_id = 1`).
  * `ServiceDeskImportExportHandler`: `ticket_category` (inkl. `service_center_slugs` auf `category_service_centers`), `canned_response` (inkl. `service_center_slug` & `created_by_user_id`), `service_center` (inkl. `support_level`, `custom_group_slugs`, strikte Isolation vertraulicher Service-Center via `ActorScopedImportExportHandlerInterface`).
* **DI-Registrierung & Actor-Context:**
  * Registrierung aller 7 Handler in `public/index.php` (`ImportExportRegistry`).
  * Übergabe des `ActorScopedImportExportHandlerInterface`-Kontexts in `ImportService` und `ExportService`.
* **Atomare Audit-Logs:**
  * Jede eingefügte oder aktualisierte Entität schreibt in derselben Transaktion einen revisionssicheren `AuditLogRepository`-Eintrag (`imported_insert` / `imported_update`, bei Benutzern ohne Passwort-Hash/Secrets).

---

## 6. Controller, Views & API-Endpunkte

Die bestehenden Endpunkte aus `F-017` und `F-134` (`/data/import`, `/data/export`, `/data/sample`, `/data/templates`, `/data/history`, `/data/permissions`, `/api/data/entities`, `/api/data/fields`, `/api/data/template-meta`) nutzen die erweiterte `ImportExportRegistry` vollständig automatisch ohne neue Routen.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth, RBAC & 4AP-Schutz:** Kein `user_id = 1`-Fallback; `UserImportExportHandler` verweigert jegliche Zuweisung privilegierter Rollen (`admin`, `revisor`, `base_role IN ('admin','revisor')` sowie Rollen mit `permissions.requires_dual_control = 1`) und blockiert Rollen-/Aktiv-Manipulation an bestehenden privilegierten Konten; neue lokale Benutzer erhalten kryptographisch zufälliges Initial-Passwort + `must_change_password = 1`.
- [x] **Datenschutz & Secret-Schutz im Export:** `UserImportExportHandler` exportiert niemals `password_hash`, TOTP-Secrets, Recovery-Codes oder Lockout-Interna und blendet DSGVO-anonymisierte Benutzer standardmäßig aus.
- [x] **Vertrauliche Service-Center:** `ServiceDeskImportExportHandler` isoliert vertrauliche Service-Center (`is_confidential = 1`) sowie deren Textbausteine strikt nach `allowedServiceCenterIds` (Fail-Closed); Änderungen an `is_confidential` bleiben Systemadministratoren vorbehalten.
- [x] **IRM-Provisionierungsschutz (SA-H08 / F-124):** `position_entitlement` und `irm_user_entitlement` erzwingen für `internal_serviceanker` die Systemadministrator-Rolle und für technische Bereitstellungswege `irm.entitlements.manage` / `irm.admin`.
- [x] **CSV-Injection & Multi-DBMS:** Alle Exporte laufen über `ExportService` (`CsvSafetyHelper::sanitizeRow()`, `escape: ''`); sämtliche SQL-Abfragen sind portabel über MySQL/MariaDB, PostgreSQL, MS SQL Server und SQLite.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen/geänderten PHP-Klassen.
- [x] Alle 7 Fachbereiche (16 Zielobjekte) über `ImportExportRegistry` registriert, inkl. `DomainImportExportCapabilitiesInterface` (Filter, Musterzeilen, Feld-Aliase, Default-Matching-Key).
- [x] Jede schreibende Import-Operation erzeugt atomar einen `audit_logs`-Eintrag.
- [x] Umfassende Unit-Tests in `tests/Unit/DataDomainExpansionAndRelationsTest.php` decken alle 7 Fachbereiche, alle Inline-Referenzen, CMDB-Custom-Fields (`attr:<key>`), Hierarchie-/Zyklenprüfungen, 4AP-/Privilege-Escalation-Blockaden sowie SC-Vertraulichkeitsisolation ab.
- [x] `php bin/verify_docs.php` (15/15) und `php bin/test.php` (`Fehlgeschlagen: 0`) bestehen fehlerfrei.
