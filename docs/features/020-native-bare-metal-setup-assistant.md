# [F-020] Nativer Bare-Metal- & On-Premises-Setup-Assistent (Pre-Flight, Guided Configuration & Service-Generatoren)

* **Status:** ✅ Abgeschlossen / Implementiert
* **ITIL v4 Practice:** Service Design, Service Configuration Management, Continual Improvement, Information Security Management
* **Verwandte Features:** F-016 (Externe Unternehmens-Datenbanken), F-019 (Modulverwaltung)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
ServiceAnker setzt standardmäßig auf ein containerisiertes Deployment via Docker Compose. In vielen regulierten Enterprise- und Behördenumgebungen (z. B. Kommunalverwaltungen, Kliniken, Banken, KRITIS) existieren jedoch strikte Vorgaben gegen Docker-Engines auf Produktions-VMs:
1. **Kein Docker auf Standard-VMs:** Betriebssysteme wie Debian 12, Ubuntu 24.04 LTS oder RHEL/Rocky Linux 9 werden ausschließlich mit nativen Systempaketen und zentralem Host-Patch-Management betrieben.
2. **Keine Fremd-Allmachtsskripte mit Root/Sudo:** Automatisierte Skripte, die unkontrolliert Paketquellen (`apt-add-repository`, Fremd-PPAs) manipulieren oder ungefragt Hintergrunddienste installieren, scheitern an Richtlinien von Informationssicherheitsbeauftragten (ISB).
3. **Zero-Dependency-Vorteil voll ausschöpfen:** Da ServiceAnker im Backend-Kern vollständig auf Drittanbieter-Frameworks verzichtet (Zero-Dependency-Architektur), ist der Code sofort nativ lauffähig, sobald PHP 8.2+ und die erforderlichen Basis-Erweiterungen vorhanden sind.

Der native Bare-Metal-Setup-Assistent bietet einen transparenten, geführten Installations- und Konfigurationsprozess, der die Systemvoraussetzungen überprüft, die `.env` atomar konfiguriert, die Datenbank initialisiert und produktionsfertig gehärtete VirtualHost-Konfigurationen (Apache 2.4 / Nginx) sowie eine `systemd`-Service-Unit für den Hintergrund-Worker in `storage/install/` generiert.

### User Stories
* **Als Systemadministrator / IT-Betreiber** möchte ich vor der Installation prüfen können (`--check`), ob alle PHP-Erweiterungen und Dateirechte vorhanden sind, um Fehlkonfigurationen im Vorfeld auszuschließen.
* **Als Sicherheitsbeauftragter** möchte ich, dass der Installer keine eigenmächtigen Paket-Installationen durchführt, sondern saubere, auditierbare Konfigurationsdateien (Apache/Nginx/Systemd) zur manuellen oder Ansible-gestützten Übernahme bereitstellt.
* **Als DBA / DevOps-Engineer** möchte ich die Datenbankverbindung (MySQL, PostgreSQL, MS SQL Server) vor dem Speichern interaktiv testen und bestehende Migrationen automatisiert einspielen lassen.

---

## 2. Rollen & Berechtigungen (RBAC)

Da es sich um ein Installations- und Deployment-Werkzeug handelt, wird der Assistent auf Betriebssystem-Ebene (CLI) ausgeführt:

| Rolle / Kontext | Berechtigung / Ausführung | Relevante Komponenten |
| :--- | :--- | :--- |
| **Systemadministrator (Host / CLI)** | Ausführung des Setup-Wizards via CLI (`cli/setup_baremetal.php` oder `./deploy.sh --bare-metal`) | Dateisystemrechte auf ServiceAnker-Verzeichnis, Webserver-Gruppe (`www-data`) |
| **Admin (WebGUI)** | Überwachung des Systemzustands nach erfolgreicher Installation im System-Health-Dashboard (`/admin/system`) | `admin.system` |

---

## 3. Datenbank-Design & Migrationen

Es sind keine neuen DDL-Tabellen erforderlich. Der Assistent nutzt die bestehende Datenbankabstraktion (`App\Core\Database`) und die Migrations-Engine (`cli/migrate.php`, `App\Services\DatabaseMigrationService`), um das Datenbankschema dialektunabhängig für MySQL, PostgreSQL oder MS SQL Server zu initialisieren.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1 & 2** (`declare(strict_types=1);`, typisierte `readonly class` DTOs):

* **Data Transfer Objects (`App\DTOs\*`):**
  * `BareMetalPreFlightResultDto`: Enthält Testergebnisse zu PHP-Version, Modulen (`pdo_mysql`, `pdo_pgsql`, `pdo_sqlsrv`, `intl`, `zip`, `imap`, `curl`, `openssl`, `mbstring`, `json`), Verzeichnisberechtigungen (`storage/logs`, `storage/attachments`, etc.), Warnungen und Fehlern.
  * `BareMetalSetupConfigDto`: Vollständige Konfigurationsparameter (App-URL, Host, Port, DB-Treiber & Zugangsdaten, Webserver-Typ, ServerName, PHP-FPM Socket, ServiceUser).
  * `GeneratedConfigFilesDto`: Beinhaltet die generierten Konfigurationsinhalte für Apache 2.4, Nginx, Systemd-Worker, Logrotate und Crontab.
  * `InstallationReportDto`: Strukturierter Installationsbericht (Markdown & JSON) mit System-Metadaten, DB-Status, Berechtigungen und Sicherheitstests.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit

* **Neuer Service (`App\Services\BareMetalSetupService`):**
  * `runPreFlightCheck(): BareMetalPreFlightResultDto`: Ermittelt PHP-Version, prüft Extensions und Verzeichnis-Schreibrechte.
  * `testDatabaseConnection(BareMetalSetupConfigDto $config): array{success: bool, message: string}`: Führt Verbindungstests gegen das Zielsystem aus.
  * `generateConfigurations(BareMetalSetupConfigDto $config): GeneratedConfigFilesDto`: Rendert gehärtete Konfigurationstemplates mit Pfaden des aktuellen Hostsystems.
  * `writeConfigFiles(GeneratedConfigFilesDto $files, string $targetDir): list<string>`: Schreibt die Dateien sicher in `storage/install/`.
  * `writeEnvFile(BareMetalSetupConfigDto $config, ?string $appKey = null): void`: Schreibt die Produktions-`.env` atomar mit AES-256-GCM Schlüssel.
  * `initializeDatabase(): array{success: bool, message: string, output: string}`: Startet atomar Migrationen & Standard-Seeds.
  * `createInstallationReport()` & `writeInstallationReport()`: Erzeugt und archiviert den vollständigen Installationsbericht (`storage/install/` und `storage/logs/`).

---

## 6. Controller, Views & CLI-Schnittstellen

* **CLI-Kommando (`cli/setup_baremetal.php`):**
  * Interaktiver Wizard zur geführten Installation inkl. Berichtserstellung.
  * Flags: `--check` (nur Pre-Flight-Diagnose), `--generate-only` (nur VHost/Systemd-Dateien erzeugen), `--non-interactive` (vollautomatische Ausführung mit bestehender `.env`).
* **CLI-Kommando (`cli/generate_install_report.php`):**
  * Standalone-Generator für den Installationsbericht (`--type=docker|bare-metal`).
* **Deployment-Integration (`deploy.sh`):**
  * Startmenü um Option `[2] Bare-Metal / Native Installation (Guided Wizard)` ergänzt.
  * Flag `--bare-metal` zum direkten Start des PHP-Assistenten.
  * Automatisierte Erstellung von `storage/install/installation_report.md` bei Abschluss.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen Klassen.
- [x] Pre-Flight-Prüfung bewertet PHP $\ge$ 8.2 korrekt, bemängelt fehlende Extensions und prüft Schreibrechte in `storage/`.
- [x] Generator erzeugt valide Apache-2.4-Konfiguration mit `DocumentRoot /public`, Security-Headern und Schutz sensibler Pfade (`.env`, `.git`).
- [x] Generator erzeugt valide Nginx-Konfiguration mit FastCGI-Proxy und Sicherheitsblöcken.
- [x] Generator erzeugt valide Systemd-Unit `serviceanker-worker.service` für den Hintergrund-Worker (`bin/worker.php`).
- [x] Unit-Tests in `tests/Unit/BareMetalSetupServiceTest.php` decken alle Generatoren und Checks ab.
- [x] `bin/verify_docs.php` validiert Dokumentationsintegrität ohne Fehler.
