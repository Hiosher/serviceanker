# [F-029] Optionale Deaktivierung von Fristen (SLA) auf Vorlagen-Ebene

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Level Management, Service Request Management, Incident Management, Change Enablement
* **Verwandte Features:** F-001 (WebGUI-Verwaltung für Vorlagen), M3 (Netto-SLA, Routing & Mail-Queue), F-015 (Dynamische Vorlagen & Workflows), F-023 (Ticket-Ergonomie)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Aktuell berechnet **ServiceAnker** bei jeder Ticketerstellung (Incident, Service Request oder Change) über den `StartSlaTimerListener` und `PriorityMatrixService` automatisch verbindliche Netto-Reaktions- und Lösungsfristen (`first_response_due_at`, `resolution_due_at`) anhand der ermittelten Priorität bzw. des hinterlegten Standard-SLA-Profils des Service-Centers.

In der Praxis gibt es jedoch zahlreiche Vorgänge und Service-Leistungen, für die **keine zeitlichen Zusicherungen (Fristen/SLAs)** gelten sollen oder dürfen:
1. **Reine Informationsanfragen, Feedback & Vorschläge:** Anforderungen ohne zeitlichen Druck, bei denen keine Eskalationswarnungen erzeugt werden sollen.
2. **Langläufer & Daueraufgaben:** Interne Projekte, wiederkehrende Hintergrundprüfungen oder vorbereitende Checklisten.
3. **Standardisierte Bestell- oder Meldevorgänge ohne SLA-Zusage:** Katalog-Leistungen, die nach Verfügbarkeit abgearbeitet werden.
4. **Vermeidung von SLA-Fehlalarmen & KPI-Verzerrung:** Werden solche Tickets mit Fristen versehen, führt dies zu unnötigen Vorwarn-Mails, Überlaufen des SLA-Monitors (`cli/sla_monitor.php`) und Verzerrung der First-Response- und Resolution-Attainment-KPIs im Reporting.

Dieses Feature ermöglicht es Administratoren und Service-Designern, in den Vorlageneinstellungen (`service_catalog_items`) Fristen und deren SLA-Berücksichtigung explizit per Umschalter zu deaktivieren (`is_sla_enabled = false`).

### User Stories
* **Als Vorlagen-Administrator (Admin / Teamlead)** möchte ich in den Vorlageneinstellungen einen Schalter *„Fristen & SLA-Überwachung aktivieren“* konfigurieren können, damit für anspruchslose oder rein informative Vorlagen keine künstlichen Deadlines erzeugt werden.
* **Als Support-Agent** möchte ich in der Ticket-Detailansicht und der Ticket-Liste sofort erkennen, dass ein Vorgang fristfrei ist (Anzeige *„Keine Frist vereinbart“* statt rot blinkender SLA-Warnung), damit ich mich auf echte Notfälle und zeitkritische Tickets konzentrieren kann.
* **Als Service-Desk-Leitung** möchte ich, dass Tickets ohne Fristen in den SLA-Statistiken neutral behandelt werden, damit die vertraglichen SLA-Erfüllungsquoten nicht negativ durch scheinbare Fristüberschreitungen verfälscht werden.
* **Als Systembetreiber** möchte ich, dass der Hintergrund-Worker (`cli/sla_monitor.php`) fristfreie Tickets ignoriert und weder Vorwarnungen (`sla_warning_sent_at`) noch Eskalations-E-Mails für diese Vorgänge versendet.

---

## 2. Rollen & Berechtigungen (RBAC)

Die Konfiguration erfolgt im Rahmen der bestehenden Vorlagenverwaltung über die vorhandene Berechtigung `template.manage`.

| Rolle | Berechtigung / Sichtbarkeit | Berechtigungs-Slug |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Vorlagen erstellen, bearbeiten und SLA-Deaktivierung toggeln. | `template.manage`, `sla.manage` |
| **Teamlead** | Vorlagen konfigurieren inkl. SLA-Steuerung. | `template.manage` |
| **Agent** | Sieht in der Ticketansicht den Status *„Keine Frist vereinbart“* (kein Fristbalken). | `ticket.view` |
| **Approver** | Sieht Genehmigungsschritte ohne Fristendruck. | `ticket.view` |
| **Requester** | Erhält keine irreführenden Lösungszeit-Zusagen in Eingangsbestätigungen. | `ticket.view.own` |
| **Revisor** | Revisionssichere Einsicht in Vorlagenkonfiguration und Ticket-Audit-Trail. | `template.view`, `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Geplante Migration: `database/migrations/039_add_is_sla_enabled_to_service_catalog_items.sql` (sowie die äquivalenten PostgreSQL- und MS-SQL-Dialekte).

```sql
-- ----------------------------------------------------------------------------
-- Migration: 039_add_is_sla_enabled_to_service_catalog_items.sql
-- Vorlagen-Ebene: Optionale Deaktivierung von Fristen und SLA-Überwachung
-- ----------------------------------------------------------------------------

-- 1. Spalte is_sla_enabled in service_catalog_items ergänzen (Default 1 = aktiv für Rückwärtskompatibilität)
ALTER TABLE `service_catalog_items`
    ADD COLUMN `is_sla_enabled` TINYINT(1) NOT NULL DEFAULT 1 
    COMMENT '1 = Netto-SLA & Fristenberechnung aktiv, 0 = Fristfrei (keine SLA-Fristen)'
    AFTER `is_csat_enabled`;

-- 2. Spalte is_sla_exempt in tickets ergänzen zur revisionssicheren Kennzeichnung
-- Damit bleibt auch bei späteren Vorlagenänderungen persistent gespeichert, dass dieses Ticket fristfrei erstellt wurde.
ALTER TABLE `tickets`
    ADD COLUMN `is_sla_exempt` TINYINT(1) NOT NULL DEFAULT 0 
    COMMENT '1 = Ticket ist explizit von Fristen/SLAs befreit (z.B. durch Vorlage oder Sonderfreistellung)'
    AFTER `sla_breached_at`;

-- Index für den SLA-Monitor zur performanten Ausklammerung
CREATE INDEX `idx_tickets_sla_monitor_active` ON `tickets` (`status`, `is_sla_exempt`, `resolution_due_at`);
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Models (`App\Models\ServiceCatalogItem.php`):**
  * Neues Property: `public bool $isSlaEnabled = true`
* **Models (`App\Models\Ticket.php`):**
  * Neues Property: `public bool $isSlaExempt = false`
* **DTOs (`App\DTOs\SaveTicketTemplateDto.php`):**
  * Neues Feld: `public bool $isSlaEnabled = true`
* **DTOs (`App\DTOs\CreateServiceRequestDto.php` / `CreateIncidentDto.php`):**
  * Übernahme des Flags bei Ticketerstellung.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

### 1. `StartSlaTimerListener` (`app/Events/Listeners/StartSlaTimerListener.php`)
* Bei Eingang von `TicketCreatedEvent`:
  * Prüfung, ob das Ticket auf einem `catalog_item_id` basiert.
  * Falls `catalogItem !== null && !$catalogItem->isSlaEnabled`:
    * Keine Berechnung von `firstResponseDueAt` und `resolutionDueAt`.
    * `sla_profile_id` bleibt `NULL`.
    * `is_sla_exempt` wird auf `1` gesetzt.
    * Es wird ein Audit-Log-Eintrag verzeichnet:
      ```php
      $this->auditLogger->record(new RecordAuditLogDto(
          actorUserId: $event->actorUserId,
          entityType:  'ticket',
          entityId:    $ticket->id,
          action:      'sla_timers_disabled_by_template',
          oldValues:   null,
          newValues:   [
              'template_id'   => $catalogItem->id,
              'template_name' => $catalogItem->name,
              'is_sla_exempt' => true,
          ],
          ipAddress:   $event->ipAddress,
          userAgent:   $event->userAgent,
      ));
      ```

### 2. SLA-Überwachungs-Worker (`cli/sla_monitor.php`)
* SQL-Abfrage schließt Tickets mit `is_sla_exempt = 1` oder `sla_profile_id IS NULL` strikt aus:
  ```sql
  WHERE t.status NOT IN ('resolved', 'closed')
    AND t.is_sla_exempt = 0
    AND t.resolution_due_at IS NOT NULL
  ```
* Keine Generierung von SLA-Vorwarnungen (`sla_warning_sent_at`) oder Bruch-Ereignissen.

### 3. Reporting & KPI-Service (`app/Services/ReportingService.php`)
* SLA-Attainment-Metriken (First Response Compliance, Resolution Compliance) berücksichtigen ausschließlich Tickets mit `is_sla_exempt = 0 AND sla_profile_id IS NOT NULL`.
* Ergänzung einer Kennzahl: *„Fristfreie Tickets“* zur transparenten Ausweisung im Service-Desk-Bericht.

---

## 6. Controller, Views & GUI-Ergonomie

### 1. Vorlagen-Editor (`views/admin/templates/form.php`)
* Neuer Schalter im Bereich *Allgemeine Optionen & Verhalten*:
  * Label: **Fristen & SLA-Überwachung**
  * Checkbox/Toggle: `is_sla_enabled` (Standard: aktiv)
  * Hinweistext: *„Wenn deaktiviert, werden für Tickets dieser Vorlage keine Reaktions- und Lösungsfristen berechnet. Es erfolgen keine Eskalationen oder SLA-Warnungen.“*

### 2. Ticket-Detailansicht (`views/tickets/show.php` & Seitenleiste)
* In der Fristen-/SLA-Karte der Sidebar (`docs/features/023-ticket-ergonomics-sticky-actions-and-collapsible-sidebar.md`):
  * Falls `$ticket->isSlaExempt || $ticket->slaProfileId === null`:
    * Anzeige: Badge `.badge.badge-neutral` mit Text *„Keine Frist vereinbart“* bzw. *„Fristfrei (Vorlage)“*.
    * Kein Verstreichen-Fortschrittsbalken, keine Restzeit-Uhr.

### 3. Ticket-Listen & Filter (`views/tickets/index.php`)
* In der Tabellenspalte *Frist / Fälligkeit*:
  * Anzeige eines neutralen Strichs `—` oder `Fristfrei` statt gelber/roter Fälligkeitsdaten.

---

## 7. Verbindliche Gestaltungsentscheidungen (Decisions & Clarifications)

Folgende Grundsatzentscheidungen wurden verbindlich für die Konzeption und Umsetzung festgelegt:

1. **Geltungsbereich für alle Vorlagentypen:**
   * Die Option steht für ausnahmslos **alle bestehenden und zukünftigen Vorlagenarten** zur Verfügung (Service Requests, Incident-Vorlagen und Change-Vorlagen). Da alle Typen auf `service_catalog_items` basieren, greift das Steuerelement typenunabhängig.
2. **Prioritätsänderung & Manueller SLA-Override:**
   * Ein aus einer fristfreien Vorlage erstelltes Ticket bleibt auch bei einer regulären Anpassung von Dringlichkeit oder Priorität durch einen Agenten **im Standard fristfrei** (`is_sla_exempt = 1`).
   * Über die Berechtigung `sla.override` erhält der Bearbeiter jedoch die gezielte Möglichkeit, dem Ticket bei Bedarf optional und mit Pflichtbegründung doch ein konkretes SLA-Profil zuzuweisen (explizite Frist-Reaktivierung).
3. **Snapshot-Prinzip & Revisionssicherheit bei Vorlagenänderung:**
   * Änderungen an der Frist-Einstellung einer Vorlage wirken sich **ausschließlich auf neu erstellte Tickets** ab dem Zeitpunkt der Änderung aus.
   * Genereller Grundsatz in ServiceAnker: Bestehende Tickets werden durch Vorlagenanpassungen nicht nachträglich manipuliert oder mutiert.
4. **Erweitertes Reporting & KPI-Ausweisung:**
   * Neben der sauberen Bereinigung der SLA-Erfüllungsquoten (Ausschluss fristfreier Tickets aus der Berechnung der Breach- und First-Response-Rate) wird im Reporting-Dashboard eine **gesonderte Kennzahl für fristfreie Vorgänge** (Anzahl und prozentualer Anteil am Gesamtvolumen) ausgewiesen.

---

## 8. Abnahmekriterien & Testfälle

- [x] Migration `039_add_is_sla_enabled_to_service_catalog_items.sql` für MySQL, PostgreSQL und MS-SQL fehlerfrei ausführbar.
- [x] Vorlagen-Verwaltung in der WebGUI erlaubt das Aktivieren/Deaktivieren des Feldes `is_sla_enabled`.
- [x] Ticket-Erstellung auf Basis einer Vorlage mit `is_sla_enabled = 0` erzeugt ein Ticket mit `is_sla_exempt = 1`, `first_response_due_at = NULL` und `resolution_due_at = NULL`.
- [x] Ticket-Erstellung erzeugt einen revisionssicheren Audit-Log-Eintrag (`sla_timers_disabled_by_template`).
- [x] `cli/sla_monitor.php` erfasst keine Tickets mit `is_sla_exempt = 1`.
- [x] GUI-Ansichten (Detailansicht, Listenansicht) zeigen saubere, neutrale Indikatoren ohne Emojis gemäß `docs/gui_guidelines.md`.
- [x] `php bin/verify_docs.php` schließt mit Exit-Code 0 ab.
