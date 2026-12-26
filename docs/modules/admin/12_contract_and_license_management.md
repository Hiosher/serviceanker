# Modul-Handbuch (Administration): 12. IT-Vertragsmanagement & Lizenz-Compliance (SAM)

> **Version:** 1.4.0  
> **Zielgruppe:** Systemadministratoren (`admin`), Asset- & Lizenzmanager (`asset_manager`), Revisoren (`revisor`)  
> **Gültigkeitsbereich:** Administration des Systemmoduls `SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT` (`contract_and_license_management`) – Schalter: `module.contract_and_license_management.enabled` · `.env`: `MODULE_CONTRACT_AND_LICENSE_MANAGEMENT_ENABLED`  
> **Verwandte Dokumente:** [Benutzer-Handbuch: Verträge & Lizenzen (SAM)](../user/12_contract_and_license_management.md) · [Administrator-Handbuch](../../ADMIN_MANUAL.md) · [Technische Gesamtdokumentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **IT-Vertragsmanagement & Lizenz-Compliance (`contract_and_license_management`)** verwaltet Verträge (`contracts`), kategorisierte Vertragsdokumente (`contract_attachments` unter `storage/contract_attachments/`), verknüpfte CMDB-Assets (`contract_asset_links`), konfigurierbare Contract-Health-Prüfregeln (`contract_policy_rules`, `contract_policy_violations`), Software-Lizenzpools (`software_licenses`), Lizenz-Zuweisungen (`license_assignments`) sowie die DIN-66399-Ausmusterungsnachweise. Über den automatisierten Monitor (`cron_contract_monitor.php`) überwacht es täglich sowohl nahende Kündigungsstichtage als auch alle aktiven Vertrags-Policies.

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-/Fach-Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **Modul-Aktivierung** | `/admin/settings?tab=modules` | `SystemSettingsController` | `ModuleManagementService` |
| **IT-Vertragsverwaltung, Dokumente & Fristen** | `/contracts`, `/contracts/create`, `/contracts/{id}`, `/contracts/{id}/attachments` | `ContractController` | `ContractService`, `ContractAttachmentService` (`contracts`, `contract_asset_links`, `contract_attachments`) |
| **Vertrags-Health & Policies** | `/contracts/health`, `/contracts/health/run`, `/contracts/health/rules` | `ContractController` | `ContractPolicyEvaluationService` (`contract_policy_rules`, `contract_policy_violations`) |
| **Software-Lizenzmanagement (SAM)** | `/licenses`, `/licenses/create`, `/licenses/{id}/assign` | `LicenseController` | `LicenseComplianceService` (`software_licenses`, `license_assignments`) |

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 Vertrags-Governance, Dokumente & Health-Policies (`/contracts`, `/contracts/health`)
* **Optionale Kosten (`has_costs`):** Pro Vertrag schaltbar; bei kostenfreien Verträgen wird `cost_amount` auf `NULL` gesetzt und die Regel für fehlende Kostenbeträge unterdrückt.
* **Vertragsdokumente (`storage/contract_attachments/`):** Ablage außerhalb von `public/` (`0750`/`0640`), `finfo`-Magic-Byte-Prüfung, 20-MB-Limit, SHA-256-Hash und `Content-Security-Policy: sandbox`-Downloads. Das Verzeichnis ist in der System-Diagnose (`/admin/settings/system`) und im Demo-Reset eingebunden.
* **Konfigurierbares Policy-Regelwerk (`/contracts/health`):** 9 geschützte Standardregeln (`is_system = 1`, bearbeitbar & deaktivierbar, nicht löschbar) plus frei anlegbare eigene Regel-Instanzen (Schweregrad, Vertragstyp-Filter, Tage-Schwellenwert oder Pflichtdokument-Kategorie, inkl. optionalem Regeltyp für verwaiste Verträge).
* **Kündigungsstichtag & dreistufige Warnung (90 / 60 / 30 Tage):** Aus `end_date` und `cancellation_period_days` berechnet `ContractService` den Kündigungsstichtag und informiert den hinterlegten Vertragsverantwortlichen (`responsible_user_id`).

### 2.2 Lizenz-Compliance-Schwellenwerte & DIN-66399-Pflichten (`/licenses`, `/cmdb`)
* **SAM-Auslastungsschwellen:** Der `LicenseComplianceService` stuft Lizenzpools ab **90 % Auslastung** automatisch als *Warning (Erschöpfung naht)* und ab **> 100 %** als *Non-Compliant / Over-Allocated* ein.
* **DIN-66399-Nachweispflicht bei Asset-Ausmusterung:** Wird ein speichertragendes CI in der CMDB ausgemustert, erzwingt oder dokumentiert das System die Sicherheitsstufe (z. B. `H-3` bis `H-5` für Festplatten, `E-3` bis `E-5` für elektronische Datenträger / SSDs) inklusive Zertifikatsreferenz für ISO-27001-Audits.

---

## 3. RBAC-Berechtigungsmatrix

| Permission-Slug | Beschreibung | Standard-Rollen |
| :--- | :--- | :--- |
| `contract.view` | Verträge, Dokumente (Download), verknüpfte Assets/Lizenzen und `/contracts/health` lesend einsehen | `agent`, `asset_manager`, `teamlead`, `revisor`, `admin` |
| `contract.create` / `contract.edit` | Verträge anlegen, bearbeiten, CIs verknüpfen und Vertragsdokumente hochladen | `agent`, `asset_manager`, `teamlead`, `admin` |
| `contract.manage` / `contract.delete` | Vollständige Vertragsverwaltung, Vertragsdokumente löschen (`manage`/`delete`) bzw. Verträge löschen (`delete`) | `asset_manager`, `teamlead`, `admin` (`delete`: `admin`) |
| `contract.policy_manage` | Contract-Health-Audits manuell starten und Prüfregeln unter `/contracts/health` verwalten | `asset_manager`, `teamlead`, `admin` |
| `license.view` | Software-Lizenzpools, Compliance-Status und Zuweisungen einsehen | `agent`, `asset_manager`, `teamlead`, `revisor`, `admin` |
| `license.assign` / `license.manage` | Lizenzpools verwalten sowie Benutzer- und Geräte-Lizenzen zuweisen/entziehen | `asset_manager`, `teamlead`, `admin` |

---

## 4. CLI-Worker, Cronjobs & Automatisierung

| CLI-Skript | Empfohlenes Intervall | Aufgabe & Funktionsweise |
| :--- | :--- | :--- |
| `cli/cron_contract_monitor.php` | Täglich (morgens) | Prüft alle aktiven Verträge auf das Erreichen der 90-, 60- und 30-Tage-Schwelle vor dem Kündigungsstichtag, reiht Erinnerungs-E-Mails in `mail_queue` ein und führt anschließend das vollständige Contract-Health-Policy-Audit (`ContractPolicyEvaluationService`) aus. |
| `cli/cron_mail_queue.php` | Jede Minute | Versendet die Vertrags- und Lizenz-Warnmeldungen unter Berücksichtigung der Benutzer-Präferenzen (`/profile/notifications`). |

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Audit-Trail:** Jede Vertragsanlage oder -änderung (`contract.created`, `contract.updated`), jede Lizenzpool-Anpassung (`license.created`) sowie jede Lizenz-Zuweisung und -Freigabe (`license.assigned`, `license.revoked`) und jeder DIN-66399-Entsorgungsnachweis wird im `audit_logs`-Stream festgehalten.
* **Troubleshooting – Vertragsverantwortlicher erhält keine 90/60/30-Tage-Mail:**  
  Prüfe, ob beim Vertrag ein gültiger `owner_user_id` hinterlegt ist, der Vertrag im Status `active` steht und `cli/cron_contract_monitor.php` täglich über den zentralen Worker (`bin/worker.php`) ausgeführt wird.
