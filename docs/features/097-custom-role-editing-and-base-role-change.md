# [F-097] Bearbeiten benutzerdefinierter Rollen & Änderung des Basistyps (`base_role`)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Workforce & Talent Management, Service Desk
* **Verwandte Features:** F-004 (Benutzer-, Rollen- & Berechtigungsverwaltung), F-042 (Dynamisches 4-Augen-Prinzip), F-070 (4AP-Härtung), F-080 (Service-Center- & Gruppen-Administration), F-095 (Service-Center-gebundene Teamlead-Steuerung)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Unter `/admin/roles` können Administratoren bislang eigene benutzerdefinierte Rollen (`is_system = 0`) anlegen, deren feingranulare Berechtigungen pflegen und ungenutzte Rollen löschen. Das nachträgliche Bearbeiten der Rollen-Stammdaten (Name, Beschreibung) sowie insbesondere des technischen **Basistyps** (`roles.base_role`) war zwar im Backend (`RoleService::updateRole()`, `RoleRepository::update()`, `UpdateRoleDto`) bereits angelegt, jedoch nicht über Route, Controller und WebGUI erreichbar.

Da der Basistyp (`base_role`) systemweit zentrale Verhaltensweisen steuert, die sich nicht über Einzelberechtigungen nachbilden lassen – etwa die Sichtbarkeit als zuweisbarer Bearbeiter/Teamlead in Service-Centern (`UserRepository::findAssignableStaff()`), das Rollenprofil in Startseite und Ticketformularen sowie den Revisor-Schreibschutz –, mussten Administratoren bei einer falsch gewählten Basisrolle bisher eine neue Rolle anlegen, alle Benutzer umhängen und die alte Rolle löschen.

Mit `F-097` wird das Bearbeiten benutzerdefinierter Rollen inkl. kontrollierter Änderung des Basistyps direkt in `/admin/roles` freigeschaltet und sicherheitstechnisch symmetrisch gehärtet (4AP-, Revisor- und Admin-Mindestbestandsschutz sowie transparente Auswirkungshinweise auf aktive Benutzer und Service-Center-Zuordnungen).

### User Stories
* **Als Administrator** möchte ich Name, Beschreibung und Basistyp (`base_role`) einer selbst angelegten Rolle unter `/admin/roles` nachträglich ändern können, damit ich z. B. eine als *Melder* oder *Asset-Manager* angelegte Rolle ohne Benutzer-Migration auf *Bearbeiter* (`agent`) oder *Teamleitung* (`teamlead`) umstellen kann.
* **Als Sicherheitsverantwortlicher / Administrator** möchte ich sichergestellt wissen, dass durch eine nachträgliche Änderung des Basistyps weder das 4-Augen-Prinzip umgangen noch der Revisor-Schreibschutz oder der Admin-Mindestbestand für bereits zugewiesene Benutzer stillschweigend ausgehebelt werden kann.
* **Als Administrator** möchte ich vor dem Speichern einer Basistyp-Änderung transparent sehen, wie viele Benutzer sofort betroffen sind und ob bestehende Service-Center-Zuordnungen durch einen Wechsel weg von einem Bearbeiter-Basistyp berührt werden.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Permission-Slugs eingeführt; der neue Update-Endpunkt nutzt die bestehende geschützte Kernberechtigung `role.manage`.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** (`role_slug === 'admin'`) | Vollzugriff auf das Bearbeiten aller benutzerdefinierten Rollen (`is_system = 0`) inkl. Basistyp (unter Wahrung des 4AP-/Revisor-Schutzes bei zugewiesenen Benutzern) | – *(nutzt `role.manage`)* |
| **Custom-Rolle mit `role.manage`** | Darf ausschließlich nicht-privilegierte benutzerdefinierte Rollen bearbeiten und deren Basistyp nur innerhalb nicht-privilegierter Typen (`requester`, `approver`, `agent`, `teamlead`, `asset_manager`) ändern | – *(nutzt `role.manage`)* |
| **Teamlead / Agent / Approver / Asset-Manager / Requester** | Kein Schreibzugriff (mit `user.view` nur Leseansicht unter `/admin/roles`) | – |
| **Revisor** | Strikt schreibgeschützter Lesezugriff (inkl. Audit-Trail für `role` / `updated`) | – |

---

## 3. Datenbank-Design & Migrationen

**Keine Datenbank-Migration erforderlich.**  
Die Tabelle `roles` besitzt bereits die Spalten `name`, `description` und `base_role`; `RoleRepository::update()` sowie `audit_logs` stehen unverändert zur Verfügung. Für die Auswirkungsanzeige auf Service-Center-Zuweisungen wird lediglich eine portable Leseabfrage (`RoleRepository::countServiceCenterAssignmentsForRole()`) auf `service_center_users JOIN users` ergänzt.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, typisierte DTOs, reine Models ohne SQL):

* **Backed Enums (`App\Enums\*`):**
  * `App\Enums\UserRole` (unverändert; 7 Basisrollen).
* **Models (`App\Models\*`):**
  * `App\Models\Role` (unverändert).
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\UpdateRoleDto` (bereits vorhanden: `roleId`, `name`, `description`, `baseRole`, `actorUserId`, `ipAddress`, `userAgent`, `actorBaseRole`, `actorPermissions`).
* **Repositories (`App\Repositories\*`):**
  * `App\Repositories\RoleRepository::update()` (bereits vorhanden).
  * `App\Repositories\RoleRepository::countServiceCenterAssignmentsForRole(int $roleId): int` (neu, Multi-DBMS-portabel).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

* **Betroffene Services (`App\Services\*`):**
  * `App\Services\RoleService::updateRole(UpdateRoleDto $dto): Role` – Erweiterung und Härtung:
    1. **Systemrollen-Schutz:** Systemrollen (`$role->isSystem === true`) werden explizit per `ValidationException` abgewiesen (keine Bearbeitung von Stammdaten oder `base_role`).
    2. **Demo-Modus-Schutz:** `DemoMode::assertDemoRoleMutable()` bleibt vorangestellt.
    3. **Validierung:** Name Pflichtfeld (max. 100 Zeichen), Beschreibung normalisiert (`trim` / `null`, max. 500 Zeichen).
    4. **Privilege-Ceiling (System-Admin vs. Nicht-Admin):** Nur der echte System-Admin (`$dto->actorBaseRole === UserRole::ADMIN`, im Controller strikt nur für `role_slug === 'admin'`) darf privilegierte Rollen (`base_role` in `admin`/`revisor` oder aktive 4AP-Rechte) bearbeiten oder als Ziel-`base_role` setzen.
    5. **Symmetrischer 4AP-/Revisor-/Admin-Schutz bei zugewiesenen Benutzern:** Sobald `countAssignedUsers($role->id) > 0` gilt und `$role->baseRole !== $baseRole`, wird jeder Basistyp-Wechsel **in oder aus** den privilegierten Basisrollen `admin` oder `revisor` per `ValidationException` blockiert:
       - Kein Hochstufen nach `admin`/`revisor` (verhindert 4AP-Bypass).
       - Kein Herabstufen weg von `revisor` (verhindert stillschweigende Aufhebung des `RevisorReadOnlyMiddleware`-Schreibschutzes).
       - Kein Herabstufen weg von `admin` (schützt 4AP-Integrität und `UserService::MIN_ACTIVE_ADMINS`).
       - Name und Beschreibung bleiben bei zugewiesenen Benutzern weiterhin bearbeitbar, solange `base_role` unverändert bleibt.
       - Wechsel innerhalb nicht-privilegierter Basistypen (`requester`, `approver`, `agent`, `teamlead`, `asset_manager`) sind auch bei zugewiesenen Benutzern zulässig.
* **Atomare Transaktionen & Audit-Log (`AuditLogRepository`):**
  * `entity_type = 'role'`, `action = 'updated'` innerhalb derselben Datenbank-Transaktion mit `oldValues` (`name`, `description`, `base_role`) und `newValues` (`name`, `description`, `base_role`, `assigned_users_affected`).
* **Sofortige Session-Wirksamkeit:**
  * Da `AuthMiddleware` die `base_role` jedes Benutzers bei jedem Request live aus der DB vor `RevisorReadOnlyMiddleware` synchronisiert, greift ein Basistyp-Wechsel ohne erneutes Login sofort.

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** sowie [`docs/gui_guidelines.md`](../gui_guidelines.md):

* **Route (`app/Config/routes.php`):**
  * `POST /admin/roles/{id}` → `[RoleController::class, 'update']` mit `[AuthMiddleware::class, 'can:role.manage']`.
* **Web-Controller (`App\Controllers\Admin\RoleController`):**
  * `index(Request $request)`: Übergibt zusätzlich `scAssignmentCounts` (direkte SC-Zuweisungen je Rolle) sowie `isSystemAdmin` an die View.
  * `update(Request $request, string $id)`: Fail-Closed `actorUserId`-Prüfung, explizite Validierung von `base_role` via `UserRole::tryFrom()` (ohne stillen Fallback), Aufruf von `RoleService::updateRole()`, differenzierte lokalisierte Flash-Meldung (inkl. Hinweis auf betroffene Benutzer/SC-Zuweisungen bei Basistyp-Wechsel).
* **View (`views/admin/roles.php`) & ES6-Modul (`public/assets/js/modules/admin_users_rbac.js`):**
  * Bearbeiten-Button (`svg_icon('edit')`) in jeder berechtigten Custom-Rollen-Zeile (für Systemrollen sowie für Nicht-System-Admins bei privilegierten Rollen ausgeblendet).
  * Einheitliches Modal `#modal-edit-role` (`.app-modal-overlay`) ohne Inline-JS/CSS, `data-no-search="true"` auf den Basistyp-Selects, schreibgeschützte Anzeige des unveränderlichen Slugs.
  * `initRoleEditModal()` in `public/assets/js/modules/admin_users_rbac.js` befüllt das Modal über deklarative `data-role-*`-Attribute, sperrt unzulässige `admin`/`revisor`-Optionen bzw. den gesamten `base_role`-Select bei privilegierten Rollen mit Benutzern (inkl. synchronisiertem Hidden-Input für den unveränderten Basistyp) und blendet kontextuelle Live-Hinweise (betroffene Benutzer, neue SC-Sichtbarkeit, mögliche verwaiste SC-Zuweisungen) ein.
  * Im Anlegen-Modal `#modal-create-role` werden `admin` und `revisor` für Nicht-System-Admins ebenfalls bereits clientseitig deaktiviert.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** `POST /admin/roles/{id}` erfordert `AuthMiddleware` + `can:role.manage`, bricht bei `actorUserId <= 0` mit HTTP 403 ab und trennt über `RoleController::resolveActorBaseRole()` strikt `role_slug === 'admin'` von `base_role === 'admin'`.
- [x] **4AP- & Revisor-Integrität:** Kein Basistyp-Wechsel in oder aus `admin`/`revisor`, solange der Rolle Benutzer zugeordnet sind; Systemrollen sind vollständig gegen Bearbeitung geschützt.
- [x] **Kein stiller Input-Fallback:** Ungültige `base_role`-Werte im POST-Request werden mit Fehler abgewiesen statt stillschweigend auf `requester` gesetzt.
- [x] **XSS, CSRF & CSP:** CSRF-Token-Prüfung über Standard-POST-Formular, striktes Escaping per `e()` / `textContent`, null Inline-JS/Styles in Views.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen geänderten PHP-Dateien.
- [x] Keine Superglobals außerhalb der Controller-Schicht.
- [x] Jede Rollenänderung erzeugt atomar einen `audit_logs`-Eintrag (`entity_type = 'role'`, `action = 'updated'`).
- [x] Unit-Tests in `tests/Unit/UserRoleManagementTest.php` decken ab:
  - Erfolgreiches Bearbeiten von Name, Beschreibung und Basistyp einer Custom-Rolle (inkl. Audit-Log).
  - Basistyp-Wechsel zwischen nicht-privilegierten Rollen (`requester` → `agent` → `teamlead`) trotz zugewiesener Benutzer.
  - Ablehnung der Bearbeitung von Systemrollen.
  - Ablehnung von Hochstufung nach `admin`/`revisor` sowie Abstufung weg von `revisor`/`admin` bei zugewiesenen Benutzern.
  - Zulässigkeit von Name-/Beschreibungs-Änderung an privilegierter Custom-Rolle mit Benutzern, wenn `base_role` unverändert bleibt.
  - Zulässigkeit von Basistyp-Wechsel nach/von `admin`/`revisor` für System-Admin bei leerer Custom-Rolle (`0` Benutzer).
  - Ablehnung für Nicht-System-Admin beim Bearbeiten privilegierter Rollen oder Setzen von `admin`/`revisor`.
  - Portable Zählung in `RoleRepository::countServiceCenterAssignmentsForRole()`.
- [x] `php bin/verify_docs.php` (`Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
