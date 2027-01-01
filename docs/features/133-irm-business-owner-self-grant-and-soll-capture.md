# [F-133] IRM-Governance: Zentral steuerbare Fachverantwortlichen-Selbstvergabe mit manuellem Auftrag & Soll-Soll-Nacherfassung

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Service Request Management, Workforce & Talent Management, Continual Improvement
* **Verwandte Features:** F-039, F-079, F-094, F-100, F-104, F-105, F-106, F-114, F-124, F-125

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im Identity & Rights Management (IRM) treffen zwei legitime Praxis-Anforderungen auf strikte Funktionstrennungs-Vorgaben (Segregation of Duties, SoD):
1. **Selbstvergabe durch Fachverantwortliche (Business Owner):** Ein Fachverantwortlicher einer Anwendung muss im Betrieb gelegentlich auch für sich selbst oder für eine organisatorische Stelle, die er selbst aktiv besetzt, eine Anwendungsberechtigung beantragen oder bereitstellen. Bisher führte dies bei Anträgen (`/irm/request`) in Stufe 2 (Business-Owner-Freigabe) in einen Deadlock durch die Selbstgenehmigungssperre, und in der Soll-Soll-Prüfung wurde jede Selbst-Nacherfassung pauschal blockiert. Gleichzeitig darf eine solche Selbstvergabe nicht unkontrolliert oder vollautomatisch (z. B. über LDAP-Gruppe, Webhook oder internen ServiceAnker-Konnektor) durchlaufen – sie muss **zentral abschaltbar** sein (Standard: **deaktiviert**, Fail-Closed) und im zugelassenen Fall **immer einen manuellen Arbeitsauftrag an einen personenverschiedenen Berechtigungsmanager** erzeugen.
2. **Vollständiges Sollkonzept in der Soll-Soll-Rezertifizierung:** Während einer aktiven Soll-Soll-Prüfung (oder Phase 1 einer Kombi-Kampagne) ist das primäre Ziel ein vollständiges, revisionssicheres Sollkonzept der Anwendung. Wenn ein Fachverantwortlicher im Rahmen der Prüfung feststellt, dass eine bestehende Berechtigung für ihn selbst oder für seine eigene organisatorische Stelle bislang nicht im Sollkonzept dokumentiert war, muss die reine Nachdokumentation (**`document_only`**) stets zulässig sein – transparent markiert im Audit-Trail, ohne automatische Provisionierung.

### User Stories
* **Als IRM-Administrator (`irm.admin`)** möchte ich zentral unter den globalen IRM-Einstellungen steuern können, ob die Selbstvergabe von Berechtigungen durch Fachverantwortliche zugelassen ist (Standard: aus), damit ich die Compliance-Richtlinie meiner Organisation exakt abbilden kann.
* **Als Fachverantwortlicher** möchte ich – sofern zentral freigeschaltet und ein personenverschiedener Berechtigungsmanager am CI hinterlegt ist – Berechtigungen auch für mich selbst oder meine eigene Stelle beantragen bzw. zur Bereitstellung nacherfassen können, wobei nach Vorgesetzten-Freigabe (bei Anträgen) **immer ein manueller Auftrag an den Berechtigungsmanager** erzeugt wird (keine automatische LDAP-/Webhook-/ServiceAnker-Provisionierung).
* **Als Fachverantwortlicher / Rezertifizierer** möchte ich während einer aktiven Soll-Soll-Prüfung fehlende Soll-Berechtigungen im Modus *„Nur Soll nachdokumentieren“* (`document_only`) auch für mich selbst und für meine eigene Stelle erfassen können, damit ein vollständiges Sollkonzept ohne Lücken entsteht.
* **Als Revisor** möchte ich im Audit-Trail, im Provisionierungs-Auftrag und in der Queue zweifelsfrei nachvollziehen können, welche Einträge durch eine Selbstvergabe bzw. Selbst-Nacherfassung entstanden sind und dass Funktionstrennung (Berechtigungsmanager ≠ Fachverantwortlicher) sowie 4AP-Ausschlüsse für privilegierte ServiceAnker-Rollen jederzeit eingehalten wurden.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden **keine neuen Permission-Slugs** eingeführt; alle bestehenden IRM- und Governance-Berechtigungen bleiben strikt fail-closed:

| Rolle | Berechtigung / Sichtbarkeit | Verwendete Permission-Slugs |
| :--- | :--- | :--- |
| **Admin / IRM-Admin** | Schaltet die zentrale Governance-Option `irm.governance.allow_business_owner_self_grant` unter `/irm/certification` → *IRM-Vorgaben* (auf beiden Reitern verfügbar) frei oder sperrt sie | `irm.admin` (bzw. Systemrolle `admin`) |
| **Fachverantwortlicher (Business Owner)** | Darf bei Soll-Soll-Prüfungen stets im Modus `document_only` für sich selbst / eigene Stelle nachdokumentieren; darf bei aktivierter Policy + personenverschiedenem Berechtigungsmanager Anträge (`/irm/request`) und Soll-Soll-Bereitstellungen (`provision`) als erzwungenen manuellen Auftrag auslösen | Bestehende IRM-Rechte (`irm.certification.review`, `irm.entitlements.manage`, `irm.positions.manage`) |
| **Berechtigungsmanager (Access Manager)** | Erhält bei zugelassener Selbstvergabe zwingend den manuellen Arbeitsauftrag (`force_manual_ticket = 1`) als unabhängige Ausführungs- und Kontrollinstanz | Bestehende Ticket-/IRM-Rechte |
| **Revisor** | Strikt Read-Only: Einsicht in globale Einstellung, Audit-Trail, Queue-Kennzeichnung und Kampagnen-Protokoll | `irm.audit.view`, `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Additive, abwärtskompatible Erweiterung der Tabelle `irm_provisioning_queue` in **Migration 110** (synchron für MySQL/MariaDB, PostgreSQL und MS SQL Server):
- `force_manual_ticket` (`TINYINT(1)` / `BOOLEAN` / `BIT`, `NOT NULL DEFAULT 0`): Kennzeichnet Queue-Aufträge, bei denen automatische Konnektoren (LDAP, Webhook, interner ServiceAnker-Konnektor) zwingend umgangen werden und stattdessen ein manueller Arbeitsauftrag an den personenverschiedenen Berechtigungsmanager erzeugt werden muss.
- `manual_ticket_reason` (`VARCHAR(100)` / `NVARCHAR(100)`, `NULL DEFAULT NULL`): Strukturierter Grundcode (z. B. `business_owner_self_grant`) für Audit-Trail, Queue-UI und Ticket-Beschreibung.

```sql
ALTER TABLE `irm_provisioning_queue`
    ADD COLUMN `force_manual_ticket` TINYINT(1) NOT NULL DEFAULT 0
        COMMENT 'Erzwingt manuellen Auftrag an den Berechtigungsmanager trotz automatischem Konnektor (F-133)'
        AFTER `requested_by_user_id`,
    ADD COLUMN `manual_ticket_reason` VARCHAR(100) NULL DEFAULT NULL
        COMMENT 'Fachlicher Grund fuer erzwungenen manuellen Auftrag (z. B. business_owner_self_grant, F-133)'
        AFTER `force_manual_ticket`;
```

Zentrale Governance-Einstellung in `system_settings` (ohne zusätzliche Tabelle):
- Schlüssel: `irm.governance.allow_business_owner_self_grant` (`'0'` | `'1'`, Standard: `'0'` = Fail-Closed deaktiviert).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, typisierte `readonly class`-DTOs):

* **Models (`App\Models\*`):**
  * `IrmProvisioningQueueItem`: neue optionale Properties `public bool $forceManualTicket = false` und `public ?string $manualTicketReason = null` (hydriert aus `force_manual_ticket` / `manual_ticket_reason`).
* **DTOs (`App\DTOs\*`, `readonly class`):**
  * `CertificationScheduleSettingsDto`: neues Property `public bool $allowBusinessOwnerSelfGrant = false`.
* **Repositories (`App\Repositories\*`):**
  * `IrmRepository::insertQueueItem()`: optionale Parameter `bool $forceManualTicket = false` und `?string $manualTicketReason = null` (kompatibel zu Alt-Aufrufern und bestehenden Mock-PDOs).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **`IrmCertificationScheduleService`:**
  * Neue Konstante `SETTING_ALLOW_BUSINESS_OWNER_SELF_GRANT = 'irm.governance.allow_business_owner_self_grant'`.
  * Liest und speichert die Option fail-closed (`false` als Default) in `getGlobalSettings()` / `saveGlobalSettings()` inkl. Vorher-/Nachher-Audit-Log (`irm_certification_schedule_settings_updated`).
* **`IrmService`:**
  * `isBusinessOwnerSelfGrantAllowed(): bool` (fail-closed aus `system_settings`).
  * `resolveBusinessOwnerUserIds(ConfigurationItem $ci): list<int>` und `isBusinessOwnerOfCi(ConfigurationItem $ci, int $userId): bool` (berücksichtigt sowohl `business_owner_position_id` als auch `business_owner_id` / Fallback `owner_id`).
  * `resolveDistinctAccessManagerUserId(ConfigurationItem $ci, int $excludedUserId): ?int` (prüft `access_manager_id` und `access_manager_position_id` auf aktive, nicht anonymisierte und strikt personenverschiedene Benutzer; unterscheidet zwischen *kein Berechtigungsmanager konfiguriert* und *Personenidentität = SoD-Verletzung*).
  * **`requestUserEntitlement()` & `requestPositionEntitlement()` (`/irm/request`):**
    * Erkennt Selbstvergabe durch den Fachverantwortlichen (Antragsteller ist Business Owner des CIs und Begünstigter bzw. aktiver Inhaber der Zielstelle).
    * **4AP-Schutzgrenze:** Privilegierte ServiceAnker-Berechtigungen (`role:admin`, `role:revisor`, 4AP-Custom-Rollen, vertrauliche Service-Center) sind strikt von der Selbstvergabe ausgeschlossen.
    * **Policy = aus (Default):** Abweisung mit `AuthorizationException` (HTTP 403).
    * **Policy = ein:** Verlangt zwingend einen personenverschiedenen, aktiven Berechtigungsmanager am CI; Stufe 1 (disziplinarischer Vorgesetzter) bleibt Pflicht, Stufe 2 (Business Owner) entfällt wegen Personenidentität, und das Antragsticket markiert `business_owner_self_grant = true`, `force_manual_ticket = true` sowie `forced_access_manager_id`.
    * **`onTicketApproved()`:** Überträgt `force_manual_ticket = true` + `manual_ticket_reason = 'business_owner_self_grant'` auf die erzeugten `irm_provisioning_queue`-Jobs (mit Defense-in-Depth-Prüfung gegen 4AP-ServiceAnker-Rechte).
  * **`captureSollEntitlementInCampaign()` (Soll-Soll-Rezertifizierung):**
    * **Modus `document_only` (*Nur Soll nachdokumentieren*):** Für sich selbst und die eigene Stelle **stets zulässig** (inkl. Erfassung des eigenen Benutzer-Entitlements in der Stelleninhaber-Schleife), damit ein vollständiges Sollkonzept entsteht; keine Provisionierungs-Queue, transparente Audit-Markierung (`is_self_capture = true`). Bestehende `SA-C02`-Rechteprüfungen (`irm.positions.manage`) und der 4AP-Admin-Schutz für Stellen-Sollkonzepte bleiben vollständig aktiv.
    * **Modus `provision` (*Neu bereitstellen*) bei Selbstbezug / eigener Stelle:**
      * Privilegierte ServiceAnker-Rechte (`isPrivilegedServiceAnkerEntitlement`) strikt blockiert (HTTP 403).
      * Policy = aus (Default) → `AuthorizationException` (HTTP 403) mit Hinweis auf den Modus `document_only`.
      * Policy = ein → verlangt personenverschiedenen, aktiven Berechtigungsmanager am CI und setzt auf allen erzeugten Queue-Jobs `force_manual_ticket = true`, `manual_ticket_reason = 'business_owner_self_grant'`.
    * Reguläre Entscheidungen über bestehende Review-Items (`decideCertificationItem`) behalten die strikte 4AP-Selbstrezertifizierungssperre unverändert bei.
* **`IrmProvisioningService`:**
  * Prüft in `processBatch()` **vor** jedem automatischen Konnektor (`LDAP_GROUP`, `WEBHOOK`, `INTERNAL_SERVICEANKER`), ob `$item->forceManualTicket === true`.
  * Erzwingt eine erneute SoD-Laufzeitprüfung (`resolveAccessManagerUserId($item, excludedUserIds: [$item->requestedByUserId, $item->userId])`). Fehlt ein aktiver, personenverschiedener Berechtigungsmanager, wird der Queue-Auftrag fail-closed als `failed` abgebrochen (`irm_provisioning_sod_blocked`, ohne automatische Ausführung oder Selbstzuweisung).
  * Andernfalls wird zwingend ein manuelles Arbeitsauftrag-Ticket (`[IRM Auftrag – Selbstvergabe Fachverantwortlicher]`) direkt an den personenverschiedenen Berechtigungsmanager erzeugt, verknüpft und vollständig im Audit-Trail (`force_manual_ticket = true`, `original_provisioning_type`) protokolliert.

---

## 6. Controller, Views & Routen

* **`CertificationController`:**
  * `saveScheduleSettings()`: liest `allow_business_owner_self_grant` Checkbox und speichert über `IrmCertificationScheduleService::saveGlobalSettings()` (strikt `irm.admin` / `admin`, `!isRevisor`).
  * `show()`: übergibt `allowBusinessOwnerSelfGrant`, `ciHasDistinctAccessManager` und `selfPositionIds` an `views/irm/certification_show.php`.
  * `captureSoll()`: differenzierte Toast-Meldung bei Selbst-Nachdokumentation bzw. erzwungenem manuellem Auftrag an den Berechtigungsmanager.
* **`AccessRequestController`:**
  * `index()`: übergibt `allowBusinessOwnerSelfGrant` sowie CI-Governance-Metadaten (ob der aktuelle Benutzer Business Owner ist und ob ein personenverschiedener Berechtigungsmanager hinterlegt ist) für transparente Hinweise im Antragsformular.
  * `store()`: differenzierte Toast-Meldung bei Selbstvergabe-Antrag mit erzwungenem manuellem Auftrag.
* **Views & JS:**
  * `views/irm/certification_index.php`: neue Governance-Checkbox im globalen Einstellungs-Modal (`#modal-irm-schedule-settings`).
  * `views/irm/certification_show.php` + `public/assets/js/modules/irm.js`: der aktuelle Prüfer ist in `#modal-capture-soll` für `document_only` (und bei aktivierter Policy + Berechtigungsmanager auch für `provision`) auswählbar; Live-Hinweis erklärt klar den Unterschied zwischen *Nur Soll nachdokumentieren* und *Neu bereitstellen (manueller Auftrag)*.
  * `views/irm/request_index.php` + `public/assets/js/modules/irm.js`: Live-Hinweis im Antragsformular, sobald der Fachverantwortliche für sich selbst oder seine eigene Stelle beantragt (blockiert bei deaktivierter Policy bzw. Hinweis auf Vorgesetzten-Freigabe + manuellen Auftrag an den Berechtigungsmanager bei aktivierter Policy).
  * `views/irm/queue_index.php`: klares Badge **„Manueller Auftrag (Selbstvergabe)“** an Queue-Einträgen mit `forceManualTicket = true`.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Default & SoD:** `irm.governance.allow_business_owner_self_grant` ist ab Werk `false` (deaktiviert). Selbst bei Aktivierung erzwingen sowohl Request-/Capture-Layer als auch der Provisioning-Worker (`IrmProvisioningService`) fail-closed einen **aktiven, personenverschiedenen Berechtigungsmanager** (`accessManagerId !== actorId && accessManagerId !== targetUserId`).
- [x] **Kein Bypass des 4-Augen-Prinzips:** Privilegierte ServiceAnker-Berechtigungen (`role:admin`, `role:revisor`, 4AP-Custom-Rollen, vertrauliche Service-Center) bleiben von der Selbstvergabe strikt ausgeschlossen; reguläre Selbst-Rezertifizierung bestehender Review-Items bleibt unverändert blockiert; bei Anträgen bleibt die disziplinarische Vorgesetzten-Freigabe (Stufe 1) verpflichtend.
- [x] **Kein Konnektor-Bypass bei Selbstvergabe:** `force_manual_ticket = 1` wird in `irm_provisioning_queue` persistent gespeichert und im Worker vor jedem automatischen Konnektor (`LDAP_GROUP`, `WEBHOOK`, `INTERNAL_SERVICEANKER`) ausgewertet.
- [x] **Audit-Trail & Multi-DBMS:** Alle Einstellungsänderungen, Selbstvergabe-Anträge, Soll-Soll-Selbst-Nacherfassungen und erzwungenen manuellen Aufträge werden atomar in `audit_logs` protokolliert; Migration 110 ist vollständig synchron für MySQL, PostgreSQL und MS SQL Server.

---

## 8. Abnahmekriterien & Testfälle

- [x] Migration `110_add_irm_queue_force_manual_ticket.sql` in MySQL, PostgreSQL und MS SQL Server vorhanden und dokumentiert.
- [x] Zentrale Einstellung `irm.governance.allow_business_owner_self_grant` mit Default `false`, RBAC-Schutz (`irm.admin`) und Audit-Log.
- [x] Antrags-Flow (`/irm/request`): blockiert bei `false`; bei `true` + personenverschiedenem Berechtigungsmanager → Stufe 1 (Vorgesetzter) + `force_manual_ticket = 1`; blockiert bei fehlendem oder personenidentischem Berechtigungsmanager sowie bei 4AP-ServiceAnker-Rollen.
- [x] Soll-Soll-Nacherfassung (`captureSollEntitlementInCampaign`): `document_only` stets zulässig für sich selbst und eigene Stelle (inkl. eigenem User-Entitlement); `provision` folgt strikt der Policy + SoD + `force_manual_ticket = 1`.
- [x] Worker (`IrmProvisioningService::processBatch()`): überschreibt LDAP/Webhook/ServiceAnker-Konnektor bei `force_manual_ticket = 1` zwingend auf manuelles Ticket an den personenverschiedenen Berechtigungsmanager (und schlägt fail-closed fehl, falls kein gültiger Berechtigungsmanager auflösbar ist).
- [x] `php bin/verify_docs.php` (15/15) und `php bin/test.php` (0 Fehler) erfolgreich.
