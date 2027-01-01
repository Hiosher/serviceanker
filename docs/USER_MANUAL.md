# ServiceAnker – Benutzer-Handbuch (Gesamtreferenz & Modul-Übersicht)

> **Version:** 1.6.2  
> **Zielgruppe:** Endanwender (Requester), Support-Mitarbeiter (Agents), Teamleiter (Teamleads), Freigabeberechtigte (Approver / CAB) & Auditoren (Revisoren)  
> **Gültigkeitsbereich:** Bedienung aller Fachfunktionen der ServiceAnker Web-Oberfläche sowie modulare Rollen-Leitfäden  
> **Verwandte Dokumente:** [Leitfaden Endanwender](user_manual/01_requester_guide.md) · [Handbuch Ticketbearbeiter](user_manual/02_agent_guide.md) · [Leitfaden Freigabeberechtigte](user_manual/03_approver_guide.md) · [Handbuch ITIL-Spezialisten](user_manual/04_itil_specialist_guide.md) · [Administrator-Handbuch](ADMIN_MANUAL.md)

---

## Modulare Rollen-Handbücher (Zielgruppen-Leitfäden)

Für maximale Übersichtlichkeit und zielgruppengerechte Nutzung ist die ServiceAnker-Benutzerdokumentation zusätzlich in vier spezialisierte Rollen-Handbücher unterteilt:

| Leitfaden | Zielgruppe & Fachbereich | Kerninhalte | Direkter Link |
| :--- | :--- | :--- | :--- |
| **01. Leitfaden für Endanwender (Self-Service)** | Melder, Kunden, Mitarbeiter | Störung melden, Servicekatalog/Bestellungen, Tickets verfolgen, KB & Feedback | [`docs/user_manual/01_requester_guide.md`](user_manual/01_requester_guide.md) |
| **02. Handbuch für Bearbeiter & Support-Teams** | Service Desk, 1st/2nd Level Agents, Teamleads | Queues, ITIL-Statusmatrix, SLAs, Notizen/E-Mail, Subtasks, Makros & KI-Assistenz | [`docs/user_manual/02_agent_guide.md`](user_manual/02_agent_guide.md) |
| **03. Leitfaden für Freigabeberechtigte & Manager** | Vorgesetzte, Budgetverantwortliche, CAB-Mitglieder | Antragsgenehmigungen, CAB-Votings, IRM-Rezertifizierung & Stellvertreter | [`docs/user_manual/03_approver_guide.md`](user_manual/03_approver_guide.md) |
| **04. Handbuch für ITIL-Spezialisten & Revisoren** | Change/Problem Manager, Incident Commander, CMDB, SAM, Auditoren | ECM (RFCs), War-Room (MIM), Problem/KEDB, CMDB, SAM-Lizenzen, Revisions-Logs | [`docs/user_manual/04_itil_specialist_guide.md`](user_manual/04_itil_specialist_guide.md) |

---

## Modul-Handbücher für Anwender & Fachbearbeiter (`docs/modules/user/`)

Ergänzend zu den vier Rollen-Leitfäden stehen für die **Anwendungs-Basis** sowie für **jedes einzelne der 16 Systemmodule** (`App\Enums\SystemModule`) eigenständige, tiefgehende Benutzer-Handbücher nach einheitlichem 5-Kapitel-Raster zur Verfügung (im Dokumentations-Center `/documentation/user` werden deaktivierte Module automatisch ausgeblendet):

| Nr. | Modul / Bereich | SystemModule-Key | Kerninhalte (Anwender & Fachbearbeiter) | Benutzer-Handbuch |
| :--- | :--- | :--- | :--- | :--- |
| **00** | **Anwendungs-Basis & Kernfunktionen** | *(Systemkern)* | Login/SSO/MFA, Profil, Benachrichtigungen, Stellvertreter, `Strg+K` Suche, Pins, Import/Export, Audit-Log | [`docs/modules/user/00_base.md`](modules/user/00_base.md) |
| **01** | **Incident- & Request-Management** | `ticketing` | Störungen (`INC#`), Service Requests (`SRQ#`), Netto-SLA, Statusmaschine, E-Mail-Threading, Subtasks | [`docs/modules/user/01_ticketing.md`](modules/user/01_ticketing.md) |
| **02** | **Enterprise Change Management** | `change_management` | 7-Phasen-RFC-Zyklus (`CHG#`), CAB-Voting, Ausbringungstypen, Change-Kalender, PIR | [`docs/modules/user/02_change_management.md`](modules/user/02_change_management.md) |
| **03** | **CMDB, Inventarverwaltung & SACM** | `cmdb` | CIs, QR-Inventur-Scan, SACM-Baselines, Drift-Detection, interaktive Blast-Radius-Topologie | [`docs/modules/user/03_cmdb.md`](modules/user/03_cmdb.md) |
| **04** | **Identity & Rights Management (IRM)** | `irm` | Stellen-Sollkonzepte, Berechtigungsanträge (`IRM#`), Soll-Ist-Abgleich, Rezertifizierung, Queue | [`docs/modules/user/04_irm.md`](modules/user/04_irm.md) |
| **05** | **Wissensdatenbank (Knowledge Base)** | `knowledge_base` | Öffentliche Selbsthilfe-FAQs, interne Runbooks, Known Errors (KEDB), Smart-Search Deflection | [`docs/modules/user/05_knowledge_base.md`](modules/user/05_knowledge_base.md) |
| **06** | **Berichte, Kennzahlen & CSAT** | `reporting_csat` | MTTR, SLA-Compliance, 1-Klick-CSAT-Feedback-Loop, Management-Reporting & Exporte | [`docs/modules/user/06_reporting_csat.md`](modules/user/06_reporting_csat.md) |
| **07** | **Systemstatus & Dienstüberwachung** | `status_page` | 5-stufige Verfügbarkeitsampel (`/status`), angekündigte Wartungsfenster, Broadcast-Banner | [`docs/modules/user/07_status_page.md`](modules/user/07_status_page.md) |
| **08** | **Künstliche Intelligenz & LLM-Assistenz** | `ai_assistant` | 6 Human-in-the-Loop KI-Assistenten (Suche, 3-Punkte-Digest, Triage, Antwortentwurf, KB-Draft, Doku-Analyse) | [`docs/modules/user/08_ai_assistant.md`](modules/user/08_ai_assistant.md) |
| **09** | **Problem Management & Ursachenanalyse** | `problem_management` | Problem-Akte (`PRB#`), 5-Why-RCA, Workaround-Broadcast, KEDB-Publikation, Incident-Auto-Close | [`docs/modules/user/09_problem_management.md`](modules/user/09_problem_management.md) |
| **10** | **Major Incident Management & War-Room** | `major_incidents` | P1-Deklaration, Incident Commander, Swarm-Roster, Live-War-Room-Timeline, Stakeholder-Broadcast, PIR | [`docs/modules/user/10_major_incidents.md`](modules/user/10_major_incidents.md) |
| **11** | **Textbausteine & Aktions-Makros** | `canned_responses_macros` | `/`-Shortcuts mit dynamischen Platzhaltern, transaktionale 1-Klick-Aktionsketten | [`docs/modules/user/11_canned_responses_macros.md`](modules/user/11_canned_responses_macros.md) |
| **12** | **IT-Vertragsmanagement & Lizenz-Compliance** | `contract_and_license_management` | Verträge mit 90/60/30-Tage-Fristenmonitor, SAM-Lizenzpools, DIN-66399-Ausmusterungsnachweis | [`docs/modules/user/12_contract_and_license_management.md`](modules/user/12_contract_and_license_management.md) |
| **13** | **Anwendungsbeschaffung & Onboarding** | `app_procurement` | Progressives Dossier (`APP#`), Split-Screen-Akte, Fach- & Test-Gates, Go-Live-Transition, PDF-Dossier | [`docs/modules/user/13_app_procurement.md`](modules/user/13_app_procurement.md) |
| **14** | **SCIM 2.0 Identity Provisioning** | `scim` | Automatisiertes Joiner/Mover/Leaver-Profilmanagement aus Cloud-IdPs (Entra ID, Okta) | [`docs/modules/user/14_scim.md`](modules/user/14_scim.md) |
| **15** | **Self-Service-Aufträge & Anträge** | `self_service_orders` | Schlanke Auftrags-, Freigabe- und Bereitstellungszentrale (`/orders`) | [`docs/modules/user/15_self_service_orders.md`](modules/user/15_self_service_orders.md) |
| **16** | **Schwachstellenmanagement** | `vulnerability_management` | Security-Cockpit (`VUL#`), Advisory-Triage (CERT-Bund/KEV/NVD/OSV), Scanner-Imports, Shadow-IT, Patch-Kampagnen, 4AP-Ausnahmen & Compliance-Berichte (`/vulnerabilities`) | [`docs/modules/user/16_vulnerability_management.md`](modules/user/16_vulnerability_management.md) |

---

## Inhaltsverzeichnis (Gesamtreferenz)

1. [Erste Schritte & Navigation](#1-erste-schritte--navigation)
    - 1.1 [Anmeldung & Abmeldung](#11-anmeldung--abmeldung)
    - 1.2 [Kennwort vergessen & Kennwort zurücksetzen](#12-kennwort-vergessen--kennwort-zurücksetzen)
    - 1.3 [Eigenes Profil, Darstellungsmodus (Dark-Mode) & Passwort ändern](#13-eigenes-profil-darstellungsmodus-dark-mode--passwort-ändern)
    - 1.4 [Das Dashboard im Überblick](#14-das-dashboard-im-überblick)
    - 1.5 [Das Rollen- und Berechtigungskonzept](#15-das-rollen--und-berechtigungskonzept)
    - 1.6 [Übersicht der Anwendungsbereiche und Controller](#16-übersicht-der-anwendungsbereiche-und-controller)
    - 1.7 [Topbar-Ergonomie: Globale Schnellsuche (Strg + K) & Individuelle Schnellzugriffe](#17-topbar-ergonomie-globale-schnellsuche-strg--k--individuelle-schnellzugriffe)
    - 1.8 [Barrierefreie Bestätigungsdialoge & Toast-Benachrichtigungen](#18-barrierefreie-bestätigungsdialoge--toast-benachrichtigungen)
2. [Für Endanwender & Kunden (Requester)](#2-für-endanwender--kunden-requester)
    - 2.0 [Universelle Auftrags- & Antragsverwaltung (/orders)](#20-universelle-auftrags---antragsverwaltung-orders)
    - 2.1 [Störung melden (Incident) mit Live-Lösungssuche](#21-störung-melden-incident-mit-live-lösungssuche)
        - 2.1.1 [Einheitliches Ticketnummern-Format](#211-einheitliches-ticketnummern-format)
    - 2.2 [Serviceanfrage stellen (Service Request über Katalog)](#22-serviceanfrage-stellen-service-request-über-katalog)
    - 2.3 [Eigene Tickets einsehen & verfolgen](#23-eigene-tickets-einsehen--verfolgen)
    - 2.4 [Mit dem Support kommunizieren (Kommentare & E-Mail)](#24-mit-dem-support-kommunizieren-kommentare--e-mail)
    - 2.5 [Dateianhänge hochladen & herunterladen](#25-dateianhänge-hochladen--herunterladen)
    - 2.6 [Lösung bestätigen oder Ticket wiedereröffnen](#26-lösung-bestätigen-oder-ticket-wiedereröffnen)
    - 2.7 [Zufriedenheitsbewertung abgeben (CSAT)](#27-zufriedenheitsbewertung-abgeben-csat)
    - 2.8 [Wissensdatenbank & FAQ nutzen](#28-wissensdatenbank--faq-nutzen)
    - 2.9 [Statusseite bei Systemstörungen prüfen](#29-statusseite-bei-systemstörungen-prüfen)
    - 2.10 [Neue Berechtigungen beantragen & eigene Zugriffe einsehen (IRM)](#210-neue-berechtigungen-beantragen--eigene-zugriffe-einsehen-irm)
3. [Für Bearbeiter & Support-Teams (Agents & Teamleads)](#3-für-bearbeiter--support-teams-agents--teamleads)
    - 3.1 [Ticket-Warteschlangen, Aktivitätstracking & Ergonomie der Ticket-Übersicht](#31-ticket-warteschlangen-aktivitätstracking--ergonomie-der-ticket-übersicht)
    - 3.2 [Ticket übernehmen & Zuweisung steuern](#32-ticket-übernehmen--zuweisung-steuern)
    - 3.3 [Der ITIL-Ticket-Lebenszyklus, Statusübergänge & Rollenberechtigungen](#33-der-itil-ticket-lebenszyklus-statusübergänge--rollenberechtigungen)
        - 3.3.1 [Erlaubte Statusübergänge je Rolle und Modus (ITIL vs. Praxis / Individuell)](#331-erlaubte-statusübergänge-je-rolle-und-modus-itil-vs-praxis--individuell)
        - 3.3.2 [Pflichtfelder & Bedingungen bei Statuswechseln](#332-pflichtfelder--bedingungen-bei-statuswechseln)
        - 3.3.3 [Automatische Statusübergänge durch Nebenaktionen](#333-automatische-statusübergänge-durch-nebenaktionen)
        - 3.3.4 [Vollständige Matrix der Ticket-Berechtigungen nach Rolle (RBAC)](#334-vollständige-matrix-der-ticket-berechtigungen-nach-rolle-rbac)
    - 3.4 [Ergonomische Schnellaktions-Fußzeile & Einklappbare Seitenleiste](#34-ergonomische-schnellaktions-fußzeile--einklappbare-seitenleiste)
    - 3.5 [Netto-SLA-Fristen & automatisches Pausieren](#35-netto-sla-fristen--automatisches-pausieren)
    - 3.6 [Öffentliche Kommentare vs. Interne Notizen](#36-öffentliche-kommentare-vs-interne-notizen)
    - 3.7 [Verlauf-Ergonomie: Einklappbare Einträge & Fokus auf die letzte Nachricht](#37-verlauf-ergonomie-einklappbare-einträge--fokus-auf-die-letzte-nachricht)
    - 3.8 [E-Mails direkt aus dem Ticket versenden, beantworten & weiterleiten](#38-e-mails-direkt-aus-dem-ticket-versenden-beantworten--weiterleiten)
    - 3.9 [Konflikterkennung (Agent Collision Detection)](#39-konflikterkennung-agent-collision-detection)
    - 3.10 [Teilaufgaben (Subtasks) abhaken & verwalten](#310-teilaufgaben-subtasks-abhaken--verwalten)
    - 3.11 [Master-/Child-Tickets & Workarounds verknüpfen](#311-master-child-tickets--workarounds-verknüpfen)
    - 3.12 [Tickets zwischen Service-Centern übergeben (Transfer)](#312-tickets-zwischen-service-centern-übergeben-transfer)
    - 3.13 [Wissensartikel & Known Errors verfassen](#313-wissensartikel--known-errors-verfassen)
    - 3.14 [KI-Assistenzfunktionen im Bearbeiter-Alltag (Human-in-the-Loop)](#314-ki-assistenzfunktionen-im-bearbeiter-alltag-human-in-the-loop)
4. [Für Freigabeberechtigte & Manager (Approver / CAB)](#4-für-freigabeberechtigte--manager-approver--cab)
    - 4.1 [Genehmigung von Serviceanfragen](#41-genehmigung-von-serviceanfragen)
    - 4.2 [Change Advisory Board (CAB): Änderungen freigeben](#42-change-advisory-board-cab-änderungen-freigeben)
    - 4.3 [Rezertifizierung von Berechtigungen (IRM Kampagnen)](#43-rezertifizierung-von-berechtigungen-irm-kampagnen)
5. [Enterprise Change Management (ECM)](#5-enterprise-change-management-ecm)
    - 5.1 [Änderungsantrag erstellen (RFC)](#51-änderungsantrag-erstellen-rfc)
    - 5.2 [Der 8-Phasen-Lebenszyklus eines Changes](#52-der-8-phasen-lebenszyklus-eines-changes)
    - 5.3 [Change-Kalender & Kollisionsprüfung](#53-change-kalender--kollisionsprüfung)
    - 5.4 [Post-Implementation Review (PIR) abschließen](#54-post-implementation-review-pir-abschließen)
6. [Problem Management & Ursachenanalyse (RCA / KEDB)](#6-problem-management--ursachenanalyse-rca--kedb)
    - 6.1 [Übersicht & Lebenszyklus eines Problems](#61-übersicht--lebenszyklus-eines-problems)
    - 6.2 [Problem erfassen & Störungen (Incidents) verknüpfen](#62-problem-erfassen--störungen-incidents-verknüpfen)
    - 6.3 [Ursachenanalyse (RCA), Stammdaten & 5-Why-Methodik](#63-ursachenanalyse-rca-stammdaten--5-why-methodik)
    - 6.4 [Workaround broadcasten & Störungen aktualisieren](#64-workaround-broadcasten--störungen-aktualisieren)
    - 6.5 [Problem lösen & Auto-Closing verknüpfter Incidents](#65-problem-lösen--auto-closing-verknüpfter-incidents)
    - 6.6 [Known Error Database (KEDB) & Change Request (RFC) erstellen](#66-known-error-database-kedb--change-request-rfc-erstellen)
7. [Major Incident Management (MIM) & Live-War-Room](#7-major-incident-management-mim--live-war-room)
    - 7.1 [Krisen-Cockpit (`/major-incidents`)](#71-krisen-cockpit-major-incidents)
    - 7.2 [Major Incident deklarieren (`/tickets/{id}`)](#72-major-incident-deklarieren-ticketsid)
    - 7.3 [Der Live-War-Room (`/major-incidents/{id}/war-room`)](#73-der-live-war-room-major-incidentsidwar-room)
    - 7.4 [Post-Incident Review (PIR) & Lessons Learned (`/major-incidents/{id}/pir`)](#74-post-incident-review-pir--lessons-learned-major-incidentsidpir)
    - 7.5 [Textbausteine (Canned Responses) & 1-Klick-Aktions-Makros in der Ticketbearbeitung](#75-textbausteine-canned-responses--1-klick-aktions-makros-in-der-ticketbearbeitung)
8. [CMDB & Asset-Verwaltung im Alltag](#8-cmdb--asset-verwaltung-im-alltag)
    - 8.1 [Assets suchen, anlegen & Detailansicht verstehen](#81-assets-suchen-anlegen--detailansicht-verstehen)
    - 8.2 [Assets mit Tickets verknüpfen](#82-assets-mit-tickets-verknüpfen)
    - 8.3 [Beziehungen & Auswirkungsanalyse visualisieren](#83-beziehungen--auswirkungsanalyse-visualisieren)
    - 8.4 [Mobiler Inventur-Scan via QR-Code](#84-mobiler-inventur-scan-via-qr-code)
9. [Für Revisoren & Auditoren (Revisor)](#9-für-revisoren--auditoren-revisor)
    - 9.1 [Das Read-Only- und Self-Service-Verhalten des Systems](#91-das-read-only--und-self-service-verhalten-des-systems)
    - 9.2 [Revisionssicheres Audit-Log durchsuchen & filtern](#92-revisionssicheres-audit-log-durchsuchen--filtern)
    - 9.3 [Export von Revisionsberichten](#93-export-von-revisionsberichten)
10. [Datenverwaltung (Import & Export)](#10-datenverwaltung-import--export)
    - 10.1 [Daten exportieren (CSV & JSON)](#101-daten-exportieren-csv--json)
    - 10.2 [Geführter Import-Assistent](#102-geführter-import-assistent)
    - 10.3 [IT-Vertragsmanagement & Software-Lizenz-Compliance (SAM)](#103-it-vertragsmanagement--software-lizenz-compliance-sam)
11. [Häufige Fragen & Fehlerbehebung (FAQ)](#11-häufige-fragen--fehlerbehebung-faq)
    - 11.1 [Warum kann ein Ticket nicht auf „Gelöst“, „Geschlossen“ oder „Warten auf Kunde“ gesetzt werden?](#111-warum-kann-ein-ticket-nicht-auf-gelöst-geschlossen-oder-warten-auf-kunde-gesetzt-werden)
    - 11.2 [Warum läuft die SLA-Zeit bei manchen Tickets nicht weiter?](#112-warum-läuft-die-sla-zeit-bei-manchen-tickets-nicht-weiter)
    - 11.3 [Warum erscheint eine Warnung, dass ein Kollege das Ticket bearbeitet?](#113-warum-erscheint-eine-warnung-dass-ein-kollege-das-ticket-bearbeitet)
    - 11.4 [Warum sehe ich den Hinweis „Wartungsmodus aktiv (HTTP 503)“?](#114-warum-sehe-ich-den-hinweis-wartungsmodus-aktiv-http-503)
    - 11.5 [Wo finde ich meine bisher geschlossenen Tickets?](#115-wo-finde-ich-meine-bisher-geschlossenen-tickets)

---

## 1. Erste Schritte & Navigation

### 1.1 Anmeldung & Abmeldung
* **Aufruf:** Öffne die URL deines ServiceAnker-Systems (z. B. `http://localhost:8080/login`).
* **Anmeldung:** Gib deinen Benutzernamen (oder E-Mail-Adresse) und dein Kennwort ein.
* **Abmeldung:** Klicke oben rechts in der Navigationsleiste auf deinen Benutzernamen und wähle **Abmelden**.
* **Direktlinks (Deeplinks):** Klickst du auf einen Link in einer Benachrichtigungs-E-Mail (z. B. zu einem Ticket `/tickets/123`, einer Genehmigung oder einer Beschaffungsakte `/app-procurement/45`) und bist noch nicht angemeldet, wirst du zur Anmeldemaske geführt. Nach erfolgreicher Authentifizierung (inkl. optionaler 2-Faktor-Abfrage oder Enterprise SSO) leitet ServiceAnker dich automatisch direkt zum gewünschten Vorgang weiter.

### 1.2 Kennwort vergessen & Kennwort zurücksetzen
Hast du dein Kennwort vergessen, kannst du es selbstständig zurücksetzen:
1. Klicke auf der Login-Seite auf **„Kennwort vergessen?“** (`/password-reset`).
2. Trage deine registrierte E-Mail-Adresse ein und klicke auf **„Reset-Link anfordern“**.
3. Du erhältst eine E-Mail mit einem sicheren Einmal-Link (Gültigkeit: 30 Minuten).
4. Klicke auf den Link in der E-Mail, vergib ein neues Kennwort und bestätige die Eingabe.

### 1.3 Eigenes Profil, Darstellungsmodus (Dark-Mode) & Passwort ändern
Unter **Mein Profil** (`/profile`, `ProfileController`) sowie direkt im Benutzer-Dropdown oben rechts:

* **Mein Arbeitsplatz / Standort:** Du kannst freiwillig deinen aktuellen Arbeitsplatz-Standort (z. B. *Hauptsitz › Gebäude B › 2. OG › Raum 214*) hinterlegen, ändern oder wieder entfernen. Der Standort unterstützt das Service-Team bei Vor-Ort-Hilfe und erscheint für Bearbeiter direkt in der Melder-Karte eines Tickets.
* **Meine zugewiesenen Geräte:** Bei aktivem CMDB-Modul siehst du im Profil kompakt alle Geräte, die dir aktuell persönlich zugewiesen sind – inklusive 1-Klick-Einstieg *„Störung melden“* für das jeweilige Gerät.
* **Stammdaten:** Hier siehst du deinen Benutzernamen, deine E-Mail-Adresse, deine zugewiesene Rolle sowie deine Organisationsposition.
* **Erscheinungsbild & Darstellung (System / Hell / Dunkel):** Über den dreistufigen Umschalter im aufgeklappten Benutzer-Menü oben rechts oder im Abschnitt *„Erscheinungsbild & Darstellung“* unter `/profile` wechselst du verzögerungsfrei ohne Seiten-Reload zwischen **System** (Standard – folgt automatisch der Hell-/Dunkel-Einstellung deines Betriebssystems), **Hell** und **Dunkel** (kontraststarkes Slate-Dark-Theme). Das zentral konfigurierte Corporate-Farbschema wird dabei automatisch über `AppearanceController` (`/appearance/custom-scheme.css`) geladen. Druckansichten und PDF-Dossiers werden automatisch immer im hellen Drucklayout ausgegeben.
* **Anzeigesprache wechseln (`LocaleController`, `POST /locale`):** ServiceAnker steht standardmäßig auf Deutsch und Englisch bereit (abhängig von den durch die Administration freigegebenen Sprachen). Du kannst deine persönliche Anzeigesprache jederzeit direkt im Benutzer-Dropdown, unter *„Mein Profil → Sprache & Region“*, auf der Anmeldeseite oder im Demo-Banner umschalten. Die Auswahl wird für angemeldete Konten dauerhaft gespeichert (im Demo- und Prüfmodus isoliert per Session/Cookie) und steuert neben der Oberfläche auch Datums-/Zahlenformate, persönliche E-Mail-Benachrichtigungen, interaktive PDF-/CSV-Exporte sowie KI-Antwortentwürfe.
* **Kennwort ändern:** Gib dein aktuelles Kennwort und zweimal das neue Kennwort ein. Das Kennwort muss den betrieblichen Komplexitätsanforderungen genügen.

### 1.3.1 Zwei-Faktor-Authentifizierung (MFA / TOTP) einrichten
Unter **Mein Profil → MFA** (`/profile/mfa`, `ProfileMfaController`):
* Schütze dein Benutzerkonto mit zeitbasierten Einmalkennwörtern (**TOTP nach RFC 6238**).
* **Einrichtung per QR-Code:** Scanne den angezeigten QR-Code mit einer Authenticator-App (z. B. Microsoft Authenticator, Google Authenticator, 1Password, Bitwarden oder FreeOTP). Gib zur Bestätigung den aktuellen 6-stelligen Code ein.
* **Notfall-Wiederherstellungscodes:** Nach der Aktivierung erhältst du 8 persönliche Recovery-Codes (Format `xxxx-xxxx`). Speichere diese an einem sicheren Ort. Solltest du dein Smartphone verlieren, kannst du dich mit einem Recovery-Code anmelden. Jeder Code ist genau einmal gültig.
* **MFA verwalten & Deaktivieren:** Du kannst jederzeit neue Recovery-Codes generieren oder die Zwei-Faktor-Authentifizierung unter Eingabe deines Kennworts deaktivieren.

### 1.3.2 Modulare Benachrichtigungs-Präferenzen (E-Mail-Steuerung)
Unter **Mein Profil → Benachrichtigungen** (`/profile/notifications`, `ProfileNotificationController`):
* **Steuerung nach Modulen, Rolle und Ereignissen:** Du kannst für jedes aktive Modul granular festlegen, bei welchen Ereignissen du per E-Mail benachrichtigt werden möchtest. Es werden nur Kategorien und Ereignisse angezeigt, die zu aktiven Modulen und deiner ITIL-Rolle passen (Endanwender sehen keine internen Betriebs-, CAB-, Vertrags- oder Schwachstellen-Alarme). Präferenzen ausgeblendeter Module oder Rollen bleiben im Hintergrund erhalten.
* **Anwendungsbeschaffung & Onboarding:** Eigene Kategorie für Prüf-Gate Zuweisungen, Prüfer-Rückfragen (Clarifications), Melder-Antworten sowie Freigabe- und Ablehnungsbescheide inklusive direkter Deep-Links ins Portal (`/procurement/{id}#gate-{gateId}`).
* **1-Klick-Schnellvoreinstellungen (Presets):**
  * **Nur Notfälle & Zuweisungen (Empfohlen für 2nd/3rd-Level):** Benachrichtigt dich sofort bei dir direkt zugewiesenen Tickets (`ticket.assigned`), zugewiesenen Beschaffungs-Gates (`procurement.gate_assigned`), offenen Rückfragen, SLA-Eskalationen, Genehmigungsanträgen und Major Incident Broadcasts – schaltet jedoch Routine-Mails stumm.
  * **Standard / Meine Vorgänge (Empfohlen für aktive Bearbeiter):** Aktiviert E-Mails für alle Vorgänge, bei denen du Bearbeiter, Melder, Prüfer oder Genehmiger bist.
  * **Vollständiger Feed (Alles):** Schaltet sämtliche Benachrichtigungen inklusive Center-Transfers ein.
  * **Keine E-Mails (Stummschaltung):** Deaktiviert alle E-Mail-Benachrichtigungen.
* **Sicherheits-Pflichtbenachrichtigungen:** Transaktionale Sicherheits- und Account-Mails (z. B. Passwort-Reset-Links) sind als Pflichtbenachrichtigungen markiert und können aus Sicherheitsgründen niemals deaktiviert werden.

### 1.3.3 Persönliche Stellvertreter-Regelung (Freigaben & Abwesenheiten)
Unter **Mein Profil → Stellvertreter** (`/profile/deputies`, `ProfileDeputyController`):
* **Stellvertreter für Genehmigungen hinterlegen:** Füge einen oder mehrere aktive Kollegen hinzu, die während deines Urlaubs oder bei Abwesenheit anstehende Freigaben in Tickets (Service Requests, Changes) in deinem Namen entscheiden dürfen.
* **Gültigkeitszeitraum (Von / Bis):** Definiere optional ein Start- und Enddatum für die Vertretung (z. B. den konkreten Urlaubszeitraum). Ohne Datumsangabe gilt die Stellvertretung dauerhaft, bis sie deaktiviert oder gelöscht wird.
* **Sofortige Aktivierung/Deaktivierung:** Über einen einfachen Klick auf *Deaktivieren* / *Aktivieren* lässt sich jede Stellvertretung temporär pausieren, ohne die Konfiguration löschen zu müssen.
* **Transparente Übersicht aktiver Vertretungen:** Die untere Tabelle listet alle Kollegen auf, für die du aktuell als Stellvertreter berechtigt bist, inklusive Gültigkeitszeitraum.
* **Revisionssicherheit & Audit-Trail:** Bei Entscheidungen durch einen Stellvertreter bleibt der primär zugewiesene Genehmiger unverändert im Datensatz vermerkt. Der tatsächlich handelnde Benutzer wird dauerhaft in `decided_by_user_id` festgehalten und im Ticket-Verlauf sowie Audit-Log mit dem Hinweis *(in Vertretung)* transparent ausgewiesen.

### 1.4 Das Dashboard im Überblick
Nach der Anmeldung gelangst du auf das **rollenadaptive Dashboard** (`/`), das Cockpit, Kennzahlen und Schnellaktionen gezielt an deine ITIL-Rolle anpasst:
* **Als Melder (Requester):** Du siehst die intelligente Schnellsuche, Direkteinstiege für Störungen und Serviceanfragen sowie deine offenen Tickets und Aufträge.
* **Als Bearbeiter (Agent) & Teamleitung (Teamlead):** Du siehst sofort deine zugewiesenen, unzugewiesenen und SLA-kritischen Tickets, aktive Major Incidents sowie direkte Queue- und Berichts-Einstiege; der Self-Service-Zusatzbereich lässt sich kompakt auf- und zuklappen.
* **Als Genehmiger (Approver):** Du siehst ein kompaktes Genehmigungs-Cockpit mit Direktlinks in den modulübergreifenden **Genehmigungs-Hub „Meine Genehmigungen“** (`/orders?tab=approvals`) über Tickets, Changes (CAB), Anwendungsbeschaffungen, Schwachstellen-Ausnahmen und aktive IRM-Rezertifizierungen.
* **Als Inventarverwalter (Asset Manager):** Du siehst deinen CMDB- und SAM-Fokus mit Kennzahlen zu offenen Drifts, Vertragsfristen und Lizenz-Compliance (inkl. überbuchter und abgelaufener Lizenzen).
* **Als Prüfer (Revisor):** Du siehst das schreibgeschützte Revisions-Cockpit mit direktem Zugriff auf Audit-Logs, Berichte und Daten-Exporte.
* **Als Administrator (Admin):** Du erhältst zusätzlich einen prioritären **Vier-Augen-Fokusbanner**, sobald offene Berechtigungs- oder Modulfreigaben auf eine Zweitprüfung warten.

### 1.5 Das Rollen- und Berechtigungskonzept
ServiceAnker passt die Menüführung und sichtbare Funktionen dynamisch an deine Rolle an:
* **Requester:** Kann eigene Anfragen stellen, bearbeiten und Feedback abgeben.
* **Agent:** Bearbeitet Tickets, führt CIs und pflegt die Wissensdatenbank.
* **Teamlead:** Verwaltet Team-Tickets, priorisiert, übernimmt Eskalationen und wertet KPI-/SLA- sowie CSAT-Berichte aus.
* **Asset Manager:** Pflegt Inventarobjekte (CMDB inkl. SACM-Baselines, Drifts, Topologie & externem Sync), IT-Verträge & Software-Lizenzen (SAM inkl. DIN-66399-Ausmusterung), CMDB-Importe/-Exporte, QR-Code-Etiketten, Discovery-Scanner, Go-Live-Transitions sowie eigene Self-Service-Anfragen.
* **Approver:** Prüft und genehmigt Serviceanfragen, Changes (CAB), Beschaffungs-Gates, Schwachstellen-Ausnahmen und IRM-Rechte zentral über „Meine Genehmigungen“ (`/orders?tab=approvals`).
* **Revisor:** Vollständiger Lesezugriff auf alle Bereiche und Audit-Logs ohne operative Schreibrechte.
* **Admin:** Konfiguriert das Gesamtsystem (siehe [Administrator-Handbuch](ADMIN_MANUAL.md)).

### 1.6 Übersicht der Anwendungsbereiche und Controller

Zur Orientierung für Anwender und Entwickler bildet die folgende Übersicht die Benutzeroberfläche auf die verarbeitenden Controller ab:

| Anwendungsbereich | URL-Pfad | Zuständiger Controller | Primäre Zielgruppe |
| :--- | :--- | :--- | :--- |
| **Anmeldung & Authentifizierung** | `/login`, `/logout` | `AuthController` | Alle Benutzer |
| **Kennwort-Zurücksetzen** | `/password-reset` | `PasswordResetController` | Alle Benutzer |
| **Persönliches Profil** | `/profile` | `ProfileController` | Alle Benutzer |
| **Sprachwechsel & Frontend-Katalog** | `/locale`, `/i18n/{locale}.js` | `LocaleController` | Alle Benutzer & Gäste |
| **Corporate-Design-Stylesheet** | `/appearance/custom-scheme.css` | `AppearanceController` | Alle Benutzer & Gäste |
| **Zwei-Faktor-Authentifizierung (MFA / TOTP)** | `/profile/mfa` | `ProfileMfaController` | Alle Benutzer |
| **Benachrichtigungs-Präferenzen** | `/profile/notifications` | `ProfileNotificationController` | Alle Benutzer |
| **Stellvertreter-Verwaltung (Freigaben)** | `/profile/deputies` | `ProfileDeputyController` | Alle Benutzer |
| **Haupt-Dashboard (Rollenadaptiv)** | `/` | `DashboardController` | Alle Benutzer (rollenadaptiv je ITIL-Profil) |
| **Aufträge & Zentraler Genehmigungs-Hub** | `/orders`, `/orders?tab=approvals` | `OrderController` | Alle Benutzer (Self-Service) & Genehmiger (5-Domänen-Hub) |
| **Schwachstellenmanagement (Cockpit, Triage, Scanner & Berichte)** | `/vulnerabilities`, `/vulnerabilities/triage`, `/vulnerabilities/imports`, `/vulnerabilities/shadow-it`, `/vulnerabilities/campaigns`, `/vulnerabilities/exceptions`, `/vulnerabilities/reports` | `VulnerabilityController` | ISB, Bearbeiter, Teamleitung, Genehmiger, Asset-Verantwortliche, Revisor |
| **Tickets (Incidents & Requests)**| `/tickets/*` | `TicketController` | Requester, Agent, Teamlead |
| **Major Incident Management & War-Room** | `/major-incidents/*` | `MajorIncidentController` | Agent, Teamlead, Incident Commander |
| **Problem Management & RCA** | `/problems/*` | `ProblemController` | Agent, Teamlead, Problem Manager |
| **Change Management (ECM & CAB)** | `/changes/*` | `ChangeController` | Agent, Teamlead, Approver |
| **CMDB & Asset-Inventar** | `/cmdb/*` | `CmdbController` | Agent, Teamlead, Asset Manager |
| **Standorte & Räume** | `/locations` | `LocationController` | Agent, Teamlead, Asset Manager, Facility Management (Custom-Rolle), Revisor, Admin |
| **Service Configuration Management (SACM)** | `/cmdb/baselines`, `/cmdb/drifts`, `/cmdb/health`, `/cmdb/{id}/topology` | `SacmController` | Agent, Teamlead, Asset Manager, Approver, Revisor, Admin |
| **Identity & Rights Management (IRM)** | `/irm/request`, `/irm/my-access`, `/irm/team-access`, `/irm/entitlements`, `/irm/entitlements/connectors`, `/irm/positions` (Fallback bei deaktiviertem IRM: `/admin/settings/positions`), `/irm/actual-entitlements`, `/irm/certification`, `/irm/queue` | `AccessRequestController`, `EntitlementController`, `ProvisioningConnectorController`, `PositionController`, `TargetSystemImportController`, `CertificationController`, `ProvisioningQueueController` | Requester, Approver, Agent, Teamlead, Revisor, Admin |
| **IT-Vertragsmanagement** | `/contracts/*` | `ContractController` | Teamlead, Asset Manager, Revisor |
| **Software-Lizenzmanagement (SAM)** | `/licenses/*` | `LicenseController` | Teamlead, Asset Manager, Lizenzmanager, Revisor |
| **Anwendungsbeschaffung & Software-Onboarding** | `/app-procurement/*` | `AppProcurementController` | Requester, Agent, Teamlead, Approver (ISB/DSB/Architektur/Einkauf), Revisor, Admin |
| **Beschaffungs- & Prozess-Reporting** | `/app-procurement/reporting` | `ProcurementReportingController` | Teamlead, Revisor, Admin, Prozessmanager |
| **Wissensdatenbank** | `/kb/*` | `KnowledgeBaseController` | Alle Benutzer |
| **Dokumentations-Center & Handbücher** | `/documentation/*` | `DocumentationController` | Alle Benutzer (rollenbasierter Katalog) |
| **CSAT-Zufriedenheitsbewertung** | `/feedback/*` | `FeedbackController` | Requester |
| **Öffentliche Statusseite** | `/status` | `StatusPageController` | Alle Benutzer / Kunden |
| **Reporting & Kennzahlen** | `/reports` | `ReportController` | Teamlead, Revisor, Admin |
| **Revisionssicheres Audit-Log** | `/audit` | `AuditLogController` | Revisor, Admin |
| **Datenverwaltung (Import/Export)**| `/data/*` | `DataManagementController` | Asset Manager, Teamlead, Revisor (Export/Verlauf), Admin |
| **Topbar-Schnellzugriffe (Pins)** | `/api/quick-links/*` | `UserQuickLinkController` | Alle Benutzer |
| **Globale Spotlight-Suche (`Strg+K`)** | `/api/search/global` | `GlobalSearchController` | Alle Benutzer |

---

### 1.7 Topbar-Ergonomie: Globale Schnellsuche (Strg + K) & Individuelle Schnellzugriffe

Die Applikations-Topbar am oberen Bildschirmrand steht jedem Benutzer permanent zur Verfügung und bietet zwei zentrale Produktivitätswerkzeuge:

#### 1.7.1 Globale Spotlight-Suche (`GlobalSearchController`, `Strg + K`)
* **Tastenkürzel:** Drücke an beliebiger Stelle im System **`Strg + K`** (bzw. `Cmd + K` auf macOS) oder klicke auf das zentrierte Suchfeld in der Topbar (`🔍 Suchen...`), um das schwebende Spotlight-Suchfenster zu öffnen.
* **Modulübergreifende Sofort-Ergebnisse:** Ab der Eingabe von 2 Zeichen durchsucht das System simultan alle aktiven und für deine Berechtigungen freigegebenen Bereiche:
  * **Tickets & Service-Katalog:** Direktsuche nach Ticket-Nummern (z. B. `#1042` oder `INC#2026-001`), Schlagworten im Betreff sowie passenden Service-Katalog-Vorlagen (`/tickets/create-request`).
  * **Major Incidents (MIM):** Direkter Sprung in aktive Krisen-War-Rooms für berechtigte Bearbeiter und zugewiesene Responder.
  * **Anwendungsbeschaffung:** Suche nach Beschaffungsnummern (`APP#...`), Titel, Software oder Hersteller (Endanwender sehen ausschließlich eigene Anträge).
  * **Verträge & Software-Lizenzen (SAM):** Schnelles Auffinden von IT-Verträgen (Vertragsnummer, Titel, Lieferant, Kostenstelle) und Lizenzpools (Produkt, Hersteller, Modell) bei vorliegendem Lese-Recht.
  * **CMDB-Assets:** Auffinden von Servern, Arbeitsplätzen und Geräten nach Hostname, Asset-Tag, Seriennummer oder IP-Adresse.
  * **Wissensdatenbank:** Schneller Zugriff auf veröffentlichte Anleitungen und Standard-Lösungen.
  * **Benutzer & Kontakte:** Finden von Kollegen und Teammitgliedern nach Name oder E-Mail-Adresse (nur mit `user.view`).
  * **Changes & Problems:** Relevante RFCs und Problem-Tickets im Schnellzugriff.
  * **Identity & Rechte (IRM):** Direktsuche nach organisatorischen Stellen und Rezertifizierungskampagnen gemäß IRM-Rechten.
  * **Systemstatus:** Suche nach überwachten IT-Services und deren aktuellem Betriebszustand (`/status`).
* **Tastaturnavigation:** Navigiere mit den `Pfeiltasten (Hoch/Runter)` durch die Trefferliste und drücke `Enter`, um direkt zum gewählten Vorgang zu springen. Mit `Esc` schließt du das Suchfenster jederzeit.

#### 1.7.2 Individuelle Schnellzugriffe & Bookmarks (`UserQuickLinkController`)
* **1-Klick-Anheften (`[📌]`-Icon):** Neben dem Seitentitel in der Topbar befindet sich eine Stecknadel. Ein Klick darauf pinnt die aktuell geöffnete Ansicht (z. B. eine gefilterte Ticketliste oder ein CMDB-Register) als Chip in deine persönliche Topbar-Leiste.
* **Dauerhafte Persistenz:** Bis zu 8 persönliche Schnellzugriffe bleiben pro Benutzer in der Datenbank gespeichert und stehen geräteübergreifend zur Verfügung.
* **Verwaltung & Sortierung (`[+]`-Icon):** Über den Button `[+]` am Ende der Schnellzugriffsleiste öffnet sich der Verwaltungsdialog:
  * Schnellzugriffe mit den Pfeiltasten `↑` und `↓` in der Anzeigereihenfolge verschieben.
  * Namen und verknüpfte Icons (Ticket, Server, Wissen, Stern, Ordner etc.) anpassen.
  * Nicht mehr benötigte Schnellzugriffe mit einem Klick entfernen.

### 1.8 Barrierefreie Bestätigungsdialoge & Toast-Benachrichtigungen

Um über alle Browser und Betriebssysteme hinweg ein einheitliches, ruhiges und sicheres Arbeitsumfeld zu gewährleisten, verwendet ServiceAnker keine nativen Browser-Popups:
* **Modale Bestätigungsdialoge:** Bei sicherheitskritischen Aktionen (z. B. Stellvertretung löschen, MFA deaktivieren, Ticket an ein anderes Center übergeben oder Krisen-War-Room eröffnen) öffnet sich ein zentrierter Dialog im ServiceAnker-Design. Um Fehlbedienungen zu vermeiden, liegt bei Löschaktionen der Tastaturfokus standardmäßig auf **„Abbrechen“**. Du kannst jeden Dialog jederzeit mit der `Escape`-Taste abbrechen oder mit `Enter` bestätigen.
* **Einheitliche Toast-Meldungen & flächendeckend erhaltene Scroll-Position:** Alle Rückmeldungen zu deinen Aktionen (Erfolg, Hinweis, Warnung und Fehler) – sowohl im laufenden Betrieb als auch auf Anmeldeseiten – erscheinen immer an derselben Stelle als schwebende Kacheln unten rechts (mobil über die volle Breite am unteren Rand). Erfolgs- und Informationsmeldungen sowie Warnungen blenden sich nach einigen Sekunden mit dezentem Fortschrittsbalken automatisch wieder aus (beim Hovern oder Fokussieren pausiert der Timer), während Fehlermeldungen so lange sichtbar bleiben, bis du sie aktiv schließt; ab drei gleichzeitigen Meldungen steht dir zusätzlich **„Alle schließen“** zur Verfügung. Zudem merkt sich ServiceAnker automatisch deine Scroll-Position – sowohl in der linken Hauptnavigation und in der Seitenleiste des Dokumentations-Centers (über Seitenwechsel und Ein-/Ausklappen hinweg, inklusive automatischem Einblenden des aktiven Eintrags bei Sprüngen über Suche oder Schnellzugriffe) als auch in langen Arbeitsansichten, breiten Tabellen, Ticket- und Beschaffungs-Seitenleisten, beim Öffnen/Schließen von Bearbeitungsdialogen sowie beim Neuladen (`F5`) oder Zurückspringen über die Browser-Historie.

---

## 2. Für Endanwender & Kunden (Requester)

> 💡 **Eigenständiger Leitfaden:** Ein kompakter, fokussierter Leitfaden speziell für Melder und Endanwender steht unter [`docs/user_manual/01_requester_guide.md`](user_manual/01_requester_guide.md) zur Verfügung.

### 2.0 Universelle Auftrags- & Antragsverwaltung (`/orders`)
Wenn in deiner ServiceAnker-Instanz das klassische Helpdesk-Ticketing deaktiviert ist (z. B. bei reinem IRM-Betrieb), tritt an die Stelle des Menüpunkts **Tickets** der schlanke Bereich **Aufträge** (`/orders`):
* **Meine Aufträge & Rechte:** Vollständige Übersicht aller beantragten und zugewiesenen Berechtigungen, Herkunft (Sollkonzept vs. Direktantrag) und Bearbeitungsstatus.
* **Neuer Antrag:** Über den Button *„Neuer Antrag / Berechtigung anfordern“* gelangst du direkt in den Berechtigungskatalog (`/irm/request`).
* **Genehmigungen:** Führungskräfte und Prüfer sehen hier alle zur Zweitfreigabe anstehenden Anträge.
* **Bereitstellung:** IT-Bearbeiter erhalten direkten Zugriff auf noch ausstehende Provisionierungsaufgaben.

### 2.1 Störung melden (Incident) mit Live-Lösungssuche
Eine Störung liegt vor, wenn ein bestehender IT-Dienst unterbrochen ist oder fehlerhaft arbeitet (z. B. Drucker streikt, Outlook startet nicht).

1. Klicke in der Navigation auf **Tickets → Störung melden** (`/tickets/create-incident`). Das Erfassungsformular nutzt dasselbe übersichtliche **2-Spalten-Layout** wie die spätere Ticket-Bearbeitungssicht: links führt dich ein kompakter 3-Stufen-Einstieg durch die Erfassung, rechts findest du in der mitlaufenden Seitenleiste stets an derselben Stelle die einklappbaren Karten **Melder & Mitmelder**, **Klassifizierung**, **Verknüpfte Geräte / Systeme (CMDB)** und **Dateianhänge**.
2. **Stufe 1 – Einstiegsbereich wählen:** Wähle per Klick den passenden Bereich (z. B. *Hardware & Arbeitsplatz*, *Software & Anwendungen* oder *Sonstiges*). Passende Störungsvorlagen werden daraufhin automatisch vorgefiltert.
3. **Stufe 2 – Vorlage, betroffenes Gerät / Anwendung & Zuständigkeit:**
   * Wähle optional eine **Störungsvorlage** (befüllt Betreff und Checkliste vor) und/oder das **betroffene Gerät / die Anwendung** aus deiner datensparsamen Auswahlliste (*Meine zugewiesenen Geräte*, *Geräte an meinem Standort* sowie *Freigegebene Anwendungen & Dienste*).
   * Die **Live-Zuständigkeitsanzeige** zeigt dir sofort, welches Support-Team zuständig ist: Ist am Gerät oder an der Anwendung (bzw. dem zugehörigen Typ) ein 1st-Level-Service-Center hinterlegt, geht die Störung automatisch dorthin – ist nur ein 2nd-Level-Fachteam gepflegt, direkt an dieses 2nd-Level-Team; ansonsten greift das Service-Center der gewählten Vorlage oder ein am Einstiegsbereich hinterlegtes Standard-Service-Center. Legt keines davon automatisch ein Team fest und stehen mehrere Service-Center zur Auswahl, bleibt das Feld bewusst leer und fordert dich zur gezielten Auswahl eines zuständigen **1st-Level-Service-Centers** auf (Bearbeiter wählen aus allen aktiven Centern; existiert nur ein wählbares Center, wird es direkt vorbelegt). Eine umständliche Kategorie-Auswahl entfällt bei Störungen vollständig.
4. **Stufe 3 – Störung beschreiben & Live-Lösungssuche (Ticket Deflection):**
   * Gib einen aussagekräftigen **Betreff** ein (z. B. *„Drucker im 2. OG druckt streifig“*). Bereits während des Tippens schlägt die Wissensdatenbank passende Selbsthilfe-Artikel vor – hilft ein Artikel, spare dir mit **„Problem gelöst (kein Ticket nötig)“** die Wartezeit!
   * Beschreibe das Problem im Feld **Beschreibung** (Screenshots aus der Zwischenablage fügst du direkt per `Strg+V` ein – sie landen automatisch in der Karte **Dateianhänge** rechts).
   * Beantworte direkt darunter in Schritt 3 die zwei objektiven Fragen (**„Wer ist betroffen?“** und **„Kannst du weiterarbeiten?“**, bewusst auf den niedrigsten Stufen *„Nur ich selbst“* bzw. *„Ja – ich kann weiterarbeiten (Workaround vorhanden)“* zum aktiven Hochstufen vorbelegt) – die Karte **Klassifizierung** rechts und das Live-Badge zeigen dir sofort die automatisch ermittelte ITIL-Auswirkung, Dringlichkeit und Priorität.
   * **Optional – Melder & Mitmelder:** In der Karte **Melder & Mitmelder** siehst du deinen aktuellen Hauptmelder und kannst – sofern im zuständigen Service-Center freigegeben – die Störung im Feld **Im Namen von (Melder)** für eine andere Person erfassen (als Endanwender bleibst du automatisch als **Mitmelder** beteiligt) sowie bis zu 20 aktive Benutzer als **Weitere Melder / Mitmelder** hinzufügen.
   * Optional hängst du unter **Dateianhänge** weitere Dateien bis 10 MB an.
5. Klicke in der fixen Fußzeile unten rechts auf **„Störung melden“**. Du erhältst umgehend eine standardisierte Ticketnummer (z. B. `INC#2026-10-27-0001`). Im geöffneten Ticket erscheinen deine ursprünglichen Erfassungsangaben (beide Antworten, Einstiegsbereich, Vorlage, gewähltes Gerät/System und dein Standort zum Meldezeitpunkt) direkt unterhalb der Beschreibung im Block **„Angaben bei Erfassung“** unveränderlich für dich und die Bearbeiter; Bearbeiter sehen zudem das ggf. hinterlegte **2nd-Level-Service-Center** verknüpfter Geräte als Weiterleitungsempfehlung.

### 2.1.1 Einheitliches Ticketnummern-Format
In ServiceAnker werden Vorgangsnummern nach einem einheitlichen ITIL-Schema geführt:
* **Service Requests (Anfragen):** `SRQ#YYYY-MM-DD-lfd.Nummer` (z. B. `SRQ#2026-10-27-0001`)
* **Incidents (Störungen):** `INC#YYYY-MM-DD-lfd.Nummer` (z. B. `INC#2026-10-27-0001`)
* **Changes (Änderungen):** `CHG#YYYY-MM-DD-lfd.Nummer` (z. B. `CHG#2026-10-27-0001`)
* **IRM-Aufträge (Berechtigungen):** `IRM#YYYY-MM-DD-lfd.Nummer` (z. B. `IRM#2026-10-27-0001`)

### 2.2 Serviceanfrage stellen (Service Request über Katalog)
Eine Serviceanfrage liegt vor, wenn du etwas Neues bestellen oder anfordern möchtest (z. B. neuer Monitor, Softwarelizenz, Gast-WLAN-Zugang).

1. Klicke auf **Tickets → Serviceanfrage stellen** (`/tickets/create-request`).
2. Wähle die gewünschte Leistung aus dem **Servicekatalog**.
3. Im Erfassungsformular findest du dasselbe **2-Spalten-Layout** wie bei Störungen und in der Ticket-Bearbeitungssicht:
   * **Links:** Leistungs-Kopf (inkl. Wechsel zurück zum Katalog), **Betreff**, **Begründung** (ebenfalls mit direktem Screenshot-Einfügen per `Strg+V`) sowie – sofern die Vorlage zusätzliche Felder definiert – eine eigene Karte **Zusatzangaben** direkt darunter (z. B. Lieferort, Kostenstelle, CMDB-Auswahl).
   * **Rechts (Seitenleiste):** **Melder & Mitmelder** (optional *Im Namen von* und weitere Mitmelder, sofern Service-Center und Vorlage es zulassen), **Klassifizierung** (Service-Center, feste Kategorie, ggf. Workflow-Hinweis und Dringlichkeit mit Live-Badge) sowie **Dateianhänge**.
4. Klicke in der fixen Fußzeile unten rechts auf **„Anfrage einreichen“**. Falls für die Leistung eine Freigabe erforderlich ist, wird das Ticket automatisch dem Vorgesetzten des Hauptmelders zur Genehmigung vorgelegt.

### 2.3 Eigene Tickets einsehen & verfolgen
Unter **Tickets** (`/tickets`) siehst du alle deine eigenen sowie alle **mitgemeldeten** Vorgänge:
* **Mitmelder- & „Im Auftrag“-Kennzeichnung:** Tickets, bei denen du als Mitmelder eingetragen bist oder die im Auftrag erstellt wurden, tragen entsprechende Badges (*Mitmelder* / *Im Auftrag*) und lassen sich über den Schnellfilter **„Mitgemeldet“** gezielt filtern.
* **Volle öffentliche Melder-Rechte für Mitmelder:** Als Mitmelder kannst du den gesamten öffentlichen Verlauf und öffentliche Anhänge einsehen, öffentlich kommentieren, Dateien hochladen, bei *Warten auf Rückmeldung* antworten (weckt das Ticket wieder auf), die Lösung bestätigen oder das Ticket wiedereröffnen sowie per E-Mail direkt antworten. Interne Bearbeiter-Notizen bleiben stets verborgen. Über **„Ticket verlassen“** in der Seitenleiste kannst du dich bei offenen Tickets jederzeit selbst aus der Mitmelder-Liste austragen. Als Hauptmelder verwaltest du Mitmelder offener Tickets direkt in der Karte **„Melder & Mitmelder“** (sofern im Service-Center und in der Vorlage erlaubt); die Zufriedenheitsbewertung (CSAT) erhält weiterhin ausschließlich der Hauptmelder.
* **Farbige Status-Badges:**
  * <span style="color:blue">Neu (New):</span> Ticket ist eingegangen und wartet auf Erstzuweisung.
  * <span style="color:orange">In Bearbeitung (In Progress):</span> Ein Support-Mitarbeiter arbeitet an deinem Ticket.
  * <span style="color:purple">Warten auf Rückmeldung (Pending Customer):</span> Der Support benötigt zusätzliche Informationen von dir. **Bitte antworte zeitnah!**
  * <span style="color:green">Gelöst (Resolved):</span> Eine Lösung wurde bereitgestellt.
  * <span style="color:gray">Geschlossen (Closed):</span> Der Vorgang ist endgültig abgeschlossen.

### 2.4 Mit dem Support kommunizieren (Kommentare & E-Mail)
Du kannst jederzeit auf Rückfragen des Supports antworten:
* **Über das Web-Portal:** Öffne das Ticket, scrolle zum Bereich **Kommentare**, trage deine Nachricht ein und klicke auf **„Kommentar hinzufügen“**.
* **Per E-Mail:** Antworte einfach direkt auf die Benachrichtigungs-E-Mail deines E-Mail-Clients. ServiceAnker ordnet deine Antwort automatisch dem Ticket zu.

### 2.5 Dateianhänge hochladen & herunterladen
* Klicke im Kommentar- oder Erstellungsformular auf **„Datei auswählen“**.
* Erlaubt sind gängige Formate (PNG, JPG, PDF, TXT, LOG, ZIP).
* Dateianhänge werden aus Sicherheitsgründen auf schädliche Dateiinhalte geprüft.
* Herunterladen: Klicke im Ticketverlauf einfach auf den Dateinamen des Anhangs.

### 2.6 Lösung bestätigen oder Ticket wiedereröffnen
Sobald der Support dein Ticket auf **Gelöst (Resolved)** setzt, erhältst du eine Benachrichtigung mit der Lösungsbeschreibung:
* **Funktioniert alles wieder?** Klicke im Ticket direkt auf den Schnellbutton **„Lösung bestätigen & schließen“**.
* **Besteht das Problem weiterhin?** Klicke direkt auf **„Problem besteht weiterhin“** oder schreibe einfach eine öffentliche Antwort im Portal bzw. per E-Mail – sofern die Übergangsregeln die Wiedereröffnung durch Melder erlauben, wechselt das Ticket dadurch automatisch zurück in **In Bearbeitung** und benachrichtigt das Support-Team.
* **Automatisches Schließen nach Fristablauf:** Ist das automatische Schließen für diesen Ticket-Typ aktiviert, siehst du direkt am gelösten Ticket das voraussichtliche automatische Schließdatum (inkl. optionaler Erinnerungs-E-Mail vorab). Erfolgt bis dahin keine Rückmeldung, wird das Ticket automatisch mit einem öffentlichen Systemkommentar geschlossen. Bearbeiter können das automatische Schließen bei Bedarf dauerhaft für einzelne Tickets aussetzen.

### 2.7 Zufriedenheitsbewertung abgeben (CSAT)
Nach Schließung des Tickets erhältst du eine kurze Zufriedenheitsumfrage:
* Vergib **1 bis 5 Sterne** (auch vollständig per Tastatur und Screenreader über native Radio-Auswahl bedienbar) für die Qualität und Geschwindigkeit des Supports.
* Optional: Hinterlasse ein kurzes Lob oder Verbesserungsvorschläge im Kommentarfeld.
* Deine Rückmeldung hilft dem Support-Team, den Service kontinuierlich zu verbessern!

### 2.8 Wissensdatenbank & FAQ nutzen
Unter **Wissensdatenbank** (`/kb`):
* Finde Anleitungen, Software-Hilfen und bekannte Problemlösungen geordnet nach Kategorien.
* Nutze die kombinierte Kategorie- und Volltextsuche (auch für kurze Fachkürzel ab 2 Zeichen wie `AD`, `IP` oder `2FA`), um selbstständig und ohne Wartezeit Hilfe zu finden. Support-Mitarbeiter sehen zusätzlich gekennzeichnete interne Runbooks und können Artikel mit entsprechender Berechtigung direkt bearbeiten (`/kb/{id}/edit`) oder löschen.
* **Integriertes Dokumentations-Center (`DocumentationController`, `/documentation`):** Über die Kachel *„Dokumentations-Center & Handbücher öffnen“* oder über den Link *„ServiceAnker Dokumentation“* ganz unten in der Navigationsleiste gelangst du direkt in das moderne 2-Spalten-Dokumentations-Center:
  * **Endanwender & Bearbeiter (`/documentation/user`):** Zeigt das Benutzer-Handbuch, Rollen-Leitfäden und freigegebene Modul-Handbücher (für interne Fach- und Bearbeiterrollen zusätzlich Berechtigungsreferenz, Roadmap sowie die lokale Änderungshistorie `CHANGELOG.md`, die du auch direkt über die Versionsnummer im App-Footer öffnen kannst) in einer übersichtlichen, einklappbaren Seitenleiste mit mehrzeiligen Kurztiteln, auf-/zuklappbaren Kategorien, automatischer Scroll-Wiederherstellung beim Blättern zwischen Dokumenten, Live-Schnellsuche (inkl. automatischem Aufklappen passender Gruppen) und druckoptimierter Leseansicht. Auf schmalen Bildschirmen startet die Dokumentenliste kompakt eingeklappt oberhalb des Texts.
  * **Administratoren & Revisoren (`/documentation/admin`):** Bietet vollumfänglichen Zugriff auf Master-, Architektur-, Richtlinien- und Feature-Spezifikationen.
  * **Mehrsprachige Handbücher:** Das Dokumentations-Center zeigt alle Benutzer-, Rollen- und Modulhandbücher automatisch in deiner eingestellten Sprache (Deutsch oder Englisch) an; liegt ein Spezialdokument nur in einer Fallback-Sprache vor, weist ein kompaktes Banner oberhalb des Textes darauf hin.
  * Alle internen Querverweise und Markdown-Links werden automatisch dynamisch standardisiert.

### 2.9 Statusseite bei Systemstörungen prüfen
Funktioniert ein zentraler Dienst (z. B. E-Mail, ERP, Internet) nicht?
* Prüfe zuerst die **Statusseite** (`/status`).
* Dort informiert die IT-Abteilung in Echtzeit über bekannte Großstörungen, Ausfälle und geplante Wartungsfenster.

### 2.10 Neue Berechtigungen beantragen & eigene Zugriffe einsehen (IRM)
Unter **IRM → Berechtigung anfordern** (`/irm/request`, `AccessRequestController`):
* Wähle zuerst den **Berechtigungsempfänger** aus – entweder eine **organisatorische Stelle** (Standard) oder eine **Einzelperson** (personengebundenes Sonderrecht mit 4-Augen-Freigabe).
* Nach der Empfängerwahl entsperrt die Auswahl **Anwendung / System** (automatisch auf Systeme mit aktiven Berechtigungen gefiltert; Anwendungen, deren Rechte bereits vollständig vergeben oder beantragt sind, erscheinen ausgegraut mit entsprechendem Hinweis).
* Unter **Gewünschte Berechtigung / Rolle** stehen alle noch freien Rechte übersichtlich oben, während bereits vorhandene oder laufend beantragte Rechte (*Im Sollkonzept*, *Bereits aktiv*, *Bereits beantragt*) abgetrennt und ausgegraut darunter gelistet werden, um Doppelanträge zu vermeiden (abgelaufene oder entzogene Rechte bleiben wieder wählbar).
* Lege anschließend die **Gültigkeitsdauer** (dauerhaft oder befristet bis Stichtag) sowie die **fachliche Begründung** fest (bei Einzelpersonen ergänzt um die gesonderte Begründung für das Sonderrecht).
* Dein Vorgesetzter bzw. der System-Eigentümer erhält den Antrag automatisch zur Genehmigung.
* **Meine Zugriffe (`/irm/my-access`):** Zeigt dir jederzeit transparent alle dir aktuell zugewiesenen Berechtigungen inkl. Herkunft (Stellen-Sollkonzept vs. Einzelantrag) und Gültigkeit.
* **Team-Zugriffe (`/irm/team-access`):** Führungskräfte sehen hier die aktiven Berechtigungen ihrer direkt unterstellten Teammitglieder.

---

## 3. Für Bearbeiter & Support-Teams (Agents & Teamleads)

> 💡 **Eigenständiges Handbuch:** Ein detailliertes Praxishandbuch speziell für Service-Desk-Bearbeiter und Teamleiter steht unter [`docs/user_manual/02_agent_guide.md`](user_manual/02_agent_guide.md) zur Verfügung.

### 3.1 Ticket-Warteschlangen, Aktivitätstracking & Ergonomie der Ticket-Übersicht
In der Ticket-Übersicht (`/tickets`) haben Bearbeiter stets die volle Transparenz über aktuelle Aktivitäten und ausstehende Rückmeldungen:
* **Einheitliches Suchfeld links oben (mit Such-Historie & Session-Persistence):**
  * Direkt links in der oberen Seiten-Aktionsleiste suchst du in einem einzigen Feld nach Ticketnummer, Betreff oder Beschreibung (`Enter` startet die Suche).
  * **Session-Persistence & Historie:** Der zuletzt eingegebene Suchbegriff bleibt während deiner Arbeitssitzung erhalten; frühere Suchbegriffe werden automatisch als Vorschläge angeboten.
  * **Schnelles Zurücksetzen & Shortcut:** Über den `×`-Button im Suchfeld (oder den entsprechenden Filter-Chip) leerst du die Suche sofort. Drücken von `/` fokussiert das Suchfeld direkt (`Strg + K` bleibt exklusiv für die globale Suche in der Topbar).
* **Sichtbarkeits-konforme Kennzahlenleiste mit 1:1-Direkt-Drilldown:**
  * Die einzeilige Kennzahlenleiste (*Tickets gesamt*, *Offene Störungen*, *Offene Anfragen*, *Frist pausiert*) zählt strikt nur Tickets innerhalb deines Sichtbarkeitsbereichs (zugewiesene Service-Center bzw. das aktuell gefilterte Service-Center; für Melder nur eigene Tickets).
  * Jeder Bereich ist direkt klickbar und filtert die Tabelle exakt auf die gezählte Ticketmenge (z. B. nur offene Störungen oder Tickets mit pausierter Frist).
* **1-Klick-Filter direkt in den Spaltenköpfen & aktive Filter-Chips:**
  * Über das Filter-Symbol direkt in den Tabellen-Spaltenköpfen filterst du mit einem Klick nach **Service-Center** (ab zwei zugewiesenen Centern), **Typ**, **Priorität**, **Status** (inkl. der Sammelgruppen *Alle offenen* und *Frist pausiert*) sowie **Bearbeiter** (*Alle*, *Mir zugewiesen*, *Nicht zugewiesen* oder gezielt nach Kolleginnen/Kollegen).
  * Sobald mindestens ein Filter aktiv ist, zeigt eine kompakte Chip-Leiste unter dem Tabellenkopf alle aktiven Filter (auch für aktuell ausgeblendete Spalten) zum gezielten Einzel-Entfernen sowie **„Alle zurücksetzen“**.
* **Vollbreiter Ticket-Betreff & kompakte Metadaten-Spalten:**
  * Jeder Vorgang wird zweizeilig als geschlossene Einheit dargestellt: oben der **Ticket-Betreff inkl. Kategorie, Leistung und Beteiligungs-Badges über die gesamte Zeilenbreite**, unmittelbar darunter alle ausgewählten Metadaten-Spalten (*Nummer*, *Service-Center*, *Typ*, *Priorität*, *Status & Aktivität*, *Frist*, *Melder*, *Bearbeiter*, optional *Erstellt am* sowie *Aktualisiert*). Dadurch bleiben auch bei ausgeklappter Seitenleiste sämtliche gewählten Spalten ohne horizontales Scrollen sichtbar.
* **Individualisierbare Tabellenansicht (Spalten ein-/ausblenden & Reihenfolge):**
  * Über den Button **„Spalten“** rechts im Tabellenkopf blendest du Metadaten-Spalten nach Bedarf ein oder aus (z. B. *Service-Center*, *Frist*, *Melder*, *Bearbeiter* oder die optional verfügbare Spalte *Erstellt am*; *Nummer* bleibt als Pflichtspalte und der vollbreite Betreff stets sichtbar).
  * Die Spaltenreihenfolge lässt sich per **Drag & Drop** oder über die **Hoch-/Runter-Buttons** frei festlegen und per **„Standard“** jederzeit zurücksetzen. Alle Anpassungen werden direkt an deinem Benutzerkonto gespeichert und stehen geräteübergreifend sofort bereit.
* **Sortierbare Spaltenköpfe (Click-to-Sort):**
  * Spaltenköpfe (*Nummer*, *Priorität*, *Status & Aktivität*, *Frist*, *Erstellt am*, *Aktualisiert*) können direkt per Klick aufsteigend und absteigend sortiert werden.
* **Ganze Zeile klickbar & Visueller SLA-Dringlichkeitsstreifen:**
  * Ein Klick auf eine beliebige Stelle der Tabellenzeile öffnet direkt das Ticket (barrierefrei mit Tastatur-Navigation).
  * Ein 3,5px breiter Farbstreifen am linken Zeilenrand signalisiert sofort die Dringlichkeit (Rot = Frist überschritten / Notfall, Gelb/Orange = Warnung vor Fristablauf / Pausiert).
* **Standardsortierung nach letzter Aktivität (`updated_at`):** Tickets mit kürzlichen Änderungen, neuen Kundenantworten oder internen Updates stehen automatisch ganz oben.
* **Aktivitäts-Schnellfilter (Ansichts-Tabs mit Session-Persistence):**
  * **Persistente Ansichtswahl:** Die gewählte Ansicht (*Alle Tickets*, *Aktion erforderlich*, *Warten auf Rückmeldung*, *Ungelesen*) im Tabellenkopf bleibt während der gesamten Arbeitssitzung erhalten – z. B. wenn du ein Ticket öffnest, bearbeitest und zur Liste zurückkehrst.
  * **Alle Tickets:** Gesamter Arbeitsvorrat deines Sichtbarkeitsbereichs (hebt die Ansichtsbeschränkung wieder auf).
  * **Aktion erforderlich:** Hebt alle Tickets hervor, bei denen eine neue Kundenrückmeldung eingegangen ist, ungelesene Änderungen vorliegen oder eine **Wiedervorlage fällig** ist. Tickets mit noch zukünftiger Wiedervorlage werden hier gezielt ausgeblendet (Snooze) und rücken bei Fälligkeit automatisch ganz nach oben.
  * **Warten auf Rückmeldung:** Zeigt Tickets im Status *„Warten auf Kunde“* oder *„Warten auf Drittanbieter“*, bei denen der Ball noch beim Anfragenden liegt.
  * **Ungelesen:** Filtert auf Vorgänge mit seit deinem letzten Aufruf ungesehenen Updates.
  * **Wiedervorlagen (nur Bearbeiter):** Zeigt alle fälligen/überfälligen und geplanten Wiedervorlagen, umschaltbar zwischen *„Meine & unzugewiesene“* und *„Alle im Service-Center“*. Über den Schalter *„Geplante ausblenden“* lassen sich künftige Wiedervorlagen bei Bedarf auch in *„Alle Tickets“* ausblenden.
* **Wiedervorlagen am Ticket (rein intern):** Über die Fußzeile (*„Wiedervorlage“*), die Seitenleisten-Karte, direkt beim Statuswechsel auf *Warten*, beim E-Mail-Versand aus dem Ticket, per Massenaktion oder als Makro-Baustein kannst du für offene Tickets einen Wiedervorlage-Termin (inkl. 1-Klick-Werktags-Schnellwahl und interner Notiz) festlegen. Bei Fälligkeit wird das Ticket hervorgehoben, einmalig per E-Mail gemeldet (sowie als Badge in der Sidebar und auf dem Dashboard gezählt) und auf Wunsch still von *Warten* zurück auf *In Bearbeitung* gestellt. Eingehende Antworten können die Wiedervorlage wahlweise automatisch erledigen.
* **Visuelle Antwort- & Ungelesen-Indikatoren:**
  * **Blauer Punkt:** Kennzeichnet Tickets mit neuen, von dir noch nicht geöffneten Aktivitäten.
  * **Badge `Kundenantwort`:** Signalisiert sofort, dass der Melder auf eine Rückfrage geantwortet hat – ideal, um aus mehreren pausierten Tickets sofort diejenigen mit neuem Klärungsstand zu erfassen.
  * **Badge `Warten auf Antwort`:** Signalisiert, dass das Ticket auf die Zuarbeit des Melders wartet.

### 3.2 Ticket übernehmen & Zuweisung steuern
* **Ticket übernehmen:** In der fixen Schnellaktions-Fußzeile am unteren Bildschirmrand genügt ein Klick auf **„Mir zuweisen“**. Das Ticket wird sofort atomar auf dein Benutzerkonto gebucht.
* **Weiterleiten:** Wähle in der Fußzeile unter *Zuweisung* den gewünschten Kollegen aus und klicke auf **„Zuweisen“**.
* **Service-Center wechseln:** Über die Schaltfläche **„Center wechseln ▾“** in der Fußzeile öffnet sich das Transfer-Panel. Nach Auswahl des Ziel-Centers und Eingabe einer Begründung wird das Ticket an den zuständigen Fachbereich übergeben.

### 3.3 Der ITIL-Ticket-Lebenszyklus, Statusübergänge & Rollenberechtigungen
ServiceAnker steuert den Ticket-Lebenszyklus über die [`TicketStateMachine`](../app/Services/TicketStateMachine.php). In den **Systemeinstellungen (`/admin/settings?tab=transitions`)** kann der Administrator festlegen, ob das System dem **strikten ITIL-v4-Regelwerk (`itil`)** folgt oder **individuell steuerbare Statusübergänge (`custom`)** (z. B. das *Praxis-/KMU-Preset*) nutzt.

```mermaid
stateDiagram-v2
    [*] --> New: Ticket erstellt
    New --> Assigned: Zuweisung an Bearbeiter/Gruppe
    New --> InProgress: Direkte Bearbeitung begonnen
    Assigned --> InProgress: Bearbeitung begonnen
    InProgress --> PendingCustomer: Warten auf Kundenrückmeldung (SLA pausiert)
    PendingCustomer --> InProgress: Kunde antwortet
    InProgress --> PendingVendor: Warten auf Drittanbieter (SLA pausiert)
    PendingVendor --> InProgress: Drittanbieter liefert
    InProgress --> Resolved: Lösung hinterlegt (Pflichtfeld!)
    Resolved --> Closed: Kunde bestätigt / Auto-Close
    Resolved --> InProgress: Kunde öffnet wieder
    Closed --> [*]
```

#### 3.3.1 Erlaubte Statusübergänge je Rolle und Modus (ITIL vs. Praxis / Individuell)

Die [`TicketStateMachine`](../app/Services/TicketStateMachine.php) unterscheidet bei Statusübergängen nach vier Rollengruppen. Wichtig: Im operativen Ticketbetrieb teilen sich **Agent (`agent`)**, **Teamleiter (`teamlead`)**, **Asset-Manager (`asset_manager`)** und **Administrator (`admin`)** dieselbe Bearbeiter-Übergangsmatrix (IT-Staff).

| Aktueller Status | IT-Personal (`agent`, `teamlead`, `asset_manager`, `admin`)<br>**Modus: Striktes ITIL-Regelwerk (`itil`)** | IT-Personal (`agent`, `teamlead`, `asset_manager`, `admin`)<br>**Modus: Praxis / KMU-Preset (`custom`)** | Melder / Endanwender (`requester`)<br>*(nur eigene Tickets)* | Freigeber (`approver`) & Prüfer (`revisor`) |
| :--- | :--- | :--- | :--- | :--- |
| **Neu (`new`)** | &rarr; `Zugewiesen`<br>&rarr; `In Bearbeitung`<br>&rarr; `Gelöst`<br>*(Kein direkter Wechsel auf „Warten auf Kunde“ oder „Geschlossen“)* | &rarr; `Zugewiesen`<br>&rarr; `In Bearbeitung`<br>&rarr; `Warten auf Kunde`<br>&rarr; `Warten auf Drittanbieter`<br>&rarr; `Gelöst`<br>&rarr; `Geschlossen` | *Keine Statusänderung möglich* | *Keine Statusänderung möglich* |
| **Zugewiesen (`assigned`)** | &rarr; `In Bearbeitung`<br>&rarr; `Warten auf Kunde`<br>&rarr; `Warten auf Drittanbieter`<br>&rarr; `Gelöst` | &rarr; `Neu`<br>&rarr; `In Bearbeitung`<br>&rarr; `Warten auf Kunde`<br>&rarr; `Warten auf Drittanbieter`<br>&rarr; `Gelöst`<br>&rarr; `Geschlossen` | *Keine Statusänderung möglich* | *Keine Statusänderung möglich* |
| **In Bearbeitung (`in_progress`)** | &rarr; `Zugewiesen`<br>&rarr; `Warten auf Kunde`<br>&rarr; `Warten auf Drittanbieter`<br>&rarr; `Gelöst` | &rarr; `Neu`<br>&rarr; `Zugewiesen`<br>&rarr; `Warten auf Kunde`<br>&rarr; `Warten auf Drittanbieter`<br>&rarr; `Gelöst`<br>&rarr; `Geschlossen` | *Keine Statusänderung möglich* | *Keine Statusänderung möglich* |
| **Warten auf Kunde (`pending_customer`)** | &rarr; `In Bearbeitung`<br>&rarr; `Gelöst`<br>&rarr; `Geschlossen` *(z. B. nach Timeout)* | &rarr; `Zugewiesen`<br>&rarr; `In Bearbeitung`<br>&rarr; `Warten auf Drittanbieter`<br>&rarr; `Gelöst`<br>&rarr; `Geschlossen` | &rarr; `In Bearbeitung`<br>*(durch Rückmeldung/Antwort)* | *Keine Statusänderung möglich* |
| **Warten auf Drittanbieter (`pending_vendor`)** | &rarr; `In Bearbeitung`<br>&rarr; `Warten auf Kunde`<br>&rarr; `Gelöst` | &rarr; `Zugewiesen`<br>&rarr; `In Bearbeitung`<br>&rarr; `Warten auf Kunde`<br>&rarr; `Gelöst`<br>&rarr; `Geschlossen` | *Keine Statusänderung möglich* | *Keine Statusänderung möglich* |
| **Gelöst (`resolved`)** | &rarr; `In Bearbeitung` *(Reopen)*<br>&rarr; `Geschlossen` | &rarr; `In Bearbeitung` *(Reopen)*<br>&rarr; `Warten auf Kunde`<br>&rarr; `Geschlossen` | &rarr; `Geschlossen` *(Lösung bestätigen)*<br>&rarr; `In Bearbeitung` *(Wiedereröffnen)* | *Keine Statusänderung möglich* |
| **Geschlossen (`closed`)** | **Endstatus** *(keine Änderung mehr möglich)* | &rarr; `In Bearbeitung` *(Wiedereröffnung durch IT-Personal möglich)* | **Endstatus** *(im individuellen Modus optional freischaltbar)* | *Keine Statusänderung möglich* |

#### 3.3.2 Pflichtfelder & Bedingungen bei Statuswechseln

Je nach Zielstatus prüft die [`TicketStateMachine`](../app/Services/TicketStateMachine.php) fachliche Pflichtangaben (im Modus *Individuell* können diese unter `/admin/settings?tab=transitions` optional deaktiviert werden):

| Ziel-Status / Übergang | Bedingung / Pflichtfeld im Standard | Hintergrund |
| :--- | :--- | :--- |
| &rarr; **Gelöst (`resolved`)** oder **Geschlossen (`closed`)** | **Lösungstext (`resolution_summary`) ist Pflicht** *(Ausnahme: der Übergang `resolved` &rarr; `closed`, da der Lösungstext bereits hinterlegt wurde)*. | Nachvollziehbare Dokumentation der Fehlerbehebung für Melder, Wissensdatenbank und Revision. |
| &rarr; **Warten auf Kunde (`pending_customer`)** oder **Warten auf Drittanbieter (`pending_vendor`)** | **Kommentar / Rückfrage (`comment`) ist Pflicht** | Begründung, auf welche Zuarbeit oder Rückmeldung gewartet wird, da die Netto-SLA-Uhr in diesem Status pausiert. |
| **Gelöst (`resolved`) / Geschlossen (`closed`)** &rarr; **Offener Status (Reopen)** | **Kommentar (`comment`) ist Pflicht** | Begründung, warum die bereitgestellte Lösung das Problem noch nicht behoben hat. Zudem werden `resolved_at` und `closed_at` automatisch zurückgesetzt. |

> [!IMPORTANT]
> **Pflichtfeld bei Lösungsabschluss:**  
> Ein Statuswechsel zu **Gelöst (Resolved)** erfordert im Standard zwingend das Ausfüllen des Feldes **Lösungstext (Resolution Summary)**. Bei Auswahl von *Gelöst* in der fixen Fußzeile öffnet sich das Eingabefeld automatisch im Aktions-Drawer.

#### 3.3.3 Automatische Statusübergänge durch Nebenaktionen

Neben dem expliziten Status-Dropdown führen folgende Aktionen automatisch einen Statuswechsel durch:
1. **Ticket zuweisen (`assignTicket`):** Befindet sich ein Ticket im Status **Neu (`new`)** und wird einem Bearbeiter zugewiesen, wechselt der Status automatisch von `new` &rarr; **`assigned` (`Zugewiesen`)**.
2. **E-Mail aus Ticket senden (`sendEmail`):** Im Tab *„E-Mail“* kann unter *„Status nach Versand“* direkt ein Zielstatus gewählt werden. Ist für den aktuellen Status der Übergang nach `pending_customer` erlaubt, ist *„Status wechseln auf: Warten auf Kunde (SLA pausieren)“* bei E-Mails an den Melder automatisch vorausgewählt; ist der Übergang im strikten ITIL-Modus (z. B. aus Status *Neu*) nicht erlaubt, bleibt standardmäßig *„Status unverändert lassen“* aktiv.
3. **Kundenantwort per Web oder E-Mail-Ingest:** Antwortet der Hauptmelder oder ein aktiver Mitmelder auf ein Ticket im Status **Warten auf Kunde (`pending_customer`)** bzw. **Gelöst (`resolved`)**, wechselt das Ticket automatisch zurück auf **`in_progress` (`In Bearbeitung`)** und die pausierte SLA-Uhr läuft weiter. Im Status **Warten auf Drittanbieter (`pending_vendor`)** wecken darüber hinaus nur aktiv angeschriebene E-Mail-Thread-Kontakte das Ticket auf; unbekannte Dritte auf nicht-vertraulichen Service-Centern werden strikt intern (ohne Statuswechsel oder Melder-Benachrichtigung) dokumentiert.
4. **Genehmigungsentscheidung (`decideApproval`):**
   * **Freigabe (`approved`):** Ein Ticket in `new`, `assigned` oder `pending_customer` wechselt automatisch auf **`in_progress`**.
   * **Ablehnung (`rejected`):** Das Ticket wird automatisch mit Ablehnungsbegründung auf **`closed` (`Geschlossen`)** gesetzt.

#### 3.3.4 Vollständige Matrix der Ticket-Berechtigungen nach Rolle (RBAC)

Die folgende Übersicht zeigt alle granularen Ticket-Berechtigungen je Systemrolle (eine vollständige Gesamtreferenz aller **133 Systemberechtigungen** über sämtliche 22 Module hinweg findest du in [`docs/PERMISSIONS.md`](PERMISSIONS.md)):

| Funktion / Aktion am Ticket | Technisches Recht (`Permission`) | `requester`<br>(Melder) | `approver`<br>(Genehmiger) | `agent`<br>(Bearbeiter) | `teamlead`<br>(Teamleiter) | `revisor`<br>(Prüfer) | `admin`<br>(Admin) |
| :--- | :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| **Tickets erstellen** (Incident / Service Request) | `ticket.create` | ✅ | ✅ | ✅ | ✅ | ❌ | ✅ |
| **Eigene Tickets einsehen** | `ticket.view.own` | ✅ | ✅ | ✅ | ✅ | ❌ | ✅ |
| **Alle Tickets (systemweit / Center) einsehen** | `ticket.view.all` | ❌ | ✅ *(lesend)* | ✅ | ✅ | ✅ *(Read-Only)* | ✅ |
| **Ticket operativ bearbeiten & Status ändern** | `ticket.work` | ⚠️ *(nur eigene Rückmeldung / Bestätigung / Reopen)* | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Öffentliche Kommentare & Anhänge senden** | *(Ersteller oder `ticket.work`)* | ✅ *(eigene)* | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Interne Notizen lesen & verfassen** | `ticket.internal_note` | ❌ | ❌ | ✅ | ✅ | ✅ *(nur lesen)* | ✅ |
| **E-Mails aus Ticket senden / beantworten** | `ticket.email.send` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Ticket sich selbst zuweisen („Mir zuweisen“)** | `ticket.work` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Ticket an beliebige Bearbeiter zuweisen** | `ticket.assign` | ❌ | ❌ | ❌ *(nur Selbstzuweisung)* | ✅ | ❌ | ✅ |
| **Ticket in anderes Service-Center verschieben** | `ticket.transfer_center` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Ticket zwischen Anfrage und Störung umklassifizieren** | `ticket.reclassify` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Priorität / SLA manuell übersteuern** | `sla.override` | ❌ | ❌ | ❌ | ✅ | ❌ | ✅ |
| **Major Incident ausrufen / verwalten** | `major_incident.declare` / `.manage` | ❌ | ❌ | ✅ *(Beitrag)* | ✅ | ❌ | ✅ |
| **Textbausteine & 1-Klick-Makros anwenden** | `canned_response.use` / `macro.use` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Beteiligte zur Zuarbeit hinzuziehen** | `ticket.collaborate` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Ad-hoc-Genehmigungen anfordern / stornieren** | `ticket.approval.request` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Genehmigungen (Approvals / CAB) entscheiden** | `approval.decide` | ❌ | ✅ | ❌ | ✅ | ❌ | ✅ |
| **Statusübergangs-Regeln konfigurieren** | `system.settings` | ❌ | ❌ | ❌ | ❌ | ❌ | ✅ |

### 3.4 Ergonomische Schnellaktions-Fußzeile & Einklappbare Seitenleiste
Um langes Scrollen bei umfangreichen Ticket-Verläufen zu vermeiden:
* **Aufgeräumter Ticket-Kopf:** Zeigt konzentriert die Ticketnummer, das aktuelle Status-Badge und den Betreff. Alle Klassifizierungsdetails (Typ, Priorität, Service-Center, Kategorie, Version) sind gebündelt in der rechten Seitenleiste erreichbar.
* **Schlanke 1-Zeilen-Aktionsleiste (Sticky Action Bar):** Bleibt beim Scrollen immer am unteren Bildschirmrand fixiert. Links findest du direkt den **Statuswechsel** inkl. *„Details“*-Drawer (der sich auch automatisch bei Pflichtfeldern wie Lösungstext oder Pausierungsbegründung öffnet); rechts sitzen der 1-Klick-Button **„Mir zuweisen“** sowie kompakte Drawer-Buttons für **Zuweisen**, **Hinzuziehen**, **Genehmigung**, **Umklassifizieren**, **Center wechseln** und **Makro** (per `Esc` wieder schließbar).
* **Mitlaufende, einklappbare Seitenleiste (Sticky Collapsible Sidebar):** Die rechte Seitenleiste läuft beim Herunterscrollen auf Desktop-Bildschirmen immer mit und scrollt bei mehreren geöffneten Karten dezent in sich selbst, ohne die Fußzeile zu überdecken. Die Karten (*Fristen*, *Teilaufgaben*, *Beteiligte & Zuarbeiten*, *Klassifizierung*, *Eskalation & Verknüpfungen*, *Dateianhänge*) starten kompakt eingeklappt:
  * **Fristen:** Zeigt im Kopf direkt das Ticket-Status-Badge (inkl. *Warten auf Kunde / Hersteller*) sowie ein kompaktes SLA-Badge (z. B. verbrauchte Zeit in `%`, *Pausiert*, *Überschritten* oder *Fristfrei*); das SLA-Profil und alle Zeitdetails erscheinen beim Aufklappen.
  * **Beteiligte & Zuarbeiten:** Zeigt alle aktiv hinzugezogenen Personen, Gruppen, organisatorischen Stellen und Service-Center samt Zuarbeits-Status (*Offen*, *Erledigt*, *Entfernt*) und direkter Erledigt-/Entfernen-Funktion. Melder sehen statt interner Details lediglich einen neutralen Statushinweis.
  * **Melder & Mitmelder:** Zeigt den Hauptmelder, den optionalen Hinweis *„Erstellt von … im Auftrag von …“* sowie alle aktiven Mitmelder (bis zu 20 aktive Konten). Berechtigte Bearbeiter (`ticket.work`) können Mitmelder hinzufügen oder entfernen (in vertraulichen Service-Centern nach ausdrücklicher Bestätigung) sowie den **Hauptmelder wechseln** – wahlweise unter automatischer Beibehaltung des bisherigen Hauptmelders als Mitmelder. Im E-Mail-Composer werden aktive Mitmelder bei Auswahl von *Melder* automatisch ins `CC`-Feld übernommen und beim Wechsel auf *Externer Dritter* zum Schutz vor Datenlecks wieder geleert. Beim Service-Center-Transfer in ein vertrauliches oder restriktives Center entscheidest du explizit, ob bestehende Mitmelder entfernt (Standard) oder bewusst beibehalten werden. Aus Gründen des Vier-Augen-Prinzips und der Trennung zwischen Melderseite und interner Bearbeitung können weder Hauptmelder noch Ersteller noch Mitmelder dasselbe Ticket genehmigen oder als interne Zuarbeiter hinzugezogen werden (und umgekehrt).
  * **Eskalation & Verknüpfungen:** Bündelt *Großstörungen & Wartung*, *Problem Management (RCA)*, *Großstörung (Major Incident)* sowie *Änderung (Change Management / RfC)* übersichtlich in einer einzigen Karte (bei aktiver Verknüpfung klappt die Karte automatisch auf). Ist der Vorgang noch als **Service-Anfrage** erfasst, führt dich die Karte nahtlos über kombinierte 1-Schritt-Aktionen durch die Umklassifizierung zur Störung samt direkter Großstörungs-Deklaration bzw. Problem-Verknüpfung; außerdem siehst du dort alle zugehörigen Change Requests (`CHG#`) und kannst direkt einen neuen Change aus dem Ticket anstoßen.

### 3.4.2 Ticket umklassifizieren (Service-Anfrage ↔ Störung) & Nummern-Aliase
Wurde eine akute Störung versehentlich als Service-Anfrage (`SRQ#`) eingereicht – oder umgekehrt eine normale Anforderung als Störung (`INC#`) gemeldet –, kannst du das Ticket mit der Berechtigung `ticket.reclassify` direkt im laufenden Vorgang umklassifizieren, ohne Verlauf, Anhänge, E-Mails, Mitmelder oder CMDB-Verknüpfungen zu verlieren:
* **Auslösen:** Öffne in der Fußzeile **„Umklassifizieren“** oder nutze den Button in der Seitenleisten-Karte **„Klassifizierung“** (auch KI-Triage-Vorschläge delegieren Typwechsel automatisch auf denselben geschützten Ablauf).
* **Typkonforme Neu-Nummerierung & Nummern-Alias:** Das Ticket erhält eine neue typkonforme Vorgangsnummer (z. B. `INC#...`), während die bisherige Nummer dauerhaft als **Nummern-Alias** gespeichert bleibt. Der Ticket-Kopf zeigt die frühere Nummer als kompakten Hinweis (*„Zuvor: SRQ#…“*), und die globale Suche, die Ticket-Suche, direkte Referenz-Links (`/tickets/ref/{nummer}`) sowie eingehende E-Mail-Antworten auf die alte Betreff-Nummer ordnen den Vorgang weiterhin automatisch zu.
* **Ursprungsangaben & Fristen (SLA):** Bei einer Umwandlung von Service-Anfrage zu Störung bleiben ausgefüllte Katalog-Zusatzfelder schreibgeschützt im Abschnitt *„Ursprüngliche Anfrageangaben“* sichtbar; für zuvor fristfreie Anfragen werden die regulären Störungs-SLAs automatisch gemäß Auswirkung × Dringlichkeit berechnet. Bei gleichzeitiger manueller Prioritäts-Übersteuerung greift wie gewohnt die `sla.override`-Prüfung inkl. Teamleitungs-Mandat.
* **Schutzregeln:** Bereits geschlossene Tickets, laufende oder entschiedene Genehmigungs-/Katalog-Workflows, IRM-Prozesse, Master-/Child-Verknüpfungen sowie (bei Rückwandlung von Störung zu Anfrage) aktive Major-Incident-, Problem- oder Schwachstellen-Verknüpfungen sperren die Umklassifizierung mit einer klaren Begründung.
* **Benachrichtigung:** Hauptmelder und aktive Mitmelder können per optionalem öffentlichen Verlaufseintrag sowie automatischer E-Mail-Benachrichtigung (inkl. alter und neuer Nummer) informiert werden.

### 3.4.1 Beteiligte zur Zuarbeit hinzuziehen & Ad-hoc-Genehmigungen einholen
Während der Bearbeitung von Störungen und Serviceanfragen kannst du weitere Personen oder Bereiche gezielt einbinden, ohne das Ticket aus deinem Service-Center abzugeben:
* **Hinzuziehen / Zuarbeiten:** Über **„Hinzuziehen“** in der Fußzeile oder **„Beteiligte hinzuziehen“** in der Seitenleiste lädst du aktive Benutzer (inkl. Fachbereichs-Experten, ausgenommen der ursprüngliche Melder), Berechtigungsgruppen, LDAP-Gruppen, organisatorische Stellen oder ein anderes Service-Center mit einer internen Auftragsnotiz ein. Aktiv Hinzugezogene sehen den vollständigen Verlauf inkl. interner Notizen und Anhänge, können **interne** Kommentare und Anhänge ergänzen und ihre Zuarbeit als erledigt markieren. Das Entfernen einer Beteiligung beendet eventuelle Sonderzugriffe sofort. Offene Zuarbeiten blockieren den Ticket-Abschluss nicht.
* **Ad-hoc-Genehmigungen mit Mehr-Augen-Quorum:** Über **„Genehmigung“** in der Fußzeile holst du jederzeit eine oder mehrere Genehmigungen bei einer Einzelperson (optional mit explizitem sowie automatischem Profil-Stellvertreter), beim automatisch ermittelten **Vorgesetzten des Melders**, bei der **Teamleitung des zuständigen Service-Centers**, bei einer organisatorischen Stelle, Berechtigungsgruppe oder LDAP-Gruppe ein. Bei Gruppen, Stellen und Service-Center-Teamleitungen kannst du ein Mehr-Augen-Quorum (`1–10` Stimmen) festlegen; eine Ablehnung wirkt als sofortiges Veto. Aus Gründen des Vier-Augen-Prinzips dürfen weder der Melder noch der anfordernde Bearbeiter selbst abstimmen. Solange eine Genehmigung offen ist, bleibt der Abschluss (*Gelöst* / *Geschlossen*) gesperrt; offene Ad-hoc-Anfragen lassen sich bei Bedarf begründet stornieren.
* **Vertrauliche Service-Center:** Bei Tickets in einem vertraulichen Service-Center erfordert das Hinzuziehen oder Anfordern externer Genehmiger eine ausdrückliche Bestätigung der ausnahmsweisen Freigabe, die revisionssicher protokolliert wird.
* **Schnellfilter & Startseite:** Auf der Startseite (`/`) sowie über die Tabs **„Hinzugezogen / Zuarbeiten“** und **„Offene Genehmigungen“** in der Ticket-Übersicht (`/tickets`) finden alle Beteiligten und Genehmiger ihre offenen Aufgaben mit einem Klick – ergänzt durch ein persönliches Aktions-Banner oben im Ticket und E-Mail-Benachrichtigungen mit Direktlink.

### 3.5 Netto-SLA-Fristen & automatisches Pausieren
* Das System berechnet Fristen exakt nach den im SLA-Profil hinterlegten Geschäftszeiten (z. B. Mo–Fr 08:00–17:00).
* **Automatisches Pausieren:** Setzt du den Status auf `pending_customer` oder `pending_vendor`, wird die SLA-Uhr **gestoppt**. Die Frist verlängert sich automatisch um die Dauer der Pause.
* **Wiederaufnahme:** Sobald der Kunde antwortet oder du den Status zurück auf `in_progress` setzt, läuft die SLA-Uhr weiter.
* **Fristfreie Vorgänge:** Wurde ein Ticket auf Basis einer Vorlage erstellt, bei der Fristen deaktiviert sind, gilt der Vorgang als **fristfrei** (`is_sla_exempt`). In der Fristen-Karte der Seitenleiste wird neutral *„Keine Frist vereinbart“* angezeigt, und in der Ticket-Liste erscheint in der Fristenspalte ein neutraler Strich `–`. Es erfolgen keine Eskalationen oder SLA-Vorwarnungen.
* **Optionale SLA-Reaktivierung & Prioritäts-Überschreibung:** Teamleitungen mit der Berechtigung `sla.override` können in Service-Centern, für die sie ein aktives Teamleitungs-Mandat besitzen, Prioritäten und Fristen begründet überschreiben sowie bei fristfreien Vorgängen über die Checkbox *„Fristen & SLA für dieses Ticket aktivieren“* ein reguläres SLA-Profil zuweisen. Im Standard bleibt ein fristfreies Ticket jedoch auch bei Prioritätsänderungen fristfrei.
* **Gezielte SLA-Eskalation an die Center-Teamleitung:** Droht eine SLA-Überschreitung oder ist sie bereits eingetreten, informiert ServiceAnker automatisch die aktiven Teamleitungen des für das Ticket zuständigen Service-Centers (gemäß individueller Benachrichtigungspräferenzen).

### 3.6 Öffentliche Kommentare vs. Interne Notizen
Beim Hinzufügen eines Kommentars kannst du den Sichtbarkeitsmodus wählen:
* **Öffentlicher Kommentar:** Für den Kunden im Portal sichtbar und wird per E-Mail an den Kunden versendet.
* **Interne Notiz (Gelb hinterlegt):** **Nur für Support-Mitarbeiter sichtbar!** Nutze interne Notizen für technische Abstimmungen mit Kollegen, Lieferanten-Tickets oder Dokumentation interner Zwischenschritte.

### 3.7 Verlauf-Ergonomie: Einklappbare Einträge & Fokus auf die letzte Nachricht
Für maximale Übersichtlichkeit in langen Kommunikationsverläufen ist der Ticket-Verlauf als intelligentes Akkordeon aufgebaut:
* **Standard-Ansicht:** Beim Aufrufen eines Tickets sind ältere Verlaufseinträge im Standard eingeklappt. Lediglich der **letzte (aktuellste) Eintrag** ist standardmäßig geöffnet, sodass sofort ersichtlich ist, was zuletzt besprochen wurde.
* **Kompakte Textvorschau (Snippet):** Eingeklappte Karten zeigen direkt im Kopfbereich neben Absender, Rolle, Badge (*Öffentlich*, *Intern* oder *E-Mail*) und Uhrzeit eine dezent gekürzte Textvorschau des Nachrichteninhalts.
* **Individuelles Auf- & Zuklappen:** Ein Klick auf die Kopfzeile eines beliebigen Eintrags klappt diesen auf bzw. zu.
* **Zentraler Schalter „Alle aufklappen“ / „Alle einklappen“:** Bei mehr als einem Eintrag steht im Kopfbereich des Verlaufs ein Button zur Verfügung, mit dem sich der gesamte Verlauf mit einem Klick vollständig öffnen oder minimieren lässt.
* **Aktionssicherheit:** Klicks auf Schnellaktionen wie *Antworten* oder *Weiterleiten* lösen direkt die entsprechende E-Mail-Aktion aus, ohne den Einklappzustand der Karte ungewollt zu verändern.

### 3.8 E-Mails direkt aus dem Ticket versenden, beantworten & weiterleiten
Über den Tab **„E-Mail“** bzw. die Schnellaktionen im Ticketverlauf (`/tickets/{id}`):
* **Allgemeine E-Mail verfassen:** Verfasse E-Mails an den Melder oder externe Dienstleister über die autorisierte Absenderadresse des zuständigen Service-Centers.
* **Auf eingegangene E-Mails antworten (Reply):**
  * Klicke bei einer eingegangenen E-Mail im Verlauf oder in der Ticket-Erstanfragebox auf **„Antworten“**.
  * Das System wechselt automatisch zum E-Mail-Formular, wählt den korrekten Empfänger (Melder oder externer Dritter) aus, ergänzt den Betreff um `Re:` (unter Beibehaltung des Ticket-Tags z. B. `[INC#2026-10-27-0001]`) und zitiert den ursprünglichen E-Mail-Text sauber mit Absender- und Datumszeile.
  * Der Cursor wird sofort am Textanfang positioniert, und die RFC-5322-Threading-Header (`In-Reply-To`, `References`) verknüpfen deine Antwort nahtlos im E-Mail-Programm des Empfängers.
* **Eingegangene E-Mails weiterleiten (Forward):**
  * Klicke auf **„Weiterleiten“**, um eine E-Mail an Kollegen oder externe Partner (z. B. 2nd-Level-Support, Hersteller-Techniker) weiterzusenden.
  * Das System stellt den Empfängermodus auf *Externer Empfänger*, leert das Adressfeld zur Eingabe der Zieladresse, setzt das Betreff-Präfix `WG:` und fügt den vollständigen Weiterleitungs-Header ein.
* **Kontext-Banner & Zurücksetzen:** Ein Hinweisbanner oberhalb des Formulars zeigt den aktiven Antwort- oder Weiterleitungs-Kontext an. Über *„Zurücksetzen“* kann das Formular jederzeit wieder in den Standardmodus zurückgeführt werden.
* **Absender-Zuordnung im Verlauf:** Antworten vom Melder erscheinen unter dessen Namen mit dem Badge `Melder`. Weicht die eingehende E-Mail-Adresse vom Melder ab (z. B. Antwort eines externen Dritten oder Herstellers), wird der Verlaufseintrag automatisch mit dem Absendernamen der E-Mail (bzw. der E-Mail-Adresse) und dem Badge `Extern` gekennzeichnet. Ausgehende Antworten und Weiterleitungen werden im Verlauf explizit als `[E-Mail-Antwort an ...]` bzw. `[E-Mail-Weiterleitung an ...]` protokolliert.

### 3.9 Konflikterkennung (Agent Collision Detection)
Öffnen zwei Agenten gleichzeitig dasselbe Ticket im Browser, erscheint ein Warnhinweis:
> *„Achtung: Kollege Max Mustermann betrachtet/bearbeitet dieses Ticket ebenfalls gerade.“*
Dies verhindert, dass Agenten versehentlich an derselben Störung arbeiten oder sich gegenseitig Änderungen überschreiben.

### 3.10 Teilaufgaben (Subtasks) abhaken & verwalten
Für komplexe Tickets können strukturierte Teilaufgaben hinterlegt sein:
* Hake erledigte Schritte per Checkbox ab.
* Das Ticket kann erst gelöst werden, wenn alle obligatorischen Subtasks abgeschlossen sind.

### 3.11 Master-/Child-Tickets & Workarounds verknüpfen
Bei Großstörungen (z. B. Ausfall des Firmennetzwerks mit 50 gleichartigen Kunden-Tickets):
1. Bestimme das primäre Ticket als **Master-Ticket**.
2. Verknüpfe die übrigen Tickets als **Child-Tickets**.
3. **Lösungsvererbung:** Wird das Master-Ticket gelöst, werden alle verknüpften Child-Tickets automatisch mit demselben Lösungstext geschlossen.
4. **Workarounds:** Existiert ein temporärer Workaround, kann dieser mit einem Klick auf alle verknüpften Vorfälle angewendet werden.

### 3.12 Tickets zwischen Service-Centern übergeben (Transfer)
Wurde ein Ticket im falschen Service-Center gemeldet (z. B. IT statt Facility Management):
* Nutze die Funktion **„In anderes Service-Center übergeben“**.
* Wähle das Ziel-Center und trage eine Übergabebegründung ein. Das Ticket wird umgebucht und im Audit-Log dokumentiert.

### 3.13 Wissensartikel & Known Errors verfassen
Hast du eine wiederkehrende Lösung erarbeitet:
* Klicke im gelösten Ticket auf **„In Wissensartikel umwandeln“**.
* Das System übernimmt Titel und Lösungstext in einen Entwurf unter `/kb` (`KnowledgeBaseController`).

### 3.14 KI-Assistenzfunktionen im Bearbeiter-Alltag (Human-in-the-Loop)
ServiceAnker stellt Bearbeitern fünf spezialisierte KI-Assistenten zur Verfügung. Gemäß den verbindlichen KI-Leitlinien gilt stets das **Human-in-the-Loop-Prinzip**: Die KI führt **niemals** selbstständige Aktionen, Statusänderungen oder E-Mail-Versendungen aus, sondern dient rein als intelligenter Zuarbeiter.

> [!NOTE]
> **Bereichs-Governance:**  
> Ist für ein Service-Center die Option *„KI-Unterstützung aktivieren“* durch den Administrator deaktiviert (z. B. in sensiblen Bereichen wie HR oder Legal), werden für dessen Tickets automatisch alle KI-Funktionen ausgeblendet.

* **3.14.1 Intelligente 3-Punkte-Ticketzusammenfassung (`ticket_summary`):**
  * Oberhalb des Ticketverlaufs findest du die Karte **„KI-Zusammenfassung“**.
  * Ein Klick auf **„Zusammenfassen“** generiert eine prägnante 3-Punkte-Übersicht (1. Kernproblem/Anliegen, 2. Bisheriger Stand/Maßnahmen, 3. Nächster offener Schritt).
  * Die Zusammenfassung wird am Ticket zwischengespeichert (Caching). Gehen nach der Generierung neue Nachrichten oder Kommentare ein, signalisiert ein Badge *„Veraltet“*, dass die Übersicht per Klick aktualisiert werden kann.

* **3.14.2 Formulierungshilfe & Antwortvorschläge (`ticket_reply`):**
  * Im Tab **„E-Mail“** steht dir die Leiste **„KI-Formulierungshilfe“** mit Intent-Vorlagen zur Verfügung:
    * *Lösung erläutern* (erklärt die Behebung verständlich für den Melder)
    * *Rückfrage stellen* (formuliert gezielte, höfliche Fragen zu fehlenden Informationen)
    * *Zwischenstand melden* (informiert sachlich über die laufende Analyse)
  * Nach Klick auf eine Vorlage wird der Entwurf direkt in das Nachrichtenfeld übertragen. Du kannst den Text vor dem Absenden beliebig anpassen oder verfeinern.
  * Beim Versenden wird im Audit-Trail vermerkt, dass die Antwort KI-gestützt verfasst wurde (`ai_assisted: true`).

* **3.14.3 Triage- & Klassifikationsempfehlungen (`ticket_triage`):**
  * In der rechten Seitenleiste unter **„Klassifizierung“** kannst du über **„KI-Vorschlag laden“** eine Analyse des Tickets anfordern.
  * Die KI analysiert Titel, Erstanfrage und Service-Center und empfiehlt:
    * Vorgangstyp (Störung vs. Serviceanfrage)
    * Priorität (P1 bis P4)
    * Fachkategorie
    * Nachvollziehbare Begründung
  * Über **„1-Klick Anwenden“** werden die vorgeschlagenen Werte direkt übernommen und revisionssicher im Audit-Log dokumentiert.

* **3.14.4 Wissensartikel aus gelösten Tickets entwerfen (`kb_draft`):**
  * Bei Tickets im Status *Gelöst* oder *Geschlossen* steht im Lösungs-Drawer die Aktion **„Wissensartikel entwerfen (KI)“** bereit.
  * Das System extrahiert Problembeschreibung und Lösungstext, bereinigt diese automatisch von personenbezogenen Daten (PII-Maskierung von Namen, E-Mails, Telefonnummern und IPs) und erstellt einen strukturierten Entwurf im Wissensdatenbank-Format (Problem, Ursache, Schritt-für-Schritt-Lösung).
  * Der Entwurf öffnet sich in einem Vorschau-Dialog und kann mit einem Klick als unpublizierter Entwurf (`is_public = 0`) in der Wissensdatenbank gespeichert werden, wo er vor der Veröffentlichung geprüft werden kann.

---

## 4. Für Freigabeberechtigte & Manager (Approver / CAB)

> 💡 **Eigenständiger Leitfaden:** Ein kompakter Leitfaden speziell für Freigabeberechtigte, Budgetverantwortliche und CAB-Mitglieder steht unter [`docs/user_manual/03_approver_guide.md`](user_manual/03_approver_guide.md) zur Verfügung.

### 4.1 Genehmigung von Serviceanfragen
Als Kostenstellenverantwortlicher oder Vorgesetzter erhältst du Genehmigungsanträge:
* **E-Mail-Benachrichtigung:** Du erhältst eine E-Mail mit Details zum Antragsteller, der angeforderten Leistung und den Kosten.
* **Entscheidung im Portal:**
  1. Öffne das Ticket unter `/tickets/{id}`.
  2. Im Genehmigungs-Kasten siehst du die Details.
  3. Klicke auf **„Freigeben (Approve)“** oder **„Ablehnen (Reject)“**.
  4. Bei Ablehnung ist die Angabe einer Begründung verpflichtend.

### 4.2 Change Advisory Board (CAB): Änderungen freigeben
Als Mitglied des Change Advisory Boards (CAB):
1. Öffne den Bereich **Changes** (`/changes`).
2. Unter **„Wartet auf CAB-Freigabe“** siehst du anstehende Änderungen.
3. Prüfe:
   * **Risiko- & Auswirkungsanalyse:** Welche Systeme sind betroffen?
   * **Rollout- & Zeitplan:** Liegt die Änderung im Wartungsfenster?
   * **Rollback-Plan:** Wie schnell kann im Fehlerfall der Ursprungszustand wiederhergestellt werden?
4. Stimme für Freigabe oder Ablehnung ab.

### 4.3 Rezertifizierung von Berechtigungen (IRM Kampagnen)
Führungskräfte und Audit-Prüfer müssen in periodischen Abständen die Systemberechtigungen ihrer Mitarbeiter bzw. den Soll-Ist-Abgleich gegen Zielsystem-Snapshots (`/irm/actual-entitlements`, `TargetSystemImportController`) bestätigen:
1. Öffne **IRM → Rezertifizierung** (`/irm/certification`, `CertificationController`) und wähle eine aktive Kampagne aus.
2. In der Detailansicht (`/irm/certification/{id}`) werden Berechtigungen nach Kategorien strukturiert angezeigt (u. a. Sonderberechtigungen, stellenbasierte Standardrechte sowie bei Soll-Ist-Abgleichen: unberechtigter Wildwuchs, verwaiste Konten und konforme Rechte).
3. **Entscheidungsfindung (Single-Action):** Pro Eintrag kann genau eine Aktion gewählt werden:
   * **„Bestätigen“**: Das Recht ist weiterhin fachlich legitimiert und bleibt aktiv.
   * **„Entziehen“** bzw. **„Bereinigen / Löschen“**: Das Recht bzw. das verwaiste Konto wird zur Deprovisionierung vorgemerkt und ein Task/Ticket für den Berechtigungsmanager erstellt.
   * **„Legitimieren“**: Bei unberechtigtem Wildwuchs kann das Recht nachträglich unter Angabe einer Begründung und Befristung als Ausnahmegenehmigung legitimiert werden.
4. **Gebündelte Prüfung (Bulk-Review) & Korrekturmöglichkeit:** Mehrere offene Einträge lassen sich über die Auswahlkästchen und die Sammelaktionsleiste gebündelt **bestätigen** oder **entziehen** (inkl. optionalem Kommentar bzw. Pflichtbegründung bei Sonderrechts-Prüfungen und unter automatischer Wahrung der 4-Augen-Selbstfreigabesperre). Solange eine Kampagne aktiv ist, kann zudem jede bereits getroffene Entscheidung über die Schaltfläche **„Zurücksetzen“** wieder auf *Ausstehend* gestellt werden.
5. **Soll-Nacherfassung, Null-Soll & Zweistufige Kombi-Kampagne (`Soll-Soll + Soll-Ist`):** Während einer aktiven Soll-Soll-Prüfung (sowie in Phase 1 einer zweistufigen Kombi-Kampagne) kannst du fehlende Soll-Berechtigungen über **„Soll-Berechtigung nacherfassen“** direkt für eine organisatorische Stelle oder eine Einzelperson ergänzen – wahlweise als reine Dokumentation (*Nur im Soll dokumentieren*) oder inklusive Provisionierungsauftrag (*Im Soll dokumentieren & zur Provisionierung einreihen*) – sowie bei Bedarf fehlende Berechtigungen im CI-Katalog anlegen (**„Neue CI-Berechtigung anlegen“**). Um ein vollständiges Sollkonzept abzubilden, ist die reine Nachdokumentation (*Nur im Soll dokumentieren*, ohne Provisionierungsauftrag) auch für dich selbst sowie für Stellen zulässig, die du selbst aktiv besetzt (transparent im Audit-Trail dokumentiert). Eine aktive Bereitstellung für dich selbst oder deine eigene Stelle – ebenso wie Selbstvergabe-Anträge von Fachverantwortlichen unter `/irm/request` – ist standardmäßig gesperrt und nur bei expliziter zentraler Freigabe durch die IRM-Administration zulässig; in diesem Fall ist zwingend ein personenverschiedener Berechtigungsmanager am CI erforderlich und es wird immer ein manueller Auftrag an den Berechtigungsmanager erzeugt (ohne automatische Konnektor-Ausführung; privilegierte 4-Augen-ServiceAnker-Rollen bleiben ausgeschlossen). Liegen für ein System noch keine Soll-Berechtigungen vor, baust du diese in Phase 1 auf oder bestätigst begründet **„Null-Soll“**. In einer **zweistufigen Kombi-Kampagne** schließt du Phase 1 (*Soll-Soll*) explizit ab und startest Phase 2 (*Soll-Ist*) gegen den hinterlegten (oder optional aktualisierten) Zielsystem-Snapshot: Phase 1 wird schreibgeschützt archiviert, bereits bestätigte konforme Rechte werden automatisch übernommen, Entzüge aus Phase 1 werden zeitstempel-intelligent abgeglichen, und bei null offenen Abweichungen schließt die Kampagne sofort ab.
6. **Prüfnachweis (CSV) & revisionssicherer Abschluss:** Über **„Prüfnachweis (CSV)“** (`/irm/certification/{id}/export`) exportierst du den vollständigen Kampagnenstatus über alle Phasen (inkl. Markierungen für im Review nacherfasste und aus Phase 1 übernommene Einträge) als abgesicherte CSV-Datei für Revisionen. Sobald alle Einträge entschieden sind oder die Kampagne abgeschlossen wurde, wird sie schreibgeschützt; ist für die Anwendung ein Rezertifizierungs-Turnus hinterlegt, wird der nächste feste Kalender-Stichtag automatisch und ohne Termin-Drift weitergeschaltet (bei Kombi-Kampagnen erst nach Abschluss von Phase 2).
7. **Rezertifizierungs-Turnus, Berechtigungssystem-Klassifikation & Planungs-Cockpit (`/irm/certification?tab=schedules` & `/cmdb/{id}`):** Im Reiter **„Turnus-Planung“** sowie direkt auf der Detailseite jeder Anwendung / jedes CIs siehst du auf einen Blick die Compliance-Ampel (*Aktuell*, *Bald fällig*, *Fällig / Überfällig*, *Kampagne aktiv*, *Wartet auf Snapshot*, *Blocker*, *Kein Turnus*) sowie den Status **„Verfügt über Berechtigungssystem“** (*Ungeprüft*, *Ja*, *Nein*). Systeme ohne Berechtigungssystem (*Nein*) werden standardmäßig ausgeblendet und von Turnussen ausgenommen; das Planungs-Cockpit filtert standardmäßig auf relevante Systeme (*Ja & Ungeprüft*). Berechtigte Fachverantwortliche und IRM-Verantwortliche pflegen feste Prüfintervalle (*Quartalsweise*, *Halbjährlich*, *Jährlich*), Kampagnentyp (*Soll-Soll*, *Soll-Ist* oder *Kombi: Soll-Soll + Soll-Ist*), Stichtag, Standard-Prüfer und Bearbeitungsfrist, starten fällige Prüfungen per 1-Klick-Aktion oder exportieren den Planungsstand als CSV-Nachweis. Beim Deaktivieren eines aktiven Turnus, beim Verschieben des Stichtags nach hinten sowie beim Wechsel von *Ja* auf *Nein* beim Berechtigungssystem ist zur Revisionssicherheit eine Begründung erforderlich.

---

## 5. Enterprise Change Management (ECM)

> 💡 **Eigenständiges Handbuch:** Ein umfassendes Handbuch für alle ITIL-Spezialdisziplinen (ECM, MIM, Problem Management, CMDB, SAM & Audit) steht unter [`docs/user_manual/04_itil_specialist_guide.md`](user_manual/04_itil_specialist_guide.md) zur Verfügung.

### 5.1 Änderungsantrag erstellen (RFC)
Klicke auf **Changes → Change erstellen** (`/tickets/create-change`, `TicketController` / `ChangeController`):
* **Change-Typ & Kategorie:** Wähle *Standard* (vorab genehmigt), *Normal* (erfordert CAB) oder *Emergency* (Notfall-Fix) sowie die Kategorie (`ChangeCategory`: *Release*, *Update*, *Wartung*, *Notfall-Patch*).
* **Begründung (Business Justification):** Warum ist die Änderung notwendig?
* **Risiko & Kritikalität:** Niedrig, Mittel, Hoch.
* **Geplanter Zeitraum:** Start- und Endzeitpunkt.
* **Rollout-Plan & Fallback-Plan:** Detaillierte Schritt-für-Schritt-Anleitung zur Umsetzung und Rückabwicklung.
* **Entwurf speichern & später bearbeiten (`/changes/{id}/edit`):** Du kannst einen Change zunächst als Entwurf speichern, alle Angaben nachträglich anpassen und direkt aus der Bearbeitungsansicht einreichen. Auf der Detailseite zeigen ein CAB-Fokus-Banner (bei offener persönlicher Freigabe) sowie ein automatisches Konflikt-Banner (bei Termin- oder Asset-Überschneidungen) sofort die wichtigsten Handlungspunkte; gesendete und empfangene E-Mails lassen sich direkt im Verlauf aufklappen, und ein Abbruch ist über einen bestätigten Dialog abgesichert.
* **Durchgängiger Tabellen-Standard (Paginierung, automatische Viewport-Anpassung, schlanke Fußleiste & Vollbildmodus):** Alle operativen, Reporting- und Health-Listen (z. B. Tickets, Changes, Problems, Major Incidents, Bestellungen & Freigaben unter `/orders`, CMDB-Inventar, CMDB-/Vertrags-Health, Baselines/Drifts, Verträge, Lizenzen, Anwendungsbeschaffung & Blueprint-Reporting, IRM-Bestände, Rezertifizierungen, Daten-Vorlagen & Import-Historie sowie Schwachstellen-Ansichten und Kampagnen) bieten eine einheitliche serverseitige Paginierung (`Auto / 25 / 50 / 100`) mit Erhalt aller aktiven Such- und Filterkriterien; in eigenständigen Einzel-Tabellen-Übersichten füllt der Tabellenrahmen auf Desktop-Bildschirmen den verfügbaren Fensterbereich mit fixiertem Tabellenkopf aus und passt die Zeilenanzahl im Standardmodus **„Auto“** dynamisch an deine Bildschirmhöhe an. Kompakte Detail-Untertabellen, Sekundärtabellen und Übersichten ohne Seitenwechsel (z. B. in Ticket-, Change-, Problem-, CI-, Vertrags-, Lizenz-, Schwachstellen-, PIR- und Positions-Detailansichten sowie auf `/status` und `/profile/deputies`) tragen eine optisch identische, schlanke Fußleiste mit Eintragsanzahl (bei clientseitiger Live-Filterung dynamisch als *„X von Y Einträgen“*) und demselben Button **„Vollbild“**. Per Klick auf **„Vollbild“** maximiert sich jede Datentabelle auf allen Bildschirmgrößen (ausgenommen reine Karten-Grids wie die Wissensdatenbank sowie Spezial-Matrizen/Kalender) in ein leicht eingerücktes Overlay mit fixiertem Tabellenkopf, internem Scrollen, kompakter Kopfzeile (Titel, Live-Trefferanzahl, einklappbare Filterleiste mit Aktiv-Zähler) und – bei paginierten Listen – flackerfreiem Blättern samt dynamischer `Auto`-Neuberechnung (ohne deinen gespeicherten Normalmodus-Wert zu überschreiben); das Vollbild bleibt im aktuellen Tab über Filter-Submits sowie Browser-Zurück erhalten und lässt sich jederzeit per **„Vollbild beenden“** oder `Esc` schließen.

### 5.2 Der 8-Phasen-Lebenszyklus eines Changes
Ein Change durchläuft strukturierte Phasen ([`App\Enums\ChangePhase`](../app/Enums/ChangePhase.php)):
1. **Eingereicht (`submitted`):** Erfassung, Risikoanalyse und Ausarbeitung durch den Change-Owner.
2. **CAB-Prüfung (`cab_review`):** Bewertung und Abstimmung im Change Advisory Board.
3. **Eingeplant (`scheduled`):** Genehmigter Change mit verbindlichem Wartungsfenster im Change-Kalender.
4. **In Umsetzung (`implementing`):** Durchführung der technischen Arbeiten im Wartungsfenster.
5. **Nachbetrachtung / PIR (`pir_review`):** Post-Implementation Review und Erfolgsprüfung vor Abschluss.
6. **Abgeschlossen (`completed`):** Erfolgreicher Abschluss (inkl. automatischer Übertragung geplanter CI-Attributänderungen in die CMDB).
7. **Abgelehnt (`rejected`):** Durch das CAB abgelehnter Änderungsantrag.
8. **Abgebrochen (`cancelled`):** Vor oder während der Umsetzung abgebrochener bzw. per Rollback zurückgesetzter Change.

### 5.3 Change-Kalender & Kollisionsprüfung
Unter `/changes/calendar`:
* Grafische Kalenderübersicht aller geplanten Änderungen inkl. Hervorhebung des aktuellen Tages (*Heute*) und Erhalt aktiver Kategorie-/Phasenfilter beim Monatswechsel.
* **Automatische Kollisionserkennung:** Das System warnt sowohl bei der Planung/Bearbeitung als auch direkt auf der Change-Detailseite, wenn zwei Changes gleichzeitig an denselben CIs oder in sich überschneidenden Wartungsfenstern geplant sind.

### 5.4 Post-Implementation Review (PIR) abschließen
Vor dem Schließen eines Changes muss der Change-Owner eine Nachbetrachtung erfassen:
* War die Änderung erfolgreich?
* Gab es unvorhergesehene Zwischenfälle oder Ausfallzeiten?

---

## 6. Problem Management & Ursachenanalyse (RCA / KEDB)

Das Problem-Management (`App\Controllers\ProblemController`, `/problems`) richtet sich nach dem ITIL-v4-Standard und dient der nachhaltigen Ursachenanalyse (Root Cause Analysis, RCA) und dauerhaften Behebung wiederkehrender Störungen.

### 6.1 Übersicht & Lebenszyklus eines Problems
In der Problem-Übersicht (`/problems`) finden Problem Manager und Support-Teams:
* **KPI-Karten:** Schneller Überblick über *Offene Probleme*, *In Untersuchung*, *Workaround gefunden*, *Known Error (KEDB)* und *Gelöst*.
* **Filterleiste:** Filter nach Status, Priorität (P1–P4), Service-Center und Volltextsuche über Titel, PRB-Nummer und Root-Cause-Inhalte.
* **Lebenszyklus:**
  1. **Entwurf (Draft):** Initiales Anlegen des Problem-Vorgangs.
  2. **In Untersuchung (Under Investigation):** Aktive Ursachenforschung und Auswertung von Log-Dateien.
  3. **Workaround gefunden (Workaround Found):** Eine temporäre Umgehungslösung ist dokumentiert und einsatzbereit.
  4. **Bekannter Fehler (Known Error):** Die Grundursache ist identifiziert und im Known Error Record (KEDB) festgehalten.
  5. **Gelöst (Resolved):** Die nachhaltige Lösung wurde erarbeitet und implementiert (z. B. via Change).
  6. **Geschlossen (Closed):** Finaler Abschluss des Problem-Vorgangs nach erfolgreicher Verifikation.

### 6.2 Problem erfassen & Störungen (Incidents) verknüpfen
Ein neues Problem kann auf zwei Wegen angelegt werden:
1. **Über das Problem-Menü:** Klick auf **Probleme → Problem anlegen** (`/problems/create`).
2. **Direkt aus einem Störungsticket (Incident):** In der Ticket-Detailansicht (`/tickets/{id}`) befindet sich in der rechten Seitenleiste die Karte **„Eskalation & Verknüpfungen“** mit dem Abschnitt **„Problem Management (RCA)“**. Über den Button *„Problem aus Störung erstellen“* wird das Problem-Formular aufgerufen und die Störung direkt vorausgewählt. Alternativ lässt sich die Störung über ein **durchsuchbares Dropdown offener (nicht gelöster) Probleme** (eigenes Service-Center zuerst, weitere zugängliche Service-Center mit Center-Kennzeichnung darunter) direkt mit einem bestehenden Problem verknüpfen – dasselbe Dropdown steht auch bei Service-Anfragen unter *„Umwandeln & mit PRB# verknüpfen“* bereit.
* Nach dem Anlegen können in der Tab-Ansicht **„Verknüpfte Störungen“** weitere Incidents über ein Inline-Suchfeld mit 1 Klick hinzugefügt oder getrennt werden.
* In der Tab-Ansicht **„Betroffene CIs“** lassen sich Configuration Items aus der CMDB direkt zuweisen.

### 6.3 Ursachenanalyse (RCA), Stammdaten & 5-Why-Methodik
Im Tab **„Ursachenanalyse (RCA)“** können Bearbeiter:
* **Stammdaten & Zuständigkeit pflegen:** Titel, Fehlerbild, Priorität und zuständige Person lassen sich direkt über den ausklappbaren Abschnitt *„Stammdaten, Priorität & Zuständigkeit bearbeiten“* aktualisieren.
* **Detaillierte Ursachenanalyse:** Ausführliche technische Beschreibung der festgestellten Schwachstelle.
* **5-Why-Kausalkette:** Bis zu fünf aufeinander aufbauende Kausalfragen (*„Warum ist der Vorfall eingetreten?“* bis *„Warum hat der Sicherheitsmechanismus nicht gegriffen?“*), um von der primären Auswirkung bis zur organisatorischen oder technischen Wurzelursache vorzudringen.

### 6.4 Workaround broadcasten & Störungen aktualisieren
Wird während der Untersuchung eine funktionierende Umgehungslösung gefunden:
1. Erfasse den Workaround im rechten Bereich **„Workaround“** und klappe das Veröffentlichungsformular auf.
2. Wähle bei Bedarf bewusst die Option zur Benachrichtigung aller verknüpften Störungen aus (bewusst als Opt-in mit Hinweis zur Melder-Sichtbarkeit und Sicherheitsabfrage).
3. Alle verknüpften Incidents erhalten bei aktivierter Option sofort den Workaround-Text im Verlauf und verweisen transparent auf die PRB-Nummer.

### 6.5 Problem lösen & Auto-Closing verknüpfter Incidents
Sobald eine permanente Lösung implementiert wurde (erfordert die Berechtigung zum Schließen von Problemen):
1. Trage im Bereich **„Endgültige Lösung“** die dauerhafte Lösung ein.
2. Aktiviere bei Bedarf bewusst die Opt-in-Checkbox **„Alle verknüpften offenen Störungen automatisch schließen“** und bestätige den Sicherheitsdialog.
3. Das System schließt in einer atomaren Datenbanktransaktion alle verbundenen Incidents ab, hinterlegt die Lösungsbeschreibung und benachrichtigt die betroffenen Melder.

### 6.6 Known Error Database (KEDB) & Change Request (RFC) erstellen
* **In KEDB publizieren & einsehen:** Über **„In KEDB publizieren“** wird aus Problembeschreibung, Ursache und Workaround automatisch ein Known-Error-Eintrag erzeugt; bereits verknüpfte KEDB-Einträge lassen sich direkt per Klick auf das KEDB-Badge bzw. über *„KEDB-Details anzeigen“* im Problem aufklappen.
* **Change Request (RFC) erstellen:** Über **„Change Request erstellen“** wechselt der Bearbeiter in das Change-Formular (`/tickets/create-change?problem_id={id}`). Die Problem-Referenz wird automatisch übergeben und nach dem Speichern bidirektional im Problem hinterlegt.

---

## 7. Major Incident Management (MIM) & Live-War-Room

Das Modul Major Incident Management unterstützt Support- und IT-Krisenteams bei der strukturierten Bewältigung kritischer Betriebsstörungen (P1) mit schwerwiegenden Auswirkungen auf Geschäftsprozesse.

### 7.1 Krisen-Cockpit (`/major-incidents`)
Über den Hauptmenüpunkt **Major Incidents** im Bereich Betrieb & ITIL gelangen Bearbeiter und Teamleads zum Krisen-Cockpit:
* **KPI-Kennzahlen:** Überblick über offene Krisen, aktive Incident Commander, überfällige Stakeholder-Updates und die durchschnittliche Entstörzeit (MTTR).
* **Krisen-Tabelle:** Auflistung aller deklarierten Großstörungen mit aktuellem Status (`Aktiv`, `Monitoring`, `Eingedämmt`, `Gelöst`, `Geschlossen`), Ticket-Referenz, Business Impact, nächstem geplanten Broadcast und Schnellzugriff auf den War-Room.
* **Filterung:** Schnelles Umschalten zwischen offenen (`status=open`) und geschlossenen Major Incidents.

### 7.2 Major Incident deklarieren (`/tickets/{id}`)
Ein berechtigter Bearbeiter (`major_incident.declare` inkl. aktivem Teamleitungs-Mandat im zuständigen Service-Center) kann reguläre Incidents direkt aus der Ticket-Detailansicht zu einem Major Incident erheben. Liegt der Vorgang zunächst noch als **Service-Anfrage (`SRQ#`)** vor, bietet die Karte *„Eskalation & Verknüpfungen“* zusätzlich die geführte 1-Schritt-Aktion **„Als Störung umklassifizieren & Großstörung ausrufen“** (erfordert zusätzlich `ticket.reclassify`), die Umklassifizierung und War-Room-Start atomar kombiniert:
1. In der Ticket-Detailansicht in der rechten Seitenleiste die Karte **„Eskalation & Verknüpfungen“** öffnen und im Abschnitt *„Großstörung (Major Incident)“* die Aktion **„Als Großstörung (Major Incident) ausrufen“** wählen.
2. Das Ausklappformular ausfüllen:
   - **Business Impact & Schadensausmaß:** Beschreibung der betroffenen Standorte, Kunden oder Kernprozesse.
   - **Konferenz-Bridge:** Link zum virtuellen Krisenraum (MS Teams, Webex, Zoom).
   - **Broadcast-Fälligkeitstakt:** Update-Zyklus für Management- und Stakeholder-Meldungen (z. B. 15, 30 oder 60 Minuten).
3. Nach Absenden wird das Ticket automatisch auf Priorität `P1 (Critical)` gesetzt, ein Initial-Broadcast auf der Status-Seite veröffentlicht, der Live-War-Room initialisiert und das Incident-Swarm-Team alarmiert.

### 7.3 Der Live-War-Room (`/major-incidents/{id}/war-room`)
Der Live-War-Room ist die zentrale Kollaborations-Zentrale für das Krisenteam während des aktiven Vorfalls:
* **Realtime-Lageticker:** Chronologische, millisekundengenaue Dokumentation aller Aktivitäten, getroffenen Entscheidungen, Erkenntnisse und Statusänderungen. Der Ticker aktualisiert sich automatisch im Hintergrund (Polling via API).
* **Incident-Swarming & Rollen:**
  - **Incident Commander:** Führt den Krisenstab, trifft Leitentscheidungen und moderiert die Bridge.
  - **Tech Lead:** Koordiniert technische Analyse, Tracing, Logs und Fehlerbehebung.
  - **Communications Lead:** Verantwortlich für Stakeholder-Updates, Status-Page-Broadcasts und Kundeninformation.
  - **Scribe:** Protokolliert technische Details, Testergebnisse und Zeitstempel im Lagemelder.
* **Stakeholder-Broadcast auslösen:** Das Kommunikationsteam kann direkt aus dem War-Room heraus zeitgesteuerte Lagemeldungen erfassen, die optional auf der öffentlichen Status-Seite publiziert und als Portal-Banner für alle Endanwender eingeblendet werden (bei vertraulichen Service-Centern ist die öffentliche Status-Page-Synchronisation zum Vertraulichkeitsschutz automatisch gesperrt).
* **Status-Fortschritt:** Umschalten des Lebenszyklus von `Aktiv` über `Monitoring` und `Eingedämmt` bis hin zu `Gelöst`. Der formelle Abschluss (`Geschlossen`) erfolgt verbindlich über das Post-Incident Review (PIR).

### 7.4 Post-Incident Review (PIR) & Lessons Learned (`/major-incidents/{id}/pir`)
Nach erfolgreicher Lösung der Störung schließt der Incident Commander den Major Incident verbindlich über das PIR-Formular (`/major-incidents/{id}/pir`) ab und dokumentiert:
* **Executive Highlights:** Alle im War-Room angepinnten Meilensteine werden kompakt vor der vollständigen Zeitachse hervorgehoben.
* **Ursachenanalyse & Root Cause:** Detaillierte technische Feststellung des Primärauslösers sowie 1-Klick-Anlage eines verknüpften **Folge-Problems (RCA)** direkt aus der PIR-Werkzeugleiste (`/problems/create?incident_id=...`).
* **Präventivmaßnahmen (Action Items):** Geplante Korrekturen (z. B. Monitoring-Schwellenwerte, Redundanzen, Code-Fixes) inklusive Verknüpfung zu Change Requests (RFC) oder Problem-Tickets.
* **Automatisierter PIR-Bericht:** Unter `/major-incidents/{id}/pir` steht ein druckoptimierter ITIL-Post-Incident-Review mit exakter Zeitachse, MTTR-Metrik, Respondern und Lessons Learned zur Verfügung.

### 7.5 Textbausteine (Canned Responses) & 1-Klick-Aktions-Makros in der Ticketbearbeitung
Ist das Modul **Textbausteine & Aktions-Makros** aktiviert, stehen Service-Desk-Bearbeitern in der Ticket-Detailansicht (`TicketController`, `MacroApiController`) zwei ergonomische Schnellwerkzeuge zur Verfügung:
* **Textbausteine im Kommentar- & E-Mail-Editor einfügen:**
  * Über das Auswahl-Dropdown **„+ Textbaustein einfügen...“** oberhalb des Kommentar- oder E-Mail-Textfelds oder durch Eingabe eines Schrägstrichs `/` direkt im Textfeld (z. B. `/pwdreset`, `/asklogs`) lässt sich eine passende Antwortvorlage auswählen.
  * Alle enthaltenen Platzhalter (`{{requester.name}}`, `{{ticket.number}}`, `{{agent.name}}` usw.) werden bereits beim Einfügen automatisch mit den echten Ticket- und Bearbeiterdaten aufgelöst und können vor dem Absenden frei angepasst werden.
* **1-Klick-Aktions-Makros in der Sticky Action Bar:**
  * In der fixierten Fußzeile am unteren Bildschirmrand können Bearbeiter im Bereich **Makro** ein vorkonfiguriertes Aktionsbündel auswählen und per Klick auf **„Makro ausführen“** starten (`/tickets/{id}/apply-macro` bzw. `/api/tickets/{id}/apply-macro`).
  * Das Makro führt alle hinterlegten Schritte (z. B. Ticket übernehmen + Status auf *Warten auf Kundenrückmeldung* setzen + Rückfrage-Kommentar/E-Mail absenden) in einem einzigen, untrennbaren Arbeitsschritt aus.

---

## 8. CMDB & Asset-Verwaltung im Alltag

### 8.1 Assets suchen, anlegen & Detailansicht verstehen
Unter **CMDB** (`/cmdb`):
* Durchsuche die gesamte IT-Infrastruktur nach Name, Seriennummer, IP, CI-Nummer oder Inventarnummer.
* **Neues Gerät anlegen mit automatischer Nummerierung:** Wähle im Erstellen-Dialog zuerst den **Gerätetyp** – ServiceAnker zeigt sofort eine Live-Vorschau der nächsten automatischen CI-Nummer (und optional der Inventarnummer) laut Typ-Vorlage an. Lässt du das Feld leer, wird die nächste freie Nummer beim Speichern automatisch vergeben; sofern die Vorlage es zulässt, kannst du sie auch manuell überschreiben.
* **Fehlende Inventarnummer beim Bearbeiten nachgenerieren:** Bestehende Nummern bleiben beim Bearbeiten oder Typwechsel unverändert. Ist bei einem bestehenden CI noch keine Inventarnummer hinterlegt und die Typ-Vorlage enthält ein Schema, kannst du über die Option *„Inventarnummer beim Speichern automatisch vergeben“* gezielt eine neue Nummer erzeugen (erst beim Speichern, ohne bei Abbruch Nummern zu verbrauchen).
* Detailansicht zeigt Hardware-Spezifikationen, Status, Standort, zugewiesene Benutzer und Wartungsverträge.

### 8.2 Assets mit Tickets verknüpfen
* Beim Erstellen oder Bearbeiten eines Tickets kannst du betroffene CIs im Feld **Asset / CI** auswählen.
* Dadurch sehen Techniker sofort die Historie aller vergangenen Störungen an diesem Gerät.

### 8.3 Beziehungen & Auswirkungsanalyse visualisieren
* In der Topologie-Ansicht (`/cmdb/{id}/topology`) visualisiert der konzentrische Beziehungs-Graph alle Abhängigkeiten nach Ebenen (Hops) mit realer Status- und Drift-Färbung sowie hervorgehobenem Wurzel-CI:
  * Welcher Server betreibt welche Datenbank?
  * Welche Anwendung hängt von diesem Switch ab?
* Die rechte Seitenleiste zeigt den vollständigen Kaskadenauswirkungsbereich (*Blast Radius*) getrennt nach **Gefährdeten Fachdiensten**, **Betroffenen Anwendungen & Datenbanken** und **Betroffener Infrastruktur**.
* Im **Drift-Cockpit** (`/cmdb/drifts`) lassen sich Abweichungen nach Status (*Offen*, *Behoben*, *Alle*) und CI filtern sowie mit optionalen Notizen als *Zur Kenntnis*, *Als Soll übernehmen* oder *Zurücksetzen* bearbeiten.

### 8.4 Mobiler Inventur-Scan via QR-Code
1. Scanne den QR-Code auf dem Geräte-Etikett mit deinem Smartphone oder Tablet.
2. Du wirst direkt auf die mobile Asset-Seite (`/cmdb/scan/{assetTag}`) weitergeleitet.
3. Du kannst vor Ort den Standort aktualisieren, den Status auf *„In Wartung“* setzen oder ein Störungsticket öffnen.

---

## 9. Für Revisoren & Auditoren (Revisor)

### 9.1 Das Read-Only- und Self-Service-Verhalten des Systems
Benutzer mit der Rolle `revisor` unterliegen strikten Kontrollen:
* Du hast systemweiten Lesezugriff auf alle Tickets, Changes, Assets, Verträge, Lizenzen, IRM-Strukturen und Audit-Logs.
* Als Mitarbeiter können Revisoren eigene Störungen und Service Requests melden (`ticket.create`), eigene Anträge verfolgen (`ticket.view.own`), Berechtigungen anfordern (`irm.catalog.request`) sowie als disziplinarische Vorgesetzte Genehmigungen für unterstellte Teammitglieder erteilen (`approval.decide`, `irm.requests.approve_supervisor`).
* Operative Bearbeiterfunktionen (z. B. Statuswechsel an fremden Tickets, Zuweisungen, Change-Umsetzungen, Stammdatenänderungen) sind ausgeblendet und werden auf HTTP-Ebene durch die [`RevisorReadOnlyMiddleware`](../app/Middleware/RevisorReadOnlyMiddleware.php) mit `HTTP 403 Forbidden` abgewiesen.

### 9.2 Revisionssicheres Audit-Log durchsuchen & filtern
Unter **Revisor-Prüfcockpit** (`/revisor`) sowie **Änderungsprotokoll / Audit-Log** (`/audit`, `AuditLogController`):
* Reale Kennzahlen (Gesamtzahl & Filtertreffer, Aktivitäten der letzten 24 Stunden, aktive Akteure der letzten 30 Tage, ältester Nachweis) und vollständige Paginierung.
* Filterbar nach:
  * **Volltextsuche:** Suche über Akteur, Objekt, Aktion sowie alte und neue Werte.
  * **Benutzer (Akteur):** Wer hat die Aktion ausgeführt?
  * **Aktion:** z. B. `status_changed`, `assigned`, `approval_granted`, `permission_changed`.
  * **Entität & Objekt-ID:** z. B. Ticket `#42`, CI `#9` – mit anklickbaren Direktlinks direkt ins geprüfte Objekt.
  * **Zeitraum:** Von / Bis Datum.
* **Detail-Vergleich & Ticket-Audit:** Formatierte JSON-Ansicht der alten (`old_values`) und neuen Werte (`new_values`); Passwörter und kryptografische Schlüssel werden automatisch maskiert (`[GEÄNDERT]`). Zudem zeigen Ticket-Detailansichten (`/tickets/{id}`) Revisoren direkt das objektbezogene Revisionsprotokoll an.

### 9.3 Export von Revisionsberichten
Gefilterte Audit-Nachweise lassen sich direkt aus `/revisor` (`/revisor/export`) oder `/audit` (`/audit/export`) – unabhängig vom Reporting-Modul – als CSV-Datei exportieren (unter Wahrung von `audit.view_ip` und CSV-Formula-Injection-Schutz) oder über die Druckansicht als PDF archivieren. Ebenso stehen IRM-Rezertifizierungskampagnen direkt als CSV-Prüfnachweis bereit (`/irm/certification/{id}/export`).

---

## 10. Datenverwaltung (Import & Export)

### 10.1 Daten exportieren (CSV & JSON)
Unter **Datenverwaltung → Export** (`/data/export`):
* Exportiere Tickets, CMDB-Assets oder IRM-Rollen.
* Alle Exporte sind durch Neutralisierung führender Sonderzeichen vor CSV Formula Injection geschützt.

### 10.2 Geführter Import-Assistent
Unter **Datenverwaltung → Import** (`/data/import`):
1. **Datei hochladen:** Wähle eine CSV- oder JSON-Datei.
2. **Vorschau & Feld-Mapping:** Weise die Spalten der Quell-Datei den Feldern in ServiceAnker zu.
3. **Validierung:** Das System prüft Datentypen und zeigt eventuelle Fehler vorab an.
4. **Ausführung:** Der Import wird ausgeführt; fehlerhafte Zeilen können in einer separaten Fehlerdatei heruntergeladen werden.

---

## 10.3 IT-Vertragsmanagement & Software-Lizenz-Compliance (SAM)

Das Modul für Vertragsmanagement und Software-Lizenz-Compliance erweitert ServiceAnker um kaufmännische und revisionssichere Funktionen:

### 10.3.1 Vertragsverwaltung, Vertragsdokumente & Contract Health (`ContractController`, `/contracts`)
* **Vertragsliste, optionale Kosten & Ampel-Monitor:** Unter `/contracts` siehst du alle Wartungs-, Leasing-, SaaS-, Rahmen- und Supportverträge mit Status, Kündigungsstichtag, Farb-Ampel (rot/gelb/grün) sowie Zählern für verknüpfte Inventarobjekte (CIs), Lizenzen und Vertragsdokumente. Über den Filter *Kosten* lässt sich nach kostenpflichtigen oder kostenfreien Verträgen filtern; enthält kein angezeigter Vertrag Kosten, wird die Kostenspalte automatisch ausgeblendet.
* **Vertrag anlegen (`/contracts/create`):** Erfasse Verträge mit Vertragsnummer, Partner/Lieferant, optionaler Kostenstelle, Laufzeit und Kündigungsfrist (`cancellation_period_days`, Standard: 90 Tage). Über den Schalter *„Dieser Vertrag enthält Kosten“* lassen sich Betrag und Zahlungsintervall für kostenfreie Verträge oder Rahmenvereinbarungen ausblenden.
* **Vertragsdokumente als Anhang (`/contracts/{id}`):** Lade kategorisierte Dokumente (Hauptvertrag, Nachtrag, SLA, AVV/Datenschutz, TOMs/Sicherheit, Kündigungsbestätigung, Angebot/Preisliste, Sonstiges; bis 20 MB) direkt am Vertrag hoch und lade sie revisionssicher wieder herunter. Beim Überführen einer genehmigten Anwendungsbeschaffung werden AVV, Angebot und TOMs automatisch mitübernommen.
* **Contract Health & Policies (`/contracts/health`):** Prüft den Vertragsbestand gegen konfigurierbare Governance-Regeln (z. B. abgelaufenes Enddatum bei aktivem Status, nahende/verpasste Kündigungsfrist, inaktiver Verantwortlicher, fehlender Hauptvertrag, fehlende SaaS-AVV, Verknüpfung mit ausgemusterten CIs, fehlender Betrag bei kostenpflichtigen Verträgen, lange ungeprüfte Verträge oder nicht konforme Lizenzpools). Offene Verstöße erscheinen im Cockpit (`/contracts/health`), im Zähler-Badge der Navigation und direkt auf `/contracts/{id}`.
* **Asset- & Lizenzverknüpfung:** In der Vertrags-Detailansicht (`/contracts/{id}`) können Configuration Items (CIs) aus der CMDB direkt mit dem Vertrag verknüpft werden.
* **Automatischer Fristen-Monitor:** Der tägliche Hintergrunddienst warnt 90, 60 und 30 Tage vor Erreichen des Kündigungsstichtags automatisch per E-Mail, um ungewollte Verlängerungen zu vermeiden.

### 10.3.2 Software-Lizenz-Compliance (SAM) (`LicenseController`, `/licenses`)
* **Compliance-Cockpit:** Unter `/licenses` visualisiert das Dashboard Kennzahlen wie erfasste Lizenzen, zugewiesene Seats, die Gesamt-Compliance-Rate und warnt rot hervorgehoben vor Unterlizenzierung (`assigned > total_quantity`).
* **Lizenzpool anlegen:** Unter `/licenses/create` erfasst du Lizenzpools mit Software-Name, Hersteller, Lizenzmodell (`named_user`, `device`, `per_core`, `site_enterprise`) und Sitzanzahl.
* **Zuweisungen:** In der Detailansicht (`/licenses/{id}`) weist du Lizenzen flexibel benannten Benutzern oder Endgeräten (CIs) zu.

### 10.3.3 Revisionssicherer DIN 66399 Entsorgungsnachweis (`CmdbController`, `/cmdb/{id}`)

> **Hinweis zu Standorten, persönlicher Zuordnung & kompakter Detailansicht:**  
> Über den eigenständigen Menüpunkt **Standorte & Räume** (`/locations`, `LocationController`) werden Standorte, Gebäude, Etagen und Räume zentral gepflegt — inklusive **Standort- und Gebäude-Vorfilter** (zur schnellen Eingrenzung großer Baumstrukturen), einheitlicher Seiten-Paginierung (`Auto / 25 / 50 / 100`) und **Tabellen-Vollbildmodus** — und können CIs sowie Benutzern zugeordnet werden (inkl. hierarchischem Filter im CMDB-Inventar). Arbeitsplatz-Geräte lassen sich direkt am CI einem aktiven Benutzer persönlich zuweisen, umzuweisen oder zurücknehmen; die zugehörige **Ausgabehistorie** ist direkt in der CI-Detailansicht (`/cmdb/{id}`) für berechtigte Bearbeiter einsehbar. Zur besseren Übersicht starten alle verknüpften Detail-Karten auf `/cmdb/{id}` standardmäßig eingeklappt mit Zähler-/Status-Badges (inkl. *„Alle auf-/einklappen“*) und laden wachsende Tabellen wie verknüpfte Tickets, Changes, Schwachstellen und die Ausgabehistorie initial auf die **10 aktuellsten Einträge** begrenzt mit Option zum Einblenden aller Datensätze.
* **Asset-Ausmusterung:** In der CMDB-Detailansicht eines CIs (`/cmdb/{id}`) steht autorisierten Bearbeitern die Aktion **„DIN 66399 Ausmusterung“** zur Verfügung.
* **Zertifikatshinterlegung:** Unter Angabe von Entsorgungsfachbetrieb, Vernichtungszertifikatsnummer und Sicherheitsstufe (z. B. `H-5` für Festplatten/Elektronik) wird das Asset unwiderruflich auf `decommissioned` (Außer Betrieb) gesetzt und im Audit-Trail dokumentiert.

---

### 10.4 Service Configuration Management (SACM, `SacmController`)

Das SACM-Modul erweitert das Asset-Inventar um eine umfassende Steuerung und Verifikation von Konfigurationen:

* **Configuration Baselines (`/cmdb/baselines`):** Revisionssicheres Einfrieren freigegebener Soll-Zustände für IT-Services oder Systemverbünde. Unterstützt Versionierung (`Entwurf` &rarr; `Aktiv` &rarr; `Abgelöst`) und Snapshot-Speicherung aller Attribute und Relationen.
* **Side-by-Side Diff-Engine (`/cmdb/baselines/{id}/diff`):** Direkter Abgleich einer Baseline gegen den aktuellen Live-Ist-Stand oder gegen frühere Baselines mit visueller Kennzeichnung von Attribut-Abweichungen.
* **Drift Cockpit (`/cmdb/drifts`):** Automatische Erkennung unautorisierter Abweichungen (*Configuration Drift*) zwischen Ist-Zustand (z. B. aus Discovery-Scans) und genehmigtem Soll. Bietet 1-Klick-Aktionen zur Soll-Übernahme in die Baseline oder Rückabwicklung im CI.
* **Interaktiver Topologie- & Blast-Radius-Graph (`/cmdb/{id}/topology`):** Native SVG-Visualisierung von System- und Service-Abhängigkeiten mit Zoom/Pan und automatischer Kaskadenanalyse zur Ermittlung gefährdeter übergeordneter Business Services und SLAs im Störungs- oder Wartungsfall.
* **Configuration Health & Policies (`/cmdb/health`):** Zentrale Übersicht über automatisierte Prüfregeln zur CMDB-Datenqualität (u. a. fehlende oder inaktive Verantwortliche bzw. unbesetzte Stellen, fehlende Stamm- oder Zusatzfelder, verwaiste CIs, fehlende Wartungsverträge, veraltete Datenbestände, fehlende Baselines, offene Drifts, ungeklärte Zugriffskontrolle sowie exponierte/hochkritische Systeme) mit Filterleiste (Schweregrad, Regel, Gerätetyp), Echtzeit-Auswertung bei Änderungen und – mit entsprechender Berechtigung – direkter Regel-Verwaltung (Erstellen, Bearbeiten, Aktivieren/Deaktivieren, Löschen eigener Regeln) sowie manuellem Audit-Start. Ausgemusterte CIs werden automatisch ausgenommen.

---

### 10.5 Anwendungsbeschaffung & Software-Onboarding (`AppProcurementController`, `/app-procurement`)

Das Modul **Anwendungsbeschaffung & Software-Onboarding** (`SystemModule::APP_PROCUREMENT`) (in der Seitenleiste unter **Beschaffung** erreichbar) unterstützt die strukturierte Neueinführung von Anwendungen, Cloud-/SaaS-Diensten und KI-Systemen (`APP#YYYY-MM-DD-XXXX`):

* **Bedarfsantrag, Blueprint-Auswahl & Entwurfs-Wiederaufnahme (`/app-procurement/create`, `/app-procurement/{id}/edit`):**
  * **Blueprint-Auswahl & kompaktes Banner:** Existieren mehrere Beschaffungs-Blueprints, führt ein vorgeschalteter Auswahlbildschirm mit visuellen Karten zur fundierten Entscheidung. Im Assistenten fasst ein gestrafftes Banner Icon, Blueprint-Name und Status-Pill kompakt in einer Zeile zusammen.
  * **Stammdaten, Service-Center-Einschränkung & Inventar-Gerätetyp:** Schritt 1 umfasst die Stammdaten sowie die Auswahl des **Inventar-Gerätetyps** (`CiType`: z. B. Software, Cloud-Dienst, Server, Datenbank) und die optionale, im Standard eingeklappte KI-Dokumentenanalyse. Die Auswahl des federführenden Service-Centers in Schritt 2 ist strikt auf die für die jeweilige Prozessvorlage freigegebenen Service-Center beschränkt: Ist genau ein Service-Center definiert, wird dieses fest vorgegeben und schreibgeschützt fixiert; bei mehreren freigegebenen Service-Centern steht ein gefiltertes Dropdown bereit.
  * **Verantwortlichkeiten mit IRM-Priorität:** Bei der Zuweisung von Anwendungsverantwortung, fachlicher Administration und technischer Administration haben organisatorische Stellen aus dem IRM-Modul (`OrgPosition`) Vorrang vor System-Rollen (`Role`).
  * **Entwurfsmodus & vollständige Wiederaufnahme:** Anträge können an jedem Schritt ohne Blockade durch spätere Pflichtfelder als Entwurf (`status = draft`, Button `formnovalidate`) gespeichert werden. Über die Aktenansicht (**„Entwurf bearbeiten“**, `/app-procurement/{id}/edit`) oder die Tabellenübersicht kann der Entwurf vollständig wiederaufgenommen werden, wobei alle Daten und der Fachfragebogen lückenlos erhalten bleiben.
  * Bereits während der Eingabe des Anwendungsnamens prüft das System live gegen das **Inventar** und laufende Beschaffungsanträge (`/api/app-procurement/duplicate-check`), ob bereits eine identische oder ähnliche Software im Haus existiert.
* **Neuantrag aus abgelehntem Vorgang mit Datenübernahme (`POST /app-procurement/{id}/restart`):**
  * Wird ein Beschaffungsverfahren in einem Prüfschritt abgelehnt (`status = rejected`), wechselt der Vorgang in den Endstatus.
  * Antragsteller sowie Administratoren und Beschaffungs-Manager (`procurement.manage`) können über den Button **„Neuen Entwurf aus Vorlage starten“** sofort einen neuen Entwurf (`draft`) generieren.
  * **Vollständige Datenübernahme:** Alle Stammdaten, Verantwortlichkeiten, Mengengerüste, Kosten, die individuellen Antworten des Intake-Fragebogens (`intakeData`) sowie alle allgemeinen Dateianhänge (ohne Gate-Bindung) werden atomar übernommen.
  * **Transparenter Ablehnungskontext:** Im neuen Entwurf hebt ein prominenter Hinweiskasten das ablehnende Gate und die offizielle Ablehnungsbegründung hervor, damit der Antragsteller gezielte Nachbesserungen (z. B. Hosting-Region, AVV, Sicherheitsauflagen) vornehmen kann.
  * **Vollständige Lineage:** Am abgelehnten Vorgang werden alle daraus entstandenen Nachfolge-Vorgänge mit aktuellem Status übersichtlich aufgelistet.
* **Phase 0: Triage & Rollen-Zustimmung vor Prozessstart (konfigurierbar via Blueprint):**
  * Im Standard durchläuft ein eingereichter Antrag zunächst die Phase 0 (`stage_0_triage`), die im Blueprint frei um eigene Prüffragen, SLAs oder Bedingungen ergänzt oder für Fast-Track-Verfahren angepasst werden kann:
    1. *Service-Center Triage & Prozess-Freigabe (`gate_triage_sc`):* Das federführende Service-Center prüft Vollständigkeit und strategische Passung. Eine Ablehnung beendet das Verfahren.
    2. *Zustimmung Anwendungsverantwortung (`gate_acceptance_business_owner`):* Zugewiesen an die im Antrag ausgewählte IRM-Stelle, Rolle oder Person.
    3. *Zustimmung Fachliche Administration (`gate_acceptance_functional_admin`):* Zugewiesen an die ausgewählte Stelle, Rolle oder Person für die fachliche Administration.
    4. *Zustimmung Technische Administration (`gate_acceptance_technical_owner`):* Zugewiesen an die ausgewählte IT-Betriebsstelle, Rolle oder Person.
    Erst nach erfolgreicher Triage und Rollen-Zustimmung entsperrt das DAG-System die nachfolgenden Fachprüfungen des gewählten Blueprints. Darüber hinaus können beliebige spätere Prüf-Gates dynamisch den Antragsrollen (`business_owner`, `functional_admin`, `technical_owner`) zugewiesen sein.
* **Dashboard-Filter „Meine offenen Prüfungen“ & Prioritäres „Mein Prüf-Fokus“-Cockpit (`/app-procurement`, `/app-procurement/{id}`):**
  * Auf dem Dashboard filtert der Tab *„⚡ Meine offenen Prüfungen (X)“* mit Zähler-Badge alle Verfahren, bei denen der angemeldete Prüfer (über Rolle, IRM-Stelle, Benutzerzuweisung oder Service-Center) eine ausstehende Prüfung bearbeiten muss.
  * In der Aktenansicht hebt das **„Mein Prüf-Fokus“-Cockpit** prioritär ganz oben (noch vor der Dossier-Kopfkarte) alle anstehenden Prüfaufgaben des angemeldeten Benutzers hervor und bietet einen direkten Sprungmarker zur Bearbeitung.
* **Progressives Dossier-Layout & Ausklappbare rechte Beschaffungsakte:**
  * **Kompakter Kopfbereich & direkter Einstieg in aktive Prüfphasen:** Im oberen Kopfbereich der Hauptseite stehen kompakt die Basis-Stammdaten (Antragsnummer, Status, Anwendungsname, Hersteller und die 4 Governance-Rollen); direkt darunter beginnen ohne lange Scrollwege sofort die **aktiven und offenen Prüfphasen**.
  * **Ausklappbare rechte Beschaffungsakte (Split-Screen-Seitenleiste):** Sämtliche Referenzinformationen sind in einer rechten ausklappbaren Seitenleiste gebündelt, die sich auf Desktop-Bildschirmen (`> 1200px`) als echter Split-Screen neben die aktiven Gates schiebt und unabhängig scrollt, während das Gate-Formular links uneingeschränkt bedienbar bleibt:
    1. **Reiter „Antrag“:** Eckdaten sowie alle Antragsangaben und Fachfragen des Antragstellers (`intakeData`).
    2. **Reiter „Vorphasen“:** Chronologisches Freigabeprotokoll aller vollständig entschiedenen Phasen mit Fokus auf den erfassten fachlichen Prüfinformationen, Auflagen, Testmatrizen und der LIFO-Wiedereröffnung der zuletzt geschlossenen Phase.
    3. **Reiter „Unterlagen“:** Konsolidierte Betriebsauflagen aus den Fachprüfungen sowie der zentrale Dokumentenpool (Herstellerunterlagen herunterladen und neue Dokumente direkt in der Seitenleiste hochladen).
  * **Drei ergonomische Einstiegswege & LocalStorage-Speicherung:** Die Beschaffungsakte lässt sich jederzeit über den **oben rechts platzierten und beim Scrollen mitwandernden Button „Beschaffungsakte einblenden“** (der sich bei geöffneter Akte zugunsten des *„Schließen“*-Buttons in der Akte automatisch ausblendet, während *„Ad-hoc-Prüfschritt einfügen“* und *„PDF-Dossier erzeugen“* über der Chevron-Leiste stehen bleiben und mit eingerückt werden), über die **Schnellzugriffs-Buttons im Dossier-Kopf** oder direkt über den Button **„Akte einblenden“** (bzw. **„Unterlagen öffnen“**) im Header jedes aktiven Gates öffnen und merkt sich ihren Zustand im Browser (`localStorage`).
  * **Konsolidierter Kommunikationsbereich:** Klärungsschleifen (mit Netto-SLA-Pausierung) und allgemeine Verfahrenskommunikation (Kommentare/Stellungnahmen) sind am Seitenende in einem zusammenhängenden Kommunikationsbereich vereint.
* **Bidirektionale E-Mail-Kommunikation mit Herstellern & Beteiligten (`#procurement-emails`):**
  * **Direkter Versand aus der Beschaffungsakte:** Beteiligte Fachprüfer und Bearbeiter (`procurement.email.send`) können direkt aus der Akte E-Mails über das konfigurierte Service-Center-Postfach an Hersteller, Antragsteller oder externe Stellen versenden – inklusive Empfänger-Schnellauswahl (über die optionalen Hersteller-Kontaktdaten am Antrag), CC, optionaler Zuordnung zu einem Prüf-Gate sowie 1-Klick-**Antworten** (`Re:`) und **Weiterleiten** (`WG:`) mit Zitat und Thread-Referenz.
  * **Automatisches Zurückführen über `APP#YYYY-MM-DD-XXXX` & Anhang-Import:** Antworten externer Partner (z. B. Hersteller) werden anhand der Vorgangsnummer im Betreff (`[APP#...]`) oder über die E-Mail-Thread-Header automatisch der passenden Beschaffungsakte zugeordnet. Mitgesendete Dateianhänge (wie Angebote, TOMs, AVV oder Zertifikate) werden sicher außerhalb des Webroots als Herstellerunterlagen gespeichert, für die KI-Analyse extrahiert und direkt an der E-Mail sowie im Unterlagen-Reiter zum Download bereitgestellt.
  * **Optionale Hersteller-SLA-Pause & Benachrichtigungen:** Beim Versand an den Hersteller kannst du optional die Bearbeitungsfrist (Netto-SLA) bis zum Eingang der Antwort pausieren; bei E-Mail-Eingang läuft die Frist automatisch (oder jederzeit manuell) weiter und der ursprüngliche Absender bzw. die zuständigen Gate-Prüfer werden gemäß ihrer Profil-Präferenzen benachrichtigt.
  * **Transparenz & PDF-Dossier:** Alle Aktenbeteiligten (inkl. Antragsteller und Revisoren) sehen die E-Mail-Korrespondenz transparent in der Akte; im generierten PDF-Freigabedossier erscheint eine kompakte Übersichtstabelle aller geführten E-Mails.
* **Visuelle Chevron-Prozessleiste & Pipeline-Fortschritt (`/app-procurement/{id}`):**
  * Die 5-stufige **Chevron-Pipeline** (*1. Entwurf &rarr; 2. Triage & Rollen &rarr; 3. Fachprüfung &rarr; 4. Freigabe &rarr; 5. Go-Live*) zeigt dem Antragsteller sofort den Gesamtfortschritt.
  * Sobald alle Phasen abgeschlossen sind, wird eine Abschluss-Karte eingeblendet und das 1-Klick Go-Live Transition Cockpit entsperrt.
* **Herstellerunterlagen & Optionale KI-Vorbefüllung (`AiTask::PROCUREMENT_DOC_ANALYSIS`):**
  * Antragsteller und Fachprüfer können Herstellerdokumente kategorisiert hochladen (**Produktdatenblatt**, **Angebot**, **TOMs – Technische & Organisatorische Maßnahmen**, **AVV**, **ISO-27001-/BSI-C5-Zertifikate**).
  * Per Klick auf **„KI-Analyse aus Herstellerunterlagen“** extrahiert ServiceAnker lokal den Dokumententext und schlägt passende Feldwerte sowohl für den **Erstantrag** als auch für die **spezifischen Prüf-Checklisten der Fachbereiche** (z. B. ISB-Prüfung der TOMs auf Verschlüsselung, MFA und Zertifizierungen oder DSB-Prüfung des AVV auf Serverstandort und Subunternehmer) vor – inklusive **Quellenbeleg (Zitat & Fundstelle)**, Konfidenz-Badge und editierbarem **Auflagen-Entwurf**.
  * Gemäß den KI-Leitplanken erfolgt niemals eine automatische Speicherung oder Freigabe; jeder Vorschlag wird vom Bearbeiter geprüft und übernommen (*Human-in-the-Loop*).
* **Parallele, Bedingte & Automatisch Freigegebene Fachbereichs-Gates (`/app-procurement/{id}`):**
  * Je nach Blueprint, Antragsdaten (inkl. kombinierter **UND/ODER-Regelgruppen**) sowie den **Prüfergebnissen vorgelagerter Gates** (`gate.<gate_key>.<field_key>`, z. B. Risiko-Einstufung in der Triage) werden die zuständigen Prüf-Gates (**IT-Architektur**, **Informationssicherheit / ISB**, **Datenschutz / DSB**, **Betriebsrat**, **Einkauf**, **Management**) parallel oder mehrstufig aktiviert bzw. bei Nichtzutreffen automatisch übersprungen (`SKIPPED_BY_CONDITION`).
  * **Automatische Gate-Freigabe (`auto_approve_condition`):** Ist im Blueprint für ein Gate eine Auto-Freigabe-Regel hinterlegt (z. B. automatische Einkaufsfreigabe bei Jahreskosten unter einem Schwellenwert) und sind die Bedingungen erfüllt, gibt das System das Gate nach Abschluss der Vorgänger automatisch mit einem Systemvermerk frei.
  * **Verpflichtende Nachweisdokumente je Gate (`required_document_categories`):** Fordert ein Prüf-Gate bestimmte Pflichtdokumente (z. B. *AVV* beim Datenschutz oder *TOMs* bei der Informationssicherheit), zeigt die Gate-Karte den aktuellen Upload-Status je Dokumentenkategorie direkt als Badge (`vorhanden` / `fehlt`) an. Eine Freigabe des Gates ist erst möglich, sobald alle geforderten Pflichtdokumente im Vorgang hochgeladen wurden.
  * Jeder Prüfer füllt sein eigenes Gate-Formular aus und stimmt über sein Gate ab (*Freigeben*, *Freigabe unter verbindlichen Betriebs-Auflagen* oder *Ablehnen*).
* **Quorum & Vier-Augen-Prinzip (`POST /app-procurement/{id}/gates/{gateId}/vote`):**
  * Prüf-Gates können ein Quorum mehrerer Stimmen verlangen (`required_approvals_count`, z. B. Erst- und Zweitprüfer bei kritischer Software). Jede Stimme wird mit Begründung, Zeitstempel und eventuellen Auflagen einzeln erfasst.
  * **Strikte Selbstfreigabe-Sperre mit Ausnahme expliziter Antragsteller-Zuständigkeit:** Der Antragsteller kann reguläre Fachprüf- und Management-Gates seines eigenen Beschaffungsverfahrens nicht selbst freigeben (Vier-Augen-Prinzip). Ist ein Gate im Blueprint oder ad-hoc jedoch explizit dem Antragsteller zugewiesen (`assignee_type = requester`, z. B. für Abnahmebestätigungen, Datenschutzunterweisungen oder Vollständigkeitserklärungen), ist der Antragsteller für dieses Gate abstimm- und entscheidungsberechtigt. Formular- und Gate-Checklisten unterstützen dabei neben Text, Zahlen und Auswahllisten auch native Datumsfelder (`date`).
  * **Quorum-Vereinfachung:** Bei regulären Einzelprüfungen (`required_approvals_count = 1`) wird ausschließlich das standardisierte Formular zur verbindlichen Gate-Entscheidung eingeblendet. Die zusätzliche Quorum-Stimmbox wird nur bei echten Mehrpersonen-Quoren (`required_approvals_count > 1`) angezeigt, um Bedienerverwirrung auszuschließen.
* **Strikte Zuständigkeitsprüfung, Aktenzugriff für Gate-Prüfer & Gate-Delegation (`Zuweisen / Delegieren`, `procurement.gate.assign`):**
  * **Automatischer Akten- und Gate-Zugriff ab Einreichung:** Sobald ein Beschaffungsverfahren eingereicht wurde (nicht im Entwurfsstatus `DRAFT`), können alle Benutzer, denen ein nicht übersprungenes Prüf-Gate über **System- oder Custom-Rolle**, **Service-Center**, **organisatorische IRM-Stelle**, **Einzelzuweisung** oder eine **aktive Stellvertretung (`user_deputies`)** zugewiesen ist, die Akte öffnen, in der Übersicht (`/app-procurement`) sowie der Globalen Suche finden, Anhänge einsehen/hochladen, das PDF exportieren, kommentieren und ihr zugewiesenes Gate vollständig bearbeiten (entscheiden, abstimmen, Rückfragen stellen, Testfälle pflegen, KI-Vorbefüllung nutzen und delegieren) – unabhängig von globalen `procurement.*`-Rollenrechten.
  * Ein Prüf-Gate darf regulär ausschließlich von der jeweils zugewiesenen Instanz (organisatorische IRM-Stelle, System-/Custom-Rolle, Service-Center, fester Benutzer oder aktiver Stellvertreter für Personen und IRM-Stellen) entschieden werden; weder Administratoren noch `procurement.manage` oder `procurement.gate.decide` besitzen ohne explizite Zuweisung ein pauschales Entscheidungsrecht. Für begründete Ausnahmefälle steht das per Vier-Augen-Prinzip verliehene Sonderrecht `approval.override` bereit, das eine Pflichtbegründung erzwingt, Selbstfreigaben sowie fremde vertrauliche Service-Center strikt sperrt, in Mehr-Augen-Quoren als einzelne Stimme zählt und die Entscheidung im Dossier sowie im Audit-Log transparent als übergeordnete Freigabe kennzeichnet.
  * Zugewiesene Prüfer können ihr aktives Gate bei Vertretungsbedarf über den Button **„Zuweisen / Delegieren“** eigenständig an eine andere Stelle, Rolle, Service-Center oder einen Kollegen übertragen. Prozessverantwortliche mit der Berechtigung `procurement.gate.assign` (bzw. `procurement.manage`) können beliebige offene Gates reallozieren. Jede Neuzuweisung wird mit Begründung in den Aktenkommentaren und im Audit-Log (`procurement.gate.reassigned`) revisionssicher erfasst.
* **Klärungsschleifen & Netto-SLA-Stoppuhr (`/clarify`, `/clarifications/{clarId}/answer`):**
  * Fachprüfer können strukturiert Rückfragen an den Antragsteller richten. Das Gate wechselt in `clarification_requested` und die Netto-SLA-Bearbeitungszeit wird automatisch angehalten.
  * Sobald der Antragsteller über das Formular in der Akte antwortet, läuft die SLA-Stoppuhr weiter und die Pausendauer wird transparent dokumentiert.
* **Gate-Wiedereröffnung (LIFO-Regel) & Ad-hoc Gates (`/reopen`, `/adhoc-gate`):**
  * **Wiedereröffnung mit LIFO-Garantie:** Werden nachträglich neue Sicherheitslücken (CVEs) oder geänderte Vertragsbedingungen bekannt, können autorisierte Bearbeiter (`procurement.gate.reopen`) ein Gate begründet zurücksetzen. Gemäß der **LIFO-Regel (Last-In-First-Out)** kann stets nur die **zuletzt geschlossene Phase** wiedereröffnet werden, um Prozessinkonsistenzen mit nachgelagerten Freigaben zu verhindern. Bei Wiedereröffnung wandert die Phase sofort automatisch aus dem oberen Dossierbereich zurück nach unten in den aktiven Arbeitsbereich; nachgelagerte Gates werden automatisch wieder gesperrt (`LOCKED`).
  * **Ad-hoc Gates:** Über den Button *„+ Ad-hoc Gate einfügen“* (`procurement.gate.adhoc`) können zusätzliche Prüfinstanzen (z. B. Betriebsrat, Exportkontrolle) dynamisch zur Laufzeit in das Verfahren eingebunden werden.
* **Test- & Qualitätssicherungs-Phase:**
  * **3 parallele Test-Gates:** Nach Abschluss der vorgelagerten Fachprüfungen (Architektur, ISB, DSB) starten 3 parallele Gates:
    1. *Technischer Test (`test_technical`):* Zuständig ist das federführende Service-Center (SSO, SCIM, Schnittstellen, Stabilität).
    2. *Fachliche Integration (`test_functional_integration`):* Zuständig ist der Antragsteller bzw. Fachbereich (End-to-End-Datenflüsse, Umsysteme).
    3. *Fachliche Funktion (`test_functional_features`):* Zuständig ist der Antragsteller bzw. Fachbereich (Fachlogik, Benutzeroberfläche, Rollen).
  * **Strukturierte Testmatrix:** Tester dokumentieren einzelne Funktionen zeilenweise mit den Spalten *Funktionsbezeichnung/Testfall*, *Erwartetes Verhalten*, *Testergebnis* (`pending`, `passed`, `passed_with_conditions`, `failed`), *Festgestelltes Ergebnis/Bemerkung* und *Screenshots*.
  * **Screenshots per Zwischenablage (`Ctrl+V`):** Screenshots können direkt per Tastenkürzel (`Ctrl+V`), Drag & Drop oder Datei-Upload angehängt werden. Bildnachweise werden mit SHA-256 Hash gespeichert und verfügen über eine interaktive Lightbox-Vorschau.
  * **Ergonomische Test-Delegation:** Über die Schaltfläche *„Test delegieren“* kann der zuständige Tester das Gate an spezialisierte Fachkollegen oder Testgruppen übertragen, inklusive Begründung und Audit-Trail.
  * **Freigabesperre:** Ein Test-Gate kann erst freigegeben werden, wenn mindestens ein Testfall dokumentiert wurde. Ist mindestens ein Testfall mit *Fehlgeschlagen (`failed`)* bewertet, sperrt das System die Freigabe des Test-Gates technisch und signalisiert dies im Web-Interface mit einem Warnhinweis.
  * **Testprotokoll im Freigabedossier:** Das exportierte PDF-Dossier enthält ein dediziertes Kapitel mit der vollständigen tabellarischen Testmatrix und kryptografischen SHA-256-Nachweisen aller Screenshots.
* **Automatisierter Dossier-Versand:**
  * Nach vollständiger Freigabe wird das finale PDF-Freigabedossier automatisch an alle im Blueprint oder Antrag hinterlegten E-Mail-Empfänger (Einkauf, Management) versendet.
* **1-Klick Go-Live Transition (`POST /app-procurement/{id}/transition`):**
  * Nach erfolgreicher Freigabe aller Gates können aus der Beschaffungsakte heraus per Knopfdruck das neue **CMDB Configuration Item (`CI#`)** mit dem vorausgewählten, bei Bedarf noch anpassbaren **CMDB-Gerätetyp**, der **SAM-Vertrag (`CTR#`)**, der **Software-Lizenzpool** sowie ein **Rollout-Change (`CHG#`)** angelegt und dauerhaft verknüpft werden. Je nach Blueprint-Konfiguration (`transition_config`) sind einzelne Artefakte bereits standardmäßig vorausgewählt oder als verpflichtend (`Pflicht laut Blueprint`) fest vorgegeben.
* **Revisionssicheres PDF-Freigabedossier (`GET /app-procurement/{id}/pdf`):**
  * Erzeugt jederzeit ein mehrseitiges, druckfertiges **Anwendungs- & Freigabedossier** mit Management Summary, allen Fach-Gate-Checklisten, Quorum- und Einzelstimmprotokoll, konsolidiertem **Auflagen-Register**, Klärungsschleifen-Historie, Go-Live-Referenzen sowie einem kryptografischen **SHA-256-Integritätssiegel**.
* **Procurement-SLAs, Stakeholder-Zeittracking & Stoppuhr-Pausen:**
  * **Hierarchische SLA-Ziele:** Jeder Beschaffungs-Blueprint definiert eine Gesamtzielzeit (in Kalendertagen oder Arbeitstagen gemäß hinterlegtem SLA-Profil) sowie für einzelne Fachprüfungen dedizierte Gate-Ziellaufzeiten.
  * **Stopwatch-Pausensteuerung:** Liegt eine Aufgabe beim Antragsteller (z. B. Beantwortung von Rückfragen `clarification_requested` oder ein explizit dem Antragsteller zugewiesenes Gate `applicant_task`), wird die SLA-Fristmessung automatisch angehalten. Die Pausenzeiten fließen in den Zähler kumulierter Liegezeiten beim Antragsteller (`total_applicant_wait_minutes`) ein und belasten weder das Gate- noch das Gesamtprozess-SLA.
  * **Transparenz ohne Schuldzuweisung:** Für jeden Prüfer wird am Gate visualisiert, wie viel Netto-Arbeitszeit verstrichen ist und wie viel Zeit bis zur Zielfrist verbleibt. Bei Fristüberschreitung informiert ein neutraler Infokasten transparent über die eigene Überschreitung sowie über die kumulierte Überziehungszeit aller anderen Stakeholder – ohne Nennung anderer Fachabteilungen.
  * **Mehrstufige Eskalation:** Über einen 15-minütigen Hintergrunddienst (`cli/cron_procurement_sla_check.php`) werden mehrstufige Vorwarn- und Eskalationsbenachrichtigungen versendet (80% Vorwarnung, 100% SLA-Überschreitung, +2 Arbeitstage kritische Eskalation).
* **Prozessmanagement- & SLA-Reporting Dashboard (`ProcurementReportingController`, `/app-procurement/reporting`):**
  * Über die Schaltfläche **„📊 Prozess- & SLA-Reporting“** (erfordert die Berechtigung `procurement.reporting`) gelangen Teamleads, Revisoren und Prozessmanager zum interaktiven Auswertungs-Dashboard.
  * **Kennzahlen-Karten:** Gesamtanzahl Vorgänge, Durchschnittliche Gesamtlaufzeit, Durchschnittliche Liegezeit beim Antragsteller, SLA-Einhaltungsquote (%), Gesamtzahl der SLA-Verletzungen sowie 3-Jahres-TCO-Gesamtvolumen und laufende Jahreskosten.
  * **Engpass-Analyse & Prozessvorlagen-Drill-Down:** Visualisierung der Netto-Durchlaufzeiten und Überschreitungen je Prüf-Gate zur Identifikation organisatorischer Verzögerungen sowie Drill-Down je Prozessvorlage (`/app-procurement/reporting/blueprint/{id}`) für eine chronologische Prüfschritt-Analyse aller definierten Phasen und Gates.
  * **Finanz- & Budget-Übersicht:** 3J-TCO aufgeschlüsselt nach Betriebsmodellen (SaaS, On-Premise etc.) und Service-Centern inkl. prozentualem Portfolio-Anteil.
  * **CSV-Export (`/app-procurement/reporting/export`):** Vollständiger Datenexport aller Kennzahlen, SLA-Spalten, Bereitstellungsmodelle und Finanzmetriken (Einmalkosten, Jahreskosten, 3-Jahres-TCO) für weiterführende BI- und Tabellenanalysen.

---

## 11. Häufige Fragen & Fehlerbehebung (FAQ)

### 11.1 Warum kann ein Ticket nicht auf „Gelöst“, „Geschlossen“ oder „Warten auf Kunde“ gesetzt werden?
**Antwort:** Prüfe, ob du das Feld **Lösungstext (Resolution Summary)** (bei *Gelöst*/*Geschlossen*) bzw. einen **Rückfrage-Kommentar** (bei *Warten auf Kunde*) ausgefüllt hast. Befindet sich das Ticket noch im Status **Neu (`new`)** und dein System nutzt das **strikte ITIL-Regelwerk**, muss das Ticket zuerst zugewiesen oder auf *In Bearbeitung* gesetzt werden. Administratoren können dieses Verhalten unter **Administration → Einstellungen → Ticket-Statusübergänge** (`/admin/settings?tab=transitions`) auf das flexible **Praxis-/KMU-Profil** umstellen. Prüfe zudem, ob alle offenen Teilaufgaben (Subtasks) abgehakt sind.

### 11.2 Warum läuft die SLA-Zeit bei manchen Tickets nicht weiter?
**Antwort:** Das Ticket befindet sich vermutlich im Status `pending_customer` (Warten auf Kundenrückmeldung) oder `pending_vendor` (Warten auf Drittanbieter). In diesen Status pausiert die SLA-Uhr automatisch.

### 11.3 Warum erscheint eine Warnung, dass ein Kollege das Ticket bearbeitet?
**Antwort:** Dies ist die **Agent Collision Detection**. Sie verhindert, dass zwei Bearbeiter versehentlich gleichzeitig Änderungen speichern. Stimme dich kurz mit dem Kollegen ab.

### 11.4 Warum sehe ich den Hinweis „Wartungsmodus aktiv (HTTP 503)“?
**Antwort:** Das System führt aktuell planmäßige Wartungsarbeiten oder Datenbank-Updates durch. Sobald der Administrator die Wartung beendet hat, steht das System wieder uneingeschränkt zur Verfügung.

### 11.5 Wo finde ich meine bisher geschlossenen Tickets?
**Antwort:** Gehe auf **Tickets** (`/tickets`), öffne den Filter **Status** und wähle *„Geschlossen“* oder *„Alle Status“* aus.

### 11.6 Wie funktioniert die öffentliche Live-Demo?
**Antwort:** Wenn eine ServiceAnker-Instanz im öffentlichen Demo-Modus läuft, siehst du auf der Anmeldeseite eine 1-Klick-Auswahl für alle sechs ITIL-Standardrollen (Melder, Bearbeiter, Teamleitung, Genehmiger, IT-Revisor, Administrator). Nach der Anmeldung kannst du über den Demo-Banner am oberen Seitenrand jederzeit direkt zwischen den Rollen wechseln, um komplette Abläufe (z. B. Störung melden, bearbeiten, freigeben und im Änderungsprotokoll prüfen) ohne erneutes Abmelden auszuprobieren. Ausgehende E-Mails, externe Schnittstellen sowie Kennwort-/MFA-Änderungen an den Demo-Konten sind dabei zum Schutz der Demo deaktiviert, und der Datenbestand wird automatisch zurückgesetzt.
