# [F-011] Webhook- & Event-Automation-Engine (Outbound Webhooks & REST Trigger)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Incident Management, Continual Improvement
* **Verwandte Features:** [`M3 (Routing & SLA)`](../../database/migrations/003_create_sla_and_holidays.sql), [`F-002 (Service-Center)`](002-service-centers-esm.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
IT-Organisationen setzen auf vernetzte Systeme: Monitoring-Lösungen (Zabbix, Checkmk, Prometheus/Grafana) sollen automatisch Incidents eröffnen, während ChatOps-Tools (Microsoft Teams, Slack, Mattermost) Echtzeit-Benachrichtigungen bei kritischen P1-Incidents oder SLA-Bruch empfangen müssen:
1. **Outbound Webhooks:** Bei bestimmten Domain-Events (`ticket.created`, `ticket.status_changed`, `sla.breached`, `approval.requested`) werden formatierte JSON-Payloads an konfigurierte Endpunkte oder Webhook-URLs (Teams/Slack Incoming Webhooks) gesendet.
2. **Asynchrone Webhook-Queue:** Webhook-Aufrufe dürfen niemals den HTTP-Request blockieren (analog zur `mail_queue`), sondern werden asynchron über einen CLI-Worker mit Exponential Backoff bei Verbindungsfehlern verarbeitet.
3. **Inbound Monitoring Trigger:** Schlanker REST-Endpunkt zur direkten Eröffnung von Incidents aus Alarmierungssystemen inkl. automatischer Priorisierung, Alarm-Deduplizierung und CI-Zuordnung.

```mermaid
flowchart LR
    Event["Domain Event (z. B. ticket.created)"] --> Dispatcher["EventDispatcher"]
    Dispatcher --> Queue["webhook_queue (DB)"]
    Queue --> Worker["CLI-Worker: cron_webhook_queue.php"]
    Worker -->|"JSON Payload"| Teams["Microsoft Teams / Slack Channel"]
    Worker -->|"JSON Payload"| Custom["Custom API / Automatisierung"]

    Monitoring["Zabbix / Checkmk / Grafana"] -->|"Inbound Webhook API"| InboundSvc["MonitoringIngestService"]
    InboundSvc --> Ticket["Incident erzeugt / aktualisiert"]
```

### User Stories
* **Als IT-Leiter** möchte ich einen Webhook einrichten, der bei jedem kritischen `P1_CRITICAL`-Incident sofort eine formatierte Nachricht in den Microsoft Teams-Kanal *"IT-Notfallrunde"* sendet.
* **Als Systemadministrator** möchte ich Alarme aus dem Monitoring per HTTP-POST an ServiceAnker senden, sodass automatisch ein Incident erstellt und dem zuständigen Service-Center zugewiesen wird.
* **Als Administrator** möchte ich im Webhook-Log einsehen können, welche Payloads versendet wurden, welche HTTP-Antwortcodes zurückkamen und fehlgeschlagene Aufrufe manuell wiederholen können.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Webhook-Abonnements pflegen, Inbound-API-Tokens verwalten, Webhook-Queue überwachen. | `webhook.manage` |
| **Teamlead** | Webhook-Benachrichtigungen für das eigene Service-Center einsehen. | `webhook.view` |
| **Revisor** | Revisionssicherer Lesezugriff auf Webhook-Historie und Trigger-Logs. | `webhook.view` |

---

## 3. Datenbank-Design & Migrationen

```sql
-- Migration: database/migrations/014_create_webhooks.sql

CREATE TABLE IF NOT EXISTS `webhook_subscriptions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(120) NOT NULL,
    `target_url` VARCHAR(255) NOT NULL,
    `http_method` VARCHAR(10) NOT NULL DEFAULT 'POST',
    `secret_token` VARCHAR(100) NULL COMMENT 'HMAC-SHA256 Signatur-Secret',
    `subscribed_events` JSON NOT NULL COMMENT 'Array: ticket.created, sla.breached etc.',
    `filter_service_center_id` INT UNSIGNED NULL,
    `payload_format` VARCHAR(20) NOT NULL DEFAULT 'generic_json' COMMENT 'generic_json, ms_teams, slack',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_ws_sc` FOREIGN KEY (`filter_service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `webhook_queue` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `subscription_id` INT UNSIGNED NOT NULL,
    `event_name` VARCHAR(100) NOT NULL,
    `payload_json` MEDIUMTEXT NOT NULL,
    `status` VARCHAR(20) NOT NULL DEFAULT 'queued' COMMENT 'queued, sending, success, failed',
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `last_http_code` INT UNSIGNED NULL,
    `last_error` TEXT NULL,
    `scheduled_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `delivered_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_wh_dispatch` (`status`, `scheduled_at`),
    CONSTRAINT `fk_wq_sub` FOREIGN KEY (`subscription_id`) REFERENCES `webhook_subscriptions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 4. Domänen-Schicht & Services

* **Services:**
  * `WebhookQueueService`: Kapselt die Abarbeitung über den CLI-Worker (`cli/cron_webhook_queue.php`), signiert ausgehende Payloads mittels `hash_hmac('sha256', ...)` im Header `X-ServiceAnker-Signature` und unterstützt MS-Teams-Adaptive-Cards sowie Slack-Webhook-Formate.
  * `MonitoringIngestService`: Verarbeitet eingehende Alarme, verhindert Duplikate bei wiederholten Monitoring-Pings und verknüpft automatisch das passende CI.

---

## 5. WebGUI & Controller

* `GET /admin/webhooks` & `POST /admin/webhooks` – Konfiguration von Ziel-URLs, Ereignisfiltern und Formaten.
* `POST /admin/webhooks/{id}/test` – Sofortiger Testaufruf mit Beispieldaten.
* `POST /api/v1/inbound/monitoring-alert` – Inbound-Endpunkt für Überwachungssysteme.

---

## 6. Abnahmekriterien

- [x] Webhook-Ausführung erfolgt zu 100% asynchron über die Datenbank-Queue.
- [x] Schutz vor Datenlecks: Sensible Ticket-Daten können auf Wunsch gefiltert/maskiert werden.
- [x] Revisionssicherer Audit-Trail für jede Webhook-Aktion.
