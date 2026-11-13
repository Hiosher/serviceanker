# [F-021] Selektives Seeding im Deployment (Core/Basis vs. Testdaten)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Release & Deployment Management, Service Configuration Management, Information Security Management
* **Verwandte Features:** M1 (Core, RBAC & Audit), M6 (Zero-Touch Deployment), F-014 (Identity & Rights Management IRM), F-020 (Nativer Bare-Metal-Setup-Assistent)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bisher führte der automatische Seeder (`cli/seed.php` / `database/seeds/seed.php`) beim Starten von ServiceAnker stets ein vollständiges Seeding durch: Neben den 6 ITIL-Standardrollen, Berechtigungen und dem Administrator-Konto wurden ausnahmslos auch Test-Benutzer (`revisor`, `teamlead`, `agent`, `approver`, `requester`), Beispiel-Tickets (`INC-2026-00001`, `SRQ-2026-00002`), Demo-CIs (CMDB), KEDB-Einträge, Dummy-Wissensdatenbankartikel und IRM-Testdaten (Stellen, Ist-Berechtigungen, Rezertifizierungen) eingespielt.

Für den produktiven Einsatz in Unternehmen ist dies unerwünscht und stellt ein Sicherheits- sowie Bereinigungsrisiko dar, da produktive Systeme mit einem sauberen Zustand starten müssen, der ausschließlich:
1. die 6 ITIL-Standardrollen, Berechtigungs-Matrix und das System-Admin-Konto (sowie operative System-Grundlagen wie Service-Katalog-Vorlagen und SLA-Profile) bereitstellt,
2. während zusätzliche Test- und Demodaten (Beispiel-Tickets, Test-Accounts, CMDB-Assets, KEDB, Wissensdatenbank und IRM-Beispieldaten) nur optional für Entwicklungs-, Demo- und Staging-Umgebungen eingespielt werden sollen.

Im Deployment (über `deploy.sh`, `deploy.ps1`, `cli/setup_baremetal.php`, CLI oder Docker-Umgebungsvariable `SEED_TEST_DATA`) muss der Administrator transparent wählen können, ob nur die Systembasis oder auch Testdaten initialisiert werden.

### User Stories
* **Als DevOps-Ingenieur / Systemadministrator** möchte ich beim Ausrollen eines Produktivsystems wählen können, dass ausschließlich die 6 ITIL-Standardrollen, Berechtigungen und das System-Admin-Konto initialisiert werden, damit keine unerwünschten Testdaten in das Produktivsystem gelangen.
* **Als Entwickler / Tester** möchte ich bei der Bereitstellung einer Test- oder Demo-Instanz weiterhin vollständige Beispieldaten (Tickets, Benutzer aller Rollen, CMDB, KEDB, IRM) einspielen können, um alle Features ohne manuellen Einrichtungsaufwand sofort testen und demonstrieren zu können.
* **Als Administrator** möchte ich die Entscheidung sowohl interaktiv im Setup-Assistenten (`deploy.sh`, `deploy.ps1`, `setup_baremetal.php`) als auch deklarativ über `.env` (`SEED_TEST_DATA=false` bzw. `true`) und CLI-Parameter (`--core-only` vs. `--with-test-data`) steuern können.

---

## 2. Rollen & Berechtigungen (RBAC)

Das Seeding initialisiert die 6 ITIL-Standardrollen und ihre Rechte. Die Auswahl des Seeding-Modus steuert, welche Konten initial angelegt werden:

| Modus | Angelegte Benutzerkonten | Enthaltene Testdaten |
| :--- | :--- | :--- |
| **Option 1: Core / Basis** (`SEED_TEST_DATA=false` / `--core-only`) | Ausschließlich `admin` (Systemadministrator) | Keine Test-Tickets, keine Test-User, keine Test-CIs, keine KEDB, keine Test-Artikel, kein IRM-Testseeding. Enthält nur Standardrollen, Berechtigungen, Standard-Service-Center (IT) und System-Vorlagen. |
| **Option 2: Vollständig / Mit Testdaten** (`SEED_TEST_DATA=true` / `--with-test-data`) | `admin`, `revisor`, `teamlead`, `agent`, `approver`, `requester` | 2 Beispiel-Tickets inkl. Notizen & SLA-Zuordnung, 4 CMDB-CIs inkl. Topologie, KEDB-Eintrag, Wissensdatenbankartikel, IRM-Stellenstruktur & Provisionierungsdaten. |

---

## 3. Datenbank-Design & Migrationen

Es sind keine neuen Tabellen erforderlich. Die bestehenden Tabellen (`roles`, `permissions`, `role_permissions`, `users`, `service_centers`, `service_catalog_items`, `sla_profiles`, `tickets`, `configuration_items`, `known_errors`, `kb_articles`, IRM-Tabellen) werden je nach gewähltem Modus idempotent befüllt.

---

## 4. Konfiguration & Schnittstellen

### 4.1 Umgebungsvariablen (`.env` / `.env.example`)
* `AUTO_SEED`: `true` | `false` (ob der Seeder beim Deployment automatisch ausgeführt wird)
* `SEED_TEST_DATA`: `true` | `false` (Standard: `false` im gehärteten Produktivbetrieb, `true` in Entwicklungsumgebungen)
* `ADMIN_INITIAL_PASSWORD`: Optionales Initialpasswort für den Administrator (Standard falls leer: `Password123!`)

### 4.2 CLI-Parameter für `cli/seed.php` & `database/seeds/seed.php`
* `--core-only` / `--no-test-data`: Erzwingt das Seeding ausschließlich der Rollen, Berechtigungen und des System-Admin-Kontos.
* `--with-test-data` / `--test-data`: Erzwingt das Seeding inklusive aller Test- und Demodaten.
* Ohne Parameter: Liest `SEED_TEST_DATA` aus der `.env`. Falls nicht gesetzt, entscheidet `APP_ENV`: `production` -> `false`, sonst `true`.

### 4.3 Setup- und Deployment-Assistenten
* `deploy.sh`: Interaktive Abfrage nach dem Seeding-Umfang mit sicherem Standard für Produktion.
* `deploy.ps1`: Interaktive Abfrage für Windows PowerShell mit sicherem Standard für Produktion.
* `cli/setup_baremetal.php`: Interaktive Abfrage beim Schema- & Seed-Schritt.
* `app/Services/BareMetalSetupService.php`: Erweiterung der Methode `initializeDatabase(bool $withTestData = false)`.

---

## 5. Abnahmekriterien & Testfälle

- [x] `php cli/seed.php --core-only` legt genau die 6 Rollen, Permissions und das Admin-Konto an.
- [x] Bei `--core-only` existieren 0 Tickets, 0 Test-Assets in CMDB und 0 IRM-Stellen/Rechte.
- [x] `php cli/seed.php --with-test-data` legt Test-User aller Rollen, Tickets, CIs und IRM-Daten an.
- [x] Beide Modi sind vollständig idempotent.
- [x] `BareMetalSetupService` unterstützt den selektiven Seeding-Modus.
- [x] `deploy.sh` und `deploy.ps1` konfigurieren `SEED_TEST_DATA` korrekt in `.env`.
- [x] Unit- und Integrationstests validieren beide Seeding-Pfade.
- [x] `php bin/verify_docs.php` meldet Erfolg.
