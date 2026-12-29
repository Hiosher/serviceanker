# [F-123] Enterprise-Skalierung Quick-Wins (Request-Cache, Aggregat-Queries, Kollisionsfreie Nummerierung, Heartbeat-, Session- & Worker-Optimierung)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Infrastructure & Platform Management, Availability Management, Capacity and Performance Management, Service Desk, Continual Improvement
* **Verwandte Features:** F-002, F-019, F-025, F-028, F-035, F-074, F-092, F-119, F-122

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Für den Einsatz von ServiceAnker in mittelgroßen bis großen Unternehmen (100–500+ gleichzeitig aktive Benutzer, zehntausende CMDB-Assets, parallele Störungswellen bei Großstörungen) wurden sechs unmittelbar wirksame Engpässe in der Laufzeit-, Datenbank-, Session- und Worker-Schicht identifiziert:

1. **Redundante Datenbankabfragen pro Request:** `ModuleManagementService` fragt Modul-Toggles einzeln je Modul ab (~15 `SELECT`s pro Sidebar-Aufruf), `LocaleService::getSettings()` lädt Spracheinstellungen je Request doppelt (`LocaleMiddleware` + `View::enrichLocaleData()`), und `NavigationService` bzw. `DashboardController` wiederholen Benutzer-, Rollen-, Service-Center-, 4AP- und Wiedervorlagen-Abfragen innerhalb desselben Requests.
2. **Full-Table-Loads im Dashboard:** `DashboardController::index()` zählt CMDB-CIs, ablaufende Verträge, Software-Lizenzwarnungen und ausstehende Modul-Anträge über `count(findAll())` statt schlanker SQL-Aggregatabfragen.
3. **Race Conditions bei der sequenziellen Nummernvergabe:** Bei gleichzeitiger Neuanlage von Tickets (`INC#`, `SRQ#`, `IRM#`), Changes (`CHG#`), Problems (`PRB#`) und Verträgen (`CTR-`) lesen parallele Transaktionen denselben Tages-/Jahreszähler ohne Retry-Strategie und kollidieren an der `UNIQUE`-Beschränkung (HTTP 500).
4. **Hohe Heartbeat- & Polling-Last:** Agent-Collision-Heartbeats (`collision.js`) und War-Room-Polling (`major_incidents.js`) laufen alle 10 Sekunden auch in inaktiven Hintergrund-Tabs weiter, halten das PHP-Session-Dateilock und lösen bei jedem einzelnen Heartbeat ein globales `DELETE FROM ticket_locks` aus.
5. **Unnötiges PHP-Session-Locking auf JSON-APIs & KI-Endpunkten:** Read-Only- und synchrone LLM-Endpunkte (`CollisionController`, `GlobalSearchController`, `SmartSearchApiController`, `TicketAiApiController`, `AppProcurementApiController`, `VulnerabilityApiController`) blockieren parallele Browser-Tabs desselben Benutzers für die gesamte Request-Dauer.
6. **Fehlende OPcache-Produktionskonfiguration & serieller Worker-Flaschenhals:** Im Docker-Image fehlt eine gehärtete `opcache.ini`, die Mail-Queue-Batchgröße ist fest auf 25 verdrahtet und schnelle vs. langlaufende periodische Worker-Jobs lassen sich nicht nach Profilen trennen.

### User Stories
* **Als Systemadministrator** möchte ich ServiceAnker ohne Ressourcenverschwendung mit hunderten gleichzeitigen Benutzern, OPcache im Docker-Image, konfigurierbarer Mail-Queue-Batchgröße und trennbaren Worker-Profilen (`fast`/`slow`) betreiben.
* **Als Bearbeiter (Agent / Teamlead)** möchte ich, dass mein Dashboard, parallele Browser-Tabs und Ticket-Erstellungen auch bei großen CMDB-Beständen und Störungswellen zuverlässig, schnell und ohne `Duplicate entry`-Fehler reagieren.

---

## 2. Rollen & Berechtigungen (RBAC)

Keine neuen Berechtigungs-Slugs; sämtliche bestehenden RBAC-, 4AP-, Mandanten- und Fail-Closed-Auth-Invarianten bleiben unverändert erhalten.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Unverändert (inkl. neuer Infrastruktur-/Worker-ENV-Optionen) | – |
| **Teamlead** | Unverändert (beschleunigte Navigation, Dashboard & Heartbeats) | – |
| **Agent** | Unverändert (beschleunigte Navigation, Heartbeats & parallele Tabs) | – |
| **Approver** | Unverändert | – |
| **Requester** | Unverändert (kollisionsfreie Ticket-Erstellung bei Störungswellen) | – |
| **Revisor** | Unverändert (Fail-Closed Live-DB-Sync vor `RevisorReadOnlyMiddleware` bleibt vollständig erhalten) | – |

---

## 3. Datenbank-Design & Migrationen

Es sind **keine neuen SQL-Migrationen** erforderlich. Alle Optimierungen arbeiten portabel auf dem bestehenden Multi-DBMS-Schema (MySQL/MariaDB, PostgreSQL, MS SQL Server, SQLite):

* **Multi-DBMS Savepoint & Unique-Conflict-Erkennung (`Database::isUniqueConstraintViolation()`, `Database::runWithSavepoint()`):** Fängt `UNIQUE`-Kollisionen (MySQL `1062`, PostgreSQL `23505`, MS SQL `2627`/`2601`, SQLite `19`/`23000`) transaktionssicher ab (inkl. PostgreSQL-Savepoint-Schutz, damit laufende Transaktionen nicht abgebrochen werden).
* **Portables SQL-Counting ohne Dialekt-Lock-in:** `CmdbRepository::countAll()`, `ContractRepository::countExpiringActiveContracts()`, `SoftwareLicenseRepository::countAlertLicenses()`, `ModuleRepository::countPendingRequests()` arbeiten ohne `DATE_ADD`, `IF()`, `NOW()` oder doppelte benannte PDO-Parameter.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, reine Models ohne SQL):

* **Core (`App\Core\*`):**
  * `App\Core\RequestCache`: Leichtgewichtiger, PDO-Instanz-gebundener In-Memory-Cache für die Dauer eines einzelnen HTTP-Requests (mit gezielter Invalidierung und `clear()` für isolierte Unit-Tests; keine Cross-Request-Staleness).
  * `App\Core\Database`: Neue Multi-DBMS-Helfer `isUniqueConstraintViolation(Throwable $e): bool` und `runWithSavepoint(PDO $pdo, callable $fn): mixed`.
* **Repositories (`App\Repositories\*`):**
  * `CmdbRepository::countAll(): int`
  * `ContractRepository::countExpiringActiveContracts(?DateTimeImmutable $ref = null): int`
  * `SoftwareLicenseRepository::countAlertLicenses(?DateTimeImmutable $now = null): int`
  * `ModuleRepository::countPendingRequests(): int`
  * `TicketRepository::assignUniqueTicketNumber(int $ticketId, string $prefix, DateTimeImmutable $date, int $maxRetries = 12): string`
  * `ChangeManagementRepository::insertChangeWithUniqueNumber(ChangeRequest $change, DateTimeImmutable $now, int $maxRetries = 12): array`
  * `ProblemRepository::insertWithUniqueNumber(CreateProblemDto $dto, DateTimeImmutable $now, int $maxRetries = 12): array`
  * `ContractRepository::insertWithUniqueNumber(CreateContractDto $dto, ?DateTimeImmutable $date = null, int $maxRetries = 12): array`

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

* **Betroffene Services (`App\Services\*`) & Middleware:**
  * `AuthMiddleware`: Behält den verbindlichen fail-closed Live-DB-Sync vor `RevisorReadOnlyMiddleware::enforce()` unverändert bei und hinterlegt das live geladene `User`-Objekt samt Berechtigungsliste ausschließlich für den laufenden Request in `RequestCache`.
  * `ModuleManagementService`: Lädt alle `module.%.enabled`-Schalter beim ersten DB-Zugriff gebündelt via `getAllModuleSettings()` (1 Query statt bis zu 15) und invalidiert den Cache bei jeder Statusänderung.
  * `LocaleService`: Cached `getSettings()` pro Request und PDO-Instanz in `RequestCache` (Invalidierung in `updateSettings()`).
  * `NavigationService` & `DashboardController`: Vermeiden doppelte Benutzer-, Berechtigungs-, 4AP- und Wiedervorlagen-Abfragen innerhalb desselben Requests über `RequestCache`; `DashboardController` nutzt die neuen Aggregat-Methoden statt `count(findAll())`.
  * `TicketService`, `IrmService`, `ApprovalWorkflowService`, `MonitoringIngestService`, `VulnerabilityItsmBridgeService`, `IrmProvisioningService`, `TicketReclassificationService`, `ChangeManagementService`, `ProblemService`, `ContractService`: Nutzen kollisionssichere Savepoint-Retry-Nummernvergabe.
  * `TicketService::recordHeartbeatAndDetectCollisions()`: Erhöht `HEARTBEAT_TTL_SECONDS` auf 60 s (konsistent zu `MaintenanceModeService::checkActiveTicketLocks()`) und entlastet die Schreibsperren auf `ticket_locks` durch probabilistisches Cleanup im Request-Pfad ergänzt um periodische Bereinigung in `cli/cron_sla_check.php`.
* **CLI-Worker & Runtime:**
  * `docker/php-opcache.ini` & `Dockerfile`: Härtet und aktiviert OPcache im Docker-Image (mit `OPCACHE_VALIDATE_TIMESTAMPS` aus `.env`/Entrypoint: `0` in Produktion, `1` in Dev).
  * `cli/cron_mail_queue.php`: Liest konfigurierbare Batchgröße `MAIL_QUEUE_BATCH_SIZE` (Standard `50`, geklemmt `1..500`).
  * `bin/worker.php` & `Dockerfile`: Unterstützt `WORKER_PROFILE` (`all` | `fast` | `slow`) sowie `list-fast` / `list-slow` / `list-periodic --profile=...`, sodass zeitkritische Queues getrennt von langlaufenden Sync-Jobs skalierbar sind.

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8**:

* **Frühzeitige Session-Lock-Freigabe (`Session::releaseLock()` / `Session::withUnlockedSession()`):**
  * `CollisionController::heartbeat()`
  * `GlobalSearchController::search()`
  * `SmartSearchApiController::search()`
  * `TicketAiApiController::{suggestReply, summarize, suggestTriage, generateKbDraft}()`
  * `AppProcurementApiController` (KI-Dokumentenanalyse-Endpunkte)
  * `VulnerabilityApiController` (KI-Entwurfs-Endpunkt)
* **Frontend ES6-Module (`public/assets/js/modules/*`):**
  * `collision.js`: Intervall auf 20 s angehoben + automatische Pausierung bei verborgenem Tab (`document.hidden` / `visibilitychange`) mit sofortigem Refresh bei Rückkehr.
  * `major_incidents.js`: Automatische Pausierung des War-Room-Timeline-Pollings bei verborgenem Tab (`document.hidden` / `visibilitychange`).

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** `AuthMiddleware` führt weiterhin zwingend einen Live-DB-Sync vor `RevisorReadOnlyMiddleware::enforce()` aus; `RequestCache` existiert strikt nur im RAM des laufenden PHP-Requests (kein Cross-Request-Caching sensibler Rechte).
- [x] **Vertrauliche Service-Center & 4AP:** Keine Lockerung bestehender Scope- oder 4AP-Prüfungen; `RequestCache` speichert für Service-Center-Scopes benutzer- und PDO-gebundene Werte.
- [x] **Container- & INI-Härtung:** `docker/php-opcache.ini` wird im Docker-Image mit `root:root` und `0644` eingebettet; `OPCACHE_VALIDATE_TIMESTAMPS` wird analog zu `DISPLAY_ERRORS` ohne Laufzeit-`sed` per ENV-Substitution bereitgestellt.
- [x] **Portables SQL & Parameter-Sicherheit:** Alle neuen Aggregat- und Retry-Abfragen verwenden native Prepared Statements ohne doppelte benannte Parameter und ohne Dialekt-Lock-in.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen/geänderten PHP-Dateien.
- [x] Messbare Reduktion der DB-Abfragen in `ModuleManagementService`, `LocaleService`, `DashboardController` und `NavigationService` per Unit-Test verifiziert.
- [x] Kollisions-Retry bei paralleler Nummernvergabe (`UNIQUE`-Konflikt innerhalb aktiver Transaktion inkl. Savepoint) per Unit-Test verifiziert.
- [x] Heartbeat-TTL, probabilistisches Cleanup, `Session::releaseLock()`-Einbindung, JS-Syntax (`node --check`), OPcache-INI, `MAIL_QUEUE_BATCH_SIZE` und `WORKER_PROFILE` (`all`/`fast`/`slow`) per Unit-Test (`tests/Unit/EnterpriseScalabilityQuickWinsTest.php`) abgesichert.
- [x] `php bin/verify_docs.php` (15/15) und `php bin/test.php` (0 Fehler) erfolgreich.
