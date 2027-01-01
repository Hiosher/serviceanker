# [F-132] Zugriffs- & Organisations-Governance-Übersicht, eigenständige Gruppen-Navigation & Inline-Auswirkungshinweise

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Workforce & Talent Management, Service Desk, Architecture Management, Continual Improvement
* **Verwandte Features:** F-002, F-003, F-004, F-014, F-039, F-042, F-058, F-070, F-074, F-077, F-079, F-080, F-095, F-097, F-099, F-124, F-125, F-127

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
In ServiceAnker greifen fünf zentrale Governance- und Organisationsbausteine eng ineinander:
1. **Benutzer** (Konten, Auth-Quelle, Status, Stellvertreter)
2. **Rollen & Berechtigungen** (System- vs. Custom-Rollen, `base_role`, dynamisches Vier-Augen-Prinzip `4AP`, Sonderrechte wie `service_center.view_all` und `approval.override`)
3. **Gruppen** (Benutzerdefinierte Gruppen & LDAP-Gruppen-Mappings)
4. **Service-Center** (direkte vs. gruppenbasierte Mitgliedschaften, `agent` vs. `lead` nach dem Modell *„Fähigkeit × Mandat“*, Provenienz `manual`/`ldap`/`scim`/`irm`, Vertraulichkeit, Support-Level)
5. **Organisatorische Stellen (IRM)** (Vorgesetzten-Hierarchie, Stellenbesetzungen, Sollkonzepte, Genehmigerquellen, CMDB-/Beschaffungsverantwortlichkeiten sowie Rückkopplung über den internen ServiceAnker-Konnektor)

Bisher sind diese Entitäten auf drei verschiedene Administrationsbereiche verteilt (Benutzerdefinierte Gruppen lagen zudem als 2. Tab unter `/admin/service-centers`), und es fehlte eine **zentrale, rein lesende Analyse-Übersicht**, mit der Administratoren und Revisoren vor einer Änderung einschätzen können:
- **Was darf und sieht ein Benutzer effektiv – und über welche Herkunft?**
- **Wo wird eine Rolle, Gruppe, ein Service-Center oder eine organisatorische Stelle überall referenziert (Impact-Analyse)?**
- **Welche verdeckten Fehlkonfigurationen oder Konflikte bestehen aktuell** (z. B. SC-Teamleitung ohne RBAC-Leitungsrechte, vakante/inaktive Stellen in Workflows/Blueprints/CIs, leere Gruppen in Genehmigungen/SCs, LDAP-Mappings auf 4AP-Rollen oder vertrauliche/inaktive SCs, ungültige Stellvertreter)?

### User Stories
* **Als Systemadministrator** möchte ich auf einer zentralen Analyse-Seite (`/admin/access-overview`) die Zusammenhänge zwischen Benutzern, Rollen, Gruppen, Service-Centern und organisatorischen Stellen samt automatischen Konflikt-Checks einsehen, damit ich Fehlkonfigurationen sofort erkenne und über direkte Sprunglinks beheben kann.
* **Als Systemadministrator** möchte ich über einen effektiven Benutzer-Inspektor für jede Person auf einen Blick sehen, welche Rolle/Sonderrechte, Gruppen, effektiven Service-Center (inkl. `agent`/`lead` und Provenienz), Stellen, Vorgesetzten, Stellvertreter und Verantwortlichkeiten greifen.
* **Als Administrator** möchte ich vor dem Bearbeiten oder Deaktivieren einer Rolle, Gruppe, eines Service-Centers oder einer Stelle alle abhängigen Benutzer, Service-Center, Vorlagen, Beschaffungs-Blueprints, LDAP-Mappings, IRM-Sollkonzepte und CMDB-Zuordnungen prüfen – sowohl zentral als auch über kompakte Inline-Hinweise direkt in den bestehenden Pflege-Masken.
* **Als Administrator** möchte ich Benutzerdefinierte Gruppen als eigenständigen Menüpunkt unter **Benutzer & Zugriff** (`/admin/groups`) mit modulübergreifender Verwendungsanzeige verwalten, statt sie im 2. Tab der Service-Center suchen zu müssen.
* **Als Revisor** möchte ich sowohl die Zugriffs- & Organisations-Übersicht als auch die Gruppenliste strikt lesend für Prüfungen und Nachweise nutzen können.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden **keine neuen Permission-Slugs** eingeführt; die neuen Endpunkte nutzen bestehende RBAC-Berechtigungen strikt fail-closed:

| Rolle | Berechtigung / Sichtbarkeit | Verwendete Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Volle Einsicht in `/admin/access-overview` (inkl. vertraulicher Service-Center), volle Verwaltung unter `/admin/groups` | `user.view`, `service_center.manage`, `irm.positions.manage`, `audit.view`, `system.settings` |
| **Teamlead** | Lesende Analyse unter `/admin/access-overview` (strikte Isolation vertraulicher Service-Center außerhalb eigener Zuweisung), ggf. Gruppenpflege bei `service_center.manage` | `user.view` / `service_center.manage` |
| **Agent / Approver / Asset Manager** | Kein Zugriff ohne eine der genannten Governance-/Admin-Berechtigungen | – |
| **Requester** | Kein Zugriff | – |
| **Revisor** | Strikt Read-Only: Volle Analyse-Einsicht unter `/admin/access-overview` und lesende Einsicht unter `/admin/groups` (ohne Schreibaktionen) | `user.view`, `audit.view` |

---

## 3. Datenbank-Design & Migrationen

**Keine neue SQL-Migration erforderlich.** Sämtliche Auswertungen basieren auf den bestehenden, normalisierten Tabellen (`users`, `roles`, `permissions`, `role_permissions`, `permission_grant_requests`, `custom_groups`, `custom_group_members`, `service_centers`, `service_center_users`, `service_center_groups`, `ldap_group_mappings`, `org_positions`, `user_positions`, `position_entitlements`, `irm_entitlements`, `irm_provisioning_connectors`, `user_deputies`, `service_catalog_items`, `change_templates`, `app_procurement_blueprints`, `configuration_items`, `routing_rules`, `mail_center_profiles`, `category_service_centers`, `ticket_collaborations`). Alle Abfragen sind Multi-DBMS-portabel (MySQL/MariaDB, PostgreSQL, MS SQL Server, SQLite) ohne Dialekt-Lock-ins (`JSON_EXTRACT`, `GROUP_CONCAT`, `NOW()`, `CURRENT_DATE`) und ohne mehrfach verwendete benannte PDO-Parameter.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, typisierte `readonly class`-DTOs, PHP 8.2+ Backed Enums):

* **Backed Enums (`App\Enums\*`):**
  * `AccessGovernanceEntityType` (`user`, `role`, `group`, `service_center`, `position`) inkl. `label()`, `icon()` und `adminListUrl()`
  * `AccessGovernanceFindingSeverity` (`critical`, `warning`, `info`) inkl. `label()`, `badgeClass()` und `rank()`
* **Data Transfer Objects (`App\DTOs\AccessGovernance\*`, `readonly class`):**
  * `AccessGovernanceContextDto` – Laufzeitkontext des anfragenden Akteurs (User-ID, Role-Slug, Permissions, Revisor-Flag, aktive Systemmodule)
  * `AccessGovernanceFindingDto` – Strukturierter Konflikt-/Plausibilitätshinweis mit Schweregrad, Code, Zielobjekt, Problembeschreibung, Korrektur-Sprunglink und Impact-Link
  * `AccessGovernanceSummaryDto` – Gesamtzahlen aller 5 Entitäten, Wirkungsketten-Kacheln, sortierte Befunde sowie Zähler ggf. ausgeblendeter vertraulicher Service-Center
  * `EffectiveUserProfileDto` – 360°-Sicht eines Benutzers (Rolle, `base_role`, 4AP-/Sonderflags, Gruppen, LDAP-Mappings, effektive Service-Center mit `agent`/`lead` & Herkunft `manual`/`ldap`/`scim`/`irm`, organisatorische Stellen & Vorgesetzte, Stellvertreter in beide Richtungen, CMDB-/Workflow-/Blueprint-/IRM-Verantwortlichkeiten, benutzerspezifische Befunde)
  * `EntityImpactReportDto` – Vollständiger Verwendungs- und Auswirkungsbericht je Rolle, Gruppe, Service-Center oder organisatorischer Stelle inkl. strukturierter Referenzen, Befunde und konkreter Änderungs-Konsequenzen
  * `InlineImpactSummaryDto` – Schlanke Vorab-Kennzahlen (`referenceCount`, `warningCount`, `summaryText`, `impactUrl`) für Inline-Hinweise in bestehenden Admin-Views

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Neuer Analyse-Service (`App\Services\AccessGovernanceService`):**
  * Rein lesender Governance- & Impact-Service (keine schreibenden Datenbankoperationen, vollständig Revisor-kompatibel).
  * **Fail-Closed Vertraulichkeits-Isolation:** Ermittelt über `ServiceCenterScopeService::resolveAccessibleCenterIds()` den zulässigen Service-Center-Kreis. Nur System-Admin (`role_slug === 'admin'`), Read-Only-Revisor oder Inhaber von `service_center.view_all` sehen fremde vertrauliche Service-Center; alle anderen berechtigten Akteure sehen offene sowie eigene Service-Center und erhalten bei direktem Abruf eines fremden vertraulichen Centers per Impact-URL eine `AuthorizationException` (HTTP 403).
  * **12 automatische Governance- & Plausibilitäts-Prüfungen:**
    1. SC-Teamleitung ohne RBAC-Leitungsrechte (*Fähigkeit × Mandat*)
    2. Rolle mit RBAC-Leitungsrechten ohne SC-Teamleitungs-Mandat
    3. Aktives Service-Center ohne effektive Teamleitung
    4. Aktives Service-Center ohne aktive Bearbeiter
    5. Vakante organisatorische Stelle mit aktiven Referenzen (Workflows, Beschaffungs-Blueprints, CMDB-Verantwortlichkeiten, untergeordnete besetzte Stellen)
    6. Inaktive organisatorische Stelle mit aktiven Referenzen oder offenen Besetzungen
    7. Leere benutzerdefinierte Gruppe mit aktiven Referenzen (Service-Center, Workflows, IRM-Konnektor)
    8. Inaktive benutzerdefinierte Gruppe mit aktiven Referenzen
    9. LDAP-Gruppen-Mapping auf 4AP-privilegierte Rolle (blockiert beim Sync)
    10. LDAP-Gruppen-Mapping auf inaktives oder vertrauliches Service-Center
    11. Nicht-Staff-Rolle (`requester`/`approver`/`revisor`) mit direkter SC-Zuweisung oder überlappende SC-Quellen (`manual` + `ldap`/`scim`/`irm`)
    12. Ungültige/inaktive Stellvertreter-Regeln in `user_deputies`
  * **Methoden:** `buildSummary()`, `inspectUser()`, `buildEntityImpact()`, `buildInlineImpactMapForEntityType()` sowie `buildCustomGroupUsageSummary()`.
* **Schreibende Gruppen- & Rollen-Aktionen (`CustomGroupService`, `UserService`):**
  * `CustomGroupService` unverändert atomar mit Transaktionshoheit und `AuditLoggerService` (`custom_group_created`, `custom_group_updated`, `custom_group_deleted`).
  * `UserService::assignUsersToRole(AssignUsersToRoleDto): AssignUsersToRoleResultDto` für die Mehrfach-Zuweisung aktiver Benutzer zu einer Zielrolle unter `/admin/roles` (`POST /admin/roles/{id}/users`, `can:user.manage`): erzwingt Fail-Closed-System-Admin-/Subset-Parität, 4AP-Antragsumleitung (`ROLE_ASSIGNMENT`) bei privilegierten Zielrollen, atomaren `MIN_ACTIVE_ADMINS = 2`-TOCTOU-Schutz, Stellvertreter-Deaktivierung bei `requester`/`revisor` sowie vollständige Audit-Protokollierung inkl. bestehender Gruppenmitgliedschaften.

---

## 6. Controller, Views & Routen

* **Web-Controller (`App\Controllers\Admin\*`):**
  * `AccessGovernanceController` (`GET /admin/access-overview`, `can:user.view,service_center.manage,irm.positions.manage,audit.view,system.settings`) – Tabs `overview` (Wirkungskette & Diagnose), `user` (Effektiver Benutzer-Inspektor) und `impact` (Verwendungs- & Impact-Analyse).
  * `CustomGroupController` (`GET /admin/groups`, `can:service_center.manage,user.view,audit.view`; `POST /admin/groups`, `POST /admin/groups/{id}`, `POST /admin/groups/{id}/delete`, `can:service_center.manage`) – eigenständige Verwaltung Benutzerdefinierter Gruppen unter **Benutzer & Zugriff** inkl. Status-Schalter (`is_active`), Multi-Domänen-Verwendungsanzeige (Service-Center, Vorlagen, IRM-Konnektor) und direktem Impact-Sprunglink.
  * `ServiceCenterController`: `GET /admin/service-centers?tab=groups` leitet rückwärtskompatibel per HTTP 302 auf `/admin/groups` weiter; bestehende POST-Routen `/admin/service-centers/groups*` delegieren rückwärtskompatibel an `CustomGroupController`.
  * `RoleController`: `POST /admin/roles/{id}/users` (`can:user.manage`) für die Mehrfach-Zuweisung aktiver Benutzer zu einer Zielrolle per 2-Tab-Modal (`DualListPicker` mit transparenter Gruppen- & Auswirkungsanzeige sowie Übersicht der aktuellen Mitglieder).
* **Navigation (`NavigationService`):**
  * Unter **Benutzer & Zugriff** (`users-access`): neuer oberster Einstieg **Zugriffs-Übersicht** (`/admin/access-overview`) sowie eigenständiger Eintrag **Gruppen** (`/admin/groups`) neben Benutzern, Rollen & Berechtigungen, Stellen-Fallback, Verzeichnisdienst, SSO/MFA und SCIM.
* **Views (`views/*`) & ES6-Module (`public/assets/js/modules/*`):**
  * `views/admin/access_overview/index.php` (mit sauberen CSS-Klassen in `public/assets/css/components.css`, ausschließlich Design-Tokens `var(--*)`, `svg_icon()`, `safe_href()`, keine Inline-Skripte/-Styles)
  * `views/admin/groups/index.php` + ES6-Modul `public/assets/js/modules/admin_groups.js` (DualListPicker, Live-Suche, Modal ohne Inline-JS)
  * Entschlackte `views/admin/service_centers/index.php` (ohne doppelten Gruppen-Tab, mit Sprunglinks auf `/admin/groups` und `/admin/access-overview`)
  * Inline-Auswirkungshinweise & direkte Sprunglinks in `views/admin/users.php`, `views/admin/user_edit.php`, `views/admin/roles.php`, `views/admin/service_centers/index.php`, `views/irm/positions_index.php` und `views/irm/positions_show.php`.
* **Handbücher (DE & EN):**
  * Neues Referenzkapitel **„Zusammenspiel von Benutzern, Rollen, Gruppen, Service-Centern und organisatorischen Stellen (Wirkungsmatrix)“** in `docs/ADMIN_MANUAL.md`, `docs/en/ADMIN_MANUAL.md`, `docs/modules/admin/00_base.md` und `docs/en/modules/admin/00_base.md` (strikt frei von internen Entwicklungs-IDs), direkt verlinkt aus `/admin/access-overview`.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Alle neuen Routen über `AuthMiddleware` + explizite `can:...`-Middleware abgesichert; keinerlei `user_id = 1`- oder `ADMIN`-Fallbacks; System-Admin-Wildcard strikt auf `role_slug === 'admin'` begrenzt.
- [x] **Vertrauliche Service-Center & Revisor-Schreibschutz:** Zentrale Isolation vertraulicher Service-Center im `AccessGovernanceService` (inkl. HTTP 403 bei unbefugtem Direktaufruf per `?entity=service_center&id=...`); `/admin/access-overview` ist rein lesend und `/admin/groups` schützt sämtliche Mutationen mit `can:service_center.manage` + `RevisorReadOnlyMiddleware`.
- [x] **XSS, CSP & GUI-Richtlinien:** Alle Ausgaben über `e()` / `_e()`, alle dynamischen Links über `safe_href()`, null `<script>`/`<style>`/`on*=` in Views, null `#hex`-Farben außerhalb `:root`, null Bootstrap-Klassen, 100 % DE/EN-i18n.
- [x] **Multi-DBMS-Portabilität:** Keine DB-Dialekt-Lock-ins, keine doppelten benannten PDO-Parameter, saubere JSON-Auswertung in PHP.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen und `node --check` für `admin_groups.js`.
- [x] Unit-/Integrationstests in `tests/Unit/AccessGovernanceOverviewAndGroupNavigationTest.php` (User-Inspektor, Impact-Analyse für alle 5 Entitäten, alle Governance-Konflikt-Checks, Fail-Closed-Isolation vertraulicher Service-Center, Gruppen-Entflechtung & Redirect `/admin/service-centers?tab=groups`, NavigationService-Sichtbarkeit & RBAC, View-Invarianten).
- [x] Aktualisierte Navigation- & SC-Tests (`AdminNavigationAndSettingsRestructuringTest`, `ServiceCenterErgonomicsAndTransferNotificationsTest`).
- [x] Vollständige Synchronisation von `docs/TECHNICAL_DOCUMENTATION.md`, `docs/en/TECHNICAL_DOCUMENTATION.md`, `docs/ADMIN_MANUAL.md`, `docs/en/ADMIN_MANUAL.md`, `docs/modules/admin/00_base.md`, `docs/en/modules/admin/00_base.md`, `docs/roadmap.md`, `docs/FolderTree.md`, `lang/{de,en}/*` und `CHANGELOG.md`.
- [x] `php bin/verify_docs.php` (`Alle 15 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
