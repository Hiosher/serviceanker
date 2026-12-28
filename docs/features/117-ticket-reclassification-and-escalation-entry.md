# [F-117] Ticket-Umklassifizierung (Anfrage ↔ Störung) mit Nummern-Alias & geführtem Eskalations-Einstieg

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Incident Management, Service Request Management, Problem Management, Major Incident Management, Change Enablement, Service Desk
* **Verwandte Features:** F-002 (Multi-Service-Center ESM), F-013/F-022 (Ticket-E-Mail-Threading), F-015 (Dynamische Vorlagen & DAG-Workflows), F-025 (ITIL-Ticketnummern-Schema), F-028 (KI-Triage), F-029 (Fristfreie Vorlagen), F-031 (Problem Management), F-033 (Major Incident Management), F-038 (Benachrichtigungs-Präferenzen), F-040 (Globale Suche), F-044 (Kategorien), F-068 (Editierbare System-E-Mail-Vorlagen), F-071 (Entkoppeltes Change Management), F-074 (i18n), F-077 (Kollaboration & Ad-hoc-Genehmigungen), F-078 (Ticket-Detailansicht Ergonomie), F-095 (SC-gebundene Teamlead-Steuerung), F-111 (Einheitliches Toast-System), F-112 (Auto-Close), F-114 (Mitmelder)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im operativen Service-Desk-Alltag melden Endanwender häufig tatsächliche Störungen oder zugrundeliegende Probleme versehentlich über den Service-Katalog als **Service-Anfrage (`SRQ#`)** – oder umgekehrt reguläre Bestellungen und Standardanfragen als **Störung (`INC#`)**.

In ServiceAnker führt das aktuell zu mehreren fachlichen und technischen Brüchen:
1. **Keine manuelle Umklassifizierung:** Bearbeiter können ein falsch klassifiziertes Ticket in der WebGUI bisher nicht von einer Service-Anfrage (`service_request`) in eine Störung (`incident`) – oder zurück – umwandeln.
2. **Blockierte Incident-Eskalation auf Service Requests:** Die Karte *„Eskalation & Verknüpfungen“* (`views/tickets/show.php`) blendet **Major Incident Management** und **Problem Management** für Service Requests vollständig aus; auch die Problem-Suche (`ProblemLinkRepository::searchIncidentsForProblem()`) filtert strikt auf `type = 'incident'`. Ein Bearbeiter, der in einer Service-Anfrage eine kritische Großstörung oder ein wiederkehrendes Problem erkennt, steht vor einer Sackgasse.
3. **Unvollständiger Typwechsel in der KI-Triage:** Einzig `TicketAiAssistantService::applyTriage()` kann aktuell `tickets.type` überschreiben – allerdings „roh“ ohne neue `INC#`/`SRQ#`-Nummer, ohne Nummern-Alias für laufende E-Mail-Threads, ohne SLA-Neubewertung, ohne Schutzsperren gegen IRM-/Workflow-Konflikte und mit der Nebenwirkung, dass vorhandene Katalog-Zusatzfelder (`custom_fields`) ausgeblendet werden, sobald `$ticket->isServiceRequest()` `false` wird.
4. **Fehlender Change-Direkteinstieg:** Obwohl `ChangeController::create()` bereits `?ticket_id=` unterstützt und `ChangeManagementRepository::findChangesForTicket()` existiert, fehlt in der Ticket-Detailansicht bislang die Anzeige verknüpfter Changes sowie der direkte Button *„Change (RfC) erstellen“*.

**Lösungsansatz (`F-117`):**  
Statt Major-Incident- oder Problem-Funktionen ITIL-widrig direkt auf Service Requests freizuschalten (was Incident-KPIs, MTTR, SLA-Auswertungen und Auto-Close-Typfilter verfälschen würde), führt ServiceAnker eine **revisionssichere, transaktionale In-Place-Umklassifizierung (`SRQ# ↔ INC#`)** ein:
* Das Ticket erhält eine **neue typkonforme Vorgangsnummer** (`INC#YYYY-MM-DD-XXXX` bzw. `SRQ#YYYY-MM-DD-XXXX`), während die bisherige Nummer dauerhaft als **Alias** (`ticket_number_aliases`) gespeichert wird. E-Mail-Antworten (`ImapIngestService`), globale Suche (`Strg+K`), Ticket-Filter und direkte Referenz-Links auf die alte Nummer lösen weiterhin lückenlos auf dasselbe Ticket auf.
* In der Karte **„Eskalation & Verknüpfungen“** erhalten Bearbeiter bei Service Requests einen **geführten Eskalations-Einstieg** – inklusive 1-Klick-Kombiaktionen (*„In Störung umwandeln & Großstörung ausrufen“* sowie *„In Störung umwandeln & Problem erstellen / verknüpfen“*) und direkter Change-(RfC)-Verknüpfung.

### Abgrenzung (Bewusst nicht Teil von F-117)
* Das **Abspalten** eines eigenständigen, verknüpften Folge-Incidents aus einem weiterhin offenen Service Request (z. B. für Mischfälle oder IRM-gebundene Requests) ist bewusst ausgeklammert und kann bei Bedarf als separates Folge-Feature spezifiziert werden.

### User Stories
* **Als Bearbeiter (Agent / Teamlead / Admin)** möchte ich eine fälschlich als Service-Anfrage (`SRQ#`) gemeldete Störung mit Pflichtbegründung in eine Störung (`INC#`) umwandeln können (und umgekehrt), damit Klassifizierung, SLA, Reporting und alle Incident-Werkzeuge sauber greifen.
* **Als Bearbeiter** möchte ich, dass bei der Umwandlung eine neue typkonforme Ticketnummer (`INC#…` bzw. `SRQ#…`) vergeben wird, alte E-Mail-Antworten, Suchanfragen und Links auf die bisherige Nummer aber über eine Alias-Weiterleitung automatisch weiterhin dieses Ticket treffen.
* **Als Bearbeiter** möchte ich beim Umwandeln einer Anfrage in eine Störung, dass bereits ausgefüllte Antrags-Zusatzfelder (`custom_fields`) schreibgeschützt sichtbar bleiben und eine zuvor fristfreie Katalog-Anfrage automatisch das passende Störungs-SLA erhält.
* **Als Teamleitung / Incident Commander** möchte ich bei einer als Anfrage eingegangenen Großstörung direkt aus der Karte *„Eskalation & Verknüpfungen“* heraus **in einem Schritt** das Ticket in eine Störung umwandeln und als **Major Incident** ausrufen können, um im P1-Fall keine Zeit zu verlieren.
* **Als Bearbeiter** möchte ich aus einer als Anfrage eingegangenen Störung direkt **umwandeln & ein Problem anlegen bzw. verknüpfen** sowie aus jedem Ticket heraus direkt einen **Change (RfC)** anlegen und verknüpfte Changes einsehen können.
* **Als Melder (Haupt- & Mitmelder)** möchte ich auf Wunsch transparent über die neue Ticketnummer und Typänderung informiert werden und mich darauf verlassen können, dass meine Antwort auf frühere E-Mails mit der alten `SRQ#`-Nummer weiterhin im richtigen Ticket ankommt.
* **Als Revisor** möchte ich jede Umklassifizierung inkl. alter/neuer Nummer, altem/neuem Typ, SLA-Auswirkung, Akteur und Pflichtbegründung lückenlos im Audit-Trail und in der Ticket-Historie nachvollziehen können.

---

## 2. Rollen & Berechtigungen (RBAC)

Es wird genau **eine** neue granulare Berechtigung im Modul `ticket` eingeführt: **`ticket.reclassify`**.

| Rolle | Berechtigung / Sichtbarkeit | Neue / Betroffene Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf Umklassifizierung (`SRQ ↔ INC`), optionale Prioritäts-/SLA-Anpassung im Umwandlungsschritt sowie alle kombinierten Eskalationsaktionen (innerhalb aktiver Module) | `ticket.reclassify` *(neu)*, `sla.override`, `major_incident.declare`, `problem.create`, `problem.link_incident`, `change.create` |
| **Teamlead** | Umklassifizierung für zugängliche Service-Center; optionale Prioritäts-/SLA-Anpassung sowie *„Umwandeln & Major Incident ausrufen“* zusätzlich fail-closed an das SC-Lead-Mandat (`F-095`) gebunden | `ticket.reclassify` *(neu)*, `sla.override` *(SC-Lead)*, `major_incident.declare` *(SC-Lead)*, `problem.create`, `problem.link_incident`, `change.create` |
| **Agent** | Umklassifizierung (`SRQ ↔ INC`) inkl. Kategorie-Anpassung, automatischer SLA-Aktivierung bei fristfreien Vorlagen sowie *„Umwandeln & Problem erstellen / verknüpfen“* (sofern jeweilige Problem-Rechte vorhanden); **kein** stilles Umgehen von `sla.override` | `ticket.reclassify` *(neu)*, `problem.create`, `problem.link_incident`, `change.create` |
| **Asset Manager** | Keine operative Ticket-Umklassifizierung im Standard | – |
| **Approver** | Keine operative Ticket-Umklassifizierung; sieht Alias-Hinweis auf zugänglichen Tickets | – |
| **Requester** | Keine Umklassifizierung; sieht dezentes Alias-Badge (*„Zuvor: SRQ#…“*), erhaltene Antragsangaben sowie optional die öffentliche Umklassifizierungs-Benachrichtigung; kann alte Nummern in der Suche und per E-Mail-Antwort weiterverwenden | – |
| **Revisor** | Strikt Read-Only (`RevisorReadOnlyMiddleware`); sieht Alias-Historie, bisherige Antragsangaben und Audit-Trail | `ticket.view.all`, `audit.view` |

### Verbindliche Fach- & Sicherheits-Invarianten (Guardrails)
1. **Zulässige Zieltypen:** Ausschließlich `TicketType::INCIDENT` ↔ `TicketType::SERVICE_REQUEST`. `PROBLEM` und `CHANGE` sind eigenständige Domänen (`F-031`, `F-071`) und dürfen niemals als `tickets.type`-Ziel zugelassen werden.
2. **Pflichtbegründung & Optimistic Locking:** Jede Umklassifizierung erfordert eine Begründung (mindestens 10 Zeichen) sowie die aktuelle Ticket-`version` (`expected_version`, bei Abweichung `ConflictException` / HTTP 409).
3. **Geschlossene Tickets:** Tickets im Status `TicketStatus::CLOSED` sind für Umklassifizierungen gesperrt.
4. **Sperren bei `SERVICE_REQUEST → INCIDENT` (Integritätsschutz):**
   * **IRM-Kopplung:** Gesperrt, wenn ein Datensatz in `irm_user_entitlements` (`ticket_id = :id`) oder `irm_provisioning_queue` (`manual_ticket_id = :id`) existiert.
   * **Katalog-DAG-Workflow & Child-Tickets (`F-015`):** Gesperrt, wenn Einträge in `ticket_workflow_steps` (`ticket_id = :id`) oder gekoppelte Sub-Request-/Child-Tickets (`tickets.master_ticket_id = :id`) existieren, um verwaiste Fork-Join-Zustände, Sub-Requests oder Webhooks auszuschließen.
   * **Standalone / Ad-hoc-Genehmigungen (`F-077`):** Bleiben bewusst zulässig und vollständig erhalten (inkl. Abschlusssperre), da Ad-hoc-Genehmigungen gleichermaßen für Incidents und Service Requests gelten.
5. **Sperren bei `INCIDENT → SERVICE_REQUEST` (Integritätsschutz):**
   * **Major Incident (`F-033`):** Gesperrt, wenn ein Datensatz in `major_incidents` (`ticket_id = :id`) existiert (aktiv oder abgeschlossen).
   * **Problem-Verknüpfung (`F-031`):** Gesperrt, solange Einträge in `problem_incident_links` (`incident_id = :id`) bestehen (Verknüpfung muss vorher bewusst gelöst werden).
   * **Schwachstellen-Incident (`F-084`):** Gesperrt, wenn ein Eintrag in `vulnerability_itsm_links` (`target_type = 'ticket'`, `target_id = :id`) existiert.
6. **Kein Umgehen von `sla.override` & `F-095`:**
   * Bearbeiter ohne `sla.override` bzw. ohne SC-Lead-Mandat im Ticket-Service-Center dürfen `impact` und `urgency` über `reclassify` **nicht** verändern (serverseitig ignoriert bzw. mit HTTP 403 abgewiesen).
   * **Fristfreie Vorlagen (`F-029`):** War ein Service Request aufgrund seiner Katalogvorlage fristfrei (`is_sla_exempt = true`), wird bei `SRQ → INC` standardmäßig das reguläre Störungs-SLA für die bestehende Priorität ab `created_at` (zzgl. `sla_paused_seconds`) automatisch aktiviert, damit umklassifizierte Incidents nicht unbemerkt ohne Frist laufen. Bei `INC → SRQ` mit optional gewählter, fristfreier Katalogvorlage wird deren `is_sla_exempt`-Einstellung übernommen.
7. **Erhalt von Antrags-Zusatzfeldern (`custom_fields`):** Vorhandene `custom_fields` und `catalog_item_id` werden beim Wechsel `SRQ → INC` **nicht** gelöscht; sie bleiben revisionssicher in der Datenbank erhalten und werden in `views/tickets/show.php` auch bei Incidents schreibgeschützt angezeigt (*„Ursprüngliche Antragsangaben“*). Bei einer späteren Rückwandlung `INC → SRQ` steht die ursprüngliche Katalogzuordnung wieder bereit.
8. **Eindeutige Nummernvergabe ohne Wiederverwendung:** `TicketRepository::nextTicketNumber()` (und `VulnerabilityItsmBridgeService` durch Delegation an `TicketRepository::nextTicketNumber()`) berücksichtigen sowohl `tickets.ticket_number` als auch `ticket_number_aliases.alias_number`, sodass eine historische Nummer niemals erneut an ein anderes Ticket vergeben werden kann.
9. **Kombinierte Eskalation (Defense-in-Depth):**
   * *Umwandeln & Major Incident ausrufen* prüft kumulativ `module:major_incidents`, `ticket.reclassify`, `major_incident.declare` sowie `ServiceCenterScopeService::assertCanLeadCenter()` (`F-095`). Bei vertraulichen Service-Centern bleibt `sync_status_page` serverseitig erzwungen deaktiviert (`F-094`).
   * *Umwandeln & Problem verknüpfen* prüft kumulativ `module:problem_management`, `ticket.reclassify`, `problem.link_incident` sowie beidseitige Vertraulichkeitsberechtigung auf Ticket-**und** Problem-Service-Center.

---

## 3. Datenbank-Design & Migrationen

Synchronisierte, idempotente Migration `101_add_ticket_number_aliases.sql` für alle vier Dialekt-Pfade:
* `database/migrations/101_add_ticket_number_aliases.sql`
* `database/migrations/mysql/101_add_ticket_number_aliases.sql`
* `database/migrations/pgsql/101_add_ticket_number_aliases.sql`
* `database/migrations/sqlsrv/101_add_ticket_number_aliases.sql` (strikt ohne Multiple-Cascade-Paths / Msg 1785: `ticket_id` mit `ON DELETE CASCADE`, `reclassified_by_user_id` mit `ON DELETE NO ACTION`)

Ergänzung von `'ticket_number_aliases'` in `DatabaseMigrationService::TRANSFER_ORDER` unmittelbar nach `'tickets'` sowie Registrierung der Permission `ticket.reclassify` (für `admin`, `teamlead`, `agent`) in Migration `101` und `DatabaseSeeder`.

```sql
-- 1. Neue Tabelle: ticket_number_aliases (1:n historische Ticketnummern pro Ticket)
CREATE TABLE IF NOT EXISTS `ticket_number_aliases` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL,
    `alias_number` VARCHAR(64) NOT NULL,
    `previous_type` VARCHAR(30) NOT NULL COMMENT 'Vorheriger TicketType: service_request | incident',
    `replaced_by_number` VARCHAR(64) NOT NULL COMMENT 'Zum Zeitpunkt der Umklassifizierung neu vergebene Nummer',
    `reclassified_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `reason` TEXT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_ticket_number_aliases_number` (`alias_number`),
    INDEX `idx_tna_ticket_created` (`ticket_id`, `created_at`),
    INDEX `idx_tna_reclassified_by` (`reclassified_by_user_id`),
    CONSTRAINT `fk_tna_ticket`
        FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_tna_reclassified_by`
        FOREIGN KEY (`reclassified_by_user_id`) REFERENCES `users` (`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Neue RBAC-Berechtigung `ticket.reclassify` (idempotent) + Zuweisung an admin, teamlead, agent
INSERT INTO `permissions` (`slug`, `module`, `description`, `requires_dual_control`)
SELECT 'ticket.reclassify', 'ticket', 'Tickets zwischen Störung (Incident) und Service-Anfrage umklassifizieren', 0
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `slug` = 'ticket.reclassify');

INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
INNER JOIN `permissions` p ON p.`slug` = 'ticket.reclassify'
WHERE r.`slug` IN ('admin', 'teamlead', 'agent')
  AND NOT EXISTS (
      SELECT 1 FROM `role_permissions` rp
      WHERE rp.`role_id` = r.`id` AND rp.`permission_id` = p.`id`
  );
```

*(Die Dialekt-Dateien unter `pgsql/` und `sqlsrv/` bilden dieselbe Struktur mit `SERIAL`/`IDENTITY(1,1)`, `TIMESTAMPTZ`/`DATETIME2` und idempotenten `IF NOT EXISTS`-Guards nach dem Muster von Migration `096` ab.)*

---

## 4. Domänen-Schicht (Enums, Models, DTOs & Repositories)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, unveränderliche `readonly class` DTOs, reine Models ohne SQL):

* **Backed Enums (`App\Enums\*`):**
  * `NotificationEvent` (erweitert): `TICKET_RECLASSIFIED = 'ticket.reclassified'` (Kategorie `ticketing`).
  * `SystemEmailTemplate` (erweitert): `TICKET_RECLASSIFIED = 'ticket.reclassified'` (editierbar per `F-068` in DE & EN, Service-Center-Override-fähig; Platzhalter `{old_ticket_number}`, `{ticket_number}`, `{old_type_label}`, `{new_type_label}`, `{ticket_title}`, `{reason}`, `{ticket_url}`, `{actor_name}`, `{signature}`).
* **Models (`App\Models\*`):**
  * `TicketNumberAlias` (neu, `readonly class`): `id`, `ticketId`, `aliasNumber`, `previousType` (`TicketType`), `replacedByNumber`, `reclassifiedByUserId`, `reclassifiedByName`, `reason`, `createdAt`.
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `ReclassifyTicketDto` (neu): `ticketId`, `targetType` (`TicketType`), `reason`, `actorUserId`, `actorRole` (`UserRole`), `expectedVersion`, `category` (`?string`), `catalogItemId` (`?int`, nur `INC → SRQ`), `impact` (`?Impact`, nur mit `sla.override` + SC-Lead), `urgency` (`?Urgency`, nur mit `sla.override` + SC-Lead), `notifyRequester` (`bool`, Standard `true`), `addPublicComment` (`bool`, Standard `true`), `aiAssisted` (`bool`, Standard `false`), `ipAddress`, `userAgent`.
  * `ReclassifyAndDeclareMajorDto` (neu): bündelt `ReclassifyTicketDto` + `DeclareMajorIncidentDto`-Parameter (`businessImpact`, `bridgeUrl`, `commanderUserId`, `nextBroadcastMinutes`, `syncStatusPage`, `broadcastWebhook`).
  * `ReclassifyAndLinkProblemDto` (neu): bündelt `ReclassifyTicketDto` + `problemReference` (`?string`, ID/Nummer bei Direktverknüpfung) bzw. `mode` (`'create'` | `'link'`).
  * `ReclassifyTicketResultDto` (neu): `ticket` (`Ticket`), `oldTicketNumber`, `newTicketNumber`, `oldType` (`TicketType`), `newType` (`TicketType`), `alias` (`TicketNumberAlias`), `slaRecalculated` (`bool`), `slaActivated` (`bool`).
  * `TicketReclassificationEligibilityDto` (neu): `canReclassify` (`bool`), `targetType` (`?TicketType`), `blockingReasons` (`list<string>`, i18n-Keys wie `closed`, `irm_linked`, `workflow_steps`, `child_tickets`, `major_incident`, `problem_linked`, `vulnerability_linked`).
* **Repositories (`App\Repositories\*`):**
  * `TicketNumberAliasRepository` (neu):
    * `insert(int $ticketId, string $aliasNumber, TicketType $previousType, string $replacedByNumber, ?int $actorUserId, string $reason, DateTimeImmutable $nowUtc): int`
    * `findByTicketId(int $ticketId): array` (chronologisch absteigend inkl. `reclassified_by_name`)
    * `findTicketIdByAliasNumber(string $aliasNumber): ?int` (case-insensitive / normalisiert `strtoupper(trim(...))`)
    * `findMaxSequenceForPrefixAndDay(string $prefix, string $dayStr): int` (für kollisionsfreie Nummernvergabe)
  * `TicketRepository` (erweitert):
    * `nextTicketNumber()`: ermittelt das Maximum aus `tickets.ticket_number` **und** `ticket_number_aliases.alias_number` (Multi-DBMS-portabel, kein erneutes Vergeben historischer Nummern).
    * `findByTicketNumber(string $ticketNumber, bool $includeAliases = true): ?Ticket`: löst bei Nicht-Treffer automatisch über `ticket_number_aliases` auf.
    * `updateReclassificationWithOptimisticLock(...)`: aktualisiert atomar `ticket_number`, `type`, `category`, `catalog_item_id`, `impact`, `urgency`, `priority`, `sla_profile_id`, `first_response_due_at`, `resolution_due_at`, `is_sla_exempt`, `version = version + 1`, `updated_at` unter `WHERE id = :id AND version = :expected_version`.
    * `buildFilterWhereClause()`: Suchfeld `?q=` findet Tickets zusätzlich über `EXISTS (SELECT 1 FROM ticket_number_aliases tna WHERE tna.ticket_id = t.id AND LOWER(tna.alias_number) LIKE :q_alias ESCAPE '!')` (mit eigenem PDO-Parameternamen).
    * Guard-Helper (bzw. gezielte Queries): `hasWorkflowSteps(int $ticketId)`, `hasIrmLink(int $ticketId)`, `hasVulnerabilityLink(int $ticketId)` (oder Abfrage über jeweilige Fach-Repositories).
  * `ChangeManagementRepository` (erweitert):
    * `findChangesForTicket(int $ticketId, ?array $allowedServiceCenterIds = null)`: ergänzt optionale `allowedServiceCenterIds`-Filterung zur mandantensicheren Anzeige verknüpfter Changes auf der Ticket-Detailseite.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

* **Neuer zentraler Domänen-Service `App\Services\TicketReclassificationService`:**
  * `evaluateEligibility(Ticket $ticket): TicketReclassificationEligibilityDto`: prüft alle Guardrails beider Richtungen zentral (für Service-Durchsetzung **und** UI-Anzeige, Single Source of Truth).
  * `reclassify(ReclassifyTicketDto $dto, bool $inExternalTransaction = false): ReclassifyTicketResultDto`:
    1. Prüft `ticket.reclassify`, Revisor-Schreibschutz, Service-Center-Schreibzugriff inkl. Vertraulichkeit und `evaluateEligibility()`.
    2. Prüft bei gesetzten `impact`/`urgency` fail-closed `sla.override` + `ServiceCenterScopeService::assertCanLeadCenter()` (`F-095`).
    3. Validiert optional geänderte `category` gegen die im Ticket-Service-Center zulässigen Kategorien (`F-044`) sowie bei `INC → SRQ` eine optional gewählte, aktive Katalogvorlage (ablehnen, falls deren `form_schema` unausgefüllte Pflichtfelder hat und nicht zur bestehenden `catalog_item_id` passt).
    4. Berechnet Ziel-SLA (`PriorityMatrixService` + `SlaCalculatorService`):
       * `SRQ → INC` bei `is_sla_exempt = true`: aktiviert Standard-SLA ab `$ticket->createdAt` zzgl. `$ticket->slaPausedSeconds`.
       * Geänderte `impact`/`urgency`: Neuberechnung von Priorität & SLA-Fristen.
    5. Führt innerhalb **einer atomaren Datenbank-Transaktion** (mit Transaktions-Komposition analog `F-090`) aus:
       * Neue eindeutige Nummer via `TicketRepository::nextTicketNumber($dto->targetType->prefix(), $now)` erzeugen.
       * Alte Nummer in `ticket_number_aliases` persistieren.
       * Ticket via `updateReclassificationWithOptimisticLock()` aktualisieren (bei `false` → `ConflictException`).
       * Verlaufskommentar (`ticket_comments`, öffentlich oder intern je nach `$dto->addPublicComment`) mit altem/neuem Typ, alter/neuer Nummer und Begründung speichern sowie `recordTicketActivity()` aktualisieren.
       * Revisionssicheren Eintrag im `AuditLogRepository` schreiben (`entity_type = 'ticket'`, `action = 'ticket_reclassified'`, `old_values` inkl. `ticket_number`, `type`, `category`, `priority`, `sla_profile_id`, `is_sla_exempt`, `version`; `new_values` inkl. neuer Nummer, Zieltyp, `alias_id`, `reason`, `sla_activated`, `ai_assisted`, `version`).
    6. Dispatched **erst nach erfolgreichem `commit()`** `TicketReclassifiedEvent`.
  * `reclassifyAndDeclareMajor(ReclassifyAndDeclareMajorDto $dto): array{reclassification: ReclassifyTicketResultDto, majorIncident: MajorIncident}`:
    * Prüft vorab alle Berechtigungen (`ticket.reclassify`, `major_incident.declare`, SC-Lead-Mandat `F-095`, Modul `MAJOR_INCIDENTS`) sowie Validität von `businessImpact` und `bridgeUrl` (`UrlSafetyValidator`), sodass es niemals zu einer „halben“ Umwandlung bei ungültigen Major-Incident-Eingaben kommt.
    * Führt `reclassify()` und `MajorIncidentService::declareMajorIncident()` transaktionskomponiert (oder unmittelbar nacheinander mit vorab geprüften Invarianten und sauberem Rollback) aus; externe Side-Effects (Status-Page bei nicht-vertraulichen Centern, Webhooks, E-Mails) laufen streng erst nach `commit()`.
  * `reclassifyAndLinkProblem(ReclassifyAndLinkProblemDto $dto): array{reclassification: ReclassifyTicketResultDto, problem: ?Problem}`:
    * Modus `'create'`: führt `reclassify()` aus und liefert die aktualisierte Ticket-ID für den direkten Redirect zu `/problems/create?incident_id={id}`.
    * Modus `'link'`: prüft vorab Existenz und beidseitigen Service-Center-/Vertraulichkeitszugriff auf das Ziel-Problem (`problem.link_incident`), führt `reclassify()` und `ProblemService::linkIncident()` atomar aus.
* **Betroffene bestehende Services:**
  * `TicketAiAssistantService::applyTriage()`: delegiert Typwechsel (`$type !== null && $type !== $ticket->type`) verbindlich an `TicketReclassificationService::reclassify()` (mit `aiAssisted: true` und Begründung aus dem Triage-Vorschlag), statt `tickets.type` roh per `updateTriage()` zu überschreiben.
  * `ImapIngestService`: profitiert automatisch von `TicketRepository::findByTicketNumber(..., includeAliases: true)` – eingehende E-Mail-Antworten mit alter `[SRQ#…]`-Referenz im Betreff landen zuverlässig im umklassifizierten `INC#…`-Ticket (mit entsprechendem Eintrag im `mail_ingest_logs`).
  * `GlobalSearchService`: erweitert `searchTickets()` um Alias-Treffer (`EXISTS (SELECT 1 FROM ticket_number_aliases … LIKE :alias_q ESCAPE '!')`) unter unveränderter Einhaltung aller RBAC-, Melder- und Vertraulichkeitsgrenzen; zeigt bei Alias-Match den Hinweis `(Zuvor: SRQ#…)` im Suchergebnis-Untertitel.
  * `VulnerabilityItsmBridgeService`: delegiert die `INC#`-Nummernvergabe an `TicketRepository::nextTicketNumber()` zur vollständigen Alias-Kollisionsfreiheit.
* **Domain-Events (`EventDispatcher`), Mail-Queue & Webhooks:**
  * `App\Events\TicketReclassifiedEvent`:
    * `QueueNotificationMailListener`: versendet bei `$event->notifyRequester === true` die editierbare System-E-Mail `SystemEmailTemplate::TICKET_RECLASSIFIED` (`NotificationEvent::TICKET_RECLASSIFIED`) asynchron über `mail_queue` an Hauptmelder und alle aktiven Mitmelder (`F-114`) in deren individueller Sprache (`LocaleContext::runWithLocale()`), unter Achtung der Benachrichtigungs-Präferenzen (`F-038`).
    * `QueueWebhookEventListener`: reiht optional das Outbound-Webhook-Event `ticket.reclassified` (inkl. `old_ticket_number`, `ticket_number`, `old_type`, `new_type`, `service_center_id`) ein.

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** sowie [`docs/gui_guidelines.md`](../gui_guidelines.md):

* **Neue & angepasste Web-Routen (`app/Config/routes.php`) & Controller (`App\Controllers\TicketController`):**
  * `POST /tickets/{id}/reclassify` → `TicketController::reclassify()` (`[AuthMiddleware::class, 'can:ticket.reclassify', 'module:ticketing']`)
  * `POST /tickets/{id}/reclassify-and-declare-major` → `TicketController::reclassifyAndDeclareMajor()` (`[AuthMiddleware::class, 'can:ticket.reclassify', 'can:major_incident.declare', 'module:ticketing', 'module:major_incidents']`)
  * `POST /tickets/{id}/reclassify-and-problem` → `TicketController::reclassifyAndProblem()` (`[AuthMiddleware::class, 'can:ticket.reclassify', 'module:ticketing', 'module:problem_management']` – feingranulare Prüfung `problem.create` vs. `problem.link_incident` im Controller & Service)
  * `GET /tickets/ref/{number}` → `TicketController::resolveByNumber()` (`[AuthMiddleware::class, 'module:ticketing']`): löst aktuelle Nummer oder historischen Alias nach vollständiger Zugriffs-/Vertraulichkeitsprüfung auf und leitet per HTTP 302 auf `/tickets/{id}` weiter (bei Alias inkl. dezentem Info-Flash-Toast *„SRQ#… wurde in Störung INC#… umklassifiziert.“*; bei fehlender Berechtigung / Nichtexistenz fail-closed HTTP 404/403 ohne Preisgabe vertraulicher Daten).
* **Views (`views/tickets/show.php` & `views/tickets/index.php` – strikt gemäß `docs/gui_guidelines.md`, null `<script>`/`<style>`/`on*=`/Inline-Styles, keine Bootstrap-Klassen):**
  * **Ticket-Kopf (`views/tickets/show.php`):** Zeigt neben der aktuellen Ticketnummer ein kompaktes Alias-Badge `Zuvor: SRQ#…` (mit Tooltip bei mehreren Aliassen), sobald `ticketAliases !== []`.
  * **Ursprüngliche Antragsangaben (`views/tickets/show.php`):** Zeigt vorhandene `custom_fields` unabhängig von `$ticket->isServiceRequest()` an; bei umklassifizierten Incidents mit klarer Überschrift *„Ursprüngliche Antragsangaben (Service-Anfrage)“*.
  * **Seitenleisten-Karte *„Klassifizierung“*:**
    * Zeigt bei Vorhandensein die *„Bisherige Nummer(n)“* in der `<dl class="meta-list">`.
    * Bietet berechtigten Bearbeitern (`ticket.reclassify` & `eligibility->canReclassify`) den Button **„In Störung umwandeln“** bzw. **„In Anfrage umwandeln“** (öffnet den zugehörigen Footer-Drawer oder das einheitliche ServiceAnker-Modal). Ist eine Schutzsperre aktiv (z. B. IRM-Kopplung, laufender Workflow, Major Incident), wird ein kurzer, verständlicher Hinweis auf den Sperrgrund statt einer toten Aktion angezeigt.
  * **Seitenleisten-Karte *„Eskalation & Verknüpfungen“* (`#ticket-escalations-card`):**
    * **Bei Service Requests (`$ticket->isServiceRequest()`):** Bleibt sichtbar, sobald der Bearbeiter `ticket.reclassify` besitzt und mindestens eines der Module `MAJOR_INCIDENTS` oder `PROBLEM_MANAGEMENT` aktiv ist (oder verknüpfte Broadcasts/Changes existieren). Zeigt eine kompakte Sektion **„Störung statt Anfrage?“** mit klaren Direktaktionen:
      1. *„In Störung umwandeln“* (Standard-Umklassifizierung).
      2. *„Umwandeln & Großstörung ausrufen“* (nur bei aktivem `MAJOR_INCIDENTS`, `major_incident.declare` & SC-Lead-Mandat `F-095`; öffnet das kombinierte Formular mit Umwandlungsbegründung + Business Impact, Bridge-URL, Broadcast-Intervall & optionalem Status-Page-Sync).
      3. *„Umwandeln & Problem anlegen“* (`problem.create`) sowie kompaktes Inline-Feld *„Umwandeln & mit PRB# verknüpfen“* (`problem.link_incident`, jeweils nur bei aktivem `PROBLEM_MANAGEMENT`).
      * *(Ist das Ticket wegen einer Schutzsperre nicht umklassifizierbar, wird der konkrete Sperrgrund direkt in dieser Sektion erklärt.)*
    * **Change Management (für Incidents UND Service Requests bei aktivem `CHANGE_MANAGEMENT`):** Neue kompakte Sektion *„Change Management (RfC)“* mit Liste verknüpfter Changes (`ChangeManagementRepository::findChangesForTicket()`, vertraulichkeitsgefiltert) sowie dem Button **„Change (RfC) erstellen“** (`/changes/create?ticket_id={id}`, ab `change.create`).
  * **Footer-Drawer (`#drawer-panel-reclassify` in `views/tickets/show.php`):**
    * Einheitliches Drawer-Panel analog `#drawer-panel-transfer` mit Zieltyp-Zusammenfassung (`SRQ#… → neue INC#…`), Kategorie-Auswahl (Center-gefiltert), optionaler Katalogvorlage bei `INC → SRQ`, optionaler Impact-/Urgency-Auswahl (nur sichtbar für System-Admin / SC-Lead mit `sla.override`), SLA-Hinweis bei fristfreien Vorlagen, Pflichtbegründung (`minlength="10"`), Checkbox *„Melder per E-Mail über neue Ticketnummer informieren“* (Standard aktiviert) und genau einem `.btn-primary`.
* **Vanilla ES6-Modul (`public/assets/js/modules/ticket_reclassification.js`, eingebunden via `app.js`):**
  * Steuert den Umklassifizierungs-Drawer und die kombinierten Eskalations-Formulare rein deklarativ über `data-*`-Attribute (kein Inline-JS, `node --check`-geprüft), aktualisiert die Live-Prioritätsvorschau (bei SC-Leads) und integriert sich nahtlos in `modal.js` (`data-confirm`) sowie `scroll_preservation.js` (`F-111`).
* **i18n (`lang/{de,en}/`):**
  * 100 % synchrone DE/EN-Übersetzungsschlüssel in `tickets.php`, `enums.php`, `admin_mail.php`, `roles_permissions.php` und `js.php` (konsequente informelle „Du“-Ansprache).

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Keine `user_id = 1`- oder `ADMIN`-Fallbacks; neue Endpunkte durch `AuthMiddleware`, `can:ticket.reclassify`, `module:ticketing` (sowie `can:major_incident.declare` + `module:major_incidents` bzw. `module:problem_management`) geschützt; `RevisorReadOnlyMiddleware` blockiert Revisoren lückenlos.
- [x] **Vertrauliche Service-Center, SC-Lead-Mandat (`F-095`) & Cross-Entity-Links:**
  - `TicketReclassificationService` erzwingt `assertStaffCenterWriteAccess()` und Vertraulichkeitsprüfung zentral im Service-Layer.
  - Optionale `impact`/`urgency`-Änderung und kombinierte Major-Incident-Deklaration prüfen fail-closed `ServiceCenterScopeService::assertCanLeadCenter()` (Bypass strikt nur für `role_slug === 'admin'`, niemals `base_role === 'admin'`).
  - Kombinierte Problem-Verknüpfung sowie Anzeige verknüpfter Changes (`ChangeManagementRepository::findChangesForTicket()`) prüfen Vertraulichkeit auf **beiden** Entitäten (Fail-Closed im `catch`).
  - Alias-Lookup (`GET /tickets/ref/{number}`), globale Suche und `/tickets?q=` geben keine Existenz vertraulicher oder fremder Tickets preis.
  - Vertrauliche Service-Center synchronisieren auch bei *„Umwandeln & Großstörung ausrufen“* niemals auf die öffentliche Status-Page.
- [x] **SSRF, URL-Sicherheit & Multi-DBMS-SQL:** `bridge_url` im kombinierten Major-Incident-Formular durchläuft zwingend `UrlSafetyValidator::assertSafeHttpUrl()`; alle `LIKE`-Suchen über `ticket_number_aliases` nutzen portables `ESCAPE '!'` und eindeutige PDO-Parameternamen; Migration `101` wird synchron für MySQL, PostgreSQL und MS SQL Server (ohne Multiple-Cascade-Paths) bereitgestellt.
- [x] **XSS, CSRF & GUI-Richtlinien:** Konsequentes `e()`/`_e()`-Escaping, `safe_href()` für dynamische Links, CSRF-Token auf allen neuen `POST`-Formularen, null `<script>`/`<style>`/`on*=`/Inline-Styles in Views, keine Bootstrap-Klassen, einheitliches Toast-System (`F-111`) und verpflichtender `node --check`-Syntax-Check für `ticket_reclassification.js`.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen und geänderten PHP-Klassen sowie keine Superglobals außerhalb von Controllern.
- [x] Synchronisierte Multi-DBMS-Migration `101_add_ticket_number_aliases.sql` (MySQL/MariaDB, PostgreSQL, MS SQL Server) + Aufnahme von `ticket_number_aliases` in `DatabaseMigrationService::TRANSFER_ORDER` und `DatabaseSeeder`.
- [x] Neue Unit-/Integrationstests unter `tests/Unit/TicketReclassificationTest.php` decken mindestens ab:
  1. **Kern-Umklassifizierung `SRQ# → INC#` & `INC# → SRQ#`:** Neue fortlaufende Nummer, persistenter Alias in `ticket_number_aliases`, keine Wiederverwendung archivierter Nummern durch `nextTicketNumber()`, Mehrfach-Umklassifizierung (`SRQ# → INC# → SRQ#`), Optimistic-Locking-Konflikt (HTTP 409) und lückenloser Audit-Log-Eintrag.
  2. **Alias-Auflösung & Kontinuität:** `findByTicketNumber()` per altem Alias, Inbound-E-Mail-Antwort mit alter `[SRQ#…]`-Nummer im Betreff landet im neuen `INC#…`-Ticket, Suche auf `/tickets?q=` und `GlobalSearchService` finden alte Nummer (mit Vertraulichkeits- & Melder-Isolation), `GET /tickets/ref/{oldNumber}` leitet autorisiert auf `/tickets/{id}` weiter und blockiert unberechtigte Zugriffe fail-closed.
  3. **Daten- & SLA-Integrität:** Bestehende `custom_fields` bleiben nach `SRQ → INC` erhalten und sichtbar; fristfreie SRQ-Vorlage aktiviert automatisch das reguläre SLA ab `created_at` + `sla_paused_seconds`; Agent ohne `sla.override`/SC-Lead kann Priorität nicht übersteuern; Teamlead mit SC-Lead-Mandat und Admin können Priorität atomar anpassen.
  4. **Guardrails:** Blockierung bei `CLOSED`, IRM-Kopplung (`irm_user_entitlements`, `irm_provisioning_queue`), Katalog-DAG-Workflow-Schritten (`ticket_workflow_steps`), Child-Tickets (`master_ticket_id`), bestehendem Major Incident (`major_incidents`), verknüpftem Problem (`problem_incident_links`) und Schwachstellen-Link (`vulnerability_itsm_links`); Erhalt von Ad-hoc-Genehmigungen (`F-077`).
  5. **Kombinierter Eskalations-Einstieg:** Atomares *„Umwandeln & Major Incident ausrufen“* (inkl. SC-Lead-Mandat, Validierungs-Rollback bei ungültiger Bridge-URL/zu kurzem Impact, vertrauliche Status-Page-Sperre), *„Umwandeln & Problem anlegen/verknüpfen“* (inkl. beidseitiger Vertraulichkeitsprüfung) sowie Change-Anzeige & RfC-Direktlink.
  6. **KI-Triage-Vereinheitlichung & Benachrichtigungen:** `TicketAiAssistantService::applyTriage()` erzeugt bei Typwechsel sauber neue Nummer + Alias + Guardrail-Prüfung; `TicketReclassifiedEvent` versendet lokalisierte DE/EN-E-Mails an Haupt- und Mitmelder (`F-114`) erst nach `commit()`.
- [x] Vollständige Synchronisation der Dokumentation (`TECHNICAL_DOCUMENTATION.md`, `ADMIN_MANUAL.md`, `USER_MANUAL.md`, Rollen-/Modulhandbücher inkl. `docs/en/` ohne interne IDs, `PERMISSIONS.md`, `FolderTree.md`, `roadmap.md`, `CHANGELOG.md`).
- [x] `php bin/verify_docs.php` (`[ERFOLG] Alle 15 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) laufen fehlerfrei durch.
