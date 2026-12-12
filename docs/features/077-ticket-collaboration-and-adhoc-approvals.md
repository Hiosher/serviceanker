# [F-077] Ticket-Kollaboration (Hinzuziehen & Zuarbeiten) und Ad-hoc-Genehmigungen (Personen, Gruppen, IRM & Quorum)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Incident Management, Service Request Management, Service Desk, Information Security Management
* **Verwandte Features:** F-002 (Multi-Service-Center ESM), F-014 (IRM), F-015 (DAG-Workflows), F-023 (Sticky Action Bar), F-038 (Benachrichtigungs-Präferenzen), F-039 (Erweiterte Genehmiger & Stellvertreter), F-041 (Modale Dialoge), F-051 (Deep-Link-Redirect), F-058 (Modulunabhängige Stellen), F-068 (Editierbare System-E-Mail-Vorlagen), F-074 (i18n), F-076 (Ticket-Übersicht Ergonomie), F-078 (Ticket-Detailansicht Ergonomie)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
In der operativen Ticket-Bearbeitung (Störungen/`INC#` und Serviceanfragen/`SRQ#`) stoßen das bisherige Zuweisungsmodell (genau ein Service-Center und ein Bearbeiter) sowie rein vorlagenbasierte Genehmigungen an zwei zentrale Grenzen:

1. **Bereichsübergreifende Zusammenarbeit ohne Kontrollverlust:** Bisher konnte ein Ticket nur vollständig per Service-Center-Transfer (`TicketTransferService`) abgegeben werden. Ist jedoch nur eine fachliche Zuarbeit, eine zweite Meinung oder eine Teilleistung durch andere Bearbeiter, Fachbereichs-Experten (auch ohne Staff-Rolle), Gruppen, IRM-Stellen oder ein weiteres Service-Center erforderlich, muss die Federführung beim ursprünglichen Service-Center verbleiben. Gleichzeitig benötigen die Hinzugezogenen gezielten Zugriff auf den Ticketverlauf inkl. interner Notizen und einen nachvollziehbaren Zuarbeits-Status.
2. **Flexible Freigaben zur Laufzeit (Ad-hoc-Genehmigungen):** Bisher lassen sich Genehmigungen (`ticket_approvals`) nur vorab im Vorlagen-Workflow-Designer konfigurieren (`F-015`/`F-039`). Stellt sich erst während der Bearbeitung eines Incidents oder Service Requests heraus, dass eine Kosten-, Sicherheits-, Fach- oder Vorgesetztenfreigabe (Person inkl. Stellvertreter, ServiceAnker-Gruppe, LDAP-Gruppe, IRM-Stelle oder direkter Vorgesetzter des Melders aus der IRM-Hierarchie – optional mit Mehr-Augen-Quorum) erforderlich ist, fehlte bislang ein revisionssicherer Ad-hoc-Mechanismus direkt aus dem Ticket heraus.

### User Stories
* **Als Ticket-Bearbeiter (Agent / Teamlead)** möchte ich während der Bearbeitung eines Incidents oder Service Requests beliebige aktive Benutzer (inkl. Fachbereichs-Experten), ServiceAnker-Gruppen, LDAP-Gruppen, IRM-Stellen oder andere Service-Center direkt als Zuarbeiter hinzuziehen können, ohne das Ticket aus meinem Service-Center verschieben zu müssen.
* **Als hinzugezogener Bearbeiter, Fachbereichs-Experte oder Mitglied eines hinzugezogenen Service-Centers** möchte ich hinzugezogene Tickets über einen eigenen Schnellfilter in meiner Ticket-Übersicht (`/tickets`) und über das Dashboard finden, den vollständigen Ticketverlauf inkl. interner Notizen einsehen, intern rückmelden (inkl. Anhängen) und meine Zuarbeit als erledigt markieren können.
* **Als Ticket-Bearbeiter (Agent / Teamlead)** möchte ich direkt in der Ticket-Bearbeitung eine oder mehrere Ad-hoc-Genehmigungen bei einer Person (inkl. optionalem Stellvertreter), einer ServiceAnker-Gruppe, einer LDAP-Gruppe, einer IRM-Stelle oder per Schnellauswahl beim direkten Vorgesetzten des Melders (aus der IRM-Hierarchie) einholen können – bei Gruppen/IRM-Stellen optional mit wählbarem Mehr-Augen-Quorum (z. B. 2 von N Stimmen) – und noch offene Anfragen bei Bedarf mit Begründung zurückziehen können.
* **Als Genehmiger (inkl. Stellvertreter, Gruppenmitglied oder IRM-Stelleninhaber)** möchte ich per E-Mail (mit Deep-Link), Dashboard-Kachel und Schnellfilter *„Offene Genehmigungen“* in `/tickets` sofort erkennen, wo meine Entscheidung gefragt ist, den gesamten Ticketverlauf inkl. interner Notizen prüfen und verbindlich genehmigen oder ablehnen können.
* **Als Melder (Requester)** möchte ich transparent am Ticket sehen, dass eine Genehmigung aussteht/entschieden wurde bzw. dass eine interne Zuarbeit läuft/abgeschlossen ist, ohne dabei interne Bearbeiter-Notizen oder interne Fragestellungen einzusehen.
* **Als Bearbeiter eines vertraulichen Service-Centers** möchte ich beim Hinzuziehen externer Stellen oder Einholen externer Genehmigungen explizit auf die Vertraulichkeitsgrenze hingewiesen werden und sicherstellen, dass der Sonderzugriff beim Entfernen/Stornieren sofort wieder erlischt und lückenlos im Audit-Trail dokumentiert wird.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden **zwei neue feingranulare Berechtigungen** eingeführt (analog zu `ticket.transfer_center` und `ticket.link_master`), die per Migration und Seeder standardmäßig den Rollen `agent`, `teamlead` und `admin` zugewiesen werden und sich für benutzerdefinierte Rollen individuell konfigurieren lassen:

* `ticket.collaborate`: Andere Benutzer, Gruppen, IRM-Stellen und Service-Center als Zuarbeiter zu einem Ticket hinzuziehen, Zuarbeiten als erledigt markieren und Beteiligungen entfernen.
* `ticket.approval.request`: Ad-hoc-Genehmigungen in der Ticket-Bearbeitung anfordern und noch offene Ad-hoc-Genehmigungen begründet stornieren.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Hinzuziehen, Zuarbeiten verwalten, Ad-hoc-Genehmigungen anfordern/stornieren, globale Einsicht; unterliegt dennoch der doppelten 4AP-Selbstgenehmigungssperre | `ticket.collaborate`, `ticket.approval.request` |
| **Teamlead** | Hinzuziehen, Zuarbeiten verwalten, Ad-hoc-Genehmigungen anfordern/stornieren für zugängliche Service-Center; Entscheiden zugewiesener Genehmigungen | `ticket.collaborate`, `ticket.approval.request` |
| **Agent** | Hinzuziehen, Zuarbeiten verwalten, Ad-hoc-Genehmigungen anfordern/stornieren für zugängliche Service-Center; Entscheiden zugewiesener Genehmigungen | `ticket.collaborate`, `ticket.approval.request` |
| **Approver** | Entscheiden zugewiesener Genehmigungen (direkt, Gruppe, IRM-Stelle, Stellvertreter) inkl. vollem Ticket-Einblick; Mitwirken als aktiv Hinzugezogener (intern kommentieren, Zuarbeit erledigen) | – |
| **Requester** | Transparente Melder-Ansicht auf eigene Tickets (Genehmigungsstatus + neutraler Zuarbeitshinweis ohne interne Notizen); bei gezielter Hinzuziehung oder Genehmigungszuweisung an **fremden** Tickets voller Lesezugriff inkl. interner Notizen sowie interne Rückmeldung bzw. Genehmigungsentscheidung | – |
| **Revisor** | Lesezugriff auf alle Tickets, Beteiligungen, Einzelstimmen und Audit-Logs; persönliche Genehmigungsentscheidungen (`POST /tickets/{id}/approvals/decide`) bleiben in `RevisorReadOnlyMiddleware` zulässig | – |

### Fachliche Rechte-Matrix am Ticket
* **Federführendes Service-Center:** Behält alleinige Hoheit über Ticket-Status, Bearbeiter-Zuweisung, Service-Center-Transfer, Prioritäts-/SLA-Übersteuerung, öffentliche Kundenantworten und ausgehende Kunden-E-Mails.
* **Aktiv Hinzugezogene (`status IN ('open', 'completed')`, solange nicht `removed`):** Erhalten einheitlich für Staff und Nicht-Staff Lesezugriff auf das gesamte Ticket inkl. interner Notizen und interner Anhänge, dürfen **interne** Kommentare und interne Anhänge erfassen sowie ihre Zuarbeit als erledigt markieren.
* **Berechtigte Ad-hoc-Genehmiger (direkt, Stellvertreter, Gruppenmitglied, IRM-Stelleninhaber; solange Anfrage nicht `cancelled`):** Erhalten Lesezugriff auf das gesamte Ticket inkl. interner Notizen und Anhänge sowie das Recht zur Stimmabgabe (`approved` / `rejected`). Ohne zusätzliche Staff-/Zuarbeiter-Rolle sind Statuswechsel, Zuweisung, Transfer und Kunden-E-Mails gesperrt.
* **Melder-Schutz (Anti-Leak):** Der ursprüngliche Melder (`ticket.requester_id`) darf niemals als interner Zuarbeiter hinzugezogen und niemals als Genehmiger für sein eigenes Ticket zugelassen werden.

---

## 3. Datenbank-Design & Migrationen

Neue synchronisierte Migration `074_add_ticket_collaboration_and_adhoc_approvals.sql` für alle vier Dialekt-Pfade:
* `database/migrations/074_add_ticket_collaboration_and_adhoc_approvals.sql`
* `database/migrations/mysql/074_add_ticket_collaboration_and_adhoc_approvals.sql`
* `database/migrations/pgsql/074_add_ticket_collaboration_and_adhoc_approvals.sql`
* `database/migrations/sqlsrv/074_add_ticket_collaboration_and_adhoc_approvals.sql` (strikt ohne Multiple-Cascade-Paths / Msg 1785: sekundäre Benutzer-/Referenz-FKs nutzen `ON DELETE NO ACTION`).

Die beiden neuen Tabellen `ticket_collaborations` und `ticket_approval_votes` werden zudem in der korrekten FK-Reihenfolge in `DatabaseMigrationService::TRANSFER_ORDER` aufgenommen.

```sql
-- 1. Neue Tabelle: ticket_collaborations (Hinzuziehen & Zuarbeiten am Ticket)
CREATE TABLE IF NOT EXISTS `ticket_collaborations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL,
    `target_type` VARCHAR(30) NOT NULL COMMENT 'user, custom_group, ldap_group, irm_position, service_center',
    `target_user_id` INT UNSIGNED NULL,
    `target_custom_group_id` INT UNSIGNED NULL,
    `target_ldap_group_name` VARCHAR(150) NULL,
    `target_position_id` INT UNSIGNED NULL,
    `target_service_center_id` INT UNSIGNED NULL,
    `request_note` TEXT NOT NULL COMMENT 'Interne Fragestellung / Zuarbeits-Auftrag (nicht für Melder sichtbar)',
    `status` VARCHAR(20) NOT NULL DEFAULT 'open' COMMENT 'open, completed, removed',
    `requested_by_user_id` INT UNSIGNED NOT NULL,
    `completed_by_user_id` INT UNSIGNED NULL,
    `completion_note` TEXT NULL COMMENT 'Interne Abschlussnotiz bei Erledigung',
    `completed_at` TIMESTAMP NULL DEFAULT NULL,
    `removed_by_user_id` INT UNSIGNED NULL,
    `removal_reason` TEXT NULL,
    `removed_at` TIMESTAMP NULL DEFAULT NULL,
    `confidential_acknowledged` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Bewusste Freigabe aus vertraulichem Service-Center bestätigt',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_tcollab_ticket_status` (`ticket_id`, `status`),
    INDEX `idx_tcollab_target_user` (`target_user_id`, `status`),
    INDEX `idx_tcollab_target_group` (`target_custom_group_id`, `status`),
    INDEX `idx_tcollab_target_pos` (`target_position_id`, `status`),
    INDEX `idx_tcollab_target_sc` (`target_service_center_id`, `status`),
    CONSTRAINT `fk_tcollab_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tcollab_target_user` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_tcollab_target_group` FOREIGN KEY (`target_custom_group_id`) REFERENCES `custom_groups` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_tcollab_target_pos` FOREIGN KEY (`target_position_id`) REFERENCES `org_positions` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_tcollab_target_sc` FOREIGN KEY (`target_service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_tcollab_req_by` FOREIGN KEY (`requested_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_tcollab_comp_by` FOREIGN KEY (`completed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_tcollab_rem_by` FOREIGN KEY (`removed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Erweiterung: ticket_approvals (Ad-hoc-Metadaten, Quorum, Stornierung, 4AP-Anforderer)
ALTER TABLE `ticket_approvals`
    ADD COLUMN `is_adhoc` TINYINT(1) NOT NULL DEFAULT 0 AFTER `step_number`,
    ADD COLUMN `title` VARCHAR(200) NULL AFTER `is_adhoc`,
    ADD COLUMN `request_reason` TEXT NULL COMMENT 'Interne/fachliche Begründung der Ad-hoc-Genehmigungsanfrage' AFTER `title`,
    ADD COLUMN `requested_by_user_id` INT UNSIGNED NULL AFTER `request_reason`,
    ADD COLUMN `required_approvals_count` SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER `ldap_group_name`,
    ADD COLUMN `cancelled_by_user_id` INT UNSIGNED NULL AFTER `decided_by_user_id`,
    ADD COLUMN `cancellation_reason` TEXT NULL AFTER `cancelled_by_user_id`,
    ADD COLUMN `cancelled_at` TIMESTAMP NULL DEFAULT NULL AFTER `cancellation_reason`,
    ADD COLUMN `confidential_acknowledged` TINYINT(1) NOT NULL DEFAULT 0 AFTER `cancelled_at`;

-- 3. Neue Tabelle: ticket_approval_votes (Einzelstimmenprotokoll für Quorum >= 1)
CREATE TABLE IF NOT EXISTS `ticket_approval_votes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `approval_id` INT UNSIGNED NOT NULL,
    `voter_user_id` INT UNSIGNED NOT NULL,
    `decision` VARCHAR(20) NOT NULL COMMENT 'approved, rejected',
    `comment` TEXT NULL,
    `is_deputy_decision` TINYINT(1) NOT NULL DEFAULT 0,
    `deputy_type` VARCHAR(50) NULL,
    `decided_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_ticket_approval_vote_user` (`approval_id`, `voter_user_id`),
    INDEX `idx_tav_approval` (`approval_id`),
    INDEX `idx_tav_voter` (`voter_user_id`),
    CONSTRAINT `fk_tav_approval` FOREIGN KEY (`approval_id`) REFERENCES `ticket_approvals` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tav_voter` FOREIGN KEY (`voter_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Neue RBAC-Berechtigungen & Standard-Rollenzuordnungen (agent, teamlead, admin)
INSERT INTO `permissions` (`slug`, `description`) VALUES
    ('ticket.collaborate', 'Andere Benutzer, Gruppen, IRM-Stellen und Service-Center als Zuarbeiter zu Tickets hinzuziehen'),
    ('ticket.approval.request', 'Ad-hoc-Genehmigungen in der Ticket-Bearbeitung einholen und stornieren');
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, typisierte DTOs statt Magic Arrays, reine Models ohne SQL):

* **Backed Enums (`App\Enums\*`):**
  * `TicketCollaborationTargetType` (neu): `USER = 'user'`, `CUSTOM_GROUP = 'custom_group'`, `LDAP_GROUP = 'ldap_group'`, `IRM_POSITION = 'irm_position'`, `SERVICE_CENTER = 'service_center'` (inkl. `label()`, `iconName()`, `badgeClass()` über `Translator::trans()`).
  * `TicketCollaborationStatus` (neu): `OPEN = 'open'`, `COMPLETED = 'completed'`, `REMOVED = 'removed'` (inkl. `label()`, `badgeClass()`, `grantsTicketAccess(): bool`).
  * `ApprovalStatus` (erweitert): Ergänzung um `CANCELLED = 'cancelled'` (`badge-neutral`).
  * `WorkflowApproverSource` (erweitert): Ergänzung um `IRM_SUPERVISOR = 'irm_supervisor'` (Schnellauswahl *„Vorgesetzter des Melders (aus IRM-Hierarchie)“*).
  * `NotificationEvent` (erweitert): `TICKET_COLLABORATOR_ADDED = 'ticket.collaborator_added'`, `TICKET_COLLABORATOR_COMPLETED = 'ticket.collaborator_completed'` (zusätzlich zur aktiven Anbindung der bestehenden `APPROVAL_REQUESTED` & `APPROVAL_DECIDED`).
  * `SystemEmailTemplate` (erweitert): `TICKET_COLLABORATOR_ADDED`, `TICKET_COLLABORATOR_COMPLETED`, `APPROVAL_REQUESTED`, `APPROVAL_DECIDED`.
* **Models (`App\Models\*`):**
  * `TicketCollaboration` (neu, `readonly class`): Vollständiges Domänenmodell inkl. aufgelöster Zielnamen, Status, Notizen, Akteuren und `confidentialAcknowledged`.
  * `TicketApprovalVote` (neu, `readonly class`): Einzelstimme (`id`, `approvalId`, `voterUserId`, `voterName`, `decision`, `comment`, `isDeputyDecision`, `deputyType`, `decidedAt`).
  * `TicketApproval` (erweitert): Neue Felder `isAdhoc`, `title`, `requestReason`, `requestedByUserId`, `requestedByName`, `requiredApprovalsCount`, `approvedVotesCount`, `votes`, `cancelledByUserId`, `cancelledByName`, `cancellationReason`, `cancelledAt`, `confidentialAcknowledged`.
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `AddTicketCollaborationDto`: `ticketId`, `targetType`, `targetUserId`, `targetCustomGroupId`, `targetLdapGroupName`, `targetPositionId`, `targetServiceCenterId`, `requestNote`, `actorUserId`, `confidentialAcknowledged`, `ipAddress`, `userAgent`.
  * `CompleteTicketCollaborationDto`: `ticketId`, `collaborationId`, `completionNote`, `actorUserId`, `ipAddress`, `userAgent`.
  * `RemoveTicketCollaborationDto`: `ticketId`, `collaborationId`, `removalReason`, `actorUserId`, `ipAddress`, `userAgent`.
  * `RequestAdhocApprovalDto`: `ticketId`, `title`, `requestReason`, `approverSource`, `approverUserId`, `deputyUserId`, `positionId`, `customGroupId`, `ldapGroupName`, `requiredApprovalsCount`, `actorUserId`, `confidentialAcknowledged`, `ipAddress`, `userAgent`.
  * `CancelAdhocApprovalDto`: `ticketId`, `approvalId`, `cancellationReason`, `actorUserId`, `ipAddress`, `userAgent`.
  * `TicketFilterDto` (erweitert): Neue Filter-Option `public ?string $involvementFilter = null` (`collaborations` = *„Hinzugezogen / Zuarbeiten“*, `pending_approvals` = *„Offene Genehmigungen“*) inkl. Unterstützung der Benutzer-Involvement-Abfrage.
* **Repositories (`App\Repositories\*`):**
  * `TicketCollaborationRepository` (neu): CRUD-Abfragen für `ticket_collaborations`, aktive Beteiligungsprüfung für einen Benutzer (`isUserActiveCollaboratorOnTicket`), Ermittlung aller Ticket-IDs mit aktiver Beteiligung eines Benutzers (`findTicketIdsForCollaboratorUser` über direkte Zuweisung, `custom_group_members`, `ldap_group_mappings`, `user_positions`, `service_center_users`/`service_center_groups`).
  * `CmdbRepository` (erweitert): Erweiterung von `insertApproval`, `findApprovalById`, `findApprovalsByTicketId`, `cancelApproval`, plus Methoden für `ticket_approval_votes` (`insertApprovalVote`, `findVotesByApprovalIds`, `hasUserVotedOnApproval`), Prüfung offener Genehmigungen (`hasPendingApprovalsForTicket`) sowie Ermittlung aller Ticket-IDs mit entscheidungsfähigen offenen Genehmigungen eines Benutzers inkl. Stellvertreter (`findTicketIdsWithPendingApprovalsForUser` / `isUserAuthorizedApproverForTicket`).
  * `TicketRepository` (erweitert): `findByFilter()` und `getSummaryStats()` binden hinzugezogene Tickets und Tickets mit offenen/aktiven Genehmigungen des Viewers strikt typsicher ein (ohne jemals andere fremde oder vertrauliche Tickets preiszugeben; Multi-DBMS-kompatibel ohne wiederholte benannte PDO-Parameter).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

* **Neue & Betroffene Services (`App\Services\*`):**
  * `TicketCollaborationService` (neu):
    * `addCollaboration(AddTicketCollaborationDto $dto): TicketCollaboration` – prüft Ticket-Zustand (nicht `closed`), `ticket.collaborate`-Berechtigung + Center-Zugehörigkeit, sperrt `targetUserId === $ticket->requesterId`, erzwingt bei `is_confidential = true` das gesetzte `confidentialAcknowledged` für externe Ziele, verhindert identische offene Dubletten, legt atomar Datensatz + internen Systemkommentar + Audit-Log an und feuert nach `commit()` das `TicketCollaborationAddedEvent`.
    * `completeCollaboration(CompleteTicketCollaborationDto $dto): TicketCollaboration` – zulässig für aktiv Hinzugezogene sowie berechtigte Bearbeiter des Haupt-Service-Centers; dokumentiert Abschlussnotiz, internen Verlaufseintrag, Audit-Log und feuert `TicketCollaborationCompletedEvent`.
    * `removeCollaboration(RemoveTicketCollaborationDto $dto): TicketCollaboration` – zulässig für berechtigte Bearbeiter des Haupt-Service-Centers (`ticket.collaborate`); setzt Status auf `removed`, entzieht damit sofort den Sonderzugriff, protokolliert Audit-Log.
    * `resolveRecipientUsers(TicketCollaboration $collab): list<User>` – löst Empfänger für E-Mail-Benachrichtigungen sauber auf (User, Custom-Group-Mitglieder, LDAP-gemappte Benutzer, aktive IRM-Stelleninhaber, Service-Center-Mitglieder).
  * `ApprovalWorkflowService` (erweitert):
    * `requestAdhocApproval(RequestAdhocApprovalDto $dto): TicketApproval` – zulässig für Incidents und Service Requests (sofern nicht `closed`), prüft `ticket.approval.request` + Center-Zugriff; löst bei `WorkflowApproverSource::IRM_SUPERVISOR` die übergeordnete Stelle/Person des Melders über `IrmRepository::findPrimaryPositionForUser()` / `supervisor_position_id` (bzw. `findSupervisorUserForUser()`) auf und validiert, dass ein Vorgesetzter vorhanden und nicht identisch mit Melder/Anforderer ist; prüft Quorum (`1` bei Einzelperson/Vorgesetztem, `1..N` bei Gruppen/IRM-Stellen gegen verfügbare berechtigte Entscheider); erzwingt bei `is_confidential = true` das `confidentialAcknowledged` für externe Genehmiger; speichert atomar `ticket_approvals` (`is_adhoc = 1`) + internen Hinweis + Audit-Log und feuert nach `commit()` das `ApprovalRequestedEvent`.
    * `cancelAdhocApproval(CancelAdhocApprovalDto $dto): TicketApproval` – storniert eine noch offene (`pending`) Ad-hoc-Genehmigung mit Pflichtbegründung (`ApprovalStatus::CANCELLED`), entzieht sofort den Sonderzugriff, protokolliert Audit-Log und benachrichtigt ggf. per Event.
    * `canUserDecideApproval(...)` (gehärtet): Erzwingt die **doppelte 4AP-Selbstgenehmigungssperre** (`$ticket->requesterId === $userId` ODER `$approval->requestedByUserId === $userId` -> immer `false`, auch für `admin`!), prüft zusätzlich, ob der Benutzer bereits eine Stimme in `ticket_approval_votes` abgegeben hat (keine Doppelabstimmung).
    * `decide(DecideApprovalDto $dto)` (erweitert für Quorum & Ad-hoc): Speichert Einzelstimme in `ticket_approval_votes` innerhalb derselben Transaktion; bei `REJECTED` (Veto-Prinzip) sofort `ticket_approvals.status = 'rejected'`; bei `APPROVED` Wechsel auf `'approved'` erst ab `approvedVotesCount >= requiredApprovalsCount` (sonst bleibt `status = 'pending'` mit aktuellem Stimmenstand); Ad-hoc-Ablehnungen rufen **kein** `handleStepFailure()` auf unabhängigen Vorlagen-DAG-Schritten auf; feuert nach `commit()` das neue `ApprovalDecidedEvent`.
    * `hasPendingApprovalsForTicket(int $ticketId): bool` – zentrale Prüfmethode für die Abschlusssperre.
  * `TicketService` (erweitert):
    * **Zugriffs- & Sichtbarkeits-Integration (`getTicketDetailsForUser`, `addComment`, `getAuthorizedAttachmentForDownload`):**
      * Prüft neben regulärem Center-Zugriff und Melder-Rolle nun auch `isActiveCollaborator` (`TicketCollaborationService`) und `hasActiveApprovalAccess` (`ApprovalWorkflowService`).
      * Gewährt aktiven Hinzugezogenen und aktiven Genehmigern vollen Lesezugriff inkl. interner Notizen und interner Anhänge (`$canSeeInternal = true`).
      * Erlaubt aktiven Hinzugezogenen in `addComment()` das Verfassen **interner** Kommentare inkl. interner Anhänge (öffentliche Kommentare und Statuswechsel bleiben für Nicht-Center-Mitglieder strikt gesperrt!).
    * **Harte Abschlusssperre (`changeStatus`):** Blockiert den Übergang nach `TicketStatus::RESOLVED` oder `TicketStatus::CLOSED` mit klarer `ValidationException`, solange noch eine offene Genehmigung (`status = 'pending'`) am Ticket besteht. Offene Zuarbeiten blockieren den Abschluss ausdrücklich **nicht**.
    * **Listen & Kennzahlen (`listTicketsForUser`, `getSummaryStatsForUser`):** Erweitert die Sichtbarkeit und neue Zähler für *„Hinzugezogen / Zuarbeiten“* (`open_collaborations`) und *„Offene Genehmigungen“* (`pending_approvals`) für Ticket-Liste und Dashboard.
  * `TicketTransferService`: Bestehende Hinzuziehungen und offene Ad-hoc-Genehmigungen bleiben bei einem Service-Center-Transfer erhalten.
* **Atomare Transaktionen & Audit-Log (`AuditLogRepository`):**
  * `ticket_collaboration` / `ticket_collaboration_added` (inkl. Ziel, `confidential_acknowledged`)
  * `ticket_collaboration` / `ticket_collaboration_completed`
  * `ticket_collaboration` / `ticket_collaboration_removed` (inkl. `removal_reason`)
  * `ticket_approval` / `ticket_adhoc_approval_requested` (inkl. Quelle, Quorum, `confidential_acknowledged`)
  * `ticket_approval` / `ticket_approval_vote_recorded` & `ticket_approval_decided` (inkl. Quorum-Stand, Stellvertreter-Info)
  * `ticket_approval` / `ticket_adhoc_approval_cancelled` (inkl. `cancellation_reason`)
* **Domain-Events (`EventDispatcher`) & Mail-Queue (`QueueNotificationMailListener`):**
  * `TicketCollaborationAddedEvent` -> E-Mail (`SystemEmailTemplate::TICKET_COLLABORATOR_ADDED`) an alle aufgelösten Ziel-Empfänger (unter Beachtung von `NotificationEvent::TICKET_COLLABORATOR_ADDED` und `LocaleContext::runWithLocale()`).
  * `TicketCollaborationCompletedEvent` -> E-Mail (`SystemEmailTemplate::TICKET_COLLABORATOR_COMPLETED`) an anfordernden Bearbeiter & zugewiesenen Agenten.
  * `ApprovalRequestedEvent` -> **Neu an `QueueNotificationMailListener` angebunden** (`SystemEmailTemplate::APPROVAL_REQUESTED`, `NotificationEvent::APPROVAL_REQUESTED`) an alle berechtigten Genehmiger inkl. expliziter und persönlicher Stellvertreter (mit Deep-Link `/tickets/{id}`).
  * `ApprovalDecidedEvent` (neu, inkl. Teil-Quorum-Fortschritt, Genehmigt, Abgelehnt, Storniert) -> E-Mail (`SystemEmailTemplate::APPROVAL_DECIDED`, `NotificationEvent::APPROVAL_DECIDED`) an anfordernden Bearbeiter & zugewiesenen Agenten.

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** und **GUI-Richtlinien (`docs/gui_guidelines.md`, F-023, F-041, F-074)**:

* **Web-Controller (`App\Controllers\TicketController`) & Routen (`app/Config/routes.php`):**
  * `POST /tickets/{id}/collaborations` (`can:ticket.collaborate`, `module:ticketing`) – Zuarbeiter (Person, Custom Group, LDAP-Gruppe, IRM-Stelle, Service-Center) hinzuziehen.
  * `POST /tickets/{id}/collaborations/{collaborationId}/complete` (`module:ticketing`, Service prüft aktive Zuarbeiter- oder Center-Berechtigung) – Zuarbeit als erledigt markieren.
  * `POST /tickets/{id}/collaborations/{collaborationId}/remove` (`can:ticket.collaborate`, `module:ticketing`) – Beteiligung entfernen & Sonderzugriff sofort widerrufen.
  * `POST /tickets/{id}/approvals/request` (`can:ticket.approval.request`, `module:ticketing`) – Ad-hoc-Genehmigung anfordern (inkl. Quelle, optionalem Stellvertreter, Quorum, Begründung).
  * `POST /tickets/{id}/approvals/{approvalId}/cancel` (`can:ticket.approval.request`, `module:ticketing`) – Offene Ad-hoc-Genehmigung mit Begründung stornieren.
  * `POST /tickets/{id}/approvals/decide` (bestehend, erweitert um Quorum & Einzelstimmenprotokoll).
  * `GET /tickets` (`TicketController::index`): Neue Schnellfilter/Ansichts-Tabs *„Hinzugezogen / Zuarbeiten“* (`involvement=collaborations`) und *„Offene Genehmigungen“* (`involvement=pending_approvals`) samt Kennzahlen-Badges in der Ticket-Tabelle.
  * `GET /` (`DashboardController::index`): Kompakte Handlungs-Kachel *„Offene Zuarbeiten & Genehmigungen“* (mit 1-Klick-Sprung in die jeweilige gefilterte Ticket-Liste, auch für Nicht-Staff / Approver / Stellvertreter).
* **Views (`views/tickets/show.php`, `views/tickets/index.php`, `views/dashboard/index.php`) & ES6-Module (`public/assets/js/modules/`):**
  * **Persönliches Handlungs-Banner oben im Ticket:** Erscheint unterhalb der sticky Live-Warnleiste (`.ticket-live-alerts-sticky`, F-078) für angemeldete Benutzer, die aktuell eine offene Zuarbeit oder entscheidbare Genehmigung (inkl. Stellvertretung) am Ticket haben, mit direktem Sprung/Abschluss-/Abstimmungs-Einstieg.
  * **1-Zeilen-Aktionsleiste & Drawer-Panels (`F-023` / `F-078`):** Integriert sich nahtlos in `.ticket-sticky-bar-secondary` mit zwei kompakten Drawer-Toggle-Buttons *„Hinzuziehen“* und *„Genehmigung“* (neben *„Zuweisen“*, *„Center wechseln“* und *„Makro“*) sowie den passenden Panels (`#drawer-panel-collaborate`, `#drawer-panel-approval`) in `#ticket-action-drawer` und `ticket_actions.js` (zusätzlich `+`-Schnellbuttons an den jeweiligen Karten).
  * **Dynamische Ziel-/Quellenauswahl (ohne Inline-JS):** Ein eigenes ES6-Modul unter `public/assets/js/modules/ticket_collaboration.js` schaltet die Ziel-Auswahlfelder je nach gewähltem Typ (`user`, `custom_group`, `ldap_group`, `irm_position`, `service_center`, `irm_supervisor`), zeigt bei `irm_supervisor` die vorermittelte Vorgesetzten-Stelle/Person des Melders an, blendet das Quorum-Feld bei Gruppen/IRM-Stellen ein und zeigt bei vertraulichen Service-Centern den Bestätigungs-Warnhinweis über `modal.js`.
  * **Haupt-Genehmigungsbereich:** Zeigt Vorlagen-Workflow-Genehmigungen und Ad-hoc-Genehmigungen einheitlich an (inkl. *„Ad-hoc“*-Badge, Quorum-Fortschritt `X / Y Stimmen`, Einzelstimmen-Verlauf, Abstimmungsformular für Berechtigte und Storno-Formular für Bearbeiter; für Melder transparent ohne interne Notizen).
  * **Mitlaufende Seitenleisten-Karte *„Beteiligte & Zuarbeiten“* (`.ticket-detail-sidebar`, F-078):** Einklappbare `<details class="card card-collapsible">`-Karte in der sticky rechten Seitenleiste (zwischen *Fristen*/*Teilaufgaben* und *Klassifizierung*) mit Zähler-Badge, Liste aller Beteiligten, Status-Badges und Aktionen; für Melder als neutraler Status-Hinweis (*„Interne Zuarbeit läuft / abgeschlossen“*) ohne interne Fragestellung.
  * **i18n (`F-074`):** Alle neuen UI-, Meldungs-, Enum-, E-Mail- und JS-Texte werden synchron mit 100 % Schlüssel- und Platzhalter-Parität in `lang/de/` und `lang/en/` gepflegt.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Keine `user_id = 1`- oder `ADMIN`-Fallbacks; neue Endpunkte strikt durch `AuthMiddleware`, CSRF-Prüfung und `can:ticket.collaborate` bzw. `can:ticket.approval.request` + Service-Center-Zugehörigkeit geschützt. Sonderzugriff gilt ausschließlich für aktive Beteiligungen (`status IN ('open', 'completed')`) bzw. nicht stornierte Genehmigungen des konkreten Tickets und erlischt bei Entfernen/Stornieren sofort.
- [x] **Vertrauliche Service-Center & 4AP:** Listen (`TicketRepository::findByFilter`), Statistiken (`getSummaryStats`) und Detailaufrufe gewähren externen Personen Zugriff nur auf exakt die Tickets mit expliziter Freigabe; bei `is_confidential = true` wird eine bewusste Bestätigung (`confidential_acknowledged = 1`) erzwungen und im Audit-Trail markiert. Doppelte 4AP-Selbstgenehmigungssperre blockiert sowohl `ticket.requester_id` als auch `requested_by_user_id` (auch für Administratoren); Melder dürfen niemals als interne Zuarbeiter hinzugezogen werden.
- [x] **SSRF, Secrets & Anti-Credential-Rebinding:** Nicht betroffen (keine neuen ausgehenden HTTP-Endpunkte oder Secrets; E-Mails laufen ausschließlich asynchron über die bestehende `mail_queue`).
- [x] **Uploads, Downloads & XSS:** Interne Anhänge von Hinzugezogenen durchlaufen vollständig den bestehenden `AttachmentService` (`finfo`-MIME, Endungs-Sperrliste, Größenlimit, `realpath()`-Containment + `Content-Security-Policy: sandbox`); null `<script>`/`<style>`/`on*=` in Views, konsequentes `e()`/`_e()`/`safe_href()`.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen, DTOs, Models, Enums, Repositories, Services und Controllern.
- [x] Synchronisierte Migration `074` für MySQL, PostgreSQL und MS SQL Server (ohne Msg 1785 Cascade-Konflikte) inkl. `DatabaseMigrationService::TRANSFER_ORDER`.
- [x] Automatisierte Unit- und Integrationstests unter `tests/` für:
  - Hinzuziehen aller 5 Ziel-Typen (`user`, `custom_group`, `ldap_group`, `irm_position`, `service_center`), Erledigen, Entfernen inkl. sofortigem Zugriffs-Entzug.
  - Vertraulichkeits-Bestätigungspflicht bei `is_confidential = true` und Sperre gegen Hinzuziehen des ursprünglichen Melders.
  - Vollständiger Lese- & interner Kommentarzugriff für Hinzugezogene (auch Nicht-Staff) bei strikter Sperre für Statuswechsel/Transfer/öffentliche Kundenkommentare.
  - Ad-hoc-Genehmigung für alle 5 Quellen (`user`, `custom_group`, `ldap_group`, `irm_position`, `irm_supervisor`), Quorum-Zählung (`1..N`), Veto bei Ablehnung, Verhinderung von Doppelabstimmungen, Stornierung mit Begründung und doppelte 4AP-Selbstgenehmigungssperre (Melder + Anforderer).
  - Harte Abschlusssperre (`resolved`/`closed`) bei offener Genehmigung vs. fehlende Abschlusssperre bei offener Zuarbeit.
  - Sichtbarkeits-Filter (`involvement=collaborations`, `involvement=pending_approvals`), Melder-Sichtbarkeit (transparent ohne interne Notizen) und E-Mail-Queue-Enqueueing (DE/EN, Stellvertreter).
- [x] Vollständige Aktualisierung von `docs/TECHNICAL_DOCUMENTATION.md`, `docs/PERMISSIONS.md`, `docs/USER_MANUAL.md` (+ `docs/user_manual/`, `docs/modules/user/`), `docs/ADMIN_MANUAL.md` (+ `docs/modules/admin/`), `docs/en/`, `docs/roadmap.md`, `docs/FolderTree.md` und `CHANGELOG.md`.
- [x] `php bin/verify_docs.php` (`[ERFOLG] Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
