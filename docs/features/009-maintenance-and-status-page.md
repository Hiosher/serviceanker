# [F-009] Wartungsfenster, Service-Status-Page & Incident-Broadcast-Banner

* **Status:** ✅ Umgesetzt
* **ITIL v4 Practice:** Service Desk, Incident Management, Change Enablement
* **Verwandte Features:** [`F-002 (Multi-Service-Center)`](002-service-centers-esm.md), [`F-001 (Vorlagen)`](001-ticket-templates-webgui.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bei geplanten Wartungen (aus dem Change Enablement) oder akuten Großstörungen (Major Incidents) wird der Service Desk häufig von redundanten Anrufen und Tickets überschwemmt:
1. **Interne Service-Status-Page:** Transparente Übersicht für alle Mitarbeiter über den Betriebszustand zentraler Geschäftsanwendungen und Services (z. B. *ERP, E-Mail, VPN, Telefonie, HR-Portal*).
2. **Incident-Broadcast-Banner (Ticket Deflection):** Bei aktiven Störungen wird im Requester-Portal ein auffälliges Banner angezeigt (*„Störung: Exchange E-Mail aktuell gestört – Technik arbeitet bereits an der Behebung“*), inkl. Button *„Ich bin auch betroffen“*, wodurch Duplikat-Tickets vermieden werden.
3. **SLA-Pausierung durch Wartungsfenster:** Planmäßige Wartungen können verknüpften CIs und Tickets zugeordnet werden, sodass die Netto-SLA-Berechnung während der genehmigten Wartung automatisch pausiert.

```mermaid
flowchart TD
    Change["Geplanter Change / Major Incident"] --> Broadcast["Broadcast-Nachricht & Wartungsfenster"]
    Broadcast --> StatusPage["Öffentliche Status-Page (/status)"]
    Broadcast --> PortalBanner["Warnbanner im Requester-Portal"]
    PortalBanner --> Deflect{"Möchte Ticket erstellen?"}
    Deflect -->|"Sieht Banner: 'Bereits bekannt'"| Saved["Ticket vermieden (Deflection)"]
    Deflect -->|"Klickt 'Mich benachrichtigen'"| Subscriber["Wird automatisch bei Lösung informiert"]
```

### User Stories
* **Als Requester** möchte ich auf einer Status-Page sofort sehen, ob ein System gestört oder in Wartung ist, bevor ich ein Support-Ticket eröffne.
* **Als Incident Manager / Teamlead** möchte ich mit wenigen Klicks ein Broadcast-Banner schalten können, um alle Anwender über eine akute Störung zu informieren.
* **Als Requester** möchte ich mich an eine bestehende Großstörung "anhängen" können, um automatisch per E-Mail informiert zu werden, wenn der Dienst wieder verfügbar ist.
* **Als Administrator** möchte ich definieren können, ob ein Wartungsfenster SLA-Fristen für betroffene Services einfriert.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin & Teamlead** | Anlegen, Bearbeiten und Schalten von Broadcast-Meldungen, Wartungsfenstern und Status-Services. | `service_status.manage` |
| **Agent** | Kann Störungsmeldungen einsehen und Tickets mit Großstörungen verknüpfen. | `service_status.view` |
| **Requester** | Sieht die Status-Page und Broadcast-Banner im Portal. | – |
| **Revisor** | Revisionssicherer Lesezugriff auf Historie aller Wartungen und Broadcasts. | `service_status.view` |

---

## 3. Datenbank-Design & Migrationen

```sql
-- Migration: database/migrations/014_create_status_page_and_maintenance.sql

CREATE TABLE IF NOT EXISTS `monitored_services` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `service_center_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(120) NOT NULL,
    `description` VARCHAR(255) NULL,
    `current_status` VARCHAR(30) NOT NULL DEFAULT 'operational' COMMENT 'operational, degraded, partial_outage, major_outage, maintenance',
    `ci_id` INT UNSIGNED NULL COMMENT 'Verknüpfung zu CMDB-Asset (F-004)',
    `display_order` INT UNSIGNED NOT NULL DEFAULT 10,
    `is_visible_public` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_ms_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `service_incidents_broadcasts` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `service_id` INT UNSIGNED NULL,
    `title` VARCHAR(200) NOT NULL,
    `message` TEXT NOT NULL,
    `severity` VARCHAR(30) NOT NULL DEFAULT 'warning' COMMENT 'info, warning, critical',
    `status` VARCHAR(30) NOT NULL DEFAULT 'active' COMMENT 'scheduled, investigating, identified, monitoring, resolved',
    `start_time` TIMESTAMP NOT NULL,
    `end_time` TIMESTAMP NULL DEFAULT NULL,
    `pause_sla` TINYINT(1) NOT NULL DEFAULT 0,
    `show_banner_in_portal` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by_user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_sib_service` FOREIGN KEY (`service_id`) REFERENCES `monitored_services` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_sib_user` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 4. Domänen-Schicht & Services

* **Models & Enums:** `MonitoredService`, `ServiceIncidentBroadcast`, `ServiceHealthStatus` (`OPERATIONAL`, `DEGRADED`, `MAJOR_OUTAGE`, `MAINTENANCE`).
* **Services:**
  * `StatusPageService`: Liefert aggregierten Status für Portale, verwaltet Broadcast-Banner und benachrichtigt abonnierte Anwender bei Statuswechseln.
  * Integration in `SlaCalculatorService`: Prüft bei aktiver Wartung mit `pause_sla = 1`, ob die Bearbeitungszeit im Wartungszeitraum gutgeschrieben wird.

---

## 5. WebGUI & Controller

* `GET /status` – Öffentliche bzw. interne Übersicht der Systemzustände.
* Einbindung in `views/requester/dashboard.php` – Auffälliges Banner bei aktiven Meldungen.
* `GET /admin/services` & `POST /admin/services/broadcast` – Verwaltungsoberfläche für Service-Desk-Leads.

---

## 6. Abnahmekriterien

- [x] Wartungsfenster mit `pause_sla = 1` pausieren die Netto-SLA-Berechnung deterministisch.
- [x] Banner werden im Requester-Portal ohne Performance-Einbußen gerendert.
- [x] Vollständige Audit-Protokollierung bei Status-Änderungen.
