# [F-080] Service-Center- & Gruppen-Administration: Skalierbare Personenzuweisung, einheitliche Modals & konfigurierbare Weiterleitungs-Benachrichtigungen

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Incident Management, Service Request Management, Continual Improvement
* **Verwandte Features:** F-002, F-006, F-038, F-069, F-074

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
In der Administration der Service-Center (`/admin/service-centers`) bestanden vier funktionale und ergonomische Schwachstellen:
1. **Modal-Overflow beim Bearbeiten:** Der Erstellen-Dialog verwendete `.app-modal-overlay`, während Bearbeiten, Zuweisungen, Außerbetriebnahme und Gruppenverwaltung noch native `<dialog class="adm-sc-dialog">` mit `overflow: visible` und doppelten Feldabständen nutzten – Inhalte liefen aus dem Modal heraus, und für jedes Service-Center bzw. jede Gruppe wurde die gesamte Benutzerliste redundant ins DOM gerendert. Beim Bearbeiten eines außer Betrieb genommenen Service-Centers wurde zudem `is_active` still auf `true` zurückgesetzt.
2. **Fehlende Gruppenmitglieder beim Bearbeiten:** `CustomGroupRepository::findAll()` lud `memberUserIds` nicht nach, wodurch beim Bearbeiten einer benutzerdefinierten Gruppe keine bestehenden Mitglieder vorselektiert waren. Zudem ignorierte `CustomGroupService::updateGroup()` eine leere Mitgliederliste (`!empty(...)`), sodass das Entfernen aller Mitglieder nicht möglich war.
3. **Unübersichtliche Personenzuweisung & Vermischung Direkt vs. Gruppe:** Bei großen Benutzerzahlen war die 84-px-Tag-Box von `SearchableSelect` unübersichtlich. Zudem mischte `ServiceCenterController::index()` über `getAssignedUserIds()` direkte Bearbeiter und Gruppenmitglieder im Feld „Direkt zugewiesene Bearbeiter“, wodurch Gruppenmitglieder beim Speichern ungewollt als direkte Bearbeiter persistiert wurden.
4. **Redundante `Kontakt-E-Mail` vs. zentrale Mail-Profile:** Die E-Mail-Verwaltung für Service-Center erfolgt zentral unter `/admin/mail?tab=center-profiles`. Das separate Eingabefeld `Kontakt-E-Mail` unter `/admin/service-centers` erzeugte Redundanz, während es im Backend noch als einziger Empfänger für Ticket-Weiterleitungen (`ticket.transferred`) fungierte.

### User Stories
* **Als Administrator** möchte ich Service-Center und benutzerdefinierte Gruppen in übersichtlichen, einheitlich scrollbaren Modals und getrennten Tabs verwalten, damit nichts aus dem Dialog herausläuft und keine verschachtelten Modals entstehen.
* **Als Administrator** möchte ich beim Bearbeiten einer benutzerdefinierten Gruppe sofort alle aktuell zugewiesenen Mitglieder sehen, durchsuchen, hinzufügen und (auch vollständig) entfernen können.
* **Als Administrator** möchte ich bei großen Teams Personen über eine zweispaltige Dual-List-Komponente (mit Suche, Rollen-Filter und Zähler) zuweisen sowie für jedes Service-Center klar zwischen direkten Bearbeitern, Gruppen/LDAP und effektiv zugewiesenen Bearbeitern unterscheiden.
* **Als Administrator** möchte ich alle E-Mail-Einstellungen eines Service-Centers zentral unter `/admin/mail?tab=center-profiles` verwalten und dort pro Service-Center festlegen können, ob Weiterleitungs-Benachrichtigungen (`ticket.transferred`) an alle aktiven Bearbeiter, an eine Verteiler-Adresse oder gar nicht versendet werden.

---

## 2. Rollen & Berechtigungen (RBAC)

Keine neuen Permission-Slugs erforderlich; bestehende Berechtigungen werden konsistent angewendet:

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf `/admin/service-centers` (`service_center.manage`) und `/admin/mail?tab=center-profiles` (`mail.manage`) | – |
| **Teamlead** | Kein Verwaltungszugriff ohne explizites Recht; Direktlinks zum Mail-Profil nur bei vorhandenem `mail.manage` | – |
| **Agent** | Kein Zugriff | – |
| **Approver** | Kein Zugriff | – |
| **Requester** | Kein Zugriff | – |
| **Revisor** | Strikt lesender Zugriff (`RevisorReadOnlyMiddleware`), keine Schreib-Buttons oder Bearbeiten-Modals | – |

---

## 3. Datenbank-Design & Migrationen

Synchrone Erweiterung der Tabelle `mail_center_profiles` in Migration `076_add_center_transfer_notification_mode.sql` für MySQL/MariaDB (`database/migrations/`, `database/migrations/mysql/`), PostgreSQL (`database/migrations/pgsql/`) und MS SQL Server (`database/migrations/sqlsrv/`):

```sql
ALTER TABLE `mail_center_profiles`
    ADD COLUMN `transfer_notification_mode` VARCHAR(30) NOT NULL DEFAULT 'agents'
        COMMENT 'Weiterleitungs-Benachrichtigung: agents | distribution_email | disabled',
    ADD COLUMN `transfer_notification_email` VARCHAR(191) NULL
        COMMENT 'Optionale Verteiler-E-Mail bei Modus distribution_email';

-- Bestehende Service-Center mit gepflegter contact_email ohne Profil oder mit Default-Modus
-- automatisch auf Modus distribution_email + bisherige Adresse übernehmen (kein stiller Verhaltensbruch).
```

Die Spalte `service_centers.contact_email` bleibt abwärtskompatibel erhalten (nullbar), wird aber in der UI von `/admin/service-centers` nicht mehr gepflegt.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, keine losen Arrays, reine Models ohne SQL):

* **Backed Enums (`App\Enums\*`):**
  * `App\Enums\TransferNotificationMode` (`agents`, `distribution_email`, `disabled`) inkl. `label(?string $locale)`, `description(?string $locale)` und `badgeClass()`.
* **Models (`App\Models\*`):**
  * `App\Models\MailCenterProfile`: Erweiterung um `TransferNotificationMode $transferNotificationMode = TransferNotificationMode::AGENTS` und `?string $transferNotificationEmail = null`.
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\SaveMailCenterProfileDto`: Erweiterung um `TransferNotificationMode $transferNotificationMode = TransferNotificationMode::AGENTS` und `?string $transferNotificationEmail = null`.
* **Repositories (`App\Repositories\*`):**
  * `CustomGroupRepository::findAll()`: Batch-Laden aller `memberUserIds` aus `custom_group_members` ohne N+1-Queries.
  * `ServiceCenterRepository::findDirectAssignedUserIds(int $centerId)`: Liefert ausschließlich direkte Einträge aus `service_center_users` (saubere Trennung von `findAssignedUserIds()`, das weiterhin alle effektiven Bearbeiter inkl. Custom-Gruppen liefert).
  * `MailCenterProfileRepository`: Lesen/Persistieren von `transfer_notification_mode` und `transfer_notification_email`.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

* **Betroffene Services (`App\Services\*`):**
  * `ServiceCenterService`: Neue Delegationsmethode `getDirectAssignedUserIds(int $centerId)` sowie Erhalt des bestehenden `is_active`-Zustands beim Bearbeiten eines außer Betrieb genommenen Centers.
  * `CustomGroupService`: `updateGroup()` ruft `syncMembers()` bedingungslos auf (auch bei leerem Array, um alle Mitglieder entfernen zu können) und protokolliert alte und neue `member_user_ids` im Audit-Log.
  * `MailAdministrationService::saveCenterProfile()`: Validiert, dass bei `TransferNotificationMode::DISTRIBUTION_EMAIL` eine gültige E-Mail-Adresse (`FILTER_VALIDATE_EMAIL`) angegeben ist (bei `agents`/`disabled` wird eine leere Adresse sauber als `null` gespeichert).
* **Atomare Transaktionen & Audit-Log (`AuditLogRepository`):**
  * Alle Änderungen an Service-Centern, Gruppenmitgliedern und Mail-Center-Profilen (inkl. `transfer_notification_mode` & `transfer_notification_email`) werden atomar in derselben Transaktion protokolliert.
* **Domain-Events (`EventDispatcher`) & Mail-Queue:**
  * `QueueNotificationMailListener::queueTicketTransferredMail(TicketTransferredEvent $event)`:
    * Lädt das `MailCenterProfile` des Ziel-Service-Centers (Standard ohne Profil: `TransferNotificationMode::AGENTS`).
    * `disabled`: Kein E-Mail-Versand.
    * `distribution_email`: Versand an `transferNotificationEmail` (Instanz-Standardsprache).
    * `agents`: Auflösung aller aktiven Bearbeiter des Ziel-Service-Centers (direkt + Custom-Gruppen), Prüfung der persönlichen `NotificationEvent::TICKET_TRANSFERRED`-Präferenz und Versand in der jeweiligen Benutzersprache (mit Fallback auf legacy `contact_email` nur, falls weder MailCenterProfileRepository noch ServiceCenterRepository in isolierten Legacy-Tests injiziert sind).

---

## 6. Controller, Views & Frontend-Module

Gemäß **Architekturregel 4 & 8** und `docs/gui_guidelines.md`:

* **Web-Controller & Views:**
  * `App\Controllers\Admin\ServiceCenterController` & `views/admin/service_centers/index.php`:
    * Zwei Seiten-Tabs (`Service-Center` und `Benutzerdefinierte Gruppen`, URL-Parameter `?tab=centers|groups`).
    * Einheitliche `.app-modal-overlay`-Modals mit fixiertem Header/Footer, scrollbarem Body und dynamischer Befüllung (ein Modal je Zweck: Center Anlegen/Bearbeiten, Bearbeiter & Gruppen zuweisen mit 3 Tabs, Außerbetriebnahme, Gruppe Anlegen/Bearbeiten).
    * Entfernung des `contact_email`-Eingabefelds; Tabellenspalte „E-Mail-Profil“ zeigt das konfigurierte Postfach bzw. „Standard“ inkl. Direktlink zu `/admin/mail/center-profiles/{id}/edit` (bei `mail.manage`).
    * Serverseitiges JSON-Payload-Data-Attribut (HTML-escaped) für dynamisches Befüllen ohne N× duplizierte DOM-Optionen.
  * `App\Controllers\Admin\MailAdministrationController`, `views/admin/mail/center_profile_edit.php` & `views/admin/mail/index.php`:
    * Neue Karte „Benachrichtigung bei Ticket-Weiterleitung“ im Center-Profil-Formular mit 3 Radio-Optionen und bedingt aktivem Verteiler-E-Mail-Feld.
    * Anzeige des konfigurierten Weiterleitungs-Modus im Tab `/admin/mail?tab=center-profiles` (ohne irreführenden `contact_email`-Fallback als Eingangspostfach).
* **Vanilla-ES6-Module (`public/assets/js/modules/`):**
  * Neues wiederverwendbares Modul `public/assets/js/modules/dual_list.js`: Zweispaltige Transfer-Komponente (links „Verfügbar“ mit Volltextsuche, Rollen-Filter & „Alle sichtbaren hinzufügen“; rechts „Zugewiesen (N)“ mit eigener Suche, Rolle/E-Mail, Einzel-Entfernen & „Alle entfernen“; erzeugt synchronisierte `<input type="hidden" name="...">`-Felder und feuert ein `change`-Callback für Live-Vorschauen).
  * Erweiterung von `public/assets/js/modules/admin_service_routing.js` (Tab-Umschaltung, dynamische Modals, 3-Tab-Zuweisungsmodal mit Live-Effektiv-Tab, Gruppen-Checkbox-Listen mit Suche & freiem LDAP-Hinzufügen) und `public/assets/js/modules/admin_mail.js` (Toggle der Verteiler-E-Mail-Eingabe im Center-Profil).

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Keine `user_id = 1`-Fallbacks; alle Schreib-Endpunkte durch `AuthMiddleware::can:service_center.manage` bzw. `can:mail.manage` sowie `RevisorReadOnlyMiddleware` geschützt; Direktlinks zum Mail-Profil nur bei vorhandenem `mail.manage`-Recht.
- [x] **Vertrauliche Service-Center & 4AP:** Saubere Trennung zwischen direkten Bearbeitern und Gruppenmitgliedern verhindert schleichende Privilegien-Ausweitung (unbeabsichtigte Persistenz von Gruppenmitgliedern als direkte Bearbeiter nach Gruppenentfernung).
- [x] **SSRF, Secrets & Anti-Credential-Rebinding:** Keine neuen ausgehenden Verbindungen oder Secrets; Verteiler-E-Mail wird serverseitig per `FILTER_VALIDATE_EMAIL` und CRLF-frei geprüft.
- [x] **Uploads, Downloads & XSS:** Keine Inline-`<script>`/`<style>`/`on*=`-Handler; dynamisches HTML-Rendering in `dual_list.js` und `admin_service_routing.js` nutzt konsequent `textContent` bzw. vollständiges 5-Zeichen-Escaping (`&`, `<`, `>`, `"`, `'`); dynamische Links nutzen `safe_href(...)`.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen und geänderten PHP-Klassen.
- [x] Keine Superglobals außerhalb der Controller-Schicht.
- [x] Jede schreibende Änderung erzeugt atomar einen `audit_logs`-Eintrag.
- [x] Multi-DBMS-Migration `076` synchron für MySQL/MariaDB, PostgreSQL und MS SQL Server vorhanden.
- [x] Unit-Tests decken `CustomGroupRepository::findAll()` (Mitgliederladen), `CustomGroupService::updateGroup()` (Leeren aller Mitglieder), `ServiceCenterRepository::findDirectAssignedUserIds()` (Trennung Direkt vs. Gruppe), `MailAdministrationService::saveCenterProfile()` (Validierung `TransferNotificationMode`), `QueueNotificationMailListener` (alle 3 Modi + Präferenzen) sowie View-/GUI-Invarianten ab.
- [x] `php bin/verify_docs.php` (`Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) laufen fehlerfrei durch.
