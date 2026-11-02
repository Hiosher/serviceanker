# [F-038] Modulare Benachrichtigungs-Präferenzen (Modular Notification Preferences)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Incident Management, Service Request Management, Information Security Management, Continual Improvement
* **Verwandte Features:** F-002, F-005, F-006, F-013, F-018, F-033, F-035

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
In IT- und Enterprise-Service-Desks variieren die Informationsbedürfnisse der Beteiligten extrem:
* Vollzeit-Service-Desk-Agents (1st-Level) arbeiten permanent in der Ticket-Queue und leiden unter **„Notification Fatigue“** (Flut redundanter E-Mails, die ungelesen in Mail-Regeln verschwinden).
* 2nd- und 3rd-Level-Spezialisten sowie Fachbereichs-Mitarbeiter (z. B. HR, Datenschutz, Netzwerk) sind nicht den ganzen Tag im Ticket-System eingeloggt und benötigen zwingend eine E-Mail, wenn ihnen ein Vorgang zugewiesen wird oder eine SLA-Eskalation droht.
* Genehmiger (Teamleiter, Abteilungsleiter) arbeiten nicht operativ im Helpdesk und müssen per Mail über anstehende Freigaben informiert werden, um Liegezeiten zu verhindern.
* Melder (Requesters) wünschen primär Transparenz über Eingangsbestätigungen und Statuswechsel ihrer Anfragen.

Um diesem Spannungsfeld gerecht zu werden, führt Feature F-038 ein **modulares Benachrichtigungskonzept** ein. Benutzer können ihre E-Mail-Benachrichtigungen granular nach Modul und Ereignis steuern oder über praxiserprobte Schnell-Presets („Nur Notfälle & Zuweisungen“, „Standard / Meine Vorgänge“, „Vollständiger Feed“, „Keine E-Mails“) mit einem Klick konfigurieren. Sicherheitskritische Transaktionsmails (wie Passwort-Resets) bleiben als systemische Pflichtbenachrichtigungen garantiert aktiv. Zusätzlich wird die funktionale Lücke der Benachrichtigung bei **Erst-Zuweisung an Bearbeiter (`ticket.assigned`)** geschlossen.

### User Stories
* **Als Agent / Bearbeiter** möchte ich wählen können, ob ich bei jeder Statusänderung oder nur bei Zuweisung an mich und SLA-Eskalationen benachrichtigt werde, damit mein Postfach frei von unnötigem Lärm bleibt.
* **Als 2nd-Level-Spezialist** möchte ich sofort per E-Mail benachrichtigt werden, wenn mir ein Ticket zugewiesen wurde (`ticket.assigned`), damit ich schnell reagieren kann, ohne permanent das Dashboard beobachten zu müssen.
* **Als Melder** möchte ich konfigurieren können, ob ich Status-Updates per E-Mail erhalten möchte, um meinen Posteingang schlank zu halten.
* **Als Genehmiger** möchte ich sicherstellen, dass mich Benachrichtigungen über offene Genehmigungsanträge zuverlässig erreichen.
* **Als Administrator** möchte ich revisionssicher nachvollziehen können, wenn Benutzer ihre Benachrichtigungseinstellungen anpassen, und wissen, dass sicherheitsrelevante Systemmails (Passwort-Reset) niemals deaktiviert werden können.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neuer Permission-Slug |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff; kann eigene Präferenzen verwalten und Audit-Logs einsehen | `user.notifications.manage` |
| **Teamlead** | Eigene Benachrichtigungs-Präferenzen verwalten | `user.notifications.manage` |
| **Agent** | Eigene Benachrichtigungs-Präferenzen verwalten | `user.notifications.manage` |
| **Approver** | Eigene Benachrichtigungs-Präferenzen verwalten | `user.notifications.manage` |
| **Requester** | Eigene Benachrichtigungs-Präferenzen verwalten | `user.notifications.manage` |
| **Revisor** | Nur Lesezugriff auf Audit-Trail der Konfigurationsänderungen | `user.notifications.manage` *(Lesen)* |

---

## 3. Datenbank-Design & Migrationen

Neue SQL-Migrationsdatei: `database/migrations/046_create_user_notification_preferences.sql` (sowie Pendants für MySQL, PostgreSQL und SQL Server):

```sql
CREATE TABLE IF NOT EXISTS `user_notification_preferences` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `event_key` VARCHAR(64) NOT NULL COMMENT 'z. B. ticket.assigned, approval.requested, sla.warning',
    `email_enabled` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = E-Mail aktiv, 0 = E-Mail stummgeschaltet',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_user_event` (`user_id`, `event_key`),
    INDEX `idx_unp_user` (`user_id`),
    CONSTRAINT `fk_unp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Backed Enums (`App\Enums\*`):**
  * `NotificationEvent`: Backed String Enum für alle unterstützten Ereignisse (`ticket.assigned`, `ticket.commented`, `ticket.created`, `ticket.status_changed`, `ticket.transferred`, `sla.warning`, `sla.breached`, `approval.requested`, `approval.decided`, `change.cab_review`, `change.decided`, `major_incident.broadcast`, `contract.cancellation_warning`).
  * `NotificationPreset`: Backed String Enum für Voreinstellungen (`urgent_only`, `my_work`, `all`, `none`, `custom`).
* **Models (`App\Models\*`):**
  * `UserNotificationPreference`: Modell für eine Benutzereinstellung (`id`, `userId`, `eventKey`, `emailEnabled`, `createdAt`, `updatedAt`).
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `NotificationPreferenceItemDto`: Einzelner Eintrag mit Metadaten (Event-Key, Label, Modul, Kategorie, Beschreibung, EmailEnabled, IsMandatory).
  * `SaveNotificationPreferencesDto`: Übergabe beim Speichern der Präferenzen (`userId`, `preferences`, `preset`, `actorUserId`, `ipAddress`, `userAgent`).
  * `UserNotificationPreferencesDto`: Gesamtdaten für die View (`userId`, `preset`, `itemsByCategory`).
* **Repositories (`App\Repositories\*`):**
  * `NotificationPreferenceRepository`: PDO-basierte Persistenz zur Abfrage und zum Upsert der Benutzereinstellungen in `user_notification_preferences`.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Neuer Service (`App\Services\*`):**
  * `NotificationPreferenceService`:
    * Ermittelt die effektiven Benachrichtigungseinstellungen eines Benutzers (unter Berücksichtigung rollenbasierter System-Defaults).
    * `shouldSendEmail(int $userId, NotificationEvent|string $event): bool` prüft vor jedem Mail-Enqueueing, ob der Empfänger E-Mails für dieses Ereignis wünscht.
    * Speichert neue Einstellungen in einer atomaren Transaktion mit reauditierbarem Logeintrag `user_notification_preferences_updated`.
* **Domain-Events (`EventDispatcher`) & Mail-Queue:**
  * Neues Event: `App\Events\TicketAssignedEvent` (wird in `TicketService::assignAgent` ausgelöst, wenn ein Ticket einem neuen Bearbeiter zugewiesen wird).
  * Erweiterung von `QueueNotificationMailListener`:
    * Behandelt `TicketAssignedEvent`: Sendet eine Mail an den Bearbeiter, sofern `ticket.assigned` aktiv ist.
    * Prüft bei `ticket.created`, `ticket.status_changed` und `ticket.transferred` die Benutzerpräferenz via `shouldSendEmail()`.
  * Erweiterung von `SlaCalculatorService`: Prüft `shouldSendEmail()` bei `sla.warning` und `sla.breached`.

---

## 6. Controller, Views & WebGUI

* **Web-Controller & Routen:**
  * `GET /profile/notifications`: `ProfileNotificationController::index` (Anzeige des Einstellungsformulars mit Presets und Modulkategorien).
  * `POST /profile/notifications`: `ProfileNotificationController::save` (CSRF-geschütztes Speichern mit Erfolgsmeldung).
* **Views & GUI-Ergonomie:**
  * `views/profile/notifications.php`: Strukturierte Oberfläche mit Schnell-Preset-Buttons („Nur Notfälle“, „Meine Vorgänge“, „Alles“, „Keine E-Mails“), kategorisierten Schaltern für jedes Modul und hervorgehobener Kennzeichnung unveränderlicher Sicherheitsmails.
  * `views/profile/index.php`: Verlinkung und Status-Badge im Benutzerprofil.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen.
- [x] DTOs als typisierte `readonly class`.
- [x] Reine Models ohne SQL/PDO; Repository kapselt Persistenz vollständig.
- [x] Revisionssicheres Audit-Log (`user_notification_preferences_updated`) bei Einstellungsänderungen.
- [x] System-Mails (Passwort-Reset) können nicht deaktiviert werden.
- [x] Automatische Benachrichtigung bei Erst-Zuweisung an Bearbeiter (`ticket.assigned`).
- [x] Unit- und Integrationstests unter `tests/Unit/NotificationPreferencesTest.php` erfolgreich.
- [x] Dokumentations-Prüfung `php bin/verify_docs.php` besteht ohne Fehler.
