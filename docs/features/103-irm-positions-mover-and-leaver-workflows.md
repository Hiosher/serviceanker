# [F-103] IRM-JML-Lebenszyklus in der Stellenverwaltung: Stellenwechsel (Mover), Stellenbeendigung & Austritt (Leaver)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Workforce & Talent Management, Service Request Management, Continual Improvement
* **Verwandte Features:** [`F-014`](014-identity-and-rights-management-irm.md), [`F-058`](058-system-settings-org-positions-fallback.md), [`F-099`](099-admin-navigation-and-settings-restructuring.md), [`F-100`](100-irm-usability-provisioning-connectors-and-manual-fallback.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
In der Stellenverwaltung unter `/irm/positions` (sowie im modulunabhängigen Fallback `/admin/settings/positions` bei deaktiviertem IRM-Modul) konnten bislang ausschließlich Neueintritte bzw. neue Stellenzuweisungen (**Joiner** via `POST /irm/positions/{id}/assign`) erfasst werden. Obwohl die Geschäftslogik für Stellenwechsel (**Mover**) und Austritte (**Leaver**) im Domänen-Service (`IrmService::changeUserPosition()` / `IrmService::handleUserDeparture()`) bereits angelegt war, fehlten sämtliche Web-Routen, Controller-Endpunkte, UI-Dialoge und Aktionen zur Erfassung von **Mover**, **Einzelstellen-Beendigung** und **Leaver**.

Darüber hinaus führte eine semantische Diskrepanz bei der Datumsauswertung (`valid_until >= CURRENT_DATE()` als inklusives Enddatum vs. `endUserPosition(..., $today)`) auf realen Datenbanken dazu, dass am Tag eines Stellenwechsels oder Austritts die alte Stelle weiterhin als aktiv galt und das Entzugs-Delta erst am Folgetag gegriffen hätte.

### User Stories
* **Als IRM-Administrator / Personalverantwortlicher (`irm.positions.manage` / `system.settings`)** möchte ich direkt in der Stellenübersicht (`/irm/positions`) sowie in der Detailansicht einer Stelle (`/irm/positions/{id}`) einen **Stellenwechsel (Mover)** erfassen können, damit die bisherige Stelle sauber beendet, die neue Stelle zugewiesen und bei aktivem IRM sofort das Sollkonzept-Delta (`+GRANT` / `-REVOKE`) in die Provisionierungs-Warteschlange eingereiht wird.
* **Als IRM-Administrator** möchte ich eine **einzelne Stellenbesetzung beenden** können (z. B. Aufgabe einer Zweitstelle oder Stellvertretung), ohne den Mitarbeiter aus anderen aktiven Stellen zu entfernen oder sein Benutzerkonto zu deaktivieren, wobei ausschließlich nicht mehr gedeckte stellenbasierte Berechtigungen zum Entzug vorgemerkt werden.
* **Als IRM-Administrator** möchte ich direkt über `/irm/positions` und `/irm/positions/{id}` einen **Austritt (Leaver)** erfassen können, der alle aktiven Stellenbesetzungen beendet, bei aktivem IRM sämtliche Berechtigungen (inkl. direkter Sonderrechte) zum Entzug einreiht und optional – unter Wahrung von RBAC (`user.manage`), System-Admin-Privilegienschutz, Selbstsperre, Admin-Lockout-Schutz und Demo-Modus-Schutz – das Benutzerkonto deaktiviert.
* **Als Systemadministrator bei deaktiviertem IRM-Modul** möchte ich dieselben organisatorischen Wechsel- und Beendigungsfunktionen nahtlos im Fallback-Bereich (`/admin/settings/positions*`) nutzen können, ohne dass IRM-Sollkonzepte ausgewertet werden.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Permission-Slugs benötigt; die bestehenden Berechtigungen greifen konsistent und fail-closed:

| Rolle | Berechtigung / Sichtbarkeit | Betroffene Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf Joiner, Mover, Stellenbeendigung und Leaver inkl. optionaler Konto-Deaktivierung (inkl. privilegierter Konten unter Wahrung des Min-2-Admin-Lockout-Schutzes) | `irm.positions.manage`, `irm.admin`, `system.settings`, `user.manage` |
| **Delegierter Stellenverwalter** | Erfassung von Joiner, Mover, Stellenbeendigung und Leaver (Stellenende + IRM-Rechteentzug); Konto-Deaktivierung im Leaver-Dialog nur bei zusätzlichem `user.manage` und niemals für privilegierte Konten (Admin/Revisor/4AP) | `irm.positions.manage`, `system.settings` (optional `user.manage`) |
| **Revisor** | Strikt schreibgeschützt (`is_revisor()` / `RevisorReadOnlyMiddleware`): Einsicht in aktive und beendete Stellenbesetzungen sowie Audit-Logs | `irm.audit.view`, `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Es sind keine Datenbank-Migrationen erforderlich. Die bestehenden Multi-DBMS-Tabellen `org_positions`, `user_positions`, `irm_user_entitlements`, `irm_provisioning_queue`, `users` und `audit_logs` decken sämtliche JML-Zustände vollständig ab.

**Semantik-Klarstellung & Real-DB-Fix (`valid_until`):**
* Da sämtliche Aktiv-Prüfungen in `IrmRepository`, `IrmTargetSystemService` und den Views `valid_until` als **inklusives Enddatum** auswerten (`valid_until IS NULL OR valid_until >= CURRENT_DATE()`), wird beim wirksamen Stellenwechsel, bei der Stellenbeendigung und beim Austritt zum Stichtag `effective_date` (≤ heute) das Enddatum der beendeten Stelle(n) auf `effective_date - 1 Tag` gesetzt. Dadurch gilt die alte Stelle ab dem Stichtag sofort als *Beendet*, wird im Delta-Abgleich unmittelbar ausgeschlossen und der neue Zeitraum schließt ab `effective_date` nahtlos ohne Überlappung an.
* `IrmRepository::findPositionById()` und `findAllPositions()` berücksichtigen im Besetzungszähler (`assigned_users_count`) konsistent zu `findUsersByPosition(onlyActive: true)` nun ebenfalls `u.is_active = 1`.
* `IrmRepository::assignUserToPosition()` wahrt bei erneuter Zuordnung eines früheren Stelleninhabers die historische Zeile (`valid_until < valid_from`) und aktualisiert nur aktive/überlappende bzw. tagesgleiche Einträge (ohne Verletzung von `uq_user_pos_period`).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, typisierte `readonly class` DTOs, reine Models ohne SQL):

* **Models (`App\Models\*`):**
  * Erweiterung `App\Models\UserPosition` um optionale Felder `?string $username = null` und `?bool $userIsActive = null` (abwärtskompatibel).
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\MoveUserPositionDto` (`userId`, `oldPositionId`, `newPositionId`, `isPrimary`, `effectiveDate`, `comment`)
  * `App\DTOs\EndUserPositionDto` (`userId`, `positionId`, `effectiveDate`, `comment`)
  * `App\DTOs\ProcessUserDepartureDto` (`userId`, `deactivateAccount`, `effectiveDate`, `comment`)
* **Repositories (`App\Repositories\*`):**
  * Erweiterung `App\Repositories\IrmRepository`:
    * Neue Methode `findAllActiveUserPositions(): array` (alle aktiven Stellenbesetzungen aktiver Benutzer in einer portablen Abfrage für die JML-Dialoge unter `/irm/positions`).
    * Erweiterung `findUsersByPosition()` um `u.username` und `u.is_active`.
    * Konsistenter `u.is_active = 1`-Filter im Besetzungszähler (`findPositionById()`, `findAllPositions()`).
    * Periodensichere Wiederzuordnung in `assignUserToPosition()`.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

* **Erweiterter Service (`App\Services\IrmService`):**
  * `moveUserPosition(MoveUserPositionDto $dto, ...)`: Validiert Benutzer (aktiv), Quell- und Zielstelle (unterschiedlich, Zielstelle aktiv), aktive Inhaberschaft der Quellstelle sowie Stichtag (`YYYY-MM-DD`, nicht in der Zukunft). Beendet atomar die alte Stelle zum Vortag des Stichtags, weist die neue Stelle ab Stichtag zu, schreibt `audit_logs` (`user_position_changed` inkl. `effective_date`, `old_position_valid_until`, `comment`) und berechnet bei `evaluateSollEntitlements: true` das vollständige Soll-Delta (`+GRANT` / `-REVOKE` für nicht mehr abgedeckte `position_based`-Rechte unter Erhalt von `direct_exception`-Sonderrechten).
  * `endUserPositionAssignment(EndUserPositionDto $dto, ...)`: Beendet atomar eine einzelne aktive Stellenbesetzung zum Vortag des Stichtags, protokolliert `user_position_ended` in `audit_logs` und stößt bei aktivem IRM den Entzug (`irm_entitlement_revoked_by_position_end`) ausschließlich für jene `position_based`-Berechtigungen an, die nicht durch verbleibende aktive Stellen gedeckt sind.
  * `processUserDeparture(ProcessUserDepartureDto $dto, ...)`: Beendet atomar alle aktiven Stellenbesetzungen zum Vortag des Stichtags, deaktiviert optional das Benutzerkonto (mit fail-closed Prüfungen für Selbstschutz, `user.manage`, System-Admin-Schutz für privilegierte/4AP-Konten, `DemoMode::assertDemoAccountMutable()` und `UserService::MIN_ACTIVE_ADMINS`), protokolliert `user_departure_processed` inkl. realem `is_active`-Zielzustand, beendeten Stellen und Kommentar in `audit_logs` und reiht bei aktivem IRM sämtliche aktiven/anstehenden Berechtigungen (stellenbasiert **und** `direct_exception`) als `REVOKE` in die Queue ein.
  * Bestehende Methoden `changeUserPosition()` und `handleUserDeparture()` delegieren abwärtskompatibel an die neuen DTO-Methoden.

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** und [`docs/gui_guidelines.md`](../gui_guidelines.md):

* **Neue POST-Routen (`app/Config/routes.php`, strikt vor `/{id}` registriert):**
  * IRM: `POST /irm/positions/mover`, `POST /irm/positions/leaver`, `POST /irm/positions/{id}/mover`, `POST /irm/positions/{id}/end-assignment`, `POST /irm/positions/{id}/leaver` (`AuthMiddleware`, `can:irm.positions.manage,system.settings`)
  * Fallback (IRM deaktiviert): `POST /admin/settings/positions/mover`, `POST /admin/settings/positions/leaver`, `POST /admin/settings/positions/{id}/mover`, `POST /admin/settings/positions/{id}/end-assignment`, `POST /admin/settings/positions/{id}/leaver` (`AuthMiddleware`, `can:system.settings,irm.positions.manage`)
* **Controller (`App\Controllers\Irm\PositionController`):**
  * Neue Aktionen `moveUser()`, `endAssignment()`, `processLeaver()` mit fail-closed Authentifizierungsprüfung, DTO-Übergabe, kontextabhängiger `evaluateSollEntitlements`-Steuerung, `AuthorizationException` → HTTP 403 und lokalisierten Delta-Flash-Meldungen.
  * Erweiterung `index()` und `show()` um aktive Besetzungsdaten (`activeAssignments`, `activeUsers`, `canDeactivateAccounts`, `currentUserId`).
* **Views, ES6-Modul & i18n:**
  * `views/irm/positions_index.php`: Toolbar-Aktionen **„Stellenwechsel (Mover)“** und **„Austritt (Leaver)“** inkl. barrierefreier Modale (`#modal-irm-mover` mit dynamischer Quellstellen-Filterung je Mitarbeiter und `#modal-irm-leaver`).
  * `views/irm/positions_show.php`: Aktionsspalte in der Stelleninhaber-Tabelle für alle aktiven Besetzungen (**Wechseln**, **Beenden**, **Austritt**), Filterung des Joiner-Auswahlfelds auf aktive Konten, Inaktiv-Badge für deaktivierte Konten sowie die drei vorbefüllten JML-Modale.
  * `public/assets/js/modules/irm.js` & `public/assets/js/app.js`: Modulare Modal-Initialisierung (`initIrmPositionJmlModals()`) ohne Inline-Skripte/-Styles, inkl. DOM-Marker `[data-irm-positions-root]` und `[data-irm-position-detail-root]`.
  * `lang/{de,en}/irm.php` & `lang/{de,en}/js.php`: 100 % zweisprachige Schlüsselparität, ICU-Plurale und informelle „Du“-Ansprache.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Keine `user_id = 1`-/`ADMIN`-Fallbacks; alle neuen POST-Routen prüfen `AuthMiddleware` + `can:*` + CSRF + `RevisorReadOnlyMiddleware`. Konto-Deaktivierung im Leaver-Prozess erfordert zusätzlich `user.manage` (für privilegierte Admin-/Revisor-/4AP-Konten strikt `$actor->isSystemAdmin()`, niemals `base_role === 'admin'`).
- [x] **Lockout-, Selbst- & Demo-Schutz:** Selbst-Deaktivierung wird blockiert, die Mindestzahl aktiver System-Admins (`UserService::MIN_ACTIVE_ADMINS = 2`) bleibt geschützt, und geschützte Demo-Konten werden via `DemoMode::assertDemoAccountMutable()` bewahrt.
- [x] **Revisionssicherheit:** Sämtliche Mover-, Stellenbeendigungs- und Leaver-Vorgänge inkl. Berechtigungs-Deltas und optionaler Begründung werden atomar in derselben Transaktion in `audit_logs` erfasst.
- [x] **XSS, CSP & GUI-Richtlinien:** Keine `<script>`/`<style>`/`on*=` in Views, konsequentes `e()`/`_e()`, JSON-Payloads mit `JSON_HEX_*`-Flags, keine `#hex`-Farben außerhalb `:root`, ausschließlich registrierte `svg_icon()`-Symbole.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) und `readonly class` DTOs für alle neuen Übergaben.
- [x] Verifikation der inklusiven `valid_until`-Semantik: Nach Mover, Stellenbeendigung und Leaver gilt die alte Stelle unmittelbar am selben Tag als beendet und das Entzugs-Delta greift sofort.
- [x] Vollständige Abdeckung von Mover, Einzelstellen-Beendigung, Leaver (mit/ohne Konto-Deaktivierung), RBAC-/Selbst-/Admin-Lockout-/Demo-Schutz, Fallback-Modus (IRM deaktiviert), Controller-Redirects und View-Rendering in `tests/Unit/IrmPositionsMoverAndLeaverTest.php` (98 Assertions).
- [x] Synchronisierte Dokumentation (DE/EN), `docs/FolderTree.md`, `CHANGELOG.md` sowie `php bin/verify_docs.php` (`Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
