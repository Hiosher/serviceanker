# [F-039] Erweiterte Genehmiger-Quellen (IRM-Stellen, ServiceAnker-Gruppen, LDAP-Gruppen) & Stellvertreter-Regelung für Freigaben

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Request Management, Change Enablement, Information Security Management, Service Desk
* **Verwandte Features:** F-001 (Ticket-Vorlagen), F-003 (LDAP-Integration), F-014 (Identity & Rights Management IRM), F-015 (Dynamische Vorlagen & DAG-Workflows), F-018 (Enterprise Change Management)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bisher konnten in Genehmigungsschritten von Service Requests und Changes im Workflow-Builder vorrangig RBAC-Rollen (z. B. `approver`, `teamlead`), der CI-Dataowner aus der CMDB oder eine feste Benutzer-ID als Genehmiger hinterlegt werden. In gewachsenen Unternehmens- und ITIL-Strukturen sind Genehmigungsbefugnisse jedoch häufig an **organisatorische Stellen im Identity & Rights Management (IRM)**, an **interne Berechtigungsgruppen (Custom Groups)** oder an **zentral verwaltete Verzeichnisdienst-Gruppen (LDAP/Active Directory)** gebunden.

Zusätzlich fehlte ein revisionssicherer **Stellvertreter-Mechanismus (Deputies)**: Fällt ein namentlich benannter Genehmiger durch Urlaub, Krankheit oder Abwesenheit aus, konnten Genehmigungen nur durch System-Administratoren freigegeben werden. Es bestand keine Möglichkeit, im Workflow-Schritt explizit einen Stellvertreter zu hinterlegen oder persönliche Stellvertretungen im Benutzerprofil zu pflegen, die im Audit-Trail transparent festhalten, wer in Vertretung für wen gehandelt hat.

### User Stories
* **Als Administrator oder Vorlagen-Designer** möchte ich in Genehmigungsschritten direkt IRM-Stellen, ServiceAnker-Gruppen oder LDAP-Gruppen sowie bei festen Benutzern explizite Stellvertreter auswählen können, damit Genehmigungen exakt den organisatorischen Verantwortlichkeiten entsprechen.
* **Als Genehmiger** möchte ich in meinem Benutzerprofil Stellvertreter für Abwesenheiten hinterlegen können, damit anstehende Freigaben unterbrechungsfrei durch berechtigte Kollegen entschieden werden können.
* **Als Stellvertreter** möchte ich Freigaben für den von mir vertretenen Genehmiger prüfen und entscheiden können, wobei im Vorgangsverlauf und Audit-Log transparent vermerkt wird, dass ich in Stellvertretung gehandelt habe.
* **Als Revisor / Auditor** möchte ich lückenlos nachvollziehen können, wer eine Freigabe ursprünglich hätte erteilen sollen und welcher Benutzer sie tatsächlich in welcher Eigenschaft (Inhaber, Stellvertreter, Gruppenmitglied, Stelleninhaber) freigegeben oder abgelehnt hat.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue / Betroffene Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Konfiguration von Genehmigern im Vorlagen-Editor, Pflege globaler Stellvertreter, Notfall-Freigaben | `template.manage`, `approval.decide`, `user.deputies.manage` |
| **Approver** | Einsicht in zugewiesene Freigaben (inkl. Vertretungen), Erteilen/Ablehnen von Genehmigungen, Pflege eigener Stellvertreter | `approval.decide`, `profile.deputies.manage` |
| **Teamlead** | Genehmigung fachlicher Schritte, Einsicht und Pflege von Stellvertretern | `approval.decide`, `profile.deputies.manage` |
| **Agent / Staff** | Einsicht in Workflow-Schritte und Genehmigungsstatus | `ticket.view`, `profile.deputies.manage` |
| **Requester** | Transparente Einsicht in Genehmigungsschritte (sofern im Schritt als meldersichtbar konfiguriert) | `ticket.view` |
| **Revisor** | Revisionssicherer Lesezugriff auf Genehmigungen, Stellvertreter-Verhältnisse und lückenlose Audit-Logs | `audit.view`, `ticket.view` |

---

## 3. Datenbank-Design & Migrationen

Neue SQL-Migration: `database/migrations/047_extend_approvals_with_positions_groups_and_deputies.sql` (sowie Pendants für `mysql/`, `pgsql/` und `sqlsrv/`).

### 1. Erweiterung der Tabelle `ticket_approvals`
* `approver_source` VARCHAR(30) NOT NULL DEFAULT 'role' (Werte: `role`, `ci_owner`, `user`, `irm_position`, `custom_group`, `ldap_group`)
* `deputy_user_id` INT UNSIGNED NULL (FK `users.id` ON DELETE SET NULL)
* `decided_by_user_id` INT UNSIGNED NULL (FK `users.id` ON DELETE SET NULL)
* `position_id` INT UNSIGNED NULL (FK `org_positions.id` ON DELETE SET NULL)
* `custom_group_id` INT UNSIGNED NULL (FK `custom_groups.id` ON DELETE SET NULL)
* `ldap_group_name` VARCHAR(150) NULL

### 2. Neue Tabelle `user_deputies` (Benutzer-Stellvertreter)
* `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY
* `user_id` INT UNSIGNED NOT NULL (Vertretener Benutzer, FK `users.id` ON DELETE CASCADE)
* `deputy_user_id` INT UNSIGNED NOT NULL (Stellvertreter, FK `users.id` ON DELETE CASCADE)
* `valid_from` DATE NULL
* `valid_until` DATE NULL
* `is_active` TINYINT(1) NOT NULL DEFAULT 1
* `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
* `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
* UNIQUE (`user_id`, `deputy_user_id`)

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Backed Enums (`App\Enums\*`):**
  * `WorkflowApproverSource`: Erweitert um `IRM_POSITION = 'irm_position'`, `CUSTOM_GROUP = 'custom_group'`, `LDAP_GROUP = 'ldap_group'`.
* **Models (`App\Models\*`):**
  * `TicketApproval`: Erweiterte Attribute `approverSource`, `deputyUserId`, `deputyName`, `decidedByUserId`, `decidedByName`, `positionId`, `positionName`, `customGroupId`, `customGroupName`, `ldapGroupName`.
  * `UserDeputy`: Reines Datenmodell für Stellvertreter-Beziehungen (`id`, `userId`, `userName`, `deputyUserId`, `deputyName`, `validFrom`, `validUntil`, `isActive`, `createdAt`, `updatedAt`).
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `WorkflowStepDefinitionDto`: Erweitert um `positionId`, `customGroupId`, `ldapGroupName`, `deputyUserId`.
  * `SaveUserDeputyDto`: Für die Anlage und Aktualisierung von Stellvertretungen.
* **Repositories (`App\Repositories\*`):**
  * `UserDeputyRepository`: Kapselt DB-Operationen für `user_deputies` inkl. aktiver Gültigkeitsprüfung (`isDeputyFor(principalUserId, deputyUserId, date)`).
  * `CmdbRepository`: Erweiterung von `insertApproval` und `findApprovalsByTicketId` zur Befüllung und Abfrage der erweiterten Attribute.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **`ApprovalWorkflowService`:**
  * Erweiterung von `activateStep` zur Auswertung von `irm_position`, `custom_group`, `ldap_group` und `deputy_user_id`.
  * Neue Methode `canUserDecideApproval(TicketApproval $approval, int $userId, string $userRoleSlug): bool` zur einheitlichen Autorisierungsprüfung im Backend und Frontend.
  * In `decide`: Revisionssichere Protokollierung des tatsächlichen Akteurs (`decided_by_user_id`), Erkennung von Stellvertreter-Entscheidungen und detaillierter Audit-Log-Eintrag (`is_deputy_decision = true/false`).
* **`UserDeputyService`:**
  * Verwaltung von Stellvertretern mit Audit-Trail (`user_deputy_created`, `user_deputy_deleted`, `user_deputy_toggled`).
  * Schutz vor Selbstvertretung (`userId === deputyUserId`).

---

## 6. Controller, Views & GUI

* **Web-Controller & Routen:**
  * `GET /profile/deputies` (`ProfileDeputyController::index`)
  * `POST /profile/deputies` (`ProfileDeputyController::store`)
  * `POST /profile/deputies/{id}/toggle` (`ProfileDeputyController::toggle`)
  * `POST /profile/deputies/{id}/delete` (`ProfileDeputyController::delete`)
* **Views:**
  * `views/profile/deputies.php`: Verwaltung eigener Stellvertreter und Übersicht bestehender Stellvertretungen.
  * `views/profile/index.php`: Verlinkungskarte für Genehmigungs-Stellvertretungen.
  * `views/admin/templates/form.php`: Erweiterung der Schritt-Konfiguration um IRM-Stellen, ServiceAnker-Gruppen, LDAP-Gruppen und Stellvertreter-Auswahl.
  * `views/tickets/show.php`: Erweiterte Anzeige von Genehmigern, Stellvertretern und Stellvertreter-Entscheidungsnotizen.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen.
- [x] Zuweisung von Genehmigungsschritten an IRM-Stellen, ServiceAnker-Gruppen, LDAP-Gruppen und feste Benutzer.
- [x] Stellvertreter-Zuweisung direkt im Vorlagen-Workflow sowie profilbasiert über `user_deputies`.
- [x] Vollständige Validierung in `ApprovalWorkflowService::canUserDecideApproval`.
- [x] Transparenter Vermerk im Audit-Log und in der UI bei Stellvertreter-Entscheidungen.
- [x] Automatisierte Unit- und Integrationstests erfolgreich (`tests/Unit/ExtendedApprovalsAndDeputiesTest.php`).
- [x] `php bin/verify_docs.php` besteht ohne Fehler.
