# [F-015] Dynamische Ticket-Vorlagen: Feldabhängigkeiten, CMDB-Integration & Bedingte Workflows

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Request Management, Service Desk, Change Enablement, Service Configuration Management (CMDB)
* **Verwandte Features:** F-001 (Ticket-Vorlagen), F-004 (Rollen & Genehmigungen), F-010 (Asset Tracking & CMDB)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Aktuell sind Zusatzfelder in Ticket-Vorlagen (`service_catalog_items.form_schema`) statisch: Alle definierten Felder werden unabhängig voneinander dargestellt, Daten müssen manuell eingegeben werden und Genehmigungen basieren auf einem starren Schalter (`requires_approval = true/false`) mit festen Standardrollen.

Für moderne IT- und Enterprise-Service-Prozesse (z. B. Software-Zugriffsberechtigungen, Hardware-Bestellungen, SAP-Rollen) werden drei wesentliche Fähigkeiten benötigt:
1. **Feld-Abhängigkeiten (Conditional Logic):** Bestimmte Felder sollen nur sichtbar und verpflichtend sein, wenn in übergeordneten Feldern spezifische Werte gewählt wurden (z. B. "Begründung für Adminrechte" nur wenn Umfang = "Adminrechte").
2. **CMDB-Integration & Auto-Fill:** Auswahl von Configuration Items (z. B. Software-Anwendungen) direkt aus der CMDB sowie automatische Übernahme von CI-Stammdaten (z. B. der hinterlegte Dataowner) in abhängige Formularfelder.
3. **Komplexe & bedingte Genehmigungsworkflows:** Flexible Genehmigungsketten in Abhängigkeit der Formulardaten (z. B. Freigabe durch den Dataowner der gewählten Software). Ist der Ticketersteller selbst der Dataowner, wird der Schritt automatisch freigegeben und transparent im Verlauf als Auto-Approval protokolliert.

### User Stories
* **Als Melder (Requester)** möchte ich ein dynamisches Formular ausfüllen, das nur relevante Folgefelder anzeigt und CMDB-Daten (z. B. Dataowner) automatisch ergänzt, damit ich Anfragen schnell und fehlerfrei einreichen kann.
* **Als Dataowner / Genehmiger** möchte ich nur dann für Freigaben herangezogen werden, wenn meine Anwendung betroffen ist und ich das Ticket nicht selbst eingereicht habe.
* **Als Administrator** möchte ich im Vorlagen-Editor Zusatzfelder mit Abhängigkeiten definieren und mehrstufige Genehmigungsworkflows per Regelwerk festlegen können.
* **Als Revisor / Auditor** möchte ich in der Tickethistorie exakt nachvollziehen können, welche Freigabeschritte durchlaufen wurden und warum ein Schritt ggf. automatisch genehmigt wurde (Auto-Approval-Bypass mit Begründung).

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Relevante Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Konfiguration der Vorlagen, Abhängigkeiten & Workflow-Regeln | `catalog.manage`, `cmdb.view` |
| **Requester** | Formulare nutzen, dynamische CMDB-Optionen via Dropdown abrufen | `ticket.create` |
| **Approver / Dataowner** | Benachrichtigung & Freigabeentscheidung für zugewiesene Schritte | `approval.decide` |
| **Agent / Teamlead** | Einsicht in verknüpfte CIs und Status der Workflow-Schritte | `ticket.work`, `ticket.view.all` |
| **Revisor** | Lückenloser Prüfpfad über alle Workflow-Schritte & Auto-Approvals | `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Geplante Migration: `database/migrations/020_extend_catalog_templates_and_workflows.sql`

```sql
-- ----------------------------------------------------------------------------
-- Migration 020: Erweiterung von service_catalog_items um flexible Workflows
-- ----------------------------------------------------------------------------

-- 1. Spalte für flexible Workflow-Definitionen (Mehrstufige Genehmigungsketten & Regeln)
SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'service_catalog_items' AND column_name = 'workflow_definition'
);
SET @sql = IF(@col_exists = 0,
    'ALTER TABLE `service_catalog_items` ADD COLUMN `workflow_definition` JSON NULL COMMENT \'Konfigurierbare Workflow- & Genehmigungsschritte (JSON)\' AFTER `form_schema`',
    'SELECT "Column workflow_definition already exists"'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
```

> **Hinweis zur Verknüpfung:** Die Tabelle `ticket_asset_links` (aus Migration 004) existiert bereits und wird genutzt, um bei Ticketerstellung das gewählte CMDB-CI unmittelbar und atomar mit dem Ticket zu verknüpfen.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

### Backed Enums (`App\Enums\*`)
* **`CustomFieldType`** (Erweiterung):
  * `CMDB_CI = 'cmdb_ci'` (Auswahlfeld gespeist aus CMDB CIs, z. B. Software)
  * `CMDB_ATTRIBUTE = 'cmdb_attribute'` (Schreibgeschütztes oder abgeleitetes Feld gekoppelt an ein CI-Feld)
* **`WorkflowApproverSource: string`** (Neu):
  * `ROLE = 'role'` (Statische Rolle, z. B. `approver`, `teamlead`, `cab`)
  * `CI_OWNER = 'ci_owner'` (Dynamischer Dataowner/Verantwortlicher des gewählten CMDB-CIs)
  * `USER = 'user'` (Fester Benutzer)
* **`WorkflowConditionOperator: string`** (Neu):
  * `EQUALS = 'equals'`
  * `NOT_EQUALS = 'not_equals'`
  * `IN = 'in'`
  * `IS_NOT_EMPTY = 'is_not_empty'`

### DTOs & Models
* **`CustomFieldDefinitionDto`** (Erweiterung):
  * `public ?array $dependsOn = null` (`['field' => string, 'operator' => string, 'value' => mixed]`)
  * `public ?string $ciType = null` (Filter für `cmdb_ci`, z. B. `software`)
  * `public ?string $sourceField = null` (Referenz-Feld-Key für `cmdb_attribute`)
  * `public ?string $ciAttribute = null` (Zu übernehmendes CI-Attribut, z. B. `owner_name`, `owner_id`)
  * `public bool $readOnly = false`
* **`WorkflowStepDefinitionDto`** (Neu, `readonly class`):
  * `int $stepNumber`
  * `string $name`
  * `WorkflowApproverSource $approverSource`
  * `?string $roleSlug`
  * `?string $sourceCiField`
  * `bool $autoApproveIfRequester`
  * `?array $condition` (`['field' => string, 'operator' => string, 'value' => mixed]`)
* **`ServiceCatalogItem`** (Erweiterung):
  * `public ?array $workflowDefinition = null`
  * Helper: `getWorkflowSteps(): list<WorkflowStepDefinitionDto>`

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit

### 1. `ServiceCatalogValidator` (Bedingte Validierung)
* Vor der Pflichtfeldprüfung (`required`) prüft der Validator, ob das Feld gemäß `depends_on` aktiv ist.
* **Bedingungsprüfung:**
  * Ist die Bedingung nicht erfüllt, wird das Feld ignoriert (selbst wenn es als `required` definiert ist).
  * Nicht aktive Felder werden im Normalisierungs-Schritt bereinigt, um keine Phantom-Werte zu persistieren.

### 2. `TicketService::createServiceRequest` (CMDB-Verknüpfung)
* Erkennt Felder vom Typ `cmdb_ci` im übergebenen Formular.
* Verknüpft das Ticket innerhalb derselben DB-Transaktion via `CmdbRepository::linkTicketToAsset($ticketId, $ciId, 'affected')`.

### 3. `ApprovalWorkflowService::initializeApprovalsForTicket` (Workflow-Engine)
* Liest die `workflow_definition` der Vorlage aus.
* Pro Schritt:
  1. **Bedingungsprüfung (`condition`):** Trifft die Schritt-Bedingung auf Basis der übermittelten `custom_fields` zu? Wenn nein -> Schritt überspringen.
  2. **Genehmiger-Ermittlung:**
     * Bei `ci_owner`: Ermittelt den `owner_id` des im Formular gewählten CIs.
     * Bei `role`: Setzt `role_slug` (z. B. `approver`).
  3. **Auto-Approval-Prüfung:**
     * Wenn `auto_approve_if_requester === true` UND `ticket.requester_id === approver_id`:
       * Datensatz in `ticket_approvals` wird angelegt mit Status `approved`, aktuellem UTC-Zeitstempel und Kommentar:  
         *„Automatisch genehmigt: Ticketersteller ist verantwortlicher Dataowner.“*
       * Audit-Log-Eintrag: `ticket_approval_auto_approved`.
     * Andernfalls:
       * Status `pending` (reguläre Freigabe erforderlich), Auslösen von `ApprovalRequestedEvent`.

---

## 6. Controller, Views & API-Endpunkte

### API-Endpunkte
* `GET /api/cmdb/options?type={software|server|...}`
  * Liefert schlanke Liste aller aktiven CIs (`id`, `ci_number`, `name`, `asset_tag`).
* `GET /api/cmdb/{id}/attributes`
  * Liefert Details für Auto-Fill (`id`, `name`, `owner_id`, `owner_name`, `location`, `ip_address`).

### Frontend-Logik (Vanilla JS)
* **Reaktivität in `create_request.php`:**
  * Daten-Attribute an Formularfeldern: `data-depends-field`, `data-depends-operator`, `data-depends-value`.
  * Event-Listener auf Quellfeldern: Sichtbarkeit umschalten (`display: none` / `block`), `disabled`- und `required`-Attribute toggeln.
* **CMDB-Auto-Fill:**
  * Bei Auswahl eines CIs: Asynchroner Aufruf von `/api/cmdb/{id}/attributes`.
  * Automatisches Befüllen aller angebundenen Felder (z. B. Dataowner-Anzeige und verdecktes `dataowner_id`-Input).

### Admin-UI (`views/admin/templates/form.php`)
* **Feld-Editor:**
  * Checkbox "Hängt von anderem Feld ab" mit Auswahl des Eltern-Feldes, Vergleichs-Operator und Vergleichswert.
  * Feldtyp "CMDB-Element (Auswahl)" mit CI-Typ-Filter.
  * Feldtyp "CMDB-Attribut" mit Zuweisung zum übergeordneten CI-Feld.
* **Workflow-Editor:**
  * Visuelle Konfiguration mehrstufiger Genehmigungsschritte (Dataowner vs. Rolle).
  * Checkbox: "Automatisch freigeben, wenn Ersteller der Dataowner ist".
  * Optionale Bedingung pro Genehmigungsschritt.

---

## 7. Abnahmekriterien & Testfälle

- [x] **Bedingte Sichtbarkeit:** Feld B wird im Frontend nur angezeigt, wenn Feld A den definierten Wert hat.
- [x] **Pflichtfeldprüfung bei Abhängigkeit:** Wenn Feld B ausgeblendet ist, blockiert ein `required` nicht das Absenden; ist es eingeblendet, schlägt die Validierung bei leerem Wert an.
- [x] **CMDB-Lookup:** CIs vom Typ `software` werden im Dropdown zur Auswahl angeboten; der hinterlegte Dataowner wird sofort in das entsprechende Zusatzfeld übernommen.
- [x] **Asset-Verknüpfung:** Das ausgewählte CI ist nach dem Absenden automatisch in `ticket_asset_links` mit dem Ticket verknüpft.
- [x] **Transparenter Auto-Approval:** Erstellt der Dataowner selbst das Ticket, wird der Genehmigungsschritt als `approved` mit erklärendem Kommentar in `ticket_approvals` angelegt.
- [x] **Manuelle Freigabe:** Erstellt ein anderer Benutzer das Ticket, steht der Schritt auf `pending` und ist dem Dataowner zugewiesen.
- [x] **Audit-Sicherheit:** Alle Aktionen (Ticket-Erstellung, Auto-Approval, Asset-Link) erfolgen in einer atomaren DB-Transaktion und erzeugen lückenlose Audit-Logs.

---

## 8. Phase 2: Komplexe parallele Workflows & DAG-Orchestrierung (Option B)

### Architektur & Modellierung
Die Workflow-Engine wurde von rein linearen Stufen zu einem **Directed Acyclic Graph (DAG)** erweitert. Jeder Schritt definiert einen eindeutigen `step_key` und eine Liste von Vorgänger-Schlüsseln in `depends_on`. Schritte ohne Abhängigkeiten starten sofort; Schritte mit mehreren Abhängigkeiten synchronisieren sich an einer **Join-Barriere** (Start erst, wenn alle Vorgänger erfolgreich beendet sind).

### 4 Schritt-Typen (`WorkflowStepType`)
1. **`approval` (Genehmigung):**
   * Freigabe durch Rolle, festen Benutzer oder dynamischen CMDB-Dataowner.
   * Optionale Auto-Approval-Regel.
2. **`sub_request` (Unterauftrag / Child-Ticket):**
   * Erzeugt automatisch ein neues Child-Ticket (`master_ticket_id = parent_ticket_id`) auf Basis einer ausgewählten Service-Katalog-Vorlage.
   * Gilt als abgeschlossen, sobald das Child-Ticket den Status `RESOLVED` oder `CLOSED` erreicht (`WorkflowChildTicketListener`).
3. **`subtask` (Teilaufgabe / Checkliste):**
   * Erzeugt eine Teilaufgabe in `ticket_subtasks` für ein bestimmtes Team.
   * Gilt als abgeschlossen, sobald die Aufgabe erledigt (`is_completed = true`) wird (`TicketService::toggleSubtask`).
4. **`webhook` (Automatisierte Aktion):**
   * Führt automatisierte System-Aktionen aus (z. B. User-Provisioning, API-Aufrufe) und schließt sofort oder asynchron ab.

### Fehler- & Abbruchbehandlung (Rejection Handling)
* Bei Ablehnung einer Genehmigung oder Fehlschlag eines Schritts wird der Schritt auf `FAILED` gesetzt.
* Alle noch wartenden Folgeschritte (`WAITING`) werden auf `ABORTED` gesetzt.
* Der Workflow wird angehalten (`isWorkflowBlockedOrAborted = true`), und auf der Ticket-Detailseite wird ein deutliches Warnbanner eingeblendet.
* Der Bearbeiter (Staff/Agent) entscheidet manuell über das weitere Vorgehen.

### Sichtbarkeitsmaskierung für Melder (Transparenz & Datenschutz)
* Über `is_visible_to_requester: bool` (Standard: `true`) kann die Sichtbarkeit für jeden Schritt gesteuert werden.
* Für Melder (Requester):
  * Bei `is_visible_to_requester = false` wird der Schritt neutral als *„Ausgeblendeter interner Prozessschritt“* bzw. bei Unteraufträgen als *„Wartet auf internen Unterauftrag (Details ausgeblendet)“* dargestellt.
* Für Bearbeiter (Staff/Agent):
  * Volle Transparenz über alle Schritte, technische Keys, DAG-Abhängigkeiten, Child-Ticket-Links und interne Genehmigungen.

### Validierung & Tests
* `WorkflowStepDefinitionDto::validateDag($steps)`: Tiefensuche (DFS) zur Erkennung direkter und indirekter Zyklen sowie Validierung von Vorgänger-Referenzen.
* Unit-Test-Suite: `tests/Unit/ComplexWorkflowOrchestrationTest.php` (27 Assertions) deckt DAG-Zykluserkennung, parallele Fork-Join-Synchronisation, Child-Ticket-Event-Kopplung, Rejection-Abbruch und Melder-Sichtbarkeitsmaskierung vollständig ab.
* Datenbank-Migration: `database/migrations/mysql/028_complex_workflows_and_orchestration.sql` (sowie PostgreSQL & SQL Server).

