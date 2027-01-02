# Modul-Handbuch (Administration): 04. Identity & Rights Management (IRM / IGA)

> **Version:** 1.8.1  
> **Zielgruppe:** Systemadministratoren (`admin`), Berechtigungsmanager, Sicherheitsbeauftragte, Revisoren (`revisor`)  
> **Gültigkeitsbereich:** Administration des Systemmoduls `SystemModule::IRM` (`irm`) – Schalter: `module.irm.enabled` · `.env`: `MODULE_IRM_ENABLED`  
> **Verwandte Dokumente:** [Benutzer-Handbuch: IRM](../user/04_irm.md) · [Administrator-Handbuch](../../ADMIN_MANUAL.md) · [Technische Gesamtdokumentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **Identity & Rights Management (`irm`)** stellt das zentrale Identity Governance & Administration (IGA) Framework in ServiceAnker bereit. Es verwaltet die Aufbauorganisation (**Organisatorische Stellen & Vorgesetzten-Hierarchie**), den **Berechtigungskatalog (Entitlements)**, **stellenbasierte Sollkonzepte**, die zweistufige Genehmigungs-Engine (`AccessRequestService`), die **Provisionierungs-Queue** (inkl. automatischem LDAP-Gruppen-Provisioning), den **Zielsystem-Soll-Ist-Abgleich** sowie **Rezertifizierungskampagnen**.

| Verwaltungsbereich | URL-Pfad | Zuständiger Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **Organisatorische Stellen & Sollkonzepte** | `/irm/positions` (Fallback: `/admin/settings/positions`) | `PositionController` | `PositionService` (`org_positions`, `position_entitlements`, `user_positions`) |
| **Berechtigungskatalog & Kritikalität** | `/irm/entitlements` | `EntitlementController` | `IrmService` (`irm_entitlements`, `irm_user_entitlements`) |
| **Provisionierungs-Schnittstellen (Webhooks & ServiceAnker)** | `/irm/entitlements/connectors` | `ProvisioningConnectorController` | `IrmProvisioningConnectorService`, `IrmServiceAnkerConnectorService` (`irm_provisioning_connectors`) |
| **Antrags- & Freigabe-Steuerung (`IRM#`)** | `/irm/request`, `/irm/team-access`, `/irm/my-access` | `AccessRequestController` | `AccessRequestService` (`access_requests`) |
| **Provisionierungs-Queue & Auto-Provisioning** | `/irm/queue` | `ProvisioningQueueController` | `IrmProvisioningService`, `LdapService` (`irm_provisioning_queue`) |
| **Zielsystem-Import & Soll-Ist-Reconciliation** | `/irm/actual-entitlements` | `TargetSystemImportController` | `TargetSystemReconciliationService` (`irm_target_imports`, `irm_reconciliation_findings`) |
| **Rezertifizierungskampagnen (Access Reviews)** | `/irm/certification` | `CertificationController` | `CertificationService` (`irm_certification_campaigns`, `irm_certification_items`) |

### Verhalten bei Deaktivierung (`MODULE_IRM_ENABLED=false`)
Wird das IRM-Modul deaktiviert, blendet ServiceAnker alle IGA-spezifischen Menüpunkte (Katalog, Sollkonzepte, Rezertifizierung) aus. Da **organisatorische Stellen** jedoch auch für Genehmigungsworkflows und die Anwendungsbeschaffung benötigt werden, stellt `/admin/settings/positions` unter **Benutzer & Zugriff → Organisatorische Stellen** automatisch eine schlanke Fallback-Verwaltung für Stellen und deren Besetzung bereit.

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 Organisatorische Stellen & Stellen-Sollkonzepte pflegen (`/irm/positions`)
1. **Stellenhierarchie aufbauen:**
   * Lege für jede Funktion im Organigramm eine Stelle mit eindeutigem Code (z. B. `FIN-AP-01`), Bezeichnung, Abteilung und **übergeordneter Vorgesetzten-Stelle** an.
   * Die Vorgesetzten-Stelle bestimmt automatisch den **Erstgenehmiger (Stufe 1)** bei Berechtigungs- und Serviceanträgen.
2. **Sollkonzept hinterlegen:**
   * Ordne jeder Stelle die Standard-Berechtigungen zu, die jeder Inhaber dieser Funktion zwingend benötigt.
   * Nutze den integrierten **Anwendungsfilter**, um bei großen Berechtigungskatalogen gezielt einzelne Systeme zu bearbeiten (Auswahlen in ausgeblendeten Anwendungen bleiben beim Speichern erhalten).
   * Jede Änderung am Sollkonzept erfordert einen **Pflichtkommentar** (mind. 5 Zeichen) und erscheint revisionssicher in der direkt angezeigten **Änderungshistorie**. 4-Augen-geschützte ServiceAnker-Rollen im Stellen-Sollkonzept dürfen ausschließlich von Systemadministratoren hinzugefügt oder entfernt werden.
3. **Personalveränderungen erfassen (Joiner / Mover / Stellenbeendigung / Leaver):**
   * **Eintritt (Joiner):** Weise Mitarbeitern in der Detailansicht (`/irm/positions/{id}`) ihre Stelle zu. Fehlende Soll-Berechtigungen werden automatisch zur Provisionierung (`Grant`) eingereiht.
   * **Stellenwechsel (Mover):** Starte direkt über die Toolbar unter `/irm/positions` (*Stellenwechsel (Mover)*) oder direkt an einem aktiven Stelleninhaber unter `/irm/positions/{id}` (*Wechseln*) den Stellenwechsel inkl. Wechseldatum und optionaler Begründung. Die bisherige Stelle wird zum Vortag beendet, die neue Stelle ab Stichtag besetzt und das Sollkonzept-Delta sofort berechnet (neue Soll-Rechte `Grant`, nicht mehr gedeckte stellenbasierte Altrechte `Revoke`; direkte Sonderrechte bleiben erhalten).
   * **Einzelstelle beenden:** Über *Beenden* an einem aktiven Stelleninhaber unter `/irm/positions/{id}` beendest du ausschließlich diese eine Besetzung (z. B. Zweitstelle oder Vertretung), ohne weitere Stellen, Sonderrechte oder das Benutzerkonto zu beeinträchtigen.
   * **Austritt (Leaver):** Über *Austritt (Leaver)* in der Toolbar von `/irm/positions` oder *Austritt* an einem Stelleninhaber unter `/irm/positions/{id}` werden alle aktiven Stellen beendet, sämtliche aktiven und anstehenden Berechtigungen (inkl. direkter Sonderrechte) zum Entzug (`Revoke`) eingereiht und – sofern du über `user.manage` verfügst (für privilegierte Admin-/Revisor-/4AP-Konten ausschließlich Systemadministratoren, unter Wahrung des Min-2-Admin-Lockout-Schutzes) – das Benutzerkonto gleichzeitig deaktiviert.

### 2.2 Berechtigungskatalog, Provisionierungs-Schnittstellen & Auto-Provisioning (`/irm/entitlements`, `/irm/entitlements/connectors`)
1. **Berechtigung anlegen & bearbeiten:**
   * Verknüpfe die Berechtigung mit einem **CMDB-Anwendungs-CI** (dessen Fachverantwortlicher / Data Owner als **Zweitgenehmiger in Stufe 2** fungiert).
   * Wähle Kritikalität (*Niedrig*, *Mittel*, *Hoch*, *Kritisch*) und Provisionierungsart:
     * **Automatisch via LDAP/AD (`ldap_group`):** Hinterlege den Distinguished Name (`DN`) der Ziel-Active-Directory-Gruppe. Nach Freigabe fügt `cron_irm_provision.php` den Benutzer ohne manuellen Eingriff der Gruppe hinzu.
     * **REST Webhook / Externe Schnittstelle (`webhook`):** Verweist auf einen unter `/irm/entitlements/connectors` gepflegten, SSRF-/TLS-gehärteten Anwendungs-Konnektor (direkt an das CI gebunden oder global als Middleware-Gateway, mit optionalem *Bearer*-, *API-Key-Header*- oder *HMAC-SHA256*-Secret und Live-Verbindungstest). Auf der CMDB-CI-Detailseite (`/cmdb/{id}`) werden zugeordnete Konnektoren schreibgeschützt mit Direktlink angezeigt.
     * **ServiceAnker (Integriert) (`internal_serviceanker`):** Nutzt den vorbereiteten, nicht löschbaren In-Process-System-Konnektor unter `/irm/entitlements/connectors` (Steuerung, strukturierte Ziel-Auswahl, 1-Klick-Katalog-Abgleich für fehlende ServiceAnker-Berechtigungen und Live-Snapshot exklusiv für Systemadministratoren). Er startet inaktiv, verlangt eine feste CMDB-CI-Zuordnung vor Aktivierung und deckt sämtliche RBAC-Rollen (`role:<slug>`, inkl. 4-Augen-Rollen mit automatischer Übergabe an `/admin/roles` im Status *Wartet auf 4-Augen-Freigabe*, Idempotenz für Bestands-Inhaber, sofortigem `REVOKE` unter Wahrung von mindestens zwei aktiven Administratoren inkl. automatischer Stornierung offener 4-Augen-Anträge, 1:1-Konfliktschutz & Fallback `'requester'`), Service-Center-Zuweisungen (`service_center:<slug>:agent|lead` mit eigener Provenienz `source = 'irm'`) sowie benutzerdefinierte Gruppen (`group:<slug>`) ab. Hinweis: Bei aktivem LDAP-/SCIM-Rollenmapping kann der Verzeichnis-Sync Rollen beim nächsten Lauf erneut überschreiben.
     * **Manuell / Ticket-Queue (`manual_ticket`):** Erzeugt ein strukturiertes Service-Request-Ticket an den Berechtigungsmanager und verlinkt es direkt im Eintrag unter `/irm/queue`.
2. **4-Augen-Freigaben, manueller Fallback & Bereinigung hängender Jobs in `/irm/queue`:**
   * Wartet ein ServiceAnker-Auftrag auf eine zweite Freigabe (*Wartet auf 4-Augen-Freigabe*), verweist die Zeile direkt auf `/admin/roles`; Genehmigung oder Ablehnung dort schließen bzw. stornieren den Queue-Job und das Benutzer-Entitlement atomar.
   * Schlägt ein regulärer automatischer LDAP-, Webhook- oder nicht-4-Augen-ServiceAnker-Auftrag dauerhaft fehl (`FAILED`), lässt sich der Eintrag in `/irm/queue` per **„Manuell beauftragen“** revisionssicher inkl. Fehlerkontext in ein verlinktes manuelles Ticket an den Berechtigungsmanager überführen (für 4-Augen-Rollenaufträge ist der manuelle Fallback gesperrt).
   * Verbleibt ein Auftrag nach einem Worker-Abbruch länger als 15 Minuten im Status *In Bearbeitung* (`processing`), bereinigt der Provisionierungs-Worker ihn automatisch; bei ruhendem Worker (z. B. während des Wartungsmodus) lässt sich der Eintrag auch direkt per **„Zurücksetzen“** sicher freigeben.

### 2.3 Zielsystem-Abgleich (`/irm/actual-entitlements`) & Rezertifizierung (`/irm/certification`)
* **Soll-Ist-Abgleich, editierbare Import-Vorlagen & ServiceAnker-Live-Snapshot:** Importiere regelmäßig CSV-Berechtigungslisten aus Zielsystemen; unter `/irm/actual-entitlements/templates` lassen sich bestehende Spalten-Mapping-Vorlagen jederzeit anlegen, bearbeiten und löschen. Für ServiceAnker selbst können Systemadministratoren direkt unter `/irm/actual-entitlements` ohne CSV einen **Live-Ist-Snapshot** mit wählbarem Umfang (RBAC-Rollen inkl. 4AP, Service-Center inkl. vertraulicher Center, Gruppen, optional inaktive Benutzer) erfassen. Das System markiert unautorisierte **Schatten-Rechte** und verwaiste Konten zur direkten Bereinigung.
* **Rezertifizierungskampagnen, Kombi-Phasen, CI-Klassifikation & Turnus-Planung:** Lege unter `/irm/certification` manuelle Kampagnen (*Soll-Soll*, *Soll-Ist* oder zweistufig *Kombi: Soll-Soll + Soll-Ist*) an oder konfiguriere im Reiter **Turnus-Planung** (`/irm/certification?tab=schedules`, Standardfilter *Relevant: Ja & Ungeprüft*) bzw. direkt auf der CI-Detailseite (`/cmdb/{id}`) das CI-Merkmal *Verfügt über Berechtigungssystem* (*Ungeprüft*, *Ja*, *Nein* – inkl. Schutz gegen `Ja → Nein` bei aktiven IRM-Datensätzen und Pflichtbegründung) sowie feste Prüfintervalle (*Quartalsweise*, *Halbjährlich*, *Jährlich*), Kampagnentyp, Stichtag, Standard-Prüfer und Bearbeitungsfrist. In Phase 1 (*Soll-Soll*) lassen sich fehlende Soll-Berechtigungen (Stelle/Person, nur dokumentieren oder inkl. `GRANT`-Queue) und CI-Katalogrechte direkt nacherfassen (reine Soll-Nachdokumentationen auch für die eigene Person oder eigene aktive Stellen; Provisionierungs-Nacherfassungen nur bei freigeschalteter Selbstvergabe-Option und personenverschiedenem Berechtigungsmanager) oder begründet als *Null-Soll* bestätigen; bei Kombi-Kampagnen übernimmt der Übergang zu Phase 2 (*Soll-Ist*) bestätigte konforme Rechte automatisch und wertet Entzüge aus Phase 1 zeitstempel-intelligent aus. Globale Vorgaben (Standard-Frist, Soll-Ist-/Kombi-Vorwarnung, Snapshot-Aktualität, Deadline-Warnung sowie die zentrale Governance-Option *Selbstvergabe durch Fachverantwortliche zulassen* mit erzwungenem manuellem Auftrag an den Berechtigungsmanager) werden von IRM-Administratoren über **IRM-Vorgaben** in der Werkzeugleiste von `/irm/certification` gepflegt; das Deaktivieren oder Nach-hinten-Verschieben eines Turnus erfordert eine auditierte Begründung. Prüfer können offene Einträge einzeln oder gebündelt über die Sammelauswahl bestätigen oder entziehen.

---

## 3. RBAC-Berechtigungsmatrix

| Permission-Slug | Beschreibung | Standard-Rollen | 4AP-Empfehlung |
| :--- | :--- | :--- | :--- |
| `irm.request` | Eigene Berechtigungen im Self-Service beantragen und einsehen | Alle Rollen | Nein |
| `irm.approve` | Berechtigungsanträge (Vorgesetzter / Data Owner) & Rezertifizierungen entscheiden | `approver`, `teamlead`, `admin` | Optional |
| `irm.entitlements.manage` | Berechtigungskatalog und Zielsystem-Zuordnungen pflegen | `admin`, `teamlead` | **Ja** |
| `irm.positions.manage` | Organisatorische Stellen, Hierarchie und Sollkonzepte verwalten | `admin`, `teamlead` | **Ja** |
| `irm.provision` | Manuelle Provisionierungs-Queue (`/irm/queue`) abarbeiten | `agent`, `teamlead`, `admin` | Nein |
| `irm.reconcile` | Zielsystem-Ist-Daten importieren und Soll-Ist-Abweichungen bereinigen | `admin`, `teamlead` | Optional |
| `irm.certification.manage` | Rezertifizierungskampagnen anlegen, überwachen und abschließen | `admin`, `teamlead`, `revisor` (View) | **Ja** |

---

## 4. CLI-Worker, Cronjobs & Automatisierung

| CLI-Skript | Empfohlenes Intervall | Aufgabe & Funktionsweise |
| :--- | :--- | :--- |
| `cli/cron_irm_provision.php` | Alle 2–5 Minuten | Verarbeitet automatische Provisionierungs- und Entzugsaufträge (z. B. LDAP/AD-Gruppenmitgliedschaften) aus `irm_provisioning_queue`. |
| `cli/cron_irm_lifecycle.php` | Täglich (nachts) | Prüft abgelaufene befristete Berechtigungen (`valid_until`), startet fällige turnusmäßige Rezertifizierungskampagnen (Soll-Soll automatisch, Soll-Ist per Snapshot-Erinnerung bzw. Auto-Start bei aktuellem Snapshot) und versendet deduplizierte Start-, Deadline-, Eskalations- und Blocker-Hinweise über `mail_queue`. |
| `cli/seed_irm.php` | Bei Bedarf (Demo/Test) | Spielt ein vollständiges Beispiel-Organigramm mit Stellen, Sollkonzepten und Berechtigungen ein. |

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Lückenloser IGA-Audit-Trail:** Jede Änderung an einem Stellen-Sollkonzept, jede Antragsfreigabe, jeder automatische oder manuelle Provisionierungsschritt und jede Rezertifizierungsentscheidung wird unveränderbar in `audit_logs` protokolliert.
* **Troubleshooting – Automatische LDAP-Provisionierung bleibt in `/irm/queue` auf „Fehler“ stehen:**  
  Prüfe unter `/admin/ldap`, ob der konfigurierte Bind-User Schreibrechte (`write member`) auf die Organisationseinheit (OU) der Zielgruppe im Active Directory besitzt.
