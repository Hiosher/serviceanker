# Modul-Handbuch (Administration): 12. IT-Vertragsmanagement & Lizenz-Compliance (SAM)

> **Systemmodul:** `SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT` (`contract_and_license_management`)  
> **Modul-Schalter:** `module.contract_and_license_management.enabled` · `.env`: `MODULE_CONTRACT_AND_LICENSE_MANAGEMENT_ENABLED`  
> **Zielgruppe:** Systemadministratoren (`admin`), Asset- & Lizenzmanager (`asset_manager`), Revisoren (`revisor`)  
> **Korrespondierendes Benutzer-Handbuch:** [`docs/modules/user/12_contract_and_license_management.md`](../user/12_contract_and_license_management.md)  
> **Master-Referenzen:** [`docs/ADMIN_MANUAL.md`](../../ADMIN_MANUAL.md) · [`docs/TECHNICAL_DOCUMENTATION.md`](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **IT-Vertragsmanagement & Lizenz-Compliance (`contract_and_license_management`, `F-035`)** verwaltet Verträge (`it_contracts`), verknüpfte CMDB-Assets (`contract_cis`), Software-Lizenzpools (`software_licenses`), Lizenz-Zuweisungen (`license_assignments`) sowie die DIN-66399-Ausmusterungsnachweise. Über den automatisierten Fristen-Monitor (`cron_contract_monitor.php`) überwacht es nahende Kündigungs- und Verlängerungsstichtage.

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-/Fach-Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **Modul-Aktivierung** | `/admin/settings?tab=modules` | `SystemSettingsController` | `ModuleManagementService` |
| **IT-Vertragsverwaltung & Fristen** | `/contracts`, `/contracts/create`, `/contracts/{id}/edit` | `ContractController` | `ContractManagementService` (`it_contracts`, `contract_cis`) |
| **Software-Lizenzmanagement (SAM)** | `/licenses`, `/licenses/create`, `/licenses/{id}/assign` | `LicenseController` | `LicenseComplianceService` (`software_licenses`, `license_assignments`) |

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 Vertrags-Governance & Kündigungsfristen-Überwachung (`/contracts`)
* **Kündigungsstichtag-Berechnung:** Aus `end_date` und `notice_period_days` berechnet der `ContractManagementService` automatisch die späteste Kündigungsfrist.
* **Dreistufige Eskalationsschwellen (90 / 60 / 30 Tage):** Um zu verhindern, dass Jahres- oder Mehrjahresverträge ungewollt in eine automatische Verlängerung (`auto_renew = 1`) laufen, speichert das System die bereits ausgelösten Warnstufen (`last_reminder_stage`) und benachrichtigt den hinterlegten Vertragsverantwortlichen (`owner_user_id`).

### 2.2 Lizenz-Compliance-Schwellenwerte & DIN-66399-Pflichten (`/licenses`, `/cmdb`)
* **SAM-Auslastungsschwellen:** Der `LicenseComplianceService` stuft Lizenzpools ab **90 % Auslastung** automatisch als *Warning (Erschöpfung naht)* und ab **> 100 %** als *Non-Compliant / Over-Allocated* ein.
* **DIN-66399-Nachweispflicht bei Asset-Ausmusterung:** Wird ein speichertragendes CI in der CMDB ausgemustert, erzwingt oder dokumentiert das System die Sicherheitsstufe (z. B. `H-3` bis `H-5` für Festplatten, `E-3` bis `E-5` für elektronische Datenträger / SSDs) inklusive Zertifikatsreferenz für ISO-27001-Audits.

---

## 3. RBAC-Berechtigungsmatrix

| Permission-Slug | Beschreibung | Standard-Rollen |
| :--- | :--- | :--- |
| `contracts.view` | IT-Verträge, Laufzeiten, Kosten und verknüpfte Assets einsehen | `asset_manager`, `teamlead`, `revisor`, `admin` |
| `contracts.manage` | IT-Verträge anlegen, bearbeiten, kündigen und CIs zuordnen | `asset_manager`, `teamlead`, `admin` |
| `licenses.view` | Software-Lizenzpools, Compliance-Status und Zuweisungen einsehen | `asset_manager`, `teamlead`, `revisor`, `admin` |
| `licenses.manage` | Lizenzpools anlegen sowie Benutzer- und Geräte-Lizenzen zuweisen/entziehen | `asset_manager`, `teamlead`, `admin` |

---

## 4. CLI-Worker, Cronjobs & Automatisierung

| CLI-Skript | Empfohlenes Intervall | Aufgabe & Funktionsweise |
| :--- | :--- | :--- |
| `cli/cron_contract_monitor.php` | Täglich (morgens) | Prüft alle aktiven Verträge auf das Erreichen der 90-, 60- und 30-Tage-Schwelle vor dem Kündigungsstichtag, aktualisiert den Fristenstatus und reiht Erinnerungs-E-Mails in `mail_queue` ein. |
| `cli/cron_mail_queue.php` | Jede Minute | Versendet die Vertrags- und Lizenz-Warnmeldungen unter Berücksichtigung der Benutzer-Präferenzen (`/profile/notifications`). |

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Audit-Trail:** Jede Vertragsanlage oder -änderung (`contract.created`, `contract.updated`), jede Lizenzpool-Anpassung (`license.created`) sowie jede Lizenz-Zuweisung und -Freigabe (`license.assigned`, `license.revoked`) und jeder DIN-66399-Entsorgungsnachweis wird im `audit_logs`-Stream festgehalten.
* **Troubleshooting – Vertragsverantwortlicher erhält keine 90/60/30-Tage-Mail:**  
  Prüfe, ob beim Vertrag ein gültiger `owner_user_id` hinterlegt ist, der Vertrag im Status `active` steht und `cli/cron_contract_monitor.php` täglich über den zentralen Worker (`bin/worker.php`) ausgeführt wird.
