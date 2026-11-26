# [F-067] Konfigurierbare Sichtbarkeit der Benutzer-Handbücher für Administratoren

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Knowledge Management, Service Desk, Continual Improvement
* **Verwandte Features:** F-019 (Modulare Architektur), F-037 (Einheitliches Dokumentations-Center), F-060 (Modulare Modul-Handbücher)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bislang richtet sich die Sichtbarkeit der Benutzer-Handbücher im Dokumentations-Center (`/documentation/user`) ausschließlich nach dem technischen Aktivierungsstatus der Systemmodule (`SystemModule`) sowie der statischen Rollen-Whitelist. In der Praxis werden jedoch manche Module ausschließlich im Hintergrund für Hilfsfunktionen aktiviert – beispielsweise das IRM-Modul, um organisatorische Stellen in anderen Modulen (Genehmigungen, Anwendungsbeschaffung) zu nutzen, ohne dass Endanwender das IRM-Berechtigungsportal verwenden. In solchen Szenarien verwirren irrelevante Modul-Handbücher oder interne Referenzdokumente (z. B. `roadmap.md`, `PERMISSIONS.md`) die Anwender.

Mit F-067 erhalten Administratoren eine zentrale, granulare Sichtbarkeitssteuerung für alle anwenderseitigen Dokumente (Master-Dokumente, Rollen-Handbücher und Modul-Handbücher).

### User Stories
* **Als Administrator** möchte ich im Tab „Dokumentation“ der Systemeinstellungen jedes anwenderseitige Handbuch einzeln ein- oder ausblenden können, damit Endanwender und Bearbeiter nur die für unseren Betrieb relevanten Handbücher sehen.
* **Als Administrator** möchte ich, dass beim Ausblenden eines Modul-Handbuchs (z. B. IRM) auch die zugehörigen Abschnitte im Gesamt-Benutzerhandbuch (`USER_MANUAL.md`) automatisch ausgeblendet werden, damit keine widersprüchlichen Anleitungen verbleiben.
* **Als Administrator** möchte ich, dass deaktivierte Systemmodule automatisch ausgeblendet bleiben und mir der Modulstatus im Konfigurationsbereich transparent angezeigt wird.
* **Als Administrator** oder **Revisor** möchte ich im administrativen Dokumentations-Center (`/documentation/admin`) weiterhin jederzeit uneingeschränkten Zugriff auf alle Handbücher behalten.
* **Als Melder oder Bearbeiter** möchte ich keine toten Dokumentations-Links in der Sidebar oder Wissensdatenbank sehen, falls für meine Rolle kein einziges Handbuch freigegeben ist.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Berechtigungs-Slugs benötigt; die Konfiguration nutzt die bestehende Administrationsberechtigung `system.settings`.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf alle Dokumente (`/documentation/admin`) sowie Konfiguration der Sichtbarkeit unter `/admin/settings?tab=documentation` (`system.settings`). | – |
| **Revisor** | Ungefilterter Revisionszugriff auf alle Handbücher in `/documentation/admin`, unabhängig von Modul- und Sichtbarkeitsschaltern. | – |
| **Teamlead / Agent / Approver / Asset-Manager / Requester** | Sehen in `/documentation/user` ausschließlich die Schnittmenge aus eigener Rollen-Whitelist, aktivem Systemmodul und aktiver Admin-Sichtbarkeit. | – |

---

## 3. Datenbank-Design & Migrationen

Es ist **keine** neue Datenbank-Migration erforderlich. Die Konfiguration wird datenbankübergreifend portabel (MySQL/MariaDB, PostgreSQL, MS SQL Server, SQLite) in der bestehenden Tabelle `system_settings` unter dem Schlüssel `documentation.user_visibility` als JSON-Objekt (`{"hidden_docs": ["modules/user/04_irm.md", ...]}`) gespeichert.

Durch die Speicherung der explizit ausgeblendeten Dokumentpfade (`hidden_docs`) gilt für alle bestehenden Installationen und künftig neu hinzukommenden Handbücher automatisch der Default **„sichtbar“** (`true`), sofern das zugehörige Systemmodul aktiv ist.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, typisierte `readonly class` DTOs, klare Schichtentrennung):

* **Data Transfer Objects (`App\DTOs\Documentation\*`, `readonly class`):**
  * `DocumentationVisibilityItemDto`: Repräsentiert ein konfigurierbares Anwender-Dokument inkl. `path`, `title`, `category`, `categoryLabel`, `requiredModule`, `adminEnabled`, `isModuleActive` und `effectiveVisible`.
  * `SaveDocumentationVisibilityDto`: Kapselt die zu speichernde Sichtbarkeits-Map (`array<string, bool> $visibilityMap`), `actorUserId`, `ipAddress` und `userAgent`.
* **Repositories (`App\Repositories\ModuleRepository`):**
  * Ergänzung um generische, Multi-DBMS-kompatible Methoden `getRawSetting(string $settingKey): ?string` und `setRawSetting(string $settingKey, string $value, DateTimeImmutable $nowUtc): void` für strukturierte Einträge in `system_settings`.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5 & 7**:

* **Neuer Service (`App\Services\DocumentationVisibilityService`):**
  * Verwaltet den kanonischen Katalog aller 23 konfigurierbaren Anwender-Dokumente:
    * **Master-Dokumente (3):** `USER_MANUAL.md`, `PERMISSIONS.md`, `roadmap.md`
    * **Rollen-Handbücher (4):** `user_manual/01_requester_guide.md` – `04_itil_specialist_guide.md`
    * **Modul-Handbücher (16):** `modules/user/00_base.md` (Basiskomponente) sowie alle 15 `SystemModule::userManualDocPath()`-Dokumente
  * Stellt die zentrale Rollen- und Sichtbarkeitsauflösung bereit (`getAllowedDocsForRole()`, `isDocumentVisibleForUsers()`, `isModuleUserManualVisible()`, `hasAnyVisibleDocsForRole()`).
  * Invariante: `effectiveVisible = adminEnabled && ($requiredModule === null || $moduleService->isEnabled($requiredModule))`.
  * Request-lokaler In-Memory-Cache mit `clearCache()` nach schreibenden Änderungen.
* **Atomare Transaktionen & Audit-Log (`AuditLogRepository`):**
  * `saveVisibility(SaveDocumentationVisibilityDto $dto)` speichert `documentation.user_visibility` und protokolliert die Änderung atomar innerhalb einer Transaktion im `AuditLogRepository` (`entity_type = 'system_settings'`, `action = 'documentation_visibility_updated'`, `old_values` / `new_values` mit den ausgeblendeten Dokumentpfaden).
  * Kein Vier-Augen-Prinzip erforderlich (analog zur Dashboard-Widget-Steuerung).

---

## 6. Controller, Views & Endpunkte

* **Web-Controller (`App\Controllers\*`) & Routen (`app/Config/routes.php`):**
  * `POST /admin/settings/documentation/visibility` → `SystemSettingsController::saveDocumentationVisibility` (Middleware: `AuthMiddleware`, `can:system.settings`, CSRF-geschützt).
  * `DocumentationController`: Delegiert Rollen- und Sichtbarkeitsprüfung an `DocumentationVisibilityService`; filtert `USER_MANUAL.md`-Kapitel anhand von `isModuleUserManualVisible()`; wählt bei ausgeblendeter `USER_MANUAL.md` automatisch das erste sichtbare Dokument der Rolle und rendert bei 0 sichtbaren Dokumenten einen sauberen Leerzustand statt einer Weiterleitungsschleife.
* **Views (`views/*`):**
  * `views/admin/settings/index.php` (Tab `tab-documentation`): Gruppierte Checkbox-Liste oberhalb des Dokumentations-Explorers (Master, Rollen-Handbücher, Modul-Handbücher) mit Modulstatus-Badges und Speichern-Button (strikt nach `docs/gui_guidelines.md`).
  * `views/admin/settings/documentation.php`: Unterstützung für den Leerzustand, falls für die Benutzerrolle 0 Dokumente freigegeben sind.
  * `views/partials/sidebar.php` & `views/kb/index.php`: Einstiegs-Links auf `/documentation` werden über den View-Helper `has_visible_documentation()` ausgeblendet, wenn für die aktuelle Rolle 0 Dokumente sichtbar sind.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen.
- [x] Keine Superglobals außerhalb der Controller-Schicht; Übergabe per `readonly class` DTOs.
- [x] Speichern der Sichtbarkeit erzeugt atomar einen `audit_logs`-Eintrag (`documentation_visibility_updated`).
- [x] Ausgeblendete Modul-Handbücher entfernen auch die entsprechenden Kapitel und TOC-Einträge in `USER_MANUAL.md`.
- [x] Deaktivierte Systemmodule bleiben automatisch ausgeblendet; Admins und Revisoren behalten Vollzugriff in `/documentation/admin`.
- [x] Bei ausgeblendeter `USER_MANUAL.md` erfolgt ein automatischer Fallback auf das erste sichtbare Dokument; bei 0 sichtbaren Dokumenten werden Sidebar-/KB-Links ausgeblendet und `/documentation/user` zeigt einen Leerzustand.
- [x] Unit-Tests unter `tests/` sowie `php bin/verify_docs.php && php bin/test.php` erfolgreich.
