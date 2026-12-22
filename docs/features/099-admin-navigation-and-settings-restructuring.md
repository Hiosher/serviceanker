# [F-099] Strukturierte Admin-Navigation, getrennte Plattform-/Systembetrieb-Einstellungen & modulnahe Fachkonfiguration

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Design, Continual Improvement, Service Desk, Architecture Management
* **Verwandte Features:** F-008, F-009, F-014, F-016, F-019, F-036, F-037, F-046, F-052, F-054, F-058, F-062, F-067, F-074, F-094, F-098

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Durch den schrittweisen Funktionsausbau haben sich zwei strukturelle Unübersichtlichkeiten in der Administration gebildet:
1. Die Sidebar-Gruppe **„Administration“** mischt zehn heterogene Bereiche (Benutzer/Rollen/LDAP/SSO/SCIM, E-Mail, öffentliche Status-Page „Status & Wartung“, Datenschutz, ein redundanter Link „Dokumentation“ zusätzlich zum Sidebar-Footer sowie „Systemeinstellungen“).
2. Die Seite `/admin/settings` vereint 11–12 mehrzeilig umbrechende Tabs aus drei völlig unterschiedlichen Domänen: globale Plattform-/Oberflächen-Einstellungen (mit *Sprache & Lokalisierung* versteckt im Technik-Tab *Komponenten & Lifecycle*), technischer Systembetrieb (Diagnose, Wartungsmodus, SSL, DB-Migration), ein zweiter eingebetteter Dokumentations-Viewer **sowie** drei fachmodul-spezifische Einstellungen (*Ticket-Statusübergänge*, *CSAT*, *Beschaffungs-PDF*) plus ein bedingter 12. Tab (*Organisatorische Stellen*). Außerdem kollidiert der Sidebar-Titel *„Status & Wartung“* begrifflich mit dem Tab *„Wartungsmodus“*.

Mit **F-099** wird die gesamte Administrations-Navigation nach klaren Domänen entflochten und `/admin/settings` nach dem Prinzip **„Plattform & Oberfläche“ vs. „Systembetrieb & Technik“** (Variante A) sowie modulnahen Fachkonfigurationen neu geordnet.

### User Stories
* **Als Administrator** möchte ich Benutzer-, Rollen- und Anmelde-Themen (LDAP, SSO/MFA, SCIM) in einer eigenen Sidebar-Gruppe **„Benutzer & Zugriff“** finden, getrennt vom Systembetrieb, damit ich Identitäts- und Zugangsverwaltung auf einen Blick finde.
* **Als Administrator** möchte ich unter **„System & Betrieb“** klar zwischen **„Plattform & Oberfläche“** (Module, Farben, Sprache, Startseite, Handbuch-Sichtbarkeit) und **„Systembetrieb & Technik“** (Systemzustand, Wartungsmodus, SSL/TLS, Datenbank) unterscheiden, ohne mehrzeilige Tab-Leisten oder doppelte Dokumentations-Viewer.
* **Als Administrator** möchte ich *Sprache & Region* direkt als eigenen Tab unter *Plattform & Oberfläche* finden statt versteckt im Technik-Diagnose-Tab.
* **Als Administrator** möchte ich fachmodul-spezifische Einstellungen dort pflegen, wo das Modul verwaltet wird: *Ticket-Statusübergänge* als eigene Ansicht unter *Service-Konfiguration* (`/admin/transitions`), *CSAT-Einstellungen* als Tab direkt unter `/admin/csat?tab=settings` und *Compliance-PDF* als Tab direkt unter *Beschaffungs-Konfiguration* (`/admin/app-procurement/blueprints?tab=pdf`).
* **Als Administrator** möchte ich, dass alte Lesezeichen und Links (`/admin/settings`, `/admin/settings?tab=...`, `/admin/documentation`) ohne 404 auf das neue Ziel weiterleiten.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Berechtigungen eingeführt; sämtliche bestehenden RBAC- und Read-Only-Revisor-Schranken bleiben unverändert und fail-closed wirksam.

| Rolle | Berechtigung / Sichtbarkeit | Betroffene Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf *Benutzer & Zugriff*, *System & Betrieb* (*Plattform & Oberfläche*, *Systembetrieb & Technik*), `/admin/transitions`, `/admin/csat?tab=settings`, `/admin/app-procurement/blueprints?tab=pdf` | `system.settings`, `user.view`, `role.manage`, `ldap.view`, `auth_security.view`, `scim.view`, `mail.manage`, `service_status.manage`, `gdpr.execute`, `csat.view`, `procurement.blueprint.manage` |
| **Teamlead** | Sieht weiterhin nur freigegebene Fach-/Betriebsbereiche (z. B. `/admin/csat` ohne Einstellungs-Tab, `/admin/services`, `/admin/mail` je nach Rechten) | unverändert |
| **Agent** | Keine administrativen Gruppen sichtbar | unverändert |
| **Approver** | Keine administrativen Gruppen sichtbar | unverändert |
| **Requester** | Keine administrativen Gruppen sichtbar | unverändert |
| **Revisor** | Strikt schreibgeschützt (`is_revisor()`): Einstellungs-Tabs auf `/admin/csat` und `/admin/app-procurement/blueprints` bleiben ausgeblendet und serverseitig fail-closed auf die Lese-Tabs begrenzt | `audit.view`, `csat.view`, `irm.audit.view` |

---

## 3. Datenbank-Design & Migrationen

Keine Datenbank-Migrationen erforderlich. Alle bestehenden Schlüssel in `system_settings` bleiben unverändert.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* Keine neuen Enums, Models oder Repositories erforderlich.
* Bestehende DTOs (`NavigationGroupDto`, `NavigationItemDto`, `NavigationContextDto`, `CsatConfigurationDto`, `AppearanceSettingsDto`, `LocalizationSettingsDto`, `TicketStateMachineConfigDto`, `SaveProcurementPdfSettingsDto`) werden unverändert weiterverwendet.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Betroffener Service (`App\Services\NavigationService`):**
  * Neue Sidebar-Gruppe `users-access` (**Benutzer & Zugriff** / *Users & Access*, Icon `users`): *Benutzer* (`/admin/users`), *Rollen & Berechtigungen* (`/admin/roles`, mit 4AP-Badge), bedingt *Organisatorische Stellen* (`/admin/settings/positions` bei deaktiviertem IRM-Modul), *Verzeichnisdienst* (`/admin/ldap`), *SSO & MFA* (`/admin/security/sso`) und *SCIM 2.0 Provisioning* (`/admin/scim`, bei aktivem SCIM-Modul).
  * Verschlankte Sidebar-Gruppe `administration` (**System & Betrieb** / *System & Operations*, Icon `settings`): *E-Mail* (`/admin/mail`), *Status-Page & Meldungen* (`/admin/services`), *Datenschutz & Bereinigung* (`/admin/gdpr`), *Plattform & Oberfläche* (`/admin/settings/platform`) und *Systembetrieb & Technik* (`/admin/settings/system`). Der redundante Punkt *Dokumentation* entfällt zugunsten des Sidebar-Footers (`/documentation`).
  * Aktualisierte Sidebar-Gruppe `service-config` (**Service-Konfiguration**): *Ticket-Statusübergänge* verweist direkt auf `/admin/transitions`, *Beschaffungs-Konfiguration* auf `/admin/app-procurement/blueprints` (in logischer Reihenfolge: Service-Center, Kategorien, Ticket-Vorlagen, Statusübergänge, Fristen & SLAs, Change-Konfiguration, Beschaffungs-Konfiguration, Schwachstellenmanagement).
* **Audit-Trail:** Sämtliche Speicheraktionen delegieren unverändert an die bestehenden atomaren Service-Methoden (`ModuleManagementService`, `ColorSchemeService`, `LocaleService`, `DocumentationVisibilityService`, `TicketStateMachine`, `MaintenanceModeService`, `SslCertificateService`, `CsatService`, `AppProcurementPdfService`).

---

## 6. Controller, Views & API-Endpunkte

### Web-Controller & Routen (`app/Config/routes.php`)
* **Neue kanonische Routen:**
  * `GET /admin/settings/platform` → `SystemSettingsController::platform()` (`can:system.settings,system.modules.manage`) – 5 Tabs: `modules`, `appearance`, `localization`, `dashboard`, `documentation` (nur Handbuch-Sichtbarkeit + Link ins Dokumentations-Center).
  * `GET /admin/settings/system` → `SystemSettingsController::system()` (`can:system.settings`) – 4 Tabs: `system`, `maintenance`, `ssl`, `database`.
  * `GET /admin/transitions` → `SystemSettingsController::transitions()` (`can:system.settings`, `module:ticketing`) – eigenständige Seite für Ticket-Statusübergänge.
* **Erweiterte Modul-Hubs:**
  * `GET /admin/csat` (`CsatController::index()`) – 2 Tabs via `.orders-tabs-nav`: `overview` (Auswertung) & `settings` (globale CSAT-Einstellungen, nur für Nicht-Revisor mit `system.settings`). `GET/POST /admin/csat/settings` leiten auf `/admin/csat?tab=settings`.
  * `GET /admin/app-procurement/blueprints` (`AppProcurementBlueprintController::index()`) – 2 Tabs via `.orders-tabs-nav`: `blueprints` (Prozess-Blueprints) & `pdf` (Compliance-PDF-Metadaten, nur für Nicht-Revisor mit `system.settings`).
  * `GET /admin/settings/positions` (`PositionController::index()`) – rendert bei deaktiviertem IRM-Modul direkt `views/irm/positions_index.php` statt Redirect in einen Settings-Tab; bei aktivem IRM Redirect auf `/irm/positions`.
* **Rückwärtskompatible Redirect-Weiche (`GET /admin/settings`):**
  * `SystemSettingsController::index()` leitet sämtliche bisherigen `?tab=...`-Aufrufe deterministisch auf die neuen Zielrouten weiter (`modules`/`appearance`/`localization`/`dashboard`/`documentation` → `/admin/settings/platform?tab=...`, `system`/`maintenance`/`ssl`/`database` → `/admin/settings/system?tab=...`, `transitions` → `/admin/transitions`, `csat` → `/admin/csat?tab=settings`, `procurement` → `/admin/app-procurement/blueprints?tab=pdf`, `positions` → `/irm/positions` bzw. `/admin/settings/positions`, Default → `/admin/settings/platform`).
  * Alle bestehenden `POST /admin/settings/*`-Endpunkte sowie `/admin/modules`, `/admin/settings/modules`, `/admin/documentation` und `/admin/settings/documentation` bleiben als kompatible Routen erhalten und leiten nach Ausführung auf die neuen Ziel-URLs weiter.

### Views (`views/`)
* **Neu:**
  * `views/admin/settings/platform.php` – Plattform & Oberfläche (5 einzeilige Tabs, ohne Header-Relikte, ohne doppelten Markdown-Viewer).
  * `views/admin/settings/system.php` – Systembetrieb & Technik (4 einzeilige Tabs, ohne Lokalisierungs-Karte).
  * `views/admin/transitions/index.php` – eigenständige Ansicht für Ticket-Statusübergänge mit `.page-toolbar`.
* **Erweitert / Angepasst:**
  * `views/admin/csat/index.php` (Tab-Navigation `overview` / `settings` + eingebettetes Einstellungsformular).
  * `views/admin/procurement_blueprints/index.php` (Tab-Navigation `blueprints` / `pdf` + Compliance-PDF-Formular).
  * `views/admin/procurement_blueprints/form.php`, `views/admin/service_centers/index.php`, `views/admin/scim/index.php`, `views/admin/security/sso.php`, `views/admin/llm/index.php`, `views/dashboard/index.php`, `views/layouts/app.php`, `views/errors/module_disabled.php`, `views/irm/positions_show.php` (aktualisierte Ziel-Links).
* **Entfernt:**
  * `views/admin/settings/index.php` (monolithische 2.675-Zeilen-View vollständig in `platform.php`, `system.php`, `transitions/index.php`, `csat/index.php` und `procurement_blueprints/index.php` aufgeteilt).

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Alle neuen GET-Routen (`/admin/settings/platform`, `/admin/settings/system`, `/admin/transitions`) sind über `AuthMiddleware` + `can:*` (und `module:ticketing` für `/admin/transitions`) geschützt. In `/admin/csat` und `/admin/app-procurement/blueprints` sind die Einstellungs-Tabs serverseitig fail-closed auf `!Session::isReadOnlyRevisor() && Session::hasPermission('system.settings')` beschränkt.
- [x] **Wartungsmodus & Demo-Modus:** Da die neuen Routen unter `/admin/settings/*` liegen, greifen `MaintenanceModeMiddleware` (`str_starts_with($path, '/admin/settings')`) sowie sämtliche `DemoMode::BLOCKED_WRITE_PREFIXES` (`/admin/settings/ssl`, `/admin/settings/https`, `/admin/settings/maintenance`) unverändert lückenlos.
- [x] **XSS, CSP & GUI-Richtlinien:** Keine Inline-Skripte/-Styles, alle Ausgaben via `e()`/`_e()`, dynamische Links via `safe_href()`, keine `#hex`-Farbliterale, 100 % DE/EN-i18n-Parität.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen geänderten PHP-Klassen.
- [x] Alle bestehenden POST-Endpunkte und alten `?tab=...`-URLs funktionieren rückwärtskompatibel über deterministische Weiterleitungen.
- [x] `NavigationService` rendert die vier klar getrennten Admin-Gruppen (*Service-Konfiguration*, *Automatisierung & KI*, *Benutzer & Zugriff*, *System & Betrieb*) inkl. korrektem Active-State und 4AP-Badge.
- [x] Neue und aktualisierte Unit-Tests unter `tests/Unit/` (inkl. `AdminNavigationAndSettingsRestructuringTest.php`) bestehen ohne Fehler.
- [x] `php bin/verify_docs.php` (`Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) laufen fehlerfrei durch.
