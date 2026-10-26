# [F-019] Modulare Architektur & Modulverwaltung (Feature Toggles mit Vier-Augen-Prinzip)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Service Financial Management, Architecture Management, Continual Improvement
* **Verwandte Features:** F-004 (Rollen & Berechtigungen), F-006 (E-Mail-Verwaltung), F-009 (Statusseite), F-014 (IRM), F-018 (Change Management)

---

## 1. Fachliche Zielsetzung & Motivation

### Problemstellung / Motivation
Wenn ServiceAnker in einem Unternehmen eingeführt wird, soll dies schrittweise und ohne organisatorische Überforderung („Change Fatigue“) möglich sein. Viele Organisationen möchten beispielsweise mit dem **Identity & Rights Management (IRM)** starten, um Zugriffsrechte und Rezertifizierungen zu ordnen, ohne direkt das gesamte Incident- und Problem-Management umzustellen. Andere Organisationen starten rein mit einem Helpdesk-Ticketing oder einer reinen CMDB.

Durch die Deaktivierung einzelner Module bleiben nicht benötigte Funktionen im System verborgen:
* **Entlastete Benutzeroberfläche:** Endanwender und Bearbeiter sehen nur für sie relevante Menüs, Aktionen und Formulare.
* **Schrittweise Einführung:** Neue Module können sukzessive freigeschaltet werden, wenn der organisatorische Reifegrad erreicht ist.
* **Strikte Governance:** Da das Aktivieren und Deaktivieren von Modulen erhebliche Auswirkungen auf Workflows und Anwender hat, wird dieser Vorgang im Admin-Cockpit mit einem **technischen Vier-Augen-Prinzip (Dual Control)** geschützt.
* **DevOps- & Multi-Tenant-Tauglichkeit:** Module können zusätzlich über Umgebungsvariablen (`.env`) fest vorgegeben werden.

### Der Paradigmenwechsel bei inaktivem Ticketing: Die universelle Seite „Aufträge“ (`/orders`)
Ist das Modul `ticketing` aktiv, fungiert es als primärer Eingangskanal für Störungen und Service Requests. Ist `ticketing` jedoch deaktiviert, aber z. B. `irm` aktiv (welches Berechtigungsanträge und Freigabeschritte generiert), wird der Menüpunkt „Tickets“ in der Navigation durch einen reduzierten, neutralen Menüpunkt **„Aufträge“** (`/orders`) ersetzt. Dort sehen Anwender ihre Anträge und Bearbeiter ihre Zuweisungen, ohne mit ITIL-spezifischen Begriffen wie Incidents, SLAs oder Eskalationsstufen konfrontiert zu werden.

### User Stories
* **Als Administrator** möchte ich im Einstellungsbereich Module gezielt aktivieren oder deaktivieren können, damit das System exakt auf den aktuellen Einführungsschritt des Unternehmens zugeschnitten ist.
* **Als zweiter Administrator (Zweitprüfer)** möchte ich Modul-Statusänderungen im technischen Vier-Augen-Prinzip prüfen und freigeben, um versehentliche Prozessunterbrechungen auszuschließen.
* **Als Endanwender** möchte ich bei deaktiviertem Ticket-Modul den Menüpunkt „Aufträge“ nutzen können, um den Status meiner IRM-Rechteanträge einzusehen.
* **Als Administrator** möchte ich Widgets auf der Startseite anpassen können und direkt sehen, wenn ein Widget aufgrund eines inaktiven Moduls nicht zur Verfügung steht.
* **Als Anwender** möchte ich beim direkten Aufruf einer URL eines deaktivierten Moduls eine verständliche Informationsseite erhalten, warum die Funktion nicht aktiv ist.
* **Als DevOps-Engineer** möchte ich Modul-Schalter per `.env` festschreiben können, um in Hosting-Umgebungen Konfigurationsänderungen über die GUI zu unterbinden.

---

## 2. Modul-Katalog & Abgrenzung

### Übersicht der steuerbaren Module (`App\Enums\SystemModule`)

| Modul-Identifier | Modul-Name | Enthaltene Funktionen | Inaktiver Ersatz / Verhalten |
| :--- | :--- | :--- | :--- |
| **`ticketing`** | Incident- & Request-Management | Incidents, Servicekatalog, Ticket-Routing, SLAs, Mail-Ingest | Ersetzt durch `/orders` (Aufträge); Mail-Ingest pausiert |
| **`change_management`** | Change Management | RFCs, CAB-Freigaben, Change-Kalender, Deployment-Typen | Menüpunkt & Kalender ausgeblendet |
| **`cmdb`** | CMDB & Inventar | CIs, Inventar-Beziehungen, Barcodes/Labels, Discovery | CI-Verknüpfungen in Formularen ausgeblendet |
| **`irm`** | Identity & Rights Management | Berechtigungsanträge, Sollkonzepte, Rezertifizierung, Queue | IRM-Navigation und Berechtigungsabgleich ausgeblendet |
| **`knowledge_base`** | Wissensdatenbank | Lösungsartikel, FAQ-Suche, Ticket-Deflection | KB-Suche und Vorschläge ausgeblendet |
| **`reporting_csat`** | Berichte, Kennzahlen & CSAT | KPI-Dashboards, Revisions-Cockpit, CSAT-Umfragen | Berichte-Navigation verborgen |
| **`status_page`** | Statusseite & Dienststatus | Interne/öffentliche Statusanzeige, Wartungsfenster | Status-Navigation verborgen |

> **Immer aktiver System-Kern (nicht deaktivierbar):**  
> Authentifizierung, Profilverwaltung, Benutzer- & Rollenverwaltung, Service-Center (Mandantenfähigkeit), Audit-Log, Systemgesundheit & globale Systemeinstellungen.

---

## 3. Rollen & Berechtigungen (RBAC)

| Rolle | Rechte im Rahmen der Modulverwaltung | Betroffene / Neue Berechtigung |
| :--- | :--- | :--- |
| **Admin** | Darf Modul-Statusänderungen beantragen und (als Zweitprüfer) fremde Anträge freigeben | `system.settings`, `system.modules.manage` |
| **Revisor** | Vollständige Einsicht in Modulstatus-Historie und Vier-Augen-Protokoll | `audit.view` |
| **Requester / Agent** | Zugriff auf freigeschaltete Module; Zugriff auf `/orders` bei inaktivem Ticketing | Automatisch über vorhandene Rollen |

---

## 4. Technisches Vier-Augen-Prinzip & .env-Override

### 1. Dual-Control-Workflow
1. **Antrag (Erstes Auge):** Administrator A ändert den Zustand eines Moduls (z. B. `ticketing` auf `deaktiviert`). Es wird ein Datensatz in `module_activation_requests` mit Status `pending` und Begründung angelegt.
2. **Prüfung (Zweites Auge):** Administrator B (Bedingung: `user_id !== requested_by_user_id`) sieht den offenen Antrag im Admin-Cockpit (`/admin/settings?tab=modules`) und entscheidet (Genehmigen / Ablehnen).
3. **Persistierung:** Erst nach Genehmigung wird der Modulstatus in `system_settings` aktualisiert und atomar im `AuditLogRepository` historisiert.

### 2. Primat der Server-Konfiguration (`.env`)
In `.env` definierte Werte überschreiben die Datenbank:
```env
MODULE_TICKETING_ENABLED=true
MODULE_CHANGE_MANAGEMENT_ENABLED=false
MODULE_CMDB_ENABLED=true
MODULE_IRM_ENABLED=true
MODULE_KNOWLEDGE_BASE_ENABLED=true
MODULE_REPORTING_CSAT_ENABLED=true
MODULE_STATUS_PAGE_ENABLED=true
```
* **UI-Verhalten:** Ist eine Umgebungsvariable gesetzt, wird der Toggle im Admin-Cockpit gesperrt dargestellt mit dem Badge `🔒 Per Server-Konfiguration (.env) fixiert`.

---

## 5. Menüpunkt „Aufträge“ (`/orders`) & Navigation

### Dynamisches Navigationsverhalten in `views/partials/sidebar.php`
* **Wenn `ticketing` aktiv ist:**
  * Gruppe **„Tickets“** sichtbar: *Alle Tickets*, *Störung melden*, *Servicekatalog*, *Änderung planen*, *Change-Kalender*.
* **Wenn `ticketing` inaktiv ist (z. B. IRM-Modus):**
  * Gruppe **„Tickets“** wird ausgeblendet.
  * Gruppe **„Aufträge“** wird eingeblendet:
    * `/orders` – *Meine Aufträge* (Übersicht der gestellten IRM-Anträge inkl. Statusverfolgung).
    * `/orders/approvals` – *Zu genehmigende Aufträge* (für Vorgesetzte / Approver).
    * `/orders/queue` – *Bereitstellung* (Weiterleitung / Einbindung der IRM-Provisionierungs-Queue für IT-Bearbeiter).

---

## 6. Startseite & Dashboard-Individualisierung

1. **Dashboard-Widgets:**
   Jedes Widget deklariert sein abhängiges Modul (z. B. `requiredModule: SystemModule::TICKETING`).
2. **Administrator-Steuerung:**
   Unter `/admin/settings` (Tab *Dashboard*) kann der Administrator Widgets aktivieren/deaktivieren.
3. **Konditionales Rendering:**
   Ist ein Modul deaktiviert, wird das Widget auf der Startseite nicht angezeigt. Im Admin-Konfigurationsbereich erhält der entsprechende Schalter den Hinweis `⚠️ Modul [X] inaktiv – Widget wird derzeit verborgen`.

---

## 7. Zugriffskontrolle & Hintergrundprozesse

### 1. `ModuleEnabledMiddleware`
* Alle Routen werden mit der Modul-Middleware geschützt:
  ```php
  $router->get('/tickets', [TicketController::class, 'index'], [AuthMiddleware::class, 'module:ticketing']);
  ```
* Bei inaktivem Modul: HTTP 403 Forbidden mit dediziertem Template `views/errors/module_disabled.php`:
  * Anzeige des Modulnamens.
  * Hinweis: *„Dieses Modul ist in Ihrer ServiceAnker-Instanz derzeit nicht aktiviert. Wenden Sie sich an Ihren Administrator.“*
  * Für Administratoren: Direkter Aktionslink zur Modulverwaltung.

### 2. Hintergrundprozesse (CLI)
* **E-Mail-Ingest (`cli/fetch_incoming_mails.php` & `ImapIngestService`):**
  * Prüft vor Verbindungsaufbau: `if (!$this->moduleService->isEnabled(SystemModule::TICKETING)) { ... return; }`.
  * Ausgabe im CLI-Log: `[INFO] Modul Ticketing ist deaktiviert. E-Mail-Ingest pausiert.`
* **E-Mail-Administration (`/admin/mail`):**
  * Anzeige eines Warnbanners: `⚠️ Das Modul Ticketing ist deaktiviert. Postfächer werden derzeit nicht abgerufen.`

---

## 8. Datenbank-Design (`database/migrations/035_create_module_management_and_dual_control.sql`)

```sql
-- 1. Tabelle für Vier-Augen-Freigabeanträge von Modulstatus-Änderungen
CREATE TABLE IF NOT EXISTS `module_activation_requests` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `module_key` VARCHAR(50) NOT NULL COMMENT 'z.B. ticketing, cmdb, irm',
    `requested_state` TINYINT(1) NOT NULL COMMENT '1 = aktivieren, 0 = deaktivieren',
    `reason` TEXT NOT NULL COMMENT 'Begründung für die Statusänderung',
    `requested_by_user_id` INT UNSIGNED NOT NULL COMMENT 'Antragsteller (Erstes Auge)',
    `status` VARCHAR(30) NOT NULL DEFAULT 'pending' COMMENT 'pending, approved, rejected',
    `reviewed_by_user_id` INT UNSIGNED NULL COMMENT 'Zweitprüfer (Zweites Auge)',
    `reviewed_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Zeitpunkt der Entscheidung',
    `review_comment` TEXT NULL COMMENT 'Prüfvermerk des Zweitprüfers',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_mar_status` (`status`),
    INDEX `idx_mar_module` (`module_key`),
    CONSTRAINT `fk_mar_requester` FOREIGN KEY (`requested_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_mar_reviewer` FOREIGN KEY (`reviewed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Initiale Standardwerte in system_settings sicherstellen (alle Module standardmäßig aktiv)
INSERT INTO `system_settings` (`setting_key`, `setting_value`, `description`)
VALUES 
    ('module.ticketing.enabled', '1', 'Incident- und Service-Request-Management'),
    ('module.change_management.enabled', '1', 'Enterprise Change Management'),
    ('module.cmdb.enabled', '1', 'Configuration Management Database & Inventar'),
    ('module.irm.enabled', '1', 'Identity & Rights Management'),
    ('module.knowledge_base.enabled', '1', 'Wissensdatenbank und FAQ'),
    ('module.reporting_csat.enabled', '1', 'Kennzahlen, Berichte und CSAT-Umfragen'),
    ('module.status_page.enabled', '1', 'Systemstatus und Dienstverfügbarkeit')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);
```

---

## 9. Geplante Klassen & Komponenten

### 1. Enums & DTOs
* `App\Enums\SystemModule` (Backed Enum mit Labels, Beschreibungen, Default-Icons).
* `App\Enums\ModuleRequestStatus` (`pending`, `approved`, `rejected`).
* `App\DTOs\Module\RequestModuleStateChangeDto` (`readonly class`).
* `App\DTOs\Module\ReviewModuleStateChangeDto` (`readonly class`).
* `App\DTOs\Module\ModuleStatusInfoDto` (`readonly class`).

### 2. Repositories & Services
* `App\Repositories\ModuleRepository` (Persistenz von `module_activation_requests`, Abfrage von `system_settings`).
* `App\Services\ModuleManagementService` (Zentraler Service mit Caching, `.env`-Prüfung, Vier-Augen-Validierung, Audit-Logging).

### 3. Middleware & Controller
* `App\Middleware\ModuleEnabledMiddleware` (Prüft Routen-Parameter z. B. `module:ticketing`).
* `App\Controllers\OrderController` (Bedient `/orders`, `/orders/approvals` bei inaktivem Ticketing).
* `App\Controllers\Admin\SystemSettingsController` (Erweiterung um Tab *Module* und Freigabeaktionen).

---

## 10. Phasenweiser Umsetzungsplan

1. **Phase 1: Grundlagen, Datenmodell & Architektur-Verankerung** ✅ *(abgeschlossen)*
   * Architektur-Regel 13 in `docs/architecture_decisions.md` verankern.
   * `App\Enums\SystemModule` und `ModuleRequestStatus` anlegen.
   * Migration `035_create_module_management_and_dual_control.sql` (inkl. MySQL, PostgreSQL, SQL Server).
2. **Phase 2: Service-Layer & Zugriffs-Middleware** ✅ *(abgeschlossen)*
   * `ModuleRepository` und `ModuleManagementService` implementieren.
   * `ModuleEnabledMiddleware` implementieren und in `app/Config/routes.php` registrieren.
   * Fehleransicht `views/errors/module_disabled.php` gestalten.
   * E-Mail-Ingest-Worker (`ImapIngestService` & `cli/cron_mail_ingest.php`) modular pausieren.
3. **Phase 3: Der universelle Bereich „Aufträge“ (`/orders`) & Navigation** ✅ *(abgeschlossen)*
   * `OrderController` und Views `views/orders/index.php` erstellen.
   * `views/partials/sidebar.php` anpassen (konditionale Anzeige „Tickets“ vs. „Aufträge“).
4. **Phase 4: Admin-Cockpit mit Vier-Augen-Prinzip & Dashboard-Widgets** ✅ *(abgeschlossen)*
   * Modul-Verwaltung in `/admin/settings?tab=modules` integrieren (Statusliste, Toggles mit Antragsformular für Erstes Auge, Zweitprüfer-Freigabeliste mit Selbstfreigabeverbot).
   * Dashboard-Widget-Steuerung (`/admin/settings?tab=dashboard`) mit Warnbadges bei inaktiven Modulen und automatischer Unterdrückung auf der Startseite.
5. **Phase 5: Dokumentation & Verifikation** ✅ *(abgeschlossen)*
   * `.env.example` um die 7 `MODULE_*_ENABLED` Toggles ergänzen.
   * Synchronisation von `docs/TECHNICAL_DOCUMENTATION.md`, `docs/ADMIN_MANUAL.md` und `docs/USER_MANUAL.md`.
   * Test-Suite `ModuleManagementDualControlTest.php` erstellt (98 Assertions).
   * Erfolgreiche Ausführung von `php bin/verify_docs.php` (7/7 Checks bestanden) und `php bin/test.php` (42/42 Suiten erfolgreich).
