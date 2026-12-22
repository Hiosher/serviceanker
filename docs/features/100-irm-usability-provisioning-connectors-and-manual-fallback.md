# [F-100] IRM-Ergonomie, Anwendungs-Provisionierungs-Konnektoren (Webhooks), Vorlagen-Bearbeitung & Manueller Queue-Fallback

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Service Request Management, Service Configuration Management (CMDB), Continual Improvement
* **Verwandte Features:** [`F-011`](011-webhook-event-automation.md), [`F-014`](014-identity-and-rights-management-irm.md), [`F-041`](041-unified-modal-and-toast-system.md), [`F-073`](073-demo-mode-and-public-portal.md), [`F-074`](074-internationalization-and-multilingual-support.md), [`F-094`](094-process-excellence-revisor-hub-scaling-and-gui-polish.md), [`F-099`](099-admin-navigation-and-settings-restructuring.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im produktiven Einsatz des Identity & Rights Management (IRM) zeigten sich sechs praxisrelevante Verbesserungs- und Erweiterungsbedarfe:
1. **Ungefilterte CI-Liste im Antragsformular (`/irm/request`):** Antragsteller sehen sämtliche CMDB-Inventarobjekte – auch Hardware oder Anwendungen ohne definierte Berechtigungen –, was die Auswahl unnötig erschwert.
2. **Sollkonzept-Pflege an organisatorischen Stellen (`/irm/positions/{id}`):** Bei vielen Anwendungen ist die Checkbox-Liste unübersichtlich, da kein Filter nach Anwendung existiert; zudem fehlten ein verpflichtender Änderungskommentar sowie eine direkt sichtbare Änderungshistorie für Revisoren und Administratoren.
3. **Fehlende Pflege & Ausführung von Anwendungs-Provisionierungs-Webhooks:** Der Provisionierungsweg `IrmProvisioningType::WEBHOOK` existierte bislang nur als Enum-Wert ohne Konnektor-Konfiguration und ohne echte HTTP-Ausführung im `IrmProvisioningService`. Eine zentrale, sicherheitsgehärtete Pflege von Zielsystem-Schnittstellen im IRM (Option A: eigener Tab unter `/irm/entitlements/connectors` mit Read-only-Sicht & Direktlink an der CMDB-CI-Detailseite sowie Querverweis in `/admin/webhooks`) fehlte.
4. **Nicht editierbare Zielsystem-Import-Vorlagen (`/irm/actual-entitlements/templates`):** Route, Controller und Service zum Aktualisieren (`POST /irm/actual-entitlements/templates/{id}`) waren vorhanden, aber in der UI nur Löschen und Neuanlage angebunden.
5. **Defekte Sammelauswahl bei Soll-Soll-Rezertifizierungen (`/irm/certification/{id}`):** Das Sammelaktions-Formular (`#irm-bulk-decide-form` / `#irm-bulk-select-all`) war in `views/irm/certification_show.php` doppelt gerendert und `public/assets/js/app.js` lud `irm.js` nicht für `[data-irm-bulk-form]`, sodass beide Checkboxen im Soll-Soll-Abgleich wirkungslos blieben.
6. **Fehlender manueller Eskalationspfad & Ticket-Verlinkung in `/irm/queue`:** Fehlgeschlagene automatische Provisionierungsaufträge ließen sich nur erneut versuchen, nicht aber revisionssicher in einen manuellen Auftrag an den Berechtigungsmanager überführen; zudem waren erzeugte manuelle Tickets weder bei direkten manuellen Jobs noch bei eskalierten Jobs direkt am Queue-Eintrag verlinkt.

### User Stories
* **Als Mitarbeiter (Requester)** möchte ich unter `/irm/request` ausschließlich Anwendungen/CIs sehen, denen mindestens eine aktive Berechtigung zugeordnet ist.
* **Als IRM-Administrator** möchte ich das Sollkonzept einer Stelle nach Anwendung filtern, jede Änderung mit einem Pflichtkommentar begründen und die Änderungshistorie inkl. Deltas direkt einsehen.
* **Als IRM-Administrator** möchte ich unter `/irm/entitlements/connectors` Provisionierungs-Webhooks für Anwendungen (1:1 je CI oder global als Middleware) inkl. Authentifizierung, verschlüsseltem Secret, SSRF-Schutz und Verbindungstest pflegen und auf der CI-Detailseite sowie in `/admin/webhooks` direkt wiederfinden.
* **Als Fachverantwortlicher / IRM-Bearbeiter** möchte ich bestehende Zielsystem-Import-Vorlagen unter `/irm/actual-entitlements/templates` nachträglich bearbeiten können.
* **Als Rezertifizierungs-Prüfer** möchte ich in Soll-Soll- und Soll-Ist-Kampagnen über eine einzige, funktionsfähige Checkbox alle prüfbaren Einträge markieren und gebündelt entscheiden.
* **Als Berechtigungsmanager / IRM-Bearbeiter** möchte ich fehlgeschlagene automatische Provisionierungsaufträge in `/irm/queue` in einen manuellen Ticket-Auftrag überführen und das erzeugte Ticket bei allen manuellen Aufträgen direkt verlinkt sehen.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Permission-Slugs benötigt; sämtliche neuen Endpunkte nutzen die bestehenden IRM- und Webhook-Berechtigungen konsistent und fail-closed (inkl. striktem Read-Only-Schutz für Revisoren):

| Rolle | Berechtigung / Sichtbarkeit | Betroffene Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf Anwendungs-Provisionierungs-Konnektoren, Sollkonzept-Pflege, Vorlagen-Bearbeitung, Queue-Fallback | `irm.admin`, `webhook.manage`, `irm.entitlements.manage`, `irm.positions.manage`, `irm.target_systems.import`, `irm.fulfillment.process` |
| **Teamlead** | Lesezugriff auf Provisionierungs-Konnektoren (ohne Secrets), Pflege von Import-Vorlagen, Rezertifizierung | `irm.ci.manage_entitlements`, `irm.target_systems.import`, `irm.certification.review` |
| **Agent** | Überführung fehlgeschlagener Queue-Jobs in manuelle Aufträge, Ticket-Verlinkung | `irm.fulfillment.process` |
| **Approver** | Sammelentscheidung in eigenen Rezertifizierungs-Kampagnen | `irm.certification.review` |
| **Requester** | Gefilterte CI-Auswahl im Berechtigungsantrag | `irm.catalog.request` |
| **Revisor** | Strikt schreibgeschützt (`is_revisor()`): Einsicht in Konnektoren (ohne Secrets), Sollkonzept-Änderungshistorie, Queue-Tickets | `irm.audit.view`, `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Neue portierbare Migration `088_irm_provisioning_connectors_and_queue_tickets.sql` synchron für MySQL/MariaDB (`database/migrations/` & `database/migrations/mysql/`), PostgreSQL (`database/migrations/pgsql/`) und Microsoft SQL Server (`database/migrations/sqlsrv/`):

1. **Neue Tabelle `irm_provisioning_connectors`:**
   * `id`, `name`, `ci_id` (nullable FK → `configuration_items(id)`), `target_url`, `http_method` (`POST`/`PUT`/`PATCH`), `auth_type` (`none`/`bearer`/`api_key_header`/`hmac_sha256`), `auth_header_name`, `auth_secret_encrypted` (`TEXT NULL`), `timeout_seconds` (Default `10`), `is_active`, `last_tested_at`, `last_test_status`, `last_test_message`, `created_at`, `updated_at`.
2. **Erweiterung `irm_entitlements`:**
   * `provisioning_connector_id` (nullable FK → `irm_provisioning_connectors(id)`, `ON DELETE SET NULL` bzw. `NO ACTION` unter SQL Server).
3. **Erweiterung `irm_provisioning_queue`:**
   * `manual_ticket_id` (nullable FK → `tickets(id)`, `ON DELETE SET NULL` bzw. `NO ACTION` unter SQL Server) inkl. Index `idx_prov_queue_manual_ticket`.
4. **Live-Migration (`DatabaseMigrationService::TRANSFER_ORDER`):**
   * `irm_provisioning_connectors` unmittelbar vor `irm_entitlements` eingereiht (`irm_provisioning_queue` liegt bereits nach `tickets`).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3**:

* **Backed Enum (`App\Enums\*`):**
  * `App\Enums\IrmConnectorAuthType` (`NONE`, `BEARER`, `API_KEY_HEADER`, `HMAC_SHA256`) mit i18n-Labels.
* **Models (`App\Models\*`):**
  * `App\Models\IrmProvisioningConnector` (readonly; kennzeichnet `hasSecret` ohne Klartext-Secret im Modell).
  * Erweiterung `App\Models\IrmEntitlement` (`provisioningConnectorId`, `provisioningConnectorName`).
  * Erweiterung `App\Models\IrmProvisioningQueueItem` (`provisioningConnectorId`, `manualTicketId`, `manualTicketNumber`, `manualTicketStatus`, `accessManagerPositionId`).
* **DTOs (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\CreateIrmProvisioningConnectorDto`
  * `App\DTOs\UpdateIrmProvisioningConnectorDto`
  * Erweiterung `CreateIrmEntitlementDto` / `UpdateIrmEntitlementDto` um optionales `provisioningConnectorId`.
* **Repositories (`App\Repositories\*`):**
  * `App\Repositories\IrmProvisioningConnectorRepository` (CRUD, Toggle, Teststatus, CI-Zuordnung `findActiveForCi()`, `findForCiDisplay()`).
  * Erweiterung `App\Repositories\IrmRepository` (Join auf `irm_provisioning_connectors` und `tickets`, `linkManualTicketToQueueItem()`, Auflösung `access_manager_position_id`).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Neuer Service (`App\Services\IrmProvisioningConnectorService`):**
  * CRUD, Toggle und Live-Verbindungstest (`testConnector()`) für Anwendungs-Provisionierungs-Konnektoren.
  * Verschlüsselung von Secrets über `Crypto::encrypt()`, striktes Fail-Closed-Entschlüsseln (`Crypto::decrypt()`, kein Fallback auf Klartext), SSRF-Prüfung über `UrlSafetyValidator::assertSafeOutgoingUrl()` + `applyCurlOptions()` + `execCurlBounded()`, sowie **Anti-Credential-Rebinding** (bei Änderung von `target_url` darf ein zuvor gespeichertes Secret nicht stillschweigend übernommen werden).
  * Atomare Audit-Log-Einträge (`irm_provisioning_connector_created`, `irm_provisioning_connector_updated`, `irm_provisioning_connector_toggled`, `irm_provisioning_connector_deleted`, `irm_provisioning_connector_tested`).
* **Erweiterte Services:**
  * `App\Services\IrmService::syncPositionEntitlements()`: Pflichtkommentar (mind. 5 Zeichen, max. 1000 Zeichen), Delta-Ermittlung (`added_entitlement_ids`/`removed_entitlement_ids` inkl. sprechender Labels) und atomares Audit-Logging (`irm_sollkonzept_updated`).
  * `App\Services\IrmProvisioningService`:
    * Echte Webhook-Ausführung für `IrmProvisioningType::WEBHOOK` über aufgelösten Konnektor (`provisioningConnectorId` oder aktiver Konnektor des CI) via `IrmProvisioningConnectorService::dispatchProvisioningRequest()` (SSRF- & TLS-gehärtet).
    * Direkte Verknüpfung des erzeugten manuellen Tickets (`manual_ticket_id`) in `processManualTicketProvisioning()` inkl. Fallback auf aktive Stelleninhaber von `ci.access_manager_position_id`.
    * Neue atomare Methode `convertFailedJobToManual(int $queueId, int $actorUserId, string $ipAddress, string $userAgent)` für fehlgeschlagene automatische Jobs inkl. Fehlerkontext im Ticket, `manual_ticket_id`-Verlinkung, Status-Abschluss und Audit-Log (`irm_provisioning_converted_manual`).

---

## 6. Controller, Views & API-Endpunkte

* **Neue Routen & Controller (`App\Controllers\Irm\ProvisioningConnectorController`):**
  * `GET /irm/entitlements/connectors` (`can:irm.admin,irm.entitlements.manage,irm.ci.manage_entitlements,webhook.manage,irm.audit.view`, `module:irm`)
  * `POST /irm/entitlements/connectors` (`can:irm.admin,webhook.manage`, `module:irm`)
  * `POST /irm/entitlements/connectors/{id}` (`can:irm.admin,webhook.manage`, `module:irm`)
  * `POST /irm/entitlements/connectors/{id}/toggle` (`can:irm.admin,webhook.manage`, `module:irm`)
  * `POST /irm/entitlements/connectors/{id}/test` (`can:irm.admin,webhook.manage`, `module:irm`)
  * `POST /irm/entitlements/connectors/{id}/delete` (`can:irm.admin,webhook.manage`, `module:irm`)
* **Neue Queue-Route (`ProvisioningQueueController`):**
  * `POST /irm/queue/{id}/convert-manual` (`can:irm.fulfillment.process`, `module:irm`)
* **Aktualisierte Controller & Views:**
  * `AccessRequestController::index()` & `views/irm/request_index.php`: Nur CIs mit mindestens einer aktiven Berechtigung anzeigen.
  * `PositionController::show()` / `syncEntitlements()` & `views/irm/positions_show.php`: Clientseitiger Anwendungsfilter, Live-Zähler, Pflichtkommentar-Feld und Änderungshistorie aus `audit_logs`.
  * `EntitlementController` & `views/irm/entitlements_index.php`: Tab-Navigation (`Berechtigungen` ↔ `Provisionierungs-Schnittstellen`), Konnektor-Auswahlfeld sowie Bearbeiten-Modal für Berechtigungen.
  * `views/irm/provisioning_connectors.php`: Verwaltung & Testen von Anwendungs-Provisionierungs-Konnektoren (inkl. Edit-Modal).
  * `CmdbController::show()` & `views/cmdb/show.php`: Read-only Anzeige zugeordneter IRM-Provisionierungs-Konnektoren inkl. Direktlink nach `/irm/entitlements/connectors?ci_id=...`.
  * `views/admin/webhooks.php`: Querverweis-Button in der Toolbar auf `/irm/entitlements/connectors` bei aktivem IRM-Modul.
  * `views/irm/actual_entitlements_templates.php`: Bearbeiten-Button + Modal für bestehende Import-Vorlagen inkl. Beschreibung.
  * `views/irm/certification_show.php` & `public/assets/js/app.js`: Entfernung des duplizierten Bulk-Forms und Ergänzung von `[data-irm-bulk-form]` (sowie neuer IRM-DOM-Marker) im JS-Loader.
  * `views/irm/queue_index.php`: Spalte/Anzeige verlinkter manueller Tickets (`IRM#...`) sowie Button *„In manuellen Auftrag überführen“* bei fehlgeschlagenen automatischen Jobs.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Keine `user_id = 1`-/`ADMIN`-Fallbacks; alle neuen Schreibrouten prüfen `AuthMiddleware` + `can:*` + `module:irm` + `!Session::isReadOnlyRevisor()`; Konnektor-Secrets sind niemals für reine Lese-/CMDB-Ansichten sichtbar.
- [x] **Demo-Modus:** `/irm/entitlements/connectors` wird in `DemoMode::READ_ONLY_INTEGRATION_PREFIXES` geschützt; ausgehende Konnektor-Aufrufe laufen über `UrlSafetyValidator`, der `DemoMode::assertOutboundAllowed()` erzwingt.
- [x] **SSRF, TLS, Secrets & Anti-Credential-Rebinding:** Ausgehende Webhook-Requests und Verbindungstests nutzen zwingend `UrlSafetyValidator` (`assertSafeOutgoingUrl()` mit `requireDnsResolution: true` auf Live-Pfaden, `applyCurlOptions()`, `execCurlBounded()`). Auth-Secrets werden per `Crypto::encrypt()` verschlüsselt, strikt fail-closed entschlüsselt und bei Änderung von `target_url` nicht übernommen (Anti-Credential-Rebinding). Header-Namen werden gegen CRLF-/NUL-Injection validiert.
- [x] **XSS, CSP & GUI-Richtlinien:** Keine Inline-Skripte/-Styles, alle Ausgaben via `e()`/`_e()`, Links via `safe_href()`, keine `#hex`-Farben außerhalb `:root`, 100 % DE/EN-i18n-Parität.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen und geänderten PHP-Klassen.
- [x] Multi-DBMS-Migration `088` synchron in `database/migrations/`, `mysql/`, `pgsql/`, `sqlsrv/` sowie `DatabaseMigrationService::TRANSFER_ORDER`.
- [x] Alle 6 Punkte (CI-Filter `/irm/request`, Sollkonzept-Filter + Pflichtkommentar + Historie `/irm/positions/{id}`, Anwendungs-Provisionierungs-Konnektoren + echte Webhook-Ausführung + CMDB/Webhook-Links, Editierbarkeit `/irm/actual-entitlements/templates`, Bulk-Checkbox-Fix `/irm/certification/{id}`, manueller Queue-Fallback + Ticket-Verlinkung `/irm/queue`) vollständig implementiert.
- [x] Dedizierte Unit-Tests unter `tests/Unit/IrmUsabilityAndConnectorsTest.php` sowie gesamte Testsuite (`php bin/test.php`) ohne Fehler.
- [x] Vollständige Dokumentation (Technik, Admin-/Benutzer-Handbücher DE/EN, Roadmap, FolderTree, Changelog) und `php bin/verify_docs.php` mit `Alle 14 Prüfungen bestanden!`.
