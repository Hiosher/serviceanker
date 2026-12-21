# [F-095] Service-Center-gebundene Teamlead-Steuerung (Scoped Teamlead Governance)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Incident Management, Service Request Management, Change Enablement, Problem Management, Service Level Management, Information Security Management, Continual Improvement
* **Verwandte Features:** F-002, F-004, F-006, F-008, F-009, F-018, F-031, F-032, F-033, F-039, F-042, F-079, F-080, F-092

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Aktuell ist `teamlead` in ServiceAnker ausschließlich als **globale Benutzerrolle** (`users.role_id` → `roles.slug = 'teamlead'`, Basistyp `UserRole::TEAMLEAD`) modelliert. Auf Ebene der Service-Center (`service_center_users` / `service_center_groups`) existiert hingegen nur eine flache Zuordnung *„ist Bearbeiter“* ohne Unterscheidung zwischen operativer Mitarbeit und fachlicher Leitung.

Im Multi-Service-Center-Betrieb (Enterprise Service Management, `F-002`) führt diese Trennung zu vier strukturellen Schwachstellen:
1. **Keine differenzierten Rollen je Service-Center:** Eine Person kann nicht gleichzeitig **Teamleitung im Service-Center „IT-Service“** und **regulärer Bearbeiter (`agent`) im Service-Center „Organisation“** sein. Sobald sie global `teamlead` ist, greifen ihre Teamlead-Befugnisse implizit in jedem ihr zugewiesenen Service-Center.
2. **Kein explizites Eskalations- und Genehmigungsziel je Service-Center:** Das System kennt keinen verbindlichen Verantwortlichen pro Service-Center. In Folge fällt die SLA-Eskalation bei nicht zugewiesenen Tickets in `SlaCalculatorService` auf eine statische Dummy-Adresse (`teamlead@serviceanker.local`) zurück, und Notfall- sowie Standard-CAB-Freigaben (`ApprovalWorkflowService`, `ChangeWorkflowService`) adressieren pauschal die globale Rolle `teamlead`.
3. **Uneinheitliches Mandanten-Scoping über Module hinweg:** Während Makros, Textbausteine, CSAT und Mail-Monitor bereits auf zugewiesene Service-Center begrenzen, arbeiten Ticket-Vorlagen (`TemplateController`) und Service-Status-Page (`StatusController`) bislang ohne SC-Lead-Prüfung, und das KPI-Reporting (`ReportingService`) aggregiert für Teamleads pauschal alle nicht-vertraulichen Service-Center (`is_confidential = 0`).
4. **Fehlende Sichtbarkeit in der Service-Center-Administration:** Unter `/admin/service-centers` lässt sich weder erkennen noch steuern, wer die Teamleitung eines Service-Centers innehat oder ob ein aktives Service-Center ohne eingetragene Teamleitung betrieben wird.

### Lösungsprinzip (Option A – Hybrid-Modell: „Fähigkeit × Mandat“)
Das bewährte globale RBAC-Modell (`docs/PERMISSIONS.md`, 4-Augen-Prinzip `F-042`/`F-070`, Custom-Rollen) bleibt die unveränderte **Fähigkeits-Obergrenze**, wird jedoch um ein explizites **Service-Center-Mandat (`member_role = 'agent' | 'lead'`)** ergänzt:
* **Ebene 1 – Globale RBAC-Rolle (`roles` / `role_permissions`):** Bestimmt nach dem *Principle of Least Privilege*, *welche* Leitungsfunktionen ein Benutzer grundsätzlich ausüben darf (z. B. `sla.override`, `macro.manage`, `template.manage`, `csat.view`). Durch ein SC-Mandat entstehen **niemals versteckte Berechtigungen am RBAC vorbei**.
* **Ebene 2 – Service-Center-Mandat (`service_center_users.member_role`, `service_center_groups.member_role`, `ldap_group_mappings.target_member_role`):** Steuert direkt am Service-Center, *für welche Service-Center* ein berechtigter Benutzer als **Teamleitung (`lead`)** fungiert – und in welchen anderen Service-Centern er lediglich regulärer **Bearbeiter (`agent`)** ist.
* **Effektive Regel (Schnittmenge / Fail-Closed):**
  * Für jede SC-bezogene Leitungsaktion auf ein Objekt in Service-Center $C$ muss gelten: **globale RBAC-Berechtigung vorhanden UND `ServiceCenterScopeService::canLeadCenter($userId, $roleSlug, $C)`** (Ausnahme: echter System-Administrator `$user->isSystemAdmin()`, `role_slug === 'admin'`).
  * Jeder `lead` eines Service-Centers gilt in diesem Center implizit auch als zugewiesener Bearbeiter (`agent`), sodass kein Benutzer doppelt gepflegt werden muss.
  * Bei mehrfacher Herkunft (direkte Zuweisung + Custom-Gruppe + LDAP-Gruppe) gilt die **Maximum-Regel**: Liegt über mindestens einen Pfad `member_role = 'lead'` vor, ist der Benutzer in diesem Service-Center Teamleitung.

### Abgrenzung zu IRM (Disziplinarische Führung vs. Service-Center-Leitung)
Die Team-Ansicht im Identity & Rights Management (`/irm/team-access`, `irm.team.view_rights`, `irm.requests.approve_supervisor`) basiert bewusst weiterhin auf der **organisatorischen Stellenhierarchie (`org_positions.supervisor_position_id`)**, da disziplinarische Personalverantwortung nicht zwingend mit der fachlichen Leitung eines Service-Centers identisch ist. Lediglich im IRM-Notfall-Fallback ohne gepflegten Vorgesetzten wird die bisherige pauschale Rollenzuweisung transparent dokumentiert und bleibt von der SC-Leitung fachlich sauber getrennt.

### User Stories
* **Als Systemadministrator** möchte ich direkt unter `/admin/service-centers` pro Service-Center festlegen können, welche Personen oder Gruppen dort **Teamleitung (`lead`)** und welche **Bearbeiter (`agent`)** sind, damit Zuständigkeiten und Eskalationspfade eindeutig gepflegt sind.
* **Als Systemadministrator** möchte ich im LDAP-Gruppenmapping pro Ziel-Service-Center festlegen können, ob eine Verzeichnisgruppe als Bearbeiter oder als Teamleitung synchronisiert wird, damit SC-Leitungsfunktionen automatisiert über Active Directory / Entra ID gesteuert werden können.
* **Als Teamleitung des Service-Centers „IT-Service“** möchte ich gleichzeitig im Service-Center „Organisation“ vertretungsweise als normaler Bearbeiter helfen können, ohne dort versehentlich SLA-Fristen zu übersteuern, fremde Makros/Vorlagen zu ändern oder fremde CSAT-/Queue-Daten zu sehen.
* **Als Teamleitung eines Service-Centers** möchte ich automatisch über drohende oder eingetretene SLA-Verletzungen sowie über SC-bezogene Notfall-/CAB-Freigaben meines eigenen Service-Centers benachrichtigt werden, statt dass Mails an eine statische Dummy-Adresse laufen oder fremde Teamleads belästigen.
* **Als Revisor** möchte ich im Audit-Log lückenlos nachvollziehen können, wann und von wem einem Benutzer oder einer Gruppe die Teamleitungsfunktion für ein Service-Center erteilt oder entzogen wurde.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden **keine neuen Permission-Slugs** eingeführt, sodass die bestehende 149-Rechte-Matrix (`docs/PERMISSIONS.md`) und sämtliche 4AP-Regeln (`F-042`/`F-070`) vollständig stabil bleiben. Stattdessen schärft `F-095` die kontextuelle Durchsetzung bestehender Berechtigungen anhand des SC-Lead-Mandats:

| Rolle | Berechtigung / Sichtbarkeit | SC-Lead-Bindung (`F-095`) | Neue Permission-Slugs |
| :--- | :--- | :--- | :--- |
| **Admin** (`role_slug === 'admin'`) | Systemweiter Vollzugriff inkl. Konfiguration der SC-Teamleads unter `/admin/service-centers` (`service_center.manage`) und `/admin/ldap` (`ldap.manage`). | Umgeht SC-Lead-Einschränkung (echter System-Admin gemäß `$user->isSystemAdmin()`; Custom-Rollen mit `base_role = admin` unterliegen dem SC-Mandat). | – |
| **Teamlead** (und Custom-Rollen mit Leitungsrechten) | Volle Leitungsrechte (`sla.override`, `canned_response.manage`, `macro.manage`, `template.manage`, `service_status.manage`, `csat.view`, `mail_monitor.view`, `report.view`, `major_incident.declare/manage/broadcast/close`, `problem.close`, `change.manage`, `change.approve_emergency`, `procurement.manage`, `vulnerability.report`). | **Strikt gebunden an `leadCenterIds`:** Leitungsaktionen und SC-Leitungs-Auswertungen greifen ausschließlich in SCs mit `member_role = 'lead'`. In weiteren SCs mit `member_role = 'agent'` agiert der Nutzer rein als Bearbeiter. Ohne Lead-SC greift Fail-Closed (`[]`). | – |
| **Agent** | Operative Bearbeitung (`ticket.work`, `ticket.assign`, `ticket.transfer_center`, `change.edit`, `problem.edit`, `major_incident.contribute`) in allen zugewiesenen SCs (`agent` oder `lead`). | Kann organisatorisch als SC-Lead eingetragen werden (z. B. als Custom-Rolle mit einzelnen Leitungsrechten oder Eskalationskontakt); erhält dadurch jedoch **niemals** zusätzliche RBAC-Berechtigungen ohne entsprechende Rollenrechte. UI warnt bei Lead ohne globale Leitungsrechte. | – |
| **Asset Manager** | CMDB-/SACM-/SAM-Pflege gemäß `F-092`. | Kann als Staff-Mitglied (`isStaff() === true`) einem SC zugeordnet werden; SC-Leitungsrechte greifen nur bei zusätzlich vorhandenen RBAC-Berechtigungen. | – |
| **Approver** | Fachliche Genehmigungen (`approval.decide`, `change.approve`, `vulnerability.exception.approve`). | Nicht als SC-Lead wählbar (`isStaff() === false`); bestehende Approver-Sicht für zugewiesene Genehmigungen und nicht-vertrauliche 4AP-Ausnahmen (`F-092`) bleibt unverändert erhalten. | – |
| **Requester** | Self-Service-Portal für eigene Vorgänge. | Nicht als SC-Lead wählbar (`isStaff() === false`, serverseitige Abweisung). | – |
| **Revisor** (`Session::isReadOnlyRevisor()`) | Systemweiter Lesezugriff inkl. Sicht auf alle konfigurierten SC-Teamleads und deren Änderungen im Audit-Trail (`service_center.view_all`, `audit.view`). | Strikt schreibgeschützt; nicht als SC-Lead wählbar (`isStaff() === false` / `isReadOnly() === true`). | – |

### Klassifikation der SC-Lead-gebundenen vs. globalen Berechtigungen
* **Strikt SC-Lead-gebundene Schreib-/Steuerungsrechte** *(erfordern RBAC-Recht **UND** `canLeadCenter($scId)`)*:
  `sla.override`, `canned_response.manage`, `macro.manage`, `template.manage`, `service_status.manage`, `major_incident.declare`, `major_incident.manage`, `major_incident.broadcast`, `major_incident.close`, `problem.close`, `change.manage` *(auf SC-gebundenen Changes)*, `change.approve_emergency` *(auf SC-gebundenen Changes)*, `procurement.manage`, `procurement.gate.assign`, `procurement.gate.adhoc`, `procurement.gate.reopen`.
* **Strikt SC-Lead-gebundene Leitungs-Sichten** *(sofern weder System-Admin, Revisor noch `service_center.view_all`)*:
  `csat.view`, `mail_monitor.view`, `mail_queue.manage`, `report.view`, `report.export`, `procurement.reporting`, `vulnerability.report` *(sofern nicht zusätzlich `vulnerability.view_all` explizit vergeben ist)*.
* **Bewusst unverändert globale / organisatorische Rechte:**
  * `user.view` (systemweite Personen-Leseansicht, ergänzt um SC-Lead-Badge).
  * `irm.team.view_rights` & `irm.requests.approve_supervisor` (Stellenhierarchie `supervisor_position_id`).
  * Globale Entitäten ohne `service_center_id` (globale Textbausteine, globale Makros, globale Status-Broadcasts, globale Change-Vorlagen & Ausbringungstypen, globale E-Mail-Templates) bleiben weiterhin dem System-Admin vorbehalten.

---

## 3. Datenbank-Design & Migrationen

Neue Multi-DBMS-Migration **`087_add_service_center_teamlead_scope.sql`** synchron in:
* `database/migrations/087_add_service_center_teamlead_scope.sql`
* `database/migrations/mysql/087_add_service_center_teamlead_scope.sql`
* `database/migrations/pgsql/087_add_service_center_teamlead_scope.sql`
* `database/migrations/sqlsrv/087_add_service_center_teamlead_scope.sql`

Da ausschließlich bestehende Tabellen um portables `VARCHAR(20)` / `NVARCHAR(20)` erweitert werden (kein Dialekt-`ENUM`, keine neuen Tabellen, keine neuen Foreign Keys), bleibt `DatabaseMigrationService::TRANSFER_ORDER` unverändert und SQL-Server-sicher (kein Msg 1785). Die bestehende Spalte `service_center_users.is_primary` bleibt abwärtskompatibel erhalten.

### Geplante DDL (MySQL / MariaDB Referenz)

```sql
-- ============================================================================
-- Migration: 087_add_service_center_teamlead_scope.sql
-- Beschreibung: Service-Center-gebundene Teamlead-Steuerung (member_role)
--               für direkte Zuordnungen, SC-Gruppen und LDAP-Mappings (F-095)
-- ============================================================================

SET NAMES utf8mb4;

-- 1. service_center_users.member_role ('agent' | 'lead')
SET @col_scu_role_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_center_users'
      AND column_name = 'member_role'
);
SET @sql_scu_role = IF(
    @col_scu_role_exists = 0,
    'ALTER TABLE `service_center_users`
        ADD COLUMN `member_role` VARCHAR(20) NOT NULL DEFAULT ''agent''
            COMMENT ''Rolle im Service-Center: agent | lead (F-095)'' AFTER `is_primary`,
        ADD INDEX `idx_scu_center_role` (`service_center_id`, `member_role`)',
    'SELECT 1'
);
PREPARE stmt_scu_role FROM @sql_scu_role;
EXECUTE stmt_scu_role;
DEALLOCATE PREPARE stmt_scu_role;

-- 2. service_center_groups.member_role ('agent' | 'lead')
SET @col_scg_role_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'service_center_groups'
      AND column_name = 'member_role'
);
SET @sql_scg_role = IF(
    @col_scg_role_exists = 0,
    'ALTER TABLE `service_center_groups`
        ADD COLUMN `member_role` VARCHAR(20) NOT NULL DEFAULT ''agent''
            COMMENT ''Rolle der Gruppe im Service-Center: agent | lead (F-095)'' AFTER `ldap_group_dn`,
        ADD INDEX `idx_scg_center_role` (`service_center_id`, `member_role`)',
    'SELECT 1'
);
PREPARE stmt_scg_role FROM @sql_scg_role;
EXECUTE stmt_scg_role;
DEALLOCATE PREPARE stmt_scg_role;

-- 3. ldap_group_mappings.target_member_role ('agent' | 'lead')
SET @col_lgm_role_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'ldap_group_mappings'
      AND column_name = 'target_member_role'
);
SET @sql_lgm_role = IF(
    @col_lgm_role_exists = 0,
    'ALTER TABLE `ldap_group_mappings`
        ADD COLUMN `target_member_role` VARCHAR(20) NOT NULL DEFAULT ''agent''
            COMMENT ''SC-Funktion bei Ziel-Service-Center: agent | lead (F-095)'' AFTER `target_service_center_id`',
    'SELECT 1'
);
PREPARE stmt_lgm_role FROM @sql_lgm_role;
EXECUTE stmt_lgm_role;
DEALLOCATE PREPARE stmt_lgm_role;

-- 4. Idempotente Bestandsdaten-Migration (Zero-Breakage Upgrade):
--    Bestehende Benutzer mit Rolle/Basistyp 'teamlead' werden in ihren bereits
--    zugeordneten Service-Centern initial als 'lead' übernommen.
UPDATE `service_center_users` scu
INNER JOIN `users` u ON u.`id` = scu.`user_id`
INNER JOIN `roles` r ON r.`id` = u.`role_id`
SET scu.`member_role` = 'lead'
WHERE scu.`member_role` = 'agent'
  AND (r.`slug` = 'teamlead' OR r.`base_role` = 'teamlead');

--    Bestehende LDAP-Mappings auf Rolle/Basistyp 'teamlead' mit Ziel-Service-Center
--    erhalten initial target_member_role = 'lead'.
UPDATE `ldap_group_mappings` lgm
INNER JOIN `roles` r ON r.`id` = lgm.`target_role_id`
SET lgm.`target_member_role` = 'lead'
WHERE lgm.`target_service_center_id` IS NOT NULL
  AND lgm.`target_member_role` = 'agent'
  AND (r.`slug` = 'teamlead' OR r.`base_role` = 'teamlead');
```

### Multi-DBMS-Hinweise (`pgsql/` & `sqlsrv/`)
* **PostgreSQL (`database/migrations/pgsql/087_add_service_center_teamlead_scope.sql`):** `ALTER TABLE ... ADD COLUMN IF NOT EXISTS ... VARCHAR(20) NOT NULL DEFAULT 'agent'`, `CREATE INDEX IF NOT EXISTS ...`, Bestandsdaten-`UPDATE ... FROM "users" u JOIN "roles" r ...`.
* **MS SQL Server (`database/migrations/sqlsrv/087_add_service_center_teamlead_scope.sql`):** `IF COL_LENGTH('service_center_users', 'member_role') IS NULL ALTER TABLE [service_center_users] ADD [member_role] NVARCHAR(20) NOT NULL CONSTRAINT [DF_scu_member_role] DEFAULT 'agent';` (analog für `service_center_groups` und `ldap_group_mappings`), `IF NOT EXISTS (SELECT 1 FROM sys.indexes ...) CREATE INDEX ...`, Bestandsdaten-`UPDATE scu SET [member_role] = 'lead' FROM [service_center_users] scu INNER JOIN ...`.
* **Workflow-Approvals (`ticket_approvals.approver_source`, `change_approvals.approver_source`):** Beide Spalten sind bereits als `VARCHAR(30)` bzw. `VARCHAR(40)` angelegt (`Migration 047` & `068`), sodass der neue Enum-Wert `'service_center_lead'` (19 Zeichen) ohne weitere Spaltenänderung persistiert werden kann.
* **Seeder (`database/seeds/DatabaseSeeder.php`):** Demo-Benutzer `teamlead` wird beim Seeding mit `member_role = 'lead'` im IT-Service-Center (ID 1) und optional mit `member_role = 'agent'` im Organisations-Center (ID 2) angelegt, sodass gemischte Rollen direkt demonstrier- und testbar sind.

---

## 4. Domänen-Schicht (Enums, Models, DTOs & Repositories)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, keine losen Arrays, reine Models ohne SQL):

* **Backed Enums (`App\Enums\*`):**
  * **Neu:** `App\Enums\ServiceCenterMemberRole: string`
    * Cases: `AGENT = 'agent'`, `LEAD = 'lead'`.
    * Methoden: `label(?string $locale = null): string`, `description(?string $locale = null): string`, `badgeClass(): string`, `isLead(): bool`.
  * **Erweitert:** `App\Enums\WorkflowApproverSource: string`
    * Neuer Case: `SERVICE_CENTER_LEAD = 'service_center_lead'` (*„Teamleitung des zuständigen Service-Centers“* / *„Responsible Service Center Team Lead“*).
* **Models (`App\Models\*`):**
  * `App\Models\ServiceCenter`: Erweiterung um `int $leadCount = 0` (Anzahl effektiver Teamleads für die Übersichtstabelle und Warn-Badges).
  * `App\Models\ServiceCenterGroup`: Erweiterung um `ServiceCenterMemberRole $memberRole = ServiceCenterMemberRole::AGENT`.
  * `App\Models\LdapGroupMapping`: Erweiterung um `ServiceCenterMemberRole $targetMemberRole = ServiceCenterMemberRole::AGENT`.
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\SaveServiceCenterDto`: Erweiterung um `array $leadUserIds = []`, `array $leadCustomGroupIds = []`, `array $leadLdapGroupNames = []`.
  * **Neu:** `App\DTOs\SyncServiceCenterHandlersDto` (bündelt `centerId`, `leadUserIds`, `agentUserIds`, `customGroupRoles` [`array<int, ServiceCenterMemberRole>`], `ldapGroupRoles` [`array<string, ServiceCenterMemberRole>`], `primaryUserId`, `actorUserId`, `ipAddress`, `userAgent` – löst lange Parameterlisten in `ServiceCenterService::syncHandlers()` ab).
  * `App\DTOs\SaveLdapGroupMappingDto`: Erweiterung um `ServiceCenterMemberRole $targetMemberRole = ServiceCenterMemberRole::AGENT`.
* **Repositories (`App\Repositories\*`):**
  * `App\Repositories\ServiceCenterRepository`:
    * `findDirectLeadUserIds(int $centerId): list<int>` – direkte Einträge aus `service_center_users` mit `member_role = 'lead'`.
    * `findDirectAgentOnlyUserIds(int $centerId): list<int>` – direkte Einträge aus `service_center_users` mit `member_role = 'agent'`.
    * `findLeadUserIds(int $centerId): list<int>` – effektive aktive SC-Leads (direkt `member_role = 'lead'` ∪ Mitglieder aus `service_center_groups` mit `member_role = 'lead'` ∪ LDAP-Mappings mit `target_service_center_id = $centerId` & `target_member_role = 'lead'`).
    * `findLeadCentersForUser(int $userId): list<ServiceCenter>` – alle aktiven Service-Center, in denen der Benutzer `member_role = 'lead'` (direkt, per Custom-Gruppe oder per LDAP-Mapping) besitzt.
    * `isUserLeadOfCenter(int $centerId, int $userId): bool` – präzise 3-Stufen-Prüfung (analog `isUserAssignedToCenter()`, gefiltert auf `member_role = 'lead'` bzw. `target_member_role = 'lead'`).
    * `syncAgentsForCenter(int $centerId, array $agentUserIds, ?int $primaryUserId = null, array $leadUserIds = []): void` – normalisiert die Mengen so, dass jedes Element aus `$leadUserIds` genau einmal mit `member_role = 'lead'` gespeichert wird (Vorrang vor `agent`, kein PK-Konflikt).
    * `syncGroupsForCenter(int $centerId, array $customGroupIds, array $ldapGroupNames, array $leadCustomGroupIds = [], array $leadLdapGroupNames = []): void` – persistiert `member_role` je Gruppen-Zuordnung.
    * `findAll()` / `findById()` ergänzen `lead_count` per Subquery (Multi-DBMS-portabel mit eindeutigen PDO-Parametern).
  * `App\Repositories\LdapGroupMappingRepository`: Persistieren und Hydrieren von `target_member_role`.

---

## 5. Service-Layer, Transaktionen, Betroffenheitsanalyse & Revisionssicherheit

Gemäß **Architekturregel 3, 5, 6 & 7**:

### 5.1 Neuer zentraler Governance-Service (`App\Services\ServiceCenterScopeService`)
Single Source of Truth für alle Service-Center-Zuständigkeits- und Teamlead-Prüfungen (ersetzt verstreute `$roleSlug === 'teamlead'`-Abfragen):

* `resolveAccessibleCenterIds(int $userId, string $roleSlug, array $permissions): ?array`
  * Gibt `null` zurück für System-Admin (`$roleSlug === 'admin'`), Revisor (`Session::isReadOnlyRevisor()`) oder vorhandenes `service_center.view_all`.
  * Gibt sonst alle zugeordneten Center-IDs (`agent` + `lead`) zurück; im Fehlerfall (`Throwable`) oder bei `$userId <= 0` strikt **fail-closed `[]`**.
* `resolveLeadCenterIds(int $userId, string $roleSlug): ?array`
  * Gibt `null` ausschließlich für den echten System-Administrator (`$roleSlug === 'admin'`) zurück.
  * Gibt für alle anderen Rollen (inkl. Custom-Rollen mit `base_role = admin`) ausschließlich die IDs aus `findLeadCentersForUser($userId)` zurück; im Fehlerfall strikt **fail-closed `[]`**.
* `canLeadCenter(int $userId, string $roleSlug, int $serviceCenterId): bool`
  * Prüft System-Admin oder `isUserLeadOfCenter($serviceCenterId, $userId)`.
* `assertCanLeadCenter(int $userId, string $roleSlug, ?int $serviceCenterId, string $requiredPermission, array $permissions): void`
  * Wirft `AuthorizationException`, falls Revisor aktiv, `$requiredPermission` fehlt (außer System-Admin), `$serviceCenterId === null` bei Nicht-Admin (Schutz globaler Objekte) oder `!canLeadCenter(...)`.
* `resolveActiveCenterLeadUsers(int $serviceCenterId): list<User>`
  * Löst alle aktiven, nicht anonymisierten, nicht-schreibgeschützten (`!isReadOnly()`) Benutzer aus `findLeadUserIds($serviceCenterId)` auf (für SLA-Eskalationen, Workflow-Genehmigungen und Benachrichtigungen).

### 5.2 Vollständige Modul-Betroffenheitsanalyse

| Modul / Service | Bisheriges Verhalten (`Ist`) | Zielverhalten mit `F-095` (`Option A`) |
| :--- | :--- | :--- |
| **Service-Center-Verwaltung** (`ServiceCenterService`, `ServiceCenterController`) | Flache Bearbeiter-Liste; keine Unterscheidung Agent vs. Lead. | Getrennte Verwaltung von `leadUserIds`, `agentUserIds` und Gruppen-`member_role`; Server-Validierung: nur aktive Staff-Benutzer (`isStaff() === true`, keine Requester/Approver/Revisoren) als Lead zulässig; atomarer Audit-Trail. |
| **Ticketing – SLA-Override** (`TicketService::overridePriorityAndSla()`, `TicketController`, `TicketAiApiController`) | Prüft `sla.override` + `isStaff()` + Vertraulichkeit (jeder Teamlead im SC, auch wenn nur Aushilfe). | Prüft `assertCanLeadCenter($actorUserId, $roleSlug, $ticket->serviceCenterId, 'sla.override', $perms)`. In SCs ohne Lead-Mandat wird das Override-Formular ausgeblendet und serverseitig mit HTTP 403 abgewiesen. |
| **SLA-Eskalations-Worker** (`SlaCalculatorService::enqueueSlaEscalationMail()`) | Statischer Fallback `'teamlead@serviceanker.local'` bei unzugewiesenen Tickets. | Dynamische Auflösung via `resolveActiveCenterLeadUsers($ticket->serviceCenterId)`:<br>1. Unzugewiesenes Ticket (`sla.warning` / `sla.breached`): Versand an alle aktiven SC-Leads (jeweils unter Beachtung von `NotificationPreferenceService` & `users.locale`).<br>2. Zugewiesenes Ticket: Versand an zugewiesenen Bearbeiter; bei `sla.breached` zusätzlich Eskalationskopie an aktive SC-Leads (dedupliziert, falls Bearbeiter selbst Lead ist).<br>3. Fallback bei 0 SC-Leads: optional `MailCenterProfile::$transferNotificationEmail` (falls gepflegt), sonst strukturierter Log-Hinweis ohne Versand an eine Dummy-Adresse. |
| **Textbausteine & Makros** (`CannedResponseService`, `MacroExecutionService`, Admin-Controller) | Prüft `actorRole === TEAMLEAD && isUserAssignedToCenter()`. | Prüft `assertCanLeadCenter(..., 'canned_response.manage' / 'macro.manage', ...)`. Globale Einträge (`service_center_id = NULL`) bleiben System-Admin vorbehalten. UI-Dropdowns bieten Nicht-Admins nur ihre `leadCenterIds` an. |
| **Ticket-Vorlagen** (`TemplateManagementService`, `TemplateController`) | Kein SC-Scoping bei `template.manage` – jeder Teamlead kann Vorlagen fremder SCs ändern. | Nicht-Admins mit `template.manage` dürfen Vorlagen nur für `default_service_center_id ∈ leadCenterIds` erstellen, bearbeiten, umschalten oder löschen. Beim Wechsel von `default_service_center_id` müssen sowohl Alt- als auch Ziel-SC in `leadCenterIds` liegen. |
| **Service-Status-Page** (`StatusPageService`, `StatusController`) | Kein SC-Lead-Scoping auf `monitored_services.service_center_id`. | Nicht-Admins mit `service_status.manage` dürfen überwachte Services und servicegebundene Störungs-Broadcasts nur noch für `leadCenterIds` pflegen; globale Broadcasts ohne Service-Zuordnung bleiben System-Admin vorbehalten. |
| **CSAT-Auswertung** (`CsatService`, `CsatController`) | Filtert für `UserRole::TEAMLEAD` auf `findCentersForUser()`. | Filtert für Nicht-Admins/Nicht-Revisoren ohne `service_center.view_all` strikt auf `resolveLeadCenterIds()` (Fail-Closed `[]`). |
| **Mail-Monitor & Queue** (`MailAdministrationController`, `MailMonitorService`) | Filtert Teamleads auf `findCentersForUser()`. | Filtert Nicht-Admins/Nicht-Revisoren ohne `service_center.view_all` strikt auf `resolveLeadCenterIds()` (Fail-Closed `[]`), inkl. `retryFailedBatch()` und SC-Mail-Template-Bearbeitung. |
| **KPI-Reporting** (`ReportingService`, `ReportingRepository`) | Zeigt ohne `service_center.view_all` alle nicht-vertraulichen SCs (`is_confidential = 0`). | Zeigt für Benutzer mit `report.view` ohne `service_center.view_all` (und ohne Admin/Revisor) standardmäßig strikt ihre `resolveLeadCenterIds()`. Abteilungsübergreifende Gesamtberichte erfordern explizit `service_center.view_all`. |
| **Major Incident Management** (`MajorIncidentService`, `MajorIncidentController`) | Prüft Berechtigungen (`major_incident.declare/manage/broadcast/close`) + Vertraulichkeit. | Prüft zusätzlich `canLeadCenter()` auf dem `service_center_id` des Basis-Tickets für Führungsaktionen (`declare`, `manage`, `broadcast`, `close`). `major_incident.contribute` bleibt für alle berechtigten Bearbeiter/Swarm-Responder offen. |
| **Problem Management** (`ProblemService`, `ProblemController`) | Prüft `problem.close` + Vertraulichkeit. | Prüft zusätzlich `canLeadCenter()` auf `$problem->serviceCenterId` beim Auflösen/Schließen (`problem.close`). Operative RCA-Pflege (`problem.create`/`edit`/`link_incident`/`broadcast`) bleibt regulären Bearbeitern des SC erhalten. |
| **Change Management & Genehmigungen** (`ApprovalWorkflowService`, `ChangeWorkflowService`, `ApprovalHubService`) | Notfall-Fast-Track & Standard-CAB-Stufe 1 adressieren pauschal Rolle `'teamlead'`. | Neue Genehmigerquelle `WorkflowApproverSource::SERVICE_CENTER_LEAD`:<br>• Notfall-Fast-Track und Standard-CAB-Stufe 1 nutzen `service_center_lead` bezogen auf das SC des Tickets/Changes.<br>• Auswählbar in Vorlagen-Workflows und Ad-hoc-Genehmigungen (`F-039`/`F-077`) inkl. aktiver Stellvertreter (`user_deputies`) und Selbstgenehmigungssperre (`F-079`).<br>• **Abwärtskompatibilität:** Bestehende Schritte mit `approver_source = 'role'` & `role_slug = 'teamlead'` werden auf SC-gebundenen Vorgängen bevorzugt auf die aktiven SC-Leads des Vorgangs-Centers eingegrenzt (sofern dort mindestens 1 SC-Lead gepflegt ist).<br>• `ApprovalHubService` integriert `service_center_lead` vollständig in `/orders?tab=approvals`. |
| **Anwendungsbeschaffung & Schwachstellen** (`AppProcurementService`, `ProcurementReportingController`, `VulnerabilityAccessService`, `VulnerabilityExceptionService`) | `procurement.manage`/Gate-Steuerung und `vulnerability.report` ohne SC-Lead-Unterscheidung. | In `AppProcurementService` erfordern `procurement.manage`, `procurement.gate.assign`, `procurement.gate.adhoc`, `procurement.gate.reopen` und `procurement.reporting` bei Nicht-Admins das SC-Lead-Mandat für das federführende `service_center_id` (optionale Gate-Zuweisung `service_center_lead` im Blueprint-Designer). Im Schwachstellenmanagement respektiert `VulnerabilityAccessService` für `vulnerability.report` ohne `vulnerability.view_all` den `leadCenterIds`-Scope, während `approver`-Rollen ohne SC-Mitgliedschaft für nicht-vertrauliche 4AP-Ausnahmen (`F-092`) unverändert arbeitsfähig bleiben. |
| **LDAP & SCIM Provisioning** (`LdapAuthService`, `LdapSyncService`, `ScimProvisioningService`) | Trägt Nutzer nur flach in `service_center_users` ein. | Übernimmt `ldap_group_mappings.target_member_role` beim Login/Sync in `service_center_users.member_role`. Bei Wegfall der Lead-Gruppe im IdP wird der Eintrag sauber auf `agent` herabgestuft bzw. entfernt (fail-closed, niemals für Revisor-Rollen). |

### 5.3 Atomare Transaktionen & Audit-Trail (`AuditLogRepository`)
Alle Änderungen an SC-Teamleads erfolgen transaktional in derselben Datenbank-Transaktion:
* `entity_type = 'service_center'`, `action = 'service_center_handlers_synced'` (sowie `'service_center_created'`):
  * `old_values`: `lead_user_ids`, `agent_user_ids`, `lead_custom_group_ids`, `agent_custom_group_ids`, `lead_ldap_group_names`, `agent_ldap_group_names`.
  * `new_values`: vollständiger Zielzustand inklusive effektiver Lead-Anzahl.
* `entity_type = 'ldap_group_mapping'`, `action = 'ldap_mapping_created' | 'ldap_mapping_updated'`:
  * Protokolliert alte und neue `target_member_role`.
* `entity_type = 'sla_escalation'`:
  * Protokolliert bei SLA-Warnung/-Bruch die tatsächlich ermittelten SC-Lead-Empfänger-IDs (`notified_lead_user_ids`).

### 5.4 Domain-Events & Mail-Queue
* Bestehende Events `ApprovalRequestedEvent` und `ChangeApprovalRequestedEvent` lösen bei `WorkflowApproverSource::SERVICE_CENTER_LEAD` die Empfänger über `ServiceCenterScopeService::resolveActiveCenterLeadUsers($serviceCenterId)` (plus deren aktive Stellvertreter aus `user_deputies`) auf und reihen personalisierte Mails in `users.locale` in `mail_queue` ein.
* `SlaCalculatorService` nutzt bestehende System-E-Mail-Vorlagen `SystemEmailTemplate::SLA_WARNING` und `SLA_BREACHED` mit dem jeweiligen SC-Profil und der Empfängersprache.

---

## 6. Controller, Views & Frontend (CSS / Vanilla ES6 JS)

Gemäß **Architekturregel 4 & 8**, [`docs/gui_guidelines.md`](../gui_guidelines.md) und `F-074` (i18n):

* **Web-Controller (`App\Controllers\Admin\*`):**
  * `ServiceCenterController::index()`:
    * Liefert je Service-Center getrennt `directLeadUserIds`, `directAgentOnlyUserIds`, `effectiveLeadUserIds`, `effectiveAgentUserIds`, `leadCustomGroupIds`, `leadLdapGroupNames` sowie pro Staff-User das Flag `hasLeadPermissions` (Indikator, ob die globale Rolle mindestens eine SC-Leitungsberechtigung enthält).
  * `ServiceCenterController::assignAgents()` (`POST /admin/service-centers/{id}/agents`):
    * Akzeptiert `lead_user_ids[]`, `agent_user_ids[]`, `custom_group_ids[]`, `lead_custom_group_ids[]`, `ldap_groups[]`, `lead_ldap_groups[]` und delegiert per `SyncServiceCenterHandlersDto` an `ServiceCenterService::syncHandlers()`.
  * `LdapController::storeMapping()` / `updateMapping()`:
    * Verarbeitet `target_member_role` (`agent` | `lead`) mit serverseitiger Enum-Validierung und Prüfung gegen Revisor-/Nicht-Staff-Zielrollen.
  * Bestehende Fach-Controller (`TicketController`, `TemplateController`, `StatusController`, `CannedResponseAdminController`, `MacroAdminController`, `CsatController`, `MailAdministrationController`, `ReportController`, `MajorIncidentController`, `ProblemController`, `ChangeController`, `AppProcurementController`):
    * Übergeben den Views eindeutige Flags (z. B. `$canLeadTicketCenter`, `$leadServiceCenters`) zur konsistenten Steuerung von Aktions-Schaltflächen und Dropdowns.
* **Views (`views/*`):**
  * `views/admin/service_centers/index.php`:
    * Neue Tabellenspalte **„Teamleitung“** (kompakte Namens-/Zähler-Badges; bei 0 aktiven Teamleads dezentes `.badge-warning`-Hinweisbadge *„Keine Teamleitung“*).
    * Erweiterung des Zuweisungsmodals (`#modal-sc-agents`, F-080) auf **4 klare Reiter**:
      1. **Teamleitung** (Dual-List mit Suche, Rollen-Filter und Hinweis-Badge, falls ein gewählter Staff-Nutzer global keine Leitungsrechte besitzt),
      2. **Direkte Bearbeiter** (Dual-List für reguläre Bearbeiter; bereits als Teamleitung gewählte Personen werden automatisch deaktiviert/markiert, um Widersprüche zu vermeiden),
      3. **Gruppen & LDAP** (Checkbox-Listen für Custom- und LDAP-Gruppen mit je einem kompakten Inline-Select `Bearbeiter` / `Teamleitung` pro aktivierter Gruppe),
      4. **Effektiv zugewiesen** (Live-Vorschau mit Herkunfts-Badges `Direkt` / `Gruppe: …` sowie Funktions-Badges `.badge-primary`/`Teamleitung` vs. `.badge-neutral`/`Bearbeiter`).
  * `views/admin/ldap.php`: Zusätzliches Feld *„Funktion im Service-Center“* (`Bearbeiter` / `Teamleitung`) im Mapping-Formular (aktiv, sobald ein Ziel-Service-Center gewählt ist).
  * `views/admin/templates/form.php`, `views/tickets/show.php` (Ad-hoc-Genehmigung), `views/admin/change_templates/form.php`: Neue Genehmigerquelle *„Teamleitung des zuständigen Service-Centers“* (`service_center_lead`) im Workflow-Builder.
  * `views/admin/users.php`: Optionale kompakte Anzeige der SC-Zugehörigkeiten mit `Lead`-Kennzeichnung pro Benutzer.
* **Vanilla-ES6-Module (`public/assets/js/modules/`):**
  * `admin_service_routing.js`: Bindet zweite Instanz von `dual_list.js` für den Reiter *Teamleitung* ein, synchronisiert gegenseitige Exklusivität zwischen Teamlead- und Bearbeiter-Dual-List, steuert Gruppen-Rollen-Auswahl (`lead_custom_group_ids[]` / `lead_ldap_groups[]`) und aktualisiert die Live-Vorschau im Reiter *Effektiv zugewiesen*.
  * `dual_list.js`: Optionale Unterstützung für Status-Badges pro Eintrag (z. B. *„Keine Leitungsrechte in Rolle“* über CSS-Token ohne `#hex`).
* **Internationalisierung (`lang/{de,en}/`):**
  * Synchron gepflegte Sprachschlüssel in `lang/{de,en}/enums.php` (`service_center_member_role.*`, `workflow_approver_source.label.service_center_lead`), `lang/{de,en}/admin.php` (SC-Modal, Spalte, Hinweise, LDAP-Mapping), `lang/{de,en}/js.php` und `lang/{de,en}/errors.php` (100 % DE↔EN-Parität, informelle „Du“-Ansprache).

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Kein RBAC-Bypass / Principle of Least Privilege:** Die Zuweisung `member_role = 'lead'` in einem Service-Center verleiht **niemals** globale RBAC-Berechtigungen am Rollensystem vorbei. Jede geschützte Aktion prüft kumulativ (1) RBAC-Permission, (2) SC-Lead-Mandat und (3) `!Session::isReadOnlyRevisor()`.
- [x] **Striktes System-Admin-Privileg:** Ausschließlich `$user->isSystemAdmin()` (`role_slug === 'admin'`) umgeht das SC-Lead-Mandat; Custom-Rollen mit `base_role = 'admin'` werden fail-closed auf ihre expliziten `leadCenterIds` begrenzt.
- [x] **Fail-Closed bei fehlendem Mandat & Ausnahmefällen:** `ServiceCenterScopeService` liefert bei fehlender Zuordnung, ungültiger `userId` oder Datenbankfehler stets `[]` bzw. `false`. Ein globaler `teamlead` ohne zugewiesenes Lead-SC sieht keine fremden CSAT-, Queue-, Vorlagen- oder KPI-Daten.
- [x] **Vertrauliche Service-Center (`is_confidential = 1`):** Strenge Mandanten-Isolation bleibt über alle Listen, Suchen, Vorlagen, Status-Services, Berichte, Mail-Queues und Genehmigungen gewahrt. Ein IT-Teamlead erhält keinerlei Einsicht in ein vertrauliches HR-Center, sofern er dort nicht explizit berechtigt ist.
- [x] **Schutz vor unzulässigen Lead-Zuweisungen (WebGUI, LDAP & SCIM):** `ServiceCenterService`, `LdapSyncService` und `ScimProvisioningService` weisen `member_role = 'lead'` für Benutzer mit `isStaff() === false` oder `isReadOnly() === true` (insbesondere `requester`, `approver`, `revisor`) konsequent ab. Beim Entfernen einer LDAP-Lead-Gruppe wird das Mandat beim nächsten Sync/Login deterministisch entzogen.
- [x] **4-Augen-Prinzip & Selbstgenehmigungssperre (`F-042` / `F-070` / `F-079`):** Die Berechtigung `service_center.manage` bleibt über `/admin/roles/dual-control` optional 4AP-fähig; bei `WorkflowApproverSource::SERVICE_CENTER_LEAD` bleiben Selbstgenehmigungssperren (`decider !== requester`, `decider !== requestedBy`), Quoren und Stellvertreter-Prüfungen strikt aktiv.
- [x] **Multi-DBMS, GUI & CSP:** Keine Dialekt-Lock-ins in Migration `087` und Repository-Queries (eindeutige benannte PDO-Parameter); null Inline-Skripte/-Styles/`on*=` in Views, ausschließlich CSS-Tokens und `svg_icon()`.

---

## 8. Abnahmekriterien & Testfälle

- [x] **Strikte Architekturregeln:** `declare(strict_types=1);` in allen neuen/geänderten PHP-Dateien, typisierte `readonly class` DTOs, keine Superglobals außerhalb von Controllern, kein SQL in Models/Services.
- [x] **Multi-DBMS-Migration `087`:** Erfolgreiche, idempotente Ausführung sowie Bestandsdaten-Übernahme (bestehende `teamlead`-Nutzer → `member_role = 'lead'`) unter MySQL/MariaDB, PostgreSQL, MS SQL Server und SQLite-In-Memory-Tests.
- [x] **Atomares Audit-Logging:** Jede Änderung an SC-Teamleads (direkt, Gruppe oder LDAP-Mapping) erzeugt innerhalb derselben Transaktion einen vollständigen `audit_logs`-Eintrag mit Vorher-/Nachher-Werten.
- [x] **Kern-Testfälle (`tests/Unit/ServiceCenterScopedTeamleadGovernanceTest.php`):**
  1. **Gemischte SC-Rollen („Lead in IT, Agent in Orga“):** Nutzer mit globaler Rolle `teamlead`, `lead` in SC 1 und `agent` in SC 2 darf `sla.override`, `macro.manage`, `canned_response.manage`, `template.manage`, `service_status.manage`, `problem.close` und `major_incident.declare` auf SC 1 ausführen, wird aber auf SC 2 überall serverseitig mit `AuthorizationException` (HTTP 403) abgewiesen – während `ticket.work` und `ticket.assign` in beiden SCs funktionieren.
  2. **Fail-Closed ohne Lead-SC:** Globaler `teamlead` ohne `member_role = 'lead'` erhält leere Ergebnislisten (`[]`) in CSAT, Mail-Monitor und Reporting und wird bei allen SC-Leitungsaktionen abgewiesen.
  3. **Kein RBAC-Bypass für Agents:** Regulärer `agent` ohne `sla.override`/`macro.manage`, der im SC als `lead` eingetragen ist, wird bei geschützten Leitungsaktionen weiterhin abgewiesen.
  4. **Gruppen-Vorrang & LDAP-Sync:** Mitglied einer Custom- oder LDAP-Gruppe mit `member_role = 'lead'` wird effektiv als SC-Lead erkannt; nach Entzug der Gruppe erlischt das Mandat sofort; Revisoren/Requester werden als Lead abgewiesen.
  5. **SLA-Eskalation ohne Dummy-Adresse:** `SlaCalculatorService` adressiert bei unzugewiesenem Ticket und bei SLA-Bruch die aktiven SC-Leads des Ticket-Centers in deren jeweiliger `users.locale` unter Beachtung von `NotificationPreferenceService` und sendet niemals an `teamlead@serviceanker.local`.
  6. **Workflow-Genehmigung `service_center_lead`:** Notfall-Fast-Track, CAB-Stufe 1 und Ad-hoc-Genehmigung mit `WorkflowApproverSource::SERVICE_CENTER_LEAD` berechtigen ausschließlich aktive SC-Leads des Vorgangs-Centers (plus deren Stellvertreter), sperren Selbstgenehmigung und erscheinen korrekt im `ApprovalHubService`.
  7. **Vertrauliche Service-Center & Custom-Admin-Rollen:** Custom-Rolle mit `base_role = 'admin'` (`role_slug !== 'admin'`) unterliegt dem SC-Lead-Mandat; ein IT-Teamlead kann weder Vorlagen noch Daten eines vertraulichen HR-Centers einsehen oder verändern.
- [x] **Vollständige Synchronisation & Verifikation:** Aktualisierung von `docs/TECHNICAL_DOCUMENTATION.md`, `docs/PERMISSIONS.md`, `docs/ADMIN_MANUAL.md`, `docs/USER_MANUAL.md` (DE & EN, frei von `F-095`/internen IDs), `docs/roadmap.md`, `docs/FolderTree.md` und `CHANGELOG.md`, sowie fehlerfreier Durchlauf von `php bin/verify_docs.php` (`Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
