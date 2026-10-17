# [F-008] Customer Satisfaction (CSAT) & Service-Feedback-Loop

* **Status:** 📝 Geplant
* **ITIL v4 Practice:** Continual Improvement, Service Desk
* **Verwandte Features:** [`F-002 (Multi-Service-Center)`](002-service-centers-esm.md), [`F-006 (Mail-Administration)`](006-mail-administration-and-monitor.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
ITIL v4 verlangt einen kontinuierlichen Verbesserungsprozess (*Continual Service Improvement*). Bisher endet der Lebenszyklus eines Tickets mit dem Status `resolved` bzw. `closed`, ohne dass systematisch erhoben wird, wie zufrieden der Anwender mit der Lösungsqualität, der Bearbeitungszeit und der Freundlichkeit des Service Desks war:
1. **Automatisierte 1-Klick-Feedback-Schleife:** Nach Ticket-Lösung erhält der Melder eine E-Mail mit 1-Klick-Bewertungs-Icons (z. B. 1–5 Sterne / Smileys).
2. **Barrierefreies Ausfüllen:** Requester müssen sich für die Abgabe der Bewertung nicht zwingend anmelden (sicheres, einmalig gültiges Token mit Ablaufdatum).
3. **Konfigurierbare Fragebögen je Service-Center:** IT kann andere Fragen stellen (z. B. *„War die technische Lösung verständlich?“*) als HR (z. B. *„Wurde Ihr Anliegen vertraulich behandelt?“*).
4. **Analytisches CSAT-Dashboard:** Auswertung von Zufriedenheitstrends nach Service-Center, Agent, Ticket-Kategorie und Zeitraum zur gezielten Schulung und Prozessoptimierung.

```mermaid
flowchart LR
    Resolved["Ticket gelöst / geschlossen"] --> Event["Event: ticket.resolved"]
    Event --> Mail["Asynchrone E-Mail mit One-Click-Token"]
    Mail --> FeedbackPage["Öffentliche Feedback-Maske (Token-basiert)"]
    FeedbackPage --> Store["Speicherung in ticket_feedback & Audit"]
    Store --> Dashboard["CSAT-KPI-Reporting für Teamleads & Admins"]
```

### User Stories
* **Als Requester** möchte ich mit einem Klick in der Lösungs-E-Mail eine Bewertung (1 bis 5 Sterne) und optional ein kurzes Textfeedback abgeben können, ohne mich einloggen zu müssen.
* **Als Agent** möchte ich das Feedback zu meinen gelösten Tickets sehen können, um meine Servicequalität kontinuierlich zu verbessern.
* **Als Teamlead / Service Manager** möchte ich in einem CSAT-Dashboard den durchschnittlichen Zufriedenheitswert, die Rücklaufquote und negative Bewertungen einsehen können, um proaktiv nachzufassen.
* **Als Administrator** möchte ich festlegen können, ob bei jedem Ticket oder stichprobenartig (z. B. 20% Quote) Feedback angefordert wird, sowie Cooldown-Zeiten gegen Umfrage-Müdigkeit konfigurieren.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: CSAT-Umfragen konfigurieren, Fragen & Skalen definieren, globale Auswertungen. | `csat.manage` |
| **Teamlead** | Einsicht in CSAT-Kennzahlen und Detailfeedbacks der eigenen Service-Center. | `csat.view` |
| **Agent** | Kann Feedback zu den eigenen zugewiesenen Tickets einsehen. | – |
| **Requester** | Kann Feedback über den Token-Link anonym oder personalisiert abgeben. | – |
| **Revisor** | Revisionssicherer Lesezugriff auf alle Zufriedenheitsstatistiken. | `csat.view` |

---

## 3. Datenbank-Design & Migrationen

```sql
-- Migration: database/migrations/013_create_csat_feedback.sql

CREATE TABLE IF NOT EXISTS `ticket_feedback` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL UNIQUE,
    `service_center_id` INT UNSIGNED NOT NULL,
    `agent_id` INT UNSIGNED NULL,
    `rating` TINYINT UNSIGNED NOT NULL COMMENT '1 bis 5 Sterne',
    `comment` TEXT NULL COMMENT 'Optionales Freitext-Feedback',
    `token_hash` VARCHAR(64) NOT NULL UNIQUE COMMENT 'SHA-256 des Einmal-Tokens',
    `token_expires_at` TIMESTAMP NOT NULL,
    `submitted_at` TIMESTAMP NULL DEFAULT NULL,
    `ip_address_pseudonymized` VARCHAR(45) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_feedback_sc_rating` (`service_center_id`, `rating`),
    INDEX `idx_feedback_agent` (`agent_id`),
    CONSTRAINT `fk_tf_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tf_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tf_agent` FOREIGN KEY (`agent_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 4. Domänen-Schicht & Services

* **Models & DTOs:** `App\Models\TicketFeedback`, `SubmitFeedbackDto`, `CsatReportFilterDto`, `CsatMetricsDto`.
* **Services:**
  * `CsatService`: Generiert kryptografisch sichere Tokens (`random_bytes`), versendet Feedback-Anfragen über die `mail_queue`, validiert Einmal-Tokens und berechnet CSAT-KPIs (Net CSAT, Rücklaufquote).
* **Datenschutz (DSGVO):** Berücksichtigung der nächtlichen DSGVO-Pseudonymisierung (Meilenstein M5) – Freitextkommentare und Melderbezug werden nach Ablauf der Aufbewahrungsfrist pseudonymisiert, aggregierte Bewertungen (Sterne) bleiben für KPIs erhalten.

---

## 5. WebGUI & Controller

* `GET /feedback/{token}` & `POST /feedback/{token}` – Barrierefreie, responsive Bewertungsmaske.
* `GET /admin/csat` – Dashboard mit Filter nach Service-Center, Zeiträumen und CSAT-Verlaufsgrafik.
* `GET /admin/csat/settings` – Konfiguration von Fristen, Cooldowns und Textvorlagen.

---

## 6. Abnahmekriterien

- [ ] Jedes Token kann nur genau einmal eingelöst werden und verfällt nach Ablauf der Frist (z. B. 7 Tage).
- [ ] CSAT-Werte fließen automatisch in das Enterprise Reporting ein.
- [ ] Strikte Trennung nach Service-Centern (HR-Bewertungen nur für HR-Teamleads sichtbar).
