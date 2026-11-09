# [F-049] Anwendungsbeschaffung: Neuantrag aus abgelehntem Vorgang mit Intake-Übernahme

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Request Management, Supplier Management, Architecture Management, Continual Improvement
* **Verwandte Features:** [`F-046`](046-application-procurement-and-onboarding.md), [`F-047`](047-app-procurement-test-documentation.md), [`F-048`](048-procurement-workflow-notifications.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Wird ein Beschaffungsantrag in einem Prüf-Gate (z. B. durch Architektur, Informationssicherheit, Datenschutz oder Betriebsrat) abgelehnt, wechselt der Vorgang endgültig in den Terminal-Status `rejected`. Bislang musste der Antragsteller bei notwendigen Nachbesserungen (z. B. Wechsel des Hosting-Modells, angepasste Version, korrigierter Funktionsumfang oder geänderte Vertragsrahmenbedingungen) das gesamte Beschaffungs- und Governance-Intake-Formular manuell von Grund auf neu ausfüllen und alle allgemeinen Dateianhänge erneut zusammenstellen. Dies führt zu hohem Zeitverlust, Frustration und Übertragungsfehlern.

Mit F-049 kann der Antragsteller (oder ein Beschaffungs-Manager/Admin) direkt aus einem abgelehnten Vorgang per 1-Klick einen neuen Vorgang im Entwurfsstatus (`draft`) starten. Dabei werden:
1. Alle Intake-Stammdaten, Fragebogendaten (`intakeData`) und allgemeinen Intake-Dateianhänge (ohne Gate-Bindung) nahtlos in den neuen Entwurf übernommen.
2. Der neue Entwurf ist über `replaces_procurement_id` im Datenmodell fest mit dem abgelehnten Vorgänger verknüpft (vollständige Lineage/Traceability).
3. Der neue Vorgang zeigt dem Antragsteller im Entwurfsstatus ein prominentes Hinweisfeld mit Verlinkung zum Vorgänger, dem ablehnenden Prüf-Gate und der Ablehnungsbegründung, damit gezielt nachgebessert werden kann.
4. Der abgelehnte Vorgang listet transparent alle daraus hervorgegangenen Nachfolge-Vorgänge auf.

### User Stories
* **Als Antragsteller** möchte ich bei Ablehnung meines Beschaffungsantrags mit einem Klick einen neuen Entwurf starten können, der alle bisherigen Intake-Daten und allgemeinen Anhänge enthält, damit ich den Antrag nicht komplett neu erfassen muss.
* **Als Antragsteller** möchte ich im neuen Entwurf sofort sehen, welches Gate den Vorantrag mit welcher Begründung abgelehnt hat, damit ich meine Angaben vor der Wiedereinreichung gezielt anpassen kann.
* **Als Prüfer & Auditor** möchte ich sowohl am alten als auch am neuen Vorgang den Zusammenhang und die Herkunft nachvollziehen können, um eine revisionssichere Prozesshistorie sicherzustellen.
* **Als Administrator / Procurement Manager** möchte ich auch im Namen des Antragstellers aus einem abgelehnten Vorgang einen neuen Entwurf für ihn anlegen können.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Berechtigungs-Prüfung |
| :--- | :--- | :--- |
| **Antragsteller** (`requester`) | Darf für eigene abgelehnte Anträge (`requester_user_id === current_user_id`) einen neuen Vorgang aus Vorlage starten. | `$proc->requesterUserId === $currentUserId && $proc->status === ProcurementStatus::REJECTED` |
| **Admin** | Darf für jeden abgelehnten Beschaffungsantrag einen neuen Entwurf erzeugen (Antragsteller bleibt der Original-Requester). | `UserRole::ADMIN` |
| **Procurement Manager** | Darf für jeden abgelehnten Vorgang einen neuen Entwurf anlegen. | `procurement.manage` |
| **Gate-Prüfer & Revisoren** | Sehen Verlinkungen und Lineage-Hinweise auf Vorgänger und Nachfolger (Read-Only). | Standard-Leserechte auf den Vorgang |

---

## 3. Datenbank-Design & Migrationen

Neue Migration `database/migrations/062_add_replaces_procurement_id.sql` (sowie Pendants für MySQL, PostgreSQL und SQL Server):

```sql
-- Migration 062: Add replaces_procurement_id to app_procurement_requests
ALTER TABLE app_procurement_requests
    ADD COLUMN replaces_procurement_id INT UNSIGNED NULL DEFAULT NULL AFTER requester_user_id,
    ADD CONSTRAINT fk_proc_replaces_procurement_id
        FOREIGN KEY (replaces_procurement_id) REFERENCES app_procurement_requests(id)
        ON DELETE SET NULL;

CREATE INDEX idx_proc_replaces_procurement_id ON app_procurement_requests(replaces_procurement_id);
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Models (`App\Models\*`):**
  * `AppProcurementRequest`:
    * Neues Feld: `public ?int $replacesProcurementId = null`
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `CreateProcurementRequestDto`:
    * Neues Feld: `public ?int $replacesProcurementId = null`
  * Neues DTO: `RestartProcurementFromRejectedDto`:
    * `public int $sourceProcurementId`
    * `public int $actorUserId`
* **Repositories (`App\Repositories\*`):**
  * `AppProcurementRepository`:
    * Mapping von `replaces_procurement_id` im Hydrator.
    * Persistierung in `create()` und `updateDraft()`.
    * Neue Methode: `findSuccessors(int $sourceProcurementId): array` zur Ermittlung aller Nachfolge-Anträge.
  * `AppProcurementAttachmentRepository`:
    * Methode zum Duplizieren/Verlinken allgemeiner Intake-Anhänge (`gate_instance_id IS NULL AND test_case_id IS NULL`) für den neuen Antrag.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Service (`AppProcurementService`):**
  * Neue Methode: `restartFromRejected(RestartProcurementFromRejectedDto $dto, ?string $ip = null, ?string $ua = null): AppProcurementRequest`
  * Validierung:
    * Quell-Vorgang muss existieren und im Status `ProcurementStatus::REJECTED` sein.
    * Berechtigungsprüfung (`actorUserId === requesterUserId` ODER Admin / `procurement.manage`).
    * Blueprint auflösen: Aktuelle, aktive Version des referenzierten Blueprints.
  * Atomare Transaktion (`beginTransaction`):
    * Erzeugung des neuen Antrags im Status `ProcurementStatus::DRAFT` mit `replaces_procurement_id = $sourceProc->id` und Inhaber `$sourceProc->requesterUserId`.
    * Kopieren aller intake-spezifischen Anhänge des Quell-Vorgangs.
    * Audit-Log auf altem Vorgang: `procurement.restarted_as_successor` (Referenz auf neuen Vorgang).
    * Audit-Log auf neuem Vorgang: `procurement.created_from_rejected` (Referenz auf Vorgänger).
    * Commit.

---

## 6. Controller, Views & API-Endpunkte

* **Web-Controller (`App\Controllers\AppProcurementController`):**
  * Neue Route: `POST /app-procurement/{id}/restart`
  * Action: `restartFromRejected(Request $request, string $id): void`
  * Weiterleitung: Direkt auf `/app-procurement/{newId}/edit` (Bearbeitungsassistent des neuen Entwurfs).
* **Views:**
  * `views/procurement/show.php`:
    * Bei abgelehntem Vorgang (`status === REJECTED`) und Berechtigung: Prominenter Button **„Neuen Vorgang aus Vorlage starten“** mit CSRF-gesichertem POST-Formular und Bestätigungs-Modal.
    * Infobox / Sektion: Auflistung vorhandener Nachfolge-Vorgänge (`Nachfolge-Anträge`).
    * Bei Anträgen mit `$replacesProcurementId !== null`: Prominenter Warn-/Infobanner im Formularkopf & Verlauf:
      * Link auf Vorgänger `#REQ-...`
      * Anzeige des ablehnenden Gates und des Ablehnungskommentars.
  * `views/procurement/edit.php` (Entwurfs-Editor):
    * Anzeige des Vorgänger-Banners mit Ablehnungsgrund oberhalb des Formulars.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen PHP-Dateien.
- [x] Migrationen für MySQL, PostgreSQL und SQL Server vorhanden und syntaktisch einwandfrei.
- [x] DTOs als typisierte `readonly class` ohne lose Arrays.
- [x] Revisionssichere Protokollierung im `AuditLogRepository` für beide beteiligten Vorgänge.
- [x] Berechtigung: Nur der Antragsteller des abgelehnten Vorgangs oder Admins/Manager dürfen die Aktion auslösen.
- [x] Übernahme aller Intake-Daten und Intake-Anhänge in den neuen Entwurf.
- [x] Keine Benachrichtigung bei stiller Entwurfserstellung; reguläre Benachrichtigungen erst bei Einreichung.
- [x] `php bin/verify_docs.php` meldet Erfolg (10/10 Tests).
- [x] Unit-Tests unter `tests/Unit/AppProcurementRestartTest.php` decken alle Szenarien vollständig ab.
