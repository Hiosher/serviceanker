# [F-079] Härtung der Genehmigungsautorisierung (Strikte Zuweisung, Stellvertreter & 4AP-Sonderrecht `approval.override`)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Service Request Management, Change Enablement, Service Desk
* **Verwandte Features:** F-004 (Rollen- & Berechtigungsverwaltung), F-014 (IRM), F-018 (Change Management), F-039 (Erweiterte Genehmiger-Quellen & Stellvertreter), F-042 (Dynamische 4AP-Verwaltung), F-046 (Anwendungsbeschaffung), F-070 (4AP-Härtung), F-071 (Entkopplung Change Management), F-077 (Ad-hoc-Genehmigungen)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bisher gewährten alle vier Genehmigungs- und Prüfdomänen in ServiceAnker Administratoren (sowie teilweise weiteren Rollen wie `teamlead`, `procurement.manage` oder `procurement.gate.decide`) pauschale Entscheidungsbefugnisse auch über fremde, anderen Personen, Gruppen, Stellen oder Rollen zugewiesene Genehmigungen. Zudem fehlte bei Change-Listen und IRM-Rezertifizierungen die durchgängige Auflösung persönlicher Stellvertreter (`user_deputies`), und bei fehlendem IRM-Vorgesetzten bzw. CI-Business-Owner fiel die Zuweisung pauschal auf die Rolle `admin` zurück.

Nach dem **Principle of Least Privilege (PoLP)** und den Anforderungen an Funktionstrennung (SoD / ISO 27001 / BAIT / VAIT) dürfen ausschließlich die explizit zugewiesenen Genehmiger (Person, IRM-Stelle, Gruppe, Service-Center, Rolle) sowie aktive Stellvertreter eine Entscheidung treffen. Für begründete Ausnahmefälle (z. B. Notfall-Vertretung bei unerwartetem Ausfall ohne hinterlegten Stellvertreter) wird ein separates, dauerhaft 4-Augen-geschütztes Sonderrecht (`approval.override`) bereitgestellt.

### User Stories
* **Als Sicherheitsbeauftragter / Revisor** möchte ich, dass Administratoren sowie Prozess-/Teamleiter nicht mehr pauschal fremde Genehmigungen (Tickets/SRs/IRM-Anträge, Changes/CAB, Anwendungsbeschaffung-Gates, IRM-Rezertifizierungen) entscheiden können, damit Funktionstrennung und Zuweisungsintegrität technisch erzwungen werden.
* **Als Administrator** möchte ich im begründeten Notfall über das per 4-Augen-Prinzip verliehene Sonderrecht `approval.override` eine übergeordnete Freigabe mit Pflichtbegründung und revisionssicherer Kennzeichnung ausführen können, ohne dass meine persönlichen Genehmigungslisten mit fremden Vorgängen überflutet werden.
* **Als zugewiesener Genehmiger oder persönlicher Stellvertreter** möchte ich alle mir persönlich oder über eine IRM-Stelle zugewiesenen Genehmigungen (inkl. Changes und IRM-Rezertifizierungen) direkt entscheiden können, auch ohne globale Modul-Genehmigerrolle.

---

## 2. Rollen & Berechtigungen (RBAC)

Neue Berechtigung im Modul `approval`:

| Berechtigungs-Slug | Modul | Beschreibung | Standard-Rollen | 4AP / Strict |
| :--- | :--- | :--- | :--- | :--- |
| **`approval.override`** | `approval` | Übergeordnete Freigabe und Entscheidung fremder Genehmigungen, Prüf-Gates und Rezertifizierungen mit Pflichtbegründung (Vier-Augen-Prinzip) | *(Keine — explizite Vergabe per 4AP erforderlich)* | `STRICT_PERMISSIONS` + dauerhaft unentfernbar in `RoleService::DUAL_CONTROL_PERMISSIONS` (`requires_dual_control = 1`) |

| Rolle | Berechtigung / Sichtbarkeit | Wirkung |
| :--- | :--- | :--- |
| **Admin** | Kein automatischer Genehmigungs-Override mehr (auch nicht via Admin-Wildcard); `approval.override` standardmäßig nicht zugewiesen | Darf nur noch zugewiesene Genehmigungen (+ Vertretung) oder nach expliziter 4AP-Vergabe von `approval.override` mit Pflichtbegründung entscheiden. |
| **Teamlead** | Kein pauschaler Override mehr bei Changes oder Beschaffungs-Gates (`procurement.manage` behält Neuzuweisung/Steuerung) | Darf nur zugewiesene Stufen/Gates (+ Vertretung) entscheiden; IRM-Fallback bei fehlendem Vorgesetzten fällt auf `teamlead`. |
| **Approver** | Kein pauschaler Fallback mehr über beliebige Change-Rollenstufen | Darf nur explizit zugewiesene oder der eigenen Rolle zugewiesene Stufen/Gates (+ Vertretung) entscheiden; IRM-Fallback bei fehlendem CI-Business-Owner fällt auf `approver`. |
| **Agent / Requester** | Direktzuweisung & Stellvertretung (`user_deputies`) in allen 4 Bereichen inkl. Changes & IRM-Rezertifizierung | Kann zugewiesene Genehmigungen/Gates/Rezertifizierungen direkt entscheiden, ohne zusätzliche globale Modul-Genehmigerrechte. |
| **Revisor** | Read-Only-Invariante bleibt bestehen (inkl. bisheriger Mitarbeiter-Self-Service-/Ticket-Genehmigungen); sieht `is_override`-Kennzeichnung in UI und Audit-Log | Vollständige Revisions-Transparenz über Sonderrechts-Entscheidungen. |

---

## 3. Datenbank-Design & Migrationen

Neue Multi-DBMS-Migration **`075_harden_approval_authorization_and_override.sql`** (synchron unter `database/migrations/`, `mysql/`, `pgsql/` und `sqlsrv/`):
1. Neue Berechtigung `approval.override` im Modul `approval` mit `requires_dual_control = 1` (ohne Zuweisung an irgendeine Standardrolle in `role_permissions`).
2. Neue Spalte `is_override` (`TINYINT(1)` / `SMALLINT` / `TINYINT NOT NULL DEFAULT 0`) zur revisionssicheren Kennzeichnung von Sonderrechts-Entscheidungen in:
   * `ticket_approvals`
   * `ticket_approval_votes`
   * `change_approvals`
   * `app_procurement_gate_instances`
   * `app_procurement_gate_votes`
   * `irm_certification_items`

---

## 4. Domänen-Schicht (Enums, Models, DTOs, Repositories)

* **Core (`App\Core\Session`):** Aufnahme von `'approval.override'` in `Session::STRICT_PERMISSIONS` (keine Admin-Wildcard in `Session::hasPermission()` und `RbacMiddleware`).
* **Models (`App\Models\*`):** Ergänzung von `public bool $isOverride = false` in `TicketApproval`, `TicketApprovalVote`, `ChangeApproval`, `AppProcurementGateInstance`, `AppProcurementGateVote` und `IrmCertificationItem`.
* **DTOs (`App\DTOs\*`):**
  * `ProcurementAccessContextDto`: Neues Flag `public bool $hasApprovalOverridePermission = false`; Trennung von regulärer Gate-Zuständigkeit und `approval.override`.
  * `DecideApprovalDto`, `DecideChangeApprovalDto`, `SubmitGateDecisionDto`, `SubmitGateVoteDto`: Konsistente Übergabe der Akteursdaten ohne Vertrauen auf unvalidierte Session-Defaults.
* **Repositories (`App\Repositories\*`):**
  * `PermissionRepository`: Fallback in `findDualControlSlugs()` um `'approval.override'` ergänzt.
  * `CmdbRepository`: Persistenz und Hydration von `is_override` in `ticket_approvals` und `ticket_approval_votes`.
  * `ChangeWorkflowRepository`: `findPendingApprovalsForUser()` prüft persönliche Stellvertreter (`user_deputies`) portabel mit eindeutigen PDO-Parametern (ohne pauschales `$canApproveAny`); `decideApproval()` persistiert `is_override`.
  * `AppProcurementGateRepository`: Persistenz und Hydration von `is_override` in `app_procurement_gate_instances` und `app_procurement_gate_votes`.
  * `IrmRepository`: `findCampaignsForReviewer()` berücksichtigt aktive Stellvertreter (`user_deputies`) für `reviewer_id`; `decideCertificationItem()` und `regularizeCertificationItem()` persistieren `is_override`.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **`RoleService`:** Aufnahme von `'approval.override'` in `RoleService::DUAL_CONTROL_PERMISSIONS` (dauerhaft unentfernbare 4AP-Pflicht, kaskadierender Schutz privilegierter Rollen in `RoleService`, `UserService`, `LdapSyncService`, `ScimProvisioningService`, `OidcAuthService` etc.).
* **`ApprovalWorkflowService` (Tickets, SRs, Ad-hoc & IRM-Anträge):**
  * Entfernung des Admin-Overrides in `canUserDecideApproval()` / `matchesApprovalAudience()`.
  * Explizite Trennung: reguläre Berechtigung (`canUserDecideApprovalRegular` — nur Zuweisung + Stellvertreter bei Einzelpersonen/IRM-Stellen) vs. Sonderrecht (`canUserOverrideApproval` — DB-geprüftes `approval.override` + Sichtbarkeit/Vertraulichkeitsprüfung + Selbstgenehmigungssperre + Keine Doppelabstimmung im Quorum).
  * Listen/Zähler (`findTicketIdsWithPendingApprovalsForUser`) nutzen ausschließlich reguläre Zuweisungen + Stellvertretungen.
  * Bei Entscheidung rein per Override: Pflichtbegründung (`comment` darf nicht leer sein), `is_override = true`, `$isDeputyDecision = false`, `$deputyType = null`, Quorum-Stimme zählt als 1 Stimme, Audit-Log protokolliert `is_override: true` & `decision_mode: 'override'`.
* **`ChangeWorkflowService` (Changes & CAB):**
  * Entfernung der pauschalen `admin`/`teamlead`-Overrides und des pauschalen `approver`-Fallbacks.
  * Reguläre Berechtigung ausschließlich über `approverId`, `deputyUserId`, aktive `user_deputies` (für `approverId`) oder exakte `approverRole` (bei `approverId === null`).
  * Sonderrecht über DB-geprüftes `approval.override` (mit Selbstgenehmigungssperre, Vertraulichkeitssperre & Pflichtbegründung); Audit-Log protokolliert `is_override` & `decision_mode`.
* **`AppProcurementAccessService` & `AppProcurementService` (Anwendungsbeschaffung / Prüf-Gates):**
  * `isAuthorizedForGate()` entfernt den pauschalen `isAdmin`- und `hasManagePermission`-Override und prüft strikt gegen Gate-Zuweisung (`user`, `requester`, `role`, `service_center`, `position` inkl. aktiver `user_deputies` für Einzelpersonen & IRM-Stellen).
  * Neue Methode `canOverrideGate()` prüft explizites `approval.override` (unter Beachtung vertraulicher Service-Center und Akten-Sichtbarkeit).
  * `buildGateAccessSqlClause()` entfernt `if ($ctx->isAdmin) { return '1 = 1'; }`, sodass „Meine offenen Prüf-Gates“ auch für Admins nur echte Zuweisungen zeigt.
  * `submitGateDecision()` und `submitGateVote()` prüfen die Autorisierung zentral im Service-Layer (Fail-Closed!), erzwingen bei reinem Override eine Pflichtbegründung (auch bei Genehmigung), respektieren Quoren als Einzelstimme und Selbstgenehmigungssperre, und protokollieren `is_override` in DB & Audit-Log.
* **`IrmService` (IRM-Anträge & Rezertifizierungen):**
  * IRM-Antrags-Fallback: `teamlead` bei fehlendem Vorgesetzten, `approver` bei fehlendem CI-Business-Owner (statt `admin`).
  * `assertCanActAsReviewer()` / `resolveReviewerAuthorization()`: Prüft `campaign->reviewerId`, aktive `user_deputies` des Reviewers sowie (als Override mit Pflichtbegründung) DB-geprüftes `approval.override`; entfernt `isSystemAdmin()` und das obsolete `irm.audit.manage`; erzwingt Selbst-Rezertifizierungssperre (`subjectUserId === actorUserId`) auch bei Override und protokolliert `is_override` in DB & Audit-Log.

---

## 6. Controller, Views & API-Endpunkte

* **Routen (`app/Config/routes.php`):**
  * `POST /changes/{id}/approvals/decide`: Umstellung von `can:change.approve,change.approve_emergency,change.manage` auf `[AuthMiddleware::class, 'module:change_management']`.
  * `GET /irm/certification`, `GET /irm/certification/{id}`, `POST /irm/certification/{id}/decide`, `POST /irm/certification/{id}/regularize`: Zugänglich für zugewiesene Reviewer, deren aktive Stellvertreter sowie Inhaber von `approval.override` (zentrale Prüfung im Controller/Service).
* **Controller:** `TicketController`, `ChangeController`, `OrderController`, `AppProcurementController`, `AppProcurementApiController`, `Irm\CertificationController`, `NavigationService`.
* **Views & i18n (`lang/{de,en}/`):**
  * Deutliche Kennzeichnung von Override-Aktionen im Entscheidungsformular (Hinweisbanner + Pflicht-Begründungsfeld) sowie Badge *„Übergeordnete Freigabe (Sonderrecht)“* in der Historie von `views/tickets/show.php`, `views/changes/show.php`, `views/procurement/show.php` und `views/irm/certification_show.php`.
  * Einhaltung sämtlicher GUI-Richtlinien (`docs/gui_guidelines.md`) und 100 %-DE↔EN-Schlüsselparität.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

- [x] **Fail-Closed Auth & RBAC:** `approval.override` in `Session::STRICT_PERMISSIONS` und `RoleService::DUAL_CONTROL_PERMISSIONS`; DB-basierte Autorisierungsprüfung direkt im Service-Layer ohne `admin`-Wildcard.
- [x] **Vertrauliche Service-Center & 4AP:** Selbstgenehmigungssperre, Mehr-Augen-Quorum und Vertraulichkeits-Isolation vertraulicher Service-Center bleiben auch für `approval.override` ausnahmslos bestehen.
- [x] **Revisionssicherheit:** Pflichtbegründung bei Override-Entscheidungen sowie atomare Protokollierung (`is_override = true`) in DB-Datensätzen und `audit_logs`.
- [x] **Multi-DBMS-Portabilität:** Synchrone Migration `075` für MySQL/MariaDB, PostgreSQL und SQL Server sowie eindeutige PDO-Parameternamen in allen SQL-Abfragen.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen geänderten/neuen PHP-Dateien.
- [x] Multi-DBMS-Migration `075` (MySQL, `mysql/`, `pgsql/`, `sqlsrv/`) & `DatabaseSeeder` synchron gepflegt.
- [x] Keine pauschalen Genehmigungs-Overrides für `admin`, `teamlead`, `procurement.manage` oder `procurement.gate.decide` mehr in allen 4 Bereichen.
- [x] `approval.override` ist keiner Rolle ab Werk zugewiesen, blockiert durch `STRICT_PERMISSIONS`, unentfernbar 4AP-pflichtig, erzwingt Pflichtbegründung, schützt Selbstgenehmigungssperre, Vertraulichkeit und Mehr-Augen-Quorum.
- [x] Persönliche Listen & Zähler zeigen auch mit `approval.override` ausschließlich reguläre Zuweisungen + Stellvertretungen.
- [x] Dedizierte Unit-Test-Suite `tests/Unit/ApprovalAuthorizationHardeningTest.php` sowie `php bin/verify_docs.php && php bin/test.php` vollständig bestanden.
