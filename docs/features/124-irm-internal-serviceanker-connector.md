# [F-124] Integrierter ServiceAnker-Provisionierungs-Konnektor & Live-Ist-Snapshot im IRM

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Service Request Management, Service Configuration Management (SACM / CMDB), Continual Improvement
* **Verwandte Features:** [`F-002`](002-service-centers-esm.md), [`F-004`](004-user-role-permission-management.md), [`F-014`](014-identity-and-rights-management-irm.md), [`F-042`](042-dynamic-dual-control-permissions-and-privileged-roles.md), [`F-070`](070-dual-control-hardening-and-role-matrix-link.md), [`F-073`](073-demo-mode-and-public-portal.md), [`F-074`](074-internationalization-and-multilingual-support.md), [`F-095`](095-service-center-scoped-teamlead-governance.md), [`F-100`](100-irm-usability-provisioning-connectors-and-manual-fallback.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Unter `/irm/entitlements/connectors` (`F-100`) ließen sich bislang ausschließlich externe HTTP-Webhooks konfigurieren, die aus Sicherheitsgründen durch `UrlSafetyValidator` (`allowPrivate: false`) gegen Loopback- und interne Zieladressen gesperrt sind. Organisationen, die **ServiceAnker selbst** als verwaltete Anwendung im eigenen Identity & Rights Management (IRM) führen (*Dogfooding* – z. B. Beantragung, Genehmigung, Entzug und Rezertifizierung von ServiceAnker-RBAC-Rollen, Service-Center-Zuweisungen und benutzerdefinierten Gruppen), mussten bisher den manuellen Ticket-Weg wählen und für den Soll-Ist-Abgleich manuelle CSV-Exporte erstellen.

Mit **F-124** bringt ServiceAnker von Haus aus einen **vorbereiteten, nativen In-Process-System-Konnektor** (`ServiceAnker (Integriert)`) mit, der ohne HTTP-Loopback, ohne externe API-Tokens und ohne SSRF-Ausnahmen sicher, atomar und revisionssicher direkt gegen ServiceAnkers interne Domänen-Services arbeitet – inklusive **Live-Ist-Snapshot** für den Soll-Ist-Abgleich unter `/irm/actual-entitlements`.

### User Stories
* **Als Systemadministrator** möchte ich unter `/irm/entitlements/connectors` einen vorbereiteten, nicht löschbaren System-Konnektor für ServiceAnker vorfinden, diesen einem konkreten CMDB-CI zuordnen, per Selbsttest prüfen und gezielt aktivieren können.
* **Als Systemadministrator** möchte ich unter `/irm/entitlements` für das ServiceAnker-CI Berechtigungen über ein strukturiertes Auswahlfeld auf echte RBAC-Rollen (ohne 4AP-Rollen), Service-Center-Mitgliedschaften (`Bearbeiter`/`Teamleitung`) und benutzerdefinierte Gruppen abbilden können.
* **Als Berechtigungsmanager / IRM-Worker** möchte ich genehmigte `GRANT`- und `REVOKE`-Aufträge für ServiceAnker-Berechtigungen vollautomatisch, konfliktsicher und 4AP-gehärtet in derselben Transaktion verarbeiten können.
* **Als Systemadministrator / Revisor-Zuarbeiter** möchte ich unter `/irm/actual-entitlements` per 1-Klick einen Live-Ist-Snapshot direkt aus ServiceAnker (Rollen, Service-Center, Gruppen) erzeugen können, damit Soll-Ist-Rezertifizierungen ohne manuellen CSV-Export Wildwuchs (inkl. manueller/LDAP-/4AP-Zuweisungen) aufdecken.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Permission-Slugs benötigt. Zur strikten Verhinderung von Privilege Escalation und zum Schutz vertraulicher Service-Center gelten sämtliche Schreib- und Steuerungsaktionen des internen ServiceAnker-Konnektors **ausschließlich** für echte Systemadministratoren (`isSystemAdmin()` / `role_slug === 'admin'`, niemals `base_role === 'admin'`):

| Rolle | Berechtigung / Sichtbarkeit | Betroffene Prüfungen / Slugs |
| :--- | :--- | :--- |
| **System-Admin (`role_slug === 'admin'`)** | Vollzugriff: System-Konnektor konfigurieren (Name, CI-Bindung, Aktiv/Inaktiv, Selbsttest), `internal_serviceanker`-Entitlements anlegen/ändern (WebGUI & CSV-Import), Live-Ist-Snapshot unter `/irm/actual-entitlements` auslösen | `role_slug === 'admin'` (`!isReadOnlyRevisor()`) + bestehende Routen-Guards |
| **IRM-Admin / Webhook-Admin (nicht `admin`)** | Sieht den System-Konnektor schreibgeschützt (keine Bearbeitung, kein Toggle/Test/Löschen); darf keine `internal_serviceanker`-Entitlements erstellen/ändern und keinen ServiceAnker-Live-Snapshot auslösen | `irm.admin`, `webhook.manage`, `irm.entitlements.manage` (auf reguläre Konnektoren & Entitlements beschränkt) |
| **Teamlead / Agent** | Lesezugriff auf Konnektoren (falls berechtigt), reguläre Queue-Bearbeitung (`irm.fulfillment.process`, inkl. manuellem Fallback bei fehlgeschlagenen Jobs) | `irm.ci.manage_entitlements`, `irm.fulfillment.process` |
| **Revisor** | Strikt schreibgeschützt (`is_revisor()`): Einsicht in System-Konnektor, Entitlements, Live-Snapshots und Audit-Trail | `irm.audit.view`, `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Neue portierbare Migration `104_add_irm_internal_serviceanker_connector.sql` synchron für MySQL/MariaDB (`database/migrations/` & `database/migrations/mysql/`), PostgreSQL (`database/migrations/pgsql/`) und Microsoft SQL Server (`database/migrations/sqlsrv/`):

1. **Erweiterung `irm_provisioning_connectors`:**
   * `connector_type VARCHAR(40) NOT NULL DEFAULT 'webhook'` (`webhook` | `internal_serviceanker`)
   * `is_system TINYINT(1)/SMALLINT/BIT NOT NULL DEFAULT 0`
   * Index `idx_irm_prov_conn_type_system` auf `(connector_type, is_system)`
   * Idempotentes Initial-Insert genau eines System-Datensatzes (`name = 'ServiceAnker (Integriert)'`, `ci_id = NULL`, `target_url = 'internal://serviceanker'`, `http_method = 'INTERNAL'`, `auth_type = 'none'`, `timeout_seconds = 10`, `is_active = 0`, `connector_type = 'internal_serviceanker'`, `is_system = 1`), falls noch kein Datensatz mit `connector_type = 'internal_serviceanker'` existiert.
2. **Erweiterung `irm_entitlements.provisioning_type`:**
   * MySQL/MariaDB: Erweiterung des `ENUM` um `'internal_serviceanker'` (`ENUM('ldap_group', 'manual_ticket', 'webhook', 'internal_serviceanker')`).
   * PostgreSQL & MS SQL Server: Spalte ist bereits `VARCHAR(30)` / `NVARCHAR(30)` (ohne einschränkenden Check-Constraint) und nimmt `'internal_serviceanker'` direkt auf.
3. **Provenienz `service_center_users.source`:**
   * Bestehende Spalte `VARCHAR(20)` / `NVARCHAR(20)` aus Migration `098` nimmt nun zusätzlich `'irm'` neben `'manual'`, `'ldap'` und `'scim'` auf.
4. **Seeder (`database/seeds/IrmSeeder.php`):**
   * Verknüpft den System-Konnektor idempotent mit `CI-SW-002` (*ServiceAnker ITSM Portal*), sofern `ci_id IS NULL`, belässt ihn jedoch als sicheren Standard **inaktiv** (`is_active = 0`).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1);`):

* **Backed Enums (`App\Enums\*`):**
  * Erweiterung `App\Enums\IrmProvisioningType`: neuer Fall `INTERNAL_SERVICEANKER = 'internal_serviceanker'`.
  * Neu `App\Enums\IrmConnectorType`: `WEBHOOK = 'webhook'`, `INTERNAL_SERVICEANKER = 'internal_serviceanker'` inkl. i18n-Labels & `isInternal()`.
* **Models (`App\Models\*`):**
  * Erweiterung `App\Models\IrmProvisioningConnector` um `IrmConnectorType $connectorType`, `bool $isSystem` und Hilfsmethode `isInternalServiceAnker()`.
* **DTOs (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\UpdateInternalServiceAnkerConnectorDto` (`id`, `name`, `ciId`, `isActive`).
  * `App\DTOs\CreateServiceAnkerLiveSnapshotDto` (`name`, `snapshotDate`, `includeRoles`, `includeServiceCenters`, `includeCustomGroups`, `includeInactiveUsers`, `notes`).
* **Repositories (`App\Repositories\*`):**
  * Erweiterung `App\Repositories\IrmProvisioningConnectorRepository`: `findInternalServiceAnker()`, `updateInternalSystemConnector()`, Berücksichtigung von `connector_type` & `is_system` (Sortierung: System-Konnektor oben sichtbar, `delete()` schützt `is_system = 1`).
  * Erweiterung `App\Repositories\ServiceCenterRepository`: Erweiterung der erlaubten `source`-Werte um `'irm'`, Hilfsmethoden `findUserCenterAssignment()` und `upsertIrmMembership()` / `downgradeOrRevokeIrmMembership()` sowie `findAllDirectAssignmentsForSnapshot()`.
  * Erweiterung `App\Repositories\CustomGroupRepository`: idempotente Einzel-Mitgliedschaftsmethoden `addMember()`, `removeMember()` sowie `findAllMembershipsForSnapshot()`.
  * Erweiterung `App\Repositories\IrmRepository`: Abfrage aktiver IRM-Benutzerberechtigungen für einen Benutzer auf einem CI (`findActiveInternalTargetsForUserOnCi()`) zur deterministischen 1:1-Rollen-Konfliktprüfung sowie `lead`/`agent`-Fallback-Auflösung.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Neuer Domänen-Service (`App\Services\IrmServiceAnkerConnectorService`):**
  * **Kanonische Ziel-Syntax & Validierung:**
    * `role:<slug>` (RBAC-Rolle; privilegierte/4AP-Rollen gemäß `RoleService::isRolePrivileged()` strikt gesperrt)
    * `service_center:<slug>:agent` / `service_center:<slug>:lead` (Service-Center-Zuweisung)
    * `group:<slug>` (Benutzerdefinierte Gruppe)
    * Liefert kuratierte Auswahllisten (`listAvailableTargets()`) für die strukturierte UI-Auswahl unter `/irm/entitlements`.
  * **Selbsttest (`runSelfTest()`):** Prüft DB-Erreichbarkeit, gesetzte/existierende CI-Bindung und Ziel-Validität sämtlicher `internal_serviceanker`-Entitlements am gebundenen CI.
  * **In-Process-Provisionierung (`executeQueueItem()`):**
    * Erzwingt aktiven Konnektor + übereinstimmende CI-Bindung (`$connector->ciId === $item->ciId`).
    * **RBAC-Rollen (`users.role_id`):** Fail-Closed-Sperre für privilegierte/4AP-Rollen und bestehende privilegierte Konten (`RoleService::isRolePrivileged()`, `MIN_ACTIVE_ADMINS = 2`, `DemoMode::assertDemoAccountMutable()`). Bei `GRANT` Konfliktmeldung statt stillem Überschreiben, falls bereits eine andere aktive IRM-Rolle besteht; bei `REVOKE` Fallback auf eine andere aktive nicht-privilegierte IRM-Rolle bzw. `'requester'` (inkl. Deaktivierung aktiver `user_deputies` bei Abstufung auf `'requester'`). Extern synchronisierte Konten (`ldap`/`scim`) sind erlaubt und protokollieren `auth_source` im Audit-Log.
    * **Service-Center (`service_center_users`, `source = 'irm'`):** Hierarchisch & quellentreu – `GRANT agent` stuft bestehendes `lead` nie herab; `GRANT lead` hebt `agent` auf `lead` an (unter Erhalt fremder `source`-Werte `manual`/`ldap`/`scim`); `REVOKE lead` stuft auf `agent` zurück, sofern ein aktives IRM-`agent`-Entitlement besteht oder `source != 'irm'` ist, und löscht die Zeile nur bei `source = 'irm'` ohne weiteres aktives IRM-Entitlement für dieses Service-Center. Vertrauliche Service-Center sind erlaubt.
    * **Benutzerdefinierte Gruppen (`custom_group_members`):** Idempotentes Hinzufügen (`GRANT`) bzw. Entfernen (`REVOKE`).
    * **Inaktive/anonymisierte Konten:** `GRANT` schlägt fail-closed fehl; `REVOKE` bereinigt Mitgliedschaften idempotent (Leaver-kompatibel).
  * **Live-Ist-Snapshot (`captureLiveSnapshot()`):**
    * Strikt fail-closed auf `$actorIsSystemAdmin === true` und gebundenes CI (`ci_id !== null`).
    * Konfigurierbare Scope-Flags (`includeRoles`, `includeServiceCenters`, `includeCustomGroups`, `includeInactiveUsers`), erfasst den vollständigen Ist-Stand inkl. manueller/LDAP-/SCIM-/4AP-Zuweisungen und matcht gegen `provisioning_target` (Priorität 1) oder `identifier` (Priorität 2) der CI-Entitlements.
    * Persistiert atomar über `IrmTargetSystemRepository::insertSnapshot()` (`filename = 'internal://serviceanker-live-snapshot'`) inkl. Audit-Log (`irm_target_snapshot_created_live`).
* **Erweiterte Services:**
  * `App\Services\IrmProvisioningConnectorService`: System-Konnektor-Schutz (`is_system = 1` nicht löschbar), `isSystemAdmin()`-Guard für Update/Toggle/Test des System-Konnektors, CI-Pflicht vor Aktivierung, Delegation des Selbsttests an `IrmServiceAnkerConnectorService`.
  * `App\Services\IrmProvisioningService`: Verarbeitung von `IrmProvisioningType::INTERNAL_SERVICEANKER` über `IrmServiceAnkerConnectorService::executeQueueItem()` atomar innerhalb der Queue-Transaktion.
  * `App\Services\IrmService`: In `createEntitlement()` / `updateEntitlement()` strikte `isSystemAdmin()`-Prüfung, CI-Bindungs-Check, kanonische Zielvalidierung & automatische Zuordnung zu `provisioning_connector_id` bei `INTERNAL_SERVICEANKER`.
  * `App\Services\ImportExport\IrmImportExportHandler`: Dieselben Fail-Closed-Prüfungen (`isSystemAdmin()`, CI-Bindung, Zielvalidierung, automatische Konnektor-Verknüpfung) für CSV-Importe.

---

## 6. Controller, Views & API-Endpunkte

* **Erweiterte & neue Web-Routen:**
  * `GET /irm/entitlements/connectors` & `POST /irm/entitlements/connectors/{id}[/toggle|/test|/delete]` (`ProvisioningConnectorController`):
    * Spezielle Darstellung & Bearbeitungs-Modal für den integrierten System-Konnektor (Badge *Integriert / System-Konnektor*, CI-Auswahl, Aktiv-Schalter, Selbsttest, Direktlink zum Live-Snapshot; kein URL-/Auth-/Secret-/Lösch-Block; Aktionen nur für System-Admins).
  * `GET /irm/entitlements` & `POST /irm/entitlements[/{id}]` (`EntitlementController`):
    * Strukturierte Ziel-Auswahl (Dropdown mit `<optgroup>` für RBAC-Rollen, Service-Center [Bearbeiter/Teamleitung] und Gruppen) im Anlegen- und Bearbeiten-Formular bei Auswahl von *ServiceAnker (Integriert)*; für Nicht-System-Admins ist die Option gesperrt/ausgeblendet.
  * `POST /irm/actual-entitlements/live-serviceanker` (`TargetSystemImportController::storeServiceAnkerLiveSnapshot`, `can:irm.target_systems.import,irm.admin`, `module:irm`, im Controller fail-closed zusätzlich auf `role_slug === 'admin'` geprüft):
    * Karte/Formular in `views/irm/actual_entitlements_index.php` zum Auslösen des Live-Ist-Snapshots mit den 3 Scope-Checkboxen + Option *„Auch inaktive Benutzer einschließen“*.
* **Frontend-Modul (`public/assets/js/modules/irm.js`):**
  * Unterstützung des System-Konnektor-Edit-Modals sowie dynamisches Umschalten zwischen Freitext-`provisioning_target` (LDAP/Webhook) und strukturiertem ServiceAnker-Ziel-Dropdown (`internal_serviceanker`) inkl. automatischer CI-Vorbelegung.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & System-Admin-Grenze:** Steuerung des System-Konnektors, Anlage/Änderung von `internal_serviceanker`-Entitlements (inkl. CSV-Import) sowie Auslösen des Live-Ist-Snapshots sind strikt auf `$user->isSystemAdmin()` (`role_slug === 'admin'`, niemals `base_role === 'admin'`) und `!Session::isReadOnlyRevisor()` begrenzt.
- [x] **4-Augen-Prinzip & Admin-Lockout-Schutz:** Privilegierte/4AP-Rollen (`RoleService::isRolePrivileged()`, inkl. `admin`, `revisor` und `permissions.requires_dual_control = 1`) sowie bestehende privilegierte Benutzerkonten sind für automatische Rollen-Provisionierung strikt fail-closed gesperrt; `UserService::MIN_ACTIVE_ADMINS = 2` und `UserDeputyRepository::deactivateByDeputyUserId()` bei Abstufung auf `'requester'` bleiben durchgängig aktiv.
- [x] **Vertrauliche Service-Center & Provenienz (`source = 'irm'`):** `service_center_users.source = 'irm'` isoliert IRM-Zuweisungen von `manual`/`ldap`/`scim`; der Live-Ist-Snapshot liest vertrauliche Service-Center ausschließlich für System-Admins aus.
- [x] **Demo-Modus:** `/irm/entitlements/connectors` bleibt über `DemoMode::READ_ONLY_INTEGRATION_PREFIXES` schreibgeschützt; geschützte Demo-Konten sind über `DemoMode::assertDemoAccountMutable()` gegen Rollenänderungen abgesichert.
- [x] **Kein Loopback/SSRF-Bypass:** Da der Konnektor rein in-process arbeitet, werden keinerlei private/Loopback-Ausnahmen in `UrlSafetyValidator` eingeführt.
- [x] **XSS, CSRF, CSP & GUI-Richtlinien:** Keine Inline-Skripte/-Styles, durchgehendes `e()`/`_e()`/`safe_href()`, 100 % DE/EN-i18n-Parität, informelle „Du“-Ansprache.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen und geänderten PHP-Klassen.
- [x] Multi-DBMS-Migration `104` synchron in `database/migrations/`, `mysql/`, `pgsql/` und `sqlsrv/`.
- [x] Unit-Tests (`tests/Unit/IrmInternalServiceAnkerConnectorTest.php`, 125 Assertions) für alle Kern- und Grenzfälle:
  - System-Konnektor-Schutz (nicht löschbar, CI-Pflicht vor Aktivierung, `isSystemAdmin()`-Guard, Selbsttest).
  - 4AP- & Privilegien-Sperre (Zielrolle & bestehendes privilegiertes Konto, `MIN_ACTIVE_ADMINS`, Demo-Konto).
  - 1:1-Rollen-Konfliktprüfung bei `GRANT`, Fallback auf zweite IRM-Rolle bzw. `'requester'` bei `REVOKE` inkl. Deputy-Deaktivierung und LDAP/SCIM-Audit-Hinweis.
  - Service-Center `source = 'irm'` hierarchisches Upgrade/Downgrade (`agent` ↔ `lead`) & Erhalt fremder `manual`/`ldap`/`scim`-Zuweisungen.
  - Custom-Group `GRANT`/`REVOKE` idempotent + Leaver-Verhalten bei inaktiven Benutzern.
  - Live-Ist-Snapshot (`isSystemAdmin()`-Guard, Scope-Filter, Matching über `provisioning_target` und `identifier`, Erkennung privilegierter/manueller Rechte).
  - Entitlement-RBAC & CSV-Import-Schutz für `internal_serviceanker`.
- [x] Vollständige Dokumentation (`TECHNICAL_DOCUMENTATION.md`, `ADMIN_MANUAL.md`, `USER_MANUAL.md`, Modulhandbücher DE/EN, `roadmap.md`, `FolderTree.md`, `CHANGELOG.md`) und `php bin/verify_docs.php` (`Alle 15 Prüfungen bestanden!`) + `php bin/test.php` (`Fehlgeschlagen: 0`).
