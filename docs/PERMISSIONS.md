# ServiceAnker – Berechtigungs- & Rollenreferenz (RBAC-Handbuch)

> **Version:** 1.8.0  
> **Zielgruppe:** Systemadministratoren, Sicherheitsbeauftragte, Revisoren & Entwickler  
> **Gültigkeitsbereich:** RBAC-Berechtigungsmodell (140 aktive Berechtigungen in 22 Funktionsmodulen, 7 ITIL-Basistypen & 4-Augen-Prinzip)  
> **Verwandte Dokumente:** [Technische Gesamtdokumentation](TECHNICAL_DOCUMENTATION.md) · [Administrator-Handbuch](ADMIN_MANUAL.md) · [Benutzer-Handbuch](USER_MANUAL.md) · [Sicherheits- & Härtungsleitfaden](hardening.md)

---

## Inhaltsverzeichnis

1. [Architektur & Funktionsweise des Berechtigungssystems (RBAC)](#1-architektur--funktionsweise-des-berechtigungssystems-rbac)
    - [1.1 Dreistufiges Autorisierungsmodell](#11-dreistufiges-autorisierungsmodell)
    - [1.2 Technische Durchsetzung (Defense-in-Depth)](#12-technische-durchsetzung-defense-in-depth)
    - [1.3 Sicherheitsinvarianten & Governance-Schutzmechanismen](#13-sicherheitsinvarianten--governance-schutzmechanismen)
2. [Die 7 ITIL-Basistypen (`UserRole`) & Standard-Systemrollen](#2-die-7-itil-basistypen-userrole--standard-systemrollen)
3. [Übersicht der 22 Berechtigungs-Module](#3-übersicht-der-22-berechtigungs-module)
4. [Detaillierte Referenz aller 140 Berechtigungen nach Modulen](#4-detaillierte-referenz-aller-140-berechtigungen-nach-modulen)
    - [4.1 Modul `ticket` – Tickets (Störungen, Anfragen & Bearbeitung)](#41-modul-ticket--tickets-störungen-anfragen--bearbeitung)
    - [4.2 Modul `approval` – Genehmigungswesen (Service Requests & CAB)](#42-modul-approval--genehmigungswesen-service-requests--cab)
    - [4.3 Modul `sla` – Fristen, Service-Level & Prioritätsübersteuerung](#43-modul-sla--fristen-service-level--prioritätsübersteuerung)
    - [4.4 Modul `change` – Enterprise Change Management (RfC & CAB)](#44-modul-change--enterprise-change-management-rfc--cab)
    - [4.5 Modul `problem` – Problem Management, Ursachenanalyse (RCA) & KEDB](#45-modul-problem--problem-management-ursachenanalyse-rca--kedb)
    - [4.6 Modul `major_incidents` – Major Incident Management (MIM) & Live-War-Room](#46-modul-major_incidents--major-incident-management-mim--live-war-room)
    - [4.7 Modul `canned_responses_macros` – Textbausteine & 1-Klick-Aktions-Makros](#47-modul-canned_responses_macros--textbausteine--1-klick-aktions-makros)
    - [4.8 Modul `cmdb` – Configuration Management Database (Inventar & Discovery)](#48-modul-cmdb--configuration-management-database-inventar--discovery)
    - [4.9 Modul `kb` – Wissensdatenbank (Knowledge Base)](#49-modul-kb--wissensdatenbank-knowledge-base)
    - [4.10 Modul `deflection` – Intelligente Einstiegssuche & Ticket-Deflection](#410-modul-deflection--intelligente-einstiegssuche--ticket-deflection)
    - [4.11 Modul `llm` – KI- & Large-Language-Model-Konfiguration](#411-modul-llm--ki---large-language-model-konfiguration)
    - [4.12 Modul `service_status` – Service-Status-Page & Störungs-Kommunikation](#412-modul-service_status--service-status-page--störungs-kommunikation)
    - [4.13 Modul `irm` – Identity & Rights Management (IGA / Berechtigungsmanagement)](#413-modul-irm--identity--rights-management-iga--berechtigungsmanagement)
    - [4.14 Modul `data` – Konfigurierbares Daten-Import- & Export-Modul](#414-modul-data--konfigurierbares-daten-import---export-modul)
    - [4.15 Modul `report` – Kennzahlen, KPI-Dashboards & Berichte](#415-modul-report--kennzahlen-kpi-dashboards--berichte)
    - [4.16 Modul `webhooks` – Webhook- & Event-Automation-Engine](#416-modul-webhooks--webhook---event-automation-engine)
    - [4.17 Modul `audit` – Revisions-Cockpit, Änderungsprotokoll & Compliance-Lesezugriffe](#417-modul-audit--revisions-cockpit-änderungsprotokoll--compliance-lesezugriffe)
    - [4.18 Modul `admin` – System-, Benutzer-, Rollen-, LDAP- & Mail-Administration](#418-modul-admin--system--benutzer--rollen--ldap---mail-administration)
    - [4.19 Modul `scim` – SCIM 2.0 Enterprise Identity Provisioning (RFC 7643 / RFC 7644)](#419-modul-scim--scim-20-enterprise-identity-provisioning-rfc-7643--rfc-7644)
    - [4.20 Modul `auth_security` – Single Sign-On (OIDC/OAuth2) & Multi-Faktor-Authentifizierung (MFA)](#420-modul-auth_security--single-sign-on-oidcoauth2--multi-faktor-authentifizierung-mfa)
    - [4.21 Modul `contract_and_license_management` – IT-Vertragsmanagement & Software-Lizenz-Compliance (SAM)](#421-modul-contract_and_license_management--it-vertragsmanagement--software-lizenz-compliance-sam)
    - [4.22 Modul `app_procurement` – Anwendungsbeschaffung & Software-Onboarding](#422-modul-app_procurement--anwendungsbeschaffung--software-onboarding)
5. [Vollständige Rollen-Berechtigungs-Matrix (Gesamtübersicht)](#5-vollständige-rollen-berechtigungs-matrix-gesamtübersicht)
6. [Roadmap-Status & Erweiterungsprozess für zukünftige Berechtigungen](#6-roadmap-status--erweiterungsprozess-für-zukünftige-berechtigungen)

---

## 1. Architektur & Funktionsweise des Berechtigungssystems (RBAC)

ServiceAnker implementiert ein striktes, revisionssicheres **Role-Based Access Control (RBAC)** nach dem **Principle of Least Privilege (PoLP)** gemäß ISO/IEC 27001, BSI IT-Grundschutz (ORP.4) und BAIT/VAIT.

### 1.1 Dreistufiges Autorisierungsmodell

Die Zugriffssteuerung trennt architektonisch zwischen dem **systemischen Grundverhalten** (ITIL-Basistyp), der **organisatorischen Rolle** und den **feingranularen Einzelberechtigungen**:

```mermaid
flowchart LR
    U["Benutzer (users)<br/>role_id"] --> R["Rolle (roles)<br/>System- oder Custom-Rolle"]
    R --> B["ITIL-Basistyp (UserRole Enum)<br/>isStaff() / isReadOnly() / isAdmin()"]
    R --> RP["Kreuztabelle (role_permissions)<br/>n:m Zuordnung"]
    RP --> P["Berechtigung (permissions)<br/>slug (z. B. ticket.work)"]
```

1. **Stufe 1 – ITIL-Basistyp ([`App\Enums\UserRole`](../app/Enums/UserRole.php)):**  
   Jede Rolle (auch jede frei angelegte Custom-Rolle) besitzt zwingend einen der 7 festen ITIL-Basistypen (`base_role`). Dieser steuert fundamentale Domänen-Eigenschaften wie Bearbeiter-Zugehörigkeit (`isStaff()`), den unveränderlichen Nur-Lese-Schutz für Prüfer (`isReadOnly()`) oder Systemadministrator-Hoheit (`isAdmin()`).
2. **Stufe 2 – Rolle (`roles` / [`App\Models\Role`](../app/Models/Role.php)):**  
   ServiceAnker liefert 6 geschützte ITIL-Systemrollen (`is_system = 1`) aus und erlaubt Administratoren unter `/admin/roles` beliebig viele eigene **Custom-Rollen** (`is_system = 0`, z. B. *„1st-Level-Support"*, *„Facility Manager"*, *„HR-Sachbearbeiter"* oder *„Datenschutzbeauftragter"*) anzulegen oder über LDAP/Active-Directory-Gruppenmappings (`ldap_group_mappings`) automatisch zuzuweisen.
3. **Stufe 3 – Feingranulare Berechtigung (`permissions` / [`App\Models\Permission`](../app/Models/Permission.php)):**  
   Jede fachliche oder administrative Aktion wird durch einen eindeutigen technischen Bezeichner (`slug` im Schema `<domäne>.<aktion>`, z. B. `ticket.assign` oder `audit.view_ip`) repräsentiert. Beim Login lädt [`AuthService`](../app/Services/AuthService.php) bzw. [`LdapAuthService`](../app/Services/LdapAuthService.php) alle der Rolle zugewiesenen Slugs in die Benutzersitzung (`Session::get('permissions')`).

### 1.2 Technische Durchsetzung (Defense-in-Depth)

Berechtigungen werden auf vier aufeinander abgestimmten Schichten geprüft:

* **Router- & Middleware-Schicht ([`App\Middleware\RbacMiddleware`](../app/Middleware/RbacMiddleware.php)):**  
  Routen in [`app/Config/routes.php`](../app/Config/routes.php) deklarieren erforderliche Rechte über den Middleware-Parameter `'can:<slug>'` (oder als ODER-Verknüpfung `'can:<slug1>,<slug2>'`). Fehlt das Recht, bricht die Anfrage vor Ausführung des Controllers mit **HTTP 403 Forbidden** ab.
* **Modul-Kopplung ([`App\Middleware\ModuleEnabledMiddleware`](../app/Middleware/ModuleEnabledMiddleware.php)):**  
  Optionale Funktionsmodule (`module:<system_module>`) prüfen vorab, ob das jeweilige Modul systemweit aktiviert ist. Selbst wenn ein Benutzer z. B. `problem.view` besitzt, bleibt der Zugriff bei deaktiviertem Modul `problem_management` gesperrt (Ausnahme: Administratoren mit `system.settings` oder `system.modules.manage` zur Konfiguration).
* **Service- & Controller-Schicht ([`App\Core\Session::hasPermission()`](../app/Core/Session.php)):**  
  Komplexe kontextabhängige Prüfungen (z. B. *„Darf der Benutzer fremde Tickets aus einem vertraulichen Service-Center sehen?"* in [`TicketTransferService`](../app/Services/TicketTransferService.php) oder *„Werden IP-Adressen im CSV-Export maskiert?"* in [`ReportingService`](../app/Services/ReportingService.php)) erfolgen direkt in der Domänenlogik.
* **Präsentations-Schicht (`views/`):**  
  Schaltflächen, Navigationspunkte ([`views/partials/sidebar.php`](../views/partials/sidebar.php)) und Formularelemente werden nur gerendert, wenn die korrespondierende Berechtigung vorliegt.

### 1.3 Sicherheitsinvarianten & Governance-Schutzmechanismen

> [!IMPORTANT] Verbindliche Sicherheitsregeln im Berechtigungskern
> Die folgenden drei Schutzmechanismen sind fest in [`RbacMiddleware`](../app/Middleware/RbacMiddleware.php), [`RoleService`](../app/Services/RoleService.php) und [`UserService`](../app/Services/UserService.php) verankert und können auch durch Administratoren nicht umgangen werden:

1. **Striktes Schreibverbot für Revisoren (`Read-Only-Invariante`):**  
   Jede Rolle mit dem Basistyp `UserRole::REVISOR` (`isReadOnly() === true`) wird in [`RbacMiddleware`](../app/Middleware/RbacMiddleware.php) bei sämtlichen zustandsverändernden HTTP-Methoden (`POST`, `PUT`, `PATCH`, `DELETE`) auf Applikationsebene mit `HTTP 403 Forbidden` abgewiesen (einzige Ausnahme: `POST /logout`). Dadurch kann einem Revisor niemals versehentlich über die Berechtigungs-Matrix Schreibzugriff erteilt werden.
2. **Unentziehbare Kernberechtigungen (`Lockout-Schutz`):**  
   Der Systemrolle `admin` können die drei Kernberechtigungen **`user.manage`**, **`role.manage`** und **`system.settings`** (`RoleService::CORE_ADMIN_PERMISSIONS`) weder über die WebGUI noch über manipulierte POST-Requests entzogen werden. Zudem verhindert [`UserService`](../app/Services/UserService.php), dass das letzte aktive Administratorkonto deaktiviert oder einer Nicht-Admin-Rolle zugewiesen wird.
3. **Technisches Vier-Augen-Prinzip (`Dual Control`) & Strikt-Rechte (`STRICT_PERMISSIONS`):**  
   Hochsensible Berechtigungen wie **`audit.view_ip`** und **`approval.override`** (beide dauerhaft in `RoleService::DUAL_CONTROL_PERMISSIONS` sowie `Session::STRICT_PERMISSIONS` verankert – ohne Admin-Wildcard) sowie sicherheitskritische Administrationsrechte (`user.manage`, `role.manage`, `system.settings`, `auth_security.manage`, `ldap.manage`, `scim.manage`, `admin.database.manage`, `mail_account.manage`, `webhook.manage`, `cmdb.external.manage`, `system.modules.manage`) sind standardmäßig dem Vier-Augen-Prinzip unterworfen (`requires_dual_control = 1`). Beim Zuweisen in der Berechtigungs-Matrix (`/admin/roles/{id}/permissions`) oder beim Entfernen der 4AP-Pflicht unter `/admin/roles/dual-control` erzeugen Änderungen einen Freigabeantrag in `permission_grant_requests` (`status = 'pending'`). Erst wenn ein **zweiter, personenverschiedener Administrator** (`reviewer_user_id !== requested_by_user_id` und `reviewer_user_id !== target_user_id`) den Antrag unter `/admin/roles` prüft und freigibt, wird die Änderung wirksam. Für `audit.view_ip` und `approval.override` ist die Aufhebung der 4AP-Pflicht technisch dauerhaft gesperrt; `approval.override` ist standardmäßig **keiner** Rolle (auch nicht `admin`) zugewiesen. Analog unterliegt **`system.modules.manage`** beim Ein-/Ausschalten von Systemmodulen dem technischen Vier-Augen-Prinzip.

---

## 2. Die 7 ITIL-Basistypen (`UserRole`) & Standard-Systemrollen

Jede Rolle in ServiceAnker basiert auf einem der 7 in [`App\Enums\UserRole`](../app/Enums/UserRole.php) definierten ITIL-Basistypen:

| Basistyp (`UserRole`) | Anzeigename | `isStaff()` | `isReadOnly()` | `isAdmin()` | Systemrolle (`roles.slug`) | Fachlicher Zweck & ITIL-Verantwortung |
| :--- | :--- | :---: | :---: | :---: | :---: | :--- |
| **`requester`** | Melder | ❌ Nein | ❌ Nein | ❌ Nein | `requester` (*Systemrolle*) | Endanwender im Self-Service-Portal. Meldet Incidents, stellt Service Requests aus dem Katalog, nutzt die Smart Search / Wissensdatenbank und verfolgt eigene Vorgänge. |
| **`agent`** | Bearbeiter | ✅ Ja | ❌ Nein | ❌ Nein | `agent` (*Systemrolle*) | Operativer 1st-/2nd-/3rd-Level-Support im Service Desk. Bearbeitet zugewiesene Tickets, verfasst interne Notizen und E-Mails, pflegt CMDB-Assets und nutzt Textbausteine/Makros. |
| **`teamlead`** | Teamleitung | ✅ Ja | ❌ Nein | ❌ Nein | `teamlead` (*Systemrolle*) | Service Owner & Teamleiter (Hybrid-Modell **„Fähigkeit × Mandat“**, `F-095`). Globale Leitungsrechte greifen fail-closed ausschließlich in Service-Centern mit explizitem Teamleitungs-Mandat (`member_role = 'lead'`); in weiteren zugeordneten Centern (`agent`) agiert die Person rein als Bearbeiter. |
| **`approver`** | Genehmiger | ❌ Nein | ❌ Nein | ❌ Nein | `approver` (*Systemrolle*) | Führungskraft, Kostenstellenverantwortlicher oder Mitglied des Change Advisory Boards (CAB). Entscheidet über Freigabeanträge bei Service Requests, Changes und IRM-Anträgen. |
| **`revisor`** | Prüfer | ❌ Nein | ✅ **Ja** | ❌ Nein | `revisor` (*Systemrolle*) | Interner IT-Prüfer, Wirtschaftsprüfer oder Datenschutzbeauftragter. Besitzt systemweiten Lesezugriff auf Tickets, Audit-Logs, Konfigurationen, IRM und Berichte, verfügt über Mitarbeiter-Self-Service (Tickets melden, eigene Rechte einsehen/beantragen) und kann Fachbereichs-Genehmigungen für unterstellte Mitarbeiter treffen. Operative Bearbeitung fremder Tickets und IT-Änderungen sind strikt unterbunden. |
| **`asset_manager`** | Inventarverwaltung | ✅ Ja | ❌ Nein | ❌ Nein | `asset_manager` (*Systemrolle*) | Vollwertige Rolle für Hardware-, Software-, Vertrags- und Lizenzverwalter (`isStaff() = true`): pflegt Configuration Items (CMDB inkl. SACM-Baselines, Drifts, Topologie & externem Sync), IT-Verträge & Software-Lizenzen (SAM inkl. DIN-66399-Ausmusterung), CMDB-Import/-Export, QR-Labels, Discovery-Scanner, Go-Live-Transitions (`procurement.transition`) sowie eigenen Mitarbeiter-Self-Service. |
| **`admin`** | Administrator | ✅ Ja | ❌ Nein | ✅ **Ja** | `admin` (*Systemrolle*) | Gesamtverantwortlicher Plattform-Administrator. Besitzt Vollzugriff auf alle System-, Sicherheits-, Benutzer-, Rollen-, Integrations- und Datenbankeinstellungen. |

> [!IMPORTANT]
> **Service-Center-gebundene Teamlead-Steuerung (`F-095`, Option A „Fähigkeit × Mandat“):**  
> Globales RBAC (`roles` / `role_permissions`) bleibt stets die **Fähigkeits-Obergrenze** – durch eine Service-Center-Zuordnung (`member_role = 'lead'`) entstehen **niemals** neue RBAC-Berechtigungen am Rollensystem vorbei. Umgekehrt werden SC-bezogene Leitungsrechte (`sla.override`, `canned_response.manage`, `macro.manage`, `template.manage`, `service_status.manage`, `problem.close`, `major_incident.declare/manage/broadcast/close`, `procurement.manage/gate.*` sowie SC-Leitungsauswertungen wie `csat.view`, `mail_monitor.view`, `report.view`, `procurement.reporting`, `vulnerability.report` ohne `service_center.view_all`) über `ServiceCenterScopeService` **fail-closed** an die Service-Center gebunden, in denen der Benutzer direkt, über eine Custom-Gruppe oder über ein LDAP-Gruppenmapping als `lead` eingetragen ist. Ausschließlich echte System-Administratoren (`role_slug === 'admin'`, nicht Custom-Rollen mit `base_role = 'admin'`) umgehen diese Mandatsprüfung. Disziplinarische IRM-Teamansichten (`/irm/team-access`) bleiben bewusst an die organisatorische Stellenhierarchie (`supervisor_position_id`) gekoppelt.

---

## 3. Übersicht der 22 Berechtigungs-Module

In der Datenbank (`permissions.module`) und in der grafischen Berechtigungs-Matrix (`/admin/roles/{id}/permissions`) sind die **140 Berechtigungen** in folgende **22 Funktionsmodule** gegliedert:

| Nr. | Modul-Schlüssel (`module`) | Anzeigename in der Berechtigungs-Matrix | Anzahl Rechte | Gekoppeltes Systemmodul (`SystemModule`) | Kurzbeschreibung des Funktionsbereichs |
| :---: | :--- | :--- | :---: | :--- | :--- |
| **1** | `ticket` | Tickets (Störungen, Anfragen, Änderungen) | **13** | `ticketing` | Erstellen, Einsehen, Bearbeiten, Zuweisen, Umklassifizieren, Bündeln, Kollaboration, Ad-hoc-Genehmigungen, Weiterleiten und Beantworten von Tickets. |
| **2** | `approval` | Genehmigungen | **2** | `ticketing` | Fachliche und finanzielle Freigabe oder Ablehnung zugewiesener Vorgänge sowie optionales 4AP-Sonderrecht für übergeordnete Ausnahmefreigaben. |
| **3** | `sla` | Fristen & Prioritäten | **1** | `sla_escalation` | Manuelle Übersteuerung berechneter Prioritäten und SLA-Ziele mit Pflichtbegründung. |
| **4** | `change` | Change Management (RfC & CAB) | **7** | `change_management` | Planung, Einreichung, Bearbeitung, CAB-Freigabe, Implementierung und Notfall-Freigabe von Infrastruktur-Changes. |
| **5** | `problem` | Problem Management & RCA | **8** | `problem_management` | Ursachenanalyse (Root Cause Analysis), Incident-Bündelung, Workaround-Broadcasts und KEDB-Pflege. |
| **6** | `major_incidents` | Major Incident Management & War-Room | **6** | `major_incidents` | Hochstufung kritischer Großstörungen, Live-War-Room-Koordination, Stakeholder-Broadcasts und PIR. |
| **7** | `canned_responses_macros` | Textbausteine & Aktions-Makros | **6** | `canned_responses_macros` | Nutzung und Pflege standardisierter Antwortvorlagen und mehrstufiger 1-Klick-Ticket-Makros. |
| **8** | `cmdb` | Inventar (CMDB & Discovery) | **11** | `cmdb` | Einsicht und Pflege von Configuration Items, Baselines, Drifts, Topologie, externer Föderierung und Discovery-Ingest-Keys. |
| **9** | `kb` | Wissensdatenbank | **2** | `knowledge_base` | Lesen, Verfassen und Veröffentlichen von Lösungsartikeln und Anleitungen in der Knowledge Base. |
| **10** | `deflection` | Suche & Lösungsvorschläge | **2** | `knowledge_base` | Nutzung der intelligenten Vorschalt-Suche (Ticket-Deflection) und Auswertung der Deflection-Quote. |
| **11** | `llm` | KI & Sprachmodelle (LLM) | **2** | *(Core / KI)* | Einsicht und Verwaltung der lokalen/hybriden LLM-Anbindung (Ollama / OpenAI-kompatibel) und KI-Tasks. |
| **12** | `service_status` | Service-Status & Wartungsfenster | **1** | `status_page` | Lesezugriff auf das Service-Health-Dashboard, geplante Wartungsfenster und aktive Störungsbanner. |
| **13** | `irm` | Identity & Rights Management (IRM) | **12** | `irm` | Stellenbasierte Soll-Berechtigungen, Berechtigungsanträge, Zielsystem-Abgleich und Rezertifizierungen. |
| **14** | `data` | Daten-Import & -Export | **6** | *(Core / Data)* | Feld-Mapping-Vorlagen, CSV/JSON/Excel-Massenimporte, Exporte und revisionssichere Import-Historie. |
| **15** | `report` | Kennzahlen & Berichte | **2** | `reporting` | Einsicht in Management-KPIs, SLA-Quoten und Export von Compliance-/Leistungsberichten (CSV/PDF). |
| **16** | `webhooks` | Webhooks & Event-Automation | **2** | `webhooks` | Outbound-Event-Webhooks (HMAC-SHA256) und Inbound-Monitoring-Tokens (Zabbix, Checkmk, Prometheus). |
| **17** | `audit` | Änderungsprotokoll & Revision | **6** | *(Core / Governance)* | Revisions-Cockpit, Append-Only Audit-Trail, ungekürzte IP-Einsicht (4-Augen) und Read-Only-Prüfrechte. |
| **18** | `admin` | System & Benutzer (Administration) | **24** | *(Core / Admin)* | Benutzer, Rollen, Service-Center, Kategorien, Vorlagen, LDAP, Mail-Server, SSL/TLS, DSGVO, Datenbank, Module & Benachrichtigungen. |
| **19** | `scim` | SCIM 2.0 Identity Provisioning | **2** | `scim` | Standardisierte REST-Endpunkte für IdP-Benutzer- und Gruppenbereitstellung (RFC 7643 / RFC 7644). |
| **20** | `auth_security` | Single Sign-On & MFA | **3** | *(Core / Security)* | OIDC Single Sign-On, rollenbasierte MFA-Erzwingung und persönliche TOTP-Zweitfaktor-Verwaltung. |
| **21** | `contract_and_license_management` | IT-Vertrags- & Lizenzmanagement (SAM) | **9** | `contract_and_license_management` | Wartungsverträge, Fristen-Monitoring, Software-Lizenzpools, Zuweisungen und Entsorgungsnachweise. |
| **22** | `app_procurement` | Anwendungsbeschaffung & Software-Onboarding | **13** | `app_procurement` | Bedarfsanträge für neue Software/SaaS, WebGUI-Blueprints, Fachbereichs-Gates (ISB, DSB, Architektur), E-Mail-Dialog, Go-Live-Transition und PDF-Dossier. |
| **$\sum$** | **22 Module** | **Gesamtbestand aktiver Berechtigungen** | **140** | | |

---

## 4. Detaillierte Referenz aller 140 Berechtigungen nach Modulen

Nachfolgend sind sämtliche **140 aktiven Berechtigungen** nach ihrem jeweiligen Funktionsmodul gruppiert beschrieben. Jede Tabelle dokumentiert den exakten technischen Slug, die offizielle Kurzbeschreibung, den konkreten fachlichen und technischen Zweck (inklusive geschützter Routen und Controller-Aktionen) sowie die Standard-Rollenzuweisung.

---

### 4.1 Modul `ticket` – Tickets (Störungen, Anfragen & Bearbeitung)

Steuert den gesamten operativen Lebenszyklus von **Incidents** (Störungen) und **Service Requests** (Serviceanfragen) im Modul `ticketing`.

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`ticket.create`** | Neue Incidents und Service Requests erstellen | Erlaubt das Öffnen der Meldeformulare und das Einreichen neuer Incidents (`GET/POST /tickets/create-incident`, `POST /tickets/incident`), Service Requests (`GET/POST /tickets/create-request`, `POST /tickets/request`) sowie Changes (`GET/POST /tickets/create-change`). Blendet im Portal und in der Sidebar die Schaltflächen zur Ticketerstellung ein. | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`ticket.view.own`** | Eigene gemeldete Tickets einsehen | Grundberechtigung für Endanwender im Self-Service-Portal (`/tickets`, `/tickets/{id}`): Erlaubt das Einsehen, Verfolgen, Kommentieren und Beantworten ausschließlich derjenigen Tickets, bei denen der angemeldete Benutzer selbst als Melder (`requester_id`) eingetragen ist. | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`ticket.view.all`** | Alle Tickets im System einsehen | Schaltet die Bearbeiter- und Prüfersicht in der Ticketliste (`/tickets`) und auf dem Dashboard (`/`) frei. Benutzer mit diesem Recht sehen nicht nur eigene Meldungen, sondern alle Tickets der ihnen zugewiesenen Service-Center (bzw. in Kombination mit `service_center.view_all` systemweit alle Tickets inkl. vertraulicher Bereiche). | `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`ticket.work`** | Tickets bearbeiten, Status ändern und interne Notizen verfassen | Zentrale operative Bearbeiter-Berechtigung: Erlaubt das Ändern des Ticketstatus entlang der State-Machine, das Verfassen interner Bearbeiternotizen (`is_internal = 1`), das Abhaken von Subtasks (`POST /tickets/{id}/subtasks/{subtaskId}/toggle`), das Übernehmen von KEDB-Workarounds (`POST /tickets/{id}/apply-workaround`), die Nutzung der KI-Ticket-Assistenten (Zusammenfassung, Triage, KB-Entwurf unter `/api/tickets/{id}/ai/*`) sowie die operative Pflege von CMDB-Einträgen und KB-Artikeln. | `agent`, `teamlead`, `admin` |
| **`ticket.assign`** | Tickets Agenten oder Gruppen zuweisen | Erlaubt das Zuweisen eines Tickets an einen konkreten Bearbeiter (`assigned_agent_id`) oder eine Bearbeitergruppe (`assigned_group`) über `POST /tickets/{id}/assign` sowie über die Sticky-Action-Bar in der Ticket-Detailansicht. | `agent`, `teamlead`, `admin` |
| **`ticket.link_master`** | Incidents zu Master/Child-Tickets bündeln | Erlaubt bei Massenstörungen das Verknüpfen einzelner Incidents (Child-Tickets) mit einem übergeordneten Master-Incident (`parent_ticket_id`), sodass Statusänderungen und Lösungen zentral über das Master-Ticket gesteuert werden können. | `agent`, `teamlead`, `admin` |
| **`ticket.transfer_center`** | Tickets an ein anderes Service-Center verschieben/übertragen | Erlaubt die fachbereichsübergreifende Weiterleitung (Enterprise Service Management, `F-002`) eines Tickets an ein anderes Service-Center (z. B. von *IT-Service* an *Personal/HR* oder *Organisation*) über `POST /tickets/{id}/transfer-center` bzw. `POST /api/tickets/{id}/transfer-center` inklusive automatischer SLA- und Nummerierungsanpassung. | `agent`, `teamlead`, `admin` |
| **`ticket.reclassify`** | Tickets zwischen Störung (Incident) und Service-Anfrage umklassifizieren | Erlaubt die revisionssichere In-Place-Umklassifizierung zwischen Service-Anfrage (`SRQ#`) und Störung (`INC#`) über `POST /tickets/{id}/reclassify`, die KI-Triage (`POST /api/tickets/{id}/ai/apply-triage`) sowie die kombinierten Eskalationsaktionen `POST /tickets/{id}/reclassify-and-declare-major` (zusätzlich `major_incident.declare` + SC-Lead-Mandat) und `POST /tickets/{id}/reclassify-and-problem` (zusätzlich `problem.create`/`problem.link_incident`, `F-117`). Vergibt eine neue typkonforme Vorgangsnummer, archiviert die Altnummer dauerhaft als Alias (`ticket_number_aliases`) und wahrt `sla.override`/`F-095` sowie alle Integritätssperren. | `agent`, `teamlead`, `admin` |
| **`ticket.collaborate`** | Weitere Personen, Gruppen, IRM-Stellen oder Service-Center zur Zuarbeit an Tickets hinzuziehen | Erlaubt Bearbeitern des federführenden Service-Centers das Hinzuziehen von Personen (inkl. Nicht-Staff-Fachexperten, ausgenommen Melder), ServiceAnker-Gruppen, LDAP-Gruppen, IRM-Stellen und anderen Service-Centern zur Zuarbeit ohne Transfer (`POST /tickets/{id}/collaborations`) sowie das Entfernen von Beteiligungen (`POST /tickets/{id}/collaborations/{collaborationId}/remove`, `F-077`). Bei vertraulichen Service-Centern ist eine ausdrückliche Bestätigung (`confidential_acknowledged`) erforderlich. | `agent`, `teamlead`, `admin` |
| **`ticket.approval.request`** | Ad-hoc-Genehmigungen während der Ticketbearbeitung anfordern und offene Anfragen stornieren | Erlaubt Bearbeitern des federführenden Service-Centers das Einholen einer oder mehrerer Ad-hoc-Genehmigungen auf Incidents und Service Requests (Person inkl. Stellvertreter, IRM-Vorgesetzter des Melders, IRM-Stelle, Custom Group, LDAP-Gruppe mit wählbarem Mehr-Augen-Quorum über `POST /tickets/{id}/approvals/request`) sowie die begründete Stornierung offener Ad-hoc-Anfragen (`POST /tickets/{id}/approvals/{approvalId}/cancel`, `F-077`). | `agent`, `teamlead`, `admin` |
| **`ticket.email.send`** | Erlaubt das Verfassen und Versenden von E-Mails aus Incidents und Requests an Melder und Dritte. | Schaltet den integrierten E-Mail-Composer in der Ticketansicht (`POST /tickets/{id}/email`, `F-013` / `F-022`) sowie den KI-Antwort-Assistenten (`POST /api/tickets/{id}/ai/suggest-reply`, `F-028`) frei, um direkt aus dem Ticket heraus ausgehende E-Mails (inkl. CC, Zitat und Anhängen) über das Service-Center-Postfach zu versenden. | `agent`, `teamlead`, `admin` |
| **`template.use`** | Vorlagen für Incidents und Service Requests anwenden | Erlaubt bei der Ticketerstellung und -bearbeitung die Auswahl und Anwendung vordefinierter Ticket- und Service-Katalog-Vorlagen (`/api/templates/{id}`, `F-001`), wodurch Pflichtfelder, Checklisten (Subtasks) und Standard-Prioritäten automatisch vorbefüllt werden. | `agent`, `teamlead`, `admin` |
| **`category.view`** | Kategorien und Service-Center-Zuordnungen einsehen | Erlaubt den Lesezugriff auf Kategorien und deren Zuordnungen zu Service-Centern über die WebGUI (`/admin/categories`) und die REST-API (`GET /api/categories`), um Vorgänge und Vorlagen korrekt zu klassifizieren (F-044). | `agent`, `teamlead`, `approver`, `revisor`, `admin` |

---

### 4.2 Modul `approval` – Genehmigungswesen (Service Requests & CAB)

Steuert formale Freigabeprozesse innerhalb von genehmigungspflichtigen Service Requests und Workflow-Schritten.

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`approval.decide`** | Service Requests und Changes genehmigen oder ablehnen | Berechtigt Führungskräfte, Kostenstellenverantwortliche, Abteilungsleiter und CAB-Mitglieder dazu, ihnen **explizit zugewiesene** (oder per aktiver Stellvertretung übertragene) offene Freigabeanfragen (`ticket_approvals`) über `POST /tickets/{id}/approvals/decide` verbindlich zu **genehmigen (`approved`)** oder mit Pflichtbegründung **abzulehnen (`rejected`)**. Jede Entscheidung wird revisionssicher im Audit-Trail protokolliert und steuert automatisch den Ticketstatus. **Wichtig (F-079):** Weder `approval.decide` noch die Rolle `admin` erlauben das pauschale Genehmigen fremder, nicht zugewiesener Freigaben. | `approver`, `revisor`, `admin` |
| **`approval.override`** | Fremde Genehmigungen, CAB-Freigaben, Beschaffungs-Gates und IRM-Rezertifizierungen übergeordnet mit Pflichtbegründung entscheiden (4-Augen-Prinzip) | **Hochsensibles Sonderrecht (Opt-In, dauerhaft 4AP-geschützt & `STRICT_PERMISSIONS`, F-079):** Ermöglicht es autorisierten Rollen, in begründeten Ausnahmefällen offene Genehmigungen in allen vier Domänen (Tickets/Service Requests inkl. Ad-hoc-Genehmigungen, Change Management/CAB, Anwendungsbeschaffung/Prüf-Gates sowie IRM-Rezertifizierungskampagnen) auch ohne direkte Zuweisung zu entscheiden. **Verbindliche Schutzinvarianten:** (1) Standardmäßig **keiner** Rolle zugewiesen (auch nicht `admin`), keine Admin-Wildcard; Vergabe erfordert zwingend das technische Vier-Augen-Prinzip (`RoleService::DUAL_CONTROL_PERMISSIONS`), das nicht deaktiviert werden kann; (2) erzwingt auch bei positiver Freigabe eine **Pflichtbegründung**; (3) Selbstgenehmigungs-Sperren und die Isolation vertraulicher Service-Center bleiben strikt aktiv (Read-Only-Revisoren ausgeschlossen); (4) zählt in Mehr-Augen-Quoren exakt als eine reguläre Einzelstimme; (5) flutet keine persönlichen Genehmigungslisten und wird über `is_override = 1`, `decision_mode = 'override'` im Audit-Log sowie ein dediziertes UI-Badge kenntlich gemacht. | `–` *(Opt-In; Vergabe nur per 4-Augen-Freigabe)* |

---

### 4.3 Modul `sla` – Fristen, Service-Level & Prioritätsübersteuerung

Schützt die berechneten Service-Level-Fristen vor unbefugter Manipulation.

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`sla.override`** | SLA-Profil oder Priorität mit Pflichtbegründung übersteuern | Standardmäßig berechnet ServiceAnker die Ticket-Priorität (`P1` bis `P4`) deterministisch aus *Auswirkung (Impact) × Dringlichkeit (Urgency)*. Diese Berechtigung erlaubt Teamleitern und Administratoren über `POST /tickets/{id}/priority`, Auswirkung, Dringlichkeit oder Priorität nachträglich manuell zu übersteuern. Hierbei erzwingt das System eine **Pflichtbegründung**, berechnet die Ziel-Deadlines (`response_due_at`, `resolution_due_at`) neu und schreibt einen unveränderlichen Audit-Log-Eintrag. | `teamlead`, `admin` |

---

### 4.4 Modul `change` – Enterprise Change Management (RfC & CAB)

Steuert das ITIL-konforme Change Management (`F-018`, Systemmodul `change_management`) inklusive Change-Kalender, Kollisionsprüfung, Phasenmodell und Notfall-Patches.

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`change.view`** | Zugriff auf Change-Übersicht, Change-Kalender und Change-Details | Erlaubt den Lesezugriff auf das Change-Management-Cockpit (`/changes`), den visuellen Change- und Wartungskalender (`/changes/calendar`), die Kollisionsprüfung (`/api/changes/conflicts`) sowie alle Detailinformationen eines Request for Change (RfC) wie Risikoanalyse, Rollback-Plan und CAB-Voten. | `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`change.create`** | Erstellen und Einreichen von Change Requests (RfC) | Erlaubt das Anlegen und Einreichen neuer Standard-, Normal- und Emergency-Changes über `/tickets/create-change` bzw. `POST /tickets/change` sowie das Ausleiten eines RfC direkt aus einem Problem-Ticket. | `agent`, `teamlead`, `admin` |
| **`change.implement`** | Durchführung, Phasenwechsel und Post-Implementation Review (PIR) von Changes | Berechtigt Change-Implementierer dazu, genehmigte Changes durch die operativen Phasen (`scheduled` $\rightarrow$ `implementing` $\rightarrow$ `pir_review` $\rightarrow$ `completed`) über `POST /tickets/{id}/change-phase` zu führen, das Implementierungsergebnis (`ChangeOutcome`) zu dokumentieren und das Post-Implementation Review (PIR) auszufüllen. | `agent`, `teamlead`, `admin` |
| **`change.manage`** | Verwaltung von Ausbringungstypen, Change-Vorlagen und Notfall-Eskalationen | Prozess-Owner-Berechtigung (Change Manager): Erlaubt die übergeordnete Steuerung aller Changes, die Verwaltung von Ausbringungstypen (`/admin/change-deployment-types`), die Koordination von CAB-Reviews sowie das Übersteuern von Phasen-Blockaden im Eskalationsfall. | `teamlead`, `admin` |
| **`change.approve_emergency`** | Eil- und Nachtrags-Freigabe für Notfallpatches (Emergency Patches) | Spezielle Eil-Kompetenz für das Emergency CAB (ECAB): Erlaubt die beschleunigte Freigabe oder die verpflichtende **nachträgliche Genehmigung (Post-hoc Approval)** von kritischen Notfall-Changes (`Emergency Change`), die zur Abwehr akuter Sicherheits- oder Produktionsausfälle sofort eingespielt werden mussten. | `teamlead`, `approver`, `admin` |
| **`change.edit`** | Bearbeiten von Change Requests, Zuweisungen, Kommentaren, Anhängen, Teilaufgaben und E-Mails | Berechtigt Bearbeiter zur fachlichen Pflege eigenständiger Changes (`/changes/{id}`), inklusive Zuweisung, Checklisten/Teilaufgaben, Dateianhängen, bidirektionalem E-Mail-Versand, SACM-CI-Attributen und optionalen Ticket-Verknüpfungen (F-071). | `agent`, `teamlead`, `admin` |
| **`change.approve`** | Genehmigen und Ablehnen von Change Requests im CAB- und Workflow-Freigabeprozess | Berechtigt Mitglieder des Change Advisory Boards (CAB) sowie Fachgenehmiger zur formalen Prüfung und Entscheidung der ihnen **zugewiesenen** (oder per aktiver Stellvertretung übertragenen) offenen Change-Freigabestufen auf `/changes/{id}` sowie in der Auftragszentrale `/orders` (F-071 / F-079). Ohne Zuweisung berechtigt weder `change.approve` noch `teamlead` oder `admin` zur Fremdentscheidung (Ausnahme nur mit explizit vergebenem 4AP-Recht `approval.override`). | `teamlead`, `approver`, `admin` |

---

### 4.5 Modul `problem` – Problem Management, Ursachenanalyse (RCA) & KEDB

Steuert das ITIL Problem Management (`F-031`, Systemmodul `problem_management`) zur nachhaltigen Beseitigung wiederkehrender Störungsursachen und zur Pflege der Known Error Database (KEDB).

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`problem.view`** | Problem-Tickets und Ursachenanalysen einsehen | Erlaubt den Lesezugriff auf das Problem-Register (`/problems`), die Detailansicht einzelner Problem-Tickets (`/problems/{id}`), die dokumentierte Ursachenanalyse (RCA), die KEDB-Einträge sowie die Such-APIs (`/api/problems/search`, `/api/problems/search-incidents`). | `agent`, `teamlead`, `revisor`, `admin` |
| **`problem.create`** | Neue Problem-Tickets erstellen | Erlaubt das Erstellen neuer Problem-Datensätze (`PRB-YYYY-NNNN`) über `GET /problems/create` und `POST /problems` – sowohl eigenständig als auch direkt aus einem bestehenden Incident heraus. | `agent`, `teamlead`, `admin` |
| **`problem.edit`** | Problem-Tickets und RCA bearbeiten | Erlaubt die Pflege der Root Cause Analysis (`POST /problems/{id}/rca`), das Ändern des Problem-Status (`POST /problems/{id}/status`), das Verknüpfen/Trennen betroffener CMDB-Assets (`POST /problems/{id}/link-asset`), das Veröffentlichen eines Known Errors in der KEDB (`POST /problems/{id}/publish-kedb`) sowie das Erzeugen eines weiterführenden Change Requests (`POST /problems/{id}/create-change`). | `agent`, `teamlead`, `admin` |
| **`problem.link_incident`** | Incidents mit Problems verknüpfen und lösen | Erlaubt Support-Agenten und Teamleitern, einzelne Incidents mit einem bestehenden Problem-Ticket zu verknüpfen oder die Verknüpfung aufzuheben (`POST /tickets/{id}/link-problem`, `POST /tickets/{id}/unlink-problem`, `POST /problems/{id}/link-incident`). | `agent`, `teamlead`, `admin` |
| **`problem.broadcast`** | Workaround an verknüpfte Incidents verteilen | Erlaubt über `POST /problems/{id}/broadcast-workaround`, einen dokumentierten KEDB-Workaround oder eine Lösung mit einem Klick gleichzeitig an **alle** mit dem Problem verknüpften offenen Incidents zu verteilen (Mass-Update inkl. Kommentar und optionaler Statusänderung). | `agent`, `teamlead`, `admin` |
| **`problem.close`** | Problem-Tickets schließen | Berechtigt zum formellen Lösen (`POST /problems/{id}/resolve`) und endgültigen Abschließen (`POST /problems/{id}/close`) eines Problem-Tickets nach erfolgreicher Ursachenbehebung. | `teamlead`, `admin` |
| **`problem.manage`** | Problem-Management vollumfänglich verwalten | Übergeordnete Prozess-Owner-Berechtigung für den Problem Manager zur uneingeschränkten Steuerung aller Problem-Datensätze und KEDB-Lebenszyklen. | `admin` |
| **`problem.delete`** | Problem-Tickets unwiderruflich löschen | Kritische Berechtigung (`POST /problems/{id}/delete`): Erlaubt das Löschen irrtümlich angelegter Problem-Tickets (sofern keine revisionsrelevanten Sperren entgegenstehen) unter vollständiger Protokollierung im Audit-Log. | `admin` |

---

### 4.6 Modul `major_incidents` – Major Incident Management (MIM) & Live-War-Room

Steuert das Krisen- und Großstörungsmanagement (`F-033`, Systemmodul `major_incidents`) inklusive Swarming-Teams, Echtzeit-War-Room und Post-Incident Review (PIR).

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`major_incident.view`** | Major Incidents und War-Rooms einsehen | Erlaubt den Zugriff auf das Major-Incident-Cockpit (`/major-incidents`), die Live-War-Room-Ansicht (`/major-incidents/{id}/war-room`), die Echtzeit-Timeline (`/api/major-incidents/{id}/timeline`) sowie das Post-Incident Review (`/major-incidents/{id}/pir`). | `agent`, `teamlead`, `revisor`, `admin` |
| **`major_incident.declare`** | Incidents zu Major Incidents hochstufen | Berechtigt Incident Manager und Teamleiter dazu, ein reguläres Incident-Ticket über `POST /tickets/{id}/declare-major` offiziell zu einem **Major Incident** (`MIM`) hochzustufen und dadurch automatisch einen dedizierten War-Room zu eröffnen. | `teamlead`, `admin` |
| **`major_incident.contribute`** | Im War-Room mitwirken und Timeline-Einträge verfassen | Erlaubt Mitgliedern des technischen Lösungsteams (Swarm-Team), im Live-War-Room eigene Diagnose-Ergebnisse, Hypothesen und Maßnahmen in die chronologische Einsatz-Timeline (`POST /major-incidents/{id}/timeline`, `POST /api/major-incidents/{id}/timeline`) einzutragen. | `agent`, `teamlead`, `admin` |
| **`major_incident.broadcast`** | Stakeholder-Broadcasts versenden | Erlaubt das Verfassen und Versenden offizieller Management- und Stakeholder-Statusmeldungen (`POST /major-incidents/{id}/broadcast`) aus dem War-Room heraus sowie die Kopplung mit Störungsbannern auf der Status-Page. | `teamlead`, `admin` |
| **`major_incident.manage`** | Major Incident Management und Swarm-Teams koordinieren | Einsatzleiter-Berechtigung (Major Incident Manager): Erlaubt das Steuern des MIM-Phasenstatus (`POST /major-incidents/{id}/status`), das Anheften (Pinnen) wichtiger Erkenntnisse in der Timeline (`POST /major-incidents/{id}/timeline/{entryId}/pin`) sowie das Hinzufügen und Entfernen von Respondern mit spezifischen Krisenrollen (`POST /major-incidents/{id}/responders`). | `teamlead`, `admin` |
| **`major_incident.close`** | Major Incidents beenden und PIR freigeben | Berechtigt zum formellen Abschluss eines Major Incidents und zum Speichern bzw. Freigeben des verbindlichen **Post-Incident Reviews (PIR)** (`POST /major-incidents/{id}/pir` inkl. Lessons Learned, Ausfallzeit-Metriken und Folge-Problems). | `teamlead`, `admin` |

---

### 4.7 Modul `canned_responses_macros` – Textbausteine & 1-Klick-Aktions-Makros

Steuert die Effizienzwerkzeuge für den Service Desk (`F-032`, Systemmodul `canned_responses_macros`).

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`canned_response.view`** | Textbausteine (Canned Responses) einsehen | Erlaubt den Lesezugriff auf die Bibliothek standardisierter Antwort-Textbausteine (`/admin/canned-responses`, `/api/canned-responses`) inklusive Platzhalter-Vorschau und Service-Center-Zuordnung. | `agent`, `teamlead`, `revisor`, `admin` |
| **`canned_response.use`** | Textbausteine im Ticket-Editor und E-Mail-Composer verwenden | Schaltet den Schnell-Picker für Textbausteine im Ticket-Kommentarfeld und im E-Mail-Composer frei (`/api/canned-responses`), inklusive automatischer Auflösung von Ticket-Variablen (z. B. `{{ticket.number}}`, `{{requester.first_name}}`). | `agent`, `teamlead`, `admin` |
| **`canned_response.manage`** | Textbausteine erstellen, bearbeiten und löschen | Erlaubt das Anlegen, Bearbeiten, Aktivieren/Deaktivieren und Löschen globaler oder Service-Center-spezifischer Textbausteine über `POST /admin/canned-responses*`. | `teamlead`, `admin` |
| **`macro.view`** | 1-Klick-Aktions-Makros und deren Aktionsketten einsehen | Erlaubt den Lesezugriff auf die konfigurierten 1-Klick-Makros und deren hinterlegte Aktionssequenzen unter `/admin/macros` und `/api/macros`. | `agent`, `teamlead`, `revisor`, `admin` |
| **`macro.use`** | 1-Klick-Aktions-Makros auf Tickets ausführen | Erlaubt Bearbeitern, ein mehrstufiges Aktions-Makro (z. B. *„Status auf Gelöst setzen + Standardantwort einfügen + an 2nd-Level übergeben"*) mit einem einzigen Klick über `POST /tickets/{id}/apply-macro` bzw. `POST /api/tickets/{id}/apply-macro` transaktional auf ein Ticket anzuwenden. | `agent`, `teamlead`, `admin` |
| **`macro.manage`** | 1-Klick-Aktions-Makros erstellen, bearbeiten und löschen | Erlaubt das Erstellen, Ändern, Aktivieren/Deaktivieren und Löschen von Makro-Definitionen und Aktionsketten über `POST /admin/macros*`. | `teamlead`, `admin` |

---

### 4.8 Modul `cmdb` – Configuration Management Database (Inventar & Discovery)

Steuert die Verwaltung von Hardware-, Software-, Netzwerk- und Infrastruktur-Assets (`Configuration Items`, `F-010`, Systemmodul `cmdb`).

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`cmdb.view`** | Configuration Items (Assets) und Abhängigkeiten einsehen | Erlaubt den Lesezugriff auf das CMDB-Inventarverzeichnis (`/cmdb`), die Asset-Detailansicht (`/cmdb/{id}`) inkl. Topologie-/Abhängigkeitsbaum (`ci_relationships`), das Configuration-Health-Dashboard (`/cmdb/health`, lesend, F-113), den Druck von QR-/Barcode-Etiketten (`/cmdb/{id}/label`) sowie die mobile Scan-Ansicht (`/cmdb/scan/{assetTag}`). | `agent`, `teamlead`, `approver`, `revisor`, `asset_manager`, `admin` |
| **`cmdb.manage`** | Configuration Items anlegen und bearbeiten | Erlaubt die vollständige Verwaltung von Configuration Items, die Pflege von typspezifischen JSON-Attribut-Vorlagen (`/admin/cmdb/templates`, `/admin/cmdb/templates/{type}`) sowie die Verwaltung der API-Schlüssel für externe Discovery-Scanner (`/admin/cmdb/api-keys`). | `agent`, `teamlead`, `asset_manager`, `admin` |
| **`cmdb.api_ingest`** | CMDB Ingest-API für Discovery-Scanner nutzen | Technische Berechtigung für das automatisierte Einspielen von Hardware- und Software-Inventardaten über die REST-Schnittstelle `POST /api/v1/cmdb/ingest` (z. B. durch Lansweeper, Microsoft Intune, OCS Inventory oder Ansible Facts). | `asset_manager`, `admin` |
| **`cmdb.baseline_manage`** | Konfigurations-Baselines anlegen, einfrieren, freigeben und vergleichen | Erlaubt das Erstellen und Verwalten von Soll-Konfigurationsständen (`/cmdb/baselines`), das Genehmigen von Baselines (`POST /cmdb/baselines/{id}/approve`) und das Berechnen von Side-by-Side Diffs (`/cmdb/baselines/{id}/diff`, F-043). | `teamlead`, `approver`, `admin` |
| **`cmdb.drift_manage`** | Erkannte Configuration Drifts auflösen, akzeptieren oder korrigieren | Berechtigt im Drift-Cockpit (`/cmdb/drifts`, `POST /cmdb/drifts/{id}/resolve`) zur Behebung unautorisierter Änderungen durch Soll-Übernahme in die Baseline oder Rückabwicklung (F-043). | `admin` |
| **`cmdb.drift_view`** | Erkannte Configuration Drifts und Abweichungen einsehen | Erlaubt das Einsehen offener und historischer Configuration Drifts im Cockpit (`/cmdb/drifts`) sowie der Drift-Warnungen an einzelnen CIs (F-043). | `agent`, `teamlead`, `revisor`, `admin` |
| **`cmdb.policy_manage`** | Configuration Health & Policy-Regeln verwalten und manuell ausführen | Erlaubt das Anlegen, Bearbeiten, Aktivieren/Deaktivieren und Löschen (eigener) CMDB-Prüfregeln (`POST /cmdb/health/rules*`) sowie das Ausführen manueller Policy-Audits (`POST /cmdb/health/run`, F-043, F-113). Lesezugriff auf `/cmdb/health` besteht bereits über `cmdb.view`. | `teamlead`, `asset_manager`, `admin` |
| **`cmdb.topology_view`** | Interaktive Topologie- und Blast-Radius-Karten einsehen | Erlaubt den Zugriff auf den interaktiven Topologie-Graphen (`/cmdb/{id}/topology`, `/api/v1/cmdb/{id}/topology`) und die Blast-Radius-Kaskadenanalyse (F-043). | `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`cmdb.external.manage`** | Externe CMDB-Connectors verwalten und Credentials pflegen | Erlaubt die vollständige Verwaltung externer CMDB-Verbindungen (`/admin/cmdb/external`), das Anlegen/Bearbeiten von Providern (z. B. i-doit), Hinterlegen verschlüsselter API-Tokens und Konfigurieren von Abrufintervallen (F-045). | `admin` |
| **`cmdb.external.sync`** | Manuelle CMDB-Synchronisation auslösen und Status prüfen | Erlaubt das Auslösen manueller Inbound-Synchronisationen (`POST /admin/cmdb/external/{id}/sync-now`) sowie das Einsehen von Synchronisationsstatus und Verbindungsdiagnosen (F-045). | `teamlead`, `admin` |
| **`cmdb.external.resolve_conflicts`** | CMDB-Attributkonflikte einsehen und auflösen | Berechtigt zum Einsehen der Konfliktliste (`/admin/cmdb/external/conflicts`) und zur Durchführung manueller Konfliktauflösungen (`local_wins`, `remote_wins`, `ignore`, F-045). | `teamlead`, `admin` |
| **`location.view`** | Standorte, Gebäude, Etagen und Räume einsehen | Gewährt Lesezugriff auf den modulunabhängigen Bereich **Standorte & Räume** (`/locations`, `LocationController`, F-126) inkl. Hierarchie und Verwendungszählern. | `agent`, `teamlead`, `asset_manager`, `revisor`, `admin` |
| **`location.manage`** | Standorte, Gebäude, Etagen und Räume anlegen, bearbeiten, deaktivieren und löschen | Erlaubt die vollständige Pflege der Standort-Hierarchie (`POST /locations*`, F-126) – bewusst entkoppelt von `system.settings` und `cmdb.manage`, damit z. B. das Facility Management Standorte über eine eigene Rolle pflegen kann. | `asset_manager`, `admin` |

---

### 4.9 Modul `kb` – Wissensdatenbank (Knowledge Base)

Steuert den Zugriff auf Lösungsartikel, FAQs und Anleitungen (`knowledge_base`).

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`kb.view`** | Wissensdatenbank-Artikel lesen | Erlaubt das Durchsuchen und Lesen von Artikeln in der Wissensdatenbank (`/kb`, `/kb/{id}`) sowie das Abgeben einer Hilfreich-Bewertung (`POST /kb/{id}/helpful`). Hinweis: Melder (`requester`) sehen ausschließlich als öffentlich (`is_public = 1`) markierte Artikel, während interne Rollen auch interne Runbooks (`is_public = 0`) einsehen können. | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`kb.manage`** | Wissensdatenbank-Artikel verfassen und veröffentlichen | Erlaubt das Erstellen, Bearbeiten und Veröffentlichen von Wissensdatenbank-Artikeln (`POST /kb`) inklusive Schlagwort-Pflege (`keywords`) für die Ticket-Deflection sowie die Übernahme KI-generierter Artikelentwürfe aus gelösten Tickets. | `agent`, `teamlead`, `admin` |

---

### 4.10 Modul `deflection` – Intelligente Einstiegssuche & Ticket-Deflection

Steuert die KI- und Volltext-gestützte Vorschalt-Suche zur Vermeidung unnötiger Tickets (`F-012`).

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`deflection.use`** | Intelligente Einstiegssuche und Ticket-Deflection nutzen | Erlaubt die Nutzung der intelligenten Echtzeit-Suche (`/api/smart-search`, `/api/deflection`) vor der Ticketerstellung sowie das Bestätigen *„Dieser Artikel hat mein Problem gelöst"* (`POST /api/deflection/track`), wodurch ein Ticket vermieden wird. | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`deflection.view`** | Statistiken und Logs zur Ticket-Deflection einsehen | Erlaubt Teamleitern, Revisoren und Administratoren die Einsicht in die Deflection-Auswertungen (`deflection_logs`): Welche Suchbegriffe wurden eingegeben, welche KB-Artikel haben erfolgreich Tickets verhindert und wo bestehen Wissenslücken? | `teamlead`, `revisor`, `admin` |

---

### 4.11 Modul `llm` – KI- & Large-Language-Model-Konfiguration

Steuert die Konfiguration des modularen KI-Kerns (`F-012`, `F-027`, `F-028`) nach den 6 KI-Governance-Leitplanken ([`docs/ai_guidelines.md`](ai_guidelines.md)).

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`llm_config.view`** | LLM-Konfiguration und Test-Status einsehen | Erlaubt den Lesezugriff auf die konfigurierten Sprachmodelle (On-Premise Ollama / OpenAI-kompatible Endpunkte), Timeout-Parameter, Modellzuweisungen je KI-Task (`AiTask`) und den Verbindungsstatus unter `/admin/llm`. | `teamlead`, `revisor`, `admin` |
| **`llm_config.manage`** | LLM-Konfiguration für Smart Search und Intent Detection verwalten | Erlaubt das Konfigurieren von LLM-Endpunkten, API-Keys (AES-256-GCM verschlüsselt), Temperatur- und Token-Limits, das Anpassen oder Zurücksetzen aufgabenspezifischer System-Prompts (`POST /admin/llm/task`, `POST /admin/llm/task/reset-prompt`) sowie das Ausführen von Live-Modelltests (`/api/admin/llm/test-connection`, `/api/admin/llm/test-task`). | `admin` |

---

### 4.12 Modul `service_status` – Service-Status-Page & Störungs-Kommunikation

Steuert die Sichtbarkeit des zentralen Service-Health-Dashboards (`F-009`, Systemmodul `status_page`).

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`service_status.view`** | Status-Page, Wartungen und Störungen einsehen | Erlaubt den Zugriff auf die Verwaltungs- und Übersichtsmaske der überwachten IT-Services, geplanten Wartungsfenster und aktiven Incident-Broadcast-Banner unter `GET /admin/services` (zusätzlich zur öffentlichen Status-Page `/status`). | `agent`, `teamlead`, `revisor`, `admin` |

*(Hinweis: Das schreibende Gegenstück `service_status.manage` ist im Modul [`admin`](#418-modul-admin--system--benutzer--rollen--ldap---mail-administration) verortet.)*

---

### 4.13 Modul `irm` – Identity & Rights Management (IGA / Berechtigungsmanagement)

Steuert das Enterprise Identity Governance & Administration Modul (`F-014` & `F-032`, Systemmodul `irm`) für stellenbasierte Soll-Berechtigungen, Antrags-Workflows, Zielsystem-Abgleiche und periodische Rezertifizierungen.

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`irm.catalog.request`** | Berechtigungen über den Service-Katalog anfordern | Erlaubt Mitarbeitenden, über das IRM-Self-Service-Portal (`GET/POST /irm/request`) Einzelberechtigungen (`Entitlements`) für sich oder Dritte zu beantragen sowie die eigenen aktiven Berechtigungen unter `/irm/my-access` einzusehen. | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`irm.team.view_rights`** | Ist-Berechtigungen unterstellter Mitarbeiter einsehen | Erlaubt Führungskräften und Teamleitern unter `GET /irm/team-access`, sämtliche aktuell zugewiesenen Berechtigungen (`user_entitlements`) der Mitarbeiter ihrer Abteilung bzw. ihres Teams transparent einzusehen. | `teamlead`, `admin` |
| **`irm.requests.approve_supervisor`** | Disziplinarische Freigabe von Berechtigungsanträgen | Berechtigt Vorgesetzte und Genehmiger dazu, im mehrstufigen IRM-Antragsworkflow die disziplinarische Erstfreigabe (Supervisor Approval) für beantragte Systemrechte zu erteilen oder abzulehnen. | `teamlead`, `approver`, `revisor`, `admin` |
| **`irm.ci.manage_entitlements`** | Soll-Matrix eigener CIs verwalten und Ausnahmen freigeben | Berechtigung für **System-/Application-Owner (CI-Verantwortliche)**: Erlaubt den Zugriff auf `GET /irm/entitlements`, die Pflege der Berechtigungsprofile ihrer verantworteten Systeme sowie die fachliche Freigabe von Einzelausnahmen außerhalb der Stellen-Soll-Matrix. | `teamlead`, `admin` |
| **`irm.entitlements.manage`** | Berechtigungen an CIs und Soll-Matrix verwalten | Erlaubt das systemweite Anlegen und Bearbeiten von Berechtigungsdefinitionen (`entitlements`, inkl. Risikoklasse `IrmRiskLevel`, Provisioning-Typ und kritischer Funktionstrennung / SoD) über `POST /irm/entitlements` und `POST /irm/entitlements/{id}`. | `admin` |
| **`irm.positions.manage`** | Organisatorische Stellen anlegen, pflegen und Mitarbeiter zuordnen | Erlaubt die Verwaltung organisatorischer Stellen (`org_positions`) unter `/irm/positions*` (sowie im Fallback `/admin/settings/positions*`): Anlegen und Bearbeiten von Stellenprofilen, Zuweisen von Mitarbeitern (`POST .../assign`, Joiner), Stellenwechsel (`POST .../mover` & `POST .../{id}/mover`, Mover), Beenden einzelner Stellenbesetzungen (`POST .../{id}/end-assignment`), Erfassen von Austritten (`POST .../leaver` & `POST .../{id}/leaver`, Leaver; die optionale Konto-Deaktivierung erfordert zusätzlich `user.manage` bzw. System-Admin für privilegierte Konten) und Synchronisieren der stellenbasierten Soll-Berechtigungen (`POST /irm/positions/{id}/sync-entitlements`). | `admin` |
| **`irm.fulfillment.process`** | Manuelle Zuweisungs- und Entzugs-Aufträge bearbeiten | Berechtigt Bearbeiter und Administratoren zum Zugriff auf die Provisionierungs-Queue (`/irm/queue`, `POST /irm/queue/{id}/retry`, `POST /irm/queue/run-batch`) sowie die Auftragsübersicht (`/orders`), um Vergabe- (`GRANT`) und Entzugsaufträge (`REVOKE`) in Zielsystemen umzusetzen. | `agent`, `admin` |
| **`irm.certification.review`** | Periodische Rezertifizierungen (Access Reviews) durchführen | Berechtigt Prüfer, Vorgesetzte und Systemverantwortliche dazu, Rezertifizierungskampagnen unter `/irm/certification*` einzusehen, zu starten und für jede Einzelberechtigung verbindlich zu entscheiden (`Confirm` / `Revoke` über `POST /irm/certification/{id}/decide` bzw. Regularisierung über `POST /irm/certification/{id}/regularize`). | `teamlead`, `approver`, `revisor` *(Read-Only)*, `admin` |
| **`irm.target_systems.import`** | Zielsystem-Ist-Berechtigungen importieren und Vorlagen verwalten | Erlaubt unter `/irm/actual-entitlements*` (`F-032`) das Hochladen von Ist-Berechtigungs-Snapshots aus externen Zielsystemen (AD, SAP, Datenbanken), die Pflege von Import-Mapping-Vorlagen sowie den automatischen **Soll-Ist-Delta-Abgleich (Reconciliation)** zur Aufdeckung von Schatten-Berechtigungen (*Orphaned / Unmanaged Rights*). | `teamlead`, `admin` |
| **`irm.audit.view`** | Revisionssichere IRM-Auswertungen und Rezertifizierungs-Historie einsehen | Gewährt Revisoren und Prüfern vollständigen Lesezugriff auf alle historischen Berechtigungszuweisungen, Rezertifizierungs-Entscheidungen, Soll-Ist-Abweichungen und SoD-Konflikte. | `revisor`, `admin` |
| **`irm.reports.export`** | IRM-Berichte und Soll-Ist-Abweichungen exportieren | Erlaubt den Export von IRM-Compliance-Nachweisen, Rezertifizierungsprotokollen und Berechtigungsmatrizen als CSV/PDF für externe Wirtschaftsprüfungen. | `revisor`, `admin` |
| **`irm.admin`** | Vollzugriff: Stellenverwaltung, Sollkonzepte, Connector-Konfiguration, Queue-Einsicht | Übergeordnete IGA-Administrator-Berechtigung, die im gesamten IRM-Modul sämtliche Verwaltungs-, Konfigurations- und Queue-Steuerungsfunktionen freischaltet. | `admin` |

---

### 4.14 Modul `data` – Konfigurierbares Daten-Import- & Export-Modul

Steuert den generischen Massen-Datenimport und -export (`F-017`, `F-134`) mit hybrider Berechtigungssteuerung (Domain-RBAC + granulare Zielobjekt-Matrix unter `/data/permissions`), Schnell-Import mit Spalten-Auto-Mapping, Schnell-Export inkl. Filtern, 1-Klick-Musterdateien, Dry-Run-Vorschau und Transaktionssteuerung.

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`data.templates.manage`** | Import- und Export-Vorlagen für alle Bereiche verwalten | Erlaubt das Anlegen, Bearbeiten und Löschen wiederverwendbarer Spalten-Mapping- und Filter-Vorlagen unter `/data/templates/*` und `POST /data/templates` für die jeweils freigegebenen Fachbereiche und Zielobjekte. | `admin` |
| **`data.policies.manage`** *(4AP)* | Granulare Zielobjekt-Berechtigungsmatrix für Import, Export und Vorlagen je Rolle verwalten | Ermöglicht das Konfigurieren und Zurücksetzen zielobjektfeiner Import-, Export- und Vorlagen-Freigaben je Rolle unter `/data/permissions` (`POST /data/permissions`, `POST /data/permissions/reset`). Unterliegt standardmäßig dem Vier-Augen-Prinzip. | `admin` |
| **`data.history.view`** | Verlauf und Prüfprotokolle aller Datenimporte einsehen | Erlaubt den Zugriff auf das revisionssichere Import-Archiv (`/data/history`), inklusive Download der eingespielten Original-Quelldatei (`/data/history/{id}/source`) sowie des detaillierten Zeilen-Fehlerprotokolls (`/data/history/{id}/errors`), gefiltert nach den erlaubten Fachbereichen und Zielobjekten (Revisoren erhalten zusätzlich Leseansicht auf `/data/permissions`). | `teamlead`, `revisor`, `asset_manager`, `admin` |
| **`data.cmdb.import`** | Configuration Items und Inventardaten importieren | Berechtigt im Import-Assistenten (`/data/import`, inkl. Schnell-Import & Musterdatei) zum Massenimport und Update von CMDB-Objekten aus CSV-/JSON-Dateien (optional weiter einschränkbar je Zielobjekt via `/data/permissions`). | `asset_manager`, `admin` |
| **`data.cmdb.export`** | Configuration Items und Inventardaten exportieren | Berechtigt im Export-Center (`/data/export`, inkl. Schnell-Export & Filter) zum strukturierten Export von CMDB-Inventardaten. | `teamlead`, `asset_manager`, `admin` |
| **`data.locations.import`** | Hierarchische Standorte, Gebäude, Etagen und Räume importieren | Berechtigt zum Massenimport und Update hierarchischer Standorte im Fachbereich *Standorte & Räume* (optional je Zielobjekt steuerbar via `/data/permissions`). | `asset_manager`, `admin` |
| **`data.locations.export`** | Hierarchische Standorte, Gebäude, Etagen und Räume exportieren | Berechtigt zum strukturierten Export der Standort-Hierarchie im Export-Center. | `teamlead`, `asset_manager`, `admin` |
| **`data.irm.import`** | Stellen und Berechtigungen (IRM) importieren | Berechtigt im Import-Assistenten (`/data/import`) zum Massenimport von organisatorischen Stellen, Berechtigungsprofilen und Zuordnungen für das IRM-Modul (zielobjektfein trennbar via `/data/permissions`). | `admin` |
| **`data.irm.export`** | Stellen und Berechtigungen (IRM) exportieren | Berechtigt im Export-Center (`/data/export`) zum Export von IRM-Stellenplänen, Soll-Matrizen und Berechtigungszuweisungen. | `teamlead`, `admin` |
| **`data.contracts.import`** | Verträge und Software-Lizenzen importieren | Berechtigt zum Massenimport und Update von IT-Verträgen und Software-Lizenzen im Fachbereich *Verträge & Lizenzen*. | `asset_manager`, `admin` |
| **`data.contracts.export`** | Verträge und Software-Lizenzen exportieren | Berechtigt zum strukturierten Export von Verträgen und Software-Lizenzen. | `teamlead`, `asset_manager`, `admin` |
| **`data.users.import`** *(4AP)* | Benutzer-Stammdaten und benutzerdefinierte Gruppen importieren | Berechtigt zum Massenimport von Benutzer-Stammdaten und benutzerdefinierten Gruppen (stets ohne Passwort-Übernahme und ohne 4-Augen-Privilegieneskalation). Unterliegt standardmäßig dem Vier-Augen-Prinzip. | `admin` |
| **`data.users.export`** | Benutzer-Stammdaten und benutzerdefinierte Gruppen exportieren | Berechtigt zum Export von Benutzer-Stammdaten und Gruppenmitgliedschaften (ohne Passwort-Hashes oder MFA-Secrets). | `admin` |
| **`data.knowledge.import`** | Wissensdatenbank-Artikel importieren | Berechtigt zum Massenimport und Update von Wissensdatenbank-Artikeln. | `admin` |
| **`data.knowledge.export`** | Wissensdatenbank-Artikel exportieren | Berechtigt zum strukturierten Export von Wissensdatenbank-Artikeln. | `teamlead`, `admin` |
| **`data.service_desk.import`** | Service-Desk-Stammdaten importieren | Berechtigt zum Massenimport von Ticket-Kategorien, Textbausteinen und Service-Center-Stammdaten. | `admin` |
| **`data.service_desk.export`** | Service-Desk-Stammdaten exportieren | Berechtigt zum strukturierten Export von Service-Desk-Stammdaten. | `admin` |

---

### 4.15 Modul `report` – Kennzahlen, KPI-Dashboards & Berichte

Steuert das Management-Reporting und die SLA-Auswertungen (Systemmodul `reporting`).

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`report.view`** | KPI-Dashboards und SLA-Auswertungen einsehen | Erlaubt die Einsicht in Leistungs- und SLA-Metriken (MTTR, First-Response-Time, SLA-Einhaltungsquote nach Priorität und Service-Center, Ticketvolumen-Trends). | `teamlead`, `revisor`, `admin` |
| **`report.export`** | Berichte als CSV oder PDF exportieren | Erlaubt das Generieren und Herunterladen von Management- und Prüfberichten im CSV- oder druckoptimierten PDF-Format (`/reports/export`). | `teamlead`, `revisor`, `admin` |

---

### 4.16 Modul `webhooks` – Webhook- & Event-Automation-Engine

Steuert ausgehende Event-Webhooks und eingehende Monitoring-Alarme (`F-011`, Systemmodul `webhooks`).

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`webhook.view`** | Webhook-Konfigurationen, Logs und Queue-Status einsehen | Erlaubt den Lesezugriff auf das Webhook-Cockpit (`GET /admin/webhooks`), die abonnierten Domain-Events, die Zustell-Historie (HTTP-Statuscodes, Payloads, Retry-Zähler) sowie die konfigurierten Inbound-Monitoring-Tokens. | `teamlead`, `revisor`, `admin` |
| **`webhook.manage`** | Webhook-Abonnements pflegen, Inbound-API-Tokens verwalten, Webhook-Queue überwachen | Erlaubt das Anlegen, Bearbeiten, Testen und Löschen ausgehender Webhooks (`POST /admin/webhooks*` inkl. HMAC-SHA256 Secret-Konfiguration), das erneute Zustellen fehlgeschlagener Queue-Einträge (`POST /admin/webhooks/queue/{id}/retry`) sowie das Erstellen und Sperren von API-Tokens für externe Monitoring-Systeme wie Zabbix, Checkmk oder Prometheus (`POST /admin/webhooks/tokens*`). | `admin` |

---

### 4.17 Modul `audit` – Revisions-Cockpit, Änderungsprotokoll & Compliance-Lesezugriffe

Bündelt sämtliche Berechtigungen für die interne/externe Revision, Compliance-Prüfung und den Datenschutz.

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`audit.view`** | Revisionssicheren Audit-Trail durchsuchen und prüfen | Schaltet den Zugriff auf das **Änderungsprotokoll** (`GET /audit`), das dedizierte **Revisions-Cockpit** (`GET /revisor`), die Berichte (`GET /reports`, `GET /reports/export`, `GET /api/kpi`) sowie das Audit-Log-Widget auf dem Dashboard frei. Erlaubt das Filtern aller Systemaktionen nach Entität, Zeitraum, Akteur und Aktion inkl. JSON-Diff (`old_values` vs. `new_values`). **Wichtig:** Ohne das Zusatzrecht `audit.view_ip` werden IP-Adressen hierbei datenschutzkonform maskiert angezeigt (z. B. `192.168.178.xxx`). | `revisor`, `admin` |
| **`audit.view_ip`** | Einsicht in ungekürzte IP-Adressen im Änderungsprotokoll und Revisions-Cockpit (Vier-Augen-Prinzip) | **Hochsensible Datenschutz-Berechtigung (`Dual Control`):** Schaltet im Änderungsprotokoll (`/audit`), im Revisions-Cockpit (`/revisor`) und in Audit-CSV-Exporten (`ReportingService`) die Anzeige **ungekürzter IPv4-/IPv6-Adressen** zur forensischen Nachverfolgung frei. **Besonderheit:** Unterliegt zwingend dem technischen Vier-Augen-Prinzip (`RoleService::DUAL_CONTROL_PERMISSIONS`) – eine Neuvergabe an eine Rolle erfordert die explizite Freigabe durch einen zweiten Administrator! | `admin` *(Neuvergabe nur per 4-Augen-Freigabe)* |
| **`service_center.view_all`** | Systemweiter Lesezugriff auf alle Service-Center | Hebt die mandantenähnliche Sichtbarkeits-Isolation zwischen Service-Centern (`F-002`) für Prüfzwecke auf: Benutzer mit diesem Recht können in Ticketlisten und im Ticket-Transfer auch Vorgänge aus Service-Centern einsehen, denen sie nicht persönlich als Bearbeiter zugeordnet sind (einschließlich als vertraulich markierter Bereiche wie *HR*). | `revisor`, `admin` |
| **`template.view`** | Vorlagen-Konfiguration und Änderungen einsehen | Erlaubt den Lesezugriff auf die konfigurierten Incident- und Service-Katalog-Vorlagen (`GET /admin/templates`, `F-001`) sowie die Change-Ausbringungstypen (`GET /admin/change-deployment-types`, `F-018`) zur Überprüfung von Pflichtfeldern, Genehmigungs-Flags und Workflow-Schemata. | `agent`, `teamlead`, `revisor`, `admin` |
| **`mail_account.view`** | Revisionssicherer Lesezugriff auf E-Mail-Postfächer | Erlaubt den Lesezugriff auf die angebundenen Microsoft-Graph- und IMAP/SMTP-Postfächer (`GET /admin/mail-accounts`, `GET /admin/mail`, `F-005`), deren Ingest-Status und Ziel-Service-Center-Zuordnung (wobei Client-Secrets und Passwörter stets maskiert bleiben). | `revisor`, `admin` |
| **`csat.view`** | CSAT-KPIs, Feedback-Ergebnisse und Zufriedenheitsberichte einsehen | Erlaubt den Zugriff auf das Customer-Satisfaction-Auswertungsdashboard (`GET /admin/csat`, `F-008`) mit Durchschnittsbewertungen, Bewertungsverteilung (1–5 Sterne), Rücklaufquoten und Freitext-Rückmeldungen der Melder. | `teamlead`, `revisor`, `admin` |

---

### 4.18 Modul `admin` – System-, Benutzer-, Rollen-, LDAP- & Mail-Administration

Umfasst alle administrativen Steuerungs- und Konfigurationsrechte für Plattformbetrieb, IAM, Kommunikation und Infrastruktur.

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`user.view`** | Benutzer- und Rollenverzeichnis einsehen | Erlaubt den Lesezugriff auf die Benutzerverwaltung (`GET /admin/users`), die Rollenübersicht (`GET /admin/roles`) sowie die Leseansicht der Berechtigungs-Matrix (`GET /admin/roles/{id}/permissions`). | `teamlead`, `revisor`, `admin` |
| **`user.notifications.manage`** | Eigene E-Mail-Benachrichtigungs-Präferenzen modular konfigurieren und Presets anwenden | Erlaubt angemeldeten Benutzern aller Rollen im eigenen Profil unter `GET/POST /profile/notifications` (`F-038`) die modulare Konfiguration der E-Mail-Benachrichtigungen nach Ereignis und Fachbereich sowie das Anwenden von 1-Klick-Presets („Nur Notfälle & Zuweisungen“, „Meine Vorgänge“, „Alles“, „Keine E-Mails“). | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`user.quick_links.manage`** | Eigene Topbar-Schnellzugriffe anlegen, sortieren und verwalten | Erlaubt angemeldeten Benutzern aller Rollen in der Topbar (`F-040`, `/api/quick-links*`) das Anheften, Umsortieren, Umbenennen und Löschen von individuellen Schnellzugriffs-Chips (Pins) auf bevorzugte Vorgangslisten, Filter oder Ansichten. | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`search.global`** | Modulübergreifende Globale Suche in der Topbar nutzen | Erlaubt angemeldeten Benutzern aller Rollen die Nutzung der modulübergreifenden Schnellsuche in der Topbar (`F-040`, `Strg + K` / Spotlight, `/api/search/global`) zur Abfrage von Tickets, Service-Katalog, Major Incidents, Anwendungsbeschaffung, IT-Verträgen, Software-Lizenzen (SAM), CMDB-Assets, Wissensdatenbank-Artikeln, Personen, Changes, Problems, IRM (Stellen & Rezertifizierungen) und Systemstatus unter strikter Berücksichtigung ihrer jeweiligen aktiven Module, RBAC- und Mandantenberechtigungen. | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`user.deputies.manage`** | Eigene Stellvertreter für Genehmigungsworkflows und Abwesenheiten verwalten | Erlaubt angemeldeten Benutzern aller Rollen im eigenen Profil unter `GET/POST /profile/deputies` (`F-039`) das Hinterlegen, Aktivieren, Deaktivieren und Löschen von Stellvertretern für Genehmigungsworkflows (Service Requests, Changes) mit optionalem Gültigkeitszeitraum sowie die Einsicht übertragener Vertretungen. | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`user.manage`** | Benutzer anlegen, bearbeiten, sperren und Rollen zuweisen | **Geschützte Admin-Kernberechtigung:** Erlaubt das Anlegen neuer Benutzer (`POST /admin/users`), das Bearbeiten von Stammdaten und Rollenzuweisungen (`GET/POST /admin/users/{id}/edit`), die Mehrfach-Zuweisung von Benutzern zu einer Rolle (`POST /admin/roles/{id}/users`), das Deaktivieren/Reaktivieren von Konten inkl. Ticket-Übergabe (`POST /admin/users/{id}/toggle-active`) sowie das Auslösen von Kennwort-Reset-Mails (`POST /admin/users/{id}/send-password-reset`). *Kann der Rolle `admin` nicht entzogen werden.* | `admin` *(Fixiert)* |
| **`role.manage`** | Rollen und Berechtigungs-Matrix verwalten | **Geschützte Admin-Kernberechtigung:** Erlaubt das Anlegen, Bearbeiten (Name, Beschreibung & Basistyp eigener Rollen über `POST /admin/roles/{id}`, `F-097`) und Löschen benutzerdefinierter Custom-Rollen (`POST /admin/roles`, `POST /admin/roles/{id}/delete`), das Ändern der Berechtigungs-Matrix (`POST /admin/roles/{id}/permissions`) sowie das Genehmigen oder Ablehnen von Vier-Augen-Berechtigungsanträgen (`POST /admin/roles/permission-grants/{id}/approve` bzw. `reject`). *Kann der Rolle `admin` nicht entzogen werden.* | `admin` *(Fixiert)* |
| **`system.settings`** | Systemkonfiguration, SLA-Profile, Feiertage und Workflows verwalten | **Geschützte Admin-Kernberechtigung:** Zentrale Systemadministrations-Berechtigung. Schaltet die Systemeinstellungen (`/admin/settings*`), die SLA-Profile, Prioritätsmatrix und Feiertagskalender (`/admin/sla*`), die Ticket-Routing-Regeln (`/admin/routing*`), die konfigurierbaren Ticket-Statusübergänge (`F-036`), den Wartungsmodus (`/api/admin/maintenance/*`), das Admin-Handbuch (`/kb/manual/admin`) und den Dokumentations-Explorer (`/documentation/admin`) frei. *Kann der Rolle `admin` nicht entzogen werden.* | `admin` *(Fixiert)* |
| **`system.logs.view`** | System-Logdateien unter `storage/logs/` in der Web-GUI einsehen, durchsuchen und redaktiert herunterladen | **4AP-geschützte Betriebs-Berechtigung (`requires_dual_control = 1`, im Demo-Modus gesperrt):** Schaltet den Reiter *„System-Logs“* unter `/admin/settings/system?tab=logs`, die Log-APIs (`/api/admin/logs/{files,entries,tail}`), redaktierte Downloads (`/admin/settings/system/logs/download`) sowie den 1-Klick-Suchlink auf HTTP-500-Fehlerseiten frei (`F-128`). Kann ohne `system.settings` delegiert werden (zeigt dann ausschließlich den Reiter *System-Logs*); die manuelle Log-Rotation (`POST /admin/settings/system/logs/rotate`) erfordert zusätzlich `system.settings`. | `admin` |
| **`system.modules.manage`** | Module und Funktionsbereiche im Vier-Augen-Prinzip verwalten | Erlaubt das Beantragen und Prüfen (Zweitfreigabe im technischen Vier-Augen-Prinzip) von Modul-Aktivierungen und -Deaktivierungen (`F-019`, `/admin/settings/modules/request`, `/admin/settings/modules/review`) sowie den Zugriff auf deaktivierte Module zu Konfigurationszwecken. | `admin` |
| **`service_center.manage`** | Service-Center anlegen, bearbeiten und Agenten zuweisen | Erlaubt die Verwaltung von Service-Centern (`F-002`, `/admin/service-centers*`): Anlegen und Bearbeiten von Fachbereichen (inkl. Nummerierungs-Präfix und Vertraulichkeits-Flag `is_confidential`), Zuweisen von Agenten (`POST /admin/service-centers/{id}/agents`), Verwalten von Bearbeitergruppen (`/admin/service-centers/groups*`) sowie geordnetes Stilllegen (`decommission`) und Reaktivieren. | `admin` |
| **`template.manage`** | Ticket- und Service-Katalog-Vorlagen verwalten | Erlaubt das Erstellen, Bearbeiten, Aktivieren/Deaktivieren und Löschen von Incident- und Service-Request-Vorlagen (`/admin/templates*`, `F-001` / `F-015` / `F-029`, inkl. JSON-Formular-Builder, CMDB-Feldtypen, mehrstufigen Genehmigungs-Workflows und optionaler SLA-Deaktivierung) sowie von Change-Ausbringungstypen (`/admin/change-deployment-types*`). | `teamlead`, `admin` |
| **`category.manage`** | Kategorien zentral verwalten, Service-Center zuweisen und sortieren | Schaltet das administrative Management von Kategorien (`/admin/categories`, `F-044`) frei: Anlegen, Bearbeiten, Löschen, Festlegen von Icons/Farben, n:m Service-Center-Verknüpfung sowie Steuerung globaler Verfügbarkeit. | `admin` |
| **`ldap.view`** | LDAP-Konfiguration, Gruppen-Mappings und Sync-Historie einsehen | Erlaubt den Lesezugriff auf die Verzeichnisdienst-Konfiguration (`GET /admin/ldap`, `F-003`), die definierten AD-/LDAP-Gruppen-zu-Rollen-Mappings und die Synchronisationsprotokolle. | `revisor`, `admin` |
| **`ldap.manage`** | LDAP-Konfiguration und Gruppen-Mappings verwalten | Erlaubt das Konfigurieren der LDAP/LDAPS-Verbindungsparameter (`POST /admin/ldap`), das Anlegen und Löschen von Gruppen-Mappings (`POST /admin/ldap/mappings*`) sowie das Ausführen von Live-Diagnosetests (`/api/ldap/test-connection`, `/api/ldap/test-bind`, `/api/ldap/test-query`, `/api/ldap/browse-groups`). | `admin` |
| **`ldap.sync`** | LDAP-Synchronisation manuell starten | Erlaubt das sofortige manuelle Anstoßen eines vollständigen LDAP-Benutzer- und Gruppen-Synchronisationslaufs über die WebGUI (`POST /api/ldap/sync-now`). | `admin` |
| **`mail_account.manage`** | E-Mail-Postfächer anlegen, bearbeiten und testen | Erlaubt das Anlegen, Bearbeiten, Aktivieren/Deaktivieren und Löschen von E-Mail-Konten (`/admin/mail-accounts*`, `F-005`, Microsoft Graph OAuth2 & IMAP/SMTP) sowie das Ausführen von Verbindungstests, Test-Mails und manuellem Sofort-Polling (`/api/admin/mail-accounts/*`). | `admin` |
| **`mail.manage`** | Allgemeine Mailing-Administration, globale Limits & Templates verwalten | Erlaubt die zentrale Mail-Administration (`/admin/mail*`, `F-006`): Zuordnung von Ein- und Ausgangspostfächern zu Service-Center-Profilen (`/admin/mail/center-profiles*`), Konfiguration von Absendernamen, Signaturen, Betreff-Präfixen, Anhänge-Limits und Spam-/Auto-Reply-Filtern (`/admin/mail/settings`). | `admin` |
| **`mail_monitor.view`** | Mail-Monitor einsehen: Queue-Status und Ingest-Logs analysieren | Erlaubt den Zugriff auf den **Mail-Monitor** (`GET /admin/mail/monitor`, `F-006`) zur Überwachung der ausgehenden Mail-Queue (`mail_queue`) sowie der eingehenden E-Mail-Verarbeitungsprotokolle (`mail_ingest_logs`). | `teamlead`, `revisor`, `admin` |
| **`mail_queue.manage`** | Mail-Monitor: Ausstehende Queue-Mails erneut senden (Retry) oder abbrechen | Erlaubt operative Eingriffe im Mail-Monitor (`F-006`): Fehlgeschlagene ausgehende E-Mails einzeln oder gesammelt erneut einreihen (`POST /api/admin/mail/queue/{id}/retry`, `POST /api/admin/mail/queue/retry-failed`), wartende Mails abbrechen (`cancel`) oder gefilterte Eingangs-Mails nachträglich in Tickets umwandeln (`POST /api/admin/mail/ingest/{id}/reprocess`). | `admin` |
| **`service_status.manage`** | Wartungsfenster, Status-Services und Broadcasts verwalten | Erlaubt unter `/admin/services*` (`F-009`) das Anlegen, Bearbeiten und Löschen überwachter IT-Services, das Ändern des aktuellen Gesundheitsstatus (`operational`, `degraded`, `outage`, `maintenance`) sowie das Schalten, Aktualisieren und Beenden systemweiter Incident-Broadcast-Banner und Wartungsankündigungen. | `teamlead`, `admin` |
| **`csat.manage`** | CSAT-Umfragen, globale Einstellungen und Fragebögen verwalten | Erlaubt die Konfiguration der Kundenzufriedenheits-Umfragen (`F-008`, `/admin/csat/settings`): Aktivierung/Deaktivierung, Token-Gültigkeitsdauer, Cooldown-Tage gegen Umfrage-Müdigkeit und prozentuale Stichprobenquote. | `admin` |
| **`ssl.manage`** | SSL/TLS-Zertifikate und HTTPS-Erzwingung verwalten | Berechtigt zur Verwaltung von X.509-SSL/TLS-Zertifikaten, Private Keys und Certificate Chains sowie zur Konfiguration von HTTPS-Enforcement und HSTS-Headern (`F-014`, `/admin/settings/ssl*`, `/admin/settings/https`). | `admin` |
| **`admin.database.manage`** | Externe Unternehmens-Datenbanken anbinden, Verbindungstests durchführen & Live-Migration starten | Hochkritische Infrastruktur-Berechtigung (`F-016`): Erlaubt im Datenbank-Assistenten (`/admin/settings?tab=database`, `/api/admin/database/*`) das Testen externer MariaDB/MySQL-Cluster, das Initialisieren des Zielschemas und die Durchführung einer chunk-basierten Live-Datenmigration im Wartungsmodus. | `admin` |
| **`gdpr.execute`** | DSGVO-Pseudonymisierung für Altdaten ausführen | Berechtigt zur Ausführung der irreversiblen DSGVO-Altdaten-Pseudonymisierung (`/admin/gdpr`, `POST /admin/gdpr/run`), bei der personenbezogene Stammdaten abgelaufener inaktiver Konten unter Wahrung der referenziellen Integrität anonymisiert werden. | `admin` |

### 4.19 Modul `scim` – SCIM 2.0 Enterprise Identity Provisioning (RFC 7643 / RFC 7644)

Umfasst Berechtigungen für standardisiertes Identity Provisioning über Cloud-IdPs (Entra ID, Okta, PingIdentity).

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`scim.manage`** | SCIM 2.0 Identity Provisioning Schnittstelle, Tokens und Gruppen-Mappings verwalten | Erlaubt die Erstellung und den Widerruf von SCIM-API-Bearer-Tokens, die Konfiguration von IdP-Gruppen-zu-Rollen-Mappings (`/admin/scim`) sowie administrative Provisionierungs-Eingriffe. | `admin` |
| **`scim.view`** | SCIM Konfigurationen, Tokens und Bereitstellungs-Logs revisionssicher einsehen | Revisionssicherer Lesezugriff auf aktive SCIM-Tokens, Token-Präfixe, Ablaufdaten, Nutzungszeitpunkte und Audit-Logs (`GET /admin/scim`). | `revisor`, `admin` |

---

### 4.20 Modul `auth_security` – Single Sign-On (OIDC/OAuth2) & Multi-Faktor-Authentifizierung (MFA)

Steuert die Authentifizierungs- und Schutzmechanismen für Single Sign-On und Zwei-Faktor-Authentifizierung (`F-007`).

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`auth_security.manage`** | OIDC Single Sign-On und globale MFA-Richtlinien verwalten sowie MFA für Benutzer zurücksetzen | Erlaubt Administratoren unter `/admin/security/sso` (`OidcSecurityController`) die Konfiguration von OpenID-Connect-Providern (Discovery URL, Client ID, verschlüsseltes Secret, Scopes, Attribut-Mappings), das Festlegen von rollenspezifischem MFA-Zwang (`enforce_mfa_roles` über `POST /admin/security/sso`) sowie das administrative Zurücksetzen von TOTP-Zweitfaktoren für Benutzerkonten (`POST /admin/users/{id}/reset-mfa`). | `admin` |
| **`auth_security.view`** | Sicherheitskonfigurationen und SSO/MFA-Audit-Logs revisionssicher einsehen | Revisionssicherer Lesezugriff auf OIDC-SSO-Einstellungen, Claim-Mappings, MFA-Rollout-Statistiken und sicherheitsrelevante Audit-Logs unter `GET /admin/security/sso` und im Revisions-Cockpit. | `revisor`, `admin` |
| **`user.self_mfa`** | Eigenes Benutzerkonto mit TOTP-Zwei-Faktor-Authentifizierung verknüpfen und Recovery-Codes generieren | Erlaubt angemeldeten Benutzern aller Rollen im eigenen Benutzerprofil (`GET/POST /profile/mfa`, `POST /profile/mfa/enable`, `POST /profile/mfa/disable`) das Einrichten, Testen und Deaktivieren der TOTP-Zwei-Faktor-Authentifizierung via Authenticator-App (QR-Code / Secret) sowie das Erzeugen und Drucken von Einmal-Notfallcodes (Recovery Codes). | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |

---

### 4.21 Modul `contract_and_license_management` – IT-Vertragsmanagement & Software-Lizenz-Compliance (SAM)

Steuert das IT-Vertragsmanagement und die Software-Lizenz-Compliance (`F-035`, Systemmodul `contract_and_license_management`) inklusive Hardware-Ausmusterung nach DIN 66399.

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`contract.view`** | Verträge und zugehörige Assets/Lizenzen einsehen | Erlaubt den Lesezugriff auf das Vertragsregister (`GET /contracts`), die Vertragsdetails (`GET /contracts/{id}`), verknüpfte CMDB-Assets (`contract_asset_links`), zugeordnete Software-Lizenzen sowie Kündigungs- und Verlängerungsfristen. | `agent`, `teamlead`, `revisor`, `admin` |
| **`contract.create`** | Neue Verträge anlegen | Erlaubt das Erfassen neuer Verträge (Wartungs-, Leasing-, SaaS-, Rahmen- oder Supportverträge) über `GET /contracts/create` und `POST /contracts` inkl. Kostenstellen, Kündigungsfristen und automatischer Verlängerung. | `agent`, `teamlead`, `admin` |
| **`contract.edit`** | Bestehende Verträge bearbeiten und verknüpfen | Erlaubt das Ändern von Vertragsstammdaten und das Verknüpfen oder Trennen von CMDB-Configuration-Items (`GET/POST /contracts/{id}/edit`) sowie das Aktualisieren des Vertragsstatus (`active`, `terminating`, `expired`, `cancelled`). | `agent`, `teamlead`, `admin` |
| **`contract.delete`** | Verträge löschen | Revisionsgeschützte Berechtigung (`POST /contracts/{id}/delete`): Erlaubt das Löschen von Verträgen (sofern keine aktiven Lizenzen blockieren) unter vollständiger Protokollierung im Audit-Log. | `admin` |
| **`contract.manage`** | Vollständige Vertragsverwaltung | Übergeordnete Fachbereichs- und Prozess-Owner-Berechtigung für das IT-Vertragsmanagement zur uneingeschränkten Verwaltung aller Vertragstypen, Fristen, Benachrichtigungsschwellen und zum Löschen von Vertragsdokumenten (`POST /contracts/{id}/attachments/{attachmentId}/delete`). | `teamlead`, `asset_manager`, `admin` |
| **`contract.policy_manage`** | Vertrags-Health & Policy-Regeln verwalten und Audits manuell ausführen | Erlaubt das manuelle Starten von Contract-Health-Audits (`POST /contracts/health/run`) sowie das Anlegen, Bearbeiten, Aktivieren/Deaktivieren und Löschen benutzerdefinierter Vertrags-Prüfregeln (`POST /contracts/health/rules*`, F-110). Der rein lesende Zugriff auf `/contracts/health` erfolgt bereits über `contract.view`. | `teamlead`, `asset_manager`, `admin` |
| **`license.view`** | Lizenzpools und Compliance-Dashboard einsehen | Erlaubt die Einsicht in das Lizenz- und Compliance-Dashboard (`GET /licenses`), Lizenzpool-Details (`GET /licenses/{id}`), den Soll-Ist-Abgleich (Über-/Unterlizenzierung) und Zuweisungshistorien. | `agent`, `teamlead`, `revisor`, `admin` |
| **`license.assign`** | Lizenzen an Benutzer oder CIs zuweisen oder entziehen | Erlaubt das Zuweisen von Software-Lizenz-Seats an konkrete Mitarbeiter (`users`) oder CMDB-Geräte (`configuration_items`) sowie das Freigeben zugewiesener Lizenzen (`POST /licenses/{id}/assign`, `POST /licenses/{id}/unassign`). | `teamlead`, `admin` |
| **`license.manage`** | Lizenzpools anlegen, bearbeiten und verwalten | Erlaubt das Anlegen neuer Lizenzpools (`POST /licenses`), die Pflege von Lizenzmodellen (Named User, Device, Per Core, Enterprise), Gesamtmengen, Ablaufdaten und Verknüpfungen zu Wartungsverträgen. | `teamlead`, `admin` |
| **`asset.dispose`** | DIN 66399 Entsorgungsnachweis erfassen und Assets ausmustern | Revisionspflichtige Berechtigung für ITAM/CMDB: Erlaubt das formelle Ausmustern von Hardware-Assets (`POST /cmdb/{id}/dispose`) unter Erfassung eines zertifizierten Entsorgungsnachweises (DIN 66399 Schutzklasse & Sicherheitsstufe H-5, Entsorgungsfachbetrieb, Zertifikatsnummer). | `agent`, `teamlead`, `admin` |

---

### 4.22 Modul `app_procurement` – Anwendungsbeschaffung & Software-Onboarding

Steuert das Modul für die Neueinführung von Anwendungen und Cloud-/SaaS-Lösungen (`F-046`, Systemmodul `app_procurement`) inklusive WebGUI-Blueprint-Designer, parallelen Fach-Gates, KI-Dokumentenanalyse, 1-Klick Go-Live Transition und PDF-Freigabedossier.

| Berechtigungs-Slug | Offizielle Kurzbeschreibung | Detaillierter Zweck & Technische Wirkung | Standard-Rollen |
| :--- | :--- | :--- | :--- |
| **`procurement.create`** | Neue Anträge zur Anwendungsbeschaffung (Software-Onboarding) einreichen und eigene Anträge verfolgen | Erlaubt das Erstellen und Einreichen neuer Software-Beschaffungsanträge (`GET/POST /app-procurement/create`), das Hochladen von Herstellerunterlagen (`POST /app-procurement/{id}/attachments`), die Nutzung der KI-Vorbefüllung beim Erstantrag (`POST /api/app-procurement/ai/prefill-intake`), die Live-Duplikatprüfung (`GET /api/app-procurement/duplicate-check`) sowie das Einsehen und Kommentieren eigener Beschaffungsanträge (`GET /app-procurement`, `GET /app-procurement/{id}`). | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`procurement.view.all`** | Alle Anwendungsbeschaffungs-Vorgänge und Prüf-Gates systemweit einsehen | Schaltet die systemweite Übersicht aller laufenden und abgeschlossenen Beschaffungsakten (`GET /app-procurement`, `GET /app-procurement/{id}`) inklusive sämtlicher Prüf-Gates, Checklisten-Antworten und Auflagen frei. **Hinweis:** Benutzer ohne dieses Recht sehen eingereichte Akten dennoch automatisch, sobald ihnen ein nicht übersprungenes Prüf-Gate über Rolle (inkl. Custom Roles), Service-Center, IRM-Stelle, Einzelzuweisung oder aktive Stellvertretung (`user_deputies`) zugewiesen ist (`AppProcurementAccessService`). | `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`procurement.gate.decide`** | Zugewiesene Fachbereichs-Prüf-Gates (z. B. Architektur, ISB, DSB, Einkauf) bearbeiten und abstimmen | Berechtigt Fachprüfer (IT-Architektur, Informationssicherheitsbeauftragter/ISB, Datenschutzbeauftragter/DSB, Betriebsrat, Einkauf, Management) dazu, **ihnen zugewiesene** Prüf-Gates auszufüllen (`POST /app-procurement/{id}/gates/{gateId}/decide`), die KI-Dokumentenanalyse für Gate-Checklisten (`POST /api/app-procurement/{id}/gates/{gateId}/ai-prefill`, z. B. TOM- oder AVV-Auswertung) auszuführen und das Gate zu genehmigen, mit verbindlichen Auflagen freizugeben, zur Nachbesserung zurückzuweisen oder abzulehnen. **Hinweis (F-079):** Weder `procurement.gate.decide` noch `procurement.manage` oder `admin` erlauben das pauschale Entscheiden nicht zugewiesener Gates (Ausnahme nur mit explizit vergebenem 4AP-Recht `approval.override`). Direkt einem Gate zugewiesene Benutzer (via Rolle, Service-Center, IRM-Stelle, Einzeluser oder aktive Stellvertretung) dürfen ihr eigenes Gate sowie zugehörige Rückfragen, PDF-Exporte und Delegationen auch ohne dieses Recht ausführen. | `agent`, `teamlead`, `approver`, `admin` |
| **`procurement.gate.assign`** | Prüf-Gates in Anwendungsbeschaffungsverfahren beliebigen Benutzern, Rollen, Service-Centern oder IRM-Stellen zuweisen oder delegieren | Erlaubt autorisierten Rollen (`POST /app-procurement/{id}/gates/{gateId}/reassign`), die Zuständigkeit für beliebige aktive Prüf-Gates neu zuzuweisen oder zu delegieren (Zuständige Prüfer dürfen ihr eigenes Gate auch ohne diese übergeordnete Berechtigung delegieren). Jede Übertragung wird revisionssicher im Audit-Log (`procurement.gate.reassigned`) und in den Aktenkommentaren dokumentiert. | `teamlead`, `admin` |
| **`procurement.manage`** | Anwendungsbeschaffungs-Prozesse operativ steuern, Gates neu zuweisen und Status verwalten | Prozess-Owner-Berechtigung für das Software-Onboarding: Erlaubt die übergeordnete Prozesssteuerung aller Beschaffungsakten, das Neuzuweisen/Wiedereröffnen/Einfügen von Prüf-Gates im Eskalationsfall sowie die Transition – berechtigt jedoch **nicht** zum inhaltlichen Übersteuern fremder Prüf-Gate-Entscheidungen (F-079; hierfür ist das 4AP-Sonderrecht `approval.override` erforderlich). | `teamlead`, `admin` |
| **`procurement.blueprint.manage`** | Beschaffungs-Blueprints, Phasen, Prüf-Gates und Checklisten im WebGUI-Designer verwalten | Administrative Berechtigung für den visuellen Prozess- & Blueprint-Designer (`/admin/app-procurement/blueprints`): Erlaubt das Erstellen, Bearbeiten, Versionieren und Aktivieren/Deaktivieren von Beschaffungs-Blueprints inklusive Phasen, DAG-Gate-Abhängigkeiten, Quorum/Vier-Augen-Prinzip, Aktivierungsbedingungen und individuellen Gate-Checklisten. | `admin` |
| **`procurement.gate.reopen`** | Bereits entschiedene Prüf-Gates begründet wiedereröffnen | Erlaubt autorisierten Rollen (`POST /app-procurement/{id}/gates/{gateId}/reopen`), ein bereits freigegebenes oder abgelehntes Prüf-Gate bei neuen Sachverhalten oder Risiken begründet wieder in den Status PENDING zu versetzen. | `teamlead`, `admin` |
| **`procurement.gate.adhoc`** | Ad-hoc Prüf-Gates zur Laufzeit in ein Beschaffungsverfahren einfügen | Erlaubt autorisierten Rollen (`POST /app-procurement/{id}/adhoc-gate`), dynamisch zusätzliche Prüfschritte (z. B. Betriebsrat, Exportkontrolle, Spezial-Compliance) mit frei wählbarer Quorum-Anforderung und DAG-Einbindung zur Laufzeit in die Beschaffungsakte einzufügen. | `teamlead`, `admin` |
| **`procurement.clarification.request`** | Rückfragen und Nachbesserungs-Schleifen an Antragsteller stellen | Erlaubt Prüfern (`POST /app-procurement/{id}/gates/{gateId}/clarify`), strukturierte Rückfragen an den Antragsteller zu stellen, wodurch das Gate in den Status `clarification_requested` wechselt und das Netto-SLA der Beschaffungsakte bis zur Beantwortung automatisch pausiert wird. | `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`procurement.transition`** | 1-Klick Go-Live Transition (CMDB-CI, SAM-Vertrag, Lizenzpool & Rollout-Change) ausführen | Berechtigt nach vollständiger Freigabe eines Beschaffungsantrags dazu, über `POST /app-procurement/{id}/transition` atomar das neue CMDB-Configuration-Item (`CI#`), den SAM-Vertrag (`CTR#`), den Software-Lizenzpool sowie den Rollout-Change (`CHG#`) zu erzeugen. | `teamlead`, `asset_manager`, `admin` |
| **`procurement.pdf.export`** | Vollständiges PDF-Prüf- und Freigabe-Dossier einer Anwendungsbeschaffung generieren und herunterladen | Erlaubt über `GET /app-procurement/{id}/pdf` das Generieren und Herunterladen des mehrseitigen, revisionssicheren PDF-Freigabedossiers inklusive Management Summary, allen Fach-Gate-Checklisten, Auflagenregister und SHA-256-Integritätssiegel. | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`procurement.reporting`** | Beschaffungs- & Prozess-Reporting einsehen, SLA-Kennzahlen analysieren und Exporte durchführen | Erlaubt den Zugriff auf das Beschaffungs- und Prozess-Reporting (`GET /app-procurement/reporting`), die Analyse aggregierter Kennzahlen, Durchlaufzeiten und Engpässe sowie den CSV-Export (`GET /app-procurement/reporting/export`, F-053). | `teamlead`, `admin` |
| **`procurement.email.send`** | E-Mails direkt aus Beschaffungsakten versenden, beantworten, weiterleiten und Hersteller-SLA-Pausen verwalten | Erlaubt beteiligten Prüfern und Bearbeitern (`POST /app-procurement/{id}/emails/send`, `POST /app-procurement/{id}/sla/resume-vendor-pause`, `POST /app-procurement/{id}/vendor-contact`), direkt aus zugänglichen Beschaffungsakten (`APP#`) E-Mails an Hersteller oder Beteiligte zu versenden, auf eingehende Antworten zu reagieren, Hersteller-Kontaktdaten zu pflegen und optionale „Warten auf Hersteller“-SLA-Pausen zu steuern (F-072). | `agent`, `teamlead`, `approver`, `admin` |

---

## 5. Vollständige Rollen-Berechtigungs-Matrix (Gesamtübersicht)

Die folgende Matrix zeigt für alle **139 aktiven Berechtigungen** die ausgelieferte Standard-Zuordnung zu den ITIL-Systemrollen (`DatabaseSeeder` & SQL-Migrationen).

**Legende:**
* ✅ = Standardmäßig zugewiesen
* 🔒 = Unentziehbare Admin-Kernberechtigung (`RoleService::CORE_ADMIN_PERMISSIONS`)
* 👁️‍🗨️ = Unterliegt bei Neuvergabe dem technischen **Vier-Augen-Prinzip** (`Dual Control`)
* 📖 = Zugewiesen, jedoch durch die **Read-Only-Invariante** der Rolle `revisor` strikt auf Leseoperationen (`GET`) begrenzt
* `–` = Standardmäßig nicht zugewiesen (kann bei Bedarf über `/admin/roles/{id}/permissions` oder Custom-Rollen vergeben werden)

| Nr. | Berechtigungs-Slug | Modul | `requester` | `agent` | `teamlead` | `approver` | `revisor` (Read-Only) | `asset_manager` | `admin` |
| :---: | :--- | :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| 1 | `admin.database.manage` | `admin` | – | – | – | – | – | – | ✅ 👁️‍🗨️ |
| 2 | `approval.decide` | `approval` | – | – | – | ✅ | ✅ | – | ✅ |
| 2a | `approval.override` | `approval` | – | – | – | – | – | – | – 👁️‍🗨️ *(Opt-In)* |
| 3 | `asset.dispose` | `contract_and_license_management` | – | ✅ | ✅ | – | – | ✅ | ✅ |
| 4 | `audit.view` | `audit` | – | – | – | – | 📖 | – | ✅ |
| 5 | `audit.view_ip` | `audit` | – | – | – | – | – | – | ✅ 👁️‍🗨️ |
| 6 | `auth_security.manage` | `auth_security` | – | – | – | – | – | – | ✅ 👁️‍🗨️ |
| 7 | `auth_security.view` | `auth_security` | – | – | – | – | 📖 | – | ✅ |
| 8 | `canned_response.manage` | `canned_responses_macros` | – | – | ✅ | – | – | – | ✅ |
| 9 | `canned_response.use` | `canned_responses_macros` | – | ✅ | ✅ | – | – | – | ✅ |
| 10 | `canned_response.view` | `canned_responses_macros` | – | ✅ | ✅ | – | 📖 | – | ✅ |
| 11 | `category.manage` | `admin` | – | – | – | – | – | – | ✅ |
| 12 | `category.view` | `ticket` | – | ✅ | ✅ | ✅ | 📖 | – | ✅ |
| 13 | `change.approve_emergency` | `change` | – | – | ✅ | ✅ | – | – | ✅ |
| 13b | `change.edit` | `change` | – | ✅ | ✅ | – | – | – | ✅ |
| 13c | `change.approve` | `change` | – | – | ✅ | ✅ | – | – | ✅ |
| 14 | `change.create` | `change` | ✅ | ✅ | ✅ | – | – | – | ✅ |
| 15 | `change.implement` | `change` | – | ✅ | ✅ | – | – | – | ✅ |
| 16 | `change.manage` | `change` | – | – | ✅ | – | – | – | ✅ |
| 17 | `change.view` | `change` | – | ✅ | ✅ | ✅ | 📖 | – | ✅ |
| 18 | `cmdb.api_ingest` | `cmdb` | – | – | – | – | – | ✅ | ✅ |
| 19 | `cmdb.baseline_manage` | `cmdb` | – | – | ✅ | ✅ | – | ✅ | ✅ |
| 20 | `cmdb.drift_manage` | `cmdb` | – | – | – | – | – | ✅ | ✅ |
| 21 | `cmdb.drift_view` | `cmdb` | – | ✅ | ✅ | – | 📖 | ✅ | ✅ |
| 22 | `cmdb.external.manage` | `cmdb` | – | – | – | – | – | – | ✅ 👁️‍🗨️ |
| 23 | `cmdb.external.resolve_conflicts` | `cmdb` | – | – | ✅ | – | – | ✅ | ✅ |
| 24 | `cmdb.external.sync` | `cmdb` | – | – | ✅ | – | – | ✅ | ✅ |
| 25 | `cmdb.manage` | `cmdb` | – | ✅ | ✅ | – | – | ✅ | ✅ |
| 26 | `cmdb.policy_manage` | `cmdb` | – | – | ✅ | – | – | ✅ | ✅ |
| 27 | `cmdb.topology_view` | `cmdb` | – | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 28 | `cmdb.view` | `cmdb` | – | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 29 | `contract.create` | `contract_and_license_management` | – | ✅ | ✅ | – | – | ✅ | ✅ |
| 30 | `contract.delete` | `contract_and_license_management` | – | – | – | – | – | – | ✅ |
| 31 | `contract.edit` | `contract_and_license_management` | – | ✅ | ✅ | – | – | ✅ | ✅ |
| 32 | `contract.manage` | `contract_and_license_management` | – | – | ✅ | – | – | ✅ | ✅ |
| 33 | `contract.policy_manage` | `contract_and_license_management` | – | – | ✅ | – | – | ✅ | ✅ |
| 34 | `contract.view` | `contract_and_license_management` | – | ✅ | ✅ | – | 📖 | ✅ | ✅ |
| 34 | `csat.manage` | `admin` | – | – | – | – | – | – | ✅ |
| 35 | `csat.view` | `audit` | – | – | ✅ | – | 📖 | – | ✅ |
| 36 | `data.cmdb.export` | `data` | – | – | ✅ | – | – | ✅ | ✅ |
| 37 | `data.cmdb.import` | `data` | – | – | – | – | – | ✅ | ✅ |
| 38 | `data.contracts.export` | `data` | – | – | ✅ | – | – | ✅ | ✅ |
| 39 | `data.contracts.import` | `data` | – | – | – | – | – | ✅ | ✅ |
| 40 | `data.history.view` | `data` | – | – | ✅ | – | 📖 | ✅ | ✅ |
| 41 | `data.irm.export` | `data` | – | – | ✅ | – | – | – | ✅ |
| 42 | `data.irm.import` | `data` | – | – | – | – | – | – | ✅ |
| 43 | `data.knowledge.export` | `data` | – | – | ✅ | – | – | – | ✅ |
| 44 | `data.knowledge.import` | `data` | – | – | – | – | – | – | ✅ |
| 45 | `data.locations.export` | `data` | – | – | ✅ | – | – | ✅ | ✅ |
| 46 | `data.locations.import` | `data` | – | – | – | – | – | ✅ | ✅ |
| 47 | `data.policies.manage` | `data` | – | – | – | – | – | – | ✅ |
| 48 | `data.service_desk.export` | `data` | – | – | – | – | – | – | ✅ |
| 49 | `data.service_desk.import` | `data` | – | – | – | – | – | – | ✅ |
| 50 | `data.templates.manage` | `data` | – | – | – | – | – | – | ✅ |
| 51 | `data.users.export` | `data` | – | – | – | – | – | – | ✅ |
| 52 | `data.users.import` | `data` | – | – | – | – | – | – | ✅ |
| 42 | `deflection.use` | `deflection` | ✅ | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 43 | `deflection.view` | `deflection` | – | – | ✅ | – | 📖 | – | ✅ |
| 44 | `gdpr.execute` | `admin` | – | – | – | – | – | – | ✅ |
| 45 | `irm.admin` | `irm` | – | – | – | – | – | – | ✅ |
| 46 | `irm.audit.view` | `irm` | – | – | – | – | 📖 | – | ✅ |
| 47 | `irm.catalog.request` | `irm` | ✅ | ✅ | ✅ | ✅ | ✅ | – | ✅ |
| 48 | `irm.certification.review` | `irm` | – | – | ✅ | ✅ | 📖 | – | ✅ |
| 49 | `irm.ci.manage_entitlements` | `irm` | – | – | ✅ | – | – | – | ✅ |
| 50 | `irm.entitlements.manage` | `irm` | – | – | – | – | – | – | ✅ |
| 51 | `irm.fulfillment.process` | `irm` | – | ✅ | – | – | – | – | ✅ |
| 52 | `irm.positions.manage` | `irm` | – | – | – | – | – | – | ✅ |
| 53 | `irm.reports.export` | `irm` | – | – | – | – | 📖 | – | ✅ |
| 54 | `irm.requests.approve_supervisor` | `irm` | – | – | ✅ | ✅ | ✅ | – | ✅ |
| 55 | `irm.target_systems.import` | `irm` | – | – | ✅ | – | – | – | ✅ |
| 56 | `irm.team.view_rights` | `irm` | – | – | ✅ | – | – | – | ✅ |
| 57 | `kb.manage` | `kb` | – | ✅ | ✅ | – | – | – | ✅ |
| 58 | `kb.view` | `kb` | ✅ | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 59 | `ldap.manage` | `admin` | – | – | – | – | – | – | ✅ 👁️‍🗨️ |
| 60 | `ldap.sync` | `admin` | – | – | – | – | – | – | ✅ |
| 61 | `ldap.view` | `admin` | – | – | – | – | 📖 | – | ✅ |
| 62 | `license.assign` | `contract_and_license_management` | – | – | ✅ | – | – | ✅ | ✅ |
| 63 | `license.manage` | `contract_and_license_management` | – | – | ✅ | – | – | ✅ | ✅ |
| 64 | `license.view` | `contract_and_license_management` | – | ✅ | ✅ | – | 📖 | ✅ | ✅ |
| 65 | `llm_config.manage` | `llm` | – | – | – | – | – | – | ✅ |
| 66 | `llm_config.view` | `llm` | – | – | ✅ | – | 📖 | – | ✅ |
| 67 | `macro.manage` | `canned_responses_macros` | – | – | ✅ | – | – | – | ✅ |
| 68 | `macro.use` | `canned_responses_macros` | – | ✅ | ✅ | – | – | – | ✅ |
| 69 | `macro.view` | `canned_responses_macros` | – | ✅ | ✅ | – | 📖 | – | ✅ |
| 70 | `mail.manage` | `admin` | – | – | – | – | – | – | ✅ |
| 71 | `mail_account.manage` | `admin` | – | – | – | – | – | – | ✅ 👁️‍🗨️ |
| 72 | `mail_account.view` | `audit` | – | – | – | – | 📖 | – | ✅ |
| 73 | `mail_monitor.view` | `admin` | – | – | ✅ | – | 📖 | – | ✅ |
| 74 | `mail_queue.manage` | `admin` | – | – | – | – | – | – | ✅ |
| 75 | `major_incident.broadcast` | `major_incidents` | – | – | ✅ | – | – | – | ✅ |
| 76 | `major_incident.close` | `major_incidents` | – | – | ✅ | – | – | – | ✅ |
| 77 | `major_incident.contribute` | `major_incidents` | – | ✅ | ✅ | – | – | – | ✅ |
| 78 | `major_incident.declare` | `major_incidents` | – | – | ✅ | – | – | – | ✅ |
| 79 | `major_incident.manage` | `major_incidents` | – | – | ✅ | – | – | – | ✅ |
| 80 | `major_incident.view` | `major_incidents` | – | ✅ | ✅ | – | 📖 | – | ✅ |
| 81 | `problem.broadcast` | `problem` | – | ✅ | ✅ | – | – | – | ✅ |
| 82 | `problem.close` | `problem` | – | – | ✅ | – | – | – | ✅ |
| 83 | `problem.create` | `problem` | – | ✅ | ✅ | – | – | – | ✅ |
| 84 | `problem.delete` | `problem` | – | – | – | – | – | – | ✅ |
| 85 | `problem.edit` | `problem` | – | ✅ | ✅ | – | – | – | ✅ |
| 86 | `problem.link_incident` | `problem` | – | ✅ | ✅ | – | – | – | ✅ |
| 87 | `problem.manage` | `problem` | – | – | – | – | – | – | ✅ |
| 88 | `problem.view` | `problem` | – | ✅ | ✅ | – | 📖 | – | ✅ |
| 89 | `procurement.blueprint.manage` | `app_procurement` | – | – | – | – | – | – | ✅ |
| 90 | `procurement.clarification.request` | `app_procurement` | – | ✅ | ✅ | ✅ | 📖 | – | ✅ |
| 91 | `procurement.create` | `app_procurement` | ✅ | ✅ | ✅ | ✅ | 📖 | – | ✅ |
| 92 | `procurement.gate.adhoc` | `app_procurement` | – | – | ✅ | – | – | – | ✅ |
| 93 | `procurement.gate.assign` | `app_procurement` | – | – | ✅ | – | – | – | ✅ |
| 94 | `procurement.gate.decide` | `app_procurement` | – | ✅ | ✅ | ✅ | – | – | ✅ |
| 95 | `procurement.gate.reopen` | `app_procurement` | – | – | ✅ | – | – | – | ✅ |
| 96 | `procurement.manage` | `app_procurement` | – | – | ✅ | – | – | – | ✅ |
| 97 | `procurement.pdf.export` | `app_procurement` | ✅ | ✅ | ✅ | ✅ | 📖 | – | ✅ |
| 98 | `procurement.transition` | `app_procurement` | – | – | ✅ | – | – | ✅ | ✅ |
| 99 | `procurement.view.all` | `app_procurement` | – | ✅ | ✅ | ✅ | 📖 | – | ✅ |
| 100 | `procurement.reporting` | `app_procurement` | – | – | ✅ | – | 📖 | – | ✅ |
| 100a | `procurement.email.send` | `app_procurement` | – | ✅ | ✅ | ✅ | – | – | ✅ |
| 101 | `report.export` | `report` | – | – | ✅ | – | 📖 | – | ✅ |
| 102 | `report.view` | `report` | – | – | ✅ | – | 📖 | – | ✅ |
| 103 | `role.manage` | `admin` | – | – | – | – | – | – | 🔒 |
| 104 | `scim.manage` | `scim` | – | – | – | – | – | – | ✅ 👁️‍🗨️ |
| 105 | `scim.view` | `scim` | – | – | – | – | 📖 | – | ✅ |
| 106 | `search.global` | `admin` | ✅ | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 107 | `service_center.manage` | `admin` | – | – | – | – | – | – | ✅ |
| 108 | `service_center.view_all` | `audit` | – | – | – | – | 📖 | – | ✅ |
| 109 | `service_status.manage` | `admin` | – | – | ✅ | – | – | – | ✅ |
| 110 | `service_status.view` | `service_status` | – | ✅ | ✅ | – | 📖 | – | ✅ |
| 111 | `sla.override` | `sla` | – | – | ✅ | – | – | – | ✅ |
| 112 | `ssl.manage` | `admin` | – | – | – | – | – | – | ✅ |
| 113 | `system.modules.manage` | `admin` | – | – | – | – | – | – | ✅ 👁️‍🗨️ |
| 114 | `system.settings` | `admin` | – | – | – | – | – | – | 🔒 |
| 115 | `template.manage` | `admin` | – | – | ✅ | – | – | – | ✅ |
| 116 | `template.use` | `ticket` | – | ✅ | ✅ | – | – | – | ✅ |
| 117 | `template.view` | `audit` | – | ✅ | ✅ | – | 📖 | – | ✅ |
| 118 | `ticket.approval.request` | `ticket` | – | ✅ | ✅ | – | – | – | ✅ |
| 119 | `ticket.assign` | `ticket` | – | ✅ | ✅ | – | – | – | ✅ |
| 120 | `ticket.collaborate` | `ticket` | – | ✅ | ✅ | – | – | – | ✅ |
| 121 | `ticket.create` | `ticket` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| 122 | `ticket.email.send` | `ticket` | – | ✅ | ✅ | – | – | – | ✅ |
| 123 | `ticket.link_master` | `ticket` | – | ✅ | ✅ | – | – | – | ✅ |
| 124 | `ticket.transfer_center` | `ticket` | – | ✅ | ✅ | – | – | – | ✅ |
| 124b | `ticket.reclassify` | `ticket` | – | ✅ | ✅ | – | – | – | ✅ |
| 125 | `ticket.view.all` | `ticket` | – | ✅ | ✅ | ✅ | 📖 | – | ✅ |
| 126 | `ticket.view.own` | `ticket` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| 127 | `ticket.work` | `ticket` | – | ✅ | ✅ | – | – | – | ✅ |
| 128 | `user.manage` | `admin` | – | – | – | – | – | – | 🔒 |
| 129 | `user.notifications.manage` | `admin` | ✅ | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 130 | `user.quick_links.manage` | `admin` | ✅ | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 131 | `user.deputies.manage` | `admin` | ✅ | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 132 | `user.self_mfa` | `auth_security` | ✅ | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 133 | `user.view` | `admin` | – | – | ✅ | – | 📖 | – | ✅ |
| 134 | `webhook.manage` | `webhooks` | – | – | – | – | – | – | ✅ 👁️‍🗨️ |
| 135 | `webhook.view` | `webhooks` | – | – | ✅ | – | 📖 | – | ✅ |
| 136 | `cmdb.sbom.manage` | `cmdb` | – | ✅ | ✅ | – | – | ✅ | ✅ |
| 137 | `vulnerability.view` | `vulnerability` | – | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 138 | `vulnerability.view_own_assets` | `vulnerability` | ✅ | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 139 | `vulnerability.view_all` | `vulnerability` | – | – | ✅ | – | 📖 | – | ✅ |
| 140 | `vulnerability.triage` | `vulnerability` | – | ✅ | ✅ | – | – | – | ✅ |
| 141 | `vulnerability.manage` | `vulnerability` | – | ✅ | ✅ | – | – | – | ✅ |
| 142 | `vulnerability.exception.request` | `vulnerability` | – | ✅ | ✅ | – | – | – | ✅ |
| 143 | `vulnerability.exception.approve` | `vulnerability` | – | – | ✅ | ✅ | – | – | 🔒 |
| 144 | `vulnerability.report` | `vulnerability` | – | – | ✅ | – | 📖 | – | ✅ |
| 145 | `vulnerability.settings.manage` | `vulnerability` | – | – | – | – | – | – | ✅ |
| 146 | `location.view` | `location` | – | ✅ | ✅ | – | 📖 | ✅ | ✅ |
| 147 | `location.manage` | `location` | – | – | – | – | – | ✅ | ✅ |

---

## 6. Roadmap-Status & Erweiterungsprozess für zukünftige Berechtigungen

### 6.1 Status der Produkt-Roadmap
Sämtliche auf der [`Produkt-Roadmap`](roadmap.md) spezifizierten 55 ITSM-Erweiterungen (**F-001 bis F-055**) sind vollständig implementiert, getestet und als Standardumfang im System integriert.

Die zuvor als Ausblick geführten Berechtigungen für:
* **F-007 (OIDC SSO & MFA):** `auth_security.manage`, `auth_security.view`, `user.self_mfa` (Modul `auth_security`)
* **F-034 (SCIM 2.0 Identity Provisioning):** `scim.manage`, `scim.view` (Modul `scim`)
* **F-035 & F-110 (Vertragsmanagement, Vertragsdokumente, Contract Health & SAM):** `contract.view`, `contract.create`, `contract.edit`, `contract.delete`, `contract.manage`, `contract.policy_manage`, `license.view`, `license.assign`, `license.manage`, `asset.dispose` (Modul `contract_and_license_management`)

sind nun vollwertige Bestandteile der aktiven Berechtigungs-Module (siehe [Abschnitt 4](#4-detaillierte-referenz-aller-140-berechtigungen-nach-modulen)) und der Rollen-Matrix (siehe [Abschnitt 5](#5-vollständige-rollen-berechtigungs-matrix-gesamtübersicht)).

### 6.2 Governance-Prozess für zukünftige Berechtigungen
Sobald neue funktionale Erweiterungen in ServiceAnker konzipiert werden, gilt folgender **Documentation-as-Code-Prozess**:
1. **Feature-Spezifikation:** Definition der neuen Berechtigungen im Feature-Konzept unter `docs/features/XXX-feature-name.md` anhand [`docs/features/_template.md`](features/_template.md).
2. **Roadmap-Registrierung:** Aufnahme des Features in [`docs/roadmap.md`](roadmap.md) unter *„2. Geplante funktionale Erweiterungen“*.
3. **RBAC-Registrierung:** Erfassung der neuen Slugs in diesem Dokument vor Implementierungsbeginn.
4. **Umsetzung & Scharfschaltung:** Mit Migration und Seeder-Anpassung wandern die Berechtigungen in die aktiven Modultabellen und die Gesamtmatrix; `bin/verify_docs.php` validiert die lückenlose Dokumentation.

