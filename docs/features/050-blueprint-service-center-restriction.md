# [F-050] Blueprint Service-Center-Einschränkung & Pflichtfeld-Kopplung

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Request Management, Architecture Management, Supplier Management, Service Desk
* **Verwandte Features:** F-002 (Service Centers ESM), F-046 (Anwendungsbeschaffung & Software-Onboarding), F-048 (Workflow-Benachrichtigungen), F-049 (Neuantrag aus abgelehntem Vorgang)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bislang war das federführende Service-Center in den Stammdaten eines Blueprints (`app_procurement_blueprints.default_service_center_id`) optional („– Kein festes Service-Center –“). Zudem gab es keine Möglichkeit für Administratoren, pro Blueprint festzulegen, welche Service-Center für Antragsteller überhaupt zur Auswahl stehen dürfen. Dadurch konnten Antragsteller beliebige im System definierte Service-Center auswählen, selbst wenn ein Beschaffungsprozess (z. B. Cloud-SaaS vs. On-Premise Infrastruktur vs. Fachbereichs-Tools) organisatorisch nur durch bestimmte Service-Center (z. B. nur IT-Operations oder nur Cloud-Center) triagiert und betreut werden darf.

Mit **F-050** wird das federführende Service-Center im Blueprint-Designer als zwingendes Pflichtfeld etabliert und um eine konfigurierbare Liste zulässiger Service-Center (Whitelist) erweitert:
1. **Pflichtfeld im Blueprint-Design:** Jeder Blueprint muss zwingend ein valides Standard-Service-Center aufweisen.
2. **Freigabe zulässiger Service-Center im Blueprint:** Der Administrator kann per Checkbox-Matrix festlegen, welche Service-Center für den Blueprint wählbar sind.
3. **Dynamische Kopplung im Designer:** Das Standard-Service-Center muss zwingend aus der Menge der freigegebenen Service-Center stammen. Die Dropdown-Optionen synchronisieren sich dynamisch mit den angehakten Checkboxen.
4. **Geführte Antragserstellung:**
   * Ist genau **ein** Service-Center freigegeben, wird dieses im Antrag fest vorausgewählt und schreibgeschützt fixiert.
   * Sind **mehrere** Service-Center freigegeben, erhält der Antragsteller ein Dropdown mit ausschließlich diesen freigegebenen Service-Centern (vorbelegt mit dem Standard-SC des Blueprints).
5. **Backend-Sicherheit:** Sowohl beim Einreichen als auch beim Aktualisieren wird server-seitig verifiziert, dass das gewählte Service-Center existiert, aktiv ist und zur freigegebenen Whitelist des Blueprints gehört.
6. **Governance-Schema-Integrität:** Im Governance-Editor (Schritt 2 des Blueprints) ist das Standard-Feld `service_center_id` fixiert (kann weder entfernt noch deaktiviert werden).

### User Stories
* **Als Administrator** möchte ich im Blueprint-Design festlegen können, welche Service-Center für einen Beschaffungs-Blueprint zulässig sind und welches als Standard fungiert, damit Beschaffungsvorhaben organisatorisch immer an das richtige Betreuungsteam geroutet werden.
* **Als Antragsteller** möchte ich beim Erstellen eines Beschaffungsantrags nur fachlich passende und vom Blueprint zugelassene Service-Center auswählen können bzw. bei eindeutigen Vorgängen direkt die feste Zuweisung sehen, um Fehleingaben zu vermeiden.
* **Als ITIL-Spezialist / Service-Center-Agent** möchte ich sicher sein, dass in meinem Service-Center nur Anträge eingehen, für die unser Service-Center laut Blueprint-Konfiguration autorisiert ist.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Berechtigungs-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Konfiguration von Standard-SC und Whitelist im Blueprint-Designer | `procurement.manage` |
| **Teamlead** | Einsicht in Beschaffungsakten und Triage des eigenen Service-Centers | `procurement.view`, `procurement.triage` |
| **Agent** | Bearbeitung von Gates/Testfällen im zugewiesenen Service-Center | `procurement.view`, `procurement.test` |
| **Approver** | Freigabe fachlicher Gates | `procurement.approve` |
| **Requester** | Antragserstellung mit eingeschränkter Service-Center-Auswahl | `procurement.create`, `procurement.view` |
| **Revisor** | Revisionssichere Einsicht in Blueprints und Zuweisungshistorie | `procurement.view`, `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Neue Migration: `database/migrations/063_add_procurement_blueprint_allowed_service_centers.sql` (sowie PostgreSQL- und SQL-Server-Varianten).

```sql
-- Migration 063: Erweiterung von app_procurement_blueprints um allowed_service_center_ids_json
ALTER TABLE `app_procurement_blueprints`
    ADD COLUMN `allowed_service_center_ids_json` LONGTEXT NULL COMMENT 'JSON-Array zulässiger Service-Center-IDs für diesen Blueprint' AFTER `default_service_center_id`;
```

* **Fallback-Logik für Altdaten:** Ist `allowed_service_center_ids_json` `NULL` oder leer, gelten alle aktiven Service-Center als wählbar. `default_service_center_id` fällt bei Altdaten auf den bestehenden Wert bzw. Service-Center ID 1 zurück.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Models (`App\Models\AppProcurementBlueprint`):**
  * Neues Property: `public array $allowedServiceCenterIds = []` (Liste von Ganzzahlen `list<int>`).
  * Helfermethode: `isServiceCenterAllowed(int $serviceCenterId): bool`.
* **DTOs (`App\DTOs\SaveProcurementBlueprintDto`):**
  * Neues Property: `public array $allowedServiceCenterIds = []`.
* **Repositories (`App\Repositories\AppProcurementBlueprintRepository`):**
  * Speicherung und Hydrierung von `allowed_service_center_ids_json`.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit

* **`AppProcurementBlueprintService`:**
  * Validierung beim Speichern eines Blueprints:
    * `defaultServiceCenterId` muss zwingend gesetzt (`> 0`) und aktiv sein.
    * `allowedServiceCenterIds` darf nicht leer sein und muss `defaultServiceCenterId` enthalten.
  * Audit-Logging: Protokollierung der geänderten Service-Center-Vorgaben im `AuditLogRepository`.
* **`AppProcurementService` & `AppProcurementController`:**
  * Server-seitige Validierung bei Antragserstellung (`create`) und Aktualisierung (`update`):
    * `service_center_id` ist zwingend erforderlich (`> 0`).
    * `service_center_id` muss in `allowedServiceCenterIds` des Blueprints enthalten sein.

---

## 6. Controller, Views & GUI

* **Admin Blueprint-Editor (`views/admin/procurement_blueprints/form.php`):**
  * Checkbox-Liste aller aktiven Service-Center mit Aktions-Buttons (*„Alle auswählen“*, *„Auswahl umkehren“*).
  * Dynamische Synchronisation des Dropdowns *„Standard-Service-Center (Pflichtfeld)“* mit den aktiven Checkboxen.
  * Governance-Editor (Schritt 2): Feld `service_center_id` ist schreibgeschützt gegen Entfernen und Deaktivieren gesperrt.
* **Antragsformular (`views/procurement/create.php` & `views/procurement/edit.php`):**
  * Prüfung: Wenn `count($allowedServiceCenters) === 1`, Anzeige als fixiertes schreibgeschütztes Badge/Feld mit Hidden-Input.
  * Wenn `count($allowedServiceCenters) > 1`, Anzeige als gefiltertes Dropdown, vorausgewählt mit `defaultServiceCenterId`.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen betroffenen PHP-Dateien.
- [x] Blueprint-Designer erfordert zwingend ein Standard-Service-Center und mindestens ein erlaubtes Service-Center.
- [x] Dropdown für das Standard-Service-Center passt sich dynamisch an die Checkboxen der erlaubten Service-Center an.
- [x] Das Feld `service_center_id` kann im Governance-Editor nicht entfernt oder deaktiviert werden.
- [x] Im Antragsformular (`create.php` / `edit.php`) werden nur erlaubte Service-Center angezeigt bzw. bei genau 1 erlaubtem SC das Feld fixiert.
- [x] Manipulierte Requests mit nicht erlaubten Service-Center-IDs werden vom Backend mit `ValidationException` abgewiesen.
- [x] `php bin/verify_docs.php` meldet Erfolg (alle Prüfungen bestanden).
