# [F-048] Anwendungsbeschaffung: E-Mail-Benachrichtigungsworkflow & Stakeholder-Dispatch

* **Status:** 📝 Konzeption / Geplant
* **ITIL v4 Practice:** Service Request Management, Portfolio Management, Information Security Management, Supplier Management, Service Desk
* **Verwandte Features:** [`F-038 (Modulares Benachrichtigungs- & E-Mail-Präferenzmanagement)`](038-modular-notification-and-email-preferences.md), [`F-046 (Anwendungsbeschaffung & Software-Onboarding)`](046-application-procurement-and-onboarding.md), [`F-047 (Anwendungsbeschaffung: Test- & QS-Dokumentation)`](047-app-procurement-test-documentation.md), [`F-005 (Microsoft Graph & Multi-Account E-Mail-Integration)`](005-ms-graph-mail-integration.md), [`F-006 (Zentrale Mail-Administration & Mail-Monitor)`](006-mail-administration-and-monitor.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Mit den Erweiterungen [`F-046`](046-application-procurement-and-onboarding.md) und [`F-047`](047-app-procurement-test-documentation.md) verfügt ServiceAnker über ein mehrphasiges Anwendungsbeschaffungs- und Onboarding-System mit flexiblem Blueprint-Designer, dynamischen DAG-Gates, Klärungsschleifen, Testdokumentation und revisionssicherem PDF-Freigabedossier.

In der Praxis stellt der Beschaffungsprozess jedoch eine stark arbeitsteilige, asynchrone Kollaborationskette über mehrere Fachbereiche dar:
1. **Verzögerungen durch fehlende Signalisierung:** Da Prüf-Gates (z. B. IT-Architektur, Informationssicherheit / ISB, Datenschutz / DSB, Betriebsrat) sequenziell oder nach Freigabe vorgelagerter Schritte aktiv werden, wissen die jeweiligen Fachprüfer ohne explizite E-Mail-Benachrichtigung nicht, wann ihre Prüfung ansteht, was zu Liegezeiten führt.
2. **Medienbruchfreie Klärungsschleifen:** Stellt ein Prüfer eine Rückfrage (*Clarification*), muss der Antragsteller umgehend informiert werden, um SLA-Pausen kurz zu halten. Nach Beantwortung durch den Antragsteller muss der zuständige Prüfer direkt per E-Mail mit Deep-Link zurück ins Prüf-Gate geleitet werden.
3. **Abschluss- und Ablehnungs-Transparenz:** Nach finaler Entscheidung müssen neben dem Antragsteller auch hinterlegte kaufmännische Verteiler (z. B. Einkauf, Lizenzmanagement, Controlling) über die Freigabe und eventuelle Auflagen informiert werden.
4. **Respektierung der Benutzerpräferenzen (F-038):** Benachrichtigungen dürfen nicht als unkontrollierbarer Spam versendet werden, sondern müssen nahtlos in das bestehende Benachrichtigungs- und Präferenzmanagement (`F-038`) integriert sein, sodass Benutzer Benachrichtigungstypen in ihrem Profil gezielt steuern können.
5. **Datensicherheit & Speicherhygiene:** Vertrauliche Unterlagen und das vollständige PDF-Dossier werden nicht als Dateianhang über unverschlüsselte SMTP-Verbindungen verteilt, sondern über strukturierte Text-E-Mails mit gesicherten Portal-Deep-Links (`/procurement/{id}#gate-{gateId}`) referenziert.

---

### User Stories
* **Als Fachprüfer (z. B. ISB, DSB, Architekt, Betriebsrat)** möchte ich per E-Mail benachrichtigt werden, sobald ein Prüf-Gate für mich oder meine Gruppe aktiv wird, damit ich den Vorgang ohne Verzögerung direkt über einen Deep-Link im Portal prüfen kann.
* **Als Antragsteller** möchte ich per E-Mail informiert werden, wenn ein Prüfer eine Rückfrage zu meinem Beschaffungsantrag hat, damit ich diese zeitnah beantworten und den Prüfprozess fortführen kann.
* **Als Prüfer** möchte ich per E-Mail informiert werden, sobald der Antragsteller meine Rückfrage beantwortet hat, damit ich meine Prüfung abschließen kann.
* **Als Antragsteller und kaufmännischer Stakeholder (Einkauf / Controlling)** möchte ich bei vollständiger Freigabe oder Ablehnung des Beschaffungsverfahrens eine Benachrichtigung mit Statusübersicht, Auflagen und direktem Link zum Abruf des Freigabedossiers erhalten.
* **Als Benutzer (Prüfer oder Antragsteller)** möchte ich in meinem Benutzerprofil unter *Benachrichtigungen* festlegen können, für welche Beschaffungs-Ereignisse ich E-Mails erhalten möchte.
* **Als Administrator / Prozessverantwortlicher** möchte ich im Blueprint-Designer zusätzliche feste Benachrichtigungsempfänger (z. B. `einkauf@firma.de`) hinterlegen können, die bei Abschluss des Verfahrens automatisch verständigt werden.

---

## 2. Rollen & Berechtigungen (RBAC)

Das Benachrichtigungs-Feature nutzt die bestehenden Berechtigungen aus `F-046` und `F-038`.

| Rolle | Berechtigung / Sichtbarkeit | Relevante Berechtigungen |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Konfiguration von Blueprints und Verteilerlisten, Einsicht in Mail-Queue und Logs. | `procurement.blueprint.manage`, `procurement.manage`, `mail.monitor.manage` |
| **Teamlead** | Erhält Benachrichtigungen bei Teamlead-Gates, Eskalationen und Abschlussmeldungen. | `procurement.manage`, `procurement.view.all` |
| **Agent / Revisor** | Erhält Benachrichtigungen für zugewiesene Fach-Gates (ISB, DSB, Architektur, Service-Center). | `procurement.gate.decide`, `procurement.clarification.request` |
| **Requester** | Erhält Eingangsbestätigung, Rückfragen-Benachrichtigungen sowie finale Abschluss-/Ablehnungsmails. | `procurement.create`, `procurement.view.own` |

---

## 3. Datenbank-Design & Migrationen

Geplante Migration unter `database/migrations/048_add_procurement_notifications_and_blueprint_recipients.sql`:

```sql
-- Migration 048: Benachrichtigungsempfänger für Beschaffungs-Blueprints
-- Erweitert die Tabelle procurement_blueprints um zusätzliche Benachrichtigungs-Empfänger

ALTER TABLE `app_procurement_blueprints`
    ADD COLUMN `notification_recipients` JSON NULL AFTER `stages_definition`;

-- Aktualisierung des Schemas für Standard-Blueprints
UPDATE `app_procurement_blueprints`
SET `notification_recipients` = JSON_ARRAY()
WHERE `notification_recipients` IS NULL;
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs, Events)

### Backed Enums (`App\Enums\*`)
Erweiterung von `App\Enums\NotificationEvent` um die neue Kategorie `procurement`:

```php
// app/Enums/NotificationEvent.php

case PROCUREMENT_GATE_ASSIGNED            = 'procurement.gate_assigned';
case PROCUREMENT_CLARIFICATION_REQUESTED  = 'procurement.clarification_requested';
case PROCUREMENT_CLARIFICATION_ANSWERED   = 'procurement.clarification_answered';
case PROCUREMENT_COMPLETED                = 'procurement.completed';
case PROCUREMENT_REJECTED                 = 'procurement.rejected';
```

Kategorie-Zuordnung:
* `categoryKey()`: Liefert `'procurement'`
* `categoryLabel()`: `'Anwendungsbeschaffung & Onboarding'`
* `description()`: Ausführliche Beschreibung für das Profil-Frontend
* Standard-Präferenzen in `NotificationPreferenceService`:
  * `revisor`, `agent`, `teamlead`, `admin`: Standardmäßig `true` für Gate-Zuweisungen und Rückfragen
  * `requester`: Standardmäßig `true` für Rückfragen, Freigabe und Ablehnung

### Domain Events (`App\Events\*`)
* `App\Events\ProcurementGateAssignedEvent`: Ausgelöst bei Aktivierung oder Neuzuweisung eines Prüf-Gates.
* `App\Events\ProcurementClarificationRequestedEvent`: Ausgelöst, wenn ein Prüfer eine Rückfrage stellt.
* `App\Events\ProcurementClarificationAnsweredEvent`: Ausgelöst, wenn der Antragsteller die Rückfrage beantwortet.
* `App\Events\ProcurementCompletedEvent`: Ausgelöst, wenn alle Gates genehmigt sind und das Verfahren abgeschlossen wird.
* `App\Events\ProcurementRejectedEvent`: Ausgelöst, wenn ein Gate oder das Verfahren abgelehnt wird.

### Models & DTOs
* `AppProcurementBlueprint`: Ergänzung der Property `public array $notificationRecipients = []`.
* `SaveProcurementBlueprintDto`: Ergänzung um `public array $notificationRecipients = []`.

---

## 5. Service-Layer, Transaktionen & Mail-Queue

### Empfänger-Auflösung
Erweiterung in `App\Services\AppProcurementService` bzw. einem dedizierten `ProcurementRecipientResolver`:
* **`assignee_type = 'user'`**: Ermittlung der E-Mail des Ziel-Benutzers.
* **`assignee_type = 'role'`**: Ermittlung aller aktiven Benutzer mit dieser Rolle (`UserRepository::findByRole()`).
* **`assignee_type = 'group'`**: Ermittlung aller aktiven Benutzer der Benutzergruppe.
* **`assignee_type = 'position'`**: Ermittlung der Stelleninhaber via `IrmRepository`.
* **`assignee_type = 'service_center'`**: Ermittlung aller aktiven Agents des Service-Centers.
* **`assignee_type = 'requester'`**: Ermittlung des Antragstellers (`requesterUserId`).

### Listener (`App\Events\Listeners\QueueProcurementNotificationMailListener`)
* Fängt alle `Procurement*Event`-Instanzen ab.
* Prüft für jeden Kandidaten `NotificationPreferenceService::shouldSendEmail($userId, $event)`.
* Generiert standardisierte Betreff- und Textinhalte mit Portal-Deep-Links.
* Reiht die ausgehenden E-Mails asynchron via `SmtpQueueService` / `SlaRepository::enqueueMail()` in `mail_queue` ein.

---

## 6. Controller, Views & GUI-Integration

### 1. Benutzerprofil (`/profile/notifications`)
* Neue Akkordeon-Sektion bzw. Tab **„Anwendungsbeschaffung & Onboarding“**.
* Auflistung der 5 Events mit Checkboxen (E-Mail aktivieren/deaktivieren).
* Unterstützung der 1-Klick-Presets (`urgent_only`, `my_work`, `all`, `none`).

### 2. WebGUI-Blueprint-Designer (`/admin/app-procurement/blueprints`)
* Neues Formularfeld **„Zusätzliche Benachrichtigungs-Verteiler (Komma-getrennt)“** zur Definition von E-Mail-Adressen, die bei Verfahrensabschluss benachrichtigt werden.

### 3. E-Mail-Layout & Deep-Links
* Betreff-Muster: `[APP#YYYY-MM-DD-XXXX] {Ereignis-Titel}: {Anwendungsname}`
* Textkörper mit Vorgangsdetails, Phase, Gate-Titel, Frist/SLA (sofern vorhanden), Aktionsaufforderung und direktem URL-Link ins Portal:
  `https://serviceanker.local/procurement/{id}#gate-{gateId}`

---

## 7. Abnahmekriterien & Testfälle

- [ ] `NotificationEvent`-Enum enthält alle 5 Beschaffungs-Events mit Kategorie `'procurement'`.
- [ ] Benutzer können unter `/profile/notifications` Beschaffungs-Benachrichtigungen individuell konfigurieren.
- [ ] Bei Aktivierung eines Gates erhalten alle berechtigten Prüfer (unter Berücksichtigung von Gruppen/Rollen und ihren Präferenzen) eine E-Mail.
- [ ] Bei Rückfragen erhält der Antragsteller eine E-Mail mit Deep-Link zur Beantwortung.
- [ ] Bei Beantwortung der Rückfrage erhält der fragende Prüfer eine E-Mail mit Deep-Link zum Gate.
- [ ] Bei Abschluss/Freigabe werden Antragsteller, Prüfer und hinterlegte Blueprint-Verteiler benachrichtigt.
- [ ] Bei Ablehnung erhält der Antragsteller eine Benachrichtigung mit Ablehnungsbegründung.
- [ ] Keine sensiblen Anhänge werden direkt per SMTP verschickt; Deep-Links verweisen sicher ins Portal.
- [ ] Unit- und Integrationstests decken Listener, Event-Dispatching und Präferenz-Filterung ab.
- [ ] `php bin/verify_docs.php` führt ohne Fehler aus.
