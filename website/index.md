---
title: ServiceAnker – Enterprise ITSM, CMDB, IRM, Schwachstellenmanagement & IT-Governance
description: Freie, modulare Enterprise-ITSM-, CMDB-, IRM-, Schwachstellenmanagement-, SAM- & IT-Governance-Plattform nach ITIL v4 – komplett ohne externe Framework-Abhängigkeiten unter GNU AGPL-3.0-or-later.
hide:
  - navigation
  - toc
---

<div class="sa-hero" markdown="0">
  <div class="sa-hero-badges">
    <span class="sa-pill">GNU AGPL-3.0-or-later</span>
    <span class="sa-pill">Zero Dependencies</span>
    <span class="sa-pill">PHP 8.2+ &middot; Docker PHP 8.4</span>
    <span class="sa-pill">MySQL &middot; PostgreSQL &middot; MS SQL</span>
    <span class="sa-pill">Mehrsprachig (DE &amp; EN)</span>
    <span class="sa-pill">DSGVO, NIS2 &amp; BSI IT-Grundschutz</span>
  </div>
  <h1>ServiceAnker</h1>
  <p>
    Die sichere, modulare Open-Source-Plattform für <strong>IT-Service-Management (ITSM)</strong>,
    <strong>CMDB &amp; SACM</strong>, <strong>Schwachstellenmanagement</strong>,
    <strong>Identity &amp; Rights Management (IRM)</strong>,
    <strong>Vertrags- &amp; Lizenzmanagement (SAM)</strong> und <strong>Anwendungsbeschaffung</strong>
    nach ITIL v4 – komplett ohne externe Framework-, Composer-, npm- oder CDN-Abhängigkeiten.
  </p>
  <div class="sa-hero-actions">
    <a class="sa-btn sa-btn-primary" href="https://demo.serviceanker.org" target="_blank" rel="noopener noreferrer">
      Live-Demo ausprobieren
    </a>
    <a class="sa-btn sa-btn-secondary" href="handbuch/benutzer/USER_MANUAL/">
      Online-Dokumentation
    </a>
    <a class="sa-btn sa-btn-secondary" href="https://github.com/Hiosher/serviceanker" target="_blank" rel="noopener noreferrer">
      Quellcode auf GitHub
    </a>
    <a class="sa-btn sa-btn-ghost" href="/en/">
      English Docs
    </a>
  </div>
</div>

## Modularer Funktionsumfang

Alle Fachbereiche lassen sich einzeln über Feature-Toggles (Admin-Oberfläche mit 4-Augen-Prinzip oder `.env`) aktivieren und an die eigene Organisation anpassen:

<div class="sa-grid" markdown="0">
  <div class="sa-card">
    <h3>Service Desk &amp; Ticketing</h3>
    <p>Strikte Trennung Störung (Incident) vs. Serviceanfrage, geführte 3-stufige Störungserfassung mit CI-1st-/2nd-Level-Routing, rollenadaptive Startseite, zentraler 5-Domänen-Genehmigungs-Hub, dynamischer Service-Katalog, Self-Service-Aufträge, Mitmelder &amp; „Im Auftrag melden“, Wiedervorlagen, Auto-Close, Umklassifizierung mit Nummern-Alias, Netto-SLA mit Geschäftszeiten &amp; Feiertagen, Textbausteine, 1-Klick-Makros, Echtzeit-Kollisionsschutz, durchgängiger 2-Stufen-Tabellenstandard mit Viewport-Paginierung &amp; Vollbildmodus, flächendeckender Scroll-Erhalt und mandantenfähige Service-Center mit Scoped-Teamlead-Steuerung und Vertraulichkeitssperren.</p>
  </div>
  <div class="sa-card">
    <h3>Change, Problem &amp; Major Incident</h3>
    <p>Eigenständiges Change Management mit CAB-Genehmigungen, Risikomatrix und Change-Kalender; Problem Management mit 5-Why-RCA und Known Error Database (KEDB); Major-Incident-War-Room sowie öffentliche Statusseite mit Wartungsfenstern.</p>
  </div>
  <div class="sa-card">
    <h3>CMDB, SACM &amp; Verträge (SAM)</h3>
    <p>Benutzerdefinierte CI-Gerätetypen, dynamische Vorlagen &amp; konfigurierbare Nummernkreise, hierarchische Standorte &amp; persönliche Gerätezuordnung, interaktive Topologie- &amp; Blast-Radius-Analyse, QR-/Barcode-Etiketten, Discovery-API, SBOM-Inventar (CycloneDX/SPDX) inkl. Linux-SBOM-Generator &amp; Flotten-Ingest, CMDB- &amp; Vertrags-Health-Policies, Baselines &amp; Drift-Audits, bidirektionaler i-doit-Connector, IT-Verträge mit Dokumenten (90/60/30-Tage-Fristen), Lizenzpools und DIN-66399-Ausmusterung.</p>
  </div>
  <div class="sa-card">
    <h3>Schwachstellenmanagement</h3>
    <p>Öffentliche Feeds (CERT-Bund/BSI WID CSAF 2.0 &amp; RSS, CISA KEV, NVD 2.0, FIRST EPSS, OSV.dev inkl. Distro-Versionsabgleich &amp; Air-Gap-Import), 8 externe Scanner-Adapter (OpenVAS, Tenable, Defender TVM, Qualys, Wazuh, SARIF, CSV, JSON), CMDB-/SBOM-/Watchlist-Korrelation &amp; Rekorrelation, Hersteller-/Produkt-Bulk-Triage, geprüfte Ausschlussregeln, Shadow-IT-Queue, Kontext-Risiko-Scoring, Remediation-SLAs, 4AP-Ausnahmen, Closed-Loop-ITSM sowie ISO-PDF &amp; OpenVEX-/CSAF-VEX-Exporte.</p>
  </div>
  <div class="sa-card">
    <h3>Identity &amp; Rights Management (IRM)</h3>
    <p>Organigramm, Stellenprofile &amp; JML-Workflows (Mover/Leaver), anwendungsbezogene Sollkonzepte, Soll-/Ist-Abgleich (Delta- &amp; Wildwuchs-Erkennung), empfängergeführte Berechtigungsanträge, zentral steuerbare Fachverantwortlichen-Selbstvergabe mit erzwungenem manuellem Berechtigungsauftrag, integrierter ServiceAnker-Konnektor mit 4AP-Brücke &amp; Live-Ist-Snapshot, turnusgesteuerte &amp; zweistufige Kombi-Rezertifizierung inkl. Soll-Soll-Nachdokumentation, LDAP- &amp; Webhook-Provisionierung sowie SCIM 2.0.</p>
  </div>
  <div class="sa-card">
    <h3>Anwendungsbeschaffung &amp; Governance</h3>
    <p>Visueller DAG-Blueprint-Designer mit parallelen/bedingten Prüf-Gates (ISB, DSB, Personalrat, IT), QS-Testprotokollen, Hersteller-E-Mail-Dialog, 1-Klick Go-Live Transition und Zero-Dependency-PDF-Dossier (ISO 32000-1) mit SHA-256-Siegel.</p>
  </div>
  <div class="sa-card">
    <h3>Wissen, E-Mail &amp; On-Premise KI</h3>
    <p>Wissensdatenbank mit Ticket-Deflection, Multi-Postfach-Ingest (IMAP &amp; MS Graph) mit RFC-8601-Mail-Auth, Absender-Abrufpostfach-Prüfung &amp; Ingest-Quarantäne, asynchrone SMTP-Queue, Webhooks, CSAT-Feedback-Loop und optionale On-Premise-LLM-Assistenz (Ollama-First, Human-in-the-Loop).</p>
  </div>
  <div class="sa-card">
    <h3>Sicherheit, Audit &amp; Compliance</h3>
    <p>Feingranulares RBAC inkl. Read-Only-Revisor &amp; Evidence-Hub, zentrale Zugriffs- &amp; Organisations-Governance-Übersicht (360°-Benutzer-Inspektor, Impact-Analyse &amp; Konflikt-Checks), eigenständige Gruppenverwaltung &amp; Mehrfach-Rollenzuweisung, revisionssicherer Append-Only Audit-Trail, technisches 4-Augen-Prinzip mit Selbstfreigabesperre, LDAP/AD, OIDC-SSO, TOTP-MFA, AES-256-GCM Secrets-at-Rest, Lazy Sessions &amp; granulare API-Scopes, Web-GUI-System-Log-Viewer (4AP), Dual-Mode Corporate-Design-Studio &amp; White-Labeling, automatische Log-Rotation, Read-Only-Härtungsdiagnose und DSGVO-Pseudonymisierung.</p>
  </div>
  <div class="sa-card">
    <h3>Zero-Dependency, Multi-DBMS &amp; Datenpakete</h3>
    <p>Kein Framework-Ballast, kein <code>vendor/</code>, kein <code>node_modules/</code>, keine externen CDNs – inklusive dynamischer SVG-Diagramme, verbindlicher SemVer-2.0.0-/Public-API-Policy sowie fachbereichsübergreifendem Import/Export über alle 7 Domänen (16 Zielobjekte) mit granularen Zielobjekt-Berechtigungen, 1-Klick-Musterdateien und portablen ZIP-/JSON-Datenpaketen. Eine einheitliche, 100 % offline-fähige Codebasis für MySQL/MariaDB, PostgreSQL und Microsoft SQL Server.</p>
  </div>
</div>

## Interaktive Live-Demo

<div class="sa-demo-box" markdown="1">
**Sofort testen ohne Installation:** Auf **[demo.serviceanker.org](https://demo.serviceanker.org)** kannst du ServiceAnker per **1-Klick-Rollen-Login** direkt aus Sicht aller sechs ITIL-Standardrollen ausprobieren (*Melder, Bearbeiter, Teamleitung, Genehmiger, IT-Revisor, Administrator*) und über den Demo-Banner jederzeit zwischen den Rollen wechseln.

* **Automatischer Reset:** Täglich ca. 03:00 Uhr MEZ/MESZ auf einen frischen Demo-Datenbestand.
* **Abgesicherte Sandbox:** Ausgehende E-Mails, Webhooks, externe Verbindungen sowie Kennwort-/MFA-Änderungen an den Demo-Konten sind deaktiviert.
</div>

## Schnellstart (Self-Hosting)

=== "Docker (Linux / macOS / WSL2)"

    ```bash
    git clone https://github.com/Hiosher/serviceanker.git
    cd serviceanker
    ./deploy.sh
    ```

=== "Docker Produktiv-Override"

    ```bash
    docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
    ```

=== "Windows (Docker oder IIS/FastCGI)"

    ```powershell
    git clone https://github.com/Hiosher/serviceanker.git
    cd serviceanker
    .\deploy.ps1
    ```

=== "Native Linux (Bare-Metal)"

    ```bash
    ./deploy.sh --bare-metal
    # oder direkt via CLI:
    php cli/setup_baremetal.php
    ```

Alle Details zu Systemvoraussetzungen, Reverse-Proxy-Konfiguration, Datenbank-Rechtehärtung (3-User-Modell) und Betrieb findest du in der **[Technischen Dokumentation](technik/TECHNICAL_DOCUMENTATION.md)** sowie im **[Produktionshärtungs-Leitfaden](technik/hardening.md)**.

## Direkteinstieg in die Dokumentation

| Bereich | Inhalt | Einstieg |
| :--- | :--- | :--- |
| **Benutzer- & Rollen-Handbücher** | Leitfäden für Melder, Bearbeiter, Genehmiger, Revisoren & alle 16 Module | [Benutzer-Handbuch öffnen](handbuch/benutzer/USER_MANUAL.md) |
| **Administrator-Handbuch** | Einrichtung, RBAC, Module, Mail, CMDB, Schwachstellenmanagement, IRM, Beschaffung & Wartung | [Admin-Handbuch öffnen](handbuch/admin/ADMIN_MANUAL.md) |
| **Technik, RBAC & Härtung** | Architektur, Services, Migrationen, Berechtigungsmatrix & Hardening | [Technik & Betrieb öffnen](technik/TECHNICAL_DOCUMENTATION.md) |
| **Mitwirken & Lizenz** | Contributing (DCO), Security Policy, Changelog & GNU AGPL-3.0 | [Projekt & Rechtliches öffnen](projekt/CONTRIBUTING.md) |

## Freie Software & Community

ServiceAnker steht unter der **[GNU Affero General Public License v3.0 or later (AGPL-3.0-or-later)](projekt/LICENSE.md)**. Beiträge, Fehlerberichte und Verbesserungsvorschläge sind im [GitHub-Repository](https://github.com/Hiosher/serviceanker) willkommen – Hinweise zum Ablauf und zum Developer Certificate of Origin (`git commit -s`) stehen im [Contributing-Leitfaden](projekt/CONTRIBUTING.md). Sicherheitslücken bitte ausschließlich vertraulich gemäß unserer [Security Policy](projekt/SECURITY.md) melden.
