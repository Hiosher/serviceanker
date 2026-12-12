# Modul-Handbuch (Benutzer): 12. IT-Vertragsmanagement & Lizenz-Compliance (SAM)

> **Version:** 1.2.0  
> **Zielgruppe:** Asset Manager, Teamlead, Lizenzmanager, Approver, Revisor  
> **Gültigkeitsbereich:** Fachliche Nutzung des Systemmoduls `SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT` (`contract_and_license_management`)  
> **Verwandte Dokumente:** [Admin-Handbuch: Verträge & Lizenzen (SAM)](../admin/12_contract_and_license_management.md) · [Benutzer-Handbuch](../../USER_MANUAL.md)

---

## 1. Modul-Steckbrief & Routen

Das Modul **IT-Vertragsmanagement & Software-Lizenz-Compliance (`contract_and_license_management`)** vereint das kaufmännische und technische Management von Wartungs-, Leasing-, Support- und SaaS-Verträgen (inkl. 90/60/30-Tage-Kündigungsfristen-Überwachung) mit einem vollwertigen **Software Asset Management (SAM)** zur kontinuierlichen Soll-Ist-Überwachung von Lizenzpools sowie der revisionssicheren Dokumentation von **Datenträgervernichtungen nach DIN 66399**.

| Funktionsbereich | URL-Pfad | Zuständiger Controller | Primäre Zielgruppe |
| :--- | :--- | :--- | :--- |
| **Vertragsübersicht & Fristen-Cockpit** | `/contracts` | `ContractController` | Asset Manager, Teamlead, Revisor |
| **Neuen IT-Vertrag erfassen** | `/contracts/create` | `ContractController` | Asset Manager, Teamlead |
| **Vertragsdetails, CIs & Kündigungswarnung** | `/contracts/{id}`, `/contracts/{id}/edit` | `ContractController` | Asset Manager, Teamlead, Revisor |
| **Software-Lizenzpools & SAM-Compliance** | `/licenses` | `LicenseController` | Asset Manager, Lizenzmanager, Teamlead, Revisor |
| **Neuen Lizenzpool anlegen** | `/licenses/create` | `LicenseController` | Asset Manager, Lizenzmanager |
| **Lizenzdetails & Zuweisungen (User / CI)** | `/licenses/{id}`, `/licenses/{id}/assign` | `LicenseController` | Asset Manager, Lizenzmanager, Revisor |

---

## 2. Konzepte, Datenmodell & Status-Lebenszyklus

### 2.1 Vertragsarten & Dreistufiger Fristen-Monitor
* **Vertragsarten (`ContractType`):** *Hardware-Wartung*, *Software-Pflege / Subscription*, *SaaS-Rahmenvertrag*, *Leasingvertrag*, *Dienstleistungs-/SLA-Vertrag*.
* **Kündigungs- & Verlängerungslogik:** Jeder Vertrag speichert Laufzeitende (`end_date`), Kündigungsfrist in Tagen (`notice_period_days`) sowie die daraus berechnete **späteste Kündigungsfrist (`notice_deadline`)**.
* **Automatische Warnstufen:** Der Hintergrund-Monitor (`cron_contract_monitor.php`) prüft täglich alle aktiven Verträge und löst exakt **90 Tage**, **60 Tage** und **30 Tage** vor Ablauf der Kündigungsfrist Warnmeldungen an den Vertragsverantwortlichen aus, um ungewollte automatische Vertragsverlängerungen zu verhindern.

### 2.2 Software Asset Management (SAM) & Lizenzmetriken
* **Lizenzmetriken (`LicenseMetric`):**
  * `per_user` (Named User – Zuweisung an aktive Benutzerkonten)
  * `per_device` (Gerätegebunden – Zuweisung an CMDB-Assets wie PCs/Notebooks)
  * `per_core` / `concurrent` (Server-Cores oder gleichzeitige Zugriffe).
* **Compliance-Status (Soll-Ist-Abgleich):**
  * **Compliant (Grün):** Verbrauchte Lizenzen liegen im Rahmen des gekauften Bestands (< 90 % Auslastung).
  * **Warning / Erschöpfung naht (Gelb):** Lizenzpool ist zu ≥ 90 % bis 100 % ausgeschöpft.
  * **Over-Allocated / Unterlizenziert (Rot):** Es sind mehr Installationen oder Benutzer zugewiesen, als Lizenzen erworben wurden – akutes Audit-Risiko!

### 2.3 DIN-66399-Ausmusterungsnachweis
Wird ein speichertragendes Hardware-Asset (Server, Notebook, SAN-Storage) in der CMDB auf den Status *Ausgemustert (`retired` / `decommissioned`)* gesetzt, unterstützt das Modul die Pflichterfassung der Sicherheitsstufe nach **DIN 66399** (z. B. `H-4`, `E-4`), der Seriennummer des vernichteten Datenträgers sowie der Zertifikatsnummer des Entsorgungsfachbetriebs.

---

## 3. Schritt-für-Schritt-Workflows je Rolle

### 3.1 Für Asset- & Vertragsmanager: Verträge erfassen & Fristen steuern (`/contracts`)
1. **Vertrag anlegen (`/contracts/create`):**
   * Vergib Vertragsnummer, Bezeichnung, Lieferant/Hersteller, Vertragsart, jährliche/monatliche Kosten und Kostenstelle.
   * Trage Startdatum, Laufzeitende sowie die **Kündigungsfrist in Tagen** (z. B. `90` Tage zum Laufzeitende) ein und weise den **Vertragsverantwortlichen** zu.
2. **CMDB-Assets & Lizenzen mit Vertrag verknüpfen (`/contracts/{id}`):**
   * Verknüpfe in der Vertragsakte alle abgedeckten Hardware-CIs (z. B. für Garantiewartung) oder Software-Lizenzpools.
3. **Auf Fristen-Warnungen reagieren:**
   * Im Reiter *Anstehende Kündigungsfristen* siehst du alle Verträge mit nahendem Stichtag farblich abgestuft (90/60/30 Tage). Dokumentiere deine Entscheidung (*Verlängern*, *Neu verhandeln* oder *Fristgerecht gekündigt*).

### 3.2 Für Lizenzmanager: Lizenzpools & Zuweisungen verwalten (`/licenses`)
1. **Lizenzpool anlegen (`/licenses/create`):**
   * Wähle das zugehörige Software-Produkt (CMDB Application-CI), die Lizenzmetrik (`per_user`, `per_device`, `per_core`), die erworbene Stückzahl (`total_seats`) sowie das Ablaufdatum und verknüpfe optional den Kauf-/Wartungsvertrag.
2. **Lizenzen zuweisen & freigeben (`/licenses/{id}/assign`):**
   * Weise freie Lizenzen entweder konkreten **Benutzern** oder **CMDB-Geräten** zu.
   * Scheidet ein Mitarbeiter aus oder wird ein Gerät ausgemustert, gib die Lizenz mit einem Klick auf **Zuweisung aufheben** wieder für den Pool frei.

---

## 4. Modul-Integrationen, SLAs & Benachrichtigungen

* **CMDB (`03_cmdb`):** In jeder CI-Detailansicht sind die verknüpften Wartungsverträge und zugewiesenen Softwarelizenzen direkt einsehbar.
* **Anwendungsbeschaffung (`13_app_procurement`):** Beim Abschluss (Go-Live-Transition) einer neuen Anwendungsbeschaffung legt ServiceAnker auf Wunsch per 1-Klick automatisch den initialen Vertragsdatensatz und den Software-Lizenzpool aus den Einkaufsdaten an.
* **Benachrichtigungs-Center (`00_base`):** Vertragsverantwortliche können die 90/60/30-Tage-Erinnerungsmails im Profil unter `/profile/notifications` steuern.

---

## 5. Best Practices & Häufige Fragen (FAQ)

* **Wie vermeide ich Unterlizenzierung (Over-Allocation) vor Hersteller-Audits?**  
  Prüfe regelmäßig im SAM-Dashboard (`/licenses`) die Filteransicht **„Unterlizenziert / Warnung“** und gleiche automatisierte Discovery-Funde in der CMDB mit den kaufmännisch hinterlegten Lizenzpools ab.
* **Was passiert bei der Ausmusterung eines Notebooks mit zugewiesenen Geräte-Lizenzen?**  
  Beim Wechsel des CI-Status auf *Ausgemustert* erinnert dich ServiceAnker an den DIN-66399-Nachweis und ermöglicht die sofortige Rückbuchung der gebundenen Softwarelizenzen in den freien Bestand.
