# [F-125] ServiceAnker-Connector: 4-Augen-Prinzip-Brücke & Katalog-Sync im IRM

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Service Request Management, Service Configuration Management (SACM / CMDB), Continual Improvement
* **Verwandte Features:** [`F-014`](014-identity-and-rights-management-irm.md), [`F-042`](042-dynamic-dual-control-permissions-and-privileged-roles.md), [`F-070`](070-dual-control-hardening-and-role-matrix-link.md), [`F-074`](074-internationalization-and-multilingual-support.md), [`F-095`](095-service-center-scoped-teamlead-governance.md), [`F-100`](100-irm-usability-provisioning-connectors-and-manual-fallback.md), [`F-106`](106-irm-combined-certification-access-control-and-soll-capture.md), [`F-124`](124-irm-internal-serviceanker-connector.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
In [`F-124`](124-irm-internal-serviceanker-connector.md) wurden privilegierte bzw. 4-Augen-Prinzip-Rollen (`admin`, `revisor` sowie benutzerdefinierte Rollen mit Berechtigungen `requires_dual_control = 1`) vollständig aus dem integrierten ServiceAnker-Provisionierungs-Konnektor ausgeschlossen. In der Praxis führt dies jedoch zu einem unvollständigen Sollkonzept für ServiceAnker selbst und schwächt die Soll-Ist-Rezertifizierung, da genau die kritischsten Rollen nicht durchgängig im IRM-Sollkonzept abgebildet und automatisiert im Lebenszyklus (Joiner/Mover/Leaver/Access Review) gesteuert werden konnten.

**F-125** schließt diese Lücke durch eine **vollständige, bidirektionale 4-Augen-Prinzip-Brücke** zwischen dem IRM-Provisionierungs-Konnektor (`irm_provisioning_queue` / `irm_user_entitlements`) und der zentralen RBAC-Freigabe (`permission_grant_requests` unter `/admin/roles`) – ohne das 4-Augen-Prinzip jemals zu umgehen – sowie einen **1-Klick-Katalog-Sync** für Systemadministratoren zur idempotenten Übernahme aller fehlenden ServiceAnker-Berechtigungen.

### User Stories
* **Als Systemadministrator** möchte ich 4AP-Rollen (`admin`, `revisor`, benutzerdefinierte 4AP-Rollen) im integrierten ServiceAnker-Konnektor im Katalog führen und Stellen-Sollkonzepten zuweisen können, damit das Sollkonzept für ServiceAnker lückenlos ist und Soll-Ist-Rezertifizierungen auch privilegierte Rollen sauber abgleichen.
* **Als Systemadministrator (Zweitauge)** möchte ich, dass `GRANT`-Aufträge für 4AP-Rollen niemals direkt `users.role_id` ändern, sondern automatisch einen `PermissionGrantRequest` (`ROLE_ASSIGNMENT`) unter `/admin/roles` erzeugen, wobei Genehmigung bzw. Ablehnung den verknüpften IRM-Queue-Job und das Benutzer-Entitlement atomar synchronisieren.
* **Als Berechtigungsmanager / HR-Bearbeiter** möchte ich, dass der Entzug (`REVOKE`) einer 4AP-Rolle (z. B. Austritt, Stellenwechsel, Rezertifizierung) sofort und unter Wahrung von `MIN_ACTIVE_ADMINS = 2` wirkt und noch offene 4AP-Freigabeanträge automatisch storniert, damit ausgeschiedene Benutzer niemals nachträglich hochgestuft werden können.
* **Als Systemadministrator** möchte ich alle fehlenden ServiceAnker-Berechtigungen (Rollen inkl. 4AP, Service-Center `agent`/`lead`, Gruppen) per 1-Klick idempotent in den IRM-Katalog des gebundenen ServiceAnker-CIs übernehmen können.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Permission-Slugs eingeführt. Die bestehende System-Admin-Grenze (`isSystemAdmin()` / `role_slug === 'admin'`, niemals `base_role === 'admin'`) wird konsequent erweitert:

| Rolle | Berechtigung / Sichtbarkeit | Betroffene Prüfungen / Slugs |
| :--- | :--- | :--- |
| **System-Admin (`role_slug === 'admin'`)** | Vollzugriff: 4AP-ServiceAnker-Entitlements im Katalog anlegen/ändern, 1-Klick-Katalog-Sync auslösen, 4AP-ServiceAnker-Entitlements in Stellen-Sollkonzepten (`/irm/positions/{id}`, Kombi-Nacherfassung, Stellen-Antrag) pflegen, als Zweitauge in `/admin/roles` entscheiden (`reviewerUserId !== requestedByUserId && reviewerUserId !== targetUserId`) | `role_slug === 'admin'` (`!isReadOnlyRevisor()`) |
| **IRM- / Positions-Bearbeiter (nicht `admin`)** | Darf Mitarbeiter auf bereits vorbereitete Stellen besetzen (löst 4AP-Freigabeantrag für System-Admins aus) und 4AP-Rollen für Einzelpersonen über `/irm/request` beantragen; darf jedoch keine 4AP-ServiceAnker-Berechtigungen zu Stellen-Sollkonzepten hinzufügen/entfernen und keinen Katalog-Sync auslösen | `irm.positions.manage`, `irm.entitlements.manage`, `irm.admin` (mit Server-Guard gegen 4AP-Sollkonzept-Manipulation) |
| **Revisor** | Strikt schreibgeschützt (`is_revisor()`): Einsicht in Katalog, Queue (`awaiting_approval`), 4AP-Anträge und Audit-Trail | `irm.audit.view`, `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Neue portierbare Multi-DBMS-Migration `105_irm_internal_connector_dual_control_bridge.sql` synchron in `database/migrations/`, `database/migrations/mysql/`, `database/migrations/pgsql/` und `database/migrations/sqlsrv/`:

1. **Erweiterung `irm_provisioning_queue.status`:**
   * MySQL/MariaDB: Erweiterung des `ENUM` um `'awaiting_approval'` (`ENUM('pending', 'processing', 'awaiting_approval', 'completed', 'failed') NOT NULL DEFAULT 'pending'`).
   * PostgreSQL & MS SQL Server: Spalte ist bereits `VARCHAR(20)` / `NVARCHAR(20)` (`'awaiting_approval'` = 17 Zeichen; PostgreSQL optional auf `VARCHAR(30)` erweitert).
2. **Neue nullable Spalte `irm_provisioning_queue.permission_grant_request_id`:**
   * FK `fk_prov_queue_pgr` → `permission_grant_requests(id)` (`ON DELETE SET NULL` auf MySQL/PostgreSQL, `ON DELETE NO ACTION ON UPDATE NO ACTION` auf MS SQL Server gegen Msg 1785).
   * Index `idx_prov_queue_pgr` auf `(permission_grant_request_id)`.
3. **Neue nullable Spalte `irm_provisioning_queue.requested_by_user_id`:**
   * FK `fk_prov_queue_requester` → `users(id)` (`ON DELETE SET NULL` auf MySQL/PostgreSQL, `ON DELETE NO ACTION ON UPDATE NO ACTION` auf MS SQL Server).
   * Index `idx_prov_queue_requester` auf `(requested_by_user_id)`.
4. **`DatabaseMigrationService::TRANSFER_ORDER`:**
   * `users` und `permission_grant_requests` stehen bereits vor `irm_provisioning_queue` – Reihenfolge bleibt konsistent.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1);`):

* **Backed Enums (`App\Enums\*`):**
  * Erweiterung `App\Enums\IrmQueueStatus`: neuer Fall `AWAITING_APPROVAL = 'awaiting_approval'` (DE: *„Wartet auf 4-Augen-Freigabe“*, EN: *„Awaiting 4-Eyes Approval“*, Badge `badge-revisor`).
* **Models (`App\Models\*`):**
  * Erweiterung `App\Models\IrmProvisioningQueueItem` um `?int $permissionGrantRequestId = null`, `?string $permissionGrantStatus = null` und `?int $requestedByUserId = null`.
* **Repositories (`App\Repositories\*`):**
  * Erweiterung `App\Repositories\IrmRepository`:
    * `insertQueueItem()` akzeptiert optional `?int $requestedByUserId = null`.
    * `linkPermissionGrantToQueueItem(int $id, int $permissionGrantRequestId): void`
    * `findAwaitingApprovalQueueItemsByGrantId(int $permissionGrantRequestId): array`
    * `findAwaitingApprovalGrantQueueItemsForUserEntitlement(int $userEntitlementId): array`
    * Queue-SELECTs verknüpfen `LEFT JOIN permission_grant_requests pgr ON q.permission_grant_request_id = pgr.id` (`permission_grant_status`).
  * Erweiterung `App\Repositories\PermissionGrantRequestRepository`:
    * `revokePendingById(int $id, DateTimeImmutable $nowUtc, ?string $comment = null): bool` (atomares `WHERE id = :id AND status = 'pending'`).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Erweiterung `App\Services\IrmServiceAnkerConnectorService`:**
  * `listAvailableTargets()` und `validateTargetOrFail()` nehmen privilegierte/4AP-Rollen vollständig auf (`requires_dual_control: bool`, `[4AP]`-Kennzeichnung); `runSelfTest()` prüft auch 4AP-Ziele und weist deren Anzahl aus.
  * `executeRoleAction()`:
    * **`GRANT` einer 4AP-Rolle:** 1:1-IRM-Rollen-Konfliktprüfung + DemoMode-Check; besitzt der Benutzer die Rolle bereits (`$user->roleId === $targetRole->id`), schließt der Auftrag idempotent sofort als `completed`/`active` ab; andernfalls wird ein bestehender offener `PermissionGrantRequest` (`ROLE_ASSIGNMENT`) wiederverwendet oder neu angelegt (`requestedByUserId = $item->requestedByUserId ?? $user->id`) und `status = 'awaiting_approval'` inkl. `permission_grant_request_id` zurückgegeben.
    * **`GRANT` einer regulären Rolle auf bereits privilegiertes Konto:** Weiterhin strikt fail-closed gesperrt (`exec_privileged_account_blocked`).
    * **`REVOKE` (inkl. 4AP-Rollen):** Storniert zunächst etwaige offene `PermissionGrantRequest`s (`status = 'revoked'`) und wartende `awaiting_approval`-`GRANT`-Jobs; hält der Benutzer die Rolle noch aktiv, erfolgt der sofortige Entzug unter strikter Wahrung von `UserService::MIN_ACTIVE_ADMINS = 2` (Pre- & In-TX-Post-Check), `DemoMode::assertDemoAccountMutable()`, Fallback auf verbleibende nicht-privilegierte IRM-Rolle bzw. `'requester'` und SA-M02-Stellvertreter-Deaktivierung.
  * **Neu `syncMissingCatalogEntitlements()`:** System-Admin-exklusiver, atomarer und idempotenter 1-Klick-Katalog-Sync für alle RBAC-Rollen (inkl. 4AP mit Risiko `critical`), aktive Service-Center (`agent`/`lead`) und aktive Benutzergruppen am gebundenen ServiceAnker-CI inkl. Audit-Log (`irm_internal_catalog_synced`).
* **Erweiterung `App\Services\IrmProvisioningService`:**
  * Verarbeitet `awaiting_approval`-Rückgaben des internen Konnektors atomar: verknüpft `permission_grant_request_id`, setzt Queue auf `IrmQueueStatus::AWAITING_APPROVAL`, belässt `irm_user_entitlements` auf `PENDING_PROVISIONING`, protokolliert `irm_provisioning_awaiting_approval` und zählt `awaiting_approval` im Batch-Ergebnis.
  * Sperrt in `convertFailedJobToManual()` die manuelle Überführung abgelehnter/stornierter 4AP-Aufträge sowie von Aufträgen mit abweichendem Entitlement-Status.
* **Erweiterung `App\Services\RoleService` (`decidePermissionGrant()`):**
  * Synchronisiert atomar in derselben Entscheidungstransaktion alle über `permission_grant_request_id` verknüpften `awaiting_approval`-Queue-Einträge und deren `irm_user_entitlements`:
    * `APPROVED` → Queue `completed`, Entitlement `active` + Audit-Log `irm_provisioning_completed_via_dual_control`.
    * `REJECTED` → Queue `failed` (mit Ablehnungsgrund), Entitlement `revoked` + Audit-Log `irm_provisioning_rejected_via_dual_control`.
* **Erweiterung `App\Services\IrmService` & `App\Services\ImportExport\IrmImportExportHandler`:**
  * Übergibt `requestedByUserId` beim Einreihen von Provisioning-Aufträgen über alle JML-, Antrags- und Review-Pfade.
  * Erzwingt `isSystemAdmin()` beim Hinzufügen oder Entfernen von 4AP-ServiceAnker-Berechtigungen in Stellen-Sollkonzepten (`syncPositionEntitlements()`, `captureSollEntitlementInCampaign()` für Stellen, `requestPositionEntitlement()`).
  * Akzeptiert valide 4AP-Rollenziele für Systemadministratoren in Katalog-CRUD und CSV-Import.

---

## 6. Controller, Views & API-Endpunkte

* **Neue Route (`app/Config/routes.php`):**
  * `POST /irm/entitlements/connectors/sync-serviceanker-catalog` (`ProvisioningConnectorController::syncServiceAnkerCatalog`, Middleware `can:irm.admin,irm.entitlements.manage`, `module:irm`, im Controller fail-closed auf `role_slug === 'admin'` und `!isReadOnlyRevisor()` geprüft).
* **Angepasste Views & Controller:**
  * `views/irm/provisioning_connectors.php` & `views/irm/entitlements_index.php`: 1-Klick-Button *„Fehlende ServiceAnker-Berechtigungen übernehmen“* (nur System-Admin bei gebundenem CI) sowie `[4AP]`-Kennzeichnung im Ziel-Dropdown.
  * `views/irm/queue_index.php`: Status-Badge *„Wartet auf 4-Augen-Freigabe“* mit Direktlink zu `/admin/roles` (inkl. Grant-Request-Referenz `#ID`) und Sperre von Retry/Manuell-Fallback bei abgelehnten 4AP-Jobs.
  * `views/irm/positions_show.php` & `PositionController::show()`: `[4AP]`-Kennzeichnung und Schreibschutz (deaktivierte Checkbox + Erhalt bestehender Auswahl) für Nicht-System-Admins im Stellen-Sollkonzept.
  * `views/admin/roles.php`: Anzeige der Antragsbegründung (`$grant->reason`) in der offenen 4AP-Tabelle, damit IRM-ausgelöste Rollenzuweisungen sofort als solche erkennbar sind.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & 4AP-Durchsetzung:** 4AP-Rollen werden bei `GRANT` niemals direkt zugewiesen; `RoleService::decidePermissionGrant()` erzwingt zwingend `reviewerUserId !== requestedByUserId && reviewerUserId !== targetUserId` sowie `$reviewer->isSystemAdmin()`.
- [x] **Stellen-Sollkonzept- & Katalog-Sync-Grenze:** Nur echte Systemadministratoren (`role_slug === 'admin'`, niemals `base_role === 'admin'`) dürfen 4AP-ServiceAnker-Berechtigungen in Stellen-Sollkonzepte aufnehmen/entfernen oder den 1-Klick-Katalog-Sync auslösen.
- [x] **Kein Post-Leaver-Promote (Auto-Cancel):** Ein `REVOKE` widerruft offene verknüpfte `PermissionGrantRequest`s atomar (`status = 'revoked'`), sodass spätere Klicks in `/admin/roles` fehlgehen.
- [x] **Schutz bestehender privilegierter Konten & Admin-Mindestbestand:** Reguläre Rollen-`GRANT`s stufen bestehende privilegierte Konten niemals herab; `REVOKE` prüft `UserService::MIN_ACTIVE_ADMINS = 2` sowohl vor als auch innerhalb der Transaktion nach `updateUserRole()`.
- [x] **XSS, CSRF, Open-Redirect & GUI-Richtlinien:** Strikte `return_to`-Allowlist, `e()`/`_e()`/`safe_href()`, keine Inline-Skripte/-Styles, 100 % DE/EN-i18n-Parität, informelle „Du“-Ansprache.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen und geänderten PHP-Klassen.
- [x] Multi-DBMS-Migration `105` synchron in `database/migrations/`, `mysql/`, `pgsql/` und `sqlsrv/`.
- [x] Aktualisierte & neue Unit-Tests (`tests/Unit/IrmInternalServiceAnkerConnectorTest.php` [131 Assertions] & `tests/Unit/IrmDualControlBridgeTest.php` [104 Assertions]) für alle Kern- und Grenzfälle (4AP-Grant → `awaiting_approval`, Idempotenz für Bestands-Admins, Deduplizierung bestehender Pending-Grants, Erstaugen-/Begünstigten-Sperre & Fallback, `APPROVED`/`REJECTED`-Sync in `RoleService::decidePermissionGrant()`, sofortiger 4AP-`REVOKE` mit `MIN_ACTIVE_ADMINS` + Auto-Stornierung offener Anträge, regulärer `GRANT` auf privilegiertes Konto weiterhin geblockt, Position-Blueprint-Guard für Nicht-Admins, 1-Klick-Katalog-Sync idempotent & Admin-only).
- [x] Vollständige Dokumentation (`TECHNICAL_DOCUMENTATION.md`, `ADMIN_MANUAL.md`, Modulhandbücher DE/EN, `roadmap.md`, `FolderTree.md`, `CHANGELOG.md`) und `php bin/verify_docs.php` (`Alle 15 Prüfungen bestanden!`) + `php bin/test.php` (`Fehlgeschlagen: 0`).
