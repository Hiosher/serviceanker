# [F-044] Zentrales Kategorien-Management & n:m Service-Center-Zuordnung

* **Status:** 📝 Konzeption / Geplant
* **ITIL v4 Practice:** Service Request Management, Incident Management, Knowledge Management, Service Desk, Continual Improvement
* **Verwandte Features:** [F-001](001-ticket-templates-webgui.md) (Service- & Incident-Vorlagen), [F-002](002-service-centers-esm.md) (Multi-Service-Center ESM), [F-032](032-canned-responses-and-macros.md) (Textbausteine & Makros)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Aktuell existieren in ServiceAnker Kategorien nur als unvalidierte Freitexte (`VARCHAR(100)` in `tickets`, `service_catalog_items`, `canned_responses`) oder als statisch im Quellcode verdrahtete PHP-Arrays (in der Wissensdatenbank `views/kb/index.php`). Dies führt zu mehreren gravierenden Nachteilen im Enterprise-Betrieb:
1. **Inkonsistenz & Schreibfehler:** Durch manuelle Freitexteingaben entstehen Dubletten (z. B. *„Hardware“*, *„Hardware & PC“*, *„hardware“*), die Auswertungen, Dashboards und SLAs verfälschen.
2. **Fehlende fachliche Trennung im ESM:** Verschiedene Service-Center (z. B. *IT*, *Personal/HR*, *Organisation/Facility*) operieren in gänzlich unterschiedlichen Fachdomänen. Ein HR-Sachbearbeiter benötigt Kategorien wie *Gehaltsabrechnung*, *Arbeitszeugnis* oder *Elternzeit*, während der IT-Support *Netzwerk*, *Hardware* und *Cloud-Dienste* benötigt.
3. **Unübersichtliche Formulare:** Beim Anlegen von Vorlagen oder Erfassen von Tickets sehen Melder und Bearbeiter bisher entweder alle unsortierten Kategorien oder müssen sie frei eintippen.
4. **Keine zentrale Administration:** Administratoren können veraltete Kategorien nicht deaktivieren, ohne historische Daten zu beschädigen, und keine Sortierreihenfolgen oder Icons festlegen.

Mit **F-044** erhält ServiceAnker eine relationale, zentrale Kategorienverwaltung mit n:m-Verknüpfung zu Service-Centern. Eine Kategorie kann flexibel genau einem, mehreren ausgewählten (z. B. IT und Facility teilen sich *„Arbeitsplatz & Ergonomie“*) oder via Flag `is_global` allen Service-Centern zur Verfügung gestellt werden. Formulare und Auswahllisten filtern automatisch anhand des gewählten Service-Centers.

### User Stories
* **Als Administrator** möchte ich unter `/admin/categories` Kategorien zentral anlegen, mit Icons/Farben versehen und flexibel n:m Service-Centern zuweisen oder als global kennzeichnen, um einen konsistenten Stammdatenkatalog sicherzustellen.
* **Als Template-Ersteller (Admin/Teamlead)** möchte ich beim Erstellen einer Vorlage für ein bestimmtes Service-Center (z. B. IT) nur die Kategorien auswählen können, die mit diesem Service-Center verknüpft oder global sind, um Fehlkonfigurationen zu vermeiden.
* **Als Agent / Dispatcher** möchte ich bei der manuellen Incident-Erfassung oder beim Ändern eines Tickets nur zum ausgewählten Service-Center passende Kategorien im Dropdown sehen, um Tickets schnell und fehlerfrei zu klassifizieren.
* **Als Redakteur der Wissensdatenbank** möchte ich KB-Artikeln saubere, zentral gepflegte Kategorien zuweisen, die nach Service-Centern gefiltert werden können.
* **Als Revisor** möchte ich alle Anlage-, Änderungs- und Löschvorgänge an Kategorien und deren Service-Center-Zuordnungen lückenlos im Audit-Trail nachvollziehen können.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Berechtigungs-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Kategorien erstellen, bearbeiten, aktivieren/deaktivieren, n:m Service-Centern zuordnen, löschen. | `category.manage`, `category.view` |
| **Teamlead** | Lesezugriff auf Kategorien und deren Zuordnungen; Nutzung in Vorlagen. | `category.view` |
| **Agent** | Lesezugriff zur Klassifizierung von Tickets, KB-Artikeln und Textbausteinen. | `category.view` |
| **Approver** | Lesezugriff zur Einsicht in Vorgangs-Klassifizierungen. | `category.view` |
| **Requester** | Indirekte Nutzung gefilterter Kategorien bei Self-Service-Meldungen & KB-Suche. | – (über Session/Public-Scope) |
| **Revisor** | Revisionssicherer Lesezugriff auf Kategorien und deren vollständigen Audit-Trail. | `category.view`, `audit.view` |

Neue Permission-Slugs:
* `category.manage` – Kategorien zentral verwalten, Service-Center zuweisen und sortieren.
* `category.view` – Kategorien und Verknüpfungen einsehen (für API, Selektoren und Filter).

---

## 3. Datenbank-Design & Migrationen

Das Datenmodell implementiert die **3. Normalform**, Foreign-Key-Integrität mit kaskadierender Bereinigung der Zuordnungen und Audit-Konformität:

```sql
-- ----------------------------------------------------------------------------
-- 1. Tabelle: ticket_categories (Zentraler Kategorien-Stamm)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ticket_categories` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL COMMENT 'Anzeigename der Kategorie, z.B. Netzwerk & VPN',
    `slug` VARCHAR(100) NOT NULL UNIQUE COMMENT 'Technischer Schlüssel für Filter & APIs',
    `description` VARCHAR(255) NULL COMMENT 'Optionale Beschreibung / Ausfüllhinweis',
    `icon` VARCHAR(50) NOT NULL DEFAULT 'folder' COMMENT 'Tabler/Lucide Icon-Bezeichnung',
    `color` VARCHAR(20) NOT NULL DEFAULT 'slate' COMMENT 'Farb-Badge (z.B. blue, green, amber, red, purple, slate)',
    `is_global` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = In allen Service-Centern verfügbar, 0 = nur via category_service_centers verknüpfte',
    `applies_to_tickets` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = In Incidents & Service Requests auswählbar',
    `applies_to_kb` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = In der Wissensdatenbank (KB) auswählbar',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Aktiv, 0 = Archiviert/Deaktiviert (bestehende Tickets behalten Wert)',
    `sort_order` INT NOT NULL DEFAULT 0 COMMENT 'Reihenfolge in Dropdowns',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_cat_active_sort` (`is_active`, `sort_order`, `name`),
    INDEX `idx_cat_global` (`is_global`),
    INDEX `idx_cat_scopes` (`applies_to_tickets`, `applies_to_kb`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabelle: category_service_centers (n:m Zuordnung)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `category_service_centers` (
    `category_id` INT UNSIGNED NOT NULL,
    `service_center_id` INT UNSIGNED NOT NULL,
    `assigned_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`category_id`, `service_center_id`),
    INDEX `idx_csc_sc` (`service_center_id`),
    CONSTRAINT `fk_csc_cat` FOREIGN KEY (`category_id`) REFERENCES `ticket_categories` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_csc_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Optionale Fremdschlüssel-Erweiterung für Zieltabellen
-- ----------------------------------------------------------------------------
-- Abwärtskompatibel: category_id als optionaler FK in tickets, service_catalog_items, kb_articles
-- Bestehendes VARCHAR(100) category Feld bleibt zunächst als synchronisierter Anzeigename/Fallback erhalten.
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Models (`App\Models\*`):**
  * `App\Models\TicketCategory`:
    * `public int $id`
    * `public string $name`
    * `public string $slug`
    * `public ?string $description`
    * `public string $icon`
    * `public string $color`
    * `public bool $isGlobal`
    * `public bool $appliesToTickets`
    * `public bool $appliesToKb`
    * `public bool $isActive`
    * `public int $sortOrder`
    * `public array $serviceCenterIds` (Liste der zugeordneten IDs)
    * `public DateTimeImmutable $createdAt`
    * `public DateTimeImmutable $updatedAt`
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `SaveCategoryDto`: Kapselt `name`, `slug`, `description`, `icon`, `color`, `isGlobal`, `appliesToTickets`, `appliesToKb`, `isActive`, `sortOrder`, `array $serviceCenterIds`.
  * `CategoryFilterDto`: Für Such- und Filterabfragen (`?service_center_id=...&scope=tickets&active_only=1`).
* **Repositories (`App\Repositories\*`):**
  * `TicketCategoryRepository`:
    * `findById(int $id): ?TicketCategory`
    * `findBySlug(string $slug): ?TicketCategory`
    * `findAll(bool $onlyActive = true): array`
    * `findForServiceCenter(?int $serviceCenterId, ?string $scope = null, bool $onlyActive = true): array` (liefert Kategorien zurück, die entweder `is_global = 1` sind ODER dem angegebenen `service_center_id` zugeordnet sind)
    * `insert(SaveCategoryDto $dto): int`
    * `update(int $id, SaveCategoryDto $dto): bool`
    * `syncServiceCenters(int $categoryId, array $serviceCenterIds): void`
    * `delete(int $id): bool`

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit

* **Service (`App\Services\CategoryService`):**
  * Methoden:
    * `getCategory(int $id): ?TicketCategory`
    * `listCategories(?int $serviceCenterId = null, ?string $scope = null, bool $onlyActive = true): array`
    * `createCategory(SaveCategoryDto $dto, int $actorUserId): TicketCategory`
    * `updateCategory(int $id, SaveCategoryDto $dto, int $actorUserId): TicketCategory`
    * `deleteCategory(int $id, int $actorUserId): void`
    * `toggleActive(int $id, int $actorUserId): bool`
  * **Transaktionshoheit & Revisionssicherheit:**
    * Jede Neuanlage, Aktualisierung, Status-Umschaltung oder Löschung läuft innerhalb von `beginTransaction()` / `commit()`.
    * Protokollierung im `AuditLogRepository` mit `entity_type = 'category'`, `entity_id = $id`, Vorher-Nachher-Diff (`old_values`, `new_values`) inklusive der Liste verknüpfter `service_center_ids`.
    * Validierung: Name und Slug müssen eindeutig sein. Mindestens ein Service-Center muss gewählt sein, sofern `is_global = 0` ist.

---

## 6. Controller, Views & Frontend-Dynamik

* **Admin-Controller (`App\Controllers\Admin\CategoryController`):**
  * `GET /admin/categories` – Übersicht aller Kategorien inkl. Service-Center-Badges, Scopes, Status und Schnellfilter nach Service-Center.
  * `GET /admin/categories/create` – Formular / Modal für neue Kategorie.
  * `POST /admin/categories/create` – Speichern einer neuen Kategorie.
  * `GET /admin/categories/{id}/edit` – Bearbeitungsformular.
  * `POST /admin/categories/{id}/edit` – Aktualisieren.
  * `POST /admin/categories/{id}/toggle` – Schnell-Aktivierung / Deaktivierung.
  * `POST /admin/categories/{id}/delete` – Löschung (nur wenn keine Tickets referenziert).
* **API-Endpunkt für dynamische Formulare (`App\Controllers\Api\CategoryApiController`):**
  * `GET /api/categories?service_center_id={id}&scope={tickets|kb}`:
    Gibt die für das gewählte Service-Center zulässigen Kategorien (inkl. globaler) als JSON zurück:
    ```json
    {
      "success": true,
      "data": [
        {"id": 1, "name": "Netzwerk & VPN", "slug": "network-vpn", "icon": "wifi", "color": "blue", "is_global": false},
        {"id": 4, "name": "Allgemeine Anfrage", "slug": "general", "icon": "help-circle", "color": "slate", "is_global": true}
      ]
    }
    ```
* **Frontend-Integration & Kaskadierende Auswahl (`public/assets/js/modules/category_picker.js`):**
  * In Vorlagen-Formularen ([`views/admin/templates/form.php`](../../views/admin/templates/form.php)), Ticket-Formularen ([`views/tickets/create_incident.php`](../../views/tickets/create_incident.php)) und KB-Views:
  * Sobald das Service-Center im Dropdown geändert wird, filtert das Kategorie-Dropdown per JavaScript automatisch via `data-service-centers` Attribut (oder AJAX-Fallback) auf die Schnittmenge `[zugeordnetes Center] + [global]`.

---

## 7. Abnahmekriterien & Testfälle

- [ ] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen.
- [ ] DTOs für alle Datenübergaben zwischen Controllern und Service (`SaveCategoryDto`).
- [ ] Migrationen für MySQL, PostgreSQL und MS SQL Server vorhanden.
- [ ] n:m-Tabelle `category_service_centers` stellt Verknüpfungen mit Fremdschlüsseln sicher.
- [ ] Flag `is_global = 1` stellt sicher, dass Kategorien für ausnahmslos alle Service-Center bereitstehen.
- [ ] Im Vorlagen-Formular (`/admin/templates/create` bzw. edit) werden bei Auswahl eines Service-Centers nur die damit verknüpften Kategorien (plus globale) angeboten.
- [ ] Im Incident-Formular (`/tickets/create-incident`) und Service-Request-Formular filtern die Kategorien synchron zum gewählten Service-Center.
- [ ] Änderungen an Kategorien und deren Verknüpfungen werden atomar im `audit_logs` protokolliert.
- [ ] Berechtigungsprüfung (`category.manage`, `category.view`) schützt alle Endpunkte.
- [ ] Dokumentation synchronisiert (`php bin/verify_docs.php` meldet Erfolg mit Exit-Code 0).

