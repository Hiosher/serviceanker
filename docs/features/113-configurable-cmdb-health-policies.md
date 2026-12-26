# [F-113] Konfigurierbare CMDB Health & Policies (Regel-Baukasten, erweiterte Prüftypen & Echtzeit-Auswertung)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Configuration Management (SACM / CMDB), IT Asset Management (ITAM), Information Security Management, Continual Improvement
* **Verwandte Features:** [`F-043 (SACM – Baselines, Drift, Topologie & Health)`](043-service-configuration-management-sacm.md), [`F-014 (IRM – Stellen & Verantwortlichkeiten)`](014-identity-and-rights-management-irm.md), [`F-106 (CI-Berechtigungssystem-Klassifikation)`](106-irm-combined-certification-access-control-and-soll-capture.md), [`F-109 (Benutzerdefinierte CMDB-Gerätetypen)`](109-custom-cmdb-device-types.md), [`F-110 (Contract Health & Policies)`](110-contract-documents-and-health-policies.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Während im Vertragsmanagement (`/contracts/health`, `F-110`) Prüfregeln frei erstellt, bearbeitet, parametrisiert, deaktiviert und (für eigene Regeln) gelöscht werden können, waren die CMDB Health & Policies (`/cmdb/health`, `F-043`) bislang statisch:
1. **Keine Regel-Verwaltung in der WebGUI:** Die 4 Standardregeln ließen sich weder anpassen noch deaktivieren; eigene organisationsspezifische Prüfregeln (z. B. Pflicht-Inventarnummer für Endgeräte, Pflicht-Custom-Felder aus F-109-Vorlagen oder strengere Aktualitätsfristen für Server) waren nicht möglich.
2. **Alt-Fehler und fehlende Datenqualitäts-Abgrenzung:** Die bisherige Standardregel `RULE_CONTRACT` filterte auf den nicht existenten Typ `'hardware'` und griff damit bei keinem Standard-CI. Zudem wurden ausgemusterte CIs (`decommissioned`) nicht generell ausgeschlossen, Verstöße deaktivierter Regeln nicht bereinigt, Schweregrade alphabetisch statt semantisch sortiert und bei `lifecycle_stale` nur `lastDiscoverySyncAt ?? updatedAt` statt des jüngsten Zeitstempels (inkl. `lastSyncedAt`) geprüft.
3. **Lesezugriff & Echtzeit-Aktualität:** Der Zugriff auf `/cmdb/health` war bislang vollständig auf `cmdb.policy_manage` (nur `admin`) beschränkt, und Verstöße wurden nur über den manuellen Audit-Button oder den Cronjob aktualisiert.

### User Stories
* **Als CMDB-Admin / Teamlead / Asset Manager** möchte ich bestehende CMDB-Prüfregeln bearbeiten (Name, Beschreibung, Schweregrad, CI-Typ-Mehrfachauswahl, CI-Status-Filter, Parameter), vorübergehend deaktivieren sowie eigene Prüfregeln neu anlegen und wieder löschen können.
* **Als CMDB-Verantwortlicher** möchte ich neben Owner-, Beziehungs-, Vertrags- und Aktualitätsprüfungen auch auf inaktive Verantwortliche (inkl. unbesetzter organisatorischer Stellen), fehlende Stamm- oder Custom-Vorlagenfelder, fehlende Baselines, offene Drifts, ungeklärte Zugriffskontrolle sowie exponierte/hochkritische CIs ohne Mindest-Absicherung prüfen können.
* **Als Agent / Revisor** möchte ich das CMDB-Health-Cockpit (`/cmdb/health`) mit meiner regulären Leseberechtigung (`cmdb.view`) einsehen und nach Schweregrad, Regel und CI-Typ filtern können, ohne Regeln verändern zu dürfen.
* **Als Betreiber** möchte ich, dass Regeländerungen sofort wirksam sind, Einzel-Änderungen an CIs unmittelbar neu bewertet werden und ausgemusterte CIs (`decommissioned`) keine offenen Verstöße mehr erzeugen.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Geänderte / Genutzte Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: `/cmdb/health` einsehen, Audit ausführen, Regeln anlegen/bearbeiten/aktivieren/deaktivieren/löschen. | `cmdb.view`, `cmdb.policy_manage` |
| **Teamlead** | Vollzugriff auf CMDB Health & Policies (wie `contract.policy_manage`): `/cmdb/health` einsehen, Audit ausführen & Regeln verwalten. | `cmdb.view`, `cmdb.policy_manage` *(neu standardmäßig zugewiesen)* |
| **Asset Manager** | Vollzugriff auf CMDB Health & Policies (wie `contract.policy_manage`): `/cmdb/health` einsehen, Audit ausführen & Regeln verwalten. | `cmdb.view`, `cmdb.policy_manage` *(neu standardmäßig zugewiesen)* |
| **Agent** | Lesezugriff auf `/cmdb/health` (KPIs, Regeln, gefilterte Verstöße, Direktlink zur Behebung bei `cmdb.manage`/`ticket.work`); keine Regel-Änderung oder Audit-Ausführung. | `cmdb.view` |
| **Approver** | Lesezugriff auf `/cmdb/health` (über `cmdb.view`). | `cmdb.view` |
| **Requester** | Kein Zugriff auf CMDB Health & Policies. | – |
| **Revisor** | Revisionssicherer Lesezugriff auf `/cmdb/health` (über `cmdb.view`) sowie Audit-Trail; alle Schreib- und Audit-Start-Aktionen blockiert. | `cmdb.view` |

---

## 3. Datenbank-Design & Migrationen

Multi-DBMS-Migration `database/migrations/095_extend_cmdb_health_policies.sql` (synchron unter `mysql/`, `pgsql/`, `sqlsrv/`):

1. **Schema-Erweiterung `ci_policy_rules`:**
   - `code`: erweitert auf `VARCHAR(64)` (analog `contract_policy_rules`).
   - `filter_ci_type`: erweitert auf `TEXT NULL` (`NVARCHAR(MAX) NULL` in SQL Server) zur Speicherung portabler JSON-Arrays für Mehrfach-CI-Typ-Filter (z. B. `["server","workstation","network"]`; rückwärtskompatibel zu Einzelstrings).
   - `filter_ci_status`: neu `VARCHAR(32) NULL DEFAULT NULL` (`NULL` = alle aktiven Status außer `decommissioned`, sonst `operational`, `degraded` oder `maintenance`).
   - `is_system`: neu `TINYINT(1)` / `SMALLINT` / `TINYINT` `NOT NULL DEFAULT 0` (schützt vorinstallierte Standardregeln vor Löschung).
   - `updated_at`: neu `TIMESTAMP` / `DATETIME2` `NOT NULL DEFAULT CURRENT_TIMESTAMP`.
2. **Schema-Erweiterung `ci_policy_violations`:**
   - `violation_message`: erweitert auf `VARCHAR(500)` (`NVARCHAR(500)` in SQL Server) für mehrsprachige, parametrisierte Verstoßmeldungen.
3. **Bestandsdaten-Bereinigung & Standard-Systemregeln:**
   - Bestehende 4 Standardregeln (`RULE_OWNER`, `RULE_RELATION`, `RULE_CONTRACT`, `RULE_STALE`) erhalten `is_system = 1`.
   - Alt-Bug-Korrektur für `RULE_CONTRACT`: `filter_ci_type = 'hardware'` wird idempotent auf `'["server","workstation","network"]'` und `filter_ci_status = 'operational'` umgestellt.
   - 6 neue geschützte Standardregeln (`is_system = 1`, initial **`is_active = 0`** zur Vermeidung ungefragter Meldungsflut in Bestands-CMDBs):
     - `RULE_INACTIVE_OWNER` (`inactive_owner`, `critical`)
     - `RULE_MISSING_ASSET_TAG` (`missing_field`, `info`, Filter `["server","workstation","network"]`, `{"field_key":"core:asset_tag"}`)
     - `RULE_MISSING_BASELINE` (`missing_baseline`, `warning`)
     - `RULE_OPEN_DRIFT` (`open_drift`, `warning`, `{"max_days":0}`)
     - `RULE_UNKNOWN_ACCESS_CONTROL` (`unknown_access_control`, `warning`)
     - `RULE_EXPOSED_CRITICAL` (`exposed_critical_ci`, `critical`, `{"min_criticality":"high","network_exposures":["internet_exposed","dmz"],"required_safeguards":["owner","baseline","access_control_classified"]}`)
4. **RBAC-Migration:**
   - Idempotente Zuweisung von `cmdb.policy_manage` an die Rollen `teamlead` und `asset_manager` (zusätzlich zu `admin`).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Backed Enums (`App\Enums\*`):**
  * `CiPolicyRuleType` erweitert auf 10 Fälle:
    - `MISSING_OWNER` (`missing_owner`)
    - `MISSING_RELATIONSHIP` (`missing_relationship`)
    - `UNLINKED_CONTRACT` (`unlinked_contract`)
    - `LIFECYCLE_STALE` (`lifecycle_stale`, `parameterMode() = 'days'`, `defaultDays() = 180`, min `1`)
    - `INACTIVE_OWNER` (`inactive_owner`)
    - `MISSING_FIELD` (`missing_field`, `parameterMode() = 'field'`)
    - `MISSING_BASELINE` (`missing_baseline`)
    - `OPEN_DRIFT` (`open_drift`, `parameterMode() = 'days'`, `defaultDays() = 0`, min `0`)
    - `UNKNOWN_ACCESS_CONTROL` (`unknown_access_control`)
    - `EXPOSED_CRITICAL_CI` (`exposed_critical_ci`, `parameterMode() = 'exposure_safeguards'`)
  * Mit Helfern `label()`, `description()`, `parameterMode()`, `defaultDays()`.
* **Models (`App\Models\*`):**
  * `CiPolicyRule` erweitert um `array $filterCiTypes` (mit rückwärtskompatibler Getter-/Konstruktor-Unterstützung für `filterCiType`), `?CiStatus $filterCiStatus`, `bool $isSystem`, `DateTimeImmutable $updatedAt` sowie typisierte Parameter-Helfer (`getParameterInt()`, `getParameterString()`, `getParameterStringList()`, `matchesCiType()`, `matchesCiStatus()`).
* **DTOs (`App\DTOs\*`, `readonly class`):**
  * `SaveCiPolicyRuleDto`: Typisierte Übergabe für Anlegen & Bearbeiten von CMDB-Policy-Regeln (`id`, `code`, `name`, `description`, `severity`, `filterCiTypes`, `filterCiStatus`, `ruleType`, `parameters`, `isActive`).
* **Repositories (`App\Repositories\*`):**
  * `CiPolicyRepository`: Vollständiges Regel-CRUD (`insertRule`, `updateRule`, `toggleRule`, `deleteRule` mit `is_system = 0`-Schutz, `findRuleByCode`), `resolveAllForRule`, `resolveViolationsForInactiveRules`, Filter `AND r.is_active = 1` + semantische Schweregrad-Sortierung (`critical` > `warning` > `info`) in allen Abfragen, optionaler `ciType`-Filter in `getViolations()`, gezielte Query-Helfer für Baselines, offene Drifts, aktive Verträge, inaktive Benutzer/Stellen sowie Bereinigung bei Custom-CI-Typ-Löschung (`removeCiTypeFromRules`).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Service (`App\Services\CiPolicyEvaluationService`):**
  * **Auswertung:** `evaluateAllRules()`, `evaluateCiById(int $ciId)`, `evaluateCisByIds(array $ciIds)` und `evaluateSingleRule(CiPolicyRule $rule)`.
  * **Ausgemusterte CIs:** `CiStatus::DECOMMISSIONED` wird stets ausgeschlossen; bestehende offene Verstöße werden sofort geschlossen.
  * **Aktualitätsprüfung (`lifecycle_stale`):** Berücksichtigt das jüngste Datum aus `updatedAt`, `lastDiscoverySyncAt` und `lastSyncedAt`.
  * **Inaktive Verantwortliche (`inactive_owner`):** Prüft direkt zugewiesene Benutzer (`owner_id`, `business_owner_id`, `access_manager_id`) auf fehlende/inaktive Konten **sowie** zugewiesene organisatorische Stellen (`business_owner_position_id`, `technical_owner_position_id`, `access_manager_position_id`) auf fehlende aktive Stellenbesetzung (`user_positions` + `users.is_active = 1`).
  * **Pflichtfeld-Prüfung (`missing_field`):** Unterstützt Stammfelder (`core:location`, `core:ip_address`, `core:asset_tag`, `core:business_owner`, `core:technical_owner`, `core:access_manager`, `core:discovery_source`) sowie beliebige JSON-Attribute (`attr:<key>`).
  * **Exponierte/kritische CIs (`exposed_critical_ci`):** Prüft `securityCriticality >= min_criticality` UND (falls gewählt) `networkExposure IN network_exposures` gegen die gewählten Mindest-Absicherungen (`owner`, `baseline`, `access_control_classified`, `active_contract`).
  * **Regel-CRUD:** `createRule()`, `updateRule()`, `toggleRule()`, `deleteRule()` mit strenger Validierung, Systemregel-Schutz (`code`/`ruleType` fix, nicht löschbar), atomarem Audit-Logging (`entity_type = 'ci_policy_rule'`) und anschließender Einzel-Regel-Auswertung nach `commit()`.
  * **Custom-CI-Typ-Bereinigung:** `handleDeletedCiType(string $typeKey, ?int $actorUserId)` entfernt gelöschte F-109-Typen aus Regel-Filtern und deaktiviert Regeln automatisch, die ausschließlich auf diesen Typ beschränkt waren (inkl. Auflösen ihrer Verstöße und Audit-Log).
* **Echtzeit-Hooks (nicht-blockierend nach Transaktions-Commit):**
  * `CmdbService`: `createCi*`, `updateCi*`, `updateCiStatus*`, `updateAccessControlStatus`, `createRelationship`, `deleteRelationship`, `deleteCustomTypeTemplate`.
  * `ContractService`: `linkAsset`, `unlinkAsset`, `updateContract` (bei Statuswechsel), `deleteContract` (für zuvor verknüpfte CIs).
  * `CiBaselineService`: `approveBaseline` (für enthaltene CIs).
  * `CiDriftDetectionService`: `checkDiscoveryDrift` / `resolveDrift`.
  * `CmdbDiscoveryService`: nach Einzel-CI-Ingest.
  * `CmdbImportExportHandler` & `ExternalCmdbSyncService`: gesammelte Auswertung betroffener CI-IDs am Laufende.

---

## 6. Controller, Views & Frontend

* **Web-Controller (`App\Controllers\SacmController`):**
  * `GET /cmdb/health` (`can:cmdb.view`, `module:cmdb`): Übergibt Regeln (aktiv & inaktiv), gefilterte Verstöße (`severity`, `rule_id`, `ci_type`), KPIs, alle verfügbaren CI-Typen (Standard + Custom), alle bekannten Vorlagen-Zusatzfelder und Enums an `views/cmdb/health.php`.
  * `POST /cmdb/health/run` (`can:cmdb.policy_manage`, `module:cmdb`): Gesamtaudit mit `actorUserId`, IP und User-Agent.
  * `POST /cmdb/health/rules` (`can:cmdb.policy_manage`, `module:cmdb`): Neue Regel anlegen.
  * `POST /cmdb/health/rules/{ruleId}` (`can:cmdb.policy_manage`, `module:cmdb`): Regel bearbeiten.
  * `POST /cmdb/health/rules/{ruleId}/toggle` (`can:cmdb.policy_manage`, `module:cmdb`): Regel aktivieren/deaktivieren.
  * `POST /cmdb/health/rules/{ruleId}/delete` (`can:cmdb.policy_manage`, `module:cmdb`): Eigene Regel löschen.
* **Navigation & Links:**
  * `NavigationService`, `views/cmdb/index.php`, `views/cmdb/baselines.php` und `views/cmdb/drifts.php` zeigen den Einstieg zu `/cmdb/health` ab `cmdb.view` (ohne Zähler-Badges).
* **View (`views/cmdb/health.php`) & ES6-Modul (`public/assets/js/modules/cmdb_health.js`):**
  * Filterleiste (Schweregrad, Regel, CI-Typ), Regel-Karten mit Metadaten-Badges & Aktionen (Bearbeiten, Aktivieren/Deaktivieren, Löschen), deklaratives Regel-Modal mit Mehrfach-CI-Typ-Auswahl, Status-Filter und regeltypabhängigen Parameter-Sektionen (`days`, `field` inkl. Custom-Key, `exposure_safeguards`). Strikte Einhaltung von `docs/gui_guidelines.md` (kein Inline-JS/CSS, Design-Tokens, DE/EN-i18n).

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Lese- und Schreibrouten sind klar getrennt (`can:cmdb.view` vs. `can:cmdb.policy_manage`, `module:cmdb`); alle POST-Handler prüfen `$actorUserId > 0` ohne `?: 1`-Fallback; Revisor-Read-Only-Schutz blockiert alle Änderungen und Audit-Ausführungen.
- [x] **Input-Validierung & XSS:** Strikte Validierung von Regelcode (`^[A-Z0-9_]{3,64}$`), CI-Typ-Slugs, Status, Schweregrad, Parametern und Custom-Attribut-Keys (`^[a-zA-Z0-9_.-]{1,100}$`); konsequentes Output-Escaping via `e()`.
- [x] **Multi-DBMS-Portabilität:** Keine Dialekt-Lock-ins, keine doppelten benannten PDO-Parameter, synchrone DDL-Migration für MySQL, PostgreSQL und MS SQL Server.
- [x] **Revisionssicherheit:** Alle Regel-Anlagen, Bearbeitungen, Umschaltungen, Löschungen, Typ-Bereinigungen und manuellen/Cron-Audits werden atomar im `AuditLogRepository` protokolliert.

---

## 8. Abnahmekriterien & Testfälle

- [x] Alle 10 Prüfregel-Typen (inkl. Multi-CI-Typ-Filter, CI-Status-Filter, `decommissioned`-Ausschluss, inaktive Benutzer & vakante Stellen, Stamm- & Custom-Felder, Baseline, Drift, Zugriffskontrolle, exponierte/kritische CIs) erkennen Verstöße präzise und schließen sie bei Behebung automatisch.
- [x] Regel-CRUD (Erstellen, Bearbeiten, Aktivieren/Deaktivieren, Löschen) inkl. `is_system`-Schutz, sofortiger Einzel-Auswertung, sofortiger Bereinigung deaktivierter Regeln und automatischer Bereinigung bei Custom-CI-Typ-Löschung funktioniert zuverlässig.
- [x] Echtzeit-Hooks (`evaluateCiById`) greifen bei CI-, Beziehungs-, Vertrags-, Baseline-, Drift- und Discovery-Änderungen.
- [x] DE/EN-i18n (100 % Parität) inkl. `DatabaseSeeder` und UI gemäß `docs/gui_guidelines.md`.
- [x] `php bin/verify_docs.php` (`Alle 15 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) laufen fehlerfrei durch.
