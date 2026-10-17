# [F-001] Vorlagen für Service- und Incident-Tickets über die Web-GUI erstellen und verwalten

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Request Management & Incident Management
* **Verwandte Features:** [`F-002 (Multi-Service-Center)`](docs/features/002-service-centers-esm.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Aktuell werden Einträge des Service-Katalogs (`service_catalog_items`) primär über das Datenbank-Seeding (`cli/seed.php`) bereitgestellt, während für wiederkehrende Incidents (z. B. *„VPN-Verbindungsabbruch“*, *„Druckerstreik Etage 2“*, *„Phishing-Verdacht melden“*) noch keine standardisierten Vorlagen existieren.
Um den First-Level-Support zu entlasten und die Datenqualität bei der Ticket-Erstellung zu erhöhen, sollen Administratoren und Teamleads **sowohl Service-Request-Vorlagen als auch Incident-Vorlagen direkt über die WebGUI erstellen, bearbeiten, sortieren und aktivieren/deaktivieren** können – inklusive eines visuellen Formular-Editors für dynamische Zusatzfelder (`form_schema`).

### User Stories
* **Als Admin oder Teamlead** möchte ich über die WebGUI neue **Incident-Vorlagen** anlegen können (mit vorausgefülltem Betreff-Muster, Abfrage-Checkliste im Beschreibungstext, Kategorie, Standard-Impact/-Urgency und Ziel-Service-Center), damit Melder und Agents wiederkehrende Störungen vollständig und konsistent erfassen.
* **Als Admin oder Teamlead** möchte ich **Service-Request-Vorlagen** im Service-Katalog inkl. dynamischer Zusatzfelder (Text, Zahl, Auswahlfeld, Datum, Checkbox, Pflichtfeld-Flag) ohne manuelles Schreiben von JSON direkt im Browser zusammenklicken und verwalten können.
* **Als Requester / Agent** möchte ich beim Erstellen eines Incidents oder Service Requests eine passende Vorlage auswählen können, wodurch Formularfelder, Kategorie und Prioritäts-Vorschlag automatisch vorbefüllt werden.
* **Als Revisor** möchte ich im Audit-Trail lückenlos nachvollziehen können, wer wann welche Vorlage erstellt, geändert oder deaktiviert hat.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf alle Incident- & Service-Request-Vorlagen aller Service-Center. | `template.manage` |
| **Teamlead** | Erstellen, Bearbeiten und Deaktivieren von Vorlagen für die eigenen Service-Center (siehe F-002). | `template.manage` |
| **Agent** | Lesezugriff & Nutzung aller aktiven Vorlagen (inkl. interner Agenten-Schnellvorlagen). | `template.use` |
| **Requester** | Auswahl öffentlicher Vorlagen im Self-Service-Portal. | – *(Standard im Self-Service)* |
| **Revisor** | Lesezugriff auf Vorlagen-Konfiguration und Änderungs-Audit-Log. | `template.view` |

---

## 3. Datenbank-Design & Migrationen

Bestehende Tabelle `service_catalog_items` (aus `002_create_tickets_and_comments.sql`) kann entweder um den unterstützten Ticket-Typ (`incident` vs. `service_request`) und Text-Bausteine erweitert oder durch eine vereinheitlichte Vorlagen-Struktur ergänzt werden.
Um Abwärtskompatibilität mit bestehenden Foreign Keys (`tickets.catalog_item_id`) zu wahren, wird `service_catalog_items` abwärtskompatibel erweitert:

```sql
-- Geplante Migration: database/migrations/006_extend_templates_and_catalog.sql
ALTER TABLE `service_catalog_items`
    ADD COLUMN `template_type` VARCHAR(30) NOT NULL DEFAULT 'service_request'
        COMMENT 'Backed Enum TicketType: incident, service_request' AFTER `slug`,
    ADD COLUMN `default_title_prefix` VARCHAR(150) NULL
        COMMENT 'Optionaler Vorlagen-Betreff für Ticket-Erstellung' AFTER `description`,
    ADD COLUMN `default_description_template` TEXT NULL
        COMMENT 'Vorausgefüllter Text / Checkliste für die Beschreibung' AFTER `default_title_prefix`,
    ADD COLUMN `is_public` TINYINT(1) NOT NULL DEFAULT 1
        COMMENT '1 = Im Self-Service sichtbar, 0 = Nur intern für Agents' AFTER `requires_approval`,
    ADD COLUMN `sort_order` INT UNSIGNED NOT NULL DEFAULT 100 AFTER `is_active`,
    ADD INDEX `idx_catalog_type_active_sort` (`template_type`, `is_active`, `sort_order`);
```

*(Hinweis: In Kombination mit **F-002** erhält die Tabelle zusätzlich die Spalte `default_service_center_id`).*

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Backed Enums (`App\Enums\*`):**
  * `CustomFieldType` (`text`, `textarea`, `number`, `select`, `date`, `checkbox`) zur strikten Validierung der im WebGUI-Formular-Builder erzeugten `form_schema`-Felder.
* **Models (`App\Models\*`):**
  * Erweiterung von `ServiceCatalogItem` um `templateType` (`TicketType`), `defaultTitlePrefix`, `defaultDescriptionTemplate`, `isPublic`, `sortOrder`.
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `SaveTicketTemplateDto` (kapselt Name, Slug, `TicketType`, Kategorie, Beschreibung, Standard-Betreff, Standard-Beschreibungstext, typisierte `CustomFieldDefinitionDto[]`, Impact, Urgency, `requiresApproval`, `isPublic`, `sortOrder`, `defaultServiceCenterId`).
  * `CustomFieldDefinitionDto` (`key`, `label`, `type`, `required`, `options`, `placeholder`).
* **Repositories (`App\Repositories\*`):**
  * Erweiterung von `ServiceCatalogRepository`:
    * `findAllForAdmin(?TicketType $type = null): array`
    * `findActiveByType(TicketType $type, bool $onlyPublic = true): array`
    * `insert(ServiceCatalogItem $item): int`
    * `update(ServiceCatalogItem $item): void`

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Service (`App\Services\TemplateManagementService`):**
  * Validiert das `SaveTicketTemplateDto` (insbesondere Eindeutigkeit des `slug`, gültige Enum-Werte für `Impact`, `Urgency`, `TicketType` sowie Wohlgeformtheit des `form_schema`).
  * Berechnet automatisch die `default_priority` anhand der bestehenden Prioritäts-Matrix aus `default_impact` und `default_urgency`.
  * **Transaktionsklammer & Audit-Trail:**
    * Jedes Erstellen (`action = 'created'`), Aktualisieren (`action = 'updated'`) und Aktivieren/Deaktivieren (`action = 'status_changed'`) einer Vorlage wird in derselben DB-Transaktion im `AuditLogRepository` mit `entity_type = 'ticket_template'` samt `old_values` und `new_values` (inkl. Diff des `form_schema`) gespeichert.
    * Ein physisches Löschen (`DELETE`) ist gesperrt, sobald historische Tickets auf `catalog_item_id` verweisen (`ON DELETE RESTRICT`); stattdessen erfolgt eine Deaktivierung (`is_active = 0`).

---

## 6. Controller, Views & API-Endpunkte

* **Web-Controller (`App\Controllers\Admin\TemplateController`):**
  * `GET /admin/templates` – Übersicht aller Incident- und Service-Request-Vorlagen (Filter nach Typ, Kategorie, Status).
  * `GET /admin/templates/create` – Formular zum Anlegen inkl. interaktivem JS-Formular-Builder für Zusatzfelder.
  * `POST /admin/templates` – Speichern einer neuen Vorlage (CSRF-geschützt, PRG-Pattern).
  * `GET /admin/templates/{id}/edit` – Bearbeitungsansicht.
  * `POST /admin/templates/{id}` – Aktualisieren einer bestehenden Vorlage.
  * `POST /admin/templates/{id}/toggle` – Schnelles Aktivieren/Deaktivieren.
* **API-Controller (`App\Controllers\Api\TemplateApiController`):**
  * `GET /api/templates/{id}` – Liefert die Vorlagendaten (`default_title_prefix`, `default_description_template`, `form_schema`, `default_impact`, `default_urgency`, `default_service_center_id`) im Standard-JSON-Envelope (`{success, data, error}`), damit beim Auswählen einer Vorlage im Ticket-Erstellungsformular die Felder ohne Seiten-Reload vorbefüllt werden.

---

## 7. Abnahmekriterien & Testfälle

- [ ] Admin & Teamlead können sowohl Incident-Vorlagen als auch Service-Request-Vorlagen über die WebGUI anlegen und bearbeiten.
- [ ] Der visuelle Formular-Builder erzeugt valides JSON für `form_schema`, das serverseitig gegen `CustomFieldType` geprüft wird.
- [ ] Bei Auswahl einer Incident-Vorlage im Ticket-Formular werden Titel-Präfix, Beschreibungscheckliste, Kategorie und Impact/Urgency dynamisch übernommen.
- [ ] Jede Änderung an einer Vorlage erzeugt atomar einen Eintrag in `audit_logs` (`entity_type = 'ticket_template'`).
- [ ] Deaktivierte Vorlagen (`is_active = 0`) stehen bei der Neuerstellung nicht mehr zur Auswahl, bleiben aber in bestehenden Tickets historisch referenziert.
