# Feature-Spezifikation: F-056 – Flexibler Blueprint-Workflow, Triage-Konfiguration & Erweiterte Bedingungs-Engine

| Metadaten | Wert |
| :--- | :--- |
| **Feature-ID** | `F-056` |
| **Titel** | Flexibler Blueprint-Workflow, Triage-Konfiguration & Erweiterte Bedingungs-Engine |
| **ITIL v4 Practice** | Service Request Management, Portfolio Management, Architecture Management, Continual Improvement |
| **Status** | ✅ Abgeschlossen |
| **Priorität** | Hoch |
| **Abhängigkeiten** | `F-046` (Anwendungsbeschaffung), `F-047` (Test- & QS-Dokumentation), `F-050` (Service-Center-Kopplung), `F-053` (Procurement-SLAs), `F-055` (Progressives Dossier-Layout) |

---

## 1. Management Summary & Fachliche Motivation

Im bisherigen Blueprint-Designer der Anwendungsbeschaffung (`F-046`) war die **Phase 0 (Triage & Rollenakzeptanz)** hart im `AppProcurementService::createRequest()` verankert und im Blueprint-Designer unsichtbar („blinder Fleck“). Gleichzeitig waren Bedingungen (`condition`, `depends_on`) auf einzelne Intake-Feldregeln beschränkt, es gab keine automatische Freigabe-Regel (`auto_approve_condition`), keine erzwingbaren Pflichtdokumentkategorien pro Gate (`required_document_categories`) und keine Blueprint-spezifische Steuerung der Go-Live-Transition (CMDB-CI, SAM-Vertrag, Lizenzpool, Rollout-Change).

Mit **F-056** wird der Blueprint-Designer zu einer durchgängig konfigurierbaren Workflow-Engine ausgebaut:
1. **Phase 0 (Triage & Rollenübernahme) als vollwertige Phase in `stages_definition`:** Die Triage ist direkt im Phasen- & DAG-Designer sichtbar, frei konfigurierbar (eigene Checklistenfelder, SLAs, Quoren, Bedingungen oder vollständiger Entfall für Fast-Track-Verfahren) und über einen Vorlagen-Button (*„Vorlage: Standard-Triagephase einfügen“*) jederzeit wiederherstellbar.
2. **Permanente Pflichtfelder für Governance-Rollen & Dynamische Gate-Zuständigkeiten:** Die drei Governance-Rollen (`business_owner`, `functional_admin`, `technical_owner`) sind analog zu `service_center_id` als permanente Pflichtfelder im Schritt 2 verankert und stehen in allen Phasen/Gates als dynamische Zuständigkeitstypen (*„Anwendungsverantwortung (aus Antrag)“*, *„Fachliche Administration (aus Antrag)“*, *„Technische Administration (aus Antrag)“*) zur Verfügung.
3. **Erweiterte Bedingungs-Engine (UND/ODER-Regelgruppen & Gate-Ergebnis-Referenzen mit verzögerter Auswertung):** Sowohl Intake-Feldabhängigkeiten als auch Gate-Aktivierungsbedingungen unterstützen kombinierte Regelgruppen (`match: 'all' | 'any'`). Zudem können Gate-Bedingungen auf Checklistenfelder (`gate.<gate_key>.<field_key>`) und Status (`gate.<gate_key>.status`) vorgelagerter Gates (z. B. aus der Triage) verweisen. Solange ein referenziertes Gate noch nicht entschieden ist, bleibt das abhängige Gate im Status `LOCKED` und wird erst nach Entscheidung des Quell-Gates im DAG-Reconcile final ausgewertet (*Deferred Evaluation*).
4. **Automatische Gate-Freigabe (`auto_approve_condition`):** Jedes Gate kann eine optionale Auto-Freigabebedingung definieren, bei deren Erfüllung das Gate beim Erreichen automatisch auf `APPROVED` gesetzt und im Audit-Log (`procurement.gate.auto_approved`) dokumentiert wird.
5. **Erzwingbare Pflichtdokument-Kategorien pro Gate (`required_document_categories`):** Gates können Dokumentkategorien (z. B. `avv`, `toms`, `offer`) als Pflichtnachweis deklarieren. Ohne hochgeladenes Dokument der geforderten Kategorie wird die Gate-Freigabe serverseitig verweigert.
6. **Konfigurierbare Go-Live-Transition im Blueprint (`pdf_config['transition_config']`):** Pro Blueprint lässt sich für jedes der 4 Go-Live-Artefakte (CMDB-CI, SAM-Vertrag, Lizenzpool, Rollout-Change) festlegen, ob es standardmäßig vorausgewählt (`default`) und/oder verpflichtend (`required`) ist.

---

## 2. Betroffene Rollen & User Stories

- **Als Prozess-Administrator** möchte ich die Triage-Phase (`stage_0_triage`) im Blueprint-Designer genauso flexibel wie alle anderen Phasen gestalten, Checklistenfelder ergänzen oder die Phase für Fast-Track-Blueprints anpassen können.
- **Als Prozess-Administrator** möchte ich in jedem beliebigen Gate die im Antrag benannten Governance-Rollen (`business_owner`, `functional_admin`, `technical_owner`) als dynamische Prüfer zuweisen können.
- **Als Prozess-Administrator** möchte ich Gate-Bedingungen mit UND/ODER-Regelgruppen verknüpfen und auf Prüfergebnisse vorgelagerter Gates (z. B. Triage-Einstufung) beziehen können.
- **Als Prozess-Administrator** möchte ich für Gates eine automatische Freigabebedingung (`auto_approve_condition`) sowie verpflichtende Dokumentkategorien (`required_document_categories`) hinterlegen können.
- **Als Fachprüfer / Bearbeiter** möchte ich am Gate sofort erkennen, welche Pflichtdokumentkategorien bereits hochgeladen wurden und welche für die Freigabe noch fehlen.

---

## 3. Architektur- & Sicherheits-Check (ADR-Konformität)

- [x] **Strict Types & DTOs:** Alle geänderten PHP-Dateien nutzen `declare(strict_types=1);` und typisierte DTOs (`AppProcurementBlueprintSaveDto`, `AppProcurementCreateDto`, `AppProcurementTransitionDto`).
- [x] **Service-Layer & Transaktionshoheit:** Die Auswertung der erweiterten Bedingungen, Auto-Freigaben, Pflichtdokument-Prüfungen und Go-Live-Pflichtartefakte erfolgt atomar im `AppProcurementService` inkl. `AuditLogRepository`.
- [x] **Abwärtskompatibilität:** Bestehende Blueprints ohne explizite `stage_0_triage` in `stages_definition` (und ohne Flag `custom_stages_include_triage` in `pdf_config`) erhalten weiterhin automatisch die Standard-Phase 0 über `AppProcurementBlueprintService::getDefaultTriageStageDefinition()`.
- [x] **GUI-Richtlinien (`docs/gui_guidelines.md`):** Keine Inline-Skripte oder Inline-Styles, Steuerung ausschließlich über `public/assets/js/modules/procurement_blueprint_designer.js`, Design-Tokens aus `:root`, informelle „Du“-Ansprache.

---

## 4. Datenmodell & Schema-Änderungen (Migrations)

Es ist keine zusätzliche SQL-DDL-Migration erforderlich, da `governance_form_schema_json`, `stages_definition_json` und `pdf_config_json` in `app_procurement_blueprints` sowie `blueprint_snapshot_json` in `app_procurement_requests` als strukturierte JSON-Dokumente persistiert und durch `AppProcurementBlueprintService` validiert und normalisiert werden.

---

## 5. Backend-Komponenten

### 5.1 Services (`app/Services/`)
- `AppProcurementBlueprintService`:
  - `getDefaultTriageStageDefinition(): array`: Liefert die kanonische Phase 0 (`stage_0_triage`) mit den 4 Standard-Gates (`gate_triage_sc`, `gate_acceptance_business_owner`, `gate_acceptance_functional_admin`, `gate_acceptance_technical_owner`).
  - `getDefaultTransitionConfig(): array`: Liefert die Standard-Konfiguration für `create_cmdb_ci`, `create_sam_contract`, `create_sam_license_pool` und `create_rollout_change` (`default` & `required`).
  - `normalizeStagesWithTriage(array $stages, array $pdfConfig = []): array`: Ergänzt bei Bestands-Blueprints ohne explizites `custom_stages_include_triage`-Flag automatisch die Standard-Triagephase am Index 0 und verknüpft nachgelagerte Einstiegs-Gates.
  - Erzwingt in `getDefaultGovernanceFormSchema()` und `saveBlueprint()`, dass `service_center_id`, `business_owner`, `functional_admin` und `technical_owner` als permanente Pflichtfelder (`required: true`, `is_active: true`) erhalten bleiben.
  - Erweitert `validateStagesAndDag()` um die Validierung der dynamischen `assignee_type`-Werte (`business_owner`, `functional_admin`, `technical_owner`), der erweiterten Bedingungs-Strukturen (`match`/`rules`), der `auto_approve_condition` sowie der `required_document_categories`.
- `AppProcurementService`:
  - Vereinheitlichte Phasen- und Gate-Instanziierung in `createRequest()` auf Basis von `$blueprint->stagesDefinition` (mit automatischem Fallback auf `getDefaultTriageStageDefinition()` für Legacy-Blueprints ohne `custom_stages_include_triage`).
  - Dynamische Auflösung von `assignee_type` in `['business_owner', 'functional_admin', 'technical_owner']` bei `createRequest()` und `updateDraft()`.
  - Erweiterte Bedingungs-Engine (`evaluateGateCondition`, `conditionReferencesUndecidedGate`, `buildEvaluationContext`) für UND/ODER-Regelgruppen sowie `gate.<gate_key>.<field_key>` und `gate.<gate_key>.status` inkl. verzögerter Auswertung (*Deferred Evaluation*) in `reconcileDagAndRequestStatus()`.
  - Automatische Gate-Freigabe (`auto_approve_condition`) in `reconcileDagAndRequestStatus()` inkl. Audit-Log `procurement.gate.auto_approved`.
  - Pflichtdokument-Validierung (`required_document_categories`) in `submitGateDecision()` und `submitGateVote()`.
  - Durchsetzung verpflichtender Go-Live-Artefakte (`transition_config`) in `executeTransition()`.

### 5.2 Controller & Routen (`app/Controllers/`, `app/Config/routes.php`)
- `AppProcurementBlueprintController`: Übergibt das Standard-Triage-Template, die normalisierten Phasen und die Dokumentkategorien an den Blueprint-Designer.
- `AppProcurementController`: Validiert die permanenten Governance-Pflichtfelder (`business_owner`, `functional_admin`, `technical_owner`) bei Antragseinreichung und berücksichtigt `transition_config` beim Go-Live-Übergang.

---

## 6. Frontend & Views (`views/`)

- `views/admin/procurement_blueprints/form.php` & `public/assets/js/modules/procurement_blueprint_designer.js`:
  - Fixierung der 4 permanenten Governance-Pflichtfelder (`service_center_id`, `business_owner`, `functional_admin`, `technical_owner`) in Sektion 2.
  - Sichtbare Phase 0 (`stage_0_triage`) in Sektion 4 sowie Vorlagen-Button `#btn-insert-standard-triage-stage` (*„Vorlage: Standard-Triagephase einfügen“*).
  - Neue dynamische Zuständigkeitstypen (`business_owner`, `functional_admin`, `technical_owner`) im Gate-Editor.
  - Erweiterter Bedingungs-Generator mit UND/ODER-Regelgruppen (`match: 'all' | 'any'`) und Katalog aller Checklistenfelder und Status vorgelagerter Gates (`gate.<gate_key>.*`).
  - Konfigurationsblock für **Automatische Gate-Freigabe (`auto_approve_condition`)** sowie **Pflichtdokument-Kategorien (`required_document_categories`)** je Gate.
  - Erweiterte Sektion 5 (*„5. Abschluss, Betriebsüberführung & Dossier-Zustellung“*) mit Default- und Pflicht-Schaltern für die 4 Go-Live-Übergangsoptionen (`transition_config`).
- `views/procurement/show.php`:
  - Anzeige geforderter Pflichtdokument-Kategorien am Gate inkl. Status-Badge (vorhanden vs. fehlend).
  - Vorbelegung und Pflicht-Fixierung der Go-Live-Übergangsoptionen gemäß Blueprint-Konfiguration.

---

## 7. Automatisiertes Testing & Verifikation

- **Unit- & Integrationstests:** `tests/Unit/FlexibleBlueprintWorkflowAndTriageTest.php` prüft:
  1. Permanente Governance-Pflichtfelder & Normalisierung der Triage-Phase in `AppProcurementBlueprintService`.
  2. Dynamische Gate-Zuständigkeiten (`business_owner`, `functional_admin`, `technical_owner`) bei Erstellung und Entwurfsaktualisierung.
  3. Kombinierte UND/ODER-Regelgruppen (`match: 'all' | 'any'`) und Gate-Output-Bedingungen (`gate.<gate_key>.<field_key>`) mit verzögerter Auswertung (*Deferred Evaluation*).
  4. Automatische Gate-Freigabe (`auto_approve_condition`) inkl. Audit-Log.
  5. Serverseitige Durchsetzung von Pflichtdokument-Kategorien (`required_document_categories`) bei Gate-Freigabe.
  6. Durchsetzung verpflichtender Go-Live-Artefakte (`transition_config`) in `executeTransition()`.
- **Dokumentations-Check:** `php bin/verify_docs.php` muss fehlerfrei durchlaufen.
