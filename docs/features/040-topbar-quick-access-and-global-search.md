# [F-040] Topbar-Ergonomie: Benutzerdefinierte Schnellzugriffe & Modulübergreifende Globale Suche

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Incident Management, Service Request Management, Continual Improvement
* **Verwandte Features:** F-012 (Smart Search & Ticket Deflection), F-023 (Ticket Ergonomics & Sticky Actions), F-024 (Ticket Activity Tracking), F-037 (Unified Documentation Center)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Die Topbar in ServiceAnker ist permanent sichtbar (sticky), unabhängig vom vertikalen Scrollen im Hauptinhalt und auch bei eingeklappter Sidebar stets im Blickfeld. Bislang belegt die Topbar nur den linken Rand (aktueller Modul-/Seitentitel) und den rechten Rand (Hilfe-Button und Benutzerprofil-Dropdown). Dazwischen stehen rund 60 bis 70 % ungenutzte Bildschirmbreite zur Verfügung.

Gleichzeitig erfordert die tägliche ITSM-Arbeit schnelles Umschalten zwischen häufig genutzten Ansichten sowie zügiges Auffinden konkreter Vorgänge, Assets oder Personen. Benutzer müssen bisher oft mehrere Klicks durch Navigationsmenüs durchführen oder in getrennte Modullisten navigieren, um ein Ticket anhand seiner Nummer oder ein Configuration Item anhand seines Asset-Tags aufzurufen.

Mit diesem Feature wird die Topbar zu einer ergonomischen Schaltzentrale ausgebaut:
1. **Modulübergreifende Globale Suche (`Strg + K` / Spotlight):** Eine zentrale, tastaturoptimierte Schnellsuche, die parallel Tickets, Service-Katalog, Major Incidents, Beschaffung, Verträge, Lizenzen (SAM), CMDB-Assets, Wissensdatenbank-Artikel, Changes, Problems, IRM (Stellen & Rezertifizierungen), Systemstatus und Benutzer durchsucht und Soforttreffer liefert.
2. **Individuelle Schnellzugriffe (Quick-Links / Bookmarks):** Eine vom Anwender frei belegbare Leiste kompakter Chips in der Topbar, über die persönliche Standardfilter, Lieblingslisten oder häufig benötigte Werkzeuge mit einem Klick erreichbar sind.

### User Stories
* **Als Support-Agent** möchte ich jederzeit per Tastenkürzel (`Strg + K`) eine Ticket-Nummer (`#1042`), einen Hostnamen oder den Namen eines Anfragenden eingeben können, um ohne Umweg über Listenansichten direkt zum Vorgang zu springen.
* **Als Servicedesk-Mitarbeiter** möchte ich meine am häufigsten genutzten Ansichten (z. B. *„Meine offenen Tickets“*, *„Team-Warteschlange Prio 1“*, *„CMDB-Server“*) als Schnellzugriff-Chips in der Topbar anpinnen, um meine tägliche Routine mit minimalen Klicks zu bedienen.
* **Als Endanwender (Requester)** möchte ich mit einem Klick aus der Topbar neue Störungen melden, meine Bestellungen einsehen oder in der Wissensdatenbank nach Lösungen suchen.
* **Als Administrator** möchte ich schnellen Zugriff auf Konfigurationsseiten (z. B. Mail-Monitor, SCIM-Sync, Benutzerverwaltung) in meiner Topbar pflegen können.
* **Als Revisor** möchte ich über die globale Schnellsuche gezielt historische Tickets oder Audit-relevante CIs nachschlagen können, ohne Schreibrechte zu benötigen.

---

## 2. Rollen & Berechtigungen (RBAC)

Die Verwaltung der eigenen Schnellzugriffe steht jedem authentifizierten Benutzer für sein eigenes Konto zur Verfügung. Die globale Suche berücksichtigt strikt die bestehenden Modul- und Datenberechtigungen (`Session::hasPermission()`, Service-Center-Zugehörigkeit, Modul-Aktivierung via `is_module_enabled()`).

| Rolle | Schnellzugriffe | Globale Suche | Sichtbare Suchkategorien |
| :--- | :--- | :--- | :--- |
| **Admin** | Eigene Schnellzugriffe erstellen, ordnen, löschen | Vollzugriff | Alle aktiven Module (Tickets, Katalog, MIM, Beschaffung, Verträge, Lizenzen, CMDB, KB, Benutzer, Changes, Problems, IRM, Systemstatus) |
| **Teamlead** | Eigene Schnellzugriffe erstellen, ordnen, löschen | Fachbezogen + Steuerung | Tickets & Katalog, MIM, Beschaffung, Verträge, Lizenzen, CMDB, KB, Benutzer, Changes, Problems, IRM-Rezertifizierungen, Systemstatus |
| **Agent** | Eigene Schnellzugriffe erstellen, ordnen, löschen | Fachbezogen | Tickets (zugeordnete Center) & Katalog, MIM, Beschaffung, Verträge, Lizenzen, CMDB, KB, Changes, Problems, Systemstatus |
| **Approver** | Eigene Schnellzugriffe erstellen, ordnen, löschen | Eingeschränkt | Eigene/alle Tickets, Katalog, Beschaffung (Gates), CMDB, KB, Changes, IRM-Rezertifizierungen, Systemstatus |
| **Requester** | Eigene Schnellzugriffe erstellen, ordnen, löschen | Melder-Sicht | Eigene Tickets, öffentliche Katalog-Vorlagen, eigene Beschaffungsanträge, öffentliche KB-Artikel, öffentliche Status-Services |
| **Revisor** | Eigene Schnellzugriffe erstellen, ordnen, löschen | Nur Lesen | Systemweite Read-Only-Einsicht gemäß RBAC-Berechtigungen über alle aktiven Module |

*Neue Permission-Slugs:* Keine zusätzlichen Systemrollen erforderlich; Standard-Zugriff über Session-Authentifizierung. Optional kann eine administrative Einschränkung `quick_links.manage` entfallen, da Schnellzugriffe rein benutzerspezifische Präferenzen darstellen.

---

## 3. Datenbank-Design & Migrationen

Geplante Migration unter `database/migrations/048_create_user_quick_links.sql`:

```sql
-- Migration 048: Benutzerdefinierte Schnellzugriffe für die Topbar
CREATE TABLE IF NOT EXISTS `user_quick_links` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(60) NOT NULL,
    `url` VARCHAR(255) NOT NULL,
    `icon` VARCHAR(40) NOT NULL DEFAULT 'bookmark',
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (`id`),
    KEY `idx_uql_user_sort` (`user_id`, `sort_order`),
    CONSTRAINT `fk_uql_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregeln 1, 2 & 3** (`declare(strict_types=1);`, DTOs als `readonly class`, reine Models ohne SQL):

* **Models (`App\Models\*`):**
  * `App\Models\UserQuickLink`: Repräsentiert einen Schnellzugriff-Eintrag (`id`, `userId`, `title`, `url`, `icon`, `sortOrder`, `createdAt`, `updatedAt`).
* **Data Transfer Objects (`App\DTOs\*`):**
  * `App\DTOs\QuickLinkCreateDTO`: Typisierte Daten zur Neuanlage (`userId`, `title`, `url`, `icon`, `sortOrder`).
  * `App\DTOs\QuickLinkUpdateDTO`: Typisierte Daten zur Aktualisierung (`id`, `userId`, `title`, `url`, `icon`, `sortOrder`).
  * `App\DTOs\GlobalSearchResultItemDTO`: Einzelnes Suchergebnis (`category`, `title`, `subtitle`, `url`, `badge`, `icon`).
  * `App\DTOs\GlobalSearchResponseDTO`: Aggregiertes Suchergebnis nach Kategorien (`query`, `totalCount`, array of `GlobalSearchResultItemDTO`).
* **Repositories (`App\Repositories\*`):**
  * `App\Repositories\UserQuickLinkRepository`: Persistenz für Schnellzugriffe (`findByUserId`, `findById`, `create`, `update`, `delete`, `updateSortOrders`).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit

Gemäß **Architekturregeln 3, 5, 6 & 7**:

* **Services (`App\Services\*`):**
  * `App\Services\UserQuickLinkService`:
    * Verwaltet Benutzer-Schnellzugriffe (Maximalgrenze von 8 aktiven Einträgen zur Wahrung der UI-Ergonomie).
    * Validiert relative Pfade (nur anwendungsinterne URLs erlaubt, Schutz vor Open-Redirects).
    * Führt Neuanlage, Umbenennung, Löschung und Sortierung innerhalb von DB-Transaktionen aus.
    * Revisionssichere Protokollierung über `AuditLogRepository` bei Modifikationen.
  * `App\Services\GlobalSearchService`:
    * Modulübergreifende Abfrage aller 13 Suchkategorien (Tickets, Service-Katalog, Major Incidents, Beschaffung, Verträge, Lizenzen, CMDB, KB, Benutzer, Changes, Problems, IRM, Systemstatus).
    * Automatische Prüfung von `ModuleManagementService::isEnabled()` / `is_module_enabled()` für jedes Systemmodul.
    * Strikte Durchsetzung der RBAC-Berechtigungen sowie der Service-Center-Vertraulichkeit (`ServiceCenterRepository`) und Responder-/Antragsteller-Isolation.
    * Limitierung auf maximal 4–5 Top-Treffer je Kategorie für garantierte Antwortzeiten < 50 ms.
    * Spezialfilter: Direkte Erkennung von Ticketnummern (z. B. `SRQ#...`, `INC#...` oder Ziffernfolge `#123`).

---

## 6. Controller, Views & Frontend-Ergonomie

* **Controller (`App\Controllers\*`):**
  * `App\Controllers\UserQuickLinkController`: JSON-Endpunkte für Schnellzugriffe:
    * `GET /api/quick-links` – Schnellzugriffe des aktuellen Benutzers laden.
    * `POST /api/quick-links` – Neuen Schnellzugriff anlegen (z. B. aktuelle Seite anpinnen).
    * `PUT /api/quick-links/{id}` – Titel, Icon oder Reihenfolge aktualisieren.
    * `DELETE /api/quick-links/{id}` – Schnellzugriff entfernen.
    * `POST /api/quick-links/reorder` – Massen-Reihenfolge aktualisieren.
  * `App\Controllers\GlobalSearchController`:
    * `GET /api/search/global?q=...` – Schnellsuche für Spotlight-Modal.
* **Views & Layout (`views/layouts/app.php`, `views/partials/`):**
  * **Topbar-Integration:**
    * Zentriertes Suchfeld `[ 🔍 Suchen... (Strg + K) ]` mit Klick- und Tastaturtrigger.
    * Dynamische Schnellzugriffs-Chips mit Tooltips und direktem Navigationslink.
    * Stecknadel-Icon `[📌]` am Seitentitel zum 1-Klick-Anheften der aktuellen Ansicht.
    * Modal für Schnellzugriffs-Verwaltung (Reihenfolge, Umbenennen, Löschen).
  * **Global Search Modal (Spotlight/Palette):**
    * Tastaturnavigation (`Pfeiltaste Hoch/Runter` zum Markieren, `Enter` zum Öffnen, `Esc` zum Schließen).
    * Kategoriespezifische Badges (z. B. Ticket-Status, CI-Typ, KB-Kategorie).
    * Highlighting des Suchbegriffs.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen Klassen.
- [x] Schnellzugriffe können pro Benutzer angelegt, umsortiert und gelöscht werden (max. 8 Einträge).
- [x] Klick auf Stecknadel an einer Ansicht fügt diese zu den Schnellzugriffen hinzu.
- [x] Globale Suche öffnet per `Strg + K` oder Klick auf das Suchfeld in der Topbar.
- [x] Treffer werden kategorisiert angezeigt (Tickets, Assets, KB, Personen, Changes, Problems).
- [x] Bei deaktivierten Modulen (z. B. CMDB deaktiviert) werden keine Ergebnisse jener Module ausgeliefert.
- [x] Benutzer ohne Berechtigung für ein Modul erhalten keine Treffer aus diesem Bereich.
- [x] Schutz vor Open-Redirects: Nur relative Applikationspfade (`/...`) sind als Schnellzugriffe zulässig.
- [x] Unit- und Integrationstests unter `tests/` für Services und Repositories erfolgreich.
- [x] `php bin/verify_docs.php` bestätigt fehlerfreie Dokumentation aller Komponenten.

