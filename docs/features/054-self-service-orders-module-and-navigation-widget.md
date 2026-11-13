# [F-054] Abschaltbares Modul „Aufträge“ & Startseiten-Widget „Navigation & Schnellzugriff“

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Service Request Management, Service Configuration Management
* **Verwandte Features:** F-019 (Modulverwaltung & Vier-Augen-Prinzip), Dashboard-Widget-Konfiguration

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Werden in den Systemeinstellungen die meisten Module deaktiviert (z. B. Ticketing, IRM, KB), verbleiben für einfache Benutzer (Requester) in der Sidebar nur noch die Punkte **„Startseite“** und **„Meine Aufträge“**.
* Die Auftragsansicht (`/orders`) ist fachlich ein Fallback für inaktives Ticketing und speist sich ausschließlich aus IRM-Daten. Organisationen, die sie nicht nutzen, können sie bisher nicht abschalten.
* Die Startseite bietet bei schlanker Modulkonfiguration kaum Orientierung. Ein Widget, das die verfügbaren Sidebar-Bereiche als Kacheln darstellt, schafft einen klaren Einstieg.

### User Stories
* **Als Administrator** möchte ich **das Modul „Aufträge“ (Self-Service-Auftragsansicht) deaktivieren**, damit **Benutzer keine leeren oder ungenutzten Menüpunkte sehen**.
* **Als Requester** möchte ich **auf der Startseite alle mir zur Verfügung stehenden Bereiche als Kacheln sehen**, damit **ich ohne die Sidebar schnell an mein Ziel gelange**.
* **Als Administrator** möchte ich **das Navigations-Widget global ein- und ausschalten**, damit **die Startseite zur Organisation passt**.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden **keine neuen Permission-Slugs** eingeführt. Das Navigations-Widget zeigt exakt die Menüpunkte, die der jeweilige Benutzer auch in der Sidebar sieht (identische Modul- und RBAC-Prüfung über den `NavigationService`).

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Schaltet Modul `self_service_orders` (Vier-Augen-Prinzip) und Widget `navigation_tiles` (`system.settings`) | – |
| **Teamlead** | Sieht Widget-Kacheln gemäß eigener Sidebar | – |
| **Agent** | Sieht Widget-Kacheln gemäß eigener Sidebar | – |
| **Approver** | Sieht Widget-Kacheln gemäß eigener Sidebar | – |
| **Requester** | Sieht Widget-Kacheln gemäß eigener Sidebar; „Aufträge“ nur bei aktivem Modul | – |
| **Revisor** | Sieht Widget-Kacheln gemäß eigener Sidebar (Lesezugriff) | – |

---

## 3. Datenbank-Design & Migrationen

Keine Migration erforderlich. Der Modulstatus wird wie alle Module in `system_settings` (`module.self_service_orders.enabled`) bzw. über die Vier-Augen-Tabelle `module_activation_requests` (`module_key VARCHAR(50)`) gespeichert. Der Widget-Status liegt unter `dashboard.navigation_tiles`.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Backed Enums (`App\Enums\*`):**
  * `SystemModule::SELF_SERVICE_ORDERS = 'self_service_orders'` (Label „Self-Service-Aufträge & Anträge“, Icon `file-text`, ENV `MODULE_SELF_SERVICE_ORDERS_ENABLED`, Standard: aktiv).
* **Data Transfer Objects (`App\DTOs\Navigation\*`, `readonly class`):**
  * `NavigationItemDto` (`label`, `href`, `isActive`).
  * `NavigationGroupDto` (`id`, `title`, `icon`, `isOpen`, `items: list<NavigationItemDto>`, `hasActiveItem()`).
  * `NavigationContextDto` (`currentPath`, `currentTab`, `roleSlug`, `userId`).
* **Models / Repositories:** keine neuen.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Neuer Service `App\Services\NavigationService`:**
  * `buildForContext(NavigationContextDto $ctx): list<NavigationGroupDto>` – Single Source of Truth für alle Sidebar-Gruppen inkl. Modul- und RBAC-Bedingungen.
  * `buildForCurrentRequest(): list<NavigationGroupDto>` – erzeugt den Kontext aus Session/Request (für Views).
  * Konstruktor-Injektion von Modul-Prüfung (`ModuleManagementService`), Berechtigungsprüfung (Callable, Standard `Session::hasPermission`) und MIM-Responder-Prüfung (Callable) für Testbarkeit.
* **`ModuleManagementService`:** neues Widget `navigation_tiles` (ohne Modulabhängigkeit, Standard aktiv). Umschalten über bestehendes `setDashboardWidget()` mit Audit-Eintrag `dashboard_widget_toggled`.
* **Modul `self_service_orders`:** Umschaltung über das bestehende Vier-Augen-Verfahren (`module_state_change_requested/approved/changed`).

---

## 6. Controller, Views & API-Endpunkte

* **Sidebar (`views/partials/sidebar.php`):** rendert ausschließlich die DTOs des `NavigationService` (Markup, `data-nav-id`, Open-State und JS unverändert).
* **Gruppe „Aufträge“ (`data-nav-id="orders"`):** nur bei inaktivem Ticketing **und** aktivem Modul `self_service_orders`. Ist das Modul aus, entfällt die Gruppe vollständig (inkl. „Rechte beantragen“, „Genehmigungen“, „Bereitstellung“).
* **Route `GET /orders`:** zusätzlich durch `ModuleEnabledMiddleware('self_service_orders')` geschützt → 403-Seite „Funktion nicht aktiviert“.
* **Startseite (`views/dashboard/index.php`):**
  * Kachel „Meine Aufträge“ nur bei aktivem Modul.
  * Neues Widget `navigation_tiles` (Partial `views/dashboard/partials/navigation_tiles.php`) unterhalb von Suche/Aktionskacheln und oberhalb der Statistiken: eine Kachel je Sidebar-Gruppe (Icon, Titel, Unterpunkte als Links) inkl. Administration, ohne den Punkt „Startseite“.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen.
- [x] Keine Superglobals außerhalb der Controller-Schicht (Ausnahme: `buildForCurrentRequest()` als View-Adapter analog zum bisherigen Sidebar-Partial).
- [x] Jede schreibende Änderung (Modul-/Widget-Schalter) erzeugt atomar einen `audit_logs`-Eintrag.
- [x] Sidebar zeigt bei deaktiviertem Modul `self_service_orders` keine Gruppe `orders`; `/orders` liefert 403.
- [x] Navigations-Widget enthält dieselben Gruppen wie die Sidebar (ohne „Startseite“).
- [x] Unit-Tests `tests/Unit/NavigationServiceAndOrdersModuleTest.php` erfolgreich.
