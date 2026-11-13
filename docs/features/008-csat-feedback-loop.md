# [F-008] Customer Satisfaction (CSAT) & Service-Feedback-Loop

* **Status:** ✅ Umgesetzt
* **ITIL v4 Practice:** Continual Improvement, Service Desk
* **Verwandte Features:** [`F-001 (Ticket- & Katalog-Vorlagen über WebGUI)`](001-ticket-templates-webgui.md), [`F-002 (Multi-Service-Center)`](002-service-centers-esm.md), [`F-006 (Mail-Administration)`](006-mail-administration-and-monitor.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
ITIL v4 verlangt einen kontinuierlichen Verbesserungsprozess (*Continual Service Improvement*). Bisher endet der Lebenszyklus eines Tickets mit dem Status `resolved` bzw. `closed`, ohne dass systematisch erhoben wird, wie zufrieden der Anwender mit der Lösungsqualität, der Bearbeitungszeit und der Freundlichkeit des Service Desks war:
1. **Automatisierte 1-Klick-Feedback-Schleife:** Nach Ticket-Lösung erhält der Melder eine E-Mail mit 1-Klick-Bewertungs-Icons (z. B. 1–5 Sterne).
2. **Optionale Nutzung & dreistufige Steuerung (Standard: Deaktiviert):** Die Feedback-Funktion ist rein optional und im Auslieferungszustand systemweit standardmäßig **deaktiviert**. Die Aktivierung und Aussteuerung erfolgt flexibel über drei Ebenen:
   * **Global:** Zentraler Hauptschalter in den Systemeinstellungen (`system_settings`).
   * **Je Service-Center:** Unabhängiges Ein-/Ausschalten pro Fachbereich (`service_centers`, z. B. IT aktiv, vertrauliches HR inaktiv).
   * **Je Leistung:** Granulare Steuerung auf Ebene des Service-Katalogs (`service_catalog_items`, z. B. für Hardware-Bestellungen aktiv, für rein administrative Aufgaben inaktiv).
3. **Barrierefreies Ausfüllen:** Requester müssen sich für die Abgabe der Bewertung nicht zwingend anmelden (sicheres, einmalig gültiges Token mit Ablaufdatum).
4. **Konfigurierbare Fragebögen je Service-Center:** IT kann andere Fragen stellen (z. B. *„War die technische Lösung verständlich?“*) als HR (z. B. *„Wurde dein Anliegen vertraulich behandelt?“*).
5. **Analytisches CSAT-Dashboard:** Auswertung von Zufriedenheitstrends nach Service-Center, Agent, Leistung/Kategorie und Zeitraum zur gezielten Schulung und Prozessoptimierung.

```mermaid
flowchart TD
    Resolved["Ticket gelöst / geschlossen"] --> CheckGlobal{"CSAT global aktiv?<br/>(system_settings: csat.enabled == 1)"}
    CheckGlobal -- Nein (Standard) --> NoCSAT["Keine Feedback-Mail versenden"]
    CheckGlobal -- Ja --> CheckSC{"Service-Center aktiv?<br/>(service_centers.is_csat_enabled == 1)"}
    CheckSC -- Nein --> NoCSAT
    CheckSC -- Ja --> CheckItem{"Leistung / Katalog-Vorlage aktiv?<br/>(service_catalog_items.is_csat_enabled == 1)"}
    CheckItem -- Nein --> NoCSAT
    CheckItem -- Ja --> GenToken["Einmal-Token generieren & ticket_feedback anlegen"]
    GenToken --> MailQueue["Feedback-Einladung in mail_queue einreihen"]
    MailQueue --> UserAction["Anwender klickt Bewertung (1–5 Sterne)"]
    UserAction --> FeedbackPage["Öffentliche Feedback-Maske (Token-Validierung)"]
    FeedbackPage --> SaveFeedback["Speicherung Bewertung & Freitextkommentar"]
    SaveFeedback --> Dashboard["CSAT-KPI-Reporting für Teamleads & Admins"]
```

### User Stories
* **Als Administrator** möchte ich CSAT global per Hauptschalter aktivieren oder deaktivieren können (im Standard deaktiviert), damit das System ohne unerwünschte Kundenbefragungen in Betrieb genommen werden kann.
* **Als Administrator oder Service-Center-Leiter** möchte ich die Feedback-Schleife gezielt je Service-Center (z. B. IT ja, Personalwesen nein) freischalten können.
* **Als Vorlagen-Designer / Teamlead** möchte ich bei jeder Leistung im Service-Katalog festlegen können, ob nach Abschluss eine Feedback-Umfrage versendet werden soll (z. B. aktiviert für Standard-Leistungen, deaktiviert für sensible Rechtevergaben).
* **Als Requester** möchte ich mit einem Klick in der Lösungs-E-Mail eine Bewertung (1 bis 5 Sterne) und optional ein kurzes Textfeedback abgeben können, ohne mich einloggen zu müssen.
* **Als Agent** möchte ich das Feedback zu meinen gelösten Tickets sehen können, um meine Servicequalität kontinuierlich zu verbessern.
* **Als Teamlead / Service Manager** möchte ich in einem CSAT-Dashboard den durchschnittlichen Zufriedenheitswert, die Rücklaufquote und negative Bewertungen einsehen können, um proaktiv nachzufassen.
* **Als Administrator** möchte ich festlegen können, ob bei jedem berechtigten Ticket oder stichprobenartig (z. B. 20% Quote) Feedback angefordert wird, sowie Cooldown-Zeiten gegen Umfrage-Müdigkeit konfigurieren.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Globalen Schalter verwalten, CSAT für Service-Center und Leistungen konfigurieren, Fragen & Skalen definieren, globale Auswertungen. | `csat.manage`, `system_settings.manage`, `service_center.manage`, `template.manage` |
| **Teamlead** | Einsicht in CSAT-Kennzahlen der eigenen Service-Center; Konfiguration von CSAT für das eigene Service-Center und zugeordnete Katalog-Leistungen. | `csat.view`, `template.manage` |
| **Agent** | Kann Feedback zu den eigenen zugewiesenen Tickets einsehen. | – |
| **Requester** | Kann Feedback über den Token-Link anonym oder personalisiert abgeben. | – |
| **Revisor** | Revisionssicherer Lesezugriff auf alle Zufriedenheitsstatistiken und Konfigurationsänderungen. | `csat.view` |

---

## 3. Datenbank-Design & Migrationen

### Kaskadierende Konfiguration & Standardwerte
1. **Globale Ebene:** In `system_settings` wird der Schlüssel `csat.enabled` mit Standardwert `'0'` geführt.
2. **Service-Center-Ebene:** Tabelle `service_centers` erhält die Spalte `is_csat_enabled TINYINT(1) NOT NULL DEFAULT 0`.
3. **Leistungs-Ebene:** Tabelle `service_catalog_items` erhält die Spalte `is_csat_enabled TINYINT(1) NOT NULL DEFAULT 0`.

```sql
-- Migration: database/migrations/018_create_csat_feedback_and_options.sql

-- 1. Globale Systemeinstellung (Standard: deaktiviert)
INSERT INTO `system_settings` (`setting_key`, `setting_value`, `description`)
VALUES
    ('csat.enabled', '0', 'Globaler Hauptschalter für CSAT-Feedback-Umfragen (0 = deaktiviert, 1 = aktiviert)'),
    ('csat.token_validity_days', '7', 'Gültigkeitsdauer des Einmal-Feedback-Links in Tagen'),
    ('csat.cooldown_days', '14', 'Cooldown-Tage je Melder gegen Umfrage-Müdigkeit (0 = immer senden)'),
    ('csat.default_sample_rate', '100', 'Prozentuale Stichprobenquote berechtigter Tickets (1-100)')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- 2. Erweiterung Service-Center (Standard: deaktiviert)
ALTER TABLE `service_centers`
    ADD COLUMN `is_csat_enabled` TINYINT(1) NOT NULL DEFAULT 0
        COMMENT 'CSAT-Feedback für dieses Service-Center aktiv (Standard: 0 = deaktiviert)'
        AFTER `is_active`;

-- 3. Erweiterung Service-Katalog / Leistungen (Standard: deaktiviert)
ALTER TABLE `service_catalog_items`
    ADD COLUMN `is_csat_enabled` TINYINT(1) NOT NULL DEFAULT 0
        COMMENT 'CSAT-Feedback für diese Katalog-Leistung aktiv (Standard: 0 = deaktiviert)'
        AFTER `is_active`;

-- 4. Tabelle für Feedback-Datensätze
CREATE TABLE IF NOT EXISTS `ticket_feedback` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL UNIQUE,
    `service_center_id` INT UNSIGNED NOT NULL,
    `catalog_item_id` INT UNSIGNED NULL COMMENT 'Zugeordnete Leistung zum Erhebungszeitpunkt',
    `agent_id` INT UNSIGNED NULL,
    `rating` TINYINT UNSIGNED NOT NULL COMMENT '1 bis 5 Sterne',
    `comment` TEXT NULL COMMENT 'Optionales Freitext-Feedback',
    `token_hash` VARCHAR(64) NOT NULL UNIQUE COMMENT 'SHA-256 des Einmal-Tokens',
    `token_expires_at` TIMESTAMP NOT NULL,
    `submitted_at` TIMESTAMP NULL DEFAULT NULL,
    `ip_address_pseudonymized` VARCHAR(45) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_feedback_sc_rating` (`service_center_id`, `rating`),
    INDEX `idx_feedback_catalog_rating` (`catalog_item_id`, `rating`),
    INDEX `idx_feedback_agent` (`agent_id`),
    CONSTRAINT `fk_tf_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tf_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tf_catalog` FOREIGN KEY (`catalog_item_id`) REFERENCES `service_catalog_items` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_tf_agent` FOREIGN KEY (`agent_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 4. Domänen-Schicht & Auswertungslogik

### Kaskaden-Prüfung (`CsatDecisionService`)
Beim Übergang eines Tickets in den Status `resolved` bzw. `closed` entscheidet die Domänenlogik deterministisch nach folgendem Regelwerk über das Auslösen der Feedback-Schleife:

1. **Globaler Hauptschalter:** Ist `system_settings.csat.enabled != '1'`, wird die Auswertung sofort abgebrochen (kein Token, keine Mail).
2. **Service-Center-Freigabe:** Ist `service_centers.is_csat_enabled != 1` für das Ticket-Center, erfolgt kein Feedback-Versand.
3. **Leistungs-Freigabe (`service_catalog_items`):**
   * Handelt es sich um ein Ticket mit verknüpfter Leistung (`ticket.catalog_item_id IS NOT NULL`), muss `service_catalog_items.is_csat_enabled == 1` erfüllt sein.
   * Bei Direkt-Incidents ohne verknüpfte Katalog-Leistung greift eine dedizierte Option bzw. der Service-Center-Standard für Freitext-Störungen.
4. **Cooldown & Stichprobe:** Wurde ein Melder innerhalb der Cooldown-Frist (`csat.cooldown_days`) bereits befragt oder greift die Zufallsstichprobe (`csat.default_sample_rate`) nicht, wird die Einladung unterdrückt.

* **Models & DTOs:**
  * `App\Models\TicketFeedback`
  * `App\DTO\Csat\CsatConfigurationDto` (kapselt die Konfigurationswerte je Center/Leistung)
  * `App\DTO\Csat\SubmitFeedbackDto`
  * `App\DTO\Csat\CsatReportFilterDto`
  * `App\DTO\Csat\CsatMetricsDto`
* **Services:**
  * `CsatService`: Führt die Kaskaden-Prüfung durch, generiert kryptografisch sichere Tokens (`random_bytes`), reiht Feedback-Mails in die `mail_queue` ein, validiert Einmal-Tokens bei Einlösung und berechnet CSAT-KPIs.
* **Datenschutz (DSGVO):** Berücksichtigung der nächtlichen DSGVO-Pseudonymisierung (Meilenstein M5) – Freitextkommentare und Melderbezug werden nach Ablauf der Aufbewahrungsfrist pseudonymisiert, aggregierte Bewertungen (Sterne) bleiben für KPIs erhalten.

---

## 5. WebGUI & Administration

Die Konfiguration erfolgt integriert an den bestehenden Fachobjekten ohne Medienbrüche:

1. **Globale Systemeinstellungen (`/admin/settings`):**
   * Hauptschalter: *„CSAT-Feedback-Loop aktivieren“* (Checkbox / Switch, Standard: deaktiviert).
   * Basiseinstellungen für Token-Gültigkeit (z. B. 7 Tage), Cooldown (z. B. 14 Tage) und Stichprobenquote (1–100%).
2. **Service-Center-Verwaltung (`/admin/service-centers/{id}`):**
   * Einstellungs-Option: *„CSAT-Feedback für dieses Service-Center aktivieren“* (Checkbox, Standard: deaktiviert).
   * Hinweis-Badge zur übergeordneten globalen Einstellung (z. B. Warnhinweis, wenn global deaktiviert).
3. **Service-Katalog- & Vorlagen-Verwaltung (`/admin/templates/{id}`):**
   * Schalter im Vorlagen-Formular: *„CSAT-Feedback für diese Leistung anfordern“* (Checkbox, Standard: deaktiviert).
4. **Melder-Maske (`GET /feedback/{token}` & `POST /feedback/{token}`):**
   * Barrierefreie, responsive Bewertungsmaske (SVG-Sterne 1–5, optionales Textfeld, keine Emojis).
5. **CSAT-Dashboard (`GET /admin/csat`):**
   * Filter nach Zeitraum, Service-Center, Agent und Leistung.
   * KPI-Karten (Rücklaufquote, Net CSAT Score, Durchschnittsbewertung).

---

## 6. Abnahmekriterien

- [x] **Standard-Deaktivierung:** Nach Einspielen der Migration ist CSAT global (`csat.enabled = '0'`), an allen Service-Centern (`is_csat_enabled = 0`) und an allen Leistungen (`is_csat_enabled = 0`) inaktiv.
- [x] **Kaskaden-Absicherung:** Beim Schließen eines Tickets wird nur dann ein Feedback-Datensatz und eine E-Mail generiert, wenn sowohl die globale Option, das zuständige Service-Center als auch die konkrete Leistung aktiviert sind.
- [x] **Unabhängige Steuerung:** Die Deaktivierung eines einzelnen Service-Centers oder einer einzelnen Leistung unterbindet Feedback zielgenau nur für diesen Kontext.
- [x] **Globaler Not-Aus:** Wird der globale Hauptschalter deaktiviert, werden systemweit keinerlei Feedback-Einladungen versendet.
- [x] **Token-Sicherheit:** Jedes Token kann nur genau einmal eingelöst werden und verfällt nach Ablauf der Frist (z. B. 7 Tage).
- [x] **Mandantentrennung & RBAC:** Service-Center-Teamleads sehen nur CSAT-Auswertungen ihres eigenen Bereichs.
- [x] **Reporting-Integration:** Bewertungen fließen nach Leistung und Service-Center aufgeschlüsselt in das Enterprise Reporting ein.
