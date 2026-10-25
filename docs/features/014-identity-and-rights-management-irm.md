# [F-014] Identity & Rights Management (IRM / IGA) – Stellenbasiertes Berechtigungsmanagement, Sollkonzept & Provisionierung

* **Status:** ✅ Implementiert & Getestet (Ready for Release)
* **ITIL v4 Practice:** Information Security Management, Service Request Management, Service Configuration Management (CMDB), Workforce & Talent Management
* **Verwandte Features:** [`F-003 (LDAP/LDAPS-Integration)`](003-ldap-integration-webgui.md), [`F-004 (RBAC-Administration)`](004-user-role-permission-management.md), [`M4 (CMDB & Approvals)`](../../database/migrations/004_create_cmdb_and_approvals.sql)

---

## 1. Fachliche Zielsetzung & Motivation

### Problemstellung / Ausgangslage
In vielen Unternehmen und Organisationen ist das Berechtigungsmanagement historisch gewachsen, intransparent und fragmentiert:
1. **Fehlendes Sollkonzept & Berechtigungs-Wildwuchs:** Berechtigungen werden Mitarbeitern oft ad-hoc und direkt „auf Zuruf“ zugewiesen. Bei Abteilungs- oder Aufgabenwechseln (Mover) werden alte Rechte selten entzogen („Berechtigungs-Akkumulation“), was gegen das Least-Privilege-Prinzip verstößt.
2. **Medienbrüche & fehlende Revisionssicherheit:** Anträge erfolgen unstrukturiert per E-Mail oder Chat. Es fehlt ein lückenloser, manipulationssicherer Audit-Trail (Wer hat wann welchen Zugriff genehmigt und wer hat ihn technisch umgesetzt?). Dies führt bei IT-Sicherheitsaudits (ISO 27001, TISAX, BSI IT-Grundschutz, DSGVO) regelmäßig zu schweren Beanstandungen.
3. **Schwere, unerschwingliche Drittanbieter-Suiten:** Dedizierte IGA/IAM-Systeme (SailPoint, One Identity, Saviynt) sind extrem kostenintensiv, überdimensioniert und erfordern separate Infrastrukturen.

### Zielsetzung von Feature 014
ServiceAnker wird um eine modulare **Identity & Rights Management (IRM)**-Domäne erweitert, die sich nahtlos in das bestehende ITSM-Fundament (Service-Katalog, CMDB, Approval-Engine, Revisionssicherheit, LDAP-Worker) einbettet:
* **Stellenbasiertes Rollenmodell (Job-Role-Based Access Control):** Mitarbeiter sind organisatorischen Stellen zugeordnet. Diesen Stellen sind über ein Sollkonzept pro Anwendung Standard-Berechtigungen zugewiesen.
* **Klare Verantwortlichkeiten an CIs/Anwendungen:** Jedes CI in der CMDB besitzt einen **Fachverantwortlichen** (Entscheider über Berechtigungsänderungen & Rezertifizierer) und einen **Berechtigungsmanager** (technischer Umsetzer).
* **Automatisierte Delta-Steuerung bei Personalveränderungen:** Bei Eintritt, Austritt oder Stellenwechsel ermittelt das System automatisch das Delta (Neu zu vergeben / Zu entziehen) und steuert entweder die direkte automatische Provisionierung (z. B. via LDAP) oder erzeugt koordinierte Arbeitsaufträge an die Berechtigungsmanager.
* **Periodische Rezertifizierung (Access Reviews):** Fachverantwortliche müssen regelmäßig bestätigen, ob vergebene Zugriffe weiterhin legitim sind.
* **Befristete Zugriffe:** Temporäre Berechtigungen laufen automatisiert zum Stichtag aus.

---

## 2. Kernprinzipien des Fach- & Organisationsmodells

```mermaid
graph TD
    MA[Mitarbeiter / Identität] -->|1..n zugeordnet| ST[Organisatorische Stelle]
    VORG[Disziplinarischer Vorgesetzter] -->|führt / genehmigt| ST
    
    ST -->|Sollkonzept: Standardrechte| BER[Berechtigung / Entitlement]
    MA -.->|Ausnahme: Direkte Zuweisung| BER
    
    APP[Anwendung / CI] -->|definiert| BER
    APP -->|Fachliche Verantwortung| FV[Entscheider & Rezertifizierer]
    APP -->|Berechtigungsmanager| BM[Technischer Vergeber]
    
    APP -->|Soll-Matrix| SOLL[Sollkonzept: Stelle <-> Berechtigungen]
```

### 1. Stellen-Prinzip (Organisatorische Stellen)
* **Zuordnung:** Jeder Mitarbeiter ist mindestens einer organisatorischen Stelle zugeordnet (Mehrfachzuordnung möglich, z. B. bei Stellvertretungen oder Doppelfunktionen).
* **Hierarchie:** Jede Stelle besitzt genau einen **disziplinarischen Vorgesetzten** (Führungskraft). Dadurch hängen Genehmigungsketten nicht statisch am Individuum, sondern an der Organisation. Wechselt eine Führungskraft, greift der Genehmigungsworkflow sofort für die neue Besetzung.
* **Standard-Berechtigungspfad:** Berechtigungen werden primär der Stelle zugewiesen. Mitarbeiter erben alle Berechtigungen ihrer aktiven Stellen.

### 2. Ausnahmebehandlung: Direkte Zuweisungen
* **Best Practice:** Direkte Rechtezuweisungen an Mitarbeiter sollen vermieden werden.
* **Zulässigkeit:** Direkte Zuweisungen sind als Ausnahme möglich (z. B. für zeitlich begrenzte Sonderprojekte).
* **Governance:** Direkte Zuweisungen werden in der Datenbank und GUI explizit als *Sonderrecht / Ausnahme* markiert, erfordern zwingend eine Begründung sowie ein Ablaufdatum und werden bei Rezertifizierungen gesondert hervorgehoben.

### 3. Verantwortlichkeiten an Anwendungen (CIs)
Für jedes im IRM geführte CI / jede Anwendung werden klare Rollen definiert:
* **Fachliche Verantwortung (Business/Application Owner):**
  * Entscheidet über Anträge auf Sonderberechtigungen / Abweichungen vom Sollkonzept.
  * Fungiert als Rezertifizierer im periodischen Access Review für diese Anwendung.
* **Berechtigungsmanager (Security / Access Administrator):**
  * Verantwortlich für die manuelle technische Vergabe und den Entzug von Rechten (sofern keine automatische Schnittstelle existiert).
  * Empfänger automatisierter Arbeitsaufträge bei Personalveränderungen.
* **Technische Verantwortung (System Owner/Admin):**
  * Für das IRM nachrangig; bleibt in der CMDB für Incident- und Change-Management verankert.

### 4. Sollkonzept pro Anwendung
Zu jeder Anwendung wird im IRM hinterlegt, welche Stelle welche Berechtigungen an dieser Anwendung standardmäßig besitzen soll (Soll-Matrix).

---

## 3. Beauftragung über den Service-Katalog („Berechtigungen“)

Der Antragsweg wird über eine standardisierte Leistung im Service-Katalog realisiert:

```mermaid
sequenceDiagram
    actor User as Antragsteller
    participant Cat as Service-Katalog ("Berechtigungen")
    participant Engine as IRM-Policy-Engine
    participant Vorg as Disziplinarischer Vorgesetzter
    participant Fach as Fachverantwortlicher (CI)
    participant Prov as Provisioning-Queue / Manager

    User->>Cat: 1. Anwendung auswählen (CI)
    Cat-->>User: Verfügbare Berechtigungen laden
    User->>Cat: 2. Berechtigung wählen + Zeitraum + Begründung
    Cat->>Engine: Validierung gegen Sollkonzept
    
    alt Berechtigung entspricht Sollkonzept der Stelle
        Engine->>Vorg: Standard-Approval (Disziplinarisch)
    else Abweichung / Sonderberechtigung (Direktzuweisung)
        Engine->>Vorg: Stufe 1: Disziplinarische Prüfung
        Vorg->>Fach: Stufe 2: Fachliche Freigabe (Application Owner)
    end
    
    Fach->>Engine: Genehmigt
    Engine->>Prov: Job in Provisioning-Queue oder Ticket an Berechtigungsmanager
```

1. **Geführter Dialog:**
   * **Schritt 1:** Auswahl der Anwendung (CI).
   * **Schritt 2:** Auswahl der konkreten Berechtigung(en) der gewählten Anwendung.
   * **Schritt 3:** Zuweisungsempfänger (Eigenantrag oder Antrag für Mitarbeiter einer zugeordneten Stelle).
   * **Schritt 4:** Gültigkeitsdauer (`Dauerhaft` vs. `Befristet bis Stichtag`) sowie verpflichtende `Begründung`.
2. **Mehrstufige Genehmigungslogik (Policy Engine):**
   * Handelt es sich um eine Standard-Sollberechtigung der Stelle: 1-stufige disziplinarische Freigabe (oder automatische Genehmigung nach Richtlinie).
   * Handelt es sich um eine Sonderberechtigung (Direktzuweisung / Abweichung): **4-Augen-Prinzip** aus *Disziplinarischem Vorgesetzten* der Stelle **und** *Fachverantwortlichem* der Anwendung.

---

## 4. Personalveränderungen (JML-Lebenszyklus) & Delta-Steuerung

Das System erfasst Personalveränderungen (über LDAP-Sync oder manuelle Erfassung) und stößt eine automatisierte Delta-Berechnung an:

$$\Delta = \text{Soll-Berechtigungen (Ziel-Zustand)} \setminus \text{Ist-Berechtigungen (Aktueller Zustand)}$$

```mermaid
flowchart TD
    EV[Personalveränderung erfasst] --> TYP{Art der Veränderung}
    
    TYP -- Eintritt (Joiner) --> DELTA_ADD[Ermittle alle Soll-Rechte der neuen Stelle]
    TYP -- Stellenwechsel (Mover) --> DELTA_MOV[Ermittle Delta:<br/>+ Neue Soll-Rechte<br/>- Alte nicht mehr gültige Rechte]
    TYP -- Austritt (Leaver) --> DELTA_DEL[Ermittle alle aktiven Rechte:<br/>Soll-Rechte & direkte Sonderrechte]
    
    DELTA_ADD --> ROUTE{Auto-Provisioning<br/>verfügbar?}
    DELTA_MOV --> ROUTE
    DELTA_DEL --> ROUTE
    
    ROUTE -- Ja (z. B. LDAP-Gruppe) --> AUTO[Asynchroner LDAP-Worker führt Änderung aus]
    ROUTE -- Nein (Manuelles Zielsystem) --> MAN[Erzeuge strukturierte Requests an Berechtigungsmanager der CIs]
```

### Die drei Lifecycle-Szenarien
1. **Eintritt (Joiner):**
   * Zuweisung der initialen Stelle(n).
   * Ermittlung aller Soll-Berechtigungen über alle Anwendungen hinweg.
   * Bereitstellung über automatische Connectors bzw. Erzeugung von Bereitstellungs-Aufträgen an die Berechtigungsmanager.
2. **Stellenwechsel (Mover):**
   * Mitarbeiter verlässt Stelle A und übernimmt Stelle B.
   * Neu hinzukommende Rechte werden automatisch provisioniert bzw. beauftragt.
   * Nicht mehr im Sollkonzept von Stelle B enthaltene Rechte von Stelle A werden **automatisch entzogen** bzw. als Entzugsauftrag an die Berechtigungsmanager ausgesteuert.
3. **Austritt (Leaver):**
   * Zum Stichtag werden das Benutzerkonto deaktiviert und alle zugewiesenen Rechte (sowohl stellenbasiert als auch direkte Sonderrechte) sofort entzogen.

---

## 5. Provisionierungs-Architektur: Dual-Mode (Automatisch & Manuell)

Gemäß **Architekturregel 7** (keine blockierenden I/O-Aufrufe im Web-Request) arbeitet die Provisionierung vollständig entkoppelt über eine Datenbank-Queue und Hintergrund-Worker.

```mermaid
flowchart LR
    subgraph Web["Web-Transaktion (Atomar)"]
        APP[Antrag genehmigt / JML-Event] --> DB[(irm_user_entitlements)]
        APP --> Q[(irm_provisioning_queue)]
        APP --> AUDIT[(audit_logs)]
    end
    
    subgraph Worker["Hintergrund-Prozesse (CLI)"]
        CLI[php bin/worker.php irm:provision] --> PULL[Lese anstehende Jobs]
        PULL --> ROUTE{Connector-Typ}
        ROUTE -- LDAP/AD --> AD[LDAP Connector:<br/>member-Attribut anpassen]
        ROUTE -- Manuell --> TKT[Service-Request-Ticket an<br/>Berechtigungsmanager erzeugen]
    end
```

### 1. Automatischer LDAP/AD-Connector
* **Funktionsweise:** Nutzt sichere LDAPS/StartTLS-Verbindungen und Least-Privilege-Servicekonten.
* **Aktionen:** Hinzufügen (`ldap_mod_add`) bzw. Entfernen (`ldap_mod_del`) des Benutzer-DN zum Gruppen-Attribut (`member` / `memberUid`).
* **Fehlerbehandlung:** Exponentieller Backoff bei temporärer Nichterreichbarkeit des Verzeichnisdienstes.

### 2. Manuelle Zielsysteme (Fulfillment über Berechtigungsmanager)
* Besitzt eine Anwendung keinen automatischen Connector, generiert das System automatisch einen strukturierten Request (Service Request) und weist ihn dem **Berechtigungsmanager** des betreffenden CI zu.
* Der Request enthält: Benutzerdaten, Stelle, genaue Berechtigung, Begründung und Handlungsanweisung (*„Bitte Berechtigung vergeben / entziehen“*).
* Erst nach manueller Erledigungsbestätigung durch den Berechtigungsmanager wird das Recht in ServiceAnker als *aktiv* bzw. *entzogen* geführt.

---

## 6. Rezertifizierung (Access Reviews) & Fristen-Management

### 1. Zwei Rezertifizierungsarten: Soll-Soll vs. Soll-Ist

Das System unterstützt zwei komplementäre Rezertifizierungsarten:

1. **Soll-Soll Rezertifizierung (Interne Dokumentation):**
   * Überprüft periodisch, ob die in ServiceAnker hinterlegten stellenbasierten Rechte sowie genehmigte Sonderberechtigungen (`direct_exception`) für ein CI weiterhin legitim sind.
2. **Soll-Ist Rezertifizierung (Abgleich Zielsystem-Export):**
   * Gleicht das Sollkonzept der Anwendung gegen tatsächlich vergebene Berechtigungen aus einem Zielsystem-Export (Stichtags-Snapshot) ab.
   * **Die 4 Delta-Zustände im Review:**
     * **Unberechtigt / Wildwuchs (`unauthorized`, Fokus):** Berechtigung existiert im Zielsystem, ist aber weder im Sollkonzept noch als genehmigte Ausnahme hinterlegt.
     * **Verwaiste Konten (`orphan`, Fokus):** Konto im Zielsystem kann keinem aktiven ServiceAnker-Benutzer zugeordnet werden.
     * **Fehlend (`missing`):** Laut Sollkonzept berechtigt, im Zielsystem jedoch nicht vorhanden.
     * **Konform (`conform`):** Berechtigung im Zielsystem stimmt exakt mit Sollkonzept oder aktiver Ausnahme überein.

### 2. Import & Vorlagenverwaltung für Zielsystem-Ist-Berechtigungen
* **Separater Bereich im IRM:** Unter *Identität & Rechte &rarr; Ist-Berechtigungen (Import)* (`/irm/actual-entitlements`) werden Stichtags-Snapshots und Vorlagen gepflegt.
* **Flexible Import-Vorlagen (`irm_target_import_templates`):**
  * Variable Zuordnung von Benutzer-Identifikatoren (`E-Mail`, `Benutzername/Username`, `Mitarbeiternummer/ID`) und Berechtigungs-Identifikatoren (`identifier` oder `name`).
  * Konfigurierbare CSV-Trennzeichen und optionale Kontostatus-/Gültigkeitsspalten.
* **Revisionssichere Stichtags-Snapshots (`irm_target_system_snapshots`):**
  * Jeder Import wird unveränderlich mit Rohdatenzeilen in `irm_target_system_snapshot_items` archiviert (Nachvollziehbarkeit für Prüfer nach ISO 27001 & BSI IT-Grundschutz).

### 3. Aktionen im Soll-Ist Review
* **Entziehen (Revoke):**
  * Bei unberechtigten Rechten oder verwaisten Konten wird automatisch ein strukturierter Service Request an den Berechtigungsmanager des CI (`access_manager_id`) erzeugt, um die Berechtigung im Zielsystem manuell zu entfernen.
* **Legitimieren (Regularisieren):**
  * Fachverantwortliche können ein unberechtigtes Recht direkt im Review-Dialog mit Begründung und Gültigkeitsdatum nachträglich als `direct_exception` in `irm_user_entitlements` legitimieren.

### 4. Automatische Fristenüberwachung (Lifecycle-Worker)
* Ein täglicher CLI-Worker (`php bin/worker.php irm:lifecycle`) prüft abgelaufene Fristen von befristeten Direktzuweisungen.
* Mit Ablauf des Datums wird ohne manuellen Eingriff das Deprovisioning angestoßen und revisionssicher im Audit-Log dokumentiert.

---

## 7. Geplantes Datenbank-Design (3NF & Revisionssicherheit)

```sql
-- 1. Organisatorische Stellen
CREATE TABLE org_positions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    code VARCHAR(50) NOT NULL UNIQUE,
    description TEXT NULL,
    department VARCHAR(100) NULL,
    supervisor_position_id BIGINT UNSIGNED NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    updated_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    CONSTRAINT fk_org_pos_supervisor FOREIGN KEY (supervisor_position_id) 
        REFERENCES org_positions(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Zuordnung Mitarbeiter <-> Stellen (1..n)
CREATE TABLE user_positions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    position_id BIGINT UNSIGNED NOT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 1,
    valid_from DATE NOT NULL,
    valid_until DATE NULL,
    created_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    CONSTRAINT fk_user_pos_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_user_pos_pos FOREIGN KEY (position_id) REFERENCES org_positions(id) ON DELETE RESTRICT,
    UNIQUE KEY uq_user_pos_period (user_id, position_id, valid_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Verantwortlichkeiten an Anwendungen / CIs
ALTER TABLE configuration_items 
    ADD COLUMN business_owner_id BIGINT UNSIGNED NULL AFTER owner_id,
    ADD COLUMN access_manager_id BIGINT UNSIGNED NULL AFTER business_owner_id,
    ADD CONSTRAINT fk_ci_business_owner FOREIGN KEY (business_owner_id) REFERENCES users(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_ci_access_manager FOREIGN KEY (access_manager_id) REFERENCES users(id) ON DELETE SET NULL;

-- 4. Berechtigungen an CIs / Anwendungen
CREATE TABLE irm_entitlements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ci_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    identifier VARCHAR(100) NOT NULL, -- z. B. AD-Gruppenname oder interner Rollen-Key
    description TEXT NULL,
    risk_level ENUM('low', 'medium', 'high', 'critical') NOT NULL DEFAULT 'low',
    is_auto_provisionable TINYINT(1) NOT NULL DEFAULT 0,
    provisioning_type ENUM('ldap_group', 'manual_ticket', 'webhook') NOT NULL DEFAULT 'manual_ticket',
    provisioning_target VARCHAR(255) NULL, -- z. B. CN=SG_Finance,OU=Groups,DC=corp...
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    updated_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    CONSTRAINT fk_entitlement_ci FOREIGN KEY (ci_id) REFERENCES configuration_items(id) ON DELETE RESTRICT,
    UNIQUE KEY uq_ci_entitlement (ci_id, identifier)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Sollkonzept (Stelle <-> Berechtigungen)
CREATE TABLE irm_position_entitlements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    position_id BIGINT UNSIGNED NOT NULL,
    entitlement_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    CONSTRAINT fk_pos_ent_pos FOREIGN KEY (position_id) REFERENCES org_positions(id) ON DELETE CASCADE,
    CONSTRAINT fk_pos_ent_ent FOREIGN KEY (entitlement_id) REFERENCES irm_entitlements(id) ON DELETE CASCADE,
    UNIQUE KEY uq_pos_ent (position_id, entitlement_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Ist-Zuweisungen (Wer besitzt welche Berechtigung?)
CREATE TABLE irm_user_entitlements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    entitlement_id BIGINT UNSIGNED NOT NULL,
    assignment_type ENUM('position_based', 'direct_exception') NOT NULL DEFAULT 'position_based',
    source_position_id BIGINT UNSIGNED NULL, -- Referenz falls aus Stelle geerbt
    ticket_id BIGINT UNSIGNED NULL,          -- Referenz auf den Genehmigungs-Request
    status ENUM('active', 'pending_provisioning', 'pending_revocation', 'revoked', 'expired') NOT NULL DEFAULT 'pending_provisioning',
    valid_from DATE NOT NULL,
    valid_until DATE NULL,
    last_certified_at TIMESTAMP(3) NULL,
    last_certified_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    updated_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    CONSTRAINT fk_user_ent_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_user_ent_ent FOREIGN KEY (entitlement_id) REFERENCES irm_entitlements(id) ON DELETE RESTRICT,
    CONSTRAINT fk_user_ent_pos FOREIGN KEY (source_position_id) REFERENCES org_positions(id) ON DELETE SET NULL,
    INDEX idx_user_ent_lookup (user_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Asynchrone Provisioning-Queue
CREATE TABLE irm_provisioning_queue (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_entitlement_id BIGINT UNSIGNED NOT NULL,
    action ENUM('grant', 'revoke') NOT NULL,
    status ENUM('pending', 'processing', 'completed', 'failed') NOT NULL DEFAULT 'pending',
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    error_message TEXT NULL,
    scheduled_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    processed_at TIMESTAMP(3) NULL,
    created_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    CONSTRAINT fk_prov_queue_ent FOREIGN KEY (user_entitlement_id) REFERENCES irm_user_entitlements(id) ON DELETE CASCADE,
    INDEX idx_prov_queue_status (status, scheduled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Rezertifizierungs-Kampagnen & Items
CREATE TABLE irm_certification_campaigns (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    ci_id BIGINT UNSIGNED NOT NULL,
    reviewer_id BIGINT UNSIGNED NOT NULL,
    deadline DATE NOT NULL,
    status ENUM('active', 'completed', 'cancelled') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    CONSTRAINT fk_camp_ci FOREIGN KEY (ci_id) REFERENCES configuration_items(id) ON DELETE RESTRICT,
    CONSTRAINT fk_camp_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE irm_certification_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    campaign_id BIGINT UNSIGNED NOT NULL,
    user_entitlement_id BIGINT UNSIGNED NOT NULL,
    decision ENUM('pending', 'confirmed', 'revoked') NOT NULL DEFAULT 'pending',
    comment TEXT NULL,
    decided_at TIMESTAMP(3) NULL,
    decided_by BIGINT UNSIGNED NULL,
    CONSTRAINT fk_cert_item_camp FOREIGN KEY (campaign_id) REFERENCES irm_certification_campaigns(id) ON DELETE CASCADE,
    CONSTRAINT fk_cert_item_ent FOREIGN KEY (user_entitlement_id) REFERENCES irm_user_entitlements(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 8. Rollen & Berechtigungen (RBAC im ServiceAnker)

| Rolle | Zugriffsrechte im IRM | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Stellenverwaltung, Sollkonzepte, Connector-Konfiguration, Queue-Einsicht. | `irm.admin`, `irm.positions.manage`, `irm.entitlements.manage` |
| **Fachverantwortlicher (CI)** | Verwaltung der Soll-Matrix der eigenen CIs, Freigabe von Ausnahmeanträgen, Rezertifizierung. | `irm.ci.manage_entitlements`, `irm.certification.review` |
| **Berechtigungsmanager (CI)** | Empfang und Bearbeitung manueller Zuweisungs- und Entzugs-Aufträge für die eigene Anwendung. | `irm.fulfillment.process` |
| **Führungskraft / Disziplinarvorgesetzter** | Einsicht in die Ist-Berechtigungen unterstellter Mitarbeiter, disziplinarische Freigabe von Anträgen. | `irm.team.view_rights`, `irm.requests.approve_supervisor` |
| **Requester (Mitarbeiter)** | Antrag auf Berechtigungen über den Service-Katalog für sich oder zugeordnete Stellen. | `irm.catalog.request` |
| **Revisor / Auditor** | Revisionssichere Auswertung: Soll-Ist-Abweichungen, Audit-Log, Rezertifizierungs-Historie. | `irm.audit.view`, `irm.reports.export` |

---

## 9. Revisionssicherheit & Audit-Trail (Architekturregel 5)

Jede Zustandsänderung im IRM unterliegt der strikten Pflicht zur transaktionalen Protokollierung im `AuditLogRepository`:
* **Personalveränderungen:** Welcher Mitarbeiter wurde wann welcher Stelle zugewiesen oder entzogen.
* **Sollkonzept-Modifikationen:** Wer hat Berechtigungen zu einer Stelle hinzugefügt oder entfernt.
* **Sonderberechtigungen:** Genehmigender Vorgesetzter, genehmigender Fachverantwortlicher, Genehmigungszeitpunkt, Gültigkeitsdauer und Pflicht-Begründung.
* **Rezertifizierungs-Entscheidungen:** Wer hat an welchem Datum die Fortführung eines Rechts bestätigt oder den Entzug angeordnet.
* **Technische Provisionierung:** Zeitstempel und Connector-Rückmeldung des tatsächlichen LDAP-Eintrags bzw. des manuellen Berechtigungsmanager-Tickets.

---

## 10. Nächste Schritte zur Realisierung (Phasenplan)

1. **Phase 1: Datenmodell & Organisationsstrukturen**
   * Migration der Tabellen `org_positions`, `user_positions`, Erweiterung `configuration_items` um Verantwortliche.
   * WebGUI zur Pflege der Stellen, Zuordnung von Vorgesetzten und Mitarbeitern.
2. **Phase 2: Sollkonzept & Service-Katalog-Integration**
   * Erfassung von Berechtigungen an CIs (`irm_entitlements`) und Definition der Soll-Matrix (`irm_position_entitlements`).
   * Bereitstellung der Service-Katalog-Leistung *„Berechtigung anfordern“* mit Validierungs-Engine gegen das Sollkonzept.
3. **Phase 3: Lifecycle-Engine & Provisioning-Worker**
   * Delta-Ermittlung bei Personalveränderungen (Eintritt, Stellenwechsel, Austritt).
   * Implementierung des asynchronen LDAP-Provisioning-Workers (`php bin/worker.php irm:provision`).
   * Automatisierte Erstellung von Bearbeitungs-Tickets für manuelle Berechtigungsmanager.
4. **Phase 4: Rezertifizierung & Kampagnen-Dashboard**
   * Kampagnen-Planung für Fachverantwortliche.
   * 1-Klick-Review-Dashboard (Bestätigen / Entziehen).
   * Automatischer Entzug nach Stichtag bei befristeten Direktzuweisungen.
